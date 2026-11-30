<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Game\PlayerStatsService;
use Illuminate\Http\JsonResponse;

class PlayerProfileController extends Controller
{
    /** Public. Ni e-mail ni données privées ; les robots et les invités n'ont pas de profil. */
    public function show(User $user, PlayerStatsService $stats): JsonResponse
    {
        abort_if($user->is_bot || $user->is_guest || $user->deleted_at !== null, 404);

        return response()->json($stats->profile($user));
    }
}
