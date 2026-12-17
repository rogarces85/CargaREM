<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'activo',
        'servicio_id',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * SEC-02: rotar el «recordarme» cuando cambia la contraseña o el estado.
     *
     * La cookie de «recordarme» transporta el remember_token; rotarlo invalida
     * las cookies antiguas en cuanto la cuenta se desactiva o se le cambia la
     * contraseña. Una cookie vieja de una cuenta desactivada ya no autentica.
     */
    protected static function booted(): void
    {
        static::updating(function (User $usuario): void {
            if ($usuario->isDirty('activo') || $usuario->isDirty('password')) {
                $usuario->remember_token = Str::random(60);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'ultimo_acceso' => 'datetime',
            'password' => 'hashed',
            'activo' => 'boolean',
        ];
    }

    /**
     * Servicio de Salud del usuario. Define el alcance del revisor (RN-ENV-1).
     */
    public function servicio(): BelongsTo
    {
        return $this->belongsTo(Servicio::class);
    }

    /**
     * Establecimientos que este usuario puede ver y operar (RN-ENV-1).
     */
    public function establecimientos(): BelongsToMany
    {
        return $this->belongsToMany(Establecimiento::class, 'usuario_establecimiento', 'usuario_id', 'establecimiento_id')
            ->withTimestamps();
    }

    /**
     * Un usuario desactivado no puede autenticarse (R-ID-04).
     */
    public function puedeEntrar(): bool
    {
        return (bool) $this->activo;
    }
}
