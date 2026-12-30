<?php

namespace App\DTOs\Game;

final readonly class CaptureResult
{
    public function __construct(
        public CaptureOption $option,
        public Piece $capturedPiece,
    ) {}
}
