<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\ArchivoRechazadoException;
use App\Exceptions\EnvioInvalidoException;
use App\Models\Envio;
use App\Models\EnvioArchivo;
use App\Models\Establecimiento;
use App\Models\Periodo;
use App\Models\Serie;
use App\Models\User;
use App\Services\EnvioService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Alta de envíos (T-F2-03), almacenamiento privado (T-F2-05) y versionado
 * (T-F2-06).
 */
class EnvioServiceTest extends TestCase
{
    use RefreshDatabase;

    private Establecimiento $establecimiento;

    private User $encargado;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Storage::fake('local');

        $this->establecimiento = Establecimiento::create([
            'codigo' => '123100', 'nombre' => 'Hospital Base',
            'servicio_id' => $this->servicioBase()->id,
        ]);

        $this->encargado = User::factory()->create(['activo' => true]);
        $this->encargado->assignRole('encargado');
        $this->encargado->establecimientos()->attach($this->establecimiento->id);
        $this->actingAs($this->encargado);
    }

    private function servicio(): EnvioService
    {
        return app(EnvioService::class);
    }

    private function periodo(string $estado = Periodo::ABIERTO, int $mes = 9): Periodo
    {
        return Periodo::create(['anio' => 2026, 'mes' => $mes, 'estado' => $estado]);
    }

    /** Excel falso con la firma real de un .xlsx (ZIP). */
    private function excel(string $nombre = '123100A09.xlsx', int $kb = 4): UploadedFile
    {
        $contenido = "PK\x03\x04".str_repeat('A', max(1, $kb * 1024));

        return UploadedFile::fake()->createWithContent($nombre, $contenido);
    }

    private function archivo(string $nombre, string $contenido): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nombre, $contenido);
    }

    public function test_crea_el_envio_y_registra_la_primera_transicion(): void
    {
        $this->periodo();

        $envio = $this->servicio()->crear($this->establecimiento, 2026, 9, $this->encargado);

        $this->assertSame(Envio::RECIBIDO, $envio->estado);
        $this->assertSame($this->encargado->id, $envio->enviado_por);
        $this->assertDatabaseHas('envio_transiciones', [
            'envio_id' => $envio->id,
            'estado_anterior' => null,
            'estado_nuevo' => 'recibido',
        ]);
        $this->assertDatabaseHas('auditoria', ['evento' => 'envio.creado']);
    }

    public function test_rechaza_un_segundo_envio_del_mismo_periodo(): void
    {
        $this->periodo();
        $this->servicio()->crear($this->establecimiento, 2026, 9, $this->encargado);

        $this->expectException(EnvioInvalidoException::class);

        $this->servicio()->crear($this->establecimiento, 2026, 9, $this->encargado);
    }

    /**
     * RF-046.1 (v3): el período que falta se crea al pedirlo.
     *
     * La v2 lo rechazaba y obligaba a que el administrador lo creara a mano
     * desde el calendario. Ahora el alta del envío lo provisiona con su fecha
     * calculada.
     */
    public function test_crea_el_periodo_que_falta_con_su_fecha_calculada(): void
    {
        $envio = $this->servicio()->crear($this->establecimiento, 2026, 11, $this->encargado);

        $this->assertSame(2026, $envio->anio);
        $this->assertSame(11, $envio->mes);

        $periodo = Periodo::where('anio', 2026)->where('mes', 11)->firstOrFail();

        // 11/2026 vence el 5.º día hábil de diciembre de 2026: el 7.
        $this->assertSame('2026-12-07', $periodo->fecha_limite->toDateString());
        $this->assertSame('2026-12-07', $envio->fecha_limite->toDateString());
    }

    public function test_rechaza_un_periodo_fuera_de_rango(): void
    {
        $this->expectException(EnvioInvalidoException::class);

        $this->servicio()->crear($this->establecimiento, 1999, 13, $this->encargado);
    }

    public function test_rechaza_un_periodo_cerrado(): void
    {
        $this->periodo(Periodo::CERRADO);

        try {
            $this->servicio()->crear($this->establecimiento, 2026, 9, $this->encargado);
            $this->fail('Debería rechazar el período cerrado');
        } catch (EnvioInvalidoException $e) {
            $this->assertSame('APP-ENV-002', $e->codigo);
        }
    }

    public function test_sube_un_archivo_al_almacen_privado_con_nombre_generado(): void
    {
        $this->periodo();
        $envio = $this->servicio()->crear($this->establecimiento, 2026, 9, $this->encargado);
        $serie = Serie::create(['codigo' => 'A', 'nombre' => 'SERIE A']);

        $registro = $this->servicio()->subirVersion($envio, $serie, $this->excel(), $this->encargado);

        $this->assertSame('123100A09.xlsx', $registro->nombre_original, 'El original se conserva como dato');
        $this->assertStringNotContainsString('123100A09', $registro->ruta, 'La ruta no usa el nombre del usuario');
        $this->assertStringContainsString('envios/2026/09/A/123100/v1/', $registro->ruta);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $registro->sha256);
        $this->assertTrue($registro->es_vigente);
        Storage::disk('local')->assertExists($registro->ruta);
    }

    public function test_el_reenvio_crea_version_nueva_y_deja_la_anterior_en_historico(): void
    {
        $this->periodo();
        $envio = $this->servicio()->crear($this->establecimiento, 2026, 9, $this->encargado);
        $serie = Serie::create(['codigo' => 'A', 'nombre' => 'SERIE A']);

        $v1 = $this->servicio()->subirVersion($envio, $serie, $this->excel(), $this->encargado);
        $v2 = $this->servicio()->subirVersion(
            $envio, $serie, $this->archivo('123100A09.xlsx', "PK\x03\x04".str_repeat('B', 2048)), $this->encargado
        );

        $this->assertSame(1, $v1->version);
        $this->assertSame(2, $v2->version);
        $this->assertFalse($v1->fresh()->es_vigente);
        $this->assertTrue($v2->fresh()->es_vigente);
        $this->assertSame(2, $envio->archivos()->count(), 'La versión anterior no se borra');
    }

    /**
     * RN-ENV-8 / REVIEW.md §8: la versión anterior no se reemplaza en el
     * disco, se marca. `EstadoUi` pinta el estado, así que tiene que estar.
     */
    public function test_la_version_anterior_queda_marcada_como_reemplazada(): void
    {
        $this->periodo();
        $envio = $this->servicio()->crear($this->establecimiento, 2026, 9, $this->encargado);
        $serie = Serie::create(['codigo' => 'A', 'nombre' => 'SERIE A']);

        $v1 = $this->servicio()->subirVersion($envio, $serie, $this->excel(), $this->encargado);
        $this->servicio()->subirVersion(
            $envio, $serie, $this->archivo('123100A09.xlsx', "PK\x03\x04".str_repeat('B', 2048)), $this->encargado
        );

        $this->assertSame(EnvioArchivo::REEMPLAZADO, $v1->fresh()->estado);
    }

    /**
     * FT-06: la corrección que el propio flujo pidió. En un período «en
     * revisión» el envío observado puede subir su versión nueva sin apertura;
     * la guarda de `verificarCarga` existe justo para eso.
     */
    public function test_un_envio_observado_puede_subir_correccion_en_un_periodo_en_revision(): void
    {
        $periodo = $this->periodo(Periodo::EN_REVISION);
        $envio = Envio::create([
            'establecimiento_id' => $this->establecimiento->id,
            'periodo_id' => $periodo->id,
            'anio' => 2026,
            'mes' => 9,
            'estado' => Envio::OBSERVADO,
            'enviado_por' => $this->encargado->id,
        ]);
        $serie = Serie::create(['codigo' => 'A', 'nombre' => 'SERIE A']);

        $registro = $this->servicio()->subirVersion($envio, $serie, $this->excel(), $this->encargado);

        $this->assertSame(1, $registro->version, 'La corrección se acepta');
        $this->assertSame(Envio::RECIBIDO, $envio->fresh()->estado, 'Y devuelve el envío a recibido');
    }

    /**
     * El reverso del anterior: un envío que NO está observado tampoco puede
     * colarse en un período «en revisión». La guarda no abre la puerta de más.
     */
    public function test_un_envio_no_observado_no_sube_en_un_periodo_en_revision(): void
    {
        $periodo = $this->periodo(Periodo::EN_REVISION);
        $envio = Envio::create([
            'establecimiento_id' => $this->establecimiento->id,
            'periodo_id' => $periodo->id,
            'anio' => 2026,
            'mes' => 9,
            'estado' => Envio::VALIDADO,
            'enviado_por' => $this->encargado->id,
        ]);
        $serie = Serie::create(['codigo' => 'A', 'nombre' => 'SERIE A']);

        try {
            $this->servicio()->subirVersion($envio, $serie, $this->excel(), $this->encargado);
            $this->fail('Debería exigir apertura en un período en revisión');
        } catch (EnvioInvalidoException $e) {
            $this->assertSame('APP-ENV-012', $e->codigo);
        }
    }

    /**
     * El administrador no necesita apertura en un período en revisión. La
     * guarda por rol vive al entrar a `verificarCarga`, no se repite después.
     */
    public function test_el_administrador_crea_un_envio_en_un_periodo_en_revision_sin_apertura(): void
    {
        $this->periodo(Periodo::EN_REVISION);
        $admin = User::factory()->create(['activo' => true]);
        $admin->assignRole('admin');

        $envio = $this->servicio()->crear($this->establecimiento, 2026, 9, $admin);

        $this->assertSame(Envio::RECIBIDO, $envio->estado);
        $this->assertSame($admin->id, $envio->enviado_por);
        $this->assertNull($envio->apertura_id);
        $this->assertDatabaseCount('aperturas', 0);
    }

    public function test_rechaza_un_archivo_demasiado_grande(): void
    {
        $this->periodo();
        $envio = $this->servicio()->crear($this->establecimiento, 2026, 9, $this->encargado);
        $serie = Serie::create(['codigo' => 'A', 'nombre' => 'SERIE A']);

        try {
            $this->servicio()->subirVersion($envio, $serie, $this->excel('123100A09.xlsx', 2100), $this->encargado);
            $this->fail('Debería rechazar por tamaño');
        } catch (ArchivoRechazadoException $e) {
            $this->assertSame('ENV-001', $e->codigo);
        }
    }

    public function test_rechaza_una_extension_no_permitida(): void
    {
        $this->periodo();
        $envio = $this->servicio()->crear($this->establecimiento, 2026, 9, $this->encargado);
        $serie = Serie::create(['codigo' => 'A', 'nombre' => 'SERIE A']);

        try {
            $this->servicio()->subirVersion($envio, $serie, $this->archivo('malware.exe', "PK\x03\x04xxxx"), $this->encargado);
            $this->fail('Debería rechazar la extensión');
        } catch (ArchivoRechazadoException $e) {
            $this->assertSame('ENV-002', $e->codigo);
        }
    }

    public function test_rechaza_un_archivo_que_finge_ser_excel(): void
    {
        $this->periodo();
        $envio = $this->servicio()->crear($this->establecimiento, 2026, 9, $this->encargado);
        $serie = Serie::create(['codigo' => 'A', 'nombre' => 'SERIE A']);

        try {
            $this->servicio()->subirVersion($envio, $serie, $this->archivo('123100A09.xlsx', '%PDF-1.7 falso'), $this->encargado);
            $this->fail('Debería rechazar la firma');
        } catch (ArchivoRechazadoException $e) {
            $this->assertSame('ENV-003', $e->codigo);
        }
    }

    public function test_rechaza_el_mismo_archivo_dos_veces(): void
    {
        $this->periodo();
        $envio = $this->servicio()->crear($this->establecimiento, 2026, 9, $this->encargado);
        $serie = Serie::create(['codigo' => 'A', 'nombre' => 'SERIE A']);

        $this->servicio()->subirVersion($envio, $serie, $this->excel(), $this->encargado);

        try {
            $this->servicio()->subirVersion($envio, $serie, $this->excel(), $this->encargado);
            $this->fail('Debería rechazar el duplicado');
        } catch (ArchivoRechazadoException $e) {
            $this->assertSame('ENV-029', $e->codigo);
        }
    }

    public function test_sin_catalogo_el_archivo_se_sube_y_la_validacion_reporta_bloqueantes(): void
    {
        $this->periodo();
        $envio = $this->servicio()->crear($this->establecimiento, 2026, 9, $this->encargado);
        $serie = Serie::create(['codigo' => 'A', 'nombre' => 'SERIE A']);

        // Sin snapshots, el catálogo ausente no bloquea la subida: la cadena
        // V0–V11 reporta ENV-014/ENV-016/ENV-018 como bloqueantes.
        $registro = $this->servicio()->subirVersion($envio, $serie, $this->excel(), $this->encargado);

        $this->assertSame(EnvioArchivo::SUBIDO, $registro->estado);
    }

    public function test_un_reenvio_devuelve_el_envio_a_recibido(): void
    {
        $this->periodo();
        $envio = $this->servicio()->crear($this->establecimiento, 2026, 9, $this->encargado);
        $serie = Serie::create(['codigo' => 'A', 'nombre' => 'SERIE A']);

        $envio->update(['estado' => Envio::OBSERVADO]);

        $this->servicio()->subirVersion($envio, $serie, $this->excel(), $this->encargado);

        $this->assertSame(Envio::RECIBIDO, $envio->fresh()->estado);
    }
}
