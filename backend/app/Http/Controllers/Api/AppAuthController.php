<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Retour dans l'application après une connexion faite dans le navigateur du téléphone (Google).
 * Le jeton de connexion ne voyage jamais dans une adresse : seulement un code à usage unique de 2 minutes.
 */
class AppAuthController extends Controller
{
    public function createCode(Request $request): JsonResponse
    {
        $user = $request->user();
        $code = bin2hex(random_bytes(24));

        Cache::put('app-login:' . hash('sha256', $code), $user->id, 120);
        $user->currentAccessToken()?->delete(); // le navigateur du téléphone ne garde aucune session

        return response()->json(['code' => $code, 'scheme' => config('galsen.app_scheme')]);
    }

    public function exchange(Request $request): JsonResponse
    {
        $d = $request->validate(['code' => ['required', 'string', 'size:48']]);

        $id = Cache::pull('app-login:' . hash('sha256', $d['code'])); // usage unique
        $user = $id ? User::query()->find($id) : null;

        if ($user === null || $user->is_bot || $user->is_guest || $user->deleted_at !== null || $user->isSuspended()) {
            throw ValidationException::withMessages(['code' => ['Code invalide ou expiré. Recommencez la connexion.']]);
        }

        return response()->json([
            'user' => [
                'id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'is_guest' => false,
                'is_admin' => (bool) $user->is_admin, 'two_factor' => (bool) $user->two_factor_enabled,
                'via_google' => $user->clerk_id !== null, 'email_verified' => $user->email_verified_at !== null,
            ],
            'token' => $user->createToken('galsen-app')->plainTextToken,
        ]);
    }
}
