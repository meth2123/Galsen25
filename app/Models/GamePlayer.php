<?php

namespace App\Models;

use App\Enums\Game\PieceColor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GamePlayer extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'color' => PieceColor::class,
            'remaining_time_ms' => 'integer',
            'last_seen_at' => 'datetime',
        ];
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
