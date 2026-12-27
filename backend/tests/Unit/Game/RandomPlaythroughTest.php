<?php

namespace Tests\Unit\Game;

use App\DTOs\Game\GameSession;
use App\Enums\Game\GameMode;
use App\Enums\Game\GameStatus;
use App\Enums\Game\PieceColor;
use App\Enums\Game\TimeControl;
use App\Services\Game\GameEngine;
use LogicException;
use PHPUnit\Framework\TestCase;

/**
 * Joue des parties aléatoires (graine fixe = reproductible) pour vérifier :
 *  - le moteur n'accepte et ne rejette jamais à tort une action qu'il propose lui-même ;
 *  - votre décision n°2 : "aucun coup légal" n'arrive jamais ;
 *  - les invariants (12 pièces max par camp, ids uniques, version +1 par action).
 */
class RandomPlaythroughTest extends TestCase
{
    public function test_random_games_never_break_the_engine(): void
    {
        mt_srand(2025);
        $engine = GameEngine::create();
        $finished = 0;
        $blocked = [];

        for ($g = 0; $g < 150; $g++) {
            $session = $engine->startGame(GameMode::CASUAL, TimeControl::UNLIMITED, 0);
            $log = [];

            for ($ply = 0; $ply < 400 && $session->state->status !== GameStatus::FINISHED; $ply++) {
                $actions = $engine->getLegalActions($session);
                $this->assertNotEmpty($actions, "Aucune action légale (partie $g, coup $ply).");

                $action = $this->pick($actions);
                $player = $session->state->currentPlayer;
                $version = $session->state->version;
                $log[] = $this->describe($player, $action);

                try {
                    $res = match ($action['type']) {
                        'move' => $engine->playMove($session, $player, $action['move'], $version, 0),
                        'claim' => $engine->claimSurplace($session, $player, $action['piece_id'], $version, 0),
                        'end_chain' => $engine->endChain($session, $player, $version, 0),
                    };
                } catch (LogicException $e) {
                    if (get_class($e) !== LogicException::class) {
                        throw $e; // vraie erreur de moteur, pas une position bloquée
                    }
                    $blocked[] = "partie $g : {$e->getMessage()} | derniers coups : " . implode(' ; ', array_slice($log, -6));
                    break;
                }

                $this->assertTrue($res->accepted, "Action légale rejetée ({$res->error}) : " . end($log));
                $this->assertSame($version + 1, $session->state->version);
                $this->assertInvariants($session);
            }

            if ($session->state->status === GameStatus::FINISHED) {
                $finished++;
            }
        }

        $this->assertSame([], $blocked, "Positions sans action légale (décision n°2 non respectée) :\n" . implode("\n", $blocked));
        $this->assertGreaterThan(0, $finished, 'Aucune partie aléatoire ne s\'est terminée.');
    }

    private function pick(array $actions): array
    {
        $claims = array_values(array_filter($actions, fn ($a) => $a['type'] === 'claim'));
        $ends = array_values(array_filter($actions, fn ($a) => $a['type'] === 'end_chain'));
        $moves = array_values(array_filter($actions, fn ($a) => $a['type'] === 'move'));
        $captures = array_values(array_filter($moves, fn ($a) => $a['capture']));

        if ($claims !== [] && mt_rand(0, 1) === 1) {
            return $claims[mt_rand(0, count($claims) - 1)];
        }
        if ($ends !== [] && mt_rand(0, 9) === 0) {
            return $ends[0];
        }
        if ($captures !== [] && mt_rand(0, 9) < 6) {
            return $captures[mt_rand(0, count($captures) - 1)];
        }
        if ($moves !== []) {
            return $moves[mt_rand(0, count($moves) - 1)];
        }

        return $claims[0] ?? $ends[0];
    }

    private function describe(PieceColor $player, array $action): string
    {
        if ($action['type'] !== 'move') {
            return $player->value . ':' . $action['type'] . ($action['piece_id'] ?? '');
        }

        $m = $action['move'];

        return "{$player->value}:({$m->from->row},{$m->from->col})>({$m->to->row},{$m->to->col})" . ($action['capture'] ? 'x' : '');
    }

    private function assertInvariants(GameSession $session): void
    {
        $ids = [];
        $black = 0;
        $white = 0;

        $this->assertCount(5, $session->state->board);

        foreach ($session->state->board as $row) {
            $this->assertCount(5, $row);
            foreach ($row as $piece) {
                if ($piece === null) {
                    continue;
                }
                $this->assertNotContains($piece->id, $ids, 'Identifiant de pièce dupliqué.');
                $ids[] = $piece->id;
                $piece->color === PieceColor::BLACK ? $black++ : $white++;
            }
        }

        $this->assertLessThanOrEqual(12, $black);
        $this->assertLessThanOrEqual(12, $white);
    }
}
