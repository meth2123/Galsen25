<?php

namespace App\DTOs\Game;

final readonly class MoveResult
{
    public function __construct(
        public bool $accepted,
        public ?string $error = null,
        public bool $captured = false,
        public ?string $capturedPieceId = null,
        public bool $promoted = false,
        public bool $mustContinue = false,
        public bool $surplaceWindowOpened = false,
        public ?GameResult $gameResult = null,
        public int $version = 0,
        public array $events = [],
    ) {}

    public static function rejected(string $error, int $version, ?GameResult $gameResult = null): self
    {
        return new self(accepted: false, error: $error, gameResult: $gameResult, version: $version);
    }
}
