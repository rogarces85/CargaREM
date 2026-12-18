---
type: log
title: Bitácora de la wiki — Cargas
description: Registro append-only de lo que se agregó o cambió en 02-DOCS/wiki/.
tags: [log, wiki]
timestamp: 2026-11-06T14:30:00Z
topic: log
---

# Bitácora de la wiki

> Append-only. Una línea por cambio de conocimiento, con fecha y ruta.

| Fecha | Cambio | Ruta |
|---|---|---|
| 2026-11-06 | Harness rsc 4.0.5 instalado (OpenCode, flujo `branches`) | `.rsc.json`, `AGENTS.md`, `.opencode/` |
| 2026-11-06 | Constitución v1.0.0 ratificada con 28 principios; D-STACK queda abierta | `sdd/constitution.md` |
| 2026-11-06 | Registro de decisiones creado con C-001 a C-005 y D1–D14 abiertas | `sdd/decisions.md` |
| 2026-11-06 | Restricciones del servidor separadas de la decisión de stack | `stack/restricciones-servidor.md` |
| 2026-11-06 | D-STACK documentada con opciones A/B/C y criterios de cierre | `stack/decision-stack.md` |
| 2026-11-06 | Pipeline V0–V11 y paridad con *golden files* sintetizados | `dominio/validacion-rem.md` |
| 2026-11-06 | `REVIEW.md` ratificado: fallos graves, rutas a omitir, tope de nits y rutas que exigen persona | `REVIEW.md` |
| 2026-11-06 | Ratificación explícita del usuario a la constitución v1.0.0, sin enmiendas | `sdd/constitution.md` · `sdd/decisions.md` (C-006) |
| 2026-11-06 | Investigación de 5 opciones de stack con relojes de soporte verificados y evidencia HTTP del servidor | `stack/opciones-stack.md` |
| 2026-11-06 | D-STACK cerrada con la Opción A (Laravel 13 / PHP 8.3 / MySQL 8 / AdminLTE 4) | `stack/decision-stack.md` · `sdd/decisions.md` (C-007) |
| 2026-11-06 | Corrección de restricciones del servidor: PHP 7.4.3 y 2 MB dejan de ser «confirmados»; se documenta el diagnóstico sin SSH | `stack/restricciones-servidor.md` |
| 2026-11-06 | Entorno local documentado: XAMPP trae PHP 8.2.12 y MariaDB 10.4; se exige PHP 8.3 y MySQL 8 para paridad | `stack/entorno-local.md` |
| 2026-11-06 | Constitución enmendada a v2.0.0 (MAJOR): canon de stack, principios 1–3, 19 y 20, Definition of Done | `sdd/constitution.md` |
| 2026-11-06 | Decisión de MVP: L1 local con SQLite y archivos reales anonimizados desde L2 | `sdd/decisions.md` (C-008) |
| 2026-11-06 | **Diagnóstico directo**: PHP 7.4.3 confirmado en vhost principal; asunción de 8.3 era incorrecta | `stack/restricciones-servidor.md` |
| 2026-11-06 | **D-STACK reabierta** (C-009): C-007 invalidada; opciones viables A1/A2/B/C/D/E | `stack/decision-stack.md` · `sdd/decisions.md` |
| 2026-11-06 | Constitución enmendada a **v3.0.0 (MAJOR)**: elimina canon de stack, restaura principios 1–3 restrictivos | `sdd/constitution.md` |
| 2026-11-06 | Índice y decisiones actualizados a v3.0.0 / D-STACK reabierta | `index.md` · `sdd/decisions.md` |
| 2026-11-10 | **D-STACK cerrada definitivamente (C-010)**: Laravel 8.83 + PHP 7.4.3 + AdminLTE 3.2 canon | `stack/decision-stack.md` · `sdd/decisions.md` (C-010) |
| 2026-11-10 | Constitución enmendada a **v3.1.0 (MAJOR)**: D-STACK cerrada, canon Option B, Principio 1 habilita código | `sdd/constitution.md` |
| 2026-11-10 | Nomenclatura unificada: sistema legacy = "Cargas REM"; ejecutable = `ValidadorRem.exe` | `specs/AGENT.md` · `specs/SPECS.md` · `specs/TASK.md` |
| 2026-11-10 | Estrategia de ramas Git documentada: `main` protegida, `docs/constitucion-y-stack` base, `feature/*` por fase | `specs/AGENT.md` |
| 2026-11-10 | `specs/TASK.md` creado: 112 tareas atómicas F0–F6 con dependencias, verificación, DoD | `specs/TASK.md` |
| 2026-11-11 | `specs/AGENT.md` alineado al canon C-010 (Laravel 8.83 / PHP 7.4.3 / AdminLTE 3.2) y a la Constitución v3.1.0; cierra CONT-01 | `specs/AGENT.md` · `specs/PLAN.md` |
| 2026-11-11 | `specs/SPECS.md` alineado al canon C-010: stack, AdminLTE 3.2, decisiones cerradas; cierra CONT-02 | `specs/SPECS.md` · `specs/PLAN.md` |
| 2026-11-11 | `README.md` reescrito como puerta de entrada: mapa real del repo, canon C-010, estado 4/112 y próximos pasos | `README.md` |
| 2026-11-11 | Wiki: índice corregido al flujo real (sin `inbox/` ni `raw/`) y sección de `specs/` agregada | `02-DOCS/wiki/index.md` |
| 2026-11-11 | F0 completo en el papel: matriz de series, reglas de cierre e identidad/2FA redactados; andamiaje de *golden files* con `manifest.json` | `docs/validacion/` · `docs/auth/` · `tests/Parity/fixtures/` · `specs/TASK.md` |
| 2026-11-11 | Hoja de firma de una página para la severidad de los 32 `ENV-###` (24 bloqueantes, 8 advertencias) | `docs/validacion/hoja-firma-severidad.md` |
| 2026-11-11 | Harness: target `deepseek` agregado junto a `opencode`; 34 skills en `.dsh/skills/` | `.rsc.json` · `.dsh/` · `02-DOCS/wiki/harness/installation-plan.md` |
| 2026-11-11 | Entorno local verificado en la máquina: XAMPP 8.2.12 / PHP 8.2.12 / MariaDB 10.4.32, límites reales, diferencias contra producción y estrategia en dos fases (C-011) | `02-DOCS/wiki/stack/entorno-local.md` · `sdd/decisions.md` · `README.md` |
| 2026-11-11 | **Se parte de cero (C-012):** bases `cargasrem` y `cargasrem_test` respaldadas y eliminadas; catálogos a reimportar desde las Access del sistema | `docs/datos/fuentes-datos-mdb.md` · `sdd/decisions.md` · `stack/entorno-local.md` |
| 2026-11-11 | Inventario verificado de las bases Access: `Global.mdb` 185.526 prestaciones, 3.207 establecimientos (86 de Osorno), 393.053 filas de datos en 9 bases `DatosSERIE` | `docs/datos/fuentes-datos-mdb.md` |
| 2026-11-11 | **Fuente oficial de datos declarada (C-013):** `C:\Program Files (x86)\Minsal\Cargas Rem 2016`, solo lectura; las demás copias no son válidas | `docs/datos/fuentes-datos-mdb.md` · `sdd/decisions.md` |
| 2026-11-11 | Exportador `.mdb → CSV` construido y probado: 200.367 filas en 26 s desde la instalación oficial, con `manifest.json` y hashes | `01-TOOLS/rem-export/` |
| 2026-11-11 | **F1 iniciada:** Laravel 8.83.29 en `portal/`, platform PHP 7.4.3, base `cargas_rem`, `sql_mode` estricto, `America/Santiago`, locale `es`. Responde 200 por Apache | `portal/` · `specs/TASK.md` |
| 2026-11-11 | Dependencias base instaladas: spatie/permission 5.11.1, Fortify 1.19.1, DataTables 9.21.2, Sanctum 2.15.1. AdminLTE 3.2.0 en `public/assets/adminlte/`. `/health` con 2 tests | `portal/` |
| 2026-11-11 | **Riesgo de dependencias documentado:** Laravel 8.83 tiene 5 avisos abiertos (1 crítico) y PhpSpreadsheet 1.29.12 tiene 13. Se registran D15 y D16 | `docs/seguridad/dependencias-eol.md` · `sdd/decisions.md` |
| 2026-11-11 | **D16 resuelto:** PhpSpreadsheet **1.30.8** no tiene avisos (el bloqueo era de `zipstream`). Regla: ruta generada por el servidor | `docs/seguridad/dependencias-eol.md` · `portal/composer.json` |
| 2026-11-11 | **D-STACK reabierta (C-014):** no se acepta el riesgo de Laravel 8. Constitución a **v3.2.0**, F1 congelada y solicitud de PHP 8.2 a TI | `sdd/constitution.md` · `docs/infra/solicitud-php-82-ti.md` · `README.md` |
| 2026-11-11 | **Prototipo Laravel 12.72.0 sobre PHP 8.2: cero avisos.** Laravel 10 y 11 también están afectados; la primera rama limpia es 12.68+. Dependencias modernas verificadas | `docs/stack/prototipo-laravel-12.md` · `portal-l12/` · `portal-l12` en rama `prototype/laravel-12` |
| 2026-11-11 | **D-STACK cerrada con Laravel 12.72 + PHP 8.2 (C-015).** Constitución a **v4.0.0**. El portal se rehace sobre Laravel 12: AdminLTE, `/health`, `sql_mode` y canales de log reinstalados y verificados. 4 tests en verde | `portal/` · `sdd/constitution.md` · `sdd/decisions.md` |
| 2026-11-11 | **Base renombrada a `cargas_rem` (C-016):** datos migrados sin pérdida, `.env`, `phpunit.xml` y documentación actualizados | `cargas_rem` · `.env.example` · `specs/TASK.md` |
| 2026-11-11 | **F2 cerrada:** subida, versionado, motor V0–V11 (13 reglas, 32 códigos), estados, lock de concurrencia, pantallas y reporte `.xlsx`. 164 tests. Queda la paridad con *golden files*: sin insumos | `portal/` · `specs/TASK.md` |
| 2026-11-12 | **F3 cerrada:** observaciones con resolución automática, bandeja de revisión, guardas de aprobación, carga manual, reapertura/anulación y notificaciones por correo. 211 tests | `portal/` · `specs/TASK.md` |
| 2026-11-12 | **F4 y F5 cerradas:** matriz de completitud con semáforo y exportación; paquete ZIP con manifiesto versionado, hash y HMAC opcional. 232 tests | `portal/` · `specs/TASK.md` |
| 2026-11-12 | **PHP 8.2 confirmado por TI.** El despliegue deja de estar bloqueado por el stack. F6 al 15/16: seguridad, carga concurrente, respaldo y restauración probados | `docs/infra/solicitud-php-82-ti.md` · `specs/TASK.md` |
| 2026-11-13 | **MVP v2 (C-017):** fuera paquete ZIP, confirmación de carga, 2FA, rol `consulta` y multi-servicio. Base reestructurada y suite en verde | `specs/_historico/MVP_V2-2026-11-13.md` · `portal/` |
| 2026-11-14 | **Alineación v2.0 (C-018):** `specs/MVP_V2.md` del 14-11 como única fuente. Fuera reabrir, anular, correo de aviso, snapshots e importador, excepciones V8, exportación y drill-down, UI de auditoría y `rem:simular-mes`. Vuelve el catálogo de servicios; el plazo queda sin valor por defecto. Catálogo sembrado por `CatalogoSeeder` | `specs/MVP_V2.md` · `docs/reestructuracion/` · `portal/` |
| 2026-11-14 | **UAT técnico del corte:** recorrido encargado → revisor → admin por HTTP con el catálogo real; 41 comprobaciones, 0 fallos. Dos correcciones: mensaje de bloqueantes al subir y auditoría solo con sesión. 235 tests | `docs/uat/resultado-2026-11-14.md` · `portal/` |
| 2026-11-14 | **Plazo resuelto (D-029):** quinto día hábil del mes siguiente con calendario de feriados de Chile (16 nacionales de 2026). Tabla `feriados`, `periodos.fecha_limite_manual`, pantalla de calendario, CRUD de feriados y `rem:calendario`. 252 tests | `specs/MVP_V2.md` · `docs/validacion/reglas-cierre-periodo.md` · `portal/` |
| 2026-11-14 | **Identidad resuelta (D-030):** cuentas locales creadas por el administrador, correo válido sin dominio obligatorio y reset por el administrador. Se retira la recuperación por correo de Fortify y se agrega **Mi cuenta** (`/perfil`) para el cambio propio de contraseña. 257 tests | `docs/auth/decision-identidad.md` · `specs/MVP_V2.md` · `portal/` |
| 2026-11-24 | **Cierre de la documentación técnica.** El índice declara la cadena de precedencia («Qué documento manda») y marca como superados `decision-stack`, `opciones-stack`, `restricciones-servidor`, `stack_modulo_envio` y el prototipo Laravel 12. Se corrige el canon viejo: UI Tailwind v4 (C-019), Constitución v5.0.0 con 31 principios, rsc 4.1.9 y 261 tests. `informe.md` §5.4 clasifica P1–P13 y su §4.2 queda marcado como propuesta superada. Se documenta el paso de compilar y subir `public/build/` como obligatorio | [`feature-cierre-documentacion.md`](../feature-cierre-documentacion.md) · `README.md` · `02-DOCS/wiki/index.md` · `informe.md` · `docs/entrega/` · `docs/manual/manual-operacion.md` · `REVIEW.md` |
| 2026-11-25 | **Matriz de series: una sola regla (rama `feature/matriz-series-vigencia`).** La condición de qué series se exigen vive en `App\Dominio\MatrizSeries` y la usan los cuatro lectores. La ventana de vigencia se evalúa contra el cierre del período (R-SER-03/R-SER-04), no contra hoy, y la aprobación ya no exige series vencidas. Al importar el catálogo se exigen todas las series activas (86 establecimientos, 522 filas). Desmarcar una serie deja `obligatoria = 0` y sobrevive a la reimportación. `L1MinimumSeeder` deja de pisar nombres reales y de borrar la matriz editada. 261 → **285 tests**. Revisado con 0 bloqueantes; 2 importantes y 3 nits corregidos | [`feature-matriz-series-vigencia.md`](../feature-matriz-series-vigencia.md) · `portal/app/Dominio/MatrizSeries.php` · `portal/app/Services/` · `portal/app/Validacion/Reglas/ReglaV11Completitud.php` · `portal/app/Http/Controllers/` · `portal/database/seeders/` · `docs/validacion/` |
| 2026-11-26 | **Mejoras de la v3 (rama `feature/mejoras-m7-v3`).** Equipo REM con reparto por establecimiento (`App\Dominio\Alcance`, 20 permisos), avisos de subida con distintivo y fusión de diez minutos, reapertura con motivo, aperturas de fuera de plazo, solicitud de nueva subida con tres alcances, serie P semestral (`series.meses_exigidos`), calendario automático con feriados 2026-2027 y comandos de generación y verificación, módulo Envíos con filtros y orden, panel con indicadores y ApexCharts diferido, módulo Validador con reglas JSON y registro de uso, y página de notificaciones. **285 → 383 tests**, `public/build/` recompilado | [`MVP_V3.md`](../../specs/MVP_V3.md) · [`V3_TAREAS.md`](../../specs/V3_TAREAS.md) · [`feature-mejoras-v3.md`](../feature-mejoras-v3.md) · `portal/app/` · `portal/database/migrations/` · `portal/database/seeders/` · `portal/resources/` · `02-DOCS/wiki/dominio/` · `02-DOCS/wiki/sdd/` |
| 2026-12-18 | **Actualización del stack de trabajo (C-021) y documentación (H3).** Constitución a **v7.0.0**: Laravel 13.48.0, PHP 8.6.0 (mínimo `^8.3`), MariaDB 13.1.2 local, MySQL 8 en CI, Tailwind CSS 4.3.5, Vite 6.4.6, PHPUnit 12.5.50 y Larastan 3.16.0 nivel 5 con baseline; login propio con `LoginController` y Fortify retirado. Producción pendiente de confirmar con TI. `entorno-local.md` se actualiza con las versiones reales y el `php.ini` compartido. Se marcan como históricos la solicitud de PHP 8.2, el prototipo Laravel 12, el triaje de dependencias, `opciones-stack`, `restricciones-servidor` y `decision-stack` (ya superado); `specs/_historico/` ya estaba marcado. Estado de seguridad vigente: `portal/SECURITY.md` | [`sdd/constitution.md`](sdd/constitution.md) · [`sdd/decisions.md`](sdd/decisions.md) · [`stack/entorno-local.md`](stack/entorno-local.md) · [`stack/opciones-stack.md`](stack/opciones-stack.md) · [`stack/decision-stack.md`](stack/decision-stack.md) · [`stack/restricciones-servidor.md`](stack/restricciones-servidor.md) · [`index.md`](index.md) · `README.md` |
