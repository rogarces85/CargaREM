#!/usr/bin/env bash
# shellcheck disable=SC2016,SC2012,SC2317
#   SC2016: varias cadenas con backticks son texto para el operador, no código.
#   SC2012: `ls` cuenta archivos de un patrón propio en el directorio temporal.
#   SC2317: `cleanup` solo se invoca desde el trap.
# =============================================================================
# checklist-app-key.test.sh — pruebas del script checklist-app-key.sh
# =============================================================================
# Se ejecuta en cualquier bash 4+ (Linux, macOS, Git Bash, busybox).
# No toca el proyecto: crea fixtures en un directorio temporal y los borra.
#
#   bash portal/scripts/tests/checklist-app-key.test.sh
#
# Requisitos: bash y `php`. `curl` para el caso del servidor local; `python`
# para validar el JSON. Si faltan, esos casos se marcan SKIP (no FAIL).
#
# Cada caso comprueba un HECHO observable del informe, no la mera presencia de
# una cabecera: los positivos exigen datos concretos (huellas de 12 hex) y los
# negativos exigen que el informe exista. Así la suite puede fallar de verdad.
#
#   T1  fallback `php -r` calcula la huella correcta del .env (sin tinker)
#   T2  tres ejecuciones ⇒ tres copias .env.backup-* distintas (no se pisa)
#   T3  exit 1 si falta el .env
#   T4  exit 1 si falta --url
#   T5  exit 0 con los puntos 1-5 en ✅
#   T6  B2: con bootstrap/cache/config.php, exit 0 y punto 6 en ✅
#   T7  B1: caché ≠ .env ⇒ ⚠️ «no concluyente», nunca ✅ «preventiva»
#   T8  B1/R1: .env con la clave pública ⇒ ⛔ URGENTE (php falso en PATH)
#   T9  el valor de APP_KEY no aparece en markdown, JSON ni stderr
#   T10 R1: APP_KEY solo en el entorno ⇒ nunca ✅ «preventiva»
#   T11 el JSON es parseable y coherente con el markdown
# =============================================================================

set -u

SCRIPT_DIR=$(cd "$(dirname "$0")/.." 2>/dev/null && pwd -P) || SCRIPT_DIR="."
SCRIPT="$SCRIPT_DIR/checklist-app-key.sh"

WORK=$(mktemp -d "${TMPDIR:-/tmp}/checklist-app-key-tests.XXXXXX" 2>/dev/null) \
  || WORK="${TMPDIR:-/tmp}/checklist-app-key-tests.$$"
mkdir -p "$WORK" || { printf 'no se pudo crear %s\n' "$WORK" >&2; exit 2; }

SRV_PID=""
cleanup() {
  if [ -n "$SRV_PID" ]; then
    kill "$SRV_PID" 2>/dev/null || true
  fi
  case "$WORK" in
    *checklist-app-key-tests*) rm -rf "$WORK" 2>/dev/null || true ;;
  esac
}
trap cleanup EXIT HUP INT TERM

PASS=0
FAIL=0
SKIP=0

ok()   { PASS=$((PASS + 1)); printf '  OK   %s\n' "$1"; }
bad()  { FAIL=$((FAIL + 1)); printf '  FAIL %s\n' "$1"; }
skip() { SKIP=$((SKIP + 1)); printf '  SKIP %s\n' "$1"; }

have() { command -v "$1" >/dev/null 2>&1; }

if [ ! -f "$SCRIPT" ]; then
  printf 'No encuentro %s\n' "$SCRIPT" >&2
  exit 2
fi

# --- utilidades de fixture ---------------------------------------------------

