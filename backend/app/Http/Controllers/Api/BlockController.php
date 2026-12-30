<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Block;
use App\Models\User;
use App\Services\Game\BlockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BlockController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $ids = Block::query()->where('blocker_id', $request->user()->id)->pluck('blocked_id');

        return response()->json(['blocked' => User::query()->whereIn('id', $ids)->orderBy('name')->get(['id', 'name'])]);
    }

    public function store(Request $request, BlockService $blocks): JsonResponse
    {
        $data = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id']]);
        $target = User::findOrFail($data['user_id']);

        if ($target->is($request->user()) || $target->is_bot) {
            throw ValidationException::withMessages(['user_id' => ['Ce joueur ne peut pas être bloqué.']]);
        }

        $blocks->block($request->user(), $target);

        return response()->json(['ok' => true], 201);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        Block::query()->where('blocker_id', $request->user()->id)->where('blocked_id', $user->id)->delete();

        return response()->json(['ok' => true]);
    }
}
