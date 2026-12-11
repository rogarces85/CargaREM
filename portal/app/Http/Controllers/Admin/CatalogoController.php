<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GuardarCatalogoRequest;
use App\Models\Serie;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * CRUD genérico de catálogos (T-F1-22).
 *
 * Las seis entidades del catálogo comparten la misma forma: listado, alta,
 * edición y validación. Lo único que cambia es el modelo, las columnas y las
 * reglas, así que se declara eso y no se repite el controlador seis veces.
 */
abstract class CatalogoController extends Controller
{
    /** @var class-string<Model> */
    protected string $modelo;

    /** Prefijo de ruta, p. ej. "admin.servicios". */
    protected string $ruta;

    protected string $titulo;

    /** @var array<string, string> etiqueta visible => atributo */
    protected array $columnas = [];

    /** @var list<array<string, mixed>> */
    protected array $campos = [];

    /**
     * Parámetros de ruta que acompañan a las URL de este catálogo.
     *
     * Un catálogo anidado —establecimientos dentro de un servicio— necesita el
     * servicio para armar sus enlaces (alta, edición, vuelta al listado). El
     * catálogo plano lo deja vacío y las vistas no cambian.
     *
     * @var list<Model>
     */
    protected array $parametrosDeRuta = [];

    /** @return array<string, mixed> */
    abstract protected function reglas(?Model $registro): array;

    /**
     * Reglas para la petición en curso, con el registro de la ruta si lo hay.
     *
     * Es lo que `GuardarCatalogoRequest` consulta: el alta no trae registro y
     * la edición sí, que es la única diferencia entre las dos.
     *
     * @return array<string, mixed>
     */
    public function reglasDeLaPeticion(Request $request): array
    {
        return $this->reglas($this->registroDeLaRuta($request));
    }

    /** El registro que se edita, o `null` en el alta. */
    protected function registroDeLaRuta(Request $request): ?Model
    {
        $parametros = $request->route()?->parameters() ?? [];

        // Si el binding implícito corrió, el parámetro ya es el modelo.
        foreach ($parametros as $parametro) {
            if ($parametro instanceof $this->modelo) {
                return $parametro;
            }
        }

        // Aquí no corre: `update()` recibe `$id`, no el modelo, así que el
        // parámetro de la ruta es el id en crudo. Se busca el registro para
        // poder ignorarlo en la unicidad; si no existe, el controlador
        // responde 404 con su `findOrFail`.
        foreach ($parametros as $parametro) {
            if (is_string($parametro) || is_int($parametro)) {
                $registro = $this->modelo::find($parametro);

                if ($registro !== null) {
                    return $registro;
                }
            }
        }

        return null;
    }

    public function index(Request $request): View
    {
        $filas = $this->modelo::query()->orderBy('id')->paginate(25);

        return view('admin.index', [
            'titulo' => $this->titulo,
            'ruta' => $this->ruta,
            'columnas' => $this->columnas,
            'filas' => $filas,
            'parametros' => $this->parametrosDeRuta,
        ]);
    }

    public function create(): View
    {
        return $this->formulario(new $this->modelo, route($this->ruta.'.store'), 'POST', 'Nuevo');
    }

    public function store(GuardarCatalogoRequest $request): RedirectResponse
    {
        $datos = $request->validated();

        $this->modelo::create($datos);

        return redirect()
            ->route($this->ruta.'.index')
            ->with('ok', 'Registro creado.');
    }

    public function edit(string|int $id): View
    {
        $registro = $this->modelo::findOrFail($id);

        return $this->formulario($registro, route($this->ruta.'.update', $registro), 'PUT', 'Editar');
    }

    public function update(GuardarCatalogoRequest $request, string|int $id): RedirectResponse
    {
        $registro = $this->modelo::findOrFail($id);

        $datos = $request->validated();

        $registro->update($datos);

        return redirect()
            ->route($this->ruta.'.index')
            ->with('ok', 'Registro actualizado.');
    }

    protected function formulario(Model $registro, string $accion, string $metodo, string $prefijo): View
    {
        return view('admin.form', [
            'titulo' => $prefijo.' · '.$this->titulo,
            'ruta' => $this->ruta,
            'campos' => $this->camposConOpciones($registro),
            'registro' => $registro,
            'accion' => $accion,
            'metodo' => $metodo,
            'parametros' => $this->parametrosDeRuta,
        ]);
    }

    /** @return list<array<string, mixed>> */
    protected function camposConOpciones(Model $registro): array
    {
        return $this->campos;
    }

    protected function opcionesSeries(): array
    {
        return Serie::orderBy('codigo')->pluck('codigo', 'id')->all();
    }
}
