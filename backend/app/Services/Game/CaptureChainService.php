<?php

namespace App\Services\Game;

use App\DTOs\Game\CaptureChainResult;
use App\DTOs\Game\CaptureOption;
use App\DTOs\Game\GameState;
use App\DTOs\Game\Move;
use DomainException;

class CaptureChainService
{
    public function __construct(
        private BoardManager $board,
        private CaptureService $captures,
    ) {}

    /** @return CaptureOption[] */
    public function getNextCaptures(GameState $state, string $pieceId): array
    {
        $position = $this->board->findPiecePosition($state, $pieceId);

        return $position === null
            ? []
            : $this->captures->getAvailableCaptures($state, $position);
    }

    public function canContinue(GameState $state, string $pieceId): bool
    {
        return $this->getNextCaptures($state, $pieceId) !== [];
    }

    /**
     * Exécute une capture (première ou suivante) et décide si la chaîne continue.
     *
     * $afterCapture(GameState, string $pieceId) est appelé entre la capture et le calcul
     * des continuations : la promotion (Phase 4) s'y branche, car le roi capture
     * avec d'autres règles que le pion.
     */
    public function continueChain(GameState $state, Move $move, ?callable $afterCapture = null): CaptureChainResult
    {
        $piece = $this->board->getPieceAt($state, $move->from)
            ?? throw new DomainException('Aucune pièce sur la case de départ.');

        if ($state->activePieceId !== null && $state->activePieceId !== $piece->id) {
            throw new DomainException('Seule la pièce active peut poursuivre la chaîne.');
        }

        $capture = $this->captures->executeCapture($state, $move);

        $state->activePieceId = $piece->id;
        $state->captureChain = [...($state->captureChain ?? []), [
            'piece_id' => $piece->id,
            'from' => $capture->option->from->toArray(),
            'captured' => $capture->option->captured->toArray(),
            'captured_piece_id' => $capture->option->capturedPieceId,
            'to' => $capture->option->to->toArray(),
        ]];

        if ($afterCapture !== null) {
            $afterCapture($state, $piece->id);
        }

        $next = $this->getNextCaptures($state, $piece->id);

        if ($next === []) {
            $this->finishChain($state);

            return new CaptureChainResult($capture, false, []);
        }

        return new CaptureChainResult($capture, true, $next);
    }

    public function finishChain(GameState $state): void
    {
        $state->activePieceId = null;
        $state->captureChain = null;
    }

    /**
     * Le joueur s'arrête volontairement alors qu'une continuation existe.
     * Termine la chaîne et renvoie l'id de la pièce "oubliée" (cible du surplace),
     * ou null s'il n'y avait aucune continuation.
     */
    public function stopChain(GameState $state): ?string
    {
        $pieceId = $state->activePieceId
            ?? throw new DomainException('Aucune chaîne de captures en cours.');

        $forgotten = $this->canContinue($state, $pieceId) ? $pieceId : null;

        $this->finishChain($state);

        return $forgotten;
    }
}
