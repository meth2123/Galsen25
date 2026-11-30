<?php

use App\Broadcasting\GameChannel;
use App\Models\Game;
use App\Models\Tournament;
use App\Models\User;
use App\Services\Tournament\SpectateService;
use App\Services\Tournament\TournamentService;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function (User $user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('game.{gameId}', GameChannel::class);

// Mises à jour d'un tournoi : mêmes droits que la page du tournoi.
Broadcast::channel('tournament.{id}', function (User $user, int $id) {
    $t = Tournament::query()->find($id);

    return $t !== null && app(TournamentService::class)->canView($t, $user);
});

// Suivre une partie de tournoi en direct.
Broadcast::channel('watch.{gameId}', function (User $user, int $gameId) {
    $g = Game::query()->find($gameId);

    return $g !== null && app(SpectateService::class)->canSpectate($g, $user);
});
