<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\RutaArchivo;
use Illuminate\Console\Command;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;

/**
 * Reubica los archivos históricos del patrón viejo al árbol con serie.
 *
 * Patrón viejo: `envios/{AAAA}/{MM}/{codigo_establecimiento}/v{n}/{archivo}`.
 * Patrón nuevo: `envios/{AAAA}/{MM}/{SERIE}/{codigo_establecimiento}/v{n}/{archivo}`,
 * construido siempre con `RutaArchivo`.
 *
 * Reglas que este comando respeta y no negocia:
 * - sin `--ejecutar` no mueve ni escribe: informa;
 * - antes de mover exige un respaldo del árbol y del estado de la base, y
 *   verifica que la copia tenga el mismo número de archivos;
 * - mueve el archivo primero y actualiza la fila después; si la fila no se
 *   actualiza, devuelve el archivo a su sitio (nunca deja una fila apuntando a
 *   una ruta inexistente);
 * - nunca sobrescribe: si el destino ya existe, lo informa como colisión;
 * - los huérfanos (archivos sin fila), las filas sin archivo, lo que está
 *   fuera de patrón y el árbol `envios/demo/**` no se mueven: no hay serie ni
 *   período con qué construir la ruta nueva, y aquí no se inventan series.
 */
class ReubicarArchivos extends Command
{
    /** Cuántos casos se listan en pantalla por categoría. */
    private const LISTADO = 10;

    protected $signature = 'rem:archivos:reubicar
                            {--ejecutar : Mueve los archivos y actualiza envio_archivos; sin esta bandera solo informa}';

    protected $description = 'Reubica los archivos del árbol viejo (sin serie) al árbol nuevo, con respaldo previo verificado.';

