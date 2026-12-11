<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\RutaArchivo;
use Tests\TestCase;

/**
 * El constructor de rutas del árbol de archivos, sin base de datos ni disco.
 *
 * Necesita la aplicación por `config('rem.archivos.ruta')` y, en un caso, por
 * el fichero `config/rem.php`: ningún caso escribe un archivo ni lee uno de
 * datos.
 */
class RutaArchivoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Raíz fija para las pruebas de forma de ruta: así no dependen del
        // valor de config/rem.php. La raíz real del proyecto la comprueba
        // test_la_raiz_configurada_del_proyecto_es_envios, que lee el fichero
        // de configuración sin pasar por este override.
        config(['rem.archivos.ruta' => 'envios']);
    }

    public function test_el_mes_de_un_digito_ocupa_dos_digitos(): void
    {
        $this->assertSame(
            'envios/2026/09/A/123100/v1',
            RutaArchivo::directorio(2026, 9, 'A', '123100', 1)
        );

        $this->assertSame(
            'envios/2026/10/A/123100/v1',
            RutaArchivo::directorio(2026, 10, 'A', '123100', 1)
        );
    }

    public function test_la_serie_en_minusculas_sube_a_mayusculas(): void
    {
        $this->assertSame('A', RutaArchivo::normalizarSerie('a'));
        $this->assertSame('BS1', RutaArchivo::normalizarSerie('bs1'));
        $this->assertStringContainsString('/A/', RutaArchivo::directorio(2026, 9, 'a', '123100', 1));
    }

    public function test_la_serie_con_espacios_o_guiones_queda_limpia(): void
    {
        $this->assertSame('SERIEA', RutaArchivo::normalizarSerie('Serie A'));
        $this->assertSame('P', RutaArchivo::normalizarSerie(' P '));
        $this->assertSame('BS1', RutaArchivo::normalizarSerie('B-S 1'));
        $this->assertSame('A1', RutaArchivo::normalizarSerie('a/../1'));
    }

    public function test_la_serie_nula_o_vacia_ocupa_el_lugar_con_una_x(): void
    {
        $this->assertSame('X', RutaArchivo::normalizarSerie(null));
        $this->assertSame('X', RutaArchivo::normalizarSerie(''));
        $this->assertSame('X', RutaArchivo::normalizarSerie('   '));
        $this->assertSame('X', RutaArchivo::normalizarSerie('- /'));

        // Sin marca, la ruta quedaría con dos barras seguidas.
        $this->assertSame('envios/2026/09/X/123100/v1', RutaArchivo::directorio(2026, 9, '', '123100', 1));
    }

    public function test_el_patron_completo_es_el_del_plan(): void
    {
        $directorio = RutaArchivo::directorio(2026, 9, 'A', '123100', 1);

        $this->assertSame('envios/2026/09/A/123100/v1', $directorio);
        $this->assertSame(
            'envios/2026/09/A/123100/v1/'.'0f8fad5b-d9cb-469f-a165-70867728950e.xlsx',
            RutaArchivo::archivo(2026, 9, 'A', '123100', 1, '0f8fad5b-d9cb-469f-a165-70867728950e.xlsx')
        );
    }

    public function test_la_raiz_sale_de_la_configuracion(): void
    {
        // Los valores se fijan aquí a propósito: lo que se comprueba es que
        // `raiz()` sigue a la configuración vigente, no que valga un valor dado.
        config(['rem.archivos.ruta' => 'rem/privado']);

        $this->assertSame('rem/privado', RutaArchivo::raiz());
        $this->assertSame('rem/privado/2026/09/A/123100/v1', RutaArchivo::directorio(2026, 9, 'A', '123100', 1));

        config(['rem.archivos.ruta' => 'otra-raiz']);

        $this->assertSame('otra-raiz', RutaArchivo::raiz());
    }

    /**
     * La raíz que el resto del código espera, tomada del fichero del proyecto.
     *
     * Lee `config/rem.php` directamente —no `config()`, que aquí lleva el
     * override de `setUp()`— para que falle si alguien cambia la raíz a otro
     * valor o la deja vacía.
     */
    public function test_la_raiz_configurada_del_proyecto_es_envios(): void
    {
        $rem = require config_path('rem.php');

        $this->assertSame('envios', $rem['archivos']['ruta']);
    }
}
