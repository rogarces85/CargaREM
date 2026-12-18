/**
 * Avisos efímeros.
 *
 * Origen de los mensajes:
 *   1. Descargas del servidor: `session('ok')` y `$errors`. El layout los deja
 *      en `[data-flashes]` como hijos con `data-type` y `data-message`.
 *   2. Acciones del cliente: un elemento con `data-toast` y opcionalmente
 *      `data-toast-type` dispara un aviso al hacer clic.
 *   3. Código: `window.remToast('mensaje', 'error')`.
 *
 * Notyf se carga aparte con `import()`. Son ~7 KB que la mayoría de las
 * páginas no necesita hasta que hay algo que anunciar, y en esta aplicación
 * hay algo que anunciar en casi todas… pero sigue valiendo la pena porque el
 * primer mensaje casi nunca aparece antes de una interacción.
 */
let notyf = null;

/*
 * VIS-21: todos los tipos son descartables. El tiempo automático lo maneja
 * `programarCierre`, no Notyf: su temporizador interno no se puede pausar ni
 * consultar. Por eso cada aviso se abre con `duration: 0` y aquí se lleva la
 * cuenta restante, que se detiene mientras el puntero está encima o el foco de
 * teclado está dentro (el botón de cerrar es enfocable).
 */
const TYPES = {
  success: { duration: 4500, dismissible: true },
  error: { duration: 8000, dismissible: true },
  info: { duration: 5000, dismissible: true },
};

async function instance() {
  if (notyf) {
    return notyf;
  }

  const { Notyf } = await import('notyf');

  notyf = new Notyf({
    duration: 4500,
    ripple: false,
    dismissible: true,
    position: { x: 'right', y: 'top' },
    types: Object.entries(TYPES).map(([type, opciones]) => ({ type, ...opciones })),
  });

  return notyf;
}

function programarCierre(avisos, notificacion, nodo, duracion) {
  if (!nodo) {
    // Sin nodo no hay eventos de puntero ni foco que escuchar; al menos se
    // conserva el cierre automático.
    window.setTimeout(() => avisos.dismiss(notificacion), duracion);

    return;
  }

  const botonCerrar = nodo.querySelector('.notyf__dismiss-btn');

  if (botonCerrar) {
    botonCerrar.setAttribute('type', 'button');
    botonCerrar.setAttribute('aria-label', 'Cerrar aviso');
  }

  let restante = duracion;
  let inicio = Date.now();
  let temporizador = null;
  let terminado = false;
  let sobre = false;
  let enfocado = false;

  const cancelar = () => {
    if (temporizador !== null) {
      window.clearTimeout(temporizador);
      temporizador = null;
    }
  };

  const cerrar = () => {
    cancelar();
    terminado = true;

    if (nodo.isConnected) {
      avisos.dismiss(notificacion);
    }
  };

  const pausar = () => {
    if (terminado || temporizador === null) {
      return;
    }

    cancelar();
    restante = Math.max(0, restante - (Date.now() - inicio));
  };

  const reanudar = () => {
    if (terminado || temporizador !== null || sobre || enfocado || !nodo.isConnected) {
      return;
    }

    if (restante <= 0) {
      cerrar();

      return;
    }

    inicio = Date.now();
    temporizador = window.setTimeout(cerrar, restante);
  };

  nodo.addEventListener('mouseenter', () => {
    sobre = true;
    pausar();
  });

  nodo.addEventListener('mouseleave', () => {
    sobre = false;
    reanudar();
  });

  nodo.addEventListener('focusin', () => {
    enfocado = true;
    pausar();
  });

  nodo.addEventListener('focusout', (evento) => {
    if (!nodo.contains(evento.relatedTarget)) {
      enfocado = false;
      reanudar();
    }
  });

  botonCerrar?.addEventListener('click', () => {
    terminado = true;
    cancelar();
  });

  temporizador = window.setTimeout(cerrar, restante);
}

/**
 * Muestra un aviso. No lanza si Notyf falla al cargar: un aviso que no aparece
 * no debe romper la página que el usuario vino a usar.
 */
export async function toast(message, type = 'success') {
  if (!message) {
    return;
  }

  try {
    const avisos = await instance();
    const metodo = typeof avisos[type] === 'function' ? type : 'success';
    const duracion = (TYPES[metodo] ?? TYPES.success).duration;

    // `duration: 0` desactiva el setTimeout interno de Notyf; el nuestro es
    // pausable. El nodo recién insertado es el último del contenedor.
    const notificacion = avisos[metodo]({ message, duration: 0 });
    const nodo = document.querySelector('.notyf .notyf__toast:last-child');

    programarCierre(avisos, notificacion, nodo, duracion);
  } catch (error) {
    console.error('[avisos] no se pudo cargar Notyf', error);
  }
}

export function initToasts() {
  window.remToast = toast;

  // 1. Mensajes que vienen del servidor.
  const contenedor = document.querySelector('[data-flashes]');

  if (contenedor) {
    Array.from(contenedor.querySelectorAll('[data-message]')).forEach((nodo, indice) => {
      // Escalonar evita que dos avisos se apilen encima y se tapan.
      window.setTimeout(() => {
        toast(nodo.dataset.message, nodo.dataset.type || 'success');
      }, indice * 250);
    });
  }

  // 2. Mensajes disparados por un clic.
  document.querySelectorAll('[data-toast]').forEach((elemento) => {
    elemento.addEventListener('click', () => {
      toast(elemento.dataset.toast, elemento.dataset.toastType || 'success');
    });
  });
}
