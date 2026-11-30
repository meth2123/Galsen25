<?php

namespace App\Http\Controllers\Api;

use App\Enums\Game\TimeControl;
use App\Http\Controllers\Controller;
use App\Services\Game\GameInviteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PrivateGameController extends Controller
{
    public function __construct(private GameInviteService $invites) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'time_control' => ['required', Rule::enum(TimeControl::class)],
            'color' => ['nullable', Rule::in(['random', 'black', 'white'])],
        ]);

        $invite = $this->invites->createPrivate(
            $request->user(),
            TimeControl::from($data['time_control']),
            $data['color'] ?? 'random',
        );

        return response()->json($this->invites->present($invite->load('creator:id,name'), $request->user()), 201);
    }

    public function show(Request $request, string $code): JsonResponse
    {
        return response()->json($this->invites->present($this->invites->find($code), $request->user()));
    }

    public function join(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:12']]);

        $game = $this->invites->accept($request->user(), $data['code']);

        return response()->json(['game_id' => $game->id]);
    }

    public function destroy(Request $request, string $code): JsonResponse
    {
        $this->invites->cancel($request->user(), $code);

        return response()->json(['status' => 'cancelled']);
    }
}
