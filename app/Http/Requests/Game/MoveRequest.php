<?php

namespace App\Http\Requests\Game;

class MoveRequest extends GameActionRequest
{
    public function rules(): array
    {
        return $this->base() + [
            'from.row' => ['required', 'integer', 'between:0,4'],
            'from.col' => ['required', 'integer', 'between:0,4'],
            'to.row' => ['required', 'integer', 'between:0,4'],
            'to.col' => ['required', 'integer', 'between:0,4'],
            'piece_id' => ['nullable', 'string', 'max:20'],
        ];
    }
}
