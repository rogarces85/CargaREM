@props([
    'nombre',
    'id' => null,
    'etiqueta',
    'error' => null,
    'ayuda' => null,
    'requerido' => false,
])

{{--
    Campo de formulario: etiqueta, control, mensaje.

    El control entra por el slot y su `id` debe ser el mismo valor que usa el
    `for` de la etiqueta: si se pasa el prop `id`, el control debe llevar
    `id="{{ $idCampo }}"` (ese valor); si no se pasa, el de `nombre`, es decir
    `id="{{ $idCampo }}"` con `$idCampo = $nombre`. Cuando hay error, debe
    llevar además `aria-invalid="true" aria-describedby="{{ $idCampo }}-error"`.
    El `id` de la etiqueta apunta al control por `for`, así que un lector de
    pantalla anuncia el nombre del campo y no solo el valor (principio 23).
    Se puede pasar `id` para que dos campos con el mismo `nombre` en la misma
    página (p. ej. creación y filtros) no compartan ids (WCAG 1.3.1 / 4.1.1).
--}}
@php
    $idCampo = $id ?? $nombre;
@endphp
<div {{ $attributes->class(['w-full']) }}>
    <label for="{{ $idCampo }}" class="campo">
        {{ $etiqueta }}
        @if ($requerido)
            <span class="text-status-danger-fg" aria-hidden="true">*</span>
        @endif
    </label>

    {{ $slot }}

    @if ($error)
        <p id="{{ $idCampo }}-error" class="campo-error">
            <x-ui.icon name="circle-exclamation-point" class="mt-px size-3.5 shrink-0" />
            <span>{{ $error }}</span>
        </p>
    @elseif ($ayuda)
        <p id="{{ $idCampo }}-ayuda" class="campo-ayuda">{{ $ayuda }}</p>
    @endif
</div>
