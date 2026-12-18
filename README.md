# CargaREM — Portal M7

Documentación técnica de **Cargas REM** (el sistema que existe hoy) y especificación del **Portal M7**: el módulo web de envío mensual de estadísticas REM por establecimiento.

> **Estado (2026-12-18):** stack de trabajo **Laravel 13.48.0 sobre PHP 8.6.0** (Composer exige `^8.3`), con **Tailwind CSS 4.3.5**, **Vite 6.4.6**, **PHPUnit 12.5.50** y **Larastan 3.16.0** (nivel 5, con baseline). El portal corre en [`portal/`](portal/), migra contra `cargas_rem` y su suite pasa en local **670 tests y 2426 aserciones** (con fixtures de paridad; medido el 2026-12-18 tras H5). En CI, sin esos fixtures, la proyección es **670 tests, 2419 aserciones y 4 omitidos** (2426 − 7 aserciones de paridad), pendiente de confirmar en el primer run tras publicar H5, con PHP 8.6 (setup-php resolvió 8.6.1 al 2026-12-18) y MySQL 8. El login es propio (`LoginController`); **Fortify se retiró**. **Producción está pendiente de confirmar con TI** y el código nuevo no está desplegado: ver [Despliegue pendiente](#despliegue-pendiente) y [`portal/SECURITY.md`](portal/SECURITY.md).

---

## Contexto

**Cargas REM** es la aplicación de escritorio que la Unidad de Estadísticas usa hoy: WinForms, .NET Framework 4.8, x86. Carga, valida y consolida archivos Excel mensuales del REM en bases Access por Servicio de Salud, genera el archivo de envío MINSAL y sincroniza catálogos contra los servicios web del MINSAL.

Hoy los establecimientos envían sus archivos por correo y la Unidad los revisa y carga a mano. El **Portal M7** propone un portal donde cada encargado sube sus archivos, recibe validación inmediata y sigue el estado de su envío, con revisión y aprobación por la Unidad.

El portal **no reemplaza** a Cargas REM: recibe, valida, ordena la revisión y aprueba la estadística mensual. La generación del archivo MINSAL y la integración automática quedan fuera del MVP. La especificación vigente es [`specs/MVP_V3.md`](specs/MVP_V3.md).

---

## Mapa del repositorio

| Ruta | Qué contiene |
|---|---|
| [`portal/`](portal/) | **La aplicación.** Laravel **13.48.0** sobre PHP **8.6.0** (Composer exige `^8.3`). MariaDB **13.1.2** en local; MySQL 8 en CI; producción por confirmar. Login propio con `LoginController`. UI en **Tailwind CSS 4.3.5** con componentes Blade propios, compilada con **Vite 6.4.6** a `public/build/` (C-019) |
| [`portal/SECURITY.md`](portal/SECURITY.md) | **Estado de seguridad (2026-12-18):** Fortify retirado, stack nuevo, SEC-01/SEC-02/SEC-03/SEC-07/M9 cerrados en código, migraciones H2 aplicadas en local y pendientes de producción (SEC-05, SEC-04, SEC-06, SEC-03b). Incluye el registro fechado de diciembre de 2026 |
| [`specs/`](specs/) | **La especificación vigente:** [`MVP_V3.md`](specs/MVP_V3.md) (alcance v3.0, 26-11-2026) y su checklist [`V3_TAREAS.md`](specs/V3_TAREAS.md). La v2 y los cortes anteriores quedan en [`specs/`](specs/) y [`specs/_historico/`](specs/_historico/) para trazabilidad |
| [`02-DOCS/wiki/`](02-DOCS/wiki/) | Wiki del proyecto: [`sdd/constitution.md`](02-DOCS/wiki/sdd/constitution.md) (Constitución **v7.0.0**, 33 principios), [`sdd/decisions.md`](02-DOCS/wiki/sdd/decisions.md) (registro append-only de decisiones, con C-021), `stack/` (entorno local y documentos históricos de stack), `dominio/` (pipeline V0–V11). Puerta de entrada: [`index.md`](02-DOCS/wiki/index.md) |
| [`informe.md`](informe.md) | Informe técnico completo de Cargas REM: arquitectura, módulos M1–M6, reglas de negocio, flujos, §2.10 del módulo de envío, pendientes P1–P13 |
| [`backup_documentacion/`](backup_documentacion/) | Documentación profundizada por módulo (M1–M7). El diseño funcional y técnico del portal está en [`MODULO_M7_PROFUNDIZADO.md`](backup_documentacion/MODULO_M7_PROFUNDIZADO.md) (81 KB) |
| [`docs/`](docs/) | 7 diagramas SVG por módulo, [`FLUJO_DATOS_INTEGRAL_SISTEMA.md`](docs/FLUJO_DATOS_INTEGRAL_SISTEMA.md), `manual/` (guías por rol y mapa del sistema), `validacion/` (catálogo `ENV-###`, paridad de cabecera, política de severidad), [`datos/`](docs/datos/fuentes-datos-mdb.md) (inventario de las bases Access) y [`seguridad/`](docs/seguridad/dependencias-eol.md) (documento **histórico** sobre los avisos del canon PHP 7.4, resuelto con C-015; el estado vigente está en [`portal/SECURITY.md`](portal/SECURITY.md)) |
| [`Flujos/`](Flujos/) | 8 infografías PNG de los flujos principales |
| [`REVIEW.md`](REVIEW.md) | Qué mira el revisor: 13 fallos graves, rutas que no se revisan, tope de nits y rutas que exigen decisión humana |
| [`tests/Parity/fixtures/`](tests/Parity/fixtures/) | Estructura para los *golden files* de paridad. La matriz RBAC (20 permisos × 3 roles) es un *fixture* del portal: [`portal/tests/Fixtures/rbac-matrix.json`](portal/tests/Fixtures/rbac-matrix.json) |
| [`01-TOOLS/`](01-TOOLS/) | Herramientas de máquina. Incluye [`rem-export`](01-TOOLS/rem-export/README.md), el exportador de catálogos `.mdb → CSV`; y una plantilla para credenciales (`.env` local, fuera de git) |
| [`AGENTS.md`](AGENTS.md) · `.rsc/` · `.dsh/` · `.opencode/` | Harness de trabajo del agente (rsc 4.1.9) |

---

## Módulos documentados

**M1–M6** describen el sistema de escritorio que existe hoy. **M7** es el portal nuevo.

| Módulo | Documento | Alcance | Diagrama |
|---|---|---|---|
| **M1** Arranque y Configuración | [`MODULO_M1_PROFUNDIZADO.md`](backup_documentacion/MODULO_M1_PROFUNDIZADO.md) | Shell principal, splash, selección de Servicio de Salud, actualización inicial | [SVG](docs/M1_DIAGRAMA_ARQUITECTURA.svg) |
| **M2** Carga de Datos | [`MODULO_M2_PROFUNDIZADO.md`](backup_documentacion/MODULO_M2_PROFUNDIZADO.md) | Motor de validación `CargaExcel`, carga individual y por carpeta, web services | [SVG](docs/M2_DIAGRAMA_CARGA.svg) |
| **M3** Errores y Control de Carga | [`MODULO_M3_PROFUNDIZADO.md`](backup_documentacion/MODULO_M3_PROFUNDIZADO.md) | Registro y consulta de errores, hoja de control con cálculo de puntos | [SVG](docs/M3_DIAGRAMA_ERRORES.svg) |
| **M4** Consulta e Informes | [`MODULO_M4_PROFUNDIZADO.md`](backup_documentacion/MODULO_M4_PROFUNDIZADO.md) | Matriz mensual, duplicidad, búsqueda por prestación, comparativos, informe INF1 | [SVG](docs/M4_DIAGRAMA_CONSULTAS.svg) |
| **M5** Mantenimiento y Exportación | [`MODULO_M5_PROFUNDIZADO.md`](backup_documentacion/MODULO_M5_PROFUNDIZADO.md) | Borrado selectivo, compactación de Access, exportación DBF y archivo MINSAL | [SVG](docs/M5_DIAGRAMA_MANTENIMIENTO.svg) |
| **M6** Sincronización y Actualización | [`MODULO_M6_PROFUNDIZADO.md`](backup_documentacion/MODULO_M6_PROFUNDIZADO.md) | Actualización de catálogos y versiones contra los web services del MINSAL | [SVG](docs/M6_DIAGRAMA_SYNCHRONIZATION.svg) |
| **M7** Envío por Establecimiento | [`MODULO_M7_PROFUNDIZADO.md`](backup_documentacion/MODULO_M7_PROFUNDIZADO.md) | **Portal nuevo:** carga, validación, revisión, aprobación y paquete de carga | [SVG](docs/M7_DIAGRAMA_ENVIO.svg) |

---

## Stack de trabajo — canon vigente (C-021, 2026-12-18; UI enmendada por C-019)

| Capa | Tecnología |
|---|---|
| Lenguaje | PHP **8.6.0** de trabajo; Composer exige `^8.3` (`portal/composer.json`) |
| Framework | Laravel **13.48.0** |
| Base de datos | **MariaDB 13.1.2** en local; **MySQL 8** en CI (GitHub Actions); base `cargas_rem`, `utf8mb4`. **Producción pendiente de confirmar con TI** |
| Autenticación | Login y logout propios con `LoginController`; **Fortify retirado** (sin passkeys ni WebAuthn) |
| UI | **Tailwind CSS 4.3.5 + componentes Blade propios** (C-019), iconos Lucide, Inter self-hosted. **Vite 6.4.6** compila en local; `portal/public/build/` se publica como artefacto. El despliegue está pensado para producción sin Node (**pendiente de confirmar el servidor con TI**) |
| JS | Vanilla + ApexCharts diferido en 2 pantallas |
| Pruebas y análisis | PHPUnit **12.5.50**; Larastan **3.16.0** (PHPStan 2.4.0) nivel 5 con baseline. En local, con fixtures de paridad: **670 tests y 2426 aserciones**. En CI, sin fixtures: proyección **670 tests, 2419 aserciones y 4 omitidos** (`ParidadValidadorTest`; 2426 − 7 aserciones de paridad), pendiente de confirmar en el primer run tras publicar H5 |

**Por qué este stack (C-021):** el plan de mejora aprobado actualizó el portal a Laravel 13.48.0, que exige PHP `^8.3`; el entorno de trabajo corre PHP 8.6.0 y el CI prueba con PHP 8.6 (setup-php resolvió 8.6.1 al 2026-12-18) y MySQL 8. Fortify no ofrece soporte para Laravel 13 y se sustituyó por login propio con `LoginController`. Decisión completa en [`sdd/decisions.md`](02-DOCS/wiki/sdd/decisions.md) (C-021) y canon en la [Constitución v7.0.0](02-DOCS/wiki/sdd/constitution.md).

**Historia (no vigente):** la decisión original C-015 eligió Laravel 12.72 sobre PHP 8.2; TI confirmó PHP 8.2 el 12-nov-2026 para ese canon. Quedó superada por C-021. El prototipo y la solicitud a TI se conservan como documentos históricos: [`prototipo-laravel-12.md`](docs/stack/prototipo-laravel-12.md) y [`solicitud-php-82-ti.md`](docs/infra/solicitud-php-82-ti.md).

**Por qué Tailwind y no AdminLTE:** la Constitución enmendó la capa de UI (C-019). El portal ya compilaba Tailwind v4 en cada build sin que ningún layout lo cargara, y arrastraba tres juegos de assets de AdminLTE y una dependencia de DataTables con cero usos. Los assets de AdminLTE se retiraron en la Fase 6 del rediseño.

Restricciones del servidor documentadas en la evidencia histórica (pendientes de reconfirmar con TI para el stack nuevo): `upload_max_filesize=2M`, `post_max_size=8M`, sin `pdo_sqlite`/`opcache`/`bcmath`, acceso por FTP y sin SSH confirmado. Detalle histórico en [`stack/restricciones-servidor.md`](02-DOCS/wiki/stack/restricciones-servidor.md).

---

## Estado del proyecto

El alcance está cerrado en [`specs/MVP_V3.md`](specs/MVP_V3.md) (v3.0, 26-11-2026) y el portal está construido sobre ese corte:

| Módulo | Qué hay | Estado |
|---|---|---|
| **MOD-01** Identidad y usuarios | Login propio (`LoginController`, sin Fortify), logout, cuenta propia, 3 roles, permisos, alta de usuarios y restablecimiento de contraseña por el administrador | ✅ |
| **MOD-02** Catálogos | Servicios, establecimientos, series, períodos, matriz establecimiento-serie, plantillas, diccionario sembrado, calendario de plazos y feriados | ✅ |
| **MOD-03** Envíos y archivos | Crear envío, subir, versionar, revalidar, descargar original y reporte | ✅ |
| **MOD-04** Validación | V0–V11 (sin V8) con hallazgos y severidad | ✅ (paridad con *golden files* pendiente de insumos) |
| **MOD-05** Estados | `recibido → validado / con_errores → en_revision → observado / aprobado` | ✅ |
| **MOD-06** Revisión | Bandeja con filtros, observaciones por serie, aprobación completa | ✅ |
| **MOD-07** Completitud | Matriz con semáforo, totales y atraso | ✅ |
| **MOD-08** Auditoría | Append-only en tabla, servicios y observers; sin pantalla de consulta | ✅ |
| **MOD-09** Notificaciones | Aviso en base de datos + campana en la cabecera | ✅ |
| **MOD-11** Seguridad | Cabeceras, CSRF, rate limit, health check, logs, validación real de archivo | ✅ |

Fuera del corte: paquete ZIP y confirmación de carga (v3), correo de aviso, snapshots de catálogo, excepciones V8, exportación y drill-down de completitud, panel por rol y UI de auditoría (v2.1), 2FA y rol `consulta` (v2.1), multi-servicio (v3). El detalle está en [`docs/reestructuracion/matriz-funcionalidades.md`](docs/reestructuracion/matriz-funcionalidades.md).

### Lo que espera a personas

1. **Paridad con *golden files*:** archivos Excel reales anonimizados y su salida del ValidadorRem. La estructura existe en [`tests/Parity/fixtures/`](tests/Parity/fixtures/README.md); la comparación está armada: `php artisan rem:paridad`.
2. **Decisiones de alcance:** no quedan abiertas en este bloque. D5 (series obligatorias) y D6 (tratamiento de SAX) quedaron cerradas el 2026-11-26 (D-038, D-045 y D-006); identidad (D-030) y plazo (D-029) también están resueltas. El detalle está en [`specs/MVP_V3.md`](specs/MVP_V3.md) §11 y en [`sdd/decisions.md`](02-DOCS/wiki/sdd/decisions.md).
3. **UAT formal** del flujo encargado → revisor: [`docs/uat/guion-uat.md`](docs/uat/guion-uat.md).
4. **Despliegue del código nuevo en producción:** pendiente de confirmación de TI y de ejecutar las migraciones de H2 (ver abajo).

---

## Despliegue pendiente

El stack de trabajo está probado en local y en CI; **producción sigue pendiente de confirmar con TI y de desplegar el código nuevo (H0–H2)**. Al activarlo:

1. **Ejecutar las dos migraciones nuevas de H2**, idealmente con la aplicación en mantenimiento:
   - `2026_12_18_000000_add_session_version_to_users_table`
   - `2026_12_18_000001_rota_remember_token_legados`

   En local están aplicadas con respaldo previo; **en producción están pendientes**. La rotación de `remember_token` invalida las cookies persistentes («recordarme») y obliga a los usuarios afectados a iniciar sesión una vez. Procedimiento e inventario: [`docs/manual/manual-operacion.md`](docs/manual/manual-operacion.md).
2. **Remediar las 8 cuentas demo activas en local** que conservan la contraseña antigua conocida. H2 ya no fija ni restablece contraseñas al sembrar: una persona debe cambiarlas por una clave propia o desactivar las cuentas que no se usen. Para volver a sembrar en local, defina `REM_DEMO_PASSWORD` en `portal/.env`; sin ella, la siembra demo falla y no crea usuarios.
3. **Cerrar los pendientes de seguridad de producción:** SEC-05 (`APP_KEY` de producción; ver [`docs/seguridad/rotar-app-key-produccion.md`](docs/seguridad/rotar-app-key-produccion.md)), SEC-04 y SEC-06. SEC-03b sigue pendiente. Lo cerrado en código (SEC-01, SEC-02, SEC-03, SEC-07 y M9) y el detalle están en [`portal/SECURITY.md`](portal/SECURITY.md).

---

## Entorno de referencia

El trabajo se hace en local y se contrasta en el CI; el traslado a producción está pendiente de confirmar con TI.

| Entorno | Dónde | Stack |
|---|---|---|
| **Trabajo local** | `C:\xampp` (Windows) | PHP **8.6.0** · MariaDB **13.1.2** · Apache 2.4.58 · Laravel **13.48.0** (verificado el 2026-12-18) |
| **CI** | GitHub Actions (`.github/workflows/ci.yml`) | PHP **8.6** (setup-php resolvió **8.6.1** al 2026-12-18) · MySQL **8** (servicio `mysql:8`) · suite sin fixtures de paridad, Larastan, build de Vite y humo web |
| **Producción** | `estadisticas.ssosorno.cl` (servidor documentado históricamente como Ubuntu 20.04) | **Por confirmar con TI.** No se afirma versión de PHP, base de datos ni framework en producción; el código nuevo (Laravel 13.48, PHP `^8.3`) no está desplegado |

Los límites locales, el `php.ini` compartido entre proyectos y las diferencias con CI y con el servidor documentado están en [`stack/entorno-local.md`](02-DOCS/wiki/stack/entorno-local.md) (actualizado el 2026-12-18).

- Acceso al servidor: solo FTP con TLS, según la evidencia documentada (pendiente de reconfirmar).
- Publicación prevista: `https://estadisticas.ssosorno.cl/`.
- La paridad numérica se contrasta contra MySQL 8 en CI; producción está pendiente de confirmar y no se da por validada contra MariaDB local.

---

## Cómo se trabaja aquí

- **Ramas:** `main` está protegida y cerrada para el agente. El código entra por `feature/*` con pull request.
- **Reglas de la casa:** [Constitución v7.0.0](02-DOCS/wiki/sdd/constitution.md), 33 principios. Manda sobre cualquier otro documento, incluido este README.
- **Qué se aprueba:** [REVIEW.md](REVIEW.md).
- **Decisiones:** toda decisión significativa se agrega a [`sdd/decisions.md`](02-DOCS/wiki/sdd/decisions.md). Es append-only: no se borra ni se reescribe una entrada.
- **Documentos canónicos:** `informe.md` y `MODULO_M7_PROFUNDIZADO.md` son la fuente del sistema de escritorio y del diseño del portal. `stack_modulo_envio.md` es una **propuesta superada** (C-015). La wiki enlaza y sintetiza; no duplica. Qué documento manda para cada tema: [`02-DOCS/wiki/index.md`](02-DOCS/wiki/index.md).

---

## Convenciones de la documentación

| Símbolo | Significado |
|---|---|
| ✅ | Confirmado en el sistema o en la documentación |
| 🟡 | Decisión propuesta o pendiente de validación |
| ❓ | Pendiente de definición por negocio o TI |

**Idioma:** tablas, columnas, estados y textos de interfaz en español; clases, métodos y variables en inglés.

---

## Datos sensibles

Este repositorio **no debe contener** datos reales de establecimientos, bases de datos (`.mdb`, `.sql`), credenciales ni archivos `.env`. Los datos REM son confidenciales (Ley 21.719). Revisa cada commit antes de subirlo.

## Resumen de entrega

Para quien toma el proyecto: [docs/entrega/estado-del-proyecto.md](docs/entrega/estado-del-proyecto.md).

## Trabajar en otra máquina

El repositorio lleva el código, los tests y la documentación. **No lleva datos
reales ni configuración local**: eso viaja aparte (principio 22).

### Lo que hay que llevar aparte

| Qué | Dónde | Tamaño |
|---|---|---|
| Catálogo del Minsal (CSV) | `C:\xampp\_snapshot_m7\` | 22 MB |
| Archivos REM de prueba | `portal\archivos\` | 8 MB |
| Configuración | `portal\.env` | 1 KB |
| Respaldo de la base (opcional) | un `.sql` de `01-TOOLS/backup/` | 54 MB |

El catálogo se puede regenerar con `01-TOOLS\rem-export\export-mdb.ps1` si hay
acceso al Access del Minsal. El respaldo se genera con
`01-TOOLS\backup\respaldo.ps1`.

### Puesta en marcha

**1. Traer el código**

```bat
cd C:\xampp\htdocs\www
git clone https://github.com/rogarces85/CargaREM.git Cargas
cd Cargas\portal
```

**2. Copiar los datos**

```bat
:: el catálogo
xcopy RUTA\catalogo\* C:\xampp\_snapshot_m7\ /E /I /Y

:: los archivos de prueba
xcopy RUTA\archivos\* C:\xampp\htdocs\www\Cargas\portal\archivos\ /E /I /Y

:: la configuración
copy RUTA\configuracion\.env C:\xampp\htdocs\www\Cargas\portal\.env
```

**3. Instalar y crear la base**

Requisitos: PHP **`^8.3`** (versión de trabajo **8.6.0**; `php -v` debe mostrar 8.3 o superior), Composer 2.x y MariaDB **13.1.2** en local (el CI usa MySQL 8; producción por confirmar). `portal\.env` es local y no se versiona: copie `portal\.env.example` si aún no existe.

```bat
composer install

C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE IF NOT EXISTS cargas_rem CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

set REM_CATALOGO_DIR=C:\xampp\_snapshot_m7
php artisan migrate --seed
```

Antes de sembrar, defina `REM_DEMO_PASSWORD` en `portal\.env` local (o en el
entorno) con una contraseña local propia. No hay contraseña por defecto ni fija
en el repositorio: si la variable falta o está vacía, `L1MinimumSeeder` y
`EquipoRemSeeder` fallan con una excepción clara y no crean usuarios. `iniciar.bat`
también la exige antes de sembrar y no imprime su valor. La plantilla
[`portal/.env.example`](portal/.env.example) deja `REM_DEMO_PASSWORD=` vacía.

`migrate --seed` crea los usuarios y permisos, el Servicio Osorno `23` y, si
`REM_CATALOGO_DIR` apunta a la exportación, siembra el catálogo de validación
(series, establecimientos, plantillas, hojas y diccionario). Los usuarios demo
de `L1MinimumSeeder` solo se crean en `local` o `testing`; fuera de esos
entornos la siembra no crea cuentas.

**4. Restaurar el respaldo (alternativa al paso 3, más rápido)**

Si se trae el `.sql`, en vez de sembrar:

```bat
C:\xampp\mysql\bin\mysql.exe -u root cargas_rem < RUTA\db_AAAA-MM-DD_HHMM.sql
tar -xzf RUTA\storage_AAAA-MM-DD_HHMM.tar.gz -C portal\storage\app\private
php artisan migrate --force
```

**5. Arrancar**

```bat
cd C:\xampp\htdocs\www\Cargas
iniciar.bat
```

Abre `http://127.0.0.1:8000/login`. Usuarios de desarrollo, creados por el
seeder en local/testing: `admin@ssosorno.cl`, `revisor@ssosorno.cl`,
`encargado.hospital@ssosorno.cl` y `encargado.postas@ssosorno.cl`. Su contraseña
es la que usted defina en `REM_DEMO_PASSWORD`; el repositorio no publica
ninguna y no existe un valor por defecto. Una cuenta ya existente no se
modifica al volver a sembrar: las cuentas demo creadas antes de H2 conservan la
contraseña antigua hasta que una persona las remedie (ver [Despliegue pendiente](#despliegue-pendiente)).

**6. Comprobar**

```bat
php artisan test
```

En local, con los fixtures de paridad disponibles, deben pasar **670 tests y 2426 aserciones** (PHPUnit 12.5.50): los 4 tests de `ParidadValidadorTest` aportan 7 aserciones y aquí no se omiten. En CI, sin esos fixtures, se esperan **670 tests, 2419 aserciones y 4 omitidos** (proyección: 2426 − 7 aserciones de paridad; pendiente de confirmar en el primer run del CI tras publicar H5). La suite usa su propia base (`cargas_rem_test`) y no toca los datos de trabajo.

---

## Cómo se ejecuta

Guía paso a paso, incluido cómo probar archivos REM reales:
[`docs/operacion/como-probar.md`](docs/operacion/como-probar.md).

O más rápido: doble clic en **`iniciar.bat`**, que verifica PHP, crea la base, migra, siembra, carga el catálogo si hace falta y abre el navegador. Para probar archivos: **`probar-archivos.bat`**.

Resumen manual: `composer install` → `.env` con `REM_CATALOGO_DIR` → `php artisan migrate --seed` → `iniciar.bat` (sirve por `http://127.0.0.1:8000`) o entrar por `http://localhost/Cargas/portal/public/login` si se usa el Apache de XAMPP.

**La UI compilada viaja en `portal/public/build/`.** El despliegue está pensado para producción sin Node (**pendiente de confirmar el servidor con TI**): si se cambia una vista, una clase de Tailwind o un icono, hay que compilar en local con `npm run build` y subir el resultado. Sin ese paso el despliegue sirve la interfaz anterior.