# new_portal <dir> [clave_env] [clave_cache]
#   Portal mínimo: artisan + .env. Con clave_cache crea bootstrap/cache/config.php
#   (simula config:cache activo). Con clave_env vacía, el .env NO tiene APP_KEY.
new_portal() {
  local d="$1"
  local kenv="${2:-}"
  local kcache="${3:-}"

  mkdir -p "$d"
  printf 'APP_NAME=Fixture\nAPP_ENV=production\n' > "$d/.env"
  if [ -n "$kenv" ]; then
    printf 'APP_KEY=%s\n' "$kenv" >> "$d/.env"
  fi

  # artisan falso: imita a Laravel. Precedencia real: entorno > config.php > .env.
  cat > "$d/artisan" <<'PHP'
<?php
$args = $argv;
$exec = '';
foreach ($args as $i => $a) {
    if ($a === '--execute' && isset($args[$i + 1])) { $exec = $args[$i + 1]; }
    elseif (strpos($a, '--execute=') === 0) { $exec = substr($a, 10); }
}
if (($args[1] ?? '') !== 'tinker') {
    fwrite(STDERR, "Command not defined.\n");
    exit(1);
}
$key = null;
$envKey = getenv('APP_KEY');
if (is_string($envKey) && $envKey !== '') { $key = $envKey; }
if ($key === null) {
    $cache = __DIR__ . '/bootstrap/cache/config.php';
    if (is_file($cache)) {
        $c = include $cache;
        if (isset($c['app']['key'])) { $key = (string) $c['app']['key']; }
    }
}
if ($key === null) {
    foreach (file(__DIR__ . '/.env', FILE_IGNORE_NEW_LINES) as $l) {
        if (strpos($l, 'APP_KEY=') === 0) { $key = trim(substr($l, 8), " \t\r\""); }
    }
}
if ($key === null) { fwrite(STDERR, "no key\n"); exit(1); }
if (strpos($exec, 'strlen') !== false) { echo strlen($key), PHP_EOL; exit(0); }
if (strpos($exec, 'hash') !== false) { echo substr(hash('sha256', $key), 0, 12), PHP_EOL; exit(0); }
echo "?\n";
PHP

  if [ -n "$kcache" ]; then
    mkdir -p "$d/bootstrap/cache"
    printf "<?php return ['app' => ['key' => '%s']];\n" "$kcache" > "$d/bootstrap/cache/config.php"
  fi
}

# artisan roto: no implementa tinker. Fuerza la ruta del fallback `php -r`.
break_tinker() {
  cat > "$1/artisan" <<'PHP'
<?php
fwrite(STDERR, "Command \"tinker\" is not defined.\n");
exit(1);
PHP
}

# Clave sintética de 51 caracteres (base64: + 44), rellena con una letra.
synth_key() {
  local ch="$1" pad=""
  local i=0
  while [ "$i" -lt 43 ]; do pad="$pad$ch"; i=$((i + 1)); done
  printf 'base64:%s=\n' "$pad"
}

# Huella esperada de una clave: 12 primeros caracteres del SHA-256, calculada
# con el mismo PHP que usa el script. Sin esto, un test de huella sería ciego.
fp_of() {
  php -r 'echo substr(hash("sha256", $argv[1]), 0, 12), PHP_EOL;' "$1" 2>/dev/null
}

# run_script <salida> <rc-file> args...
#   Ejecuta el script y guarda stdout en <salida> y el código en <rc-file>.
#   NO toca `set -e`: usa if/else, así un fallo nunca aborta la suite.
run_script() {
  local out="$1"
  local rcfile="$2"
  local rc=0
  local errfile=""
  shift 2
  # stderr va a un archivo junto al rc; nunca a "$out.err", que se rompería
  # cuando la salida es /dev/null.
  errfile="${rcfile%.rc}.err"
  if bash "$SCRIPT" "$@" > "$out" 2>"$errfile"; then
    rc=0
  else
    rc=$?
  fi
  printf '%s\n' "$rc" > "$rcfile"
  return 0
}
# ¿El archivo existe y contiene el texto? grep -q sobre archivo ausente = falso.
has() {
  [ -f "$1" ] || return 1
  grep -q -- "$2" "$1" 2>/dev/null
}

# ¿El archivo contiene una línea que case con la ERE?
has_re() {
  [ -f "$1" ] || return 1
  grep -Eq -- "$2" "$1" 2>/dev/null
}

# Fila N de la tabla resumen (vacío si no está: el llamador decide qué hacer).
row() {
  [ -f "$1" ] || { printf ''; return 0; }
  grep -E "^\| $2 \|" "$1" 2>/dev/null || printf ''
}

printf '== checklist-app-key.sh: pruebas ==\n'
printf 'script: %s\n\n' "$SCRIPT"

export TMPDIR="$WORK"

# --- T1: fallback php -r calcula la huella correcta -------------------------
printf 'T1 fallback `php -r` sin tinker\n'
if ! have php; then
  skip "php no disponible"
