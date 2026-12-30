<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Game\BoardManager;
use App\Services\Game\GameSessionMapper;
use Illuminate\Http\JsonResponse;

class MetaController extends Controller
{
    /** Disposition de départ officielle, lue dans le moteur (jamais recopiée côté client). */
    public function initialBoard(BoardManager $boards, GameSessionMapper $mapper): JsonResponse
    {
        return response()->json(['board' => $mapper->boardToArray($boards->createInitialBoard())]);
    }
}
