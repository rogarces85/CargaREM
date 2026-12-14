<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Envio;
use App\Models\EnvioArchivo;
use App\Models\Establecimiento;
use App\Models\Periodo;
use App\Models\Plantilla;
use App\Models\PlantillaHoja;
use App\Models\Serie;
use App\Models\User;
use App\Services\EnvioService;
use App\Validacion\ValidadorArchivo;
use Carbon\Carbon;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * V11 — completitud del envío (T-F2-22).
 */
class ValidadorV11Test extends TestCase
{
    use RefreshDatabase;

    private Envio $envio;

    private Establecimiento $establecimiento;

    private User $usuario;

    private Serie $serieA;

    private Serie $serieBS;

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

        $this->usuario = User::factory()->create(['activo' => true]);
        $this->usuario->assignRole('encargado');
        $this->usuario->establecimientos()->attach($this->establecimiento->id);
        $this->actingAs($this->usuario);

        $this->serieA = Serie::create(['codigo' => 'A', 'nombre' => 'SERIE A']);
        $this->serieBS = Serie::create(['codigo' => 'BS', 'nombre' => 'SERIE BS']);

        // La matriz exige ambas series.
        $this->establecimiento->series()->attach($this->serieA->id, ['obligatoria' => true]);
        $this->establecimiento->series()->attach($this->serieBS->id, ['obligatoria' => true]);

        PlantillaHoja::create(['anio' => 2026, 'serie_interna' => 'SERIE A1', 'hoja' => 'NOMBRE', 'obligatoria' => true]);

        /*
         * El catálogo tiene plantilla para las dos series del período.
         *
         * Hace falta desde que ENV-014 bloquea dentro del alcance gestionado:
         * sin plantilla, V3 corta la cadena y V11 —que es el objeto de esta
         * prueba— nunca corre. La prueba fija la completitud, no la falta de
         * catálogo.
         */
        foreach ([$this->serieA, $this->serieBS] as $serie) {
            Plantilla::create([
                'anio' => 2026, 'mes' => 9, 'serie_id' => $serie->id,
                'serie_excel' => 'SERIE '.$serie->codigo,
                'serie_interna' => $serie->is($this->serieA) ? 'SERIE A1' : 'SERIE BS1',
                'version' => '1.2',
            ]);
        }

