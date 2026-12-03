{{--
    Contenedor de tabla.

    La tabla en sí usa la clase `.tabla`, que define encabezados, filas, hover y
    separadores en un solo lugar. Sin eso, cada una de las diez tablas del
    portal repetiría nueve clases por celda. El `overflow-x-auto` mantiene la
    tabla usable en móvil sin romper el ancho de la página.

    El contenedor es enfocable (`tabindex="0"`) y se anuncia como región
    (`role="region"` + `aria-label`) para que un usuario de teclado pueda
    desplazar horizontalmente una tabla ancha con las flechas. Sin esto, las
    columnas de la derecha son inalcanzables sin ratón (WCAG 2.1.1).
--}}
@props(['etiqueta' => 'Tabla desplazable'])

<div {{ $attributes->class(['overflow-x-auto rounded-xl border border-border bg-card']) }}
     tabindex="0"
     role="region"
     aria-label="{{ $etiqueta }}">
    <table class="tabla">
        {{ $slot }}
    </table>
</div>
