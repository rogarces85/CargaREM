<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Solicitud de nueva subida al establecimiento (RF-044).
 *
 * Tres alcances en una sola acción —una serie, todas las series de un envío o
 * todos los establecimientos asignados en un período— y cada uno exige sus
 * propios campos: el `required_if` los vuelve obligatorios solo cuando el
 * alcance elegido los usa. Los demás quedan opcionales y pueden llegar vacíos.
 *
 * `authorize()` devuelve `true`: aquí no se puede decidir, porque el permiso
 * depende del estado del envío —`observar` si está en revisión, `reabrir` si
 * ya se aprobó— y eso lo resuelve el controlador una vez conoce el envío.
 */
class SolicitarReenvioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'alcance' => ['required', 'in:serie,envio,asignados'],
            'motivo' => ['required', 'string', 'min:10', 'max:500'],
            'envio_id' => ['required_if:alcance,serie,envio', 'nullable', 'integer', 'exists:envios,id'],
            'serie_id' => ['required_if:alcance,serie', 'nullable', 'integer', 'exists:series,id'],
            'anio' => ['required_if:alcance,asignados', 'nullable', 'integer', 'min:2000', 'max:2100'],
            'mes' => ['required_if:alcance,asignados', 'nullable', 'integer', 'min:1', 'max:12'],
        ];
    }

    public function messages(): array
    {
        return [
            'motivo.required' => 'Escriba qué debe corregir el establecimiento.',
            'motivo.min' => 'El motivo necesita al menos 10 caracteres.',
            'alcance.required' => 'Indique el alcance de la solicitud.',
        ];
    }
}
