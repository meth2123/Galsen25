<?php

namespace App\DTOs\Game;

final readonly class ValidationResult
{
    private function __construct(
        public bool $valid,
        public ?string $error = null,
    ) {}

    public static function ok(): self
    {
        return new self(true);
    }

    public static function fail(string $error): self
    {
        return new self(false, $error);
    }
}
