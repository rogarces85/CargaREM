# Portal M7 — aplicación Laravel

Este directorio contiene la aplicación del portal. La documentación de conjunto
—contexto, stack de trabajo, puesta en marcha, usuarios demo y estado del
proyecto— está en el [README de la raíz](../README.md).

- **Qué es:** el módulo web de envío mensual de estadísticas REM por
  establecimiento (carga, validación, revisión y aprobación). No reemplaza a la
  aplicación de escritorio Cargas REM.
- **Stack de trabajo:** Laravel 13.48.0 sobre PHP 8.6.0 (Composer exige `^8.3`),
  con Blade, Tailwind CSS 4.3.5 y Vite 6.4.6. La UI compilada viaja en
  `public/build/`.
- **Puesta en marcha:** [Cómo ejecutar el portal y probar archivos](../docs/operacion/como-probar.md)
  y [Levantar el servidor](../docs/manual/levantar-el-servidor.md).
- **Seguridad y despliegue pendiente:** [SECURITY.md](SECURITY.md) y la sección
  «Despliegue pendiente» del [README de la raíz](../README.md#despliegue-pendiente).

El esqueleto inicial proviene de Laravel; se reconoce y agradece a Laravel y a
sus colaboradores el framework y su documentación (https://laravel.com).
