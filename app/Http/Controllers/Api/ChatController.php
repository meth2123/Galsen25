<?php

namespace App\Http\Controllers\Api;

use App\Events\Game\ChatMessagePosted;
use App\Http\Controllers\Controller;
use App\Models\ChatMessage;
use App\Models\ChatReport;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\User;
use App\Services\Game\ChatModerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ChatController extends Controller
{
    public function __construct(private ChatModerator $moderator) {}

    public function index(Request $request, Game $game): JsonResponse
    {
        Gate::authorize('view', $game);

        $me = $request->user();
        $opp = $this->opponent($game, $me);
        $available = $this->available($game, $opp);
        $enabledMe = (bool) $me->chat_enabled;

        $messages = [];

        if ($available && $enabledMe) {
            $messages = ChatMessage::query()
                ->with('user:id,name')
                ->where('game_id', $game->id)
                ->where('id', '>', max(0, (int) $request->query('after', 0)))
                ->orderByDesc('id')
                ->limit(50)
                ->get()
                ->reverse()
                ->values()
                ->map(fn (ChatMessage $m) => $this->present($m))
                ->all();
        }

        return response()->json([
            'available' => $available,
            'enabled_me' => $enabledMe,
            'enabled_opponent' => $opp ? (bool) $opp->chat_enabled : false,
            'messages' => $messages,
        ]);
    }

    public function store(Request $request, Game $game): JsonResponse
    {
        Gate::authorize('view', $game);

        $me = $request->user();
        $opp = $this->opponent($game, $me);

        if (! $this->available($game, $opp)) {
            return response()->json(['error' => "Le chat n'est pas disponible dans cette partie."], 422);
        }

        if (! $me->chat_enabled) {
            return response()->json(['error' => 'Vous avez désactivé le chat.'], 422);
        }

        if (! $opp->chat_enabled) {
            return response()->json(['error' => 'Votre adversaire a désactivé le chat.'], 422);
        }

        $data = $request->validate(['body' => ['required', 'string', 'max:1000']]);

        [$body, $error] = $this->moderator->check($data['body']);

        if ($error !== null) {
            return response()->json(['error' => $error], 422);
        }

        $last = ChatMessage::query()
            ->where('game_id', $game->id)
            ->where('user_id', $me->id)
            ->latest('id')
            ->first();

        if ($last !== null && $last->created_at->gt(now()->subSecond())) {
            return response()->json(['error' => 'Doucement : un message par seconde.'], 429);
        }

        $message = ChatMessage::create(['game_id' => $game->id, 'user_id' => $me->id, 'body' => $body]);
        $message->load('user:id,name');

        $payload = $this->present($message);
        ChatMessagePosted::dispatch($game->id, $payload);

        return response()->json($payload, 201);
    }

    public function report(Request $request, Game $game, ChatMessage $message): JsonResponse
    {
        Gate::authorize('view', $game);

        abort_unless((int) $message->game_id === (int) $game->id, 404);

        $me = $request->user();

        if ((int) $message->user_id === (int) $me->id) {
            return response()->json(['error' => 'Vous ne pouvez pas signaler votre propre message.'], 422);
        }

        ChatReport::firstOrCreate(['message_id' => $message->id, 'reporter_id' => $me->id]);

        return response()->json(['ok' => true]);
    }

    private function opponent(Game $game, User $me): ?User
    {
        return GamePlayer::query()
            ->with('user')
            ->where('game_id', $game->id)
            ->where('user_id', '!=', $me->id)
            ->first()?->user;
    }

    private function available(Game $game, ?User $opp): bool
    {
        $me = request()->user();

        return $game->ai_difficulty === null && $opp !== null && ! $opp->is_bot
            && ! ($me && app(\App\Services\Game\BlockService::class)->either($me, $opp));
    }

    private function present(ChatMessage $m): array
    {
        return [
            'id' => $m->id,
            'user_id' => $m->user_id,
            'name' => $m->user?->name,
            'body' => $m->body,
            'at' => $m->created_at?->toIso8601String(),
        ];
    }
}
