<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Generación del calendario de un año (D-029, RF-046).
 *
 * El rango 2010–2100 es el mismo que usan los comandos y el propio
 * `CalendarioService`: un año fuera de él no tiene feriados cargados, y el
 * plazo se calcularía con un calendario a medias.
 *
 * `authorize()` devuelve `true`: la autorización la resuelve el permiso de la
 * ruta (`catalogos.gestionar`). Moverla aquí sería otro cambio con otro riesgo.
 */
class AplicarCalendarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'anio' => ['required', 'integer', 'min:2010', 'max:2100'],
        ];
    }
}
