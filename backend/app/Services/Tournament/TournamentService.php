<?php

namespace App\Services\Tournament;

use App\Actions\Game\StartGameAction;
use App\Enums\Game\GameMode;
use App\Enums\Game\GameStatus;
use App\Enums\Game\PieceColor;
use App\Models\Game;
use App\Models\Rating;
use App\Models\Tournament;
use App\Models\TournamentInvitation;
use App\Models\TournamentMatch;
use App\Models\TournamentPlayer;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Tournois créés par les joueurs. Les parties de tournoi sont TOUJOURS amicales (jamais classées).
 *  - Élimination directe : tableau à têtes de série, byes pour les têtes de série quand le nombre n'est pas une puissance de 2 ;
 *    un nul est rejoué (couleurs inversées), 3 nuls au maximum, puis le mieux classé passe.
 *  - Système suisse : log2(n) + 1 rondes (au plus n - 1), victoire 1, nul 0,5, bye 1 ; départage par Buchholz.
 */
class TournamentService
{
    public const MAX_ACTIVE_PER_CREATOR = 3;
    public const MAX_PENDING_INVITES = 64;
    public const MAX_GAMES_PER_MATCH = 3;
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    // ------------------------------------------------------------------ inscriptions

    public function create(User $creator, array $d): Tournament
    {
        $active = Tournament::query()
            ->where('creator_id', $creator->id)
            ->whereIn('status', ['registration', 'running'])
            ->count();

        if ($active >= self::MAX_ACTIVE_PER_CREATOR) {
            $this->fail('name', 'Vous avez déjà ' . self::MAX_ACTIVE_PER_CREATOR . ' tournois en cours : terminez ou annulez-en un.');
        }

        return DB::transaction(function () use ($creator, $d) {
            $t = Tournament::create([
                'creator_id' => $creator->id,
                'name' => $d['name'],
                'description' => $d['description'] ?? null,
                'format' => $d['format'],
                'time_control' => $d['time_control'],
                'access' => $d['access'],
                'code' => $this->newCode(),
                'max_players' => $d['max_players'],
                'status' => 'registration',
            ]);

            if ($d['play'] ?? true) {
                TournamentPlayer::create(['tournament_id' => $t->id, 'user_id' => $creator->id]);
            }

            return $t;
        });
    }

    public function findByCode(string $code): ?Tournament
    {
        return Tournament::query()->where('code', strtoupper(trim($code)))->first();
    }

    public function join(User $user, Tournament $t, ?string $code = null): void
    {
        DB::transaction(function () use ($user, $t, $code) {
            $t = $this->lock($t);

            if ($t->status !== 'registration') {
                $this->fail('tournament', 'Les inscriptions sont closes.');
            }

            if ($this->isPlayer($t, $user)) {
                $this->fail('tournament', 'Vous êtes déjà inscrit.');
            }

            $invitation = TournamentInvitation::query()
                ->where('tournament_id', $t->id)->where('user_id', $user->id)->where('status', 'pending')->first();

            $codeOk = $code !== null && strtoupper(trim($code)) === $t->code;
            $allowed = $t->access === 'open' || (int) $t->creator_id === (int) $user->id || $invitation !== null || $codeOk;

            if (! $allowed) {
                $this->fail('tournament', 'Ce tournoi est privé : il faut une invitation ou le code.');
            }

            if (TournamentPlayer::query()->where('tournament_id', $t->id)->count() >= $t->max_players) {
                $this->fail('tournament', 'Le tournoi est complet.');
            }

            TournamentPlayer::create(['tournament_id' => $t->id, 'user_id' => $user->id]);
            $invitation?->update(['status' => 'accepted']);
        });
    }

    public function leave(User $user, Tournament $t): void
    {
        DB::transaction(function () use ($user, $t) {
            $t = $this->lock($t);

            if ($t->status !== 'registration') {
                $this->fail('tournament', 'Le tournoi a déjà commencé : on ne peut plus se retirer.');
            }

            $deleted = TournamentPlayer::query()->where('tournament_id', $t->id)->where('user_id', $user->id)->delete();

            if (! $deleted) {
                $this->fail('tournament', "Vous n'êtes pas inscrit.");
            }
        });
    }

