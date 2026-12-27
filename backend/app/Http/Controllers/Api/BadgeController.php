<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Models\User;
use App\Services\Game\BadgeService;
use App\Services\Game\LeagueService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class BadgeController extends Controller
{
    public function index(Request $request, BadgeService $svc): JsonResponse
    {
        return response()->json($svc->evaluate($request->user()));
    }

    public function recap(Request $request): JsonResponse
    {
        $u = $request->user();
        $last = DB::table('league_histories')->where('user_id', $u->id)->latest('id')->first();

        $week = null;
        if ($last) {
            $week = [
                'week_key' => $last->week_key,
                'from' => LeagueService::tierMeta((int) $last->from_tier)['name'],
                'to' => LeagueService::tierMeta((int) $last->to_tier)['name'],
                'points' => (int) $last->points,
                'rank' => (int) $last->rank,
                'outcome' => $last->outcome,
            ] + $this->weekGames($u, (string) $last->week_key);
        }

        $tier = (int) ($u->league_tier ?: 1);
        $rank = User::query()->where('is_bot', false)->where('is_guest', false)
            ->where('league_tier', $tier)->where('league_points', '>', (int) $u->league_points)->count() + 1;

        return response()->json([
            'last_week' => $week,
            'now' => ['tier' => LeagueService::tierMeta($tier)['name'], 'points' => (int) $u->league_points, 'rank' => $rank],
        ]);
    }

    private function weekGames(User $u, string $key): array
    {
        $out = ['games' => 0, 'wins' => 0, 'draws' => 0, 'losses' => 0];

        if (! preg_match('/^(\d{4})-W(\d{2})$/', $key, $m)) {
            return $out;
        }

        $tz = config('app.timezone');
        $start = Carbon::now('Africa/Dakar')->setISODate((int) $m[1], (int) $m[2])->startOfDay();
        $from = $start->copy()->setTimezone($tz);
        $to = $start->copy()->addWeek()->setTimezone($tz);

        $games = Game::query()->where('status', 'finished')
            ->where('finished_at', '>=', $from)->where('finished_at', '<', $to)
            ->whereHas('players', fn ($q) => $q->where('user_id', $u->id))->get(['id', 'winner_id']);

        foreach ($games as $g) {
            $out['games']++;
            if ($g->winner_id === null) {
                $out['draws']++;
            } elseif ((int) $g->winner_id === (int) $u->id) {
                $out['wins']++;
            } else {
                $out['losses']++;
            }
        }

        return $out;
    }

    public function check(Request $request, BadgeService $svc): JsonResponse
    {
        $u = $request->user();
        if (! $u || $u->is_guest) {
            return response()->json(["unlocked" => []]);
        }

        return response()->json(["unlocked" => $svc->checkNew($u)]);
    }
}