    public function handle(): int
    {
        $disco = (string) config('rem.archivos.disco');
        $almacen = Storage::disk($disco);

        $inventario = $this->inventariar($disco, $almacen);

        if (! $this->option('ejecutar')) {
            $this->line('Modo simulación: no se movió ningún archivo ni se tocó la base de datos.');
            $this->line('Para ejecutar de verdad: php artisan rem:archivos:reubicar --ejecutar');
            $this->informe($inventario, 0, [], [], []);
            $this->listarCandidatos($inventario['candidatos']);

            return self::SUCCESS;
        }

        if ($inventario['candidatos'] === []) {
            $this->line('Nada que reubicar: ninguna fila con el patrón viejo tiene su archivo en disco.');
            $this->informe($inventario, 0, [], [], []);

            return self::SUCCESS;
        }

        $respaldo = $this->respaldar($almacen);

        if ($respaldo === null) {
            $this->error('Respaldo no verificado: se aborta sin mover nada.');

            return self::FAILURE;
        }

        /** @var list<array{id: int, origen: string, destino: string}> $candidatos */
        $candidatos = $inventario['candidatos'];
        $movidos = 0;
        $colisiones = [];
        $errores = [];
        $detalle = [];

        foreach ($candidatos as $candidato) {
            if ($almacen->exists($candidato['destino'])) {
                $colisiones[] = ['id' => $candidato['id'], 'ruta' => $candidato['origen'], 'motivo' => 'el destino ya existe: '.$candidato['destino']];
                $detalle[] = [$candidato['id'], $candidato['origen'], $candidato['destino'], 'colision', 'el destino ya existe'];

                continue;
            }

            try {
                if (! $almacen->exists($candidato['origen'])) {
                    throw new RuntimeException('el archivo de origen desapareció entre el inventario y la mudanza');
                }

                $almacen->makeDirectory(dirname($candidato['destino']));
                $almacen->move($candidato['origen'], $candidato['destino']);
            } catch (Throwable $e) {
                $errores[] = ['id' => $candidato['id'], 'ruta' => $candidato['origen'], 'motivo' => $e->getMessage()];
                $detalle[] = [$candidato['id'], $candidato['origen'], $candidato['destino'], 'error', $e->getMessage()];

                continue;
            }

            try {
                $actualizadas = DB::table('envio_archivos')
                    ->where('id', $candidato['id'])
                    ->where('ruta', $candidato['origen'])
                    ->update(['ruta' => $candidato['destino']]);

                if ($actualizadas !== 1) {
                    throw new RuntimeException('la fila no se actualizó (¿cambió mientras se movía?)');
                }

                $movidos++;
                $detalle[] = [$candidato['id'], $candidato['origen'], $candidato['destino'], 'movido', ''];
            } catch (Throwable $e) {
                // Devolver el archivo a su sitio: la fila sigue apuntando al origen.
                try {
                    $almacen->move($candidato['destino'], $candidato['origen']);
                    $nota = 'archivo devuelto a su sitio';
                } catch (Throwable $devolucion) {
                    $nota = 'NO se pudo devolver el archivo: '.$devolucion->getMessage();
                }

                $errores[] = ['id' => $candidato['id'], 'ruta' => $candidato['origen'], 'motivo' => $e->getMessage().' — '.$nota];
                $detalle[] = [$candidato['id'], $candidato['origen'], $candidato['destino'], 'error', $e->getMessage().' — '.$nota];
            }
        }

        $this->escribirResultado($respaldo, $detalle);
        $this->informe($inventario, $movidos, $colisiones, $errores, $detalle);
        $this->line("Respaldo: {$respaldo}");
        $this->line("Resultado: {$respaldo}".DIRECTORY_SEPARATOR.'resultado-reubicacion.csv');

        return $errores === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Lee la base y el disco sin escribir nada.
     *
     * Recorre `envio_archivos` con `chunkById`: nunca tiene todas las filas en
     * memoria a la vez. Del disco solo guarda la lista de rutas conocidas, que
     * es la única forma barata de detectar huérfanos sin una consulta por
     * archivo.
     *
     * @return array{
     *     conformes: int,
     *     candidatos: list<array{id: int, origen: string, destino: string}>,
     *     sin_archivo: list<array{id: int, ruta: string, motivo: string}>,
     *     fuera_patron: list<array{id: int, ruta: string, motivo: string}>,
     *     huerfanos: list<array{ruta: string, motivo: string}>,
     *     huerfanos_demo: int
     * }
     */
    private function inventariar(string $discoConfigurado, FilesystemAdapter $almacen): array
    {
        $conformes = 0;
        $candidatos = [];
        $sinArchivo = [];
        $fueraPatron = [];
        $rutas = [];

        $consulta = DB::table('envio_archivos as ea')
            ->leftJoin('envios as e', 'e.id', '=', 'ea.envio_id')
            ->leftJoin('establecimientos as est', 'est.id', '=', 'e.establecimiento_id')
            ->leftJoin('series as s', 's.id', '=', 'ea.serie_id')
            ->select([
                'ea.id', 'ea.ruta', 'ea.disco', 'ea.serie_id', 'ea.version',
                'e.anio', 'e.mes', 'est.codigo as codigo_establecimiento', 's.codigo as codigo_serie',
            ]);

        $consulta->chunkById(500, function ($filas) use (&$conformes, &$candidatos, &$sinArchivo, &$fueraPatron, &$rutas, $discoConfigurado, $almacen): void {
            foreach ($filas as $fila) {
                $ruta = (string) $fila->ruta;
                $id = (int) $fila->id;
                $rutas[$ruta] = true;

                if ((string) $fila->disco !== $discoConfigurado) {
                    $fueraPatron[] = ['id' => $id, 'ruta' => $ruta, 'motivo' => 'disco distinto del configurado ('.$fila->disco.')'];

                    continue;
                }

                $forma = $this->clasificar($ruta);

                if ($forma === 'nuevo') {
                    $partes = explode('/', $ruta);
                    if (RutaArchivo::normalizarSerie($fila->codigo_serie === null ? null : (string) $fila->codigo_serie) !== $partes[3]) {
                        $fueraPatron[] = ['id' => $id, 'ruta' => $ruta, 'motivo' => 'la serie de la ruta no coincide con la serie de la fila'];

                        continue;
                    }

                    $conformes++;

                    continue;
                }

                if ($forma === 'otro') {
                    $fueraPatron[] = ['id' => $id, 'ruta' => $ruta, 'motivo' => 'fuera del patrón (incluye el árbol demo)'];

                    continue;
                }

                if ($fila->anio === null || $fila->mes === null || $fila->version === null
                    || $fila->codigo_establecimiento === null || $fila->codigo_serie === null) {
                    $fueraPatron[] = ['id' => $id, 'ruta' => $ruta, 'motivo' => 'la fila no tiene período, establecimiento, serie o versión'];

                    continue;
                }

                if (! $almacen->exists($ruta)) {
                    $sinArchivo[] = ['id' => $id, 'ruta' => $ruta, 'motivo' => 'la fila apunta a un archivo ausente'];

                    continue;
                }

                $candidatos[] = [
                    'id' => $id,
                    'origen' => $ruta,
                    'destino' => RutaArchivo::archivo(
                        (int) $fila->anio,
                        (int) $fila->mes,
                        (string) $fila->codigo_serie,
                        (string) $fila->codigo_establecimiento,
                        (int) $fila->version,
                        basename($ruta),
                    ),
                ];
            }
        }, 'ea.id', 'id');

        return [
            'conformes' => $conformes,
            'candidatos' => $candidatos,
            'sin_archivo' => $sinArchivo,
            'fuera_patron' => $fueraPatron,
            ...$this->huerfanos($almacen, $rutas),
        ];
    }

    /**
     * Archivos del árbol que no tienen fila en `envio_archivos`.
     *
     * Se recorre el disco con un iterador perezoso (no se listan todos los
     * archivos en un array) y se descarta el árbol de demostración, que se
     * informa aparte porque nunca se mueve.
     *
     * @param  array<string, true>  $rutas
     * @return array{huerfanos: list<array{ruta: string, motivo: string}>, huerfanos_demo: int}
     */
    private function huerfanos(FilesystemAdapter $almacen, array $rutas): array
    {
        $huerfanos = [];
        $demo = 0;
        $raiz = $almacen->path(RutaArchivo::raiz());

        if (! is_dir($raiz)) {
            return ['huerfanos' => [], 'huerfanos_demo' => 0];
        }

        $iterador = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($raiz, \FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY,
        );

        foreach ($iterador as $archivo) {
            $absoluta = (string) $archivo->getPathname();
            // La ruta de la base es relativa al disco y empieza por la raíz
            // (`envios/...`): la del disco se arma igual para poder comparar.
            $subruta = str_replace(DIRECTORY_SEPARATOR, '/', substr($absoluta, strlen($raiz) + 1));
            $relativa = RutaArchivo::raiz().'/'.$subruta;

            if (isset($rutas[$relativa])) {
                continue;
            }

            if (str_starts_with($subruta, 'demo/')) {
                $demo++;

                continue;
            }

            $huerfanos[] = ['ruta' => $relativa, 'motivo' => 'está en disco y no tiene fila en envio_archivos'];
        }

        return ['huerfanos' => $huerfanos, 'huerfanos_demo' => $demo];
    }

    /**
     * Copia el árbol a una carpeta hermana con marca de tiempo y vuelca la
     * base ANTES de mover nada. Devuelve la ruta del respaldo o `null` si no
     * se puede verificar (en ese caso no se mueve nada).
     */
    private function respaldar(FilesystemAdapter $almacen): ?string
    {
        $raizRelativa = RutaArchivo::raiz();
        $raiz = $almacen->path($raizRelativa);
        $destino = dirname($raiz).DIRECTORY_SEPARATOR.basename($raiz).'.respaldo-'.Carbon::now()->format('Ymd-His');

        if (is_dir($destino)) {
            $destino .= '-'.substr((string) hrtime(true), -5);
        }

        $copia = $destino.DIRECTORY_SEPARATOR.basename($raiz);

        try {
            File::copyDirectory($raiz, $copia);
            File::ensureDirectoryExists($destino);
            $this->volcarEstado($destino.DIRECTORY_SEPARATOR.'envio_archivos-antes.csv');
        } catch (Throwable $e) {
            $this->error('No se pudo respaldar: '.$e->getMessage());

            return null;
        }

        $enOrigen = $this->contarArchivos($raiz);
        $enCopia = $this->contarArchivos($copia);

        $this->line("Respaldo: {$destino} ({$enCopia} archivos; el árbol tiene {$enOrigen}).");

        if ($enOrigen !== $enCopia) {
            $this->error("El respaldo no cuadra: {$enOrigen} archivos en el árbol, {$enCopia} en la copia.");

            return null;
        }

        return $destino;
    }

    /** Estado de `envio_archivos` antes de tocar nada. */
    private function volcarEstado(string $archivo): void
    {
        $manejador = fopen($archivo, 'w');

        if ($manejador === false) {
            throw new RuntimeException("No se pudo escribir {$archivo}.");
        }

        fputcsv($manejador, ['id', 'ruta', 'disco', 'serie_id', 'version']);

        DB::table('envio_archivos')
            ->select(['id', 'ruta', 'disco', 'serie_id', 'version'])
            ->chunkById(500, function ($filas) use ($manejador): void {
                foreach ($filas as $fila) {
                    fputcsv($manejador, [$fila->id, $fila->ruta, $fila->disco, $fila->serie_id, $fila->version]);
                }
            });

        fclose($manejador);
    }

    /** @param list<array{0: int, 1: string, 2: string, 3: string, 4: string}> $detalle */
    private function escribirResultado(string $respaldo, array $detalle): void
    {
        $manejador = fopen($respaldo.DIRECTORY_SEPARATOR.'resultado-reubicacion.csv', 'w');

        if ($manejador === false) {
            $this->error('No se pudo escribir el CSV de resultado.');

            return;
        }

        fputcsv($manejador, ['id', 'ruta_antes', 'ruta_despues', 'accion', 'motivo']);

        foreach ($detalle as $fila) {
            fputcsv($manejador, $fila);
        }

        fclose($manejador);
    }

    /** Cuenta archivos sin cargar la lista en memoria. */
    private function contarArchivos(string $directorio): int
    {
        if (! is_dir($directorio)) {
            return 0;
        }

        $total = 0;
        $iterador = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directorio, \FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY,
        );

        foreach ($iterador as $archivo) {
            if ($archivo->isFile()) {
                $total++;
            }
        }

        return $total;
    }