        $this->envio = app(EnvioService::class)->crear($this->establecimiento, 2026, 9, $this->usuario);
    }

    private function archivoDe(Serie $serie, string $codigoSerie, ?string $estado = null): EnvioArchivo
    {
        $libro = new Spreadsheet;
        $nombre = $libro->getActiveSheet();
        $nombre->setTitle('NOMBRE');
        foreach ([
            // Hoja NOMBRE completa: sin comuna, director y jefe, V2 bloquea
            // con ENV-033/034/035 y V11 no llegaría a evaluarse.
            'C2' => '1', 'D2' => '0', 'E2' => '3', 'F2' => '0', 'G2' => '1',
            'C3' => '123100', 'C6' => '09', 'B7' => '2026', 'B17' => "SERIE {$codigoSerie}", 'A9' => 'Version 1.2',
            'B11' => 'JULIO CESAR VARGAS GONZALEZ',
            'B12' => 'FELIPE SEBASTIÁN MARTÍNEZ MATURANA',
        ] as $c => $v) {
            $nombre->setCellValue($c, $v);
        }

        $tmp = tempnam(sys_get_temp_dir(), 'rem').'.xlsx';
        (new Xlsx($libro))->save($tmp);
        $libro->disconnectWorksheets();

        $contenido = file_get_contents($tmp);
        $ruta = "envios/2026/09/123100/v1/{$codigoSerie}.xlsx";
        Storage::disk('local')->put($ruta, $contenido);

        return $this->envio->archivos()->create([
            'serie_id' => $serie->id,
            'version' => 1,
            'es_vigente' => true,
            'nombre_original' => "123100{$codigoSerie}09.xlsx",
            'ruta' => $ruta,
            'disco' => 'local',
            'sha256' => hash('sha256', $contenido),
            'tamano_bytes' => strlen($contenido),
            'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'estado' => $estado ?? EnvioArchivo::SUBIDO,
            'subido_por' => $this->usuario->id,
        ]);
    }

    /** @return list<string> códigos de los hallazgos de V11 del envío */
    private function hallazgosV11(EnvioArchivo $archivo): array
    {
        app(ValidadorArchivo::class)->validar($archivo);

        return DB::table('validaciones')
            ->where('envio_id', $this->envio->id)
            ->where('etapa', 'V11')
            ->orderBy('codigo')
            ->pluck('codigo')
            ->all();
    }

    public function test_un_envio_incompleto_bloquea_con_env_025(): void
    {
        $archivo = $this->archivoDe($this->serieA, 'A');

        $this->assertSame(['ENV-025'], $this->hallazgosV11($archivo));
    }

    public function test_un_envio_con_todas_las_series_no_reporta_faltantes(): void
    {
        $this->archivoDe($this->serieBS, 'BS');
        $archivoA = $this->archivoDe($this->serieA, 'A');

        $this->assertSame([], $this->hallazgosV11($archivoA));
    }

    public function test_una_serie_con_archivo_con_errores_cuenta_como_faltante(): void
    {
        // El catálogo no tiene un código para «llegó mal»: ENV-025 cubre los
        // dos casos y el mensaje distingue cuál es.
        $this->archivoDe($this->serieBS, 'BS', EnvioArchivo::CON_ERRORES);
        $archivoA = $this->archivoDe($this->serieA, 'A');

        app(ValidadorArchivo::class)->validar($archivoA);

        $hallazgos = DB::table('validaciones')
            ->where('envio_id', $this->envio->id)
            ->where('etapa', 'V11')
            ->get();

        $this->assertCount(1, $hallazgos);
        $this->assertSame('ENV-025', $hallazgos[0]->codigo);
        $this->assertStringContainsString('errores bloqueantes', $hallazgos[0]->mensaje);
    }

    public function test_una_serie_no_exigida_no_genera_hallazgo(): void
    {
        // El catálogo no contempla este caso y ENV-026 está reservado para
        // «ya existe una carga aprobada». La serie sobrante se ve en la matriz
        // de completitud, no en el reporte del archivo.
        $serieD = Serie::create(['codigo' => 'D', 'nombre' => 'SERIE D']);
        $this->archivoDe($serieD, 'D');
        $this->archivoDe($this->serieBS, 'BS');
        $archivoA = $this->archivoDe($this->serieA, 'A');

        $this->assertSame([], $this->hallazgosV11($archivoA));
    }

    public function test_los_hallazgos_de_v11_se_guardan_sin_archivo(): void
    {
        $archivo = $this->archivoDe($this->serieA, 'A');
        $this->hallazgosV11($archivo);

        $this->assertDatabaseHas('validaciones', [
            'envio_id' => $this->envio->id,
            'etapa' => 'V11',
            'envio_archivo_id' => null,
        ]);
    }

    public function test_revalidar_no_duplica_los_hallazgos_de_v11(): void
    {
        $archivo = $this->archivoDe($this->serieA, 'A');

        $this->hallazgosV11($archivo);
        $primera = DB::table('validaciones')->where('etapa', 'V11')->count();

        app(EnvioService::class)->revalidar($this->envio);

        $this->assertSame($primera, DB::table('validaciones')->where('etapa', 'V11')->count());
    }

    /**
     * Una serie desactivada en el catálogo deja de exigirse, aunque la matriz
     * conserve la fila `obligatoria`.
     *
     * Sin esto, desactivar una serie en el panel de Series bloqueaba para
     * siempre a los establecimientos que la tenían en la matriz: no se puede
     * subir (la vista no la ofrece y el servicio la rechaza) y V11 la seguía
     * reclamando. El envío quedaba en `con_errores` sin salida.
     */
    public function test_una_serie_desactivada_no_se_exige(): void
    {
        $this->serieBS->update(['activo' => false]);

        $archivoA = $this->archivoDe($this->serieA, 'A');

        $this->assertSame([], $this->hallazgosV11($archivoA), 'la serie BS está desactivada: no debe reclamarse');
    }

    /** Al reactivarla vuelve a exigirse: el estado del catálogo manda. */
    public function test_una_serie_reactivada_vuelve_a_exigirse(): void
    {
        $this->serieBS->update(['activo' => false]);
        $this->serieBS->update(['activo' => true]);

        $archivoA = $this->archivoDe($this->serieA, 'A');

        $this->assertSame(['ENV-025'], $this->hallazgosV11($archivoA));
    }

    /**
     * La ventana de vigencia de la matriz (R-SER-03): una serie que dejó de
     * exigirse antes del período del envío no se reclama.
     *
     * **La fecha se viaja a propósito, y a un punto que discrimina.** El envío
     * es de 9/2026 y la serie vence el 31-08-2026. «Hoy» se fija el 15-08-2026:
     * ese día la serie **todavía no venció**, pero el período del envío ya
     * terminó después. Con la regla correcta (cierre del período) no se
     * reclama; con la vieja (`now()`) sí, porque el 15-08 la vigencia seguía
     * abierta. Es el único par de fechas que separa las dos implementaciones.
     */
    public function test_una_serie_con_vigencia_terminada_no_se_reclama(): void
    {
        $this->travelTo(Carbon::parse('2026-08-15'));

        $this->establecimiento->series()->updateExistingPivot($this->serieBS->id, [
            'vigente_hasta' => '2026-08-31',
        ]);

        $archivoA = $this->archivoDe($this->serieA, 'A');

        $this->assertSame([], $this->hallazgosV11($archivoA), 'BS venció en agosto: el envío es de septiembre');

        $this->travelBack();
    }

    public function test_una_serie_vigente_hasta_el_cierre_del_periodo_si_se_reclama(): void
    {
        $this->establecimiento->series()->updateExistingPivot($this->serieBS->id, [
            'vigente_hasta' => '2026-09-30',
        ]);

        $archivoA = $this->archivoDe($this->serieA, 'A');

        $this->assertSame(['ENV-025'], $this->hallazgosV11($archivoA));
    }

    public function test_una_serie_con_vigencia_futura_no_se_reclama_todavia(): void
    {
        $this->establecimiento->series()->updateExistingPivot($this->serieBS->id, [
            'vigente_desde' => '2027-01-01',
        ]);

        $archivoA = $this->archivoDe($this->serieA, 'A');

        $this->assertSame([], $this->hallazgosV11($archivoA), 'BS rige desde 2027: en septiembre no se debe');
    }
}
