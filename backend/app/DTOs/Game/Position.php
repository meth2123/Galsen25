<?php

namespace App\DTOs\Game;

final readonly class Position
{
    public function __construct(
        public int $row,
        public int $col,
    ) {}

    public function isInsideBoard(): bool
    {
        return $this->row >= 0 && $this->row < 5
            && $this->col >= 0 && $this->col < 5;
    }

    public function equals(Position $other): bool
    {
        return $this->row === $other->row && $this->col === $other->col;
    }

    public function toArray(): array
    {
        return ['row' => $this->row, 'col' => $this->col];
    }
}
