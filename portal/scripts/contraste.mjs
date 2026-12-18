/**
 * Auditoría de contraste WCAG 2.2 sobre los tokens del sistema.
 *
 * Lee `resources/css/app.css`, extrae los bloques `:root` (claro) y `:root.dark`
 * (oscuro) y calcula el ratio de contraste de los pares que realmente usa la
 * interfaz. No necesita navegador: convierte oklch → sRGB con la fórmula de
 * Oklab, que es la misma que aplica el navegador.
 *
 * Uso:  node scripts/contraste.mjs
 *
 * Criterios (WCAG 2.2):
 *   4.5:1  texto normal (AA)
 *   3.0:1  texto grande (≥18.66px bold o ≥24px) e indicadores de interfaz (AA)
 *   3.0:1  contraste no textual — bordes, anillo de foco, series de gráficos
 *          (criterio 1.4.11)
 *
 * Las capas translúcidas (`text-sidebar-foreground/60`, `opacity: .75` del
 * placeholder) se componen en ESPACIO GAMMA, que es lo que hace el navegador.
 * Componerlas en lineal subestimaba el oscurecimiento y daba ratios falsos.
 */
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';

const aqui = dirname(fileURLToPath(import.meta.url));
const css = readFileSync(join(aqui, '..', 'resources', 'css', 'app.css'), 'utf8');

/** Extrae los tokens de un bloque, dado su selector literal. */
function bloque(selector) {
  const desde = css.indexOf(selector);

  if (desde === -1) {
    throw new Error(`No encontré el bloque ${selector}`);
  }

  const abre = css.indexOf('{', desde);
  const cierra = css.indexOf('}', abre);
  const cuerpo = css.slice(abre + 1, cierra);
  const tokens = {};

  for (const coincidencia of cuerpo.matchAll(/--([a-z0-9-]+):\s*([^;]+);/g)) {
    tokens[`--${coincidencia[1]}`] = coincidencia[2].trim();
  }

  return tokens;
}

