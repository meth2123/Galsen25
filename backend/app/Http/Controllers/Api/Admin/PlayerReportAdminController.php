<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlayerReport;
use App\Services\Admin\AuditLogger;
use App\Services\Admin\SanctionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PlayerReportAdminController extends Controller
{
    private const LABELS = ['pseudo' => 'Pseudo inapproprié', 'behavior' => 'Comportement', 'cheat' => 'Triche', 'other' => 'Autre'];

    public function index(Request $request): JsonResponse
    {
        $status = $request->query('status') === 'handled' ? 'handled' : 'open';

        $rows = PlayerReport::query()
            ->with(['reporter:id,name', 'reported:id,name,is_admin,suspended_at,suspended_until'])
            ->where('status', $status)
            ->latest('id')->limit(50)->get();

        return response()->json(['reports' => $rows->map(fn (PlayerReport $r) => [
            'id' => $r->id,
            'reason' => $r->reason,
            'reason_label' => self::LABELS[$r->reason] ?? $r->reason,
            'details' => $r->details,
            'game_id' => $r->game_id,
            'at' => $r->created_at?->toIso8601String(),
            'reporter' => $r->reporter?->name,
            'reported' => [
                'id' => $r->reported_id,
                'name' => $r->reported?->name ?? '—',
                'is_admin' => (bool) $r->reported?->is_admin,
                'suspended' => (bool) $r->reported?->isSuspended(),
            ],
        ])->values()]);
    }

    public function resolve(Request $request, PlayerReport $report, SanctionService $sanctions, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['dismiss', 'warn', 'suspend'])],
            'reason' => ['required_unless:action,dismiss', 'nullable', 'string', 'max:200'],
            'hours' => ['nullable', 'integer', 'min:1', 'max:8760'],
        ]);

        $admin = $request->user();
        $target = $report->reported;

        DB::transaction(function () use ($data, $admin, $target, $report, $sanctions, $audit) {
            if ($data['action'] === 'suspend') {
                $sanctions->suspend($admin, $target, $data['reason'], $data['hours'] ?? null);
            } elseif ($data['action'] === 'warn') {
                $sanctions->warn($admin, $target, $data['reason']);
            }

            PlayerReport::query()
                ->where('reported_id', $report->reported_id)->where('status', 'open')
                ->update(['status' => 'handled', 'handled_by' => $admin->id, 'handled_at' => now(), 'resolution' => $data['action']]);

            $audit->log($admin, 'player_report.resolve', 'user', $report->reported_id, [
                'action' => $data['action'], 'reason' => $data['reason'] ?? null,
            ]);
        });

        return response()->json(['ok' => true]);
    }
}
