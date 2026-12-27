<?php

namespace App\Services\Game;

use App\DTOs\Game\GameState;
use App\DTOs\Game\Position;

class MovementGenerator
{
    private const KING_DIRECTIONS = [[1, 0], [-1, 0], [0, 1], [0, -1]];

    public function __construct(private BoardManager $board) {}

    /** @return Position[] */
    public function getMoves(GameState $state, Position $position): array
    {
        $piece = $this->board->getPieceAt($state, $position);

        if ($piece === null) {
            return [];
        }

        return $piece->isKing()
            ? $this->getKingMoves($state, $position)
            : $this->getNormalMoves($state, $position);
    }

    /**
     * Pièce normale : avant, gauche, droite (une case). Jamais en arrière ni en diagonale.
     * @return Position[]
     */
    public function getNormalMoves(GameState $state, Position $position): array
    {
        $piece = $this->board->getPieceAt($state, $position);

        if ($piece === null) {
            return [];
        }

        $candidates = [
            new Position($position->row + $piece->color->forwardStep(), $position->col),
            new Position($position->row, $position->col - 1),
            new Position($position->row, $position->col + 1),
        ];

        return array_values(array_filter(
            $candidates,
            fn (Position $p) => $p->isInsideBoard() && $this->board->isEmpty($state, $p)
        ));
    }

    /**
     * Roi : lignes et colonnes, dans les deux sens, jusqu'à un obstacle ou au bord.
     * @return Position[]
     */
    public function getKingMoves(GameState $state, Position $position): array
    {
        $moves = [];

        foreach (self::KING_DIRECTIONS as [$dr, $dc]) {
            $r = $position->row + $dr;
            $c = $position->col + $dc;

            while (true) {
                $p = new Position($r, $c);
                if (! $p->isInsideBoard() || ! $this->board->isEmpty($state, $p)) {
                    break;
                }
                $moves[] = $p;
                $r += $dr;
                $c += $dc;
            }
        }

        return $moves;
    }

    /** Tous les déplacements simples (sans capture) d'un joueur. */
    public function getAllMoves(GameState $state, \App\Enums\Game\PieceColor $color): array
    {
        $result = [];

        foreach ($state->board as $r => $row) {
            foreach ($row as $c => $piece) {
                if ($piece !== null && $piece->color === $color) {
                    foreach ($this->getMoves($state, new Position($r, $c)) as $to) {
                        $result[] = [new Position($r, $c), $to];
                    }
                }
            }
        }

        return $result;
    }
}
