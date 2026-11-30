<?php

namespace App\DTOs\Game;

use App\Enums\Game\GameStatus;
use App\Enums\Game\PieceColor;

final class GameState
{
    public function __construct(
        public array $board,
        public PieceColor $currentPlayer,
        public GameStatus $status,
        public int $version = 1,
        public ?string $activePieceId = null,
        public ?array $captureChain = null,
        public ?array $surplaceOptions = null,
        public array $positionCounts = [],
    ) {}
}
