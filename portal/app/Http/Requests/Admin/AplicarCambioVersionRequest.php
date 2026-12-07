<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Cambio de versión de plantilla desde un mes hasta diciembre (RF-012).
 *
 * La operación de verdad —qué se crea y qué se respeta— la decide
 * `PlantillaService::cambiarVersion()`; aquí solo se comprueba que el
 * formulario traiga lo que esa operación necesita.
 *
 * `authorize()` devuelve `true`: la autorización la resuelve el permiso de la
 * ruta (`catalogos.gestionar`). Moverla aquí sería otro cambio con otro riesgo.
 */
class AplicarCambioVersionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $anioMinimo = (int) config('rem.anio_minimo');

        return [
            'anio' => ['required', 'integer', 'min:'.$anioMinimo, 'max:2100'],
            'serie_id' => ['required', 'integer', 'exists:series,id'],
            'desde_mes' => ['required', 'integer', 'min:1', 'max:12'],
            'serie_excel' => ['required', 'string', 'max:60'],
            'serie_interna' => ['required', 'string', 'max:60'],
            'version' => ['required', 'string', 'max:20'],
            'hojas' => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'desde_mes.required' => 'Indique desde qué mes rige la versión.',
        ];
    }
}
