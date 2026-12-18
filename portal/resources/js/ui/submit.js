/**
 * Estado de carga de formularios que envían archivos (VIS-18).
 *
 * No cambia el envío normal: escucha `submit`, que el navegador solo emite
 * después de validar los campos obligatorios, y a partir de ahí:
 *
 *   - marca el formulario con `aria-busy="true"`;
 *   - deshabilita el botón para impedir un segundo envío;
 *   - cambia su etiqueta visible a «Enviando…»;
 *   - escribe el mismo texto en `[data-estado-formulario]`, que es una región
 *     `role="status"` para lectores de pantalla.
 *
 * El botón no tiene `name`, así que deshabilitarlo no quita ningún dato del
 * envío. Si el navegador vuelve a mostrar la página desde su caché
 * (`pageshow`), se restaura el estado para que el formulario siga siendo usable.
 *
 * Marcado esperado:
 *   <form data-formulario-carga data-estado-cargando="Enviando…">
 *     <button type="submit"><span data-texto-boton>Subir y validar</span></button>
 *     <p role="status" data-estado-formulario class="sr-only"></p>
 *   </form>
 */
export function initFormulariosCarga() {
  document.querySelectorAll('form[data-formulario-carga]').forEach((formulario) => {
    const boton = formulario.querySelector('button[type="submit"]');

    if (!boton) {
      return;
    }

    const etiqueta = boton.querySelector('[data-texto-boton]');
    const estado = formulario.querySelector('[data-estado-formulario]');
    const textoOriginal = etiqueta ? etiqueta.textContent : boton.textContent;
    const mensaje = formulario.dataset.estadoCargando || 'Enviando…';
    let enviando = false;

    formulario.addEventListener('submit', (evento) => {
      if (enviando) {
        evento.preventDefault();

        return;
      }

      enviando = true;
      formulario.setAttribute('aria-busy', 'true');
      boton.disabled = true;
      boton.setAttribute('aria-disabled', 'true');

      if (etiqueta) {
        etiqueta.textContent = mensaje;
      } else {
        boton.textContent = mensaje;
      }

      if (estado) {
        estado.textContent = mensaje;
      }
    });

    window.addEventListener('pageshow', () => {
      if (!enviando) {
        return;
      }

      enviando = false;
      formulario.removeAttribute('aria-busy');
      boton.disabled = false;
      boton.removeAttribute('aria-disabled');

      if (etiqueta) {
        etiqueta.textContent = textoOriginal;
      } else {
        boton.textContent = textoOriginal;
      }

      if (estado) {
        estado.textContent = '';
      }
    });
  });
}
