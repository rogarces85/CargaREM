---
type: constitution
title: Cargas — Constitution
description: "Los principios no negociables que toda fase rsc-sdd obedece. Stack de trabajo (C-021): Laravel 13.48.0 + PHP 8.6.0 (mínimo ^8.3) + MariaDB 13.1.2 local / MySQL 8 CI + Tailwind CSS 4.3.5 + Vite 6.4.6, login propio (Fortify retirado); producción por confirmar. Alcance vigente: MVP v3."
tags: [sdd, constitution, cargas, rem, mvp-v3]
timestamp: 2026-12-18T12:00:00Z
topic: sdd
version: v7.0.0
---

# Cargas — Constitution

> Version: v7.0.0 · Ratified: 2026-11-06 · Last amended: 2026-12-18
> Principios no negociables que toda fase rsc-sdd obedece. El detalle técnico vive en
> `02-DOCS/wiki/stack/` y `02-DOCS/wiki/dominio/`; este archivo ratifica el principio y enlaza el detalle.
>
> **Alcance.** Rige el portal REM de envío por establecimiento en su **v3.0**
> (`specs/MVP_V3.md`) y la documentación técnica de Cargas REM. No rige el ejecutable WinForms
> existente, que se documenta pero no se modifica aquí.

## 0. Decisión de stack — CERRADA (C-015; actualizada por C-021, 2026-12-18; capa UI enmendada por C-019)

La decisión está tomada y **probada en código**. El portal se desarrolla y prueba sobre **Laravel 13.48.0 con PHP 8.6.0** de trabajo; Composer exige `php: ^8.3` (C-021). La capa UI sigue siendo **Tailwind CSS 4.3.5 + componentes Blade propios** (C-019).

### Stack de trabajo (verificado el 2026-12-18)

| Capa | Tecnología | Versión |
|---|---|---|
| Lenguaje | PHP | **8.6.0** de trabajo; mínimo de Composer `^8.3` |
| Framework | Laravel | **13.48.0** |
| Base de datos | MariaDB (local) / MySQL (CI) | MariaDB **13.1.2** en local; MySQL **8** en CI (GitHub Actions); `cargas_rem`, `utf8mb4` |
| Autenticación | Login propio (`LoginController`) | **Fortify retirado**: sin passkeys ni WebAuthn |
| UI | **Tailwind CSS v4 + componentes Blade propios** | **4.3.5** (C-019) |
| Compilación de assets | Vite | **6.4.6**, en local; despliegue pensado para producción sin Node, pendiente de confirmar el servidor con TI |
| Iconos | **Lucide** (SVG inyectado) | — (C-019) |
| Gráficos | ApexCharts, diferido y acotado | — (C-019) |
| Tipografía | Inter Variable, self-hosted | — (C-019) |
| JS | Vanilla ES modules, compilado con Vite | Artefacto estático; sin Node exigido en el servidor |
| Pruebas y análisis | PHPUnit / Larastan | PHPUnit **12.5.50**; Larastan **3.16.0** (PHPStan 2.4.0), nivel 5 con baseline |

**Evidencia:** `portal/composer.lock`, `portal/package-lock.json`, `portal/phpstan.neon`. En local, con los fixtures de paridad disponibles, la suite pasa **662 tests y 2358 aserciones** (los 4 tests de `ParidadValidadorTest` aportan 7 aserciones y no se omiten; medido el 2026-12-18 tras H4). En CI, sin esos fixtures, la proyección es **662 tests, 2351 aserciones y 4 omitidos** (2358 − 7 aserciones de paridad), pendiente de confirmar en el primer run tras publicar H4, con PHP 8.6 (setup-php resolvió 8.6.1 al 2026-12-18) y MySQL 8. Fortify no ofrece soporte para Laravel 13; el login y el logout propios los atiende `LoginController`.

### Producción — pendiente de confirmar

