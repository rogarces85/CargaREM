<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Reparto de establecimientos a un revisor o encargado (RF-042, D-042).
 *
 * Solo valida la lista de ids. El aviso de R-ALC-01 —quedar sin reparto deja
 * al usuario sin ver nada— y la auditoría son del controlador, que es quien
 * conoce las consecuencias.
 *
 * `authorize()` comprueba que el destino tenga rol asignable y lanza 404, no
 * 403: el recurso «usuario que no es revisor ni encargado» se trata como
 * inexistente para esta ruta, igual que hace `edit()`. Va aquí y no en el
 * controlador porque el Form Request se resuelve antes: dejar el abort en el
 * método haría que la validación corriera primero y devolviera 422 (o un 302
 * con errores) donde antes había un 404.
 */
class AsignarEstablecimientosRequest extends FormRequest
{
    public function authorize(): bool
    {
        $usuario = $this->route('usuario');

        abort_unless(
            $usuario instanceof User && $usuario->hasAnyRole(['revisor', 'encargado']),
            404
        );

        return true;
    }

    public function rules(): array
    {
        return [
            'establecimientos' => ['array'],
            'establecimientos.*' => ['integer', 'exists:establecimientos,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'establecimientos.*.exists' => 'Uno de los establecimientos ya no existe en el catálogo.',
        ];
    }
}