    public function invite(User $creator, Tournament $t, User $target): TournamentInvitation
    {
        $this->assertCreator($creator, $t);

        if ($t->status !== 'registration') {
            $this->fail('user', 'Les inscriptions sont closes.');
        }

        if ($target->is($creator) || $target->is_bot || $target->is_guest) {
            $this->fail('user', 'Ce joueur ne peut pas être invité.');
        }

        if ($this->isPlayer($t, $target)) {
            $this->fail('user', 'Ce joueur est déjà inscrit.');
        }

        $pending = TournamentInvitation::query()->where('tournament_id', $t->id)->where('status', 'pending')->count();

        if ($pending >= self::MAX_PENDING_INVITES) {
            $this->fail('user', 'Trop d’invitations en attente pour ce tournoi.');
        }

        $inv = TournamentInvitation::firstOrNew(['tournament_id' => $t->id, 'user_id' => $target->id]);

        if ($inv->exists && $inv->status === 'pending') {
            $this->fail('user', 'Ce joueur est déjà invité.');
        }

        $inv->fill(['invited_by' => $creator->id, 'status' => 'pending'])->save();
        app(\App\Services\Notify\PushNotifier::class)->tournamentInvite($target, $t, $creator);

        return $inv;
    }

    public function cancelInvitation(User $creator, Tournament $t, User $target): void
    {
        $this->assertCreator($creator, $t);

        TournamentInvitation::query()
            ->where('tournament_id', $t->id)->where('user_id', $target->id)->where('status', 'pending')
            ->update(['status' => 'cancelled']);
    }

    public function declineInvitation(User $user, Tournament $t): void
    {
        $n = TournamentInvitation::query()
            ->where('tournament_id', $t->id)->where('user_id', $user->id)->where('status', 'pending')
            ->update(['status' => 'declined']);

        if ($n === 0) {
            $this->fail('tournament', 'Aucune invitation à refuser.');
        }
    }

    public function cancel(User $creator, Tournament $t): void
    {
        DB::transaction(function () use ($creator, $t) {
            $t = $this->lock($t);
            $this->assertCreator($creator, $t);

            if (! in_array($t->status, ['registration', 'running'], true)) {
                $this->fail('tournament', 'Ce tournoi est déjà terminé ou annulé.');
            }

            $t->update(['status' => 'cancelled']); // les parties en cours se terminent, plus aucune nouvelle ne démarre
            TournamentInvitation::query()->where('tournament_id', $t->id)->where('status', 'pending')->update(['status' => 'cancelled']);
        });
    }

    // ------------------------------------------------------------------ démarrage

    public function start(User $creator, Tournament $t): void
    {
        DB::transaction(function () use ($creator, $t) {
            $t = $this->lock($t);
            $this->assertCreator($creator, $t);

            if ($t->status !== 'registration') {
                $this->fail('tournament', 'Ce tournoi a déjà démarré.');
            }

            $players = TournamentPlayer::query()->where('tournament_id', $t->id)->get();

            if ($players->count() < 2) {
                $this->fail('tournament', 'Il faut au moins 2 joueurs pour démarrer.');
            }

            $this->assignSeeds($t, $players);
            $players = TournamentPlayer::query()->where('tournament_id', $t->id)->orderBy('seed')->get();

            $t->status = 'running';
            $t->started_at = now();
            $t->current_round = 1;

            if ($t->format === 'swiss') {
                $t->rounds_total = $this->swissRounds($players->count());
                $t->save();
                $this->createSwissRound($t, 1);
            } else {
                $this->buildBracket($t, $players);
            }
        });
    }

    private function assignSeeds(Tournament $t, Collection $players): void
    {
        $ratings = Rating::query()
            ->whereIn('user_id', $players->pluck('user_id'))
            ->where('time_control', $t->time_control->value)
            ->pluck('rating', 'user_id');

        $ordered = $players->shuffle()->sortByDesc(fn ($p) => (float) ($ratings[$p->user_id] ?? 1500.0))->values();

        foreach ($ordered as $i => $p) {
            $p->update(['seed' => $i + 1]);
        }
    }

    private function ceilLog2(int $n): int
    {
        $r = 0;
        for ($s = 1; $s < $n; $s *= 2) {
            $r++;
        }

        return $r;
    }

    private function swissRounds(int $n): int
    {
        return max(1, min($n - 1, $this->ceilLog2($n) + 1));
    }

    // ------------------------------------------------------------------ élimination directe

