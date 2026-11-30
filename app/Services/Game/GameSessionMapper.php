<?php

namespace App\Services\Game;

use App\DTOs\Game\ClockState;
use App\DTOs\Game\GameResult;
use App\DTOs\Game\GameSession;
use App\DTOs\Game\GameState;
use App\DTOs\Game\Piece;
use App\Enums\Game\GameResultReason;
use App\Enums\Game\GameStatus;
use App\Enums\Game\PieceColor;
use App\Enums\Game\PieceType;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\User;

/** Traduit une ligne `games` en GameSession (moteur) et inversement. */
class GameSessionMapper
{
    public function createGame(GameSession $session, User $black, User $white): Game
    {
        $game = new Game();
        $game->game_mode = $session->mode;
        $game->time_control = $session->timeControl;
        $game->started_at = now();
        $this->fill($game, $session);
        $game->save();

        $rows = [
            [$black, PieceColor::BLACK, $session->clock->blackMs],
            [$white, PieceColor::WHITE, $session->clock->whiteMs],
        ];

        foreach ($rows as [$user, $color, $ms]) {
            GamePlayer::create([
                'game_id' => $game->id,
                'user_id' => $user->id,
                'color' => $color,
                'remaining_time_ms' => $ms,
                'last_seen_at' => now(),
            ]);
        }

        return $game->load('players');
    }

    public function toSession(Game $game): GameSession
    {
        $game->loadMissing('players');

        $state = new GameState(
            $this->boardFromArray($game->board_state),
            $game->current_player_color,
            $game->status,
            $game->version,
            $game->active_piece_id,
            $game->capture_chain,
            $game->surplace_options,
            json_decode($game->position_counts ?? '[]', true) ?: [],
        );

        $black = $game->players->first(fn (GamePlayer $p) => $p->color === PieceColor::BLACK);
        $white = $game->players->first(fn (GamePlayer $p) => $p->color === PieceColor::WHITE);

        $clock = new ClockState(
            $black->remaining_time_ms,
            $white->remaining_time_ms,
            $game->clock_active_color,
            $game->turn_started_at_ms,
        );

        $result = null;
        if ($game->status === GameStatus::FINISHED && $game->result_reason !== null) {
            $winnerId = $game->winner_id;
            $winnerColor = $winnerId === null
                ? null
                : $game->players->first(fn (GamePlayer $p) => (int) $p->user_id === (int) $winnerId)?->color;
            $result = new GameResult($winnerColor, GameResultReason::from($game->result_reason->value));
        }

        return new GameSession($state, $clock, $game->game_mode, $game->time_control, $result);
    }

    /** Écrit l'état du moteur dans la partie (la transaction est gérée par l'appelant). */
    public function apply(Game $game, GameSession $session): void
    {
        $game->loadMissing('players');
        $this->fill($game, $session);

        foreach ($game->players as $player) {
            $player->remaining_time_ms = $player->color === PieceColor::BLACK
                ? $session->clock->blackMs
                : $session->clock->whiteMs;
            $player->save();
        }

        if ($session->result !== null) {
            $winner = $session->result->winner;
            $game->winner_id = $winner === null ? null : $this->userIdOf($game, $winner);
            $game->loser_id = $winner === null ? null : $this->userIdOf($game, $winner->opponent());
            $game->result_reason = $session->result->reason;
        }

        $game->save();
    }

    public function colorOf(Game $game, User $user): ?PieceColor
    {
        $game->loadMissing('players');

        return $game->players
            ->first(fn (GamePlayer $p) => (int) $p->user_id === (int) $user->id)
            ?->color;
    }

    public function hash(GameState $state): string
    {
        return hash('sha256', json_encode([
            $this->boardToArray($state->board),
            $state->currentPlayer->value,
            $state->status->value,
            $state->activePieceId,
            $state->captureChain,
            $state->surplaceOptions,
        ]));
    }

    public function boardToArray(array $board): array
    {
        return array_map(
            fn (array $row) => array_map(
                fn (?Piece $p) => $p === null ? null : [
                    'id' => $p->id,
                    'color' => $p->color->value,
                    'type' => $p->type->value,
                ],
                $row
            ),
            $board
        );
    }

    public function boardFromArray(array $rows): array
    {
        return array_map(
            fn (array $row) => array_map(
                fn (?array $p) => $p === null ? null : new Piece(
                    $p['id'],
                    PieceColor::from($p['color']),
                    PieceType::from($p['type']),
                ),
                array_values($row)
            ),
            array_values($rows)
        );
    }

    private function fill(Game $game, GameSession $session): void
    {
        $state = $session->state;

        $game->status = $state->status;
        $game->current_player_color = $state->currentPlayer;
        $game->board_state = $this->boardToArray($state->board);
        $game->active_piece_id = $state->activePieceId;
        $game->capture_chain = $state->captureChain;
        $game->surplace_options = $state->surplaceOptions;
        $game->position_counts = json_encode($state->positionCounts);
        $game->version = $state->version;
        $game->clock_active_color = $session->clock->active;
        $game->turn_started_at_ms = $session->clock->turnStartedAtMs;
    }

    private function userIdOf(Game $game, PieceColor $color): ?int
    {
        return $game->players->first(fn (GamePlayer $p) => $p->color === $color)?->user_id;
    }
}
