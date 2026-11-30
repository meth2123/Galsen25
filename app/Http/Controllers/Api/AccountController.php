<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Auth\DeleteAccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    /** Suppression définitive. Comptes à mot de passe : le mot de passe. Comptes Google : l'adresse e-mail. */
    public function destroy(Request $request, DeleteAccountService $svc): JsonResponse
    {
        $user = $request->user();
        $d = $request->validate(['confirm' => ['required', 'string'], 'password' => ['nullable', 'string'], 'email' => ['nullable', 'string']]);

        if (trim($d['confirm']) !== 'SUPPRIMER') {
            throw ValidationException::withMessages(['confirm' => ['Tapez SUPPRIMER pour confirmer.']]);
        }

        if ($user->is_admin) {
            throw ValidationException::withMessages(['confirm' => ['Un administrateur doit d’abord perdre ses droits (galsen:make-admin --revoke).']]);
        }

        if ($user->clerk_id === null) {
            if (! Hash::check((string) ($d['password'] ?? ''), $user->password)) {
                throw ValidationException::withMessages(['password' => ['Mot de passe incorrect.']]);
            }
        } elseif (Str::lower(trim((string) ($d['email'] ?? ''))) !== Str::lower($user->email)) {
            throw ValidationException::withMessages(['email' => ['Saisissez votre adresse e-mail pour confirmer.']]);
        }

        $svc->delete($user);

        return response()->json(['ok' => true]);
    }
}
