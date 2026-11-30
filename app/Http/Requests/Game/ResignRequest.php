<?php

namespace App\Http\Requests\Game;

class ResignRequest extends GameActionRequest
{
    public function rules(): array
    {
        return ['action_id' => ['required', 'uuid']];
    }
}
