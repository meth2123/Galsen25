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

    private function row(Puzzle $p): array
    {
        return ['id' => $p->id, 'title' => $p->title ?: 'Position #' . $p->id, 'color' => $p->color, 'goal' => (int) $p->goal, 'board' => $p->board];
    }

    public function daily(Request $request): JsonResponse
    {
        $u = $request->user();
        $p = $this->svc->dailyFor($this->svc->today());
        $done = $p && DB::table('daily_solves')->where('user_id', $u->id)->where('day', $this->svc->today())->exists();

        return response()->json([
            'puzzle' => $p ? $this->row($p) : null,
            'solved_today' => (bool) $done,
            'streak' => $this->svc->streak($u),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $solved = DB::table('puzzle_solves')->where('user_id', $request->user()->id)->pluck('puzzle_id')->flip();

        $all = Puzzle::query()->orderBy('id')->limit(150)->get();
        $buckets = [
            2 => $all->where('goal', 2)->values(),
            3 => $all->where('goal', 3)->values(),
            4 => $all->where('goal', '>=', 4)->values(),
        ];

        // Alterne les objectifs par paliers progressifs : [2, 2, 3, 2, 3, 4+] au lieu d'empiler toutes les prises à 2
        $pattern = [2, 2, 3, 2, 3, 4];
        $rows = collect();
        while ($rows->count() < 100 && ($buckets[2]->isNotEmpty() || $buckets[3]->isNotEmpty() || $buckets[4]->isNotEmpty())) {
            foreach ($pattern as $g) {
                if ($buckets[$g]->isNotEmpty() && $rows->count() < 100) {
                    $rows->push($buckets[$g]->shift());
                }
            }
        }

        $firstOpen = $rows->first(fn ($p) => ! $solved->has($p->id));
        $points = $solved->count() * 10;

        return response()->json([
            'puzzles' => $rows->values()->map(fn ($p, $i) => $this->row($p) + [
                'n' => $i + 1,
                'solved' => $solved->has($p->id),
                'current' => $firstOpen && $firstOpen->id === $p->id,
            ])->values(),
            'solved_count' => $solved->count(),
            'points' => $points,
            'level' => intdiv($solved->count(), 10) + 1,
            'level_progress' => $solved->count() % 10,
        ]);
    }

    public function solve(Request $request, Puzzle $puzzle): JsonResponse
    {
        $data = $request->validate([
            'moves' => ['required', 'array', 'min:1', 'max:15'],
            'moves.*.from.row' => ['required', 'integer'], 'moves.*.from.col' => ['required', 'integer'],
            'moves.*.to.row' => ['required', 'integer'], 'moves.*.to.col' => ['required', 'integer'],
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

        return response()->json(['solved' => $solved, 'captures' => $n, 'goal' => (int) $puzzle->goal, 'streak' => $this->svc->streak($u)]);
    }
}
