<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GameActionRequest extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'response' => 'array',
            'status_code' => 'integer',
        ];
    }
}
