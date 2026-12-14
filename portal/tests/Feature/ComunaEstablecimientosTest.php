<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Corrección de `establecimientos.comuna` (migración de datos 2026_12_07_160000).
 *
 * La columna de texto está vacía en 80 de 87 filas y desalineada en 5 de las 7
 * que sí tienen valor: la siembra mínima repartió las siete comunas en un orden
 * distinto al de los códigos reales. El dato fiable es `id_comuna`.
 *
 * Estos tests no dependen de la base real —la de pruebas está vacía—: crean sus
 * propias filas y llaman a la lógica pública de la migración. Lo que fijan:
 *
 * 1. El texto se deriva del identificador, con la nómina oficial y en el mismo
 *    formato de título con tildes que usa el resto de la aplicación.
 * 2. Las filas sin `id_comuna` quedan intactas: de ellas no hay nada que derivar.
 * 3. Reejecutarla no cambia nada (es idempotente): se puede volver a correr en
 *    producción sin miedo.
 * 4. `down()` no borra datos.
 */
class ComunaEstablecimientosTest extends TestCase
{
    use RefreshDatabase;

    private const ARCHIVO = 'database/migrations/2026_12_07_160000_corrige_comuna_establecimientos.php';

    /**
     * Instancia fresca de la migración.
     *
     * El archivo devuelve una clase anónima; `require` da una instancia nueva
     * cada vez, sin el caché de `Migrator`.
     */
    private function migracion(): Migration
    {
        /** @var Migration $migracion */
        $migracion = require base_path(self::ARCHIVO);

        return $migracion;
    }

    /** @return array<int, string> */
    private function nomina(): array
    {
        $clase = $this->migracion()::class;

        return $clase::COMUNAS;
    }

    private function establecimiento(string $codigo, ?int $idComuna, ?string $comuna): int
    {
        return (int) DB::table('establecimientos')->insertGetId([
            'codigo' => $codigo,
            'nombre' => 'Recinto '.$codigo,
            'comuna' => $comuna,
            'id_comuna' => $idComuna,
            'activo' => true,
            // La columna es NOT NULL: la inserción cruda también tiene que cumplirla.
            'servicio_id' => $this->servicioBase()->id,
        ]);
    }

    private function comunaDe(int $id): ?string
    {
        $valor = DB::table('establecimientos')->where('id', $id)->value('comuna');

        return is_string($valor) ? $valor : null;
    }

    public function test_la_nomina_es_la_oficial_del_servicio(): void
    {
        $this->assertSame([
            10301 => 'Osorno',
            10302 => 'Puerto Octay',
            10303 => 'Purranque',
            10304 => 'Puyehue',
            10305 => 'Río Negro',
            10306 => 'San Juan de la Costa',
            10307 => 'San Pablo',
        ], $this->nomina());
    }

    public function test_puebla_la_comuna_de_todas_las_filas_vacias(): void
    {
        $ids = [];

        foreach ($this->nomina() as $idComuna => $nombre) {
            $ids[$nombre] = $this->establecimiento('9'.str_pad((string) $idComuna, 5, '0'), $idComuna, null);
        }

        $cuenta = $this->migracion()->corregir();

        foreach ($ids as $nombre => $id) {
            $this->assertSame($nombre, $this->comunaDe($id), "La comuna {$nombre} no se pobló.");
        }

        $this->assertSame(7, $cuenta['pobladas']);
        $this->assertSame(0, $cuenta['corregidas']);
        $this->assertSame(0, $cuenta['sin_id_comuna']);
    }

