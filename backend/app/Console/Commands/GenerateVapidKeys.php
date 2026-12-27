<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

class GenerateVapidKeys extends Command
{
    protected $signature = 'galsen:vapid {--force : Remplacer des clés existantes}';

    protected $description = 'Génère les clés VAPID des notifications push et les écrit dans .env.';

    public function handle(): int
    {
        if (filled(config('galsen.push.public')) && ! $this->option('force')) {
            $this->info('Clés VAPID déjà présentes. Avec --force, tous les abonnements existants deviendraient inutilisables.');

            return self::SUCCESS;
        }

        $keys = VAPID::createVapidKeys();
        $this->setEnv('VAPID_PUBLIC_KEY', $keys['publicKey']);
        $this->setEnv('VAPID_PRIVATE_KEY', $keys['privateKey']);
        $this->info('Clés VAPID écrites dans .env. Lancez : php artisan config:clear');

        return self::SUCCESS;
    }

    private function setEnv(string $key, string $value): void
    {
        $path = base_path('.env');
        $env = file_get_contents($path);
        $line = "{$key}={$value}";

        $env = preg_match("/^{$key}=.*$/m", $env)
            ? preg_replace("/^{$key}=.*$/m", $line, $env)
            : rtrim($env) . "\n{$line}\n";

        file_put_contents($path, $env);
    }
}
