<?php

namespace App\Services\AI;

use App\DTOs\Game\ClockState;
use App\DTOs\Game\GameSession;
use App\DTOs\Game\MoveResult;
use App\Enums\Game\AiDifficulty;
use App\Enums\Game\GameStatus;
use App\Enums\Game\PieceColor;
use App\Services\Game\GameEngine;
use LogicException;

/**
 * IA : Minimax + élagage alpha-bêta + approfondissement itératif (limité en temps).
 *
 * Règle d'or : l'IA ne touche JAMAIS au plateau. Elle ne fait que :
 *  - demander au moteur la liste des actions légales (getLegalActions) ;
 *  - tester des actions sur des copies de la partie, avec les vraies règles (playMove, claimSurplace, endChain).
 * Elle ne peut donc ni tricher, ni ignorer le surplace, ni les promotions.
 */
final class AiPlayer
{
    private const WIN = 100000.0;

    private GameEngine $engine;
    private PieceColor $me;
    private float $deadline = 0.0;
    private bool $enforce = false;
    private int $nodes = 0;

    public function __construct(private ?int $budgetMs = null) {}

    /**
     * @return array{type: string, move?: \App\DTOs\Game\Move, capture?: bool, piece_id?: string}
     */
    public function chooseAction(GameEngine $engine, GameSession $session, AiDifficulty $difficulty): array
    {
        $actions = $engine->getLegalActions($session);

        if ($actions === []) {
            throw new LogicException("Aucune action légale pour l'IA.");
        }

        if (count($actions) === 1) {
            return $actions[0];
        }

        // Erreurs volontaires des niveaux faibles : coup légal tiré au hasard (jamais "s'arrêter en chaîne").
        if ($difficulty->blunderPercent() > 0 && mt_rand(1, 100) <= $difficulty->blunderPercent()) {
            $pool = array_values(array_filter($actions, fn (array $a) => $a['type'] !== 'end_chain'));
            $pool = $pool === [] ? $actions : $pool;

            return $pool[mt_rand(0, count($pool) - 1)];
        }

        $this->engine = $engine;
        $this->me = $session->state->currentPlayer;
        $this->nodes = 0;
        $this->deadline = microtime(true) + ($this->budgetMs ?? $difficulty->budgetMs()) / 1000;

        $ordered = $this->order($actions);
        $best = null;

        for ($depth = 1; $depth <= $difficulty->maxDepth(); $depth++) {
            $this->enforce = $depth > 1; // la profondeur 1 va toujours au bout

            try {
                $scored = $this->searchRoot($session, $ordered, $depth);
            } catch (SearchTimeUp) {
                break;
            }

            if ($scored === []) {
                break;
            }

            usort($scored, fn (array $a, array $b) => $b['score'] <=> $a['score']);
            $best = $scored;
            $ordered = array_map(fn (array $s) => $s['action'], $scored);

            if ($scored[0]['score'] >= self::WIN) {
                break; // victoire forcée trouvée
            }
        }

        if ($best === null) {
            return $ordered[0];
        }

        // Parmi les meilleurs coups à égalité, on varie.
        $top = $best[0]['score'];
        $ties = array_values(array_filter($best, fn (array $s) => $s['score'] >= $top - 0.001));

        return $ties[mt_rand(0, count($ties) - 1)]['action'];
    }

    /** Exécute une action du moteur sur une session (utilisé par la recherche et par les tests). */
    public function execute(GameEngine $engine, GameSession $session, array $action, int $nowMs = 0): MoveResult
    {
        $player = $session->state->currentPlayer;
        $version = $session->state->version;

        return match ($action['type']) {
            'move' => $engine->playMove($session, $player, $action['move'], $version, $nowMs),
            'claim' => $engine->claimSurplace($session, $player, $action['piece_id'], $version, $nowMs),
            'end_chain' => $engine->endChain($session, $player, $version, $nowMs),
        };
    }

