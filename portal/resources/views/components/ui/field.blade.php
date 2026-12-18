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
    `id="{{ $idCampo }}"` con `$idCampo = $nombre`.
    El `id` de la etiqueta apunta al control por `for`, así que un lector de
    pantalla anuncia el nombre del campo y no solo el valor (principio 23).
    Se puede pasar `id` para que dos campos con el mismo `nombre` en la misma
    página (p. ej. creación y filtros) no compartan ids (WCAG 1.3.1 / 4.1.1).

    VIS-07 y VIS-08: el componente centraliza también la relación del control
    con su mensaje. Si hay error, el primer `input`, `select` o `textarea` del
    slot recibe `aria-invalid="true"` y `aria-describedby` apuntando a
    `{id}-error`; si solo hay ayuda, `aria-describedby` apunta a `{id}-ayuda`.
    Antes cada vista tenía que acordarse de escribirlo a mano y la mayoría de
    los formularios no lo hacía. Se respetan los atributos que la vista ya
    traiga escritos y se fusionan los ids para no duplicarlos.
--}}
@php
    $idCampo = $id ?? $nombre;
    $htmlControl = $slot->toHtml();
    $descripciones = [];

    if ($error) {
        $descripciones[] = $idCampo.'-error';
    } elseif ($ayuda) {
        $descripciones[] = $idCampo.'-ayuda';
    }

    if ($descripciones !== []) {
        $conAtributos = preg_replace_callback(
            '/<(input|select|textarea)\b([^>]*)>/i',
            static function (array $coincidencia) use ($error, $descripciones): string {
                $etiqueta = $coincidencia[1];
                $atributos = $coincidencia[2];

                if ($error && preg_match('/\saria-invalid\s*=/i', $atributos) !== 1) {
                    $atributos .= ' aria-invalid="true"';
                }

                $existentes = [];

                if (preg_match('/\saria-describedby\s*=\s*"([^"]*)"/i', $atributos, $actual) === 1) {
                    $existentes = preg_split('/\s+/', trim($actual[1])) ?: [];
                    $atributos = (string) preg_replace('/\saria-describedby\s*=\s*"[^"]*"/i', '', $atributos, 1);
                }

                $ids = array_values(array_unique(array_filter(array_merge($existentes, $descripciones))));

                return '<'.$etiqueta.$atributos.' aria-describedby="'.implode(' ', $ids).'">';
            },
            $htmlControl,
            1,
        );

        if ($conAtributos !== null) {
            $htmlControl = $conAtributos;
        }
    }

    // HtmlString conserva el HTML del slot ya compilado sin usar `{!! !!}`.
    $htmlControl = new \Illuminate\Support\HtmlString($htmlControl);
@endphp
<div {{ $attributes->class(['w-full']) }}>
    <label for="{{ $idCampo }}" class="campo">
        {{ $etiqueta }}
        @if ($requerido)
            <span class="text-status-danger-fg" aria-hidden="true">*</span>
        @endif
    </label>

    {{ $htmlControl }}

    @if ($error)
        <p id="{{ $idCampo }}-error" class="campo-error">
            <x-ui.icon name="circle-exclamation-point" class="mt-px size-3.5 shrink-0" />
            <span>{{ $error }}</span>
        </p>
    @elseif ($ayuda)
        <p id="{{ $idCampo }}-ayuda" class="campo-ayuda">{{ $ayuda }}</p>
    @endif
</div>
