<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');
Route::view('/jouer', 'play')->name('play');
Route::view('/local', 'local')->name('local');
Route::view('/jeu/{id}', 'game')->whereNumber('id')->name('game');
Route::view('/replay/{id}', 'replay')->whereNumber('id')->name('replay');
Route::view('/joueur/{id}', 'player')->whereNumber('id')->name('player');
Route::view('/tournois', 'tournaments')->name('tournaments');
Route::view('/tournoi/{id}', 'tournament')->whereNumber('id')->name('tournament');
Route::view('/amis', 'friends')->name('friends');
Route::view('/classements', 'leaderboards')->name('leaderboards');
Route::view('/regles', 'rules')->name('rules');
Route::view('/hors-ligne', 'offline')->name('offline');
Route::get('/manifest.webmanifest', fn () => response()->json([
    'id' => '/', 'name' => 'GALSEN 25', 'short_name' => 'GALSEN 25',
    'description' => 'Les dames sénégalaises en ligne, en 5 × 5.',
    'start_url' => '/jouer', 'scope' => '/', 'display' => 'standalone', 'orientation' => 'portrait',
    'lang' => 'fr', 'dir' => 'ltr', 'background_color' => '#0b2824', 'theme_color' => '#071c19',
    'categories' => ['games'],
    'icons' => [
        ['src' => '/img/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => '/img/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => '/img/icon-maskable-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'maskable'],
        ['src' => '/img/icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
    'shortcuts' => [
        ['name' => 'Jouer', 'url' => '/jouer'],
        ['name' => 'Défi du jour', 'url' => '/defis'],
        ['name' => '2 joueurs', 'url' => '/local'],
    ],
], 200, ['Content-Type' => 'application/manifest+json']));
Route::view('/succes', 'achievements')->name('achievements');
Route::view('/defis', 'puzzles')->name('puzzles');
Route::view('/apprendre', 'learn')->name('learn');
Route::view('/profil', 'profile')->name('profile');
Route::view('/connexion', 'auth')->name('login');
Route::view('/admin/{section?}/{id?}', 'admin')->where('section', '[a-z]+')->where('id', '[0-9]+')->name('admin');
Route::view('/notifications', 'notifications')->name('notifications');
Route::view('/regarder/{id}', 'watch')->whereNumber('id')->name('watch');
Route::view('/mot-de-passe-oublie', 'forgot')->name('password.forgot');
Route::view('/reinitialiser', 'reset')->name('password.reset');
Route::view('/verifier-email', 'verify-email')->name('email.verify');
Route::view('/confidentialite', 'privacy')->name('privacy');
