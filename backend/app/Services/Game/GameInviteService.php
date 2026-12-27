<?php

namespace App\Services\Game;

use App\Actions\Game\StartGameAction;
use App\Enums\Game\GameMode;
use App\Enums\Game\GameStatus;
use App\Enums\Game\TimeControl;
use App\Models\Game;
use App\Models\GameInvite;
use App\Models\GamePlayer;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Invitations : parties privées (code ou lien), défis entre amis et revanches.
 * Les parties privées et les défis sont TOUJOURS amicaux (jamais classés).
 */
class GameInviteService
{
    public const TTL_MINUTES = 30;
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'; // sans I, L, O, 0, 1 : pas de confusion

    public function __construct(
        private StartGameAction $start,
        private GameConfigurationValidator $validator,
    ) {}

    public function createPrivate(User $creator, TimeControl $timeControl, string $color, ?User $invited = null): GameInvite
    {
        if ($invited !== null && $invited->is($creator)) {
            $this->fail('user', 'Vous ne pouvez pas vous défier vous-même.');
        }

        return DB::transaction(function () use ($creator, $timeControl, $color, $invited) {
            // Un seul code ouvert à la fois (par destinataire pour les défis).
            $old = GameInvite::query()
                ->where('creator_id', $creator->id)
                ->where('status', 'open')
                ->whereNull('rematch_of');

            $invited === null
                ? $old->whereNull('invited_user_id')
                : $old->where('invited_user_id', $invited->id);

            $old->update(['status' => 'cancelled']);

            return $this->make($creator, $invited, GameMode::CASUAL, $timeControl, $color, null);
        });
    }

    public function find(string $code): GameInvite
    {
        return GameInvite::query()
            ->with('creator:id,name')
            ->where('code', strtoupper(trim($code)))
            ->firstOrFail();
    }

    public function accept(User $user, string $code): Game
    {
        return DB::transaction(function () use ($user, $code) {
            $invite = GameInvite::query()
                ->where('code', strtoupper(trim($code)))
                ->lockForUpdate()
                ->first();

            if ($invite === null) {
                $this->fail('code', 'Code introuvable.');
            }

            if ($invite->status !== 'open') {
                $this->fail('code', "Cette invitation n'est plus disponible.");
            }

            if ($invite->expires_at->isPast()) {
                $this->fail('code', 'Cette invitation a expiré.');
            }

            if ((int) $invite->creator_id === (int) $user->id) {
                $this->fail('code', 'Vous ne pouvez pas rejoindre votre propre partie.');
            }

            if ($invite->invited_user_id !== null && (int) $invite->invited_user_id !== (int) $user->id) {
                $this->fail('code', 'Cette invitation est réservée à un autre joueur.');
            }

            $creator = User::findOrFail($invite->creator_id);

            if (app(\App\Services\Game\BlockService::class)->either($user, $creator)) {
                $this->fail('code', "Cette invitation n'est plus disponible.");
            }
            $choice = $invite->creator_color === 'random'
                ? (random_int(0, 1) === 1 ? 'black' : 'white')
                : $invite->creator_color;

            [$black, $white] = $choice === 'black' ? [$creator, $user] : [$user, $creator];

            $game = $this->start->execute($black, $white, $invite->game_mode, $invite->time_control);

            $invite->update(['status' => 'accepted', 'game_id' => $game->id]);

            return $game;
        });
    }

    public function cancel(User $user, string $code): void
    {
        $invite = $this->find($code);

        if ((int) $invite->creator_id !== (int) $user->id) {
            throw new AuthorizationException("Seul le créateur peut annuler l'invitation.");
        }

        if ($invite->status !== 'open') {
            $this->fail('code', "Cette invitation n'est plus ouverte.");
        }

        $invite->update(['status' => 'cancelled']);
    }

    public function decline(User $user, string $code): void
    {
        $invite = $this->find($code);

        if ($invite->invited_user_id === null || (int) $invite->invited_user_id !== (int) $user->id || $invite->status !== 'open') {
            $this->fail('code', 'Aucun défi à refuser.');
        }

        $invite->update(['status' => 'declined']);
    }

