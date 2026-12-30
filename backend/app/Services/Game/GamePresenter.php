<?php

namespace App\Services\Game;

use App\DTOs\Game\MoveResult;
use App\Models\Game;
use App\Models\User;

class GamePresenter
{
    public function __construct(
        private GameEngine $engine,
        private GameSessionMapper $mapper,
    ) {}

    public function state(Game $game, User $user): array
    {
        $game = $game->fresh(['players.user']);
        $session = $this->mapper->toSession($game);

        $state = $this->engine->getState($session, ServerClock::nowMs());
        $state['game_id'] = $game->id;
        $state['your_color'] = $this->mapper->colorOf($game, $user)?->value;
        $state['ai_difficulty'] = $game->ai_difficulty;
        $state['training'] = (bool) $game->training;
        $state['draw_offer'] = \App\Http\Controllers\Api\DrawController::activeOffer($game);
        $state['tournament'] = $game->tournament_id === null ? null : [
            'id' => (int) $game->tournament_id,
            'name' => \App\Models\Tournament::query()->whereKey($game->tournament_id)->value('name'),
        ];
        $state['players'] = $game->players->mapWithKeys(fn ($p) => [
            $p->color->value => [
                'id' => $p->user_id,
                'name' => $p->user->name,
                'is_bot' => (bool) $p->user->is_bot,
                'avatar' => $p->user->is_bot ? 'bot.svg' : ($p->user->avatar ?: 'avatar-1.svg'),
                'country_code' => $p->user->is_bot ? null : strtolower($p->user->country_code ?: 'sn'),
            ],
        ])->all();

        return $state;
    }

    /** @return array{0:int,1:array} */
    public function actionResponse(MoveResult $r, Game $game, User $user): array
    {
        $status = $r->accepted
            ? 200
            : (str_starts_with((string) $r->error, 'Version périmée') ? 409 : 422);

        return [$status, [
            'accepted' => $r->accepted,
            'error' => $r->error,
            'captured' => $r->captured,
            'captured_piece_id' => $r->capturedPieceId,
            'promoted' => $r->promoted,
            'must_continue' => $r->mustContinue,
            'surplace_window_opened' => $r->surplaceWindowOpened,
            'result' => $r->gameResult === null ? null : [
                'winner' => $r->gameResult->winner?->value,
                'reason' => $r->gameResult->reason->value,
            ],
            'events' => $r->events,
            'state' => $this->state($game, $user),
        ]];
    }

    public function history(Game $game): array
    {
        return [
            'game_id' => $game->id,
            'moves' => $game->moves()->orderBy('move_number')->get()->map(fn ($m) => [
                'number' => $m->move_number,
                'player_id' => $m->player_id,
                'action' => $m->action_type,
                'from' => $m->from_position,
                'to' => $m->to_position,
                'captured_piece_id' => $m->captured_piece_id,
                'version' => $m->game_version,
                'at' => $m->created_at?->toIso8601String(),
            ])->all(),
            'events' => $game->events()->orderBy('id')->get()->map(fn ($e) => [
                'version' => $e->game_version,
                'type' => $e->event_type,
                'payload' => $e->payload,
            ])->all(),
        ];
    }

    /** Actions légales du joueur (vide si ce n'est pas son tour) : le client n'invente jamais une règle. */
    public function legalActions(Game $game, User $user): array
    {
        $game = $game->fresh('players');
        $session = $this->mapper->toSession($game);
        $color = $this->mapper->colorOf($game, $user);

        if ($color === null || $session->state->currentPlayer !== $color) {
            return [];
        }

        return array_map(fn (array $a) => match ($a['type']) {
            'move' => [
                'type' => 'move',
                'from' => $a['move']->from->toArray(),
                'to' => $a['move']->to->toArray(),
                'capture' => $a['capture'],
            ],
            'claim' => ['type' => 'claim', 'piece_id' => $a['piece_id']],
            default => ['type' => $a['type']],
        }, $this->engine->getLegalActions($session));
    }

    /** Vue d'un spectateur : même plateau et mêmes chronomètres, sans couleur propre ni actions. */
    public function spectatorState(Game $game): array
    {
        $game = $game->fresh(['players.user']);
        $session = $this->mapper->toSession($game);

        $state = $this->engine->getState($session, ServerClock::nowMs());
        $state['game_id'] = $game->id;
        $state['your_color'] = null;
        $state['spectator'] = true;
        $state['tournament'] = $game->tournament_id === null ? null : [
            'id' => (int) $game->tournament_id,
            'name' => \App\Models\Tournament::query()->whereKey($game->tournament_id)->value('name'),
        ];
        $state['players'] = $game->players->mapWithKeys(fn ($p) => [
            $p->color->value => ['id' => $p->user_id, 'name' => $p->user->name, 'is_bot' => (bool) $p->user->is_bot, 'avatar' => $p->user->is_bot ? 'bot.svg' : ($p->user->avatar ?: 'avatar-1.svg'), 'country_code' => $p->user->is_bot ? null : strtolower($p->user->country_code ?: 'sn')],
        ])->all();

        return $state;
    }
}
