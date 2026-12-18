---
type: stack
title: Entorno local de desarrollo (verificado)
description: Qué hay instalado en el XAMPP local del equipo, stack de trabajo frente a CI y producción, y qué diferencias pueden hacer que algo funcione en local y falle en otro entorno.
tags: [stack, entorno, local, xampp, php, mariadb, dos-fases]
timestamp: 2026-12-18T12:00:00Z
topic: stack
---

# Entorno local de desarrollo

> **Actualizado el 2026-12-18** con el stack de trabajo verificado en `C:\xampp`. La verificación original (2026-11-11: PHP 8.2.12, MariaDB 10.4.32, Laravel 12.72) es **histórica**. Si algo no se pudo verificar, dice «sin confirmar».

---

## 1. Estrategia y alcance

El portal se desarrolla y prueba en local; el código nuevo se traslada al servidor Linux cuando TI confirme el stack. El CI de GitHub Actions corre la suite contra **MySQL 8** con **PHP 8.6** (setup-php resolvió **8.6.1** al 2026-12-18).

| Entorno | Dónde | Stack | Qué se prueba |
|---|---|---|---|
| **Trabajo local** | `C:\xampp` (Windows) | PHP **8.6.0** · MariaDB **13.1.2** · Apache **2.4.58** · Laravel **13.48.0** (verificado el 2026-12-18) | Desarrollo, flujo completo y suite local |
| **CI** | GitHub Actions (`.github/workflows/ci.yml`) | PHP **8.6** (setup-php resolvió **8.6.1** al 2026-12-18) · MySQL **8** (servicio `mysql:8`) | Larastan/PHPStan, suite sin fixtures de paridad (proyección tras H5: 670 tests, 2419 aserciones, 4 omitidos; pendiente de confirmar en el primer run), build de Vite y humo web |
| **Producción** | `estadisticas.ssosorno.cl` | **Pendiente de confirmar con TI.** No se afirma versión de PHP, framework ni base de datos | Paridad y operación real, cuando TI confirme y se despliegue |

**Por qué se trabaja así:** en local se itera en segundos y sin riesgo; el CI aporta la referencia automatizada contra MySQL 8. Producción está pendiente de confirmación: no se asume que corra PHP 8.6 ni Laravel 13. La confirmación de PHP 8.2 del 12-nov-2026 perteneció al canon anterior (C-015) y no cubre el stack nuevo.

> El canon vigente es la [Constitución v7.0.0](../sdd/constitution.md) (C-021, 2026-12-18): Laravel 13.48.0, PHP 8.6.0 de trabajo con mínimo `^8.3` en Composer, MariaDB 13.1.2 en local, MySQL 8 en CI, Tailwind CSS 4.3.5, Vite 6.4.6, PHPUnit 12.5.50 y Larastan 3.16.0 (nivel 5 con baseline). El login es propio con `LoginController`; **Fortify está retirado** y no hay passkeys ni WebAuthn.

---

## 2. Qué hay instalado (verificado el 2026-12-18)

| Componente | Versión real | Nota |
|---|---|---|
| XAMPP | PHP 8.6.0 · Apache 2.4.58 · MariaDB 13.1.2 | ✅ entorno de trabajo |
| PHP | **8.6.0** (CLI, ZTS, Visual C++ 2026, x64) | ✅ Composer exige `^8.3` |
| Apache | 2.4.58 (Win64) | ✅ sirve el portal en local |
| Base de datos | **MariaDB 13.1.2** | Motor local; el CI usa MySQL 8 |
| Composer | 2.9.7 | ✅ |
| Node / npm | 26.13.0 / 11.19.1 | ✅ solo para construir assets; el despliegue está pensado para producción sin Node (pendiente de confirmar el servidor con TI) |
| Git | 2.51.1 | ✅ |

**Aplicación (según `portal/composer.lock`, `portal/package-lock.json` y `portal/phpstan.neon`):** Laravel 13.48.0, PHPUnit 12.5.50, Larastan 3.16.0 (PHPStan 2.4.0, nivel 5 con baseline), Tailwind CSS 4.3.5, Vite 6.4.6 y Laravel Vite Plugin 1.3.0. `laravel/fortify`, `laravel/passkeys` y `web-auth/*` no están instalados.