    /**
     * Forma de una ruta relativa al disco.
     *
     * - `nuevo`: `{raiz}/{AAAA}/{MM}/{SERIE}/{codigo}/v{n}/{archivo}` (7 tramos).
     * - `viejo`: `{raiz}/{AAAA}/{MM}/{codigo}/v{n}/{archivo}` (6 tramos).
     * - `otro`:  lo demás (`{raiz}/demo/**`, `demo/**`, rutas ajenas).
     *
     * El establecimiento se distingue de la serie porque el código de
     * establecimiento es numérico; los códigos de serie son cortos (A, BS…).
     *
     * @return 'nuevo'|'viejo'|'otro'
     */
    private function clasificar(string $ruta): string
    {
        $partes = explode('/', $ruta);

        if ($partes[0] !== RutaArchivo::raiz()) {
            return 'otro';
        }

        $tramos = count($partes);
        $version = '/^v\d+$/';

        if ($tramos === 7
            && ctype_digit($partes[1]) && ctype_digit($partes[2]) && ! ctype_digit($partes[3])
            && ctype_digit($partes[4]) && preg_match($version, $partes[5]) === 1) {
            return 'nuevo';
        }

        if ($tramos === 6
            && ctype_digit($partes[1]) && ctype_digit($partes[2])
            && ctype_digit($partes[3]) && preg_match($version, $partes[4]) === 1) {
            return 'viejo';
        }

        return 'otro';
    }

