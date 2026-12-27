<?php

namespace App\Services\Game;

use App\DTOs\Game\ClockState;
use App\Enums\Game\PieceColor;
use App\Enums\Game\TimeControl;

/**
 * Chronomètre pur : l'heure ($nowMs, en millisecondes) est toujours fournie par le serveur.
 * Règle unique : une action reçue EXACTEMENT à l'échéance est considérée comme expirée.
 */
class GameClockService
{
    public function startClock(TimeControl $timeControl, PieceColor $first, int $nowMs): ClockState
    {
        $initial = $timeControl->initialMilliseconds();

        if ($initial === null) {
            return new ClockState(null, null, null, null); // illimité : pas de compte à rebours
        }

        return new ClockState($initial, $initial, $first, $nowMs);
    }

    public function getRemainingTime(ClockState $clock, PieceColor $player, int $nowMs): ?int
    {
        if ($clock->isUnlimited()) {
            return null;
        }

        $remaining = $player === PieceColor::BLACK ? $clock->blackMs : $clock->whiteMs;

        if ($clock->active === $player && $clock->turnStartedAtMs !== null) {
            $remaining -= max(0, $nowMs - $clock->turnStartedAtMs);
        }

        return max(0, $remaining);
    }

    public function hasExpired(ClockState $clock, int $nowMs): bool
    {
        return $clock->active !== null
            && $this->getRemainingTime($clock, $clock->active, $nowMs) === 0;
    }

    public function switchPlayerClock(ClockState $clock, PieceColor $next, int $nowMs): void
    {
        if ($clock->isUnlimited()) {
            return;
        }

        $this->deduct($clock, $nowMs);
        $clock->active = $next;
        $clock->turnStartedAtMs = $nowMs;
    }

    public function pauseClock(ClockState $clock, int $nowMs): void
    {
        if ($clock->isUnlimited()) {
            return;
        }

        $this->deduct($clock, $nowMs);
        $clock->active = null;
        $clock->turnStartedAtMs = null;
    }

    public function resumeClock(ClockState $clock, PieceColor $player, int $nowMs): void
    {
        if ($clock->isUnlimited()) {
            return;
        }

        $clock->active = $player;
        $clock->turnStartedAtMs = $nowMs;
    }

    private function deduct(ClockState $clock, int $nowMs): void
    {
        if ($clock->active === null || $clock->turnStartedAtMs === null) {
            return;
        }

        $elapsed = max(0, $nowMs - $clock->turnStartedAtMs);

        if ($clock->active === PieceColor::BLACK) {
            $clock->blackMs = max(0, $clock->blackMs - $elapsed);
        } else {
            $clock->whiteMs = max(0, $clock->whiteMs - $elapsed);
        }

        $clock->turnStartedAtMs = $nowMs;
    }
}
