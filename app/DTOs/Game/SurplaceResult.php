<?php

namespace App\DTOs\Game;

use App\Enums\Game\PieceColor;

final readonly class SurplaceResult
{
    public function __construct(
        public Piece $removedPiece,
        public Position $position,
        public PieceColor $claimedBy,
    ) {}
}
