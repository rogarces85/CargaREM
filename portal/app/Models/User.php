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
     * La versión de sesión nace en 0, igual que el default de la migración.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'session_version' => 0,
    ];

    /**
     * SEC-02: invalidar sesiones y «recordarme» cuando la cuenta cambia.
     *
     * - `activo`: incrementa `session_version` y rota `remember_token`. Así una
     *   sesión anterior a la desactivación no revive aunque la cuenta se
     *   reactive antes de que esa sesión vuelva a pedir nada.
     * - `password`: rota `remember_token`, pero NO incrementa `session_version`;
     *   el reset de clave ya lo cubre AuthenticateSession y el cambio propio en
     *   Perfil debe conservar la sesión actual.
     *
     * La cookie «recordarme» transporta el remember_token; rotarlo invalida
     * las cookies antiguas en cuanto la cuenta se desactiva o se le cambia la
     * contraseña.
     */
    protected static function booted(): void
    {
        static::updating(function (User $usuario): void {
            if ($usuario->isDirty('activo')) {
                $usuario->session_version = (int) $usuario->session_version + 1;
            }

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
            'session_version' => 'integer',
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
