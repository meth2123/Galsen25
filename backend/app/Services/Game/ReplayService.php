<?php

namespace App\Services\Game;

use App\Models\Game;
use App\Models\RatingChange;

/** Reconstruit une partie terminée, image par image, à partir de son journal d'événements. */
class ReplayService
{
    private const FILES = 'abcde';

    public function __construct(
        private BoardManager $boards,
        private GameSessionMapper $mapper,
    ) {}

    public function build(Game $game): array
    {
        $game->loadMissing('players.user');

        $board = $this->mapper->boardToArray($this->boards->createInitialBoard());
        $frames = [$this->frame('start', null, 'Départ', $board, [], null, false)];
        $chainPiece = null;

        foreach ($game->events()->orderBy('id')->get() as $event) {
            $p = $event->payload ?? [];
            $type = $p['type'] ?? $event->event_type;
            $last = count($frames) - 1;

            switch ($type) {
                case 'move':
                    $this->relocate($board, $p['piece_id'], $p['to']);
                    $frames[] = $this->frame('move', $this->colorOf($p['piece_id']),
                        $this->sq($p['from']) . '–' . $this->sq($p['to']), $board, [$p['from'], $p['to']], $p['piece_id'], false);
                    $chainPiece = null;
                    break;

                case 'capture':
                    $this->remove($board, $p['captured_piece_id']);
                    $this->relocate($board, $p['piece_id'], $p['to']);
                    $chain = $chainPiece === $p['piece_id'];
                    $text = $chain ? '×' . $this->sq($p['to']) : $this->sq($p['from']) . '×' . $this->sq($p['to']);
                    $frames[] = $this->frame('capture', $this->colorOf($p['piece_id']), $text, $board, [$p['from'], $p['to']], $p['piece_id'], $chain);
                    $chainPiece = $p['piece_id'];
                    break;

                case 'promotion':
                    $this->promote($board, $p['piece_id']);
                    $frames[$last]['board'] = $board;
                    $frames[$last]['material'] = $this->material($board);
                    $frames[$last]['promoted'] = true;
                    $frames[$last]['text'] .= '♛';
                    break;

                case 'surplace_claimed':
                    $this->remove($board, $p['piece_id']);
                    $frames[] = $this->frame('surplace', $p['claimed_by'], 'surplace ' . $this->sq($p['position']), $board, [$p['position']], null, false);
                    $chainPiece = null;
                    break;

                case 'chain_stopped':
                    if (! empty($p['forgotten_piece_id'])) {
                        $frames[$last]['note'] = 'Chaîne interrompue : surplace possible';
                    }
                    break;

                case 'surplace_window_opened':
                    $frames[$last]['note'] ??= 'Prise ignorée : surplace possible';
                    break;
            }
        }

        foreach ($frames as $k => &$f) {
            $f['i'] = $k;
        }
        unset($f);

        return [
            'game' => $this->describe($game),
            'players' => $this->players($game),
            'summary' => $this->summary($frames),
            'frames' => $frames,
        ];
    }

    private function describe(Game $game): array
    {
        $winner = $game->winner_id === null
            ? null
            : $game->players->first(fn ($p) => (int) $p->user_id === (int) $game->winner_id)?->color->value;

        return [
            'id' => $game->id,
            'mode' => $game->game_mode->value,
            'time_control' => $game->time_control->value,
            'ai_difficulty' => $game->ai_difficulty,
            'started_at' => $game->started_at?->toIso8601String(),
            'duration_seconds' => ($game->started_at && $game->finished_at)
                ? max(0, $game->finished_at->timestamp - $game->started_at->timestamp)
                : null,
            'result' => ['winner' => $winner, 'reason' => $game->result_reason?->value],
        ];
    }

    private function players(Game $game): array
    {
        $changes = RatingChange::query()->where('game_id', $game->id)->get()->keyBy('user_id');
        $out = [];

        foreach ($game->players as $player) {
            $c = $changes->get($player->user_id);
            $out[$player->color->value] = [
                'id' => $player->user_id,
                'name' => $player->user->name,
                'is_bot' => (bool) $player->user->is_bot,
                'rating_change' => $c ? round($c->rating_after - $c->rating_before, 1) : null,
            ];
        }

        return $out;
    }

    private function summary(array $frames): array
    {
        $blank = ['moves' => 0, 'captures' => 0, 'promotions' => 0, 'surplace_claimed' => 0, 'surplace_suffered' => 0, 'longest_chain' => 0];
        $sum = ['black' => $blank, 'white' => $blank];
        $run = ['black' => 0, 'white' => 0];

        foreach ($frames as $f) {
            $c = $f['color'];

            if ($f['kind'] === 'start' || $c === null) {
                continue;
            }

            if ($f['kind'] === 'move') {
                $sum[$c]['moves']++;
                $run[$c] = 0;
            } elseif ($f['kind'] === 'capture') {
                $sum[$c]['captures']++;
                if ($f['chain']) {
                    $run[$c]++;
                } else {
                    $sum[$c]['moves']++;
                    $run[$c] = 1;
                }
                $sum[$c]['longest_chain'] = max($sum[$c]['longest_chain'], $run[$c]);
            } elseif ($f['kind'] === 'surplace') {
                $sum[$c]['surplace_claimed']++;
                $sum[$c === 'black' ? 'white' : 'black']['surplace_suffered']++;
            }

            if (! empty($f['promoted'])) {
                $sum[$c]['promotions']++;
            }
        }

        return $sum;
    }

    private function frame(string $kind, ?string $color, string $text, array $board, array $last, ?string $pieceId, bool $chain): array
    {
        return [
            'i' => 0,
            'kind' => $kind,
            'color' => $color,
            'text' => $text,
            'piece_id' => $pieceId,
            'chain' => $chain,
            'promoted' => false,
            'note' => null,
            'last' => array_values($last),
            'board' => $board,
            'material' => $this->material($board),
        ];
    }

    private function material(array $board): array
    {
        $m = ['black' => 0, 'white' => 0];

        foreach ($board as $row) {
            foreach ($row as $p) {
                if ($p !== null) {
                    $m[$p['color']] += $p['type'] === 'king' ? 3 : 1;
                }
            }
        }

        return $m;
    }

    private function colorOf(string $pieceId): string
    {
        return str_starts_with($pieceId, 'B') ? 'black' : 'white';
    }

    private function sq(array $pos): string
    {
        return self::FILES[$pos['col']] . (5 - $pos['row']);
    }

    private function find(array $board, string $id): ?array
    {
        foreach ($board as $r => $row) {
            foreach ($row as $c => $p) {
                if ($p !== null && $p['id'] === $id) {
                    return [$r, $c];
                }
            }
        }

        return null;
    }

    private function remove(array &$board, string $id): void
    {
        if ($pos = $this->find($board, $id)) {
            $board[$pos[0]][$pos[1]] = null;
        }
    }

    private function relocate(array &$board, string $id, array $to): void
    {
        $pos = $this->find($board, $id);

        if ($pos === null) {
            return;
        }

        $piece = $board[$pos[0]][$pos[1]];
        $board[$pos[0]][$pos[1]] = null;
        $board[$to['row']][$to['col']] = $piece;
    }

    private function promote(array &$board, string $id): void
    {
        if ($pos = $this->find($board, $id)) {
            $board[$pos[0]][$pos[1]]['type'] = 'king';
        }
    }
}
