# Seguridad

## Estado 2026-12-18

> Resumen vigente a esta fecha. Las secciones que siguen son el registro fechado de diciembre de 2026: se conservan como historia y sus menciones a Fortify, WebAuthn/passkeys y versiones anteriores son **históricas**.

**Stack de trabajo:** PHP 8.6.0 (Composer exige `^8.3`), Laravel 13.48.0, MariaDB 13.1.2 en local, MySQL 8 en CI, Tailwind CSS 4.3.5, Vite 6.4.6, PHPUnit 12.5.50 y Larastan 3.16.0 (nivel 5, con baseline). Suite local con fixtures de paridad: **662 tests y 2358 aserciones** (medido el 2026-12-18 tras H4). En CI, sin esos fixtures: proyección de **662 tests, 2351 aserciones y 4 omitidos** (2358 − 7 aserciones de paridad), pendiente de confirmar en el primer run tras publicar H4, con PHP 8.6 (setup-php resolvió 8.6.1 al 2026-12-18) y MySQL 8. **Producción está pendiente de confirmar con TI** y el código nuevo no está desplegado.

**Fortify retirado; login propio.** Fortify no ofrece soporte para Laravel 13 y se retiró. El login y el logout son propios y los atiende `LoginController`. `laravel/fortify`, `laravel/passkeys` y las dependencias `web-auth/*` ya no están instalados (`composer.lock`). Las menciones a Fortify, WebAuthn y passkeys de los triajes fechados de abajo describen la situación anterior y no el estado actual.

### Cerrado en código (H2, verificado el 2026-12-18)

| ID | Estado | Qué quedó |
|---|---|---|
| SEC-01 | Cerrado | Los seeders demo no fijan contraseña en el repositorio: exigen `REM_DEMO_PASSWORD`; si falta o está vacía, fallan y no crean usuarios. Una cuenta existente no se modifica al resembrar |
| SEC-02 | Cerrado | Las sesiones y las cookies «recordarme» de usuarios desactivados o con la clave cambiada dejan de ser válidas; incluye `session_version` y el rechazo de sesiones legadas |
| SEC-03 | Cerrado | CSP con nonce por respuesta y sin `unsafe-inline` en scripts. Queda SEC-03b (estilos), ver pendientes |
| SEC-07 | Cerrado | `/health` ya no expone el entorno ni la versión de Laravel; devuelve solo estado, comprobaciones y hora |
| M9 | Cerrado | Checklist de rotación de `APP_KEY` versionado en [`docs/seguridad/rotar-app-key-produccion.md`](../docs/seguridad/rotar-app-key-produccion.md) |

### Migraciones H2

| Migración | Efecto | Local | Producción |
|---|---|---|---|
| `2026_12_18_000000_add_session_version_to_users_table` | Agrega `session_version` a `users` | Aplicada con respaldo previo | **Pendiente** |
| `2026_12_18_000001_rota_remember_token_legados` | Rota los `remember_token` legados | Aplicada con respaldo previo | **Pendiente** |

Al activar el código nuevo en producción hay que ejecutar ambas migraciones, idealmente con la aplicación en mantenimiento. La rotación de `remember_token` invalida las cookies persistentes («recordarme») y obliga a los usuarios afectados a iniciar sesión una vez. En local, las 8 cuentas demo activas conservan la contraseña antigua conocida: hay que remediarlas cambiando su clave o desactivándolas; H2 no las tocó. Para volver a sembrar en local hay que definir `REM_DEMO_PASSWORD` en `portal/.env`.

### Pendientes

- **Producción:** confirmar el stack con TI y desplegar el código nuevo con las dos migraciones de H2.
- **SEC-05:** `APP_KEY` de producción. La clave local se rotó el 2026-12-04; la de producción sigue pendiente, igual que la purga del historial de git. Procedimiento en [`docs/seguridad/rotar-app-key-produccion.md`](../docs/seguridad/rotar-app-key-produccion.md).
- **SEC-04:** rate limit por email e IP. Pendiente.
- **SEC-06:** `.env` local si se despliega así. Pendiente.
- **SEC-03b:** `style-src 'unsafe-inline'` en la CSP. Pendiente.

