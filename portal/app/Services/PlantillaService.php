<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Plantilla;
use App\Models\PlantillaHoja;
use App\Models\Serie;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Versiones de plantilla por serie y año (RF-012).
 *
 * Una plantilla es la versión esperada del Excel para un período y una serie.
 * Cambiar de versión no es un evento de todos los meses: pasa 4 o 5 veces al
 * año, cuando la Unidad publica una planilla nueva. El CRUD fila a fila servía
 * para todo menos para eso: tocar doce meses a mano, y sin ver el historial.
 *
 * Aquí viven las dos operaciones que faltaban:
 *
 * - `segmentos()`: agrupa las filas existentes en tramos de meses
 *   consecutivos con la misma versión. Es la línea de tiempo que se muestra.
 * - `cambiarVersion()`: aplica un cambio en un tramo de meses —desde uno
 *   inicial hasta uno final opcional, diciembre si se omite— en una
 *   transacción, **sin pisar** un cambio posterior que ya exista. Así se puede
 *   decir «desde septiembre, versión 1.3» sin saber si en noviembre ya hay
 *   otra, o «de marzo a abril la 1.2» sin tocar mayo.
 *
 * El esquema no cambia: se siguen creando y actualizando filas de `plantillas`.
 * El validador toma la plantilla de **mayor versión** de cada período y serie
 * (`ValidadorArchivo::plantillaVigente()`), no la última fila creada: el id no
 * dice nada sobre la versión y hay períodos duplicados en la base real.
 */
class PlantillaService
{
    /**
     * Tramos de versiones de un año, por serie.
     *
     * Cada tramo es un rango de meses consecutivos con la misma versión y las
     * mismas hojas. Lo que no existe no se inventa: los meses sin plantilla
     * aparecen como un hueco entre tramos.
     *
     * Además de los tramos, cada grupo trae **qué versión rige cada mes** en
     * `meses` (1..12 → versión o `null`). Es el mismo dato, pero por mes y no
     * por rango: sirve para ver de un vistazo un hueco o un mes que quedó con
     * una versión inesperada. Cuando un mes tiene más de una fila se elige la
     * de **id mayor**, que es exactamente el criterio de
     * `ValidadorArchivo::plantillaVigente()`: la pantalla y el validador no
     * pueden contestar cosas distintas sobre el mismo mes.
     *
     * @return array<int, array{
     *     serie: Serie|null,
     *     tramos: list<array{
     *         desde: int,
     *         hasta: int,
     *         version: string,
     *         serie_excel: string,
     *         serie_interna: string,
     *         hojas: int,
     *         vigenteHoy: bool
     *     }>,
     *     meses: array<int, string|null>,
     *     mesesDuplicados: list<int>,
     *     mesesSinPlantilla: list<int>
     * }>
     */
    public function segmentos(?int $anio = null): array
    {
        $anio ??= (int) now()->year;

        $plantillas = Plantilla::query()
            ->with('serie')
            ->where('anio', $anio)
            ->orderBy('serie_id')
            ->orderBy('mes')
            ->get();

        $porSerie = $plantillas->groupBy('serie_id');
        $resultado = [];

        foreach ($porSerie as $serieId => $filas) {
            /** @var Collection<int, Plantilla> $filas */
            /** @var Serie|null $serie */
            $serie = $filas->first()?->serie;
            $tramos = [];
            $actual = null;
            $claveActual = null;

            foreach ($filas->sortBy('mes') as $plantilla) {
                $clave = $plantilla->version.'|'.$plantilla->serie_excel.'|'.$plantilla->serie_interna;

                // Un tramo continúa si es el mes siguiente y la versión no cambió.
                $continua = $actual !== null
                    && $plantilla->mes === $actual['hasta'] + 1
                    && $clave === $claveActual;

                if ($continua) {
                    $actual['hasta'] = $plantilla->mes;

                    continue;
                }

                if ($actual !== null) {
                    $tramos[] = $actual;
                }

                $claveActual = $clave;

                $actual = [
                    'desde' => $plantilla->mes,
                    'hasta' => $plantilla->mes,
                    'version' => $plantilla->version,
                    'serie_excel' => $plantilla->serie_excel,
                    'serie_interna' => (string) $plantilla->serie_interna,
                    'hojas' => $this->contarHojas($anio, (string) $plantilla->serie_interna),
                ];
            }

            if ($actual !== null) {
                $tramos[] = $actual;
            }

            // El último tramo del año es el vigente en diciembre; el que cubre
            // el mes actual lo es de verdad. Se marca el que incluye hoy.
            $mesActual = (int) now()->month;
            $anioActual = (int) now()->year;

            $tramos = array_map(function (array $tramo) use ($anio, $mesActual, $anioActual): array {
                $tramo['vigenteHoy'] = $anio === $anioActual
                    && $tramo['desde'] <= $mesActual
                    && $tramo['hasta'] >= $mesActual;

                return $tramo;
            }, $tramos);

            $cubiertos = $plantillas->where('serie_id', $serieId)->pluck('mes')->map(fn ($m) => (int) $m)->all();
            $sinPlantilla = array_values(array_diff(range(1, 12), $cubiertos));

            [$meses, $duplicados] = $this->versionesPorMes($filas);

            $resultado[$serieId] = [
                'serie' => $serie,
                'tramos' => $tramos,
                'meses' => $meses,
                'mesesDuplicados' => $duplicados,
                'mesesSinPlantilla' => $sinPlantilla,
            ];
        }

        // Las series sin plantillas también aparecen, para que el admin vea que faltan.
        $todas = Serie::orderBy('orden')->orderBy('codigo')->get();

        foreach ($todas as $serie) {
            if (! isset($resultado[$serie->id])) {
                $resultado[$serie->id] = [
                    'serie' => $serie,
                    'tramos' => [],
                    'meses' => array_fill_keys(range(1, 12), null),
                    'mesesDuplicados' => [],
                    'mesesSinPlantilla' => range(1, 12),
                ];
            }
        }

        ksort($resultado);

        return array_values($resultado);
    }

