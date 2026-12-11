@extends('layouts.panel')

@section('titulo', $titulo)

{{--
    Listado global de establecimientos, de solo lectura.

    Se conserva porque hay marcadores y enlaces externos que apuntan a
    `/admin/establecimientos`. El alta y la edición viven dentro del servicio
    (`admin.servicios.establecimientos.*`): aquí no hay botones que lleven a un
    formulario sin saber de qué servicio es el establecimiento.

    Las filas sin servicio se muestran igual: son datos históricos y esconderlas
    haría creer que no existen.
--}}

@section('contenido')
    <div class="mx-auto max-w-6xl space-y-6">

        <x-ui.page-header
            :titulo="$titulo"
            subtitulo="Todos los establecimientos cargados, con su Servicio de Salud. El alta y los cambios se hacen desde el servicio."
            :migas="['Panel' => route('panel'), $titulo => null]"
        >
            <x-slot:acciones>
                <a href="{{ route('admin.servicios.index') }}" class="btn btn-secondary">
                    <x-ui.icon name="chevron-left" class="size-4" />
                    Ver servicios
                </a>
            </x-slot:acciones>
        </x-ui.page-header>

        <x-ui.card class="p-5">
            <form method="GET" action="{{ route('admin.establecimientos.index') }}" class="flex flex-wrap items-end gap-3">
                <x-ui.field nombre="servicio" etiqueta="Servicio" class="w-72">
                    <select name="servicio" id="servicio" class="select">
                        <option value="">Todos</option>
                        @foreach ($servicios as $idServicio => $nombreServicio)
                            <option value="{{ $idServicio }}" @selected((string) $servicioSeleccionado === (string) $idServicio)>
                                {{ $nombreServicio }}
                            </option>
                        @endforeach
                    </select>
                </x-ui.field>

                <button type="submit" class="btn btn-primary h-10">
                    <x-ui.icon name="search" class="size-4" />
                    Filtrar
                </button>

                @if ($servicioSeleccionado !== null)
                    <a href="{{ route('admin.establecimientos.index') }}" class="btn btn-ghost h-10">
                        Quitar filtro
                    </a>
                @endif
            </form>
        </x-ui.card>

        @if ($filas->isEmpty())
            <x-ui.empty
                icono="inbox"
                titulo="No hay establecimientos que mostrar"
                :texto="$servicioSeleccionado === null
                    ? 'Todavía no se ha cargado ninguno. Se cargan dentro de un servicio.'
                    : 'Con este filtro no hay establecimientos. Pruebe con otro servicio.'"
            />
        @else
            <x-ui.table etiqueta="Establecimientos">
                <caption class="sr-only">{{ $titulo }}</caption>
                <thead>
                    <tr>
                        <th scope="col">Código</th>
                        <th scope="col">Nombre</th>
                        <th scope="col">Servicio</th>
                        <th scope="col">Tipo</th>
                        <th scope="col">Activo</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($filas as $fila)
                        <tr>
                            <td class="tabular">{{ $fila->codigo }}</td>
                            <td>{{ $fila->nombre }}</td>
                            <td>
                                @if ($fila->servicio !== null)
                                    <a href="{{ route('admin.servicios.establecimientos.index', $fila->servicio) }}"
                                       class="transition-colors hover:text-foreground">{{ $fila->servicio->nombre }}</a>
                                @else
                                    <span class="text-muted-foreground">Sin servicio</span>
                                @endif
                            </td>
                            <td>{{ $fila->tipo ?? '—' }}</td>
                            <td>
                                <x-ui.badge :tono="$fila->activo ? 'ok' : 'idle'">{{ $fila->activo ? 'Sí' : 'No' }}</x-ui.badge>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>

            <div>{{ $filas->links() }}</div>
        @endif

    </div>
@endsection
