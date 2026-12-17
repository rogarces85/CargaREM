# Rotar la `APP_KEY` en producción — guía operativa

**Proyecto:** Portal REM (Laravel 13)
**Motivo:** la `APP_KEY` quedó expuesta el 2026-12-04 en el commit `6955f03` (archivo `portal/.env.anterior`), que llegó a `origin/main`. La clave local ya se rotó el 2026-12-04 (commit `5e7a448`). **La de producción sigue pendiente.**
**Fecha de redacción:** 2026-12-09
**Este documento no ejecuta nada.** Es un procedimiento para que lo ejecute una persona con acceso al servidor.

> Regla de oro: **nunca escribas el valor de la clave en un chat, una captura, un ticket ni un commit.** Todo lo que sigue se comprueba con una huella (un hash), no con el valor.

---

## 1. Qué va a pasar

Al cambiar la clave, los usuarios que tengan una sesión abierta pierden esa sesión **una vez** y vuelven a entrar con su usuario y contraseña. Nada más.

- Las contraseñas **no** se invalidan: usan bcrypt, que no depende de la `APP_KEY`.
- Los datos en base de datos **no** se tocan: no hay ningún campo cifrado con esta clave.
- Los archivos Excel subidos **no** están cifrados.
- Lo único afectado son las cookies cifradas que Laravel usa para mantener la sesión.

---

## 2. Antes de tocar nada — checklist

Marca cada punto antes de seguir. Si alguno falla, para y resuélvelo.

- [ ] **Sabes la ruta exacta del `.env` de producción.** Es la carpeta donde está `artisan`. Compruébalo con `ls -l .env` desde ahí.
- [ ] **Existe una copia de seguridad del `.env`.** La crea el paso 1 del procedimiento, pero confirma que el archivo quedó creado y con tamaño parecido al original (`ls -l .env*`).
- [ ] **El sitio funciona AHORA.** Abre `/login` en el navegador y comprueba que responde. Si ya está roto, no es momento de rotar: no sabrás distinguir el fallo nuevo del viejo.
- [ ] **Sabes si la clave de producción es la misma que la del repositorio.** Ver abajo.
- [ ] **Sabes quién puede escribir el `.env`.** El comando `key:generate` **reescribe el archivo**; si el usuario del proceso no tiene permiso de escritura, el comando falla y no cambia nada.
- [ ] **Sabes si el despliegue usa `config:cache`.** Ver la nota del paso 5.

### Cómo comprobar si la clave de producción es la del repo (sin imprimir el valor)

Se compara una **huella**: los 12 primeros caracteres del SHA-256 de la clave. Es unidireccional: de la huella no se puede reconstruir la clave. Dos claves iguales dan la misma huella; dos claves distintas, huellas distintas en la práctica.

En el servidor, dentro de la carpeta del portal:

```bash
# Longitud de la clave. Debe dar 51 ("base64:" = 7 + 44 caracteres).
# Si da otra cosa, la clave tiene un formato inesperado: para y revisa.
php artisan tinker --execute="echo strlen(config('app.key')), PHP_EOL;"

# Huella de la clave de producción (12 caracteres hexadecimales)
php artisan tinker --execute="echo substr(hash('sha256', config('app.key')), 0, 12), PHP_EOL;"
```

Anota esos 12 caracteres. Son una huella, no la clave: se pueden compartir sin riesgo.

Ahora la huella de la clave que quedó expuesta en el repositorio. En tu máquina, desde la raíz del repo:

```bash
# Lee el .env.anterior del commit 6955f03 y calcula su huella SIN escribir la clave en pantalla
git show 6955f03:portal/.env.anterior | php -r '$l = stream_get_contents(STDIN); preg_match("/^APP_KEY=(.*)$/m", $l, $m); echo substr(hash("sha256", trim($m[1], " \t\r\"")), 0, 12), PHP_EOL;'
```

Resultado de referencia (calculado al redactar esta guía): **`ecbb99aa31c8`**. Es la huella de la clave pública, no la clave. Coincide con lo que obtendrás si ejecutas ese comando hoy.

**Por qué este comando y no `sha256sum`:** `... | sha256sum` hashea el valor **más el salto de línea** que añade el propio `tr`/`grep` al final del flujo, y `hash('sha256', config('app.key'))` hashea el valor **sin** salto de línea. Las dos huellas saldrían distintas aunque las claves fueran idénticas. Usa el mismo PHP en los dos lados y no tendrás ese problema.