    private function buildBracket(Tournament $t, Collection $players): void
    {
        $n = $players->count();
        $rounds = $this->ceilLog2($n);
        $size = 1 << $rounds;

        $t->rounds_total = $rounds;
        $t->save();

        $bySeed = $players->mapWithKeys(fn ($p) => [(int) $p->seed => (int) $p->user_id]);

        // Ordre classique des têtes de série : 1 contre le dernier, etc. (1,8,4,5,2,7,3,6 pour 8 places)
        $order = [1];
        for ($k = 1; $k < $size; $k *= 2) {
            $next = [];
            foreach ($order as $s) {
                $next[] = $s;
                $next[] = 2 * $k + 1 - $s;
            }
            $order = $next;
        }

        for ($r = 1; $r <= $rounds; $r++) {
            for ($slot = 0; $slot < ($size >> $r); $slot++) {
                TournamentMatch::create([
                    'tournament_id' => $t->id,
                    'round' => $r,
                    'slot' => $slot,
                    'player1_id' => $r === 1 ? $bySeed->get($order[2 * $slot]) : null,
                    'player2_id' => $r === 1 ? $bySeed->get($order[2 * $slot + 1]) : null,
                    'status' => 'pending',
                ]);
            }
        }

        $first = TournamentMatch::query()->where('tournament_id', $t->id)->where('round', 1)->orderBy('slot')->get();

        foreach ($first as $m) { // byes : le joueur seul passe d'office
            if (($m->player1_id === null) !== ($m->player2_id === null)) {
                $winner = (int) ($m->player1_id ?? $m->player2_id);
                $m->forceFill(['status' => 'finished', 'result' => 'bye', 'winner_id' => $winner])->save();
                $this->advance($t, $m, $winner);
            }
        }

        foreach (TournamentMatch::query()->where('tournament_id', $t->id)->where('round', 1)->orderBy('slot')->get() as $m) {
            if ($m->player1_id !== null && $m->player2_id !== null && $m->status === 'pending') {
                $this->startMatchGame($t, $m);
            }
        }
    }

    private function advance(Tournament $t, TournamentMatch $m, int $winnerId): void
    {
        if ($m->round >= $t->rounds_total) {
            $this->finishTournament($t, $winnerId);

            return;
        }

        $next = TournamentMatch::query()
            ->where('tournament_id', $t->id)
            ->where('round', $m->round + 1)
            ->where('slot', intdiv($m->slot, 2))
            ->lockForUpdate()
            ->firstOrFail();

        $next->{$m->slot % 2 === 0 ? 'player1_id' : 'player2_id'} = $winnerId;
        $next->save();

        if ($next->player1_id !== null && $next->player2_id !== null && $next->status === 'pending') {
            $this->startMatchGame($t, $next);
        }
    }

    private function settleElimination(Tournament $t, TournamentMatch $m, ?int $winnerId, Game $g): void
    {
        if ($winnerId === null) {
            if ($m->games_played < self::MAX_GAMES_PER_MATCH) {
                $g->loadMissing('players');
                $lastWhite = $g->players->first(fn ($p) => $p->color === PieceColor::WHITE)->user_id;
                $this->startMatchGame($t, $m, (int) $lastWhite); // revanche : couleurs inversées

                return;
            }

            $seeds = TournamentPlayer::query()
                ->where('tournament_id', $t->id)
                ->whereIn('user_id', [$m->player1_id, $m->player2_id])
                ->pluck('seed', 'user_id');

            $winnerId = ($seeds[$m->player1_id] ?? 99) <= ($seeds[$m->player2_id] ?? 99) ? (int) $m->player1_id : (int) $m->player2_id;
            $m->note = 'seed';
        }

        $m->forceFill([
            'winner_id' => $winnerId,
            'result' => $winnerId === (int) $m->player1_id ? 'p1' : 'p2',
            'status' => 'finished',
        ])->save();

        $this->advance($t, $m, $winnerId);
    }

    // ------------------------------------------------------------------ système suisse

