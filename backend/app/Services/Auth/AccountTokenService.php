<?php

namespace App\Services\Auth;

use App\Models\AuthToken;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Liens à usage unique envoyés par e-mail : vérification de l'adresse (48 h) et mot de passe oublié (1 h).
 * Le lien n'est jamais stocké, seulement son empreinte. Les envois sont limités pour éviter le harcèlement.
 */
class AccountTokenService
{
    public function __construct(private BrevoMailer $mailer) {}

    // ------------------------------------------------------------------ vérification de l'adresse

    /** @return string sent | verified | cooldown | limit */
    public function sendVerification(User $user, bool $cooldown = true): string
    {
        if ($user->email_verified_at !== null) {
            return 'verified';
        }

        if ($cooldown && $this->recent($user, 'verify', 60)) {
            return 'cooldown';
        }

        if ($this->count($user, 'verify', 86400) >= 5) {
            return 'limit';
        }

        [$plain, $row] = $this->issue($user, 'verify', now()->addHours(48));

        try {
            $this->mailer->sendVerificationLink($user, $this->url('/verifier-email', $plain));
        } catch (Throwable $e) {
            $row->forceFill(['used_at' => now()])->save();
            throw $e;
        }

        return 'sent';
    }

    /** Première connexion : si l'adresse n'est pas vérifiée et qu'aucun lien n'a été envoyé aujourd'hui, on en envoie un. */
    public function sendIfNeeded(User $user): void
    {
        if ($user->email_verified_at !== null || $user->clerk_id !== null || $this->recent($user, 'verify', 86400)) {
            return;
        }

        $this->sendVerification($user, false);
    }

    public function verifyEmail(string $plain): ?User
    {
        return DB::transaction(function () use ($plain) {
            $t = AuthToken::query()->where('type', 'verify')->where('token_hash', hash('sha256', $plain))->lockForUpdate()->first();

            if ($t === null) {
                return null;
            }

            $user = User::query()->find($t->user_id);

            if ($user === null) {
                return null;
            }

            if ($user->email_verified_at !== null) {
                return $user; // lien rouvert après coup : l'adresse est déjà vérifiée
            }

            if ($t->used_at !== null || $t->expires_at->isPast()) {
                return null;
            }

            $t->forceFill(['used_at' => now()])->save();
            $user->forceFill(['email_verified_at' => now()])->save();

            return $user;
        });
    }

    // ------------------------------------------------------------------ mot de passe oublié

    /** Ne révèle jamais si l'adresse existe : l'appelant répond toujours la même chose. */
    public function sendReset(string $email): void
    {
        $user = User::query()->whereRaw('lower(email) = ?', [Str::lower(trim($email))])->first();

        if ($user === null || $user->is_bot || $user->is_guest) {
            return;
        }

        if ($user->clerk_id !== null) { // compte Google : pas de mot de passe à réinitialiser
            if (Cache::add('google-notice:' . $user->id, 1, 3600)) {
                $this->mailer->sendGoogleNotice($user);
            }

            return;
        }

        if ($this->recent($user, 'reset', 60) || $this->count($user, 'reset', 3600) >= 3) {
            return;
        }

        [$plain, $row] = $this->issue($user, 'reset', now()->addMinutes(60));

        try {
            $this->mailer->sendResetLink($user, $this->url('/reinitialiser', $plain));
        } catch (Throwable $e) {
            $row->forceFill(['used_at' => now()])->save();
            throw $e;
        }
    }

    public function resetPassword(string $plain, string $password): User
    {
        $user = DB::transaction(function () use ($plain, $password) {
            $t = AuthToken::query()->where('type', 'reset')->where('token_hash', hash('sha256', $plain))->lockForUpdate()->first();

            if ($t === null || $t->used_at !== null || $t->expires_at->isPast()) {
                return null;
            }

            $user = User::query()->find($t->user_id);

            if ($user === null || $user->is_bot || $user->is_guest) {
                return null;
            }

            $t->forceFill(['used_at' => now()])->save();

            // Avoir reçu le lien prouve qu'on contrôle la boîte mail : l'adresse devient vérifiée.
            $user->forceFill([
                'password' => Hash::make($password),
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();

            $user->tokens()->delete(); // plus aucune session ouverte avec l'ancien mot de passe

            AuthToken::query()->where('user_id', $user->id)->where('type', 'reset')->whereNull('used_at')->update(['used_at' => now()]);

            return $user;
        });

        if ($user === null) {
            throw ValidationException::withMessages(['token' => ['Lien invalide ou expiré. Redemandez un lien.']]);
        }

        return $user;
    }

    // ------------------------------------------------------------------ utilitaires

    /** @return array{0: string, 1: AuthToken} */
    private function issue(User $user, string $type, $expires): array
    {
        AuthToken::query()->where('user_id', $user->id)->where('type', $type)->whereNull('used_at')->update(['used_at' => now()]);

        $plain = bin2hex(random_bytes(32));
        $row = AuthToken::create([
            'user_id' => $user->id, 'type' => $type, 'token_hash' => hash('sha256', $plain),
            'expires_at' => $expires, 'ip' => request()?->ip(),
        ]);

        return [$plain, $row];
    }

    private function recent(User $user, string $type, int $seconds): bool
    {
        return AuthToken::query()->where('user_id', $user->id)->where('type', $type)->where('created_at', '>', now()->subSeconds($seconds))->exists();
    }

    private function count(User $user, string $type, int $seconds): int
    {
        return AuthToken::query()->where('user_id', $user->id)->where('type', $type)->where('created_at', '>', now()->subSeconds($seconds))->count();
    }

    private function url(string $path, string $token): string
    {
        return rtrim((string) config('app.url'), '/') . $path . '?token=' . $token;
    }
}
