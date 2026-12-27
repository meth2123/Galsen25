<?php

namespace App\Services\Game;

use App\DTOs\Game\GameSession;
use App\DTOs\Game\Piece;
use App\Enums\Game\PieceColor;

class GameStateSerializer
{
    public function __construct(private GameClockService $clock) {}

    public function toArray(GameSession $session, int $nowMs): array
    {
        $state = $session->state;

        $board = array_map(
            fn (array $row) => array_map(
                fn (?Piece $p) => $p === null ? null : [
                    'id' => $p->id,
                    'color' => $p->color->value,
                    'type' => $p->type->value,
                ],
                $row
            ),
            $state->board
        );

        return [
            'game_mode' => $session->mode->value,
            'time_control' => $session->timeControl->value,
            'version' => $state->version,
            'status' => $state->status->value,
            'current_player' => $state->currentPlayer->value,
            'board' => $board,
            'active_piece_id' => $state->activePieceId,
            'capture_chain' => $state->captureChain,
            'surplace' => $state->surplaceOptions,
            'clock' => [
                'black_ms' => $this->clock->getRemainingTime($session->clock, PieceColor::BLACK, $nowMs),
                'white_ms' => $this->clock->getRemainingTime($session->clock, PieceColor::WHITE, $nowMs),
                'active' => $session->clock->active?->value,
            ],
            'result' => $session->result === null ? null : [
                'winner' => $session->result->winner?->value,
                'reason' => $session->result->reason->value,
            ],
        ];
    }
}
