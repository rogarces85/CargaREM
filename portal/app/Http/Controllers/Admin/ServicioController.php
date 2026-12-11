<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Models\Servicio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ServicioController extends CatalogoController
{
    protected string $modelo = Servicio::class;

    protected string $ruta = 'admin.servicios';

    protected string $titulo = 'Servicios de Salud';

    protected array $columnas = ['Código' => 'codigo', 'Nombre' => 'nombre', 'Región' => 'region', 'Activo' => 'activo'];

    protected array $campos = [
        ['name' => 'codigo', 'label' => 'Código', 'required' => true],
        ['name' => 'nombre', 'label' => 'Nombre', 'required' => true],
        ['name' => 'region', 'label' => 'Región'],
        ['name' => 'activo', 'label' => 'Activo', 'type' => 'checkbox'],
    ];

    /**
     * Listado de servicios con la cantidad de establecimientos de cada uno.
     *
     * El contador sale de `withCount`, no de una consulta por fila, y cada
     * número es el enlace al listado de ese servicio. Es la puerta del módulo:
     * se entra por el servicio y se trabaja dentro de él.
     */
    public function index(Request $request): View
    {
        $filas = Servicio::query()->withCount('establecimientos')->orderBy('id')->paginate(25);

        return view('admin.servicios.index', [
            'titulo' => $this->titulo,
            'ruta' => $this->ruta,
            'columnas' => $this->columnas,
            'filas' => $filas,
        ]);
    }

    protected function reglas(?Model $registro): array
    {
        return [
            'codigo' => ['required', 'string', 'max:10', Rule::unique('servicios', 'codigo')->ignore($registro?->getKey())],
            'nombre' => ['required', 'string', 'max:150'],
            'region' => ['nullable', 'string', 'max:80'],
            'activo' => ['boolean'],
        ];
    }
}
