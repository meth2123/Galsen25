<?php

namespace App\Services\Admin;

use App\Models\GameInvite;
use App\Models\MatchmakingTicket;
use App\Models\Sanction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SanctionService
{
    public function __construct(private AuditLogger $audit) {}

    public function suspend(User $admin, User $target, string $reason, ?int $hours): Sanction
    {
        $this->guard($admin, $target);

        return DB::transaction(function () use ($admin, $target, $reason, $hours) {
            $until = $hours ? now()->addHours($hours) : null;

            $target->forceFill([
                'suspended_at' => now(),
                'suspended_until' => $until,
                'suspension_reason' => $reason,
            ])->save();

            $target->tokens()->delete(); // plus aucune session ouverte

            MatchmakingTicket::query()->where('user_id', $target->id)->where('status', 'waiting')->update(['status' => 'cancelled']);
            GameInvite::query()->where('creator_id', $target->id)->where('status', 'open')->update(['status' => 'cancelled']);
            \App\Models\Tournament::query()->where('creator_id', $target->id)->where('status', 'registration')->update(['status' => 'cancelled']);

            $sanction = Sanction::create([
                'user_id' => $target->id,
                'admin_id' => $admin->id,
                'type' => 'suspend',
                'reason' => $reason,
                'expires_at' => $until,
            ]);

            $this->audit->log($admin, 'user.suspend', 'user', $target->id, ['reason' => $reason, 'hours' => $hours]);

            return $sanction;
        });
    }

    public function reactivate(User $admin, User $target, ?string $reason): Sanction
    {
        if ($target->suspended_at === null) {
            $this->fail("Ce compte n'est pas suspendu.");
        }

        return DB::transaction(function () use ($admin, $target, $reason) {
            $target->forceFill(['suspended_at' => null, 'suspended_until' => null, 'suspension_reason' => null])->save();

            $sanction = Sanction::create([
                'user_id' => $target->id,
                'admin_id' => $admin->id,
                'type' => 'reactivate',
                'reason' => $reason,
            ]);

            $this->audit->log($admin, 'user.reactivate', 'user', $target->id, ['reason' => $reason]);

            return $sanction;
        });
    }

    public function warn(User $admin, User $target, string $reason): Sanction
    {
        $this->guard($admin, $target);

        return DB::transaction(function () use ($admin, $target, $reason) {
            $sanction = Sanction::create([
                'user_id' => $target->id,
                'admin_id' => $admin->id,
                'type' => 'warn',
                'reason' => $reason,
            ]);

            $this->audit->log($admin, 'user.warn', 'user', $target->id, ['reason' => $reason]);

            return $sanction;
        });
    }

    private function guard(User $admin, User $target): void
    {
        if ($admin->is($target)) {
            $this->fail('Vous ne pouvez pas vous sanctionner vous-même.');
        }

        if ($target->is_admin) {
            $this->fail("Retirez d'abord les droits d'administrateur de ce compte (commande galsen:make-admin --revoke).");
        }

        if ($target->is_moderator && ! $admin->is_admin) {
            $this->fail('Seul un administrateur peut sanctionner un modérateur.');
        }

        if ($target->is_bot) {
            $this->fail('Les robots ne peuvent pas être sanctionnés.');
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['user' => [$message]]);
    }
}
