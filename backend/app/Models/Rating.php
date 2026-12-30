<?php

namespace App\Models;

use App\Enums\Game\TimeControl;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Rating extends Model
{
    const CREATED_AT = null;

    protected $guarded = [];

    protected static function booted(): void
    {
        // Garde-fou applicatif en plus de la contrainte PostgreSQL.
        static::creating(function (Rating $rating) {
            if (! in_array($rating->time_control, [TimeControl::FIVE_MINUTES, TimeControl::TEN_MINUTES], true)) {
                throw new DomainException('Seuls les classements 5m et 10m existent.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'time_control' => TimeControl::class,
            'rating' => 'float',
            'rating_deviation' => 'float',
            'volatility' => 'float',
            'games_played' => 'integer',
            'wins' => 'integer',
            'losses' => 'integer',
            'draws' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
