<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Resolución de una solicitud de apertura: aprobar o rechazar (RF-043).
 *
 * El motivo tiene un mínimo de diez caracteres: quien pide lo lee, y el
 * rechazo sin explicación deja al establecimiento sin qué corregir.
 *
 * `authorize()` devuelve `true`: la autorización sigue en el controlador, con
 * `$this->authorize('resolver', $apertura)`, que es la que conoce la apertura
 * concreta y su estado.
 */
class ResolverAperturaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'decision' => ['required', 'in:aprobar,rechazar'],
            'motivo' => ['required', 'string', 'min:10', 'max:500'],
            'vigente_hasta' => ['nullable', 'date', 'after_or_equal:today'],
        ];
    }
}
