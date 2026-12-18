/**
 * Barra lateral.
 *
 * Dos comportamientos distintos que comparten el mismo marcado:
 *
 *   Escritorio  la barra se colapsa a un riel de iconos. El estado se guarda
 *               en localStorage y se aplica antes del paint desde el script en
 *               línea, así que aquí solo se alterna.
 *
 *   Móvil       la barra entra y sale del lienzo con una capa oscura detrás.
 *               No se guarda: al abrir la página siguiente debe empezar cerrada.
 *
 * La fuente de verdad del estado abierto/cerrado es la clase en <html>, igual
 * que en el tema. Así el CSS puede responder sin que el JS toque estilos.
 */
const STORAGE_KEY = 'rem-sidebar';
const root = document.documentElement;

function isMobile() {
  return !window.matchMedia('(min-width: 64rem)').matches;
}

/**
 * En móvil, una barra cerrada sigue en el árbol de accesibilidad aunque el
 * `transform` la saque de la vista: el tabulador la recorre y un lector de
 * pantalla la lee. `inert` la saca de ambos. En escritorio no se aplica nunca,
 * porque ahí la barra es el riel visible.
 */
function setInert(sidebar, cerrada) {
  if (!sidebar) {
    return;
  }

  if (cerrada && isMobile()) {
    sidebar.setAttribute('inert', '');
  } else {
    sidebar.removeAttribute('inert');
  }
}

/**
 * VIS-15: con el panel móvil abierto, el resto de la página queda inerte.
 *
 * El lienzo (`[data-shell]`), el enlace «Saltar al contenido» y la capa oscura
 * salen del orden de tabulación, de la interacción y del árbol de accesibilidad.
 * Solo queda alcanzable la barra lateral. El clic fuera se sigue atendiendo en
 * el listener de documento de `initSidebar`, porque un nodo inerte no recibe el
 * evento pero sí lo recibe su ancestro no inerte.
 */
function setFondoInerte(abierto) {
  const inerte = abierto && isMobile();

  document.querySelectorAll('[data-shell], [data-sidebar-overlay], .skip-link').forEach((nodo) => {
    if (inerte) {
      nodo.setAttribute('inert', '');
    } else {
      nodo.removeAttribute('inert');
    }
  });
}

/**
 * VIS-13: el estado visual del riel lo pone el script anti-flash antes de que
 * este módulo exista. Los atributos del botón de colapso se alinean aquí, en el
 * arranque, y después de cada clic. Si no, una barra restaurada como colapsada
 * seguía anunciando «Colapsar» y `aria-expanded="true"`.
 */
function syncCollapseButtons() {
  const colapsado = root.classList.contains('sidebar-collapsed');
  const etiqueta = colapsado ? 'Expandir la barra lateral' : 'Colapsar la barra lateral';

  document.querySelectorAll('[data-sidebar-collapse]').forEach((boton) => {
    boton.setAttribute('aria-expanded', String(!colapsado));
    boton.setAttribute('aria-label', etiqueta);
    boton.setAttribute('title', etiqueta);
  });
}

function setExpanded(sidebar, abierto) {
  document.querySelectorAll('[data-sidebar-toggle]').forEach((boton) => {
    boton.setAttribute('aria-expanded', String(abierto));
  });

  if (sidebar) {
    sidebar.dataset.state = abierto ? 'open' : 'closed';
  }

  setInert(sidebar, !abierto);
  setFondoInerte(abierto);
}

function closeMobile(sidebar, devolverFoco = true) {
  root.classList.remove('sidebar-open');
  setExpanded(sidebar, false);

  // setExpanded ya retiró `inert` del lienzo: el disparador puede recibir foco.
  if (devolverFoco) {
    document.querySelector('[data-sidebar-toggle]')?.focus({ preventScroll: true });
  }
}

function openMobile(sidebar) {
  root.classList.add('sidebar-open');
  setExpanded(sidebar, true);

  // Devolver el foco al primer enlace es lo esperable al abrir un panel de
  // navegación, y evita que el tabulador se pierda detrás de la capa oscura.
  sidebar?.querySelector('a, button')?.focus({ preventScroll: true });
}

export function initSidebar() {
  const sidebar = document.querySelector('[data-sidebar]');
  const overlay = document.querySelector('[data-sidebar-overlay]');

  document.querySelectorAll('[data-sidebar-toggle]').forEach((boton) => {
    boton.addEventListener('click', () => {
      if (root.classList.contains('sidebar-open')) {
        closeMobile(sidebar);
      } else {
        openMobile(sidebar);
      }
    });
  });

  document.querySelectorAll('[data-sidebar-close]').forEach((boton) => {
    boton.addEventListener('click', () => closeMobile(sidebar));
  });

  overlay?.addEventListener('click', () => closeMobile(sidebar));

  // La capa oscura está inerte mientras el panel está abierto; el clic llega al
  // documento y este listener cierra el panel igual. Los clics dentro de la
  // barra (enlaces, botón de cierre) siguen su curso normal.
  document.addEventListener('click', (evento) => {
    // El clic que abre el panel nace en el botón de la cabecera y sigue
    // burbujeando hasta aquí cuando el panel ya está abierto: se ignora para
    // que no lo cierre en el mismo gesto. Los clics dentro de la barra tampoco
    // son «fuera».
    if (evento.target.closest?.('[data-sidebar-toggle]')) {
      return;
    }

    if (root.classList.contains('sidebar-open') && sidebar && !sidebar.contains(evento.target)) {
      closeMobile(sidebar);
    }
  });

  // Colapso a riel: solo en escritorio.
  document.querySelectorAll('[data-sidebar-collapse]').forEach((boton) => {
    boton.addEventListener('click', () => {
      const colapsado = root.classList.toggle('sidebar-collapsed');

      localStorage.setItem(STORAGE_KEY, colapsado ? 'collapsed' : 'expanded');
      syncCollapseButtons();
    });
  });

  // Grupos colapsables del menú.
  document.querySelectorAll('[data-nav-group-toggle]').forEach((boton) => {
    boton.addEventListener('click', () => {
      const abierto = boton.getAttribute('aria-expanded') === 'true';

      boton.setAttribute('aria-expanded', String(!abierto));

      const lista = document.getElementById(boton.getAttribute('aria-controls'));

      if (lista) {
        lista.hidden = abierto;
      }
    });
  });

  // Escape cierra el panel móvil; en escritorio no hace nada.
  document.addEventListener('keydown', (evento) => {
    if (evento.key === 'Escape' && root.classList.contains('sidebar-open')) {
      // closeMobile ya devuelve el foco al disparador.
      closeMobile(sidebar);
    }
  });

  // Al cambiar de punto de corte, el estado móvil deja de tener sentido. Se
  // vuelve a cerrar (en escritorio eso deja la barra visible y sin inert; en
  // móvil, la saca del foco y del árbol de accesibilidad). No se roba el foco.
  window.matchMedia('(min-width: 64rem)').addEventListener('change', () => {
    closeMobile(sidebar, false);
  });

  syncCollapseButtons();
  setExpanded(sidebar, !isMobile());
}
