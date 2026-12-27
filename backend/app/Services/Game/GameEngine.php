<?php

namespace App\Services\Game;

use App\DTOs\Game\GameResult;
use App\DTOs\Game\GameSession;
use App\DTOs\Game\GameState;
use App\DTOs\Game\Move;
use App\DTOs\Game\MoveResult;
use App\DTOs\Game\Position;
use App\Enums\Game\GameMode;
use App\Enums\Game\GameResultReason;
use App\Enums\Game\GameStatus;
use App\Enums\Game\PieceColor;
use App\Enums\Game\TimeControl;
use DomainException;

/**
 * Orchestrateur. Chaque action travaille sur un CLONE de l'état :
 * la session n'est modifiée qu'à la toute fin, si tout a réussi.
 * (Une exception ou un rejet laisse donc la partie intacte.)
 */
class GameEngine
{
    public function __construct(
        private GameConfigurationValidator $configValidator,
        private BoardManager $board,
        private MovementGenerator $movement,
        private MoveValidator $validator,
        private CaptureService $captures,
        private CaptureChainService $chains,
        private SurplaceService $surplace,
        private PromotionService $promotion,
        private GameResultService $results,
        private GameClockService $clock,
        private TurnService $turns,
        private GameStateSerializer $serializer,
    ) {}

    public static function create(): self
    {
        $board = new BoardManager();
        $movement = new MovementGenerator($board);
        $captures = new CaptureService($board);
        $clock = new GameClockService();

        return new self(
            new GameConfigurationValidator(),
            $board,
            $movement,
            new MoveValidator($board, $movement),
            $captures,
            new CaptureChainService($board, $captures),
            new SurplaceService($board, $captures),
            new PromotionService($board),
            new GameResultService($board, $movement, $captures),
            $clock,
            new TurnService(),
            new GameStateSerializer($clock),
        );
    }

    public function startGame(GameMode $mode, TimeControl $timeControl, int $nowMs): GameSession
    {
        $this->configValidator->validate($mode, $timeControl);

        $state = $this->board->createInitialState();

        return new GameSession(
            $state,
            $this->clock->startClock($timeControl, $state->currentPlayer, $nowMs),
            $mode,
            $timeControl,
        );
    }

    public function getState(GameSession $session, int $nowMs): array
    {
        return $this->serializer->toArray($session, $nowMs);
    }

    // ------------------------------------------------------------------ actions

    public function playMove(GameSession $session, PieceColor $player, Move $move, int $expectedVersion, int $nowMs): MoveResult
    {
        $error = $this->preflight($session, $player, $expectedVersion, $nowMs);
        if ($error !== null) {
            return $error;
        }

        $work = clone $session->state;
        $events = [];

        // L'adversaire joue au lieu de réclamer : la fenêtre expire.
        if ($work->status === GameStatus::SURPLACE_WINDOW) {
            $this->surplace->expireWindow($work);
            $events[] = ['type' => 'surplace_window_expired'];
        }

        return $this->captures->findOption($work, $move) !== null
            ? $this->applyCapture($session, $work, $player, $move, $nowMs, $events)
            : $this->applySimpleMove($session, $work, $player, $move, $nowMs, $events);
    }

    /** Le joueur s'arrête en cours de chaîne : l'adversaire peut réclamer le surplace. */
    public function endChain(GameSession $session, PieceColor $player, int $expectedVersion, int $nowMs): MoveResult
    {
        $error = $this->preflight($session, $player, $expectedVersion, $nowMs);
        if ($error !== null) {
            return $error;
        }

        $work = clone $session->state;

        if ($work->activePieceId === null) {
            return MoveResult::rejected('Aucune chaîne de captures en cours.', $session->state->version);
        }

        $forgotten = $this->chains->stopChain($work);
        $events = [['type' => 'chain_stopped', 'forgotten_piece_id' => $forgotten]];

        $this->turns->switchTurn($work);

        $opened = false;
        if ($forgotten !== null) {
            $this->surplace->createSurplaceWindow($work, [$forgotten]);
            $events[] = ['type' => 'surplace_window_opened', 'eligible' => [$forgotten]];
            $opened = true;
        }

        $this->results->assertHasLegalAction($work);
        $this->commit($session, $work, $nowMs, true);

        return new MoveResult(
            accepted: true,
            surplaceWindowOpened: $opened,
            version: $session->state->version,
            events: $events,
        );
    }

