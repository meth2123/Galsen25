<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Game\FriendService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlayerController extends Controller
{
    public function search(Request $request, FriendService $friends): JsonResponse
    {
        $q = trim((string) preg_replace('/[%_\\\\]/', '', (string) $request->query('q', '')));

        if (mb_strlen($q) < 3) {
            return response()->json(['players' => []]);
        }

        $me = $request->user();

        $players = User::query()
            ->where('id', '!=', $me->id)
            ->where('is_bot', false)
            ->where('is_guest', false)
            ->whereNotIn('id', app(\App\Services\Game\BlockService::class)->hiddenIds($me))
            ->where('name', 'like', '%' . $q . '%')
            ->orderBy('name')
            ->limit(10)
            ->get(['id', 'name'])
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'relation' => $friends->relation($me, $u),
            ])
            ->values();

        return response()->json(['players' => $players]);
    }
}
