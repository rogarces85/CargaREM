<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Reset de la contraseña de otro usuario por el administrador (RF-014).
 *
 * Solo la forma: clave nueva y su confirmación, con el mínimo de doce
 * caracteres. Que el administrador no pueda resetear **su propia** clave se
 * comprueba en el controlador, que es quien sabe quién está en sesión.
 *
 * `authorize()` devuelve `true`: la autorización sigue en el controlador y en
 * el permiso de la ruta.
 */
class CambiarPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ];
    }

    public function messages(): array
    {
        return [
            'password.required' => 'Escriba la contraseña nueva.',
            'password.min' => 'La contraseña necesita al menos 12 caracteres.',
            'password.confirmed' => 'Las dos contraseñas no coinciden.',
        ];
    }
}
