<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Transición de un envío: enviar, observar o aprobar (RF-030).
 *
 * Solo valida la forma. Qué destino y qué habilidad corresponden a cada acción
 * lo decide el `match` del controlador, y la autorización —que depende del
 * envío concreto y de su estado— sigue allí con `$this->authorize()`. Aprobar
 * además tiene guardas propias en `EstadoEnvioService::aprobar()`, que este
 * request no conoce ni debe conocer.
 *
 * `authorize()` devuelve `true` por eso mismo: la autorización no se puede
 * resolver aquí sin duplicar el `match` que vive en el controlador.
 */
class TransicionarEnvioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'accion' => ['required', 'string', 'in:enviar,observar,aprobar'],
            'motivo' => ['nullable', 'string', 'max:500'],
        ];
    }
}
