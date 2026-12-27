<?php

namespace App\Enums\Game;

enum TimeControl: string
{
    case FIVE_MINUTES = '5m';
    case TEN_MINUTES = '10m';
    case UNLIMITED = 'unlimited';

    public function initialMilliseconds(): ?int
    {
        return match ($this) {
            self::FIVE_MINUTES => 5 * 60 * 1000,
            self::TEN_MINUTES => 10 * 60 * 1000,
            self::UNLIMITED => null,
        };
    }
}
