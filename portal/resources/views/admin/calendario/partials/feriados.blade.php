{{--
    Pestaña «Feriados»: la lista del año y sus acciones. El alta y la edición
    usan el mismo formulario genérico, así que el comportamiento es el de
    siempre; lo que cambia es dónde vive y a dónde vuelve.
--}}
@php
    $urlAlta = route('admin.calendario.feriados.create', ['anio' => $anio]);
    $urlLista = route('admin.calendario.feriados.index', ['anio' => $anio]);
@endphp

<x-ui.card class="p-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-xs text-muted-foreground">
            Los feriados nacionales y regionales que corren el plazo de los períodos que caen en este año.
        </p>

        <a href="{{ $urlAlta }}" class="btn btn-primary btn-sm">
            <x-ui.icon name="plus" class="size-3.5" />
            Nuevo feriado
        </a>
    </div>
</x-ui.card>

@if ($filas->isEmpty())
    <x-ui.empty
        icono="calendar-days"
        titulo="Sin feriados en {{ $anio }}"
        texto="Sin feriados, el plazo se calcula solo con fines de semana y puede quedar corrido."
    >
        <x-slot:accion>
            <a href="{{ $urlAlta }}" class="btn btn-primary">
                <x-ui.icon name="plus" class="size-4" />
                Nuevo feriado
            </a>
        </x-slot:accion>
    </x-ui.empty>
@else
    <x-ui.table>
        <caption class="sr-only">Feriados de {{ $anio }}</caption>
        <thead>
            <tr>
                @foreach ($columnas as $etiqueta => $campo)
                    <th scope="col">{{ $etiqueta }}</th>
                @endforeach
                <th scope="col" class="text-end">Acciones</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($filas as $fila)
                <tr>
                    @foreach ($columnas as $campo)
                        @php $valor = data_get($fila, $campo); @endphp
                        <td @class(['tabular' => is_numeric($valor)])>
                            @if ($valor instanceof \DateTimeInterface)
                                {{ $valor->format('d-m-Y') }}
                            @elseif ($valor === null || $valor === '')
                                <span class="text-muted-foreground">—</span>
                            @else
                                {{ $valor }}
                            @endif
                        </td>
                    @endforeach

                    <td class="text-end">
                        <a href="{{ route('admin.calendario.feriados.edit', ['feriado' => $fila, 'anio' => $anio]) }}"
                           class="btn btn-secondary btn-sm">
                            <x-ui.icon name="pencil" class="size-3.5" />
                            Editar
                        </a>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </x-ui.table>

    <div>{{ $filas->links() }}</div>
@endif
