<?php

namespace App\Models;

use App\Enums\Game\TimeControl;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tournament extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'time_control' => TimeControl::class,
            'max_players' => 'integer',
            'rounds_total' => 'integer',
            'current_round' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    public function players(): HasMany
    {
        return $this->hasMany(TournamentPlayer::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(TournamentInvitation::class);
    }

    public function matches(): HasMany
    {
        return $this->hasMany(TournamentMatch::class);
    }
}
