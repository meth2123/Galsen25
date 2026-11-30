<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Services\Game\GamePresenter;
use App\Services\Tournament\SpectateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SpectateController extends Controller
{
    /** État public de la partie (le jeu de dames n'a aucune information cachée) + événements depuis une version. */
    public function show(Request $request, Game $game, SpectateService $spectate, GamePresenter $presenter): JsonResponse
    {
        if (! $spectate->canSpectate($game, $request->user('sanctum'))) {
            return response()->json(['error' => 'Cette partie ne peut pas être suivie.'], 404);
        }

        $after = max(0, (int) $request->query('after', 0));

        return response()->json([
            'state' => $presenter->spectatorState($game),
            'events' => $game->events()->where('game_version', '>', $after)->orderBy('id')->get()->map(fn ($e) => [
                'version' => $e->game_version, 'type' => $e->event_type, 'payload' => $e->payload,
            ])->values(),
        ]);
    }

    public function live(Request $request, SpectateService $spectate): JsonResponse
    {
        return response()->json(['games' => $spectate->live($request->user('sanctum'))]);
    }
}
