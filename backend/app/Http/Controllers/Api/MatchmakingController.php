<?php

namespace App\Http\Controllers\Api;

use App\Enums\Game\GameMode;
use App\Enums\Game\TimeControl;
use App\Http\Controllers\Controller;
use App\Services\Game\MatchmakingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class MatchmakingController extends Controller
{
    public function __construct(private MatchmakingService $matchmaking) {}

    public function search(Request $request): JsonResponse
    {
        if ($request->input('game_mode') === 'ranked' && $request->user()->email_verified_at === null) {
            return response()->json(['error' => 'Vérifiez d’abord votre adresse e-mail pour jouer en classé.', 'email_unverified' => true], 403);
        }

        $data = $request->validate([
            'game_mode' => ['required', Rule::enum(GameMode::class)],
            'time_control' => ['required', Rule::enum(TimeControl::class)],
            'rtt_ms' => ['nullable', 'integer', 'min:0', 'max:5000'],
        ]);

        try {
            $out = $this->matchmaking->search(
                $request->user(),
                GameMode::from($data['game_mode']),
                TimeControl::from($data['time_control']),
                isset($data['rtt_ms']) ? (int) $data['rtt_ms'] : null,
            );
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['time_control' => [$e->getMessage()]]);
        }

        return response()->json($out);
    }

    public function status(Request $request): JsonResponse
    {
        return response()->json($this->matchmaking->status($request->user()));
    }

    public function cancel(Request $request): JsonResponse
    {
        return response()->json($this->matchmaking->cancel($request->user()));
    }
}
