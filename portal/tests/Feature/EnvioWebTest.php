<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\EnvioInvalidoException;
use App\Exceptions\ValidacionOcupadaException;
use App\Models\Envio;
use App\Models\Establecimiento;
use App\Models\Periodo;
use App\Models\Plantilla;
use App\Models\Serie;
use App\Models\User;
use App\Services\EnvioService;
use App\Services\EstadoEnvioService;
use App\Validacion\ValidadorArchivo;
use Carbon\Carbon;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Pantallas del flujo de envío (T-F2-10, T-F2-11) y descarga del reporte
 * (T-F2-09).
 */
class EnvioWebTest extends TestCase
{
    use RefreshDatabase;

    private Establecimiento $establecimiento;

    private User $encargado;

    private User $revisor;

    private Serie $serie;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Storage::fake('local');

        $this->establecimiento = Establecimiento::create([
            'codigo' => '123100', 'nombre' => 'Hospital Base', 'id_comuna' => 10301,
            'servicio_id' => $this->servicioBase()->id,
        ]);
        Periodo::create(['anio' => 2026, 'mes' => 9, 'estado' => Periodo::ABIERTO]);

        $this->encargado = User::factory()->create(['activo' => true]);
        $this->encargado->assignRole('encargado');
        $this->encargado->establecimientos()->attach($this->establecimiento->id);

        $this->revisor = User::factory()->create(['activo' => true]);
        $this->revisor->assignRole('revisor');
        $this->revisor->establecimientos()->attach($this->establecimiento->id);

        $this->serie = Serie::create(['codigo' => 'A', 'nombre' => 'SERIE A']);
        $this->establecimiento->series()->attach($this->serie->id, ['obligatoria' => true]);

