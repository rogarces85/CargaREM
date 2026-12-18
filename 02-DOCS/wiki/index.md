---
type: index
title: Cargas — mapa de conocimiento
description: Índice de la wiki del proyecto. Cada fila apunta a la fuente; la wiki no duplica los documentos canónicos.
tags: [index, knowledge, cargas]
timestamp: 2026-11-06T14:30:00Z
topic: index
---

# Mapa de conocimiento — Cargas

> Esta wiki es la puerta de entrada. Los documentos de la raíz siguen siendo la fuente; aquí se
> enlazan y se sintetiza lo que un agente necesita antes de actuar.
> Convenciones de marcado (✅ confirmado · 🟡 propuesto · ❓ pendiente): `README.md`.

## Qué documento manda

Cuando dos documentos se contradicen, gana el primero de esta lista. Es la regla de desempate, no un orden de lectura.

| # | Documento | Manda sobre |
|---|---|---|
| 1 | [`sdd/constitution.md`](sdd/constitution.md) — v7.0.0 | Todo. Stack de trabajo, calidad, convenciones, UI, módulos laterales |
| 2 | [`specs/MVP_V3.md`](../../specs/MVP_V3.md) | Alcance, requisitos, criterios de aceptación del portal |
| 3 | [`sdd/decisions.md`](sdd/decisions.md) | El registro de por qué se decidió cada cosa |
| 4 | `portal/` | Lo que el sistema hace de verdad. Si el código contradice estos documentos, el código está mal |
| 5 | `informe.md` y `backup_documentacion/MODULO_M*.md` | Cómo funciona el sistema de escritorio Cargas REM |
| 6 | `docs/` y `02-DOCS/wiki/` | Guías, manuales y síntesis. Nunca mandan: enlazan |

**Documento superado.** [`specs/MVP_V2.md`](../../specs/MVP_V2.md) queda como historia del corte v2 desde el 2026-11-26.

**Documentos superados o históricos.** Se conservan por trazabilidad y **no se citan como fuente vigente**: `stack/decision-stack.md` (C-010), `stack/opciones-stack.md` (investigación de C-007), `stack/restricciones-servidor.md` (diagnóstico previo a C-015), `stack_modulo_envio.md` (propuesta previa a C-015), `docs/stack/prototipo-laravel-12.md` (prototipo ya promovido a C-015), `docs/infra/solicitud-php-82-ti.md` (solicitud de PHP 8.2, respondida el 2026-11-12 para C-015) y `docs/seguridad/dependencias-eol.md` (triaje del 2026-11-11). Cada uno abre con su estado; el canon vigente es la Constitución v7.0.0 (C-021) y el estado de seguridad actual está en [`portal/SECURITY.md`](../../portal/SECURITY.md).

---

## Documentos canónicos (raíz del repositorio)

| Documento | Qué contiene |
|---|---|
| [`informe.md`](../../informe.md) | Informe técnico de ValidadorRem: módulos M1–M6, reglas de negocio, flujos, §2.10 del módulo de envío, pendientes P1–P13 |
| [`stack_modulo_envio.md`](../../stack_modulo_envio.md) | **Superado (C-015).** Restricciones del servidor y propuesta de stack previa al cierre de D-STACK. Se conserva como historial |
| [`backup_documentacion/MODULO_M7_PROFUNDIZADO.md`](../../backup_documentacion/MODULO_M7_PROFUNDIZADO.md) | Diseño funcional y técnico del portal M7: dominio, estados, pipeline, seguridad, pruebas |
| [`docs/FLUJO_DATOS_INTEGRAL_SISTEMA.md`](../../docs/FLUJO_DATOS_INTEGRAL_SISTEMA.md) | Flujo de datos de punta a punta |
| [`REVIEW.md`](../../REVIEW.md) | Qué mira el revisor y qué exige una persona antes de fusionar |

## specs/ — especificación operativa del MVP

