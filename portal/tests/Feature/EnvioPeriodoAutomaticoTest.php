<?php

namespace Tests\Feature;

use App\Models\Envio;
use App\Models\Establecimiento;
use App\Models\Periodo;
use App\Models\User;
use Database\Seeders\FeriadosSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * El alta de un envío no depende de que alguien cree el período (RF-046.1).
 *
 * Antes el formulario ofrecía sólo períodos ya creados. Si nadie había pulsado
 * «Calendario → Aplicar», la lista llegaba vacía y el botón quedaba
 * deshabilitado sin explicación. Ahora se elige año y mes y el período se crea
 * solo, con su fecha calculada.
 */
class EnvioPeriodoAutomaticoTest extends TestCase
{
    use RefreshDatabase;

    private Establecimiento $establecimiento;
    private User $encargado;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(FeriadosSeeder::class);

        $this->establecimiento = Establecimiento::create([
            'codigo' => '123100', 'nombre' => 'Hospital Base', 'comuna' => 'Osorno',
        ]);

        $this->encargado = User::factory()->create(['activo' => true]);
        $this->encargado->assignRole('encargado');
        $this->encargado->establecimientos()->attach($this->establecimiento->id);
    }

    public function test_el_formulario_ofrece_anio_y_mes_sin_periodos_creados(): void
    {
        $this->assertSame(0, Periodo::count());

        $respuesta = $this->actingAs($this->encargado)->get('/envios');

        $respuesta->assertOk();
        $respuesta->assertSee('Nuevo envío', false);
        $respuesta->assertSee('name="mes"', false);
        $respuesta->assertSee('name="anio"', false);
        // Ya no hay lista de períodos ni botón deshabilitado por falta de ellos.
        $respuesta->assertDontSee('No hay períodos abiertos', false);
    }

    /** El caso central: se crea el envío de un mes que no tenía período. */
    public function test_crear_un_envio_de_un_mes_sin_periodo_crea_el_periodo(): void
    {
        $this->actingAs($this->encargado)
            ->post('/envios', [
                'establecimiento_id' => $this->establecimiento->id,
                'anio'               => 2026,
                'mes'                => 9,
            ])
            ->assertRedirect();

        $periodo = Periodo::where('anio', 2026)->where('mes', 9)->first();

        $this->assertNotNull($periodo, 'El período se crea solo.');
        $this->assertSame(Periodo::ABIERTO, $periodo->estado);
        // 5.º día hábil de octubre de 2026, con los feriados cargados.
        $this->assertSame('2026-10-07', $periodo->fecha_limite->toDateString());

        $envio = Envio::first();
        $this->assertSame('2026-10-07', $envio->fecha_limite->toDateString(), 'La fecha del período se copia al envío.');
    }

    /** El formato viejo `periodo=YYYY-M` se sigue aceptando. */
    public function test_acepta_el_formato_viejo_de_periodo(): void
    {
        $this->actingAs($this->encargado)
            ->post('/envios', [
                'establecimiento_id' => $this->establecimiento->id,
                'periodo'            => '2026-9',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('envios', ['anio' => 2026, 'mes' => 9]);
    }

    public function test_rechaza_un_mes_fuera_de_rango(): void
    {
        $this->actingAs($this->encargado)
            ->post('/envios', [
                'establecimiento_id' => $this->establecimiento->id,
                'anio'               => 2026,
                'mes'                => 13,
            ])
            ->assertSessionHasErrors('mes');

        $this->assertSame(0, Envio::count());
    }

    public function test_rechaza_un_anio_fuera_de_rango(): void
    {
        $this->actingAs($this->encargado)
            ->post('/envios', [
                'establecimiento_id' => $this->establecimiento->id,
                'anio'               => 1999,
                'mes'                => 9,
            ])
            ->assertSessionHasErrors('anio');

        $this->assertSame(0, Envio::count());
    }

    /** Un período cerrado sigue exigiendo apertura: lo automático es el período, no la excepción. */
    public function test_un_periodo_cerrado_sigue_rechazando_sin_apertura(): void
    {
        Periodo::create([
            'anio' => 2026, 'mes' => 9, 'estado' => Periodo::CERRADO, 'fecha_limite' => '2026-10-07',
        ]);

        $this->actingAs($this->encargado)
            ->post('/envios', [
                'establecimiento_id' => $this->establecimiento->id,
                'anio'               => 2026,
                'mes'                => 9,
            ])
            ->assertSessionHasErrors('envio');

        $this->assertSame(0, Envio::count());
    }

    public function test_un_envio_duplicado_sigue_rechazandose(): void
    {
        Periodo::create(['anio' => 2026, 'mes' => 9, 'estado' => Periodo::ABIERTO, 'fecha_limite' => '2026-10-07']);

        $this->actingAs($this->encargado)->post('/envios', [
            'establecimiento_id' => $this->establecimiento->id,
            'anio'               => 2026,
            'mes'                => 9,
        ]);

        $this->actingAs($this->encargado)
            ->post('/envios', [
                'establecimiento_id' => $this->establecimiento->id,
                'anio'               => 2026,
                'mes'                => 9,
            ])
            ->assertSessionHasErrors('envio');

        $this->assertSame(1, Envio::count());
    }

    /** Crear el período por la vía del envío no pisa uno que ya exista. */
    public function test_no_recrea_un_periodo_existente(): void
    {
        $existente = Periodo::create([
            'anio' => 2026, 'mes' => 9, 'estado' => Periodo::EN_REVISION,
            'fecha_limite' => '2026-10-07',
        ]);

        $this->actingAs($this->encargado)->post('/envios', [
            'establecimiento_id' => $this->establecimiento->id,
            'anio'               => 2026,
            'mes'                => 9,
        ]);

        $this->assertSame(1, Periodo::count());
        $this->assertSame(Periodo::EN_REVISION, $existente->fresh()->estado, 'No se toca el período que ya estaba.');
    }
}
