#!/usr/bin/env bash
# shellcheck disable=SC2016,SC2129,SC2317
#   SC2016: las comillas simples son deliberadas; el texto markdown y el código
#           PHP deben conservar "$(date ...)" y "$argv[1]" sin expandir.
#   SC2129: se prefieren líneas separadas por legibilidad del informe.
#   SC2317: `cleanup` solo se invoca desde el trap, no es código muerto.
# =============================================================================
# checklist-app-key.sh  ·  Portal REM (Laravel 13)  ·  v1.0.0
# =============================================================================
# Automatiza el checklist MANUAL de la sección 2 de:
#   docs/seguridad/rotar-app-key-produccion.md  (líneas 23-73)
#
# ESTE SCRIPT NO ROTA NADA. Solo comprueba el estado del servidor y emite un
# informe en markdown. La rotación se hace con la sección 3 del mismo documento.
#
# Uso:
#   bash checklist-app-key.sh [--url https://dominio.cl/login] \
#                             [--portal /ruta/al/portal] \
#                             [--json] [--out /ruta/informe.json]
#
#   --url URL      URL de /login que se comprueba con curl (punto 3).
#   --portal RUTA  Carpeta que contiene artisan. Si se omite, se busca subiendo
#                  hasta 5 niveles desde el directorio actual.
#   --json         Escribe además el informe como JSON (por defecto: solo markdown).
#   --out RUTA     Archivo del JSON (implica --json).
#   -h, --help     Muestra la ayuda y sale sin comprobar nada.
#
# Códigos de salida:
#   0  los 6 puntos quedaron en ✅
#   1  algún punto quedó en ⚠️ o ⛔ (o no se pudo ejecutar la comprobación)
#
# SEGURIDAD (regla absoluta):
#   - Jamás se imprime el valor de APP_KEY ni el de ninguna otra variable del
#     .env, ni en el informe, ni en el log de comandos, ni en un mensaje de error.
#   - Solo se publican la HUELLA (12 primeros caracteres del SHA-256) y la
#     LONGITUD de la clave. La huella se puede compartir; el valor, no.
#   - `set -x` está prohibido en este script y se desactiva si viene heredado.
# =============================================================================

set -euo pipefail

# Seguridad: si el shell trae trazado activo (heredado de quien invoca),
# se apaga antes de leer cualquier cosa del .env.
case $- in
  *x*) set +x ;;
esac

# ----------------------------------------------------------------------------
# Constantes
# ----------------------------------------------------------------------------
SCRIPT_NAME="checklist-app-key.sh"
SCRIPT_VERSION="1.0.0"

# Huella (12 primeros caracteres del SHA-256) de la clave pública que quedó
# expuesta en el commit 6955f03 (portal/.env.anterior). Calculada en la guía,
# sección 2. Es una huella, no la clave.
REF_FINGERPRINT="ecbb99aa31c8"

# Longitud esperada de una APP_KEY de Laravel: "base64:" (7) + 44 caracteres.
EXPECTED_KEY_LEN=51

ICON_OK="✅"
ICON_WARN="⚠️"
ICON_FAIL="⛔"

# Lógica PHP del método alternativo (cuando `php artisan tinker` no existe).
# Falla con código 3 si el .env no se puede leer y con 4 si no hay APP_KEY.
# Nunca escribe el valor de la clave: solo longitud y huella.
PHP_FALLBACK='$t = @file_get_contents($argv[1]);
if ($t === false) { fwrite(STDERR, "no-lectura\n"); exit(3); }
if (!preg_match("/^APP_KEY=(.*)$/m", $t, $m)) { fwrite(STDERR, "sin-app-key\n"); exit(4); }
$v = trim($m[1], " \t\r\"");
echo strlen($v), " ", substr(hash("sha256", $v), 0, 12), PHP_EOL;'

TINKER_LEN_CMD="echo strlen(config('app.key')), PHP_EOL;"
TINKER_FP_CMD="echo substr(hash('sha256', config('app.key')), 0, 12), PHP_EOL;"

# ----------------------------------------------------------------------------
# Variables globales (se rellenan durante la ejecución)
# ----------------------------------------------------------------------------
PORTAL=""              # carpeta del portal (absoluta, sin barra final)
PORTAL_OPT=""          # valor de --portal
URL=""                 # valor de --url
JSON_OUT=0             # 1 si se pidió --json
OUT_PATH=""            # ruta del JSON
JSON_PATH=""           # ruta final del JSON escrito
WORK=""                # directorio temporal de trabajo
CUR=0                  # número de comprobación en curso
TESTFILE=""            # archivo temporal de la prueba de escritura

ENV_FILE=""            # $PORTAL/.env
ENV_ABS=""             # ruta absoluta del .env
BACKUP_FILE=""         # copia de seguridad creada
BACKUP_OK="no"
FP_METHOD="ninguno"    # cómo se obtuvo la huella del .env
FP_ENV=""              # huella leída del .env con php -r
FP_ENV_LEN=""          # longitud leída del .env
FP_CFG=""              # huella de la configuración congelada (tinker)
FP_CFG_LEN=""          # longitud según la app (tinker)
HTTP_CODE=""           # código HTTP observado en el punto 3
HTTP_TIME=""           # tiempo de respuesta (segundos)

ME_USER=""             # usuario efectivo
HOSTNAME_S=""
TS_UTC=""

# ----------------------------------------------------------------------------
# Utilidades
# ----------------------------------------------------------------------------

# Mensaje de error y salida (siempre por stderr).
die() {
  printf '%s: error: %s\n' "$SCRIPT_NAME" "$1" >&2
  exit 1
}

# ¿Existe el comando? Sirve para degradar con elegancia si falta curl, php, etc.
have() {
  command -v "$1" >/dev/null 2>&1
}

# Ruta absoluta de un archivo o directorio. readlink -f / realpath / cd+pwd.
# Nunca falla por sí mismo: devuelve la ruta tal cual si todo lo demás falla.
abspath() {
  local target="$1"
  local out=""
  if [ -z "$target" ]; then
    printf '%s\n' ""
    return 0
  fi
  if have readlink; then
    out=$(readlink -f "$target" 2>/dev/null) || out=""
    if [ -n "$out" ]; then
      printf '%s\n' "$out"
      return 0
    fi
  fi
  if have realpath; then
    out=$(realpath "$target" 2>/dev/null) || out=""
    if [ -n "$out" ]; then
      printf '%s\n' "$out"
      return 0
    fi
  fi
  if [ -d "$target" ]; then
    ( cd "$target" >/dev/null 2>&1 && pwd -P ) && return 0
  fi
  if [ -d "$(dirname "$target")" ]; then
    ( cd "$(dirname "$target")" >/dev/null 2>&1 \
        && printf '%s/%s\n' "$(pwd -P)" "$(basename "$target")" ) && return 0
  fi
  printf '%s\n' "$target"
}

# Tamaño en bytes, sin comillas ni unidades. "?" si no se puede leer.
file_size() {
  local n=""
  n=$(wc -c < "$1" 2>/dev/null) || n="?"
  printf '%s\n' "$n" | tr -d ' \t'
}

# Fecha de modificación legible, con tres estrategias (GNU, BSD, sin suerte).
file_date() {
  local d=""
  d=$(date -r "$1" '+%Y-%m-%d %H:%M:%S' 2>/dev/null) || d=""
  if [ -z "$d" ]; then
    d=$(stat -c '%y' "$1" 2>/dev/null) || d=""
  fi
  if [ -z "$d" ]; then
    d=$(stat -f '%Sm' -t '%Y-%m-%d %H:%M:%S' "$1" 2>/dev/null) || d=""
  fi
  printf '%s\n' "${d:-desconocida}"
}

