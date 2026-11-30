<?php

namespace App\Actions\Game;

use App\Enums\Game\GameMode;
use App\Enums\Game\TimeControl;
use App\Events\Game\GameStarted;
use App\Models\Game;
use App\Models\GameEvent;
use App\Models\User;
use App\Services\Game\GameEngine;
use App\Services\Game\GameSessionMapper;
use App\Services\Game\GameStateSerializer;
use App\Services\Game\ServerClock;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StartGameAction
{
    public function __construct(
        private GameEngine $engine,
        private GameSessionMapper $mapper,
        private GameStateSerializer $serializer,
    ) {}

    public function execute(User $black, User $white, GameMode $mode, TimeControl $timeControl): Game
    {
        if ($black->is($white)) {
            throw new InvalidArgumentException('Un joueur ne peut pas jouer contre lui-même.');
        }

        $now = ServerClock::nowMs();

        // Valide aussi le couple mode + temps (ranked + unlimited refusé).
        $session = $this->engine->startGame($mode, $timeControl, $now);

        return DB::transaction(function () use ($session, $black, $white, $mode, $timeControl, $now) {
            $game = $this->mapper->createGame($session, $black, $white);

            $started = [
                'type' => 'game_started',
                'game_mode' => $mode->value,
                'time_control' => $timeControl->value,
                'black_id' => $black->id,
                'white_id' => $white->id,
            ];

            GameEvent::create([
                'game_id' => $game->id,
                'event_type' => 'game_started',
                'payload' => $started,
                'game_version' => $game->version,
            ]);

            GameStarted::dispatch($game->id, [
                'game_id' => $game->id,
                'version' => $game->version,
                'events' => [$started],
                'state' => $this->serializer->toArray($session, $now),
            ]);

            return $game;
        });
    }
}
