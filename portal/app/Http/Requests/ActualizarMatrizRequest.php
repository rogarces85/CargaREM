<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Matriz establecimiento × serie (T-F1-23, R-SER-03 a R-SER-07).
 *
 * Cada fila es una serie del establecimiento, indexada por su id. Solo se
 * valida la forma de cada fila: la decisión de qué significa una casilla
 * desmarcada (R-SER-06: «se acepta, pero no cuenta») vive en el controlador,
 * que es quien escribe el pivot.
 *
 * `authorize()` devuelve `true`: la autorización la resuelve el permiso de la
 * ruta (`catalogos.gestionar`) y el controlador. Moverla aquí sería otro
 * cambio con otro riesgo.
 */
class ActualizarMatrizRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'series' => ['array'],
            'series.*.obligatoria' => ['nullable', 'boolean'],
            'series.*.vigente_desde' => ['nullable', 'date'],
            'series.*.vigente_hasta' => ['nullable', 'date', 'after_or_equal:series.*.vigente_desde'],
        ];
    }
}
