<?php

namespace App\Http\Requests\Game;

use App\Enums\Game\GameMode;
use App\Enums\Game\TimeControl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreGameRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'opponent_id' => ['required', 'integer', 'exists:users,id', Rule::notIn([$this->user()->id])],
            'game_mode' => ['required', Rule::enum(GameMode::class)],
            'time_control' => ['required', Rule::enum(TimeControl::class)],
            'color' => ['nullable', Rule::in(['black', 'white', 'random'])],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($this->input('game_mode') === 'ranked' && $this->input('time_control') === 'unlimited') {
                $validator->errors()->add('time_control', 'Une partie classée doit être chronométrée.');
            }
        }];
    }
}
