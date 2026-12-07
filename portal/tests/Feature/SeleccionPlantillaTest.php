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
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Qué plantilla se elige cuando un período tiene más de una.
 *
 * La selección era `orderByDesc('id')->first()`: la última fila creada. El id
 * no dice nada sobre la versión, y hay dos escenarios reales donde elegir por
 * id escoge la plantilla equivocada:
 *
 * - Producción trae tres períodos duplicados (2016-01 series 1 y 2, 2016-02
 *   serie 2). En 2016-02 el id mayor es «Versión 1.0:» y le gana a la «Versión
 *   1.2:» que corresponde: V3 bloquea el archivo correcto. Es un bug de hoy.
 * - Sembrar el catálogo de ejemplo del repositorio inserta filas con versión
 *   «1» —la clave única incluye la versión, no reemplaza— y, con selección por
 *   id, esas filas ganan sobre las reales.
 *
 * La plantilla que manda es la de **mayor versión**, comparada como número y no
 * como texto.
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
            'codigo' => '123100', 'nombre' => 'Hospital Base',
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
            'C3' => '123100', 'C6' => '09', 'B7' => '2026', 'B17' => 'SERIE A',
            'A9' => $versionDeclarada,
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
     * El caso de producción: la plantilla 1.2 es la buena, pero la 1.0 se creó
     * después y tiene id mayor. Elegir por id bloquea un archivo que está bien.
     */
    public function test_se_elige_la_plantilla_de_mayor_version_no_la_de_mayor_id(): void
    {
        $buena = $this->plantilla('Versión 1.2:');
        $vieja = $this->plantilla('Versión 1.0:');

        $this->assertGreaterThan(
            $buena->id,
            $vieja->id,
            'El escenario exige que la 1.0 tenga el id mayor: por eso la selección vieja fallaba'
        );

        $this->assertSame(
            [],
            $this->codigos($this->archivo()),
            'El archivo declara 1.2 y la plantilla de 1.2 existe: no puede dispararse ENV-014'
        );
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

    /**
     * La versión no se ordena como texto: con `orderBy('version')` la 1.9
     * quedaría después de la 1.10, y es al revés.
     */
    public function test_la_version_se_compara_como_numero_no_como_texto(): void
    {
        $this->plantilla('Versión 1.10:');
        $this->plantilla('Versión 1.9:');

        $this->assertSame(
            [],
            $this->codigos($this->archivo('Version 1.10')),
            'La 1.10 es mayor que la 1.9 aunque alfabéticamente vaya antes'
        );
    }
}
