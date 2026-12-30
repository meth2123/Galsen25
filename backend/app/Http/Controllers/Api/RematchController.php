<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Services\Game\GameInviteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class RematchController extends Controller
{
    public function show(Request $request, Game $game, GameInviteService $invites): JsonResponse
    {
        Gate::authorize('view', $game);

        return response()->json($invites->rematchState($request->user(), $game));
    }

    public function store(Request $request, Game $game, GameInviteService $invites): JsonResponse
    {
        Gate::authorize('view', $game);

        return response()->json($invites->rematch($request->user(), $game));
    }
}
