<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Models\Sanction;
use App\Models\User;
use App\Services\Admin\SanctionService;
use App\Services\Game\PlayerStatsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $filter = (string) $request->query('filter', 'all');

        $query = User::query()->where('is_bot', false);

        if ($q !== '') {
            $like = '%' . str_replace(['%', '_', '\\'], '', $q) . '%';
            $query->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like));
        }

        match ($filter) {
            'suspended' => $query->whereNotNull('suspended_at')
                ->where(fn ($w) => $w->whereNull('suspended_until')->orWhere('suspended_until', '>', now())),
            'admin' => $query->where('is_admin', true),
            'guests' => $query->where('is_guest', true),
            default => $query->where('is_guest', false),
        };

        $page = $query->latest('id')->paginate(20);

        return response()->json([
            'users' => $page->getCollection()->map(fn (User $u) => $this->row($u))->values(),
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(User $user, PlayerStatsService $stats): JsonResponse
    {
        $profile = $stats->profile($user);

        $sanctions = Sanction::query()->with('admin:id,name')->where('user_id', $user->id)->latest('id')->limit(50)->get();

        return response()->json([
            'user' => $this->row($user) + [
                'suspended_until' => $user->suspended_until?->toIso8601String(),
                'suspension_reason' => $user->suspension_reason,
            ],
            'ratings' => $profile['ratings'],
            'totals' => $profile['totals'],
            'sanctions' => $sanctions->map(fn (Sanction $s) => [
                'type' => $s->type,
                'reason' => $s->reason,
                'admin' => $s->admin?->name,
                'expires_at' => $s->expires_at?->toIso8601String(),
                'at' => $s->created_at?->toIso8601String(),
            ])->values(),
            'reports_against' => DB::table('chat_reports')
                ->join('chat_messages', 'chat_messages.id', '=', 'chat_reports.message_id')
                ->where('chat_messages.user_id', $user->id)
                ->count(),
            'abandons_30d' => Game::query()
                ->where('loser_id', $user->id)
                ->where('result_reason', 'abandonment')
                ->where('finished_at', '>=', now()->subDays(30))
                ->count(),
            'games' => array_slice($profile['games'], 0, 10),
        ]);
    }

    public function suspend(Request $request, User $user, SanctionService $sanctions): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:200'],
            'hours' => ['nullable', 'integer', 'min:1', 'max:8760'],
        ]);

        $sanctions->suspend($request->user(), $user, $data['reason'], $data['hours'] ?? null);

        return response()->json(['ok' => true]);
    }

    public function reactivate(Request $request, User $user, SanctionService $sanctions): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:200']]);

        $sanctions->reactivate($request->user(), $user, $data['reason'] ?? null);

        return response()->json(['ok' => true]);
    }

    public function warn(Request $request, User $user, SanctionService $sanctions): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']]);

        $sanctions->warn($request->user(), $user, $data['reason']);

        return response()->json(['ok' => true]);
    }

    public function moderator(Request $request, User $user, \App\Services\Admin\AuditLogger $audit): JsonResponse
    {
        $data = $request->validate(['grant' => ['required', 'boolean']]);

        if ($user->is_admin || $user->is_bot || $user->is_guest) {
            return response()->json(['error' => 'Ce compte ne peut pas devenir modérateur.'], 422);
        }

        $user->forceFill(['is_moderator' => (bool) $data['grant']])->save();
        $audit->log($request->user(), $data['grant'] ? 'user.moderator.grant' : 'user.moderator.revoke', 'user', $user->id, []);

        return response()->json(['ok' => true, 'message' => $data['grant'] ? 'Modérateur nommé.' : 'Modérateur retiré.']);
    }

    private function row(User $u): array
    {
        return [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'is_admin' => (bool) $u->is_admin,
            'is_moderator' => (bool) $u->is_moderator,
            'is_guest' => (bool) $u->is_guest,
            'suspended' => $u->isSuspended(),
            'created_at' => $u->created_at?->toIso8601String(),
        ];
    }
}