    public function claimSurplace(GameSession $session, PieceColor $player, string $pieceId, int $expectedVersion, int $nowMs): MoveResult
    {
        $error = $this->preflight($session, $player, $expectedVersion, $nowMs);
        if ($error !== null) {
            return $error;
        }

        $work = clone $session->state;

        if ($work->status !== GameStatus::SURPLACE_WINDOW) {
            return MoveResult::rejected('Aucune fenêtre de surplace ouverte.', $session->state->version);
        }

        if (! $this->surplace->canClaim($work, $pieceId)) {
            return MoveResult::rejected('Pièce non éligible au surplace.', $session->state->version);
        }

        $claim = $this->surplace->claim($work, $pieceId, $player);
        $this->promotion->checkLastPiecePromotion($work);

        $events = [[
            'type' => 'surplace_claimed',
            'piece_id' => $claim->removedPiece->id,
            'position' => $claim->position->toArray(),
            'claimed_by' => $player->value,
        ]];

        $final = $this->results->checkGameResult($work, $player);
        if ($final !== null) {
            $this->finishSession($session, $work, $final, $nowMs);
            $events[] = $this->finishedEvent($final);

            return new MoveResult(accepted: true, gameResult: $final, version: $session->state->version, events: $events);
        }

        $this->results->assertHasLegalAction($work);
        $this->commit($session, $work, $nowMs, false); // le réclamant garde la main et son chronomètre

        return new MoveResult(
            accepted: true,
            capturedPieceId: $claim->removedPiece->id,
            version: $session->state->version,
            events: $events,
        );
    }

    public function resign(GameSession $session, PieceColor $player, int $nowMs): GameResult
    {
        if ($session->state->status === GameStatus::FINISHED) {
            throw new DomainException('La partie est déjà terminée.');
        }

        $result = $this->results->resignation($player);
        $this->finishSession($session, clone $session->state, $result, $nowMs);

        return $result;
    }

    /** Nul par accord : l'adversaire a accepté la proposition. */
    public function agreeDraw(GameSession $session, int $nowMs): GameResult
    {
        if ($session->state->status === GameStatus::FINISHED) {
            throw new DomainException('La partie est déjà terminée.');
        }

        $result = new GameResult(null, \App\Enums\Game\GameResultReason::DRAW_AGREEMENT);
        $this->finishSession($session, clone $session->state, $result, $nowMs);

        return $result;
    }

    /** Déconnexion prolongée : victoire de l'adversaire de l'absent. */
    public function abandon(GameSession $session, PieceColor $absent, int $nowMs): GameResult
    {
        if ($session->state->status === GameStatus::FINISHED) {
            throw new DomainException('La partie est déjà terminée.');
        }

        $result = $this->results->abandonment($absent);
        $this->finishSession($session, clone $session->state, $result, $nowMs);

        return $result;
    }

    /** À appeler aussi depuis une tâche planifiée : le temps peut expirer sans qu'aucune action n'arrive. */
    public function checkTimeout(GameSession $session, int $nowMs): ?GameResult
    {
        if ($session->state->status === GameStatus::FINISHED
            || ! $this->clock->hasExpired($session->clock, $nowMs)) {
            return null;
        }

        $result = $this->results->timeout($session->clock->active);
        $this->finishSession($session, clone $session->state, $result, $nowMs);

        return $result;
    }

