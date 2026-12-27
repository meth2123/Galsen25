<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Puzzle extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['board' => 'array', 'goal' => 'integer'];
    }
}
