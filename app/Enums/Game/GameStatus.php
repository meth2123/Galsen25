<?php

namespace App\Enums\Game;

enum GameStatus: string
{
    case WAITING = 'waiting';
    case ACTIVE = 'active';
    case SURPLACE_WINDOW = 'surplace_window';
    case FINISHED = 'finished';
}
