<?php

namespace App\Http\Requests\Game;

use Illuminate\Foundation\Http\FormRequest;

abstract class GameActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function base(): array
    {
        return [
            'action_id' => ['required', 'uuid'],
            'version' => ['required', 'integer', 'min:1'],
        ];
    }
}
