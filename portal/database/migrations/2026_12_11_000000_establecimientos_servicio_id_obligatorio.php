<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * `establecimientos.servicio_id` pasa a obligatorio (RN-ENV-1, D-022).
 *
 * El MVP sirve a un solo Servicio de Salud, pero un establecimiento sin
 * servicio es una fila que no se puede listar bajo ninguna URL, no se le
 * puede asignar a nadie y ninguna regla de alcance la alcanza. La aplicación
 * ya lo exige al dar de alta (`EstablecimientoController`), así que la
 * columna nullable era la única parte que seguía mintiendo: el esquema
 * permitía por SQL lo que el formulario prohibía.
 *
 * Historia del DDL: nació NOT NULL con `restrictOnDelete` en
 * `2026_11_11_160001`, y `2026_11_14_000000_alinear_mvp_v2` la volvió
 * nullable con `nullOnDelete` para no romper una base a medio cargar. Este
 * cambio cierra ese paréntesis: `restrictOnDelete` porque borrar un servicio
 * con establecimientos dejaría huérfanas las filas que ahora son
 * obligatorias (mejor que el DELETE falle a que vacíe el vínculo).
 *
 * El caso de hoy son **0 pendientes**: las 87 filas de `cargas_rem` ya
 * apuntan al servicio `id=1`, así que el relleno de abajo no toca ninguna y
 * la migración es solo DDL. El relleno existe para una base vieja o una copia
 * restaurada, no para el camino normal.
 *
 * El relleno busca el servicio **por código MINSAL**, nunca por id: `23` es
 * el código del Servicio de Salud Osorno, no su clave primaria (`servicios`
 * tiene una fila con `id=1, codigo='23'`). Un `servicio_id = 23` fallaría por
 * clave ajena, y adivinarlo ataría filas al servicio equivocado en cuanto
 * hubiera más de uno. Si no hay exactamente un servicio, la migración se
 * detiene: asignar a ciegas no es una decisión que pueda tomar una migración.
 */
return new class extends Migration
{
    /** Código MINSAL del Servicio, el mismo que usa la importación de catálogos. */
    private function codigoServicio(): string
    {
        return (string) config('rem.servicio.codigo');
    }

    /** @return list<int> */
    private function pendientes(): array
    {
        return DB::table('establecimientos')
            ->whereNull('servicio_id')
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    public function up(): void
    {
        $pendientes = $this->pendientes();

        // Trazabilidad: queda en el log cuántas filas se rellenaron y cuáles.
        Log::info('establecimientos.servicio_id: revisión previa al NOT NULL', [
            'migracion' => '2026_12_11_000000_establecimientos_servicio_id_obligatorio',
            'pendientes' => count($pendientes),
            'ids' => $pendientes,
        ]);

        if ($pendientes !== []) {
            $codigo = $this->codigoServicio();
            $destino = DB::table('servicios')->where('codigo', $codigo)->value('id');

            if ($destino === null) {
                throw new RuntimeException(
                    "No existe el servicio con código MINSAL «{$codigo}» y hay "
                    .count($pendientes).' establecimientos sin servicio (ids: '
                    .implode(', ', $pendientes).'). Siémbrelo antes de migrar '
                    .'(php artisan db:seed --class=CatalogoSeeder) o corrija '
                    .'REM_SERVICIO_CODIGO: la migración no inventa un servicio.'
                );
            }

            $servicios = DB::table('servicios')->count();

            if ($servicios > 1) {
                throw new RuntimeException(
                    "No se puede rellenar a ciegas: hay {$servicios} servicios en la tabla y "
                    .count($pendientes).' establecimientos sin servicio (ids: '
                    .implode(', ', $pendientes).'). Asígneles su servicio explícitamente '
                    .'antes de migrar; rellenarlos todos con el código «'.$codigo.'» '
                    .'podría dejarlos en el servicio equivocado.'
                );
            }

            $afectadas = DB::transaction(static fn (): int => DB::table('establecimientos')
                ->whereNull('servicio_id')
                ->update(['servicio_id' => (int) $destino]));

            if ($afectadas !== count($pendientes)) {
                throw new RuntimeException(
                    'Se esperaba rellenar '.count($pendientes).' establecimientos sin servicio (ids: '
                    .implode(', ', $pendientes).") y se rellenaron {$afectadas}."
                );
            }

            Log::info('establecimientos.servicio_id: pendientes rellenados', [
                'servicio_id' => (int) $destino,
                'codigo' => $codigo,
                'ids' => $pendientes,
            ]);
        }

        // Sin esta comprobación, un NULL que se cuele hace fallar el ALTER con
        // un error de MySQL que no dice qué fila lo causa.
        $restantes = $this->pendientes();

        if ($restantes !== []) {
            throw new RuntimeException(
                'Quedan establecimientos sin servicio y la columna va a ser NOT NULL '
                .'(ids: '.implode(', ', $restantes).').'
            );
        }

        Schema::table('establecimientos', function (Blueprint $table) {
            $table->dropForeign(['servicio_id']);
        });

        Schema::table('establecimientos', function (Blueprint $table) {
            // `nullable(false)` explícito: `change()` recompone la definición
            // desde los atributos declarados aquí, no desde la columna actual.
            $table->unsignedBigInteger('servicio_id')->nullable(false)->change();
            $table->foreign('servicio_id')->references('id')->on('servicios')->restrictOnDelete();
        });
    }

    /**
     * Vuelve la columna a nullable y la clave ajena a `nullOnDelete`.
     *
     * Solo se revierte el esquema: **no** se vuelve a poner NULL en las filas
     * que se rellenaron en `up()`. Esos valores son información ganada —dicen
     * a qué servicio pertenece cada establecimiento— y borrarlos para que el
     * DDL viejo "encaje" dejaría la base peor de lo que estaba.
     */
    public function down(): void
    {
        Schema::table('establecimientos', function (Blueprint $table) {
            $table->dropForeign(['servicio_id']);
        });

        Schema::table('establecimientos', function (Blueprint $table) {
            $table->unsignedBigInteger('servicio_id')->nullable()->change();
            $table->foreign('servicio_id')->references('id')->on('servicios')->nullOnDelete();
        });
    }
};
