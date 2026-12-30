<?php

namespace App\Services\AI;

use App\Enums\Game\AiDifficulty;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Un compte "robot" par niveau : l'IA joue par les mêmes actions qu'un humain (historique, événements, temps réel). */
class BotUserProvider
{
    public function for(AiDifficulty $difficulty): User
    {
        $email = "bot-{$difficulty->value}@galsen.local";

        $user = User::query()->where('email', $email)->first();

        if ($user !== null) {
            return $user;
        }

        $user = new User();
        $user->forceFill([
            'name' => 'IA ' . $difficulty->label(),
            'email' => $email,
            'password' => Hash::make(Str::random(40)),
            'is_bot' => true,
            'email_verified_at' => now(),
        ])->save();

        return $user;
    }
}
