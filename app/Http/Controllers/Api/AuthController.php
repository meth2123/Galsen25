<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Authentification minimale par jeton. Vérification e-mail et reset de mot de passe : plus tard. */
class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'country_code' => ['nullable', 'string', 'size:2', 'alpha'],
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'avatar' => User::randomAvatar(),
            'country_code' => $this->detectCountry($request),
        ]);

        try {
            app(\App\Services\Auth\AccountTokenService::class)->sendVerification($user, false);
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json($this->payload($user), 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $data['email'])->first();

        if (! $user || $user->is_bot || $user->is_guest || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => ['Identifiants invalides.']]);
        }

        if ($user->isSuspended()) {
            throw ValidationException::withMessages(['email' => [$this->suspendedMessage($user)]]);
        }

        try {
            app(\App\Services\Auth\AccountTokenService::class)->sendIfNeeded($user);
        } catch (\Throwable $e) {
            report($e);
        }

        if ($user->two_factor_enabled) {
            return response()->json(app(\App\Services\Auth\TwoFactorService::class)->begin($user, 'login'));
        }

        return response()->json($this->payload($user));
    }

    /** Compte invité : jouer contre l'IA sans inscription. */
    public function guest(Request $request): JsonResponse
    {
        $user = new User();
        $user->forceFill([
            'name' => 'Invité ' . random_int(1000, 9999),
            'email' => 'guest-' . Str::uuid() . '@galsen.local',
            'password' => Hash::make(Str::random(40)),
            'is_guest' => true,
            'avatar' => User::randomAvatar(),
            'country_code' => $this->detectCountry($request),
            'email_verified_at' => now(),
        ])->save();

        return response()->json($this->payload($user), 201);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json($this->userArray($request->user()));
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['ok' => true]);
    }

    private function suspendedMessage(User $user): string
    {
        $text = 'Compte suspendu';

        if ($user->suspended_until) {
            $text .= ' jusqu’au ' . $user->suspended_until->timezone(config('app.timezone'))->format('d/m/Y H:i');
        }

        if ($user->suspension_reason) {
            $text .= ' : ' . $user->suspension_reason;
        }

        return $text . '.';
    }

    private function userArray(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'avatar' => $user->avatar ?: 'avatar-1.svg',
            'country_code' => strtolower($user->country_code ?: 'sn'),
            'league_tier' => (int) ($user->league_tier ?: 1),
            'league_points' => (int) ($user->league_points ?: 0),
            'league' => \App\Services\Game\LeagueService::tierMeta((int) ($user->league_tier ?: 1)),
            'email' => $user->email,
            'is_guest' => (bool) $user->is_guest,
            'is_admin' => (bool) $user->is_admin, 'is_moderator' => (bool) $user->is_moderator,
            'two_factor' => (bool) $user->two_factor_enabled,
            'via_google' => $user->clerk_id !== null,
            'email_verified' => $user->email_verified_at !== null,
        ];
    }

    private function payload(User $user): array
    {
        return [
            'user' => $this->userArray($user),
            'token' => $user->createToken('galsen')->plainTextToken,
        ];
    }

    private function detectCountry(Request $request): string
    {
        foreach (['CF-IPCountry', 'X-Vercel-IP-Country', 'X-Country-Code'] as $header) {
            $val = strtoupper(trim((string) $request->header($header, '')));
            if (strlen($val) === 2 && ctype_alpha($val) && ! in_array($val, ['XX', 'T1'], true)) {
                return strtolower($val);
            }
        }

        $input = strtolower(trim((string) $request->input('country_code', '')));
        if (strlen($input) === 2 && ctype_alpha($input)) {
            return $input;
        }

        $lang = (string) $request->header('Accept-Language', '');
        if (preg_match('/[a-z]{2}[-_]([A-Z]{2})/', $lang, $m)) {
            return strtolower($m[1]);
        }

        return 'sn';
    }
}
