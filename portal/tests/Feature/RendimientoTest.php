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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Rendimiento y configuración de registros (T-F6-06, T-F6-08).
 *
 * Los dos tests de esta clase comprobaban **cómo está escrito el código**:
 * uno aplicaba una regex línea a línea sobre `app/` buscando `Log::` cerca de
 * variables con nombre conocido, y el otro medía el reloj de pared con un
 * umbral de 2 s. El primero se saltaba los `Log::` multilínea y las variables
 * renombradas; el segundo era inestable por diseño —el propio docblock
 * admitía 0,7 s y 2,1 s para el mismo commit— y enseñaba al equipo a ignorar
 * el rojo.
 *
 * Ahora los dos ejecutan el flujo real y miran su efecto: lo que quedó escrito
 * en el registro, y cuántas consultas costó la pantalla.
 */
class RendimientoTest extends TestCase
{
    use RefreshDatabase;

    /** Dato reconocible que no debe aparecer en ningún registro. */
    private const CANARIO = 'CANARIO-7f3a';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Storage::fake('local');
    }

    public function test_los_canales_de_registro_tienen_retencion(): void
    {
        // En v2.0 no hay canal `correo`: los avisos viven en la tabla del
        // portal y no se envían por correo.
        foreach (['validacion', 'seguridad'] as $canal) {
            $config = config("logging.channels.{$canal}");

            $this->assertNotNull($config, "Falta el canal {$canal}");
            $this->assertSame('daily', $config['driver'], "El canal {$canal} debe rotar por día");
            $this->assertSame(90, $config['days'], "El canal {$canal} debe retener 90 días");
        }
    }

    /**
     * Lo que se escribe en el registro no lleva contenido de celdas
     * (SECURITY.md, principio 25).
     *
     * **Comportamiento, no código.** Se corre una validación completa de un
     * archivo con datos canario —un código de prestación, un nombre de
     * establecimiento y dos valores de celda únicos—, se fuerza además el
     * camino de error que sí escribe en el log, y se lee **el archivo de
     * registro real** buscando los canarios.
     *
     * Dos salvaguardas contra el verde vacío, que es el modo en que este test
     * mentía antes:
     *
     * 1. Se comprueba que el registro **tiene contenido**: si el flujo deja de
     *    escribir, el test falla en vez de pasar por no encontrar nada.
     * 2. Los canarios se buscan con `mb_strtolower` sobre el contenido entero,
     *    no línea a línea: un `Log::` multilínea o una variable renombrada no
     *    se escapan.
     */
    public function test_los_registros_no_guardan_contenido_de_celdas(): void
    {
        $log = $this->canalTemporal('r9-log-validacion');

        $establecimiento = Establecimiento::create([
            'codigo' => '123100',
            'nombre' => 'Hospital '.self::CANARIO,
            'id_comuna' => 10301,
            'servicio_id' => $this->servicioBase()->id,
        ]);
        Periodo::create(['anio' => 2026, 'mes' => 9, 'estado' => Periodo::ABIERTO]);

        $encargado = User::factory()->create(['activo' => true]);
        $encargado->assignRole('encargado');
        $encargado->establecimientos()->attach($establecimiento->id);

        $serie = Serie::create(['codigo' => 'A', 'nombre' => 'SERIE A']);
        $envio = app(EnvioService::class)->crear($establecimiento, 2026, 9, $encargado);
        $establecimiento->series()->attach($serie->id, ['obligatoria' => true]);

        Plantilla::create([
            'anio' => 2026, 'mes' => 9, 'serie_id' => $serie->id,
            'serie_excel' => 'SERIE A', 'serie_interna' => 'SERIE A1', 'version' => '1.2',
        ]);
        PlantillaHoja::create(['anio' => 2026, 'serie_interna' => 'SERIE A1', 'hoja' => 'NOMBRE', 'obligatoria' => true]);
        PlantillaHoja::create(['anio' => 2026, 'serie_interna' => 'SERIE A1', 'hoja' => 'A01', 'obligatoria' => true]);

        // El diccionario apunta a la fila 5 de A01: ahí van los canarios.
        Diccionario::create([
            'anio' => 2026, 'mes' => null, 'serie' => 'SERIE A1', 'hoja' => 'A01',
            'codigo_prestacion' => 'P-'.self::CANARIO,
            'texto_prestacion' => 'Prestación '.self::CANARIO,
            'linea' => 5, 'inicio' => 'C', 'fin' => 'D', 'tipo_dato' => 'N',
        ]);

        $archivo = $this->archivoConCanarios($envio, $serie, $encargado, '123100A09.xlsx');

        // 1. Flujo real con datos canario: la validación recorre V0–V11.
        app(ValidadorArchivo::class)->validar($archivo);

        // 2. Camino de error: firma ZIP válida pero contenido ilegible. Es el
        //    único punto del pipeline que escribe en el log (`report($e)` en
        //    V2 y los `Log::warning` de V3 y V5).
        $corrupto = $envio->archivos()->create([
            'serie_id' => $serie->id, 'version' => 2, 'es_vigente' => true,
            'nombre_original' => '123100A09.xlsx',
            'ruta' => 'envios/2026/09/123100/v2/corrupto.xlsx', 'disco' => 'local',
            'sha256' => str_repeat('b', 64), 'tamano_bytes' => 516,
            'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'estado' => EnvioArchivo::SUBIDO, 'subido_por' => $encargado->id,
        ]);
        Storage::disk('local')->put($corrupto->ruta, "PK\x03\x04".str_repeat("\0", 512));

        app(ValidadorArchivo::class)->validar($corrupto);

        // 3. Observación del revisor: texto libre del usuario.
        $envio->observaciones()->create([
            'autor_id' => $encargado->id,
            'texto' => 'Corregir '.self::CANARIO.' en la hoja A01',
            'resuelta' => false,
        ]);

        $contenido = (string) file_get_contents($log);

        // El registro se escribió de verdad: sin esto, «no aparece el canario»
        // sería cierto porque no se registró nada.
        $this->assertNotSame('', $contenido, 'El flujo no escribió en el registro: el test no estaría comprobando nada');
        $this->assertStringContainsString('ERROR', $contenido, 'Falta la traza del archivo ilegible: el camino de error no se ejecutó');

        $normalizado = mb_strtolower($contenido);

        foreach ([self::CANARIO, '123100a09', 'hospital'] as $canario) {
            $this->assertStringNotContainsString(
                mb_strtolower($canario),
                $normalizado,
                "El registro contiene «{$canario}», que es contenido del archivo o del usuario"
            );
        }
    }

    /**
     * La bandeja del Equipo REM no hace una consulta por fila (RNF-005).
     *
     * Un umbral de segundos en una máquina compartida es ruido: el mismo commit
     * tardaba 0,7 s o 2,1 s y el test se «arregló» calentando la caché. La
     * causa real de una bandeja lenta es una consulta por fila, y eso se cuenta
     * sin depender del reloj.
     *
     * Medido con 100 envíos y página de 25: **61 consultas**.
     *
     * De esas 61, **50 son la comprobación de permisos por fila** (`@can
     * observar/aprobar` en `revision/index.blade.php`, dos por fila). Es un
     * N+1 de autorización, no de datos: está detectado y pendiente de
     * arreglo —ver el informe de R9—; este test lo acota en vez de taparlo.
     *
     * Con `->with([...])` quitado del controlador, el mismo escenario pasa de
     * 61 a **132** consultas: la diferencia es lo que el presupuesto protege.
     * 80 deja sitio al N+1 de permisos conocido y sigue muy por debajo de
     * perder el eager loading.
     */
    public function test_la_bandeja_acota_las_consultas_con_cien_envios(): void
    {
        $this->escenarioBandeja(100);

        // Calentamiento: la primera petición carga rutas, configuración y
        // permisos del arranque. No es lo que se mide.
        $this->actingAs($this->revisor)->get('/revision')->assertOk();

        $consultas = 0;
        $contando = false;

        DB::listen(function () use (&$consultas, &$contando): void {
            if ($contando) {
                $consultas++;
            }
        });

        $contando = true;
        $respuesta = $this->actingAs($this->revisor)->get('/revision');
        $contando = false;

        $respuesta->assertOk();
        $respuesta->assertViewHas('envios', fn ($pagina) => $pagina->total() === 100);

        $this->assertLessThan(
            80,
            $consultas,
            "La bandeja hizo {$consultas} consultas para 25 filas: una por fila es un N+1"
        );
    }

    /**
     * Un revisor, 100 envíos en revisión, cada uno con archivo y observación.
     *
     * Se guarda el revisor en la propiedad para las peticiones del test.
     */
    private function escenarioBandeja(int $cantidad): void
    {
        Periodo::create(['anio' => 2026, 'mes' => 9, 'estado' => Periodo::ABIERTO]);

        $this->revisor = User::factory()->create(['activo' => true]);
        $this->revisor->assignRole('revisor');

        $encargado = User::factory()->create(['activo' => true]);
        $encargado->assignRole('encargado');

        $serie = Serie::create(['codigo' => 'A', 'nombre' => 'SERIE A']);

        for ($i = 1; $i <= $cantidad; $i++) {
            $establecimiento = Establecimiento::create([
                'codigo' => '8000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                'nombre' => "Establecimiento {$i}",
                'servicio_id' => $this->servicioBase()->id,
            ]);

            $establecimiento->series()->attach($serie->id, ['obligatoria' => true]);

            // R-ALC-01: la bandeja mide el reparto real. Sin asignación, la
            // pantalla devolvería cero filas y el presupuesto mediría una
            // consulta vacía.
            $this->revisor->establecimientos()->attach($establecimiento->id);

            $envio = Envio::create([
                'establecimiento_id' => $establecimiento->id,
                'anio' => 2026, 'mes' => 9, 'estado' => Envio::EN_REVISION,
                'enviado_por' => $encargado->id, 'fecha_envio' => now()->subDays($i % 20),
            ]);

            $envio->archivos()->create([
                'serie_id' => $serie->id, 'version' => 1, 'es_vigente' => true,
                'nombre_original' => 'x.xlsx', 'ruta' => 'envios/x.xlsx', 'disco' => 'local',
                'sha256' => str_repeat('a', 64), 'tamano_bytes' => 100,
                'mime' => 'application/vnd.ms-excel',
                'estado' => EnvioArchivo::VALIDO,
                'subido_por' => $encargado->id,
            ]);

            $envio->observaciones()->create([
                'autor_id' => $this->revisor->id,
                'texto' => "Corregir la serie A del envío {$i}",
                'resuelta' => false,
            ]);
        }
    }

    /**
     * Apunta el canal por defecto a un archivo temporal y lo devuelve.
     *
     * Se usa un archivo real y no `Log::spy()`: lo que importa es lo que
     * efectivamente queda escrito, con los canales del dominio incluidos.
     */
    private function canalTemporal(string $nombre): string
    {
        $ruta = tempnam(sys_get_temp_dir(), $nombre).'.log';

        config([
            'logging.channels.r9' => [
                'driver' => 'single',
                'path' => $ruta,
                'level' => 'debug',
                'replace_placeholders' => true,
            ],
            'logging.default' => 'r9',
        ]);

        app('log')->forgetChannel('r9');

        return $ruta;
    }

    /**
     * Excel con los canarios en las celdas que el diccionario señala.
     */
    private function archivoConCanarios(Envio $envio, Serie $serie, User $usuario, string $nombre): EnvioArchivo
    {
        $libro = new Spreadsheet;

        $cabecera = $libro->getActiveSheet();
        $cabecera->setTitle('NOMBRE');
        foreach ([
            // Hoja NOMBRE completa: sin comuna, director y jefe, V2 bloquea
            // con ENV-033/034/035 y el recorrido V0–V11 se cortaría en V2.
            'C2' => '1', 'D2' => '0', 'E2' => '3', 'F2' => '0', 'G2' => '1',
            'C3' => '123100', 'C6' => '09', 'B7' => '2026',
            'B17' => 'SERIE A', 'A9' => 'Version 1.2',
            'B11' => 'JULIO CESAR VARGAS GONZALEZ',
            'B12' => 'FELIPE SEBASTIÁN MARTÍNEZ MATURANA',
        ] as $celda => $valor) {
            $cabecera->setCellValue($celda, $valor);
        }

        $hoja = $libro->createSheet();
        $hoja->setTitle('A01');
        $hoja->setCellValue('C5', self::CANARIO.'-valor');
        $hoja->setCellValue('D5', self::CANARIO.'-nombre');

        $temporal = tempnam(sys_get_temp_dir(), 'rem').'.xlsx';
        (new Xlsx($libro))->save($temporal);
        $libro->disconnectWorksheets();

        $ruta = 'envios/2026/09/123100/v1/'.uniqid('r9_', true).'.xlsx';
        Storage::disk('local')->put($ruta, (string) file_get_contents($temporal));

        return $envio->archivos()->create([
            'serie_id' => $serie->id, 'version' => 1, 'es_vigente' => true,
            'nombre_original' => $nombre, 'ruta' => $ruta, 'disco' => 'local',
            'sha256' => hash_file('sha256', $temporal),
            'tamano_bytes' => (int) filesize($temporal),
            'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'estado' => EnvioArchivo::SUBIDO, 'subido_por' => $usuario->id,
        ]);
    }

    private User $revisor;
}
