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
