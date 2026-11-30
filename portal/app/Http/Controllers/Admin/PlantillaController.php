<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plantilla;
use App\Models\Serie;
use App\Services\PlantillaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Gestión de plantillas (RF-012).
 *
 * Una plantilla es la versión esperada del Excel para un año, mes y serie. Las
 * hojas van por año y serie interna (no por plantilla mensual): se editan como
 * líneas `HOJA|RANGO`.
 *
 * La pantalla principal es una **línea de tiempo**: qué versión rige cada tramo
 * del año, por serie. El cambio de versión —lo que pasa 4 o 5 veces al año— es
 * una sola operación desde un mes hasta diciembre, con previsualización del
 * impacto. El CRUD fila a fila sigue existiendo para excepciones puntuales.
 *
 * `plantilla_cabecera` no se edita: son las etiquetas del formato oficial y se
 * cargan con el seeder de catálogo.
 */
class PlantillaController extends Controller
{
    public function __construct(private readonly PlantillaService $plantillas)
    {
    }

    public function index(Request $request): View
    {
        $anio = $request->integer('anio') ?: (int) now()->year;
        $anio = max(2000, min(2100, $anio));

        // Filtro opcional por serie: es a lo que lleva «Ver filas».
        $serieId = $request->integer('serie_id') ?: null;

        $filas = $serieId === null
            ? collect()
            : Plantilla::with('serie')
                ->where('anio', $anio)
                ->where('serie_id', $serieId)
                ->orderBy('mes')
                ->get();

        return view('admin.plantillas.index', [
            'anio'    => $anio,
            'series'  => $this->plantillas->segmentos($anio),
            'filas'   => $filas,
            'serieId' => $serieId,
            'total'   => Plantilla::where('anio', $anio)->count(),
        ]);
    }

    /** Formulario del cambio de versión, con su previsualización. */
    public function cambiar(Request $request): View
    {
        $anio = max(2000, min(2100, $request->integer('anio') ?: (int) now()->year));
        $serieId = $request->integer('serie_id') ?: Serie::orderBy('orden')->value('id');
        $desdeMes = max(1, min(12, $request->integer('desde_mes') ?: (int) now()->month));

        $serie = Serie::findOrFail($serieId);

        // La previsualización se calcula con lo que haya en el formulario, para
        // que el admin vea el impacto antes de confirmar.
        $plan = $this->plantillas->previsualizar($serie, $anio, $desdeMes);

        return view('admin.plantillas.cambiar', [
            'anio'     => $anio,
            'serie'    => $serie,
            'desdeMes' => $desdeMes,
            'series'   => Serie::orderBy('orden')->orderBy('codigo')->get(),
            'plan'     => $plan,
            'hojas'    => old('hojas', $this->plantillas->hojasDe($anio, $serie->codigo.'1')),
        ]);
    }

    public function aplicar(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'anio'          => ['required', 'integer', 'min:2000', 'max:2100'],
            'serie_id'      => ['required', 'integer', 'exists:series,id'],
            'desde_mes'     => ['required', 'integer', 'min:1', 'max:12'],
            'serie_excel'   => ['required', 'string', 'max:60'],
            'serie_interna' => ['required', 'string', 'max:60'],
            'version'       => ['required', 'string', 'max:20'],
            'hojas'         => ['nullable', 'string'],
        ], [
            'desde_mes.required' => 'Indique desde qué mes rige la versión.',
        ]);

        $serie = Serie::findOrFail($datos['serie_id']);

        $resultado = $this->plantillas->cambiarVersion($serie, (int) $datos['anio'], (int) $datos['desde_mes'], [
            'version'       => $datos['version'],
            'serie_excel'   => $datos['serie_excel'],
            'serie_interna' => $datos['serie_interna'],
            'hojas'         => $datos['hojas'] ?? '',
        ]);

        $mensaje = "{$serie->codigo}: {$datos['version']} desde el mes {$datos['desde_mes']}. "
            ."{$resultado['crea']} mes(es) creado(s) y {$resultado['actualiza']} actualizado(s).";

        if ($resultado['respeta'] !== []) {
            $mensaje .= ' Se respetaron los cambios posteriores de: '
                .implode(', ', $resultado['respeta']).'.';
        }

        return redirect()
            ->route('admin.plantillas.index', ['anio' => $datos['anio']])
            ->with('ok', $mensaje);
    }

    public function create(Request $request): View
    {
        $anio = max(2000, min(2100, $request->integer('anio') ?: (int) now()->year));

        return view('admin.plantillas.form', [
            'titulo'    => 'Nueva plantilla',
            'plantilla' => new Plantilla(),
            'accion'    => route('admin.plantillas.store'),
            'metodo'    => 'POST',
            'series'    => Serie::orderBy('codigo')->pluck('codigo', 'id')->all(),
            'hojas'     => old('hojas', ''),
            'anio'      => $anio,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $this->validar($request, null);

        $plantilla = Plantilla::create($this->atributos($datos));
        $this->plantillas->sincronizarHojas($plantilla->anio, $plantilla->serie_interna, $datos['hojas'] ?? '');

        return redirect()
            ->route('admin.plantillas.index', ['anio' => $plantilla->anio])
            ->with('ok', 'Plantilla creada.');
    }

    public function edit(Plantilla $plantilla): View
    {
        return view('admin.plantillas.form', [
            'titulo'    => 'Editar plantilla',
            'plantilla' => $plantilla,
            'accion'    => route('admin.plantillas.update', $plantilla),
            'metodo'    => 'PUT',
            'series'    => Serie::orderBy('codigo')->pluck('codigo', 'id')->all(),
            'hojas'     => old('hojas', $this->plantillas->hojasDe($plantilla->anio, $plantilla->serie_interna)),
            'anio'      => $plantilla->anio,
        ]);
    }

    public function update(Request $request, Plantilla $plantilla): RedirectResponse
    {
        $datos = $this->validar($request, $plantilla);

        $plantilla->update($this->atributos($datos));
        $this->plantillas->sincronizarHojas($plantilla->anio, $plantilla->serie_interna, $datos['hojas'] ?? '');

        return redirect()
            ->route('admin.plantillas.index', ['anio' => $plantilla->anio])
            ->with('ok', 'Plantilla actualizada.');
    }

    /** @return array<string, mixed> */
    private function validar(Request $request, ?Plantilla $plantilla): array
    {
        return $request->validate([
            'anio'          => ['required', 'integer', 'min:2000', 'max:2100'],
            'mes'           => ['required', 'integer', 'min:1', 'max:12'],
            'serie_id'      => ['required', 'integer', 'exists:series,id'],
            'serie_excel'   => ['required', 'string', 'max:60'],
            'serie_interna' => ['required', 'string', 'max:60'],
            'version'       => [
                'required', 'string', 'max:20',
                Rule::unique('plantillas', 'version')
                    ->where('anio', $request->integer('anio'))
                    ->where('mes', $request->integer('mes'))
                    ->where('serie_id', $request->integer('serie_id'))
                    ->ignore($plantilla?->getKey()),
            ],
            'hojas'         => ['nullable', 'string'],
        ], [
            'version.unique' => 'Ya existe esa versión para el mismo año, mes y serie.',
        ]);
    }

    /** @param array<string, mixed> $datos */
    private function atributos(array $datos): array
    {
        return [
            'anio'          => (int) $datos['anio'],
            'mes'           => (int) $datos['mes'],
            'serie_id'      => (int) $datos['serie_id'],
            'serie_excel'   => $datos['serie_excel'],
            'serie_interna' => $datos['serie_interna'],
            'version'       => $datos['version'],
        ];
    }
}
