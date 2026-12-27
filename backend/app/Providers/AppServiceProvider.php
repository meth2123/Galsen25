<?php

namespace App\Providers;

use App\Broadcasting\SafeBroadcaster;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Pusher\Pusher;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app['config']->set('broadcasting.connections.safe', ['driver' => 'safe']);
    }

    public function boot(): void
    {
        \App\Models\Game::updated(function (\App\Models\Game $game): void {
            if ($game->wasChanged('status')
                && $game->status === \App\Enums\Game\GameStatus::FINISHED
                && $game->game_mode === \App\Enums\Game\GameMode::RANKED) {
                app(\App\Services\Game\LeagueService::class)->awardForGame($game);
            }
        });

        Broadcast::extend('safe', function ($app) {
            $c = $app['config']->get('broadcasting.connections.reverb', []);

            $pusher = new Pusher(
                $c['key'] ?? '',
                $c['secret'] ?? '',
                $c['app_id'] ?? '',
                ($c['options'] ?? []) + ['timeout' => 2],
                new Client($c['client_options'] ?? []),
            );

            return new SafeBroadcaster($pusher);
        });

        // SQLite (développement) : mode WAL + attente des verrous au lieu d'échouer tout de suite.
        if (config('database.default') === 'sqlite' && ! $this->app->runningUnitTests()) {
            try {
                $pdo = DB::connection()->getPdo();
                $pdo->exec('PRAGMA journal_mode=WAL');
                $pdo->exec('PRAGMA busy_timeout=15000');
                $pdo->exec('PRAGMA synchronous=NORMAL');
            } catch (Throwable) {
                // base pas encore créée (migrations) : rien à faire
            }
        }
    }
}
