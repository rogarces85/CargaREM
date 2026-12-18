# Levantar el servidor

> Cómo dejar el portal funcionando en esta máquina, de cero.
> Actualizado el **2026-12-18** con el stack de trabajo: PHP 8.6.0, MariaDB 13.1.2,
> Laravel 13.48.0. La verificación funcional completa anotada es del **2026-11-19**
> (entonces PHP 8.2.12, MariaDB 10.4.32 y Laravel 12.72; histórica). Producción está
> pendiente de confirmar con TI.

---

## 1. La forma corta

En la raíz del repositorio hay un archivo:

```
C:\xampp\htdocs\www\Cargas\iniciar.bat
```

Doble clic. Hace todo solo y abre el navegador:

1. Comprueba que PHP sea 8.3 o superior (versión de trabajo: 8.6.0).
2. Comprueba que la base de datos responda (MariaDB 13.1.2 en este XAMPP).
3. Instala las dependencias si faltan.
4. Crea el `.env` si no existe y genera la clave.
5. Crea la base y aplica las migraciones.
6. Siembra los roles, permisos y usuarios si faltan. Para crear usuarios demo exige
   `REM_DEMO_PASSWORD` en `portal/.env` (o en el entorno); nunca imprime su valor.
7. Detecta si Apache ya sirve el portal. Si sí, abre esa dirección; si no, levanta
   el servidor de desarrollo.

Es seguro ejecutarlo varias veces: no repite lo que ya está hecho.

---

## 2. La forma manual, paso a paso

### Paso 1 — Encender XAMPP

Abrir el **Panel de control de XAMPP** y pulsar **Start** en dos servicios:

| Servicio | Para qué |
|---|---|
| **Apache** | Sirve el portal por HTTP (Apache 2.4.58) |
| **MySQL** | Es la base de datos; en este XAMPP el motor es MariaDB 13.1.2 |

Los dos tienen que decir *Running* en verde.

### Paso 2 — Comprobar que la base responde

Abrir en el navegador:

```
http://localhost/Cargas/portal/public/health
```

Tiene que devolver esto:

```json
{"status":"ok","checks":{"db":"ok","storage":"ok"},"hora":"..."}
```

Si dice `"db":"error"`, MySQL está apagado o las credenciales del `.env` no coinciden.

### Paso 3 — Abrir el portal

```
http://localhost/Cargas/portal/public/login
```

Aparece la pantalla de entrada.

> **La dirección larga no es un error.** El Apache de esta máquina tiene su raíz en
> `C:/xampp/htdocs/www`, no en `htdocs`, así que el portal se sirve por ruta. Esta es
> la forma de servir el portal bajo Apache en local con un subdirectorio; no afirma
> cómo se sirve en producción, que está pendiente de confirmar con TI.

---

## 3. La otra forma: servidor de desarrollo

Si no quieres tocar Apache, o necesitas ver cambios sin caché:

```bat
cd C:\xampp\htdocs\www\Cargas\portal
php artisan serve
```

Abre en:

```
http://127.0.0.1:8000/login
```

**Mientras uses esta opción, la ventana de la consola tiene que quedar abierta.** Si la
cierras, el servidor se detiene y la página deja de responder. Es la causa más común de
«no me abre el login».

Para detenerlo: `Ctrl + C` en esa ventana.

| | Apache | `php artisan serve` |
|---|---|---|
| Dirección | `http://localhost/Cargas/portal/public` | `http://127.0.0.1:8000` |
| ¿Hay que dejar una ventana abierta? | No: corre como servicio | Sí |
| Semejanza con producción | No confirmada: es el SAPI local (Apache con `mod_php` y subdirectorio). El SAPI de producción está pendiente de confirmar con TI | No aplica: es el servidor de desarrollo con raíz limpia |
| Recomendado para | **Mostrar el sistema** | Desarrollar |

Las direcciones generadas se adaptan solas a la forma en que entraste. No hay que
cambiar el `.env` para pasar de una a otra.