    /**
     * Previsualiza un cambio de versión sin escribir nada.
     *
     * Se le pasa la versión que el formulario pide para que `respeta` tenga
     * sentido: sin `$version` no hay contra qué comparar las filas que ya
     * existen y el aviso de solapamiento nunca aparecería antes de aplicar.
     * `$hastaMes` es opcional; `null` significa hasta diciembre.
     *
     * @return array{
     *     crea: int,
     *     actualiza: int,
     *     respeta: list<int>,
     *     meses: list<int>
     * }
     */
    public function previsualizar(
        Serie $serie,
        int $anio,
        int $desdeMes,
        ?int $hastaMes = null,
        ?string $version = null,
    ): array {
        $datos = $version === null ? null : ['version' => $version];

        return $this->planificar($serie, $anio, $desdeMes, $datos, $hastaMes);
    }

    /**
     * Aplica una versión en un tramo de meses y devuelve qué hizo.
     *
     * `$hastaMes` ausente aplica hasta diciembre, que es el comportamiento
     * histórico. El conteo de `crea` y `actualiza` se lleva **durante** la
     * escritura: recalcularlo después de escribir contaba como existentes las
     * filas que la propia operación acababa de crear y el administrador veía
     * «0 creadas» aunque hubiera creado doce.
     *
     * @param  array{version: string, serie_excel: string, serie_interna: string, hojas: string}  $datos
     * @return array{crea: int, actualiza: int, respeta: list<int>, meses: list<int>}
     */
    public function cambiarVersion(
        Serie $serie,
        int $anio,
        int $desdeMes,
        array $datos,
        ?int $hastaMes = null,
    ): array {
        $plan = $this->planificar($serie, $anio, $desdeMes, $datos, $hastaMes);

        if ($plan['meses'] === []) {
            return $plan;
        }

        $creados = 0;
        $actualizados = 0;

        DB::transaction(function () use ($serie, $anio, $datos, $plan, &$creados, &$actualizados) {
            foreach ($plan['meses'] as $mes) {
                $existente = Plantilla::query()
                    ->where('anio', $anio)
                    ->where('mes', $mes)
                    ->where('serie_id', $serie->id)
                    ->orderByDesc('id')
                    ->first();

                if ($existente === null) {
                    Plantilla::create([
                        'anio' => $anio,
                        'mes' => $mes,
                        'serie_id' => $serie->id,
                        'serie_excel' => $datos['serie_excel'],
                        'serie_interna' => $datos['serie_interna'],
                        'version' => $datos['version'],
                    ]);
                    $creados++;

                    continue;
                }

                $existente->update([
                    'serie_excel' => $datos['serie_excel'],
                    'serie_interna' => $datos['serie_interna'],
                    'version' => $datos['version'],
                ]);
                $actualizados++;
            }

            $this->sincronizarHojas($anio, $datos['serie_interna'], (string) ($datos['hojas'] ?? ''));
        });

        return [
            'crea' => $creados,
            'actualiza' => $actualizados,
            'respeta' => $plan['respeta'],
            'meses' => $plan['meses'],
        ];
    }

