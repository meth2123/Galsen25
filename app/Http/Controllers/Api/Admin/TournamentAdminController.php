<?php

namespace App\Http\Controllers\Api\Admin;

use App\Events\Game\TournamentUpdated;
use App\Http\Controllers\Controller;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use App\Services\Tournament\TournamentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TournamentAdminController extends Controller
{
    public function __construct(private TournamentService $svc, private AuditLogger $audit) {}

    public function index(): JsonResponse
    {
        $rows = Tournament::query()->withCount('players')->with('creator:id,name')->latest('id')->limit(50)->get();

        return response()->json(['tournaments' => $rows->map(fn ($t) => $this->svc->summary($t))->values()]);
    }

    public function show(Request $request, Tournament $tournament): JsonResponse
    {
        $this->svc->sync($tournament);

        return response()->json($this->svc->present($tournament->fresh(), $request->user()));
    }

    public function cancel(Request $request, Tournament $tournament): JsonResponse
    {
        $d = $request->validate(['reason' => ['required', 'string', 'max:200']]);
        $this->svc->adminCancel($tournament);
        $this->done($request, 'tournament.cancel', $tournament, ['reason' => $d['reason']]);

        return response()->json(['ok' => true, 'message' => 'Tournoi annulé.']);
    }

    public function exclude(Request $request, Tournament $tournament): JsonResponse
    {
        $d = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id'], 'reason' => ['required', 'string', 'max:200']]);
        $this->svc->adminExclude($tournament, User::findOrFail($d['user_id']));
        $this->done($request, 'tournament.exclude', $tournament, ['user_id' => $d['user_id'], 'reason' => $d['reason']]);

        return response()->json(['ok' => true, 'message' => 'Joueur exclu.']);
    }

    public function result(Request $request, Tournament $tournament, TournamentMatch $tmatch): JsonResponse
    {
        $d = $request->validate(['winner' => ['required', Rule::in(['p1', 'p2', 'draw'])], 'reason' => ['required', 'string', 'max:200']]);
        abort_unless((int) $tmatch->tournament_id === (int) $tournament->id, 404);

        $winner = match ($d['winner']) {
            'p1' => (int) $tmatch->player1_id,
            'p2' => (int) $tmatch->player2_id,
            default => null,
        };

        $this->svc->adminSettle($tournament, $tmatch, $winner);
        $this->done($request, 'tournament.result', $tournament, ['match_id' => $tmatch->id, 'winner' => $d['winner'], 'reason' => $d['reason']]);

        return response()->json(['ok' => true, 'message' => 'Résultat enregistré.']);
    }

    private function done(Request $request, string $action, Tournament $t, array $data): void
    {
        $this->audit->log($request->user(), $action, 'tournament', $t->id, $data);
        TournamentUpdated::dispatch((int) $t->id, ['tournament_id' => (int) $t->id, 'at' => now()->timestamp]);
    }
}
