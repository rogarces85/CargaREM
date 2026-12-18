# Decisiones pendientes de firma

> **Registro histórico de F0 (marcado como histórico el 2026-12-18).** Todas las decisiones que tramitaba este documento quedaron cerradas: D1 y D10 (D-030), D4 (D-029 y D-046), D5 (D-038 y D-045) y D6 (D-006). Se conserva el texto y las fechas originales como registro; las decisiones vigentes se registran en [`02-DOCS/wiki/sdd/decisions.md`](../../02-DOCS/wiki/sdd/decisions.md) y el canon técnico actual es la [Constitución v7.0.0](../../02-DOCS/wiki/sdd/constitution.md) (C-021, 2026-12-18).

Decisiones de F0 que bloquean el cierre del proyecto. Cada una trae una
recomendación técnica con su justificación, la consecuencia de adoptarla y qué
cambiaría si se rechaza.

**D4 (plazo) quedó resuelta el 2026-11-14:** quinto día hábil del mes siguiente,
con calendario de feriados de Chile (D-029), y **automatizada el 2026-11-26**
(D-046: el calendario se genera solo y se verifica). **D1 (identidad) quedó
resuelta el 2026-11-14:** cuentas locales creadas por el administrador, correo
válido sin dominio obligatorio y reset por el administrador (D-030).

**D5 y D6 quedaron cerradas el 2026-11-26:** se exigen todas las series activas
al importar y el administrador ajusta desde la matriz (D-038); la serie P se
informa solo en los períodos 06 y 12 (D-045); SAX queda fuera del alcance
(D-006).

Lo que sigue no es una decisión abierta sino un pendiente de operación:

| Pendiente | Quién |
|---|---|
| Cargar el `.json` de reglas del módulo Validador | Unidad de Estadísticas |
| Confirmar nombres y correos de los cuatro integrantes del Equipo REM | Unidad de Estadísticas |
| Repartir los establecimientos entre los revisores | Administrador del portal |
| Ejecutar el guion de UAT | Unidad de Estadísticas |

---

## D5 — Matriz de series obligatorias — CERRADA (D-038 y D-045)

**Recomendación:** todo establecimiento activo exige **las seis series del MVP**
(A, BS, BM, D, P, F) desde el primer período. Las excepciones se cargan una por
una, con motivo, desde la matriz de series del portal.

**Por qué.** Arrancar con «todo se exige» es el error que se corrige hacia
abajo: si falta una serie, se ve en la matriz y alguien pregunta. Arrancar con
«nada se exige» es el error que no se ve: los envíos se aprueban incompletos y
el faltante aparece recién en la consolidación, cuando ya no se puede pedir.

**Consecuencia.** El primer mes todos los establecimientos aparecen en rojo en
las series que no entreguen. Es ruido, pero es ruido verdadero.

**Estado en el sistema.** El seeder L1 crea la matriz completa para los 7
establecimientos de prueba. Los 86 del catálogo real se cargan con la misma
regla desde la pantalla de matriz.

**Si se rechaza:** hay que definir qué serie exige cada tipo de establecimiento
(hospital, posta, CESFAM) y cargarlo antes del primer período real.

---

## Severidad de los códigos — adopción técnica (v2)

**Recomendación:** adoptar la severidad tal como está implementada, que sigue el
catálogo del Módulo M7 con dos excepciones documentadas.

| Severidad | Códigos |
|---|---|
| **Bloqueante** | ENV-001 a 013, 015, 019, 024, 025, 029, 030 |
| **Advertencia** | ENV-017, 018, 020, 021, 022, 023, 026, 027, 028, 031 |

**Las dos excepciones, y por qué.**

- **ENV-014** (versión de plantilla) es bloqueante cuando el catálogo tiene la
  plantilla del período. Si el catálogo **no** la tiene, baja a advertencia:
  bloquear por una carencia del catálogo dejaría el portal inservible el mes en
  que el Minsal publica tarde.
- **ENV-016** (hoja faltante) es bloqueante cuando la plantilla declara hojas.
  Si no las declara, advierte: no se puede exigir lo que no se sabe.

