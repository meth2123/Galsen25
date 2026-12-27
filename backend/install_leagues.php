<?php

// 1. MIGRATION
$migration = <<<'PHP'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'league_tier')) {
                $table->unsignedTinyInteger('league_tier')->default(1)->after('country_code');
            }
            if (! Schema::hasColumn('users', 'league_points')) {
                $table->unsignedInteger('league_points')->default(0)->after('league_tier');
            }
            if (! Schema::hasColumn('users', 'best_league_tier')) {
                $table->unsignedTinyInteger('best_league_tier')->default(1)->after('league_points');
            }
        });

        if (! Schema::hasTable('league_histories')) {
            Schema::create('league_histories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('week_key', 12)->index();
                $table->unsignedTinyInteger('from_tier');
                $table->unsignedTinyInteger('to_tier');
                $table->unsignedInteger('points');
                $table->unsignedInteger('rank');
                $table->string('outcome', 20); // promoted, stayed, relegated, champion
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('league_histories');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['league_tier', 'league_points', 'best_league_tier']);
        });
    }
};
PHP;
file_put_contents('database/migrations/2026_11_27_233000_create_leagues_system.php', $migration);

// 2. SERVICE LeagueService
$leagueService = <<<'PHP'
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
        1 => ['name' => 'Bronze',  'icon' => '🥉', 'promote' => 10, 'relegate' => 0],
        2 => ['name' => 'Argent',  'icon' => '🥈', 'promote' => 7,  'relegate' => 5],
        3 => ['name' => 'Or',      'icon' => '🥇', 'promote' => 5,  'relegate' => 5],
        4 => ['name' => 'Platine', 'icon' => '💎', 'promote' => 4,  'relegate' => 5],
        5 => ['name' => 'Diamant', 'icon' => '🔷', 'promote' => 3,  'relegate' => 5],
        6 => ['name' => 'Maître',  'icon' => '🔥', 'promote' => 2,  'relegate' => 5],
        7 => ['name' => 'Légende', 'icon' => '👑', 'promote' => 1,  'relegate' => 3],
    ];

    public static function tierMeta(int $tier): array
    {
        $t = max(1, min(7, $tier));
        return ['tier' => $t] + self::TIERS[$t];
    }

    /** Attribue les points de ligue à la fin d'une partie classée. */
    public function awardForGame(Game $game): void
    {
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
                $pts = 10; // Match nul
            } elseif ((int) $game->winner_id === (int) $user->id) {
                $pts = 30; // Victoire
            } else {
                $pts = 5;  // Défaite (participation)
            }

            User::whereKey($user->id)->increment('league_points', $pts);
        }
    }

    /** Classement d'une ligue donnée avec zones de promotion / relégation. */
    public function standings(int $tier): array
    {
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
        $canRelegate = $meta['relegate'] > 0 && $total > ($meta['promote'] + $meta['relegate']);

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
            'tiers' => array_map(fn ($k, $v) => ['tier' => $k] + $v, array_keys(self::TIERS), self::TIERS),
            'ends_at' => $endOfWeek->toIso8601String(),
            'seconds_left' => max(0, $now->diffInSeconds($endOfWeek, false)),
            'players' => $players,
        ];
    }

    /** Clôture la semaine : promeut les Top N, relègue les derniers, enregistre l'historique et remet les points à 0. */
    public function closeWeek(): array
    {
        $weekKey = Carbon::now('Africa/Dakar')->format('o-\WW');
        $summary = ['promoted' => 0, 'relegated' => 0, 'champions' => 0];

        DB::transaction(function () use ($weekKey, &$summary) {
            for ($t = 7; $t >= 1; $t--) {
                $meta = self::TIERS[$t];
                $users = User::query()
                    ->where('is_bot', false)
                    ->where('is_guest', false)
                    ->where('league_tier', $t)
                    ->orderByDesc('league_points')
                    ->orderBy('id')
                    ->get();

                $total = $users->count();
                $canRelegate = $meta['relegate'] > 0 && $total > ($meta['promote'] + $meta['relegate']);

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

                    $u->forceFill([
                        'league_tier' => $toTier,
                        'best_league_tier' => max((int) $u->best_league_tier, $toTier),
                        'league_points' => 0,
                    ])->save();
                }
            }
        });

        return $summary;
    }
}
PHP;
file_put_contents('app/Services/Game/LeagueService.php', $leagueService);

