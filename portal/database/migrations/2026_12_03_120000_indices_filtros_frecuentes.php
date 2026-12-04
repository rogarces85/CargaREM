<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Índices de los filtros frecuentes de `envios` (hito R2 del plan de mejora).
 *
 * Se midió con EXPLAIN sobre 200.000 envíos antes de crear nada, y solo se
 * conservan los dos que el optimizador usa de verdad:
 *
 * - `fuera_de_plazo` es booleano, pero muy desbalanceado (3 % a 1): el índice
 *   lleva la bandeja de 199.088 filas examinadas a 6.000, y también sirve al
 *   contador del panel cuando el alcance es amplio.
 * - `fecha_envio` ordena la bandeja de revisión (`orderBy('fecha_envio')`) y su
 *   filtro de antigüedad. Además de acotar el rango, evita el `filesort`: la
 *   consulta pasa a recorrer el índice en su orden.
 *
 * Descartados, con la medición en la mano:
 *
 * - `establecimientos.activo` y `users.activo` (90 % y 88 % en `1`): el
 *   optimizador los ofrecía como `possible_keys` pero seguía eligiendo `ALL`
 *   sobre esas tablas, que son pequeñas (2.000 filas); el índice solo añadiría
 *   escrituras. Con `activo = 1` —el caso de casi todas las consultas— no hay
 *   nada que descartar.
 * - `aperturas.vigente_hasta`: el `scopeVigentes` mezcla `IS NULL` con `>=`, y
 *   al ser un `OR` sobre otra columna el rango no se puede aprovechar; EXPLAIN
 *   deja `key = NULL` aun con el índice creado. Los índices compuestos que ya
 *   existen (`ix_aperturas_alcance`, `ix_aperturas_periodo`) cubren mejor la
 *   tabla, que ronda las centenas de filas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('envios', function (Blueprint $table) {
            $table->index('fuera_de_plazo', 'ix_envios_fuera_plazo');
            $table->index('fecha_envio', 'ix_envios_fecha_envio');
        });
    }

    public function down(): void
    {
        Schema::table('envios', function (Blueprint $table) {
            $table->dropIndex('ix_envios_fuera_plazo');
            $table->dropIndex('ix_envios_fecha_envio');
        });
    }
};