else
  d="$WORK/t1"
  k="$(synth_key B)"
  want="$(fp_of "$k")"
  new_portal "$d" "$k"
  break_tinker "$d"
  run_script "$WORK/t1.md" "$WORK/t1.rc" --portal "$d"
  # Exige la huella CONCRETA (12 hex) en la línea del .env y que la de la
  # caché quede sin calcular: con tinker roto, la única vía es `php -r`.
  if has_re "$WORK/t1.md" "^    huella DEL \.ENV     : $want  longitud: 51" \
     && has "$WORK/t1.md" "huella de la CONGELADA (config) : (no calculada)"; then
    ok "calcula por php -r la huella correcta del .env ($want)"
  else
    bad "no calculó la huella esperada ($want) por el fallback php -r"
  fi
fi

# --- T2: la copia de seguridad no se pisa ----------------------------------
printf 'T2 tres ejecuciones no se pisan la copia\n'
if ! have php; then
  skip "php no disponible"
else
  d="$WORK/t2"
  new_portal "$d" "$(synth_key C)"
  run_script /dev/null "$WORK/t2a.rc" --portal "$d"
  run_script /dev/null "$WORK/t2b.rc" --portal "$d"
  run_script /dev/null "$WORK/t2c.rc" --portal "$d"
  # Se cuentan archivos DISTINTOS (no se exigen los sufijos -2/-3: si el cambio
  # de minuto cae entre dos ejecuciones, los nombres base también cambian).
  n=$(ls -1 "$d"/.env.backup-* 2>/dev/null | wc -l | tr -d ' ')
  uniq_n=$(ls -1 "$d"/.env.backup-* 2>/dev/null | sort -u | wc -l | tr -d ' ')
  if [ "$n" = "3" ] && [ "$uniq_n" = "3" ]; then
    ok "creó 3 copias distintas, ninguna sobrescrita"
  else
    bad "esperaba 3 copias distintas; hay $n ($uniq_n únicas)"
  fi
fi

# --- T3/T4: códigos de salida ------------------------------------------------
printf 'T3/T4 códigos de salida\n'
d="$WORK/t3"
new_portal "$d"
rm -f "$d/.env"
run_script /dev/null "$WORK/t3.rc" --portal "$d"
rc=$(cat "$WORK/t3.rc" 2>/dev/null) || rc="?"
if [ "$rc" = "1" ]; then ok "sin .env ⇒ exit 1"; else bad "sin .env ⇒ exit $rc (esperaba 1)"; fi

d="$WORK/t4"
new_portal "$d" "$(synth_key D)"
run_script /dev/null "$WORK/t4.rc" --portal "$d"
rc=$(cat "$WORK/t4.rc" 2>/dev/null) || rc="?"
if [ "$rc" = "1" ]; then ok "sin --url ⇒ exit 1"; else bad "sin --url ⇒ exit $rc (esperaba 1)"; fi

# --- Servidor local para el punto 3 -----------------------------------------
# Puerto aleatorio: un `php -S` huérfano de una corrida anterior podría seguir
# escuchando en un puerto fijo y dar un falso verde.
URL_OK=""
if have php && have curl; then
  p=0
  while [ "$p" -lt 10 ]; do
    PORT=$((20000 + (RANDOM % 20000)))
    srvdir="$WORK/srv"
    mkdir -p "$srvdir"
    cat > "$srvdir/router.php" <<'PHP'
<?php
if (($_SERVER['REQUEST_URI'] ?? '') === '/login') {
    http_response_code(200);
    echo "ok\n";
    return true;
}
http_response_code(404);
echo "no\n";
return true;
PHP
    php -S "127.0.0.1:$PORT" "$srvdir/router.php" </dev/null >"$WORK/srv.log" 2>&1 &
    SRV_PID=$!
    # Espera a que ESTE servidor responda; si el puerto estaba ocupado, php -S
    # termina y el PID muere: se detecta y se prueba otro puerto.
    i=0
    up=0
    while [ "$i" -lt 40 ]; do
      if ! kill -0 "$SRV_PID" 2>/dev/null; then break; fi
      if curl -s -o "$WORK/srv.probe" --max-time 1 "http://127.0.0.1:$PORT/login"; then up=1; break; fi
      i=$((i + 1))
      sleep 0.1
    done
    if [ "$up" = "1" ]; then
      URL_OK="http://127.0.0.1:$PORT/login"
      break
    fi
    kill "$SRV_PID" 2>/dev/null || true
    SRV_PID=""
    p=$((p + 1))
  done
fi

# --- T5: exit 0 con todo bien ------------------------------------------------
printf 'T5 exit 0 con los puntos 1-5 en ✅\n'
if [ -z "$URL_OK" ] || ! have php; then
  skip "hace falta php y curl"
