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
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * V2 — los datos obligatorios de la hoja NOMBRE (ENV-033 a ENV-037).
 *
 * Tres datos de la portada que nadie completaba dejan de ser opcionales: el
 * código de comuna (C2:G2), el director o directora (B11) y el jefe o jefa de
 * estadísticas (B12). La comuna, además, se contrasta con `id_comuna` del
 * catálogo.
 *
 * La prueba va por el pipeline completo —no solo por la regla— porque el
 * código de estos hallazgos tiene que llegar al reporte tal como lo verá el
 * usuario, y porque así queda congelado que no rompen los archivos correctos.
 */
class ValidacionCabeceraObligatoriaTest extends TestCase
{
    use RefreshDatabase;

    private Envio $envio;

    private Serie $serie;

    private Establecimiento $establecimiento;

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

        $usuario = User::factory()->create(['activo' => true]);
        $usuario->assignRole('encargado');
        $usuario->establecimientos()->attach($this->establecimiento->id);
        $this->actingAs($usuario);

        $this->serie = Serie::create(['codigo' => 'A', 'nombre' => 'SERIE A']);

        Plantilla::create([
            'anio' => 2026,
            'mes' => 9,
            'serie_id' => $this->serie->id,
            'serie_excel' => 'SERIE A',
            'serie_interna' => 'SERIE A1',
            'version' => '1.2',
        ]);
        PlantillaHoja::create([
            'anio' => 2026, 'serie_interna' => 'SERIE A1', 'hoja' => 'NOMBRE', 'obligatoria' => true,
        ]);

        $this->envio = app(EnvioService::class)->crear($this->establecimiento, 2026, 9, $usuario);

