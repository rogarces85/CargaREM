# Manual de operación

Para quien mantiene el portal desplegado: instalación, respaldos, registros y
qué hacer cuando algo falla.

## Requisitos

| Pieza | Versión | Nota |
|---|---|---|
| PHP | **8.6.0** de trabajo; mínimo **`^8.3`** | Composer exige `^8.3`. **Producción pendiente de confirmar con TI**: la confirmación de PHP 8.2 del 12-nov-2026 fue para el canon anterior (C-015) |
| Base de datos | MariaDB **13.1.2** en local; MySQL **8** en CI | `utf8mb4`; el modo estricto se fija en `config/database.php`. Producción pendiente de confirmar |
| Apache | 2.4 (local 2.4.58) | `mod_php` o PHP-FPM; el SAPI de producción está por confirmar |
| Composer | 2.x | Solo para instalar; no queda en el servidor |
| Node (solo desarrollo) | Vite **6.4.6** y Tailwind CSS **4.3.5** | La UI se compila en local; el despliegue está pensado para producción sin Node (**pendiente de confirmar el servidor con TI**) |

Extensiones de PHP necesarias: `pdo_mysql`, `mbstring`, `fileinfo`, `zip`,
`gd` o `imagick` (para los reportes), `openssl`.

El stack de trabajo usa Laravel **13.48.0**, login propio con `LoginController`
(**Fortify retirado**), PHPUnit 12.5.50 y Larastan 3.16.0 (nivel 5, con baseline).
Canon vigente: [Constitución v7.0.0](../../02-DOCS/wiki/sdd/constitution.md) (C-021).

## Instalación desde cero

> **Antes de subir nada: compilar la interfaz.** El despliegue está pensado para
> producción sin Node (**pendiente de confirmar el servidor con TI**). La UI
> (Tailwind CSS v4 + componentes Blade) se compila en la máquina de desarrollo y
> el resultado viaja en `portal/public/build/`. Ver «La interfaz compilada».

```bash
cd /var/www/cargas/portal

composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate

# Editar .env: base, URL y REM_CATALOGO_DIR
php artisan migrate --force
php artisan db:seed --force          # roles, permisos, Servicio y catálogo si hay CSV

php artisan config:cache
php artisan route:cache
php artisan view:cache
```

### Despliegue pendiente del código nuevo (H2)

El código de trabajo (Laravel 13.48.0, login propio) **no está desplegado** y
producción está pendiente de confirmar con TI. Al activarlo, idealmente con la
aplicación en mantenimiento:

1. Ejecutar `php artisan migrate --force`. Sobre una instalación existente aplica
   las dos migraciones nuevas de H2:
   - `2026_12_18_000000_add_session_version_to_users_table`
   - `2026_12_18_000001_rota_remember_token_legados`

   En local están aplicadas con respaldo previo; en producción están pendientes.
2. La rotación de `remember_token` invalida las cookies persistentes («recordarme»):
   los usuarios afectados tendrán que iniciar sesión una vez.
3. La siembra en producción no crea usuarios demo. `REM_DEMO_PASSWORD` solo se usa
   en `local`/`testing`; si falta o está vacía, la siembra de usuarios demo falla y
   no crea cuentas. Define una contraseña local propia en `portal/.env` para resembrar.
4. Cerrar los pendientes de seguridad: **SEC-05** (`APP_KEY` de producción; ver
   [`docs/seguridad/rotar-app-key-produccion.md`](../seguridad/rotar-app-key-produccion.md)),
   **SEC-04**, **SEC-06** y **SEC-03b**. Lo cerrado en código y el detalle están en
   [`portal/SECURITY.md`](../../portal/SECURITY.md).

Remediación local pendiente: las **8 cuentas demo activas** en `cargas_rem` local
conservan la contraseña antigua conocida. Una persona debe cambiarlas o desactivarlas;
H2 no las modificó. El `.env` local no se modifica por documentar este procedimiento.

### La interfaz compilada

`portal/public/build/` **sí se versiona**. Es el artefacto de Vite y contiene el CSS
de Tailwind, el JavaScript y las fuentes Inter. Sin él, el portal responde sin
estilos.

