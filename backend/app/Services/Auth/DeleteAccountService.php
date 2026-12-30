<?php

namespace App\Services\Auth;

use App\Actions\Game\ResignGameAction;
use App\Models\AuthToken;
use App\Models\ChatMessage;
use App\Models\Friendship;
use App\Models\Game;
use App\Models\GameInvite;
use App\Models\MatchmakingTicket;
use App\Models\PushSubscription;
use App\Models\Rating;
use App\Models\Tournament;
use App\Models\TournamentInvitation;
use App\Models\TournamentPlayer;
use App\Models\TwoFactorChallenge;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Suppression de compte (exigée par l'App Store et Google Play).
 * Les données personnelles sont effacées ; la ligne du joueur est anonymisée ("Joueur supprimé")
 * pour que les parties jouées par ses adversaires restent cohérentes.
 */
class DeleteAccountService
{
    public function delete(User $user): void
    {
        if ($user->clerk_id !== null && filled(config('galsen.clerk.secret_key'))) {
            try { // meilleur effort : supprime aussi le compte côté Clerk
                Http::withToken((string) config('galsen.clerk.secret_key'))->timeout(8)
                    ->delete('https://api.clerk.com/v1/users/' . urlencode($user->clerk_id));
            } catch (Throwable $e) {
                report($e);
            }
        }

        DB::transaction(function () use ($user) {
            $id = (int) $user->id;

            // Parties en cours : abandon (l'adversaire gagne).
            Game::query()->where('status', '!=', 'finished')
                ->whereHas('players', fn ($q) => $q->where('user_id', $id))->get()
                ->each(function (Game $g) use ($user) {
                    try {
                        app(ResignGameAction::class)->execute($g, $user);
                    } catch (Throwable $e) {
                        report($e);
                    }
                });

            // Tournois : ses tournois en inscription sont annulés, il est retiré des autres en inscription.
            Tournament::query()->where('creator_id', $id)->where('status', 'registration')->update(['status' => 'cancelled']);
            TournamentPlayer::query()->where('user_id', $id)
                ->whereIn('tournament_id', Tournament::query()->where('status', 'registration')->select('id'))->delete();
            TournamentInvitation::query()->where('user_id', $id)->where('status', 'pending')->update(['status' => 'cancelled']);

            GameInvite::query()->where(fn ($q) => $q->where('creator_id', $id)->orWhere('invited_user_id', $id))
                ->where('status', 'open')->update(['status' => 'cancelled']);
            MatchmakingTicket::query()->where('user_id', $id)->where('status', 'waiting')->update(['status' => 'cancelled']);

            // Données personnelles.
            $user->tokens()->delete();
            PushSubscription::query()->where('user_id', $id)->delete();
            UserNotification::query()->where('user_id', $id)->delete();
            Friendship::query()->where('requester_id', $id)->orWhere('receiver_id', $id)->delete();
            TwoFactorChallenge::query()->where('user_id', $id)->delete();
            AuthToken::query()->where('user_id', $id)->delete();
            Rating::query()->where('user_id', $id)->delete();
            ChatMessage::query()->where('user_id', $id)->update(['body' => '[message supprimé]']);

            $user->forceFill([
                'name' => 'Joueur supprimé',
                'email' => "deleted-{$id}@galsen.local",
                'password' => Hash::make(Str::random(40)),
                'clerk_id' => null,
                'two_factor_enabled' => false,
                'notify_prefs' => null,
                'is_admin' => false,
                'suspended_at' => null,
                'suspended_until' => null,
                'suspension_reason' => null,
                'remember_token' => null,
                'deleted_at' => now(),
            ])->save();
        });
    }
}
