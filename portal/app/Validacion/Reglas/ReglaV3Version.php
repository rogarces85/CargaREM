<?php

declare(strict_types=1);

namespace App\Validacion\Reglas;

use App\Excel\LectorCabecera;
use App\Support\VersionPlantilla;
use App\Validacion\ContextoValidacion;
use App\Validacion\Hallazgo;
use App\Validacion\ReglaValidacion;
use App\Validacion\Severidad;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * V3 — versión de la plantilla (ENV-014).
 *
 * El catálogo dice qué versión de formato corresponde a cada período y serie.
 * Si el archivo declara otra, se valida con reglas que no son las suyas.
 *
 * Si el catálogo no tiene plantilla para ese período y serie dentro del
 * alcance gestionado (desde `rem.anio_minimo`), se bloquea: ningún mes debe
 * quedar sin versión declarada, y la pantalla de plantillas permite cubrirlos
 * todos. Fuera de ese rango se advierte: el Servicio no se hace cargo de los
 * períodos anteriores, y bloquear por una carencia ajena dejaría el portal
 * inservible.
 */
final class ReglaV3Version implements ReglaValidacion
{
    public function __construct(private readonly LectorCabecera $lector = new LectorCabecera) {}

    public function etapa(): string
    {
        return 'V3';
    }

    public function evaluar(ContextoValidacion $contexto): array
    {
        try {
            $cabecera = $this->lector->leer($contexto->rutaAbsoluta, $contexto->plantilla);
        } catch (Throwable $e) {
            // V2 ya reportó el libro ilegible: aquí solo queda el rastro.
            Log::warning('No se pudo leer la cabecera para verificar la versión: '.$e->getMessage(), [
                'archivo' => $contexto->rutaAbsoluta,
            ]);

            return [];
        }

        $declarada = VersionPlantilla::normalizar($cabecera->version);

        if ($contexto->plantilla === null) {
            /*
             * Dentro del alcance gestionado, un período sin plantilla es un
             * fallo de configuración, no una carencia del Minsal: la pantalla de
             * plantillas permite declarar todos los meses, y ningún mes debe
             * quedar sin versión. Fuera del alcance (años anteriores a
             * `rem.anio_minimo`) se mantiene la advertencia: el Servicio no se
             * hace cargo de esos períodos.
             */
            $gestionado = (int) $contexto->envio->anio >= (int) config('rem.anio_minimo');

            return [new Hallazgo(
                'V3', 'ENV-014',
                $gestionado ? Severidad::BLOQUEANTE : Severidad::ADVERTENCIA,
                $gestionado
                    ? 'El período no tiene plantilla declarada en el catálogo: avise al administrador para que la configure en Plantillas antes de subir el archivo.'
                    : 'El catálogo no tiene plantilla para este período y serie: no se pudo verificar la versión.',
                $cabecera->hoja, null, $declarada, 'R-V3-01'
            )];
        }

        $esperada = VersionPlantilla::normalizar($contexto->plantilla->version);

        if ($declarada === null || $declarada !== $esperada) {
            return [new Hallazgo(
                'V3', 'ENV-014', Severidad::BLOQUEANTE,
                "La versión de plantilla del archivo ({$declarada}) no corresponde al período (esperada: {$esperada}).",
                $cabecera->hoja, null, $declarada, 'R-V3-02'
            )];
        }

        return [];
    }
}
