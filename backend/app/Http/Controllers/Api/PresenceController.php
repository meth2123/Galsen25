<?php

namespace App\Http\Controllers\Api;

use App\Actions\Game\CheckAbandonmentAction;
use App\Actions\Game\CheckTimeoutAction;
use App\Enums\Game\GameStatus;
use App\Enums\Game\TimeControl;
use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Services\Game\GameClockService;
use App\Services\Game\GameSessionMapper;
use App\Services\Game\PresenceService;
use App\Services\Game\ServerClock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PresenceController extends Controller
{
    /** Signe de vie : marque le joueur présent, constate un éventuel abandon ou temps écoulé, renvoie l'état de l'adversaire. */
    public function heartbeat(
        Request $request,
        Game $game,
        PresenceService $presence,
        CheckAbandonmentAction $abandon,
        CheckTimeoutAction $timeouts,
        GameSessionMapper $mapper,
        GameClockService $clock,
    ): JsonResponse {
        Gate::authorize('view', $game);

        $user = $request->user();

        if ($game->status !== GameStatus::FINISHED) {
            $presence->touch($game, $user);

            if ($game->time_control !== TimeControl::UNLIMITED
                && $clock->hasExpired($mapper->toSession($game)->clock, ServerClock::nowMs())) {
                $timeouts->execute($game, $user);
            }

            $abandon->execute($game->fresh(), $user);
        }

        $game = $game->fresh(['players.user']);

        return response()->json([
            'finished' => $game->status === GameStatus::FINISHED,
            'presence' => $presence->opponent($game, $user),
        ]);
    }
}
