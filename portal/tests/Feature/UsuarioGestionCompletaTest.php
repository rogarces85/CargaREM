<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\EnsureUserIsActive;
use App\Models\Establecimiento;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Gestión completa de usuarios (RF-013 a RF-016).
 *
 * R-ID-04 se mantiene: un usuario nunca se elimina, se desactiva. Lo que se
 * agrega es todo lo demás: buscarlos, ver la ficha, activar y desactivar sin
 * pasar por el formulario, y resetear la clave como acción propia.
 *
 * R-ID-05 sigue en pie: el administrador no puede desactivarse ni quitarse el
 * rol, y ahora tampoco puede dejar el sistema sin administradores activos.
 */
class UsuarioGestionCompletaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function admin(string $email = 'admin@ssosorno.cl'): User
    {
        $u = User::factory()->create([
            'activo' => true,
            'password' => Hash::make('ContraseñaLarga123'),
            'email' => $email,
        ]);
        $u->assignRole('admin');

        return $u;
    }

    private function usuarioConRol(string $rol, string $email, bool $activo = true): User
    {
        $u = User::factory()->create(['activo' => $activo, 'email' => $email]);
        $u->assignRole($rol);

        return $u;
    }

    // ─── Listado y filtros ───────────────────────────────────────────────

    public function test_el_listado_muestra_rol_y_estado(): void
    {
        $admin = $this->admin();
        $this->usuarioConRol('revisor', 'revisor@ssosorno.cl');

        $respuesta = $this->actingAs($admin)->get('/admin/usuarios');

        $respuesta->assertOk();
        $respuesta->assertSee('revisor@ssosorno.cl');
        $respuesta->assertSee('Equipo REM', false);
        $respuesta->assertSee('Activo', false);
    }

    public function test_filtra_por_rol(): void
    {
        $admin = $this->admin();
        $this->usuarioConRol('revisor', 'revisor@ssosorno.cl');
        $this->usuarioConRol('encargado', 'encargado@ssosorno.cl');

        $respuesta = $this->actingAs($admin)->get('/admin/usuarios?rol=revisor');

        $respuesta->assertOk();
        $respuesta->assertSee('revisor@ssosorno.cl');
        $respuesta->assertDontSee('encargado@ssosorno.cl');
    }

    public function test_filtra_por_estado(): void
    {
        $admin = $this->admin();
        // Los correos no comparten subcadena: si uno contuviera al otro, el
        // assertDontSee pasaría (o fallaría) por el texto y no por el filtro.
        $this->usuarioConRol('encargado', 'vigente@ssosorno.cl', true);
        $this->usuarioConRol('encargado', 'retirado@ssosorno.cl', false);

        $respuesta = $this->actingAs($admin)->get('/admin/usuarios?estado=inactivos');

        $respuesta->assertOk();
        $respuesta->assertSee('retirado@ssosorno.cl');
        $respuesta->assertDontSee('vigente@ssosorno.cl');
    }

    public function test_filtra_por_texto_en_nombre_o_correo(): void
    {
        $admin = $this->admin();
        $this->usuarioConRol('encargado', 'maria.lopez@ssosorno.cl');
        $this->usuarioConRol('encargado', 'pedro.soto@ssosorno.cl');

        $respuesta = $this->actingAs($admin)->get('/admin/usuarios?q=maria');

        $respuesta->assertOk();
        $respuesta->assertSee('maria.lopez@ssosorno.cl');
        $respuesta->assertDontSee('pedro.soto@ssosorno.cl');
    }

    // ─── Ficha ───────────────────────────────────────────────────────────

    public function test_la_ficha_muestra_rol_alcance_y_acciones(): void
    {
        $admin = $this->admin();
        $establecimiento = Establecimiento::create(['codigo' => '123100', 'nombre' => 'Hospital Base', 'servicio_id' => $this->servicioBase()->id]);
        $usuario = $this->usuarioConRol('encargado', 'enc@ssosorno.cl');
        $usuario->establecimientos()->attach($establecimiento->id);

        $respuesta = $this->actingAs($admin)->get("/admin/usuarios/{$usuario->id}");

        $respuesta->assertOk();
        $respuesta->assertSee('Encargado de establecimiento', false);
        $respuesta->assertSee('123100', false);
        $respuesta->assertSee('Hospital Base', false);
        $respuesta->assertSee('Últimas acciones', false);
    }

    public function test_un_encargado_no_ve_la_ficha_de_otro(): void
    {
        $otro = $this->usuarioConRol('encargado', 'otro@ssosorno.cl');

        $this->actingAs($otro)
            ->get("/admin/usuarios/{$otro->id}")
            ->assertForbidden();
    }

    // ─── Activar y desactivar ────────────────────────────────────────────

    public function test_desactiva_a_otro_usuario_desde_la_lista(): void
    {
        $admin = $this->admin();
        $usuario = $this->usuarioConRol('encargado', 'enc@ssosorno.cl', true);

        $this->actingAs($admin)
            ->post("/admin/usuarios/{$usuario->id}/activar")
            ->assertRedirect();

        $this->assertFalse($usuario->fresh()->activo);
    }

    public function test_vuelve_a_activar_a_un_usuario(): void
    {
        $admin = $this->admin();
        $usuario = $this->usuarioConRol('encargado', 'enc@ssosorno.cl', false);

        $this->actingAs($admin)->post("/admin/usuarios/{$usuario->id}/activar");

        $this->assertTrue($usuario->fresh()->activo);
    }

    public function test_el_admin_no_puede_desactivarse_a_si_mismo(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post("/admin/usuarios/{$admin->id}/activar")
            ->assertSessionHasErrors('activo');

        $this->assertTrue($admin->fresh()->activo);
    }

    /**
     * No dejar el sistema sin administradores activos: se perdería el acceso.
     *
     * Antes este caso se probaba actuando como un administrador ya
     * desactivado, porque su sesión seguía viva (SEC-02). Ahora el middleware
     * lo expulsa: la petición ni siquiera llega al controlador y el último
     * administrador activo sigue siéndolo. La guarda de último admin del
     * controlador permanece como defensa adicional.
     */
    public function test_un_admin_desactivado_no_puede_desactivar_al_ultimo_admin_activo(): void
    {
        $admin = $this->admin();
        $otroAdmin = $this->admin('admin2@ssosorno.cl');
        $otroAdmin->update(['activo' => false]);

        $this->actingAs($otroAdmin->fresh())
            ->post("/admin/usuarios/{$admin->id}/activar")
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertTrue($admin->fresh()->activo);
    }

    /**
     * Ejercita directamente la rama `ultimoAdminActivo` de UsuarioController
     * (defensa en profundidad de R-ID-05), que el test HTTP anterior ya no
     * alcanza porque EnsureUserIsActive expulsa antes al actor desactivado.
     *
     * Por HTTP un actor activo con rol admin siempre cuenta como otro
     * administrador activo, así que esta guarda solo se dispara si quien
     * invoca el controlador no está contado entre los activos. Aquí se aísla
     * esa condición saltando solo los middleware de sesión en la petición de
     * prueba; el resto del flujo HTTP (auth, permiso, ruta y controlador) se
     * ejecuta igual. El actor es un segundo admin desactivado: el único admin
     * activo es el objetivo, de modo que la operación debe rechazarse.
     */
    public function test_el_controlador_rechaza_desactivar_al_ultimo_admin_activo(): void
    {
        $admin = $this->admin();
        $adminInactivo = $this->admin('admin2@ssosorno.cl');
        $adminInactivo->update(['activo' => false]);

        $this->actingAs($adminInactivo->fresh())
            ->withoutMiddleware([EnsureUserIsActive::class, AuthenticateSession::class])
            ->from('/admin/usuarios')
            ->post("/admin/usuarios/{$admin->id}/activar")
            ->assertRedirect('/admin/usuarios')
            ->assertSessionHasErrors([
                'activo' => 'Es el último administrador activo: no se puede desactivar.',
            ]);

        $this->assertTrue($admin->fresh()->activo, 'El último administrador activo debe seguir activo');
    }

    public function test_se_puede_desactivar_un_admin_si_queda_otro(): void
    {
        $admin = $this->admin();
        $otroAdmin = $this->admin('admin2@ssosorno.cl');

        $this->actingAs($admin)
            ->post("/admin/usuarios/{$otroAdmin->id}/activar")
            ->assertRedirect();

        $this->assertFalse($otroAdmin->fresh()->activo);
    }

    // ─── Reset de clave ──────────────────────────────────────────────────

    public function test_resetea_la_clave_de_otro_usuario(): void
    {
        $admin = $this->admin();
        $usuario = $this->usuarioConRol('encargado', 'enc@ssosorno.cl');

        $this->actingAs($admin)
            ->post("/admin/usuarios/{$usuario->id}/clave", [
                'password' => 'NuevaContraseña123',
                'password_confirmation' => 'NuevaContraseña123',
            ])
            ->assertRedirect();

        $this->assertTrue(Hash::check('NuevaContraseña123', $usuario->fresh()->password));
    }

    public function test_el_reset_exige_confirmacion(): void
    {
        $admin = $this->admin();
        $usuario = $this->usuarioConRol('encargado', 'enc@ssosorno.cl');

        $this->actingAs($admin)
            ->post("/admin/usuarios/{$usuario->id}/clave", [
                'password' => 'NuevaContraseña123',
                'password_confirmation' => 'OtraDistinta12345',
            ])
            ->assertSessionHasErrors('password');
    }

    public function test_el_reset_exige_doce_caracteres(): void
    {
        $admin = $this->admin();
        $usuario = $this->usuarioConRol('encargado', 'enc@ssosorno.cl');

        $this->actingAs($admin)
            ->post("/admin/usuarios/{$usuario->id}/clave", [
                'password' => 'corta',
                'password_confirmation' => 'corta',
            ])
            ->assertSessionHasErrors('password');
    }

    public function test_el_admin_no_resetea_su_propia_clave(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post("/admin/usuarios/{$admin->id}/clave", [
                'password' => 'NuevaContraseña123',
                'password_confirmation' => 'NuevaContraseña123',
            ])
            ->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('ContraseñaLarga123', $admin->fresh()->password));
    }

    // ─── Nada de borrar ─────────────────────────────────────────────────

    /** R-ID-04: no existe ruta de borrado, y el recurso no la registra. */
    public function test_no_existe_la_ruta_de_borrado(): void
    {
        $admin = $this->admin();
        $usuario = $this->usuarioConRol('encargado', 'enc@ssosorno.cl');

        $this->actingAs($admin)
            ->delete("/admin/usuarios/{$usuario->id}")
            ->assertStatus(405);

        $this->assertDatabaseHas('users', ['id' => $usuario->id]);
    }

    public function test_un_encargado_no_gestiona_usuarios(): void
    {
        $encargado = $this->usuarioConRol('encargado', 'enc@ssosorno.cl');
        $otro = $this->usuarioConRol('encargado', 'otro@ssosorno.cl', true);

        $this->actingAs($encargado)
            ->post("/admin/usuarios/{$otro->id}/activar")
            ->assertForbidden();

        $this->assertTrue($otro->fresh()->activo);
    }
}
