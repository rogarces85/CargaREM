<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Plantilla;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Alta y edición de una plantilla (RF-012).
 *
 * Un solo request para los dos casos, como el `validar()` privado que
 * reemplaza: el alta y la edición comparten las reglas, y lo único que cambia
 * es a quién ignorar en la unicidad. El registro se lee de la ruta, que en
 * `update` viene con el modelo ya resuelto y en `store` no viene.
 *
 * Además de la forma, valida la unicidad que la base también declara: la
 * versión no se repite para el mismo año, mes y serie. Es la regla que daba
 * error 500 cuando llegaba un duplicado.
 *
 * `authorize()` devuelve `true`: la autorización la resuelve el permiso de la
 * ruta (`catalogos.gestionar`). Moverla aquí sería otro cambio con otro riesgo.
 */
class GuardarPlantillaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $plantilla = $this->plantillaResuelta();
        $anioMinimo = (int) config('rem.anio_minimo');

        return [
            'anio' => ['required', 'integer', 'min:'.$anioMinimo, 'max:2100'],
            'mes' => ['required', 'integer', 'min:1', 'max:12'],
            'serie_id' => ['required', 'integer', 'exists:series,id'],
            'serie_excel' => ['required', 'string', 'max:60'],
            'serie_interna' => ['required', 'string', 'max:60'],
            'version' => [
                'required', 'string', 'max:20',
                Rule::unique('plantillas', 'version')
                    ->where('anio', (int) $this->input('anio'))
                    ->where('mes', (int) $this->input('mes'))
                    ->where('serie_id', (int) $this->input('serie_id'))
                    ->ignore($plantilla?->getKey()),
            ],
            'hojas' => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'version.unique' => 'Ya existe esa versión para el mismo año, mes y serie.',
        ];
    }

    /** El registro que se edita, o `null` en el alta. */
    private function plantillaResuelta(): ?Plantilla
    {
        $plantilla = $this->route('plantilla');

        return $plantilla instanceof Plantilla ? $plantilla : null;
    }
}
