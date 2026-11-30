<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Auth\AccountTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

class EmailAuthController extends Controller
{
    public function __construct(private AccountTokenService $tokens) {}

    /** Réponse identique que le compte existe ou non (aucune fuite d'adresses). */
    public function forgot(Request $request): JsonResponse
    {
        $d = $request->validate(['email' => ['required', 'email', 'max:255']]);

        try {
            $this->tokens->sendReset($d['email']);
        } catch (Throwable $e) {
            report($e);
        }

        return response()->json(['ok' => true, 'message' => 'Si un compte existe avec cette adresse, un e-mail vient d’être envoyé. Pensez à regarder vos courriers indésirables.']);
    }

    public function reset(Request $request): JsonResponse
    {
        $d = $request->validate([
            'token' => ['required', 'string', 'size:64'],
            'password' => ['required', 'string', 'min:8', 'max:100', 'confirmed'],
        ]);

        $this->tokens->resetPassword($d['token'], $d['password']);

        return response()->json(['ok' => true]);
    }

    public function verify(Request $request): JsonResponse
    {
        $d = $request->validate(['token' => ['required', 'string', 'size:64']]);

        if ($this->tokens->verifyEmail($d['token']) === null) {
            throw ValidationException::withMessages(['token' => ['Lien invalide ou expiré. Demandez-en un nouveau depuis le bandeau en haut du site.']]);
        }

        return response()->json(['verified' => true]);
    }

    public function send(Request $request): JsonResponse
    {
        $status = $this->tokens->sendVerification($request->user());

        $messages = [
            'sent' => 'Lien envoyé : vérifiez votre boîte de réception (et les courriers indésirables).',
            'verified' => 'Votre adresse est déjà vérifiée.',
            'cooldown' => 'Un lien vient d’être envoyé : patientez une minute avant d’en redemander un.',
            'limit' => 'Trop de liens demandés aujourd’hui. Réessayez demain.',
        ];

        return response()->json(['status' => $status, 'message' => $messages[$status]], $status === 'sent' || $status === 'verified' ? 200 : 429);
    }
}
