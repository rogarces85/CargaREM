<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * SEC-03: CSP con nonce por respuesta y sin 'unsafe-inline' en script-src.
 *
 * Se comprueba la cabecera enviada y el HTML que se sirve de verdad: cada
 * <script> (los inline de tema/modales/contadores y los módulos de Vite) debe
 * llevar el mismo nonce que autoriza la CSP de esa respuesta.
 */
class CspNonceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_cada_respuesta_genera_un_nonce_distinto(): void
    {
        $primera = $this->get('/login');
        $segunda = $this->get('/login');

        $primera->assertOk();
        $segunda->assertOk();

        $noncePrimera = $this->nonceDeLaRespuesta($primera);
        $nonceSegunda = $this->nonceDeLaRespuesta($segunda);

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{40}$/', $noncePrimera);
        $this->assertNotSame($noncePrimera, $nonceSegunda, 'El nonce debe ser nuevo en cada respuesta');

        $csp = (string) $segunda->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("script-src 'self' 'nonce-{$nonceSegunda}'", $csp);
        $this->assertStringNotContainsString("'unsafe-inline'", $this->directiva($csp, 'script-src'));
        $this->assertStringContainsString("'unsafe-inline'", $this->directiva($csp, 'style-src'));
    }

    public function test_el_login_entrega_el_nonce_a_la_vista_y_a_los_tags_de_vite(): void
    {
        $respuesta = $this->get('/login');
        $respuesta->assertOk();

        $nonce = $this->nonceDeLaRespuesta($respuesta);
        $html = (string) $respuesta->getContent();

        $this->assertStringContainsString('<script nonce="'.$nonce.'">', $html, 'El script inline del tema debe llevar el nonce');
        $this->assertStringContainsString('nonce="'.$nonce.'"', $html, 'Los tags de @vite deben heredar el nonce');
        $this->assertTodosLosScriptsLlevanElNonce($respuesta, $nonce);
    }

    public function test_panel_revision_reenvio_usuarios_y_asignaciones_renderizan_scripts_con_nonce(): void
    {
        $admin = $this->crearUsuario('admin@ssosorno.cl', 'admin');
        $revisor = $this->crearUsuario('revisor@ssosorno.cl', 'revisor');

        $rutas = [
            '/panel',
            '/revision',
            '/revision/reenvio',
            '/admin/usuarios/create',
            '/admin/usuarios/'.$revisor->id.'/edit',
            '/admin/asignaciones/'.$revisor->id.'/edit',
        ];

        foreach ($rutas as $ruta) {
            $respuesta = $this->actingAs($admin)->get($ruta);

            $respuesta->assertOk();
            $nonce = $this->nonceDeLaRespuesta($respuesta);

            $this->assertTodosLosScriptsLlevanElNonce($respuesta, $nonce);
        }
    }

    public function test_ningun_script_inline_de_las_vistas_carece_de_nonce(): void
    {
        $infractoras = [];
        $inlineRevisados = 0;

        $archivos = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(resource_path('views'), RecursiveDirectoryIterator::SKIP_DOTS)
        );

        foreach ($archivos as $archivo) {
            if (! $archivo->isFile() || ! str_ends_with($archivo->getFilename(), '.blade.php')) {
                continue;
            }

            $contenido = (string) file_get_contents($archivo->getPathname());

            preg_match_all('/<script\b([^>]*)>/i', $contenido, $coincidencias);

            foreach ($coincidencias[1] as $atributos) {
                if (preg_match('/\bsrc\s*=/i', $atributos) === 1) {
                    continue;
                }

                $inlineRevisados++;

                if (! str_contains($atributos, 'nonce="{{ Vite::cspNonce() }}"')) {
                    $infractoras[] = str_replace(resource_path('views').DIRECTORY_SEPARATOR, '', $archivo->getPathname());
                }
            }
        }

        $this->assertGreaterThanOrEqual(5, $inlineRevisados, 'Deben encontrarse los scripts inline conocidos de las vistas');
        $this->assertSame(
            [],
            array_values(array_unique($infractoras)),
            'Estos archivos tienen un <script> inline sin nonce: '.implode(', ', $infractoras)
        );
    }

    private function crearUsuario(string $email, string $rol): User
    {
        $usuario = User::factory()->create([
            'name' => 'Usuario '.$rol,
            'email' => $email,
            'password' => Hash::make('ClaveLargaSegura123'),
            'activo' => true,
        ]);

        $usuario->assignRole($rol);

        return $usuario;
    }

    private function nonceDeLaRespuesta(TestResponse $respuesta): string
    {
        $csp = (string) $respuesta->headers->get('Content-Security-Policy');

        $this->assertNotSame('', $csp, 'La respuesta debe llevar Content-Security-Policy');

        $directiva = $this->directiva($csp, 'script-src');

        $this->assertStringNotContainsString("'unsafe-inline'", $directiva, 'script-src no debe permitir unsafe-inline');
        $this->assertMatchesRegularExpression("/^'self' 'nonce-([A-Za-z0-9]{40})'$/", trim($directiva), 'script-src debe ser self + nonce');

        preg_match("/'nonce-([A-Za-z0-9]{40})'/", $directiva, $coincidencia);

        return $coincidencia[1];
    }

    private function directiva(string $csp, string $nombre): string
    {
        foreach (explode(';', $csp) as $parte) {
            $parte = trim($parte);

            if (str_starts_with($parte, $nombre.' ')) {
                return trim(substr($parte, strlen($nombre) + 1));
            }
        }

        return '';
    }

    private function assertTodosLosScriptsLlevanElNonce(TestResponse $respuesta, string $nonce): void
    {
        $html = (string) $respuesta->getContent();

        preg_match_all('/<script\b([^>]*)>/i', $html, $coincidencias);

        $this->assertNotEmpty($coincidencias[1], 'La página debe incluir sus scripts');

        foreach ($coincidencias[1] as $atributos) {
            $this->assertMatchesRegularExpression(
                '/\bnonce="'.preg_quote($nonce, '/').'"/',
                $atributos,
                'Todo <script> renderizado debe llevar el nonce de la CSP; se encontró: <script'.$atributos.'>'
            );
        }
    }
}