# Propietario:grupo de un archivo. GNU stat, BSD stat, y como último recurso
# los campos 3 y 4 de `ls -l`. Devuelve "?" si no se puede determinar.
file_owner_group() {
  local og=""
  og=$(stat -c '%U:%G' "$1" 2>/dev/null) || og=""
  if [ -z "$og" ] || [ "$og" = "UNKNOWN:UNKNOWN" ]; then
    og=$(stat -f '%Su:%Sg' "$1" 2>/dev/null) || og=""
  fi
  if [ -z "$og" ]; then
    # No hay stat utilizable: se leen los campos 3 y 4 de `ls -l`.
    # shellcheck disable=SC2012
    og=$(ls -l "$1" 2>/dev/null | awk 'NR==1 {print $3":"$4}') || og=""
  fi
  printf '%s\n' "${og:-?}"
}

# Marca el inicio de una comprobación y deja vacío su cuerpo.
chk_begin() {
  CUR="$1"
  : > "$WORK/body$CUR.md"
}

# Añade una línea al cuerpo de la comprobación en curso.
emit() {
  printf '%s\n' "$1" >> "$WORK/body$CUR.md"
}

# Vuelca el texto recibido por stdin como bloque de salida indentado.
out_block() {
  local line=""
  local count=0
  while IFS= read -r line; do
    printf '    %s\n' "$line"
    count=$((count + 1))
  done
  [ "$count" -gt 0 ] || printf '    (sin salida)\n'
}

# Guarda estado y detalle de la comprobación N en el directorio de trabajo.
record() {
  printf '%s\n' "$2" > "$WORK/state$1"
  printf '%s\n' "$3" > "$WORK/detail$1"
}

# Traduce el icono a un estado legible por máquina (JSON).
status_of() {
  case "$1" in
    "$ICON_OK") printf 'ok' ;;
    "$ICON_WARN") printf 'warn' ;;
    *) printf 'fail' ;;
  esac
}

# Título corto de cada punto (para la tabla resumen).
point_title() {
  case "$1" in
    1) printf '%s\n' "Ruta y acceso al .env" ;;
    2) printf '%s\n' "Copia de seguridad del .env" ;;
    3) printf '%s\n' "El sitio responde AHORA" ;;
    4) printf '%s\n' "¿Producción usa la clave del repo?" ;;
    5) printf '%s\n' "Quién puede escribir el .env" ;;
    6) printf '%s\n' "¿Se usa config:cache / OPcache?" ;;
    *) printf '%s\n' "?" ;;
  esac
}

# Escapa una cadena de una sola línea para incrustarla en JSON.
json_escape() {
  printf '%s' "$1" | tr -d '\r' | tr '\n' ' ' \
    | sed -e 's/\\/\\\\/g' -e 's/"/\\"/g' -e 's/\t/ /g'
}

# ----------------------------------------------------------------------------
# Punto 1 — Ruta del .env: existe, es legible, ruta absoluta
# ----------------------------------------------------------------------------
check_env_route() {
  chk_begin 1
  local state="$ICON_OK"
  local detail=""
  local exists="no"
  local readable="no"
  local size=""
  local lsout=""
  local me=""

  me="$ME_USER"

  ENV_FILE="$PORTAL/.env"
  ENV_ABS=$(abspath "$ENV_FILE") || ENV_ABS="$ENV_FILE"

  if [ -f "$ENV_FILE" ]; then exists="sí"; fi
  if [ -r "$ENV_FILE" ]; then readable="sí"; fi
  size=$(file_size "$ENV_FILE")
  lsout=$(ls -l "$ENV_FILE" 2>&1) || lsout="(no se pudo listar $ENV_ABS)"

  if [ "$exists" != "sí" ]; then
    state="$ICON_FAIL"
    detail="no existe $ENV_ABS"
  elif [ "$readable" != "sí" ]; then
    state="$ICON_FAIL"
    detail="existe pero no es legible por $me"
  else
    detail="$ENV_ABS · ${size} bytes · legible"
  fi

  emit "El \`.env\` de producción es el archivo que está en la misma carpeta que \`artisan\`."
  emit ''
  emit "- Carpeta del portal: \`$PORTAL\`"
  emit "- Ruta absoluta del \`.env\`: \`$ENV_ABS\`"
  emit "- Existe: **$exists** · Legible por \`$me\`: **$readable** · Tamaño: \`$size\` bytes"
  emit "- Última modificación: \`$(file_date "$ENV_FILE")\`"
  emit ''
  emit 'Comandos ejecutados:'
  emit ''
  emit '```bash'
  emit "ls -l '$ENV_ABS'"
  emit '```'
  emit ''
  emit 'Salida:'
  emit ''
  emit '```text'
  printf '%s\n' "$lsout" | out_block >> "$WORK/body$CUR.md"
  emit '```'
  emit ''
  if [ "$state" = "$ICON_OK" ]; then
    emit "Punto cumplido: la ruta del \`.env\` está identificada y es legible."
  else
    emit "**Para y resuelve esto antes de rotar**: sin .env legible no hay copia de"
    emit "seguridad posible, y \`php artisan key:generate\` reescribe ese mismo archivo."
  fi

  record 1 "$state" "$detail"
}

# ----------------------------------------------------------------------------
# Punto 2 — Copia de seguridad del .env (sin sobrescribir nada)
# ----------------------------------------------------------------------------
check_backup() {
  chk_begin 2
  local state="$ICON_OK"
  local detail=""
  local base=""
  local target=""
  local n=2
  local size_src=""
  local size_dst=""
  local lsout=""
  local err=""

  base="$PORTAL/.env.backup-$(date +%Y%m%d-%H%M)"
  target="$base"

  # Nunca se sobrescribe una copia existente: -2, -3, ...
  while [ -e "$target" ]; do
    target="$base-$n"
    n=$((n + 1))
  done

  if [ -r "$ENV_FILE" ]; then
    err=$(cp "$ENV_FILE" "$target" 2>&1) || err="fallo de cp"
    # El modo de la copia no debe depender del umask: contiene secretos.
    if [ -f "$target" ]; then
      chmod 600 "$target" 2>/dev/null || true
    fi
  else
    err="no se puede leer $ENV_ABS"
  fi

  if [ -f "$target" ] && [ -r "$target" ]; then
    size_src=$(file_size "$ENV_FILE")
    size_dst=$(file_size "$target")
    BACKUP_FILE="$target"
    if [ "$size_src" = "?" ] || [ "$size_dst" = "?" ] || [ "$size_src" != "$size_dst" ]; then
      state="$ICON_FAIL"
      detail="creada $target pero el tamaño no coincide ($size_src vs $size_dst)"
    else
      BACKUP_OK="sí"
      detail="$(basename "$target") · ${size_dst} bytes (copia válida)"
    fi
  else
    state="$ICON_FAIL"
    detail="no se pudo crear la copia: $err"
  fi

  lsout=$(ls -l "$target" 2>&1) || lsout="(no existe $target)"
  if [ "$state" = "$ICON_OK" ]; then
    lsout="$lsout
$(ls -l "$ENV_FILE" 2>&1 || true)"
  fi

  emit "Copia de seguridad del \`.env\` antes de tocar nada. Se crea con la fecha en el"
  emit "nombre y **nunca** sobrescribe una copia anterior (si el nombre ya existe, añade"
  emit "\`-2\`, \`-3\`…)."
  emit ''
  emit 'Comandos ejecutados:'
  emit ''
  emit '```bash'
  emit 'cp .env .env.backup-$(date +%Y%m%d-%H%M)'
  emit "wc -c < '$ENV_ABS'"
  emit "ls -l '$target'"
  emit '```'
  emit ''
  emit 'Salida:'
  emit ''
  emit '```text'
  printf '%s\n' "$lsout" | out_block >> "$WORK/body$CUR.md"
  emit '```'
  emit ''
  if [ "$state" = "$ICON_OK" ]; then
    emit "**Anota el nombre exacto para el rollback:** \`$(basename "$BACKUP_FILE")\`"
    emit ''
    emit '```bash'
    emit "cd '$PORTAL' && cp '$(basename "$BACKUP_FILE")' .env && php artisan config:clear && php artisan cache:clear"
    emit '```'
    emit ''
    emit 'El patrón `.env.*` está en el `.gitignore` del portal, así que esta copia no se'
    emit 'sube al repositorio. No la renombres a algo que sí se versione.'
  else
    emit "**No hay copia de seguridad.** Sin copia no se rota: el paso 1 del"
    emit "procedimiento (sección 3) la necesita para el rollback (sección 5)."
    if [ -n "$err" ]; then
      emit ''
      emit "Motivo devuelto por el sistema: \`$err\`"
    fi
  fi

  record 2 "$state" "$detail"
}

