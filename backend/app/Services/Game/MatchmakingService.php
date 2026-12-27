<?php

namespace App\Services\Game;

use App\Actions\Game\StartGameAction;
use App\Enums\Game\GameMode;
use App\Enums\Game\TimeControl;
use App\Models\MatchmakingTicket;
use App\Models\Rating;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * File d'attente d'appariement. Le client interroge /matchmaking/status toutes les ~2 s :
 *  - chaque appel prouve que le joueur est toujours là (un joueur absent plus de 15 s n'est plus apparié) ;
 *  - chaque appel retente un appariement (deux joueurs arrivés en même temps finissent toujours par se trouver).
 * Fenêtre de note : 100 points + 15 points par seconde d'attente (la plus longue des deux attentes).
 */
class MatchmakingService
{
    public const FRESH_SECONDS = 15;
    public const EXPIRE_SECONDS = 120;
    public const BASE_WINDOW = 100;
    public const WINDOW_PER_SECOND = 15;

    public function __construct(
        private StartGameAction $start,
        private GameConfigurationValidator $validator,
    ) {}

    public const BASE_RTT = 150;
    public const RTT_PER_SECOND = 25;

    public function search(User $user, GameMode $mode, TimeControl $timeControl, ?int $rttMs = null): array
    {
        $this->validator->validate($mode, $timeControl); // ranked + unlimited refusé

        return DB::transaction(function () use ($user, $mode, $timeControl, $rttMs) {
            $this->expireStale();

            $ticket = $this->activeTicket($user);

            if ($ticket !== null && $ticket->status === 'matched') {
                $ticket->update(['status' => 'delivered']);

                return $this->describe($ticket);
            }

            if ($ticket !== null && ($ticket->game_mode !== $mode || $ticket->time_control !== $timeControl)) {
                $ticket->update(['status' => 'cancelled']);
                $ticket = null;
            }

            $rating = $this->ratingFor($user, $mode, $timeControl);

            if ($ticket === null) {
                $ticket = MatchmakingTicket::create([
                    'user_id' => $user->id,
                    'game_mode' => $mode,
                    'time_control' => $timeControl,
                    'rating' => $rating,
                    'status' => 'waiting',
                    'last_seen_at' => now(),
                ]);
            } else {
                $ticket->update(['last_seen_at' => now(), 'rating' => $rating]);
            }

            if ($rttMs !== null) {
                DB::table('matchmaking_tickets')->where('id', $ticket->id)->update(['rtt_ms' => $rttMs]);
                $ticket->rtt_ms = $rttMs;
            }

            $this->tryMatch($ticket);

            return $this->deliverIfMatched($ticket->fresh());
        });
    }

    public function status(User $user): array
    {
        return DB::transaction(function () use ($user) {
            $this->expireStale();

            $ticket = $this->activeTicket($user);

            if ($ticket === null) {
                return ['status' => 'idle'];
            }

            if ($ticket->status === 'matched') {
                $ticket->update(['status' => 'delivered']);

                return $this->describe($ticket);
            }

            $ticket->update(['last_seen_at' => now()]);
            $this->tryMatch($ticket);

            return $this->deliverIfMatched($ticket->fresh());
        });
    }

    public function cancel(User $user): array
    {
        return DB::transaction(function () use ($user) {
            $ticket = $this->activeTicket($user);

            if ($ticket === null) {
                return ['status' => 'idle'];
            }

            if ($ticket->status === 'matched') { // la partie a démarré entre-temps : on la livre
                $ticket->update(['status' => 'delivered']);

                return $this->describe($ticket);
            }

            $ticket->update(['status' => 'cancelled']);

            return ['status' => 'idle'];
        });
    }

    private function tryMatch(MatchmakingTicket $mine): void
    {
        $now = now()->timestamp;

        $candidates = MatchmakingTicket::query()
            ->where('status', 'waiting')
            ->where('game_mode', $mine->game_mode->value)
            ->where('time_control', $mine->time_control->value)
            ->where('user_id', '!=', $mine->user_id)
            ->where('last_seen_at', '>=', now()->subSeconds(self::FRESH_SECONDS))
            ->orderBy('created_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $waitMine = $now - $mine->created_at->timestamp;
        $meUser = User::findOrFail($mine->user_id);

        foreach ($candidates as $other) {
            $otherUser = User::find($other->user_id);
            if (! $otherUser || app(BlockService::class)->either($meUser, $otherUser)) {
                continue;
            }

            $wait = max($waitMine, $now - $other->created_at->timestamp);
            $window = self::BASE_WINDOW + self::WINDOW_PER_SECOND * $wait;

            if (abs($mine->rating - $other->rating) > $window) {
                continue;
            }

            if ($mine->time_control->value !== 'unlimited' && $mine->rtt_ms !== null && $other->rtt_ms !== null
                && abs($mine->rtt_ms - $other->rtt_ms) > self::BASE_RTT + self::RTT_PER_SECOND * $wait) {
                continue;
            }

            $players = [User::findOrFail($mine->user_id), User::findOrFail($other->user_id)];
            shuffle($players); // couleurs tirées au sort

            $game = $this->start->execute($players[0], $players[1], $mine->game_mode, $mine->time_control);

            $mine->update(['status' => 'matched', 'game_id' => $game->id]);
            $other->update(['status' => 'matched', 'game_id' => $game->id]);

            return;
        }
    }

    private function deliverIfMatched(MatchmakingTicket $ticket): array
    {
        if ($ticket->status === 'matched') {
            $ticket->update(['status' => 'delivered']);
        }

        return $this->describe($ticket);
    }

    private function activeTicket(User $user): ?MatchmakingTicket
    {
        return MatchmakingTicket::query()
            ->where('user_id', $user->id)
            ->where(function ($q) {
                $q->where('status', 'waiting')
                    ->orWhere(fn ($m) => $m->where('status', 'matched')->where('updated_at', '>=', now()->subSeconds(60)));
            })
            ->latest('id')
            ->lockForUpdate()
            ->first();
    }

    private function expireStale(): void
    {
        MatchmakingTicket::query()
            ->where('status', 'waiting')
            ->where('last_seen_at', '<', now()->subSeconds(self::EXPIRE_SECONDS))
            ->update(['status' => 'expired']);
    }

    private function ratingFor(User $user, GameMode $mode, TimeControl $timeControl): float
    {
        if ($mode !== GameMode::RANKED) {
            return 1500.0; // amical : simple file d'attente
        }

        return (float) (Rating::query()
            ->where('user_id', $user->id)
            ->where('time_control', $timeControl->value)
            ->value('rating') ?? 1500.0);
    }

    private function describe(MatchmakingTicket $ticket): array
    {
        if (in_array($ticket->status, ['matched', 'delivered'], true)) {
            return ['status' => 'matched', 'game_id' => $ticket->game_id];
        }

        return [
            'status' => 'waiting',
            'waited_seconds' => max(0, now()->timestamp - $ticket->created_at->timestamp),
            'game_mode' => $ticket->game_mode->value,
            'time_control' => $ticket->time_control->value,
        ];
    }
}
