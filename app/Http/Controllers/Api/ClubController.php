<?php

namespace App\Http\Controllers\Api;

use App\Enums\Game\TimeControl;
use App\Http\Controllers\Controller;
use App\Models\Club;
use App\Models\User;
use App\Services\Game\BlockService;
use App\Services\Game\FriendService;
use App\Services\Game\GameInviteService;
use App\Services\Tournament\SpectateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ClubController extends Controller
{
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    private const AVATAR_STYLES = ['avataaars', 'adventurer', 'micah', 'lorelei', 'pixel-art'];
    private const AVATAR_SEEDS = ['Dakar', 'Touba', 'Thies', 'SaintLouis', 'Kaolack', 'Ziguinchor', 'Mbour', 'Tivaouane', 'Pikine', 'Rufisque', 'Guediawaye', 'Louga', 'Saly', 'Goree', 'Lions'];

    public function __construct(
        private FriendService $friends,
        private BlockService $blocks,
        private GameInviteService $invites,
        private SpectateService $spectate,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $me = $request->user();
        $q = trim((string) $request->query('q', ''));

        $myClubIds = DB::table('club_members')->where('user_id', $me->id)->pluck('club_id');

        $myClubs = $myClubIds->isEmpty()
            ? collect()
            : Club::query()->whereIn('id', $myClubIds)->withCount('members')->orderBy('name')->get();

        $browseQuery = Club::query()->withCount('members')->orderByDesc('members_count')->orderBy('name');
        if ($q !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';
            $browseQuery->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('city', 'like', $like));
        }

        $present = fn (Club $c) => [
            'id' => $c->id,
            'name' => $c->name,
            'city' => $c->city,
            'description' => $c->description,
            'code' => $c->code,
            'avatar' => $c->avatar ?: ('adventurer:' . preg_replace('/[^a-zA-Z0-9]/', '', $c->name ?: 'Dakar')),
            'members_count' => (int) $c->members_count,
            'is_member' => $myClubIds->contains($c->id),
            'is_owner' => (int) $c->owner_id === (int) $me->id,
        ];

        return response()->json([
            'mine' => $myClubs->map($present)->values(),
            'clubs' => $browseQuery->limit(25)->get()->map($present)->values(),
        ]);
    }

    public function show(Request $request, Club $club): JsonResponse
    {
        $me = $request->user();
        $hidden = $this->blocks->hiddenIds($me);
        $isMember = DB::table('club_members')->where('club_id', $club->id)->where('user_id', $me->id)->exists();

        $members = $club->members()
            ->when(! empty($hidden), fn ($q) => $q->whereNotIn('users.id', $hidden))
            ->get(['users.id', 'users.name', 'users.avatar', 'users.country_code'])
            ->map(function (User $u) use ($me, $isMember) {
                $isMe = (int) $u->id === (int) $me->id;

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'avatar' => $u->avatar,
                    'country_code' => $u->country_code,
                    'role' => $u->pivot->role ?? 'member',
                    'is_me' => $isMe,
                    'relation' => $isMe ? 'me' : $this->friends->relation($me, $u),
                    'live_game_id' => (! $isMe && $isMember) ? $this->spectate->activeGameIdForFriend($me, $u) : null,
                ];
            })
            ->values();

        $messages = [];
        if ($isMember && Schema::hasTable('club_messages')) {
            $messages = DB::table('club_messages')
                ->join('users', 'users.id', '=', 'club_messages.user_id')
                ->where('club_messages.club_id', $club->id)
                ->when(! empty($hidden), fn ($q) => $q->whereNotIn('club_messages.user_id', $hidden))
                ->orderByDesc('club_messages.id')
                ->limit(50)
                ->get(['club_messages.id', 'club_messages.user_id', 'club_messages.body', 'club_messages.created_at', 'users.name'])
                ->reverse()
                ->values()
                ->map(fn ($m) => [
                    'id' => (int) $m->id,
                    'user_id' => (int) $m->user_id,
                    'name' => $m->name,
                    'mine' => (int) $m->user_id === (int) $me->id,
                    'body' => $m->body,
                    'at' => $m->created_at ? date('c', strtotime((string) $m->created_at)) : null,
                ]);
        }

        return response()->json([
            'id' => $club->id,
            'name' => $club->name,
            'city' => $club->city,
            'description' => $club->description,
            'code' => $club->code,
            'avatar' => $club->avatar ?: ('adventurer:' . preg_replace('/[^a-zA-Z0-9]/', '', $club->name ?: 'Dakar')),
            'is_member' => $isMember,
            'is_owner' => (int) $club->owner_id === (int) $me->id,
            'members' => $members,
            'messages' => $messages,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $me = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:60'],
            'city' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:200'],
        ]);

        if (Club::query()->where('owner_id', $me->id)->count() >= 3) {
            throw ValidationException::withMessages(['name' => ['Vous pouvez créer au maximum 3 clubs.']]);
        }

        $club = DB::transaction(function () use ($me, $data) {
            $c = Club::create([
                'name' => trim($data['name']),
                'city' => isset($data['city']) && trim($data['city']) !== '' ? trim($data['city']) : null,
                'description' => isset($data['description']) && trim($data['description']) !== '' ? trim($data['description']) : null,
                'code' => $this->newCode(),
                'avatar' => $this->randomAvatar(),
                'owner_id' => $me->id,
            ]);

            DB::table('club_members')->insert([
                'club_id' => $c->id,
                'user_id' => $me->id,
                'role' => 'owner',
                'created_at' => now(),
            ]);

            return $c;
        });

        return response()->json(['id' => $club->id, 'code' => $club->code, 'avatar' => $club->avatar], 201);
    }

    public function update(Request $request, Club $club): JsonResponse
    {
        $me = $request->user();
        if ((int) $club->owner_id !== (int) $me->id) {
            throw ValidationException::withMessages(['club' => ['Seul le fondateur peut modifier ce club.']]);
        }

        $data = $request->validate([
            'city' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:200'],
            'avatar' => ['nullable', 'string', 'max:40', 'regex:/^[a-zA-Z0-9.:_-]+$/'],
        ]);

        $updates = [
            'city' => isset($data['city']) && trim($data['city']) !== '' ? trim($data['city']) : null,
            'description' => isset($data['description']) && trim($data['description']) !== '' ? trim($data['description']) : null,
        ];

        if (! empty($data['avatar'])) {
            $updates['avatar'] = $data['avatar'];
        }

        $club->update($updates);

        return response()->json(['ok' => true, 'avatar' => $club->avatar]);
    }

    public function sendMessage(Request $request, Club $club): JsonResponse
    {
        $me = $request->user();
        $isMember = DB::table('club_members')->where('club_id', $club->id)->where('user_id', $me->id)->exists();
        if (! $isMember) {
            throw ValidationException::withMessages(['club' => ['Rejoignez le club pour participer au chat.']]);
        }

        $data = $request->validate(['body' => ['required', 'string', 'max:500']]);
        $text = trim(preg_replace('/\s+/u', ' ', $data['body']));
        if ($text === '') {
            throw ValidationException::withMessages(['body' => ['Le message ne peut pas être vide.']]);
        }

        $id = DB::table('club_messages')->insertGetId([
            'club_id' => $club->id,
            'user_id' => $me->id,
            'body' => $text,
            'created_at' => now(),
        ]);

        return response()->json(['id' => $id], 201);
    }

    public function challenge(Request $request, Club $club, User $user): JsonResponse
    {
        $me = $request->user();
        $data = $request->validate([
            'time_control' => ['required', Rule::enum(TimeControl::class)],
            'color' => ['nullable', Rule::in(['random', 'black', 'white'])],
        ]);

        $bothMembers = DB::table('club_members')
            ->where('club_id', $club->id)
            ->whereIn('user_id', [$me->id, $user->id])
            ->count() === 2;

        if (! $bothMembers || $me->is($user) || $this->blocks->either($me, $user)) {
            throw ValidationException::withMessages(['user' => ['Défi impossible avec ce membre.']]);
        }

        $invite = $this->invites->createPrivate(
            $me, TimeControl::from($data['time_control']), $data['color'] ?? 'random', $user,
        );

        app(\App\Services\Notify\PushNotifier::class)->challenge($user, $me, $data['time_control']);

        return response()->json($this->invites->present($invite->load('creator:id,name'), $me), 201);
    }

    public function kick(Request $request, Club $club, User $user): JsonResponse
    {
        $me = $request->user();
        if ((int) $club->owner_id !== (int) $me->id || $me->is($user)) {
            throw ValidationException::withMessages(['user' => ['Action non autorisée.']]);
        }

        DB::table('club_members')->where('club_id', $club->id)->where('user_id', $user->id)->delete();

        return response()->json(['ok' => true]);
    }

    public function join(Request $request): JsonResponse
    {
        $me = $request->user();
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:12'],
            'club_id' => ['nullable', 'integer', 'exists:clubs,id'],
        ]);

        $club = ! empty($data['code'])
            ? Club::query()->where('code', strtoupper(trim($data['code'])))->first()
            : (! empty($data['club_id']) ? Club::find($data['club_id']) : null);

        if ($club === null) {
            throw ValidationException::withMessages(['code' => ['Club introuvable.']]);
        }

        DB::table('club_members')->insertOrIgnore([
            'club_id' => $club->id,
            'user_id' => $me->id,
            'role' => 'member',
            'created_at' => now(),
        ]);

        return response()->json(['id' => $club->id]);
    }

    public function leave(Request $request, Club $club): JsonResponse
    {
        $me = $request->user();

        DB::transaction(function () use ($club, $me) {
            DB::table('club_members')->where('club_id', $club->id)->where('user_id', $me->id)->delete();

            $next = DB::table('club_members')->where('club_id', $club->id)->orderBy('id')->first();
            if ($next === null) {
                $club->delete();
            } elseif ((int) $club->owner_id === (int) $me->id) {
                $club->update(['owner_id' => $next->user_id]);
                DB::table('club_members')->where('id', $next->id)->update(['role' => 'owner']);
            }
        });

        return response()->json(['ok' => true]);
    }

    private function randomAvatar(): string
    {
        $style = self::AVATAR_STYLES[random_int(0, count(self::AVATAR_STYLES) - 1)];
        $seed = self::AVATAR_SEEDS[random_int(0, count(self::AVATAR_SEEDS) - 1)] . random_int(1, 99);

        return $style . ':' . $seed;
    }

    private function newCode(): string
    {
        for ($t = 0; $t < 15; $t++) {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            if (! Club::query()->where('code', $code)->exists()) {
                return $code;
            }
        }

        throw new \RuntimeException('Code club indisponible.');
    }
}