**Interpretación:**

| Huella de producción | Significado | Prioridad |
|---|---|---|
| `ecbb99aa31c8` (igual a la del repo) | La clave pública **es** la de producción. Cualquiera con acceso al repo puede forjar cookies de sesión válidas. | **Urgente** |
| Cualquier otra | Producción ya tenía otra clave. La rotación es **preventiva**, no una emergencia. | Normal |

> Si en el servidor `php artisan tinker` no existe (por ejemplo, porque se instaló con `--no-dev`), usa esta alternativa equivalente:
> ```bash
> php -r '$t = file_get_contents(".env"); preg_match("/^APP_KEY=(.*)$/m", $t, $m); echo substr(hash("sha256", trim($m[1], " \t\r\"")), 0, 12), PHP_EOL;'
> ```
> Verificado: los dos métodos devuelven la misma huella sobre el mismo `.env`. Y si el `.env` no es legible por tu usuario, pídele la huella al administrador: **la huella sí se puede compartir, el valor no**.

---

## 3. El procedimiento

Ejecuta en orden, desde la carpeta del portal (donde está `artisan`). Cada bloque dice qué hace.

```bash
cd /ruta/al/portal
```

### Paso 0 — ¿hay configuración cacheada?

```bash
# Si este archivo existe, la app está leyendo config congelada y el .env se ignora hasta limpiarla.
ls -l bootstrap/cache/config.php
```

Si existe, tenlo presente: en el paso 5 hay que regenerarlo. **Este es el motivo número uno de "roté y no cambió nada".**

### Paso 1 — Copia de seguridad del `.env`

```bash
# Guarda el .env actual con fecha y hora en el nombre, por si hay que volver atrás
cp .env .env.backup-$(date +%Y%m%d-%H%M)
```

Anota el nombre exacto del archivo que se creó (`ls -l .env.backup-*`). Lo necesitarás en el rollback.

> **Importante:** `.env.backup-*` coincide con el patrón `.env.*` del `.gitignore`, así que no se subirá al repositorio. No lo renombres a algo que sí se versione.

### Paso 2 — Huella ANTES

```bash
# Huella de la clave actual, para poder demostrar después que cambió
php artisan tinker --execute="echo substr(hash('sha256', config('app.key')), 0, 12), PHP_EOL;"
```

Apunta los 12 caracteres.

> Si el paso 0 mostró `bootstrap/cache/config.php`, ejecuta antes `php artisan config:clear`. Si no, esta huella sería la de la configuración congelada y no la del `.env`.

### Paso 3 — Rotar

```bash
# Genera una clave nueva y la escribe en el .env, reemplazando la anterior
php artisan key:generate
```

Qué esperar:

- Si `APP_ENV=production`, el comando **pide confirmación** (`Are you sure you want to run this command?`). Responde que sí, o añade `--force` si no hay terminal interactiva.
- Debe terminar con `Application key set successfully.`
- Si dice **`Unable to set application key. No APP_KEY variable was found in the .env file.`** → la línea `APP_KEY=` del `.env` no coincide carácter a carácter con el valor cargado (suele pasar por comillas alrededor del valor, espacios extra o finales de línea de Windows). **No se ha cambiado nada.** Abre el `.env`, deja la línea como `APP_KEY=base64:...` sin comillas y sin espacios, y repite.
- Si dice **`APP_KEY is already present in the environment`** → la clave no viene del `.env`, sino de una variable de entorno del sistema, de Docker, del panel de hosting o de un `.env` distinto. En ese caso `key:generate` **no puede** rotarla: hay que cambiarla donde se define. Ver sección 8.

No uses `--show`: imprime la clave nueva en pantalla y en el historial de la terminal.

### Paso 4 — Huella DESPUÉS

```bash
# Debe devolver 12 caracteres DISTINTOS a los del paso 2
php artisan tinker --execute="echo substr(hash('sha256', config('app.key')), 0, 12), PHP_EOL;"
```

Si coincide con la del paso 2, la app sigue leyendo la clave vieja: casi seguro hay `bootstrap/cache/config.php` (paso 0) o una variable de entorno que tiene prioridad sobre el `.env`. No sigas hasta resolverlo.

