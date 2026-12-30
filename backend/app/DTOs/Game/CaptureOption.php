<?php

namespace App\DTOs\Game;

final readonly class CaptureOption
{
    public function __construct(
        public string $pieceId,
        public Position $from,
        public Position $captured,
        public string $capturedPieceId,
        public Position $to,
    ) {}

    public function toMove(): Move
    {
        return new Move($this->from, $this->to, $this->pieceId);
    }
}