**Producción no está confirmada con este stack.** TI no ha validado PHP 8.6, Laravel 13, la base de datos ni el resto del stack para el servidor, y el código nuevo (H0–H2) **no está desplegado**. La confirmación de PHP 8.2 del 12-nov-2026 pertenece al canon anterior (C-015) y no cubre el stack de trabajo actual. No se afirma versión alguna de PHP, base de datos o framework en producción hasta que TI lo confirme. Ver [Despliegue pendiente](../../../README.md#despliegue-pendiente) y [`portal/SECURITY.md`](../../../portal/SECURITY.md).

### Historia de la decisión (no vigente)

- **C-015 (2026-11-11, v4.0.0):** eligió Laravel 12.72 sobre PHP 8.2. TI confirmó PHP 8.2 el 2026-11-12 para ese canon. La evidencia está en [`docs/stack/prototipo-laravel-12.md`](../../../docs/stack/prototipo-laravel-12.md) y [`docs/infra/solicitud-php-82-ti.md`](../../../docs/infra/solicitud-php-82-ti.md), ambos marcados como históricos.
- **C-021 (2026-12-18, v7.0.0):** actualiza el canon al stack de trabajo verificado: Laravel 13.48.0, PHP 8.6.0 (mínimo `^8.3`), PHPUnit 12.5.50, Larastan 3.16.0, Tailwind CSS 4.3.5 y Vite 6.4.6; retira Fortify y adopta login propio con `LoginController`. Registro completo en `02-DOCS/wiki/sdd/decisions.md`.

### Enmienda de la capa UI (C-019, 2026-11-16)

El canon de UI original era **AdminLTE 3.2 (Bootstrap 4)**. Se reemplaza por **Tailwind CSS v4 + componentes Blade propios**. El backend —Laravel, PHP, MySQL— no cambia.

**Motivo.** `portal/resources/css/app.css` ya compila Tailwind v4 en cada build y ningún layout lo usaba: la capa compilada se generaba y se descartaba. El portal arrastraba además **tres** capas de assets distintos (`adminlte/`, `adminlte.v3.backup/`, `adminlte4_extracted/`), FontAwesome como fuente de iconos y `yajra/laravel-datatables-oracle` con **0 referencias en `portal/app`**.

**Lo que la enmienda no autoriza.** Ningún framework de JavaScript (React, Vue, Alpine, htmx). Ningún componente que dependa de red en el cliente. **No se exige Node en el servidor:** Vite compila en local y `portal/public/build/` se sube como artefacto estático, igual que los assets que reemplaza. El despliegue está pensado para producción sin Node; que el servidor final no tenga Node está pendiente de confirmar con TI.

**Consecuencia para el despliegue.** Todo cambio de UI exige `npm run build` antes de publicar. Si `portal/public/build/` no se sube, el portal queda sin estilos. Es un paso obligatorio del checklist, no opcional.

> El plan histórico completo está en `02-DOCS/feature-rediseno-ui-clinova.md` (marcado como histórico; su ejecución quedó recogida en C-019 y el canon vigente es esta Constitución v7.0.0).

### La consecuencia que se acepta a sabiendas

**El despliegue del stack nuevo requiere que TI confirme y habilite PHP `^8.3` (versión de trabajo 8.6.0) en el servidor.** La confirmación de PHP 8.2 del 12-nov-2026 satisfizo el requisito de C-015, no el de C-021: con Laravel 13.48.0 el despliegue queda pendiente hasta que TI confirme el runtime y el resto del stack. El requisito queda escrito para que nadie lo olvide al cambiar de servidor o de versión.

Es una decisión deliberada. La alternativa —Laravel 8 con 5 avisos sin parche— se evaluó y se rechazó en C-014.

**Antecedente histórico:** [`docs/infra/solicitud-php-82-ti.md`](../../../docs/infra/solicitud-php-82-ti.md) es la solicitud enviada el 2026-11-11 y la respuesta de TI del 2026-11-12. Se conserva marcada como histórica.

> El camino hasta C-015 está documentado en [`docs/stack/prototipo-laravel-12.md`](../../../docs/stack/prototipo-laravel-12.md) (histórico): por qué se descartaron Laravel 10 y 11, qué costó la migración y qué trampas aparecieron. La actualización posterior a Laravel 13.48.0 / PHP 8.6.0 es C-021.

## 1. Stack y restricciones del entorno

1. **Ningún PR introduce un framework, runtime o dependencia de lenguaje mientras D-STACK esté
   abierta.** Se permite documentación, diagramas y prototipos descartables que no entren a
   `main`. Evidencia de la restricción: `02-DOCS/wiki/stack/restricciones-servidor.md`.
2. **Todo candidato de stack debe correr dentro de las restricciones confirmadas** del servidor.
   La evidencia histórica del 2026-11-06 (Ubuntu 20.04, Apache 2.4 `mod_php`, PHP 7.4.3,
   MySQL 8.0.42 `utf8mb4`, acceso solo FTP, sin SSH confirmado, `upload_max_filesize=2M`,
   `post_max_size=8M`) se conserva en `02-DOCS/wiki/stack/restricciones-servidor.md`; las
   restricciones vigentes para el stack nuevo deben reconfirmarse con TI. Si un candidato no cabe,
   primero se cambia la restricción con TI y se registra la decisión; no se asume que "el servidor
   se actualizará".

   > **Nota (C-015 y C-021):** con C-015 TI confirmó PHP 8.2 el 12-nov-2026 para el canon
   > Laravel 12.72; el requisito de entonces quedó satisfecho. C-021 (2026-12-18) actualizó el
   > stack de trabajo a Laravel 13.48.0 con PHP 8.6.0 (mínimo `^8.3`). Esa confirmación **no
   > cubre** el stack nuevo: **producción está pendiente de confirmar con TI** y el código nuevo
   > no se ha desplegado. No se asume nada sobre el servidor; la evidencia histórica del
   > servidor está en `02-DOCS/wiki/stack/restricciones-servidor.md`.
3. **El camino crítico de validación no depende de cron, cola persistente, worker ni shell remoto.**
   La validación ocurre dentro de la petición. Las tareas opcionales —reportes, recordatorios,
   limpieza— pueden usar cron, y el sistema debe funcionar si cron no está disponible. Si se
   necesita concurrencia, se usa un lock con límite explícito.
4. **El despliegue es reproducible con los artefactos construidos en local** (dependencias, assets
   precompilados, migraciones). Si hay SSH se usa `git` + `composer` + `artisan`; si no, se sube el
   árbol completo por FTP y una ruta de migración protegida de un solo uso.
5. **El almacén del portal debe soportar escritura concurrente de varios usuarios y `utf8mb4`.**
   Una base Access por archivo queda descartada como almacén del portal; el Access existente es
   fuente histórica, no destino.

## 2. Calidad

6. **Toda regla de validación V0–V11 tiene: un código `ENV-###` único, una severidad asignada y al
   menos un test que la dispare.** El catálogo está en
   `backup_documentacion/MODULO_M7_PROFUNDIZADO.md` §20.1 y la síntesis en
   `02-DOCS/wiki/dominio/validacion-rem.md`.
7. **Toda transición de estado —válida y prohibida— tiene un test.** El estado del envío solo lo
   escribe un servicio único de transición; ningún controlador ni modelo escribe la columna
   `estado` directamente. Estados y guardas: `MODULO_M7_PROFUNDIZADO.md` §5.
8. **Cada permiso de la matriz RBAC tiene un test positivo y uno negativo**, incluidos el
   aislamiento entre establecimientos y la prohibición de autoaprobación del revisor
   (RN-ENV-1, RN-ENV-7).
9. **No se fusiona con la suite en rojo.** No hay umbral de cobertura global; lo que no puede faltar
   es el test de la regla, transición o permiso que el cambio toca.
10. **La paridad con ValidadorRem se prueba con *golden files*.** Un cambio en la lectura o
    interpretación de celdas (V6–V8) exige comparar contra la salida del escritorio sobre archivos
    reales anonimizados, con tolerancia 0 en numéricos. Sin paridad, el cambio no se fusiona.
    Procedimiento: `02-DOCS/wiki/dominio/validacion-rem.md` §4.

## 3. Convenciones

11. **Idioma:** tablas, columnas, valores de estado y textos de interfaz en español; clases,
    métodos y variables en inglés. Una API pública puede usar inglés, pero el mensaje al usuario
    final es español.
12. **Errores:** todo error de validación o de aplicación que llegue al usuario lleva código
    (`ENV-###` o `APP-###`), severidad y una acción sugerida, en español. Sin mensajes genéricos
    tipo "Error inesperado" sin código.
13. **Commits:** `gitmoji + Conventional Commits`, resumen en imperativo y alcance corto
    (`✨ feat(envios): valida cabecera sin coordenadas rígidas`). No hay hook que lo imponga en
    OpenCode: se verifica en `review`.
14. **Contrato de descargas:** toda descarga de archivo o reporte usa
    `Content-Disposition: attachment`, `X-Content-Type-Options: nosniff` y la policy del envío. El
    MVP v2 no tiene paquete, manifiesto ni API de puente.

## 4. Ramas y entrega

15. **El trabajo va en una rama y entra por pull request.** `main` está cerrada para el agente.
    Antes de cada cambio de código se elige rama: la actual, una nueva o desbloquear `main`.
16. **La autoría de git es de la persona.** Sin `Co-Authored-By` de una IA y sin pie
    "generated with". Se verifica en `ship`.
17. **No se edita producción por FTP sin commit.** Un hotfix subido a mano debe quedar commiteado
    en la misma sesión; si no, se revierte.

## 5. Seguridad y privacidad

18. **Aislamiento por establecimiento en la consulta, no en la vista.** Cada consulta y cada
    descarga aplican el alcance del usuario en el servidor, en cada petición (RN-ENV-1, RN-ENV-9).
19. **Los archivos viven fuera de la raíz pública**, con nombre generado, permisos restrictivos y
    descarga autenticada con `Content-Disposition: attachment`. Las macros de `.xlsm` nunca se
    ejecutan; su presencia se registra como advertencia. **Nunca se copia código, configuración o
    `.env` a una carpeta servida.**
20. **Ningún secreto se commitea.** Credenciales en `.env` (ignorado) o en
    `01-TOOLS/<proveedor>/.env`. En producción `APP_DEBUG=false` y sin `phpinfo` ni páginas de
    diagnóstico: cualquier archivo de diagnóstico se borra en la misma sesión.
21. **La auditoría es *append-only*.** Login, subida, descarga, validación, observación,
    aprobación, reapertura, apertura de plazo y uso del Validador quedan registrados; no se edita ni se
    borra desde la interfaz (RN-ENV-3). La reapertura existe desde la v3 y siempre lleva motivo.
22. **Datos REM = confidenciales.** El repositorio no contiene archivos reales, `.mdb`, `.sql` con
    datos, credenciales ni `.env`. Los logs no guardan contenido de celdas ni observaciones
    completas. Antes de producción hay revisión legal de privacidad y retención (Ley 21.719).

## 6. UX y accesibilidad

23. **Línea base WCAG 2.2 AA:** navegación por teclado, foco visible, etiquetas de formulario,
    contraste suficiente y mensajes asociados al campo. Usar un framework CSS no exime: la
    conformidad se verifica, no se hereda del framework.
24. **La interfaz siempre muestra el período y el establecimiento activos.** Se confirma solo lo
    irreversible (aprobar). Un encargado nuevo completa un envío con la guía en
    menos de 15 minutos.

## 7. Rendimiento

25. **Presupuestos medibles, no aspiraciones:** subida de un archivo de ~1,6 MB p95 < 5 s en red
    interna; validación de un archivo p95 < 90 s y < 512 MB de memoria; detalle de envío p95 <
    1,5 s; bandeja de 100 envíos p95 < 2 s; completitud de un Servicio de Salud p95 < 2 s. Máximo
    2 validaciones concurrentes con lock y espera de 10 s.

## 8. Conocimiento y decisiones

26. **Toda decisión significativa se registra** en `02-DOCS/wiki/sdd/decisions.md` con fecha,
    opciones consideradas y por qué. La constitución es el registro de mayor orden.
27. **Los documentos canónicos no se duplican.** `specs/MVP_V2.md` es la fuente del portal v2;
    `informe.md` y `stack_modulo_envio.md` documentan el sistema de escritorio. La wiki enlaza y
    sintetiza. Mapa: `02-DOCS/wiki/index.md`.
28. **En ASDD no se escribe código antes de la spec aprobada.** En cambios simples (FTD) basta el
    documento de feature con intención, alcance, checklist y evidencia.

## 9. Capa de presentación

29. **El estado del dominio se pinta con tokens semánticos, nunca con clases construidas en
    tiempo de ejecución.** Tailwind compila a partir del código fuente: una clase interpolada en
    Blade (`bg-{{ $estado }}`) no existe en el CSS compilado y el elemento queda sin estilo. Todo
    estado pasa por un mapa explícito o por un componente con variantes declaradas. Lo mismo vale
    para los colores literales en el marcado: prohibidos.
30. **Cada estado del dominio se distingue por texto además de por color.** Un semáforo que solo
    cambia de color es ilegible para daltonismo y para una impresión en blanco y negro.
31. **La capa de presentación no introduce JavaScript de terceros sin registrar la decisión.** Un
    framework de interfaz, un motor de tablas o una librería de gráficos se evalúa en
    `decisions.md` antes de entrar. Los presupuestos del principio 25 aplican al peso que la
    librería agregue al cliente.

## 10. Módulos laterales y alcance por asignación

32. **El módulo Validador no interviene en el proceso estadístico.** Revisa un archivo suelto con
    las reglas de calidad de la Unidad y registra su uso; no crea envíos, no cambia estados y no
    escribe en `envios`, `envio_archivos`, `validaciones` ni `envio_transiciones`. Toda
    funcionalidad de «ayuda» que alguien pida se evalúa primero contra esta regla: si necesita
    cambiar el estado de un envío, no es un módulo lateral, es parte del flujo y se especifica como
    tal.
33. **El alcance es la asignación explícita.** Un revisor o un encargado alcanza exactamente los
    establecimientos que el administrador le asignó; sin asignación no alcanza ninguno, y ese caso
    se avisa en vez de caer a «todos». La regla vive en un solo lugar (`App\Dominio\Alcance`) y se
    aplica en la consulta, nunca en la vista.

## Definition of Done (la barra que `verify` ejecuta)

Un cambio se entrega solo si TODO se cumple:

- [ ] No introduce stack mientras D-STACK esté abierta (principio 1).
- [ ] Corre dentro de las restricciones confirmadas o la restricción cambió por decisión (2–5).
- [ ] Las migraciones corren en la base de pruebas (MySQL 8); si prepara producción, también contra la base de trabajo (10, 25).
- [ ] Cada regla, transición o permiso tocado tiene su test en verde (6–9).
- [ ] Si tocó lectura de celdas, hay comparación contra *golden files* (10).
- [ ] Identificadores, errores y commits siguen las convenciones (11–14).
- [ ] Va en rama, con PR, autoría humana (15–17).
- [ ] Aislamiento, archivos, secretos y auditoría cumplen (18–22).
- [ ] Accesibilidad y presupuestos de rendimiento se cumplen donde apliquen (23–25).
- [ ] Los estados usan tokens y se distinguen sin color; ninguna clase CSS se construye en Blade (29–31).
- [ ] El módulo Validador sigue aislado del flujo y su uso queda registrado (32).
- [ ] El alcance por asignación se aplica en la consulta y el revisor sin asignación no ve nada (33, 18).
- [ ] La decisión quedó registrada (26–28).

## Amendment log (append-only)

| Date | Version | Change | Why |
|------|---------|--------|-----|
| 2026-11-06 | draft | Borrador generado por `rsc onboard`. | El piso SDD necesita constitución. |
| 2026-11-06 | v1.0.0 | Ratificada la constitución inicial con 28 principios. El stack queda explícitamente abierto (D-STACK). | Cierre de la fase `constitution`; el usuario aún no decide stack y pidió dejarlo pendiente. |
| 2026-11-06 | v1.0.0 (ratificación) | El usuario ratificó la v1.0.0 sin cambios (C-006). | Cierre formal de la fase `constitution`. |
| 2026-11-06 | v2.0.0 | **MAJOR.** Cierra D-STACK y agrega el canon de stack (§0). Actualiza los principios 1–3: se permite código de aplicación, se relaja la prohibición de cron a «solo tareas opcionales», y el despliegue admite SSH. Refuerza 19 y 20 con el incidente de credenciales del sistema de Observaciones. Actualiza la Definition of Done. Reemplaza v1.0.0. | Investigación de 5 opciones, evidencia de campo en `estadisticas.ssosorno.cl` y decisión explícita del usuario (C-007). |
| 2026-11-06 | **v3.0.0** | **MAJOR.** **Reabre D-STACK** y elimina el canon de stack (§0). La confirmación de PHP 7.4.3 invalida la decisión C-007. Los principios 1–3 vuelven a su forma restrictiva. Se registra C-009. Reemplaza v2.0.0. | Diagnóstico directo en `sist_envios` devuelve PHP 7.4.3. La evidencia de PHP 8.2 pertenecía a otro vhost. |
| 2026-11-10 | **v3.1.0** | **MAJOR.** **Cierra D-STACK (C-010)** con canon: Laravel 8.83 + PHP 7.4.3 + MySQL 8 + AdminLTE 3.2. Principio 1 ya no bloquea código de aplicación. Se registra C-010 en `decisions.md`. Reemplaza v3.0.0. | TI confirmó que no hay PHP-FPM 8.3 ni actualización de servidor; PHP 7.4.3 es la realidad del vhost principal. |
| 2026-11-11 | **v3.2.0** | **MAJOR.** **Reabre D-STACK (C-014)** y retira el canon cerrado. Principio 1 vuelve a bloquear código de aplicación. `portal/` queda provisional y congelado. Se pide PHP 8.2 a TI para poder subir a Laravel 12.68+, primera rama sin avisos. Reemplaza v3.1.0. | `composer audit` sobre el proyecto real: Laravel 8.83.29 tiene 5 avisos abiertos, uno crítico, y no recibirá parches (EOL). La decisión C-010 no había evaluado ese costo. |
| 2026-11-11 | **v4.0.0** | **MAJOR.** **Cierra D-STACK (C-015)** con canon **Laravel 12.72 + PHP 8.2 + MySQL 8 + AdminLTE 3.2**. Principio 1 deja de bloquear. `portal/` pasa a Laravel 12. Se acepta que el despliegue espera a que TI habilite PHP 8.2. Reemplaza v3.2.0. | Prototipo en `portal-l12/` con Laravel 12.72.0 y `composer audit` sin avisos. Laravel 10 y 11 descartados por seguir afectados. |
| 2026-11-13 | **v4.1.0** | **MINOR.** Reduce el alcance al MVP v2: retira el contrato del puente y la confirmación de carga, deja un solo Servicio de Salud y actualiza el documento canónico a `specs/MVP_V2.md`. | Decisión C-017 y reunión interna: el sistema hacía más de lo necesario. |
| 2026-11-14 | **v4.2.0** | **MINOR.** Alineación con `specs/MVP_V2.md` (14-11): principios 21 y 24 sin reapertura ni anulación; la auditoría incorpora el CRUD de usuarios, catálogos y períodos; la Definition of Done fija MySQL 8 como base de pruebas. | C-018: el documento del 14-11 recorta la superficie del MVP y retira las operaciones de excepción. |
| 2026-11-16 | **v5.0.0** | **MAJOR.** **Enmienda la capa UI del canon (§0):** AdminLTE 3.2 (Bootstrap 4) → **Tailwind CSS v4 + componentes Blade propios**, con Lucide, ApexCharts diferido e Inter self-hosted. El backend no cambia. Agrega **§9 Capa de presentación** con los principios 29–31 (sin clases construidas en Blade, estado legible sin color, dependencias de cliente registradas) y una línea nueva en la Definition of Done. Actualiza el principio 23, que invocaba a AdminLTE por su nombre. Reemplaza v4.2.0. | C-019. `portal/resources/css/app.css` ya compilaba Tailwind v4 en cada build sin que ningún layout lo cargara; el portal arrastraba tres juegos de assets de AdminLTE, FontAwesome como fuente y una dependencia de DataTables con 0 usos. El plan está en `02-DOCS/feature-rediseno-ui-clinova.md`. |
| 2026-11-26 | **v6.0.0** | **MAJOR.** Alcance a la **v3** (`specs/MVP_V3.md`). Agrega **§10 Módulos laterales y alcance por asignación** con los principios 32 (el Validador no interviene en el flujo) y 33 (el alcance es la asignación explícita, en la consulta y sin caer a «todos»). Amplía el 21: la reapertura existe y lleva motivo; la auditoría incorpora aperturas de plazo y uso del Validador. Agrega dos líneas a la Definition of Done. Reemplaza v5.0.0. | C-020. La Unidad pidió reparto de la revisión por establecimiento, excepciones de plazo, corrección posterior a la aprobación, serie P semestral, calendario automático, panel con indicadores y un módulo de calidad aislado. Todo eso cambia el alcance y el modelo de acceso, no el stack. |
| 2026-12-18 | **v7.0.0** | **MAJOR.** Actualiza el canon al **stack de trabajo** verificado el 2026-12-18 (C-021): **Laravel 13.48.0 + PHP 8.6.0** (Composer exige `^8.3`), MariaDB **13.1.2** en local y MySQL 8 en CI, Tailwind CSS **4.3.5**, Vite **6.4.6**, PHPUnit **12.5.50**, Larastan **3.16.0** (nivel 5 con baseline); login propio con `LoginController` y **Fortify retirado** (sin passkeys ni WebAuthn). Reescribe §0 y la nota del principio 2: separa el stack de trabajo de **producción, pendiente de confirmar con TI**; la confirmación de PHP 8.2 del 12-nov-2026 queda como historia de C-015. Conserva las enmiendas UI de C-019 y los 33 principios. Reemplaza v6.0.0. | C-021. El plan de mejora actualizó el portal a Laravel 13.48.0 y lo probó en local (PHP 8.6.0, MariaDB 13.1.2): con fixtures de paridad, **661 tests y 2354 aserciones**; y en CI (PHP 8.6 —setup-php resolvió 8.6.1 al 2026-12-18— + MySQL 8), sin esos fixtures: **661 tests, 2347 aserciones y 4 omitidos** en verde. Fortify no ofrece soporte para Laravel 13; se sustituyó por login propio. La confirmación de PHP 8.2 de TI no cubre el stack nuevo. |



