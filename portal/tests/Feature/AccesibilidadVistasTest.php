<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Envio;
use App\Models\Establecimiento;
use App\Models\Periodo;
use App\Models\Serie;
use App\Models\Servicio;
use App\Models\User;
use App\Models\ValidadorEjecucion;
use App\Notifications\EnvioNotificacion;
use App\Services\EnvioService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Accesibilidad de las vistas (WCAG 1.3.1 / 2.1.1 / 4.1.1).
 *
 * Los arreglos de accesibilidad de la tanda `fix(a11y)` no tenían cobertura:
 * revertir el `inert` de la barra lateral, los ids con prefijo o el
 * `tabindex` de las tablas dejaba la suite en verde. Estos tests convierten
 * cada arreglo en una puerta.
 *
 * Dos niveles, a propósito:
 *
 *   Render   se pide la página al servidor y se mira el HTML que sale. Es lo
 *            único que prueba el resultado real: compila las vistas, resuelve
 *            los componentes y aplica los condicionales.
 *
 *   Fuente   se lee el Blade. Cubre las vistas que no se pueden montar sin
 *            datos (formularios de administración, errores) y las que son
 *            código de cliente. Es un contrato de archivo: avisa cuando
 *            alguien borra algo, no prueba el navegador.
 *
 * Las pruebas de utilidad de cada test se hicieron rompiendo el arreglo que
 * protege y comprobando que fallaba; están anotadas en cada docblock.
 */
class AccesibilidadVistasTest extends TestCase
{
    use RefreshDatabase;

    private Establecimiento $establecimiento;

    private User $encargado;

    private User $revisor;

    private User $admin;

    private Serie $serieA;

    private Servicio $servicio;

    private Envio $envio;

    private ValidadorEjecucion $ejecucion;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Storage::fake('local');

        // El servicio va primero: el establecimiento lo necesita para existir
        // (la columna es NOT NULL), y además es lo que hace montable el listado
        // anidado de establecimientos (`admin.servicios.establecimientos.index`).
        $this->servicio = $this->servicioBase();

        $this->establecimiento = Establecimiento::create([
            'codigo' => '123100', 'nombre' => 'Hospital Base', 'comuna' => 'Osorno',
            'servicio_id' => $this->servicio->id,
        ]);
        Periodo::create(['anio' => 2026, 'mes' => 9, 'estado' => Periodo::ABIERTO]);

        $this->encargado = User::factory()->create(['activo' => true]);
        $this->encargado->assignRole('encargado');
        $this->encargado->establecimientos()->attach($this->establecimiento->id);

        $this->revisor = User::factory()->create(['activo' => true]);
        $this->revisor->assignRole('revisor');
        // R-ALC-01: el Equipo REM solo actúa sobre lo asignado.
        $this->revisor->establecimientos()->attach($this->establecimiento->id);

        $this->admin = User::factory()->create(['activo' => true]);
        $this->admin->assignRole('admin');

        $this->serieA = Serie::create(['codigo' => 'A', 'nombre' => 'SERIE A']);
        $this->establecimiento->series()->attach($this->serieA->id, ['obligatoria' => true]);

        $this->actingAs($this->encargado);
        $this->envio = app(EnvioService::class)->crear($this->establecimiento, 2026, 9, $this->encargado);
        $this->envio->update(['estado' => Envio::EN_REVISION]);