    public function standings(Tournament $t): array
    {
        $players = TournamentPlayer::query()->where('tournament_id', $t->id)->get();
        $matches = TournamentMatch::query()->where('tournament_id', $t->id)->where('status', 'finished')->get();

        $score = [];
        $opps = [];

        foreach ($players as $p) {
            $score[(int) $p->user_id] = 0.0;
            $opps[(int) $p->user_id] = [];
        }

        foreach ($matches as $m) {
            $a = (int) $m->player1_id;

            if ($m->player2_id === null) { // bye
                $score[$a] = ($score[$a] ?? 0.0) + 1;

                continue;
            }

            $b = (int) $m->player2_id;
            $opps[$a][] = $b;
            $opps[$b][] = $a;

            if ($m->result === 'p1') {
                $score[$a] += 1;
            } elseif ($m->result === 'p2') {
                $score[$b] += 1;
            } else {
                $score[$a] += 0.5;
                $score[$b] += 0.5;
            }
        }

        $rows = [];
        foreach ($players as $p) {
            $id = (int) $p->user_id;
            $rows[] = [
                'user_id' => $id,
                'seed' => (int) $p->seed,
                'score' => $score[$id],
                'buchholz' => array_sum(array_map(fn ($o) => $score[$o] ?? 0.0, $opps[$id])),
            ];
        }

        usort($rows, fn ($x, $y) => [$y['score'], $y['buchholz'], $x['seed']] <=> [$x['score'], $x['buchholz'], $y['seed']]);

        return $rows;
    }

    private function createSwissRound(Tournament $t, int $round): void
    {
        $ids = array_column($this->standings($t), 'user_id');
        $played = [];
        $hadBye = [];

        foreach (TournamentMatch::query()->where('tournament_id', $t->id)->get() as $m) {
            if ($m->player2_id === null) {
                $hadBye[(int) $m->player1_id] = true;

                continue;
            }

            $a = (int) $m->player1_id;
            $b = (int) $m->player2_id;
            $played[min($a, $b) . '-' . max($a, $b)] = true;
        }

        $byeId = null;

        if (count($ids) % 2 === 1) { // nombre impair : le moins bien classé sans bye en reçoit un
            foreach (array_reverse($ids) as $id) {
                if (! isset($hadBye[$id])) {
                    $byeId = $id;
                    break;
                }
            }
            $byeId ??= end($ids);
            $ids = array_values(array_diff($ids, [$byeId]));
        }

        if ($round === 1) {
            $half = intdiv(count($ids), 2);
            $pairs = [];
            for ($i = 0; $i < $half; $i++) {
                $pairs[] = [$ids[$i], $ids[$i + $half]];
            }
        } else {
            $pairs = $this->pairSwiss($ids, $played);
        }

        $t->current_round = $round;
        $t->save();

        $slot = 0;
        $started = [];

        foreach ($pairs as [$a, $b]) {
            $started[] = TournamentMatch::create([
                'tournament_id' => $t->id, 'round' => $round, 'slot' => $slot++,
                'player1_id' => $a, 'player2_id' => $b, 'status' => 'pending',
            ]);
        }

        if ($byeId !== null) {
            TournamentMatch::create([
                'tournament_id' => $t->id, 'round' => $round, 'slot' => $slot,
                'player1_id' => $byeId, 'player2_id' => null,
                'status' => 'finished', 'result' => 'bye', 'winner_id' => $byeId,
            ]);
        }

        foreach ($started as $m) {
            $this->startMatchGame($t, $m);
        }
    }

    /** Apparie dans l'ordre du classement, sans revanche ; si c'est impossible, on tolère une revanche. */
    private function pairSwiss(array $ids, array $played): array
    {
        $budget = 20000;

        $solve = function (array $rest) use (&$solve, $played, &$budget): ?array {
            if ($rest === []) {
                return [];
            }

            if (--$budget < 0) {
                return null;
            }

            $first = array_shift($rest);

            foreach ($rest as $k => $other) {
                if (isset($played[min($first, $other) . '-' . max($first, $other)])) {
                    continue;
                }

                $left = $rest;
                unset($left[$k]);
                $sub = $solve(array_values($left));

                if ($sub !== null) {
                    return array_merge([[$first, $other]], $sub);
                }
            }

            return null;
        };

        $pairs = $solve($ids);

        if ($pairs !== null) {
            return $pairs;
        }

        $pairs = [];
        $rest = $ids;

        while ($rest !== []) {
            $a = array_shift($rest);
            $pick = null;

            foreach ($rest as $k => $c) {
                if (! isset($played[min($a, $c) . '-' . max($a, $c)])) {
                    $pick = $k;
                    break;
                }
            }

            $pick ??= array_key_first($rest);
            $pairs[] = [$a, $rest[$pick]];
            unset($rest[$pick]);
            $rest = array_values($rest);
        }

        return $pairs;
    }