> ⚠️ **`php.ini` es compartido.** El archivo `C:\xampp\php\php.ini` lo usan todos los proyectos de XAMPP en `htdocs\www` (alrededor de 25, con requisitos distintos). No se cambia para el portal sin revisar el impacto en los demás. Además, CLI y Apache pueden mostrar valores efectivos distintos hasta reiniciar Apache como administrador: si una directiva no coincide, comprobar con qué SAPI y con qué archivo se está ejecutando (`php --ini`, `php -v`, `php -m`).

Extensiones de PHP **presentes** y relevantes (`php -m`): `pdo_mysql`, `pdo_sqlite`, `mysqli`, `mbstring`, `intl`, `gd`, `zip`, `fileinfo`, `curl`, `openssl`, `bcmath`, `dom`, `xml`, `SimpleXML`, `soap`, `iconv`, `exif` y `Zend OPcache`.

Extensiones **ausentes**: `sqlite3` (falta el driver suelto, no PDO), `xdebug`, `imagick`, `sodium`, `apcu`.

---

## 3. Límites de PHP: local contra producción

La columna local son valores efectivos de la CLI verificados el 2026-12-18. La columna de producción es la evidencia histórica del servidor y está **pendiente de reconfirmar con TI** para el stack nuevo; Apache en local puede aplicar valores distintos de los de la CLI.

| Directiva | Local (CLI) | Producción (histórico, por reconfirmar) | Efecto |
|---|---|---|---|
| `upload_max_filesize` | **256M** | **2M** | Local acepta archivos mucho más grandes |
| `post_max_size` | **256M** | 8M | Ídem |
| `memory_limit` | **2048M** | 1024M | Local es más permisivo: una validación puede pasar aquí y morir allá |
| `max_execution_time` | La CLI lo sobrescribe a `0`; el de Apache no se midió en esta actualización | 1000s | Reconfirmar en Apache antes de comparar |
| `max_file_uploads` | 20 | 20 | Igual |
| `display_errors` | `On` (1) | `On` (a corregir) | En producción debe quedar `Off` (Constitución, principio 20) |
| `date.timezone` | `Europe/Berlin` | sin confirmar | Laravel fija `America/Santiago` con `APP_TIMEZONE` en `config/app.php`; PHP queda desalineado fuera de Laravel |
| OPcache | `Zend OPcache` presente; `opcache.enable=1` y `opcache.enable_cli=0` (no habilitado para CLI). Efectividad en Apache sin medir | Sin confirmar | Solo rendimiento |

### La regla que importa

**El límite de 2 MB vive en el código, no en `php.ini`.**

Que en local haya 256 MB es útil: permite subir un archivo de 10 MB para comprobar que **el portal lo rechaza**. Si el límite se delegara a `php.ini`, ese archivo se aceptaría en local y se rechazaría en el servidor sin que nadie lo note hasta producción.

Implementación: `config('rem.archivos.max_kb') === 2048` se valida en el `FormRequest` y otra vez en el motor de validación (código `ENV-001`).

---

## 4. Base de datos: MariaDB 13.1.2 local contra MySQL 8 de CI

El motor local es **MariaDB 13.1.2**; el CI usa **MySQL 8**. Producción está pendiente de confirmar. Aunque ambos hablan el protocolo de MySQL, hay diferencias que pueden hacer que algo funcione en local y falle en CI o en el servidor:

