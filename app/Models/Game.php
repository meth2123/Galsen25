<?php

namespace App\Models;

use App\Enums\Game\GameMode;
use App\Enums\Game\GameResultReason;
use App\Enums\Game\GameStatus;
use App\Enums\Game\PieceColor;
use App\Enums\Game\TimeControl;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Game extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'game_mode' => GameMode::class,
            'time_control' => TimeControl::class,
            'status' => GameStatus::class,
            'current_player_color' => PieceColor::class,
            'clock_active_color' => PieceColor::class,
            'result_reason' => GameResultReason::class,
            'board_state' => 'array',
            'capture_chain' => 'array',
            'surplace_options' => 'array',
            'version' => 'integer',
            'turn_started_at_ms' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function players(): HasMany
    {
        return $this->hasMany(GamePlayer::class);
    }

    public function moves(): HasMany
    {
        return $this->hasMany(GameMove::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(GameEvent::class);
    }
}
