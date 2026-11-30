<?php

namespace App\DTOs\Game;

use App\Enums\Game\PieceColor;
use App\Enums\Game\PieceType;

final readonly class Piece
{
    public function __construct(
        public string $id,
        public PieceColor $color,
        public PieceType $type,
    ) {}

    public function isKing(): bool
    {
        return $this->type === PieceType::KING;
    }

    /** La promotion modifie le type de la pièce existante (même id). */
    public function promoted(): self
    {
        return new self($this->id, $this->color, PieceType::KING);
    }
}
