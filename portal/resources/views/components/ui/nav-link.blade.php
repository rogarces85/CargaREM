@props([
    'href',
    'icono',
    'activo' => false,
])

{{--
    Enlace de navegación.

    El estado activo se marca con `aria-current="page"` además del color: quien
    navega con lector de pantalla necesita saber dónde está, y el color solo no
    lo dice (constitución, principio 30).

    VIS-01: en el riel colapsado el texto visible se oculta con display:none y
    el icono es decorativo. Sin un nombre propio el enlace quedaría mudo para
    lector de pantalla. `aria-label` y `title` llevan el mismo texto visible
    (el nombre accesible contiene la etiqueta visible, WCAG 2.5.3) y `title`
    además muestra el tooltip al pasar el puntero sobre el icono.
--}}
@php
    $nombreAccesible = trim(preg_replace(
        '/\s+/u',
        ' ',
        html_entity_decode(strip_tags($slot->toHtml()), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
    ) ?? '');
@endphp
<a
    href="{{ $href }}"
    aria-label="{{ $nombreAccesible }}"
    title="{{ $nombreAccesible }}"
    @if ($activo) aria-current="page" @endif
    {{ $attributes->class([
        'group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-colors',
        'bg-sidebar-accent text-sidebar-accent-foreground' => $activo,
        'text-sidebar-foreground/70 hover:bg-sidebar-accent/50 hover:text-sidebar-foreground' => ! $activo,
    ]) }}
>
    <x-ui.icon
        :name="$icono"
        class="size-[18px] shrink-0 {{ $activo ? 'text-sidebar-accent-foreground' : 'text-sidebar-foreground/60 group-hover:text-sidebar-foreground' }}"
    />
    <span>{{ $slot }}</span>
</a>
