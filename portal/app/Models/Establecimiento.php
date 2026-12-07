<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Establecimiento extends Model
{
    use HasFactory;

    protected $table = 'establecimientos';

    /** Un registro nuevo está activo salvo que se diga lo contrario (default de la columna). */
    protected $attributes = ['activo' => true];

    protected $fillable = ['codigo', 'nombre', 'comuna', 'dependencia', 'id_comuna', 'id_dependencia', 'tipo', 'activo', 'servicio_id'];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    /** Servicio de Salud al que pertenece (RN-ENV-1). */
    public function servicio(): BelongsTo
    {
        return $this->belongsTo(Servicio::class);
    }

    public function series(): BelongsToMany
    {
        return $this->belongsToMany(Serie::class, 'establecimiento_serie')
            ->withPivot(['obligatoria', 'vigente_desde', 'vigente_hasta'])
            ->withTimestamps();
    }

    public function usuarios(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'usuario_establecimiento', 'establecimiento_id', 'usuario_id')
            ->withTimestamps();
    }
}
