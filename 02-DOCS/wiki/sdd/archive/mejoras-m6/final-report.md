---
type: archive
title: Entrega — mejoras m6
description: Informe final de las cinco mejoras de gestión, entregadas por PR #8 y fusionadas el 2026-11-30.
tags: [sdd, archive, cargas, m6]
timestamp: 2026-11-30T20:15:00Z
topic: sdd
---

# Entrega — mejoras m6

## Qué se entregó

Cinco mejoras independientes sobre el portal, sin migraciones ni pérdida de datos:

1. **Color por rol en el Panel.** Encargado azul (`info`), Equipo REM verde (`ok`), administrador
   teal (`primary`). El mapeo vive en `App\Support\RolUi` y usa el vocabulario cerrado de tonos que
   audita `npm run check:contraste`.
2. **Calendario y Feriados unificados.** Un módulo con pestañas; la ruta vieja responde 302.
3. **Período creado al vuelo.** El formulario de envíos pide año y mes; el período nace con su plazo
   calculado. El formato viejo `periodo=YYYY-M` se sigue aceptando.
4. **Plantillas por tramos.** `PlantillaService` agrupa versiones en una línea de tiempo y aplica un
   cambio desde un mes hasta diciembre en una sola operación, respetando los cambios posteriores.
5. **Gestión de usuarios completa.** Filtros, ficha con historial, activar/desactivar y reset de
   clave, sin borrado destructivo (R-ID-04).

34 archivos, +2.629 / −302 líneas. Seis commits.

## Por qué

- El Panel no distinguía el rol de quien entraba, y cada rol opera distinto.
- Plazos y feriados eran dos entradas de menú para una sola cosa.
- Crear un envío dependía de un paso administrativo previo cuyo bloqueo no se explicaba.
- Cambiar una versión de plantilla obligaba a tocar doce meses a mano, 4 o 5 veces al año.
- El CRUD de usuarios no permitía buscar, ver una ficha ni resetear una clave sin abrir el
  formulario completo.

## Decisión de aterrizaje

**PR #8**, fusionado el 2026-11-30 (`92dd2ab`), con `--merge` para conservar los seis commits.
Registro: D-052 en `02-DOCS/wiki/sdd/decisions.md`.

Dos decisiones se tomaron con el dueño del proyecto antes de implementar:

- **Sin borrado de usuarios.** Se mantiene R-ID-04: se desactivan, porque el historial —quién subió,
  quién aprobó, quién abrió un plazo— cuelga de su id. Un test fija que `DELETE` responde 405.
- **Varias versiones de plantilla por período**, gana la última creada. Sin migración ni borrado de
  los tres duplicados históricos de 2016.

## Verificación

| Comprobación | Resultado |
|---|---|
| Suite en `main` tras fusionar | **528 passed (1.360 assertions), 0 fallos** |
| Contraste WCAG AA | Sin fallos en claro y oscuro, incluido el par `primary` |
| Artefacto de UI | `public/build/` recompilado y coincidente con lo versionado |
| Mutaciones | 3 de 3 detectadas: compatibilidad de `periodo`, respeto de cambios posteriores, guarda del último admin |
| Revisión en navegador | Panel, Calendario (dos pestañas), Plantillas (línea de tiempo real), Envíos (año y mes), Usuarios (filtros) |
| Autoría | Sólo la identidad configurada |
| Secretos en el diff | Ninguno |

## Lo que las pruebas no demuestran

- **Que los tonos elegidos sean los que la Unidad prefiere.** Es una decisión de diseño; el sistema
  garantiza contraste, no gusto.
- **Que un cambio de versión coincida con lo que publique el Minsal.** Depende del dato, no del
  código.
- **El rendimiento de la línea de tiempo con muchos años cargados.** Hoy se pagina por año; no se
  midió con quince años en la misma pantalla.
- **Que la semántica de «respetar cambios posteriores» sea la que la Unidad espera.** Se implementó
  la regla razonable —un mes posterior con otra versión no se pisa— y hay un test que la fija; si
  negocio dice otra cosa, se cambia en `PlantillaService::planificar`.

## Siguiente

1. Probar el cambio masivo de versión con un año real completo y verificar el reporte del validador.
2. Confirmar con la Unidad si «respetar cambios posteriores» es la regla que esperan.
3. Repartir establecimientos en producción (sigue pendiente de la v3).
4. Desplegar: recompilar y subir `portal/public/build/`.
