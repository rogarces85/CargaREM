<?php

namespace App\Services;

use App\Models\Plantilla;
use App\Models\PlantillaHoja;
use App\Models\Serie;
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
 * - `cambiarVersion()`: aplica un cambio desde un mes hasta diciembre en una
 *   transacción, **sin pisar** un cambio posterior que ya exista. Así se puede
 *   decir «desde septiembre, versión 1.3» sin saber si en noviembre ya hay otra.
 *
 * El esquema no cambia: se siguen creando y actualizando filas de `plantillas`.
 * El validador sigue tomando la última fila creada de cada período y serie, que
 * es el comportamiento vigente.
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
            $serie = $filas->first()->serie;
            $tramos = [];
            $actual = null;

            foreach ($filas->sortBy('mes') as $plantilla) {
                $clave = $plantilla->version.'|'.$plantilla->serie_excel.'|'.$plantilla->serie_interna;

                // Un tramo continúa si es el mes siguiente y la versión no cambió.
                $continua = $actual !== null
                    && $plantilla->mes === $actual['hasta'] + 1
                    && $clave === $actual['clave'];

                if ($continua) {
                    $actual['hasta'] = $plantilla->mes;

                    continue;
                }

                if ($actual !== null) {
                    $tramos[] = $actual;
                }

                $actual = [
                    'clave'         => $clave,
                    'desde'         => $plantilla->mes,
                    'hasta'         => $plantilla->mes,
                    'version'       => $plantilla->version,
                    'serie_excel'   => $plantilla->serie_excel,
                    'serie_interna' => $plantilla->serie_interna,
                    'hojas'         => $this->contarHojas($anio, $plantilla->serie_interna),
                ];
            }

            if ($actual !== null) {
                $tramos[] = $actual;
            }

            // El último tramo del año es el vigente en diciembre; el que cubre
            // el mes actual lo es de verdad. Se marca el que incluye hoy.
            $mesActual = (int) now()->month;
            $anioActual = (int) now()->year;

            $tramos = array_map(function (array $tramo) use ($anio, $mesActual, $anioActual) {
                $tramo['vigenteHoy'] = $anio === $anioActual
                    && $tramo['desde'] <= $mesActual
                    && $tramo['hasta'] >= $mesActual;

                return $tramo;
            }, $tramos);

            $cubiertos = $plantillas->where('serie_id', $serieId)->pluck('mes')->map(fn ($m) => (int) $m)->all();
            $sinPlantilla = array_values(array_diff(range(1, 12), $cubiertos));

            $resultado[$serieId] = [
                'serie'             => $serie,
                'tramos'            => $tramos,
                'mesesSinPlantilla' => $sinPlantilla,
            ];
        }

        // Las series sin plantillas también aparecen, para que el admin vea que faltan.
        $todas = Serie::orderBy('orden')->orderBy('codigo')->get();

        foreach ($todas as $serie) {
            if (! isset($resultado[$serie->id])) {
                $resultado[$serie->id] = [
                    'serie'             => $serie,
                    'tramos'            => [],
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
     * @return array{
     *     crea: int,
     *     actualiza: int,
     *     respeta: list<int>,
     *     meses: list<int>
     * }
     */
    public function previsualizar(Serie $serie, int $anio, int $desdeMes): array
    {
        return $this->planificar($serie, $anio, $desdeMes, null);
    }

    /**
     * Aplica una versión desde `desdeMes` hasta diciembre.
     *
     * @param  array{version: string, serie_excel: string, serie_interna: string, hojas: string}  $datos
     * @return array{crea: int, actualiza: int, respeta: list<int>, meses: list<int>}
     */
    public function cambiarVersion(Serie $serie, int $anio, int $desdeMes, array $datos): array
    {
        $plan = $this->planificar($serie, $anio, $desdeMes, $datos);

        if ($plan['meses'] === []) {
            return $plan;
        }

        DB::transaction(function () use ($serie, $anio, $desdeMes, $datos, $plan) {
            foreach ($plan['meses'] as $mes) {
                $plantilla = Plantilla::query()
                    ->where('anio', $anio)
                    ->where('mes', $mes)
                    ->where('serie_id', $serie->id)
                    ->orderByDesc('id')
                    ->first();

                if ($plantilla === null) {
                    $plantilla = Plantilla::create([
                        'anio'          => $anio,
                        'mes'           => $mes,
                        'serie_id'      => $serie->id,
                        'serie_excel'   => $datos['serie_excel'],
                        'serie_interna' => $datos['serie_interna'],
                        'version'       => $datos['version'],
                    ]);
                } else {
                    $plantilla->update([
                        'serie_excel'   => $datos['serie_excel'],
                        'serie_interna' => $datos['serie_interna'],
                        'version'       => $datos['version'],
                    ]);
                }
            }

            $this->sincronizarHojas($anio, $datos['serie_interna'], (string) ($datos['hojas'] ?? ''));
        });

        // Recalcular el plan tras escribir: el conteo se hace sobre lo pedido,
        // no sobre lo que ya había, para que el aviso sea el del usuario.
        return $this->planificar($serie, $anio, $desdeMes, $datos, soloConteo: true);
    }

    /**
     * Qué haría el cambio: cuántos meses crea, cuántos actualiza y cuáles
     * respeta porque ya tienen un cambio posterior.
     *
     * @param  array<string, mixed>|null  $datos
     * @return array{crea: int, actualiza: int, respeta: list<int>, meses: list<int>}
     */
    private function planificar(
        Serie $serie,
        int $anio,
        int $desdeMes,
        ?array $datos,
        bool $soloConteo = false,
    ): array {
        $desdeMes = max(1, min(12, $desdeMes));

        $versionPedida = $datos['version'] ?? null;

        // Un cambio posterior es una versión DISTINTA de la que se está
        // aplicando en un mes que ya existía: alguien lo decidió a propósito y
        // no se pisa. Una fila con una versión anterior en el rango sí se
        // actualiza: es justo lo que el admin quiere reemplazar.
        $existentesEnRango = Plantilla::query()
            ->where('anio', $anio)
            ->where('serie_id', $serie->id)
            ->whereIn('mes', range($desdeMes, 12))
            ->get()
            ->keyBy('mes');

        $meses = [];
        $respeta = [];

        for ($mes = $desdeMes; $mes <= 12; $mes++) {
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

        if ($soloConteo) {
            $creados = Plantilla::query()
                ->where('anio', $anio)
                ->where('serie_id', $serie->id)
                ->whereIn('mes', $meses)
                ->count();

            return [
                'crea'      => count($meses) - $creados,
                'actualiza' => $creados,
                'respeta'   => $respeta,
                'meses'     => $meses,
            ];
        }

        $existentes = Plantilla::query()
            ->where('anio', $anio)
            ->where('serie_id', $serie->id)
            ->whereIn('mes', $meses)
            ->count();

        return [
            'crea'      => count($meses) - $existentes,
            'actualiza' => $existentes,
            'respeta'   => $respeta,
            'meses'     => $meses,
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
                'anio'          => $anio,
                'serie_interna' => $serieInterna,
                'hoja'          => $hoja,
                'rango'         => $rango !== '' ? $rango : null,
                'obligatoria'   => true,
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

    private function contarHojas(int $anio, string $serieInterna): int
    {
        return PlantillaHoja::where('anio', $anio)
            ->where('serie_interna', $serieInterna)
            ->count();
    }
}
