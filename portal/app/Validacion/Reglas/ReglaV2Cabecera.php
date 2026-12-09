<?php

declare(strict_types=1);

namespace App\Validacion\Reglas;

use App\Excel\LectorCabecera;
use App\Models\Establecimiento;
use App\Support\Texto;
use App\Validacion\ContextoValidacion;
use App\Validacion\Hallazgo;
use App\Validacion\ReglaValidacion;
use App\Validacion\Severidad;
use Throwable;

/**
 * V2 — la cabecera interna del archivo (ENV-009 a ENV-013, ENV-033 a ENV-037).
 *
 * Detecta qué declara el Excel sobre sí mismo y lo compara con el envío. Un
 * archivo puede llamarse «123100A09.xlsx» y decir por dentro que es de otro
 * establecimiento: el nombre es una promesa, la cabecera es el dato.
 *
 * Desde la revisión de la hoja NOMBRE se exigen además tres datos que la
 * plantilla trae escritos a mano y que nadie completaba antes: el código de
 * comuna (C2:G2), el director o directora (B11) y el jefe o jefa de
 * estadísticas (B12). Sin ellos el archivo no identifica a quién responde por
 * la información, así que bloquean la carga.
 *
 * La comuna, además, se compara contra `id_comuna` del catálogo: un archivo
 * del establecimiento correcto puede declarar la comuna de otro.
 */
final class ReglaV2Cabecera implements ReglaValidacion
{
    public function __construct(private readonly LectorCabecera $lector = new LectorCabecera) {}

    public function etapa(): string
    {
        return 'V2';
    }

    public function evaluar(ContextoValidacion $contexto): array
    {
        try {
            $cabecera = $this->lector->leer($contexto->rutaAbsoluta, $contexto->plantilla);
        } catch (Throwable $e) {
            report($e);

            return [new Hallazgo(
                'V2', 'ENV-009', Severidad::BLOQUEANTE,
                'No se pudo leer la cabecera del archivo: no se reconoce la plantilla.',
                null, null, null, 'R-V2-00'
            )];
        }

        if (! $cabecera->identificable()) {
            return [new Hallazgo(
                'V2', 'ENV-009', Severidad::BLOQUEANTE,
                'No se pudo identificar la cabecera. Debe traer establecimiento, serie, año y mes en las primeras filas.',
                $cabecera->hoja, null, null, 'R-V2-01'
            )];
        }

        $hallazgos = [];

        if (strtoupper((string) $cabecera->serie) !== strtoupper($contexto->serie->codigo)) {
            $hallazgos[] = new Hallazgo(
                'V2', 'ENV-010', Severidad::BLOQUEANTE,
                "La serie declarada en el archivo ({$cabecera->serie}) no coincide con la serie subida ({$contexto->serie->codigo}).",
                $cabecera->hoja, null, (string) $cabecera->serie, 'R-V2-02'
            );
        }

        if ($cabecera->anio !== $contexto->anio()) {
            $hallazgos[] = new Hallazgo(
                'V2', 'ENV-011', Severidad::BLOQUEANTE,
                "El año del archivo ({$cabecera->anio}) no coincide con el período ({$contexto->anio()}).",
                $cabecera->hoja, null, (string) $cabecera->anio, 'R-V2-03'
            );
        }

        if ($cabecera->mes !== $contexto->mes()) {
            $hallazgos[] = new Hallazgo(
                'V2', 'ENV-012', Severidad::BLOQUEANTE,
                "El mes del archivo ({$cabecera->mes}) no coincide con el período ({$contexto->mes()}).",
                $cabecera->hoja, null, (string) $cabecera->mes, 'R-V2-04'
            );
        }

        if ($cabecera->establecimiento !== $contexto->codigoEstablecimiento()) {
            $hallazgos[] = new Hallazgo(
                'V2', 'ENV-013', Severidad::BLOQUEANTE,
                "El establecimiento del archivo ({$cabecera->establecimiento}) no corresponde al del envío ({$contexto->codigoEstablecimiento()}).",
                $cabecera->hoja, null, (string) $cabecera->establecimiento, 'R-V2-05'
            );
        }

        // --- Campos obligatorios de la hoja NOMBRE -------------------------------

        $faltantes = [];

        if (Texto::sinContenido($cabecera->comuna)) {
            $faltantes[] = ['ENV-033', 'R-V2-06', 'la comuna del establecimiento, en las celdas C2:G2'];
        }

        if (Texto::sinContenido($cabecera->director)) {
            $faltantes[] = ['ENV-034', 'R-V2-07', 'el nombre del director o directora, en la celda B11'];
        }

        if (Texto::sinContenido($cabecera->jefe)) {
            $faltantes[] = ['ENV-035', 'R-V2-08', 'el nombre del jefe o jefa de estadísticas, en la celda B12'];
        }

        foreach ($faltantes as [$codigo, $regla, $faltante]) {
            $hallazgos[] = new Hallazgo(
                'V2', $codigo, Severidad::BLOQUEANTE,
                "Falta {$faltante} de la hoja NOMBRE. Es un dato obligatorio: identifica al establecimiento y a quien responde por la información estadística. Complete la celda y vuelva a subir el archivo.",
                $cabecera->hoja, null, null, $regla
            );
        }

        // --- La comuna declarada contra la del catálogo --------------------------

        if (! Texto::sinContenido($cabecera->comuna)) {
            $esperada = $this->comunaDelCatalogo($contexto);

            if ($esperada === null) {
                // Sin comuna en el catálogo no hay contra qué comparar: se
                // avisa, pero no se bloquea un archivo por un hueco del
                // catálogo y no del archivo.
                $hallazgos[] = new Hallazgo(
                    'V2', 'ENV-037', Severidad::ADVERTENCIA,
                    "El catálogo no tiene comuna declarada para este establecimiento: no se pudo verificar la del archivo ({$cabecera->comuna}). Avise al administrador para que complete el establecimiento en el catálogo.",
                    $cabecera->hoja, null, (string) $cabecera->comuna, 'R-V2-10'
                );
            } elseif ((int) $cabecera->comuna !== $esperada) {
                $hallazgos[] = new Hallazgo(
                    'V2', 'ENV-036', Severidad::BLOQUEANTE,
                    "La comuna del archivo ({$cabecera->comuna}) no corresponde a la del establecimiento en el catálogo ({$esperada}). Revise las celdas C2:G2 de la hoja NOMBRE y corrija el código de comuna.",
                    $cabecera->hoja, null, (string) $cabecera->comuna, 'R-V2-09'
                );
            }
        }

        return $hallazgos;
    }

    /**
     * El código de comuna que el catálogo declara para el establecimiento.
     *
     * `id_comuna` es la columna fiable: la migración de comunas la pobló desde
     * el catálogo del Minsal, mientras que el texto `comuna` todavía tiene
     * filas desalineadas. Devuelve `null` cuando el establecimiento no la
     * declara, que es el caso de una fila del catálogo sin ese dato.
     */
    private function comunaDelCatalogo(ContextoValidacion $contexto): ?int
    {
        $establecimiento = $contexto->envio->establecimiento;

        if (! $establecimiento instanceof Establecimiento) {
            return null;
        }

        $id = $establecimiento->getAttribute('id_comuna');

        return $id === null || $id === '' ? null : (int) $id;
    }
}
