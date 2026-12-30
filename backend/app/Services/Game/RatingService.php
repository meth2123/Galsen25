<?php

namespace App\Services\Game;

use App\DTOs\Game\GameResult;
use App\Enums\Game\GameMode;
use App\Enums\Game\GameStatus;
use App\Enums\Game\PieceColor;
use App\Enums\Game\TimeControl;
use App\Models\Game;
use App\Models\Rating;
use App\Models\RatingChange;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Classement : uniquement pour les parties CLASSÉES et TERMINÉES, dans le classement
 * correspondant à leur contrôle de temps (5m ou 10m). Chaque partie compte pour une période
 * Glicko-2. Transactionnel et idempotent : une partie ne peut jamais être comptabilisée deux fois.
 */
class RatingService
{
    public const START_RATING = 1500.0;
    public const START_DEVIATION = 350.0;
    public const START_VOLATILITY = 0.06;

    public function __construct(private Glicko2 $glicko) {}

    public function updateRankings(Game $game, GameResult $result): void
    {
        DB::transaction(function () use ($game, $result) {
            // Le verrou de la partie sérialise deux comptabilisations simultanées.
            $locked = Game::query()->with('players')->lockForUpdate()->findOrFail($game->getKey());

            $this->assertRankable($locked);

            if ($this->hasAlreadyBeenCounted($locked)) {
                return;
            }

            $timeControl = $locked->time_control;
            $black = $locked->players->first(fn ($p) => $p->color === PieceColor::BLACK);
            $white = $locked->players->first(fn ($p) => $p->color === PieceColor::WHITE);

            if ($black === null || $white === null) {
                throw new DomainException('La partie doit avoir deux joueurs.');
            }

            // Verrouillage dans un ordre stable (par joueur) pour éviter les interblocages.
            $rows = [];
            foreach ($locked->players->sortBy('user_id') as $player) {
                $rows[$player->color->value] = $this->lockedRating((int) $player->user_id, $timeControl);
            }

            $blackRow = $rows['black'];
            $whiteRow = $rows['white'];

            // Les deux calculs utilisent les valeurs d'AVANT la partie.
            $blackBefore = $this->snapshot($blackRow);
            $whiteBefore = $this->snapshot($whiteRow);

            $blackScore = match (true) {
                $result->winner === PieceColor::BLACK => 1.0,
                $result->winner === null => 0.5,
                default => 0.0,
            };

            $this->applyResult($locked, $blackRow, $blackBefore, $whiteBefore, $blackScore);
            $this->applyResult($locked, $whiteRow, $whiteBefore, $blackBefore, 1.0 - $blackScore);
        });
    }

    public function hasAlreadyBeenCounted(Game $game): bool
    {
        return RatingChange::query()->where('game_id', $game->getKey())->exists();
    }

    /** @return array<int, array<string, mixed>> */
    public function getLeaderboard(TimeControl $timeControl, int $limit = 50): array
    {
        $this->assertRatedControl($timeControl);

        return Rating::query()
            ->with('user:id,name')
            ->where('time_control', $timeControl->value)
            ->where('games_played', '>', 0)
            ->orderByDesc('rating')
            ->orderBy('rating_deviation')
            ->orderBy('user_id')
            ->limit($limit)
            ->get()
            ->values()
            ->map(fn (Rating $r, int $i) => [
                'rank' => $i + 1,
                'user_id' => $r->user_id,
                'name' => $r->user?->name,
                'rating' => round($r->rating, 1),
                'rating_deviation' => round($r->rating_deviation, 1),
                'games_played' => $r->games_played,
                'wins' => $r->wins,
                'losses' => $r->losses,
                'draws' => $r->draws,
            ])
            ->all();
    }

    private function assertRankable(Game $game): void
    {
        if ($game->game_mode !== GameMode::RANKED) {
            throw new DomainException('Une partie non classée ne modifie jamais un classement.');
        }

        $this->assertRatedControl($game->time_control);

        if ($game->status !== GameStatus::FINISHED) {
            throw new DomainException('Seule une partie terminée peut être classée.');
        }
    }

    private function assertRatedControl(TimeControl $timeControl): void
    {
        if (! in_array($timeControl, [TimeControl::FIVE_MINUTES, TimeControl::TEN_MINUTES], true)) {
            throw new InvalidArgumentException('Seuls les classements 5m et 10m existent.');
        }
    }

    private function lockedRating(int $userId, TimeControl $timeControl): Rating
    {
        $rating = Rating::createOrFirst(
            ['user_id' => $userId, 'time_control' => $timeControl->value],
            [
                'rating' => self::START_RATING,
                'rating_deviation' => self::START_DEVIATION,
                'volatility' => self::START_VOLATILITY,
                'games_played' => 0,
                'wins' => 0,
                'losses' => 0,
                'draws' => 0,
            ],
        );

        return Rating::query()->whereKey($rating->getKey())->lockForUpdate()->firstOrFail();
    }

    private function snapshot(Rating $row): array
    {
        return [
            'rating' => (float) $row->rating,
            'rd' => (float) $row->rating_deviation,
            'vol' => (float) $row->volatility,
        ];
    }

    private function applyResult(Game $game, Rating $row, array $self, array $opponent, float $score): void
    {
        $new = $this->glicko->update($self, [[
            'rating' => $opponent['rating'],
            'rd' => $opponent['rd'],
            'score' => $score,
        ]]);

        $row->rating = $new['rating'];
        $row->rating_deviation = $new['rd'];
        $row->volatility = $new['vol'];
        $row->games_played++;

        match (true) {
            $score === 1.0 => $row->wins++,
            $score === 0.0 => $row->losses++,
            default => $row->draws++,
        };

        $row->save();

        RatingChange::create([
            'game_id' => $game->id,
            'user_id' => $row->user_id,
            'time_control' => $game->time_control->value,
            'result' => match (true) {
                $score === 1.0 => 'win',
                $score === 0.0 => 'loss',
                default => 'draw',
            },
            'rating_before' => $self['rating'],
            'rating_after' => $new['rating'],
            'deviation_before' => $self['rd'],
            'deviation_after' => $new['rd'],
            'volatility_before' => $self['vol'],
            'volatility_after' => $new['vol'],
        ]);
    }
}
