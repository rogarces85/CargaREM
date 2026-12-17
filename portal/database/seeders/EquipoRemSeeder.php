<?php

namespace Database\Seeders;

use App\Models\Establecimiento;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Equipo REM: los cuatro revisores de la Unidad (RF-050, D-041).
 *
 * Solo para local/testing: fuera de esos entornos no crea usuarios. En
 * producción el administrador crea las cuentas y reparte los establecimientos;
 * este seeder no puede inventar una contraseña que alguien vaya a usar de
 * verdad. La contraseña local sale de REM_DEMO_PASSWORD (rem.demo.password) y
 * es obligatoria: si falta o está vacía, falla sin crear usuarios.
 *
 * Se siembra sin establecimientos a propósito. El reparto es una decisión de
 * la Unidad —qué comuna revisa cada uno— y ponerlo aquí sería inventarla. El
 * administrador lo hace en **Asignaciones**, y mientras tanto el portal avisa
 * de que faltan.
 *
 * Idempotente: correrlo dos veces no duplica ni toca una cuenta existente
 * (ni contraseña, ni activo, ni nombre, ni roles). Los roles solo se asignan
 * a la cuenta que este seeder acaba de crear.
 */
class EquipoRemSeeder extends Seeder
{
    /**
     * Los cuatro integrantes, con el nombre tal como llegó.
     *
     * El correo es provisional con el dominio del Servicio: el administrador lo
     * corrige en la pantalla de usuarios cuando tenga el real.
     *
     * @var list<array{nombre: string, email: string}>
     */
    public const INTEGRANTES = [
        ['nombre' => 'Roxana Mancilla', 'email' => 'roxana.mancilla@ssosorno.cl'],
        ['nombre' => 'Marcelo Horstmeir', 'email' => 'marcelo.horstmeir@ssosorno.cl'],
        ['nombre' => 'Victoria Martínez', 'email' => 'victoria.martinez@ssosorno.cl'],
        ['nombre' => 'Rodrigo Garcés', 'email' => 'rodrigo.garces@ssosorno.cl'],
    ];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('EquipoRemSeeder solo corre en local/testing: no se crean usuarios demo en '.app()->environment().'. Cree las cuentas desde Usuarios.');

            return;
        }

        // Se valida antes de escribir nada: sin contraseña configurada no se
        // crea ningún usuario.
        $password = $this->passwordDemo();

        $servicioId = Establecimiento::whereNotNull('servicio_id')->value('servicio_id');

        foreach (self::INTEGRANTES as $integrante) {
            $usuario = User::firstOrCreate(
                ['email' => $integrante['email']],
                [
                    'name' => $integrante['nombre'],
                    'password' => Hash::make($password),
                    'activo' => true,
                    'servicio_id' => $servicioId,
                ]
            );

            // Una cuenta existente no se toca: el nombre, el rol y la contraseña
            // que el administrador o la persona hayan fijado se conservan. Los
            // roles solo se dan a la cuenta recién creada.
            if ($usuario->wasRecentlyCreated) {
                $usuario->syncRoles(['revisor']);
            }

            $this->command?->line("  {$integrante['nombre']} — {$integrante['email']}");
        }

        $this->command?->info('Equipo REM: '.count(self::INTEGRANTES).' integrantes. Asigne sus establecimientos en Administración → Asignaciones.');
    }

    /**
     * Contraseña local de los usuarios demo, sin valor por defecto.
     *
     * @throws RuntimeException si REM_DEMO_PASSWORD no está definida o está vacía
     */
    private function passwordDemo(): string
    {
        $password = config('rem.demo.password');

        if (! is_string($password) || trim($password) === '') {
            throw new RuntimeException(
                'Falta REM_DEMO_PASSWORD: defina una contraseña en el .env local (o en el entorno) antes de sembrar los usuarios demo.'
            );
        }

        return $password;
    }
}
