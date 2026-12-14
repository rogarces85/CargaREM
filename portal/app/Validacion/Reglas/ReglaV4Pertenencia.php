<?php

declare(strict_types=1);

namespace App\Validacion\Reglas;

use App\Validacion\ContextoValidacion;
use App\Validacion\Hallazgo;
use App\Validacion\ReglaValidacion;
use App\Validacion\Severidad;

/**
 * V4 — pertenencia del establecimiento al usuario (ENV-015).
 *
 * Se revalida quién subió el archivo: la autorización se comprobó al subir,
 * pero un cambio de asignación posterior dejaría en el sistema un archivo
 * fuera de alcance. Es defensa en profundidad, no desconfianza del controlador.
 */
final class ReglaV4Pertenencia implements ReglaValidacion
{
    public function etapa(): string
    {
        return 'V4';
    }

    public function evaluar(ContextoValidacion $contexto): array
    {
        $usuario = $contexto->archivo->subidoPor;

        if ($usuario === null) {
            return [new Hallazgo(
                'V4', 'ENV-015', Severidad::BLOQUEANTE,
                'No se puede determinar quién subió el archivo.',
                null, null, null, 'R-V4-01'
            )];
        }

        $establecimiento = $contexto->envio->establecimiento;

        if ($usuario->hasRole('admin')) {
            return [];
        }

        // Vale por pertenencia al Servicio de Salud o por asignación explícita.
        // `$establecimiento->servicio_id` no se comprueba contra null porque la
        // columna es NOT NULL: el cast a int ya no puede convertir un null en 0.
        $porServicio = $usuario->servicio_id !== null
            && (int) $usuario->servicio_id === (int) $establecimiento->servicio_id;

        $porAsignacion = $usuario->establecimientos()
            ->whereKey($establecimiento->getKey())
            ->exists();

        if ($porServicio || $porAsignacion) {
            return [];
        }

        return [new Hallazgo(
            'V4', 'ENV-015', Severidad::BLOQUEANTE,
            'El establecimiento no pertenece al Servicio de Salud del usuario que subió el archivo ni está asignado a él.',
            null, null, (string) $establecimiento->codigo, 'R-V4-02'
        )];
    }
}