    /**
     * Actions légales du joueur courant (interface, IA, tests).
     * @return array<int, array{type: string, move?: Move, capture?: bool, piece_id?: string}>
     */
    public function getLegalActions(GameSession $session): array
    {
        $state = $session->state;

        if ($state->status === GameStatus::FINISHED) {
            return [];
        }

        $actions = [];

        if ($state->status === GameStatus::SURPLACE_WINDOW) {
            foreach ($state->surplaceOptions['eligible'] ?? [] as $pieceId) {
                $actions[] = ['type' => 'claim', 'piece_id' => $pieceId];
            }
        }

        if ($state->activePieceId !== null) {
            foreach ($this->chains->getNextCaptures($state, $state->activePieceId) as $option) {
                $actions[] = ['type' => 'move', 'move' => $option->toMove(), 'capture' => true];
            }
            $actions[] = ['type' => 'end_chain'];

            return $actions;
        }

        foreach ($this->captures->findCapturingPieces($state, $state->currentPlayer) as $options) {
            foreach ($options as $option) {
                $actions[] = ['type' => 'move', 'move' => $option->toMove(), 'capture' => true];
            }
        }

        foreach ($this->movement->getAllMoves($state, $state->currentPlayer) as [$from, $to]) {
            $actions[] = ['type' => 'move', 'move' => new Move($from, $to), 'capture' => false];
        }

        return $actions;
    }

    // ------------------------------------------------------------------ interne

    /** Ordre de la spécification : partie active, joueur, tour, version, chronomètre. */
    private function preflight(GameSession $session, PieceColor $player, int $expectedVersion, int $nowMs): ?MoveResult
    {
        $state = $session->state;

        if ($state->status === GameStatus::FINISHED) {
            return MoveResult::rejected('La partie est terminée.', $state->version);
        }

        if (! $this->turns->isPlayersTurn($state, $player)) {
            return MoveResult::rejected("Ce n'est pas votre tour.", $state->version);
        }

        if ($state->version !== $expectedVersion) {
            return MoveResult::rejected("Version périmée : rechargez l'état de la partie.", $state->version);
        }

        if ($this->clock->hasExpired($session->clock, $nowMs)) {
            $result = $this->results->timeout($player);
            $this->finishSession($session, clone $state, $result, $nowMs);

            return MoveResult::rejected('Temps écoulé.', $session->state->version, $result);
        }

        return null;
    }

    private function applyCapture(GameSession $session, GameState $work, PieceColor $player, Move $move, int $nowMs, array $events): MoveResult
    {
        $check = $this->captures->validateCapture($work, $move, $player);
        if (! $check->valid) {
            return MoveResult::rejected($check->error ?? 'Capture illégale.', $session->state->version);
        }

        $pieceId = $this->board->getPieceAt($work, $move->from)->id;
        $wasKing = $this->board->getPieceAt($work, $move->from)->isKing();

        $chain = $this->chains->continueChain($work, $move, $this->promotion->afterAction(...));
        $option = $chain->capture->option;
        $promoted = ! $wasKing && $this->isKing($work, $pieceId);

        $events[] = [
            'type' => 'capture',
            'piece_id' => $pieceId,
            'captured_piece_id' => $option->capturedPieceId,
            'from' => $option->from->toArray(),
            'to' => $option->to->toArray(),
        ];
        if ($promoted) {
            $events[] = ['type' => 'promotion', 'piece_id' => $pieceId];
        }

        $final = $chain->mustContinue ? null : $this->results->checkGameResult($work, $player->opponent());
        if ($final !== null) {
            $this->finishSession($session, $work, $final, $nowMs);
            $events[] = $this->finishedEvent($final);

            return new MoveResult(
                accepted: true, captured: true, capturedPieceId: $option->capturedPieceId,
                promoted: $promoted, gameResult: $final, version: $session->state->version, events: $events,
            );
        }

        if ($chain->mustContinue) {
            $this->commit($session, $work, $nowMs, false);

            return new MoveResult(
                accepted: true, captured: true, capturedPieceId: $option->capturedPieceId,
                promoted: $promoted, mustContinue: true, version: $session->state->version, events: $events,
            );
        }

        $this->turns->switchTurn($work);
        $this->results->assertHasLegalAction($work);
        $this->commit($session, $work, $nowMs, true);

        return new MoveResult(
            accepted: true, captured: true, capturedPieceId: $option->capturedPieceId,
            promoted: $promoted, version: $session->state->version, events: $events,
        );
    }

