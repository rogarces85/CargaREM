# Seguridad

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
