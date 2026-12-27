<?php

namespace App\Enums\Game;

enum GameActionType: string
{
    case MOVE = 'move';
    case CAPTURE = 'capture';
    case PROMOTION = 'promotion';
    case SURPLACE = 'surplace';
    case END_CHAIN = 'end_chain';
    case RESIGN = 'resign';
    case DRAW = 'draw';
    case TIMEOUT = 'timeout';
    case ABANDON = 'abandon';
}