# ----------------------------------------------------------------------------
# Punto 3 — El sitio responde AHORA (200 o 302)
# ----------------------------------------------------------------------------
check_url() {
  chk_begin 3
  local state="$ICON_OK"
  local detail=""
  local out=""
  local rc=0
  local code=""
  local tsec=""

  if [ -z "$URL" ]; then
    state="$ICON_WARN"
    detail="no comprobado: falta --url"
    emit 'No se pasó `--url`, así que este punto queda **sin comprobar**.'
    emit ''
    emit 'Vuelve a ejecutar el script con la URL del login, por ejemplo:'
    emit ''
    emit '```bash'
    emit 'bash checklist-app-key.sh --url https://tudominio.cl/login --portal /ruta/al/portal'
    emit '```'
    emit ''
    emit 'Si el sitio ya está roto antes de rotar, no es momento de rotar: no podrás'
    emit 'distinguir el fallo nuevo del viejo (sección 2 del documento).'
  elif ! have curl; then
    state="$ICON_WARN"
    detail="curl no está disponible en el servidor"
    emit 'No hay `curl` en el `PATH`, así que no se pudo medir la respuesta HTTP.'
    emit ''
    emit 'Alternativas equivalentes, todas sin desactivar la verificación TLS:'
    emit ''
    emit "- \`wget --spider -S '$URL'\` (si existe \`wget\`)."
    emit '- Abrir la URL en un navegador y anotar el código y el tiempo.'
    emit '- Pedir la salida a quien tenga acceso y volver a ejecutar con `--url`.'
  else
    # `-L`: seguir redirecciones (un 301 http→https o www→sin-www no es un fallo).
    # `LC_NUMERIC=C`: `time_total` con coma decimal rompería el parseo y el JSON.
    # Sin `-k`: la verificación TLS queda activa siempre.
    out=$(LC_NUMERIC=C curl -sL -o /dev/null -w '%{http_code} %{time_total}' --max-time 15 "$URL" 2>/dev/null) || rc=$?
    code=${out%% *}
    tsec=${out##* }
    # curl devuelve 000 cuando la petición no llegó a completarse (DNS, TLS,
    # timeout, conexión rechazada). En ese caso no hay código HTTP que juzgar.
    if [ -z "$out" ] || [ -z "$code" ] || [ "$code" = "000" ] || [ "${#code}" -ne 3 ]; then
      state="$ICON_FAIL"
      detail="curl falló (código $rc): sin respuesta HTTP (TLS, DNS, timeout o conexión)"
      emit '**La petición no llegó a completarse** y no hubo código HTTP que evaluar.'
      emit ''
      emit "Salida de \`curl\` (código interno \`$rc\`; \`000\` = sin respuesta):"
      emit ''
      emit '```text'
      printf '%s\n' "${out:-(sin salida)}" | out_block >> "$WORK/body$CUR.md"
      emit '```'
      emit ''
      emit 'Causas típicas: DNS del dominio, certificado TLS, timeout de 15 s o el'
      emit 'servidor caído. Se comprobó **sin** `-k`: la verificación TLS queda activa,'
      emit 'y si el certificado falla también fallará en el navegador.'
      emit ''
      emit 'Para ver el motivo exacto:'
      emit ''
      emit '```bash'
      emit "curl -sSL -o /dev/null -w '%{http_code} %{time_total}' --max-time 15 '$URL'"
      emit '```'
    else
      HTTP_CODE="$code"
      HTTP_TIME="$tsec"
      if [ "$code" = "200" ]; then
        state="$ICON_OK"
        detail="HTTP 200 en ${tsec}s"
        emit "**El sitio responde bien**: código \`200\` en \`${tsec}s\`."
      elif [ "$code" = "302" ]; then
        state="$ICON_OK"
        detail="HTTP 302 en ${tsec}s (redirección seguida con -L)"
        emit "**El sitio responde bien**: código \`302\` en \`${tsec}s\`."
        emit ''
        emit '> Se acepta **302** además de 200 porque es lo que devuelve `/login` cuando'
        emit '> redirige a un usuario ya autenticado. Cualquier otro código es ⛔.'
      else
        state="$ICON_FAIL"
        detail="HTTP $code (se esperaba 200 o 302)"
        emit "**El sitio no responde como se esperaba**: código \`$code\` (se esperaba 200 o 302)."
        emit ''
        emit 'Antes de rotar, aclara por qué: no cambies nada si ya está roto.'
      fi
      emit ''
      emit 'Comando ejecutado (`-L` sigue redirecciones; sin `-k`, con la verificación TLS activa):'
      emit ''
      emit '```bash'
      emit "curl -sL -o /dev/null -w '%{http_code} %{time_total}' --max-time 15 '$URL'"
      emit '```'
      emit ''
      emit 'Salida (código HTTP y segundos de respuesta):'
      emit ''
      emit '```text'
      printf '%s\n' "$out" | out_block >> "$WORK/body$CUR.md"
      emit '```'
    fi
  fi

  record 3 "$state" "$detail"
}

# ----------------------------------------------------------------------------
# Punto 4 — ¿La clave de producción es la del repositorio?
# ----------------------------------------------------------------------------
check_key_fingerprint() {
  chk_begin 4
  local state="$ICON_OK"
  local detail=""
  local out=""
  local val=""
  local cache_present="no"
  local env_is_ref="no"
  local cfg_is_ref="no"

  if [ -f "$PORTAL/bootstrap/cache/config.php" ]; then
    cache_present="sí"
  fi

  emit "Comparación por **huella**, no por valor: los 12 primeros caracteres del SHA-256"
  emit "de la clave. Es unidireccional: de la huella no se reconstruye la clave."
  emit ''

  # ---- Método A (principal, SIEMPRE): php -r sobre el .env ----------------
  # Es el único que lee el .env de verdad. Se ejecuta primero y manda sobre
  # la conclusión: con `config:cache` la app puede estar leyendo otra clave.
  if have php; then
    out=$(php -r "$PHP_FALLBACK" "$ENV_FILE" 2>/dev/null) || out=""
    val=$(printf '%s\n' "$out" | tr -d '\r' | grep -E '^[0-9]{1,6} [0-9a-f]{12}$' | tail -n 1) || val=""
    if [ -n "$val" ]; then
      FP_ENV_LEN=${val%% *}
      FP_ENV=${val##* }
      FP_METHOD="php -r sobre el .env"
    fi
  fi

  # ---- Método B (contraste): config('app.key') vía php artisan tinker -----
  # Solo sirve para CONTRASTAR: si existe bootstrap/cache/config.php devuelve
  # la clave congelada, que puede no ser la del .env.
  if have php && [ -f "$PORTAL/artisan" ]; then
    out=$( cd "$PORTAL" && php artisan tinker --execute="$TINKER_LEN_CMD" 2>/dev/null ) || out=""
    val=$(printf '%s\n' "$out" | tr -d '\r' | grep -E '^[0-9]{1,6}$' | tail -n 1) || val=""
    if [ -n "$val" ]; then
      FP_CFG_LEN="$val"
      out=$( cd "$PORTAL" && php artisan tinker --execute="$TINKER_FP_CMD" 2>/dev/null ) || out=""
      val=$(printf '%s\n' "$out" | tr -d '\r' | grep -E '^[0-9a-f]{12}$' | tail -n 1) || val=""
      if [ -n "$val" ]; then
        FP_CFG="$val"
      fi
    fi
  fi

  emit 'Comandos ejecutados:'
  emit ''
  emit '```bash'
  emit "# Método A (principal, siempre): lee el .env real"
  emit "php -r '$PHP_FALLBACK' '$ENV_ABS'"
  emit ''
  emit "# Método B (contraste): lo que la app cree tener cargado"
  emit "php artisan tinker --execute=\"$TINKER_LEN_CMD\""
  emit "php artisan tinker --execute=\"$TINKER_FP_CMD\""
  emit '```'
  emit ''
  emit 'Resultado (solo huellas y longitudes; el valor de la clave no se imprime nunca):'
  emit ''
  emit '```text'
  printf '%s\n' "caché de configuración (config.php) : $cache_present" | out_block >> "$WORK/body$CUR.md"
  printf '%s\n' "huella DEL .ENV     : ${FP_ENV:-(no calculada)}  longitud: ${FP_ENV_LEN:-(desconocida)} (esperado: $EXPECTED_KEY_LEN)" \
    | out_block >> "$WORK/body$CUR.md"
  printf '%s\n' "huella de la CONGELADA (config) : ${FP_CFG:-(no calculada)}  longitud: ${FP_CFG_LEN:-(desconocida)}" \
    | out_block >> "$WORK/body$CUR.md"
  printf '%s\n' "huella de referencia : $REF_FINGERPRINT (clave pública del repo)" \
    | out_block >> "$WORK/body$CUR.md"
  emit '```'
  emit ''

  if [ -n "$FP_ENV" ] && [ "$FP_ENV" = "$REF_FINGERPRINT" ]; then
    env_is_ref="sí"
  fi
  if [ -n "$FP_CFG" ] && [ "$FP_CFG" = "$REF_FINGERPRINT" ]; then
    cfg_is_ref="sí"
  fi

  # ---- Interpretación ---------------------------------------------------
  # Orden de severidad: sin dato < no concluyente < urgente.
  if [ -z "$FP_ENV" ] && [ -z "$FP_CFG" ]; then
    state="$ICON_FAIL"
    detail="sin dato: no se pudo calcular la huella"
    emit '**No se pudo calcular la huella.** Sin este dato no sabes si la clave de'
    emit 'producción es la pública: pídesela a quien administre el servidor (la huella'
    emit 'sí se puede compartir, el valor no).'
  elif [ "$env_is_ref" = "sí" ] || [ "$cfg_is_ref" = "sí" ]; then
    state="$ICON_FAIL"
    if [ "$env_is_ref" = "sí" ]; then
      detail="URGENTE: el .env tiene la clave pública $FP_ENV"
      emit "### El \`.env\` tiene la clave pública: **$FP_ENV**"
      emit ''
      emit '**URGENTE.** La clave del `.env` de producción es la que quedó publicada en'
      emit 'el commit `6955f03`. Cualquiera con acceso al repositorio puede forjar cookies'
      emit 'de sesión válidas. La rotación deja de ser preventiva: es una emergencia.'
    else
      detail="URGENTE: la configuración en uso (config.php) tiene la clave pública $FP_CFG"
      emit "### La configuración **congelada** tiene la clave pública: **$FP_CFG**"
      emit ''
      emit '**URGENTE.** Aunque el `.env` tenga otra clave, la aplicación está leyendo'
      emit "\`bootstrap/cache/config.php\`, y esa caché contiene la clave publicada en el"
      emit 'commit `6955f03`. Mientras no se limpie, producción sigue aceptando cookies'
      emit 'forjables: es una emergencia.'
    fi
    if [ "$cache_present" = "sí" ] && [ -n "$FP_ENV" ] && [ -n "$FP_CFG" ] && [ "$FP_ENV" != "$FP_CFG" ]; then
      emit ''
      emit "> Las dos huellas **no coinciden** (.env \`$FP_ENV\` · congelada \`$FP_CFG\`):"
      emit '> la caché está desactualizada. Limpia con `php artisan config:clear` y repite.'
    fi
  elif [ -z "$FP_ENV" ]; then
    # No hay huella del .env. Caso real: `APP_KEY` definida en el entorno del
    # proceso (Docker, panel, export) y `.env` sin línea APP_KEY. Entonces el
    # método A falla con "sin-app-key" y el B lee la variable de entorno.
    # Aquí NO se puede afirmar nada del .env: nunca ✅ "preventiva".
    state="$ICON_WARN"
    if [ -n "$FP_CFG" ]; then
      detail="no concluyente: no se pudo leer APP_KEY del .env (la app usa $FP_CFG)"
      emit '### No concluyente: no se pudo leer `APP_KEY` del `.env`'
      emit ''
      emit "El \`.env\` no tiene una línea \`APP_KEY=\` legible, pero la aplicación sí"
      emit "resuelve una clave: **$FP_CFG**. Lo más probable es que \`APP_KEY\` venga del"
      emit '**entorno del proceso** (variable exportada, Docker, panel de hosting) y no'
      emit 'del archivo.'
      emit ''
      emit 'Consecuencias antes de rotar:'
      emit ''
      emit '```text'
      emit 'php artisan key:generate  ->  "APP_KEY is already present in the environment"'
      emit '```'
      emit ''
      emit 'Es decir, `key:generate` **no puede** rotarla: hay que cambiarla donde se'
      emit 'define (sección 3, paso 3, y sección 8 del documento de rotación).'
      emit ''
      emit 'Si la clave está en el `.env` pero el script no la lee, revisa el archivo a'
      emit 'mano: comillas, espacios o finales de línea de Windows. Para salir de la duda,'
      emit 'pide la huella (no el valor) a quien administre el servidor.'
    else
      detail="no concluyente: no se pudo leer APP_KEY del .env"
      emit '### No concluyente: no se pudo leer `APP_KEY` del `.env`'
      emit ''
      emit 'No hay forma de saber si la clave de producción es la pública. Puede que el'
      emit '`.env` no tenga la línea `APP_KEY=`, que esté definida solo en el entorno del'
      emit 'proceso o que el archivo no sea legible por este usuario.'
      emit ''
      emit 'Pide la **huella** (12 caracteres, no el valor) a quien administre el servidor'
      emit 'y compárala con `ecbb99aa31c8` (documento de rotación, línea 73 y sección 8).'
    fi
    emit ''
    emit 'En este estado **no se emite ✅**: un punto que haría fallar `key:generate` no'
    emit 'puede darse por bueno.'
  elif [ "$cache_present" = "sí" ] && { [ -z "$FP_CFG" ] || [ "$FP_CFG" != "$FP_ENV" ]; }; then
    # Hay caché y no se puede demostrar que coincida con el .env: no se concluye.
    state="$ICON_WARN"
    if [ -z "$FP_CFG" ]; then
      detail="no concluyente: hay config.php y no se pudo leer su clave"
    else
      detail="no concluyente: .env $FP_ENV ≠ congelada $FP_CFG"
    fi
    emit '### No concluyente: hay caché de configuración'
    emit ''
    emit "El \`.env\` dice \`${FP_ENV:-(sin dato)}\`, pero la aplicación lee"
    emit "\`bootstrap/cache/config.php\` y ahí hay \`${FP_CFG:-(no se pudo leer)}\`."
    emit 'Mientras las dos huellas no coincidan **no se puede afirmar** si producción usa'
    emit 'la clave pública. Limpia la caché y repite:'
    emit ''
    emit '```bash'
    emit "cd '$PORTAL' && php artisan config:clear"
    emit '```'
    emit ''
    emit 'No se emite «preventiva» ni ✅ a partir de una huella que no venga del `.env`.'
  elif ! printf '%s' "$FP_ENV" | grep -Eq '^[0-9a-f]{12}$'; then
    # Cinturón y tirantes: el ✅ «preventiva» exige una huella de 12 hex leída
    # del .env. Si por cualquier vía llegara otra cosa, no se concluye.
    state="$ICON_WARN"
    detail="no concluyente: la huella del .env no tiene el formato esperado"
    emit '### No concluyente: huella del `.env` con formato inesperado'
    emit ''
    emit "Se obtuvo \`${FP_ENV:-(vacío)}\`, que no son 12 caracteres hexadecimales."
    emit 'No se emite ✅ con un dato que no se pudo validar. Repite la comprobación y,'
    emit 'si persiste, pide la huella a quien administre el servidor.'
  else
    detail="huella del .env $FP_ENV ≠ $REF_FINGERPRINT (preventiva)"
    if [ -n "$FP_ENV_LEN" ] && [ "$FP_ENV_LEN" != "$EXPECTED_KEY_LEN" ]; then
      state="$ICON_WARN"
      detail="$detail · longitud inesperada ($FP_ENV_LEN, se esperaban $EXPECTED_KEY_LEN)"
    fi
    emit "### Huella del \`.env\` **$FP_ENV**: distinta de \`$REF_FINGERPRINT\`"
    emit ''
    emit 'El `.env` de producción tiene su propia clave, así que la rotación es'
    emit '**preventiva**, no una emergencia. (También conviene rotarla: la clave del repo'
    emit 'sigue en el historial de git.)'
    if [ -n "$FP_ENV_LEN" ] && [ "$FP_ENV_LEN" != "$EXPECTED_KEY_LEN" ]; then
      emit ''
      emit "**Longitud inesperada: $FP_ENV_LEN caracteres** (se esperaban $EXPECTED_KEY_LEN:"
      emit "\`base64:\` + 44). El formato del valor no es el habitual; revisa el \`.env\`"
      emit '(¿comillas, espacios, saltos de línea de Windows?) antes de rotar.'
    fi
    if [ "$cache_present" = "sí" ]; then
      emit ''
      emit '> La caché de configuración coincide con el `.env`: la app está leyendo la'
      emit '> misma clave. Regenérala en el paso 5 después de rotar.'
    fi
  fi

  emit ''
  emit 'Interpretación (sección 2 del documento):'
  emit ''
  emit "| Huella del \`.env\` | Significado | Prioridad |"
  emit '|---|---|---|'
  emit "| \`$REF_FINGERPRINT\` | La clave pública **es** la de producción | **Urgente** |"
  emit '| Cualquier otra | Producción ya tenía otra clave | Normal (preventiva) |'
  emit ''
  emit "> La huella de 12 caracteres **se puede compartir** (chat, ticket): no permite"
  emit "> reconstruir la clave. El valor de la clave **no** se comparte nunca, y este"
  emit "> script no lo imprime."

  record 4 "$state" "$detail"
}

# ----------------------------------------------------------------------------
# Punto 5 — Quién puede escribir el .env (prueba real, no [ -w ])
# ----------------------------------------------------------------------------
check_write_perms() {
  chk_begin 5
  local state="$ICON_OK"
  local detail=""
  local lsout=""
  local idout=""
  local who=""
  local dir_ok="no"
  local append_ok="no"
  local file_ok="no"
  local uid=""
  local permnote=""
  local ownergroup=""

  who="$ME_USER"
  idout=$(id 2>&1) || idout="(sin id)"
  uid=$(id -u 2>/dev/null) || uid=""
  lsout=$(ls -l "$ENV_FILE" 2>&1) || lsout="(no se pudo listar $ENV_ABS)"
  ownergroup=$(file_owner_group "$ENV_FILE") || ownergroup="?"

  # Prueba real 1: crear y borrar un archivo temporal EN LA MISMA carpeta.
  # [ -w ] miente con root y con ACL; esto no.
  if [ -d "$PORTAL" ]; then
    TESTFILE="$PORTAL/.env.writetest.$$"
    if ( : > "$TESTFILE" ) 2>/dev/null; then
      dir_ok="sí"
      chmod 600 "$TESTFILE" 2>/dev/null || true
      if rm -f "$TESTFILE" 2>/dev/null; then
        TESTFILE=""
      fi
    fi
  fi

  # Prueba real 2: abrir el .env en modo append SIN escribir ni un byte.
  # Comprueba el permiso sobre el archivo en sí (propietario, inmutable, ACL).
  # Solo si el archivo existe: si no existe, este punto no puede aprobarse.
  if [ -f "$ENV_FILE" ] && ( : >> "$ENV_FILE" ) 2>/dev/null; then
    append_ok="sí"
  fi

  if [ "$dir_ok" = "sí" ] && [ "$append_ok" = "sí" ]; then
    file_ok="sí"
    detail="$who puede escribir $ENV_ABS (dueño $ownergroup)"
  else
    state="$ICON_FAIL"
    if [ "$dir_ok" != "sí" ]; then
      detail="$who NO puede escribir en la carpeta $PORTAL (dueño del .env: $ownergroup)"
    else
      detail="$who puede crear archivos en la carpeta, pero NO escribir el .env (dueño $ownergroup)"
    fi
  fi

  if [ "$uid" = "0" ]; then
    permnote="ejecutas como root: los permisos de archivo nunca te frenan, pero el proceso de PHP-FPM puede no ser root."
  fi

  emit "Comandos ejecutados (prueba **real** de escritura, no \`[ -w ]\`):"
  emit ''
  emit '```bash'
  emit 'id -un'
  emit "ls -l '$ENV_ABS'"
  emit ": > '$PORTAL/.env.writetest.\$\$' && chmod 600 '$PORTAL/.env.writetest.\$\$' && rm -f '$PORTAL/.env.writetest.\$\$'"
  emit ": >> '$ENV_ABS'   # abre en modo append sin escribir datos"
  emit '```'
  emit ''
  emit 'Salida:'
  emit ''
  emit '```text'
  printf '%s\n' "usuario efectivo : $who" | out_block >> "$WORK/body$CUR.md"
  printf '%s\n' "$idout" | out_block >> "$WORK/body$CUR.md"
  printf '%s\n' "$lsout" | out_block >> "$WORK/body$CUR.md"
  printf '%s\n' "propietario:grupo del .env : $ownergroup" | out_block >> "$WORK/body$CUR.md"
  printf '%s\n' "crear/borrar en la carpeta : $dir_ok" | out_block >> "$WORK/body$CUR.md"
  printf '%s\n' "abrir el .env en append    : $append_ok (se abre en modo append sin escribir datos; no modifica el contenido ni el tamaño)" \
    | out_block >> "$WORK/body$CUR.md"
  printf '%s\n' "¿puede escribir el .env?   : $file_ok" | out_block >> "$WORK/body$CUR.md"
  emit '```'
  emit ''
  emit "\`php artisan key:generate\` **reescribe el archivo**: si este punto falla, el"
  emit 'comando termina en error y no cambia nada.'
  emit ''
  emit "> La prueba de append abre el \`.env\` en modo append **sin escribir ni un byte**:"
  emit "> no altera el contenido, el tamaño ni la fecha de modificación del archivo."
  emit ''
  emit "> El usuario de PHP-FPM puede ser **otro** (a menudo \`www-data\`). Que tu usuario"
  emit "> pueda escribir no implica que el proceso web pueda; si el despliegue ejecuta"
  emit "> \`key:generate\` como \`www-data\`, compruébalo con ese usuario."
  emit ''
  emit "> \`[ -w .env ]\` no se usa aquí a propósito: da falso positivo con root y"
  emit "> también con ACL (el permiso efectivo no depende solo de los bits del modo)."
  if [ -n "$permnote" ]; then
    emit ''
    emit "> **Ojo:** $permnote"
  fi

  record 5 "$state" "$detail"
}

# ----------------------------------------------------------------------------
# Punto 6 — ¿config:cache? ¿OPcache?  (INFORMATIVO: nunca bloquea ni da exit 1)
# ----------------------------------------------------------------------------
check_config_cache() {
  chk_begin 6
  # Este punto es SIEMPRE ✅: tener config:cache es una configuración normal, no
  # un bloqueo. La guía de rotación la trata como caso a regenerar (paso 5) y
  # §2 la marca como informativa. Un semáforo que nunca se pone en verde deja
  # de usarse.
  local state="$ICON_OK"
  local detail=""
  local cfg=""
  local lsout=""
  local opc=""

  cfg="$PORTAL/bootstrap/cache/config.php"
  lsout=$(ls -l "$cfg" 2>&1) || lsout="(no existe $cfg)"

  if [ -f "$cfg" ]; then
    detail="hay caché ($(file_date "$cfg")): regenérala en el paso 5 (informativo, no bloquea)"
  else
    detail="sin caché de configuración: no hay que regenerar nada"
  fi

  if have php; then
    opc=$(php -i 2>/dev/null | grep -E 'opcache\.enable|validate_timestamps' | head -n 6) || opc=""
  fi

  emit "Si existe \`bootstrap/cache/config.php\`, la aplicación lee configuración congelada y"
  emit "el \`.env\` nuevo se ignora hasta limpiarla. **Es el motivo número uno de «roté y no"
  emit "cambió nada».**"
  emit ''
  emit 'Comandos ejecutados:'
  emit ''
  emit '```bash'
  emit "ls -l '$cfg'"
  emit "php -i | grep -E 'opcache.enable|validate_timestamps'"
  emit '```'
  emit ''
  emit 'Salida:'
  emit ''
  emit '```text'
  printf '%s\n' "$lsout" | out_block >> "$WORK/body$CUR.md"
  if [ -n "$opc" ]; then
    printf '%s\n' "$opc" | out_block >> "$WORK/body$CUR.md"
  else
    printf '%s\n' "(sin datos de OPcache: php no disponible o el SAPI CLI no lo lista)" \
      | out_block >> "$WORK/body$CUR.md"
  fi
  emit '```'
  emit ''

  if [ -f "$cfg" ]; then
    emit '**Hay caché de configuración.** Después de rotar, en el paso 5 de la sección 3:'
    emit ''
    emit '```bash'
    emit 'php artisan config:clear && php artisan cache:clear && php artisan view:clear'
    emit 'php artisan config:cache   # solo porque config.php existía antes'
    emit '```'
    emit ''
    emit '> Este punto es **informativo**: no bloquea la rotación ni cambia el código de'
    emit '> salida del script. Solo indica que hay un paso extra que no se debe olvidar.'
  else
    emit '**No hay caché de configuración.** No ejecutes `php artisan config:cache` después'
    emit 'de rotar: introducirías un modo de funcionamiento que el servidor no tenía.'
    emit ''
    emit '> Este punto es **informativo** y no bloquea la rotación.'
  fi
  emit ''
  emit 'OPcache: los datos de arriba son informativos y **no** hacen fallar el punto.'
  emit 'Los valores que muestra `php -i` en CLI corresponden al SAPI CLI; los de PHP-FPM'
  emit 'pueden diferir. Si `opcache.validate_timestamps=0`, el `.env` nuevo puede tardar'
  emit 'en notarse hasta reiniciar PHP-FPM (sección 8, pregunta 2).'

  record 6 "$state" "$detail"
}

# ----------------------------------------------------------------------------
# Informe: cabecera, tabla resumen, cuerpo por punto y siguiente paso
# ----------------------------------------------------------------------------
render_report() {
  local i=1
  local st=""
  local de=""
  local st6=""
  local de6=""
  local ok=0
  local warn=0
  local fail=0
  local phpv=""
  local ts_local=""

  ts_local=$(date '+%Y-%m-%d %H:%M:%S %Z' 2>/dev/null) || ts_local="desconocida"
  if have php; then
    phpv=$(php -v 2>/dev/null | head -n 1) || phpv=""
  else
    phpv="php no encontrado en PATH"
  fi
  if [ -z "$phpv" ]; then phpv="desconocida"; fi

  printf '# Checklist previa a la rotación de `APP_KEY`\n\n'
  printf '> Generado por `%s` v%s. **Este script no rota nada**: solo comprueba.\n\n' \
    "$SCRIPT_NAME" "$SCRIPT_VERSION"
  printf '| Campo | Valor |\n|---|---|\n'
  printf '| Servidor | `%s` |\n' "$HOSTNAME_S"
  printf '| Fecha (ISO, UTC) | `%s` |\n' "$TS_UTC"
  printf '| Fecha local | `%s` |\n' "$ts_local"
  printf '| Carpeta del portal | `%s` |\n' "$PORTAL"
  printf '| Archivo `.env` | `%s` |\n' "$ENV_ABS"
  printf '| PHP | `%s` |\n' "$phpv"
  printf '| URL comprobada | `%s` |\n' "${URL:-(no indicada)}"
  printf '| Huella de referencia (clave pública) | `%s` |\n' "$REF_FINGERPRINT"
  if [ -n "$JSON_PATH" ]; then
    printf '| Informe JSON | `%s` |\n' "$JSON_PATH"
  fi
  printf '\n'

  printf '## Resumen\n\n'
  printf '| # | Punto | Estado | Detalle |\n|---|---|---|---|\n'
  i=1
  while [ "$i" -le 6 ]; do
    st=$(cat "$WORK/state$i" 2>/dev/null) || st="$ICON_FAIL"
    de=$(cat "$WORK/detail$i" 2>/dev/null) || de=""
    # Blindado bajo `set -e`: si tr o sed fallaran, el estado no cambia pero el
    # bucle sigue (ninguna comprobación debe abortar el resto del informe).
    de=$(printf '%s' "$de" | tr '\n' ' ' | tr -d '\r' | sed -e 's/|/\\|/g') || de=""
    printf '| %s | %s | %s | %s |\n' "$i" "$(point_title "$i")" "$st" "$de"
    # Solo 1-5 cuentan como bloqueantes: el 6 es informativo y nunca altera el
    # veredicto (aunque quedara sin ejecutar, cosa que no puede pasar).
    if [ "$i" -le 5 ]; then
      case "$st" in
        "$ICON_OK") ok=$((ok + 1)) ;;
        "$ICON_WARN") warn=$((warn + 1)) ;;
        *) fail=$((fail + 1)) ;;
      esac
    fi
    i=$((i + 1))
  done
  printf '\n**Totales:** %s en ✅ · %s en ⚠️ · %s en ⛔\n' "$ok" "$warn" "$fail"
  # Los puntos 1-5 bloquean la rotación; el 6 (config:cache/OPcache) es informativo.
  st6=$(cat "$WORK/state6" 2>/dev/null) || st6="$ICON_OK"
  de6=$(cat "$WORK/detail6" 2>/dev/null) || de6=""
  printf 'Punto 6 (informativo, no afecta al código de salida): %s %s\n' "$st6" "$de6"
  if [ "$warn" -eq 0 ] && [ "$fail" -eq 0 ]; then
    printf '\nLos puntos bloqueantes (1-5) quedaron en ✅: puedes pasar a la sección 3 del documento.\n'
  else
    printf '\nHay puntos bloqueantes pendientes (1-5): **no rotes todavía** (ver cada bloque abajo).\n'
  fi
  printf '\n'

  i=1
  while [ "$i" -le 6 ]; do
    st=$(cat "$WORK/state$i" 2>/dev/null) || st="$ICON_FAIL"
    de=$(cat "$WORK/detail$i" 2>/dev/null) || de=""
    printf -- '---\n\n## %s. %s\n\n' "$i" "$(point_title "$i")"
    printf '> Estado: **%s** — %s\n\n' "$st" "$de"
    cat "$WORK/body$i.md" 2>/dev/null || true
    printf '\n'
    i=$((i + 1))
  done

  printf -- '---\n\n## Siguiente paso\n\n'
  printf 'Este script **no rota nada**. Si los seis puntos están en ✅, ejecuta el\n'
  printf 'procedimiento de la **sección 3** de `docs/seguridad/rotar-app-key-produccion.md`\n'
  printf '(pasos 0 a 6), en el servidor y desde `%s`:\n\n' "$PORTAL"
  printf '```bash\n'
  printf "cd '%s'\n" "$PORTAL"
  printf 'php artisan config:clear        # por si el punto 6 dejó caché\n'
  printf 'cp .env .env.backup-$(date +%%Y%%m%%d-%%H%%M)\n'
  printf 'php artisan key:generate        # pide confirmación si APP_ENV=production\n'
  printf 'php artisan config:clear && php artisan cache:clear && php artisan view:clear\n'
  printf '```\n\n'
  printf -- '- Rollback si algo falla: **sección 5** del mismo documento '
  if [ -n "$BACKUP_FILE" ]; then
    printf '(`cp %s .env` + `config:clear` + `cache:clear`).\n' "$(basename "$BACKUP_FILE")"
  else
    printf '(`cp .env.backup-YYYYMMDD-HHMM .env` + `config:clear` + `cache:clear`).\n'
  fi
  printf -- '- Si algún punto quedó en ⛔: resuélvelo antes (sección 2) y, si el bloqueo es\n'
  printf '  administrativo, usa las preguntas de la **sección 8**.\n'
  printf -- '- Para comparar la huella después de rotar, repite este script: el punto 4 debe\n'
  printf '  cambiar de ⛔ (o de ✅ con otra huella) y el punto 3 debe seguir en ✅.\n\n'
  printf '> Recordatorio: **la huella de 12 caracteres se puede compartir, el valor de\n'
  printf '> `APP_KEY` no.** Este informe nunca contiene el valor.\n'
}