---

> **Histórico.** Las secciones siguientes conservan el registro fechado de diciembre de 2026 (rotación local de `APP_KEY` y triajes de `composer audit`). No describen el stack ni las dependencias actuales; el estado vigente es el de arriba.

## Rotación de APP_KEY (2026-12-04)

La `APP_KEY` quedó expuesta en el historial de git: el archivo `.env.anterior`
se versionó en el commit `6955f03` y llegó a `origin/main` con la clave en claro.

**Qué se hizo:**
- Se rotó la clave en el entorno local, sin `APP_PREVIOUS_KEYS`: al estar
  comprometida, conservarla como anterior habría permitido seguir forjando
  cookies con ella.
- `.env.anterior` se sacó del índice y se añadió una regla a `.gitignore`.

**Qué queda pendiente:**
- **Rotar la clave en el servidor de producción.** La clave del repositorio y
  la del servidor deben ser distintas, y la del servidor se considera
  comprometida si alguna vez fue la misma.
- **Purgar el historial** (`git filter-repo` o BFG) y forzar el push. Es una
  reescritura destructiva: requiere coordinar a todos los clones.
- Revisar si `portal_m7` (SQLite versionado) debe salir también del índice.

**Alcance del impacto verificado:** `app/` no usa `encrypt()` ni `Crypt::`;
`SESSION_ENCRYPT=false`; no hay URLs firmadas. Lo único afectado son las
cookies de sesión, que se invalidan al rotar.

## Avisos de dependencias (2026-12-04, re-triaje 2026-12-07)

`composer audit` reportaba **27 avisos en 6 paquetes** antes de este triaje.
Después de las actualizaciones aplicadas: **0 avisos**.

