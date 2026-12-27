<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AuditLogger;
use App\Services\Game\AppSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SettingsAdminController extends Controller
{
    public function show(AppSettings $settings): JsonResponse
    {
        return response()->json([
            'reconnect_seconds' => $settings->reconnectSeconds(),
            'reconnect_default' => (int) config('galsen.reconnect_seconds', 60),
            'banned_words' => $settings->extraBannedWords(),
            'builtin_banned_count' => count((array) config('galsen.chat.banned', [])),
            'league' => ['points' => \App\Services\Game\LeagueService::points(), 'min_players' => \App\Services\Game\LeagueService::minPlayers(), 'tiers' => array_map(fn ($t) => ['name' => $t['name'], 'promote' => $t['promote'], 'relegate' => $t['relegate']], \App\Services\Game\LeagueService::tiers())],
            'announcement' => $settings->announcement(),
        ]);
    }

    public function update(Request $request, AppSettings $settings, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'reconnect_seconds' => ['required', 'integer', 'min:10', 'max:600'],
            'banned_words' => ['present', 'array', 'max:100'],
            'banned_words.*' => ['string', 'max:40'],
            'announcement' => ['nullable', 'string', 'max:200'],
            'league_win' => ['sometimes', 'integer', 'min:0', 'max:200'],
            'league_draw' => ['sometimes', 'integer', 'min:0', 'max:200'],
            'league_loss' => ['sometimes', 'integer', 'min:0', 'max:200'],
            'league_min_players' => ['sometimes', 'integer', 'min:0', 'max:50'],
            'league_tiers' => ['sometimes', 'array', 'size:7'],
            'league_tiers.*.promote' => ['required_with:league_tiers', 'integer', 'min:1', 'max:20'],
            'league_tiers.*.relegate' => ['required_with:league_tiers', 'integer', 'min:0', 'max:20'],
        ]);

        // Mots normalisés comme le message testé : minuscules, sans accents.
        $words = collect($data['banned_words'])
            ->map(fn ($w) => trim(Str::lower(Str::ascii((string) $w))))
            ->filter()->unique()->values()->all();

        $before = [
            'reconnect_seconds' => $settings->reconnectSeconds(),
            'banned_words' => count($settings->extraBannedWords()),
            'announcement' => $settings->announcement(),
        ];

        $settings->set('reconnect_seconds', (string) $data['reconnect_seconds']);
        $settings->set('banned_words', json_encode($words));
        $settings->set('announcement', trim((string) ($data['announcement'] ?? '')) === '' ? null : trim($data['announcement']));

        $leagueBefore = ['points' => \App\Services\Game\LeagueService::points(), 'min_players' => \App\Services\Game\LeagueService::minPlayers()];
        foreach (['league_win', 'league_draw', 'league_loss', 'league_min_players'] as $k) {
            if (array_key_exists($k, $data)) {
                $settings->set($k, (string) $data[$k]);
            }
        }
        if (isset($data['league_tiers'])) {
            $settings->set('league_tiers', json_encode(array_values($data['league_tiers']) === $data['league_tiers']
                ? array_combine(range(1, 7), $data['league_tiers']) : $data['league_tiers']));
        }
        $audit->log($request->user(), 'settings.league', 'settings', null, ['before' => $leagueBefore, 'after' => ['points' => \App\Services\Game\LeagueService::points(), 'min_players' => \App\Services\Game\LeagueService::minPlayers()]]);

        $audit->log($request->user(), 'settings.update', 'settings', null, [
            'before' => $before,
            'after' => [
                'reconnect_seconds' => $data['reconnect_seconds'],
                'banned_words' => count($words),
                'announcement' => $data['announcement'] ?? null,
            ],
        ]);

        return $this->show($settings);
    }
}
