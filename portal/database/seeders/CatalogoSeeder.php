<?php

namespace Database\Seeders;

use App\Services\ImportadorCatalogo;
use Illuminate\Database\Seeder;

/**
 * Carga el catálogo de validación desde los CSV del Minsal.
 *
 * En v2.0 el catálogo se siembra: no hay importador en la interfaz ni
 * snapshots. Si `REM_CATALOGO_DIR` no existe, el portal arranca con el juego
 * mínimo de L1 y lo avisa; no borra nada.
 *
 * **El catálogo de ejemplo no se siembra, nunca.** `config/rem.php` cae en
 * `database_path('data')` cuando `REM_CATALOGO_DIR` no está definido, y ahí
 * vive un juego de mentira con `version = "1"`. La clave única de `plantillas`
 * es `(anio, mes, serie_id, version)`, así que sembrarlo no reemplaza las
 * 939 plantillas reales («Versión 1.2:») sino que **inserta 36 filas nuevas**
 * con la versión «1» y ids mayores. Como el validador elegía la plantilla por
 * id, esas 36 ganaban y V3 bloqueaba todos los archivos de esos períodos con
 * ENV-014, en silencio y reportando «36 plantillas». Por eso aquí se corta.
 */
class CatalogoSeeder extends Seeder
{
    public function run(ImportadorCatalogo $importador): void
    {
        $directorio = (string) config('rem.catalogo.ruta');

        if ($importador->usaCatalogoDeEjemplo($directorio)) {
            $this->command?->warn(
                'Catálogo no sembrado: REM_CATALOGO_DIR no está definido, así que se usaría '
                .'el catálogo de ejemplo de «'.$directorio.'», cuyas versiones son falsas '
                .'(«1» en vez de «Versión 1.2:»). Sembrarlo insertaría 36 plantillas con id '
                .'mayor que ganarían sobre las reales y bloquearían todos los archivos de esos '
                .'períodos con ENV-014. Defina REM_CATALOGO_DIR con la ruta del catálogo real '
                .'del Minsal.'
            );

            return;
        }

        if ($directorio === '' || ! $importador->disponible($directorio)) {
            $this->command?->warn(
                'Catálogo no sembrado: falta el directorio o algún CSV en «'.$directorio.'». '
                .'Defina REM_CATALOGO_DIR apuntando a la exportación de 01-TOOLS/rem-export.'
            );

            return;
        }

        $resumen = $importador->cargar($directorio);

        $this->command?->info(sprintf(
            'Catálogo sembrado: %d series, %d establecimientos, %d plantillas, %d hojas, %d filas de diccionario.',
            $resumen['series'],
            $resumen['establecimientos'],
            $resumen['plantillas'],
            $resumen['hojas'],
            $resumen['diccionario']
        ));

        $this->command?->line(sprintf(
            'Matriz de series: %d exigencias nuevas (las ya editadas no se tocan).',
            $resumen['matriz']
        ));
    }
}
