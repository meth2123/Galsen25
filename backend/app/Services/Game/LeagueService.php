<?php

namespace App\Services\Game;

use App\Enums\Game\GameMode;
use App\Enums\Game\GameStatus;
use App\Models\Game;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class LeagueService
{
    public const TIERS = [
        1 => ['name' => 'Bronze',  'icon' => '', 'promote' => 10, 'relegate' => 0],
        2 => ['name' => 'Argent',  'icon' => '', 'promote' => 7,  'relegate' => 5],
        3 => ['name' => 'Or',      'icon' => '', 'promote' => 5,  'relegate' => 5],
        4 => ['name' => 'Platine', 'icon' => '', 'promote' => 4,  'relegate' => 5],
        5 => ['name' => 'Diamant', 'icon' => '', 'promote' => 3,  'relegate' => 5],
        6 => ['name' => 'Maître',  'icon' => '', 'promote' => 2,  'relegate' => 5],
        7 => ['name' => 'Légende', 'icon' => '', 'promote' => 1,  'relegate' => 3],
    ];

    /** Ligues avec les seuils réglés par l'admin (repli sur TIERS). */
    public static function tiers(): array
    {
        $o = json_decode((string) app(AppSettings::class)->get('league_tiers'), true);
        $t = self::TIERS;
        if (is_array($o)) {
            foreach ($t as $k => $v) {
                if (isset($o[$k])) {
                    $t[$k]['promote'] = max(1, (int) ($o[$k]['promote'] ?? $v['promote']));
                    $t[$k]['relegate'] = max(0, (int) ($o[$k]['relegate'] ?? $v['relegate']));
                }
            }
        }

        return $t;
    }

    /** @return array{win:int,draw:int,loss:int} */
    public static function points(): array
    {
        $s = app(AppSettings::class);

        return [
            'win' => (int) $s->get('league_win', '30'),
            'draw' => (int) $s->get('league_draw', '10'),
            'loss' => (int) $s->get('league_loss', '5'),
        ];
    }

    public static function minPlayers(): int
    {
        return (int) app(AppSettings::class)->get('league_min_players', '0');
    }

    public static function tierMeta(int $tier): array
    {
        $t = max(1, min(7, $tier));
        return ['tier' => $t] + self::tiers()[$t];
    }

    /** Attribue les points de ligue à la fin d'une partie classée. */
    public function awardForGame(Game $game): void
    {
        $this->ensureCurrentWeek();
        if ($game->status !== GameStatus::FINISHED || $game->game_mode !== GameMode::RANKED) {
            return;
        }

        $game->loadMissing('players.user');

        foreach ($game->players as $player) {
            $user = $player->user;
            if (! $user || $user->is_bot || $user->is_guest) {
                continue;
            }

            if ($game->winner_id === null) {
                $pts = self::points()['draw']; // Match nul
            } elseif ((int) $game->winner_id === (int) $user->id) {
                $pts = self::points()['win']; // Victoire
            } else {
                $pts = self::points()['loss']; // Défaite (participation)
            }

            User::whereKey($user->id)->increment('league_points', $pts);
        }
    }

    /** Classement d'une ligue donnée avec zones de promotion / relégation. */
    public function standings(int $tier): array
    {
        $this->ensureCurrentWeek();
        $meta = self::tierMeta($tier);
        $t = $meta['tier'];

        $users = User::query()
            ->where('is_bot', false)
            ->where('is_guest', false)
            ->where('league_tier', $t)
            ->orderByDesc('league_points')
            ->orderBy('id')
            ->limit(50)
            ->get(['id', 'name', 'avatar', 'country_code', 'league_tier', 'league_points']);

        $total = $users->count();
        $canRelegate = $meta['relegate'] > 0 && $total > ($meta['promote'] + $meta['relegate']) && $total >= self::minPlayers();

        $players = $users->values()->map(function (User $u, int $idx) use ($meta, $t, $total, $canRelegate) {
            $rank = $idx + 1;
            $zone = 'stay';
            if ($rank <= $meta['promote'] && $u->league_points > 0) {
                $zone = $t === 7 ? 'champion' : 'promote';
            } elseif ($canRelegate && $rank > ($total - $meta['relegate'])) {
                $zone = 'relegate';
            }

            return [
                'rank' => $rank,
                'user_id' => $u->id,
                'name' => $u->name,
                'avatar' => $u->avatar ?: 'adventurer:Dakar',
                'country_code' => strtolower($u->country_code ?: 'sn'),
                'points' => (int) $u->league_points,
                'zone' => $zone,
            ];
        })->all();

        $now = Carbon::now('Africa/Dakar');
        $endOfWeek = $now->copy()->endOfWeek(Carbon::SUNDAY);

        return [
            'league' => $meta,
            'tiers' => array_map(fn ($k, $v) => ['tier' => $k] + $v, array_keys(self::tiers()), self::tiers()),
            'ends_at' => $endOfWeek->toIso8601String(),
            'seconds_left' => max(0, $now->diffInSeconds($endOfWeek, false)),
            'players' => $players,
        ];
    }

    /** Clôture la semaine : promeut les Top N, relègue les derniers, enregistre l'historique et remet les points à 0. */
    public function closeWeek(?string $weekKey = null): array
    {
        $weekKey = $weekKey ?: Carbon::now('Africa/Dakar')->format('o-\WW');
        $summary = ['promoted' => 0, 'relegated' => 0, 'champions' => 0];

        DB::transaction(function () use ($weekKey, &$summary) {
            $moves = [];
            for ($t = 7; $t >= 1; $t--) {
                $meta = self::tiers()[$t];
                $users = User::query()
                    ->where('is_bot', false)
                    ->where('is_guest', false)
                    ->where('league_tier', $t)
                    ->orderByDesc('league_points')
                    ->orderBy('id')
                    ->get();

                $total = $users->count();
                $canRelegate = $meta['relegate'] > 0 && $total > ($meta['promote'] + $meta['relegate']) && $total >= self::minPlayers();

                foreach ($users as $idx => $u) {
                    $rank = $idx + 1;
                    $toTier = $t;
                    $outcome = 'stayed';

                    if ($rank <= $meta['promote'] && $u->league_points > 0) {
                        if ($t < 7) {
                            $toTier = $t + 1;
                            $outcome = 'promoted';
                            $summary['promoted']++;
                        } else {
                            $outcome = 'champion';
                            $summary['champions']++;
                        }
                    } elseif ($canRelegate && $rank > ($total - $meta['relegate'])) {
                        $toTier = max(1, $t - 1);
                        $outcome = 'relegated';
                        $summary['relegated']++;
                    }

                    if ($u->league_points > 0 || $outcome !== 'stayed') {
                        DB::table('league_histories')->insert([
                            'user_id' => $u->id,
                            'week_key' => $weekKey,
                            'from_tier' => $t,
                            'to_tier' => $toTier,
                            'points' => $u->league_points,
                            'rank' => $rank,
                            'outcome' => $outcome,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }

                    $moves[] = [$u->id, $toTier, max((int) $u->best_league_tier, $toTier)];
                }
            }
            foreach ($moves as [$id, $to, $best]) {
                DB::table('users')->where('id', $id)->update([
                    'league_tier' => $to,
                    'best_league_tier' => $best,
                    'league_points' => 0,
                ]);
            }
        });

        return $summary;
    }

    /** Vérifie automatiquement si une nouvelle semaine a commencé (lundi 00h00 Dakar) et clôture l'ancienne sans action manuelle. */
    public function ensureCurrentWeek(): void
    {
        $currentWeek = Carbon::now('Africa/Dakar')->format('o-\WW');
        $markerFile = storage_path('app/league_current_week.txt');

        if (! file_exists($markerFile)) {
            @file_put_contents($markerFile, $currentWeek);
            return;
        }

        $storedWeek = trim((string) @file_get_contents($markerFile));
        if ($storedWeek === '' || $storedWeek === $currentWeek) {
            return;
        }

        $lock = \Illuminate\Support\Facades\Cache::lock('galsen:leagues:rollover', 30);
        if ($lock->get()) {
            try {
                if (trim((string) @file_get_contents($markerFile)) !== $currentWeek) {
                    $this->closeWeek($storedWeek);
                    @file_put_contents($markerFile, $currentWeek);
                }
            } finally {
                $lock->release();
            }
        }
    }
}
