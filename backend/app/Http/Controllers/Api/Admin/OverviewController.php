<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\ChatReport;
use App\Models\Game;
use App\Models\User;
use App\Services\Admin\AnomalyService;
use Illuminate\Http\JsonResponse;

class OverviewController extends Controller
{
    public function show(AnomalyService $anomalies): JsonResponse
    {
        $real = fn () => User::query()->where('is_bot', false)->where('is_guest', false);

        $abandoners = Game::query()
            ->where('result_reason', 'abandonment')
            ->whereNotNull('loser_id')
            ->where('finished_at', '>=', now()->subDays(30))
            ->selectRaw('loser_id, COUNT(*) as n')
            ->groupBy('loser_id')
            ->havingRaw('COUNT(*) >= 3')
            ->orderByDesc('n')
            ->limit(10)
            ->get();

        $names = User::query()->whereIn('id', $abandoners->pluck('loser_id'))->pluck('name', 'id');

        $since = now()->subDays(6)->startOfDay();
        $perDay = Game::query()->where('started_at', '>=', $since)->get(['started_at'])
            ->groupBy(fn ($g) => $g->started_at->format('Y-m-d'))->map->count();
        $days = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = now()->subDays($i)->format('Y-m-d');
            $days[] = ['day' => $d, 'games' => (int) ($perDay[$d] ?? 0)];
        }
        $finished30 = Game::query()->where('status', 'finished')->where('finished_at', '>=', now()->subDays(30));
        $total30 = (clone $finished30)->count();
        $aband30 = (clone $finished30)->whereIn('result_reason', ['abandonment', 'resignation'])->count();
        $durations = (clone $finished30)->whereNotNull('started_at')->get(['started_at', 'finished_at'])
            ->map(fn ($g) => $g->finished_at->diffInSeconds($g->started_at, true));
        $activePlayers = \App\Models\GamePlayer::query()
            ->whereHas('game', fn ($q) => $q->where('started_at', '>=', now()->subDays(7)))
            ->distinct('user_id')->count('user_id');

        return response()->json([
            'stats' => [
                'per_day' => $days,
                'active_players_7d' => $activePlayers,
                'avg_duration_s' => $durations->count() ? (int) round($durations->avg()) : null,
                'quit_rate' => $total30 ? round(100 * $aband30 / $total30, 1) : null,
            ],
            'counts' => [
                'users' => $real()->count(),
                'new_week' => $real()->where('created_at', '>=', now()->subDays(7))->count(),
                'guests' => User::query()->where('is_guest', true)->count(),
                'active_games' => Game::query()->where('status', '!=', 'finished')->count(),
                'games_today' => Game::query()->where('started_at', '>=', now()->startOfDay())->count(),
                'open_reports' => ChatReport::query()->where('status', 'open')->count(),
                'suspended' => User::query()->whereNotNull('suspended_at')
                    ->where(fn ($w) => $w->whereNull('suspended_until')->orWhere('suspended_until', '>', now()))->count(),
                'unrated' => $anomalies->unrated()->count(),
                'stuck' => $anomalies->stuck()->count(),
            ],
            'abandoners' => $abandoners->map(fn ($a) => [
                'user_id' => (int) $a->loser_id,
                'name' => $names[$a->loser_id] ?? '—',
                'count' => (int) $a->n,
            ])->values(),
        ]);
    }

    public function audit(): JsonResponse
    {
        $page = AdminAuditLog::query()->with('admin:id,name')->latest('id')->paginate(30);

        return response()->json([
            'logs' => $page->getCollection()->map(fn (AdminAuditLog $l) => [
                'id' => $l->id,
                'at' => $l->created_at?->toIso8601String(),
                'admin' => $l->admin?->name ?? 'système',
                'action' => $l->action,
                'target' => $l->target_type ? $l->target_type . ' #' . $l->target_id : null,
                'details' => $l->details,
            ])->values(),
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }
}
