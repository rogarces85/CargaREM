<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Reapertura de un envío aprobado (RF-044.2).
 *
 * El motivo es obligatorio y con mínimo de diez caracteres: reabrir devuelve
 * el trabajo al establecimiento y ese cambio necesita una razón escrita.
 *
 * `authorize()` devuelve `true`: la autorización sigue en el controlador, con
 * `$this->authorize('reabrir', $envio)`.
 */
class ReabrirEnvioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'motivo' => ['required', 'string', 'min:10', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'motivo.required' => 'Explique por qué reabre el envío.',
            'motivo.min' => 'El motivo necesita al menos 10 caracteres.',
        ];
    }
}
