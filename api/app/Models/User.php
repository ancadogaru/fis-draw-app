<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Domain\Access\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\NewAccessToken;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public const TOKEN_HOURS = 12;

    public const DEFAULT_TOKEN_NAME = 'api';

    /** The same default as the column: a new user can only read. */
    protected $attributes = ['role' => Role::Viewer->value];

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
            'role' => Role::class,
        ];
    }

    public function canDraw(): bool
    {
        return $this->role->canDraw();
    }

    /** A token with this user's role abilities, valid for $hours. */
    public function issueToken(string $name, int $hours = self::TOKEN_HOURS): NewAccessToken
    {
        return $this->createToken($name, $this->role->abilities(), now()->addHours($hours));
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }
}
