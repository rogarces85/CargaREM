<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Servicio;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Servicio de Salud del MVP, creado una sola vez por base de prueba.
     *
     * `establecimientos.servicio_id` es NOT NULL
     * (`2026_12_11_000000_establecimientos_servicio_id_obligatorio`): cada test
     * que crea un establecimiento necesita un servicio, y el MVP sirve a uno
     * solo (D-022). El código sale de `config('rem.servicio.codigo')`, igual
     * que en la aplicación: nunca se clava un id, que no significa lo mismo en
     * dos bases.
     *
     * `firstOrCreate` y no `create`: el test puede pedirlo sin saber si otro lo
     * pidió antes en el mismo caso. No se siembra `L1MinimumSeeder` porque crea
     * siete establecimientos y seis períodos, y eso movería los conteos de
     * `PanelTest`, `CompletitudTest` y `RendimientoTest`.
     */
    protected function servicioBase(): Servicio
    {
        return Servicio::firstOrCreate(
            ['codigo' => (string) config('rem.servicio.codigo')],
            ['nombre' => 'Servicio de Salud Osorno', 'region' => 'Los Lagos', 'activo' => true]
        );
    }
}
