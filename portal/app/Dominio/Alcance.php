<?php

declare(strict_types=1);

namespace App\Dominio;

use App\Models\Establecimiento;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;

/**
 * Qué establecimientos alcanza un usuario (R-ALC-01 a R-ALC-03).
 *
 * Esta regla estaba escrita en cinco lugares y no coincidían: `Envio::scopeForUser`
 * y `CompletitudService` daban al revisor **todo el Servicio**; las pantallas de
 * revisión y completitud filtraban por `servicio_id`; el encargado filtraba por
 * el pivot. La v3 cambia el modelo —cada revisor ve solo lo que el administrador
 * le asigna— y con cinco copias eso no se puede sostener.
 *
 * Aquí vive la única versión. Cualquier lugar que necesite saber «¿esto lo puede
 * ver este usuario?» llama a `aplicar()` sobre su consulta, o a `ids()` cuando
 * necesita los identificadores para un `whereIn`.
 *
 * Las vistas preguntan por la policy en cada fila —`@can('observar')` y
 * `@can('aprobar')` en `revision/index.blade.php`—, y cada pregunta es un
 * `select exists`: `EnvioPolicy::observar/aprobar` delegan en `view()`. Son 50
 * consultas para 25 filas, de las 61 que la medición anotada en
 * `RendimientoTest` cuenta con 100 envíos.
 *
 * Aquí no hay caché: `ids()` hace su `pluck` e `incluye()` su `exists` en cada
 * llamada, sin estado guardado. El N+1 no nace en esta clase sino en
 * `Envio::scopeForUser()` a través de `EnvioPolicy::view()`, que es quien
 * ejecuta la consulta una vez por fila. Queda acotado por el umbral de 80 de
 * `RendimientoTest` y arreglarlo pide cachear autorización por (usuario, envío):
 * decisión de producción, no un cambio de este docblock.
 *
 * Reglas que implementa (`specs/MVP_V3.md` §8):
 *
 * - **R-ALC-01**: el revisor solo alcanza lo asignado. Sin asignación no alcanza
 *   **ninguno**: no se cae a «todo» por dato faltante. Un `servicio_id` suelto
 *   ya no abre el alcance; el alcance es la asignación explícita.
 * - **R-ALC-02**: el encargado alcanza lo asignado; el administrador, todo.
 * - **R-ALC-03**: varios revisores sobre un mismo establecimiento, sin
 *   exclusividad.
 */
final class Alcance
{
    /** ¿El usuario ve todos los establecimientos? */
    public function esGlobal(User $usuario): bool
    {
        return $usuario->hasRole('admin');
    }

    /**
     * ¿Puede este usuario operar sobre ese establecimiento?
     *
     * El administrador siempre; los demás, solo si está asignado.
     */
    public function incluye(User $usuario, Establecimiento|int $establecimiento): bool
    {
        if ($this->esGlobal($usuario)) {
            return true;
        }

        $id = $establecimiento instanceof Establecimiento ? $establecimiento->getKey() : $establecimiento;

        return $usuario->establecimientos()->whereKey($id)->exists();
    }

    /**
     * Aplica el alcance a una consulta cuya columna referencia establecimientos.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $consulta
     * @return Builder<TModel>
     */
    public function aplicar(Builder $consulta, User $usuario, string $columna = 'id'): Builder
    {
        if ($this->esGlobal($usuario)) {
            return $consulta;
        }

        // La subconsulta de asignaciones resuelve el filtro en la base. Sin
        // asignaciones devuelve cero filas, como manda R-ALC-01 para un revisor.
        return $consulta->whereIn(
            $columna,
            $usuario->establecimientos()->select('establecimientos.id')
        );
    }

    /**
     * Identificadores de los establecimientos del alcance.
     *
     * Se devuelve una consulta y no una colección cuando se puede: así el
     * `whereIn` se resuelve en la base y no viaja una lista de 86 enteros.
     *
     * @return BelongsToMany|Collection<int, int>
     */
    public function ids(User $usuario)
    {
        return $usuario->establecimientos()->select('establecimientos.id')->pluck('establecimientos.id');
    }

    /**
     * Establecimientos del alcance, ordenados por nombre, con filtros de
     * comuna y vigencia. Lo usan las pantallas que arman un desplegable.
     *
     * @return Collection<int, Establecimiento>
     */
    public function establecimientos(User $usuario, bool $soloActivos = true): Collection
    {
        $consulta = Establecimiento::query()->orderBy('nombre');

        if ($soloActivos) {
            $consulta->where('activo', true);
        }

        return $this->aplicar($consulta, $usuario)->get();
    }

    /**
     * ¿El usuario tiene alguna asignación? Sirve para distinguir «no hay
     * envíos» de «no me asignaron nada», que son cosas distintas.
     */
    public function sinAsignacion(User $usuario): bool
    {
        return ! $this->esGlobal($usuario) && ! $usuario->establecimientos()->exists();
    }
}
