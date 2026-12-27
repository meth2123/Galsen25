<?php

namespace Tests\Unit\Game;

use App\Enums\Game\GameMode;
use App\Enums\Game\TimeControl;
use App\Services\Game\GameConfigurationValidator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GameConfigurationValidatorTest extends TestCase
{
    public static function allowed(): array
    {
        return [
            'ranked 5m' => [GameMode::RANKED, TimeControl::FIVE_MINUTES],
            'ranked 10m' => [GameMode::RANKED, TimeControl::TEN_MINUTES],
            'casual 5m' => [GameMode::CASUAL, TimeControl::FIVE_MINUTES],
            'casual 10m' => [GameMode::CASUAL, TimeControl::TEN_MINUTES],
            'casual unlimited' => [GameMode::CASUAL, TimeControl::UNLIMITED],
        ];
    }

    #[DataProvider('allowed')]
    public function test_accepts_allowed_combinations(GameMode $m, TimeControl $t): void
    {
        (new GameConfigurationValidator())->validate($m, $t);
        $this->addToAssertionCount(1);
    }

    public function test_rejects_ranked_unlimited(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new GameConfigurationValidator())->validate(GameMode::RANKED, TimeControl::UNLIMITED);
    }

    public function test_rejects_unknown_mode(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new GameConfigurationValidator())->validateRaw('tournoi', '5m');
    }

    public function test_rejects_unknown_time_control(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new GameConfigurationValidator())->validateRaw('casual', '3m');
    }
}