// 3. CONTRÔLEUR API LeagueController
$leagueCtrl = <<<'PHP'
<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Game\LeagueService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LeagueController extends Controller
{
    public function show(Request $request, LeagueService $leagues, ?int $tier = null): JsonResponse
    {
        $selected = $tier ?? (int) ($request->user()?->league_tier ?: 1);

        return response()->json($leagues->standings($selected));
    }
}
PHP;
file_put_contents('app/Http/Controllers/Api/LeagueController.php', $leagueCtrl);

// 4. COMMANDE ARTISAN leagues:close-week
@mkdir('app/Console/Commands', 0755, true);
$cmd = <<<'PHP'
<?php

namespace App\Console\Commands;

use App\Services\Game\LeagueService;
use Illuminate\Console\Command;

class CloseLeagueWeekCommand extends Command
{
    protected $signature = 'leagues:close-week';
    protected $description = 'Clôture la semaine des ligues (promotions, relégations et remise à zéro des points)';

    public function handle(LeagueService $leagues): int
    {
        $res = $leagues->closeWeek();
        $this->info("Semaine clôturée : {$res['promoted']} promu(s), {$res['relegated']} relégué(s), {$res['champions']} champion(s).");

        return self::SUCCESS;
    }
}
PHP;
file_put_contents('app/Console/Commands/CloseLeagueWeekCommand.php', $cmd);

// 5. HOOK AUTOMATIQUE dans AppServiceProvider (attribue les points à chaque partie classée terminée)
$provider = file_get_contents('app/Providers/AppServiceProvider.php');
if (! str_contains($provider, 'LeagueService')) {
    $hookCode = <<<'PHP'
        \App\Models\Game::updated(function (\App\Models\Game $game): void {
            if ($game->wasChanged('status')
                && $game->status === \App\Enums\Game\GameStatus::FINISHED
                && $game->game_mode === \App\Enums\Game\GameMode::RANKED) {
                app(\App\Services\Game\LeagueService::class)->awardForGame($game);
            }
        });
PHP;
    $provider = preg_replace('/(public function boot\(\): void\s*\{)/', "$1\n" . $hookCode . "\n", $provider, 1);
    file_put_contents('app/Providers/AppServiceProvider.php', $provider);
}

// 6. ROUTES API (/api/leagues et /api/leagues/{tier})
$apiRoutes = file_get_contents('routes/api.php');
if (! str_contains($apiRoutes, 'LeagueController')) {
    $apiRoutes = str_replace(
        "Route::get('leaderboards/{timeControl}', [LeaderboardController::class, 'show'])",
        "Route::get('leagues/{tier?}', [\\App\\Http\\Controllers\\Api\\LeagueController::class, 'show'])->whereNumber('tier');\nRoute::get('leaderboards/{timeControl}', [LeaderboardController::class, 'show'])",
        $apiRoutes
    );
    file_put_contents('routes/api.php', $apiRoutes);
}

// 7. EXPOSER LA LIGUE dans AuthController et ProfileController
$authCtrl = file_get_contents('app/Http/Controllers/Api/AuthController.php');
if (! str_contains($authCtrl, 'league_tier')) {
    $authCtrl = str_replace(
        "'country_code' => strtolower(\$user->country_code ?: 'sn'),",
        "'country_code' => strtolower(\$user->country_code ?: 'sn'),\n            'league_tier' => (int) (\$user->league_tier ?: 1),\n            'league_points' => (int) (\$user->league_points ?: 0),\n            'league' => \\App\\Services\\Game\\LeagueService::tierMeta((int) (\$user->league_tier ?: 1)),",
        $authCtrl
    );
    file_put_contents('app/Http/Controllers/Api/AuthController.php', $authCtrl);
}