| Documento | Qué contiene |
|---|---|
| [`MVP_V3.md`](../../specs/MVP_V3.md) | **Alcance vigente v3.0 (26-11-2026):** Equipo REM, alcance por asignación, aperturas de plazo, reapertura, serie P semestral, calendario automático, panel y Validador. 20 permisos |
| [`MVP_V2.md`](../../specs/MVP_V2.md) | **Superado.** Corte v2 del 14-11-2026, conservado como historia |
| [`V3_TAREAS.md`](../../specs/V3_TAREAS.md) | Checklist de la v3 con su evidencia |
| [`_historico/`](../../specs/_historico/) | Especificaciones anteriores (v1 y el corte del 13-11). Trazabilidad, no fuente |

## sdd/ — reglas y decisiones

| Artículo | Qué contiene |
|---|---|
| [`sdd/constitution.md`](sdd/constitution.md) | Constitución **v7.0.0**: stack de trabajo **Laravel 13.48.0** + **PHP 8.6.0** (mínimo `^8.3`) + **Tailwind CSS 4.3.5** + **Vite 6.4.6**, login propio (Fortify retirado), 33 principios y Definition of Done. Producción pendiente de confirmar con TI. §10: módulos laterales y alcance por asignación |
| [`sdd/decisions.md`](sdd/decisions.md) | Registro append-only de decisiones: alcance v3 (C-020), Equipo REM (D-041), alcance por asignación (D-042), reapertura (D-043), aperturas (D-044), serie P (D-045), calendario (D-046), Validador (D-047), panel (D-048), filtros (D-049), avisos (D-050), entrega de la v3 por PR (D-051), mejoras m6 por PR (D-052) y actualización del stack de trabajo (C-021, 2026-12-18) |
| [`sdd/reviews/mejoras-m7-v3.md`](sdd/reviews/mejoras-m7-v3.md) | Revisión de cierre de la v3: panel de 3 refutadores, 10 hallazgos (1 bloqueante) y su corrección |
| [`sdd/archive/mejoras-m7-v3/final-report.md`](sdd/archive/mejoras-m7-v3/final-report.md) | Entrega de la v3: qué se fusionó, verificación y lo que la suite no prueba (PR #7) |
| [`sdd/archive/mejoras-m6/final-report.md`](sdd/archive/mejoras-m6/final-report.md) | Entrega de las cinco mejoras de gestión: color por rol, calendario unificado, período automático, plantillas por tramos y usuarios (PR #8) |

## stack/ — entorno de trabajo y documentos históricos

| Artículo | Qué contiene |
|---|---|
| [`stack/opciones-stack.md`](stack/opciones-stack.md) | **Histórico.** Investigación de 5 opciones fechada el 2026-11-06 (Opción A de C-007, superada por C-009, C-015 y C-021) |
| [`stack/decision-stack.md`](stack/decision-stack.md) | **Superado (`superseded`).** Conserva la evidencia de C-010 (Laravel 8.83 / PHP 7.4.3 / AdminLTE 3.2) y su reapertura. El canon vigente está en la Constitución v7.0.0, §0 |
| [`stack/restricciones-servidor.md`](stack/restricciones-servidor.md) | **Histórico (evidencia previa a C-015):** PHP 7.4.3 en el vhost principal, sin pdo_sqlite/opcache/bcmath. Se conserva porque explica por qué se pidió PHP 8.2; los límites deben reconfirmarse para el stack nuevo |
| [`stack/entorno-local.md`](stack/entorno-local.md) | **Entorno local de trabajo (actualizado el 2026-12-18):** PHP 8.6.0, Laravel 13.48.0, MariaDB 13.1.2, Apache 2.4.58, `php.ini` compartido, límites locales, CI con PHP 8.6 (setup-php resolvió 8.6.1 al 2026-12-18) y MySQL 8, y producción por confirmar |
| [`docs/stack/prototipo-laravel-12.md`](../../docs/stack/prototipo-laravel-12.md) | **Prototipo histórico ya promovido a C-015:** cero avisos, dependencias modernas y el diff estructural contra Laravel 8. Es la prueba que sostuvo el canon anterior |

## dominio/ — reglas del negocio REM

| Artículo | Qué contiene |
|---|---|
| [`dominio/validacion-rem.md`](dominio/validacion-rem.md) | Pipeline V0–V11, severidad, códigos `ENV-###`, paridad con *golden files* y presupuesto de ejecución |
| [`dominio/serie-p-semestral.md`](dominio/serie-p-semestral.md) | **v3:** por qué la P se informa solo en 06 y 12, cómo se modela y qué cuatro lectores dependen de la regla |
| [`dominio/asignacion-revisores.md`](dominio/asignacion-revisores.md) | **v3:** el reparto Equipo REM, los tres roles, R-ALC-01 a R-ALC-05 y qué pantallas usan el alcance |
| [`dominio/aperturas-fuera-plazo.md`](dominio/aperturas-fuera-plazo.md) | **v3:** cómo se pide, aprueba y vence una apertura; qué habilita y qué no |
| [`dominio/modulo-validador.md`](dominio/modulo-validador.md) | **v3:** el módulo de calidad, el JSON de reglas, los tipos admitidos y por qué no toca el flujo |
| [`dominio/panel-indicadores.md`](dominio/panel-indicadores.md) | **v3:** qué cifras ve cada rol, de dónde salen y cómo se garantiza la lectura sin JavaScript |
| [`../../docs/validacion/inconsistencias-documentacion-codigo.md`](../../docs/validacion/inconsistencias-documentacion-codigo.md) | **Auditoría:** qué afirmaban los documentos y el código no cumplía. B y C corregidos el 25-11; A (derivar del histórico) sigue abierta |

## datos/ — fuentes maestras

| Artículo | Qué contiene |
|---|---|
| [`docs/datos/fuentes-datos-mdb.md`](../../docs/datos/fuentes-datos-mdb.md) | **Inventario verificado** de `Global.mdb` (402,9 MB), `Trans.mdb` y las 9 bases `DatosSERIE` con datos (393.053 filas), el mapeo a tablas del portal y el camino `.mdb → CSV → MySQL` |

## seguridad/ — riesgo de dependencias

| Artículo | Qué contiene |
|---|---|
| [`portal/SECURITY.md`](../../portal/SECURITY.md) | **Estado vigente (2026-12-18):** Fortify retirado, stack nuevo, SEC-01/SEC-02/SEC-03/SEC-07/M9 cerrados en código, migraciones H2 y pendientes de producción (SEC-05, SEC-04, SEC-06, SEC-03b). Conserva el triaje fechado como histórico |
| [`docs/seguridad/dependencias-eol.md`](../../docs/seguridad/dependencias-eol.md) | **Histórico:** cómo se pasó de Laravel 8.83 —5 avisos sin parche, uno crítico— a Laravel 12.72 sin ninguno en noviembre de 2026: la cadena de decisiones y las prácticas que se conservaron. Vigente: [`portal/SECURITY.md`](../../portal/SECURITY.md) |
| [`docs/seguridad/rotar-app-key-produccion.md`](../../docs/seguridad/rotar-app-key-produccion.md) | Procedimiento operativo para rotar la `APP_KEY` de producción (M9): la de producción sigue pendiente |

## infra/ — lo que depende de TI

| Artículo | Qué contiene |
|---|---|
| [`docs/infra/solicitud-php-82-ti.md`](../../docs/infra/solicitud-php-82-ti.md) | **Histórico:** solicitud de PHP 8.2 para el vhost (2026-11-11), respondida por TI el 2026-11-12 para el canon Laravel 12.72 de C-015. El stack de trabajo vigente es Laravel 13.48.0 + PHP 8.6.0 (C-021); ver el [README](../../README.md) |

## harness/ — cómo trabaja el agente

| Artículo | Qué contiene |
|---|---|
| [`harness/installation-plan.md`](harness/installation-plan.md) | Plan de harness aceptado (rsc 4.0.5, target OpenCode; hoy corre 4.1.9 con targets `deepseek` y `opencode`) |
| [`harness/decisions.md`](harness/decisions.md) | Decisiones del harness |
| `harness/user-profile.md` | Perfil local (nivel técnico, tipo de proyecto). No se commitea |

## ftd/ — trabajo en curso

| Documento | Qué contiene |
|---|---|
| [`../feature-cierre-documentacion.md`](../feature-cierre-documentacion.md) | **Histórica (cerrada):** qué se corrigió para que los documentos coincidan con el código (2026-11-24); sus cifras y canon son los de entonces |
| [`../feature-matriz-series-vigencia.md`](../feature-matriz-series-vigencia.md) | **Histórica (cerrada):** la matriz de series en un solo lugar, con la vigencia real (2026-11-25); sus cifras son las de entonces |
| [`../feature-mejoras-v3.md`](../feature-mejoras-v3.md) | **Histórica (cerrada):** las diez mejoras de la v3, con su checklist y su evidencia (entregada el 2026-11-27); sus cifras son las de entonces |

## Cómo crece esta wiki

1. **Lo operativo va a [`specs/`](../../specs/), no a la wiki.** Especificación, plan y tareas son la fuente del trabajo.
2. **Lo nuevo de conocimiento entra aquí** como artículo con frontmatter (`type`, `title`, `description`, `tags`, `timestamp`, `topic`).
3. Toda página nueva se enlaza desde este índice.
4. Toda decisión relevante se agrega a [`sdd/decisions.md`](sdd/decisions.md). Es append-only: no se reescribe una entrada, se agrega la que la reemplaza.
5. Todo cambio de la wiki se anota con una línea en [`log.md`](log.md).
6. **Las fuentes originales no se copian aquí:** se enlazan desde su ruta canónica. La wiki sintetiza, no duplica (Constitución, principio 27).

## docs/ — guías operativas

| Documento | Qué contiene |
|---|---|
| [`docs/reestructuracion/matriz-funcionalidades.md`](../../docs/reestructuracion/matriz-funcionalidades.md) | **Histórica:** matriz funcional del alcance v2.0 (qué queda, qué se adapta y qué se retira); el alcance vigente es la v3.0 |
| [`docs/operacion/como-probar.md`](../../docs/operacion/como-probar.md) | Puesta en marcha desde cero y cómo validar archivos REM reales |
| [`docs/operacion/paridad.md`](../../docs/operacion/paridad.md) | Cómo se mide la paridad contra el ValidadorRem y qué formato tiene el resultado esperado |
| [`docs/uat/guion-uat.md`](../../docs/uat/guion-uat.md) | Escenarios de aceptación para validar con usuarios reales |
| [`docs/uat/resultado-2026-11-14.md`](../../docs/uat/resultado-2026-11-14.md) | Recorrido técnico encargado → revisor → admin con el catálogo sembrado, con incidencias y pendientes |
| [`docs/manual/README.md`](../../docs/manual/README.md) | **Puerta de entrada del manual:** qué leer según el rol |
| [`docs/manual/00-como-funciona-el-sistema.md`](../../docs/manual/00-como-funciona-el-sistema.md) | Mapa de módulos, ciclo de vida del envío y un mes completo con los tres roles |
| [`docs/manual/guia-encargado-establecimiento.md`](../../docs/manual/guia-encargado-establecimiento.md) | Guía de uso del rol encargado |
| [`docs/manual/guia-revisor-servicio-salud.md`](../../docs/manual/guia-revisor-servicio-salud.md) | Guía de uso del rol revisor |
| [`docs/manual/guia-administrador.md`](../../docs/manual/guia-administrador.md) | Guía de uso del rol administrador |
| [`docs/manual/analisis-simplificacion.md`](../../docs/manual/analisis-simplificacion.md) | Dónde el flujo se traba hoy, con archivo:línea y qué se puede simplificar |
| [`docs/manual/manual-usuario.md`](../../docs/manual/manual-usuario.md) | Manual general del portal (anterior a las guías por rol) |
| [`docs/manual/manual-operacion.md`](../../docs/manual/manual-operacion.md) | Despliegue, respaldos, registros y problemas comunes |
| [`docs/decisiones/pendientes-de-firma.md`](../../docs/decisiones/pendientes-de-firma.md) | **Histórico:** registro de F0 de las decisiones D1, D4, D5, D6 y D10, todas ya resueltas (D-038/D-045 y D-006 para D5/D6, 2026-11-26). El login es propio con `LoginController` (Fortify retirado); no es el canon vigente |
| [`docs/entrega/estado-del-proyecto.md`](../../docs/entrega/estado-del-proyecto.md) | Resumen de entrega: qué está hecho, qué falta, riesgos vivos y números del sistema |
| [`docs/operacion/matriz-paridad-catalogo.md`](../../docs/operacion/matriz-paridad-catalogo.md) | Contraste de las reglas implementadas contra el catálogo documentado, con las desviaciones justificadas |
