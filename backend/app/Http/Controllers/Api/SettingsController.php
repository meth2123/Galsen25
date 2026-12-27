<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(['chat_enabled' => ['required', 'boolean']]);

        $request->user()->forceFill(['chat_enabled' => (bool) $data['chat_enabled']])->save();

        return response()->json(['chat_enabled' => (bool) $data['chat_enabled']]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $data = $request->validate([
            'avatar' => ['required', 'string', 'max:40', 'regex:/^[a-zA-Z0-9.:_-]+$/'],
            'country_code' => ['required', 'string', 'size:2', 'alpha'],
        ]);

        $user = $request->user();
        $user->forceFill([
            'avatar' => $data['avatar'],
            'country_code' => strtolower($data['country_code']),
        ])->save();

        return response()->json([
            'avatar' => $user->avatar,
            'country_code' => $user->country_code,
        ]);
    }
}