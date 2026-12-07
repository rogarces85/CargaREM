# Migración de comunas — instrucciones para producción

Arreglo de `establecimientos.comuna` en la base **`cargas_rem`**.

> **NO se ejecutó nada sobre producción.** Este documento es el plan para que lo
> revise y lo ejecute quien corresponda. Todo lo de abajo son lecturas hechas con
> `SELECT` y el SQL que habría que correr.

---

## 1. El problema

La columna de texto `establecimientos.comuna` está **vacía en 80 de 87 filas** y,
de las 7 que tienen valor, **5 están desalineadas**: el texto corresponde a otra
comuna que la de su `id_comuna`.

El origen es `L1MinimumSeeder::ESTABLECIMIENTOS` (líneas 34-42), que repartió las
siete comunas en un orden distinto al de los códigos reales. Ese seeder usa
`firstOrCreate`: solo escribió el texto en las filas que creó, y con el valor
equivocado.

El dato fiable es **`id_comuna`**, correcto en 86 de 87 filas. El importador del
catálogo (`ImportadorCatalogo::importarEstablecimientos()`) escribe `id_comuna`
pero **nunca** `comuna`; por eso reimportar el catálogo no corrige el texto.

### Los 7 códigos hoy

| codigo | comuna (texto, hoy) | id_comuna | comuna correcta |
|---|---|---|---|
| 123100 | Osorno | 10301 | Osorno ✔ |
| 123101 | Puerto Octay | 10303 | Purranque ✘ |
| 123102 | Purranque | 10305 | Río Negro ✘ |
| 123103 | Río Negro | 10302 | Puerto Octay ✘ |
| 123104 | Puyehue | 10306 | San Juan de la Costa ✘ |
| 123105 | San Pablo | 10307 | San Pablo ✔ |
| 123106 | San Juan de la Costa | **NULL** | — (sin dato) |

### Los dos casos raros

- **123104 — «Hospital Futa Sruka Lawenche Kunko Mapu Mo»**. El texto dice
  «Puyehue» (escrito «Puehue» en la tabla). Su `id_comuna` es **10306**, y el
  catálogo oficial (`config/validador/establecimientos.json`) confirma
  `123104 → 10306` (San Juan de la Costa). El nombre «Futa Sruka» es una posta de
  la costa; el texto «Puehue» es el error del seeder. **Decisión: manda
  `id_comuna`; queda en «San Juan de la Costa».**
- **123106 — «Posta de Salud Rural San Juan de la Costa»**. Tiene `id_comuna`
  **NULL** y `activo = 0`. No existe en el catálogo de 77 recintos (`config/
  validador/establecimientos.json`), así que no hay identificador oficial del que
  derivar. Su texto actual («San Juan de la Costa») parece plausible por el
  nombre, pero eso es una inferencia, no un dato. **Decisión: se deja intacta.**
  Es la única fila sin `id_comuna` y la única que queda fuera del arreglo.

---

## 2. Estado previo de la base (medido)

`SELECT COUNT(*) FROM establecimientos;` → **87 filas**.

Desglose por `id_comuna` antes del arreglo:

| id_comuna | comuna oficial | filas | comuna vacía | ya correcta | desalineada |
|---|---|---:|---:|---:|---:|
| 10301 | Osorno | 30 | 29 | 1 | 0 |
| 10302 | Puerto Octay | 8 | 7 | 0 | 1 |
| 10303 | Purranque | 16 | 15 | 0 | 1 |
| 10304 | Puyehue | 6 | 6 | 0 | 0 |
| 10305 | Río Negro | 7 | 6 | 0 | 1 |
| 10306 | San Juan de la Costa | 11 | 10 | 0 | 1 |
| 10307 | San Pablo | 8 | 7 | 1 | 0 |
| **NULL** | — | **1** | 1 | 0 | 0 |
| **total** | | **87** | **80** | **2** | **5** |

Ninguna fila tiene un `id_comuna` fuera de esos siete códigos (`SELECT ... WHERE
id_comuna NOT IN (10301..10307) AND id_comuna IS NOT NULL` → 0 filas).

---

## 3. Comprobación previa (ejecutar y guardar la salida)

```sql
-- 1. Cuántas filas quedan con id_comuna pero sin texto, y cuántas desalineadas.
SELECT COUNT(*) AS total,
       SUM(id_comuna IS NULL) AS sin_id_comuna,
       SUM(id_comuna IS NOT NULL AND COALESCE(TRIM(comuna),'') = '') AS vacias_con_id,
       SUM(id_comuna IS NOT NULL AND COALESCE(TRIM(comuna),'') <> '' ) AS con_texto
FROM cargas_rem.establecimientos;

-- 2. Copia de seguridad del estado actual (imprescindible: el `down()` no revierte).
CREATE TABLE cargas_rem.establecimientos_comuna_backup_20261207 AS
SELECT id, codigo, comuna, id_comuna FROM cargas_rem.establecimientos;
```

Esperado antes del arreglo: `total = 87`, `sin_id_comuna = 1`,
`vacias_con_id = 80`, `con_texto = 7`.

> La copia del punto 2 es lo que la migración **no** hace. Guardar el estado
> previo es la única forma de poder deshacer esto; sin esa tabla, revertir a NULL
> sería inventar un pasado que no fue el de las dos filas que ya estaban bien.

---

## 4. SQL del arreglo

Idempotente: correrlo dos veces no cambia nada la segunda vez. Se actualiza solo
donde el texto no coincide ya con la nómina, de modo que no se reescriben filas
que ya están bien ni se tocan las que no tienen `id_comuna`.

