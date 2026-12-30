<?php

namespace App\Actions\Game;

use App\DTOs\Game\GameSession;
use App\DTOs\Game\Move;
use App\DTOs\Game\MoveResult;
use App\Enums\Game\GameActionType;
use App\Enums\Game\PieceColor;
use App\Events\Game\GameFinished;
use App\Events\Game\MovePlayed;
use App\Events\Game\SurplaceClaimed;
use App\Models\Game;
use App\Models\GameEvent;
use App\Models\GameMove;
use App\Models\User;
use App\Services\Game\GameSessionMapper;
use App\Services\Game\GameStateSerializer;
use App\Services\Game\ServerClock;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Cadre commun de toute action : transaction, verrou de la partie, identification du joueur,
 * appel du moteur, puis écriture de l'état, des coups et des événements, et diffusion temps réel
 * (déclenchée seulement une fois la transaction validée).
 */
class GameActionRunner
{
    public function __construct(
        private GameSessionMapper $mapper,
        private FinishGameAction $finish,
        private GameStateSerializer $serializer,
    ) {}

    /** @param callable(GameSession, PieceColor, int): MoveResult $callback */
    public function run(Game $game, User $user, GameActionType $type, ?Move $move, callable $callback): MoveResult
    {
        return DB::transaction(function () use ($game, $user, $type, $move, $callback) {
            $locked = Game::query()->with('players')->lockForUpdate()->findOrFail($game->getKey());

            $color = $this->mapper->colorOf($locked, $user)
                ?? throw new AuthorizationException('Vous ne participez pas à cette partie.');

            $session = $this->mapper->toSession($locked);
            $versionBefore = $session->state->version;
            $hashBefore = $this->mapper->hash($session->state);
            $now = ServerClock::nowMs();

            if ($locked->training && ! $user->is_bot && $locked->status !== \App\Enums\Game\GameStatus::FINISHED) {
                app(\App\Services\Game\TrainingService::class)->snapshot($locked);
            }

            $outcome = $callback($session, $color, $now);

            if ($session->state->version === $versionBefore) {
                return $outcome; // rien n'a changé : rien à écrire, rien à diffuser
            }

            $this->mapper->apply($locked, $session);
            $version = $session->state->version;

            foreach ($outcome->events as $event) {
                GameEvent::create([
                    'game_id' => $locked->id,
                    'event_type' => $event['type'],
                    'payload' => $event,
                    'game_version' => $version,
                ]);
            }

            // Fin par temps écoulé : le rejet de l'action porte le résultat, sans événement propre.
            if ($outcome->gameResult !== null && ! $this->hasFinishedEvent($outcome->events)) {
                GameEvent::create([
                    'game_id' => $locked->id,
                    'event_type' => 'game_finished',
                    'payload' => [
                        'type' => 'game_finished',
                        'winner' => $outcome->gameResult->winner?->value,
                        'reason' => $outcome->gameResult->reason->value,
                    ],
                    'game_version' => $version,
                ]);
            }

            if ($outcome->accepted) {
                GameMove::create([
                    'game_id' => $locked->id,
                    'player_id' => $user->id,
                    'move_number' => $locked->moves()->count() + 1,
                    'action_type' => ($type === GameActionType::MOVE && $outcome->captured)
                        ? GameActionType::CAPTURE->value
                        : $type->value,
                    'from_position' => $move?->from->toArray(),
                    'to_position' => $move?->to->toArray(),
                    'captured_piece_id' => $outcome->capturedPieceId,
                    'before_state_hash' => $hashBefore,
                    'after_state_hash' => $this->mapper->hash($session->state),
                    'game_version' => $version,
                ]);
            }

            if ($session->result !== null) {
                $this->finish->execute($locked);
            }

            $this->broadcast($locked, $session, $type, $outcome, $now);

            return $outcome;
        }, 5);
    }

    /** Les événements sont différés par Laravel jusqu'au commit de la transaction. */
    private function broadcast(Game $game, GameSession $session, GameActionType $type, MoveResult $outcome, int $now): void
    {
        $payload = [
            'game_id' => $game->id,
            'version' => $session->state->version,
            'events' => $outcome->events,
            'state' => $this->serializer->toArray($session, $now),
        ];

        if ($outcome->accepted && in_array($type, [GameActionType::MOVE, GameActionType::END_CHAIN], true)) {
            MovePlayed::dispatch($game->id, $payload);
        }

        if ($outcome->accepted && $type === GameActionType::SURPLACE) {
            SurplaceClaimed::dispatch($game->id, $payload);
        }

        if ($session->result !== null) {
            GameFinished::dispatch($game->id, $payload);
        }
    }

    private function hasFinishedEvent(array $events): bool
    {
        foreach ($events as $event) {
            if (($event['type'] ?? null) === 'game_finished') {
                return true;
            }
        }

        return false;
    }
}
