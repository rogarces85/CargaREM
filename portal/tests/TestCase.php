<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Servicio;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable as UserContract;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * `actingAs()` delega en `be()`: aquí se siembra en la sesión de prueba la
     * versión con la que EnsureUserIsActive valida una sesión autenticada.
     *
     * Sin esto, una sesión de prueba creada con actingAs no tendría el sello
     * `auth_session_version` y el middleware la trataría como sesión heredada.
     * Se hace solo en tests: la lógica de producción no cambia y una sesión
     * real sin sello sigue siendo rechazada.
     */
    public function be(UserContract $user, $guard = null)
    {
        parent::be($user, $guard);

        if ($user instanceof User && ($guard === null || $guard === 'web')) {
            $this->withSession([
                'auth_session_version' => (int) $user->session_version,
            ]);
        }

        return $this;
    }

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
