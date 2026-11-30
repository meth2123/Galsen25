<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class MakeModerator extends Command
{
    protected $signature = 'galsen:make-moderator {email} {--revoke}';

    protected $description = 'Nomme (ou retire avec --revoke) un modérateur.';

    public function handle(): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('Compte introuvable.');

            return self::FAILURE;
        }

        $grant = ! $this->option('revoke');
        $user->forceFill(['is_moderator' => $grant])->save();
        $this->info($user->name . ($grant ? ' est maintenant modérateur.' : ' n’est plus modérateur.'));

        return self::SUCCESS;
    }
}
