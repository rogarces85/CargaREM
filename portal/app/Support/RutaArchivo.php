<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Un solo lugar para construir las rutas del árbol de archivos REM.
 *
 * El árbol tiene una razón de ser: el año primero, el mes después y la serie
 * antes del establecimiento permiten encontrar un archivo con lo que el
 * usuario recuerda («la serie A de septiembre del 2026») sin consultar la base
 * de datos. El patrón es:
 *
 *     {raiz}/{anio}/{mes:02d}/{SERIE}/{codigo_establecimiento}/v{version}/{nombre}
 *
 * Es una clase sin estado y sin dependencias: se prueba sin base de datos ni
 * disco, y **no normaliza el nombre del archivo** (de eso se encarga quien lo
 * genera: `Str::uuid()` en la subida real, el seeder en la demostración).
 *
 * La serie se normaliza porque llega escrita de mil maneras («a», «Serie A»,
 * «A-1»); sin normalizar, la misma serie abriría carpetas distintas y el árbol
 * dejaría de servir para buscar.
 */
final class RutaArchivo
{
    /** Valor que ocupa el lugar de la serie cuando no se conoce. */
    public const SERIE_DESCONOCIDA = 'X';

    private function __construct() {}

    /** Raíz del árbol, según configuración (`rem.archivos.ruta`). */
    public static function raiz(): string
    {
        return (string) config('rem.archivos.ruta');
    }

    /**
     * Código de serie apto para una carpeta: mayúsculas y solo `[A-Z0-9]`.
     *
     * Una serie vacía o nula no puede quedar en blanco —dejaría dos barras
     * seguidas en la ruta— así que ocupa su lugar `X`.
     */
    public static function normalizarSerie(?string $codigo): string
    {
        $limpio = preg_replace('/[^A-Z0-9]/', '', strtoupper(trim((string) $codigo)));

        if ($limpio === null || $limpio === '') {
            return self::SERIE_DESCONOCIDA;
        }

        return $limpio;
    }

    /** Carpeta de una versión concreta de una serie. */
    public static function directorio(
        int $anio,
        int $mes,
        string $serie,
        string $codigoEstablecimiento,
        int $version,
    ): string {
        return sprintf(
            '%s/%d/%02d/%s/%s/v%d',
            self::raiz(),
            $anio,
            $mes,
            self::normalizarSerie($serie),
            $codigoEstablecimiento,
            $version
        );
    }

    /** Ruta completa de un archivo dentro de la carpeta de su versión. */
    public static function archivo(
        int $anio,
        int $mes,
        string $serie,
        string $codigoEstablecimiento,
        int $version,
        string $nombre,
    ): string {
        return self::directorio($anio, $mes, $serie, $codigoEstablecimiento, $version).'/'.$nombre;
    }
}
