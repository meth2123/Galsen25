<?php

namespace Tests\Unit\Game;

use App\DTOs\Game\GameState;
use App\DTOs\Game\Piece;
use App\Enums\Game\GameStatus;
use App\Enums\Game\PieceColor;
use App\Enums\Game\PieceType;

trait BuildsBoards
{
    protected function emptyState(PieceColor $current = PieceColor::BLACK): GameState
    {
        return new GameState(
            array_fill(0, 5, array_fill(0, 5, null)),
            $current,
            GameStatus::ACTIVE,
        );
    }

    protected function put(
        GameState $state,
        string $id,
        PieceColor $color,
        int $row,
        int $col,
        PieceType $type = PieceType::NORMAL,
    ): void {
        $state->board[$row][$col] = new Piece($id, $color, $type);
    }

    protected function keys(array $positions): array
    {
        $keys = array_map(fn ($p) => "{$p->row},{$p->col}", $positions);
        sort($keys);

        return $keys;
    }
}
