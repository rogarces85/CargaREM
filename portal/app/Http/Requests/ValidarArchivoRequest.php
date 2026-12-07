<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Rules\ZipSeguro;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Subida de un archivo al Validador (RF-040).
 *
 * Solo comprueba la forma del archivo: tipo, tamaño y que no sea una bomba de
 * descompresión. Lo que el archivo *contiene* lo decide el motor del Validador,
 * que necesita abrirlo y no debe vivir en la capa HTTP.
 *
 * `authorize()` devuelve `true`: la autorización sigue en el controlador
 * (`abort_unless($request->user()->can('validador.usar'), 403)`), y el permiso
 * de la ruta ya la garantiza antes. Moverla aquí sería otro cambio con otro
 * riesgo.
 */
class ValidarArchivoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // ZipSeguro: el Validador también abre el Excel con PhpSpreadsheet,
            // así que una bomba de descompresión lo tumba igual que a la subida.
            // El .xls (OLE2) queda exento dentro de la propia regla.
            'archivo' => [
                'required',
                'file',
                'max:'.config('rem.archivos.max_kb'),
                'mimes:xls,xlsx,xlsm',
                new ZipSeguro,
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'archivo.required' => 'Elija el archivo Excel que quiere revisar.',
            'archivo.max' => 'El archivo supera el máximo permitido ('.config('rem.archivos.max_kb').' KB).',
            'archivo.mimes' => 'Solo se aceptan archivos .xls, .xlsx o .xlsm.',
        ];
    }
}
