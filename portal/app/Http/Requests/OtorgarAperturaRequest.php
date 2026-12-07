<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Apertura otorgada por el administrador por su cuenta (RF-043).
 *
 * Mismas reglas que la solicitud más la fecha de término opcional: la ventana
 * puede quedar abierta sin plazo, o cerrarse sola un día concreto. El mínimo
 * del motivo es el mismo (quince caracteres), pero el texto es otro: aquí se
 * habla de «la apertura», no de «por qué la necesita».
 *
 * `authorize()` devuelve `true`: la autorización sigue en el controlador, con
 * `$this->authorize('resolver', Apertura::class)`.
 */
class OtorgarAperturaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'establecimiento_id' => ['nullable', 'integer', 'exists:establecimientos,id'],
            'anio' => ['required', 'integer', 'min:2000', 'max:2100'],
            'mes' => ['required', 'integer', 'min:1', 'max:12'],
            'motivo' => ['required', 'string', 'min:15', 'max:500'],
            'vigente_hasta' => ['nullable', 'date', 'after_or_equal:today'],
        ];
    }

    public function messages(): array
    {
        return [
            'motivo.min' => 'El motivo de la apertura necesita al menos 15 caracteres.',
            'vigente_hasta.after_or_equal' => 'La fecha de término no puede ser anterior a hoy.',
        ];
    }
}
