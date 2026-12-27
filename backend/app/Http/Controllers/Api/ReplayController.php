<?php

namespace App\Http\Controllers\Api;

use App\Enums\Game\GameStatus;
use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Services\Game\ReplayService;
use Illuminate\Http\JsonResponse;

class ReplayController extends Controller
{
    /** Public : seules les parties terminées se revoient. Les parties en cours restent privées. */
    public function show(Game $game, ReplayService $replay): JsonResponse
    {
        if ($game->status !== GameStatus::FINISHED) {
            return response()->json(['error' => 'La partie est encore en cours.'], 403);
        }

        return response()->json($replay->build($game));
    }
}
