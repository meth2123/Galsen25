<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Puzzle;
use App\Services\Game\PuzzleService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PuzzleController extends Controller
{
    public function __construct(private PuzzleService $svc) {}

    private function row(Puzzle $p, ?int $num = null): array
    {
        $kind = $p->kind ?? 'combo';
        $sol = is_string($p->solution) ? (json_decode($p->solution, true) ?: []) : ($p->solution ?? []);
        $side = $p->color === 'black' ? 'Trait aux Noirs' : 'Trait aux Blancs';

        return [
            'id'           => $p->id,
            'title'        => $num ? "Défi #$num · $side" : $side,
            'color'        => $p->color,
            'kind'         => $kind,
            'goal'         => (int) $p->goal,
            'target_score' => (int) ($sol['target_score'] ?? 0),
            'board'        => $p->board,
        ];
    }

    public function daily(Request $request): JsonResponse
    {
        $u = $request->user();
        $p = $this->svc->dailyFor($this->svc->today());
        $done = $p && DB::table('daily_solves')->where('user_id', $u->id)->where('day', $this->svc->today())->exists();

        return response()->json([
            'puzzle'       => $p ? $this->row($p) : null,
            'solved_today' => (bool) $done,
            'streak'       => $this->svc->streak($u),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $solved = DB::table('puzzle_solves')->where('user_id', $request->user()->id)->pluck('puzzle_id')->flip();

        // Classement progressif : les scénarios les plus faciles d'abord, les plus difficiles à la fin
        $all = Puzzle::query()->limit(600)->get()
            ->map(fn (Puzzle $p) => ['p' => $p, 'score' => $this->svc->difficultyScore($p)])
            ->sort(function ($a, $b) {
                return ($a['score'] <=> $b['score'])
                    ?: ((int) $a['p']->goal <=> (int) $b['p']->goal)
                    ?: ($a['p']->id <=> $b['p']->id);
            })
            ->take(500)
            ->values();

        $firstOpen = $all->first(fn ($item) => ! $solved->has($item['p']->id));
        $points = $solved->count() * 10;

        return response()->json([
            'puzzles'        => $all->map(fn ($item, $i) => $this->row($item['p'], $i + 1) + [
                'n'       => $i + 1,
                'solved'  => $solved->has($item['p']->id),
                'current' => $firstOpen && $firstOpen['p']->id === $item['p']->id,
            ])->values(),
            'solved_count'   => $solved->count(),
            'points'         => $points,
            'level'          => intdiv($solved->count(), 10) + 1,
            'level_progress' => $solved->count() % 10,
        ]);
    }

    public function solve(Request $request, Puzzle $puzzle): JsonResponse
    {
        $data = $request->validate([
            'moves'            => ['required', 'array', 'min:1', 'max:24'],
            'moves.*.from.row' => ['required', 'integer'],
            'moves.*.from.col' => ['required', 'integer'],
            'moves.*.to.row'   => ['required', 'integer'],
            'moves.*.to.col'   => ['required', 'integer'],
        ]);

        try {
            $n = $this->svc->verify($puzzle, $data['moves']);
        } catch (DomainException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        $u = $request->user();
        $solved = $n >= (int) $puzzle->goal;

        if ($solved) {
            DB::table('puzzle_solves')->insertOrIgnore(['user_id' => $u->id, 'puzzle_id' => $puzzle->id, 'created_at' => now(), 'updated_at' => now()]);
            $daily = $this->svc->dailyFor($this->svc->today());
            if ($daily && $daily->id === $puzzle->id) {
                DB::table('daily_solves')->insertOrIgnore(['user_id' => $u->id, 'day' => $this->svc->today(), 'puzzle_id' => $puzzle->id, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        $unlocked = $solved ? app(\App\Services\Game\BadgeService::class)->checkNew($u) : [];
        return response()->json(['solved' => $solved, 'captures' => $n, 'goal' => (int) $puzzle->goal, 'streak' => $this->svc->streak($u), 'unlocked_badges' => $unlocked]);
    }
}
