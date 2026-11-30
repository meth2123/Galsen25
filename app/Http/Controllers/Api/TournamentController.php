<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Friendship;
use App\Models\Tournament;
use App\Models\TournamentInvitation;
use App\Models\TournamentPlayer;
use App\Models\User;
use App\Services\Game\ChatModerator;
use App\Services\Tournament\TournamentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TournamentController extends Controller
{
    public function __construct(private TournamentService $svc) {}

    /** Public : tournois ouverts à tous (inscriptions, en cours, récemment terminés). */
    public function index(): JsonResponse
    {
        $rows = Tournament::query()
            ->withCount('players')->with('creator:id,name')
            ->where('access', 'open')
            ->whereIn('status', ['registration', 'running', 'finished'])
            ->orderByRaw("CASE status WHEN 'registration' THEN 0 WHEN 'running' THEN 1 ELSE 2 END")
            ->latest('id')
            ->limit(40)
            ->get();

        return response()->json(['tournaments' => $rows->map(fn ($t) => $this->svc->summary($t))->values()]);
    }

    /** Public pour les tournois ouverts ; un tournoi privé exige d'en faire partie, d'être invité ou de connaître le code. */
    public function show(Request $request, Tournament $tournament): JsonResponse
    {
        $user = $request->user('sanctum');
        $code = (string) $request->query('code', '');
        $codeOk = $code !== '' && strtoupper(trim($code)) === $tournament->code;

        if (! $this->svc->canView($tournament, $user, $codeOk)) {
            return response()->json(['error' => 'Tournoi introuvable ou privé.'], 404);
        }

        $this->svc->sync($tournament);

        return response()->json($this->svc->present($tournament->fresh(), $user, $codeOk));
    }

    public function mine(Request $request): JsonResponse
    {
        $me = $request->user();

        $rows = Tournament::query()
            ->withCount('players')->with('creator:id,name')
            ->where(fn ($q) => $q->where('creator_id', $me->id)
                ->orWhereIn('id', TournamentPlayer::query()->where('user_id', $me->id)->select('tournament_id')))
            ->latest('id')
            ->limit(30)
            ->get();

        return response()->json(['tournaments' => $rows->map(fn ($t) => $this->svc->summary($t, $me))->values()]);
    }

    public function invitations(Request $request): JsonResponse
    {
        $rows = TournamentInvitation::query()
            ->where('user_id', $request->user()->id)->where('status', 'pending')
            ->whereHas('tournament', fn ($q) => $q->where('status', 'registration'))
            ->with(['tournament' => fn ($q) => $q->withCount('players')->with('creator:id,name'), 'inviter:id,name'])
            ->latest('id')->get();

        return response()->json(['invitations' => $rows->map(fn ($i) => $this->svc->summary($i->tournament) + [
            'invited_by' => $i->inviter?->name,
        ])->values()]);
    }

    public function store(Request $request, ChatModerator $moderator): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:60'],
            'description' => ['nullable', 'string', 'max:300'],
            'format' => ['required', Rule::in(['elimination', 'swiss'])],
            'time_control' => ['required', Rule::in(['5m', '10m'])],
            'access' => ['required', Rule::in(['open', 'private'])],
            'max_players' => ['required', 'integer', 'min:2', 'max:32'],
            'play' => ['nullable', 'boolean'],
        ]);

        [$name, $err] = $moderator->check($data['name']);
        if ($err !== null) {
            throw ValidationException::withMessages(['name' => [$err]]);
        }

        $description = null;
        if (trim((string) ($data['description'] ?? '')) !== '') {
            [$description, $err] = $moderator->check($data['description']);
            if ($err !== null) {
                throw ValidationException::withMessages(['description' => [$err]]);
            }
        }

        $t = $this->svc->create($request->user(), [
            'name' => $name,
            'description' => $description,
            'format' => $data['format'],
            'time_control' => $data['time_control'],
            'access' => $data['access'],
            'max_players' => $data['max_players'],
            'play' => $data['play'] ?? true,
        ]);

        return response()->json(['id' => $t->id], 201);
    }

    public function joinByCode(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:10']]);

        $t = $this->svc->findByCode($data['code']);

        if ($t === null) {
            throw ValidationException::withMessages(['code' => ['Code introuvable.']]);
        }

        $this->svc->join($request->user(), $t, $data['code']);
        $this->ping($t);

        return response()->json(['tournament_id' => $t->id]);
    }

    public function join(Request $request, Tournament $tournament): JsonResponse
    {
        $this->svc->join($request->user(), $tournament, $request->input('code'));
        $this->ping($tournament);

        return response()->json(['ok' => true]);
    }

    public function leave(Request $request, Tournament $tournament): JsonResponse
    {
        $this->svc->leave($request->user(), $tournament);
        $this->ping($tournament);

        return response()->json(['ok' => true]);
    }

    public function invite(Request $request, Tournament $tournament): JsonResponse
    {
        $data = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id']]);

        $target = User::findOrFail($data['user_id']);
        if (! app(\App\Services\Game\FriendService::class)->areFriends($request->user(), $target)) {
            return response()->json(['error' => 'Vous ne pouvez inviter que vos amis. Partagez le lien du tournoi aux autres.'], 422);
        }
        if (TournamentInvitation::query()->where('tournament_id', $tournament->id)->count() >= 50) {
            return response()->json(['error' => 'Trop d’invitations pour ce tournoi.'], 422);
        }

        $inv = $this->svc->invite($request->user(), $tournament, $target);

        return response()->json(['status' => $inv->status], 201);
    }

    /** Amis de l'organisateur uniquement : aucun autre compte n'est jamais listé. */
    public function invitable(Request $request, Tournament $tournament): JsonResponse
    {
        $me = $request->user();
        abort_unless((int) $tournament->creator_id === (int) $me->id, 403);

        $q = trim((string) preg_replace('/[%_\\\\]/', '', (string) $request->query('q', '')));

        $ids = Friendship::query()->where('status', 'accepted')
            ->where(fn ($w) => $w->where('requester_id', $me->id)->orWhere('receiver_id', $me->id))
            ->get(['requester_id', 'receiver_id'])
            ->map(fn ($f) => (int) $f->requester_id === (int) $me->id ? $f->receiver_id : $f->requester_id);

        $players = User::query()->whereIn('id', $ids)->where('is_bot', false)->where('is_guest', false)
            ->when($q !== '', fn ($x) => $x->where('name', 'like', '%' . $q . '%'))
            ->orderBy('name')->limit(30)->get(['id', 'name'])
            ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values();

        return response()->json(['players' => $players]);
    }

    public function cancelInvitation(Request $request, Tournament $tournament, User $user): JsonResponse
    {
        $this->svc->cancelInvitation($request->user(), $tournament, $user);

        return response()->json(['ok' => true]);
    }

    public function declineInvitation(Request $request, Tournament $tournament): JsonResponse
    {
        $this->svc->declineInvitation($request->user(), $tournament);

        return response()->json(['ok' => true]);
    }

    public function start(Request $request, Tournament $tournament): JsonResponse
    {
        $this->svc->start($request->user(), $tournament);
        $this->ping($tournament);

        return response()->json(['ok' => true]);
    }

    public function cancel(Request $request, Tournament $tournament): JsonResponse
    {
        $this->svc->cancel($request->user(), $tournament);
        $this->ping($tournament);

        return response()->json(['ok' => true]);
    }

    private function ping(Tournament $t): void
    {
        \App\Events\Game\TournamentUpdated::dispatch((int) $t->id, ['tournament_id' => (int) $t->id, 'at' => now()->timestamp]);
    }
}