El 2026-12-05, un día después, se publicaron **13 avisos nuevos en 2 paquetes**
(`spomky-labs/pki-framework` y `spomky-labs/cbor-php`), de modo que la cifra
«0 avisos» dejó de ser cierta sin que nadie tocara el proyecto. El 2026-12-07 se
re-triagearon y se cerraron: **0 avisos hoy**. El detalle está en
[Segundo triaje (2026-12-07)](#segundo-triaje-2026-12-07).

Solo `laravel/framework` era dependencia directa. El resto llegaba de forma
transitiva: `symfony/*` lo arrastra el framework y `web-auth/webauthn-lib`
entra por `laravel/fortify → laravel/passkeys`.

### Triaje de partida

| Paquete | Avisos | Severidad | Directa/Transitiva | ¿Alcanzable aquí? | Versión inicial → aplicada |
|---|---|---|---|---|---|
| `laravel/framework` | 14 | 2 high, 11 medium, 1 low | Directa | **Sí**, en los casos de validación y XSS | 12.72.0 → 12.75.0 |
| `symfony/http-kernel` | 1 | sin asignar | Transitiva (framework) | No | 7.4.23 → 7.4.25 |
| `symfony/routing` | 2 | sin asignar | Transitiva (framework) | No | 7.4.23 → 7.4.24 |
| `symfony/mailer` | 2 | sin asignar | Transitiva (framework) | No | 7.4.22 → 7.4.24 |
| `symfony/serializer` | 2 | sin asignar | Transitiva (passkeys) | No | 7.4.23 → 7.4.25 |
| `web-auth/webauthn-lib` | 6 | sin asignar | Transitiva (fortify → passkeys) | No | 5.3.12 → 5.3.18 |

### Por qué el framework era alcanzable

El portal valida entrada de usuario en todas las rutas de escritura, y varios
avisos tocan justo esa capa:

- **CVE-2026-142610** (high, `numeric` con exponente extremo) y
  **CVE-2026-142644** (`decimal` con backtracking cuadrático): agotamiento de
  recursos por entrada numérica. El portal no declara `numeric` ni `decimal` en
  `app/`, así que el vector directo no existe, pero el parche es de versión
  menor y se aplica igual.
- **CVE-2026-142637** (`Rule::exists()`/`Rule::unique()->where()`): el portal
  usa `Rule::unique()` en `EstablecimientoController`, `FeriadoController`,
  `PeriodoController`, `PlantillaController`, `ServicioController`,
  `UsuarioController` y `SerieController`, siempre sin `->where()`. No
  alcanzable por esa vía, pero se parchea.
- **CVE-2026-142643** (`exists` evadible con entero/booleano en MySQL): el
  portal corre sobre MySQL y usa `exists:` en `SubirArchivoRequest`,
  `CrearEnvioRequest`, `RevisionController`, `AperturaController` y
  `AsignacionController`. **Este sí es alcanzable con entrada controlable.**
- **CVE-2026-142642** y **CVE-2026-142638** (XSS en atributos de componentes
  Blade): el portal usa componentes `<x-ui.*>` con atributos enlazados. El
  escape depende de cómo se pasen los atributos, y `badge`/`alert` los emiten
  vía `$attributes->class()`. Se considera alcanzable por precaución.
- **CVE-2026-142612** (high, DoS con cuerpo JSON): el portal no expone rutas
  de API ni lee `$request->all()`, así que no se alcanza; se parchea por
  severidad.
- **CVE-2026-142635** (IP spoofing en `TrustProxies`): `TrustProxies` corre
  como middleware global por defecto, pero la auto-detección solo se activa
  con `laravel_cloud()` o host `*.on-forge.com` / `*.on-vapor.com`, y aquí no
  hay `config/trustedproxy.php` ni `TRUSTED_PROXIES`. **No alcanzable.**
- **CVE-2026-142636** (Sanctum): `laravel/sanctum` no está instalado.
  **No alcanzable.**
- **CVE-2026-142623** (`Illuminate\JsonSchema\Deserializer`): el portal no usa
  JSON Schema. **No alcanzable.**
- **CVE-2026-142641** (bypass de validación de archivos vía `Request::all()`):
  el portal no llama a `$request->all()`; usa FormRequest con reglas propias y
  `ZipSeguro`. **No alcanzable.**
- **CVE-2026-142611** (clave de array vacía): sin rutas que validen arrays
  anidados controlables. **No alcanzable.**
- **CVE-2026-142626** (low, Markdown con vistas cacheadas): el portal no usa
  `Str::markdown()` ni `league/commonmark` de forma directa. **No alcanzable.**

### Por qué los `symfony/*` no eran alcanzables

- **`symfony/mailer`** (2 avisos, TLS y STARTTLS): `MAIL_MAILER=log`. No hay
  transporte de red, así que un man-in-the-middle no tiene dónde actuar.
- **`symfony/serializer`** (2 avisos, `CsvEncoder` y `#[Ignore]`): el portal no
  usa el Serializer; solo lo requiere `web-auth/webauthn-lib`.
- **`symfony/routing`** (2 avisos, `UrlGenerator` con host placeholder): no hay
  rutas con `domain()` ni placeholders de host.
- **`symfony/http-kernel`** (1 aviso, `X-Forwarded-*` en `asset()`): sin proxy
  delante, las cabeceras reenviadas no se confían.

### `web-auth/webauthn-lib`

Los 6 avisos afectan a rutas de WebAuthn que **no están registradas**: Fortify
llama a `Passkeys::ignoreRoutes()` y `config/fortify.php` declara
`'features' => []`, de modo que las rutas de passkeys no existen
(`route:list` no devuelve ninguna). En `app/`, `config/`, `routes/` y las vistas
no hay ninguna referencia a passkeys ni WebAuthn. **No alcanzable**, pero el
salto 5.3.12 → 5.3.18 es de parche dentro de la misma serie y `laravel/passkeys`
declara `5.3.x`, así que se aplicó.

### Actualizaciones aplicadas

Ninguna requirió tocar `composer.json`: todas caben en los rangos ya
declarados (`^12.0`, `5.3.x`).

- `laravel/framework` 12.72.0 → **12.75.0** (menor, dentro de `^12.0`).
- `symfony/http-kernel` 7.4.23 → **7.4.25** (parche).
- `symfony/routing` 7.4.23 → **7.4.24** (parche).
- `symfony/mailer` 7.4.22 → **7.4.24** (parche).
- `symfony/serializer` 7.4.23 → **7.4.25** (parche).
- `web-auth/webauthn-lib` 5.3.12 → **5.3.18** (parche).

Verificado tras cada paso: suite 547/547, PHPStan sin errores,
`composer validate --check-lock` correcto, `node scripts/contraste.mjs` sin
fallos.

### Segundo triaje (2026-12-07)

Los 13 avisos se publicaron el **2026-12-05**, después del triaje del 04/12. Por
eso este documento afirmaba «0 avisos» cuando ya no lo era.

| Paquete | Avisos | Severidad | Directa/Transitiva | ¿Alcanzable aquí? | Versión aplicada → corregida |
|---|---|---|---|---|---|
| `spomky-labs/pki-framework` | 12 | sin asignar (CVSS `null` en el aviso) | Transitiva (webauthn-lib ← fortify → passkeys) | No | 1.6.3 → **1.6.4** |
| `spomky-labs/cbor-php` | 1 | sin asignar (CVSS `null` en el aviso) | Transitiva (webauthn-lib ← fortify → passkeys) | No | 3.4.2 → **3.5.0** |

Ninguno tiene CVE asignado; son avisos de GitHub (GHSA) publicados por el
mantenedor. Todos piden `pki-framework ≥ 1.6.4` y `cbor-php ≥ 3.4.3`.

**No alcanzables, verificado en esta sesión:**

- `config/fortify.php:58` declara `'features' => []`, con comentario explícito:
  «Fortify solo cubre login y logout». Sin segundo factor no hay passkeys.
- `php artisan route:list` devuelve 92 rutas y **ninguna** contiene `passkey`
  ni `webauthn`.
- `grep` de `Passkeys|WebAuthn|passkey|webauthn` sobre `app/`, `config/`,
  `routes/` y `resources/` no devuelve **ninguna** referencia de uso; los únicos
  aciertos son los mapas de autoload en `bootstrap/cache/`, que solo registran
  el `ServiceProvider` del paquete.

Los avisos explotan el parseo de certificados X.509, CBOR y ASN.1 que solo se
alcanza por el flujo de WebAuthn. Como ese flujo no existe, no hay superficie.

**Sobre la fricción esperada:** el diagnóstico avisaba de un posible conflicto
de `web-auth/cose-lib` con `cbor-php <3.4.0`. **No apareció**: la resolución fue
limpia (`0 installs, 2 updates, 0 removals`) y no hizo falta forzar nada. El
salto de `cbor-php` es 3.4.2 → 3.5.0, **menor dentro de la misma serie 3.x**, no
una versión mayor. `composer.json` no se tocó; solo `composer.lock`.

Verificado tras el cambio: suite **547/547** contra `cargas_rem_test`, PHPStan
sin errores (`exit 0`), `node scripts/contraste.mjs` sin fallos, `composer
validate --check-lock` correcto y `composer audit` en **0 avisos**.

**Pendiente:** nada en el ámbito de `composer audit`. Sigue abierto lo de la
rotación de `APP_KEY`: rotar la clave en producción y purgar el historial.
`laravel/passkeys` tiene v0.3.0 disponible, pero es un salto de versión menor de
un paquete en `0.x` (donde el menor puede romper) y no tiene avisos asociados:
queda fuera de este encargo.
