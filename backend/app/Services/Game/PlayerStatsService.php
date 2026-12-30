<?php

namespace App\Services\Game;

use App\Models\Game;
use App\Models\GameEvent;
use App\Models\GamePlayer;
use App\Models\Rating;
use App\Models\RatingChange;
use App\Models\User;

class PlayerStatsService
{
    /** Les statistiques détaillées portent sur les 100 dernières parties terminées. */
    private const WINDOW = 100;

    public function profile(User $user): array
    {
        $uid = (int) $user->id;
        $finished = fn () => Game::query()
            ->where('status', 'finished')
            ->whereHas('players', fn ($q) => $q->where('user_id', $uid));

        $played = $finished()->count();
        $wins = $finished()->where('winner_id', $uid)->count();
        $losses = $finished()->where('loser_id', $uid)->count();
        $draws = max(0, $played - $wins - $losses);

        $recent = $finished()->with('players.user:id,name,is_bot')->latest('id')->limit(self::WINDOW)->get();
        $results = $recent->map(fn (Game $g) => $this->resultFor($g, $uid))->values();

        [$current, $best] = $this->streaks($results->all());

        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'member_since' => $user->created_at?->toIso8601String(),
            ],
            'ratings' => $this->ratings($uid),
            'totals' => [
                'played' => $played,
                'wins' => $wins,
                'losses' => $losses,
                'draws' => $draws,
                'win_rate' => $played > 0 ? round($wins * 100 / $played) : null,
                'vs_ai' => $finished()->whereNotNull('ai_difficulty')->count(),
                'ranked' => $finished()->where('game_mode', 'ranked')->count(),
                'current_streak' => $current,
                'best_streak' => $best,
            ],
            'detail' => ['window' => $recent->count()] + $this->eventStats($recent, $uid) + [
                'avg_duration_seconds' => $this->averageDuration($recent),
            ],
            'games' => $this->recentGames($recent->take(20), $uid),
        ];
    }

    private function ratings(int $uid): array
    {
        $current = Rating::query()->where('user_id', $uid)->get()->keyBy(fn (Rating $r) => $r->time_control->value);
        $best = RatingChange::query()
            ->where('user_id', $uid)
            ->selectRaw('time_control, MAX(rating_after) as best')
            ->groupBy('time_control')
            ->pluck('best', 'time_control');

        $out = [];
        foreach (['5m', '10m'] as $tc) {
            $r = $current->get($tc);
            $out[$tc] = [
                'rating' => $r ? round($r->rating, 1) : null,
                'best' => isset($best[$tc]) ? round((float) $best[$tc], 1) : null,
                'games_played' => $r?->games_played ?? 0,
                'wins' => $r?->wins ?? 0,
                'losses' => $r?->losses ?? 0,
                'draws' => $r?->draws ?? 0,
            ];
        }

        return $out;
    }

    private function resultFor(Game $g, int $uid): string
    {
        if ((int) $g->winner_id === $uid) {
            return 'win';
        }

        return (int) $g->loser_id === $uid ? 'loss' : 'draw';
    }

    /** @param string[] $results du plus récent au plus ancien */
    private function streaks(array $results): array
    {
        $current = 0;
        foreach ($results as $r) {
            if ($r !== 'win') {
                break;
            }
            $current++;
        }

        $best = 0;
        $run = 0;
        foreach ($results as $r) {
            $run = $r === 'win' ? $run + 1 : 0;
            $best = max($best, $run);
        }

        return [$current, $best];
    }

    private function eventStats($games, int $uid): array
    {
        $stats = ['captures' => 0, 'promotions' => 0, 'surplace_claimed' => 0, 'surplace_suffered' => 0];

        if ($games->isEmpty()) {
            return $stats;
        }

        $colors = GamePlayer::query()
            ->whereIn('game_id', $games->pluck('id'))
            ->where('user_id', $uid)
            ->get()
            ->mapWithKeys(fn (GamePlayer $p) => [$p->game_id => $p->color->value]);

        $events = GameEvent::query()
            ->whereIn('game_id', $games->pluck('id'))
            ->whereIn('event_type', ['capture', 'promotion', 'surplace_claimed'])
            ->get(['game_id', 'event_type', 'payload']);

        foreach ($events as $e) {
            $mine = $colors[$e->game_id] ?? null;

            if ($mine === null) {
                continue;
            }

            $letter = $mine === 'black' ? 'B' : 'W';
            $p = $e->payload ?? [];

            if ($e->event_type === 'surplace_claimed') {
                ($p['claimed_by'] ?? null) === $mine ? $stats['surplace_claimed']++ : $stats['surplace_suffered']++;
            } elseif (str_starts_with((string) ($p['piece_id'] ?? ''), $letter)) {
                $e->event_type === 'capture' ? $stats['captures']++ : $stats['promotions']++;
            }
        }

        return $stats;
    }

    private function averageDuration($games): ?int
    {
        $durations = $games
            ->filter(fn (Game $g) => $g->started_at && $g->finished_at)
            ->map(fn (Game $g) => max(0, $g->finished_at->timestamp - $g->started_at->timestamp));

        return $durations->isEmpty() ? null : (int) round($durations->avg());
    }

    private function recentGames($games, int $uid): array
    {
        $changes = RatingChange::query()
            ->where('user_id', $uid)
            ->whereIn('game_id', $games->pluck('id'))
            ->get()
            ->keyBy('game_id');

        return $games->map(function (Game $g) use ($uid, $changes) {
            $opp = $g->players->first(fn ($p) => (int) $p->user_id !== $uid);
            $c = $changes->get($g->id);

            return [
                'id' => $g->id,
                'opponent' => $opp?->user?->name,
                'vs_ai' => $g->ai_difficulty !== null,
                'mode' => $g->game_mode->value,
                'time_control' => $g->time_control->value,
                'result' => $this->resultFor($g, $uid),
                'rating_change' => $c ? round($c->rating_after - $c->rating_before, 1) : null,
                'date' => ($g->finished_at ?? $g->started_at)?->toIso8601String(),
            ];
        })->values()->all();
    }
}