# ----------------------------------------------------------------------------
# Salida JSON opcional (--json / --out)
# ----------------------------------------------------------------------------
write_json() {
  local path="$OUT_PATH"
  local n=2
  local dir=""
  local i=1
  local st=""
  local de=""
  local ok=0
  local warn=0
  local fail=0
  local sep=","
  local fp_json="null"
  local bkp_json="null"
  local http_json="null"
  local blk=""

  if [ -z "$path" ]; then
    path="$(pwd -P 2>/dev/null || printf '.')/checklist-app-key-$(date +%Y%m%d-%H%M%S).json"
  fi
  # Nunca se pisa un informe anterior: sufijo -2, -3… antes de la extensión.
  while [ -e "$path" ]; do
    if [ -n "$OUT_PATH" ]; then
      case "$OUT_PATH" in
        *.*) path="${OUT_PATH%.*}-$n.${OUT_PATH##*.}" ;;
        *) path="$OUT_PATH-$n" ;;
      esac
    else
      path="$(pwd -P 2>/dev/null || printf '.')/checklist-app-key-$(date +%Y%m%d-%H%M%S)-$n.json"
    fi
    n=$((n + 1))
  done

  dir=$(dirname "$path") || dir="."
  if [ ! -d "$dir" ]; then
    printf '%s: aviso: el directorio %s no existe; no se escribe el JSON\n' \
      "$SCRIPT_NAME" "$dir" >&2
    return 0
  fi

  if [ -n "$FP_ENV" ] || [ -n "$FP_CFG" ]; then
    fp_json=$(printf '{"from_env": %s, "env_length": %s, "from_config_cache": %s, "cache_length": %s, "method": "%s", "matches_repo": %s}' \
      "$(if [ -n "$FP_ENV" ]; then printf '"%s"' "$FP_ENV"; else printf 'null'; fi)" \
      "${FP_ENV_LEN:-null}" \
      "$(if [ -n "$FP_CFG" ]; then printf '"%s"' "$FP_CFG"; else printf 'null'; fi)" \
      "${FP_CFG_LEN:-null}" \
      "$(json_escape "$FP_METHOD")" \
      "$(if [ -n "$FP_ENV" ] && [ "$FP_ENV" = "$REF_FINGERPRINT" ]; then printf 'true'; else printf 'false'; fi)")
  fi

  if [ -n "$BACKUP_FILE" ]; then
    bkp_json=$(printf '{"file": "%s", "path": "%s", "bytes": %s, "valid": %s}' \
      "$(basename "$BACKUP_FILE")" "$(json_escape "$BACKUP_FILE")" \
      "$(file_size "$BACKUP_FILE")" \
      "$(if [ "$BACKUP_OK" = "sí" ]; then printf 'true'; else printf 'false'; fi)")
  fi

  if [ -n "$HTTP_CODE" ]; then
    # "seconds" va ENTRE COMILLAS a propósito: con locale de coma decimal
    # (`time_total` = "0,189") un número JSON sin comillas sería inválido.
    http_json=$(printf '{"code": %s, "seconds": "%s"}' "$HTTP_CODE" "${HTTP_TIME:-}")
  fi

  {
    printf '{\n'
    printf '  "script": "%s",\n' "$SCRIPT_NAME"
    printf '  "version": "%s",\n' "$SCRIPT_VERSION"
    printf '  "generated_at": "%s",\n' "$TS_UTC"
    printf '  "hostname": "%s",\n' "$(json_escape "$HOSTNAME_S")"
    printf '  "portal": "%s",\n' "$(json_escape "$PORTAL")"
    printf '  "env_file": "%s",\n' "$(json_escape "$ENV_ABS")"
    printf '  "url": "%s",\n' "$(json_escape "${URL:-}")"
    printf '  "php": "%s",\n' "$(json_escape "$(php -v 2>/dev/null | head -n 1 || true)")"
    printf '  "reference_fingerprint": "%s",\n' "$REF_FINGERPRINT"
    printf '  "fingerprint": %s,\n' "$fp_json"
    printf '  "backup": %s,\n' "$bkp_json"
    printf '  "http": %s,\n' "$http_json"
    printf '  "checks": [\n'
    i=1
    while [ "$i" -le 6 ]; do
      st=$(cat "$WORK/state$i" 2>/dev/null) || st="$ICON_FAIL"
      de=$(cat "$WORK/detail$i" 2>/dev/null) || de=""
      sep=","
      if [ "$i" -eq 6 ]; then sep=""; fi
      blk="true"
      if [ "$i" -eq 6 ]; then blk="false"; fi
      printf '    {"n": %s, "title": "%s", "status": "%s", "state": "%s", "blocking": %s, "detail": "%s"}%s\n' \
        "$i" "$(json_escape "$(point_title "$i")")" "$(status_of "$st")" "$st" "$blk" \
        "$(json_escape "$de")" "$sep"
      case "$st" in
        "$ICON_OK") ok=$((ok + 1)) ;;
        "$ICON_WARN") warn=$((warn + 1)) ;;
        *) fail=$((fail + 1)) ;;
      esac
      i=$((i + 1))
    done
    printf '  ],\n'
    printf '  "summary": {"ok": %s, "warn": %s, "fail": %s, "blocking_points": "1-5", "informational_points": "6", "exit_code": %s}\n' \
      "$ok" "$warn" "$fail" "$(compute_exit)"
    printf '}\n'
  } > "$path" 2>/dev/null || {
    printf '%s: aviso: no se pudo escribir el JSON en %s\n' "$SCRIPT_NAME" "$path" >&2
    return 0
  }

  JSON_PATH="$path"
  printf '%s: informe JSON escrito en %s\n' "$SCRIPT_NAME" "$path" >&2
}

