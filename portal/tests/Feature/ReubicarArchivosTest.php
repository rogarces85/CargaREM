<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Envio;
use App\Models\EnvioArchivo;
use App\Models\Establecimiento;
use App\Models\Serie;
use App\Models\Servicio;
use App\Models\User;
use App\Support\RutaArchivo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * `rem:archivos:reubicar`: mudanza del árbol viejo (sin serie) al nuevo.
 *
 * Cada prueba protege una regla del comando: la simulación no toca nada, el
 * respaldo se verifica antes de mover, la segunda corrida no mueve, una fila
 * sin archivo no rompe, un archivo sin fila no se mueve y una colisión no
 * sobrescribe.
 */
class ReubicarArchivosTest extends TestCase
{
    use RefreshDatabase;

    private const VIEJA = 'envios/2026/09/123100/v1/archivo.xlsx';

    private Establecimiento $establecimiento;

    private Serie $serie;

    private Envio $envio;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake((string) config('rem.archivos.disco'));

        $servicio = Servicio::create(['codigo' => '23', 'nombre' => 'Servicio de Salud Osorno']);
        $this->establecimiento = Establecimiento::create([
            'codigo' => '123100', 'nombre' => 'Hospital Base', 'servicio_id' => $servicio->id,
        ]);
        $this->serie = Serie::create(['codigo' => 'A', 'nombre' => 'SERIE A']);
        $this->usuario = User::factory()->create(['activo' => true]);
        $this->envio = Envio::create([
            'establecimiento_id' => $this->establecimiento->id,
            'anio' => 2026,
            'mes' => 9,
            'estado' => Envio::RECIBIDO,
        ]);
    }

    /** Fila de `envio_archivos` con el patrón viejo y su archivo en disco. */
    private function archivoEnDisco(string $ruta = self::VIEJA, string $contenido = 'contenido'): EnvioArchivo
    {
        Storage::disk((string) config('rem.archivos.disco'))->put($ruta, $contenido);

        return $this->fila($ruta);
    }

    private function fila(string $ruta = self::VIEJA): EnvioArchivo
    {
        return $this->envio->archivos()->create([
            'serie_id' => $this->serie->id,
            'version' => 1,
            'es_vigente' => true,
            'nombre_original' => 'REM A 2026.xlsx',
            'ruta' => $ruta,
            'disco' => (string) config('rem.archivos.disco'),
            'sha256' => str_repeat('d', 64),
            'tamano_bytes' => 100,
            'mime' => 'application/vnd.ms-excel',
            'estado' => EnvioArchivo::VALIDO,
            'subido_por' => $this->usuario->id,
        ]);
    }

    private function nueva(): string
    {
        return RutaArchivo::archivo(2026, 9, 'A', '123100', 1, 'archivo.xlsx');
    }

    /** @return list<string> */
    private function respaldos(): array
    {
        $raiz = Storage::disk((string) config('rem.archivos.disco'))->path('');

        return array_values(array_filter(
            File::directories($raiz),
            fn (string $directorio): bool => str_contains(basename($directorio), 'envios.respaldo-'),
        ));
    }

    public function test_mueve_el_archivo_del_patron_viejo_al_nuevo_y_actualiza_la_ruta(): void
    {
        $archivo = $this->archivoEnDisco();
        $nueva = $this->nueva();

        $this->artisan('rem:archivos:reubicar', ['--ejecutar' => true])
            ->expectsOutputToContain('Movidos: 1')
            ->assertExitCode(0);

        Storage::disk('local')->assertMissing(self::VIEJA);
        Storage::disk('local')->assertExists($nueva);
        $this->assertSame($nueva, $archivo->fresh()->ruta);

        // El respaldo existe, tiene la copia del archivo y el volcado de la base.
        $respaldos = $this->respaldos();
        $this->assertCount(1, $respaldos, 'No se creó el respaldo obligatorio');
        $this->assertFileExists($respaldos[0].DIRECTORY_SEPARATOR.'envios'.DIRECTORY_SEPARATOR.'2026'.DIRECTORY_SEPARATOR.'09'.DIRECTORY_SEPARATOR.'123100'.DIRECTORY_SEPARATOR.'v1'.DIRECTORY_SEPARATOR.'archivo.xlsx');
        $this->assertFileExists($respaldos[0].DIRECTORY_SEPARATOR.'envio_archivos-antes.csv');
    }

    public function test_una_segunda_ejecucion_no_mueve_nada(): void
    {
        $archivo = $this->archivoEnDisco();
        $nueva = $this->nueva();

        $this->artisan('rem:archivos:reubicar', ['--ejecutar' => true])->assertExitCode(0);

        $this->artisan('rem:archivos:reubicar', ['--ejecutar' => true])
            ->expectsOutputToContain('Movidos: 0')
            ->expectsOutputToContain('Ya conformes: 1')
            ->assertExitCode(0);

        Storage::disk('local')->assertExists($nueva);
        $this->assertSame($nueva, $archivo->fresh()->ruta);
        $this->assertCount(1, $this->respaldos(), 'La segunda corrida no debía volver a respaldar');
    }

    public function test_sin_ejecutar_no_mueve_ni_toca_la_base(): void
    {
        $archivo = $this->archivoEnDisco();

        $this->artisan('rem:archivos:reubicar')
            ->expectsOutputToContain('Modo simulación')
            ->expectsOutputToContain('Movidos: 0')
            ->assertExitCode(0);

        Storage::disk('local')->assertExists(self::VIEJA);
        $this->assertSame(self::VIEJA, $archivo->fresh()->ruta);
        $this->assertSame([], $this->respaldos(), 'La simulación no debe crear respaldo');
    }

    public function test_una_fila_sin_archivo_se_informa_y_no_rompe(): void
    {
        $archivo = $this->fila();

        $this->artisan('rem:archivos:reubicar', ['--ejecutar' => true])
            ->expectsOutputToContain('Sin archivo: 1')
            ->expectsOutputToContain('Movidos: 0')
            ->assertExitCode(0);

        $this->assertSame(self::VIEJA, $archivo->fresh()->ruta);
        Storage::disk('local')->assertMissing(self::VIEJA);
    }

    public function test_un_archivo_sin_fila_no_se_mueve(): void
    {
        Storage::disk('local')->put('envios/2026/09/123100/v1/huerfano.xlsx', 'sin fila');
        Storage::disk('local')->put('envios/demo/2026/10/123100/A.xlsx', 'demo');

        $this->artisan('rem:archivos:reubicar', ['--ejecutar' => true])
            ->expectsOutputToContain('Huérfanos: 1')
            ->expectsOutputToContain('Huérfanos en demo (no se tocan): 1')
            ->expectsOutputToContain('Movidos: 0')
            ->assertExitCode(0);

        Storage::disk('local')->assertExists('envios/2026/09/123100/v1/huerfano.xlsx');
        Storage::disk('local')->assertExists('envios/demo/2026/10/123100/A.xlsx');
        Storage::disk('local')->assertMissing('envios/2026/09/A/123100/v1/huerfano.xlsx');
    }

    public function test_una_colision_de_destino_no_sobrescribe(): void
    {
        $archivo = $this->archivoEnDisco(self::VIEJA, 'original');
        $nueva = $this->nueva();
        Storage::disk('local')->put($nueva, 'ocupado');

        $this->artisan('rem:archivos:reubicar', ['--ejecutar' => true])
            ->expectsOutputToContain('Colisiones: 1')
            ->expectsOutputToContain('Movidos: 0')
            ->assertExitCode(0);

        $this->assertSame('ocupado', Storage::disk('local')->get($nueva));
        $this->assertSame('original', Storage::disk('local')->get(self::VIEJA));
        $this->assertSame(self::VIEJA, $archivo->fresh()->ruta);
    }
}
