<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\GuardarEstablecimientoRequest;
use App\Models\Establecimiento;
use App\Models\Servicio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use LogicException;

/**
 * Establecimientos: un catálogo que cuelga de su servicio.
 *
 * El servicio no se elige en un formulario: sale de la URL
 * (`/admin/servicios/{servicio}/establecimientos`). Así el formulario no puede
 * dejar el establecimiento en un servicio distinto del que se está mirando, y
 * un servicio nuevo no necesita ni una ruta ni una pantalla más.
 *
 * El listado global (`/admin/establecimientos`) se conserva de solo lectura
 * porque hay marcadores y enlaces que lo usan; el alta y la edición, no.
 */
class EstablecimientoController extends CatalogoController
{
    protected string $modelo = Establecimiento::class;

    /** Prefijo de las rutas anidadas: establecimientos de un servicio. */
    protected string $ruta = 'admin.servicios.establecimientos';

    protected string $titulo = 'Establecimientos';

    protected array $columnas = ['Código' => 'codigo', 'Nombre' => 'nombre', 'Tipo' => 'tipo', 'Activo' => 'activo'];

    protected array $campos = [
        ['name' => 'codigo', 'label' => 'Código', 'required' => true],
        ['name' => 'nombre', 'label' => 'Nombre', 'required' => true],
        ['name' => 'tipo', 'label' => 'Tipo'],
        ['name' => 'activo', 'label' => 'Activo', 'type' => 'checkbox'],
    ];

    /**
     * El servicio no es un campo del formulario: lo pone la URL.
     *
     * Antes había aquí un `select` con todos los servicios, y era justo lo que
     * permitía dejar un establecimiento en un servicio y mirarlo desde otro.
     */
    protected function camposConOpciones(Model $registro): array
    {
        return $this->campos;
    }

    /**
     * Reglas del formulario.
     *
     * `servicio_id` es obligatorio en los dos lados: el camino anidado lo exige
     * y la petición lo toma de la ruta antes de validar
     * (`GuardarEstablecimientoRequest`), y la columna es NOT NULL desde
     * `2026_12_11_000000_establecimientos_servicio_id_obligatorio`. El `exists`
     * acotado al servicio de la URL se añade en `reglasDeLaPeticion()`, que es
     * lo único que ve la ruta.
     */
    protected function reglas(?Model $registro): array
    {
        return [
            'codigo' => ['required', 'string', 'max:20', Rule::unique('establecimientos', 'codigo')->ignore($registro?->getKey())],
            'nombre' => ['required', 'string', 'max:200'],
            'tipo' => ['nullable', 'string', 'max:50'],
            'servicio_id' => ['required', 'integer', Rule::exists('servicios', 'id')],
            'activo' => ['boolean'],
        ];
    }

    /**
     * El servicio de la URL manda: `servicio_id` tiene que existir y ser ese.
     *
     * Va aquí y no en `reglas()` porque el id sale de la ruta y `reglas()` no
     * la recibe. La validación corre antes que la acción del controlador, así
     * que el valor se inyecta en la petición en vez de agregarlo después.
     *
     * @return array<string, mixed>
     */
    public function reglasDeLaPeticion(Request $request): array
    {
        $servicio = $request->route('servicio');
        $id = $servicio instanceof Servicio ? $servicio->getKey() : null;

        return [
            ...parent::reglasDeLaPeticion($request),
            'servicio_id' => [
                'required',
                'integer',
                Rule::exists('servicios', 'id')->where('id', $id),
            ],
        ];
    }

    /*
     * ─── El CRUD plano heredado se cierra a propósito ──────────────────────
     *
     * `CatalogoController` trae `index/create/store/edit/update` y esta clase
     * los hereda, pero aquí no sirven: `$ruta` es
     * `admin.servicios.establecimientos`, un prefijo que solo existe anidado
     * bajo `{servicio}`.
     *
     * Heredados, cada uno sería una trampa si alguien cablea un
     * `Route::resource` plano:
     *
     * - `create()` arma `route('admin.servicios.establecimientos.store')` sin
     *   servicio y revienta con `UrlGenerationException` al abrir la pantalla.
     * - `edit()`/`update()` buscan el establecimiento por id y **no comprueban
     *   a qué servicio pertenece**, así que la URL de un servicio editaría el
     *   de otro: justo el agujero que cierra `exigirPertenencia()`.
     * - `index()` listaría el catálogo entero como si fuera el de un servicio.
     *
     * Hoy ninguna ruta apunta a estos métodos: las de `routes/web.php` se
     * declaran a mano contra `indexDeServicio`, `crearEnServicio`,
     * `guardarEnServicio`, `editarEnServicio` y `actualizarEnServicio`. Se
     * sobrescriben para que un resource mal cableado falle en el acto y a la
     * vista (`LogicException`: 500 en desarrollo y entrada en el log) en vez de
     * publicar un alta sin servicio o una edición sin pertenencia. Un 404 sería
     * silencioso y se confundiría con «esta URL no existe».
     *
     * `store()`/`update()` reciben `Request` y no `GuardarCatalogoRequest` a
     * propósito: el `FormRequest` valida **antes** de entrar al método y, con
     * las reglas de abajo (`servicio_id` obligatorio y atado al servicio de la
     * ruta), una ruta plana respondería 302 con errores de validación, es decir,
     * otra vez en silencio. Con `Request` la excepción es lo primero que pasa.
     * Ensanchar el tipo del parámetro es compatible con la firma del padre.
     */

