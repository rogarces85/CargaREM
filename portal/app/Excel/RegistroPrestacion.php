<?php

declare(strict_types=1);

namespace App\Excel;

use App\Support\Texto;

/**
 * Una prestación del diccionario, leída de una hoja.
 *
 * `valores` trae las celdas del rango `inicio..fin` en la línea indicada, en
 * orden. Una celda vacía viaja como null: distinguir "vacío" de "cero" es lo
 * que permite detectar un dato faltante en un total que debería sumar.
 *
 * Una celda con solo caracteres invisibles no es un dato: cuenta como vacía,
 * que es lo que el usuario ve en Excel. El aviso de que esa celda tiene basura
 * lo da V7 con su propio código.
 */
final class RegistroPrestacion
{
    /**
     * @param  list<array{celda: string, valor: mixed, formula: bool, calculado: mixed}>  $valores
     */
    public function __construct(
        public readonly string $hoja,
        public readonly int $linea,
        public readonly ?string $codigo,
        public readonly ?string $texto,
        public readonly ?string $tipoDato,
        public readonly array $valores,
    ) {}

    public function tieneDatos(): bool
    {
        foreach ($this->valores as $v) {
            if (! Texto::sinContenido($v['valor'] === null ? null : (string) $v['valor'])) {
                return true;
            }
        }

        return false;
    }
}
