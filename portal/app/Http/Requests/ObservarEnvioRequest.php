<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Observación de un envío en revisión (T-F3-03).
 *
 * El texto es obligatorio: una observación vacía devuelve el envío al
 * establecimiento sin decirle qué corregir. `serie_id` es opcional y, cuando
 * viene, ata la observación al archivo vigente de esa serie para que se
 * resuelva sola al subir la corrección.
 *
 * `authorize()` devuelve `true`: la autorización sigue en el controlador, con
 * `$this->authorize('observar', $envio)`.
 */
class ObservarEnvioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'texto' => ['required', 'string', 'max:2000'],
            'serie_id' => ['nullable', 'integer', 'exists:series,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'texto.required' => 'Escriba qué debe corregir el establecimiento.',
        ];
    }
}
