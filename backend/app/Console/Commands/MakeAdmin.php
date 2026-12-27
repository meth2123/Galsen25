<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Admin\AuditLogger;
use Illuminate\Console\Command;

/** Seul moyen d'accorder ou retirer les droits d'administration : jamais depuis le site. */
class MakeAdmin extends Command
{
    protected $signature = 'galsen:make-admin {email} {--revoke : Retirer les droits}';

    protected $description = "Accorde ou retire les droits d'administrateur à un compte.";

    public function handle(AuditLogger $audit): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();

        if ($user === null || $user->is_bot || $user->is_guest) {
            $this->error('Compte introuvable (les invités et les robots ne peuvent pas être administrateurs).');

            return self::FAILURE;
        }

        $grant = ! $this->option('revoke');
        $user->forceFill(['is_admin' => $grant])->save();
        $audit->log(null, $grant ? 'admin.grant' : 'admin.revoke', 'user', $user->id, ['email' => $user->email, 'via' => 'cli']);

        $this->info($grant ? "{$user->name} est maintenant administrateur." : "{$user->name} n'est plus administrateur.");

        return self::SUCCESS;
    }
}
