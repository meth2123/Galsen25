<?php

namespace App\Services\Admin;

use App\Enums\Game\GameMode;
use App\Enums\Game\GameStatus;
use App\Enums\Game\TimeControl;
use App\Models\Game;
use App\Models\RatingChange;
use Illuminate\Database\Eloquent\Builder;

/**
 * Anomalies repérées automatiquement :
 *  - bloquée : partie non terminée sans activité (2 h en partie chronométrée, 7 jours en temps illimité) ;
 *  - non comptée : partie classée terminée dont le classement n'a jamais été mis à jour.
 */
class AnomalyService
{
    public function stuck(): Builder
    {
        return Game::query()
            ->where('status', '!=', GameStatus::FINISHED->value)
            ->where(function ($q) {
                $q->where(fn ($w) => $w->where('time_control', '!=', TimeControl::UNLIMITED->value)->where('updated_at', '<', now()->subHours(2)))
                    ->orWhere(fn ($w) => $w->where('time_control', TimeControl::UNLIMITED->value)->where('updated_at', '<', now()->subDays(7)));
            });
    }

    public function unrated(): Builder
    {
        return Game::query()
            ->where('game_mode', GameMode::RANKED->value)
            ->where('status', GameStatus::FINISHED->value)
            ->whereNotIn('id', RatingChange::query()->select('game_id'));
    }

    /** @param int[] $counted identifiants des parties déjà comptabilisées */
    public function flags(Game $game, array $counted): array
    {
        $flags = [];

        if ($game->status !== GameStatus::FINISHED) {
            $limit = $game->time_control === TimeControl::UNLIMITED ? now()->subDays(7) : now()->subHours(2);

            if ($game->updated_at !== null && $game->updated_at->lt($limit)) {
                $flags[] = 'stuck';
            }
        }

        if ($game->game_mode === GameMode::RANKED && $game->status === GameStatus::FINISHED && ! in_array((int) $game->id, $counted, true)) {
            $flags[] = 'unrated';
        }

        return $flags;
    }
}