    /**
     * @param  array{conformes: int, candidatos: list<mixed>, sin_archivo: list<array{id: int, ruta: string, motivo: string}>, fuera_patron: list<array{id: int, ruta: string, motivo: string}>, huerfanos: list<array{ruta: string, motivo: string}>, huerfanos_demo: int}  $inventario
     * @param  list<array{id: int, ruta: string, motivo: string}>  $colisiones
     * @param  list<array{id: int, ruta: string, motivo: string}>  $errores
     * @param  list<array{0: int, 1: string, 2: string, 3: string, 4: string}>  $detalle
     */
    private function informe(array $inventario, int $movidos, array $colisiones, array $errores, array $detalle): void
    {
        $this->line('');
        $this->line('A mover: '.count($inventario['candidatos']));
        $this->line('Movidos: '.$movidos);
        $this->line('Ya conformes: '.$inventario['conformes']);
        $this->line('Sin archivo: '.count($inventario['sin_archivo']));
        $this->line('Fuera de patrón: '.count($inventario['fuera_patron']));
        $this->line('Colisiones: '.count($colisiones));
        $this->line('Errores: '.count($errores));
        $this->line('Huérfanos: '.count($inventario['huerfanos']));
        $this->line('Huérfanos en demo (no se tocan): '.$inventario['huerfanos_demo']);

        $this->listar('Filas sin archivo en disco', $inventario['sin_archivo']);
        $this->listar('Rutas fuera de patrón', $inventario['fuera_patron']);
        $this->listar('Colisiones', $colisiones);
        $this->listar('Errores', $errores);
        $this->listarHuerfanos($inventario['huerfanos']);

        if ($detalle !== [] && count($detalle) <= self::LISTADO) {
            $this->table(['id', 'antes', 'después', 'acción', 'motivo'], $detalle);
        }
    }

