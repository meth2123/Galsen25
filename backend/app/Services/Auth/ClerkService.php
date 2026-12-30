<?php

namespace App\Services\Auth;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use UnexpectedValueException;

/** Connexion Google via Clerk : le jeton de session est vérifié ici, jamais fait confiance au navigateur. */
class ClerkService
{
    public function enabled(): bool
    {
        return filled(config('galsen.clerk.publishable_key')) && filled(config('galsen.clerk.secret_key'));
    }

    /** Le domaine Clerk est encodé dans la clé publique (pk_test_<base64>). */
    public function frontendApi(): string
    {
        $parts = explode('_', (string) config('galsen.clerk.publishable_key'), 3);

        return rtrim((string) base64_decode($parts[2] ?? ''), '$');
    }

    public function verify(string $token): array
    {
        $domain = $this->frontendApi();

        if ($domain === '') {
            throw new RuntimeException('Clerk non configuré.');
        }

        JWT::$leeway = 30;

        try {
            $claims = (array) JWT::decode($token, $this->keys());
        } catch (UnexpectedValueException) {
            $claims = (array) JWT::decode($token, $this->keys(true)); // clé renouvelée : on retente une fois
        }

        if (($claims['iss'] ?? '') !== "https://{$domain}") {
            throw new RuntimeException('Émetteur du jeton invalide.');
        }

        if (empty($claims['sub'])) {
            throw new RuntimeException('Jeton sans identifiant.');
        }

        // Le jeton doit avoir été émis pour NOTRE site (claim azp).
        if (! empty($claims['azp'])) {
            $allowed = (array) config('galsen.clerk.authorized_parties');
            $allowed = $allowed !== [] ? $allowed : [request()->headers->get('Origin') ?: request()->getSchemeAndHttpHost()];

            if (! in_array($claims['azp'], $allowed, true)) {
                throw new RuntimeException('Origine du jeton non autorisée.');
            }
        }

        return $claims;
    }

    /** @return array{email: string, verified: bool, name: string} */
    public function fetchUser(string $clerkId): array
    {
        $r = Http::withToken((string) config('galsen.clerk.secret_key'))
            ->timeout(8)
            ->get('https://api.clerk.com/v1/users/' . urlencode($clerkId))
            ->throw()
            ->json();

        $email = '';
        $verified = false;

        foreach ($r['email_addresses'] ?? [] as $e) {
            if (($e['id'] ?? null) === ($r['primary_email_address_id'] ?? null)) {
                $email = Str::lower((string) ($e['email_address'] ?? ''));
                $verified = ($e['verification']['status'] ?? '') === 'verified';
            }
        }

        $name = trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? ''));
        $name = $name !== '' ? $name : ((string) ($r['username'] ?? '') ?: Str::before($email, '@'));

        return ['email' => $email, 'verified' => $verified, 'name' => Str::limit($name, 60, '')];
    }

    private function keys(bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget('clerk.jwks');
        }

        $domain = $this->frontendApi();
        $jwks = Cache::remember('clerk.jwks', 3600, fn () => Http::timeout(8)->get("https://{$domain}/.well-known/jwks.json")->throw()->json());

        return JWK::parseKeySet($jwks, 'RS256');
    }
}