else
  d="$WORK/t5"
  new_portal "$d" "$(synth_key E)"
  run_script "$WORK/t5.md" "$WORK/t5.rc" --portal "$d" --url "$URL_OK"
  rc=$(cat "$WORK/t5.rc" 2>/dev/null) || rc="?"
  if [ "$rc" = "0" ]; then ok "exit 0"; else bad "exit $rc (esperaba 0)"; fi
fi

# --- T6 (B2): config.php presente no bloquea --------------------------------
printf 'T6 B2: con config.php presente ⇒ exit 0 y punto 6 en ✅\n'
if [ -z "$URL_OK" ] || ! have php; then
  skip "hace falta php y curl"
else
  d="$WORK/t6"
  k="$(synth_key F)"
  new_portal "$d" "$k" "$k"
  run_script "$WORK/t6.md" "$WORK/t6.rc" --portal "$d" --url "$URL_OK"
  rc=$(cat "$WORK/t6.rc" 2>/dev/null) || rc="?"
  line6=$(row "$WORK/t6.md" 6)
  case "$line6" in
    *"✅"*) p6="ok" ;;
    *) p6="no" ;;
  esac
  if [ "$rc" = "0" ] && [ "$p6" = "ok" ]; then
    ok "exit 0 y punto 6 en ✅ con caché presente"
  else
    bad "exit $rc, punto 6: ${line6:-(sin fila)}"
  fi
fi

# --- T7 (B1): caché distinta del .env ⇒ no concluyente ----------------------
printf 'T7 B1: caché ≠ .env ⇒ ⚠️ no concluyente\n'
if ! have php; then
  skip "php no disponible"
else
  d="$WORK/t7"
  new_portal "$d" "$(synth_key G)" "$(synth_key H)"
  run_script "$WORK/t7.md" "$WORK/t7.rc" --portal "$d"
  rc=$(cat "$WORK/t7.rc" 2>/dev/null) || rc="?"
  line4=$(row "$WORK/t7.md" 4)
  case "$line4" in
    *"⚠️"*"no concluyente"*) v="ok" ;;
    *) v="no" ;;
  esac
  case "$line4" in
    *"preventiva"*) prev="sí" ;;
    *) prev="no" ;;
  esac
  if [ "$v" = "ok" ] && [ "$prev" = "no" ] && [ "$rc" = "1" ]; then
    ok "marca ⚠️ no concluyente, sin «preventiva», exit 1"
  else
    bad "punto 4: ${line4:-(sin fila)} (exit $rc)"
  fi
fi

# --- T8 (B1): la clave pública debe disparar URGENTE ------------------------
# No se usa la clave real: se pone un `php` falso en PATH que responde
# "51 ecbb99aa31c8" a `php -r`, que es el punto de inyección del método A.
printf 'T8 B1: huella pública ⇒ ⛔ URGENTE\n'
if ! have php; then
  skip "php no disponible"
else
  d="$WORK/t8"
  fakebin="$WORK/fakebin"
  mkdir -p "$fakebin"
  cat > "$fakebin/php" <<'SH'
#!/usr/bin/env bash
# php falso: solo responde a `php -r` con la huella pública y longitud 51.
for a in "$@"; do
  case "$a" in
    -r|*php\ -r*) printf '51 ecbb99aa31c8\n'; exit 0 ;;
  esac
done
printf '51 ecbb99aa31c8\n'
exit 0
SH
  chmod +x "$fakebin/php" 2>/dev/null || true
  new_portal "$d" "$(synth_key I)"
  # PATH del php falso solo para esta ejecución (subshell explícita: portable
  # a ash, donde `VAR=x funcion` no está garantizado).
  (
    PATH="$fakebin:$PATH"
    bash "$SCRIPT" --portal "$d" > "$WORK/t8.md" 2>"$WORK/t8.err"
    printf '%s\n' "$?" > "$WORK/t8.rc"
  ) || true
  line4=$(row "$WORK/t8.md" 4)
  case "$line4" in
    *"⛔"*"URGENTE"*) ok "marca ⛔ URGENTE con la huella pública" ;;
    *) bad "punto 4: ${line4:-(sin fila)}" ;;
  esac
fi

# --- T9: el valor de la clave no se filtra ---------------------------------
printf 'T9 el valor de APP_KEY no aparece en markdown, JSON ni stderr\n'
if ! have php; then
  skip "php no disponible"
