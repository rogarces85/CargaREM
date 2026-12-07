<?php

declare(strict_types=1);

namespace App\Support;

/**
 * La versión de plantilla, tal como la escribe el Minsal, en un solo lugar.
 *
 * El catálogo guarda la versión como texto libre: «Versión 1.2:», «Version 1.2»,
 * «1.2», y en el catálogo de ejemplo del repositorio, «1». Comparar esos textos
 * a mano con `===` da falsos negativos, y compararlos con `orderBy('version')`
 * ordena alfabéticamente, donde «1.10» va antes que «1.9».
 *
 * **Este es el único normalizador.** Antes vivía privado en `ReglaV3Version`;
 * ahora lo usan la regla (para comparar el archivo con su plantilla) y el
 * validador (para elegir la plantilla del período). Si hubiera dos, en la
 * primera versión nueva del formato dirían cosas distintas y la plantilla
 * elegida no sería la que V3 espera.
 */
final class VersionPlantilla
{
    /**
     * «Versión 1.2: SERIE BS1» y «Version 1.2» normalizan a «1.2».
     *
     * Devuelve `null` cuando no hay nada que comparar; no inventa un cero,
     * porque «sin versión» y «versión 0» no son lo mismo.
     */
    public static function normalizar(?string $valor): ?string
    {
        if ($valor === null || trim($valor) === '') {
            return null;
        }

        if (preg_match('/(\d+(?:\.\d+)+)/', $valor, $m)) {
            return $m[1];
        }

        return trim($valor);
    }

    /**
     * Compara dos versiones en crudo (-1, 0, 1).
     *
     * Usa `version_compare` sobre lo normalizado porque la versión es
     * numérica por tramos: «1.10» es mayor que «1.9», y una cadena simple lo
     * ordenaría al revés. Lo que no se puede leer vale menos que cualquier
     * cosa legible: una plantilla con versión vacía nunca debe ganarle a una
     * que sí la declara.
     */
    public static function comparar(?string $a, ?string $b): int
    {
        return version_compare(
            self::normalizar($a) ?? '',
            self::normalizar($b) ?? ''
        );
    }
}
