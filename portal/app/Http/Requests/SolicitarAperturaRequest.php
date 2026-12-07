<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Solicitud de apertura de fuera de plazo (RF-043).
 *
 * El encargado pide un período concreto y explica por qué lo necesita. El
 * motivo tiene un mínimo de quince caracteres porque el administrador decide
 * con esa información: «tarde» no permite decidir nada.
 *
 * `authorize()` devuelve `true`: esta ruta ya exige el permiso
 * `aperturas.solicitar`, y el alcance sobre el establecimiento se comprueba en
 * el controlador, que es quien conoce el contexto. Moverlo aquí sería otro
 * hito con otro riesgo.
 */
class SolicitarAperturaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'establecimiento_id' => ['nullable', 'integer', 'exists:establecimientos,id'],
            'anio' => ['required', 'integer', 'min:2000', 'max:2100'],
            'mes' => ['required', 'integer', 'min:1', 'max:12'],
            'motivo' => ['required', 'string', 'min:15', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'motivo.required' => 'Escriba por qué necesita cargar fuera de plazo.',
            'motivo.min' => 'El motivo necesita al menos 15 caracteres: el administrador decide con esa información.',
        ];
    }
}
