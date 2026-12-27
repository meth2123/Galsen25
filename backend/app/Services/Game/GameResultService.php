<?php

namespace App\Services\Game;

use App\DTOs\Game\GameResult;
use App\DTOs\Game\GameState;
use App\Enums\Game\GameResultReason;
use App\Enums\Game\GameStatus;
use App\Enums\Game\PieceColor;
use DomainException;
use LogicException;

class GameResultService
{
    public function __construct(
        private BoardManager $board,
        private MovementGenerator $movement,
        private CaptureService $captures,
    ) {}

    /**
     * Priorité : élimination d'abord, nul ensuite.
     * $nextToMove : joueur qui aura la main après l'action. Sert à différer le nul s'il peut capturer.
     */
    public function checkGameResult(GameState $state, ?PieceColor $nextToMove = null): ?GameResult
    {
        return $this->checkElimination($state) ?? $this->checkDraw($state, $nextToMove);
    }

    /** Zéro pièce = défaite (le dernier roi peut être capturé). */
    public function checkElimination(GameState $state): ?GameResult
    {
        foreach (PieceColor::cases() as $color) {
            if ($this->board->countPieces($state, $color) === 0) {
                return new GameResult($color->opponent(), GameResultReason::ELIMINATION);
            }
        }

        return null;
    }

    /**
     * Nul : exactement une pièce de chaque côté, sauf si le joueur qui doit jouer peut capturer
     * (il peut encore gagner : la partie continue).
     */
    public function checkDraw(GameState $state, ?PieceColor $nextToMove = null): ?GameResult
    {
        if ($this->board->countPieces($state, PieceColor::BLACK) !== 1
            || $this->board->countPieces($state, PieceColor::WHITE) !== 1) {
            return null;
        }

        if ($nextToMove !== null && $this->captures->findCapturingPieces($state, $nextToMove) !== []) {
            return null;
        }

        return new GameResult(null, GameResultReason::DRAW_ONE_EACH);
    }

    public function resignation(PieceColor $resigning): GameResult
    {
        return new GameResult($resigning->opponent(), GameResultReason::RESIGNATION);
    }

    /** Temps à zéro = défaite immédiate. */
    public function timeout(PieceColor $expired): GameResult
    {
        return new GameResult($expired->opponent(), GameResultReason::TIMEOUT);
    }

    /** Déconnexion prolongée : victoire de l'adversaire de l'absent. */
    public function abandonment(PieceColor $absent): GameResult
    {
        return new GameResult($absent->opponent(), GameResultReason::ABANDONMENT);
    }

    public function finish(GameState $state, GameResult $result): void
    {
        if ($state->status === GameStatus::FINISHED) {
            throw new DomainException('La partie est déjà terminée.');
        }

        $state->status = GameStatus::FINISHED;
        $state->activePieceId = null;
        $state->captureChain = null;
        $state->surplaceOptions = null;
    }

    /**
     * Garde-fou : "aucun coup légal" est censé être impossible.
     * Si cela arrive, c'est un bug du moteur ou une règle manquante : on l'annonce.
     */
    public function assertHasLegalAction(GameState $state): void
    {
        $player = $state->currentPlayer;

        if ($this->captures->findCapturingPieces($state, $player) !== []) {
            return;
        }

        if ($this->movement->getAllMoves($state, $player) !== []) {
            return;
        }

        throw new LogicException("Position incohérente : {$player->value} n'a aucune action légale.");
    }
}
