@echo off
setlocal enabledelayedexpansion
chcp 65001 >nul

rem =====================================================================
rem  Arranca el portal Cargas REM desde cero o donde quedó.
rem  Se puede ejecutar las veces que haga falta: no repite lo ya hecho.
rem =====================================================================

set "PROYECTO=%~dp0"
set "PORTAL=%PROYECTO%portal"
set "PHP=C:\xampp\php\php.exe"
set "MYSQL=C:\xampp\mysql\bin\mysql.exe"
set "DB=cargas_rem"
set "SNAPSHOT=%SNAPSHOT%"
if "%SNAPSHOT%"=="" set "SNAPSHOT=C:\xampp\_snapshot_m7"
set "URL=http://127.0.0.1:8000/login"
set "URL_APACHE=http://localhost/Cargas/portal/public"

echo.
echo  ============================================
echo   Cargas REM - arranque del portal
echo  ============================================
echo.

if not exist "%PORTAL%\artisan" (
    echo  [ERROR] No se encuentra %PORTAL%\artisan
    echo          Este archivo debe estar en la raiz del repositorio.
    goto :fin_error
)

rem --- PHP ------------------------------------------------------------
if not exist "%PHP%" (
    echo  [AVISO] No está en %PHP%. Se usará el PHP del PATH.
    set "PHP=php"
)

set "TMPV=%TEMP%\rem_version.txt"
"%PHP%" -r "echo PHP_VERSION;" > "%TMPV%" 2>nul
set "VERSION="
if exist "%TMPV%" set /p VERSION=<"%TMPV%"
if "%VERSION%"=="" (
    echo  [ERROR] No se pudo ejecutar PHP.
    goto :fin_error
)

echo  PHP ....... %VERSION%
rem  Minimo de Composer: ^8.3. Version de trabajo: 8.6.0.
rem  La comparacion usa version_compare de PHP, no el orden lexicografico de la cadena.
"%PHP%" -r "exit(version_compare(PHP_VERSION, '8.3.0', '>=') ? 0 : 1);"
if errorlevel 1 (
    echo  [ERROR] El portal necesita PHP 8.3 o superior ^(version de trabajo: 8.6.0^). Tiene %VERSION%.
    goto :fin_error
)

rem --- Base de datos: MariaDB 13.1.2 local, cliente mysql de XAMPP ---
if not exist "%MYSQL%" set "MYSQL=mysql"

"%MYSQL%" -u root -e "SELECT 1" >nul 2>&1
if errorlevel 1 (
    echo  [ERROR] No se pudo conectar a la base de datos. ¿Está encendido MariaDB en XAMPP?
    goto :fin_error
)

echo  Base de datos (MariaDB) ... conectada
echo.

cd /d "%PORTAL%"

rem --- Dependencias ---------------------------------------------------
if not exist "vendor\autoload.php" (
    echo  [1/6] Instalando dependencias de Composer...
    call composer install --no-interaction --quiet
    if errorlevel 1 (
        echo  [ERROR] Falló composer install.
        goto :fin_error
    )
) else (
    echo  [1/6] Dependencias ya instaladas.
)

rem --- Configuración --------------------------------------------------
if not exist ".env" (
    echo  [2/6] Creando .env desde .env.example...
    copy /y ".env.example" ".env" >nul
    "%PHP%" artisan key:generate --force --quiet
) else (
    echo  [2/6] .env ya existe.
)

rem --- Base de datos --------------------------------------------------
echo  [3/6] Asegurando la base %DB%...
"%MYSQL%" -u root -e "CREATE DATABASE IF NOT EXISTS %DB% CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;" 2>nul

echo  [4/6] Aplicando migraciones...
"%PHP%" artisan migrate --force --quiet
if errorlevel 1 (
    echo  [ERROR] Fallaron las migraciones. Revise la conexión en .env
    goto :fin_error
)

rem --- Datos mínimos --------------------------------------------------
set "TMPU=%TEMP%\rem_usuarios.txt"
"%MYSQL%" -u root -N -e "SELECT COUNT(*) FROM %DB%.users;" > "%TMPU%" 2>nul
set "USUARIOS="
if exist "%TMPU%" set /p USUARIOS=<"%TMPU%"

