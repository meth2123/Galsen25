<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Notify\PushNotifier;
use Illuminate\Console\Command;

class PushTest extends Command
{
    protected $signature = 'galsen:push-test {email}';

    protected $description = 'Envoie une notification de test (navigateurs et applications) à un compte.';

    public function handle(PushNotifier $notifier): int
    {
        $user = User::query()->whereRaw('lower(email) = ?', [strtolower($this->argument('email'))])->first();

        if ($user === null) {
            $this->error('Compte introuvable.');

            return self::FAILURE;
        }

        $notifier->send($user, 'social', 'test', 'Test GALSEN 25', 'Si vous lisez ceci, les notifications fonctionnent.', '/notifications');
        $this->info('Notification envoyée à tous les appareils enregistrés de ce compte.');

        return self::SUCCESS;
    }
}
