<?php

namespace App\Broadcasting;

use Illuminate\Broadcasting\Broadcasters\PusherBroadcaster;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Diffuseur Reverb tolérant : si le serveur temps réel est indisponible, on journalise et la partie continue. */
class SafeBroadcaster extends PusherBroadcaster
{
    public function broadcast(array $channels, $event, array $payload = [])
    {
        try {
            parent::broadcast($channels, $event, $payload);
        } catch (Throwable $e) {
            Log::warning('Diffusion temps réel impossible : ' . $e->getMessage());
        }
    }
}
