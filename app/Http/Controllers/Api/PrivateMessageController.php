<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PrivateMessage;
use App\Models\User;
use App\Services\Game\BlockService;
use App\Services\Game\FriendService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PrivateMessageController extends Controller
{
    public function __construct(
        private FriendService $friends,
        private BlockService $blocks,
    ) {}

    public function index(Request $request, User $user): JsonResponse
    {
        $me = $request->user();
        $this->assertAllowed($me, $user);

        PrivateMessage::query()
            ->where('sender_id', $user->id)
            ->where('recipient_id', $me->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        $messages = PrivateMessage::query()
            ->where(fn ($q) => $q
                ->where(fn ($w) => $w->where('sender_id', $me->id)->where('recipient_id', $user->id))
                ->orWhere(fn ($w) => $w->where('sender_id', $user->id)->where('recipient_id', $me->id)))
            ->orderByDesc('id')
            ->limit(60)
            ->get()
            ->reverse()
            ->values()
            ->map(fn (PrivateMessage $m) => [
                'id' => $m->id,
                'mine' => (int) $m->sender_id === (int) $me->id,
                'body' => $m->body,
                'at' => $m->created_at?->toIso8601String(),
            ]);

        return response()->json([
            'friend' => [
                'id' => $user->id,
                'name' => $user->name,
                'avatar' => $user->avatar,
                'country_code' => $user->country_code,
            ],
            'messages' => $messages,
        ]);
    }

    public function store(Request $request, User $user): JsonResponse
    {
        $me = $request->user();
        $this->assertAllowed($me, $user);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:500'],
        ]);

        $text = trim(preg_replace('/\s+/u', ' ', $data['body']));
        if ($text === '') {
            throw ValidationException::withMessages(['body' => ['Le message ne peut pas être vide.']]);
        }

        $msg = PrivateMessage::create([
            'sender_id' => $me->id,
            'recipient_id' => $user->id,
            'body' => $text,
        ]);

        return response()->json([
            'id' => $msg->id,
            'mine' => true,
            'body' => $msg->body,
            'at' => $msg->created_at?->toIso8601String(),
        ], 201);
    }

    private function assertAllowed(User $me, User $target): void
    {
        if ($me->is($target) || $target->is_bot || $target->is_guest) {
            throw ValidationException::withMessages(['user' => ['Conversation impossible avec ce compte.']]);
        }

        if ($this->blocks->either($me, $target)) {
            throw ValidationException::withMessages(['user' => ['Conversation bloquée entre vous et ce joueur.']]);
        }

        if (! $this->friends->areFriends($me, $target)) {
            throw ValidationException::withMessages(['user' => ['Vous devez être amis pour échanger des messages privés.']]);
        }
    }
}
