<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Game;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Reconnexion : GET /games/{id} renvoie l'état officiel complet ;
 * cette route renvoie en plus les événements manqués depuis une version donnée.
 */
class GameSyncController extends Controller
{
    public function events(Request $request, Game $game): JsonResponse
    {
        Gate::authorize('view', $game);

        $after = max(0, (int) $request->query('after_version', 0));

        return response()->json([
            'game_id' => $game->id,
            'current_version' => $game->version,
            'events' => $game->events()
                ->where('game_version', '>', $after)
                ->orderBy('id')
                ->get()
                ->map(fn ($e) => [
                    'version' => $e->game_version,
                    'type' => $e->event_type,
                    'payload' => $e->payload,
                ])->all(),
        ]);
    }
}
