<?php

namespace App\Services\Admin;

use App\Models\AdminAuditLog;
use App\Models\User;

/** Toute action d'administration laisse une trace : qui, quoi, sur quoi, quand, depuis quelle adresse. */
class AuditLogger
{
    public function log(?User $admin, string $action, ?string $targetType = null, ?int $targetId = null, array $details = []): void
    {
        AdminAuditLog::create([
            'admin_id' => $admin?->id,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'details' => $details,
            'ip' => request()?->ip(),
        ]);
    }
}