    /** @param list<array{id: int, origen: string, destino: string}> $candidatos */
    private function listarCandidatos(array $candidatos): void
    {
        if ($candidatos === []) {
            return;
        }

        $this->line('');
        $this->line('Se moverían ('.count($candidatos).'):');

        foreach (array_slice($candidatos, 0, self::LISTADO) as $candidato) {
            $this->line("  #{$candidato['id']} {$candidato['origen']}");
            $this->line("      → {$candidato['destino']}");
        }

        if (count($candidatos) > self::LISTADO) {
            $this->line('  … y '.(count($candidatos) - self::LISTADO).' más.');
        }
    }

    /** @param list<array{id: int, ruta: string, motivo: string}> $casos */
    private function listar(string $titulo, array $casos): void
    {
        if ($casos === []) {
            return;
        }

        $this->line('');
        $this->line($titulo.' ('.count($casos).'):');

        foreach (array_slice($casos, 0, self::LISTADO) as $caso) {
            $this->line("  #{$caso['id']} {$caso['ruta']} — {$caso['motivo']}");
        }

        if (count($casos) > self::LISTADO) {
            $this->line('  … y '.(count($casos) - self::LISTADO).' más.');
        }
    }

    /** @param list<array{ruta: string, motivo: string}> $huerfanos */
    private function listarHuerfanos(array $huerfanos): void
    {
        if ($huerfanos === []) {
            return;
        }

        $this->line('');
        $this->line('Archivos sin fila (no se mueven; no se inventan series):');

        foreach (array_slice($huerfanos, 0, self::LISTADO) as $huerfano) {
            $this->line("  {$huerfano['ruta']} — {$huerfano['motivo']}");
        }

        if (count($huerfanos) > self::LISTADO) {
            $this->line('  … y '.(count($huerfanos) - self::LISTADO).' más.');
        }

        $this->line('Opciones, ninguna se ejecuta desde este comando:');
        $this->line('  1) restituir las filas desde el respaldo de la base y volver a correr el comando;');
        $this->line('  2) registrar a mano las filas que importen (serie, período y establecimiento conocidos);');
        $this->line('  3) dejar los archivos donde están hasta que exista esa información.');
    }
}
