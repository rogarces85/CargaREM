@extends('layouts.panel')

@section('titulo', $titulo)

{{--
    Listado de servicios.

    Es la vista propia del módulo: el listado genérico (`admin/index.blade.php`)
    no puede enlazar cada fila a sus establecimientos sin saber de relaciones.
    La genérica sigue sirviendo a series, períodos, feriados y al listado anidado
    de establecimientos; esta solo agrega la columna del contador.
--}}

@section('contenido')
    <div class="mx-auto max-w-6xl space-y-6">

        <x-ui.page-header
            :titulo="$titulo"
            subtitulo="Cada servicio es el contenedor de sus establecimientos: se cargan y se editan dentro de él."
            :migas="['Panel' => route('panel'), $titulo => null]"
        >
            <x-slot:acciones>
                <a href="{{ route('admin.establecimientos.index') }}" class="btn btn-secondary">
                    <x-ui.icon name="building" class="size-4" />
                    Todos los establecimientos
                </a>
                <a href="{{ route($ruta . '.create') }}" class="btn btn-primary">
                    <x-ui.icon name="plus" class="size-4" />
                    Nuevo
                </a>
            </x-slot:acciones>
        </x-ui.page-header>

        @if ($filas->isEmpty())
            <x-ui.empty
                icono="hospital"
                titulo="Todavía no hay servicios"
                :texto="'Cree el primero con el botón «Nuevo»: sus establecimientos se cargan dentro de él.'"
            >
                <x-slot:accion>
                    <a href="{{ route($ruta . '.create') }}" class="btn btn-primary">
                        <x-ui.icon name="plus" class="size-4" />
                        Nuevo
                    </a>
                </x-slot:accion>
            </x-ui.empty>
        @else
            <x-ui.table etiqueta="Servicios de Salud">
                <caption class="sr-only">{{ $titulo }}</caption>
                <thead>
                    <tr>
                        @foreach ($columnas as $etiqueta => $campo)
                            <th scope="col">{{ $etiqueta }}</th>
                        @endforeach
                        <th scope="col">Establecimientos</th>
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
                                    @elseif (is_bool($valor))
                                        <x-ui.badge :tono="$valor ? 'ok' : 'idle'">{{ $valor ? 'Sí' : 'No' }}</x-ui.badge>
                                    @elseif ($valor === null || $valor === '')
                                        <span class="text-muted-foreground">—</span>
                                    @else
                                        {{ $valor }}
                                    @endif
                                </td>
                            @endforeach

                            {{-- El contador es la puerta al servicio. El texto visible
                                 es el número, así que el nombre accesible del
                                 enlace dice qué hay al otro lado. --}}
                            <td>
                                <a href="{{ route('admin.servicios.establecimientos.index', $fila) }}"
                                   class="btn btn-secondary btn-sm"
                                   aria-label="Establecimientos de {{ $fila->nombre }} ({{ $fila->establecimientos_count }})">
                                    <x-ui.icon name="building" class="size-3.5" />
                                    <span class="tabular">{{ $fila->establecimientos_count }}</span>
                                </a>
                            </td>

                            <td class="text-end">
                                <a href="{{ route($ruta . '.edit', $fila) }}" class="btn btn-secondary btn-sm">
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

    </div>
@endsection
