<?php

namespace App\Jobs;

use App\Services\Notify\FcmSender;
use App\Services\Notify\WebPushSender;
use Illuminate\Foundation\Bus\Dispatchable;

/** Envoyé APRÈS la réponse HTTP : navigateurs (Web Push) et applications (Firebase). */
class SendPushJob
{
    use Dispatchable;

    public function __construct(public int $userId, public array $payload) {}

    public function handle(): void
    {
        app(WebPushSender::class)->sendToUser($this->userId, $this->payload);
        app(FcmSender::class)->sendToUser($this->userId, $this->payload);
    }
}
