<?php

namespace App\DTOs\Game;

use App\Enums\Game\GameResultReason;
use App\Enums\Game\PieceColor;

final readonly class GameResult
{
    public function __construct(
        public ?PieceColor $winner,   // null = match nul
        public GameResultReason $reason,
    ) {}

    public function isDraw(): bool
    {
        return $this->winner === null;
    }
}
