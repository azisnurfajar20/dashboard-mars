<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable([
    'name', 'email', 'password', 'username', 'phone', 'profile_photo_path', 'job_title', 'division', 'team', 'region',
    'account_status', 'joined_at', 'last_login_at',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class)->withTimestamps();
    }

    public function hasAnyRole(string ...$codes): bool
    {
        return $this->exists && $this->getKey() !== null
            && $this->roles()->whereIn('roles.code', $codes)->exists();
    }

    public function hasAnyPermission(string ...$codes): bool
    {
        return $this->exists && $this->roles()->whereHas('permissions', fn ($query) => $query
            ->whereIn('permissions.code', $codes))->exists();
    }

    public function hasConfiguredPermissions(): bool
    {
        return $this->exists && $this->roles()->whereHas('permissions')->exists();
    }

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
            'joined_at' => 'date',
            'last_login_at' => 'datetime',
        ];
    }
}