        /*
         * El período gestionado tiene plantilla.
         *
         * Desde que ENV-014 bloquea desde `rem.anio_minimo`, un envío de 2026
         * sin plantilla deja el archivo en `con_errores` y ya no se puede
         * enviar a revisión. Esta suite prueba el flujo HTTP, no la falta de
         * catálogo (eso lo cubre ValidadorV345Test).
         */
        Plantilla::create([
            'anio' => 2026, 'mes' => 9, 'serie_id' => $this->serie->id,
            'serie_excel' => 'SERIE A', 'serie_interna' => 'SERIE A1',
            'version' => '1.2',
        ]);
    }

    private function excel(string $nombre = '123100A09.xlsx'): UploadedFile
    {
        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('NOMBRE');
        foreach ([
            // Hoja NOMBRE completa: sin comuna, director y jefe, V2 bloquea
            // con ENV-033/034/035 y el envío no llegaría a «validado».
            'C2' => '1', 'D2' => '0', 'E2' => '3', 'F2' => '0', 'G2' => '1',
            'C3' => '123100', 'C6' => '09', 'B7' => '2026', 'B17' => 'SERIE A', 'A9' => 'Version 1.2',
            'B11' => 'JULIO CESAR VARGAS GONZALEZ',
            'B12' => 'FELIPE SEBASTIÁN MARTÍNEZ MATURANA',
        ] as $c => $v) {
            $hoja->setCellValue($c, $v);
        }

        $tmp = tempnam(sys_get_temp_dir(), 'web').'.xlsx';
        (new Xlsx($libro))->save($tmp);
        $libro->disconnectWorksheets();

        return UploadedFile::fake()->createWithContent($nombre, file_get_contents($tmp));
    }

    public function test_el_encargado_ve_su_tablero(): void
    {
        $this->actingAs($this->encargado)
            ->get('/envios')
            ->assertOk()
            ->assertSee('Nuevo envío');
    }

    public function test_el_revisor_ve_los_envios_de_su_servicio(): void
    {
        app(EnvioService::class)->crear($this->establecimiento, 2026, 9, $this->encargado);

        $this->actingAs($this->revisor)
            ->get('/envios')
            ->assertOk()
            ->assertSee('123100');
    }

    public function test_crea_un_envio_desde_el_formulario(): void
    {
        $this->actingAs($this->encargado)
            ->post('/envios', [
                'establecimiento_id' => $this->establecimiento->id,
                'periodo' => '2026-9',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('envios', [
            'establecimiento_id' => $this->establecimiento->id,
            'anio' => 2026,
            'mes' => 9,
            'estado' => 'recibido',
        ]);
    }

    public function test_el_detalle_muestra_las_series_exigidas(): void
    {
        $envio = app(EnvioService::class)->crear($this->establecimiento, 2026, 9, $this->encargado);

        $this->actingAs($this->encargado)
            ->get("/envios/{$envio->id}")
            ->assertOk()
            ->assertSee('SERIE A')
            // La etiqueta del estado se unificó con el resto del vocabulario:
            // «Aprobado», «Observado», «Sin archivo» van con mayúscula inicial.
            ->assertSee('Sin archivo');
    }

    /**
     * La tabla «Series del período» se armaba con las series sin mirar la
     * vigencia: ofrecía como pendiente una serie que la matriz ya no exigía y
     * que V11 ya no reclamaba.
     *
     * El desplegable de subida sí lista todas las series activas, y eso es
     * deliberado: permite subir una serie que la matriz no exige. Lo que no
     * puede aparecer como exigida es la que venció.
     *
     * «Hoy» se fija el 15-08-2026: la serie vence el 31-08, así que con `now()`
     * todavía estaría vigente y la tabla la mostraría. Con el cierre del
     * período (30-09) no.
     */
    public function test_la_tabla_de_series_no_muestra_una_serie_con_vigencia_terminada(): void
    {
        $this->travelTo(Carbon::parse('2026-08-15'));

        $serieBS = Serie::create(['codigo' => 'BS', 'nombre' => 'SERIE BS', 'orden' => 2]);

        $this->establecimiento->series()->attach($serieBS->id, [
            'obligatoria' => true,
            'vigente_hasta' => '2026-08-31',
        ]);

        $envio = app(EnvioService::class)->crear($this->establecimiento, 2026, 9, $this->encargado);

        // El contador de la cabecera es el que manda: una sola serie exigida.
        $this->actingAs($this->encargado)
            ->get("/envios/{$envio->id}")
            ->assertOk()
            ->assertSee('Series exigidas')
            ->assertViewHas('exigidas', fn ($exigidas) => $exigidas->pluck('codigo')->all() === ['A']);

        $this->travelBack();
    }

    public function test_la_tabla_de_series_muestra_una_serie_vigente_hasta_el_cierre_del_periodo(): void
    {
        $serieBS = Serie::create(['codigo' => 'BS', 'nombre' => 'SERIE BS', 'orden' => 2]);

        // Vigente justo hasta el último día del período del envío (9/2026).
        $this->establecimiento->series()->attach($serieBS->id, [
            'obligatoria' => true,
            'vigente_hasta' => '2026-09-30',
        ]);

        $envio = app(EnvioService::class)->crear($this->establecimiento, 2026, 9, $this->encargado);

        $this->actingAs($this->encargado)
            ->get("/envios/{$envio->id}")
            ->assertOk()
            ->assertViewHas('exigidas', fn ($exigidas) => $exigidas->pluck('codigo')->all() === ['A', 'BS']);
    }

    public function test_sube_un_archivo_y_lo_valida(): void
    {
        $envio = app(EnvioService::class)->crear($this->establecimiento, 2026, 9, $this->encargado);

        $this->actingAs($this->encargado)
            ->post("/envios/{$envio->id}/archivos", [
                'serie_id' => $this->serie->id,
                'archivo' => $this->excel(),
            ])
            ->assertRedirect(route('envios.show', $envio));

        $archivo = $envio->archivos()->first();

        $this->assertSame(1, $envio->archivos()->count());
        $this->assertNotNull($archivo->validado_en, 'La subida dispara la validación');
    }

    public function test_un_archivo_invalido_vuelve_con_error(): void
    {
        $envio = app(EnvioService::class)->crear($this->establecimiento, 2026, 9, $this->encargado);

        $this->actingAs($this->encargado)
            ->post("/envios/{$envio->id}/archivos", [
                'serie_id' => $this->serie->id,
                'archivo' => UploadedFile::fake()->createWithContent('notas.xlsx', 'no soy un excel'),
            ])
            ->assertSessionHasErrors('archivo');

        $this->assertSame(0, $envio->archivos()->count());
    }

    public function test_un_archivo_con_bloqueantes_avisa_del_problema(): void
    {
        $envio = app(EnvioService::class)->crear($this->establecimiento, 2026, 9, $this->encargado);

        // El nombre no corresponde al establecimiento del envío: V1 deja un
        // bloqueante. El archivo se guarda, pero el mensaje no puede decir
        // «validado».
        $respuesta = $this->actingAs($this->encargado)
            ->post("/envios/{$envio->id}/archivos", [
                'serie_id' => $this->serie->id,
                'archivo' => $this->excel('999999A09.xlsx'),
            ]);

        $respuesta->assertSessionHasErrors('archivo');
        $this->assertSame(1, $envio->archivos()->count());
        $this->assertSame(Envio::CON_ERRORES, $envio->fresh()->estado);
    }

    /**
     * El semáforo lleno no puede convertirse en un 500 (APP-ENV-008).
     *
     * `subirVersion()` no valida: solo guarda. Quien pide el hueco es
     * `revalidar()` → `ValidadorArchivo` → `BloqueoValidacion::conSlot()`. Si
     * esa llamada queda fuera del `try`, la excepción sube sin capturar y el
     * usuario ve un error del servidor con el archivo ya guardado: el peor
     * desenlace posible, porque la subida se perdió de vista pero ocupó disco.
     */
    public function test_la_tercera_subida_simultanea_no_produce_error_500(): void
    {
        $envio = app(EnvioService::class)->crear($this->establecimiento, 2026, 9, $this->encargado);

        // Se fuerza el caso del semáforo lleno donde de verdad se lanza: en la
        // validación. Ocupar los dos huecos reales obligaría a esperar los 10
        // segundos de `espera_lock_segundos`; este mock reproduce la misma
        // excepción sin dormir la suite.
        $this->mock(ValidadorArchivo::class, function (MockInterface $mock) {
            $mock->shouldReceive('validar')
                ->once()
                ->andThrow(ValidacionOcupadaException::sinSlot(2, 10));
        });

        $respuesta = $this->actingAs($this->encargado)
            ->post("/envios/{$envio->id}/archivos", [
                'serie_id' => $this->serie->id,
                'archivo' => $this->excel(),
            ]);

        // Lo que fallaba: un 500. Ahora es un redirect con el error en sesión.
        $respuesta->assertRedirect();
        $respuesta->assertStatus(302);
        $respuesta->assertSessionHasErrors('archivo');

        $mensaje = (string) session('errors')->first('archivo');

        $this->assertStringContainsString('validaciones en curso', $mensaje);
        $this->assertStringContainsString('quedó guardado', $mensaje);

        // La promesa del mensaje tiene que ser cierta: el archivo está en base.
        $this->assertSame(1, $envio->archivos()->count(), 'La subida no se pierde aunque no haya hueco para validar');
    }

    public function test_descarga_el_archivo_subido(): void
    {
        $envio = app(EnvioService::class)->crear($this->establecimiento, 2026, 9, $this->encargado);
        app(EnvioService::class)->subirVersion($envio, $this->serie, $this->excel(), $this->encargado);
        $archivo = $envio->archivos()->first();

        $this->actingAs($this->encargado)
            ->get("/envios/{$envio->id}/archivos/{$archivo->id}/descargar")
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_no_descarga_el_archivo_de_otro_envio(): void
    {
        $envio = app(EnvioService::class)->crear($this->establecimiento, 2026, 9, $this->encargado);
        app(EnvioService::class)->subirVersion($envio, $this->serie, $this->excel(), $this->encargado);
        $archivo = $envio->archivos()->first();

        Periodo::create(['anio' => 2026, 'mes' => 10, 'estado' => Periodo::ABIERTO]);
        $otro = app(EnvioService::class)->crear($this->establecimiento, 2026, 10, $this->encargado);

        $this->actingAs($this->encargado)
            ->get("/envios/{$otro->id}/archivos/{$archivo->id}/descargar")
            ->assertNotFound();
    }

    public function test_descarga_el_reporte_en_excel(): void
    {
        $envio = app(EnvioService::class)->crear($this->establecimiento, 2026, 9, $this->encargado);
        app(EnvioService::class)->subirVersion($envio, $this->serie, $this->excel(), $this->encargado);

        $respuesta = $this->actingAs($this->encargado)->get("/envios/{$envio->id}/reporte");

        $respuesta->assertOk();
        $this->assertStringContainsString('spreadsheetml', $respuesta->headers->get('content-type'));
        $this->assertStringContainsString('reporte-123100-09-2026.xlsx', $respuesta->headers->get('content-disposition'));
    }

    public function test_un_encargado_ajeno_no_ve_el_envio(): void
    {
        $envio = app(EnvioService::class)->crear($this->establecimiento, 2026, 9, $this->encargado);

        $ajeno = User::factory()->create(['activo' => true]);
        $ajeno->assignRole('encargado');

        $this->actingAs($ajeno)->get("/envios/{$envio->id}")->assertForbidden();
    }

    public function test_el_encargado_envia_a_revision_y_el_revisor_aprueba(): void
    {
        $envio = app(EnvioService::class)->crear($this->establecimiento, 2026, 9, $this->encargado);
        app(EnvioService::class)->subirVersion($envio, $this->serie, $this->excel(), $this->encargado);
        app(EnvioService::class)->revalidar($envio);
        app(EstadoEnvioService::class)->recalcular($envio->fresh());

        $this->actingAs($this->encargado)
            ->post("/envios/{$envio->id}/transicion", ['accion' => 'enviar'])
            ->assertRedirect();

        $this->assertSame(Envio::EN_REVISION, $envio->fresh()->estado);

        $this->actingAs($this->revisor)
            ->post("/envios/{$envio->id}/transicion", ['accion' => 'aprobar'])
            ->assertRedirect();

        $this->assertSame(Envio::APROBADO, $envio->fresh()->estado);
    }

    public function test_un_encargado_no_puede_aprobar(): void
    {
        $envio = app(EnvioService::class)->crear($this->establecimiento, 2026, 9, $this->encargado);
        $envio->update(['estado' => Envio::EN_REVISION]);

        $this->actingAs($this->encargado)
            ->post("/envios/{$envio->id}/transicion", ['accion' => 'aprobar'])
            ->assertForbidden();
    }

    /**
     * RF-046: el Servicio no se hace cargo de los períodos anteriores al año
     * mínimo. El rechazo dice el año desde el que se aceptan envíos: quien
     * carga necesita saber por qué no puede, no solo que no puede.
     */
    public function test_no_se_puede_crear_un_envio_de_un_anio_anterior_al_minimo(): void
    {
        $minimo = (int) config('rem.anio_minimo');

        $respuesta = $this->actingAs($this->encargado)
            ->post('/envios', [
                'establecimiento_id' => $this->establecimiento->id,
                'anio' => $minimo - 1,
                'mes' => 9,
            ])
            ->assertSessionHasErrors('anio');

        $mensaje = (string) session('errors')->first('anio');
        $this->assertStringContainsString((string) $minimo, $mensaje);

        $this->assertSame(0, Envio::count(), 'No se crea ningún envío por debajo del mínimo.');
    }

    /** El año mínimo sí se acepta: el piso no cierra la puerta al primer año válido. */
    public function test_se_puede_crear_un_envio_del_anio_minimo(): void
    {
        $minimo = (int) config('rem.anio_minimo');

        $this->actingAs($this->encargado)
            ->post('/envios', [
                'establecimiento_id' => $this->establecimiento->id,
                'anio' => $minimo,
                'mes' => 9,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('envios', [
            'establecimiento_id' => $this->establecimiento->id,
            'anio' => $minimo,
            'mes' => 9,
        ]);
    }

    /** La guarda del servicio, sin pasar por el formulario (comando, seeder, test). */
    public function test_el_servicio_rechaza_un_periodo_anterior_al_minimo(): void
    {
        $minimo = (int) config('rem.anio_minimo');

        try {
            app(EnvioService::class)->crear($this->establecimiento, $minimo - 1, 9, $this->encargado);
            $this->fail('Debería rechazar el período anterior al año mínimo');
        } catch (EnvioInvalidoException $e) {
            $this->assertSame('APP-ENV-018', $e->codigo);
        }

        $this->assertSame(0, Envio::count());
    }
}
