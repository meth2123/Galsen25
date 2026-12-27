<?php

namespace App\Models;

use App\Enums\Game\GameMode;
use App\Enums\Game\TimeControl;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GameInvite extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'game_mode' => GameMode::class,
            'time_control' => TimeControl::class,
            'expires_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    public function invited(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_user_id');
    }
}
