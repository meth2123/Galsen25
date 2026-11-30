<?php

namespace App\Services\Notify;

use App\Models\PushSubscription;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

class WebPushSender
{
    public function configured(): bool
    {
        return filled(config('galsen.push.public')) && filled(config('galsen.push.private'));
    }

    public function sendToUser(int $userId, array $payload): void
    {
        if (! $this->configured()) {
            return;
        }

        $subs = PushSubscription::query()->where('user_id', $userId)->where('channel', 'web')->get();

        if ($subs->isEmpty()) {
            return;
        }

        try {
            $webPush = new WebPush([
                'VAPID' => [
                    'subject' => config('galsen.push.subject'),
                    'publicKey' => config('galsen.push.public'),
                    'privateKey' => config('galsen.push.private'),
                ],
            ], ['TTL' => 3600, 'urgency' => 'high'], 8);

            $byEndpoint = [];

            foreach ($subs as $s) {
                $byEndpoint[$s->endpoint] = $s;
                $webPush->queueNotification(Subscription::create([
                    'endpoint' => $s->endpoint,
                    'publicKey' => $s->p256dh,
                    'authToken' => $s->auth,
                    'contentEncoding' => 'aes128gcm',
                ]), json_encode($payload, JSON_UNESCAPED_UNICODE));
            }

            foreach ($webPush->flush() as $report) {
                $sub = $byEndpoint[$report->getEndpoint()] ?? null;

                if ($sub === null) {
                    continue;
                }

                if ($report->isSuccess()) {
                    $sub->forceFill(['last_used_at' => now()])->save();
                } elseif ($report->isSubscriptionExpired()) {
                    $sub->delete(); // appareil désinscrit : on le retire
                }
            }
        } catch (Throwable $e) {
            report($e); // une panne de notification ne doit jamais gêner le jeu
        }
    }
}
