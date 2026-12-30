<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\ClerkService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ClerkAuthController extends Controller
{
    /** Échange un jeton de session Clerk (connexion Google) contre un jeton GALSEN 25. */
    public function exchange(Request $request, ClerkService $clerk): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:4000']]);

        if (! $clerk->enabled()) {
            return response()->json(['error' => 'La connexion Google n’est pas configurée.'], 503);
        }

        try {
            $claims = $clerk->verify($data['token']);
            $profile = $clerk->fetchUser((string) $claims['sub']);
        } catch (Throwable $e) {
            Log::warning('Clerk : ' . $e->getMessage());

            return response()->json(['error' => 'Connexion Google refusée.'], 401);
        }

        if ($profile['email'] === '' || ! $profile['verified']) {
            return response()->json(['error' => 'Votre adresse e-mail Google n’est pas vérifiée.'], 422);
        }

        $sub = (string) $claims['sub'];

        $user = DB::transaction(function () use ($sub, $profile) {
            $u = User::query()->where('clerk_id', $sub)->lockForUpdate()->first();

            if ($u !== null) {
                return $u;
            }

            $u = User::query()->where('email', $profile['email'])->lockForUpdate()->first();

            if ($u === null) {
                $u = new User();
                $u->forceFill([
                    'name' => $profile['name'] !== '' ? $profile['name'] : 'Joueur',
                    'email' => $profile['email'],
                    'password' => Hash::make(Str::random(40)),
                    'clerk_id' => $sub,
                    'email_verified_at' => now(),
                ])->save();

                return $u;
            }

            if ($u->is_bot || $u->is_guest) {
                throw ValidationException::withMessages(['email' => ['Ce compte ne peut pas être lié à Google.']]);
            }

            // Protection contre le "pré-piratage" : un compte créé avec cette adresse SANS l'avoir vérifiée
            // peut appartenir à quelqu'un d'autre. On invalide alors son mot de passe et ses sessions.
            if ($u->email_verified_at === null) {
                $u->forceFill(['password' => Hash::make(Str::random(40))]);
                $u->tokens()->delete();
            }

            $u->forceFill(['clerk_id' => $sub, 'email_verified_at' => $u->email_verified_at ?? now()])->save();

            return $u;
        });

        if ($user->isSuspended()) {
            return response()->json(['error' => 'Compte suspendu' . ($user->suspension_reason ? ' : ' . $user->suspension_reason : '') . '.'], 403);
        }

        return response()->json([
            'user' => [
                'id' => $user->id, 'name' => $user->name, 'email' => $user->email,
                'is_guest' => false, 'is_admin' => (bool) $user->is_admin,
                'two_factor' => (bool) $user->two_factor_enabled, 'via_google' => true,
            ],
            'token' => $user->createToken('galsen')->plainTextToken,
        ]);
    }
}
