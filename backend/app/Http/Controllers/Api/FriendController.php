<?php

namespace App\Http\Controllers\Api;

use App\Enums\Game\TimeControl;
use App\Http\Controllers\Controller;
use App\Models\Friendship;
use App\Models\PrivateMessage;
use App\Models\User;
use App\Services\Game\FriendService;
use App\Services\Game\GameInviteService;
use App\Services\Tournament\SpectateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FriendController extends Controller
{
    public function __construct(
        private FriendService $friends,
        private GameInviteService $invites,
        private SpectateService $spectate,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $me = $request->user();

        $rows = Friendship::query()
            ->where(fn ($q) => $q->where('requester_id', $me->id)->orWhere('receiver_id', $me->id))
            ->with(['requester:id,name,avatar,country_code', 'receiver:id,name,avatar,country_code'])
            ->get();

        $unreadBySender = PrivateMessage::query()
            ->where('recipient_id', $me->id)
            ->whereNull('read_at')
            ->selectRaw('sender_id, COUNT(*) as cnt')
            ->groupBy('sender_id')
            ->pluck('cnt', 'sender_id');

        $row = fn (User $u, bool $accepted = false) => [
            'id' => $u->id,
            'name' => $u->name,
            'avatar' => $u->avatar,
            'country_code' => $u->country_code,
            'unread' => $accepted ? (int) ($unreadBySender[$u->id] ?? 0) : 0,
            'live_game_id' => $accepted ? $this->spectate->activeGameIdForFriend($me, $u) : null,
        ];

        return response()->json([
            'friends' => $rows->where('status', 'accepted')
                ->map(fn (Friendship $f) => $row((int) $f->requester_id === (int) $me->id ? $f->receiver : $f->requester, true))
                ->values(),
            'incoming' => $rows->where('status', 'pending')->where('receiver_id', $me->id)
                ->map(fn (Friendship $f) => $row($f->requester))->values(),
            'outgoing' => $rows->where('status', 'pending')->where('requester_id', $me->id)
                ->map(fn (Friendship $f) => $row($f->receiver))->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id']]);

        $me = $request->user();
        $target = User::findOrFail($data['user_id']);

        if ($target->is($me) || $target->is_bot || $target->is_guest || app(\App\Services\Game\BlockService::class)->either($me, $target)) {
            throw ValidationException::withMessages(['user_id' => ['Ce joueur ne peut pas être ajouté.']]);
        }

        $existing = $this->friends->between($me, $target);

        if ($existing !== null) {
            if ($existing->status === 'accepted') {
                throw ValidationException::withMessages(['user_id' => ['Vous êtes déjà amis.']]);
            }

            if ((int) $existing->requester_id === (int) $me->id) {
                throw ValidationException::withMessages(['user_id' => ['Demande déjà envoyée.']]);
            }

            $existing->update(['status' => 'accepted']);
            app(\App\Services\Notify\PushNotifier::class)->friendAccepted($target, $me);

            return response()->json(['status' => 'accepted']);
        }

        Friendship::create(['requester_id' => $me->id, 'receiver_id' => $target->id, 'status' => 'pending']);
        app(\App\Services\Notify\PushNotifier::class)->friendRequest($target, $me);

        return response()->json(['status' => 'pending'], 201);
    }

    public function accept(Request $request, User $user): JsonResponse
    {
        $friendship = Friendship::query()
            ->where('requester_id', $user->id)
            ->where('receiver_id', $request->user()->id)
            ->where('status', 'pending')
            ->first();

        if ($friendship === null) {
            throw ValidationException::withMessages(['user' => ['Aucune demande à accepter.']]);
        }

        $friendship->update(['status' => 'accepted']);
        app(\App\Services\Notify\PushNotifier::class)->friendAccepted($user, $request->user());

        return response()->json(['status' => 'accepted']);
    }

    /** Retirer un ami, refuser une demande reçue ou annuler une demande envoyée. */
    public function destroy(Request $request, User $user): JsonResponse
    {
        $this->friends->between($request->user(), $user)?->delete();

        return response()->json(['ok' => true]);
    }

    public function challenge(Request $request, User $user): JsonResponse
    {
        $data = $request->validate([
            'time_control' => ['required', Rule::enum(TimeControl::class)],
            'color' => ['nullable', Rule::in(['random', 'black', 'white'])],
        ]);

        $me = $request->user();

        if (! $this->friends->areFriends($me, $user) || app(\App\Services\Game\BlockService::class)->either($me, $user)) {
            throw ValidationException::withMessages(['user' => ['Vous ne pouvez défier que vos amis.']]);
        }

        $invite = $this->invites->createPrivate(
            $me, TimeControl::from($data['time_control']), $data['color'] ?? 'random', $user,
        );

        app(\App\Services\Notify\PushNotifier::class)->challenge($user, $me, $data['time_control']);

        return response()->json($this->invites->present($invite->load('creator:id,name'), $me), 201);
    }
}