$profCtrl = file_get_contents('app/Http/Controllers/Api/ProfileController.php');
if (! str_contains($profCtrl, 'league_tier')) {
    $profCtrl = str_replace(
        "'country_code' => strtolower(\$user->country_code ?: 'sn')],",
        "'country_code' => strtolower(\$user->country_code ?: 'sn'), 'league_tier' => (int) (\$user->league_tier ?: 1), 'league_points' => (int) (\$user->league_points ?: 0), 'league' => \\App\\Services\\Game\\LeagueService::tierMeta((int) (\$user->league_tier ?: 1))],",
        $profCtrl
    );
    file_put_contents('app/Http/Controllers/Api/ProfileController.php', $profCtrl);
}

// 8. FRONTEND : Onglet "🏆 Ligues" dans /classements + Badge de ligue sur /profil (public/js/pages.js)
$pagesJs = file_get_contents('public/js/pages.js');
if (! str_contains($pagesJs, 'loadLeague')) {
    // Ajouter le badge de ligue sur /profil
    $pagesJs = str_replace(
        "if ($('#pAvatar')) $('#pAvatar').innerHTML = G.avatar(d.user, 64);",
        "if ($('#pAvatar')) $('#pAvatar').innerHTML = G.avatar(d.user, 64);\n    if (d.user.league && !$('#pLeague')) $('#pName').insertAdjacentHTML('afterend', `<div id=\"pLeague\" class=\"lg-badge\">${d.user.league.icon} Ligue ${G.esc(d.user.league.name)} · <b>${d.user.league_points || 0} pts</b></div>`);",
        $pagesJs
    );

    // Enrichir P.leaderboards avec l'onglet Ligues
    $newLb = <<<'JS'
  P.leaderboards = () => {
    let tc = '5m', activeTier = null;
    const tabsEl = document.querySelector('.tabs');
    if (tabsEl && !tabsEl.querySelector('[data-tc="leagues"]')) {
      tabsEl.insertAdjacentHTML('beforeend', '<button type="button" data-tc="leagues" aria-pressed="false">🏆 Ligues</button>');
    }
    const wrap = $('#lbBody') ? $('#lbBody').closest('.tablewrap') : null;

    const loadLeague = async (tier) => {
      const me = await G.loadMe();
      const t = tier || activeTier || (me && me.league_tier) || 1;
      activeTier = t;
      const r = await G.api('/leagues/' + t);
      if (!r.ok) { wrap.innerHTML = '<p class="hint">Ligue indisponible.</p>'; return; }
      const d = r.data;
      const days = Math.floor(d.seconds_left / 86400);
      const hrs = Math.floor((d.seconds_left % 86400) / 3600);
      const tiersBar = `<div class="av-cats" style="margin-bottom:12px">${d.tiers.map(x => `<button type="button" class="av-cat${x.tier === d.league.tier ? ' is-active' : ''}" data-lg="${x.tier}">${x.icon} ${G.esc(x.name)}</button>`).join('')}</div>`;
      const head = `<div class="lg-head"><div><strong>${d.league.icon} Ligue ${G.esc(d.league.name)}</strong><small>${d.league.tier < 7 ? 'Top ' + d.league.promote + ' montent en ligue supérieure' : 'Top 1 = Champion de la semaine'}${d.league.relegate ? ' · ' + d.league.relegate + ' derniers descendent' : ''}</small></div><span class="lg-time">⏳ ${days}j ${hrs}h</span></div>`;
      const rows = d.players || [];
      const list = rows.length
        ? `<div class="lb-list">${rows.map(p => `
            <a class="lb-row lg-${p.zone}" href="/joueur/${p.user_id}">
              <span class="lb-rk">${p.rank}</span>
              ${G.avatar(p, 38)}
              <div class="lb-info">
                <strong>${G.esc(p.name)}</strong>
                <small>${p.zone === 'promote' ? '▲ Zone de promotion' : (p.zone === 'champion' ? '👑 Champion' : (p.zone === 'relegate' ? '▼ Zone de relégation' : 'Maintien'))}</small>
              </div>
              <span class="lb-elo">${p.points} pts</span>
            </a>`).join('')}</div>`
        : '<p class="hint">Aucun joueur dans cette ligue pour le moment.</p>';

      wrap.innerHTML = tiersBar + head + list;
      wrap.querySelectorAll('[data-lg]').forEach(b => { b.onclick = () => loadLeague(+b.dataset.lg); });
    };

    const load = async () => {
      document.querySelectorAll('.tabs button').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.tc === tc)));
      if (!wrap) return;
      if (tc === 'leagues') return loadLeague();

      const r = await G.api('/leaderboards/' + tc);
      if (!r.ok) { wrap.innerHTML = '<p class="hint">Classement indisponible.</p>'; return; }
      const rows = r.data.players || [];
      if (!rows.length) { wrap.innerHTML = '<p class="hint">Aucun joueur classé pour le moment.</p>'; return; }

      const top3 = rows.slice(0, 3);
      const order = top3.length >= 3 ? [top3[1], top3[0], top3[2]] : top3;
      const medals = {1: '🥇', 2: '🥈', 3: '🥉'};

      const podium = `<div class="lb-podium">${order.map(p => `
        <a class="lb-pod r${p.rank}" href="/joueur/${p.user_id}">
          <span class="lb-medal">${medals[p.rank] || '#' + p.rank}</span>
          ${G.avatar(p, p.rank === 1 ? 54 : 44)}
          <strong class="lb-name">${G.esc(p.name)}</strong>
          <span class="lb-elo">${Math.round(p.rating)}</span>
        </a>`).join('')}</div>`;

      const list = `<div class="lb-list">${rows.map(p => `
        <a class="lb-row" href="/joueur/${p.user_id}">
          <span class="lb-rk">${medals[p.rank] || p.rank}</span>
          ${G.avatar(p, 38)}
          <div class="lb-info">
            <strong>${G.esc(p.name)}</strong>
            <small>${p.games_played} parties · ${p.wins}V ${p.draws}N ${p.losses}D</small>
          </div>
          <span class="lb-elo">${Math.round(p.rating)}</span>
        </a>`).join('')}</div>`;

      wrap.innerHTML = podium + list;
    };
    document.querySelectorAll('.tabs button').forEach(b => { b.onclick = () => { tc = b.dataset.tc; load(); }; });
    load();
  };
