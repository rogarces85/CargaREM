<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Anulación de una apertura ya otorgada (RF-043).
 *
 * Solo el motivo, con el mismo mínimo de diez caracteres que la resolución:
 * al anular, el bloqueo vuelve a aplicar y el establecimiento necesita saber
 * por qué.
 *
 * `authorize()` devuelve `true`: la autorización sigue en el controlador, con
 * `$this->authorize('anular', $apertura)`.
 */
class AnularAperturaRequest extends FormRequest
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
}