```sql
-- 10301 · Osorno
UPDATE cargas_rem.establecimientos
   SET comuna = 'Osorno'
 WHERE id_comuna = 10301
   AND (comuna IS NULL OR TRIM(comuna) <> 'Osorno');

-- 10302 · Puerto Octay
UPDATE cargas_rem.establecimientos
   SET comuna = 'Puerto Octay'
 WHERE id_comuna = 10302
   AND (comuna IS NULL OR TRIM(comuna) <> 'Puerto Octay');

-- 10303 · Purranque
UPDATE cargas_rem.establecimientos
   SET comuna = 'Purranque'
 WHERE id_comuna = 10303
   AND (comuna IS NULL OR TRIM(comuna) <> 'Purranque');

-- 10304 · Puyehue
UPDATE cargas_rem.establecimientos
   SET comuna = 'Puyehue'
 WHERE id_comuna = 10304
   AND (comuna IS NULL OR TRIM(comuna) <> 'Puyehue');

-- 10305 · Río Negro
UPDATE cargas_rem.establecimientos
   SET comuna = 'Río Negro'
 WHERE id_comuna = 10305
   AND (comuna IS NULL OR TRIM(comuna) <> 'Río Negro');

-- 10306 · San Juan de la Costa
UPDATE cargas_rem.establecimientos
   SET comuna = 'San Juan de la Costa'
 WHERE id_comuna = 10306
   AND (comuna IS NULL OR TRIM(comuna) <> 'San Juan de la Costa');

-- 10307 · San Pablo
UPDATE cargas_rem.establecimientos
   SET comuna = 'San Pablo'
 WHERE id_comuna = 10307
   AND (comuna IS NULL OR TRIM(comuna) <> 'San Pablo');
```

Filas afectadas esperadas, en este orden: **29, 7, 15, 6, 6, 10, 7** → **80 en
total** (75 pobladas de la nada + 5 corregidas).

### Alternativa con la migración de Laravel

En vez del SQL suelto, se puede correr la migración del repositorio, que hace lo
mismo fila por fila y devuelve el desglose:

```
cd C:\xampp\htdocs\www\Cargas\portal
php artisan tinker --execute="echo config('database.connections.mysql.database');"
#  ⚠️ debe decir cargas_rem. Si dice otra cosa, PARAR.
php artisan migrate
```

La migración es `database/migrations/2026_12_07_160000_corrige_comuna_establecimientos.php`
y su `down()` **no revierte** (ver §7). Con la migración no hace falta escribir
los `UPDATE` a mano, pero **sí** la copia de seguridad del §3.

---

## 5. Comprobación posterior

```sql
-- 1. Ninguna fila con id_comuna debe quedar sin texto.
SELECT COUNT(*) AS vacias_con_id
FROM cargas_rem.establecimientos
WHERE id_comuna IS NOT NULL AND COALESCE(TRIM(comuna),'') = '';
-- Esperado: 0

-- 2. Ninguna fila debe tener un texto que no sea el de su id_comuna.
SELECT id, codigo, comuna, id_comuna
FROM cargas_rem.establecimientos
WHERE id_comuna IS NOT NULL
  AND comuna <> CASE id_comuna
        WHEN 10301 THEN 'Osorno'
        WHEN 10302 THEN 'Puerto Octay'
        WHEN 10303 THEN 'Purranque'
        WHEN 10304 THEN 'Puyehue'
        WHEN 10305 THEN 'Río Negro'
        WHEN 10306 THEN 'San Juan de la Costa'
        WHEN 10307 THEN 'San Pablo'
      END;
-- Esperado: 0 filas

-- 3. Reparto final por comuna.
SELECT comuna, COUNT(*) AS total
FROM cargas_rem.establecimientos
GROUP BY comuna ORDER BY comuna;
```

Reparto esperado tras el arreglo:

| comuna | filas |
|---|---:|
| Osorno | 30 |
| Puerto Octay | 8 |
| Purranque | 16 |
| Puyehue | 6 |
| Río Negro | 7 |
| San Juan de la Costa | 11 |
| San Pablo | 8 |
| NULL (la fila 123106, sin `id_comuna`) | 1 |
| **total** | **87** |

**Resultado: 87 filas, 86 con comuna** (antes 7). La única sin texto es la
123106, que no tiene `id_comuna` del que derivarlo.

### Efecto en la aplicación

`comuna` alimenta el filtro de `/envios`, el desplegable de comunas, el orden por
comuna y la agrupación «Establecimientos por comuna» del panel. Hoy esas
pantallas ven **7 filas** con territorio y una bolsa de «Sin comuna» con 80; tras
el arreglo ven las 86 con su comuna real y «Sin comuna» baja a 1.

---

## 6. Revertir (si algo sale mal)

Con la copia del §3:

```sql
UPDATE cargas_rem.establecimientos e
  JOIN cargas_rem.establecimientos_comuna_backup_20261207 b ON b.id = e.id
   SET e.comuna = b.comuna;
```

Sin esa copia, revertir es imposible de forma fiable: el `down()` de la migración
no lo intenta, y con razón.

---

## 7. Por qué el `down()` no revierte

Una migración de datos puede deshacerse solo si guardó el estado previo. Esta no
lo guardó: puebla una columna vacía y corrige valores equivocados, y para volver
atrás habría que saber qué texto tenía **cada** fila antes. Devolver a NULL las
que ahora tienen valor inventaría un pasado que no fue el de las dos filas que ya
estaban correctas (123100 y 123105).

Por eso `down()` deja la columna como está. Es una migración que se **reejecuta**
(es idempotente), no que se deshace. Si hace falta marcha atrás, se usa la copia
de seguridad del §3.
