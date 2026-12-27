<?php

namespace App\DTOs\Game;

final readonly class Move
{
    public function __construct(
        public Position $from,
        public Position $to,
        public ?string $pieceId = null,
    ) {}
}
