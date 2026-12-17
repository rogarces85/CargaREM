<?php

declare(strict_types=1);

/*
 * Bootstrap de PHPUnit.
 *
 * La suite se niega a arrancar si existe bootstrap/cache/config.php: la
 * configuración cacheada se lee antes que los <env force="true"> de
 * phpunit.xml, así que la suite podría apuntar a cargas_rem (la base real)
 * en lugar de cargas_rem_test. Mejor abortar que arriesgar datos.
 */

require dirname(__DIR__).'/vendor/autoload.php';

$configuracionCacheada = dirname(__DIR__).'/bootstrap/cache/config.php';

if (is_file($configuracionCacheada)) {
    fwrite(STDERR, PHP_EOL
        .'ERROR: existe bootstrap/cache/config.php.'.PHP_EOL
        .'La configuración cacheada ignora phpunit.xml y la suite podría escribir en la base real.'.PHP_EOL
        .'Ejecuta `php artisan config:clear` y vuelve a lanzar los tests.'.PHP_EOL.PHP_EOL);
    exit(1);
}
