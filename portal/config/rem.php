<?php

/*
|--------------------------------------------------------------------------
| Configuración del dominio REM
|--------------------------------------------------------------------------
|
| Centraliza los números que la Constitución y el PLAN fijan como
| presupuesto. Si un valor cambia, se cambia aquí y se cita la decisión.
|
*/

return [

    /*
    | Contraseña de los usuarios demo (L1MinimumSeeder y EquipoRemSeeder).
    |
    | No tiene valor por defecto en el repositorio: se define en el .env
    | local con REM_DEMO_PASSWORD. Los seeders solo corren en local/testing y
    | fallan si la variable falta o está vacía. En producción no se siembran
    | cuentas demo.
    */
    'demo' => [
        'password' => env('REM_DEMO_PASSWORD'),
    ],

    /*
    | Archivos que el portal acepta.
    |
    | `max_kb` es una regla de negocio, no un reflejo de php.ini: el servidor
    | de producción tiene upload_max_filesize=2M y el local 256M. El límite
    | se valida en código para que ambos entornos se comporten igual.
    */
    'archivos' => [
        'max_kb' => (int) env('REM_MAX_ARCHIVO_KB', 2048),
        'extensiones' => ['xls', 'xlsx', 'xlsm'],
        'disco' => 'local',
        'ruta' => 'envios',
    ],

    /*
    | Presupuesto de validación (Constitución, principio 25).
    */
    'validacion' => [
        'timeout_segundos' => 90,
        'memoria_mb' => 512,
        'concurrentes' => 2,
        'espera_lock_segundos' => 10,
    ],

    /*
    | Servicio de Salud del MVP (D-022).
    |
    | El portal sirve a un solo Servicio. La importación de catálogos filtra
    | los establecimientos por este código MINSAL.
    */
    'servicio' => [
        'codigo' => env('REM_SERVICIO_CODIGO', '23'),
    ],

    /*
    | Año mínimo gestionable (RF-046).
    |
    | El Servicio solo se hace cargo de los envíos desde 2025: los períodos
    | anteriores no se gestionan en plantillas ni se aceptan al crear un
    | envío. Está en configuración y no clavado en el código para que el
    | límite se pueda mover sin tocar siete archivos.
    */
    'anio_minimo' => (int) env('REM_ANIO_MINIMO', 2025),

    /*
    | Catálogo de validación (T-F1-20).
    |
    | Directorio con los CSV que genera 01-TOOLS/rem-export. Lo lee
    | `CatalogoSeeder`: en v2.0 el catálogo se siembra, no se importa por ZIP.
    */
    'catalogo' => [
        'ruta' => env('REM_CATALOGO_DIR', database_path('data')),
    ],

];
