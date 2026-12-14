<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Diccionario;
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
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * V6 a V10 — datos del archivo (T-F2-19 a T-F2-21).
 */
class ValidadorV610Test extends TestCase
{
    use RefreshDatabase;

    private Envio $envio;

    private Serie $serie;

    private User $usuario;

    /** Versión del próximo archivo: `uq_archivo_version` es única por envío y serie. */
    private int $version = 8;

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

        $this->usuario = User::factory()->create(['activo' => true]);
        $this->usuario->assignRole('encargado');
        $this->usuario->establecimientos()->attach($establecimiento->id);
        $this->actingAs($this->usuario);

        $this->serie = Serie::create(['codigo' => 'A', 'nombre' => 'SERIE A']);
        $this->envio = app(EnvioService::class)->crear($establecimiento, 2026, 9, $this->usuario);

        // Matriz: la serie del archivo es la única exigida, así V11 no
        // añade avisos de completitud que no son el objeto de esta prueba.
        $this->envio->establecimiento->series()->attach($this->serie->id, ['obligatoria' => true]);

        Plantilla::create([
            'anio' => 2026, 'mes' => 9, 'serie_id' => $this->serie->id,
            'serie_excel' => 'SERIE A', 'serie_interna' => 'SERIE A1',
            'version' => '1.2',
        ]);
        PlantillaHoja::create([
            'anio' => 2026, 'serie_interna' => 'SERIE A1', 'hoja' => 'NOMBRE', 'obligatoria' => true,
        ]);
        PlantillaHoja::create([
            'anio' => 2026, 'serie_interna' => 'SERIE A1', 'hoja' => 'A01', 'obligatoria' => true,
        ]);
    }

    private function prestacion(string $codigo, int $linea, string $inicio = 'C', string $fin = 'D'): Diccionario
    {
        return Diccionario::create([
            'anio' => 2026,
            'mes' => null,
            'serie' => 'SERIE A1',
            'hoja' => 'A01',
            'codigo_prestacion' => $codigo,
            'texto_prestacion' => "Prestación {$codigo}",
            'linea' => $linea,
            'inicio' => $inicio,
            'fin' => $fin,
            'tipo_dato' => 'N',
        ]);
    }

    /**
     * Cabecera de la hoja NOMBRE completa.
     *
     * Sin comuna, director y jefe, V2 bloquea con ENV-033/034/035 y ninguna
     * prueba de V6–V10 llegaría a ejecutarse: la cadena se corta en V2.
     *
     * @return array<string, string>
     */
    private function cabecera(string $serie = 'SERIE A'): array
    {
        return [
            'C2' => '1', 'D2' => '0', 'E2' => '3', 'F2' => '0', 'G2' => '1',
            'C3' => '123100', 'C6' => '09', 'B7' => '2026', 'B17' => $serie, 'A9' => 'Version 1.2',
            'B11' => 'JULIO CESAR VARGAS GONZALEZ',
            'B12' => 'FELIPE SEBASTIÁN MARTÍNEZ MATURANA',
        ];
    }

    /** @param array<string, mixed> $valoresA01 celda => valor */
    private function archivo(array $valoresA01): EnvioArchivo
    {
        $libro = new Spreadsheet;
        $nombre = $libro->getActiveSheet();
        $nombre->setTitle('NOMBRE');
        foreach ($this->cabecera() as $c => $v) {
            $nombre->setCellValue($c, $v);
        }

        $hoja = $libro->createSheet();
        $hoja->setTitle('A01');
        foreach ($valoresA01 as $celda => $valor) {
            $hoja->setCellValue($celda, $valor);
        }

        $tmp = tempnam(sys_get_temp_dir(), 'rem').'.xlsx';
        (new Xlsx($libro))->save($tmp);
        $libro->disconnectWorksheets();

        // `uq_archivo_version` es única por envío y serie: una prueba que crea
        // dos archivos necesita versiones distintas. Antes todas usaban la 9.
        $version = ++$this->version;

        $contenido = file_get_contents($tmp);
        $ruta = 'envios/2026/09/123100/v'.$version.'/'.uniqid('v610_', true).'.xlsx';
        Storage::disk('local')->put($ruta, $contenido);

        return $this->envio->archivos()->create([
            'serie_id' => $this->serie->id,
            'version' => $version,
            'es_vigente' => true,
            'nombre_original' => '123100A09.xlsx',
            'ruta' => $ruta,
            'disco' => 'local',
            'sha256' => hash('sha256', $contenido),
            'tamano_bytes' => strlen($contenido),
            'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'estado' => EnvioArchivo::SUBIDO,
            'subido_por' => $this->usuario->id,
        ]);
    }

    /** @return list<string> */
    private function codigos(EnvioArchivo $archivo): array
    {
        return array_map(
            fn ($h) => $h->codigo,
            app(ValidadorArchivo::class)->validar($archivo)->hallazgos
        );
    }

    public function test_v6_avisa_una_prestacion_sin_datos(): void
    {
        $this->prestacion('01010100', 5);

        $codigos = $this->codigos($this->archivo([]));

        // Sin datos también dispara ENV-024: el archivo entero está vacío.
        $this->assertContains('ENV-018', $codigos);
        $this->assertContains('ENV-024', $codigos);
    }

    public function test_v6_bloquea_un_rango_ilegible(): void
    {
        // Rango invertido: el diccionario declara fin antes que inicio.
        $this->prestacion('01010100', 5, 'D', 'C');

        $this->assertSame(['ENV-019'], $this->codigos($this->archivo(['C5' => 1, 'D5' => 2])));
    }

    public function test_v7_avisa_un_valor_no_numerico(): void
    {
        $this->prestacion('01010100', 5);

        $this->assertSame(['ENV-020'], $this->codigos($this->archivo(['C5' => 'N/A', 'D5' => 2])));
    }

    /**
     * Una celda con solo espacios no está vacía: tiene basura invisible.
     *
     * Hasta ahora se descartaba en silencio, así que el archivo se validaba y
     * el dato no contaba sin que nadie supiera por qué. Los archivos reales de
     * la Unidad traen la H13 de los cinco con un único espacio.
     */
    public function test_v7_avisa_de_una_celda_con_solo_espacios(): void
    {
        $this->prestacion('01010100', 5);

        $resultado = app(ValidadorArchivo::class)->validar($this->archivo(['C5' => '   ', 'D5' => 2]));

        $this->assertSame(['ENV-038'], array_map(fn ($h) => $h->codigo, $resultado->hallazgos));

        $hallazgo = $resultado->hallazgos[0];
        $this->assertSame('advertencia', $hallazgo->severidad, 'Bloquear por cada celda sucia haría el archivo inutilizable');
        $this->assertSame('C5', $hallazgo->celda);
        $this->assertStringContainsString('solo espacios', $hallazgo->mensaje);
        $this->assertStringContainsString('Bórrelos', $hallazgo->mensaje);
    }

    /** Vacío de verdad (`null` o cadena vacía) no es lo mismo que espacios. */
    public function test_v7_no_avisa_de_una_celda_vacia(): void
    {
        $this->prestacion('01010100', 5);

        $this->assertSame([], $this->codigos($this->archivo(['C5' => '', 'D5' => 2])));
        $this->assertSame([], $this->codigos($this->archivo(['D5' => 2])));
    }

    /** Una celda normal no dispara el aviso: la regla no inventa hallazgos. */
    public function test_v7_no_avisa_de_una_celda_normal(): void
    {
        $this->prestacion('01010100', 5);

        $this->assertSame([], $this->codigos($this->archivo(['C5' => 7, 'D5' => 2])));
    }

    /**
     * El aviso es acotado: un archivo con muchas celdas sucias no puede llenar
     * el reporte con cientos de advertencias idénticas.
     */
    public function test_v7_acota_los_avisos_de_celdas_con_espacios(): void
    {
        $codigos = [];

        for ($linea = 5; $linea < 12; $linea++) {
            $this->prestacion('0101010'.$linea, $linea);
            $codigos[] = $linea;
        }

        $valores = [];

        foreach ($codigos as $linea) {
            $valores["C{$linea}"] = ' ';
        }

        $resultado = app(ValidadorArchivo::class)->validar($this->archivo($valores));

        $avisos = array_filter($resultado->hallazgos, fn ($h) => $h->codigo === 'ENV-038');

        $this->assertCount(5, $avisos, 'El tope es 5 avisos por archivo');
    }

    public function test_v7_avisa_decimales_donde_se_exigen_enteros(): void
    {
        $this->prestacion('01010100', 5);

        $this->assertSame(['ENV-021'], $this->codigos($this->archivo(['C5' => 1.5, 'D5' => 2])));
    }

    public function test_una_serie_bs_si_acepta_decimales(): void
    {
        // La serie de la plantilla y del archivo pasa a BS, que admite decimal.
        $this->serie->update(['codigo' => 'BS']);
        $this->envio->update([]);

        $libro = new Spreadsheet;
        $nombre = $libro->getActiveSheet();
        $nombre->setTitle('NOMBRE');
        foreach ($this->cabecera('SERIE BS') as $c => $v) {
            $nombre->setCellValue($c, $v);
        }
        $hoja = $libro->createSheet();
        $hoja->setTitle('A01');
        $hoja->setCellValue('C5', 1.5);
        $hoja->setCellValue('D5', 2);

        $tmp = tempnam(sys_get_temp_dir(), 'rem').'.xlsx';
        (new Xlsx($libro))->save($tmp);
        $libro->disconnectWorksheets();

        $this->prestacion('01010100', 5);

        $contenido = file_get_contents($tmp);
        $ruta = 'envios/2026/09/123100/v9/'.uniqid('bs_', true).'.xlsx';
        Storage::disk('local')->put($ruta, $contenido);

        // Versión 1 a propósito: las pruebas de arriba usan 8 y 9.
        $archivo = $this->envio->archivos()->create([
            'serie_id' => $this->serie->id, 'version' => 1, 'es_vigente' => true,
            'nombre_original' => '123100BS09.xlsx', 'ruta' => $ruta, 'disco' => 'local',
            'sha256' => hash('sha256', $contenido), 'tamano_bytes' => strlen($contenido),
            'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'estado' => EnvioArchivo::SUBIDO,
            'subido_por' => $this->usuario->id,
        ]);

        $this->assertSame([], $this->codigos($archivo));
    }

    public function test_v8_ya_no_existe_en_v2_0(): void
    {
        $this->prestacion('01010100', 5);

        // La tabla `excepciones` salió del alcance: una columna marcada como
        // «no aplica» ya no se revisa.
        $this->assertFalse(Schema::hasTable('excepciones'));

        $this->assertSame([], $this->codigos($this->archivo(['C5' => 7, 'D5' => 2])));
    }

    public function test_v9_avisa_de_una_prestacion_duplicada(): void
    {
        $this->prestacion('01010100', 5);
        $this->prestacion('01010100', 6);

        $this->assertSame(['ENV-023'], $this->codigos($this->archivo(['C5' => 1, 'D5' => 2, 'C6' => 3, 'D6' => 4])));
    }

    public function test_v10_bloquea_un_archivo_sin_ningun_dato(): void
    {
        $this->prestacion('01010100', 5);
        $this->prestacion('01010101', 6);

        $codigos = $this->codigos($this->archivo([]));

        $this->assertContains('ENV-024', $codigos);
    }

    public function test_un_archivo_con_datos_no_tiene_env_024(): void
    {
        $this->prestacion('01010100', 5);

        $codigos = $this->codigos($this->archivo(['C5' => 1, 'D5' => 2]));

        $this->assertNotContains('ENV-024', $codigos);
    }
}
