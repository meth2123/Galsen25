<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Laravel\Sanctum\HasApiTokens;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'avatar', 'country_code'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $attributes = ['chat_enabled' => true, 'country_code' => 'sn'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'suspended_at' => 'datetime',
            'suspended_until' => 'datetime',
            'is_admin' => 'boolean',
            'is_moderator' => 'boolean',
            'two_factor_enabled' => 'boolean',
            'notify_prefs' => 'array',
            'deleted_at' => 'datetime',
        ];
    }

    /** Suspendu = date de suspension posée et (durée indéfinie ou pas encore écoulée). */
    public function isSuspended(): bool
    {
        return $this->suspended_at !== null
            && ($this->suspended_until === null || $this->suspended_until->isFuture());
    }

    public function isStaff(): bool
    {
        return (bool) ($this->is_admin || $this->is_moderator);
    }

    public static function randomAvatar(): string
    {
        $styles = ['adventurer', 'micah', 'lorelei', 'pixel-art'];
        return $styles[array_rand($styles)] . ':G' . random_int(10000, 99999);
    }

    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            if (empty($user->avatar) || $user->avatar === 'avatar-1.svg') {
                $user->avatar = self::randomAvatar();
            }
            if (empty($user->country_code)) {
                $user->country_code = 'sn';
            }
        });
    }
}