        // La serie del archivo es la única exigida: V11 no debe añadir avisos
        // de completitud que no son el objeto de esta prueba.
        $this->envio->establecimiento->series()->attach($this->serie->id, ['obligatoria' => true]);
    }

    /**
     * Hoja NOMBRE completa, con los cambios que indique la prueba.
     *
     * @param  array<string, string>  $cambios
     * @return array<string, string>
     */
    private function cabecera(array $cambios = []): array
    {
        return array_merge([
            'C2' => '1', 'D2' => '0', 'E2' => '3', 'F2' => '0', 'G2' => '1',
            'C3' => '123100',
            'C6' => '09',
            'B7' => '2026',
            'B17' => 'SERIE A',
            'A9' => 'Version 1.2',
            'B11' => 'JULIO CESAR VARGAS GONZALEZ',
            'B12' => 'FELIPE SEBASTIÁN MARTÍNEZ MATURANA',
        ], $cambios);
    }

    /** @param array<string, string> $celdas */
    private function excelCon(array $celdas): string
    {
        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('NOMBRE');

        foreach ($celdas as $celda => $valor) {
            $hoja->setCellValue($celda, $valor);
        }

        $ruta = tempnam(sys_get_temp_dir(), 'rem').'.xlsx';
        (new Xlsx($libro))->save($ruta);
        $libro->disconnectWorksheets();

        return $ruta;
    }

    /** Archivo en el almacén, con su fila, sin pasar por la subida. */
    private function archivo(string $rutaExcel): EnvioArchivo
    {
        $contenido = (string) file_get_contents($rutaExcel);
        $ruta = 'envios/2026/09/123100/v9/'.uniqid('cab_', true).'.xlsx';
        Storage::disk('local')->put($ruta, $contenido);

        return $this->envio->archivos()->create([
            'serie_id' => $this->serie->id,
            'version' => 9,
            'es_vigente' => true,
            'nombre_original' => '123100A09.xlsx',
            'ruta' => $ruta,
            'disco' => 'local',
            'sha256' => hash('sha256', $contenido),
            'tamano_bytes' => strlen($contenido),
            'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'estado' => EnvioArchivo::SUBIDO,
            'subido_por' => auth()->id(),
        ]);
    }

    /**
     * Un archivo de cabecera completa, sin hallazgos de V2.
     *
     * V7 avisa de la celda con solo espacios que traen los archivos reales de
     * la Unidad (H13); aquí no se escribe, así que la lista debe salir vacía.
     *
     * @param  array<string, string>  $cambios
     */
    public function test_una_cabecera_completa_no_produce_hallazgos(): void
    {
        $resultado = app(ValidadorArchivo::class)->validar($this->archivo($this->excelCon($this->cabecera())));

        $this->assertSame([], array_map(fn ($h) => $h->codigo, $resultado->hallazgos));
    }

    public function test_un_director_vacio_bloquea_con_env_034(): void
    {
        $resultado = app(ValidadorArchivo::class)->validar(
            $this->archivo($this->excelCon($this->cabecera(['B11' => ''])))
        );

        $this->assertSame(['ENV-034'], array_map(fn ($h) => $h->codigo, $resultado->hallazgos));

        $hallazgo = $resultado->hallazgos[0];
        $this->assertSame('bloqueante', $hallazgo->severidad);
        $this->assertStringContainsString('B11', $hallazgo->mensaje);
        $this->assertStringContainsString('obligatorio', $hallazgo->mensaje);
        $this->assertStringContainsString('NOMBRE', $hallazgo->mensaje);
        // Las tres partes que el usuario pidió ver: qué, por qué y cómo.
        $this->assertStringContainsString('Falta', $hallazgo->mensaje);
        $this->assertStringContainsString('vuelva a subir el archivo', $hallazgo->mensaje);
    }

    public function test_un_jefe_vacio_bloquea_con_env_035(): void
    {
        $resultado = app(ValidadorArchivo::class)->validar(
            $this->archivo($this->excelCon($this->cabecera(['B12' => ''])))
        );

        $this->assertSame(['ENV-035'], array_map(fn ($h) => $h->codigo, $resultado->hallazgos));
        $this->assertStringContainsString('B12', $resultado->hallazgos[0]->mensaje);
        $this->assertStringContainsString('obligatorio', $resultado->hallazgos[0]->mensaje);
    }

    public function test_una_comuna_vacia_bloquea_con_env_033(): void
    {
        $resultado = app(ValidadorArchivo::class)->validar(
            $this->archivo($this->excelCon($this->cabecera([
                'C2' => '', 'D2' => '', 'E2' => '', 'F2' => '', 'G2' => '',
            ])))
        );

        $this->assertSame(['ENV-033'], array_map(fn ($h) => $h->codigo, $resultado->hallazgos));
        $this->assertStringContainsString('C2:G2', $resultado->hallazgos[0]->mensaje);
        $this->assertStringContainsString('obligatorio', $resultado->hallazgos[0]->mensaje);
    }

    public function test_una_comuna_que_no_coincide_con_el_catalogo_bloquea_con_env_036(): void
    {
        // Comuna 10302 (otra del Servicio) en un archivo del 123100, cuya
        // comuna declarada es la 10301.
        $resultado = app(ValidadorArchivo::class)->validar(
            $this->archivo($this->excelCon($this->cabecera([
                'C2' => '1', 'D2' => '0', 'E2' => '3', 'F2' => '0', 'G2' => '2',
            ])))
        );

        $this->assertSame(['ENV-036'], array_map(fn ($h) => $h->codigo, $resultado->hallazgos));

        $mensaje = $resultado->hallazgos[0]->mensaje;
        $this->assertStringContainsString('10302', $mensaje, 'El mensaje debe mostrar la comuna del archivo');
        $this->assertStringContainsString('10301', $mensaje, 'El mensaje debe mostrar la comuna del catálogo');
        $this->assertStringContainsString('C2:G2', $mensaje);
    }

    public function test_una_comuna_que_coincide_no_produce_hallazgo(): void
    {
        // 10301 escrito dígito a dígito, como en la plantilla oficial.
        $resultado = app(ValidadorArchivo::class)->validar(
            $this->archivo($this->excelCon($this->cabecera([
                'C2' => '1', 'D2' => '0', 'E2' => '3', 'F2' => '0', 'G2' => '1',
            ])))
        );

        $this->assertSame([], array_map(fn ($h) => $h->codigo, $resultado->hallazgos));
    }

    public function test_sin_comuna_en_el_catalogo_solo_advierte(): void
    {
        // El catálogo no declara `id_comuna`: no hay contra qué comparar.
        $this->establecimiento->update(['id_comuna' => null]);

        $resultado = app(ValidadorArchivo::class)->validar(
            $this->archivo($this->excelCon($this->cabecera()))
        );

        $this->assertSame(['ENV-037'], array_map(fn ($h) => $h->codigo, $resultado->hallazgos));
        $this->assertSame('advertencia', $resultado->hallazgos[0]->severidad);
        $this->assertTrue($resultado->esValido(), 'Un hueco del catálogo no invalida el archivo');
    }

    public function test_los_tres_vacios_producen_tres_hallazgos(): void
    {
        $resultado = app(ValidadorArchivo::class)->validar(
            $this->archivo($this->excelCon($this->cabecera([
                'C2' => '', 'D2' => '', 'E2' => '', 'F2' => '', 'G2' => '',
                'B11' => '',
                'B12' => '',
            ])))
        );

        $this->assertSame(
            ['ENV-033', 'ENV-034', 'ENV-035'],
            array_map(fn ($h) => $h->codigo, $resultado->hallazgos),
            'Cada campo faltante se informa por separado: un único mensaje genérico obligaría a adivinar cuál falta'
        );
    }

    /**
     * Una celda con solo espacios no es una celda llena.
     *
     * `trim()` no quita el espacio duro ni el de ancho cero, así que una celda
     * que en Excel se ve vacía podría pasar por completa. El director escrito
     * con un NBSP debe seguir contando como faltante.
     */
    public function test_un_director_con_solo_espacios_invisibles_cuenta_como_vacio(): void
    {
        $resultado = app(ValidadorArchivo::class)->validar(
            $this->archivo($this->excelCon($this->cabecera(['B11' => "\u{00A0} \u{00A0}"])))
        );

        $this->assertSame(['ENV-034'], array_map(fn ($h) => $h->codigo, $resultado->hallazgos));
    }

    /**
     * El código de establecimiento se limpia de caracteres invisibles.
     *
     * La plantilla parte el código en una celda por dígito, y esas celdas
     * arrastran a veces un espacio duro pegado del formato original. Sin
     * limpiarlo, un archivo correcto quedaría bloqueado con ENV-013 sin que el
     * usuario pueda ver por qué: el carácter no se ve en Excel.
     */
    public function test_un_establecimiento_con_espacios_invisibles_sigue_acertando(): void
    {
        $resultado = app(ValidadorArchivo::class)->validar(
            $this->archivo($this->excelCon($this->cabecera([
                'C3' => "1\u{00A0}", 'D3' => '2', 'E3' => '3', 'F3' => '1', 'G3' => '0', 'H3' => '0',
            ])))
        );

        $this->assertSame(
            [],
            array_map(fn ($h) => $h->codigo, $resultado->hallazgos),
            'ENV-013 compara código contra código: los espacios duros del archivo no deben romperlo'
        );
    }

    /**
     * Un código con un carácter que no es dígito, pero sí visible, no se
     * confunde con un espacio: se deja tal cual para que la comparación falle
     * con el mensaje concreto en lugar de degradar a «no se pudo identificar».
     */
    public function test_un_codigo_de_establecimiento_ilegible_sigue_fallando_con_env_013(): void
    {
        $resultado = app(ValidadorArchivo::class)->validar(
            $this->archivo($this->excelCon($this->cabecera([
                'C3' => 'X', 'D3' => '2', 'E3' => '3', 'F3' => '1', 'G3' => '0', 'H3' => '0',
            ])))
        );

        $this->assertSame(['ENV-013'], array_map(fn ($h) => $h->codigo, $resultado->hallazgos));
    }
}
