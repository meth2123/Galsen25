<?php

namespace App\DTOs\Game;

final readonly class CaptureChainResult
{
    /** @param CaptureOption[] $nextCaptures */
    public function __construct(
        public CaptureResult $capture,
        public bool $mustContinue,
        public array $nextCaptures = [],
    ) {}
}
