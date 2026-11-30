<?php

namespace App\Services\Game;

use App\DTOs\Game\GameState;
use App\DTOs\Game\Piece;
use App\DTOs\Game\Position;
use App\Enums\Game\PieceColor;
use DomainException;

class PromotionService
{
    public function __construct(private BoardManager $board) {}

    public function shouldPromote(Piece $piece, Position $position): bool
    {
        return ! $piece->isKing() && $position->row === $piece->color->promotionRow();
    }

    /** Change le type de la pièce existante (même id). Sans effet sur un roi. */
    public function promote(GameState $state, string $pieceId): void
    {
        $position = $this->board->findPiecePosition($state, $pieceId)
            ?? throw new DomainException("Pièce introuvable : $pieceId.");

        $piece = $this->board->getPieceAt($state, $position);

        if ($piece->isKing()) {
            return;
        }

        $this->board->setPieceAt($state, $position, $piece->promoted());
    }

    /** Un joueur réduit à une seule pièce : elle devient roi (même après une capture adverse). */
    public function checkLastPiecePromotion(GameState $state): void
    {
        foreach (PieceColor::cases() as $color) {
            if ($this->board->countPieces($state, $color) !== 1) {
                continue;
            }

            foreach ($state->board as $row) {
                foreach ($row as $piece) {
                    if ($piece !== null && $piece->color === $color) {
                        $this->promote($state, $piece->id);
                    }
                }
            }
        }
    }

    /**
     * À appeler après chaque déplacement ou capture.
     * Branchable comme callback de CaptureChainService::continueChain().
     */
    public function afterAction(GameState $state, string $pieceId): void
    {
        $position = $this->board->findPiecePosition($state, $pieceId);

        if ($position !== null) {
            $piece = $this->board->getPieceAt($state, $position);

            if ($this->shouldPromote($piece, $position)) {
                $this->promote($state, $pieceId);
            }
        }

        $this->checkLastPiecePromotion($state);
    }
}
