<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Auth\TwoFactorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class TwoFactorController extends Controller
{
    public function __construct(private TwoFactorService $twoFactor) {}

    /** Deuxième étape de la connexion : le code reçu par e-mail donne le jeton. */
    public function verify(Request $request): JsonResponse
    {
        $d = $request->validate(['challenge' => ['required', 'uuid'], 'code' => ['required', 'string', 'max:10']]);

        $user = $this->twoFactor->verify($d['challenge'], $d['code'], 'login');

        if ($user->isSuspended()) {
            throw ValidationException::withMessages(['code' => ['Compte suspendu.']]);
        }

        return response()->json([
            'user' => [
                'id' => $user->id, 'name' => $user->name, 'email' => $user->email,
                'is_guest' => false, 'is_admin' => (bool) $user->is_admin,
                'two_factor' => true, 'via_google' => false,
            ],
            'token' => $user->createToken('galsen')->plainTextToken,
        ]);
    }

    public function resend(Request $request): JsonResponse
    {
        $d = $request->validate(['challenge' => ['required', 'uuid']]);

        return response()->json($this->twoFactor->resend($d['challenge']));
    }

    /** Activation : un code est envoyé pour prouver que l'adresse e-mail est bien la vôtre. */
    public function start(Request $request): JsonResponse
    {
        return response()->json($this->twoFactor->begin($request->user(), 'enable'));
    }

    public function confirm(Request $request): JsonResponse
    {
        $d = $request->validate(['challenge' => ['required', 'uuid'], 'code' => ['required', 'string', 'max:10']]);

        $user = $this->twoFactor->verify($d['challenge'], $d['code'], 'enable');

        if (! $user->is($request->user())) {
            throw ValidationException::withMessages(['code' => ['Code invalide.']]);
        }

        $user->forceFill(['two_factor_enabled' => true, 'email_verified_at' => $user->email_verified_at ?? now()])->save();

        return response()->json(['two_factor' => true]);
    }

    public function disable(Request $request): JsonResponse
    {
        $d = $request->validate(['password' => ['required', 'string']]);

        if (! Hash::check($d['password'], $request->user()->password)) {
            throw ValidationException::withMessages(['password' => ['Mot de passe incorrect.']]);
        }

        $request->user()->forceFill(['two_factor_enabled' => false])->save();

        return response()->json(['two_factor' => false]);
    }
}
