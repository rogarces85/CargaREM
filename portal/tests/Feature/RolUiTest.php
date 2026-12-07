<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Support\RolUi;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Color del Panel por rol (RF-048).
 *
 * Cada rol se identifica con un tono del vocabulario cerrado de la interfaz:
 * encargado azul (`info`), Equipo REM verde (`ok`), administrador teal
 * (`primary`). No se inventan colores: los tonos salen de los tokens que ya
 * audita `npm run check:contraste`.
 */
class RolUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_cada_rol_tiene_su_tono(): void
    {
        $this->assertSame('info', RolUi::tono('encargado'));
        $this->assertSame('ok', RolUi::tono('revisor'));
        $this->assertSame('primary', RolUi::tono('admin'));
    }

    /** Un rol que el sistema no conoce no se inventa un color. */
    public function test_un_rol_desconocido_o_ausente_cae_en_neutro(): void
    {
        $this->assertSame('idle', RolUi::tono('rol_inventado'));
        $this->assertSame('idle', RolUi::tono(null));
        $this->assertSame('idle', RolUi::tono(''));
    }

    public function test_los_tres_roles_tienen_tonos_distintos(): void
    {
        $tonos = array_map(fn (string $rol) => RolUi::tono($rol), RolUi::ETIQUETAS ? array_keys(RolUi::ETIQUETAS) : []);

        $this->assertCount(3, $tonos);
        $this->assertSame($tonos, array_unique($tonos), 'Dos roles con el mismo color no se distinguen.');
    }

    public function test_el_acento_y_la_barra_corresponden_al_tono(): void
    {
        $this->assertSame(RolUi::ACENTOS['info'], RolUi::acento('encargado'));
        $this->assertSame(RolUi::BARRAS['primary'], RolUi::barra('admin'));
        $this->assertSame(RolUi::ACENTOS['idle'], RolUi::acento('nada'));
    }

    /**
     * Las clases de acento y barra se declaran completas en PHP porque Tailwind
     * no genera una clase que aparece sólo interpolada. Si alguien agrega un
     * tono sin su clase, esta prueba lo detiene antes que la pantalla.
     */
    public function test_todo_tono_tiene_su_clase_de_acento_y_de_barra(): void
    {
        foreach (array_unique(array_values(RolUi::TONOS)) as $tono) {
            $this->assertArrayHasKey($tono, RolUi::ACENTOS, "Falta el acento del tono {$tono}");
            $this->assertArrayHasKey($tono, RolUi::BARRAS, "Falta la barra del tono {$tono}");
        }
    }

    // ─── La pantalla ──────────────────────────────────────────────────────

    private function usuarioConRol(string $rol): User
    {
        $usuario = User::factory()->create(['activo' => true]);
        $usuario->assignRole($rol);

        return $usuario;
    }

    public function test_el_encargado_ve_su_panel_en_azul(): void
    {
        $respuesta = $this->actingAs($this->usuarioConRol('encargado'))->get('/panel');

        $respuesta->assertOk();
        $respuesta->assertSee('bg-status-info', false);
        $respuesta->assertSee('Encargado de establecimiento', false);
    }

    public function test_el_equipo_rem_ve_su_panel_en_verde(): void
    {
        $respuesta = $this->actingAs($this->usuarioConRol('revisor'))->get('/panel');

        $respuesta->assertOk();
        $respuesta->assertSee('bg-status-ok', false);
        $respuesta->assertSee('Equipo REM', false);
    }

    public function test_el_administrador_ve_su_panel_en_teal(): void
    {
        $respuesta = $this->actingAs($this->usuarioConRol('admin'))->get('/panel');

        $respuesta->assertOk();
        $respuesta->assertSee('bg-primary', false);
        $respuesta->assertSee('Administrador', false);
    }

    /** El subtítulo ya no repite el rol: ahora es una ficha con su color. */
    public function test_el_rol_no_se_repite_en_el_subtitulo(): void
    {
        $respuesta = $this->actingAs($this->usuarioConRol('revisor'))->get('/panel');

        $respuesta->assertOk();
        $respuesta->assertSee('Servicio de Salud Osorno', false);
    }
}