if "!USUARIOS!"=="0" (
    rem La siembra demo exige REM_DEMO_PASSWORD. Se acepta definida en el
    rem entorno o en el .env local; nunca se imprime su valor.
    set "CLAVE_DEMO_OK=0"
    if defined REM_DEMO_PASSWORD set "CLAVE_DEMO_OK=1"
    if "!CLAVE_DEMO_OK!"=="0" (
        findstr /b /r /c:"REM_DEMO_PASSWORD=." ".env" >nul 2>&1
        if not errorlevel 1 set "CLAVE_DEMO_OK=1"
    )
    if "!CLAVE_DEMO_OK!"=="0" (
        echo  [ERROR] Falta REM_DEMO_PASSWORD: defínala en portal\.env ^(o en el entorno^) antes de sembrar.
        echo          No se imprimirá su valor. La siembra no se ejecutó.
        goto :fin_error
    )

    echo  [5/6] Sembrando roles, permisos y datos mínimos...
    "%PHP%" artisan db:seed --force
    if errorlevel 1 (
        echo  [ERROR] Falló la siembra de datos mínimos. Revise el mensaje anterior.
        goto :fin_error
    )
) else (
    echo  [5/6] Datos mínimos ya cargados ^(!USUARIOS! usuarios^).
)

rem --- Catálogo -------------------------------------------------------
set "TMPS=%TEMP%\rem_diccionario.txt"
"%MYSQL%" -u root -N -e "SELECT COUNT(*) FROM %DB%.diccionario;" > "%TMPS%" 2>nul
set "FILAS="
if exist "%TMPS%" set /p FILAS=<"%TMPS%"

if "!FILAS!"=="0" (
    if exist "%SNAPSHOT%\series.csv" (
        echo  [6/6] Sembrando el catálogo desde %SNAPSHOT%...
        set "REM_CATALOGO_DIR=%SNAPSHOT%"
        "%PHP%" artisan db:seed --class=CatalogoSeeder --force
        if errorlevel 1 (
            echo  [ERROR] Falló la siembra del catálogo. Revise el mensaje anterior.
            goto :fin_error
        )
    ) else (
        echo  [6/6] Sin catálogo cargado y sin CSV en %SNAPSHOT%
        echo        El portal abre, pero no podrá validar archivos.
        echo        Para regenerarlo: 01-TOOLS\rem-export\export-mdb.ps1
    )
) else (
    echo  [6/6] Catálogo cargado ^(!FILAS! filas de diccionario^).
)

rem --- Servidor -------------------------------------------------------
echo.
echo  ============================================
echo   Listo. Abriendo el portal...
echo  ============================================
echo.

rem Si Apache ya sirve el portal, no hace falta levantar otro servidor.
set "SALUD="
for /f %%c in ('curl -s -o nul -m 5 -w "%%{http_code}" "%URL_APACHE%/health" 2^>nul') do set "SALUD=%%c"

if "!SALUD!"=="200" (
    echo   Apache ya esta sirviendo el portal.
    echo.
    echo   %URL_APACHE%/login
    echo.
    echo   Usuario: admin@ssosorno.cl
    echo   Clave:   la definida en REM_DEMO_PASSWORD ^(no se muestra^)
    echo.
    echo   No hay que dejar ninguna ventana abierta: Apache corre como servicio.
    echo.
    start "" "%URL_APACHE%/login"
    goto :fin
)

echo   Levantando el servidor de desarrollo...
echo.
echo   %URL%
echo.
echo   Usuario: admin@ssosorno.cl
echo   Clave:   la definida en REM_DEMO_PASSWORD ^(no se muestra^)
echo.
echo   IMPORTANTE: mientras use esta opcion, NO cierre esta ventana.
echo   Si la cierra, el servidor se detiene y la pagina deja de responder.
echo   Con Apache encendido no hace falta: ejecute iniciar.bat de nuevo.
echo.
echo   Para detener este servidor: Ctrl+C
echo.

start "" "%URL%"

"%PHP%" artisan serve --host=127.0.0.1 --port=8000

goto :fin

:fin_error
echo.
echo  El arranque se detuvo. Corrija lo indicado y vuelva a ejecutar.
echo.
endlocal
pause
exit /b 1

:fin
endlocal
pause
exit /b 0
