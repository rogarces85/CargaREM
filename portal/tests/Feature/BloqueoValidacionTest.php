<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\ValidacionOcupadaException;
use App\Validacion\BloqueoValidacion;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Semáforo de validaciones concurrentes (T-F2-29).
 *
 * Cubre las dos mitades del candado: el semáforo en sí (que se ocupen los
 * huecos, que la tercera validación espere y falle, que el `finally` libere
 * aunque la tarea explote) y el TTL, que es lo que decide si el límite de dos
 * validaciones concurrentes se respeta cuando el servidor va cargado.
 */
class BloqueoValidacionTest extends TestCase
{
    /**
     * Lee `ttl()`, que es privado a propósito: el TTL es una decisión interna
     * del semáforo, no parte de su API.
     */
    private function ttl(BloqueoValidacion $bloqueo): int
    {
        $metodo = new ReflectionMethod($bloqueo, 'ttl');
        $metodo->setAccessible(true);

        return (int) $metodo->invoke($bloqueo);
    }

    public function test_ejecuta_la_tarea_y_libera_el_hueco(): void
    {
        $bloqueo = new BloqueoValidacion(slots: 2, esperaSegundos: 1);

        $resultado = $bloqueo->conSlot(fn () => 'hecho');

        $this->assertSame('hecho', $resultado);
        $this->assertSame(0, $bloqueo->ocupados());
    }

    public function test_admite_dos_validaciones_a_la_vez(): void
    {
        $bloqueo = new BloqueoValidacion(slots: 2, esperaSegundos: 0);

        // Anidados: el de fuera ocupa un hueco y el de dentro el otro.
        $resultado = $bloqueo->conSlot(
            fn () => $bloqueo->conSlot(fn () => 'dos')
        );

        $this->assertSame('dos', $resultado);
    }

    public function test_la_tercera_espera_y_luego_falla(): void
    {
        $bloqueo = new BloqueoValidacion(slots: 2, esperaSegundos: 0);

        // Ocupa los dos huecos a mano.
        $this->assertSame(0, $bloqueo->ocupados());

        $bloqueo->conSlot(function () use ($bloqueo) {
            $bloqueo->conSlot(function () use ($bloqueo) {
                // Aquí dentro los dos huecos están ocupados.
                try {
                    $bloqueo->conSlot(fn () => 'no debería');
                    $this->fail('Debería rechazar la tercera validación');
                } catch (ValidacionOcupadaException $e) {
                    $this->assertSame('APP-ENV-008', $e->codigo);
                    $this->assertStringContainsString('2 validaciones', $e->getMessage());
                }
            });
        });
    }

    public function test_libera_el_hueco_aunque_la_tarea_falle(): void
    {
        $bloqueo = new BloqueoValidacion(slots: 1, esperaSegundos: 0);

        try {
            $bloqueo->conSlot(function () {
                throw new \RuntimeException('la validación explotó');
            });
        } catch (\RuntimeException) {
            // esperado
        }

        // El hueco quedó libre: otra validación entra sin esperar.
        $this->assertSame('segunda', $bloqueo->conSlot(fn () => 'segunda'));
        $this->assertSame(0, $bloqueo->ocupados());
    }

    public function test_cuenta_los_huecos_ocupados(): void
    {
        $bloqueo = new BloqueoValidacion(slots: 3, esperaSegundos: 0);

        $this->assertSame(0, $bloqueo->ocupados());

        $bloqueo->conSlot(function () use ($bloqueo) {
            $this->assertSame(1, $bloqueo->ocupados());
        });
    }

    public function test_toma_la_configuracion_del_portal(): void
    {
        config(['rem.validacion.concurrentes' => 2]);

        $bloqueo = app(BloqueoValidacion::class);

        $this->assertSame(0, $bloqueo->ocupados());
    }

    /**
     * Un TTL igual al timeout deja el hueco libre mientras el proceso todavía
     * trabaja: el timeout se comprueba AL FINAL de la validación (ENV-030), así
     * que un proceso que se pasa de sus 90 s sigue ocupando memoria con el
     * candado ya vencido, y entra un tercero. El TTL tiene que sobrevivir a la
     * validación más lenta posible, con margen.
     */
    public function test_el_ttl_del_candado_supera_el_timeout_de_validacion(): void
    {
        $timeout = (int) config('rem.validacion.timeout_segundos');

        $ttl = $this->ttl(new BloqueoValidacion);

        $this->assertGreaterThan($timeout, $ttl, 'El candado no puede vencer antes que la validación');
        $this->assertGreaterThanOrEqual($timeout * 2, $ttl, 'El margen tiene que cubrir una validación que se pasa de su timeout');
    }

    /**
     * El otro extremo: si el TTL es enorme, un proceso que muere sin liberar
     * deja el hueco ocupado durante toda la jornada. Con dos huecos, medio
     * semáforo perdido es media aplicación caída.
     */
    public function test_el_ttl_no_deja_un_hueco_ocupado_demasiado_tiempo(): void
    {
        $ttl = $this->ttl(new BloqueoValidacion);

        $this->assertLessThanOrEqual(600, $ttl, 'Un TTL de más de 10 minutos convierte un proceso muerto en un hueco perdido');
    }
}
