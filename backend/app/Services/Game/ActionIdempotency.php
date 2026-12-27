<?php

namespace App\Services\Game;

use App\Models\Game;
use App\Models\GameActionRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Une même action (action_id) n'est jamais exécutée deux fois :
 * le rejeu renvoie la réponse d'origine. Le verrou de la partie sérialise les requêtes simultanées.
 */
class ActionIdempotency
{
    /** @param callable(): array{0:int,1:array} $callback  renvoie [status, body] */
    public function run(Game $game, User $user, string $actionId, callable $callback): array
    {
        return DB::transaction(function () use ($game, $user, $actionId, $callback) {
            Game::query()->lockForUpdate()->findOrFail($game->getKey());

            $existing = GameActionRequest::query()
                ->where('game_id', $game->getKey())
                ->where('action_id', $actionId)
                ->first();

            if ($existing !== null) {
                if ((int) $existing->user_id !== (int) $user->id) {
                    throw new AuthorizationException('Identifiant d\'action déjà utilisé.');
                }

                return [$existing->status_code, $existing->response + ['replayed' => true]];
            }

            [$status, $body] = $callback();

            GameActionRequest::create([
                'game_id' => $game->getKey(),
                'user_id' => $user->id,
                'action_id' => $actionId,
                'status_code' => $status,
                'response' => $body,
            ]);

            return [$status, $body];
        }, 5);
    }
}