| Cuándo | Qué hacer |
|---|---|
| Se cambió una vista, un componente, un icono o una clase de Tailwind | `npm run build` en local y subir `portal/public/build/` |
| Solo se cambió PHP, reglas o textos en controladores | Nada: el build no cambia |
| Se quiere comprobar antes de subir | `npm run check:contraste`: mide los pares de color y la paridad del tema oscuro |

`npm run build` vacía el directorio en cada corrida: subir el directorio completo,
no archivos sueltos.

### Variables que no pueden quedar mal

| Variable | Valor en producción |
|---|---|
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_URL` | `https://estadisticas.ssosorno.cl/cargas` |
| `DB_DATABASE` | `cargas_rem` |
| `MAIL_MAILER` | no se usa: el portal no envía correo |
| `REM_CATALOGO_DIR` | ruta a los CSV del Minsal para sembrar el catálogo |

## Despliegue por FTP

El servidor no tiene SSH confirmado, así que se sube por FTP:

1. Compilar la UI: `npm run build` (ver «La interfaz compilada»).
2. Comprimir el proyecto **sin** `vendor/`, `node_modules/`, `storage/logs/*`
   ni `.env`. **Con** `public/build/`.
3. Subir y descomprimir donde corresponda.
4. Subir el `.env` de producción por separado (nunca dentro del ZIP).
5. Ejecutar `php artisan migrate --force` desde el panel o por cron único (incluye las migraciones de H2; ver «Despliegue pendiente del código nuevo»).
6. Limpiar cachés: `php artisan optimize:clear` y volver a cachear.

## Comprobar que está sano

```bash
curl -s https://<servidor>/health
```

```json
{"status":"ok","checks":{"db":"ok","storage":"ok"},"hora":"..."}
```

Si responde 503, alguna comprobación falló. El detalle **no** se muestra al
público: está en el registro.

## Respaldos

Script: `01-TOOLS/backup/backup.sh` (Linux) o `respaldo.ps1` (Windows).

```bash
# Diario a las 2:15
15 2 * * * /var/www/cargas/01-TOOLS/backup/backup.sh >> /var/log/cargas-backup.log 2>&1
```

Deja `db_AAAA-MM-DD_HHMM.sql` y `storage_AAAA-MM-DD_HHMM.tar.gz`, y borra lo
que tenga más de 30 días.

### Restaurar

```bash
mysql -u root -e "CREATE DATABASE cargas_rem CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -u root cargas_rem < backup/db_2026-11-12_0215.sql
tar -xzf backup/storage_2026-11-12_0215.tar.gz -C portal/storage/app/private
php artisan migrate:status   # todas las migraciones deben figurar como Ran
```

**Probado:** restaurar el respaldo real tomó 21 s y dejó las tablas con sus
filas (el esquema v2.0 tiene 31 tablas).

## Registros

| Canal | Archivo | Qué guarda |
|---|---|---|
| `validacion` | `storage/logs/validacion-*.log` | Cada validación: envío, serie, códigos |
| `seguridad` | `storage/logs/seguridad-*.log` | Accesos fallidos, bloqueos |
| general | `storage/logs/laravel-*.log` | Errores y avisos del portal |

Rotan por día y se conservan 90 días. **No guardan contenido de celdas ni el
texto de las observaciones**: solo identificadores y códigos.

## Tareas programadas

| Tarea | Frecuencia | Efecto |
|---|---|---|
| Respaldo | diaria | Copia base y archivos |
| Feriados del año siguiente | anual, antes de enero | `rem:feriados:cargar` y revisar **Calendario de plazos** |
| `queue:work` | no aplica | El portal no usa colas |
| Tareas programadas de `routes/console.php` | si hay cron | Mantienen el calendario y limpian el Validador; **el portal funciona sin ellas** |

### Calendario de plazos

El plazo de cada período es el **quinto día hábil del mes siguiente** (D-029,
D-046). Los días no hábiles son sábados, domingos y los feriados de la tabla
`feriados`.