**La regla general:** se bloquea cuando se sabe que está mal; se advierte cuando
no se puede saber. Fingir certeza con un bloqueo es tan malo como dejar pasar un
error.

**Si se rechaza:** hay que indicar, código por código, cuál cambia y con qué
criterio.

---

## D4 — Plazos y reglas de cierre — RESUELTA (D-029)

**Decisión (14-11-2026):**

| Regla | Valor |
|---|---|
| Plazo de entrega | **quinto día hábil del mes siguiente**, a las 23:59:59 de `America/Santiago` |
| Días no hábiles | sábados, domingos y feriados de la tabla `feriados` (nacionales; 16 semilla de 2026, Ley 19.973) |
| Cierre del período | **manual**, por el administrador |
| Envíos atrasados | se aceptan igual, marcados «fuera de plazo» |
| Excepción | el administrador puede fijar una fecha manual por período; el sistema la respeta y la marca como tal |

**Por qué manual y no automático.** Un cierre automático el día del plazo deja
afuera a quien estaba cargando a las 23:59, y obliga a corregir el período. Con
cierre manual, el administrador cierra cuando el Servicio ya no espera nada y la
decisión queda registrada con su nombre.

**Por qué se aceptan atrasados.** El objetivo del portal es que el dato llegue,
no castigar. Un envío fuera de plazo es información útil para la jefatura; un
envío rechazado es un dato que no existe.

**Estado en el sistema.** Implementado: `CalendarioService`, columna
`periodos.fecha_limite_manual`, tabla `feriados`, pantalla **Calendario de
plazos** y comando `php artisan rem:calendario <año> [--actualizar]`. Reglas
completas en [`../validacion/reglas-cierre-periodo.md`](../validacion/reglas-cierre-periodo.md).

**Pendiente de negocio:** confirmar si hay excepciones por convenio (se cubren
con la fecha manual) y si se cargan feriados regionales de Los Lagos.

---

## D1 y D10 — Identidad y segundo factor — RESUELTA (D-030)

**Decisión (14-11-2026):**

| Tema | Decisión |
|---|---|
| Alta de cuentas | Solo el administrador, en `/admin/usuarios` |
| Correo | Lo fija el administrador; cualquier correo válido, sin dominio obligatorio |
| Cambio de correo | Solo el administrador |
| Reset de contraseña | **Lo hace el administrador**; no hay recuperación por correo |
| Contraseña propia | Cada usuario la cambia en **Mi cuenta** (`/perfil`), con la actual |
| 2FA | Fuera de v2.0 (v2.1) |

**Por qué local y no directorio institucional.** El servidor no tiene LDAP ni
SSO confirmado, y esperar esa integración deja el portal sin usuarios. Las
cuentas locales son reversibles: cuando exista directorio, se migra.

**Por qué sin recuperación por correo.** La Unidad no tiene un SMTP garantizado
y el reset del administrador ya existía. Quitarlo simplifica el sistema y evita
una vía de recuperación que nadie podía sostener. El costo: toda clave olvidada
pasa por el administrador.

**Por qué el 2FA queda para v2.1.** El documento vigente lo deja fuera del corte
(§4). La recomendación de exigirlo por rol sigue en pie para cuando vuelva: un
administrador comprometido afecta a todo el Servicio.

**Estado en el sistema (actualizado el 2026-12-18).** El login y el logout son
propios y los atiende `LoginController`; **Fortify está retirado** desde la
actualización a Laravel 13 (C-021). No hay recuperación por correo, registro
público ni 2FA. Ver [`../auth/decision-identidad.md`](../auth/decision-identidad.md)
y [`portal/SECURITY.md`](../../portal/SECURITY.md).

**Si se rechaza:** si TI confirma que hay directorio, cambia el origen de las
cuentas pero no el resto del modelo. Si se quisiera autoservicio de clave,
habría que habilitar correo saliente y un flujo de recuperación propio; Fortify
está retirado y no es una vía disponible (C-021).
