<?php

namespace App\Enums\Game;

enum PieceColor: string
{
    case BLACK = 'black';
    case WHITE = 'white';

    public function opponent(): self
    {
        return $this === self::BLACK ? self::WHITE : self::BLACK;
    }

    /** Sens "avant" : noir descend (row+1), blanc monte (row-1). */
    public function forwardStep(): int
    {
        return $this === self::BLACK ? 1 : -1;
    }

    /** Dernière ligne adverse (promotion). */
    public function promotionRow(): int
    {
        return $this === self::BLACK ? 4 : 0;
    }
}
