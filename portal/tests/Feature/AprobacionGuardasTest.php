<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\EnvioInvalidoException;
use App\Models\Envio;
use App\Models\EnvioArchivo;
use App\Models\Establecimiento;
use App\Models\Periodo;
use App\Models\Serie;
use App\Models\User;
use App\Services\EnvioService;
use App\Services\EstadoEnvioService;
use App\Services\ObservacionService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Guardas de la aprobación (T-F3-06).
 *
 * Aprobar no es solo tener el permiso: el envío tiene que estar completo, sin
 * bloqueantes y sin observaciones abiertas.
 */
class AprobacionGuardasTest extends TestCase
{
    use RefreshDatabase;

    private Envio $envio;

    private User $revisor;

    private User $encargado;

    private Serie $serieA;

    private Serie $serieBS;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Storage::fake('local');

        $establecimiento = Establecimiento::create([
            'codigo' => '123100', 'nombre' => 'Hospital Base',
            'servicio_id' => $this->servicioBase()->id,
        ]);
        Periodo::create(['anio' => 2026, 'mes' => 9, 'estado' => Periodo::ABIERTO]);

        $this->encargado = User::factory()->create(['activo' => true]);
        $this->encargado->assignRole('encargado');
        $this->encargado->establecimientos()->attach($establecimiento->id);

        $this->revisor = User::factory()->create(['activo' => true]);
        $this->revisor->assignRole('revisor');
        // R-ALC-01 (v3): el Equipo REM solo actúa sobre lo asignado.
        $this->revisor->establecimientos()->attach($establecimiento->id);

        $this->serieA = Serie::create(['codigo' => 'A', 'nombre' => 'SERIE A']);
        $this->serieBS = Serie::create(['codigo' => 'BS', 'nombre' => 'SERIE BS']);

        $establecimiento->series()->attach($this->serieA->id, ['obligatoria' => true]);
        $establecimiento->series()->attach($this->serieBS->id, ['obligatoria' => true]);

