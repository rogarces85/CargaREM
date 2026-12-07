<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plantilla extends Model
{
    use HasFactory;

    protected $table = 'plantillas';

    protected $fillable = ['anio', 'mes', 'serie_id', 'serie_excel', 'serie_interna', 'version'];

    protected function casts(): array
    {
        return ['anio' => 'integer', 'mes' => 'integer'];
    }

    public function serie(): BelongsTo
    {
        return $this->belongsTo(Serie::class);
    }

    public function cabecera(): HasMany
    {
        return $this->hasMany(PlantillaCabecera::class);
    }
}