```bash
php artisan rem:calendario 2026              # muestra los doce plazos del año
php artisan rem:calendario 2026 --actualizar # crea los períodos y corrige fechas
php artisan rem:calendario 2026 --verificar  # falla (código 1) si hay desfase
php artisan rem:periodos:generar 2027        # crea los períodos del año
php artisan rem:periodos:generar --siguiente # año en curso y el siguiente
php artisan rem:feriados:cargar 2027         # carga los feriados verificados
```

**El calendario se genera solo:** el alta de un envío crea el período que falta
con su fecha calculada. Los comandos y las tareas programadas solo lo mantienen
al día; si el servidor no tiene cron, el portal funciona igual.

Si un año no tiene feriados cargados, el comando lo advierte y la pantalla
**Calendario de plazos** muestra el aviso: el plazo se calcula solo con fines de
semana y puede quedar 1 o 2 días más largo. Los feriados se cargan con
`rem:feriados:cargar` (2026 y 2027 verificados) o a mano en **Feriados**.

### Aperturas y Validador

```bash
php artisan rem:aperturas:cerrar   # marca como anuladas las ventanas vencidas
php artisan rem:validador:limpiar  # borra archivos del Validador con más de 90 días
```

Ninguno es necesario para que el sistema funcione: una apertura vencida ya no
habilita nada porque la fecha se comprueba en cada carga, y el archivo del
Validador solo ocupa disco.

## Problemas comunes

| Síntoma | Causa probable | Qué hacer |
|---|---|---|
| `/health` da 503 | Base caída o credenciales | Revisar `.env` y el servicio de MySQL |
| 500 en todas las páginas | `storage/` o `bootstrap/cache/` sin permiso de escritura | `chown -R www-data:www-data storage bootstrap/cache` |
| **El portal se ve sin estilos** | `public/build/` no se subió o quedó desactualizado | `npm run build` en local y subir el directorio completo |
| «La validación pide plantilla» | Catálogo no sembrado | `php artisan db:seed --class=CatalogoSeeder` con `REM_CATALOGO_DIR` |
| Una validación tarda ~35 s | Excel de 1,5 MB y 30 hojas | Es el comportamiento esperado; el límite es 90 s |
| «Hay 2 validaciones en curso» | Semáforo lleno | Reintentar; el límite protege la memoria |
| Un usuario olvidó su clave | No hay recuperación por correo | El administrador la restablece en **Usuarios** |
| El disco crece por el diccionario | La carga del catálogo reemplaza 185.526 filas | No se acumulan snapshots: `diccionario` es una sola tabla |

## Contactos

| Tema | Quién |
|---|---|
| Servidor, PHP, permisos | TI del Servicio de Salud |
| Catálogos del Minsal | Referente de Estadísticas |
| Uso del portal | Unidad de Estadísticas |

## Pendientes conocidos

| Tema | Riesgo |
|---|---|
| Paridad con el ValidadorRem sin verificar | El motor aplica las reglas documentadas, pero no está probado que coincida con el sistema anterior |
| Sin snapshot de catálogo por archivo | Revalidar usa el catálogo vigente; se conservan hallazgos, hash y `validado_en` |
| Producción pendiente de confirmar y desplegar | El stack de trabajo (Laravel 13.48.0, PHP 8.6.0) está probado en local y en CI, no en producción. Faltan las dos migraciones de H2 al activar el código nuevo |
| SEC-05: `APP_KEY` de producción | La clave de producción sigue pendiente de rotar y el historial de git de purgar. Procedimiento: [`docs/seguridad/rotar-app-key-produccion.md`](../seguridad/rotar-app-key-produccion.md) |
| SEC-04 y SEC-06 | Rate limit por email e IP y `.env` local si se despliega así: pendientes |
| SEC-03b: `style-src 'unsafe-inline'` | La CSP ya usa nonce por respuesta y no permite `unsafe-inline` en scripts (SEC-03 cerrado); quedan permitidos los estilos en línea |
| Cuentas demo locales con contraseña antigua | Las 8 cuentas activas en `cargas_rem` local no fueron modificadas por H2; hay que cambiarles la clave o desactivarlas |
