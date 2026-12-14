<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Diccionario;
use App\Models\Establecimiento;
use App\Models\Periodo;
use App\Models\Serie;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * El esquema de catálogos (T-F1-18) y sus modelos (T-F1-19).
 */
class CatalogSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_existen_las_tablas_de_catalogos(): void
    {
        foreach ([
            'servicios', 'establecimientos', 'series', 'periodos',
            'establecimiento_serie', 'usuario_establecimiento',
            'plantillas', 'plantilla_hojas', 'plantilla_cabecera',
            'diccionario',
        ] as $tabla) {
            $this->assertTrue(
                Schema::hasTable($tabla),
                "Falta la tabla {$tabla}"
            );
        }
    }

    public function test_el_mvp_v2_no_tiene_snapshots_ni_excepciones(): void
    {
        $this->assertFalse(Schema::hasTable('catalogo_snapshots'));
        $this->assertFalse(Schema::hasTable('excepciones'));
        $this->assertFalse(Schema::hasColumn('envio_archivos', 'snapshot_id'));
        $this->assertFalse(Schema::hasColumn('diccionario', 'snapshot_id'));
    }

    public function test_el_catalogo_de_servicios_y_sus_columnas_existen(): void
    {
        $this->assertTrue(Schema::hasTable('servicios'));
        $this->assertTrue(Schema::hasColumn('establecimientos', 'servicio_id'));
        $this->assertTrue(Schema::hasColumn('users', 'servicio_id'));
    }

    /**
     * `establecimientos.servicio_id` es NOT NULL **en el motor**, no solo en la
     * validación de la aplicación.
     *
     * Migración: `2026_12_11_000000_establecimientos_servicio_id_obligatorio`.
     * Se lee `information_schema` a propósito —es el DDL aplicado— y no
     * `Schema::getColumns()`, que devuelve lo que Laravel deduce del catálogo
     * del motor pero se lee peor como evidencia.
     *
     * Falla de dos maneras si el cambio no está: sin la migración la columna es
     * `YES`, y si alguien revierte con `nullable()->change()` vuelve a `YES`.
     */
    public function test_establecimientos_servicio_id_es_not_null_en_la_base(): void
    {
        $columna = DB::selectOne(
            'select IS_NULLABLE as nulable, COLUMN_TYPE as tipo
               from information_schema.COLUMNS
              where TABLE_SCHEMA = database()
                and TABLE_NAME = ?
                and COLUMN_NAME = ?',
            ['establecimientos', 'servicio_id'],
        );

        $this->assertNotNull($columna, 'No existe la columna establecimientos.servicio_id.');
        $this->assertSame(
            'NO',
            $columna->nulable,
            'establecimientos.servicio_id quedó nullable: falta la migración 2026_12_11_000000_establecimientos_servicio_id_obligatorio.'
        );
        $this->assertStringStartsWith('bigint', $columna->tipo);
    }

    /**
     * La clave ajena pasa a `restrictOnDelete`.
     *
     * Con la columna obligatoria, un `SET NULL` no tendría a qué degradar: el
     * borrado del servicio tiene que fallar en vez de intentar anular filas.
     */
    public function test_la_clave_ajena_de_servicio_no_anula_la_columna_al_borrar(): void
    {
        // `REFERENTIAL_CONSTRAINTS` no dice a qué columna apunta la clave ajena;
        // el detalle está en `KEY_COLUMN_USAGE`, de ahí el join.
        $regla = DB::selectOne(
            'select rc.DELETE_RULE as regla
               from information_schema.REFERENTIAL_CONSTRAINTS rc
               join information_schema.KEY_COLUMN_USAGE kcu
                 on kcu.CONSTRAINT_SCHEMA = rc.CONSTRAINT_SCHEMA
                and kcu.CONSTRAINT_NAME = rc.CONSTRAINT_NAME
                and kcu.TABLE_NAME = rc.TABLE_NAME
              where rc.CONSTRAINT_SCHEMA = database()
                and rc.TABLE_NAME = ?
                and kcu.COLUMN_NAME = ?
              limit 1',
            ['establecimientos', 'servicio_id'],
        );

        $this->assertNotNull($regla, 'No hay clave ajena de establecimientos.servicio_id.');
        $this->assertContains(
            $regla->regla,
            ['RESTRICT', 'NO ACTION'],
            "El borrado del servicio debe quedar restringido, no anular la columna; la regla es {$regla->regla}."
        );
    }

    public function test_el_periodo_es_unico_por_anio_y_mes(): void
    {
        Periodo::create(['anio' => 2026, 'mes' => 9, 'estado' => Periodo::ABIERTO]);

        $this->expectException(QueryException::class);

        Periodo::create(['anio' => 2026, 'mes' => 9, 'estado' => Periodo::ABIERTO]);
    }

    public function test_la_serie_tiene_relacion_con_establecimientos_y_plantillas(): void
    {
        $estab = Establecimiento::create([
            'codigo' => '123100',
            'nombre' => 'Hospital Base',
            'servicio_id' => $this->servicioBase()->id,
        ]);
        $serie = Serie::create(['codigo' => 'A', 'nombre' => 'SERIE A']);

        $estab->series()->attach($serie->id, ['obligatoria' => true]);

        $this->assertCount(1, $estab->fresh()->series);
        $this->assertTrue((bool) $estab->series->first()->pivot->obligatoria);
    }

    public function test_el_diccionario_se_consulta_por_anio_serie_y_hoja(): void
    {
        Diccionario::insert([
            ['anio' => 2026, 'serie' => 'A', 'hoja' => 'A01', 'codigo_prestacion' => '01010100', 'linea' => 5, 'inicio' => 'C', 'fin' => 'L'],
            ['anio' => 2026, 'serie' => 'A', 'hoja' => 'A02', 'codigo_prestacion' => '01010101', 'linea' => 6, 'inicio' => 'C', 'fin' => 'L'],
            ['anio' => 2026, 'serie' => 'BS', 'hoja' => 'B01', 'codigo_prestacion' => '02020200', 'linea' => 7, 'inicio' => 'C', 'fin' => 'L'],
        ]);

        $filas = Diccionario::deHoja(2026, 'A', 'A01')->get();

        $this->assertCount(1, $filas);
        $this->assertSame('01010100', $filas->first()->codigo_prestacion);
    }
}
