<?php

namespace App\Http\Controllers\Api;

use App\Actions\Game\StartGameAction;
use App\Enums\Game\AiDifficulty;
use App\Enums\Game\GameMode;
use App\Enums\Game\TimeControl;
use App\Http\Controllers\Controller;
use App\Services\AI\AiTurnRunner;
use App\Services\AI\BotUserProvider;
use App\Services\Game\GamePresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AiGameController extends Controller
{
    /** Partie contre l'IA : TOUJOURS non classée. Les coups se jouent ensuite via /api/games/{id}/moves. */
    public function store(
        Request $request,
        StartGameAction $start,
        AiTurnRunner $runner,
        BotUserProvider $bots,
        GamePresenter $presenter,
    ): JsonResponse {
        $data = $request->validate([
            'difficulty' => ['required', Rule::enum(AiDifficulty::class)],
            'time_control' => ['nullable', Rule::enum(TimeControl::class)],
            'color' => ['nullable', Rule::in(['black', 'white', 'random'])],
        ]);

        $user = $request->user();
        $difficulty = AiDifficulty::from($data['difficulty']);
        $control = TimeControl::from($data['time_control'] ?? 'unlimited');

        $choice = $data['color'] ?? 'random';
        if ($choice === 'random') {
            $choice = random_int(0, 1) === 1 ? 'black' : 'white';
        }

        $bot = $bots->for($difficulty);
        [$black, $white] = $choice === 'black' ? [$user, $bot] : [$bot, $user];

        $game = $start->execute($black, $white, GameMode::CASUAL, $control);
        $game->update(['ai_difficulty' => $difficulty->value]);

        $runner->run($game); // les noirs commencent : si l'IA a les noirs, elle joue tout de suite

        return response()->json($presenter->state($game, $user), 201);
    }
}
