<?php

namespace App\Services\Game;

use App\Enums\Game\GameMode;
use App\Enums\Game\TimeControl;
use InvalidArgumentException;

class GameConfigurationValidator
{
    public function validate(GameMode $mode, TimeControl $timeControl): void
    {
        if ($mode === GameMode::RANKED && $timeControl === TimeControl::UNLIMITED) {
            throw new InvalidArgumentException('Une partie classée doit être chronométrée.');
        }
    }

    /** Pour les valeurs brutes venant de l'API. */
    public function validateRaw(string $mode, string $timeControl): array
    {
        $gameMode = GameMode::tryFrom($mode)
            ?? throw new InvalidArgumentException('Mode de jeu inconnu.');
        $control = TimeControl::tryFrom($timeControl)
            ?? throw new InvalidArgumentException('Contrôle de temps inconnu.');

        $this->validate($gameMode, $control);

        return [$gameMode, $control];
    }
}
