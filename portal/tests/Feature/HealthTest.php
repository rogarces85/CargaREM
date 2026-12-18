<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_responde_ok_cuando_base_y_almacen_funcionan(): void
    {
        $response = $this->get('/health');

        $response->assertStatus(200);
        $response->assertJson([
            'status' => 'ok',
            'checks' => [
                'db' => 'ok',
                'storage' => 'ok',
            ],
        ]);
    }

    public function test_no_expone_el_entorno_ni_la_version_de_laravel(): void
    {
        $response = $this->get('/health');

        $response->assertOk();

        $datos = $response->json();

        $this->assertIsArray($datos);
        $this->assertArrayNotHasKey('entorno', $datos);
        $this->assertArrayNotHasKey('version', $datos);
        $this->assertSame(['status', 'checks', 'hora'], array_keys($datos));

        $contenido = (string) $response->getContent();
        $this->assertStringNotContainsString('"entorno"', $contenido);
        $this->assertStringNotContainsString('"version"', $contenido);
        $this->assertStringNotContainsString(app()->environment(), $contenido);
        $this->assertStringNotContainsString(app()->version(), $contenido);
    }

    public function test_devuelve_503_sin_filtrar_el_detalle_cuando_la_base_falla(): void
    {
        // Conexión deliberadamente rota: puerto cerrado. La ruta es pública,
        // así que la respuesta no puede revelar el mensaje del driver.
        config([
            'database.connections.rota' => [
                'driver' => 'mysql',
                'host' => '127.0.0.1',
                'port' => '1',
                'database' => 'no_existe',
                'username' => 'no_existe',
                'password' => 'no_existe',
                'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci',
                'prefix' => '',
                'strict' => true,
            ],
            'database.default' => 'rota',
        ]);
        DB::purge('rota');

        $response = $this->get('/health');

        $response->assertStatus(503);
        $response->assertJsonPath('status', 'degraded');
        $response->assertJsonPath('checks.db', 'fail');
        $this->assertArrayNotHasKey('entorno', (array) $response->json());
        $this->assertArrayNotHasKey('version', (array) $response->json());
        $this->assertStringNotContainsString('SQLSTATE', $response->getContent());
        $this->assertStringNotContainsString('Access denied', $response->getContent());
    }
}
