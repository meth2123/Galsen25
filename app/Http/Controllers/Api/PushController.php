<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PushSubscription;
use App\Services\Notify\PushNotifier;
use App\Services\Notify\WebPushSender;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PushController extends Controller
{
    public function subscribe(Request $request): JsonResponse
    {
        $d = $request->validate([
            'endpoint' => ['required', 'url', 'starts_with:https://', 'max:1000'],
            'keys.p256dh' => ['required', 'string', 'max:200'],
            'keys.auth' => ['required', 'string', 'max:100'],
        ]);

        PushSubscription::updateOrCreate(
            ['endpoint_hash' => hash('sha256', $d['endpoint'])],
            [
                'user_id' => $request->user()->id, // un appareil qui change de compte est réattribué
                'channel' => 'web',
                'endpoint' => $d['endpoint'],
                'p256dh' => $d['keys']['p256dh'],
                'auth' => $d['keys']['auth'],
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 200),
            ],
        );

        return response()->json(['ok' => true], 201);
    }

    public function unsubscribe(Request $request): JsonResponse
    {
        $d = $request->validate(['endpoint' => ['required', 'string', 'max:1000']]);

        PushSubscription::query()
            ->where('user_id', $request->user()->id)
            ->where('endpoint_hash', hash('sha256', $d['endpoint']))
            ->delete();

        return response()->json(['ok' => true]);
    }

    public function prefs(Request $request, WebPushSender $sender): JsonResponse
    {
        $user = $request->user();
        $prefs = $user->notify_prefs ?? [];

        return response()->json([
            'push_configured' => $sender->configured() || app(\App\Services\Notify\FcmSender::class)->configured(),
            'devices' => PushSubscription::query()->where('user_id', $user->id)->count(),
            'categories' => collect(PushNotifier::CATEGORIES)->map(fn ($label, $key) => [
                'key' => $key, 'label' => $label, 'enabled' => ($prefs[$key] ?? true) !== false,
            ])->values(),
        ]);
    }

    public function updatePrefs(Request $request): JsonResponse
    {
        $d = $request->validate(['prefs.tournament' => ['boolean'], 'prefs.social' => ['boolean']]);

        $request->user()->forceFill(['notify_prefs' => array_merge($request->user()->notify_prefs ?? [], $d['prefs'] ?? [])])->save();

        return response()->json(['ok' => true]);
    }

    /** Application Android/iOS : enregistre le jeton Firebase de l'appareil. */
    public function registerDevice(Request $request): JsonResponse
    {
        $d = $request->validate([
            'token' => ['required', 'string', 'max:600'],
            'platform' => ['required', \Illuminate\Validation\Rule::in(['android', 'ios'])],
        ]);

        PushSubscription::updateOrCreate(
            ['endpoint_hash' => hash('sha256', $d['token'])],
            ['user_id' => $request->user()->id, 'channel' => 'fcm', 'endpoint' => $d['token'], 'p256dh' => null, 'auth' => null, 'user_agent' => $d['platform']],
        );

        return response()->json(['ok' => true], 201);
    }

    public function unregisterDevice(Request $request): JsonResponse
    {
        $d = $request->validate(['token' => ['required', 'string', 'max:600']]);

        PushSubscription::query()
            ->where('user_id', $request->user()->id)
            ->where('endpoint_hash', hash('sha256', $d['token']))
            ->delete();

        return response()->json(['ok' => true]);
    }
}
