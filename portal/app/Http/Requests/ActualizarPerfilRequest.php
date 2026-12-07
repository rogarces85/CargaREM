<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Cambio de los datos propios de la cuenta (D-030).
 *
 * La contraseña nueva es opcional: dejar los dos campos vacíos cambia solo el
 * nombre. Si viene una, se exige la actual y la confirmación, porque el portal
 * es el único que puede restablecerla y un error de tipeo deja al usuario
 * fuera hasta que el administrador intervenga.
 *
 * El correo no está en las reglas a propósito: lo administra el portal, no el
 * usuario.
 *
 * `authorize()` devuelve `true`: la autenticación la resuelve el middleware de
 * la ruta, y el controlador opera siempre sobre `$request->user()`.
 */
class ActualizarPerfilRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'actual' => ['nullable', 'required_with:password', 'current_password'],
            'password' => ['nullable', 'string', 'min:12', 'confirmed'],
        ];
    }

    public function messages(): array
    {
        return [
            'actual.current_password' => 'La contraseña actual no coincide.',
            'password.min' => 'La contraseña nueva debe tener al menos 12 caracteres.',
            'password.confirmed' => 'La confirmación de la contraseña no coincide.',
        ];
    }
}
