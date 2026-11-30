<?php

namespace App\Services\Game;

/** Seule source d'heure du moteur : l'horloge serveur (contrôlable en test avec Carbon::setTestNow). */
final class ServerClock
{
    public static function nowMs(): int
    {
        return (int) round(now()->getPreciseTimestamp(3));
    }
}
