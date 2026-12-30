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