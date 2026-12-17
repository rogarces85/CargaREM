<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Establecimiento;
use App\Models\Feriado;
use App\Models\Periodo;
use App\Models\Serie;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\EquipoRemSeeder;
use Database\Seeders\FeriadosSeeder;
use Database\Seeders\L1MinimumSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * SEC-01: los seeders demo no llevan contraseña fija ni pisan cuentas vivas.
 *
 * La contraseña sale de REM_DEMO_PASSWORD (config rem.demo.password). En la
 * suite ese valor lo aporta phpunit.xml y solo vale para cargas_rem_test.
 */
class SeederDemoSeguridadTest extends TestCase
{
    use RefreshDatabase;

    private const CUENTAS_L1 = [
        'admin@ssosorno.cl',
        'revisor@ssosorno.cl',
        'encargado.hospital@ssosorno.cl',
        'encargado.postas@ssosorno.cl',
    ];

    public function test_la_clave_demo_sale_de_config_y_no_hay_valor_en_el_repositorio(): void
    {
        $password = config('rem.demo.password');

        $this->assertIsString($password);
        $this->assertNotSame('', $password, 'phpunit.xml debe aportar REM_DEMO_PASSWORD a la suite');

        foreach ([L1MinimumSeeder::class, EquipoRemSeeder::class] as $seeder) {
            $codigo = file_get_contents((new \ReflectionClass($seeder))->getFileName());

            $this->assertIsString($codigo);
            $this->assertStringNotContainsString('public const CLAVE', $codigo);
            $this->assertStringNotContainsString("'Portal2026", $codigo);
        }
    }

    public function test_la_primera_siembra_crea_las_cuentas_l1_con_la_clave_configurada(): void
    {
        $this->seed(DatabaseSeeder::class);

        $password = (string) config('rem.demo.password');

        $this->assertSame(4, User::count());

        foreach (self::CUENTAS_L1 as $email) {
            $usuario = User::where('email', $email)->firstOrFail();

            $this->assertTrue($usuario->activo, "{$email} debe quedar activo en la primera siembra");
            $this->assertTrue(
                Hash::check($password, $usuario->password),
                "{$email} debe tener la contraseña de REM_DEMO_PASSWORD"
            );
        }
    }

    public function test_volver_a_sembrar_l1_no_cambia_clave_ni_reactiva_ni_reatribuye_roles(): void
    {
        $this->seed(DatabaseSeeder::class);

        $claveCambiada = 'ClaveLocalCambiada123';
        $hashesAntes = [];

        foreach (User::whereIn('email', self::CUENTAS_L1)->get() as $usuario) {
            $usuario->update([
                'name' => 'Nombre editado por administración',
                'password' => Hash::make($claveCambiada),
                'activo' => false,
            ]);
            $usuario->syncRoles([]);
            $usuario->establecimientos()->detach();

            $hashesAntes[$usuario->email] = $usuario->fresh()->password;
        }

        $this->seed(L1MinimumSeeder::class);

        foreach (self::CUENTAS_L1 as $email) {
            $usuario = User::where('email', $email)->firstOrFail();

            $this->assertSame(
                $hashesAntes[$email],
                $usuario->password,
                "{$email}: una cuenta existente no debe cambiar de contraseña al resembrar"
            );
            $this->assertTrue(Hash::check($claveCambiada, $usuario->password));
            $this->assertFalse($usuario->activo, "{$email}: una cuenta desactivada no debe reactivarse");
            $this->assertSame('Nombre editado por administración', $usuario->name);
            $this->assertSame([], $usuario->getRoleNames()->all(), "{$email}: no deben reasignarse roles");
            $this->assertSame(0, $usuario->establecimientos()->count(), "{$email}: no deben reasignarse establecimientos");
        }
    }

    public function test_equipo_rem_crea_las_cuentas_en_local_testing_y_solo_asigna_roles_a_las_nuevas(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $this->seed(EquipoRemSeeder::class);

        $password = (string) config('rem.demo.password');

        $this->assertSame(count(EquipoRemSeeder::INTEGRANTES), User::count());

        foreach (EquipoRemSeeder::INTEGRANTES as $integrante) {
            $usuario = User::where('email', $integrante['email'])->firstOrFail();

            $this->assertSame($integrante['nombre'], $usuario->name);
            $this->assertTrue($usuario->activo);
            $this->assertTrue(Hash::check($password, $usuario->password));
            $this->assertTrue($usuario->hasRole('revisor'));
        }
    }

    public function test_volver_a_sembrar_equipo_rem_no_toca_una_cuenta_existente(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $this->seed(EquipoRemSeeder::class);

        $integrante = EquipoRemSeeder::INTEGRANTES[0];
        $usuario = User::where('email', $integrante['email'])->firstOrFail();

        $usuario->update([
            'name' => 'Nombre corregido a mano',
            'password' => Hash::make('OtraClaveLocal123'),
            'activo' => false,
        ]);
        $usuario->syncRoles([]);
        $hashAntes = $usuario->fresh()->password;

        $this->seed(EquipoRemSeeder::class);

        $despues = $usuario->fresh();

        $this->assertSame('Nombre corregido a mano', $despues->name);
        $this->assertFalse($despues->activo);
        $this->assertSame($hashAntes, $despues->password);
        $this->assertTrue(Hash::check('OtraClaveLocal123', $despues->password));
        $this->assertSame([], $despues->getRoleNames()->all(), 'Una cuenta existente conserva sus roles: no se le vuelve a poner revisor');
    }

