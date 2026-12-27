<?php

namespace App\Http\Controllers\Api;

use App\Enums\Game\TimeControl;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Game\RatingService;
use Illuminate\Http\JsonResponse;

class LeaderboardController extends Controller
{
    public function show(string $timeControl, RatingService $ratings): JsonResponse
    {
        $control = TimeControl::from($timeControl);
        $players = collect($ratings->getLeaderboard($control));
        $users = User::whereIn('id', $players->pluck('user_id'))
            ->get(['id', 'avatar', 'country_code'])
            ->keyBy('id');

        $enriched = $players->map(function ($p) use ($users) {
            $row = is_array($p) ? $p : (array) $p;
            $u = $users->get($row['user_id'] ?? null);
            $row['avatar'] = $u?->avatar ?: 'Galsen-1';
            $row['country_code'] = strtolower($u?->country_code ?: 'sn');
            return $row;
        })->values();

        return response()->json([
            'time_control' => $control->value,
            'players' => $enriched,
        ]);
    }
}