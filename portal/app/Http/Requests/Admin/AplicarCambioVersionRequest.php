<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Cambio de versión de plantilla en un tramo de meses (RF-012).
 *
 * La operación de verdad —qué se crea y qué se respeta— la decide
 * `PlantillaService::cambiarVersion()`; aquí solo se comprueba que el
 * formulario traiga lo que esa operación necesita.
 *
 * **El tramo tiene dos extremos y el segundo es opcional.** `hasta_mes`
 * ausente significa «hasta diciembre», que es el comportamiento histórico: los
 * enlaces guardados, los formularios ya abiertos y los llamadores que solo
 * mandaban `desde_mes` siguen haciendo lo mismo. Cuando viene, acota el tramo
 * («de marzo a abril la v1.2»).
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
            // Opcional: ausente = hasta diciembre (comportamiento histórico).
            'hasta_mes' => ['nullable', 'integer', 'min:1', 'max:12', 'gte:desde_mes'],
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
            'hasta_mes.gte' => 'El mes final no puede ser anterior al inicial.',
            'hasta_mes.max' => 'Elija un mes entre 1 y 12.',
        ];
    }
}
