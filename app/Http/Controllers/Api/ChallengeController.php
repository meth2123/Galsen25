<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GameInvite;
use App\Services\Game\GameInviteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChallengeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $me = $request->user();
        $now = now();

        $received = GameInvite::query()
            ->with('creator:id,name')
            ->where('invited_user_id', $me->id)
            ->where('status', 'open')
            ->where('expires_at', '>', $now)
            ->latest('id')
            ->get()
            ->map(fn (GameInvite $i) => [
                'code' => $i->code,
                'from' => $i->creator?->name,
                'game_mode' => $i->game_mode->value,
                'time_control' => $i->time_control->value,
                'rematch' => $i->rematch_of !== null,
            ])->values();

        $sent = GameInvite::query()
            ->with('invited:id,name')
            ->where('creator_id', $me->id)
            ->whereNotNull('invited_user_id')
            ->where(function ($q) use ($now) {
                $q->where(fn ($w) => $w->where('status', 'open')->where('expires_at', '>', $now))
                    ->orWhere(fn ($w) => $w->where('status', 'accepted')->where('updated_at', '>=', $now->copy()->subMinutes(10)));
            })
            ->latest('id')
            ->get()
            ->map(fn (GameInvite $i) => [
                'code' => $i->code,
                'to' => $i->invited?->name,
                'status' => $i->status,
                'game_id' => $i->game_id,
                'time_control' => $i->time_control->value,
                'rematch' => $i->rematch_of !== null,
                'accepted_seconds_ago' => $i->status === 'accepted' ? max(0, $now->timestamp - $i->updated_at->timestamp) : null,
            ])->values();

        return response()->json(['received' => $received, 'sent' => $sent]);
    }

    public function decline(Request $request, string $code, GameInviteService $invites): JsonResponse
    {
        $invites->decline($request->user(), $code);

        return response()->json(['status' => 'declined']);
    }
}