    /** Revanche : propose (ou accepte si l'adversaire l'a déjà proposée). Couleurs inversées. */
    public function rematch(User $user, Game $game): array
    {
        $game->loadMissing('players.user');

        $mine = $game->players->first(fn (GamePlayer $p) => (int) $p->user_id === (int) $user->id);
        $theirs = $game->players->first(fn (GamePlayer $p) => (int) $p->user_id !== (int) $user->id);

        if ($mine === null || $theirs === null) {
            $this->fail('game', 'Vous ne participez pas à cette partie.');
        }

        if ($game->status !== GameStatus::FINISHED) {
            $this->fail('game', "La partie n'est pas terminée.");
        }

        if ($game->tournament_id !== null) {
            $this->fail('game', 'Pas de revanche en tournoi.');
        }

        if ($game->ai_difficulty !== null || $theirs->user->is_bot) {
            $this->fail('game', "Pas de revanche contre l'IA : lancez une nouvelle partie.");
        }

        if (app(\App\Services\Game\BlockService::class)->either($user, $theirs->user)) {
            $this->fail('game', 'Revanche impossible.');
        }

        return DB::transaction(function () use ($user, $game, $mine, $theirs) {
            $incoming = GameInvite::query()
                ->where('rematch_of', $game->id)
                ->where('creator_id', $theirs->user_id)
                ->where('status', 'open')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if ($incoming !== null) {
                $new = $this->accept($user, $incoming->code);

                return ['status' => 'started', 'game_id' => $new->id];
            }

            $existing = GameInvite::query()
                ->where('rematch_of', $game->id)
                ->where('creator_id', $user->id)
                ->where('status', 'open')
                ->where('expires_at', '>', now())
                ->first();

            if ($existing !== null) {
                return ['status' => 'offered', 'code' => $existing->code];
            }

            $invite = $this->make(
                $user, $theirs->user, $game->game_mode, $game->time_control,
                $mine->color->opponent()->value, $game->id,
            );

            app(\App\Services\Notify\PushNotifier::class)->rematchOffer($theirs->user, $user, (int) $game->id);

            return ['status' => 'offered', 'code' => $invite->code];
        });
    }

    public function rematchState(User $user, Game $game): array
    {
        $accepted = GameInvite::query()
            ->where('rematch_of', $game->id)
            ->where('status', 'accepted')
            ->latest('id')
            ->first();

        if ($accepted !== null) {
            return ['status' => 'started', 'game_id' => $accepted->game_id];
        }

        $open = GameInvite::query()
            ->where('rematch_of', $game->id)
            ->where('status', 'open')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();

        if ($open === null) {
            return ['status' => 'none'];
        }

        return [
            'status' => (int) $open->creator_id === (int) $user->id ? 'offered' : 'received',
            'code' => $open->code,
        ];
    }

    public function present(GameInvite $invite, User $viewer): array
    {
        $expired = $invite->status === 'open' && $invite->expires_at->isPast();
        $gameId = null;

        if ($invite->status === 'accepted' && $invite->game_id) {
            $isPlayer = GamePlayer::query()
                ->where('game_id', $invite->game_id)
                ->where('user_id', $viewer->id)
                ->exists();
            $gameId = $isPlayer ? $invite->game_id : null;
        }

        return [
            'code' => $invite->code,
            'status' => $expired ? 'expired' : $invite->status,
            'creator' => $invite->creator?->name,
            'game_mode' => $invite->game_mode->value,
            'time_control' => $invite->time_control->value,
            'game_id' => $gameId,
            'mine' => (int) $invite->creator_id === (int) $viewer->id,
            'expires_at' => $invite->expires_at->toIso8601String(),
        ];
    }

    private function make(User $creator, ?User $invited, GameMode $mode, TimeControl $timeControl, string $color, ?int $rematchOf): GameInvite
    {
        $this->validator->validate($mode, $timeControl);

        return GameInvite::create([
            'code' => $this->newCode(),
            'creator_id' => $creator->id,
            'invited_user_id' => $invited?->id,
            'game_mode' => $mode,
            'time_control' => $timeControl,
            'creator_color' => $color,
            'status' => 'open',
            'rematch_of' => $rematchOf,
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
        ]);
    }

    private function newCode(): string
    {
        for ($try = 0; $try < 10; $try++) {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }

            if (! GameInvite::query()->where('code', $code)->exists()) {
                return $code;
            }
        }

        throw new \RuntimeException('Impossible de générer un code.');
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}
