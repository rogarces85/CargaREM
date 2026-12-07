<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\GuardarCatalogoRequest;
use App\Models\Feriado;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Feriados del calendario (D-029).
 *
 * Se administran a mano porque la lista oficial cambia cada año y el portal no
 * depende de internet en runtime. La lista se siembra con los años verificados
 * (`rem:feriados:cargar`) y el administrador corrige o suma lo que falte.
 *
 * Vive dentro del módulo Calendario: los feriados son la entrada del cálculo
 * del plazo, y se editan donde se ve su efecto. Tras guardar se vuelve a esa
 * pestaña, conservando el año del feriado que se tocó.
 */
class FeriadoController extends CatalogoController
{
    protected string $modelo = Feriado::class;

    protected string $ruta = 'admin.calendario.feriados';

    protected string $titulo = 'Feriados';

    protected array $columnas = Feriado::COLUMNAS;

    /**
     * Los feriados se ordenan por fecha, no por id.
     *
     * El CRUD genérico ordena por id, que para un catálogo es razonable pero
     * para un calendario no: al cargarse dos años seguidos, el más reciente
     * quedaba al final de la segunda página. Se listan del más próximo al más
     * antiguo, que es como se revisan.
     */
    public function index(Request $request): View
    {
        $consulta = Feriado::query()->orderByDesc('fecha');

        // El año de la pestaña acota la lista: revisar los feriados de 2027
        // entre los de 2019 no tiene sentido.
        if ($request->filled('anio')) {
            $consulta->whereBetween('fecha', ["{$request->integer('anio')}-01-01", "{$request->integer('anio')}-12-31"]);
        }

        return view('admin.index', [
            'titulo' => $this->titulo,
            'ruta' => $this->ruta,
            'columnas' => $this->columnas,
            'filas' => $consulta->paginate(50)->appends($request->only('anio')),
            'anio' => $request->filled('anio') ? $request->integer('anio') : null,
        ]);
    }

    public function store(GuardarCatalogoRequest $request): RedirectResponse
    {
        $datos = $request->validated();

        $feriado = Feriado::create($datos);

        return $this->volverAlCalendario($feriado, 'Feriado creado.');
    }

    public function edit(string|int $id): View
    {
        $registro = Feriado::findOrFail($id);

        return $this->formulario(
            $registro,
            route($this->ruta.'.update', $registro),
            'PUT',
            'Editar feriado',
        );
    }

    public function update(GuardarCatalogoRequest $request, string|int $id): RedirectResponse
    {
        $registro = Feriado::findOrFail($id);

        $datos = $request->validated();

        $registro->update($datos);

        return $this->volverAlCalendario($registro, 'Feriado actualizado.');
    }

    /** Vuelve a la pestaña de feriados, en el año del feriado que se tocó. */
    private function volverAlCalendario(Feriado $feriado, string $mensaje): RedirectResponse
    {
        return redirect()
            ->route('admin.calendario.index', [
                'tab' => 'feriados',
                'anio' => $feriado->fecha?->year,
            ])
            ->with('ok', $mensaje);
    }

    protected array $campos = [
        ['name' => 'fecha', 'label' => 'Fecha', 'type' => 'date', 'required' => true],
        ['name' => 'nombre', 'label' => 'Nombre', 'required' => true],
        ['name' => 'ambito', 'label' => 'Ámbito', 'type' => 'select'],
        ['name' => 'region', 'label' => 'Región (opcional)'],
    ];

    protected function camposConOpciones(Model $registro): array
    {
        $campos = $this->campos;

        $campos[2]['options'] = [
            Feriado::NACIONAL => 'Nacional',
            Feriado::REGIONAL => 'Regional',
        ];

        return $campos;
    }

    protected function reglas(?Model $registro): array
    {
        return [
            'fecha' => ['required', 'date', Rule::unique('feriados', 'fecha')->ignore($registro?->getKey())],
            'nombre' => ['required', 'string', 'max:120'],
            'ambito' => ['required', Rule::in([Feriado::NACIONAL, Feriado::REGIONAL])],
            'region' => ['nullable', 'string', 'max:80'],
        ];
    }
}
