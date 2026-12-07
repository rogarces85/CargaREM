<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

/**
 * Edición de un usuario (RF-013 a RF-016).
 *
 * La única diferencia con el alta es la contraseña —aquí es opcional, porque
 * editar el perfil no obliga a cambiarla— y el correo, que se comprueba
 * único ignorando al propio usuario. El usuario sale de la ruta
 * (`{usuario}`), que llega ya resuelta por el binding del modelo.
 *
 * `authorize()` devuelve `true`: la autorización sigue en el controlador.
 */
class ActualizarUsuarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $usuario = $this->route('usuario');
        $ignorar = $usuario instanceof User ? $usuario->getKey() : null;

        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($ignorar)],
            'password' => ['nullable', 'string', 'min:12'],
            'rol' => ['required', Rule::in(Role::pluck('name')->all())],
            'activo' => ['boolean'],
            'establecimientos' => ['array'],
            'establecimientos.*' => ['integer', 'exists:establecimientos,id'],
        ];
    }
}