    private function settleSwiss(Tournament $t, TournamentMatch $m, ?int $winnerId): void
    {
        $m->forceFill([
            'winner_id' => $winnerId,
            'result' => $winnerId === null ? 'draw' : ($winnerId === (int) $m->player1_id ? 'p1' : 'p2'),
            'status' => 'finished',
        ])->save();

        $open = TournamentMatch::query()
            ->where('tournament_id', $t->id)->where('round', $t->current_round)->where('status', '!=', 'finished')->exists();

        if ($open) {
            return;
        }

        if ($t->current_round >= $t->rounds_total) {
            $this->finishTournament($t, $this->standings($t)[0]['user_id'] ?? null);

            return;
        }

        $this->createSwissRound($t, $t->current_round + 1);
    }

    // ------------------------------------------------------------------ parties

    private function startMatchGame(Tournament $t, TournamentMatch $m, ?int $blackId = null): void
    {
        $p1 = (int) $m->player1_id;
        $p2 = (int) $m->player2_id;

        $blackId ??= random_int(0, 1) === 1 ? $p1 : $p2;
        $whiteId = $blackId === $p1 ? $p2 : $p1;

        $game = app(StartGameAction::class)->execute(
            User::findOrFail($blackId), User::findOrFail($whiteId), GameMode::CASUAL, $t->time_control,
        );

        $game->forceFill(['tournament_id' => $t->id, 'tournament_match_id' => $m->id])->save();
        $m->forceFill(['game_id' => $game->id, 'status' => 'playing', 'games_played' => $m->games_played + 1])->save();
        app(\App\Services\Notify\PushNotifier::class)->tournamentGame($t, $game, [$blackId, $whiteId]);
    }

    /** Appelée à la fin de chaque partie. Idempotente : sans effet si la partie n'est pas celle du match en cours. */
    public function onGameFinished(Game $game): void
    {
        if ($game->tournament_match_id === null) {
            return;
        }

        DB::transaction(function () use ($game) {
            $m = TournamentMatch::query()->lockForUpdate()->find($game->tournament_match_id);

            if ($m === null || $m->status !== 'playing' || (int) $m->game_id !== (int) $game->id) {
                return;
            }

            $t = Tournament::query()->lockForUpdate()->find($m->tournament_id);

            if ($t === null || $t->status !== 'running') {
                return;
            }

            $g = Game::query()->find($game->id);

            if ($g === null || $g->status !== GameStatus::FINISHED) {
                return;
            }

            $winnerId = $g->winner_id === null ? null : (int) $g->winner_id;

            $t->format === 'swiss'
                ? $this->settleSwiss($t, $m, $winnerId)
                : $this->settleElimination($t, $m, $winnerId, $g);

            \App\Events\Game\TournamentUpdated::dispatch((int) $t->id, ['tournament_id' => (int) $t->id, 'at' => now()->timestamp]);
        });
    }

    // ------------------------------------------------------------------ modération

    public function adminCancel(Tournament $t): void
    {
        DB::transaction(function () use ($t) {
            $t = $this->lock($t);

            if (! in_array($t->status, ['registration', 'running'], true)) {
                $this->fail('tournament', 'Ce tournoi est déjà terminé ou annulé.');
            }

            $t->update(['status' => 'cancelled']);
            TournamentInvitation::query()->where('tournament_id', $t->id)->where('status', 'pending')->update(['status' => 'cancelled']);
        });
    }

    /** Fixe le résultat d'un match non terminé (null = nul, suisse seulement). */
    public function adminSettle(Tournament $t, TournamentMatch $m, ?int $winnerId): void
    {
        DB::transaction(function () use ($t, $m, $winnerId) {
            $t = $this->lock($t);
            $m = TournamentMatch::query()->lockForUpdate()->findOrFail($m->id);

            if ($t->status !== 'running') {
                $this->fail('tournament', "Le tournoi n'est pas en cours.");
            }

            if ($m->status === 'finished' || $m->player1_id === null || $m->player2_id === null) {
                $this->fail('tournament', 'Ce match ne peut pas être modifié.');
            }

            if ($winnerId === null && $t->format !== 'swiss') {
                $this->fail('tournament', 'Un nul est impossible en élimination directe.');
            }

            $m->note = 'admin';

            $t->format === 'swiss'
                ? $this->settleSwiss($t, $m, $winnerId)
                : $this->settleElimination($t, $m, $winnerId, ($m->game_id ? Game::query()->find($m->game_id) : null) ?? new Game());
        });
    }