/** oklch(L C H) → [r,g,b] en sRGB lineal 0..1. */
function oklchARgbLineal(valor) {
  const m = valor.match(/oklch\(\s*([\d.]+)%?\s+([\d.]+)\s+([\d.]+)/i);

  if (!m) {
    throw new Error(`Valor no reconocido: ${valor}`);
  }

  const L = parseFloat(m[1]) > 1 ? parseFloat(m[1]) / 100 : parseFloat(m[1]);
  const C = parseFloat(m[2]);
  const H = (parseFloat(m[3]) * Math.PI) / 180;

  const a = C * Math.cos(H);
  const b = C * Math.sin(H);

  const l_ = L + 0.3963377774 * a + 0.2158037573 * b;
  const m_ = L - 0.1055613458 * a - 0.0638541728 * b;
  const s_ = L - 0.0894841775 * a - 1.291485548 * b;

  const l3 = l_ ** 3;
  const m3 = m_ ** 3;
  const s3 = s_ ** 3;

  return [
    4.0767416621 * l3 - 3.3077115913 * m3 + 0.2309699292 * s3,
    -1.2684380046 * l3 + 2.6097574011 * m3 - 0.3413193965 * s3,
    -0.0041960863 * l3 - 0.7034186147 * m3 + 1.707614701 * s3,
  ].map((c) => Math.min(1, Math.max(0, c)));
}

/** sRGB lineal 0..1 → gamma 0..1 (la que usa el navegador al componer). */
const aGamma = (v) => (v <= 0.0031308 ? 12.92 * v : 1.055 * v ** (1 / 2.4) - 0.055);

/** sRGB gamma 0..1 → lineal 0..1. */
const aLineal = (v) => (v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4);

const luminancia = ([r, g, b]) => 0.2126 * r + 0.7152 * g + 0.0722 * b;

const contraste = (uno, otro) => {
  const a = luminancia(oklchARgbLineal(uno));
  const b = luminancia(oklchARgbLineal(otro));

  return Math.round(((Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05)) * 100) / 100;
};

/**
 * Compone una capa translúcida sobre un fondo opaco EN ESPACIO GAMMA, que es
 * lo que hace el navegador al aplicar `opacity` o un color con alfa. La
 * versión anterior componía en lineal y por eso los pares sobre tinte eran
 * aproximaciones.
 *
 * Devuelve los canales en sRGB LINEAL, así que `luminancia()` puede consumirlos
 * directamente (misma unidad que `oklchARgbLineal`).
 */
const tinte = (color, alfa, fondo) => {
  const c = oklchARgbLineal(color).map(aGamma);
  const f = oklchARgbLineal(fondo).map(aGamma);

  // Compone en gamma y vuelve a lineal, que es lo que mide luminancia().
  return c.map((v, i) => v * alfa + f[i] * (1 - alfa)).map(aLineal);
};

const contrasteTinte = (texto, color, alfa, fondo) => {
  const a = luminancia(oklchARgbLineal(texto));
  const b = luminancia(tinte(color, alfa, fondo));

  return Math.round(((Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05)) * 100) / 100;
};

/**
 * Texto con opacidad sobre un fondo: `text-sidebar-foreground/50` no es un
 * color nuevo, es el mismo token compuesto al 50 %. El navegador lo hace en
 * gamma, así que reutilizamos `tinte`.
 *
 * OJO: lo que el ojo ve es el texto YA COMPUESTO contra la superficie, no el
 * token a opacidad plena contra su propio compuesto. Comparar contra
 * `oklchARgbLineal(texto)` daría 4,30 para `sidebar-foreground/50` (pasaría)
 * cuando la medición real es 2,87: una sobreestimación de más del 50 %.
 */
const contrasteOpacidad = (texto, alfa, fondo) => {
  const a = luminancia(oklchARgbLineal(fondo));
  const b = luminancia(tinte(texto, alfa, fondo));

  return Math.round(((Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05)) * 100) / 100;
};

/**
 * Mezcla dos colores en Oklab, que es exactamente lo que hace
 * `color-mix(in oklab, A, B p%)` en CSS. Se usa para medir los estados hover
 * de los botones, donde el fondo ya no es un token plano.
 *
 * Devuelve la luminancia relativa del fondo mezclado para compararla con la
 * luminancia del texto (en sRGB lineal, igual que `oklchARgbLineal`).
 */
const oklabDe = (valor) => {
  const m = valor.match(/oklch\(\s*([\d.]+)%?\s+([\d.]+)\s+([\d.]+)/i);

  if (!m) {
    throw new Error(`Valor no reconocido: ${valor}`);
  }

  const L = parseFloat(m[1]) > 1 ? parseFloat(m[1]) / 100 : parseFloat(m[1]);
  const C = parseFloat(m[2]);
  const H = (parseFloat(m[3]) * Math.PI) / 180;

  return [L, C * Math.cos(H), C * Math.sin(H)];
};

const luminanciaDesdeOklab = ([L, a, b]) => {
  const l_ = L + 0.3963377774 * a + 0.2158037573 * b;
  const m_ = L - 0.1055613458 * a - 0.0638541728 * b;
  const s_ = L - 0.0894841775 * a - 1.291485548 * b;

  const l3 = l_ ** 3;
  const m3 = m_ ** 3;
  const s3 = s_ ** 3;

  return luminancia(
    [
      4.0767416621 * l3 - 3.3077115913 * m3 + 0.2309699292 * s3,
      -1.2684380046 * l3 + 2.6097574011 * m3 - 0.3413193965 * s3,
      -0.0041960863 * l3 - 0.7034186147 * m3 + 1.707614701 * s3,
    ].map((c) => Math.min(1, Math.max(0, c))),
  );
};

const contrasteMezclaOklab = (texto, uno, otro, proporcion) => {
  const A = oklabDe(uno);
  const B = oklabDe(otro);
  const fondo = luminanciaDesdeOklab([
    A[0] * (1 - proporcion) + B[0] * proporcion,
    A[1] * (1 - proporcion) + B[1] * proporcion,
    A[2] * (1 - proporcion) + B[2] * proporcion,
  ]);
  const textoL = luminancia(oklchARgbLineal(texto));

  return Math.round(((Math.max(textoL, fondo) + 0.05) / (Math.min(textoL, fondo) + 0.05)) * 100) / 100;
};

const pares = (t) => {
  const card = t['--card'];
  const fondo = t['--background'];
  const filas = [
    // ── Texto normal — WCAG AA, mínimo 4.5:1 ──────────────────────────────
    ['foreground / background', t['--foreground'], fondo, 4.5],
    ['foreground / card', t['--foreground'], card, 4.5],
    ['card-foreground / card', t['--card-foreground'], card, 4.5],
    ['popover-foreground / popover', t['--popover-foreground'], t['--popover'], 4.5],
    ['muted-foreground / card (incluye placeholder)', t['--muted-foreground'], card, 4.5],
    ['muted-foreground / background', t['--muted-foreground'], fondo, 4.5],
    ['secondary-foreground / secondary', t['--secondary-foreground'], t['--secondary'], 4.5],
    ['accent-foreground / accent', t['--accent-foreground'], t['--accent'], 4.5],

    // ── Barra lateral ────────────────────────────────────────────────────
    ['sidebar-foreground / sidebar', t['--sidebar-foreground'], t['--sidebar'], 4.5],
    [
      'sidebar-accent-foreground / sidebar-accent',
      t['--sidebar-accent-foreground'],
      t['--sidebar-accent'],
      4.5,
    ],
  ];

  for (const estado of ['ok', 'info', 'warn', 'danger', 'idle']) {
    filas.push([`status-${estado}-fg / card`, t[`--status-${estado}-fg`], card, 4.5]);
    filas.push([
      `status-${estado}-fg / tinte 10%`,
      contrasteTinte(t[`--status-${estado}-fg`], t[`--status-${estado}`], 0.1, card),
      null,
      4.5,
      true,
    ]);
  }

  // El tono `primary` se usa para el chip del rol administrador y su acento.
  filas.push(['primary / card', t['--primary'], card, 4.5]);
  filas.push([
    'primary / tinte 10%',
    contrasteTinte(t['--primary'], t['--primary'], 0.1, card),
    null,
    4.5,
    true,
  ]);

  /*
   * ── Texto y elementos con opacidad ──────────────────────────────────────
   * Solo los que la interfaz usa HOY. Las etiquetas del menú son /70 desde el
   * arreglo de contraste; el único /60 que queda es el icono inactivo de
   * nav-link.blade.php:25, que es un elemento gráfico de 18px y se mide contra
   * 3:1 (WCAG 1.4.11), no contra 4.5:1.
   *
   * El placeholder se mide más abajo sin composición, porque su `opacity: .75`
   * se eliminó: `--muted-foreground` se aplica a opacidad plena.
   */
  for (const [etiqueta, token, alfa, superficie, minimo] of [
    ['sidebar-foreground/70 / sidebar (etiquetas de grupo)', t['--sidebar-foreground'], 0.7, t['--sidebar'], 4.5],
    ['icono inactivo sidebar-foreground/60 / sidebar (elemento gráfico)',
      t['--sidebar-foreground'], 0.6, t['--sidebar'], 3],
  ]) {
    filas.push([etiqueta, contrasteOpacidad(token, alfa, superficie), null, minimo, true]);
  }

  /*
   * ── Contraste NO textual — WCAG 1.4.11, mínimo 3:1 ──────────────────────
   * `--input` y `--border` son el mismo valor y el campo no tiene fondo
   * propio: ese borde es el único límite visible de un input, así que también
   * entra en 1.4.11.
   *
   * El foco se dibuja con `outline` + `outline-offset: 2px` (app.css:325-329),
   * es decir POR FUERA del control: el anillo se apoya sobre el fondo de la
   * página, nunca sobre el color del propio botón. Por eso se mide `ring /
   * background` y no `ring / primary`, que comparaba dos colores que no se
   * tocan en ningún píxel.
   */
  filas.push(['input / card (borde del campo)', t['--input'], card, 3]);
  filas.push(['border / card (separadores)', t['--border'], card, 3]);
  filas.push(['ring / background (anillo de foco)', t['--ring'], fondo, 3]);
  // VIS-04: los campos viven dentro de tarjetas (`--card`), así que su anillo
  // de foco sólido también se apoya sobre esa superficie.
  filas.push(['ring / card (foco de campos y controles en tarjeta)', t['--ring'], card, 3]);

  /*
   * ── Botones de estado y contador de la campana ────────────────────────────
   * VIS-02: `.btn-warning` usaba `--foreground` sobre `--status-warn`. En claro
   * daba 7.86:1, pero en oscuro el texto casi blanco sobre ámbar caía a 1.49:1.
   * El botón usa ahora `--status-warn-foreground` (oscuro en ambos temas).
   * También se mide el hover real con `color-mix(in oklab, ...)`.
   */
  filas.push([
    'btn-warning: status-warn-foreground / status-warn',
    t['--status-warn-foreground'],
    t['--status-warn'],
    4.5,
  ]);
  filas.push([
    'btn-warning hover: status-warn-foreground / status-warn mezclado 12% con status-warn-foreground',
    contrasteMezclaOklab(
      t['--status-warn-foreground'],
      t['--status-warn'],
      t['--status-warn-foreground'],
      0.12,
    ),
    null,
    4.5,
    true,
  ]);

  // El contador de la campana es texto normal (9–11 px, negrita) sobre
  // `--status-danger`: se mide el par cruzado que la vista usa de verdad.
  filas.push([
    'campana: destructive-foreground / status-danger (contador)',
    t['--destructive-foreground'],
    t['--status-danger'],
    4.5,
  ]);

  // ── Toasts — fondo `--primary` / `--destructive` con su texto, 4.5:1 ────
  filas.push([
    'toast éxito: primary-foreground / primary',
    t['--primary-foreground'],
    t['--primary'],
    4.5,
  ]);
  filas.push([
    'toast error: destructive-foreground / destructive',
    t['--destructive-foreground'],
    t['--destructive'],
    4.5,
  ]);

  // ── Serie de gráficos — elemento gráfico, mínimo 3:1 ────────────────────
  for (let i = 1; i <= 5; i++) {
    filas.push([`chart-${i} / card`, t[`--chart-${i}`], card, 3]);
  }

  return filas;
};

function informe(nombre, tokens) {
  console.log(`\n── ${nombre} ${'─'.repeat(58 - nombre.length)}`);
  let fallos = 0;

  for (const [etiqueta, unO, otroO, minimo, esTinte] of pares(tokens)) {
    const ratio = esTinte ? unO : contraste(unO, otroO);
    const ok = ratio >= minimo;

    if (!ok) {
      fallos++;
    }

    console.log(
      `${ok ? 'PASA' : 'FALLA'}  ${ratio.toFixed(2).padStart(5)}:1  (min ${minimo})  ${etiqueta}`,
    );
  }

  return fallos;
}

const claro = bloque(':root {');
const oscuro = bloque(':root.dark {');

/*
 * Los tokens oscuros están declarados dos veces a propósito: en la clase
 * `.dark` (la pone el script anti-flash) y dentro de
 * `@media (prefers-color-scheme: dark)` con `:root:not(.light)` (para quien
 * navega sin JavaScript). Dos copias se desincronizan solas: esta comprobación
 * obliga a que digan lo mismo.
 */
const oscuroPorSistema = bloque(':root:not(.light) {');

const claves = new Set([...Object.keys(oscuro), ...Object.keys(oscuroPorSistema)]);
const discrepancias = [];

for (const clave of claves) {
  const enClase = oscuro[clave];
  const enMedia = oscuroPorSistema[clave];

  if (enClase !== enMedia) {
    discrepancias.push(`${clave}: clase="${enClase ?? '—'}" media="${enMedia ?? '—'}"`);
  }
}

console.log('\n── Paridad de los tokens oscuros ' + '─'.repeat(27));

if (discrepancias.length === 0) {
  console.log(`PASA  .dark y @media definen los mismos ${claves.size} tokens con el mismo valor.`);
} else {
  console.log('FALLA  las dos declaraciones del tema oscuro difieren:');
  discrepancias.forEach((d) => console.log(`       ${d}`));
}

const fallos = informe('Tema claro', claro) + informe('Tema oscuro', oscuro) + discrepancias.length;

// Cuántos pares cubre el instrumento. Si alguien recorta `pares()`, se nota.
const totalPares = pares(claro).length;

console.log(`\n── Resumen ${'─'.repeat(51)}`);
console.log(`Se midieron ${totalPares} pares por tema (${totalPares * 2} mediciones en total).`);
console.log(`${fallos === 0 ? 'Sin fallos de contraste ni de paridad.' : `${fallos} problema(s) encontrados.`}`);

process.exit(fallos === 0 ? 0 : 1);
