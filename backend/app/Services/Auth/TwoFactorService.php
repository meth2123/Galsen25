<?php

namespace App\Services\Auth;

use App\Models\TwoFactorChallenge;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Code à 6 chiffres par e-mail : valable 10 minutes, 5 essais, 3 envois, usage unique.
 * Réservé aux comptes à mot de passe (la connexion Google est protégée par Google).
 */
class TwoFactorService
{
    public function __construct(private BrevoMailer $mailer) {}

    public function begin(User $user, string $purpose): array
    {
        if ($user->clerk_id !== null) {
            $this->fail('Ce compte se connecte avec Google : la double authentification n’est pas nécessaire.');
        }

        TwoFactorChallenge::query()->where('user_id', $user->id)->where('purpose', $purpose)->whereNull('used_at')->delete();

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $c = new TwoFactorChallenge();
        $c->forceFill([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'purpose' => $purpose,
            'expires_at' => now()->addMinutes((int) config('galsen.two_factor.ttl_minutes', 10)),
            'last_sent_at' => now(),
            'ip' => request()?->ip(),
        ]);
        $c->code_hash = $this->hash($code, $c->id);
        $c->save();

        try {
            $this->mailer->sendCode($user, $code);
        } catch (Throwable $e) {
            $c->delete();
            throw $e;
        }

        return $this->describe($user, $c);
    }

    public function resend(string $id): array
    {
        $c = TwoFactorChallenge::query()->find($id);

        if ($c === null || $c->used_at !== null || $c->expires_at->isPast()) {
            $this->fail('Ce code a expiré : recommencez la connexion.');
        }

        if ($c->sends >= (int) config('galsen.two_factor.max_sends', 3)) {
            $this->fail('Trop d’envois : recommencez la connexion.');
        }

        if ($c->last_sent_at->gt(now()->subSeconds((int) config('galsen.two_factor.resend_after_seconds', 60)))) {
            $this->fail('Patientez un instant avant de demander un nouveau code.');
        }

        $user = User::query()->findOrFail($c->user_id);
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $this->mailer->sendCode($user, $code);

        $c->forceFill([
            'code_hash' => $this->hash($code, $c->id),
            'attempts' => 0,
            'sends' => $c->sends + 1,
            'last_sent_at' => now(),
            'expires_at' => now()->addMinutes((int) config('galsen.two_factor.ttl_minutes', 10)),
        ])->save();

        return $this->describe($user, $c);
    }

    /** Vérifie un code et renvoie le compte. Les essais ratés sont comptés même en cas d'échec. */
    public function verify(string $id, string $code, string $purpose): User
    {
        [$user, $error] = DB::transaction(function () use ($id, $code, $purpose) {
            $c = TwoFactorChallenge::query()->lockForUpdate()->find($id);

            if ($c === null || $c->purpose !== $purpose || $c->used_at !== null) {
                return [null, 'Code invalide ou expiré.'];
            }

            if ($c->expires_at->isPast()) {
                return [null, 'Ce code a expiré : demandez-en un nouveau.'];
            }

            if ($c->attempts >= (int) config('galsen.two_factor.max_attempts', 5)) {
                return [null, 'Trop d’essais : demandez un nouveau code.'];
            }

            $c->attempts++;

            if (! hash_equals($c->code_hash, $this->hash(trim($code), $c->id))) {
                $c->save();

                return [null, 'Code incorrect.'];
            }

            $c->used_at = now();
            $c->save();

            return [User::query()->find($c->user_id), null];
        });

        if ($user === null) {
            $this->fail($error ?? 'Code invalide.');
        }

        return $user;
    }

    private function hash(string $code, string $id): string
    {
        return hash_hmac('sha256', $code, config('app.key') . $id);
    }

    private function describe(User $user, TwoFactorChallenge $c): array
    {
        $local = Str::before($user->email, '@');

        return [
            'two_factor' => true,
            'challenge' => $c->id,
            'email_hint' => mb_substr($local, 0, 1) . str_repeat('*', max(2, mb_strlen($local) - 1)) . '@' . Str::after($user->email, '@'),
            'expires_in' => (int) config('galsen.two_factor.ttl_minutes', 10) * 60,
        ];
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['code' => [$message]]);
    }
}
