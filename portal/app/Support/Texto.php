<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Qué cuenta como contenido en una celda.
 *
 * `trim()` no basta para los archivos REM: las plantillas traen caracteres
 * invisibles pegados del formato original —espacio duro (NBSP), espacio de
 * ancho cero, marca de orden de bytes— que en Excel no se ven pero que sí
 * existen. Una celda que solo tiene eso se ve vacía y no lo está.
 *
 * Tratarla como llena tiene dos consecuencias malas: un campo obligatorio
 * pasaría la validación con la nada dentro, y un dato quedaría descartado sin
 * aviso. Por eso la decisión se toma aquí, una sola vez, y no en cada regla.
 */
final class Texto
{
    /**
     * ¿La cadena está vacía o solo tiene caracteres que no se ven?
     *
     * Una cadena mal formada en UTF-8 no se puede analizar; en ese caso se
     * responde `false`: hay algo escrito y que la regla correspondiente lo
     * juzgue, en lugar de darlo por vacío.
     */
    public static function sinContenido(?string $valor): bool
    {
        if ($valor === null || $valor === '') {
            return true;
        }

        return preg_replace('/[\s\p{Z}\x{FEFF}]+/u', '', $valor) === '';
    }
}
