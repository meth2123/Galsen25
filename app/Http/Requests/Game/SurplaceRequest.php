<?php

namespace App\Http\Requests\Game;

class SurplaceRequest extends GameActionRequest
{
    public function rules(): array
    {
        return $this->base() + ['piece_id' => ['required', 'string', 'max:20']];
    }
}
