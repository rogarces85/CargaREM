<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Reparto de establecimientos a un revisor o encargado (RF-042, D-042).
 *
 * Solo valida la lista de ids. El aviso de R-ALC-01 —quedar sin reparto deja
 * al usuario sin ver nada— y la auditoría son del controlador, que es quien
 * conoce las consecuencias.
 *
 * `authorize()` devuelve `true`: la autorización la resuelven el permiso de la
 * ruta y el `abort_unless` del controlador, que comprueba además que el usuario
 * destino tenga rol de revisor o encargado. Moverla aquí sería otro cambio con
 * otro riesgo.
 */
class AsignarEstablecimientosRequest extends FormRequest
{
    public function authorize(): bool
    {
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
