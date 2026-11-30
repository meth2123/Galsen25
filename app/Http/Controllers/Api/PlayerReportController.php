<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PlayerReport;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PlayerReportController extends Controller
{
    public function store(Request $request, User $user): JsonResponse
    {
        $me = $request->user();

        $data = $request->validate([
            'reason' => ['required', Rule::in(['pseudo', 'behavior', 'cheat', 'other'])],
            'details' => ['nullable', 'string', 'max:300'],
            'game_id' => ['nullable', 'integer'],
        ]);

        if ($user->is($me) || $user->is_bot || $user->is_guest) {
            throw ValidationException::withMessages(['user' => ['Ce joueur ne peut pas être signalé.']]);
        }

        $exists = PlayerReport::query()
            ->where('reporter_id', $me->id)->where('reported_id', $user->id)->where('status', 'open')->exists();

        if ($exists) {
            throw ValidationException::withMessages(['user' => ['Vous avez déjà signalé ce joueur : un modérateur va l’examiner.']]);
        }

        PlayerReport::create([
            'reporter_id' => $me->id,
            'reported_id' => $user->id,
            'game_id' => $data['game_id'] ?? null,
            'reason' => $data['reason'],
            'details' => isset($data['details']) ? trim(strip_tags($data['details'])) : null,
        ]);

        return response()->json(['ok' => true], 201);
    }
}
