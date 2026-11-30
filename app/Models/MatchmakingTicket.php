<?php

namespace App\Models;

use App\Enums\Game\GameMode;
use App\Enums\Game\TimeControl;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MatchmakingTicket extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'game_mode' => GameMode::class,
            'time_control' => TimeControl::class,
            'rating' => 'float',
            'last_seen_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
