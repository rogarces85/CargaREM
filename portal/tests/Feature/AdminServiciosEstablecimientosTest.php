<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Establecimiento;
use App\Models\Servicio;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Servicios y establecimientos como un solo módulo (M1-M3).
 *
 * El servicio es el contenedor: sus establecimientos se listan, se crean y se
 * editan bajo la URL del servicio, así que no hay un formulario donde elegir de
 * quién son ni una pantalla por cada servicio. El listado global
 * `/admin/establecimientos` queda de solo lectura.
 */
class AdminServiciosEstablecimientosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function admin(): User
    {
        $usuario = User::factory()->create(['activo' => true]);
        $usuario->assignRole('admin');

        return $usuario;
    }

    private function servicio(string $codigo, string $nombre): Servicio
    {
        return Servicio::create(['codigo' => $codigo, 'nombre' => $nombre]);
    }

    // ─── M1: el servicio como contenedor ──────────────────────────────────

    public function test_el_listado_de_servicios_muestra_cuantos_establecimientos_tiene(): void
    {
        $con = $this->servicio('23', 'Servicio de Salud Osorno');
        $this->servicio('24', 'Servicio de Salud Reloncaví');

        Establecimiento::create(['codigo' => '123100', 'nombre' => 'Hospital Base', 'servicio_id' => $con->id]);
        Establecimiento::create(['codigo' => '123101', 'nombre' => 'Hospital de Ancud', 'servicio_id' => $con->id]);

        $this->actingAs($this->admin())
            ->get('/admin/servicios')
            ->assertOk()
            // La columna es un enlace al listado de ese servicio…
            ->assertSee(route('admin.servicios.establecimientos.index', $con), false)
            // …y el número que muestra es el contador, no la cantidad de filas.
            ->assertSee('aria-label="Establecimientos de Servicio de Salud Osorno (2)"', false)
            ->assertSee('aria-label="Establecimientos de Servicio de Salud Reloncaví (0)"', false);
    }

    public function test_la_navegacion_tiene_una_sola_entrada_para_el_modulo(): void
    {
        $html = $this->actingAs($this->admin())->get('/panel')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'Servicios y establecimientos'), 'La entrada del módulo se repite o desapareció');
        $this->assertSame(1, substr_count($html, route('admin.servicios.index')), 'El módulo no enlaza a su listado');
        $this->assertSame(0, substr_count($html, route('admin.establecimientos.index')), 'El listado global dejó de ser accesorio');
    }

    // ─── M2: alta y edición dentro del servicio ───────────────────────────

    public function test_el_formulario_anidado_no_pide_el_servicio(): void
    {
        $servicio = $this->servicio('23', 'Servicio de Salud Osorno');

        $this->actingAs($this->admin())
            ->get("/admin/servicios/{$servicio->id}/establecimientos/create")
            ->assertOk()
            ->assertSee('name="codigo"', false)
            // El servicio sale de la URL: no hay select donde elegirlo.
            ->assertDontSee('name="servicio_id"', false);
    }

    public function test_un_encargado_no_gestiona_establecimientos_anidados(): void
    {
        $servicio = $this->servicio('23', 'Servicio de Salud Osorno');

        $encargado = User::factory()->create(['activo' => true]);
        $encargado->assignRole('encargado');

        $this->actingAs($encargado)
            ->post("/admin/servicios/{$servicio->id}/establecimientos", [
                'codigo' => '123100',
                'nombre' => 'Hospital Base',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('establecimientos', 0);
    }

    public function test_el_alta_anidada_asigna_el_servicio_de_la_url(): void
    {
        $servicio = $this->servicio('23', 'Servicio de Salud Osorno');
        $otro = $this->servicio('24', 'Servicio de Salud Reloncaví');

        $this->actingAs($this->admin())
            ->post("/admin/servicios/{$servicio->id}/establecimientos", [
                'codigo' => '123100',
                'nombre' => 'Hospital Base',
                // Aunque el cliente lo envíe, manda la URL.
                'servicio_id' => $otro->id,
                'activo' => 1,
            ])
            ->assertRedirect("/admin/servicios/{$servicio->id}/establecimientos");

        $this->assertDatabaseHas('establecimientos', [
            'codigo' => '123100',
            'servicio_id' => $servicio->id,
        ]);
        $this->assertDatabaseMissing('establecimientos', ['servicio_id' => $otro->id]);
    }

    public function test_no_se_puede_editar_un_establecimiento_de_otro_servicio(): void
    {
        $propio = $this->servicio('23', 'Servicio de Salud Osorno');
        $ajeno = $this->servicio('24', 'Servicio de Salud Reloncaví');

        $establecimiento = Establecimiento::create([
            'codigo' => '123100',
            'nombre' => 'Hospital Base',
            'servicio_id' => $propio->id,
        ]);

        $this->actingAs($this->admin())
            ->get("/admin/servicios/{$ajeno->id}/establecimientos/{$establecimiento->id}/edit")
            ->assertNotFound();

        $this->actingAs($this->admin())
            ->put("/admin/servicios/{$ajeno->id}/establecimientos/{$establecimiento->id}", [
                'codigo' => '123100',
                'nombre' => 'Hospital Base secuestrado',
                'activo' => 1,
            ])
            ->assertNotFound();

        $this->assertSame('Hospital Base', $establecimiento->fresh()->nombre);
        $this->assertSame($propio->id, $establecimiento->fresh()->servicio_id);
    }

    /**
     * Un servicio nuevo se administra con la misma pareja de rutas.
     *
     * No hay rutas, controladores ni vistas por servicio: el que se agregue
     * después hereda la estructura completa.
     */
    public function test_un_segundo_servicio_replica_la_estructura_sin_codigo_nuevo(): void
    {
        $primero = $this->servicio('23', 'Servicio de Salud Osorno');
        $segundo = $this->servicio('24', 'Servicio de Salud Reloncaví');

        Establecimiento::create(['codigo' => '123100', 'nombre' => 'Hospital Base', 'servicio_id' => $primero->id]);

        // El listado del segundo servicio existe y no mezcla los del primero.
        $this->actingAs($this->admin())
            ->get("/admin/servicios/{$segundo->id}/establecimientos")
            ->assertOk()
            ->assertSee('Establecimientos · Servicio de Salud Reloncaví')
            ->assertDontSee('Hospital Base');

        $this->actingAs($this->admin())
            ->post("/admin/servicios/{$segundo->id}/establecimientos", [
                'codigo' => '124100',
                'nombre' => 'Hospital de Castro',
                'activo' => 1,
            ])
            ->assertRedirect("/admin/servicios/{$segundo->id}/establecimientos");

        $nuevo = Establecimiento::where('codigo', '124100')->firstOrFail();

        $this->assertSame($segundo->id, $nuevo->servicio_id);
        $this->assertStringEndsWith(
            "/admin/servicios/{$segundo->id}/establecimientos/{$nuevo->id}/edit",
            route('admin.servicios.establecimientos.edit', [$segundo, $nuevo]),
        );

        // Y se edita con la URL del segundo servicio, sin tocar la del primero.
        $this->actingAs($this->admin())
            ->get(route('admin.servicios.establecimientos.edit', [$segundo, $nuevo]))
            ->assertOk()
            ->assertSee('Hospital de Castro');
    }

    // ─── M3: listado global de solo lectura ───────────────────────────────

    public function test_el_listado_global_es_solo_lectura_y_muestra_el_servicio(): void
    {
        $servicio = $this->servicio('23', 'Servicio de Salud Osorno');
        $otro = $this->servicio('24', 'Servicio de Salud Reloncaví');

        Establecimiento::create(['codigo' => '123100', 'nombre' => 'Hospital Base', 'servicio_id' => $servicio->id]);
        Establecimiento::create(['codigo' => '124100', 'nombre' => 'Hospital de Castro', 'servicio_id' => $otro->id]);

        $respuesta = $this->actingAs($this->admin())->get('/admin/establecimientos');

        $respuesta->assertOk()
            ->assertSee('Hospital Base')
            ->assertSee('Hospital de Castro')
            // Cada fila nombra su servicio: no hay filas sin él (la columna es
            // NOT NULL) y la celda «Sin servicio» ya no existe en la vista.
            ->assertSee('Servicio de Salud Osorno')
            ->assertSee('Servicio de Salud Reloncaví')
            ->assertDontSee('Sin servicio');

        // Sin alta ni edición desde aquí.
        $respuesta->assertDontSee('Nuevo');
        $respuesta->assertDontSee('Editar');
        $respuesta->assertDontSee(route('admin.servicios.establecimientos.create', $servicio), false);

        $this->actingAs($this->admin())->get('/admin/establecimientos/create')->assertNotFound();
    }

    public function test_el_listado_global_filtra_por_servicio(): void
    {
        $servicio = $this->servicio('23', 'Servicio de Salud Osorno');
        $otro = $this->servicio('24', 'Servicio de Salud Reloncaví');

        Establecimiento::create(['codigo' => '123100', 'nombre' => 'Hospital Base', 'servicio_id' => $servicio->id]);
        Establecimiento::create(['codigo' => '124100', 'nombre' => 'Hospital de Castro', 'servicio_id' => $otro->id]);

        $this->actingAs($this->admin())
            ->get("/admin/establecimientos?servicio={$servicio->id}")
            ->assertOk()
            ->assertSee('Hospital Base')
            ->assertDontSee('Hospital de Castro')
            ->assertSee(route('admin.servicios.establecimientos.index', $servicio), false);
    }

    /**
     * `establecimientos.servicio_id` es NOT NULL desde
     * `2026_12_11_000000_establecimientos_servicio_id_obligatorio`.
     *
     * El escenario «fila sin servicio» ya no existe: por eso el listado global
     * se prueba con datos válidos y la restricción se prueba aquí, contra la
     * base real. Si alguien revierte la migración a `nullable()`, esta prueba
     * deja de lanzar y el test falla.
     */
    public function test_un_establecimiento_sin_servicio_no_se_puede_guardar(): void
    {
        $this->expectException(QueryException::class);

        Establecimiento::create(['codigo' => '999999', 'nombre' => 'Centro sin servicio']);
    }
}
