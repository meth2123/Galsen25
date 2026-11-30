<?php

namespace App\Services\Notify;

use App\Models\PushSubscription;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Notifications natives (Android et iOS) via Firebase Cloud Messaging, API HTTP v1.
 * On échange le compte de service contre un jeton OAuth d'une heure (mis en cache 50 min), puis on envoie par appareil.
 * Un appareil que Firebase déclare inconnu (UNREGISTERED) est retiré.
 */
class FcmSender
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    public function configured(): bool
    {
        return is_file((string) config('galsen.fcm.credentials'));
    }

    public function sendToUser(int $userId, array $payload): void
    {
        if (! $this->configured()) {
            return;
        }

        $devices = PushSubscription::query()->where('user_id', $userId)->where('channel', 'fcm')->get();

        if ($devices->isEmpty()) {
            return;
        }

        try {
            $access = $this->accessToken();
            $project = $this->projectId();
        } catch (Throwable $e) {
            report($e);

            return;
        }

        foreach ($devices as $d) {
            try {
                $res = Http::withToken($access)->timeout(8)->post("https://fcm.googleapis.com/v1/projects/{$project}/messages:send", [
                    'message' => [
                        'token' => $d->endpoint,
                        'notification' => ['title' => (string) ($payload['title'] ?? 'GALSEN 25'), 'body' => (string) ($payload['body'] ?? '')],
                        'data' => ['url' => (string) ($payload['url'] ?? '/')], // la page à ouvrir au toucher
                        'android' => ['priority' => 'HIGH'],
                        'apns' => ['payload' => ['aps' => ['sound' => 'default']]],
                    ],
                ]);

                if ($res->successful()) {
                    $d->forceFill(['last_used_at' => now()])->save();
                } elseif ($res->json('error.details.0.errorCode') === 'UNREGISTERED' || $res->status() === 404) {
                    $d->delete(); // application désinstallée ou jeton périmé
                } else {
                    Log::warning('FCM : échec ' . $res->status() . ' ' . $res->body());
                }
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    private function credentials(): array
    {
        return (array) json_decode((string) file_get_contents((string) config('galsen.fcm.credentials')), true);
    }

    private function projectId(): string
    {
        return (string) (config('galsen.fcm.project_id') ?: ($this->credentials()['project_id'] ?? ''));
    }

    private function accessToken(): string
    {
        return Cache::remember('fcm.access_token', 3000, function () {
            $key = $this->credentials();
            $uri = $key['token_uri'] ?? 'https://oauth2.googleapis.com/token';
            $now = time();

            $jwt = JWT::encode([
                'iss' => $key['client_email'], 'scope' => self::SCOPE, 'aud' => $uri, 'iat' => $now, 'exp' => $now + 3600,
            ], $key['private_key'], 'RS256');

            return (string) Http::asForm()->timeout(8)->post($uri, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt,
            ])->throw()->json('access_token');
        });
    }
}
