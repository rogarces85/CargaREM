<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Plantilla;
use App\Models\PlantillaHoja;
use App\Models\Serie;
use App\Models\User;
use App\Services\PlantillaService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Versiones de plantilla por tramos (RF-012).
 *
 * Lo que importa aquí: un cambio de versión es **una** operación desde un mes
 * hasta diciembre, no doce ediciones a mano. Y lo que ya existe no se pisa por
 * accidente.
 */
class PlantillaVersionesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Serie $serieA;

    private Serie $serieP;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->admin = User::factory()->create(['activo' => true]);
        $this->admin->assignRole('admin');

        $this->serieA = Serie::create(['codigo' => 'A', 'nombre' => 'SERIE A', 'orden' => 1]);
        $this->serieP = Serie::create(['codigo' => 'P', 'nombre' => 'SERIE P', 'orden' => 2]);
    }

    private function plantilla(Serie $serie, int $mes, string $version = 'Version 1.1', int $anio = 2026): Plantilla
    {
        return Plantilla::create([
            'anio' => $anio, 'mes' => $mes, 'serie_id' => $serie->id,
            'serie_excel' => $serie->codigo, 'serie_interna' => $serie->codigo.'1', 'version' => $version,
        ]);
    }

    private function datos(array $extra = []): array
    {
        return array_merge([
            'anio' => 2026,
            'serie_id' => $this->serieA->id,
            'desde_mes' => 9,
            'serie_excel' => 'A',
            'serie_interna' => 'A1',
            'version' => 'Version 1.3',
            'hojas' => "A01|A3:L35\nNOMBRE|A1:H17",
        ], $extra);
    }

    // ─── El cambio masivo ─────────────────────────────────────────────────

    public function test_un_cambio_de_version_cubre_desde_el_mes_hasta_diciembre(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.plantillas.aplicar'), $this->datos())
            ->assertRedirect(route('admin.plantillas.index', ['anio' => 2026]));

        // Septiembre a diciembre: 4 filas, ninguna antes.
        $this->assertSame(4, Plantilla::where('anio', 2026)->count());

        foreach ([9, 10, 11, 12] as $mes) {
            $this->assertDatabaseHas('plantillas', [
                'anio' => 2026, 'mes' => $mes, 'serie_id' => $this->serieA->id, 'version' => 'Version 1.3',
            ]);
        }

        $this->assertDatabaseMissing('plantillas', ['anio' => 2026, 'mes' => 8]);
    }

    public function test_el_cambio_aplica_las_hojas_del_par_anio_serie(): void
    {
        $this->actingAs($this->admin)->post(route('admin.plantillas.aplicar'), $this->datos());

        $this->assertSame(2, PlantillaHoja::where('anio', 2026)->where('serie_interna', 'A1')->count());
        $this->assertDatabaseHas('plantilla_hojas', ['hoja' => 'A01', 'rango' => 'A3:L35']);
    }

    public function test_un_cambio_no_toca_otras_series_ni_otros_anios(): void
    {
        $this->plantilla($this->serieP, 9, 'Version 1.1');
        $this->plantilla($this->serieA, 9, 'Version 1.1', 2025);

        $this->actingAs($this->admin)->post(route('admin.plantillas.aplicar'), $this->datos());

        // La P no se tocó.
        $this->assertSame('Version 1.1', Plantilla::where('serie_id', $this->serieP->id)->first()->version);
        // El año anterior de la A tampoco.
        $this->assertSame('Version 1.1', Plantilla::where('anio', 2025)->first()->version);
    }

    /**
     * Un mes que ya tiene una versión **anterior** dentro del rango se
     * reemplaza: es justo lo que el admin quiere cambiar. Solo se respeta una
     * versión distinta **posterior** al mes de inicio, que es un cambio
     * deliberado de otra persona.
     */
    public function test_actualiza_las_filas_que_ya_existian_en_el_rango(): void
    {
        // Octubre está dentro del rango (desde septiembre) con una versión
        // vieja: la 1.1 que se estaba usando. Se reemplaza por la nueva.
        $this->plantilla($this->serieA, 10, 'Version 1.1');

        $this->actingAs($this->admin)->post(route('admin.plantillas.aplicar'), $this->datos([
            'desde_mes' => 10,
            'version' => 'Version 1.3',
        ]));

        $this->assertSame(1, Plantilla::where('anio', 2026)->where('mes', 10)->count());
        $this->assertSame('Version 1.3', Plantilla::where('anio', 2026)->where('mes', 10)->first()->version);
    }

    /** Septiembre es el mes de inicio: siempre se aplica, aunque ya tenga otra versión. */
    public function test_el_mes_de_inicio_se_aplica_aunque_tenga_otra_version(): void
    {
        $this->plantilla($this->serieA, 9, 'Version 1.1');

        $this->actingAs($this->admin)->post(route('admin.plantillas.aplicar'), $this->datos());

        $this->assertSame('Version 1.3', Plantilla::where('anio', 2026)->where('mes', 9)->first()->version);
    }

    /** Un cambio posterior deliberado no se pisa: se respeta y se avisa. */
    public function test_respeta_un_cambio_posterior_que_ya_existe(): void
    {
        // Noviembre ya tiene una versión distinta, puesta a propósito.
        $this->plantilla($this->serieA, 11, 'Version 2.0');

        $this->actingAs($this->admin)
            ->post(route('admin.plantillas.aplicar'), $this->datos())
            ->assertSessionHas('ok');

        $this->assertSame('Version 2.0', Plantilla::where('anio', 2026)->where('mes', 11)->first()->version,
            'El cambio posterior de noviembre se respeta.');
        $this->assertSame('Version 1.3', Plantilla::where('anio', 2026)->where('mes', 9)->first()->version);
    }

    public function test_el_aviso_dice_cuantos_meses_toco(): void
    {
        $this->plantilla($this->serieA, 9, 'Version 1.1');

        $respuesta = $this->actingAs($this->admin)->post(route('admin.plantillas.aplicar'), $this->datos());

        $mensaje = $respuesta->getSession()->get('ok');

        $this->assertStringContainsString('Version 1.3', $mensaje);
        $this->assertStringContainsString('Se crearon', $mensaje);
        $this->assertStringContainsString('se actualizaron', $mensaje);
    }

    // ─── El tramo con fin ────────────────────────────────────────────────

    /**
     * «De marzo a abril la v1.2» toca esos dos meses y nada más.
     *
     * Es lo que faltaba: antes, pedir marzo arrastraba el año entero hasta
     * diciembre y mayo quedaba con la versión nueva aunque su versión anterior
     * siguiera vigente.
     */
    public function test_un_tramo_con_fin_solo_toca_su_rango(): void
    {
        $this->plantilla($this->serieA, 5, 'Version 1.1');

        $this->actingAs($this->admin)
            ->post(route('admin.plantillas.aplicar'), $this->datos([
                'desde_mes' => 3,
                'hasta_mes' => 4,
                'version' => 'Version 1.2',
            ]))
            ->assertRedirect(route('admin.plantillas.index', ['anio' => 2026]));

        // Marzo y abril, y la de mayo que ya estaba: tres filas en total.
        $this->assertSame(3, Plantilla::where('anio', 2026)->count());

        foreach ([3, 4] as $mes) {
            $this->assertDatabaseHas('plantillas', [
                'anio' => 2026, 'mes' => $mes, 'serie_id' => $this->serieA->id, 'version' => 'Version 1.2',
            ]);
        }

        $this->assertSame('Version 1.1', Plantilla::where('anio', 2026)->where('mes', 5)->first()->version,
            'Mayo quedó fuera del tramo y conserva su versión anterior.');

        // Ni junio ni nada después del fin del tramo.
        $this->assertDatabaseMissing('plantillas', ['anio' => 2026, 'mes' => 6]);
        $this->assertSame(2, Plantilla::where('anio', 2026)->where('version', 'Version 1.2')->count());
    }

    /** Un tramo de un solo mes: desde y hasta el mismo. */
    public function test_un_tramo_de_un_solo_mes(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.plantillas.aplicar'), $this->datos([
                'desde_mes' => 5,
                'hasta_mes' => 5,
                'version' => 'Version 1.2',
            ]));

        $this->assertSame(1, Plantilla::where('anio', 2026)->count());
        $this->assertDatabaseHas('plantillas', ['anio' => 2026, 'mes' => 5, 'version' => 'Version 1.2']);
        $this->assertDatabaseMissing('plantillas', ['anio' => 2026, 'mes' => 4]);
        $this->assertDatabaseMissing('plantillas', ['anio' => 2026, 'mes' => 6]);
    }

    /** Sin `hasta_mes` el cambio llega a diciembre, como siempre. */
    public function test_sin_hasta_mes_se_aplica_hasta_diciembre(): void
    {
        $datos = $this->datos(['desde_mes' => 9]);
        unset($datos['hasta_mes']);

        $this->actingAs($this->admin)->post(route('admin.plantillas.aplicar'), $datos);

        $this->assertSame(4, Plantilla::where('anio', 2026)->count());
        $this->assertSame('Version 1.3', Plantilla::where('anio', 2026)->where('mes', 12)->first()->version);
    }

    /** Un mes final anterior al inicial no es un tramo: se rechaza. */
    public function test_hasta_mes_anterior_a_desde_mes_se_rechaza(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.plantillas.aplicar'), $this->datos([
                'desde_mes' => 9,
                'hasta_mes' => 4,
            ]))
            ->assertSessionHasErrors('hasta_mes');

        $this->assertSame(0, Plantilla::count());
    }

    /**
     * Este test congela el arreglo del contador.
     *
     * `cambiarVersion()` recalculaba el conteo **después** de escribir, así que
     * contaba como «ya existentes» las filas que acababa de crear y el
     * administrador veía «0 creadas» tras crear cuatro. Con el segundo POST se
     * comprueba el otro lado: lo que ahora sí existe se informa como
     * actualizado.
     *
     * Prueba de utilidad: al devolver el conteo al cálculo posterior a la
     * escritura (`planificar(..., soloConteo: true)`), la primera aserción
     * falla con «Se crearon 0».
     */
    public function test_el_flash_informa_cuantas_filas_se_crearon(): void
    {
        $primera = $this->actingAs($this->admin)
            ->post(route('admin.plantillas.aplicar'), $this->datos(['desde_mes' => 9, 'version' => 'Version 1.3']));

        $mensaje = (string) $primera->getSession()->get('ok');

        $this->assertStringContainsString('Se crearon 4 fila(s)', $mensaje,
            'Un año vacío debe informar las cuatro filas creadas, no cero.');
        $this->assertStringContainsString('se actualizaron 0', $mensaje);

        // La misma operación, otra vez: ya no crea nada, actualiza las cuatro.
        $segunda = $this->actingAs($this->admin)
            ->post(route('admin.plantillas.aplicar'), $this->datos(['desde_mes' => 9, 'version' => 'Version 1.3']));

        $mensaje = (string) $segunda->getSession()->get('ok');

        $this->assertStringContainsString('Se crearon 0 fila(s)', $mensaje);
        $this->assertStringContainsString('se actualizaron 4', $mensaje);
        $this->assertSame(4, Plantilla::where('anio', 2026)->count(), 'Aplicar dos veces no duplica filas.');
    }

    // ─── Previsualización ────────────────────────────────────────────────

    public function test_la_previsualizacion_cuenta_lo_que_falta_sin_escribir(): void
    {
        $this->plantilla($this->serieA, 9, 'Version 1.1');
        $this->plantilla($this->serieA, 10, 'Version 1.1');

        $this->actingAs($this->admin)
            ->get(route('admin.plantillas.cambiar', ['anio' => 2026, 'serie_id' => $this->serieA->id, 'desde_mes' => 9]))
            ->assertOk();

        // La previsualización no debe haber creado nada.
        $this->assertSame(2, Plantilla::where('anio', 2026)->count());
    }

    /**
     * El aviso de solapamiento aparece **antes** de aplicar.
     *
     * `previsualizar()` pasaba `null` como datos a `planificar()`, así que no
     * había versión pedida contra la cual comparar y `respeta` salía siempre
     * vacío: el administrador se enteraba de que noviembre se respetaba
     * después de confirmar, no en la pantalla que se lo advierte.
     *
     * Prueba de utilidad: al volver a llamar a `previsualizar()` sin la versión
     * del formulario, la aserción del aviso falla.
     */
    public function test_la_previsualizacion_avisa_que_meses_se_van_a_respetar(): void
    {
        // Noviembre ya tiene otra versión, puesta a propósito.
        $this->plantilla($this->serieA, 11, 'Version 2.0');

        $html = $this->actingAs($this->admin)
            ->get(route('admin.plantillas.cambiar', [
                'anio' => 2026,
                'serie_id' => $this->serieA->id,
                'desde_mes' => 9,
                'version' => 'Version 1.3',
            ]))
            ->assertOk()
            ->getContent();

        // El aviso, y su contenido: noviembre. Se mira el bloque del aviso y no
        // la página entera, porque todos los meses aparecen en los desplegables.
        $this->assertMatchesRegularExpression(
            '/Se respetan los cambios posteriores de:(.{0,400})/s',
            $html,
            'La previsualización no avisa de los meses que se respetan',
        );

        preg_match('/Se respetan los cambios posteriores de:(.{0,400})/s', $html, $bloque);

        $this->assertStringContainsString('noviembre', $bloque[1] ?? '',
            'El aviso no nombra el mes que se va a respetar.');

        // Y sigue sin escribir nada.
        $this->assertSame(1, Plantilla::where('anio', 2026)->count());
    }

    /** La previsualización también acota el tramo cuando se pide un fin. */
    public function test_la_previsualizacion_respeta_el_fin_del_tramo(): void
    {
        $html = $this->actingAs($this->admin)
            ->get(route('admin.plantillas.cambiar', [
                'anio' => 2026,
                'serie_id' => $this->serieA->id,
                'desde_mes' => 3,
                'hasta_mes' => 4,
            ]))
            ->assertOk()
            ->assertSee('Hasta el mes')
            ->getContent();

        // El tramo que anuncia es marzo–abril, y los meses cubiertos son esos
        // dos: mayo no aparece en la lista. Se acota al párrafo «Cubre:» porque
        // los doce meses están en los desplegables del formulario.
        preg_match('/Cubre:(.*?)<\/p>/s', $html, $cubre);

        $this->assertNotSame('', $cubre[1] ?? '', 'La previsualización no lista los meses que cubre');

        $this->assertStringContainsString('marzo', $cubre[1]);
        $this->assertStringContainsString('abril', $cubre[1]);
        $this->assertStringNotContainsString('mayo', $cubre[1], 'Mayo quedó fuera del tramo.');
    }

    // ─── Tramos ──────────────────────────────────────────────────────────

    public function test_los_tramos_agrupan_meses_consecutivos_con_la_misma_version(): void
    {
        // ene–mar 1.1, abr–dic 1.2: dos tramos.
        foreach (range(1, 3) as $mes) {
            $this->plantilla($this->serieA, $mes, 'Version 1.1');
        }
        foreach (range(4, 12) as $mes) {
            $this->plantilla($this->serieA, $mes, 'Version 1.2');
        }

        $segmentos = app(PlantillaService::class)->segmentos(2026);
        $grupo = collect($segmentos)->firstWhere('serie.id', $this->serieA->id);

        $this->assertCount(2, $grupo['tramos']);
        $this->assertSame(1, $grupo['tramos'][0]['desde']);
        $this->assertSame(3, $grupo['tramos'][0]['hasta']);
        $this->assertSame('Version 1.1', $grupo['tramos'][0]['version']);
        $this->assertSame(4, $grupo['tramos'][1]['desde']);
        $this->assertSame(12, $grupo['tramos'][1]['hasta']);
        $this->assertSame([], $grupo['mesesSinPlantilla']);
    }

    /** Un salto de meses no se une: son dos tramos. */
    public function test_un_hueco_de_meses_separa_dos_tramos(): void
    {
        $this->plantilla($this->serieA, 1, 'Version 1.1');
        $this->plantilla($this->serieA, 5, 'Version 1.1');

        $segmentos = app(PlantillaService::class)->segmentos(2026);
        $grupo = collect($segmentos)->firstWhere('serie.id', $this->serieA->id);

        $this->assertCount(2, $grupo['tramos'], 'Enero y mayo no son consecutivos.');
        $this->assertSame([2, 3, 4], array_slice($grupo['mesesSinPlantilla'], 0, 3));
    }

    /** Las series sin plantillas también aparecen, para ver que faltan. */
    public function test_una_serie_sin_plantillas_aparece_vacia(): void
    {
        $segmentos = app(PlantillaService::class)->segmentos(2026);
        $grupo = collect($segmentos)->firstWhere('serie.id', $this->serieA->id);

        $this->assertCount(0, $grupo['tramos']);
        $this->assertCount(12, $grupo['mesesSinPlantilla']);
    }

    // ─── Pantalla ────────────────────────────────────────────────────────

    public function test_la_linea_de_tiempo_muestra_los_tramos(): void
    {
        $this->plantilla($this->serieA, 1, 'Version 1.1');

        $this->actingAs($this->admin)
            ->get(route('admin.plantillas.index', ['anio' => 2026]))
            ->assertOk()
            ->assertSee('Version 1.1')
            ->assertSee('SERIE A');
    }

    public function test_el_formulario_de_cambio_se_abre(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.plantillas.cambiar', ['anio' => 2026]))
            ->assertOk()
            ->assertSee('Cambiar versión')
            ->assertSee('Desde el mes');
    }

    public function test_un_encargado_no_cambia_versiones(): void
    {
        $encargado = User::factory()->create(['activo' => true]);
        $encargado->assignRole('encargado');

        $this->actingAs($encargado)
            ->post(route('admin.plantillas.aplicar'), $this->datos())
            ->assertForbidden();

        $this->assertSame(0, Plantilla::count());
    }

    public function test_rechaza_un_mes_de_inicio_invalido(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.plantillas.aplicar'), $this->datos(['desde_mes' => 13]))
            ->assertSessionHasErrors('desde_mes');

        $this->assertSame(0, Plantilla::count());
    }
}
