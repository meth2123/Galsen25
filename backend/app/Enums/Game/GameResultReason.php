<?php

namespace App\Enums\Game;

enum GameResultReason: string
{
    case ELIMINATION = 'elimination';
    case DRAW_ONE_EACH = 'draw_one_each';
    case DRAW_AGREEMENT = 'draw_agreement';
    case DRAW_REPETITION = 'draw_repetition';
    case TIMEOUT = 'timeout';
    case RESIGNATION = 'resignation';
    case ABANDONMENT = 'abandonment';
}
