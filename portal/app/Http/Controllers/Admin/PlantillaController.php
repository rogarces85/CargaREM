<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AplicarCambioVersionRequest;
use App\Http\Requests\Admin\GuardarPlantillaRequest;
use App\Models\Plantilla;
use App\Models\Serie;
use App\Services\PlantillaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
    public function __construct(private readonly PlantillaService $plantillas) {}

    public function index(Request $request): View
    {
        $anio = $this->anioSolicitado($request);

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
            'anio' => $anio,
            'series' => $this->plantillas->segmentos($anio),
            'filas' => $filas,
            'serieId' => $serieId,
            'total' => Plantilla::where('anio', $anio)->count(),
        ]);
    }

    /** Formulario del cambio de versión, con su previsualización. */
    public function cambiar(Request $request): View
    {
        $anio = $this->anioSolicitado($request);
        $serieId = $request->integer('serie_id') ?: Serie::orderBy('orden')->value('id');
        $desdeMes = max(1, min(12, $request->integer('desde_mes') ?: (int) now()->month));

        // El mes final es opcional: vacío = hasta diciembre. Se acota igual que
        // en el servicio para que el formulario no muestre un rango invertido
        // mientras el admin lo está escribiendo.
        $hastaMes = $request->filled('hasta_mes')
            ? max($desdeMes, min(12, $request->integer('hasta_mes')))
            : null;

        $serie = Serie::findOrFail($serieId);

        // La previsualización se calcula con lo que haya en el formulario, para
        // que el admin vea el impacto antes de confirmar. Se le pasa la versión
        // pedida: sin ella no hay contra qué comparar y el aviso de
        // solapamiento no podría aparecer aquí.
        $plan = $this->plantillas->previsualizar(
            $serie,
            $anio,
            $desdeMes,
            $hastaMes,
            $request->string('version')->toString() ?: null,
        );

        return view('admin.plantillas.cambiar', [
            'anio' => $anio,
            'serie' => $serie,
            'desdeMes' => $desdeMes,
            'hastaMes' => $hastaMes,
            'series' => Serie::orderBy('orden')->orderBy('codigo')->get(),
            'plan' => $plan,
            'hojas' => old('hojas', $this->plantillas->hojasDe($anio, $serie->codigo.'1')),
        ]);
    }

    public function aplicar(AplicarCambioVersionRequest $request): RedirectResponse
    {
        $datos = $request->validated();

        $serie = Serie::findOrFail($datos['serie_id']);

        $desdeMes = (int) $datos['desde_mes'];
        $hastaMes = isset($datos['hasta_mes']) ? (int) $datos['hasta_mes'] : null;

        $resultado = $this->plantillas->cambiarVersion($serie, (int) $datos['anio'], $desdeMes, [
            'version' => $datos['version'],
            'serie_excel' => $datos['serie_excel'],
            'serie_interna' => $datos['serie_interna'],
            'hojas' => $datos['hojas'] ?? '',
        ], $hastaMes);

        $rango = $hastaMes === null
            ? "desde el mes {$desdeMes} hasta diciembre"
            : "del mes {$desdeMes} al mes {$hastaMes}";

        $mensaje = "{$serie->codigo}: {$datos['version']} {$rango}. "
            ."Se crearon {$resultado['crea']} fila(s) y se actualizaron {$resultado['actualiza']}.";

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
        $anio = $this->anioSolicitado($request);

        return view('admin.plantillas.form', [
            'titulo' => 'Nueva plantilla',
            'plantilla' => new Plantilla,
            'accion' => route('admin.plantillas.store'),
            'metodo' => 'POST',
            'series' => Serie::orderBy('codigo')->pluck('codigo', 'id')->all(),
            'hojas' => old('hojas', ''),
            'anio' => $anio,
        ]);
    }

    public function store(GuardarPlantillaRequest $request): RedirectResponse
    {
        $datos = $request->validated();

        $plantilla = Plantilla::create($this->atributos($datos));
        $this->plantillas->sincronizarHojas($plantilla->anio, $plantilla->serie_interna, $datos['hojas'] ?? '');

        return redirect()
            ->route('admin.plantillas.index', ['anio' => $plantilla->anio])
            ->with('ok', 'Plantilla creada.');
    }

    public function edit(Plantilla $plantilla): View
    {
        return view('admin.plantillas.form', [
            'titulo' => 'Editar plantilla',
            'plantilla' => $plantilla,
            'accion' => route('admin.plantillas.update', $plantilla),
            'metodo' => 'PUT',
            'series' => Serie::orderBy('codigo')->pluck('codigo', 'id')->all(),
            'hojas' => old('hojas', $this->plantillas->hojasDe($plantilla->anio, $plantilla->serie_interna)),
            'anio' => $plantilla->anio,
        ]);
    }

    public function update(GuardarPlantillaRequest $request, Plantilla $plantilla): RedirectResponse
    {
        $datos = $request->validated();

        $plantilla->update($this->atributos($datos));
        $this->plantillas->sincronizarHojas($plantilla->anio, $plantilla->serie_interna, $datos['hojas'] ?? '');

        return redirect()
            ->route('admin.plantillas.index', ['anio' => $plantilla->anio])
            ->with('ok', 'Plantilla actualizada.');
    }

    /**
     * El año que pide la pantalla, acotado al rango gestionable (RF-046).
     *
     * Los períodos anteriores a `rem.anio_minimo` no se gestionan, así que
     * pedirlos lleva al año por defecto en vez de a una pantalla vacía. El
     * tope de 2100 se conserva: no hay datos posibles más allá.
     */
    private function anioSolicitado(Request $request): int
    {
        $minimo = (int) config('rem.anio_minimo');
        $porDefecto = max($minimo, (int) now()->year);

        return max($minimo, min(2100, $request->integer('anio', $porDefecto)));
    }

    /** @param array<string, mixed> $datos */
    private function atributos(array $datos): array
    {
        return [
            'anio' => (int) $datos['anio'],
            'mes' => (int) $datos['mes'],
            'serie_id' => (int) $datos['serie_id'],
            'serie_excel' => $datos['serie_excel'],
            'serie_interna' => $datos['serie_interna'],
            'version' => $datos['version'],
        ];
    }
}