# ----------------------------------------------------------------------------
# Código de salida: 0 solo si los puntos BLOQUEANTES (1-5) quedaron en ✅.
# El punto 6 es informativo y nunca contribuye al exit 1.
# ----------------------------------------------------------------------------
compute_exit() {
  local i=1
  local st=""
  local rc=0
  while [ "$i" -le 5 ]; do
    st=$(cat "$WORK/state$i" 2>/dev/null) || st=""
    if [ "$st" != "$ICON_OK" ]; then
      rc=1
    fi
    i=$((i + 1))
  done
  printf '%s\n' "$rc"
}

# ----------------------------------------------------------------------------
# Localización de la carpeta del portal
# ----------------------------------------------------------------------------
find_portal() {
  local d=""
  local i=0
  d=$(pwd -P 2>/dev/null) || d="$PWD"
  while [ "$i" -le 5 ]; do
    if [ -f "$d/artisan" ]; then
      printf '%s\n' "$d"
      return 0
    fi
    if [ "$d" = "/" ]; then
      break
    fi
    d=$(dirname "$d")
    i=$((i + 1))
  done
  return 1
}

resolve_portal() {
  local found=""
  local here=""

  if [ -n "$PORTAL_OPT" ]; then
    found=$(abspath "$PORTAL_OPT") || found="$PORTAL_OPT"
    if [ ! -d "$found" ]; then
      die "la ruta de --portal no es un directorio: $found"
    fi
    if [ ! -f "$found/artisan" ]; then
      die "no hay 'artisan' en '$found': esa no parece la carpeta del portal (revisa --portal)"
    fi
  else
    here=$(pwd -P 2>/dev/null) || here="$PWD"
    found=$(find_portal) || found=""
    if [ -z "$found" ]; then
      die "no se encontró 'artisan' subiendo 5 niveles desde '$here'. Indica la carpeta del portal con --portal /ruta/al/portal"
    fi
  fi

  # Normaliza: sin barra final (excepto la raíz).
  case "$found" in
    /) PORTAL="/" ;;
    */) PORTAL="${found%/}" ;;
    *) PORTAL="$found" ;;
  esac
}

