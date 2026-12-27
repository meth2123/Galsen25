<?php

namespace App\Http\Controllers\Api;

use App\Actions\Game\ClaimSurplaceAction;
use App\Actions\Game\EndChainAction;
use App\Actions\Game\PlayMoveAction;
use App\Actions\Game\ResignGameAction;
use App\DTOs\Game\Move;
use App\DTOs\Game\Position;
use App\Http\Controllers\Controller;
use App\Http\Requests\Game\EndChainRequest;
use App\Http\Requests\Game\MoveRequest;
use App\Http\Requests\Game\ResignRequest;
use App\Http\Requests\Game\SurplaceRequest;
use App\Models\Game;
use App\Services\AI\AiTurnRunner;
use App\Services\Game\ActionIdempotency;
use App\Services\Game\GamePresenter;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GameActionController extends Controller
{
    public function __construct(
        private ActionIdempotency $idempotency,
        private GamePresenter $presenter,
        private AiTurnRunner $aiTurns,
    ) {}

    public function move(MoveRequest $request, Game $game, PlayMoveAction $action): JsonResponse
    {
        $user = $request->user();
        $move = new Move(
            new Position($request->integer('from.row'), $request->integer('from.col')),
            new Position($request->integer('to.row'), $request->integer('to.col')),
            $request->input('piece_id'),
        );

        return $this->handle($request, $game, fn () => $action->execute($game, $user, $move, $request->integer('version')));
    }

    public function surplace(SurplaceRequest $request, Game $game, ClaimSurplaceAction $action): JsonResponse
    {
        $user = $request->user();

        return $this->handle($request, $game, fn () => $action->execute(
            $game, $user, (string) $request->input('piece_id'), $request->integer('version')
        ));
    }

    public function endChain(EndChainRequest $request, Game $game, EndChainAction $action): JsonResponse
    {
        $user = $request->user();

        return $this->handle($request, $game, fn () => $action->execute($game, $user, $request->integer('version')));
    }

    public function resign(ResignRequest $request, Game $game, ResignGameAction $action): JsonResponse
    {
        $user = $request->user();

        return $this->handle($request, $game, fn () => $action->execute($game, $user));
    }

    private function handle(Request $request, Game $game, callable $callback): JsonResponse
    {
        $user = $request->user();

        [$status, $body] = $this->idempotency->run(
            $game, $user, (string) $request->input('action_id'),
            function () use ($callback, $game, $user) {
                try {
                    return $this->presenter->actionResponse($callback(), $game, $user);
                } catch (DomainException $e) {
                    return [422, ['accepted' => false, 'error' => $e->getMessage()]];
                }
            },
        );

        // Partie contre l'IA : après l'action humaine acceptée, le robot répond (hors transaction du joueur).
        // Un rejeu (replayed) ne relance jamais l'IA.
        if ($status === 200 && empty($body['replayed']) && $game->ai_difficulty !== null) {
            $this->aiTurns->run($game);
            $body['state'] = $this->presenter->state($game, $user);
        }

        return response()->json($body, $status);
    }
}
