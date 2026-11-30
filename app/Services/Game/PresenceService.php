<?php

namespace App\Services\Game;

use App\Enums\Game\GameStatus;
use App\Enums\Game\PieceColor;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\User;

/**
 * Présence des joueurs : chaque page de partie envoie un "signe de vie" (heartbeat) toutes les ~8 s.
 * En ligne = signe de vie récent. Au-delà du délai de reconnexion, l'absent perd la partie.
 * Les parties contre l'IA ne sont jamais suivies.
 */
class PresenceService
{
    public function reconnectSeconds(): int
    {
        return app(AppSettings::class)->reconnectSeconds();
    }

    public function onlineWindow(): int
    {
        return (int) config('galsen.online_window_seconds', 20);
    }

    public function touch(Game $game, User $user): void
    {
        GamePlayer::query()
            ->where('game_id', $game->id)
            ->where('user_id', $user->id)
            ->update(['last_seen_at' => now()]);
    }

    /** État de l'adversaire vu par $viewer. */
    public function opponent(Game $game, User $viewer): array
    {
        $reconnect = $this->reconnectSeconds();
        $row = $this->opponentRow($game, $viewer);

        if ($game->status === GameStatus::FINISHED || $game->ai_difficulty !== null || $row === null || $row->user->is_bot) {
            return ['tracked' => false, 'reconnect_seconds' => $reconnect];
        }

        $away = $this->awaySeconds($row);

        return [
            'tracked' => true,
            'online' => $away <= $this->onlineWindow(),
            'away_seconds' => $away,
            'reconnect_seconds' => $reconnect,
        ];
    }

    /** Couleur de l'adversaire s'il est absent depuis plus longtemps que le délai de reconnexion. */
    public function absentOpponentColor(Game $game, User $viewer): ?PieceColor
    {
        if ($game->status === GameStatus::FINISHED || $game->ai_difficulty !== null) {
            return null;
        }

        $row = $this->opponentRow($game, $viewer);

        if ($row === null || $row->user->is_bot) {
            return null;
        }

        return $this->awaySeconds($row) > $this->reconnectSeconds() ? $row->color : null;
    }

    public function isAbsent(int $gameId, PieceColor $color): bool
    {
        $row = GamePlayer::query()->where('game_id', $gameId)->where('color', $color->value)->first();

        return $row !== null && $this->awaySeconds($row) > $this->reconnectSeconds();
    }

    private function opponentRow(Game $game, User $viewer): ?GamePlayer
    {
        return GamePlayer::query()
            ->with('user')
            ->where('game_id', $game->id)
            ->where('user_id', '!=', $viewer->id)
            ->first();
    }

    private function awaySeconds(GamePlayer $row): int
    {
        // Pas de signe de vie enregistré (parties antérieures) : on ne punit personne.
        return $row->last_seen_at === null ? 0 : max(0, now()->timestamp - $row->last_seen_at->timestamp);
    }
}