    public function adminExclude(Tournament $t, User $target): void
    {
        DB::transaction(function () use ($t, $target) {
            $t = $this->lock($t);

            if ($t->status === 'registration') {
                $n = TournamentPlayer::query()->where('tournament_id', $t->id)->where('user_id', $target->id)->delete();
                TournamentInvitation::query()->where('tournament_id', $t->id)->where('user_id', $target->id)->where('status', 'pending')->update(['status' => 'cancelled']);

                if (! $n) {
                    $this->fail('user', "Ce joueur n'est pas inscrit.");
                }

                return;
            }

            if ($t->status !== 'running' || $t->format !== 'elimination') {
                $this->fail('tournament', 'En suisse ou après la fin, corrigez les résultats ou annulez le tournoi.');
            }

            $m = TournamentMatch::query()->where('tournament_id', $t->id)->where('status', '!=', 'finished')
                ->where(fn ($q) => $q->where('player1_id', $target->id)->orWhere('player2_id', $target->id))->first();

            if ($m === null || $m->player1_id === null || $m->player2_id === null) {
                $this->fail('user', "Ce joueur n'a pas de match en cours avec un adversaire connu.");
            }

            $opp = (int) $m->player1_id === (int) $target->id ? (int) $m->player2_id : (int) $m->player1_id;
            $this->adminSettle($t, $m, $opp);
        });
    }

    /** Rattrape les parties terminées dont la mise à jour du tournoi n'a pas eu lieu. */
    public function sync(Tournament $t): void
    {
        if ($t->status !== 'running') {
            return;
        }

        $playing = TournamentMatch::query()
            ->where('tournament_id', $t->id)->where('status', 'playing')->whereNotNull('game_id')->get();

        foreach ($playing as $m) {
            $g = Game::query()->find($m->game_id);

            if ($g !== null && $g->status === GameStatus::FINISHED) {
                $this->onGameFinished($g);
            }
        }
    }

    private function finishTournament(Tournament $t, ?int $winnerId): void
    {
        $t->forceFill(['status' => 'finished', 'winner_id' => $winnerId, 'finished_at' => now()])->save();

        $ids = TournamentPlayer::query()->where('tournament_id', $t->id)->pluck('user_id')->all();
        $winnerName = $winnerId ? User::query()->whereKey($winnerId)->value('name') : null;
        app(\App\Services\Notify\PushNotifier::class)->tournamentFinished($t, $ids, $winnerName);
    }

    // ------------------------------------------------------------------ lecture

    public function canView(Tournament $t, ?User $user, bool $codeOk = false): bool
    {
        if ($t->access === 'open' || $codeOk) {
            return true;
        }

        if ($user === null) {
            return false;
        }

        if ((int) $t->creator_id === (int) $user->id || $this->isPlayer($t, $user)) {
            return true;
        }

        return TournamentInvitation::query()
            ->where('tournament_id', $t->id)->where('user_id', $user->id)->whereIn('status', ['pending', 'accepted'])->exists();
    }

    public function summary(Tournament $t, ?User $viewer = null): array
    {
        return [
            'id' => $t->id,
            'name' => $t->name,
            'format' => $t->format,
            'time_control' => $t->time_control->value,
            'access' => $t->access,
            'status' => $t->status,
            'players_count' => (int) ($t->players_count ?? $t->players()->count()),
            'max_players' => $t->max_players,
            'creator' => $t->creator?->name,
            'is_creator' => $viewer !== null && (int) $t->creator_id === (int) $viewer->id,
            'created_at' => $t->created_at?->toIso8601String(),
        ];
    }

