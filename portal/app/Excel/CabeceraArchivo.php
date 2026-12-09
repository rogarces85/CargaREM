<?php

declare(strict_types=1);

namespace App\Excel;

/**
 * Datos que el archivo declara en su cabecera.
 *
 * En el validador de escritorio se leen de celdas fijas de la hoja "NOMBRE":
 * el establecimiento concatenado desde C3:H3, el mes de C6+D6, el año de B7,
 * la serie de B17 y la versión de A9.
 *
 * Desde la revisión de la hoja NOMBRE (RF-040) se leen además tres datos que
 * el archivo no puede omitir: el código de comuna de C2:G2, el nombre del
 * director o directora de B11 y el del jefe o jefa de estadísticas de B12.
 * Llegan como `null` cuando la celda está vacía.
 */
final class CabeceraArchivo
{
    public function __construct(
        public readonly ?string $establecimiento,
        public readonly ?int $anio,
        public readonly ?int $mes,
        public readonly ?string $serie,
        public readonly ?string $version,
        public readonly string $hoja,
        public readonly ?string $comuna = null,
        public readonly ?string $director = null,
        public readonly ?string $jefe = null,
    ) {}

    public function identificable(): bool
    {
        return $this->establecimiento !== null
            && $this->anio !== null
            && $this->mes !== null
            && $this->serie !== null;
    }
}
