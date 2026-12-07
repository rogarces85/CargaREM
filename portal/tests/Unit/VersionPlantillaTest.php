<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\VersionPlantilla;
use PHPUnit\Framework\TestCase;

/**
 * El normalizador de versiones que comparten V3 y la selección de plantilla.
 *
 * Sin `RefreshDatabase` ni aplicación: es una función pura y así se prueba.
 */
class VersionPlantillaTest extends TestCase
{
    public function test_normaliza_las_formas_del_minsal(): void
    {
        $this->assertSame('1.2', VersionPlantilla::normalizar('Versión 1.2:'));
        $this->assertSame('1.2', VersionPlantilla::normalizar('Version 1.2'));
        $this->assertSame('1.2', VersionPlantilla::normalizar('1.2'));
        $this->assertSame('1.2', VersionPlantilla::normalizar('Versión 1.2: SERIE BS1'));
    }

    public function test_no_inventa_una_version_cuando_no_hay(): void
    {
        $this->assertNull(VersionPlantilla::normalizar(null));
        $this->assertNull(VersionPlantilla::normalizar(''));
        $this->assertNull(VersionPlantilla::normalizar('   '));
    }

    /** La versión del catálogo de ejemplo (la mina) no equivale a la real. */
    public function test_la_version_del_catalogo_de_ejemplo_no_es_la_real(): void
    {
        $this->assertNotSame(
            VersionPlantilla::normalizar('Versión 1.2:'),
            VersionPlantilla::normalizar('1')
        );
    }

    public function test_compara_como_numero_no_como_texto(): void
    {
        $this->assertSame(1, VersionPlantilla::comparar('Versión 1.10:', 'Versión 1.9:'));
        $this->assertSame(-1, VersionPlantilla::comparar('Versión 1.9:', 'Versión 1.10:'));
        $this->assertSame(0, VersionPlantilla::comparar('Versión 1.2:', '1.2'));
    }

    /** Una versión ilegible nunca le gana a una declarada. */
    public function test_una_version_vacia_pierde_contra_una_declarada(): void
    {
        $this->assertSame(1, VersionPlantilla::comparar('Versión 1.0:', null));
        $this->assertSame(-1, VersionPlantilla::comparar(null, 'Versión 1.0:'));
    }
}
