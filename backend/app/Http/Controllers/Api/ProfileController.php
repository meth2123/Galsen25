<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Models\Rating;
use App\Models\RatingChange;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        $user = $request->user();

        $ratings = Rating::query()->where('user_id', $user->id)->get()
            ->keyBy(fn (Rating $r) => $r->time_control->value);

        $games = Game::query()
            ->whereHas('players', fn ($q) => $q->where('user_id', $user->id))
            ->with('players.user:id,name,is_bot')
            ->latest('id')
            ->limit(30)
            ->get();

        $changes = RatingChange::query()
            ->where('user_id', $user->id)
            ->whereIn('game_id', $games->pluck('id'))
            ->get()
            ->keyBy('game_id');

        return response()->json([
            'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'avatar' => $user->avatar ?: 'avatar-1.svg', 'country_code' => strtolower($user->country_code ?: 'sn'), 'league_tier' => (int) ($user->league_tier ?: 1), 'league_points' => (int) ($user->league_points ?: 0), 'league' => \App\Services\Game\LeagueService::tierMeta((int) ($user->league_tier ?: 1))],
            'ratings' => collect(['5m', '10m'])->mapWithKeys(function (string $tc) use ($ratings) {
                $r = $ratings->get($tc);

                return [$tc => [
                    'rating' => $r ? round($r->rating, 1) : null,
                    'games_played' => $r?->games_played ?? 0,
                    'wins' => $r?->wins ?? 0,
                    'losses' => $r?->losses ?? 0,
                    'draws' => $r?->draws ?? 0,
                ]];
            }),
            'games' => $games->map(function (Game $g) use ($user, $changes) {
                $opponent = $g->players->first(fn ($p) => (int) $p->user_id !== (int) $user->id);
                $result = $g->status->value !== 'finished'
                    ? 'playing'
                    : ($g->winner_id === null ? 'draw' : ((int) $g->winner_id === (int) $user->id ? 'win' : 'loss'));
                $change = $changes->get($g->id);

                return [
                    'id' => $g->id,
                    'mode' => $g->game_mode->value,
                    'time_control' => $g->time_control->value,
                    'opponent' => $opponent?->user?->name,
                    'vs_ai' => $g->ai_difficulty !== null,
                    'result' => $result,
                    'rating_change' => $change ? round($change->rating_after - $change->rating_before, 1) : null,
                    'date' => ($g->finished_at ?? $g->started_at)?->toIso8601String(),
                ];
            })->values(),
        ]);
    }
}
