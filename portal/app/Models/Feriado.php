<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Día no hábil (feriado) del calendario.
 *
 * Además se consideran no hábiles los sábados y domingos. El ámbito queda
 * registrado para futuras expansiones; como el portal sirve a un solo
 * Servicio, todo feriado cargado entra en el cómputo.
 */
class Feriado extends Model
{
    use HasFactory;

    protected $table = 'feriados';

    protected $fillable = ['fecha', 'nombre', 'ambito', 'region'];

    protected function casts(): array
    {
        return ['fecha' => 'date'];
    }

    public const NACIONAL = 'nacional';

    public const REGIONAL = 'regional';

    /**
     * Columnas con que se lista un feriado.
     *
     * Vive en el modelo y no en el controlador porque la lista se muestra en
     * dos pantallas del mismo módulo —el CRUD y la pestaña del calendario— y
     * tenerla escrita dos veces las desincroniza.
     *
     * @var array<string, string>
     */
    public const COLUMNAS = [
        'Fecha' => 'fecha',
        'Nombre' => 'nombre',
        'Ámbito' => 'ambito',
        'Región' => 'region',
    ];
}
