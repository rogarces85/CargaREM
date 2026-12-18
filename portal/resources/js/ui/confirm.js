/**
 * Confirmación de acciones destructivas (observación de la auditoría visual).
 *
 * Cualquier formulario con `data-confirmar="…"` pide confirmación antes de
 * enviarse. Se usa el diálogo nativo del navegador: no requiere marcado extra,
 * no introduce HTML dinámico y el foco y el teclado los gestiona el propio
 * navegador. Si la persona cancela, `preventDefault` detiene el envío y los
 * demás listeners de `submit` no se ejecutan.
 *
 * No se aplica a formularios normales: solo a los que llevan el atributo.
 */
export function initConfirmaciones() {
  document.querySelectorAll('form[data-confirmar]').forEach((formulario) => {
    formulario.addEventListener('submit', (evento) => {
      const mensaje = formulario.dataset.confirmar;

      if (mensaje && !window.confirm(mensaje)) {
        evento.preventDefault();
        evento.stopImmediatePropagation();
      }
    });
  });
}