    private function applySimpleMove(GameSession $session, GameState $work, PieceColor $player, Move $move, int $nowMs, array $events): MoveResult
    {
        $check = $this->validator->validateMove($work, $move, $player);
        if (! $check->valid) {
            return MoveResult::rejected($check->error ?? 'Déplacement illégal.', $session->state->version);
        }

        $piece = $this->board->getPieceAt($work, $move->from);
        $pieceId = $piece->id;
        $wasKing = $piece->isKing();

        // Pièces éligibles au surplace : figées AVANT le coup, jamais recalculées après.
        $eligible = $this->surplace->findEligiblePieces($work, $player);

        $this->board->movePiece($work, $move->from, $move->to);
        $this->promotion->afterAction($work, $pieceId);
        $promoted = ! $wasKing && $this->isKing($work, $pieceId);

        $events[] = [
            'type' => 'move',
            'piece_id' => $pieceId,
            'from' => $move->from->toArray(),
            'to' => $move->to->toArray(),
        ];
        if ($promoted) {
            $events[] = ['type' => 'promotion', 'piece_id' => $pieceId];
        }

        $violation = $this->surplace->isViolation($eligible, false);
        $final = $violation ? $this->results->checkElimination($work) : $this->results->checkGameResult($work, $player->opponent());
        if ($final !== null) {
            $this->finishSession($session, $work, $final, $nowMs);
            $events[] = $this->finishedEvent($final);

            return new MoveResult(accepted: true, promoted: $promoted, gameResult: $final, version: $session->state->version, events: $events);
        }

        $this->turns->switchTurn($work);

        $opened = false;
        if ($this->surplace->isViolation($eligible, false)) {
            $this->surplace->createSurplaceWindow($work, $eligible);
            $events[] = ['type' => 'surplace_window_opened', 'eligible' => $eligible];
            $opened = true;
        }

        $rep = $this->recordPosition($work);
        if ($rep !== null) {
            $this->finishSession($session, $work, $rep, $nowMs);
            $events[] = $this->finishedEvent($rep);

            return new MoveResult(accepted: true, promoted: $promoted, surplaceWindowOpened: $opened, gameResult: $rep, version: $session->state->version, events: $events);
        }

        $this->results->assertHasLegalAction($work);
        $this->commit($session, $work, $nowMs, true);

        return new MoveResult(
            accepted: true, promoted: $promoted, surplaceWindowOpened: $opened,
            version: $session->state->version, events: $events,
        );
    }

    /** Nul par répétition : même position (même joueur au trait) 3 fois. */
    private function recordPosition(GameState $work): ?GameResult
    {
        $rows = array_map(
            fn (array $row) => implode('', array_map(
                fn ($p) => $p === null ? '.' : ($p->color === PieceColor::BLACK ? 'b' : 'w') . ($p->isKing() ? 'K' : 'p'),
                $row
            )),
            $work->board
        );
        $key = md5($work->currentPlayer->value . '|' . ($work->surplaceOptions ? 'S' : '-') . '|' . implode('/', $rows));
        $n = ($work->positionCounts[$key] ?? 0) + 1;
        $work->positionCounts[$key] = $n;

        return $n >= 3 ? new GameResult(null, GameResultReason::DRAW_REPETITION) : null;
    }

    private function commit(GameSession $session, GameState $work, int $nowMs, bool $turnSwitched): void
    {
        $work->version++;
        $session->state = $work;

        if ($turnSwitched) {
            $this->clock->switchPlayerClock($session->clock, $work->currentPlayer, $nowMs);
        }
    }

    private function finishSession(GameSession $session, GameState $work, GameResult $result, int $nowMs): void
    {
        $this->results->finish($work, $result);
        $work->version++;

        $session->state = $work;
        $session->result = $result;
        $this->clock->pauseClock($session->clock, $nowMs);
    }

    private function finishedEvent(GameResult $result): array
    {
        return [
            'type' => 'game_finished',
            'winner' => $result->winner?->value,
            'reason' => $result->reason->value,
        ];
    }

    private function isKing(GameState $state, string $pieceId): bool
    {
        $position = $this->board->findPiecePosition($state, $pieceId);

        return $position !== null && $this->board->getPieceAt($state, $position)->isKing();
    }
}
