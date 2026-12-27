<?php

namespace App\Services\Game;

use App\DTOs\Game\CaptureOption;
use App\DTOs\Game\CaptureResult;
use App\DTOs\Game\GameState;
use App\DTOs\Game\Move;
use App\DTOs\Game\Position;
use App\DTOs\Game\ValidationResult;
use App\Enums\Game\GameStatus;
use App\Enums\Game\PieceColor;
use DomainException;

class CaptureService
{
    private const KING_DIRECTIONS = [[1, 0], [-1, 0], [0, 1], [0, -1]];

    public function __construct(private BoardManager $board) {}

    /**
     * Pièce normale : saute une pièce adverse adjacente (avant, gauche, droite)
     * et atterrit juste derrière. Jamais en arrière, jamais en diagonale.
     * @return CaptureOption[]
     */
    public function getNormalCaptures(GameState $state, Position $position): array
    {
        $piece = $this->board->getPieceAt($state, $position);

        if ($piece === null || $piece->isKing()) {
            return [];
        }

        $directions = [[$piece->color->forwardStep(), 0], [0, -1], [0, 1]];
        $options = [];

        foreach ($directions as [$dr, $dc]) {
            $over = new Position($position->row + $dr, $position->col + $dc);
            $land = new Position($position->row + 2 * $dr, $position->col + 2 * $dc);

            if (! $over->isInsideBoard() || ! $land->isInsideBoard()) {
                continue;
            }

            $target = $this->board->getPieceAt($state, $over);

            if ($target === null || $target->color === $piece->color) {
                continue;
            }

            if (! $this->board->isEmpty($state, $land)) {
                continue;
            }

            $options[] = new CaptureOption($piece->id, $position, $over, $target->id, $land);
        }

        return $options;
    }

    /**
     * Roi : quatre directions. Il avance sur les cases vides, rencontre une pièce adverse,
     * puis peut atterrir sur n'importe quelle case libre derrière elle (même direction).
     * @return CaptureOption[]
     */
    public function getKingCaptures(GameState $state, Position $position): array
    {
        $piece = $this->board->getPieceAt($state, $position);

        if ($piece === null || ! $piece->isKing()) {
            return [];
        }

        $options = [];

        foreach (self::KING_DIRECTIONS as [$dr, $dc]) {
            $r = $position->row + $dr;
            $c = $position->col + $dc;

            while (($p = new Position($r, $c))->isInsideBoard() && $this->board->isEmpty($state, $p)) {
                $r += $dr;
                $c += $dc;
            }

            $over = new Position($r, $c);

            if (! $over->isInsideBoard()) {
                continue;
            }

            $target = $this->board->getPieceAt($state, $over);

            if ($target === null || $target->color === $piece->color) {
                continue;
            }

            $r += $dr;
            $c += $dc;

            while (($p = new Position($r, $c))->isInsideBoard() && $this->board->isEmpty($state, $p)) {
                $options[] = new CaptureOption($piece->id, $position, $over, $target->id, $p);
                $r += $dr;
                $c += $dc;
            }
        }

        return $options;
    }

    /** @return CaptureOption[] */
    public function getAvailableCaptures(GameState $state, Position $position): array
    {
        $piece = $this->board->getPieceAt($state, $position);

        if ($piece === null) {
            return [];
        }

        $options = $piece->isKing()
            ? $this->getKingCaptures($state, $position)
            : $this->getNormalCaptures($state, $position);

        return $this->withoutReversal($state, $piece->id, $options);
    }

    /** Dans une chaîne, le pion actif ne peut pas repartir dans la direction opposée à sa dernière prise. */
    private function withoutReversal(GameState $state, string $pieceId, array $options): array
    {
        $chain = $state->captureChain ?? [];

        if ($state->activePieceId !== $pieceId || $chain === []) {
            return $options;
        }

        $last = $chain[array_key_last($chain)];
        $lr = ($last['to']['row'] <=> $last['from']['row']);
        $lc = ($last['to']['col'] <=> $last['from']['col']);

        return array_values(array_filter($options, fn (CaptureOption $o) =>
            ! (($o->to->row <=> $o->from->row) === -$lr && ($o->to->col <=> $o->from->col) === -$lc)));
    }

    /** Pour les simulations hors moteur (puzzles) : enregistre une prise comme le fait CaptureChainService. */
    public function recordStep(GameState $state, CaptureOption $o): void
    {
        $state->activePieceId = $o->pieceId;
        $state->captureChain = [...($state->captureChain ?? []), [
            'piece_id' => $o->pieceId, 'from' => $o->from->toArray(), 'to' => $o->to->toArray(),
        ]];
    }

    /**
     * Toutes les pièces d'un joueur qui ont au moins une capture.
     * Sert au surplace (Phase 4).
     * @return array<string, CaptureOption[]>  pieceId => captures
     */
    public function findCapturingPieces(GameState $state, PieceColor $color): array
    {
        $result = [];

        foreach ($state->board as $r => $row) {
            foreach ($row as $c => $piece) {
                if ($piece === null || $piece->color !== $color) {
                    continue;
                }

                $captures = $this->getAvailableCaptures($state, new Position($r, $c));

                if ($captures !== []) {
                    $result[$piece->id] = $captures;
                }
            }
        }

        return $result;
    }

    /** Retrouve la capture correspondante : le serveur ne croit jamais le client. */
    public function findOption(GameState $state, Move $move): ?CaptureOption
    {
        if (! $move->from->isInsideBoard() || ! $move->to->isInsideBoard()) {
            return null;
        }

        foreach ($this->getAvailableCaptures($state, $move->from) as $option) {
            if ($option->to->equals($move->to)
                && ($move->pieceId === null || $move->pieceId === $option->pieceId)) {
                return $option;
            }
        }

        return null;
    }

    public function validateCapture(GameState $state, Move $move, PieceColor $player): ValidationResult
    {
        if ($state->status !== GameStatus::ACTIVE) {
            return ValidationResult::fail("La partie n'accepte pas de capture maintenant.");
        }

        if ($state->currentPlayer !== $player) {
            return ValidationResult::fail("Ce n'est pas votre tour.");
        }

        if (! $move->from->isInsideBoard() || ! $move->to->isInsideBoard()) {
            return ValidationResult::fail('Position hors du plateau.');
        }

        $piece = $this->board->getPieceAt($state, $move->from);

        if ($piece === null || $piece->color !== $player) {
            return ValidationResult::fail('Aucune de vos pièces sur la case de départ.');
        }

        if ($state->activePieceId !== null && $state->activePieceId !== $piece->id) {
            return ValidationResult::fail('Seule la pièce active peut poursuivre la chaîne.');
        }

        if ($this->findOption($state, $move) === null) {
            return ValidationResult::fail('Capture illégale.');
        }

        return ValidationResult::ok();
    }

    /**
     * Exécute UNE capture (une seule pièce retirée).
     * Ne gère ni le tour, ni la promotion, ni la chaîne.
     */
    public function executeCapture(GameState $state, Move $move): CaptureResult
    {
        $option = $this->findOption($state, $move)
            ?? throw new DomainException('Capture illégale.');

        $captured = $this->board->removePiece($state, $option->captured);
        $this->board->movePiece($state, $option->from, $option->to);

        return new CaptureResult($option, $captured);
    }
}