### Paso 5 — Limpiar cachés (crítico)

```bash
# Borra la configuración congelada: sin esto, PHP-FPM puede seguir sirviendo la clave vieja
php artisan config:clear

# Vacía la caché de aplicación (si el store es "file", borra archivos en storage/framework/cache)
php artisan cache:clear

# Borra las vistas compiladas de Blade
php artisan view:clear
```

**Si el despliegue hace `php artisan config:cache`, vuelve a ejecutarlo ahora:**

```bash
# Congela la configuración con el .env nuevo. Solo si antes existía bootstrap/cache/config.php
php artisan config:cache
```

Si no existía, **no lo ejecutes**: introducirías un modo de funcionamiento que el servidor no tenía.

Si el servidor usa OPcache con `opcache.validate_timestamps=0`, el `.env` nuevo puede tardar en notarse hasta reiniciar PHP-FPM. Pregúntalo (sección 8).

### Paso 6 — Verificar que el sitio responde

```bash
# Pide solo las cabeceras de la página de login. Espera "HTTP/2 200" o "HTTP/1.1 200"
curl -I https://tudominio.cl/login
```

Sustituye `tudominio.cl` por el dominio real.

---

## 4. Cómo verificar que funcionó

Marca los seis. Si alguno falla, ve a la sección 5.

- [ ] **La huella cambió** entre el paso 2 y el paso 4.
- [ ] **El sitio responde 200** en `/login` (paso 6).
- [ ] **Puedes iniciar sesión** con tu propio usuario desde una ventana privada.
- [ ] **La sesión vieja está cerrada:** otro usuario que estaba dentro debe verse obligado a entrar de nuevo. Esto es lo esperado, no un fallo.
- [ ] **El log no muestra errores nuevos.** Revisa las últimas líneas:
  ```bash
  # Últimas 100 líneas del log de la aplicación
  tail -n 100 storage/logs/laravel.log
  ```
- [ ] **No hay errores de descifrado.** Busca estas cadenas en el log:
  ```bash
  # Errores típicos de "algo esperaba la clave vieja"
  grep -nE 'DecryptException|The payload is invalid|MAC is invalid' storage/logs/laravel.log | tail -n 20
  ```
  Si aparecen **después** de la rotación y de forma repetida, hay algo que dependía de la clave anterior. Si aparecen solo en las horas inmediatamente posteriores, son la cola de navegadores con cookies viejas y se resuelven solos.

Un aviso esperable y transitorio: durante las primeras horas puede haber errores `419` (CSRF) o `TokenMismatchException` en peticiones AJAX de pestañas que quedaron abiertas con la página vieja. Es normal: esa pestaña tiene un token de formulario ligado a la sesión anterior. Al recargar, desaparece.

---

## 5. Si algo falla — rollback

El rollback devuelve la clave anterior. **Efecto secundario:** los usuarios que hayan entrado entre la rotación y el rollback pierden la sesión otra vez. Es aceptable en una emergencia; no lo es como estado permanente, porque la clave vieja es pública.

```bash
cd /ruta/al/portal

# Restaura el .env guardado en el paso 1 (sustituye la fecha/hora reales)
cp .env.backup-YYYYMMDD-HHMM .env

# Limpia la configuración congelada para que se relea el .env restaurado
php artisan config:clear

# Vacía la caché de aplicación
php artisan cache:clear
```

Si el despliegue usa `config:cache`, vuelve a ejecutarlo (`php artisan config:cache`) y reinicia PHP-FPM.

Después del rollback, **reporta** exactamente:

1. Qué comando falló y su salida completa (revisa que la salida no contenga la clave).
2. El error tal cual aparece en `storage/logs/laravel.log`.
3. Si el fallo fue al escribir el `.env`, `ls -l .env` (propietario y permisos).

No vuelvas a intentar la rotación hasta entender la causa.

---

## 6. Qué NO se rompe

Verificado sobre el código de `portal/app`:

