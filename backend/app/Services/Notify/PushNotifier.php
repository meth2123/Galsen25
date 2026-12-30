<?php

namespace App\Services\Notify;

use App\Jobs\SendPushJob;
use App\Models\Game;
use App\Models\Tournament;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Notifications : push uniquement (jamais d'e-mail), enregistrées aussi dans la boîte du site.
 * Chaque joueur peut couper une catégorie ; les invités et les robots n'en reçoivent pas.
 */
class PushNotifier
{
    public const CATEGORIES = ['tournament' => 'Tournois', 'social' => 'Amis, défis et revanches'];

    public function send(int|User|null $to, string $category, string $type, string $title, ?string $body = null, ?string $url = null): void
    {
        $user = $to instanceof User ? $to : ($to === null ? null : User::query()->find($to));

        if ($user === null || $user->is_bot || $user->is_guest) {
            return;
        }

        if ((($user->notify_prefs ?? [])[$category] ?? true) === false) {
            return;
        }

        $uid = (int) $user->id;

        DB::afterCommit(function () use ($uid, $category, $type, $title, $body, $url) {
            try {
                $n = UserNotification::create([
                    'user_id' => $uid, 'type' => $type, 'category' => $category,
                    'title' => mb_substr($title, 0, 120), 'body' => $body === null ? null : mb_substr($body, 0, 240), 'url' => $url,
                ]);

                SendPushJob::dispatchAfterResponse($uid, [
                    'title' => $title, 'body' => $body, 'url' => $url ?? '/', 'tag' => $type . ':' . ($url ?? ''), 'id' => $n->id,
                ]);
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    public function tournamentInvite(User $to, Tournament $t, User $by): void
    {
        $this->send($to, 'tournament', 'tournament.invite', 'Invitation à un tournoi', "{$by->name} vous invite à « {$t->name} ».", '/tournoi/' . $t->id);
    }

    /** @param int[] $userIds */
    public function tournamentGame(Tournament $t, Game $g, array $userIds): void
    {
        foreach (array_unique($userIds) as $id) {
            $this->send((int) $id, 'tournament', 'tournament.game', 'Votre partie de tournoi commence',
                "« {$t->name} » : ouvrez-la maintenant, le chronomètre est lancé.", '/jeu/' . $g->id);
        }
    }

    /** @param int[] $userIds */
    public function tournamentFinished(Tournament $t, array $userIds, ?string $winner): void
    {
        foreach (array_unique($userIds) as $id) {
            $this->send((int) $id, 'tournament', 'tournament.finished', 'Tournoi terminé',
                $winner ? "« {$t->name} » : vainqueur {$winner}." : "« {$t->name} » est terminé.", '/tournoi/' . $t->id);
        }
    }

    public function friendRequest(User $to, User $from): void
    {
        $this->send($to, 'social', 'friend.request', 'Demande d’ami', "{$from->name} veut devenir votre ami.", '/amis');
    }

    public function friendAccepted(User $to, User $by): void
    {
        $this->send($to, 'social', 'friend.accepted', 'Nouvel ami', "{$by->name} est maintenant votre ami.", '/amis');
    }

    public function challenge(User $to, User $from, string $timeControl): void
    {
        $label = $timeControl === 'unlimited' ? 'sans limite de temps' : ($timeControl === '5m' ? 'en 5 minutes' : 'en 10 minutes');
        $this->send($to, 'social', 'challenge', 'Défi reçu', "{$from->name} vous défie {$label}.", '/amis');
    }

    public function rematchOffer(User $to, User $from, int $gameId): void
    {
        $this->send($to, 'social', 'rematch', 'Revanche proposée', "{$from->name} propose une revanche.", '/jeu/' . $gameId);
    }

    public function leagueUpdate(User $to, string $leagueName, string $status): void
    {
        $title = $status === 'promoted' ? 'Promotion de ligue' : ($status === 'relegated' ? 'Fin de semaine de ligue' : 'Classement de ligue');
        $body = $status === 'promoted'
            ? "Félicitations ! Vous passez en ligue {$leagueName}."
            : ($status === 'relegated'
                ? "Vous descendez en ligue {$leagueName} pour la nouvelle semaine."
                : "Vous restez en ligue {$leagueName} cette semaine.");
        $this->send($to, 'tournament', 'league.update', $title, $body, '/classements');
    }

    public function adminWarn(User $to, string $reason): void
    {
        $this->send($to, 'social', 'admin.warn', 'Avertissement de la modération', $reason, '/profil');
    }
}