# ----------------------------------------------------------------------------
# Directorio temporal de trabajo y limpieza
# ----------------------------------------------------------------------------
setup_work() {
  local i=1
  local cand=""

  # Tres intentos, de menos a más invasivo:
  #   1) mktemp sobre TMPDIR (o /tmp);
  #   2) un directorio con el PID bajo TMPDIR o /tmp;
  #   3) un directorio oculto en la carpeta del portal (último recurso).
  for cand in "${TMPDIR:-/tmp}" "/tmp" "${HOME:-}" "$PORTAL"; do
    [ -n "$cand" ] || continue
    [ -d "$cand" ] || continue

    WORK=$(mktemp -d "$cand/checklist-app-key.XXXXXX" 2>/dev/null) || WORK=""
    if [ -n "$WORK" ] && [ -d "$WORK" ]; then
      break
    fi
    WORK=""

    WORK="$cand/checklist-app-key.$$"
    if mkdir -p "$WORK" 2>/dev/null && [ -d "$WORK" ]; then
      break
    fi
    WORK=""
  done

  if [ -z "$WORK" ] || [ ! -d "$WORK" ]; then
    die "no se pudo crear un directorio temporal de trabajo (probado TMPDIR, /tmp, \$HOME y la carpeta del portal). Revisa los permisos de escritura."
  fi

  while [ "$i" -le 6 ]; do
    printf '%s\n' "$ICON_FAIL" > "$WORK/state$i"
    printf '%s\n' "no ejecutado" > "$WORK/detail$i"
    : > "$WORK/body$i.md"
    i=$((i + 1))
  done
}