| Diferencia | Local (verificado el 2026-12-18) | MySQL 8 en CI (comportamiento habitual en Linux) | Riesgo |
|---|---|---|---|
| **`sql_mode` global** | `NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION` | Incluye modo estricto por defecto | **Alto si se depende del servidor.** La aplicación fija seis modos en `config/database.php` (ver mitigación 1); no se deben quitar |
| **`lower_case_table_names`** | `1` (nombres insensibles a mayúsculas) | `0` (sensibles en Linux) | **Alto.** `CREATE TABLE Envios` funciona en local y falla en Linux |
| **Collation por defecto** | `utf8mb4_general_ci` | `utf8mb4_0900_ai_ci` | Medio. Cambia el orden de los `ORDER BY` y el resultado de comparaciones |
| **Tipo `JSON`** | Alias de `LONGTEXT` con `CHECK` | Tipo nativo | Medio. `JSON_EXTRACT` y los índices funcionales no son iguales |
| **`max_allowed_packet`** | **1 MB** (1.048.576 bytes) | Mayor por defecto | Medio. Una importación grande puede fallar solo en local |
| **Palabras reservadas** | Menos reservadas | `rank`, `groups`, `system`, `lead`, `lag` lo son | Alto. Una columna llamada `rank` pasa en local y rompe en MySQL 8 |

### Mitigaciones obligatorias

1. **Fijar el modo estricto en la conexión**, no confiar en el servidor: en `config/database.php`, `'modes' => ['ONLY_FULL_GROUP_BY', 'STRICT_TRANS_TABLES', 'NO_ZERO_IN_DATE', 'NO_ZERO_DATE', 'ERROR_FOR_DIVISION_BY_ZERO', 'NO_ENGINE_SUBSTITUTION']` (ya configurado).
2. **Tablas siempre en `snake_case` y en minúsculas.** Nunca un nombre con mayúsculas.
3. **Declarar `utf8mb4` explícito** en cada migración (`$table->charset = 'utf8mb4'`).
4. **No usar palabras reservadas de MySQL 8** como nombre de columna.
5. **Probar las migraciones contra MySQL 8 en el CI.** La suite corre allí con PHP 8.6 (setup-php resolvió 8.6.1 al 2026-12-18); una migración nueva debe pasar en ambos motores.

---

## 5. PHP del local contra el de producción

El código de trabajo exige **PHP `^8.3`** en `composer.json` y se ejecuta en **PHP 8.6.0**; producción está pendiente de confirmar. Hasta que TI lo confirme:

- **No asumir** que producción tenga PHP 8.6.0 ni ninguna versión concreta. Si TI confirma otra versión, primero se registra la decisión y se ajusta la restricción de Composer.
- **Usar el intérprete de trabajo:** `C:\xampp\php\php.exe` (8.6.0). La comprobación de versión de `iniciar.bat` usa `version_compare` de PHP contra `8.3.0`, no una comparación de cadenas.
- **La red de seguridad es la suite:** PHPUnit 12.5.50 y Larastan 3.16.0 (nivel 5, con baseline) corren en el CI con PHP 8.6 (setup-php resolvió 8.6.1 al 2026-12-18) y MySQL 8.
- **No se cambia `php.ini` para el portal:** es compartido por todos los proyectos de XAMPP (ver §2). Tampoco se cambia el binario de PHP global sin revisar el resto de proyectos.

---

## 6. Cómo se sirve el portal en local

| Dato verificado | Valor |
|---|---|
| `DocumentRoot` | `C:/xampp/htdocs/www` (no `htdocs`) |
| `AllowOverride` | `All` en el DocumentRoot → `.htaccess` funciona |
| `.htaccess` en la raíz de `www` | no existe |
| Vhosts personalizados | ninguno; todo se sirve por ruta |

Dos formas de levantar el portal, en orden de preferencia:

1. **`php artisan serve`** (puerto 8000). Es la recomendada para desarrollo: la raíz del sitio es `public/`, las rutas funcionan limpias y no hay que pelear con subdirectorios. No requiere tocar Apache.
2. **`http://localhost/Cargas/portal/public`**. Sirve para comprobar que la aplicación también funciona bajo Apache, que es como se sirve en local; el SAPI de producción está pendiente de confirmar.

En producción la publicación prevista es `https://estadisticas.ssosorno.cl/`, con el portal en su propio directorio y el DocumentRoot apuntando a `public/`, según el despliegue documentado.

---

## 7. Bases de datos

### Las dos bases heredadas: eliminadas

`cargasrem` y `cargasrem_test` tenían 41 tablas y 19 migraciones fechadas el 2026-10-26. No fueron creadas por el equipo y no se reconocen como parte del proyecto. El **2026-11-11** se respaldaron y se eliminaron.