    public function index(Request $request): View
    {
        throw $this->crudPlanoNoExiste(__FUNCTION__);
    }

    public function create(): View
    {
        throw $this->crudPlanoNoExiste(__FUNCTION__);
    }

    public function store(Request $request): RedirectResponse
    {
        throw $this->crudPlanoNoExiste(__FUNCTION__);
    }

    public function edit(string|int $id): View
    {
        throw $this->crudPlanoNoExiste(__FUNCTION__);
    }

    public function update(Request $request, string|int $id): RedirectResponse
    {
        throw $this->crudPlanoNoExiste(__FUNCTION__);
    }

    /**
     * El error que deja un `Route::resource` mal cableado sobre este controlador.
     *
     * Nombra la acción y la que hay que usar en su lugar: el stack trace apunta
     * al archivo de rutas y este mensaje dice qué línea buscar.
     */
    private function crudPlanoNoExiste(string $accion): LogicException
    {
        return new LogicException(
            "EstablecimientoController::{$accion}() no tiene ruta y no debe tenerla: el CRUD de "
            .'establecimientos solo existe anidado bajo '
            .'`/admin/servicios/{servicio}/establecimientos`. Use las acciones '
            .'`indexDeServicio`, `crearEnServicio`, `guardarEnServicio`, '
            .'`editarEnServicio` y `actualizarEnServicio` (routes/web.php).'
        );
    }

    /** Listado global, de solo lectura, con el servicio de cada fila. */
    public function global(Request $request): View
    {
        $servicioId = $request->filled('servicio') ? $request->integer('servicio') : null;

        $consulta = Establecimiento::query()->with('servicio');

        // `servicio_id` es NOT NULL: no hay filas que esconder ni que mostrar
        // aparte, así que sin filtro se ven todos y con filtro, los del
        // servicio elegido.
        if ($servicioId !== null) {
            $consulta->where('servicio_id', $servicioId);
        }

        return view('admin.establecimientos.global', [
            'titulo' => $this->titulo,
            'filas' => $consulta->orderBy('id')->paginate(25)->withQueryString(),
            'servicios' => Servicio::query()->orderBy('codigo')->pluck('nombre', 'id'),
            'servicioSeleccionado' => $servicioId,
        ]);
    }

    /** Establecimientos del servicio de la URL. */
    public function indexDeServicio(Servicio $servicio): View
    {
        $this->parametrosDeRuta = [$servicio];

        return view('admin.index', [
            'titulo' => $this->titulo.' · '.$servicio->nombre,
            'ruta' => $this->ruta,
            'columnas' => $this->columnas,
            'filas' => $servicio->establecimientos()->orderBy('id')->paginate(25),
            'parametros' => $this->parametrosDeRuta,
        ]);
    }

    public function crearEnServicio(Servicio $servicio): View
    {
        $this->parametrosDeRuta = [$servicio];

        return $this->formulario(
            new Establecimiento(['servicio_id' => $servicio->getKey()]),
            route($this->ruta.'.store', $servicio),
            'POST',
            'Nuevo',
        );
    }

    public function guardarEnServicio(GuardarEstablecimientoRequest $request, Servicio $servicio): RedirectResponse
    {
        $datos = $request->validated();

        // La URL es la fuente del vínculo; la petición ya la copió al validar.
        $datos['servicio_id'] = $servicio->getKey();

        Establecimiento::create($datos);

        return redirect()
            ->route($this->ruta.'.index', $servicio)
            ->with('ok', 'Establecimiento creado.');
    }

    public function editarEnServicio(Servicio $servicio, Establecimiento $establecimiento): View
    {
        $this->exigirPertenencia($servicio, $establecimiento);
        $this->parametrosDeRuta = [$servicio];

        return $this->formulario(
            $establecimiento,
            route($this->ruta.'.update', [$servicio, $establecimiento]),
            'PUT',
            'Editar',
        );
    }

    public function actualizarEnServicio(GuardarEstablecimientoRequest $request, Servicio $servicio, Establecimiento $establecimiento): RedirectResponse
    {
        $this->exigirPertenencia($servicio, $establecimiento);

        $datos = $request->validated();

        // Un establecimiento no cambia de servicio desde este formulario.
        unset($datos['servicio_id']);

        $establecimiento->update($datos);

        return redirect()
            ->route($this->ruta.'.index', $servicio)
            ->with('ok', 'Establecimiento actualizado.');
    }

    /**
     * Un establecimiento solo se edita desde el servicio al que pertenece.
     *
     * Sin esto, cambiar el id del servicio en la URL dejaría ver y editar
     * establecimientos de otro servicio. La consulta va acotada a la relación:
     * si la fila no está ahí, es 404 y no hay forma de adivinarlo.
     */
    private function exigirPertenencia(Servicio $servicio, Establecimiento $establecimiento): void
    {
        abort_unless(
            $servicio->establecimientos()->whereKey($establecimiento->getKey())->exists(),
            404,
        );
    }
}
