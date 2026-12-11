<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Servicio;

/**
 * Alta y edición de un establecimiento dentro de su servicio.
 *
 * La diferencia con cualquier otro catálogo es una sola: el servicio no viene
 * del formulario, viene de la URL. Se copia a la petición antes de validar
 * porque la validación corre antes que la acción del controlador, y así
 * `servicio_id` puede ser obligatorio y comprobarse contra el servicio de la
 * ruta. Lo que envíe el cliente se sobrescribe: manda la URL.
 *
 * El resto —autorización por el middleware de la ruta y reglas declaradas en el
 * controlador— es lo mismo que `GuardarCatalogoRequest`.
 */
class GuardarEstablecimientoRequest extends GuardarCatalogoRequest
{
    protected function prepareForValidation(): void
    {
        $servicio = $this->route('servicio');

        if ($servicio instanceof Servicio) {
            $this->merge(['servicio_id' => $servicio->getKey()]);
        }
    }
}
