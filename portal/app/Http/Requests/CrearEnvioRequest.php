<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Envio;
use App\Models\Establecimiento;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Alta de un envío (T-F2-04).
 *
 * La autorización pregunta por el establecimiento concreto: el permiso dice
 * que puede crear envíos, la policy dice en cuáles.
 *
 * El período se elige como **año y mes**, no de una lista de períodos
 * existentes: el período se crea solo con su fecha calculada cuando alguien lo
 * necesita (RF-046.1). Depender de que el administrador los cree antes dejaba
 * el botón deshabilitado sin que nadie entendiera por qué.
 *
 * El formato viejo `periodo=YYYY-M` se sigue aceptando para no romper enlaces
 * guardados ni formularios en caché.
 */
class CrearEnvioRequest extends FormRequest
{
    public function authorize(): bool
    {
        $establecimiento = Establecimiento::find($this->input('establecimiento_id'));

        if ($establecimiento === null) {
            return false;
        }

        return $this->user()->can('create', [Envio::class, $establecimiento]);
    }

    protected function prepareForValidation(): void
    {
        // Compatibilidad: un `periodo` explícito se traduce a año + mes.
        if ($this->filled('periodo') && (! $this->filled('anio') || ! $this->filled('mes'))) {
            $partes = explode('-', (string) $this->input('periodo'));

            if (count($partes) === 2) {
                $this->merge([
                    'anio' => (int) $partes[0],
                    'mes' => (int) $partes[1],
                ]);
            }
        }
    }

    public function rules(): array
    {
        $anioMinimo = (int) config('rem.anio_minimo');

        return [
            'establecimiento_id' => ['required', 'integer', 'exists:establecimientos,id'],
            'anio' => ['required', 'integer', 'min:'.$anioMinimo, 'max:2100'],
            'mes' => ['required', 'integer', 'min:1', 'max:12'],
        ];
    }

    public function messages(): array
    {
        return [
            'anio.required' => 'Elija el año del período.',
            'anio.min' => 'Solo se aceptan envíos desde el año '.(int) config('rem.anio_minimo').'. Los períodos anteriores no se gestionan en este portal.',
            'mes.required' => 'Elija el mes del período.',
            'mes.min' => 'Elija un mes entre 1 y 12.',
            'mes.max' => 'Elija un mes entre 1 y 12.',
        ];
    }

    /** @return array{0: int, 1: int} año y mes */
    public function periodo(): array
    {
        return [(int) $this->input('anio'), (int) $this->input('mes')];
    }
}
