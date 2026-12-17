<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(array $atributos = []): User
    {
        return User::factory()->create(array_merge([
            'password' => Hash::make('ContraseñaLarga123'),
            'activo' => true,
        ], $atributos));
    }

    public function test_la_pantalla_de_acceso_se_renderiza(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Ingrese con su cuenta del portal');
    }

    public function test_el_formulario_de_acceso_apunta_al_post_de_login(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('action="'.route('login.store').'"', false);
    }

    /**
     * GET /login y POST /login comparten la URL /login, así que el HTML no
     * distingue route('login') de route('login.store'). Este test lee la
     * plantilla: si el action vuelve a route('login'), la suite falla.
     */
    public function test_la_plantilla_de_acceso_usa_la_ruta_nombrada_del_post(): void
    {
        $plantilla = file_get_contents(resource_path('views/auth/login.blade.php'));

        $this->assertIsString($plantilla);
        $this->assertMatchesRegularExpression(
            '/<form\b[^>]*\baction="\{\{\s*route\(\s*[\'"]login\.store[\'"]\s*\)\s*\}\}"/',
            $plantilla
        );
        $this->assertDoesNotMatchRegularExpression(
            '/\baction="\{\{\s*route\(\s*[\'"]login[\'"]\s*\)\s*\}\}"/',
            $plantilla
        );
    }

    public function test_un_usuario_activo_entra_y_va_al_panel(): void
    {
        $usuario = $this->usuario(['email' => 'encargado@ssosorno.cl']);

        $this->post('/login', [
            'email' => 'encargado@ssosorno.cl',
            'password' => 'ContraseñaLarga123',
        ])->assertRedirect('/panel');

        $this->assertAuthenticatedAs($usuario);
    }

    public function test_un_usuario_desactivado_no_entra_aunque_la_clave_sea_correcta(): void
    {
        $this->usuario(['email' => 'baja@ssosorno.cl', 'activo' => false]);

        $this->from('/login')->post('/login', [
            'email' => 'baja@ssosorno.cl',
            'password' => 'ContraseñaLarga123',
        ])->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_credenciales_incorrectas_no_entran(): void
    {
        $this->usuario(['email' => 'otro@ssosorno.cl']);

        $this->post('/login', [
            'email' => 'otro@ssosorno.cl',
            'password' => 'incorrecta',
        ]);

        $this->assertGuest();
    }

    public function test_el_panel_exige_autenticacion(): void
    {
        $this->get('/panel')->assertRedirect('/login');
    }

    public function test_el_panel_se_ve_autenticado(): void
    {
        $usuario = $this->usuario();

        $this->actingAs($usuario)
            ->get('/panel')
            ->assertOk()
            ->assertSee($usuario->name);
    }

    public function test_cerrar_sesion_deja_de_estar_autenticado(): void
    {
        $usuario = $this->usuario();

        $this->actingAs($usuario)
            ->post('/logout')
            ->assertRedirect('/');

        $this->assertGuest();
    }

    public function test_el_seeder_crea_los_roles_y_la_matriz_de_permisos(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $this->assertSame(3, Role::count());
        $this->assertSame(count(RolePermissionSeeder::MATRIZ), Permission::count());
        $this->assertFalse(Role::where('name', 'consulta')->exists());

        foreach (RolePermissionSeeder::ROLES as $rol) {
            $this->assertTrue(Role::where('name', $rol)->exists(), "Falta el rol {$rol}");
        }

        // Un muestreo de la matriz: lo que solo el admin puede y lo que todos ven.
        $this->assertTrue(Role::findByName('admin')->hasPermissionTo('envios.reabrir'));

        // v3 (D-043): reabrir deja de ser exclusivo del administrador —el
        // Equipo REM lo necesita para pedir una nueva subida— y pasa a serlo de
        // resolver aperturas, que solo el administrador otorga.
        $this->assertTrue(Role::findByName('revisor')->hasPermissionTo('envios.reabrir'));
        $this->assertFalse(Role::findByName('revisor')->hasPermissionTo('aperturas.resolver'));
        $this->assertFalse(Role::findByName('encargado')->hasPermissionTo('envios.aprobar'));
        $this->assertFalse(Role::findByName('revisor')->hasPermissionTo('envios.crear'));

        // El Validador está «agregado a todos los usuarios» (RF-040), pero su
        // registro de uso es solo del administrador.
        foreach (RolePermissionSeeder::ROLES as $rol) {
            $this->assertTrue(
                Role::findByName($rol)->hasPermissionTo('validador.usar'),
                "El rol {$rol} debe poder usar el Validador"
            );
        }

        $this->assertSame(20, count(RolePermissionSeeder::MATRIZ));
    }
}