| Elemento | ¿Depende de `APP_KEY`? | Detalle |
|---|---|---|
| Contraseñas de usuario | **No** | 5 usos de `Hash::`, todos sobre contraseñas con bcrypt/argon. El salt va dentro del propio hash. |
| Datos en base de datos | **No** | 0 usos de `encrypt()` / `Crypt::` en la aplicación. No hay campos cifrados. |
| Archivos Excel subidos | **No** | Se guardan en disco tal cual, sin cifrar. |
| URLs de la aplicación | **No** | 0 usos de `signedRoute` / `hasValidSignature`. No hay enlaces firmados. |
| `remember_token` en `users` | **No** | Es un token aleatorio generado por Laravel, no derivado de la clave. La columna sigue siendo válida. |
| Sesión de usuario | **Sí, indirectamente** | El contenido de la sesión no está cifrado (`SESSION_ENCRYPT=false`), pero la **cookie** que lleva el identificador de sesión sí. Al rotar, el servidor ya no descifra esa cookie, el usuario aparece como invitado y vuelve a entrar. El almacén de sesiones (`SESSION_DRIVER`: `file` en el `.env` local, por defecto `database` en `config/session.php`) no se ve afectado: los archivos o filas antiguos siguen ahí y caducan solos. |

Matiz sobre "recordarme": la columna `remember_token` no cambia, pero la cookie `remember_web` que la transporta **sí está cifrada** con la `APP_KEY`. Por eso, al rotar, la sesión recordada también se pierde. El usuario vuelve a entrar con su contraseña y todo sigue funcionando.

**No configures `APP_PREVIOUS_KEYS` con la clave vieja.** Laravel 13 permite aceptar claves anteriores, pero la anterior está publicada en GitHub: conservarla mantendría viva justo la capacidad de forjar cookies que este cambio quiere eliminar. El archivo `config/app.php` ya lee `APP_PREVIOUS_KEYS`, vacía por defecto; déjala vacía.

---

## 7. Después de rotar — lo que queda pendiente

Rotar cierra el uso de la clave, **no** borra el archivo del repositorio. El blob con la clave vieja sigue accesible en el historial de git (`git show 6955f03:portal/.env.anterior` funciona todavía).

### 7.1 Purgar el historial de git

Esto reescribe el historial y requiere coordinación con cualquiera que tenga un clon. No se hace desde el servidor de producción.

```bash
# Herramienta para reescribir historial (instalar aparte: pip install git-filter-repo)
git filter-repo --path portal/.env.anterior --invert-paths

# Tras reescribir, hay que forzar la subida y avisar a todo el mundo de que recolone
git push --force --all
git push --force --tags
```

Tras el `filter-repo`, todos los clones existentes quedan desincronizados y hay que volver a clonar.

**Aviso sobre GitHub:** aunque purgues tu historial, GitHub conserva copias de commits huérfanos y de pull requests. Para que el borrado sea efectivo hay que pedir a GitHub que purgue los objetos huérfanos (soporte) o, más simple y definitivo, **eliminar el repositorio y recrearlo** sin el historial contaminado.

### 7.2 Otros secretos del mismo archivo

El `.env.anterior` expuesto **no contenía solo la `APP_KEY`**. Revisando la lista de variables del archivo en `6955f03`, las sensibles eran:

