<?php

namespace App\Support;

/**
 * Cómo se llama cada rol en la interfaz (RF-049, D-041).
 *
 * La clave interna no cambia —`revisor` sigue siéndolo en permisos, tests y
 * base— pero nadie fuera del código la ve: en pantalla el rol se llama
 * **Equipo REM**. El mapeo vive aquí y no en las vistas para que un cambio de
 * nombre se haga en un lugar.
 */
final class RolUi
{
    public const ETIQUETAS = [
        'encargado' => 'Encargado de establecimiento',
        'revisor'   => 'Equipo REM',
        'admin'     => 'Administrador',
    ];

    /**
     * Color con que se identifica cada rol en el Panel.
     *
     * Son los tonos del vocabulario cerrado de `EstadoUi`, no colores nuevos:
     * así pasan por la misma auditoría de contraste y el modo oscuro no
     * necesita valores aparte. `primary` es el teal de la marca.
     */
    public const TONOS = [
        'encargado' => 'info',
        'revisor'   => 'ok',
        'admin'     => 'primary',
    ];

    /** Relleno tenue + texto del mismo tono, para acentos y fichas. */
    public const ACENTOS = [
        'ok'      => 'bg-status-ok/10 text-status-ok-fg',
        'info'    => 'bg-status-info/10 text-status-info-fg',
        'warn'    => 'bg-status-warn/10 text-status-warn-fg',
        'danger'  => 'bg-status-danger/10 text-status-danger-fg',
        'idle'    => 'bg-status-idle/10 text-status-idle-fg',
        'primary' => 'bg-primary/10 text-primary',
    ];

    /** Barra superior de acento, sólida. */
    public const BARRAS = [
        'ok'      => 'bg-status-ok',
        'info'    => 'bg-status-info',
        'warn'    => 'bg-status-warn',
        'danger'  => 'bg-status-danger',
        'idle'    => 'bg-status-idle',
        'primary' => 'bg-primary',
    ];

    /** Descripción corta, para la ayuda de un formulario. */
    public const DESCRIPCIONES = [
        'encargado' => 'Sube y corrige la estadística de los establecimientos que tenga asignados.',
        'revisor'   => 'Revisa, observa y aprueba la estadística de los establecimientos que tenga asignados.',
        'admin'     => 'Gestiona usuarios, asignaciones, catálogos, períodos y aperturas de plazo.',
    ];

    public static function etiqueta(?string $rol): string
    {
        if ($rol === null || $rol === '') {
            return 'Sin rol';
        }

        return self::ETIQUETAS[$rol] ?? ucfirst(str_replace('_', ' ', $rol));
    }

    /**
     * Tono del rol. Un rol desconocido —o un usuario sin rol— cae en `idle`:
     * no se inventa un color para lo que el sistema no reconoce.
     */
    public static function tono(?string $rol): string
    {
        return self::TONOS[$rol ?? ''] ?? 'idle';
    }

    /** Clases de relleno tenue + texto para el rol. */
    public static function acento(?string $rol): string
    {
        return self::ACENTOS[self::tono($rol)];
    }

    /** Clase de la barra sólida del rol. */
    public static function barra(?string $rol): string
    {
        return self::BARRAS[self::tono($rol)];
    }

    public static function descripcion(?string $rol): string
    {
        return self::DESCRIPCIONES[$rol ?? ''] ?? '';
    }

    /**
     * Etiquetas listas para un `<select>`: clave interna => texto visible.
     *
     * @param  list<string>  $roles
     * @return array<string, string>
     */
    public static function opciones(array $roles): array
    {
        $opciones = [];

        foreach ($roles as $rol) {
            $opciones[$rol] = self::etiqueta($rol);
        }

        return $opciones;
    }
}
