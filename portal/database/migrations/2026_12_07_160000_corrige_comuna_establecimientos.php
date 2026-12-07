<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Puebla y corrige `establecimientos.comuna` a partir de `id_comuna`.
 *
 * El dato fiable es `id_comuna`: lo escribe el importador del catálogo Minsal y
 * está correcto en 86 de las 87 filas. La columna de texto `comuna`, en cambio,
 * solo la escribía la siembra mínima y con la comuna de otro código: el array de
 * `L1MinimumSeeder::ESTABLECIMIENTOS` repartió las siete comunas en un orden
 * distinto al de los códigos reales. De ahí que el texto quedara desalineado en
 * 5 de las 7 filas que lo tenían, y vacío en las otras 80.
 *
 * Reimportar el catálogo no lo arregla porque el importador no escribe `comuna`:
 * solo `id_comuna`. Por eso el arreglo va aquí, como migración de datos: el
 * texto se deriva siempre del identificador, con la nómina oficial del Servicio.
 *
 * Formato: título con tildes (`Río Negro`, `San Juan de la Costa`), que es como
 * lo esperan los filtros y agrupaciones de la interfaz. No se usa mayúsculas.
 *
 * Las filas con `id_comuna` NULL se dejan **como están**: de ellas no se puede
 * derivar nada, y escribir un nombre adivinado sería peor que dejarlas vacías.
 */
return new class extends Migration
{
    /**
     * Comunas del Servicio de Salud Osorno: código Minsal => nombre oficial.
     *
     * @var array<int, string>
     */
    public const COMUNAS = [
        10301 => 'Osorno',
        10302 => 'Puerto Octay',
        10303 => 'Purranque',
        10304 => 'Puyehue',
        10305 => 'Río Negro',
        10306 => 'San Juan de la Costa',
        10307 => 'San Pablo',
    ];

    public function up(): void
    {
        self::corregir();
    }

    /**
     * No revierte, y es deliberado.
     *
     * Esta migración puebla una columna que estaba vacía y corrige valores
     * equivocados. Para revertirla de verdad habría que haber guardado el estado
     * previo de cada fila —qué código tenía qué texto antes— y esa copia no se
     * guardó, así que no existe forma fiable de reconstruirla. Devolver a NULL
     * las filas que ahora tienen texto sería inventar un estado que no fue el
     * de todas: había 7 con valor, algunas correctas.
     *
     * Ante la duda, `down()` deja la columna como está. Es una migración de
     * datos que solo puede volver a ejecutarse (es idempotente), no deshacerse.
     */
    public function down(): void
    {
        //
    }

    /**
     * Deriva `comuna` de `id_comuna` en toda la tabla.
     *
     * Idempotente: correrlo dos veces no cambia nada la segunda vez.
     *
     * @return array{pobladas: int, corregidas: int, sin_cambios: int, sin_id_comuna: int, fuera_de_nomina: int}
     */
    public static function corregir(): array
    {
        $cuenta = ['pobladas' => 0, 'corregidas' => 0, 'sin_cambios' => 0, 'sin_id_comuna' => 0, 'fuera_de_nomina' => 0];

        $cuenta['sin_id_comuna'] = DB::table('establecimientos')->whereNull('id_comuna')->count();

        $filas = DB::table('establecimientos')
            ->whereNotNull('id_comuna')
            ->orderBy('id')
            ->get(['id', 'comuna', 'id_comuna']);

        foreach ($filas as $fila) {
            $esperado = self::COMUNAS[(int) $fila->id_comuna] ?? null;

            if ($esperado === null) {
                // Comuna de otro Servicio o código nuevo: no hay nómina para
                // ella y no se inventa.
                $cuenta['fuera_de_nomina']++;

                continue;
            }

            $actual = is_string($fila->comuna) ? trim($fila->comuna) : '';

            if ($actual === $esperado) {
                $cuenta['sin_cambios']++;

                continue;
            }

            DB::table('establecimientos')
                ->where('id', $fila->id)
                ->update(['comuna' => $esperado]);

            // Se distingue «no había nada» de «había otra comuna»: son dos
            // defectos distintos y el informe de producción los separa.
            $actual === '' ? $cuenta['pobladas']++ : $cuenta['corregidas']++;
        }

        return $cuenta;
    }
};