---

## 4. Entrar al sistema

| Rol | Usuario |
|---|---|
| Administrador | `admin@ssosorno.cl` |
| Revisor | `revisor@ssosorno.cl` |
| Encargado — Hospital Base | `encargado.hospital@ssosorno.cl` |
| Encargado — Postas Rurales | `encargado.postas@ssosorno.cl` |

La contraseña de estos usuarios **no está publicada en el repositorio**: es la que
defina en `REM_DEMO_PASSWORD`, dentro de `portal/.env`, antes de sembrar. No hay valor
por defecto; si falta o está vacía, la siembra falla y no crea usuarios. `iniciar.bat`
exige la variable y nunca imprime su valor.

Son usuarios **de desarrollo**: los crea el seeder solo en local/testing. En cualquier
entorno compartido se cambian. Las cuentas demo creadas con la contraseña antigua
conservan esa clave hasta que una persona las corrija (cambiar la clave o desactivarlas);
resembrar no modifica cuentas existentes. Ver [Despliegue pendiente](../../README.md#despliegue-pendiente).

---

## 5. Si la base está vacía: datos de demostración

Una base recién sembrada tiene catálogos y usuarios, pero **ningún envío**. Las pantallas
se ven vacías y el gráfico de completitud queda todo gris.

Para dejar el período **10/2026** con actividad repartida por los cinco estados:

```bat
cd C:\xampp\htdocs\www\Cargas\portal
php artisan db:seed --class=DemoSeeder
```

Crea seis envíos de ejemplo con archivos reales, hallazgos y una observación abierta.
Es idempotente: si lo ejecutas otra vez, reemplaza los anteriores y no duplica nada.

Detalle completo en [`00-como-funciona-el-sistema.md`](00-como-funciona-el-sistema.md), §8.

---

## 6. Detener el servidor

| Forma | Cómo |
|---|---|
| Apache | Panel de XAMPP → **Stop** en Apache. El portal deja de responder |
| `php artisan serve` | `Ctrl + C` en la consola |

MySQL conviene dejarlo encendido: si lo apagas, `/health` pasa a `"db":"error"` y las
pantallas fallan.

---

## 7. Cuando algo no abre

| Síntoma | Causa | Solución |
|---|---|---|
| La página no carga y Apache está apagado | Apache detenido | Start en el panel de XAMPP |
| `/health` responde `"db":"error"` | MySQL apagado, o `.env` con otra clave | Start MySQL; revisar `DB_*` en `portal/.env` |
| `php artisan serve` abre y a los segundos deja de responder | Se cerró la ventana de la consola | Volver a levantarlo y dejarla abierta |
| Apache no arranca: puerto 80 ocupado | Otro programa usa el puerto (IIS, Skype) | Detener el otro programa, o servir con `php artisan serve` |
| «Unknown database 'cargas_rem'» | La base no existe | `iniciar.bat` la crea; a mano es el paso 4 de [`como-probar.md`](../operacion/como-probar.md) |
| La primera página tarda ~10 segundos | Arranque en frío del intérprete y de la base | Normal. Las siguientes cargas son de menos de 1 segundo |
| `php -v` dice menos de 8.3 | Se está usando otro PHP del `PATH` o de otro XAMPP | Usar `C:\xampp\php\php.exe`, que es 8.6.0 |

---

## 8. Comprobar que todo está sano

```bat
cd C:\xampp\htdocs\www\Cargas\portal
php vendor\bin\phpunit
```

En local, con los fixtures de paridad disponibles, deben pasar **670 tests y 2426 aserciones** (los 4 tests de `ParidadValidadorTest` aportan 7 aserciones y no se omiten). En CI, sin esos fixtures, se esperan **670 tests, 2419 aserciones y 4 omitidos** (proyección: 2426 − 7 aserciones de paridad; pendiente de confirmar en el primer run del CI tras publicar H5). La suite usa su propia base (`cargas_rem_test`), así que no toca los datos de desarrollo.