    public function test_l1_falla_sin_rem_demo_password_y_no_crea_usuarios(): void
    {
        foreach ([null, '', '   '] as $valor) {
            config(['rem.demo.password' => $valor]);

            $excepcion = null;

            try {
                $this->seed(L1MinimumSeeder::class);
            } catch (RuntimeException $e) {
                $excepcion = $e;
            }

            $this->assertInstanceOf(RuntimeException::class, $excepcion, 'Sin REM_DEMO_PASSWORD el seeder L1 debe fallar');
            $this->assertStringContainsString('REM_DEMO_PASSWORD', $excepcion->getMessage());
            $this->assertSame(0, User::count(), 'No debe quedar ningún usuario creado');
            $this->assertSame(0, Establecimiento::count());
            $this->assertSame(0, Periodo::count());
        }
    }

    public function test_equipo_rem_falla_sin_rem_demo_password_y_no_crea_usuarios(): void
    {
        $this->seed(RolePermissionSeeder::class);

        foreach ([null, '', '   '] as $valor) {
            config(['rem.demo.password' => $valor]);

            $excepcion = null;

            try {
                $this->seed(EquipoRemSeeder::class);
            } catch (RuntimeException $e) {
                $excepcion = $e;
            }

            $this->assertInstanceOf(RuntimeException::class, $excepcion, 'Sin REM_DEMO_PASSWORD el seeder de Equipo REM debe fallar');
            $this->assertStringContainsString('REM_DEMO_PASSWORD', $excepcion->getMessage());
            $this->assertSame(0, User::count(), 'No debe quedar ningún usuario creado');
        }
    }

    public function test_l1_no_corre_fuera_de_local_testing(): void
    {
        try {
            foreach (['production', 'staging'] as $entorno) {
                $this->app['env'] = $entorno;

                // `--force`: en producción `db:seed` pide confirmación antes de
                // llegar al seeder; aquí interesa comprobar la guarda de este.
                $this->artisan('db:seed', ['--class' => L1MinimumSeeder::class, '--force' => true])
                    ->assertExitCode(0);

                $this->assertSame(0, User::count(), "L1MinimumSeeder no debe crear usuarios en {$entorno}");
                $this->assertSame(0, Establecimiento::count(), "L1MinimumSeeder no debe crear establecimientos en {$entorno}");
                $this->assertSame(0, Serie::count());
                $this->assertSame(0, Periodo::count());
            }
        } finally {
            $this->app['env'] = 'testing';
        }
    }

    public function test_equipo_rem_no_corre_fuera_de_local_testing(): void
    {
        try {
            foreach (['production', 'staging'] as $entorno) {
                $this->app['env'] = $entorno;

                $this->artisan('db:seed', ['--class' => EquipoRemSeeder::class, '--force' => true])
                    ->assertExitCode(0);

                $this->assertSame(0, User::count(), "EquipoRemSeeder no debe crear usuarios en {$entorno}");
            }
        } finally {
            $this->app['env'] = 'testing';
        }
    }

    /**
     * El camino real de `db:seed` en producción: DatabaseSeeder completo,
     * con REM_DEMO_PASSWORD presente en config (la suite la aporta), pero sin
     * crear usuarios demo. Sí siembra lo que no es demo: roles/permisos y
     * feriados. El catálogo se aísla a un directorio inexistente para que el
     * test no dependa de lo que haya configurado en el .env local.
     */
    public function test_database_seeder_completo_en_production_no_crea_usuarios_demo(): void
    {
        config([
            'rem.catalogo.ruta' => sys_get_temp_dir().DIRECTORY_SEPARATOR.'rem-catalogo-inexistente-'.bin2hex(random_bytes(8)),
        ]);

        $this->assertNotEmpty(config('rem.demo.password'), 'La contraseña demo de pruebas sigue disponible: el bloqueo es por entorno');

        try {
            $this->app['env'] = 'production';
            $this->assertSame('production', app()->environment());

            $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true])
                ->assertExitCode(0);

            $this->assertSame(0, User::count(), 'DatabaseSeeder en producción no debe crear ningún usuario demo');
            $this->assertSame(0, User::whereIn('email', self::CUENTAS_L1)->count());
            $this->assertSame(
                0,
                User::whereIn('email', array_column(EquipoRemSeeder::INTEGRANTES, 'email'))->count()
            );
            $this->assertSame(0, Establecimiento::count(), 'L1MinimumSeeder completo se omite en producción');

            // DatabaseSeeder sí recorrió los seeders no demo.
            $this->assertSame(count(RolePermissionSeeder::ROLES), Role::count());
            $this->assertSame(count(RolePermissionSeeder::MATRIZ), Permission::count());
            $this->assertSame(
                array_sum(array_map('count', FeriadosSeeder::FERIADOS)),
                Feriado::count(),
                'FeriadosSeeder debe haberse ejecutado dentro del DatabaseSeeder completo'
            );
        } finally {
            $this->app['env'] = 'testing';
        }
    }
}
