<?php

namespace App\Http\Controllers\Api;

use App\Actions\Game\CheckTimeoutAction;
use App\Actions\Game\StartGameAction;
use App\Enums\Game\GameMode;
use App\Enums\Game\GameStatus;
use App\Enums\Game\TimeControl;
use App\Http\Controllers\Controller;
use App\Http\Requests\Game\StoreGameRequest;
use App\Models\Game;
use App\Models\User;
use App\Services\AI\AiTurnRunner;
use App\Services\Game\GameClockService;
use App\Services\Game\GamePresenter;
use App\Services\Game\GameSessionMapper;
use App\Services\Game\ServerClock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class GameController extends Controller
{
    public function __construct(private GamePresenter $presenter) {}

    public function store(StoreGameRequest $request, StartGameAction $start): JsonResponse
    {
        $user = $request->user();

        if ($request->input('game_mode') === 'ranked' && $user->email_verified_at === null) {
            return response()->json(['error' => 'Vérifiez d’abord votre adresse e-mail pour jouer en classé.', 'email_unverified' => true], 403);
        }
        $opponent = User::findOrFail($request->integer('opponent_id'));

        if ($opponent->is_bot) {
            throw ValidationException::withMessages([
                'opponent_id' => ["Pour jouer contre l'IA, utilisez /api/ai/games."],
            ]);
        }

        $mode = GameMode::from($request->input('game_mode'));
        $timeControl = TimeControl::from($request->input('time_control'));

        // Classé : couleurs toujours tirées au sort. Non classé : le créateur peut choisir.
        $choice = $mode === GameMode::RANKED ? 'random' : ($request->input('color') ?? 'random');
        if ($choice === 'random') {
            $choice = random_int(0, 1) === 1 ? 'black' : 'white';
        }

        [$black, $white] = $choice === 'black' ? [$user, $opponent] : [$opponent, $user];

        $game = $start->execute($black, $white, $mode, $timeControl);

        return response()->json($this->presenter->state($game, $user), 201);
    }

    public function show(
        Request $request,
        Game $game,
        CheckTimeoutAction $timeouts,
        GameSessionMapper $mapper,
        GameClockService $clock,
        AiTurnRunner $ai,
    ): JsonResponse {
        Gate::authorize('view', $game);

        // Lecture seule tant que le temps n'est pas écoulé : pas de transaction inutile.
        if ($game->status !== GameStatus::FINISHED
            && $game->time_control !== TimeControl::UNLIMITED
            && $clock->hasExpired($mapper->toSession($game)->clock, ServerClock::nowMs())) {
            $timeouts->execute($game, $request->user());
        }

        // Partie contre l'IA restée bloquée (erreur serveur, par exemple) : le robot reprend la main.
        if ($game->ai_difficulty !== null) {
            $ai->run($game);
        }

        return response()->json($this->presenter->state($game, $request->user()));
    }

    public function history(Game $game): JsonResponse
    {
        Gate::authorize('view', $game);

        return response()->json($this->presenter->history($game));
    }

    public function legalActions(Request $request, Game $game): JsonResponse
    {
        Gate::authorize('view', $game);

        return response()->json(['actions' => $this->presenter->legalActions($game, $request->user())]);
    }
}
