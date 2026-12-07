@extends('layouts.panel')

@section('titulo', 'Plantillas')

@section('contenido')
    @php
        $nombresMes = [1 => 'ene', 2 => 'feb', 3 => 'mar', 4 => 'abr', 5 => 'may', 6 => 'jun',
            7 => 'jul', 8 => 'ago', 9 => 'sep', 10 => 'oct', 11 => 'nov', 12 => 'dic'];
    @endphp

    <div class="mx-auto max-w-6xl space-y-6">

        <x-ui.page-header
            titulo="Plantillas"
            subtitulo="Qué versión de la planilla rige en cada tramo del año, por serie."
            :migas="['Panel' => route('panel'), 'Plantillas' => null]"
        >
            <x-slot:acciones>
                <a href="{{ route('admin.plantillas.create', ['anio' => $anio]) }}" class="btn btn-secondary">
                    <x-ui.icon name="plus" class="size-4" />
                    Fila suelta
                </a>
                <a href="{{ route('admin.plantillas.cambiar', ['anio' => $anio]) }}" class="btn btn-primary">
                    <x-ui.icon name="arrow-up-down" class="size-4" />
                    Cambiar versión
                </a>
            </x-slot:acciones>
        </x-ui.page-header>

        <x-ui.alert tono="info">
            Un cambio de versión rige <strong>desde el mes que elija hasta diciembre</strong>.
            No es necesario tocar los doce meses: la operación es una sola y respeta los cambios
            posteriores que ya existan.
        </x-ui.alert>

        {{-- Filtro por año. --}}
        <x-ui.card class="p-5">
            <form method="GET" action="{{ route('admin.plantillas.index') }}" class="flex flex-wrap items-end gap-3">
                <x-ui.field nombre="anio" etiqueta="Año" class="w-32">
                    <input type="number" name="anio" id="anio" min="{{ (int) config('rem.anio_minimo') }}" max="2100" value="{{ $anio }}" class="input tabular">
                </x-ui.field>
                <button type="submit" class="btn btn-primary h-10">
                    <x-ui.icon name="search" class="size-4" />
                    Ver
                </button>
                <p class="pb-2.5 text-xs text-muted-foreground">{{ $total }} fila(s) de plantilla en {{ $anio }}</p>
            </form>
        </x-ui.card>

        @forelse ($series as $grupo)
            <x-ui.card class="p-0">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border px-5 py-3">
                    <div class="min-w-0">
                        <h2 class="text-sm font-semibold">
                            Serie {{ $grupo['serie']?->codigo ?? '—' }}
                            <span class="font-normal text-muted-foreground">{{ $grupo['serie']?->nombre }}</span>
                        </h2>
                        <p class="text-xs text-muted-foreground">{{ $grupo['serie']?->periodicidadLegible() }}</p>
                    </div>

                    @if ($grupo['serie'])
                        <a href="{{ route('admin.plantillas.cambiar', ['anio' => $anio, 'serie_id' => $grupo['serie']->id]) }}"
                           class="btn btn-ghost btn-sm">
                            <x-ui.icon name="arrow-up-down" class="size-3.5" />
                            Cambiar versión de esta serie
                        </a>
                    @endif
                </div>

                @if ($grupo['tramos'] === [])
                    <p class="px-5 py-6 text-center text-xs text-muted-foreground">
                        Sin plantillas en {{ $anio }}. Cárguelas con «Cambiar versión» o «Fila suelta».
                    </p>
                @else
                    {{-- Línea de tiempo: una fila por tramo, con sus meses. --}}
                    <div class="overflow-x-auto">
                        <table class="tabla tabla-registros">
                            <caption class="sr-only">Tramos de versión de la serie {{ $grupo['serie']?->codigo }} en {{ $anio }}</caption>
                            <thead>
                                <tr>
                                    <th scope="col">Tramo</th>
                                    <th scope="col">Versión</th>
                                    <th scope="col" class="hidden sm:table-cell">Serie del Excel</th>
                                    <th scope="col" class="hidden md:table-cell">Hojas</th>
                                    <th scope="col" class="text-end">Acción</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($grupo['tramos'] as $tramo)
                                    <tr>
                                        <td class="tabular font-medium">
                                            {{ $nombresMes[$tramo['desde']] }} — {{ $nombresMes[$tramo['hasta']] }}
                                            <span class="block text-[11px] font-normal text-muted-foreground">
                                                {{ $tramo['hasta'] - $tramo['desde'] + 1 }} mes(es)
                                            </span>
                                        </td>
                                        <td>
                                            <span class="inline-flex flex-wrap items-center gap-1.5">
                                                <span class="font-mono text-xs">{{ $tramo['version'] }}</span>
                                                @if ($tramo['vigenteHoy'])
                                                    <x-ui.badge tono="ok" :punto="false">Vigente</x-ui.badge>
                                                @endif
                                            </span>
                                        </td>
                                        <td class="hidden text-xs text-muted-foreground sm:table-cell">{{ $tramo['serie_excel'] }}</td>
                                        <td class="hidden tabular text-xs text-muted-foreground md:table-cell">{{ $tramo['hojas'] }}</td>
                                        <td class="text-end">
                                            <a href="{{ route('admin.plantillas.index', ['anio' => $anio, 'serie_id' => $grupo['serie']?->id]) }}"
                                               class="btn btn-secondary btn-sm"
                                               aria-label="Ver las filas de la serie {{ $grupo['serie']?->codigo }}">
                                                <x-ui.icon name="pencil" class="size-3.5" />
                                                Ver filas
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                @if ($grupo['mesesSinPlantilla'] !== [])
                    <p class="border-t border-border px-5 py-2.5 text-xs text-muted-foreground">
                        Sin plantilla en:
                        @foreach ($grupo['mesesSinPlantilla'] as $mes)
                            <span class="tabular">{{ $nombresMes[$mes] }}</span>@if (! $loop->last), @endif
                        @endforeach
                    </p>
                @endif
            </x-ui.card>
        @empty
            <x-ui.empty
                icono="file-spreadsheet"
                titulo="No hay series cargadas"
                texto="Las plantillas cuelgan de una serie. Cree primero las series del catálogo."
            />
        @endforelse

        {{-- Filas sueltas de una serie: la vista de detalle para corregir un mes
             concreto sin pasar por el cambio masivo. --}}
        @if ($serieId !== null)
            <x-ui.card class="p-0">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border px-5 py-3">
                    <h2 class="text-sm font-semibold">
                        Filas de {{ $anio }}
                        <a href="{{ route('admin.plantillas.index', ['anio' => $anio]) }}"
                           class="ms-2 text-xs font-normal text-muted-foreground underline underline-offset-2">
                            ver todas
                        </a>
                    </h2>
                    <a href="{{ route('admin.plantillas.create', ['anio' => $anio]) }}" class="btn btn-secondary btn-sm">
                        <x-ui.icon name="plus" class="size-3.5" />
                        Nueva fila
                    </a>
                </div>

                @if ($filas->isEmpty())
                    <p class="px-5 py-6 text-center text-xs text-muted-foreground">
                        Esa serie no tiene filas en {{ $anio }}.
                    </p>
                @else
                    <div class="overflow-x-auto">
                        <table class="tabla">
                            <caption class="sr-only">Filas de plantilla de la serie en {{ $anio }}</caption>
                            <thead>
                                <tr>
                                    <th scope="col">Mes</th>
                                    <th scope="col">Versión</th>
                                    <th scope="col" class="hidden sm:table-cell">Serie del Excel</th>
                                    <th scope="col" class="hidden md:table-cell">Serie interna</th>
                                    <th scope="col" class="text-end">Acción</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($filas as $fila)
                                    <tr>
                                        <td class="tabular font-medium">{{ sprintf('%02d', $fila->mes) }}</td>
                                        <td class="font-mono text-xs">{{ $fila->version }}</td>
                                        <td class="hidden text-xs text-muted-foreground sm:table-cell">{{ $fila->serie_excel }}</td>
                                        <td class="hidden text-xs text-muted-foreground md:table-cell">{{ $fila->serie_interna }}</td>
                                        <td class="text-end">
                                            <a href="{{ route('admin.plantillas.edit', $fila) }}" class="btn btn-secondary btn-sm">
                                                <x-ui.icon name="pencil" class="size-3.5" />
                                                Editar
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-ui.card>
        @endif

    </div>
@endsection