    public function present(Tournament $t, ?User $viewer, bool $codeOk = false): array
    {
        $t->loadMissing('creator:id,name');

        $players = TournamentPlayer::query()->with('user:id,name')->where('tournament_id', $t->id)->orderBy('seed')->orderBy('id')->get();
        $info = $players->mapWithKeys(fn ($p) => [(int) $p->user_id => ['id' => (int) $p->user_id, 'name' => $p->user?->name, 'seed' => $p->seed]]);
        $side = fn ($id) => $id === null ? null : ($info[(int) $id] ?? ['id' => (int) $id, 'name' => '—', 'seed' => null]);
        $matches = TournamentMatch::query()->where('tournament_id', $t->id)->orderBy('round')->orderBy('slot')->get();

        $vid = $viewer?->id;
        $isCreator = $viewer !== null && (int) $t->creator_id === (int) $viewer->id;
        $isMine = fn ($m) => $vid !== null && in_array($vid, [(int) $m->player1_id, (int) $m->player2_id], true);
        $mine = $vid !== null && $info->has((int) $vid);
        $invitation = $vid === null ? null : TournamentInvitation::query()
            ->where('tournament_id', $t->id)->where('user_id', $vid)->where('status', 'pending')->first();
        $registered = $viewer !== null && ! $viewer->is_guest;

        $rounds = $matches->groupBy('round')->map(fn ($ms, $round) => [
            'round' => (int) $round,
            'matches' => $ms->map(fn ($m) => [
                'id' => $m->id,
                'slot' => $m->slot,
                'p1' => $side($m->player1_id),
                'p2' => $side($m->player2_id),
                'status' => $m->status,
                'result' => $m->result,
                'winner_id' => $m->winner_id ? (int) $m->winner_id : null,
                'game_id' => $m->game_id,
                'games_played' => $m->games_played,
                'note' => $m->note,
                'mine' => $isMine($m),
            ])->values(),
        ])->values();

        $standings = [];
        if ($t->format === 'swiss' && $t->status !== 'registration') {
            $standings = array_map(
                fn ($r) => $r + ['name' => $info[$r['user_id']]['name'] ?? '—'],
                $this->standings($t)
            );
        }

        $current = $t->format === 'swiss'
            ? (int) $t->current_round
            : (int) ($matches->where('status', '!=', 'finished')->min('round') ?? $t->rounds_total);

        $invites = [];
        if ($isCreator) {
            $invites = TournamentInvitation::query()->with('user:id,name')
                ->where('tournament_id', $t->id)->whereIn('status', ['pending', 'declined'])->latest('id')->get()
                ->map(fn ($i) => ['user_id' => (int) $i->user_id, 'name' => $i->user?->name, 'status' => $i->status])->values()->all();
        }

        return $this->summary($t, $viewer) + [
            'description' => $t->description,
            'rounds_total' => $t->rounds_total,
            'current_round' => $current,
            'started_at' => $t->started_at?->toIso8601String(),
            'finished_at' => $t->finished_at?->toIso8601String(),
            'code' => $isCreator ? $t->code : null,
            'winner' => $t->winner_id ? ($info[(int) $t->winner_id] ?? null) : null,
            'players' => $players->map(fn ($p) => $info[(int) $p->user_id])->values()->all(),
            'standings' => $standings,
            'rounds' => $rounds,
            'invitations' => $invites,
            'my' => [
                'registered' => $mine,
                'is_creator' => $isCreator,
                'invited' => $invitation !== null,
                'game_id' => $matches->first(fn ($m) => $m->status === 'playing' && $isMine($m))?->game_id,
                'can_join' => $registered && $t->status === 'registration' && ! $mine
                    && $players->count() < $t->max_players
                    && ($t->access === 'open' || $isCreator || $invitation !== null || $codeOk),
            ],
        ];
    }

    // ------------------------------------------------------------------ utilitaires

    private function lock(Tournament $t): Tournament
    {
        return Tournament::query()->lockForUpdate()->findOrFail($t->id);
    }

    private function isPlayer(Tournament $t, User $user): bool
    {
        return TournamentPlayer::query()->where('tournament_id', $t->id)->where('user_id', $user->id)->exists();
    }

    private function assertCreator(User $user, Tournament $t): void
    {
        if ((int) $t->creator_id !== (int) $user->id) {
            throw new AuthorizationException('Seul le créateur du tournoi peut faire cela.');
        }
    }

    private function newCode(): string
    {
        for ($try = 0; $try < 10; $try++) {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }

            if (! Tournament::query()->where('code', $code)->exists()) {
                return $code;
            }
        }

        throw new \RuntimeException('Impossible de générer un code.');
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}