        $this->actingAs($this->encargado);
        $this->envio = app(EnvioService::class)->crear($establecimiento, 2026, 9, $this->encargado);
        $this->envio->update(['estado' => Envio::EN_REVISION]);
    }

    private function archivo(Serie $serie, string $estado = EnvioArchivo::VALIDO): EnvioArchivo
    {
        return $this->envio->archivos()->create([
            'serie_id' => $serie->id, 'version' => 1, 'es_vigente' => true,
            'nombre_original' => '123100'.$serie->codigo.'09.xlsx',
            'ruta' => 'envios/x.xlsx', 'disco' => 'local',
            'sha256' => str_repeat('b', 64), 'tamano_bytes' => 100, 'mime' => 'application/vnd.ms-excel',
            'estado' => $estado,
            'subido_por' => $this->encargado->id,
        ]);
    }

    private function aprobar(): Envio
    {
        return app(EstadoEnvioService::class)->aprobar($this->envio->fresh(), $this->revisor);
    }

    public function test_aprueba_un_envio_completo_y_sin_observaciones(): void
    {
        $this->archivo($this->serieA);
        $this->archivo($this->serieBS);

        $this->aprobar();

        $this->assertSame(Envio::APROBADO, $this->envio->fresh()->estado);
    }

    public function test_no_aprueba_con_observaciones_abiertas(): void
    {
        $this->archivo($this->serieA);
        $this->archivo($this->serieBS);
        app(ObservacionService::class)->registrar($this->envio, $this->revisor, 'Falta la columna 12');

        try {
            $this->aprobar();
            $this->fail('Debería rechazar por observaciones');
        } catch (EnvioInvalidoException $e) {
            $this->assertSame('APP-ENV-009', $e->codigo);
        }

        $this->assertSame(Envio::EN_REVISION, $this->envio->fresh()->estado);
    }

    public function test_no_aprueba_con_archivos_bloqueados(): void
    {
        $this->archivo($this->serieA, EnvioArchivo::CON_ERRORES);
        $this->archivo($this->serieBS);

        try {
            $this->aprobar();
            $this->fail('Debería rechazar por bloqueantes');
        } catch (EnvioInvalidoException $e) {
            $this->assertSame('APP-ENV-010', $e->codigo);
        }
    }

    public function test_no_aprueba_si_falta_una_serie_exigida(): void
    {
        $this->archivo($this->serieA);

        try {
            $this->aprobar();
            $this->fail('Debería rechazar por incompleto');
        } catch (EnvioInvalidoException $e) {
            $this->assertSame('APP-ENV-011', $e->codigo);
        }
    }

    /**
     * El fallo que motivó este test: la aprobación no filtraba la vigencia de
     * la matriz. Una serie con `vigente_hasta` terminado dejaba de exigirse en
     * V11 y desaparecía de la matriz de completitud, pero seguía bloqueando la
     * aprobación: el envío quedaba imposible de aprobar sin que nadie pudiera
     * hacer nada, porque el encargado tampoco podía subir esa serie.
     */
    public function test_una_serie_con_vigencia_terminada_no_bloquea_la_aprobacion(): void
    {
        // La serie BS dejó de exigirse antes del período 9/2026 del envío.
        $this->envio->establecimiento->series()->updateExistingPivot(
            $this->serieBS->id,
            ['vigente_hasta' => '2026-08-31']
        );

        $this->archivo($this->serieA);

        $this->aprobar();

        $this->assertSame(Envio::APROBADO, $this->envio->fresh()->estado);
    }

    public function test_una_serie_vigente_sigue_bloqueando_la_aprobacion(): void
    {
        // La misma serie, pero con vigencia hasta el fin del período: se exige.
        $this->envio->establecimiento->series()->updateExistingPivot(
            $this->serieBS->id,
            ['vigente_hasta' => '2026-09-30']
        );

        $this->archivo($this->serieA);

        try {
            $this->aprobar();
            $this->fail('Debería rechazar por incompleto');
        } catch (EnvioInvalidoException $e) {
            $this->assertSame('APP-ENV-011', $e->codigo);
        }
    }

    public function test_no_aprueba_si_el_envio_no_esta_en_revision(): void
    {
        $this->archivo($this->serieA);
        $this->archivo($this->serieBS);
        $this->envio->update(['estado' => Envio::RECIBIDO]);

        $this->expectException(EnvioInvalidoException::class);

        $this->aprobar();
    }

    public function test_la_aprobacion_queda_en_el_historial_con_su_actor(): void
    {
        $this->archivo($this->serieA);
        $this->archivo($this->serieBS);

        $this->aprobar();

        $this->assertDatabaseHas('envio_transiciones', [
            'envio_id' => $this->envio->id,
            'estado_nuevo' => 'aprobado',
            'actor_id' => $this->revisor->id,
        ]);
    }

    public function test_la_pantalla_muestra_el_motivo_del_rechazo(): void
    {
        $this->archivo($this->serieA);

        $this->actingAs($this->revisor)
            ->post("/revision/{$this->envio->id}/aprobar")
            ->assertSessionHasErrors('aprobar');
    }

    /*
     * Los dos caminos de aprobación.
     *
     * `RevisionController::aprobar()` siempre pasó por `aprobar()` y sus
     * guardas. `EnvioController::transicion()` llamaba a `transicionar()`, que
     * solo mira la tabla PERMITIDAS: el envío se aprobaba desde el detalle con
     * observaciones abiertas y bloqueantes. Los tres tests de abajo fijan que
     * las dos rutas apliquen el mismo control.
     */

    public function test_la_ruta_de_transicion_no_aprueba_con_observaciones_abiertas(): void
    {
        $this->archivo($this->serieA);
        $this->archivo($this->serieBS);

        // Una observación sobre el envío completo es la guarda APP-ENV-009.
        app(ObservacionService::class)->registrar($this->envio, $this->revisor, 'Falta la columna 12');

        $this->actingAs($this->revisor)
            ->post(route('envios.transicion', $this->envio), ['accion' => 'aprobar'])
            ->assertSessionHasErrors('transicion');

        $error = session('errors')->get('transicion')[0];

        $this->assertStringContainsString('observación', $error);
        $this->assertSame(Envio::EN_REVISION, $this->envio->fresh()->estado);
    }

    public function test_las_dos_rutas_de_aprobacion_aplican_las_mismas_guardas(): void
    {
        $this->archivo($this->serieA);
        $this->archivo($this->serieBS);
        app(ObservacionService::class)->registrar($this->envio, $this->revisor, 'Falta la columna 12');

        // Ruta del detalle del envío.
        $this->actingAs($this->revisor)
            ->post(route('envios.transicion', $this->envio), ['accion' => 'aprobar'])
            ->assertSessionHasErrors('transicion');

        // Ruta de la bandeja de revisión.
        $this->actingAs($this->revisor)
            ->post(route('revision.aprobar', $this->envio))
            ->assertSessionHasErrors('aprobar');

        // Ninguna de las dos movió el envío.
        $this->assertSame(Envio::EN_REVISION, $this->envio->fresh()->estado);

        $this->assertDatabaseMissing('envio_transiciones', [
            'envio_id' => $this->envio->id,
            'estado_nuevo' => Envio::APROBADO,
        ]);
    }

    public function test_la_ruta_de_transicion_no_aprueba_con_archivos_bloqueados(): void
    {
        $this->archivo($this->serieA, EnvioArchivo::CON_ERRORES);
        $this->archivo($this->serieBS);

        $this->actingAs($this->revisor)
            ->post(route('envios.transicion', $this->envio), ['accion' => 'aprobar'])
            ->assertSessionHasErrors('transicion');

        $error = session('errors')->get('transicion')[0];

        $this->assertStringContainsString('bloqueante', $error);
        $this->assertSame(Envio::EN_REVISION, $this->envio->fresh()->estado);
    }
}
