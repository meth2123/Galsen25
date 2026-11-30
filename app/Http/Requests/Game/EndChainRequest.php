<?php

namespace App\Http\Requests\Game;

class EndChainRequest extends GameActionRequest
{
    public function rules(): array
    {
        return $this->base();
    }
}
