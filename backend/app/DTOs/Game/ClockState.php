<?php

namespace App\DTOs\Game;

use App\Enums\Game\PieceColor;

final class ClockState
{
    public function __construct(
        public ?int $blackMs,
        public ?int $whiteMs,
        public ?PieceColor $active,
        public ?int $turnStartedAtMs,
    ) {}

    public function isUnlimited(): bool
    {
        return $this->blackMs === null;
    }
}
