<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Game extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['trial_play' => 'boolean', 'has_html' => 'boolean', 'official' => 'boolean', 'published_at' => 'datetime'];
    }

    public function creator() { return $this->belongsTo(User::class, 'creator_id'); }
    public function screenshots() { return $this->hasMany(GameScreenshot::class); }

    public static function categories(): array
    {
        return ['plateau' => 'Plateau', 'reflexion' => 'Réflexion', 'arcade' => 'Arcade', 'action' => 'Action', 'aventure' => 'Aventure', 'course' => 'Course', 'cartes' => 'Cartes', 'enfants' => 'Enfants', 'autre' => 'Autre'];
    }

    public static function isStaff(?User $u): bool
    {
        return $u !== null && in_array($u->role, ['moderator', 'admin'], true);
    }

    public function isOwner(?User $u): bool { return $u !== null && (int) $u->id === (int) $this->creator_id; }

    public function owns(?User $u): bool
    {
        return $u !== null && Purchase::query()->where('user_id', $u->id)->where('game_id', $this->id)->where('status', 'paid')->exists();
    }

    public function isFreeToTake(): bool
    {
        return $this->pricing === 'free' || ($this->pricing === 'pwyw' && (int) $this->min_price === 0);
    }

    public function visibleTo(?User $u): bool
    {
        return $this->status === 'published' || $this->isOwner($u) || self::isStaff($u);
    }

    public function canPlay(?User $u): bool
    {
        if (! $this->has_html && ! $this->embed_url) {
            return false;
        }

        return $this->isFreeToTake() || $this->trial_play || $this->isOwner($u) || self::isStaff($u) || $this->owns($u);
    }

    public function canDownload(?User $u): bool
    {
        return $this->isFreeToTake() || $this->isOwner($u) || self::isStaff($u) || $this->owns($u);
    }

    public function money(int $amount): string
    {
        $dec = $this->currency === 'XOF' ? 0 : 2;
        $sym = ['XOF' => 'FCFA', 'EUR' => '€', 'USD' => '$'][$this->currency] ?? $this->currency;

        return number_format($amount / (10 ** $dec), $dec, ',', ' ') . ' ' . $sym;
    }

    public function fromMinor(int $amount): string
    {
        return $this->currency === 'XOF' ? (string) $amount : number_format($amount / 100, 2, '.', '');
    }

    public function priceLabel(): string
    {
        if ($this->pricing === 'free') {
            return 'Gratuit';
        }
        if ($this->pricing === 'pwyw') {
            return (int) $this->min_price === 0 ? 'Prix libre' : 'Prix libre dès ' . $this->money((int) $this->min_price);
        }

        return $this->money((int) $this->price);
    }

    public function statusLabel(): string
    {
        return ['draft' => 'Brouillon', 'pending' => 'En relecture', 'published' => 'Publié', 'rejected' => 'Refusé', 'removed' => 'Retiré'][$this->status] ?? $this->status;
    }

    public function coverUrl(): ?string
    {
        if (! $this->cover_path) {
            return null;
        }

        return str_starts_with($this->cover_path, '/') ? asset($this->cover_path) : Storage::disk('public')->url($this->cover_path);
    }

    public function playToken(int $ttl = 7200): string
    {
        $p = $this->id . '.' . (time() + $ttl);

        return $p . '.' . substr(hash_hmac('sha256', $p, (string) config('app.key')), 0, 32);
    }

    public static function tokenGameId(string $t): ?int
    {
        $x = explode('.', $t);
        if (count($x) !== 3 || ! ctype_digit($x[0]) || ! ctype_digit($x[1]) || (int) $x[1] < time()) {
            return null;
        }
        $ok = hash_equals(substr(hash_hmac('sha256', $x[0] . '.' . $x[1], (string) config('app.key')), 0, 32), $x[2]);

        return $ok ? (int) $x[0] : null;
    }
}
