<?php

namespace App\Http\Controllers\Api;

use App\Enums\Game\AiDifficulty;
use App\Enums\Game\GameStatus;
use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Services\AI\AiPlayer;
use App\Services\Game\BoardManager;
use App\Services\Game\GameEngine;
use App\Services\Game\GamePresenter;
use App\Services\Game\GameSessionMapper;
use App\Services\Game\TrainingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class TrainingController extends Controller
{
    public function __construct(private GameSessionMapper $mapper) {}

    public function enable(Request $request, Game $game): JsonResponse
    {
        $game = $game->fresh('players');
        $user = $request->user();
        abort_if($this->mapper->colorOf($game, $user) === null, 403);

        if ($game->ai_difficulty === null || $game->tournament_id !== null) {
            return $this->fail('Seules les parties contre l’IA peuvent être des entraînements.');
        }
        if ($game->status === GameStatus::FINISHED) {
            return $this->fail('La partie est terminée.');
        }
        if ($game->moves()->where('player_id', $user->id)->exists()) {
            return $this->fail('L’entraînement se choisit avant votre premier coup.');
        }

        Game::query()->whereKey($game->id)->update(['training' => true]);

        return response()->json(['ok' => true]);
    }

    public function hint(Request $request, Game $game, GameEngine $engine, BoardManager $board): JsonResponse
    {
        $game = $game->fresh('players');
        $color = $this->mapper->colorOf($game, $request->user());
        abort_if($color === null, 403);

        if (! $game->training || $game->status === GameStatus::FINISHED) {
            return $this->fail('Suggestions indisponibles dans cette partie.');
        }

        $session = $this->mapper->toSession($game);
        if ($session->state->currentPlayer !== $color) {
            return $this->fail('Ce n’est pas votre tour.');
        }

        $out = Cache::remember('hint:' . $game->id . ':' . $game->version, 120, function () use ($engine, $session, $board, $color) {
            $a = (new AiPlayer(1500))->chooseAction($engine, $session, AiDifficulty::from('expert'));
            $sq = fn ($p) => 'abcde'[$p->col] . (5 - $p->row);

            if ($a['type'] === 'move') {
                $cap = (bool) ($a['capture'] ?? false);
                $f = $a['move']->from;
                $t = $a['move']->to;

                return [
                    'type' => 'move', 'from' => $f->toArray(), 'to' => $t->toArray(), 'capture' => $cap,
                    'text' => ($cap ? 'Capturez : ' : 'Jouez : ') . $sq($f) . ' → ' . $sq($t),
                    'why' => $cap ? 'Une prise vous fait gagner un pion adverse.'
                        : ($t->row === $color->promotionRow() ? 'Ce pion devient roi.' : 'Meilleure position trouvée par une recherche en profondeur.'),
                ];
            }

            if ($a['type'] === 'claim') {
                $pos = $board->findPiecePosition($session->state, $a['piece_id']);

                return [
                    'type' => 'claim', 'from' => $pos?->toArray(), 'to' => null, 'capture' => false,
                    'text' => 'Réclamez le surplace : touchez le pion en ' . ($pos ? $sq($pos) : '?'),
                    'why' => 'Votre adversaire avait une prise et ne l’a pas jouée : ce pion peut être retiré.',
                ];
            }

            return ['type' => 'end_chain', 'from' => null, 'to' => null, 'capture' => false,
                'text' => 'Arrêtez-vous ici.', 'why' => 'Continuer ne vous apporte rien de plus.'];
        });

        return response()->json($out);
    }

    public function undo(Request $request, Game $game, TrainingService $training, GamePresenter $presenter): JsonResponse
    {
        $game = $game->fresh('players');
        abort_if($this->mapper->colorOf($game, $request->user()) === null, 403);

        if (! $training->undo($game)) {
            return $this->fail('Rien à annuler (ou partie terminée).');
        }

        return response()->json(['ok' => true, 'state' => $presenter->state($game, $request->user())]);
    }

    private function fail(string $m): JsonResponse
    {
        return response()->json(['error' => $m], 422);
    }
}
