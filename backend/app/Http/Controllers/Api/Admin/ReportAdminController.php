<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChatMessage;
use App\Models\ChatReport;
use App\Services\Admin\AuditLogger;
use App\Services\Admin\SanctionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ReportAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $status = $request->query('status') === 'handled' ? 'handled' : 'open';

        $page = ChatMessage::query()
            ->whereHas('reports', fn ($q) => $q->where('status', $status))
            ->with([
                'user:id,name,suspended_at,suspended_until',
                'reports' => fn ($q) => $q->where('status', $status)->with('reporter:id,name'),
            ])
            ->latest('id')
            ->paginate(20);

        $reports = $page->getCollection()->map(function (ChatMessage $m) {
            $context = ChatMessage::query()
                ->with('user:id,name')
                ->where('game_id', $m->game_id)
                ->whereBetween('id', [$m->id - 3, $m->id + 2])
                ->orderBy('id')
                ->get()
                ->map(fn (ChatMessage $c) => [
                    'id' => $c->id,
                    'name' => $c->user?->name,
                    'body' => $c->body,
                    'target' => $c->id === $m->id,
                ])->values();

            return [
                'message_id' => $m->id,
                'game_id' => $m->game_id,
                'body' => $m->body,
                'at' => $m->created_at?->toIso8601String(),
                'author' => [
                    'id' => $m->user_id,
                    'name' => $m->user?->name,
                    'suspended' => (bool) $m->user?->isSuspended(),
                ],
                'count' => $m->reports->count(),
                'reporters' => $m->reports->map(fn ($r) => $r->reporter?->name ?? '—')->values(),
                'context' => $context,
            ];
        })->values();

        return response()->json([
            'reports' => $reports,
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** Traite tous les signalements ouverts d'un même message. */
    public function resolve(Request $request, ChatMessage $message, SanctionService $sanctions, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['dismiss', 'warn', 'suspend'])],
            'reason' => ['required_unless:action,dismiss', 'nullable', 'string', 'max:200'],
            'hours' => ['nullable', 'integer', 'min:1', 'max:8760'],
        ]);

        $admin = $request->user();
        $author = $message->user;

        DB::transaction(function () use ($data, $admin, $author, $message, $sanctions, $audit) {
            if ($data['action'] === 'suspend') {
                $sanctions->suspend($admin, $author, $data['reason'], $data['hours'] ?? null);
            } elseif ($data['action'] === 'warn') {
                $sanctions->warn($admin, $author, $data['reason']);
            }

            ChatReport::query()
                ->where('message_id', $message->id)
                ->where('status', 'open')
                ->update([
                    'status' => 'handled',
                    'handled_by' => $admin->id,
                    'handled_at' => now(),
                    'resolution' => $data['action'],
                ]);

            $audit->log($admin, 'report.resolve', 'chat_message', $message->id, [
                'action' => $data['action'],
                'author_id' => $message->user_id,
                'reason' => $data['reason'] ?? null,
            ]);
        });

        return response()->json(['ok' => true]);
    }
}