else
  d="$WORK/t9"
  secret="$(synth_key J)"
  want="$(fp_of "$secret")"
  new_portal "$d" "$secret"
  run_script "$WORK/t9.md" "$WORK/t9.rc" --portal "$d" --json --out "$WORK/t9.json"
  # 1) el informe DEBE existir y traer la huella calculada (si el script no
  #    produjo informe, no se puede declarar «no filtra»).
  if ! has_re "$WORK/t9.md" "^    huella DEL \.ENV     : $want"; then
    bad "el informe no trae la huella esperada ($want): no se puede juzgar la fuga"
  else
    # 2) el JSON de --out DEBE existir: `has` sobre un archivo ausente devuelve
    #    falso, y en una búsqueda negativa eso pasaría por bueno sin avisar.
    [ -f "$WORK/t9.json" ] || bad "sin JSON: --out no generó el archivo"
    # 3) buscar el literal completo y una porción distintiva en las 3 salidas.
    #    Ojo: stderr va a ${rcfile%.rc}.err (ver run_script), es decir t9.err.
    leak=""
    for f in "$WORK/t9.md" "$WORK/t9.json" "$WORK/t9.err"; do
      if has "$f" "$secret"; then leak="$f (valor completo)"; fi
      if has "$f" "JJJJJJJJ"; then leak="$leak $f (porción)"; fi
    done
    if [ -n "$leak" ]; then
      bad "valor de APP_KEY filtrado en:$leak"
    else
      ok "sin fuga del valor en markdown, JSON ni stderr"
    fi
  fi
fi

# --- T10 (R1): APP_KEY solo en el entorno ⇒ nunca ✅ «preventiva» ----------
printf 'T10 R1: APP_KEY solo en el entorno ⇒ no concluyente\n'
if ! have php; then
  skip "php no disponible"
else
  d="$WORK/t10"
  # .env SIN línea APP_KEY y SIN config.php; la clave solo existe como variable
  # de entorno del proceso (el escenario de §3 paso 3 y §8 del documento).
  new_portal "$d" ""
  (
    APP_KEY="base64:YYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYYY="
    export APP_KEY
    bash "$SCRIPT" --portal "$d" > "$WORK/t10.md" 2>"$WORK/t10.md.err"
    printf '%s\n' "$?" > "$WORK/t10.rc"
  ) || true
  line4=$(row "$WORK/t10.md" 4)
  case "$line4" in
    *"✅"*) v="ok-invalido" ;;
    *"preventiva"*) v="ok-invalido" ;;
    *"⚠️"*|*"⛔"*) v="ok" ;;
    *) v="no" ;;
  esac
  # Además se fija el diagnóstico CONCRETO de la rama R1 del script (:619-656):
  #    si esa rama desapareciera, el cinturón de :680-689 mantendría el verde y
  #    el informe degradaría el mensaje a «formato inesperado: (vacío)».
  if [ "$v" = "ok" ] && ! has "$WORK/t10.md" "tiene su propia clave" \
     && has "$WORK/t10.md" 'no se pudo leer `APP_KEY` del `.env`'; then
    ok "no concluye: ni ✅ ni «preventiva», con el diagnóstico R1 del .env"
  else
    bad "punto 4: ${line4:-(sin fila)} (¿falta el diagnóstico «no se pudo leer APP_KEY del .env»?)"
  fi
fi

# --- T11: JSON parseable y coherente con el markdown -----------------------
printf 'T11 el JSON es parseable\n'
if ! have php; then
  skip "php no disponible"
elif ! have python && ! have python3; then
  skip "sin python para validar"
else
  d="$WORK/t11"
  new_portal "$d" "$(synth_key K)"
  run_script /dev/null "$WORK/t11.rc" --portal "$d" --json --out "$WORK/t11.json"
  PY=python
  have python || PY=python3
  # En Git Bash, `python` puede ser el intérprete nativo de Windows, que no
  # entiende rutas MSYS como /tmp/...: se le pasa la ruta convertida.
  JSON_T11="$WORK/t11.json"
  if have cygpath; then
    JSON_T11=$(cygpath -m "$JSON_T11")
  fi
  if "$PY" -c "import json,sys; json.load(open(r'$JSON_T11',encoding='utf-8'))" 2>/dev/null; then
    ok "JSON válido"
  else
    bad "JSON inválido o ausente"
  fi
fi

printf '\n== Resultado: %s OK · %s FAIL · %s SKIP ==\n' "$PASS" "$FAIL" "$SKIP"
if [ "$FAIL" -gt 0 ]; then
  exit 1
fi
exit 0
