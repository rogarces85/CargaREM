<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\EnvioArchivo;
use App\Models\Establecimiento;
use App\Models\Periodo;
use App\Models\Serie;
use App\Models\User;
use App\Models\ValidadorEjecucion;
use App\Rules\ZipSeguro;
use App\Services\EnvioService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;
use ZipArchive;

/**
 * Endurecimiento (T-F6-01 a T-F6-04).
 */
class SeguridadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_las_respuestas_llevan_las_cabeceras_de_seguridad(): void
    {
        $respuesta = $this->get('/login');

        $respuesta->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_la_csp_es_restrictiva(): void
    {
        $csp = $this->get('/login')->headers->get('Content-Security-Policy');

        $this->assertNotEmpty($csp);
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        // No se permite cargar scripts de cualquier origen.
        $this->assertStringNotContainsString('script-src *', $csp);
        $this->assertStringNotContainsString('https:', explode(';', $csp)[0]);

        // SEC-03: script-src admite solo el propio origen y el nonce de esta
        // respuesta; nada de 'unsafe-inline'. style-src conserva la excepción
        // hasta SEC-03b.
        $this->assertMatchesRegularExpression(
            "/script-src 'self' 'nonce-[A-Za-z0-9]{40}'(?:;|$)/",
            $csp,
            'script-src debe llevar el nonce de la respuesta'
        );
        $this->assertSame(
            0,
            preg_match("/script-src[^;]*'unsafe-inline'/", $csp),
            "script-src no debe permitir 'unsafe-inline'"
        );
        $this->assertMatchesRegularExpression(
            "/style-src [^;]*'unsafe-inline'/",
            $csp,
            "style-src conserva 'unsafe-inline' hasta SEC-03b"
        );
    }

    public function test_hsts_solo_aparece_con_https(): void
    {
        $respuesta = $this->get('/login');

        $this->assertNull($respuesta->headers->get('Strict-Transport-Security'));
    }

    /**
     * Ninguna ruta de escritura queda fuera de la protección CSRF.
     *
     * **Sin reflexión.** La versión anterior leía `middlewareGroups` del kernel
     * con `ReflectionClass` y comprobaba que `PreventRequestForgery` estuviera en
     * el grupo `web`. Eso verificaba la configuración de Laravel, no el portal:
     * si esa línea desapareciera, fallarían muchísimas cosas más y este test
     * sería el último aviso útil. Además miraba cuatro rutas escritas a mano.
     *
     * Ahora se recorre **todo el router** y, para cada ruta que escribe
     * (POST/PUT/PATCH/DELETE), se pide al router el stack de middleware ya
     * resuelto —`gatherRouteMiddleware()`, API pública— y se exige que incluya
     * `PreventRequestForgery`. Eso es el middleware que va a correr de verdad:
     * cubre el grupo `web`, un `withoutMiddleware`, y cualquier ruta nueva que
     * alguien registre fuera del grupo.
     *
     * En `testing` Laravel omite la comprobación (`runningUnitTests()` en
     * `PreventRequestForgery`), así que no se puede provocar un 419 real. Lo que sí
     * se verifica es que el middleware está en la cadena de cada ruta.
     *
     * **Excepción documentada:** `PUT /storage/{path}`
     * (`storage.local.upload`). La registra `FilesystemServiceProvider` porque
     * `config/filesystems.php` declara `'serve' => true` en el disco local, y
     * queda fuera del grupo `web` a propósito: no lleva CSRF ni sesión porque
     * se autentica con **URL firmada**. Exigirle CSRF rompería la subida
     * directa a almacenamiento.
     */
    public function test_todas_las_rutas_de_escritura_pasan_por_csrf(): void
    {
        $router = $this->routerConMiddleware();

        $exceptuadas = [
            // Firmada, no con sesión: ver el docblock. Su verificación vive en
            // `ReceiveFile`, que comprueba la firma de la URL.
            'storage/{path}',
        ];

        $sinProteccion = [];
        $revisadas = 0;

        foreach ($router->getRoutes() as $ruta) {
            $metodos = array_intersect($ruta->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']);

            if ($metodos === [] || in_array($ruta->uri(), $exceptuadas, true)) {
                continue;
            }

            $revisadas++;

            $middleware = $this->middlewareResuelto($ruta, $router);

            if (! in_array(PreventRequestForgery::class, $middleware, true)) {
                $sinProteccion[] = $ruta->uri().' ['.implode('|', $metodos).']';
            }
        }

        // Salvaguarda: si el recorrido deja de encontrar rutas, el verde sería
        // vacío. El portal tiene 38 rutas de escritura al escribir esto (39
        // menos la de storage, que va exceptuada).
        $this->assertGreaterThan(
            30,
            $revisadas,
            "Solo se revisaron {$revisadas} rutas de escritura: el recorrido no está viendo el router entero"
        );

        $this->assertSame(
            [],
            $sinProteccion,
            'Estas rutas de escritura no pasan por CSRF: '.implode(', ', $sinProteccion)
        );
    }

    /**
     * Las cuatro rutas críticas del flujo, por nombre.
     *
     * Complementa al recorrido genérico: si alguien renombra o pierde una de
     * estas rutas, el recorrido anterior no lo notaría (seguiría revisando las
     * demás) y el portal perdería una acción del flujo.
     */
    public function test_las_rutas_criticas_del_flujo_siguen_existiendo_y_protegidas(): void
    {
        $router = $this->routerConMiddleware();

        foreach (['envios.store', 'envios.subir', 'revision.aprobar', 'revision.observar'] as $nombre) {
            $ruta = collect($router->getRoutes())->first(fn ($r) => $r->getName() === $nombre);

            $this->assertNotNull($ruta, "Falta la ruta {$nombre}");

            $middleware = $this->middlewareResuelto($ruta, $router);

            $this->assertContains(PreventRequestForgery::class, $middleware, "La ruta {$nombre} no pasa por CSRF");
        }
    }

    public function test_rechaza_una_bomba_de_descompresion(): void
    {
        $ruta = tempnam(sys_get_temp_dir(), 'bomba').'.zip';

        $zip = new ZipArchive;
        $zip->open($ruta, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        // 20 MB de ceros comprimen a unos pocos KB: ratio altísimo.
        $zip->addFromString('hoja.xml', str_repeat("\0", 20 * 1024 * 1024));
        $zip->close();

        $archivo = new UploadedFile($ruta, 'bomba.xlsx', null, null, true);

        $validador = Validator::make(
            ['archivo' => $archivo],
            ['archivo' => [new ZipSeguro]]
        );

        $this->assertTrue($validador->fails(), 'Un ZIP que se expande 20 MB debe rechazarse');
        $this->assertStringContainsString('expande', $validador->errors()->first('archivo'));

        @unlink($ruta);
    }

    public function test_acepta_un_zip_normal(): void
    {
        $ruta = tempnam(sys_get_temp_dir(), 'normal').'.zip';

        $zip = new ZipArchive;
        $zip->open($ruta, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('xl/workbook.xml', '<workbook/>'.str_repeat('a', 500));
        $zip->close();

        $archivo = new UploadedFile($ruta, 'normal.xlsx', null, null, true);

        $validador = Validator::make(['archivo' => $archivo], ['archivo' => [new ZipSeguro]]);

        $this->assertFalse($validador->fails(), 'Un xlsx pequeño y normal debe pasar');

        @unlink($ruta);
    }

    /**
     * Una zip bomb con forma de .xlsx: 5 MB de ceros comprimen a unos 5 KB.
     *
     * Lleva las entradas [Content_Types].xml y xl/workbook.xml para que
     * `fileinfo` reconozca el MIME como xlsx y el archivo llegue a ZipSeguro.
     * Sin ellas moriría en la regla `mimes` y el test pasaría por el motivo
     * equivocado.
     */
    private function bombaXlsx(string $nombre = 'bomba.xlsx'): UploadedFile
    {
        $ruta = tempnam(sys_get_temp_dir(), 'bomba').'.zip';

        $zip = new ZipArchive;
        $zip->open($ruta, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $zip->addFromString(
            '[Content_Types].xml',
            '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="xml" ContentType="application/xml"/></Types>'
        );
        $zip->addFromString(
            'xl/workbook.xml',
            '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheets/></workbook>'
        );

        // 5 MB de ceros: comprimen a ~5 KB, ratio ~980x (MAX_RATIO = 100).
        $zip->addFromString('xl/bomba.xml', str_repeat("\0", 5 * 1024 * 1024));
        $zip->close();

        return new UploadedFile(
            $ruta,
            $nombre,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
    }

    /**
     * ZipSeguro tiene que estar ENGANCHADO en la subida, no solo existir.
     *
     * Si se quita `new ZipSeguro()` de SubirArchivoRequest, este test falla:
     * la bomba pasa la validación y queda un EnvioArchivo guardado.
     */
    public function test_la_subida_rechaza_una_bomba_de_descompresion(): void
    {
        Storage::fake('local');

        $establecimiento = Establecimiento::create(['codigo' => '123100', 'nombre' => 'Hospital Base', 'servicio_id' => $this->servicioBase()->id]);
        Periodo::create(['anio' => 2026, 'mes' => 9, 'estado' => Periodo::ABIERTO]);

        $encargado = User::factory()->create(['activo' => true]);
        $encargado->assignRole('encargado');
        $encargado->establecimientos()->attach($establecimiento->id);

        $serie = Serie::create(['codigo' => 'A', 'nombre' => 'SERIE A']);
        $establecimiento->series()->attach($serie->id, ['obligatoria' => true]);

        $envio = app(EnvioService::class)->crear($establecimiento, 2026, 9, $encargado);

        $respuesta = $this->actingAs($encargado)
            ->post("/envios/{$envio->id}/archivos", [
                'serie_id' => $serie->id,
                'archivo' => $this->bombaXlsx('123100A09.xlsx'),
            ]);

        $respuesta->assertSessionHasErrors('archivo');

        $this->assertMatchesRegularExpression(
            '/expande \d+ veces/i',
            session('errors')->first('archivo'),
            'El error tiene que venir de ZipSeguro, no de otra regla'
        );

        $this->assertSame(
            0,
            EnvioArchivo::where('envio_id', $envio->id)->count(),
            'Una zip bomb no puede llegar a guardarse'
        );
    }

    /**
     * La segunda ruta de subida (el Validador) también abre el Excel con
     * PhpSpreadsheet: si ZipSeguro no está enganchado ahí, la bomba lo tumba.
     *
     * Si se quita `new ZipSeguro()` de ValidadorController::store(), este test
     * falla: se crea una ValidadorEjecucion con la bomba dentro.
     */
    public function test_el_validador_rechaza_una_bomba_de_descompresion(): void
    {
        Storage::fake('local');

        $encargado = User::factory()->create(['activo' => true]);
        $encargado->assignRole('encargado');

        $respuesta = $this->actingAs($encargado)
            ->post(route('validador.store'), [
                'archivo' => $this->bombaXlsx('123100A09.xlsx'),
            ]);

        $respuesta->assertSessionHasErrors('archivo');

        $this->assertMatchesRegularExpression(
            '/expande \d+ veces/i',
            session('errors')->first('archivo'),
            'El error tiene que venir de ZipSeguro, no de otra regla'
        );

        $this->assertSame(0, ValidadorEjecucion::count(), 'La bomba no debe registrarse como ejecución');
    }

    public function test_las_vistas_no_escupen_html_sin_escapar(): void
    {
        $infractoras = [];

        foreach ($this->vistas() as $ruta) {
            $contenido = file_get_contents($ruta);

            if (str_contains($contenido, '{!!')) {
                $infractoras[] = basename($ruta);
            }
        }

        $this->assertSame([], $infractoras, 'Estas vistas imprimen HTML sin escapar: '.implode(', ', $infractoras));
    }

    public function test_no_hay_sql_crudo_con_cadenas_concatenadas(): void
    {
        $infractoras = [];

        $carpetas = [app_path(), database_path(), base_path('routes')];

        foreach ($carpetas as $carpeta) {
            if (! is_dir($carpeta)) {
                continue;
            }

            $archivos = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($carpeta));

            foreach ($archivos as $archivo) {
                if (! $archivo->isFile() || $archivo->getExtension() !== 'php') {
                    continue;
                }

                $codigo = file_get_contents($archivo->getPathname());

                // DB::raw con una variable concatenada dentro es inyección.
                if (preg_match('/DB::raw\s*\(\s*["\'].*\.\s*\$/', $codigo)) {
                    $infractoras[] = $archivo->getFilename();
                }

                // whereRaw con interpolación directa.
                if (preg_match('/whereRaw\s*\(\s*["\'][^"\']*\$/', $codigo)) {
                    $infractoras[] = $archivo->getFilename();
                }
            }
        }

        $this->assertSame([], array_values(array_unique($infractoras)), 'SQL crudo con interpolación: '.implode(', ', $infractoras));
    }

    public function test_la_subida_tiene_limite_de_frecuencia(): void
    {
        $ruta = collect(app('router')->getRoutes())->first(
            fn ($r) => $r->getName() === 'envios.subir'
        );

        $this->assertNotNull($ruta);
        $this->assertContains('throttle:10,60', $ruta->gatherMiddleware());
    }

    public function test_el_login_limita_los_intentos(): void
    {
        // El controlador de acceso aplica el límite, no un middleware de ruta:
        // se comprueba el comportamiento, no la configuración.
        $usuario = User::factory()->create([
            'activo' => true,
            'email' => 'limite@ssosorno.cl',
            'password' => Hash::make('ContraseñaLarga123'),
        ]);

        for ($i = 0; $i < 6; $i++) {
            $this->post('/login', ['email' => $usuario->email, 'password' => 'mal']);
        }

        $respuesta = $this->post('/login', ['email' => $usuario->email, 'password' => 'mal']);

        $respuesta->assertSessionHasErrors();
        $this->assertMatchesRegularExpression(
            '/Demasiados|Too many/i',
            session('errors')->first('email') ?? ''
        );
    }

    /**
     * El router con los grupos de middleware ya sincronizados.
     *
     * El kernel HTTP los copia al router en su constructor. Sin resolverlo, el
     * router conoce las rutas pero no los grupos, y `gatherRouteMiddleware()`
     * devolvería el nombre `web` sin expandir. Resolver el kernel por el
     * contenedor es el camino normal de una petición: no hay reflexión.
     */
    private function routerConMiddleware(): Router
    {
        app(Kernel::class);

        /** @var Router $router */
        $router = app('router');

        return $router;
    }

    /** @return list<string> */
    private function middlewareResuelto(Route $ruta, Router $router): array
    {
        return array_map(
            fn ($m) => is_object($m) ? $m::class : explode(':', (string) $m, 2)[0],
            $router->gatherRouteMiddleware($ruta)
        );
    }

    /** @return list<string> */
    private function vistas(): array
    {
        $vistas = array_merge(
            glob(resource_path('views/*.blade.php')),
            glob(resource_path('views/**/*.blade.php'))
        );

        return array_values(array_unique($vistas));
    }
}
