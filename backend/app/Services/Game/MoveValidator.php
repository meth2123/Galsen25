<?php

namespace App\Services\Game;

use App\DTOs\Game\GameState;
use App\DTOs\Game\Move;
use App\DTOs\Game\Piece;
use App\DTOs\Game\Position;
use App\DTOs\Game\ValidationResult;
use App\Enums\Game\GameStatus;
use App\Enums\Game\PieceColor;

/**
 * Valide les déplacements SIMPLES (sans capture).
 * Les captures et chaînes sont validées en Phase 3.
 * La version et le chronomètre sont vérifiés par GameEngine (Phase 5).
 */
class MoveValidator
{
    public function __construct(
        private BoardManager $board,
        private MovementGenerator $generator,
    ) {}

    public function validateMove(GameState $state, Move $move, PieceColor $player): ValidationResult
    {
        if ($state->status !== GameStatus::ACTIVE) {
            return ValidationResult::fail('La partie n\'accepte pas de déplacement maintenant.');
        }

        if ($state->currentPlayer !== $player) {
            return ValidationResult::fail('Ce n\'est pas votre tour.');
        }

        if (! $this->isInsideBoard($move->from) || ! $this->isInsideBoard($move->to)) {
            return ValidationResult::fail('Position hors du plateau.');
        }

        if (! $this->isOwnPiece($state, $move->from, $player)) {
            return ValidationResult::fail('Aucune de vos pièces sur la case de départ.');
        }

        $piece = $this->board->getPieceAt($state, $move->from);

        if ($move->pieceId !== null && $move->pieceId !== $piece->id) {
            return ValidationResult::fail('Identifiant de pièce incohérent.');
        }

        if ($state->activePieceId !== null) {
            return ValidationResult::fail('Une chaîne de captures doit être poursuivie.');
        }

        if (! $this->isDestinationEmpty($state, $move->to)) {
            return ValidationResult::fail('La case d\'arrivée est occupée.');
        }

        if (! $this->isCorrectDirection($piece, $move->from, $move->to)) {
            return ValidationResult::fail('Direction interdite pour cette pièce.');
        }

        if (! $this->isPathClear($state, $move->from, $move->to)) {
            return ValidationResult::fail('Le chemin est bloqué.');
        }

        // Dernier filet de sécurité : le générateur fait foi.
        foreach ($this->generator->getMoves($state, $move->from) as $legal) {
            if ($legal->equals($move->to)) {
                return ValidationResult::ok();
            }
        }

        return ValidationResult::fail('Déplacement illégal.');
    }

    public function isInsideBoard(Position $position): bool
    {
        return $position->isInsideBoard();
    }

    public function isPathClear(GameState $state, Position $from, Position $to): bool
    {
        $dr = $to->row <=> $from->row;
        $dc = $to->col <=> $from->col;

        $r = $from->row + $dr;
        $c = $from->col + $dc;

        while ($r !== $to->row || $c !== $to->col) {
            if (! $this->board->isEmpty($state, new Position($r, $c))) {
                return false;
            }
            $r += $dr;
            $c += $dc;
        }

        return true;
    }

    public function isCorrectDirection(Piece $piece, Position $from, Position $to): bool
    {
        $dRow = $to->row - $from->row;
        $dCol = $to->col - $from->col;

        if ($dRow === 0 && $dCol === 0) {
            return false;
        }

        if ($piece->isKing()) {
            return $dRow === 0 || $dCol === 0; // ligne ou colonne, pas de diagonale
        }

        $forward = $piece->color->forwardStep();

        return ($dRow === $forward && $dCol === 0)
            || ($dRow === 0 && abs($dCol) === 1);
    }

    public function isDestinationEmpty(GameState $state, Position $position): bool
    {
        return $position->isInsideBoard() && $this->board->isEmpty($state, $position);
    }

    public function isOwnPiece(GameState $state, Position $position, PieceColor $player): bool
    {
        if (! $position->isInsideBoard()) {
            return false;
        }

        $piece = $this->board->getPieceAt($state, $position);

        return $piece !== null && $piece->color === $player;
    }
}