cleanup() {
  if [ -n "${TESTFILE:-}" ] && [ -f "${TESTFILE:-}" ]; then
    rm -f "$TESTFILE" 2>/dev/null || true
  fi
  if [ -n "${WORK:-}" ] && [ -d "${WORK:-}" ]; then
    # Solo se borra un directorio que este script creó (contiene la marca).
    case "$WORK" in
      *checklist-app-key*) rm -rf "$WORK" 2>/dev/null || true ;;
    esac
  fi
}
trap cleanup EXIT HUP INT TERM

# ----------------------------------------------------------------------------
# Ayuda y argumentos
# ----------------------------------------------------------------------------
usage() {
  cat <<'TXT'
checklist-app-key.sh — comprobación previa a la rotación de APP_KEY (Portal REM)

NO rota nada. Comprueba los 6 puntos del checklist de la sección 2 de
docs/seguridad/rotar-app-key-produccion.md y emite un informe markdown.
Nunca imprime el valor de APP_KEY: solo su huella (12 caracteres) y su longitud.

Uso:
  bash checklist-app-key.sh [--url https://dominio.cl/login] [--portal /ruta/al/portal] [--json] [--out RUTA]

Opciones:
  --url URL      URL de /login para el punto 3 (curl, máx. 15 s, sin -k).
                 Si se omite, el punto 3 queda como "no comprobado".
  --portal RUTA  Carpeta que contiene artisan.
                 Si se omite, se busca subiendo hasta 5 niveles desde el
                 directorio actual.
  --json         Escribe además el informe como JSON (por defecto: solo markdown).
  --out RUTA     Ruta del JSON. Implica --json.
  -h, --help     Muestra esta ayuda y no ejecuta ninguna comprobación.

Salida:
  Informe markdown por stdout. Código 0 si los 6 puntos quedan en ✅,
  código 1 si alguno queda en ⚠️ o ⛔.

Ejemplo:
  bash checklist-app-key.sh --url https://rem.ejemplo.cl/login --portal /var/www/portal
TXT
}

parse_args() {
  while [ $# -gt 0 ]; do
    case "$1" in
      --url)
        [ $# -ge 2 ] || die "--url necesita un valor (por ejemplo https://dominio.cl/login)"
        URL="$2"
        shift 2
        ;;
      --url=*)
        URL="${1#*=}"
        shift
        ;;
      --portal)
        [ $# -ge 2 ] || die "--portal necesita una ruta"
        PORTAL_OPT="$2"
        shift 2
        ;;
      --portal=*)
        PORTAL_OPT="${1#*=}"
        shift
        ;;
      --json)
        JSON_OUT=1
        shift
        ;;
      --out)
        [ $# -ge 2 ] || die "--out necesita una ruta de archivo"
        OUT_PATH="$2"
        JSON_OUT=1
        shift 2
        ;;
      --out=*)
        OUT_PATH="${1#*=}"
        JSON_OUT=1
        shift
        ;;
      -h|--help)
        usage
        exit 0
        ;;
      *)
        printf '%s: error: opción desconocida: %s\n' "$SCRIPT_NAME" "$1" >&2
        printf 'Usa --help para ver el modo de uso.\n' >&2
        exit 1
        ;;
    esac
  done

  if [ -n "$URL" ]; then
    case "$URL" in
      http://*|https://*) ;;
      *) die "el valor de --url debe empezar por http:// o https:// (recibido: $URL)" ;;
    esac
  fi
}

# ----------------------------------------------------------------------------
# Principal: todas las comprobaciones son independientes; ninguna aborta el resto
# ----------------------------------------------------------------------------
main() {
  local rc=0

  parse_args "$@"
  resolve_portal
  setup_work

  ME_USER=$(id -un 2>/dev/null) || ME_USER=""
  if [ -z "$ME_USER" ]; then ME_USER=$(whoami 2>/dev/null) || ME_USER="desconocido"; fi
  HOSTNAME_S=$(hostname 2>/dev/null) || HOSTNAME_S=""
  if [ -z "$HOSTNAME_S" ]; then HOSTNAME_S=$(uname -n 2>/dev/null) || HOSTNAME_S="desconocido"; fi
  TS_UTC=$(date -u '+%Y-%m-%dT%H:%M:%SZ' 2>/dev/null) || TS_UTC="desconocida"

  # Cada punto es independiente: un fallo se registra, no corta el informe.
  check_env_route
  check_backup
  check_url
  check_key_fingerprint
  check_write_perms
  check_config_cache

  if [ "$JSON_OUT" -eq 1 ]; then
    write_json
  fi

  render_report

  rc=$(compute_exit)
  exit "$rc"
}

main "$@"