        // Una ejecución con un hallazgo: sin resultados la tabla del Validador
        // no se pinta y el contenedor enfocable no existiría en el HTML.
        $this->ejecucion = ValidadorEjecucion::create([
            'usuario_id' => $this->encargado->id,
            'nombre_original' => '123100A09.xlsx',
            'ruta' => 'validador/x.xlsx',
            'sha256' => str_repeat('a', 64),
            'tamano_bytes' => 10,
            'reglas_version' => '1.0',
            'hallazgos' => 1,
            'bloqueantes' => 0,
            'advertencias' => 0,
            'duracion_ms' => 10,
            'estado' => ValidadorEjecucion::CON_HALLAZGOS,
            'resultado' => [
                'resumen' => ['hallazgos' => 1],
                'resultados' => [[
                    'regla' => 'A01', 'severidad' => 'ERROR', 'estado' => 'HALLAZGO',
                    'mensaje' => 'Falta la columna 12', 'hoja' => 'NOMBRE',
                    'expresion1' => '12', 'valor1' => null, 'operador' => '=',
                    'expresion2' => '12', 'valor2' => null, 'diferencia' => null,
                    'celdas' => [], 'omision' => null, 'evidencia' => '', 'bloquea' => true,
                ]],
            ],
        ]);
    }

    /**
     * Páginas que se montan con el `setUp` de arriba: rol y URL.
     *
     * Se eligieron las que no exigen datos extra. Las de administración de
     * formularios (crear/editar) quedan fuera del render y las cubre el
     * análisis de fuente, que no necesita cookies ni sesión.
     *
     * @return array<string, array{string, string}>
     */
    private function paginas(): array
    {
        return [
            'envios.index' => [route('envios.index'), 'encargado'],
            'envios.show' => [route('envios.show', $this->envio), 'encargado'],
            'panel' => [route('panel'), 'encargado'],
            'revision.index' => [route('revision.index'), 'revisor'],
            'revision.reenvio' => [route('revision.reenvio.form'), 'revisor'],
            'completitud.index' => [route('completitud.index'), 'encargado'],
            'aperturas.index' => [route('aperturas.index'), 'encargado'],
            'notificaciones.index' => [route('notificaciones.index'), 'encargado'],
            'perfil.edit' => [route('perfil.edit'), 'encargado'],
            'validador.index' => [route('validador.index'), 'encargado'],
            'validador.show' => [route('validador.show', $this->ejecucion), 'encargado'],
            'admin.usuarios.index' => [route('admin.usuarios.index'), 'admin'],
            'admin.servicios.index' => [route('admin.servicios.index'), 'admin'],
            'admin.servicios.establecimientos.index' => [route('admin.servicios.establecimientos.index', $this->servicio), 'admin'],
            'admin.establecimientos.index' => [route('admin.establecimientos.index'), 'admin'],
            'admin.series.index' => [route('admin.series.index'), 'admin'],
            'admin.plantillas.index' => [route('admin.plantillas.index'), 'admin'],
            'admin.matriz.index' => [route('admin.matriz.index'), 'admin'],
            'admin.periodos.index' => [route('admin.periodos.index'), 'admin'],
            'admin.calendario.index' => [route('admin.calendario.index'), 'admin'],
            'admin.asignaciones.index' => [route('admin.asignaciones.index'), 'admin'],
        ];
    }

    /** @return list<string> */
    private function idsDelHtml(string $html): array
    {
        preg_match_all('/\sid="([^"]+)"/', $html, $m);

        return $m[1];
    }

    /**
     * Ids duplicados y referencias huérfanas en TODA la aplicación.
     *
     * El fallo original: `envios/index.blade.php` tenía dos formularios en la
     * misma página y los filtros repetían `anio`, `mes` y
     * `establecimiento_id` del formulario de creación. El `<label for>` de los
     * filtros apuntaba al input de arriba, así que un lector de pantalla
     * anunciaba «Año» sobre el campo equivocado (WCAG 1.3.1 / 4.1.1, nivel A).
     *
     * Se comprueban tres cosas en el HTML renderizado, no solo la duplicación:
     *
     * 1. Ningún `id` se repite.
     * 2. Todo `<label for="X">` resuelve a un id que existe en esa misma página.
     * 3. Todo `aria-controls` / `aria-labelledby` / `aria-describedby` resuelve
     *    a un id que existe. Esto es lo que ata el error y la ayuda al campo
     *    (el componente emite `X-error` y `X-ayuda`; las vistas que no usan el
     *    componente escriben `aria-describedby` a mano).
     *
     * Prueba de utilidad: al devolver el filtro «Año» a `id="anio"`, el test
     * falla con `{"anio":2}` en `envios.index`.
     */
    public function test_ninguna_vista_renderizada_tiene_ids_duplicados(): void
    {
        $problemas = [];

        foreach ($this->paginas() as $nombre => [$url, $rol]) {
            $respuesta = $this->actingAs($this->{$rol})->get($url);

            $this->assertSame(200, $respuesta->getStatusCode(), "{$nombre} no responde 200");

            $html = $respuesta->getContent();
            $ids = $this->idsDelHtml($html);

            $duplicados = array_filter(array_count_values($ids), fn (int $n) => $n > 1);

            if ($duplicados !== []) {
                $problemas[] = "{$nombre}: ids duplicados ".json_encode($duplicados);
            }

            preg_match_all('/<label\b[^>]*\sfor="([^"]+)"/', $html, $etiquetas);

            $huerfanos = array_values(array_filter(
                array_unique($etiquetas[1]),
                fn (string $destino) => ! in_array($destino, $ids, true),
            ));

            if ($huerfanos !== []) {
                $problemas[] = "{$nombre}: <label for> sin control ".json_encode($huerfanos);
            }

            preg_match_all('/\saria-(?:controls|labelledby|describedby)="([^"]+)"/', $html, $aria);

            $faltan = [];

            foreach ($aria[1] as $referencia) {
                foreach (preg_split('/\s+/', trim($referencia)) ?: [] as $uno) {
                    if ($uno !== '' && ! in_array($uno, $ids, true)) {
                        $faltan[] = $uno;
                    }
                }
            }

            if ($faltan !== []) {
                $problemas[] = "{$nombre}: aria-* apunta a ids inexistentes ".json_encode(array_values(array_unique($faltan)));
            }
        }

        $this->assertSame([], $problemas, "Problemas de ids y etiquetas:\n".implode("\n", $problemas));
    }

    /**
     * Análisis estático: ningún Blade repite un id literal dentro del archivo.
     *
     * Cubre las 59 vistas, incluidas las que el render no alcanza. Tres
     * precisiones que evitan falsos positivos:
     *
     * - **Se recorre el árbol con `RecursiveDirectoryIterator`.** `glob()` con
     *   `**` no baja de un nivel en este PHP: la versión anterior de
     *   `VistasCompilanTest` creía compilar todas las vistas y solo veía 24 de
     *   las 59. Aquí se cuentan las 59.
     * - **La prop `id` de un componente no es un id del documento.** En
     *   `<x-ui.field nombre="anio" id="filtro-anio">` el `id` es un argumento
     *   que el componente usa para el `<label for>`; el id real lo escribe el
     *   control del slot. Contarla como un id más duplicaba cada campo consigo
     *   mismo: la primera versión dio 16 vistas en falso.
     * - **No se inventa el id a partir de `nombre`.** El componente usa
     *   `$idCampo = $id ?? $nombre`, pero en estas vistas el control ya trae
     *   su `id="..."` escrito; añadir el `nombre` encima volvía a duplicarlo.
     *
     * Con eso el respaldo no necesita adivinar condicionales: solo mira ids
     * escritos a mano. Para lo que sí es contrato del componente hay una
     * segunda comprobación: **todo `<x-ui.field id="X">` debe tener en su slot
     * un control con `id="X"`**. Es la forma barata de detectar el otro lado
     * del bug (el `<label for>` apuntando a un control que no existe) sin
     * renderizar la vista.
     *
     * Prueba de utilidad: con el filtro revertido a `id="anio"`, este test
     * falla señalando `envios\index.blade.php` con `{"anio":2}`. Al quitar
     * `id="serieObservar"` del `<select>` del modal, falla por el control
     * ausente.
     */
    public function test_ningun_blade_repite_un_id_literal(): void
    {
        $duplicados = [];
        $camposSinControl = [];
        $vistas = $this->vistasBlade();

        $this->assertCount(59, $vistas, 'El árbol de vistas cambió: revise que el recorrido siga bajando de nivel');

        foreach ($vistas as $ruta) {
            $crudo = (string) file_get_contents($ruta);

            $repetidos = $this->idsRepetidosEnBlade($crudo);

            if ($repetidos !== []) {
                $duplicados[] = $this->nombreVista($ruta).': '.json_encode($repetidos);
            }

            foreach ($this->camposConIdSinControl($crudo) as $idCampo) {
                $camposSinControl[] = $this->nombreVista($ruta).': id="'.$idCampo.'"';
            }
        }

        $this->assertSame([], $duplicados, "Blades con ids repetidos:\n".implode("\n", $duplicados));

        $this->assertSame(
            [],
            $camposSinControl,
            "Campos cuyo <label for> no resuelve a un control del propio campo:\n".implode("\n", $camposSinControl),
        );
    }

    /**
     * Las tablas anchas se anuncian como región y se pueden enfocar.
     *
     * `overflow-x-auto` recorta lo que no cabe. Sin `tabindex="0"` el
     * contenedor no recibe foco y una persona de teclado no puede desplazar
     * las columnas de la derecha: el contenido existe y es inalcanzable
     * (WCAG 2.1.1). `role="region"` + `aria-label` es lo que hace que un lector
     * de pantalla anuncie «región, listado de envíos» al entrar.
     *
     * Se comprueban las dos formas de la casa: el componente `ui/table` y el
     * div escrito a mano de `validador/show`.
     *
     * Prueba de utilidad: al quitar `tabindex="0"` de `ui/table.blade.php`,
     * el test falla en `envios.index`.
     */
    public function test_las_tablas_se_anuncian_como_region_desplazable(): void
    {
        // Envíos usa el componente ui/table.
        $html = $this->actingAs($this->encargado)->get(route('envios.index'))->assertOk()->getContent();

        $contenedor = $this->contenedorDeTabla($html);

        $this->assertNotNull($contenedor, 'No se encontró el contenedor de la tabla en envios.index');
        $this->assertStringContainsString('role="region"', $contenedor, 'El contenedor de la tabla no es una región');
        $this->assertStringContainsString('tabindex="0"', $contenedor, 'El contenedor de la tabla no es enfocable');
        $this->assertMatchesRegularExpression('/aria-label="[^"]+"/', $contenedor, 'La región no tiene nombre accesible');
        $this->assertStringContainsString('<table', $contenedor, 'La región encontrada no envuelve una tabla');

        // Revisión usa el mismo componente: el arreglo vale para todas sus usos.
        $revision = $this->actingAs($this->revisor)->get(route('revision.index'))->assertOk()->getContent();

        $this->assertStringContainsString('role="region"', $this->contenedorDeTabla($revision) ?? '');
        $this->assertStringContainsString('tabindex="0"', $this->contenedorDeTabla($revision) ?? '');

        // El Validador escribe el div a mano: no pasa por el componente, así
        // que el arreglo del componente no lo cubriría.
        $validador = $this->actingAs($this->encargado)
            ->get(route('validador.show', $this->ejecucion))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression(
            '/<div[^>]*tabindex="0"[^>]*role="region"[^>]*aria-label="Resultados del Validador"/',
            $validador,
            'La tabla de resultados del Validador no es una región enfocable',
        );
    }

    /**
     * El formulario de observación: el `<label for>` resuelve a su select.
     *
     * `revision/index.blade.php` declara `<x-ui.field nombre="serie_id"
     * id="serieObservar">` y el select lleva `id="serieObservar"`. Sin el id
     * explícito el componente usa `serie_id`, que es el nombre del campo y no
     * el id del control: la etiqueta quedaba sin destino y el lector de
     * pantalla leía el select como «cuadro combinado» sin nombre.
     *
     * Prueba de utilidad: al quitar `id="serieObservar"` del `<select>`, el
     * test falla porque `for="serieObservar"` queda huérfano.
     */
    public function test_el_modal_de_observacion_asocia_su_label_al_select(): void
    {
        $html = $this->actingAs($this->revisor)
            ->get(route('revision.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('for="serieObservar"', $html, 'Falta la etiqueta del modal de observación');
        $this->assertStringContainsString('id="serieObservar"', $html, 'Falta el id del select del modal');

        // El contrato completo: la etiqueta y el select, juntos.
        $this->assertMatchesRegularExpression(
            '/<label[^>]*for="serieObservar"[^>]*>.*?<select[^>]*id="serieObservar"/s',
            $html,
            'El <label> del modal no apunta al <select>',
        );

        // Y el select sigue siendo el que envía `serie_id`: el arreglo es de
        // etiquetado, no podía cambiar el nombre del campo.
        $this->assertStringContainsString('name="serie_id"', $html);
        $this->assertStringNotContainsString('name="serieObservar"', $html);
    }

    /**
     * La barra lateral cerrada sale del foco y del árbol de accesibilidad.
     *
     * **Contrato de archivo, no comportamiento.** `inert` lo aplica
     * `resources/js/ui/sidebar.js` en el navegador; PHPUnit no ejecuta
     * JavaScript. Lo que se fija aquí es que exista el marcado del que depende
     * esa lógica y que la lógica siga escrita. Si alguien renombra `setInert`
     * o la borra, el test avisa; si el navegador deja de respetar `inert`, no.
     *
     * El bug que cerró el arreglo: en móvil, una barra cerrada seguía en el
     * árbol de accesibilidad aunque el `transform` la sacara de la vista. El
     * tabulador la recorría y el lector de pantalla la leía. `inert` la saca
     * de ambos, y solo se aplica en móvil: en escritorio la barra es el riel
     * visible y no debe quedar inerte.
     *
     * Prueba de utilidad: al renombrar `setInert` en `sidebar.js`, el test
     * falla en la aserción del contrato de `inert`.
     */
    public function test_la_barra_lateral_se_saca_del_foco_cuando_esta_cerrada(): void
    {
        $layout = (string) file_get_contents(resource_path('views/layouts/panel.blade.php'));

        $this->assertStringContainsString('id="menu-lateral"', $layout, 'El <aside> perdió su id');

        // Dos disparadores: el de la cabecera y el de colapso de escritorio.
        $this->assertGreaterThanOrEqual(
            2,
            substr_count($layout, 'aria-controls="menu-lateral"'),
            'Los botones de la barra lateral no declaran qué controlan',
        );

        $js = (string) file_get_contents(resource_path('js/ui/sidebar.js'));

        $this->assertStringContainsString("setAttribute('inert'", $js, 'sidebar.js ya no aplica inert');
        $this->assertStringContainsString('isMobile()', $js, 'sidebar.js ya no distingue móvil de escritorio');
        $this->assertMatchesRegularExpression(
            '/function setInert\(/',
            $js,
            'sidebar.js perdió la función que controla inert',
        );
    }

    /**
     * El medidor de contraste entra en la suite como puerta.
     *
     * `scripts/contraste.mjs` mide todos los pares declarados por tema y compara
     * los dos bloques del tema oscuro. Sale con 1 si algo falla. Ejecutarlo desde aquí convierte
     * una herramienta que se corría a mano en un test: bajar un token para
     * «que se vea mejor» ya no pasa desapercibido.
     *
     * **Si Node no está, el test se salta, no falla.** El entorno de desarrollo
     * y el CI no son el mismo: fallar por una herramienta ausente enseña a
     * ignorar el rojo. El CI sí instala Node en el job de tests (ver
     * `.github/workflows/ci.yml`), así que allí el medidor corre de verdad.
     *
     * Prueba de utilidad: con `--input` en su valor viejo
     * `oklch(90% 0.006 90)`, el test falla con el par «input / card».
     */
    public function test_el_medidor_de_contraste_no_tiene_fallos(): void
    {
        // `node --version` es portable; `where` no existe en Linux.
        $version = trim((string) shell_exec('node --version 2>&1'));

        if (! preg_match('/^v\d+\.\d+/', $version)) {
            $this->markTestSkipped('Node no está disponible en este entorno: no se puede medir el contraste.');
        }

        $script = base_path('scripts/contraste.mjs');

        $this->assertFileExists($script, 'Falta el medidor de contraste');

        $salida = [];
        $codigo = 0;

        exec('node '.escapeshellarg($script).' 2>&1', $salida, $codigo);

        $this->assertSame(
            0,
            $codigo,
            "El medidor de contraste encontró fallos:\n".implode("\n", $salida),
        );

        // Que salga 0 no basta: un script que no mide nada también sale 0.
        $texto = implode("\n", $salida);

        $this->assertStringContainsString('Sin fallos de contraste', $texto, 'El medidor no llegó a su veredicto');
        $this->assertMatchesRegularExpression('/Se midieron \d+ pares por tema/', $texto, 'El medidor no midió nada');

        // VIS-02 / VIS-04: los pares nuevos no pueden desaparecer del medidor.
        $this->assertStringContainsString('btn-warning: status-warn-foreground / status-warn', $texto);
        $this->assertStringContainsString('btn-warning hover:', $texto);
        $this->assertStringContainsString('campana: destructive-foreground / status-danger', $texto);
        $this->assertStringContainsString('ring / card (foco de campos y controles en tarjeta)', $texto);
    }

    /**
     * El componente `field` ata etiqueta, error y ayuda al mismo id.
     *
     * `$idCampo = $id ?? $nombre` es la pieza que comparten las tres salidas:
     * `<label for="$idCampo">`, `<p id="$idCampo-error">` y
     * `<p id="$idCampo-ayuda">`. Si una usa el prop y otra el nombre, el
     * `aria-describedby` de la vista apunta a un id que no existe y el mensaje
     * de error deja de anunciarse (WCAG 3.3.1 / 4.1.3).
     *
     * Sobre `aria-invalid` y `aria-describedby`: este componente **no** los
     * emite. El control entra por el slot y la vista los pone en él
     * (`@error('email') aria-invalid="true" aria-describedby="email-error"`).
     * Lo que sí garantiza el componente es que `email-error` exista; que cada
     * `aria-describedby` del portal resuelva se comprueba en
     * `test_ninguna_vista_renderizada_tiene_ids_duplicados`.
     *
     * El prop `id` no debe filtrarse al `<div>` contenedor: dos campos con el
     * mismo `nombre` en la misma página (creación y filtros) necesitan ids
     * distintos, y un `id` de más en el div no aporta nada.
     *
     * Prueba de utilidad: al hacer que el error use `$nombre` en vez de
     * `$idCampo`, el test falla: el label dice `mio` y el error dice
     * `prueba-error`.
     */
    public function test_el_componente_field_asocia_label_error_y_ayuda(): void
    {
        // Con id explícito: manda el prop, no el nombre.
        $conId = Blade::render(
            '<x-ui.field nombre="prueba" id="mio" etiqueta="Etiqueta" ayuda="Ayuda">contenido</x-ui.field>'
        );

        $this->assertStringContainsString('<label for="mio"', $conId);
        $this->assertStringContainsString('id="mio-ayuda"', $conId);
        $this->assertStringNotContainsString('for="prueba"', $conId, 'El label ignoró el id explícito');
        $this->assertStringNotContainsString('prueba-ayuda', $conId);

        // Sin id: el nombre hace de id.
        $sinId = Blade::render(
            '<x-ui.field nombre="prueba" etiqueta="Etiqueta" ayuda="Ayuda">contenido</x-ui.field>'
        );

        $this->assertStringContainsString('<label for="prueba"', $sinId);
        $this->assertStringContainsString('id="prueba-ayuda"', $sinId);

        // Con error: el id del mensaje comparte $idCampo con el label, y el
        // error tiene prioridad sobre la ayuda (no se muestran los dos).
        $conError = Blade::render(
            '<x-ui.field nombre="prueba" id="mio" etiqueta="Etiqueta" error="Mal" ayuda="Ayuda">contenido</x-ui.field>'
        );

        $this->assertStringContainsString('<label for="mio"', $conError);
        $this->assertStringContainsString('id="mio-error"', $conError);
        $this->assertStringNotContainsString('mio-ayuda', $conError, 'Error y ayuda no se muestran a la vez');
        $this->assertStringNotContainsString('prueba-error', $conError, 'El mensaje ignoró el id explícito');

        // El prop `id` no se filtra al div contenedor.
        $this->assertMatchesRegularExpression('/^<div(?!\s[^>]*\bid=")/', trim($conId), 'El prop id se filtró al div contenedor');

        // El asterisco de requerido es decorativo para el lector: el `required`
        // real va en el control y el asterisco se oculta.
        $requerido = Blade::render(
            '<x-ui.field nombre="prueba" etiqueta="Etiqueta" requerido>contenido</x-ui.field>'
        );

        $this->assertStringContainsString('aria-hidden="true"', $requerido);
    }

    /**
     * VIS-07 / VIS-08: el control del slot recibe el estado y la descripción.
     *
     * Se renderiza el componente real, no se busca el texto en el Blade. El
     * primer control del slot lleva aria-invalid si hay error y
     * aria-describedby al mensaje que corresponda; la ayuda no marca inválido.
     */
    public function test_el_componente_field_marca_el_control_con_error_y_ayuda(): void
    {
        $plantilla = '<x-ui.field nombre="prueba" id="mio" etiqueta="Etiqueta" %s><input type="text" id="mio" name="prueba" class="input"></x-ui.field>';

        $conError = Blade::render(sprintf($plantilla, 'error="Mal"'));
        $this->assertMatchesRegularExpression(
            '/<input\b[^>]*\baria-invalid="true"[^>]*\baria-describedby="mio-error"/s',
            $conError,
            'El control con error no anuncia su estado ni su mensaje',
        );

        $conAyuda = Blade::render(sprintf($plantilla, 'ayuda="Ayuda"'));
        $this->assertMatchesRegularExpression(
            '/<input\b[^>]*\baria-describedby="mio-ayuda"/s',
            $conAyuda,
            'La ayuda no está asociada al control',
        );
        $this->assertStringNotContainsString('aria-invalid', $conAyuda, 'Una ayuda no vuelve inválido al campo');

        // Si la vista ya traía los atributos, no se duplican.
        $explicito = Blade::render('<x-ui.field nombre="prueba" id="mio" etiqueta="Etiqueta" error="Mal"><input type="text" id="mio" aria-invalid="true" aria-describedby="mio-error" class="input"></x-ui.field>');
        $this->assertSame(1, substr_count($explicito, 'aria-invalid='), 'aria-invalid quedó duplicado');
        $this->assertSame(1, substr_count($explicito, 'aria-describedby='), 'aria-describedby quedó duplicado');
    }

    /**
     * VIS-07: la matriz de series no usa x-ui.field; su fila inválida debe
     * mostrar el error en línea y apuntar a él desde el control.
     */
    public function test_la_matriz_muestra_el_error_de_una_fecha_en_linea_y_lo_asocia(): void
    {
        $respuesta = $this->actingAs($this->admin)
            ->from(route('admin.matriz.edit', $this->establecimiento))
            ->followingRedirects()
            ->put(route('admin.matriz.update', $this->establecimiento), [
                'series' => [
                    $this->serieA->id => [
                        'obligatoria' => '1',
                        'vigente_desde' => 'no-es-una-fecha',
                        'vigente_hasta' => '',
                    ],
                ],
            ]);

        $respuesta->assertOk();

        $html = $respuesta->getContent();
        $idError = 'matriz-error-'.$this->serieA->id.'-vigente-desde';

        $this->assertStringContainsString('id="'.$idError.'"', $html, 'El error de la fecha no se muestra en línea');
        $this->assertMatchesRegularExpression(
            '/<input\b[^>]*name="series\['.$this->serieA->id.'\]\[vigente_desde\]"[^>]*aria-invalid="true"[^>]*aria-describedby="'.$idError.'"[^>]*>/s',
            $html,
            'La fecha inválida no está asociada a su mensaje',
        );
    }

    /**
     * VIS-01 / VIS-13 / VIS-14 / VIS-15: contratos de marcado y de cliente.
     * PHPUnit no ejecuta JavaScript; esto fija lo que se puede comprobar sin
     * navegador y avisa si alguien borra las piezas.
     */
    public function test_el_riel_y_el_panel_movil_conservan_sus_garantias_accesibles(): void
    {
        $html = $this->actingAs($this->encargado)->get(route('panel'))->assertOk()->getContent();

        $this->assertStringContainsString('aria-label="Portal REM — Estadística"', $html, 'La marca colapsada queda sin nombre');
        $this->assertStringNotContainsString('aria-label="Panel"', $html, 'El enlace del riel no debe duplicar su etiqueta visible en aria-label');

        // El texto del enlace sigue en el HTML (nombre accesible por contenido).
        $this->assertMatchesRegularExpression('/<a\b[^>]*href="'.preg_quote(route('panel'), '/').'"[^>]*>.*?<span>Panel<\/span>/s', $html);

        $css = (string) file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('html.sidebar-collapsed [data-nav] a > span', $css, 'El riel no conserva la regla sr-only para el texto de los enlaces');
        $this->assertStringNotContainsString('html.sidebar-collapsed [data-nav] a span,', $css, 'El riel volvió a ocultar el texto con display:none');

        $this->assertStringNotContainsString('aria-label="Mi cuenta"', $html, 'La cuenta volvió a reemplazar el nombre visible');
        $this->assertStringContainsString('Mi cuenta: ', $html, 'La cuenta móvil no tiene nombre accesible');
        $this->assertStringContainsString($this->encargado->name, $html);

        $js = (string) file_get_contents(resource_path('js/ui/sidebar.js'));
        $this->assertStringContainsString('function syncCollapseButtons()', $js, 'El riel no sincroniza el botón de colapso');
        $this->assertStringContainsString('function setFondoInerte(', $js, 'El panel abierto no aísla el fondo');
        $this->assertStringContainsString("'[data-shell], [data-sidebar-overlay], .skip-link'", $js);
        $this->assertStringContainsString("evento.target.closest?.('[data-sidebar-toggle]')", $js, 'Falta el resguardo del clic que abre el panel');
    }

    /**
     * VIS-05 / VIS-11: la campana cabe en móvil y el estado «sin leer» tiene
     * texto además del punto y del tinte.
     */
    public function test_la_campana_cabe_en_movil_y_anuncia_los_avisos_sin_leer(): void
    {
        $this->encargado->notify(new EnvioNotificacion($this->envio, 'enviado_a_revision', $this->encargado));

        $panel = $this->actingAs($this->encargado)->get(route('panel'))->assertOk()->getContent();
        $this->assertStringContainsString('w-[min(20rem,calc(100vw-2rem))]', $panel, 'El desplegable de la campana no se acota al viewport');
        $this->assertStringContainsString('max-w-[calc(100vw-2rem)]', $panel);
        $this->assertStringContainsString('aria-label="Notificaciones (1 sin leer)"', $panel);
        $this->assertStringContainsString('<span class="sr-only">Sin leer: </span>', $panel, 'La campana no anuncia el aviso sin leer');

        $notificaciones = $this->actingAs($this->encargado)->get(route('notificaciones.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString('aria-label="Sin leer"', $notificaciones, 'El estado sin leer depende de un aria-label en un span genérico');
        $this->assertMatchesRegularExpression('/Sin leer\s*<\/span>/', $notificaciones, 'El historial no muestra texto visible de «Sin leer»');
    }

    /**
     * VIS-22 / VIS-23: jerarquía de encabezados del acceso y pestaña activa
     * de asignaciones.
     */
    public function test_el_acceso_y_las_pestanas_de_asignaciones_anuncian_su_estado(): void
    {
        // `setUp` dejó una sesión autenticada; el acceso se prueba como invitado.
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        $login = $this->get('/login')->assertOk()->getContent();

        $this->assertSame(1, preg_match_all('/<h1\b/i', $login), 'El acceso debe tener un solo h1');
        $this->assertMatchesRegularExpression('/<h1[^>]*>\s*Ingresar al portal\s*<\/h1>/', $login);
        $this->assertDoesNotMatchRegularExpression('/<h1[^>]*>\s*Portal REM\s*<\/h1>/', $login, 'La marca volvió a ser el h1');

        $revisor = $this->actingAs($this->admin)
            ->get(route('admin.asignaciones.index', ['rol' => 'revisor']))
            ->assertOk()
            ->getContent();
        $this->assertMatchesRegularExpression('/<a href="[^"]*rol=revisor"[^>]*aria-current="page"/', $revisor, 'La pestaña activa no se anuncia');

        $encargado = $this->actingAs($this->admin)
            ->get(route('admin.asignaciones.index', ['rol' => 'encargado']))
            ->assertOk()
            ->getContent();
        $this->assertMatchesRegularExpression('/<a href="[^"]*rol=encargado"[^>]*aria-current="page"/', $encargado);
        $this->assertDoesNotMatchRegularExpression('/<a href="[^"]*rol=revisor"[^>]*aria-current="page"/', $encargado, 'La pestaña inactiva no debe llevar aria-current');
    }

    /**
     * VIS-10: cada celda de la matriz de completitud lleva su estado como
     * texto, no solo como color o icono.
     */
    public function test_la_matriz_de_completitud_expone_el_estado_como_texto(): void
    {
        $html = $this->actingAs($this->encargado)->get(route('completitud.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '/<span class="sr-only">(Aprobado|En proceso|Con errores|Sin archivo|Sin envío|No aplica) · serie A<\/span>/',
            $html,
            'La celda de la matriz no tiene texto alternativo para lector de pantalla',
        );
        $this->assertStringNotContainsString('title="En proceso · A"', $html, 'El estado volvió a quedar solo en un title');
    }

    /**
     * VIS-18 / VIS-17 / VIS-21: contratos de los módulos de cliente.
     * No sustituyen una prueba en navegador: fijan las piezas que el servidor
     * entrega y que un test de PHP no puede ejecutar.
     */
    public function test_los_modulos_de_carga_y_avisos_conservan_sus_estados_accesibles(): void
    {
        foreach (['envios/show.blade.php', 'validador/index.blade.php'] as $vista) {
            $crudo = (string) file_get_contents(resource_path('views/'.$vista));

            $this->assertStringContainsString('data-formulario-carga data-estado-cargando="Enviando…"', $crudo, $vista.' no declara el estado de carga');
            $this->assertStringContainsString('role="status" aria-live="polite" data-estado-formulario', $crudo, $vista.' no anuncia el estado');
            $this->assertStringContainsString('data-texto-boton', $crudo, $vista.' no permite cambiar el texto del botón');
        }

        $submit = (string) file_get_contents(resource_path('js/ui/submit.js'));
        $this->assertStringContainsString("setAttribute('aria-busy', 'true')", $submit);
        $this->assertStringContainsString('boton.disabled = true', $submit);
        $this->assertStringContainsString('Enviando…', $submit);

        $charts = (string) file_get_contents(resource_path('js/ui/charts.js'));
        $this->assertStringContainsString("addEventListener('rem:themechange'", $charts);
        $this->assertStringNotContainsString('MutationObserver', $charts, 'Los gráficos volvieron a observar cualquier cambio de clase');

        $avisos = (string) file_get_contents(resource_path('js/ui/toast.js'));
        $this->assertSame(4, substr_count($avisos, 'dismissible: true'), 'Los tres tipos de aviso y el valor por defecto deben ser descartables');
        $this->assertStringContainsString("nodo.addEventListener('mouseenter', () => {", $avisos);
        $this->assertStringContainsString("nodo.addEventListener('focusin', () => {", $avisos);
        $this->assertStringContainsString("botonCerrar.setAttribute('aria-label', 'Cerrar aviso')", $avisos);

        $app = (string) file_get_contents(resource_path('js/app.js'));
        $this->assertStringContainsString("import { initFormulariosCarga } from './ui/submit';", $app);
        $this->assertStringContainsString("import { initConfirmaciones } from './ui/confirm';", $app);
    }

    /**
     * Las acciones destructivas acotadas piden confirmación desde el cliente.
     * No es una prueba de navegador: verifica que el atributo y el módulo
     * existan y que el POST siga siendo el mismo.
     */
    public function test_las_acciones_destructivas_piden_confirmacion_sin_cambiar_su_formulario(): void
    {
        $confirm = (string) file_get_contents(resource_path('js/ui/confirm.js'));
        $this->assertStringContainsString('window.confirm(mensaje)', $confirm);
        $this->assertStringContainsString('evento.preventDefault()', $confirm);

        $casos = [
            'envios/show.blade.php' => 'data-confirmar="¿Reabrir el envío?',
            'aperturas/index.blade.php' => 'data-confirmar="¿Anular esta apertura de plazo?',
            'admin/usuarios/show.blade.php' => 'data-confirmar="¿Cambiar la contraseña de',
            'admin/usuarios/index.blade.php' => 'data-confirmar="¿Desactivar la cuenta de',
        ];

        foreach ($casos as $vista => $atributo) {
            $crudo = (string) file_get_contents(resource_path('views/'.$vista));
            $this->assertStringContainsString($atributo, $crudo, $vista.' no pide confirmación');
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Apoyo
    |--------------------------------------------------------------------------
    */

    /**
     * Todas las vistas Blade, recorriendo de verdad los subdirectorios.
     *
     * @return list<string>
     */
    private function vistasBlade(): array
    {
        $vistas = [];
        $raiz = resource_path('views');

        $archivos = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($raiz, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($archivos as $archivo) {
            if ($archivo->isFile() && str_ends_with($archivo->getFilename(), '.blade.php')) {
                $vistas[] = $archivo->getPathname();
            }
        }

        sort($vistas);

        return $vistas;
    }

    private function nombreVista(string $ruta): string
    {
        return str_replace(resource_path('views').DIRECTORY_SEPARATOR, '', $ruta);
    }

    /**
     * Ids escritos a mano que se repiten dentro de un mismo Blade.
     *
     * @return array<string, int>
     */
    private function idsRepetidosEnBlade(string $crudo): array
    {
        // La prop `id` de un componente es un argumento, no un id del HTML.
        $sinProps = (string) preg_replace_callback(
            '/<x-ui\.(?:field|modal|tablist)\b[^>]*>/',
            fn (array $m) => (string) preg_replace('/\sid="[^"]*"/', '', $m[0]),
            $crudo,
        );

        // Los ids con interpolación (`id="tab-{{ $id }}"`) no se pueden
        // comparar como texto: dependen de los datos. Se omiten a propósito y
        // los cubre el render de `componentes`, que sí los expande.
        preg_match_all('/\sid="([^"{}]+)"/', $sinProps, $m);

        return array_filter(array_count_values($m[1]), fn (int $n) => $n > 1);
    }

    /**
     * Campos que declaran `id` y cuyo slot no tiene un control con ese id.
     *
     * @return list<string>
     */
    private function camposConIdSinControl(string $crudo): array
    {
        preg_match_all('/<x-ui\.field\b([^>]*)>(.*?)<\/x-ui\.field>/s', $crudo, $campos, PREG_SET_ORDER);

        $sinControl = [];

        foreach ($campos as $campo) {
            // `\bid=` sin `nombre=` delante: distingue el prop del atributo.
            if (! preg_match('/(?<!nombre=)\bid="([^"]+)"/', $campo[1], $id)) {
                continue;
            }

            if (! str_contains($campo[2], 'id="'.$id[1].'"')) {
                $sinControl[] = $id[1];
            }
        }

        return $sinControl;
    }

    /** El `<div>` que envuelve la tabla y lleva los atributos de región. */
    private function contenedorDeTabla(string $html): ?string
    {
        if (! preg_match('/<div[^>]*\brole="region"[^>]*>.*?<\/table>/s', $html, $m)) {
            return null;
        }

        return $m[0];
    }
}
