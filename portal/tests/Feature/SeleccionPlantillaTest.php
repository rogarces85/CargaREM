<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Envio;
use App\Models\EnvioArchivo;
use App\Models\Establecimiento;
use App\Models\Periodo;
use App\Models\Plantilla;
use App\Models\Serie;
use App\Models\User;
use App\Services\EnvioService;
use App\Validacion\ValidadorArchivo;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Qué plantilla se elige cuando un período tiene más de una fila.
 *
 * La pantalla de tramos es la fuente de verdad y escribe **una fila por mes**:
 * lo que el administrador declaró para ese mes es lo que vale. Antes se elegía
 * la versión más alta del período, y eso ignoraba lo declarado en cuanto hubiera
 * dos filas —una importación vieja, un alta manual—: con «Versión 1.2:» y
 * «Versión 1.0:» del mismo mes, siempre ganaba la 1.2 aunque el admin hubiera
 * dejado ese mes en 1.0, y V3 bloqueaba archivos correctos.
 *
 * El criterio nuevo: si hay una sola candidata, esa; si hay varias, la más
 * reciente por `id` (la que el admin tocó último) y una advertencia en el log,
 * porque es una configuración ambigua.
 */
class SeleccionPlantillaTest extends TestCase
{
    use RefreshDatabase;

    private Envio $envio;

    private Serie $serie;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Storage::fake('local');

        $establecimiento = Establecimiento::create([
            'codigo' => '123100', 'nombre' => 'Hospital Base', 'id_comuna' => 10301,
            'servicio_id' => $this->servicioBase()->id,
        ]);
        Periodo::create(['anio' => 2026, 'mes' => 9, 'estado' => Periodo::ABIERTO]);

        $usuario = User::factory()->create(['activo' => true]);
        $usuario->assignRole('encargado');
        $usuario->establecimientos()->attach($establecimiento->id);
        $this->actingAs($usuario);

        $this->serie = Serie::create(['codigo' => 'A', 'nombre' => 'SERIE A']);
        $this->envio = app(EnvioService::class)->crear($establecimiento, 2026, 9, $usuario);

        $this->envio->establecimiento->series()->attach($this->serie->id, ['obligatoria' => true]);
    }

    /** Crea la plantilla al final: el id lo asigna la base, no el orden del test. */
    private function plantilla(string $version): Plantilla
    {
        return Plantilla::create([
            'anio' => 2026,
            'mes' => 9,
            'serie_id' => $this->serie->id,
            'serie_excel' => 'SERIE A',
            'serie_interna' => 'SERIE A1',
            'version' => $version,
        ]);
    }

    private function archivo(string $versionDeclarada = 'Version 1.2'): EnvioArchivo
    {
        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('NOMBRE');

        foreach ([
            // Hoja NOMBRE completa: sin comuna, director y jefe, V2 bloquea
            // con ENV-033/034/035 y la prueba mediría la cabecera, no V3.
            'C2' => '1', 'D2' => '0', 'E2' => '3', 'F2' => '0', 'G2' => '1',
            'C3' => '123100', 'C6' => '09', 'B7' => '2026', 'B17' => 'SERIE A',
            'A9' => $versionDeclarada,
            'B11' => 'JULIO CESAR VARGAS GONZALEZ',
            'B12' => 'FELIPE SEBASTIÁN MARTÍNEZ MATURANA',
        ] as $celda => $valor) {
            $hoja->setCellValue($celda, $valor);
        }

        $ruta = tempnam(sys_get_temp_dir(), 'rem').'.xlsx';
        (new Xlsx($libro))->save($ruta);
        $libro->disconnectWorksheets();

        $contenido = file_get_contents($ruta);
        $rutaRelativa = 'envios/2026/09/123100/v9/'.uniqid('sel_', true).'.xlsx';
        Storage::disk('local')->put($rutaRelativa, $contenido);
        unlink($ruta);

        return $this->envio->archivos()->create([
            'serie_id' => $this->serie->id,
            'version' => 9,
            'es_vigente' => true,
            'nombre_original' => '123100A09.xlsx',
            'ruta' => $rutaRelativa,
            'disco' => 'local',
            'sha256' => hash('sha256', $contenido),
            'tamano_bytes' => strlen($contenido),
            'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'estado' => EnvioArchivo::SUBIDO,
            'subido_por' => User::first()->id,
        ]);
    }

    /** @return list<string> */
    private function codigos(EnvioArchivo $archivo): array
    {
        $resultado = app(ValidadorArchivo::class)->validar($archivo);

        return array_map(fn ($h) => $h->codigo, $resultado->hallazgos);
    }

    /**
     * Hay una sola fila para el período: es esa, sin dudas ni avisos.
     *
     * Es el caso normal en 2025-2026 (120 períodos, 120 plantillas), y el que
     * más veces corre en producción.
     */
    public function test_con_una_sola_plantilla_se_usa_esa(): void
    {
        $this->plantilla('Versión 1.0:');

        $this->assertSame(
            [],
            $this->codigos($this->archivo('Version 1.0')),
            'La única plantilla del período es la 1.0: el archivo que la declara no puede disparar ENV-014'
        );
    }

    /**
     * El período tiene dos filas —una importación vieja, un alta manual— y el
     * administrador dejó declarada la 1.0 (la más reciente).
     *
     * **Este test falla con el criterio anterior**: elegir por versión tomaba
     * la 1.2 y bloqueaba un archivo que declara lo que el admin declaró.
     */
    public function test_con_dos_plantillas_del_mismo_periodo_gana_la_mas_reciente(): void
    {
        Log::spy();

        $primera = $this->plantilla('Versión 1.2:');
        $segunda = $this->plantilla('Versión 1.0:');

        $this->assertGreaterThan(
            $primera->id,
            $segunda->id,
            'El escenario exige que la 1.0 sea la fila más reciente: es la que el admin tocó último'
        );

        $this->assertSame(
            [],
            $this->codigos($this->archivo('Version 1.0')),
            'Gana la fila del período, no la versión más alta: el archivo declara 1.0 y esa es la declarada'
        );

        Log::shouldHaveReceived('warning')->once();
    }

    /**
     * El riesgo que documenta la mina: en cuanto la plantilla del período es la
     * del catálogo de ejemplo (`version = "1"`), un archivo real de 1.2 se
     * bloquea. Por eso el seeder no puede sembrar ese catálogo.
     */
    public function test_con_la_version_del_catalogo_de_ejemplo_se_dispara_env_014(): void
    {
        $this->plantilla('1');

        $this->assertSame(
            ['ENV-014'],
            $this->codigos($this->archivo('Version 1.2')),
            '«1» y «1.2» son versiones distintas: el bloqueo es correcto, y es lo que hay que evitar'
        );
    }
}