```text
C:\xampp\_respaldo_bd\cargasrem-20261111-1227.sql        24,8 MB
C:\xampp\_respaldo_bd\cargasrem_test-20261111-1227.sql    0,1 MB
```

El respaldo vive **fuera del repositorio**: contiene datos y la Constitución (principio 22) prohíbe `.sql` con datos en git.

### Se parte de cero (C-012)

El portal usa una base nueva y vacía, con el esquema del módulo M7. Los catálogos no se heredan de la base borrada: se **reimportan desde las bases Access del sistema**, que son la fuente real y están actualizadas.

- Nombre: **`cargas_rem`** (y `cargas_rem_test` para la suite). Minúsculas y guion bajo, igual que `observaciones_rem`: en MySQL 8 sobre Linux los nombres de base distinguen mayúsculas.
- Origen de los datos: [`docs/datos/fuentes-datos-mdb.md`](../../../docs/datos/fuentes-datos-mdb.md).
- Ruta: `.mdb` → CSV (Windows, fase 1) → base de datos. El servidor Linux nunca abre un Access.

### Bases que siguen en la máquina

`rem_anexo`, `observaciones_rem`, `deudas`, `osorno_runners`, `osorno_runners_asistencia`, `runosorno`, `runcoach_dev`, `test`. Son de otros sistemas y no se tocan.

---

## 8. Puesta en marcha

- **PHP `^8.3`** (versión de trabajo 8.6.0) y Composer 2.x.
- Bases locales `cargas_rem` (trabajo) y `cargas_rem_test` (la suite la recrea).
- **`REM_DEMO_PASSWORD`** en `portal/.env` local para sembrar usuarios demo: no hay valor por defecto ni fijo en el repositorio y no se imprime. Si falta o está vacía, la siembra demo falla y no crea usuarios; una cuenta existente no se modifica al resembrar.
- **`iniciar.bat`** exige PHP 8.3 o superior y `REM_DEMO_PASSWORD` antes de sembrar; nunca imprime su valor.
- **Verificación:** en local, con fixtures de paridad, `php artisan test` debe dar **670 tests y 2426 aserciones** (los 4 tests de `ParidadValidadorTest` aportan 7 aserciones y no se omiten; medido el 2026-12-18 tras H5). En CI, sin esos fixtures, se esperan **670 tests, 2419 aserciones y 4 omitidos** (proyección: 2426 − 7 aserciones de paridad; pendiente de confirmar en el primer run del CI tras publicar H5).

Pasos detallados: [README de la raíz](../../../README.md) y [`docs/operacion/como-probar.md`](../../../docs/operacion/como-probar.md). El despliegue en producción está pendiente: ver [Despliegue pendiente](../../../README.md#despliegue-pendiente).

---

## 9. Cómo se verificó (2026-12-18)

```powershell
C:\xampp\php\php.exe -v                      # PHP 8.6.0 (CLI) ZTS Visual C++ 2026 x64
C:\xampp\php\php.exe -m                      # extensiones
C:\xampp\php\php.exe --ini                   # C:\xampp\php\php.ini (compartido)
C:\xampp\apache\bin\httpd.exe -v             # Apache 2.4.58
C:\xampp\mysql\bin\mysql.exe --version       # MariaDB 13.1.2
C:\xampp\mysql\bin\mysql.exe -u root -N -e "SELECT @@version, @@sql_mode, @@lower_case_table_names, @@max_allowed_packet, @@collation_server;"
composer --version                            # 2.9.7
node --version; npm --version; git --version  # 26.13.0; 11.19.1; 2.51.1
```

Los valores de `max_execution_time` y `max_input_time` que se leen por CLI (`0` y `-1`) **no** son necesariamente los del sitio web: la CLI de PHP los sobrescribe al arrancar. Los datos de la tabla §3 son los de la CLI; para Apache hay que medirlos en ese SAPI. La versión anterior de esta página (verificada el 2026-11-11) describía XAMPP 8.2.12 y MariaDB 10.4.32; queda en el historial de git.