    private function searchRoot(GameSession $session, array $actions, int $depth): array
    {
        $scored = [];

        foreach ($actions as $action) {
            $child = $this->apply($session, $action);

            if ($child === null) {
                continue;
            }

            $cost = $child->state->activePieceId !== null ? 0 : 1;
            $scored[] = [
                'action' => $action,
                'score' => $this->minimax($child, $depth - $cost, -INF, INF),
            ];
        }

        return $scored;
    }

    private function minimax(GameSession $s, int $depth, float $alpha, float $beta): float
    {
        if ($s->state->status === GameStatus::FINISHED) {
            return $this->terminal($s, $depth);
        }

        if ($depth <= 0) {
            return $this->evaluate($s);
        }

        $this->tick();

        $actions = $this->engine->getLegalActions($s);

        if ($actions === []) {
            return $this->evaluate($s);
        }

        $maximizing = $s->state->currentPlayer === $this->me;
        $value = $maximizing ? -INF : INF;

        foreach ($this->order($actions) as $action) {
            $child = $this->apply($s, $action);

            if ($child === null) {
                continue;
            }

            // Une chaîne de captures est un seul "coup" : elle ne consomme pas de profondeur.
            $cost = $child->state->activePieceId !== null ? 0 : 1;
            $score = $this->minimax($child, $depth - $cost, $alpha, $beta);

            if ($maximizing) {
                $value = max($value, $score);
                $alpha = max($alpha, $value);
            } else {
                $value = min($value, $score);
                $beta = min($beta, $value);
            }

            if ($alpha >= $beta) {
                break;
            }
        }

        return is_infinite($value) ? $this->evaluate($s) : $value;
    }

    private function apply(GameSession $s, array $action): ?GameSession
    {
        $child = new GameSession(
            clone $s->state,
            new ClockState(null, null, null, null), // la recherche ne consomme jamais de temps de partie
            $s->mode,
            $s->timeControl,
            null,
        );

        try {
            $result = $this->execute($this->engine, $child, $action);
        } catch (LogicException) {
            return null;
        }

        return $result->accepted ? $child : null;
    }

    private function terminal(GameSession $s, int $depth): float
    {
        $winner = $s->result?->winner;

        if ($winner === null) {
            return 0.0; // nul
        }

        // Plus la victoire est rapide (profondeur restante élevée), mieux c'est ; pour une défaite, l'inverse.
        return $winner === $this->me ? self::WIN + $depth : -self::WIN - $depth;
    }

    /** Évaluation statique du point de vue de l'IA : matériel, avancement, centre, risque de surplace. */
    private function evaluate(GameSession $s): float
    {
        $score = 0.0;

        foreach ($s->state->board as $r => $row) {
            foreach ($row as $c => $piece) {
                if ($piece === null) {
                    continue;
                }

                $value = $piece->isKing() ? 320.0 : 100.0;

                if (! $piece->isKing()) {
                    $progress = $piece->color === PieceColor::BLACK ? $r : 4 - $r;
                    $value += $progress * 8; // se rapprocher de la promotion
                }

                $value += (2 - abs($c - 2)) * 2; // léger goût pour le centre

                $score += $piece->color === $this->me ? $value : -$value;
            }
        }

        // Fenêtre de surplace ouverte : le réclamant va retirer une pièce adverse.
        if ($s->state->status === GameStatus::SURPLACE_WINDOW && isset($s->state->surplaceOptions['offender'])) {
            $offender = PieceColor::from($s->state->surplaceOptions['offender']);
            $score += $offender === $this->me ? -150.0 : 150.0;
        }

        return $score;
    }

    private function order(array $actions): array
    {
        usort($actions, fn (array $a, array $b) => $this->priority($a) <=> $this->priority($b));

        return $actions;
    }

    private function priority(array $action): int
    {
        return match (true) {
            $action['type'] === 'claim' => 0,
            $action['type'] === 'move' && ($action['capture'] ?? false) => 1,
            $action['type'] === 'move' => 2,
            default => 3,
        };
    }

    private function tick(): void
    {
        if ((++$this->nodes & 63) === 0 && $this->enforce && microtime(true) > $this->deadline) {
            throw new SearchTimeUp();
        }
    }
}
