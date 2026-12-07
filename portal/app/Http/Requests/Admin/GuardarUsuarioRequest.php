<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

/**
 * Alta de un usuario (RF-013).
 *
 * Valida la forma del formulario: quién es, con qué rol entra y a qué
 * establecimientos alcanza. Las reglas de convivencia —no quedar sin
 * administradores activos, no desactivarse a sí mismo— no viven aquí: son
 * R-ID-05 y las aplica el controlador, que es quien conoce al usuario en
 * sesión.
 *
 * `authorize()` devuelve `true` a propósito: la autorización de esta pantalla
 * la resuelve el permiso de la ruta y el controlador. Moverla aquí sería otro
 * cambio con otro riesgo.
 */
class GuardarUsuarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:12'],
            'rol' => ['required', Rule::in(Role::pluck('name')->all())],
            'activo' => ['boolean'],
            'establecimientos' => ['array'],
            'establecimientos.*' => ['integer', 'exists:establecimientos,id'],
        ];
    }
}
