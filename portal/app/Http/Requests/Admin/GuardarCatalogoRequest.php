<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Http\Controllers\Admin\CatalogoController;
use Illuminate\Foundation\Http\FormRequest;
use LogicException;

/**
 * Alta y edición de cualquier catálogo (T-F1-22).
 *
 * Los cinco catálogos —servicios, establecimientos, series, periodos y
 * feriados— comparten esta validación, pero sus reglas no: cada controlador
 * declara las suyas en `reglas()`, que es lo único que cambia entre ellos. Por
 * eso este request no las escribe, sino que se las pide al controlador que
 * atiende la ruta. Así sigue habiendo una sola fuente de reglas por catálogo,
 * que es lo que había antes de extraerlas.
 *
 * `authorize()` devuelve `true`: la autorización la resuelve el permiso de la
 * ruta (`catalogos.gestionar`). Moverla aquí sería otro cambio con otro riesgo.
 */
class GuardarCatalogoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return $this->controlador()->reglasDeLaPeticion($this);
    }

    /**
     * El controlador de la ruta en curso.
     *
     * Es el mismo que ya resolvió el router para despachar la acción, no una
     * instancia nueva: `Route::getController()` lo cachea.
     */
    private function controlador(): CatalogoController
    {
        $controlador = $this->route()?->getController();

        if (! $controlador instanceof CatalogoController) {
            throw new LogicException(
                'GuardarCatalogoRequest solo valida acciones de un CatalogoController.'
            );
        }

        return $controlador;
    }
}
