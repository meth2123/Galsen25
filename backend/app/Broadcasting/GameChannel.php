<?php

namespace App\Broadcasting;

use App\Models\GamePlayer;
use App\Models\User;

/** Canal de présence d'une partie : seuls les deux joueurs peuvent l'écouter. */
class GameChannel
{
    public function join(User $user, int $gameId): array|false
    {
        $isPlayer = GamePlayer::query()
            ->where('game_id', $gameId)
            ->where('user_id', $user->id)
            ->exists();

        return $isPlayer ? ['id' => $user->id, 'name' => $user->name] : false;
    }
}
