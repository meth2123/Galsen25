<?php

use App\Http\Controllers\Api\AiGameController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BroadcastAuthController;
use App\Http\Controllers\Api\ChallengeController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\ClubController;
use App\Http\Controllers\Api\FriendController;
use App\Http\Controllers\Api\PrivateMessageController;
use App\Http\Controllers\Api\GameActionController;
use App\Http\Controllers\Api\GameController;
use App\Http\Controllers\Api\GameSyncController;
use App\Http\Controllers\Api\LeaderboardController;
use App\Http\Controllers\Api\MatchmakingController;
use App\Http\Controllers\Api\MetaController;
use App\Http\Controllers\Api\PlayerController;
use App\Http\Controllers\Api\PresenceController;
use App\Http\Controllers\Api\PrivateGameController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\RematchController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Middleware\EnsureRegistered;
use App\Http\Middleware\EnsureNotSuspended;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureStaff;
use Illuminate\Support\Facades\Route;

Route::post('auth/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('auth/guest', [AuthController::class, 'guest'])->middleware('throttle:10,1');

Route::get('ping', fn () => response()->json(['ok' => true]))->middleware('throttle:120,1');

// Public : classement et disposition de départ.
Route::get('initial-board', [MetaController::class, 'initialBoard']);
Route::get('leagues/{tier?}', [\App\Http\Controllers\Api\LeagueController::class, 'show'])->whereNumber('tier');
Route::get('leaderboards/{timeControl}', [LeaderboardController::class, 'show'])
    ->whereIn('timeControl', ['5m', '10m']); // exactement deux classements

Route::middleware(['auth:sanctum', EnsureNotSuspended::class])->group(function () {
    // Tout compte, invités compris (parties contre l'IA).
    Route::get('auth/me', [AuthController::class, 'me']);
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::get('me/overview', [ProfileController::class, 'overview']);

    Route::post('ai/games', [AiGameController::class, 'store'])->middleware('throttle:20,1');
    Route::get('games/{game}', [GameController::class, 'show']);
    Route::get('games/{game}/history', [GameController::class, 'history']);
    Route::get('games/{game}/legal-actions', [GameController::class, 'legalActions']);
    Route::get('games/{game}/events', [GameSyncController::class, 'events']);

    Route::middleware('throttle:60,1')->group(function () {
        Route::post('games/{game}/moves', [GameActionController::class, 'move']);
        Route::post('games/{game}/surplace', [GameActionController::class, 'surplace']);
        Route::post('games/{game}/end-chain', [GameActionController::class, 'endChain']);
        Route::post('games/{game}/resign', [GameActionController::class, 'resign']);
        Route::post('games/{game}/training', [\App\Http\Controllers\Api\TrainingController::class, 'enable']);
        Route::get('games/{game}/hint', [\App\Http\Controllers\Api\TrainingController::class, 'hint'])->middleware('throttle:20,1');
        Route::post('games/{game}/undo', [\App\Http\Controllers\Api\TrainingController::class, 'undo']);
        Route::post('games/{game}/draw/offer', [\App\Http\Controllers\Api\DrawController::class, 'offer']);
        Route::post('games/{game}/draw/accept', [\App\Http\Controllers\Api\DrawController::class, 'accept']);
        Route::post('games/{game}/draw/decline', [\App\Http\Controllers\Api\DrawController::class, 'decline']);
    });

    // Comptes enregistrés uniquement.
    Route::middleware(EnsureRegistered::class)->group(function () {
        Route::post('games', [GameController::class, 'store']);

        Route::middleware('throttle:120,1')->group(function () {
            Route::post('matchmaking/search', [MatchmakingController::class, 'search']);
            Route::get('matchmaking/status', [MatchmakingController::class, 'status']);
            Route::delete('matchmaking/search', [MatchmakingController::class, 'cancel']);
        });

        Route::post('private-games', [PrivateGameController::class, 'store'])->middleware('throttle:20,1');
        Route::post('private-games/join', [PrivateGameController::class, 'join'])->middleware('throttle:20,1');
        Route::get('private-games/{code}', [PrivateGameController::class, 'show']);
        Route::delete('private-games/{code}', [PrivateGameController::class, 'destroy']);

        Route::get('players/search', [PlayerController::class, 'search']);
        Route::get('me/badges', [\App\Http\Controllers\Api\BadgeController::class, 'index'])->middleware('throttle:30,1');
    Route::get('/me/badges/check', [\App\Http\Controllers\Api\BadgeController::class, 'check']);
        Route::get('me/league-recap', [\App\Http\Controllers\Api\BadgeController::class, 'recap']);
        Route::get('puzzles/daily', [\App\Http\Controllers\Api\PuzzleController::class, 'daily']);
        Route::get('puzzles', [\App\Http\Controllers\Api\PuzzleController::class, 'index']);
        Route::post('puzzles/{puzzle}/solve', [\App\Http\Controllers\Api\PuzzleController::class, 'solve'])->whereNumber('puzzle')->middleware('throttle:60,1');
        Route::post('players/{user}/report', [\App\Http\Controllers\Api\PlayerReportController::class, 'store'])->middleware('throttle:10,60');
        Route::get('blocks', [\App\Http\Controllers\Api\BlockController::class, 'index']);
        Route::post('blocks', [\App\Http\Controllers\Api\BlockController::class, 'store'])->middleware('throttle:30,1');
        Route::delete('blocks/{user}', [\App\Http\Controllers\Api\BlockController::class, 'destroy']);
        Route::get('friends', [FriendController::class, 'index']);
        Route::post('friends', [FriendController::class, 'store']);
        Route::post('friends/{user}/accept', [FriendController::class, 'accept']);
        Route::delete('friends/{user}', [FriendController::class, 'destroy']);
        Route::post('friends/{user}/challenge', [FriendController::class, 'challenge'])->middleware('throttle:20,1');
        Route::get('friends/{user}/messages', [PrivateMessageController::class, 'index']);
        Route::post('friends/{user}/messages', [PrivateMessageController::class, 'store'])->middleware('throttle:30,1');

        Route::get('clubs', [ClubController::class, 'index']);
        Route::post('clubs', [ClubController::class, 'store'])->middleware('throttle:10,1');
        Route::get('clubs/{club}', [ClubController::class, 'show'])->whereNumber('club');
        Route::post('clubs/join', [ClubController::class, 'join'])->middleware('throttle:20,1');
        Route::post('clubs/{club}/leave', [ClubController::class, 'leave'])->whereNumber('club');
        Route::put('clubs/{club}', [ClubController::class, 'update'])->whereNumber('club');
        Route::post('clubs/{club}/messages', [ClubController::class, 'sendMessage'])->whereNumber('club')->middleware('throttle:30,1');
        Route::post('clubs/{club}/challenge/{user}', [ClubController::class, 'challenge'])->whereNumber('club')->middleware('throttle:20,1');
        Route::delete('clubs/{club}/members/{user}', [ClubController::class, 'kick'])->whereNumber('club');

        Route::get('challenges', [ChallengeController::class, 'index']);
        Route::post('challenges/{code}/decline', [ChallengeController::class, 'decline']);

        Route::get('games/{game}/rematch', [RematchController::class, 'show']);
        Route::post('games/{game}/rematch', [RematchController::class, 'store']);

        // Temps réel, présence et chat
        Route::post('broadcasting/auth', BroadcastAuthController::class);
        Route::post('games/{game}/heartbeat', [PresenceController::class, 'heartbeat'])->middleware('throttle:30,1');
        Route::get('games/{game}/chat', [ChatController::class, 'index']);
        Route::post('games/{game}/chat', [ChatController::class, 'store'])->middleware('throttle:12,1');
        Route::post('games/{game}/chat/{message}/report', [ChatController::class, 'report'])->middleware('throttle:10,1');
        Route::put('me/settings', [SettingsController::class, 'update']);
        Route::put('me/profile', [SettingsController::class, 'updateProfile']);
    });
});

// Public : revoir une partie terminée et consulter un profil de joueur.
Route::get('games/{game}/replay', [\App\Http\Controllers\Api\ReplayController::class, 'show'])->middleware('throttle:60,1');
Route::get('players/{user}/profile', [\App\Http\Controllers\Api\PlayerProfileController::class, 'show'])->middleware('throttle:60,1');

// Administration : comptes administrateurs uniquement, chaque action est journalisée.
Route::middleware(['auth:sanctum', EnsureNotSuspended::class, EnsureStaff::class, 'throttle:120,1'])
    ->prefix('admin')
    ->group(function () {
        Route::get('overview', [\App\Http\Controllers\Api\Admin\OverviewController::class, 'show']);
        Route::get('audit', [\App\Http\Controllers\Api\Admin\OverviewController::class, 'audit'])->middleware(EnsureAdmin::class);

        Route::get('users', [\App\Http\Controllers\Api\Admin\UserAdminController::class, 'index']);
        Route::get('users/{user}', [\App\Http\Controllers\Api\Admin\UserAdminController::class, 'show']);
        Route::post('users/{user}/suspend', [\App\Http\Controllers\Api\Admin\UserAdminController::class, 'suspend']);
        Route::post('users/{user}/reactivate', [\App\Http\Controllers\Api\Admin\UserAdminController::class, 'reactivate']);
        Route::post('users/{user}/warn', [\App\Http\Controllers\Api\Admin\UserAdminController::class, 'warn']);
        Route::post('users/{user}/moderator', [\App\Http\Controllers\Api\Admin\UserAdminController::class, 'moderator'])->middleware(EnsureAdmin::class);

        Route::get('reports', [\App\Http\Controllers\Api\Admin\ReportAdminController::class, 'index']);
        Route::get('player-reports', [\App\Http\Controllers\Api\Admin\PlayerReportAdminController::class, 'index']);
        Route::post('player-reports/{report}/resolve', [\App\Http\Controllers\Api\Admin\PlayerReportAdminController::class, 'resolve']);
        Route::post('reports/{message}/resolve', [\App\Http\Controllers\Api\Admin\ReportAdminController::class, 'resolve']);

        Route::get('tournaments', [\App\Http\Controllers\Api\Admin\TournamentAdminController::class, 'index']);
        Route::get('tournaments/{tournament}', [\App\Http\Controllers\Api\Admin\TournamentAdminController::class, 'show']);
        Route::post('tournaments/{tournament}/cancel', [\App\Http\Controllers\Api\Admin\TournamentAdminController::class, 'cancel']);
        Route::post('tournaments/{tournament}/exclude', [\App\Http\Controllers\Api\Admin\TournamentAdminController::class, 'exclude']);
        Route::post('tournaments/{tournament}/matches/{tmatch}/result', [\App\Http\Controllers\Api\Admin\TournamentAdminController::class, 'result']);
        Route::get('games', [\App\Http\Controllers\Api\Admin\GameAdminController::class, 'index']);
        Route::get('games/{game}', [\App\Http\Controllers\Api\Admin\GameAdminController::class, 'show']);
        Route::post('games/{game}/recount', [\App\Http\Controllers\Api\Admin\GameAdminController::class, 'recount']);

        Route::get('settings', [\App\Http\Controllers\Api\Admin\SettingsAdminController::class, 'show'])->middleware(EnsureAdmin::class);
        Route::put('settings', [\App\Http\Controllers\Api\Admin\SettingsAdminController::class, 'update'])->middleware(EnsureAdmin::class);
    });

// Tournois : lecture publique des tournois ouverts ; tout compte enregistré peut en créer et y inviter.
Route::get('tournaments', [\App\Http\Controllers\Api\TournamentController::class, 'index'])->middleware('throttle:60,1');
Route::get('tournaments/{tournament}', [\App\Http\Controllers\Api\TournamentController::class, 'show'])
    ->whereNumber('tournament')->middleware('throttle:90,1');

Route::middleware(['auth:sanctum', EnsureNotSuspended::class, EnsureRegistered::class, \App\Http\Middleware\EnsureVerifiedEmail::class])->group(function () {
    $tc = \App\Http\Controllers\Api\TournamentController::class;

    Route::get('tournaments/mine', [$tc, 'mine']);
    Route::get('tournaments/invitations', [$tc, 'invitations']);
    Route::get('tournaments/{tournament}/invitable', [$tc, 'invitable'])->whereNumber('tournament')->middleware('throttle:60,1');
    Route::post('tournaments', [$tc, 'store'])->middleware('throttle:10,1');
    Route::post('tournaments/join', [$tc, 'joinByCode'])->middleware('throttle:20,1');
    Route::post('tournaments/{tournament}/join', [$tc, 'join'])->whereNumber('tournament')->middleware('throttle:30,1');
    Route::post('tournaments/{tournament}/leave', [$tc, 'leave'])->whereNumber('tournament');
    Route::post('tournaments/{tournament}/invite', [$tc, 'invite'])->whereNumber('tournament')->middleware('throttle:60,1');
    Route::delete('tournaments/{tournament}/invitations/{user}', [$tc, 'cancelInvitation'])->whereNumber('tournament');
    Route::post('tournaments/{tournament}/invitation/decline', [$tc, 'declineInvitation'])->whereNumber('tournament');
    Route::post('tournaments/{tournament}/start', [$tc, 'start'])->whereNumber('tournament');
    Route::post('tournaments/{tournament}/cancel', [$tc, 'cancel'])->whereNumber('tournament');
});

// Notifications push et boîte de notifications (comptes enregistrés).
Route::middleware(['auth:sanctum', EnsureNotSuspended::class, EnsureRegistered::class])->group(function () {
    Route::post('push/subscribe', [\App\Http\Controllers\Api\PushController::class, 'subscribe'])->middleware('throttle:20,1');
    Route::post('push/unsubscribe', [\App\Http\Controllers\Api\PushController::class, 'unsubscribe']);
    Route::get('me/notifications', [\App\Http\Controllers\Api\PushController::class, 'prefs']);
    Route::put('me/notifications', [\App\Http\Controllers\Api\PushController::class, 'updatePrefs']);
    Route::get('notifications', [\App\Http\Controllers\Api\NotificationController::class, 'index']);
    Route::post('notifications/read', [\App\Http\Controllers\Api\NotificationController::class, 'read']);
});

// Suivre en direct une partie de tournoi (public pour les tournois ouverts).
Route::get('spectate/{game}', [\App\Http\Controllers\Api\SpectateController::class, 'show'])->whereNumber('game')->middleware('throttle:120,1');
Route::get('live', [\App\Http\Controllers\Api\SpectateController::class, 'live'])->middleware('throttle:60,1');

// Connexion Google (Clerk) et double authentification par e-mail (Brevo).
Route::post('auth/clerk', [\App\Http\Controllers\Api\ClerkAuthController::class, 'exchange'])->middleware('throttle:10,1');
Route::post('auth/2fa/verify', [\App\Http\Controllers\Api\TwoFactorController::class, 'verify'])->middleware('throttle:10,1');
Route::post('auth/2fa/resend', [\App\Http\Controllers\Api\TwoFactorController::class, 'resend'])->middleware('throttle:6,1');

Route::middleware(['auth:sanctum', EnsureNotSuspended::class, EnsureRegistered::class])->group(function () {
    Route::post('me/2fa/start', [\App\Http\Controllers\Api\TwoFactorController::class, 'start'])->middleware('throttle:6,1');
    Route::post('me/2fa/confirm', [\App\Http\Controllers\Api\TwoFactorController::class, 'confirm'])->middleware('throttle:10,1');
    Route::post('me/2fa/disable', [\App\Http\Controllers\Api\TwoFactorController::class, 'disable'])->middleware('throttle:6,1');
});

// Mot de passe oublié et vérification de l'adresse e-mail (liens envoyés par Brevo).
Route::post('auth/password/forgot', [\App\Http\Controllers\Api\EmailAuthController::class, 'forgot'])->middleware('throttle:5,1');
Route::post('auth/password/reset', [\App\Http\Controllers\Api\EmailAuthController::class, 'reset'])->middleware('throttle:10,1');
Route::post('auth/email/verify', [\App\Http\Controllers\Api\EmailAuthController::class, 'verify'])->middleware('throttle:20,1');
Route::post('auth/email/send', [\App\Http\Controllers\Api\EmailAuthController::class, 'send'])
    ->middleware(['auth:sanctum', EnsureNotSuspended::class, EnsureRegistered::class, 'throttle:5,1']);

// Applications Android/iOS : retour de connexion par code, appareils de notification, suppression de compte.
Route::post('auth/app-code/exchange', [\App\Http\Controllers\Api\AppAuthController::class, 'exchange'])->middleware('throttle:10,1');

Route::middleware(['auth:sanctum', EnsureNotSuspended::class, EnsureRegistered::class])->group(function () {
    Route::post('auth/app-code', [\App\Http\Controllers\Api\AppAuthController::class, 'createCode'])->middleware('throttle:10,1');
    Route::post('push/device', [\App\Http\Controllers\Api\PushController::class, 'registerDevice'])->middleware('throttle:30,1');
    Route::post('push/device/remove', [\App\Http\Controllers\Api\PushController::class, 'unregisterDevice'])->middleware('throttle:30,1');
    Route::delete('me', [\App\Http\Controllers\Api\AccountController::class, 'destroy'])->middleware('throttle:3,1');
});