JS;
    $pagesJs = preg_replace('/  P\.leaderboards = \(\) => \{[\s\S]*?\n  \};/', $newLb, $pagesJs);
    file_put_contents('public/js/pages.js', $pagesJs);
}

// 9. STYLES CSS DES LIGUES (public/css/galsen.css)
$css = file_get_contents('public/css/galsen.css');
if (! str_contains($css, '.lg-badge')) {
    $css .= <<<'CSS'

/* Ligues hebdomadaires */
.lg-badge{display:inline-flex;align-items:center;gap:6px;margin-top:4px;padding:3px 10px;border-radius:999px;background:var(--deep);border:1px solid var(--gold);font-size:.82rem;color:var(--txt)}
.lg-badge b{color:var(--gold)}
.lg-head{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:12px;border-radius:12px;background:var(--deep);border:1px solid var(--line);margin-bottom:12px}
.lg-head strong{display:block;font-size:1.05rem;color:var(--gold)}
.lg-head small{display:block;color:var(--mute);font-size:.8rem}
.lg-time{font:600 .85rem ui-monospace,SFMono-Regular,Menlo,monospace;color:var(--txt);background:var(--panel);padding:4px 8px;border-radius:8px;white-space:nowrap}
.lb-row.lg-promote,.lb-row.lg-champion{border-left:4px solid #5fd38d}
.lb-row.lg-promote small,.lb-row.lg-champion small{color:#8ee6a4}
.lb-row.lg-relegate{border-left:4px solid var(--coral)}
.lb-row.lg-relegate small{color:#ff9a8d}
CSS;
    file_put_contents('public/css/galsen.css', $css);
}

echo "Système de Ligues hebdomadaires installé avec succès !\n";
