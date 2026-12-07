<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements FilamentUser
{
    public const CORREO_ADMINISTRATIVO = 'admin@ina.hn';

    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'rol',
        'regional_id',
        'telefono',
        'activo',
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
    public function esAdministradorGeneral(): bool
    {
        return $this->rol === 'administrador_general';
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->activo && $this->esAdministradorGeneral();
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'debe_cambiar_password' => 'boolean',
            'password' => 'hashed',
            'activo' => 'boolean',
        ];
    }
}