- **`DB_PASSWORD`** (con `DB_USERNAME`, `DB_HOST`, `DB_DATABASE`): contraseña del usuario de base de datos de producción.
- `MAIL_MAILER`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`: **sin credenciales de correo** (`MAIL_USERNAME` / `MAIL_PASSWORD` no estaban definidas en ese archivo). Es decir, la contraseña del correo **no** se filtró por aquí.
- `BCRYPT_ROUNDS`, `APP_URL`, `APP_ENV`: sin valor secreto.

Rotar la `APP_KEY` **no** protege esa contraseña de base de datos: si sigue siendo la misma, cualquiera que leyera el archivo público aún puede intentar conectarse.

Acciones recomendadas, en este orden:

1. **Rotar la contraseña del usuario de base de datos** de producción y actualizarla en el `.env` del servidor.
2. Comprobar que el usuario de esa base de datos **no** acepta conexiones desde fuera del servidor (en MySQL/MariaDB: `SELECT user, host FROM mysql.user;` — `host` debería ser `localhost`, no `%`).
3. Revisar el resto de variables del archivo una a una y rotar cualquiera con valor secreto.

El `.env` actual del servidor contiene esos mismos valores heredados: la filtración los afecta igual.

### 7.3 Confirmar que el `.env` no está versionado

```bash
# Debe listar SOLO .env.example (y ninguna variante con secretos)
cd /ruta/al/repo
git ls-files | grep -E '(^|/)\.env'
```

Comprobado hoy en este repositorio: el resultado es únicamente `portal/.env.example` y `01-TOOLS/_TEMPLATE/.env.example`. El `.gitignore` de `portal/` cubre `.env`, `.env.backup` y `.env.*` (con excepción de `.env.example`), así que los respaldos del paso 1 no se suben.

Si en el servidor aparece cualquier `.env` que no sea `.env.example`, hay que sacarlo del índice (`git rm --cached`) y añadirlo al `.gitignore`. Ojo: sacarlo del índice **no lo borra del historial**.

---

## 8. Preguntas para el administrador

Si no tienes acceso completo al servidor, estas cuatro respuestas son imprescindibles. Los bloques están redactados para copiar y pegar.

**Pregunta 1 — ¿Quién ejecuta `php artisan key:generate`?**

> Necesito rotar la `APP_KEY` de Laravel en producción por una filtración de seguridad: la clave actual estuvo publicada en el repositorio. El cambio se hace con `php artisan key:generate` dentro de la carpeta del portal, y reescribe el archivo `.env`. ¿Lo puedo ejecutar yo, o lo tiene que hacer el equipo de sistemas? Si lo hago yo, ¿el usuario con el que entro tiene permiso de escritura sobre `.env`?

**Pregunta 2 — ¿El despliegue ejecuta `php artisan config:cache`?**

> ¿El proceso de despliegue (script, pipeline, panel) ejecuta `php artisan config:cache` o existe el archivo `bootstrap/cache/config.php`? Si es así, después de rotar la clave hay que volver a generar esa caché; si no, la aplicación seguirá usando la clave antigua. También necesito saber si PHP corre con OPcache y con `opcache.validate_timestamps` desactivado, porque en ese caso hay que reiniciar PHP-FPM para que tome el cambio.

**Pregunta 3 — ¿El `.env` lo puedo editar yo, o solo el administrador?**

> ¿El archivo `.env` de producción es editable por mi cuenta (por SSH o por el gestor de archivos del panel), o está fuera de mi alcance? Lo pregunto porque el procedimiento necesita una copia de seguridad previa (`.env.backup-*`) y, si algo falla, restaurarla. Si no puedo escribir el archivo, necesito que alguien lo haga conmigo o me dé el acceso.

**Pregunta 4 — ¿Hay balanceo de carga con más de un servidor?**

> ¿La aplicación corre en un solo servidor o hay varios nodos detrás de un balanceador? Si hay más de uno, la `APP_KEY` debe ser **idéntica en todos** y rotarse en todos a la vez: si un nodo tiene la clave nueva y otro la vieja, las sesiones fallarán de forma intermitente según a qué nodo llegue cada petición. Lo mismo aplica si las sesiones se comparten en un almacenamiento común (por ejemplo `storage/framework/sessions` en un disco compartido).

Preguntas adicionales, si surgen dudas durante la ejecución:

- ¿Dónde se define la variable `APP_KEY`? ¿En el `.env`, en el panel de hosting, en un Docker Compose o en un gestor de secretos? Si está en el entorno del proceso, `key:generate` falla con `APP_KEY is already present in the environment`.
- ¿Cómo se accede al log de la aplicación en producción (`storage/logs/laravel.log`)? Es lo que permitirá confirmar que no hay errores de descifrado.

---

## Anexo — Resumen en una pantalla

```bash
cd /ruta/al/portal
cp .env .env.backup-$(date +%Y%m%d-%H%M)
php artisan tinker --execute="echo substr(hash('sha256', config('app.key')), 0, 12), PHP_EOL;"   # huella antes
php artisan key:generate                                                                        # rotar
php artisan tinker --execute="echo substr(hash('sha256', config('app.key')), 0, 12), PHP_EOL;"   # huella después: debe diferir
php artisan config:clear && php artisan cache:clear && php artisan view:clear                    # limpiar cachés
curl -I https://tudominio.cl/login                                                              # debe dar 200
```

Rollback: `cp .env.backup-YYYYMMDD-HHMM .env && php artisan config:clear && php artisan cache:clear`

Pendiente tras rotar: purgar el historial de git y rotar también `DB_PASSWORD`, que estaba en el mismo archivo expuesto.
