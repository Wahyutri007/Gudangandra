<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    public const ADMIN_ROLES = ['admin', 'owner', 'finance'];

    public const CASHIER_ROLES = ['cashier', 'warehouse'];

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'active',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    public function isAdmin(): bool
    {
        return in_array($this->role, self::ADMIN_ROLES, true);
    }

    public function isCashier(): bool
    {
        return in_array($this->role, self::CASHIER_ROLES, true);
    }

    public function roleLabel(): string
    {
        return match (true) {
            $this->isAdmin() => 'Admin',
            $this->isCashier() => 'Kasir',
            default => 'Peran tidak dikenal',
        };
    }

    public function scopeAdmins(Builder $query): Builder
    {
        return $query->whereIn('role', self::ADMIN_ROLES);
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
            'active' => 'boolean',
            'favorite_menus' => 'array',
        ];
    }
}
