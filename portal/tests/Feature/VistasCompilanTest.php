<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * Ninguna vista puede tener un error de sintaxis (T-F2-11).
 *
 * Una vista rota no falla hasta que alguien la abre, y entonces falla en
 * producción. Este test compila todas y valida el PHP resultante.
 *
 * Encontró un caso real: `@php(...)` en línea compila en algunas versiones a
 * un `<?php` sin cerrar, y el resto del archivo queda dentro de PHP.
 *
 * Se recorre el árbol con `RecursiveIteratorIterator`. La versión anterior
 * usaba `glob(resource_path('views/**\/*.blade.php'))`, y `glob()` **no
 * recursa**: el `**` se comporta como `*` y solo baja un nivel. Veía 24 de las
 * 57 vistas — las 33 restantes (componentes `ui/*`, `admin/*\/*`,
 * `validador/detalle`, `vendor/pagination`) nunca se comprobaban.
 *
 * `assertCount` es la salvaguarda: si alguien vuelve a `glob()`, el número
 * baja y el test falla aquí en vez de en producción.
 */
class VistasCompilanTest extends TestCase
{
    public function test_todas_las_vistas_compilan_a_php_valido(): void
    {
        $vistas = $this->vistasBlade();

        $this->assertCount(57, $vistas, 'El árbol de vistas cambió: revise que el recorrido siga bajando de nivel');

        $errores = [];

        foreach ($vistas as $ruta) {
            $compilado = Blade::compileString(file_get_contents($ruta));

            try {
                // TOKEN_PARSE hace que token_get_all lance ParseError si el
                // código no es PHP válido.
                token_get_all($compilado, TOKEN_PARSE);
            } catch (\ParseError $e) {
                $errores[] = str_replace(resource_path('views').DIRECTORY_SEPARATOR, '', $ruta).': '.$e->getMessage();
            }
        }

        $this->assertSame([], $errores, "Vistas con error de sintaxis:\n".implode("\n", $errores));
    }

    /**
     * Todas las vistas Blade, recorriendo de verdad los subdirectorios.
     *
     * @return list<string>
     */
    private function vistasBlade(): array
    {
        $vistas = [];

        $archivos = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(resource_path('views'), \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($archivos as $archivo) {
            if ($archivo->isFile() && str_ends_with($archivo->getFilename(), '.blade.php')) {
                $vistas[] = $archivo->getPathname();
            }
        }

        sort($vistas);

        return $vistas;
    }
}
