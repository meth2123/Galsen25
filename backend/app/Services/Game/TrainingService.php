<?php

namespace App\Services\Game;

use App\Enums\Game\GameStatus;
use App\Models\Game;
use App\Models\GameEvent;
use App\Models\GameMove;
use Illuminate\Support\Facades\DB;

class TrainingService
{
    /** Instantané de la partie AVANT une action du joueur (appelé par GameActionRunner). */
    public function snapshot(Game $g): void
    {
        $times = [];
        foreach ($g->players as $p) {
            $times[$p->color->value] = $p->remaining_time_ms;
        }

        DB::table('game_snapshots')->insertOrIgnore([
            'game_id' => $g->id,
            'version' => (int) $g->version,
            'data' => json_encode([
                'board_state' => $g->board_state,
                'current_player_color' => $g->current_player_color->value,
                'status' => $g->status->value,
                'active_piece_id' => $g->active_piece_id,
                'capture_chain' => $g->capture_chain,
                'surplace_options' => $g->surplace_options,
                'position_counts' => $g->position_counts,
                'clock_active_color' => $g->clock_active_color?->value,
                'turn_started_at_ms' => $g->turn_started_at_ms,
                'times' => $times,
            ]),
            'created_at' => now(),
        ]);

        DB::table('game_snapshots')->where('game_id', $g->id)->where('version', '<=', (int) $g->version - 80)->delete();
    }

    public function undo(Game $game): bool
    {
        return DB::transaction(function () use ($game) {
            $g = Game::query()->with('players')->lockForUpdate()->findOrFail($game->id);

            if (! $g->training || $g->status === GameStatus::FINISHED) {
                return false;
            }

            $snap = DB::table('game_snapshots')->where('game_id', $g->id)
                ->where('version', '<', (int) $g->version)->orderByDesc('version')->first();

            if (! $snap) {
                return false;
            }

            $d = json_decode($snap->data, true);
            $at = (int) $snap->version;

            $g->forceFill([
                'board_state' => $d['board_state'],
                'current_player_color' => $d['current_player_color'],
                'status' => $d['status'],
                'active_piece_id' => $d['active_piece_id'],
                'capture_chain' => $d['capture_chain'],
                'surplace_options' => $d['surplace_options'],
                'position_counts' => $d['position_counts'],
                'clock_active_color' => $d['clock_active_color'],
                'turn_started_at_ms' => $d['turn_started_at_ms'] !== null ? ServerClock::nowMs() : null,
                'draw_offer_by' => null,
                'version' => (int) $g->version + 1,
            ])->save();

            foreach ($g->players as $p) {
                if (array_key_exists($p->color->value, $d['times'])) {
                    $p->remaining_time_ms = $d['times'][$p->color->value];
                    $p->save();
                }
            }

            GameEvent::query()->where('game_id', $g->id)->where('game_version', '>', $at)->delete();
            GameMove::query()->where('game_id', $g->id)->where('game_version', '>', $at)->delete();
            DB::table('game_snapshots')->where('game_id', $g->id)->where('version', '>=', $at)->delete();

            return true;
        });
    }
}
