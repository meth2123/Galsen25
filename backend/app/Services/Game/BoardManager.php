<?php

namespace App\Services\Game;

use App\DTOs\Game\GameState;
use App\DTOs\Game\Piece;
use App\DTOs\Game\Position;
use App\Enums\Game\GameStatus;
use App\Enums\Game\PieceColor;
use App\Enums\Game\PieceType;
use InvalidArgumentException;
use LogicException;

class BoardManager
{
    /**
     * Disposition initiale PROVISOIRE (cahier des charges).
     * À remplacer par la disposition validée du plateau de référence.
     */
    private const INITIAL_LAYOUT = [
        'BBBBB',
        'BBBBB',
        'BB.WW',
        'WWWWW',
        'WWWWW',
    ];

    public function createInitialBoard(): array
    {
        $board = [];
        $counters = ['B' => 0, 'W' => 0];

        foreach (self::INITIAL_LAYOUT as $r => $line) {
            foreach (str_split($line) as $c => $char) {
                if ($char === '.') {
                    $board[$r][$c] = null;
                    continue;
                }
                $counters[$char]++;
                $board[$r][$c] = new Piece(
                    $char.$counters[$char],
                    $char === 'B' ? PieceColor::BLACK : PieceColor::WHITE,
                    PieceType::NORMAL,
                );
            }
        }

        return $board;
    }

    /** Le joueur noir commence. */
    public function createInitialState(): GameState
    {
        return new GameState(
            $this->createInitialBoard(),
            PieceColor::BLACK,
            GameStatus::ACTIVE,
        );
    }

    public function getPieceAt(GameState $state, Position $position): ?Piece
    {
        $this->assertInside($position);

        return $state->board[$position->row][$position->col];
    }

    public function setPieceAt(GameState $state, Position $position, ?Piece $piece): void
    {
        $this->assertInside($position);
        $state->board[$position->row][$position->col] = $piece;
    }

    public function movePiece(GameState $state, Position $from, Position $to): void
    {
        $piece = $this->getPieceAt($state, $from)
            ?? throw new LogicException('Aucune pièce sur la case de départ.');

        if (! $this->isEmpty($state, $to)) {
            throw new LogicException('La case d\'arrivée est occupée.');
        }

        $this->setPieceAt($state, $from, null);
        $this->setPieceAt($state, $to, $piece);
    }

    public function removePiece(GameState $state, Position $position): ?Piece
    {
        $piece = $this->getPieceAt($state, $position);
        $this->setPieceAt($state, $position, null);

        return $piece;
    }

    public function countPieces(GameState $state, PieceColor $color): int
    {
        $count = 0;
        foreach ($state->board as $row) {
            foreach ($row as $piece) {
                if ($piece !== null && $piece->color === $color) {
                    $count++;
                }
            }
        }

        return $count;
    }

    public function findPiecePosition(GameState $state, string $pieceId): ?Position
    {
        foreach ($state->board as $r => $row) {
            foreach ($row as $c => $piece) {
                if ($piece !== null && $piece->id === $pieceId) {
                    return new Position($r, $c);
                }
            }
        }

        return null;
    }

    public function isEmpty(GameState $state, Position $position): bool
    {
        return $this->getPieceAt($state, $position) === null;
    }

    private function assertInside(Position $position): void
    {
        if (! $position->isInsideBoard()) {
            throw new InvalidArgumentException('Position hors du plateau.');
        }
    }
}
