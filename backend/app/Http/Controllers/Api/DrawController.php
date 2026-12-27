<?php

namespace App\Http\Controllers\Api;

use App\Actions\Game\GameActionRunner;
use App\DTOs\Game\GameSession;
use App\DTOs\Game\MoveResult;
use App\Enums\Game\GameActionType;
use App\Enums\Game\GameStatus;
use App\Enums\Game\PieceColor;
use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Models\User;
use App\Services\Game\GameEngine;
use App\Services\Game\GamePresenter;
use App\Services\Game\GameSessionMapper;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DrawController extends Controller
{
    public function __construct(
        private GameActionRunner $runner,
        private GameEngine $engine,
        private GameSessionMapper $mapper,
        private GamePresenter $presenter,
    ) {}

    public function offer(Request $request, Game $game): JsonResponse
    {
        [$game, $color] = $this->context($request, $game);
        if ($err = $this->precheck($game)) {
            return $err;
        }
        if (self::activeOffer($game)) {
            return $this->fail("Une proposition est déjà en cours.");
        }
        if ($game->draw_declined_version !== null && (int) $game->draw_declined_version === (int) $game->version) {
            return $this->fail("Nul déjà refusé : jouez un coup avant de reproposer.");
        }

        Game::query()->whereKey($game->id)->update([
            'draw_offer_by' => $color->value,
            'draw_offer_version' => $game->version,
        ]);

        if ($game->ai_difficulty !== null) {
            if ($this->aiAccepts($game, $color)) {
                return $this->finish($game, $request->user(), (int) $game->version);
            }
            $this->clear($game, true);

            return $this->fail("L’IA refuse le nul.");
        }

        return response()->json(['status' => 'offered']);
    }

    public function accept(Request $request, Game $game): JsonResponse
    {
        [$game, $color] = $this->context($request, $game);
        if ($err = $this->precheck($game)) {
            return $err;
        }
        $offer = self::activeOffer($game);
        if (! $offer || $offer['by'] === $color->value) {
            return $this->fail("Aucune proposition à accepter.");
        }

        return $this->finish($game, $request->user(), (int) $game->draw_offer_version);
    }

    public function decline(Request $request, Game $game): JsonResponse
    {
        [$game, $color] = $this->context($request, $game);
        $offer = self::activeOffer($game);
        if (! $offer || $offer['by'] === $color->value) {
            return $this->fail("Aucune proposition à refuser.");
        }
        $this->clear($game, true);

        return response()->json(['status' => 'declined']);
    }

    public static function activeOffer(Game $game): ?array
    {
        return ($game->draw_offer_by && (int) $game->draw_offer_version === (int) $game->version)
            ? ['by' => $game->draw_offer_by]
            : null;
    }

    private function context(Request $request, Game $game): array
    {
        $game = $game->fresh('players');
        $color = $this->mapper->colorOf($game, $request->user());
        abort_if($color === null, 403, 'Vous ne participez pas à cette partie.');

        return [$game, $color];
    }

    private function precheck(Game $game): ?JsonResponse
    {
        if ($game->status === GameStatus::FINISHED) {
            return $this->fail("La partie est terminée.");
        }
        if ($game->tournament_id !== null) {
            return $this->fail("Le nul par accord n’existe pas en tournoi.");
        }

        return null;
    }

    private function clear(Game $game, bool $declined): void
    {
        $data = ['draw_offer_by' => null];
        if ($declined) {
            $data['draw_declined_version'] = $game->version;
        }
        Game::query()->whereKey($game->id)->update($data);
    }

    private function aiAccepts(Game $game, PieceColor $human): bool
    {
        $m = ['black' => 0, 'white' => 0];
        foreach ($game->board_state as $row) {
            foreach ($row as $p) {
                if ($p) {
                    $m[$p['color']] += $p['type'] === 'king' ? 3 : 1;
                }
            }
        }

        return $m[$human->opponent()->value] <= $m[$human->value];
    }

    private function finish(Game $game, User $user, int $offerVersion): JsonResponse
    {
        try {
            $this->runner->run($game, $user, GameActionType::DRAW, null,
                function (GameSession $s, PieceColor $c, int $now) use ($offerVersion) {
                    if ($s->state->version !== $offerVersion) {
                        throw new DomainException("La proposition a expiré.");
                    }
                    $r = $this->engine->agreeDraw($s, $now);

                    return new MoveResult(
                        accepted: true,
                        gameResult: $r,
                        version: $s->state->version,
                        events: [['type' => 'game_finished', 'winner' => null, 'reason' => $r->reason->value]],
                    );
                });
        } catch (DomainException $e) {
            return $this->fail($e->getMessage());
        }

        Game::query()->whereKey($game->id)->update(['draw_offer_by' => null]);

        return response()->json(['status' => 'draw', 'state' => $this->presenter->state($game, $user)]);
    }

    private function fail(string $msg): JsonResponse
    {
        return response()->json(['accepted' => false, 'error' => $msg], 422);
    }
}
