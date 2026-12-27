<?php

namespace App\Http\Controllers\Api\Admin;

use App\Actions\Game\FinishGameAction;
use App\Enums\Game\GameMode;
use App\Enums\Game\GameStatus;
use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Models\RatingChange;
use App\Services\Admin\AnomalyService;
use App\Services\Admin\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GameAdminController extends Controller
{
    public function __construct(private AnomalyService $anomalies) {}

    public function index(Request $request): JsonResponse
    {
        $query = match ((string) $request->query('anomaly')) {
            'stuck' => $this->anomalies->stuck(),
            'unrated' => $this->anomalies->unrated(),
            default => Game::query(),
        };

        $status = (string) $request->query('status');
        if ($status === 'finished') {
            $query->where('status', 'finished');
        } elseif ($status === 'active') {
            $query->where('status', '!=', 'finished');
        }

        if (in_array($request->query('mode'), ['ranked', 'casual'], true)) {
            $query->where('game_mode', $request->query('mode'));
        }

        if ($request->filled('user')) {
            $uid = (int) $request->query('user');
            $query->whereHas('players', fn ($q) => $q->where('user_id', $uid));
        }

        $page = $query->with('players.user:id,name')->latest('id')->paginate(20);
        $counted = RatingChange::query()
            ->whereIn('game_id', $page->getCollection()->pluck('id'))
            ->pluck('game_id')
            ->map(fn ($i) => (int) $i)
            ->all();

        return response()->json([
            'games' => $page->getCollection()->map(fn (Game $g) => $this->row($g, $counted))->values(),
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(Game $game): JsonResponse
    {
        $game->load('players.user:id,name');
        $names = $game->players->mapWithKeys(fn ($p) => [(int) $p->user_id => $p->user->name]);
        $changes = RatingChange::query()->where('game_id', $game->id)->get();
        $counted = $changes->isEmpty() ? [] : [(int) $game->id];

        return response()->json([
            'game' => $this->row($game, $counted) + ['version' => $game->version],
            'moves' => $game->moves()->orderBy('move_number')->get()->map(fn ($m) => [
                'number' => $m->move_number,
                'player' => $names[(int) $m->player_id] ?? '—',
                'action' => $m->action_type,
                'from' => $m->from_position,
                'to' => $m->to_position,
                'captured' => $m->captured_piece_id,
                'version' => $m->game_version,
                'at' => $m->created_at?->toIso8601String(),
            ])->values(),
            'events' => $game->events()->orderBy('id')->get()->map(fn ($e) => [
                'version' => $e->game_version,
                'type' => $e->event_type,
                'payload' => $e->payload,
            ])->values(),
            'rating_changes' => $changes->map(fn ($c) => [
                'user' => $names[(int) $c->user_id] ?? '—',
                'result' => $c->result,
                'before' => round($c->rating_before, 1),
                'after' => round($c->rating_after, 1),
            ])->values(),
        ]);
    }

    /** Seule action sur une partie : recompter le classement (idempotent). Aucun résultat n'est modifié. */
    public function recount(Request $request, Game $game, FinishGameAction $finish, AuditLogger $audit): JsonResponse
    {
        if ($game->game_mode !== GameMode::RANKED || $game->status !== GameStatus::FINISHED) {
            return response()->json(['error' => 'Seule une partie classée terminée peut être recomptée.'], 422);
        }

        if (RatingChange::query()->where('game_id', $game->id)->exists()) {
            return response()->json(['counted' => false, 'message' => 'Cette partie est déjà comptabilisée.']);
        }

        $finish->execute($game);
        $counted = RatingChange::query()->where('game_id', $game->id)->exists();

        $audit->log($request->user(), 'game.recount', 'game', $game->id, ['counted' => $counted]);

        return response()->json([
            'counted' => $counted,
            'message' => $counted ? 'Classement mis à jour.' : 'Aucun changement.',
        ]);
    }

    private function row(Game $g, array $counted): array
    {
        $by = fn (string $color) => $g->players->first(fn ($p) => $p->color->value === $color);
        $black = $by('black');
        $white = $by('white');

        $winner = null;
        if ($g->winner_id !== null) {
            $winner = (int) $g->winner_id === (int) $black?->user_id ? 'black' : 'white';
        }

        return [
            'id' => $g->id,
            'status' => $g->status->value,
            'mode' => $g->game_mode->value,
            'time_control' => $g->time_control->value,
            'ai' => $g->ai_difficulty,
            'black' => ['id' => $black?->user_id, 'name' => $black?->user?->name],
            'white' => ['id' => $white?->user_id, 'name' => $white?->user?->name],
            'winner' => $winner,
            'reason' => $g->result_reason?->value,
            'started_at' => $g->started_at?->toIso8601String(),
            'finished_at' => $g->finished_at?->toIso8601String(),
            'flags' => $this->anomalies->flags($g, $counted),
        ];
    }
}