    /**
     * Qué haría el cambio: cuántos meses crea, cuántos actualiza y cuáles
     * respeta porque ya tienen un cambio posterior.
     *
     * `$hastaMes` ausente significa hasta diciembre. Un rango invertido no es
     * asunto de este método —el request ya lo valida—, pero se acota por si
     * alguien llama al servicio desde un comando.
     *
     * @param  array<string, mixed>|null  $datos
     * @return array{crea: int, actualiza: int, respeta: list<int>, meses: list<int>}
     */
    private function planificar(
        Serie $serie,
        int $anio,
        int $desdeMes,
        ?array $datos,
        ?int $hastaMes = null,
    ): array {
        $desdeMes = max(1, min(12, $desdeMes));

        $hasta = $hastaMes ?? 12;
        // Un rango inválido no es asunto del servicio (el request ya lo valida),
        // pero se acota por si alguien llama desde un comando.
        $hasta = max($desdeMes, min(12, $hasta));

        $versionPedida = $datos['version'] ?? null;

        // Un cambio posterior es una versión DISTINTA de la que se está
        // aplicando en un mes que ya existía: alguien lo decidió a propósito y
        // no se pisa. Una fila con una versión anterior en el rango sí se
        // actualiza: es justo lo que el admin quiere reemplazar.
        $existentesEnRango = Plantilla::query()
            ->where('anio', $anio)
            ->where('serie_id', $serie->id)
            ->whereIn('mes', range($desdeMes, $hasta))
            ->get()
            ->keyBy('mes');

        $meses = [];
        $respeta = [];

        for ($mes = $desdeMes; $mes <= $hasta; $mes++) {
            $fila = $existentesEnRango->get($mes);

            // Un mes posterior con OTRA versión **que no se va a reemplazar**
            // es un cambio deliberado de alguien más: se respeta.
            // Solo cuenta como «posterior» lo que está después del mes en que
            // empieza el cambio y ya tiene otra versión aplicada.
            if ($fila !== null
                && $versionPedida !== null
                && $mes > $desdeMes
                && $fila->version !== $versionPedida) {
                $respeta[] = $mes;

                continue;
            }

            $meses[] = $mes;
        }

        $existentes = Plantilla::query()
            ->where('anio', $anio)
            ->where('serie_id', $serie->id)
            ->whereIn('mes', $meses)
            ->count();

        return [
            'crea' => count($meses) - $existentes,
            'actualiza' => $existentes,
            'respeta' => $respeta,
            'meses' => $meses,
        ];
    }

    /**
     * Reemplaza las hojas del par (año, serie interna).
     *
     * Mismo formato que el formulario de siempre: una hoja por línea,
     * `NOMBRE|RANGO`.
     */
    public function sincronizarHojas(int $anio, string $serieInterna, string $texto): void
    {
        PlantillaHoja::where('anio', $anio)
            ->where('serie_interna', $serieInterna)
            ->delete();

        foreach (preg_split('/\r\n|\r|\n/', $texto) ?: [] as $linea) {
            $linea = trim($linea);

            if ($linea === '') {
                continue;
            }

            [$hoja, $rango] = array_pad(array_map('trim', explode('|', $linea, 2)), 2, null);

            if ($hoja === '') {
                continue;
            }

            PlantillaHoja::create([
                'anio' => $anio,
                'serie_interna' => $serieInterna,
                'hoja' => $hoja,
                'rango' => $rango !== '' ? $rango : null,
                'obligatoria' => true,
            ]);
        }
    }

    /** Hojas declaradas para el par (año, serie interna). */
    public function hojasDe(int $anio, string $serieInterna): string
    {
        return PlantillaHoja::where('anio', $anio)
            ->where('serie_interna', $serieInterna)
            ->orderBy('hoja')
            ->get()
            ->map(fn (PlantillaHoja $h) => $h->hoja.($h->rango ? '|'.$h->rango : ''))
            ->implode("\n");
    }

    /**
     * La versión que rige cada mes de una serie, y los meses con más de una fila.
     *
     * Sale siempre con las doce claves 1..12 y `null` donde no hay plantilla,
     * para que quien lo pinte no tenga que adivinar qué meses faltan: el hueco
     * es tan dato como la versión.
     *
     * El desempate por `id` no es arbitrario. `plantillaVigente()` del validador
     * resuelve un período duplicado igual —la fila más reciente, la última que
     * tocó el administrador—, y la pantalla no puede decir una cosa y el
     * validador aplicar otra. Los meses empatados se informan aparte para que
     * la vista pueda marcarlos: elegir en silencio la que se va a validar es
     * justo lo que deja pasar un error de configuración.
     *
     * @param  Collection<int, Plantilla>  $filas
     * @return array{array<int, string|null>, list<int>}
     */
    private function versionesPorMes(Collection $filas): array
    {
        $meses = array_fill_keys(range(1, 12), null);
        $duplicados = [];

        /** @var array<int, Plantilla> $ganadoras */
        $ganadoras = [];

        foreach ($filas as $plantilla) {
            $mes = (int) $plantilla->mes;
            $previa = $ganadoras[$mes] ?? null;

            if ($previa !== null) {
                $duplicados[$mes] = $mes;
            }

            // La más reciente por id: el mismo desempate que el validador.
            if ($previa === null || (int) $plantilla->id > (int) $previa->id) {
                $ganadoras[$mes] = $plantilla;
            }
        }

        foreach ($ganadoras as $mes => $plantilla) {
            if ($mes >= 1 && $mes <= 12) {
                $meses[$mes] = $plantilla->version;
            }
        }

        return [$meses, array_values($duplicados)];
    }

    private function contarHojas(int $anio, string $serieInterna): int
    {
        return PlantillaHoja::where('anio', $anio)
            ->where('serie_interna', $serieInterna)
            ->count();
    }
}
