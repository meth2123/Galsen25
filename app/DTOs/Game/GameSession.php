<?php

namespace App\DTOs\Game;

use App\Enums\Game\GameMode;
use App\Enums\Game\TimeControl;

/** Une partie complète côté moteur : état, chronomètre, mode, résultat. */
final class GameSession
{
    public function __construct(
        public GameState $state,
        public ClockState $clock,
        public GameMode $mode,
        public TimeControl $timeControl,
        public ?GameResult $result = null,
    ) {}
}
