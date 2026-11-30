<?php

namespace App\Services\Game;

use App\DTOs\Game\GameState;
use App\DTOs\Game\SurplaceResult;
use App\Enums\Game\GameStatus;
use App\Enums\Game\PieceColor;
use DomainException;

/**
 * Convention : la fenêtre s'ouvre APRÈS le changement de tour.
 * currentPlayer = l'adversaire (celui qui peut réclamer).
 * La liste des pièces éligibles est figée à l'ouverture : jamais recalculée.
 */
class SurplaceService
{
    public function __construct(
        private BoardManager $board,
        private CaptureService $captures,
    ) {}

    /** Pièces du joueur ayant au moins une capture (à calculer AVANT son coup). */
    public function findEligiblePieces(GameState $state, PieceColor $player): array
    {
        return array_keys($this->captures->findCapturingPieces($state, $player));
    }

    /**
     * Règle isolée pour être facile à modifier :
     * il y a faute si des pièces pouvaient capturer et que le joueur n'a capturé avec aucune.
     */
    public function isViolation(array $eligibleBefore, bool $capturedThisTurn): bool
    {
        return $eligibleBefore !== [] && ! $capturedThisTurn;
    }

    public function createSurplaceWindow(GameState $state, array $eligiblePieces): void
    {
        if ($eligiblePieces === []) {
            throw new DomainException('Aucune pièce éligible au surplace.');
        }

        $offender = null;

        foreach ($eligiblePieces as $pieceId) {
            $position = $this->board->findPiecePosition($state, $pieceId)
                ?? throw new DomainException("Pièce éligible introuvable : $pieceId.");

            $color = $this->board->getPieceAt($state, $position)->color;
            $offender ??= $color;

            if ($offender !== $color) {
                throw new DomainException('Les pièces éligibles doivent appartenir au même joueur.');
            }
        }

        $state->status = GameStatus::SURPLACE_WINDOW;
        $state->surplaceOptions = [
            'eligible' => array_values($eligiblePieces),
            'offender' => $offender->value,
        ];
    }

    public function canClaim(GameState $state, string $pieceId): bool
    {
        return $state->status === GameStatus::SURPLACE_WINDOW
            && in_array($pieceId, $state->surplaceOptions['eligible'] ?? [], true)
            && $this->board->findPiecePosition($state, $pieceId) !== null;
    }

    public function claim(GameState $state, string $pieceId, PieceColor $claimingPlayer): SurplaceResult
    {
        if (! $this->canClaim($state, $pieceId)) {
            throw new DomainException('Réclamation de surplace impossible.');
        }

        $offender = PieceColor::from($state->surplaceOptions['offender']);

        if ($claimingPlayer !== $offender->opponent()) {
            throw new DomainException("Seul l'adversaire peut réclamer le surplace.");
        }

        $position = $this->board->findPiecePosition($state, $pieceId);
        $piece = $this->board->removePiece($state, $position);

        $state->status = GameStatus::ACTIVE;
        $state->surplaceOptions = null;

        return new SurplaceResult($piece, $position, $claimingPlayer);
    }

    public function expireWindow(GameState $state): void
    {
        if ($state->status === GameStatus::SURPLACE_WINDOW) {
            $state->status = GameStatus::ACTIVE;
        }

        $state->surplaceOptions = null;
    }
}