    public function test_corrige_los_cinco_desalineados_reales(): void
    {
        // Los valores que hay hoy en la base, fila por fila. El texto es el de
        // otra comuna: la siembra mínima fue un código corrido.
        $filas = [
            ['codigo' => '123100', 'id_comuna' => 10301, 'comuna' => 'Osorno', 'esperado' => 'Osorno'],
            ['codigo' => '123101', 'id_comuna' => 10303, 'comuna' => 'Puerto Octay', 'esperado' => 'Purranque'],
            ['codigo' => '123102', 'id_comuna' => 10305, 'comuna' => 'Purranque', 'esperado' => 'Río Negro'],
            ['codigo' => '123103', 'id_comuna' => 10302, 'comuna' => 'Río Negro', 'esperado' => 'Puerto Octay'],
            ['codigo' => '123104', 'id_comuna' => 10306, 'comuna' => 'Puehue', 'esperado' => 'San Juan de la Costa'],
            ['codigo' => '123105', 'id_comuna' => 10307, 'comuna' => 'San Pablo', 'esperado' => 'San Pablo'],
        ];

        $ids = [];

        foreach ($filas as $fila) {
            $ids[$fila['codigo']] = $this->establecimiento($fila['codigo'], $fila['id_comuna'], $fila['comuna']);
        }

        $cuenta = $this->migracion()->corregir();

        foreach ($filas as $fila) {
            $this->assertSame(
                $fila['esperado'],
                $this->comunaDe($ids[$fila['codigo']]),
                "El código {$fila['codigo']} debía quedar en {$fila['esperado']}."
            );
        }

        // «Puehue» no es una comuna: es el texto mal escrito de Puyehue, pero su
        // id_comuna es 10306 (San Juan de la Costa). Manda el identificador.
        $this->assertSame(4, $cuenta['corregidas']);
        $this->assertSame(0, $cuenta['pobladas']);
        $this->assertSame(2, $cuenta['sin_cambios']);
    }

    public function test_no_toca_las_filas_sin_id_comuna(): void
    {
        $conTexto = $this->establecimiento('123106', null, 'San Juan de la Costa');
        $vacia = $this->establecimiento('123107', null, null);

        $cuenta = $this->migracion()->corregir();

        $this->assertSame('San Juan de la Costa', $this->comunaDe($conTexto));
        $this->assertNull($this->comunaDe($vacia), 'Sin id_comuna no hay de dónde derivar.');
        $this->assertSame(2, $cuenta['sin_id_comuna']);
    }

    public function test_no_inventa_comunas_fuera_de_la_nomina(): void
    {
        $ajena = $this->establecimiento('999999', 10101, null);

        $cuenta = $this->migracion()->corregir();

        $this->assertNull($this->comunaDe($ajena), 'Una comuna de otro Servicio no está en la nómina.');
        $this->assertSame(1, $cuenta['fuera_de_nomina']);
    }

    public function test_es_idempotente(): void
    {
        foreach ($this->nomina() as $idComuna => $nombre) {
            $this->establecimiento('8'.str_pad((string) $idComuna, 5, '0'), $idComuna, null);
        }

        $primera = $this->migracion()->corregir();
        $segunda = $this->migracion()->corregir();

        $this->assertSame(7, $primera['pobladas']);
        $this->assertSame(0, $segunda['pobladas']);
        $this->assertSame(0, $segunda['corregidas']);
        $this->assertSame(7, $segunda['sin_cambios']);
    }

    public function test_up_puebla_ejecutada_como_migracion(): void
    {
        $id = $this->establecimiento('123300', 10304, null);

        $this->migracion()->up();

        $this->assertSame('Puyehue', $this->comunaDe($id));
    }

    public function test_el_down_no_borra_el_dato(): void
    {
        $id = $this->establecimiento('123301', 10302, null);
        $this->migracion()->up();

        $this->migracion()->down();

        // Decisión documentada en el docblock: no hay estado previo guardado, así
        // que revertir a NULL inventaría un pasado que no fue el de todas las filas.
        $this->assertSame('Puerto Octay', $this->comunaDe($id));
    }

    public function test_la_migracion_se_ejecuto_en_la_suite(): void
    {
        $this->assertDatabaseHas('migrations', [
            'migration' => '2026_12_07_160000_corrige_comuna_establecimientos',
        ]);
    }
}
