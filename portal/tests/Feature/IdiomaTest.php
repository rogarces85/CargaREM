<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Requests\CrearEnvioRequest;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * El portal se sirve con APP_LOCALE=es (Constitución, principio 11).
 *
 * Durante mucho tiempo lang/es solo tuvo auth.php, así que cualquier
 * $request->validate() sin messages() propio caía al inglés: el encargado
 * leía "The name field is required." en un formulario en español.
 *
 * El primer test es la salvaguarda que importa: compara las claves del
 * original con las de la traducción. Si una actualización de Laravel añade
 * una regla nueva, la suite falla aquí en vez de que el mensaje aparezca en
 * inglés en producción.
 */
class IdiomaTest extends TestCase
{
    use RefreshDatabase;

    private User $encargado;

    /**
     * Reglas de validación traducidas, clave por clave y subarray por
     * subarray.
     */
    public function test_la_traduccion_cubre_todas_las_reglas_del_original(): void
    {
        $en = require lang_path('en/validation.php');
        $es = require lang_path('es/validation.php');

        // `attributes` existe en los dos archivos, pero solo el español lo
        // llena: es propio del idioma, no una regla que traducir.
        unset($en['attributes'], $es['attributes']);

        $this->assertSame(
            [],
            array_diff(array_keys($en), array_keys($es)),
            'Reglas sin traducir'
        );
        $this->assertSame(
            [],
            array_diff(array_keys($es), array_keys($en)),
            'Claves que no existen en el original'
        );

        // Las reglas compuestas (between, max, min, size, password…) tienen
        // una variante por tipo de dato. Una variante sin traducir deja el
        // mensaje a medio camino entre los dos idiomas.
        foreach ($en as $regla => $variantes) {
            if (! is_array($variantes)) {
                continue;
            }

            $this->assertIsArray($es[$regla], "La regla {$regla} debería tener variantes en español");
            $this->assertSame(
                [],
                array_diff(array_keys($variantes), array_keys($es[$regla])),
                "Variantes sin traducir en {$regla}"
            );
            $this->assertSame(
                [],
                array_diff(array_keys($es[$regla]), array_keys($variantes)),
                "Variantes que no existen en el original ({$regla})"
            );
        }
    }

    /**
     * Un mensaje real, pedido por HTTP, sale en español y nombra el campo tal
     * como lo lee el usuario, no como se llama la columna.
     */
    public function test_los_mensajes_de_validacion_salen_en_espanol(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $this->encargado = User::factory()->create(['activo' => true]);
        $this->encargado->assignRole('encargado');

        // aperturas.store es la ruta más barata con validación: no necesita
        // establecimientos ni períodos montados para llegar al validador.
        $this->actingAs($this->encargado)
            ->post(route('aperturas.store'), [
                'establecimiento_id' => 999999,
            ]);

        $errores = session('errors');

        $anio = (string) $errores->first('anio');
        $this->assertSame('El campo año es obligatorio.', $anio);

        $establecimiento = (string) $errores->first('establecimiento_id');
        $this->assertStringContainsString('establecimiento', $establecimiento);
        $this->assertStringNotContainsString('establecimiento_id', $establecimiento, 'El mensaje no debe nombrar la columna');
        $this->assertStringNotContainsString('The ', $establecimiento);

        // El mensaje que el usuario ve cuando deja vacío el campo obligatorio
        // de un alta de envío. Va por el validador directo porque en la ruta
        // HTTP la autorización de CrearEnvioRequest corta antes (403) cuando
        // no hay establecimiento: ahí el validador nunca llega a correr.
        $validador = Validator::make([], (new CrearEnvioRequest)->rules());

        $mensaje = (string) $validador->errors()->first('establecimiento_id');

        $this->assertStringContainsString('obligatorio', $mensaje);
        $this->assertStringContainsString('establecimiento', $mensaje);
        $this->assertStringNotContainsString('The ', $mensaje);
        $this->assertStringNotContainsString('establecimiento_id', $mensaje);
    }
}
