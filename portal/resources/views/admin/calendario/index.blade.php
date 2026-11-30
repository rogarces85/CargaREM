@extends('layouts.panel')

@section('titulo', 'Calendario')

@section('contenido')
    @php
        $urlPlazos = route('admin.calendario.index', ['anio' => $anio, 'tab' => 'plazos']);
        $urlFeriados = route('admin.calendario.index', ['anio' => $anio, 'tab' => 'feriados']);
    @endphp

    <div class="mx-auto max-w-6xl space-y-6">

        <x-ui.page-header
            titulo="Calendario"
            subtitulo="Los plazos se calculan con el quinto día hábil del mes siguiente; los feriados son lo que entra a ese cálculo."
            :migas="['Panel' => route('panel'), 'Calendario' => null]"
        />

        {{-- Pestañas. Son enlaces, así que funcionan sin JavaScript y el año se
             conserva al cambiar de una a otra. --}}
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border">
            <nav class="-mb-px flex gap-1" aria-label="Secciones del calendario">
                <a href="{{ $urlPlazos }}"
                   @if ($tab === 'plazos') aria-current="page" @endif
                   class="border-b-2 px-4 py-2.5 text-sm font-medium transition-colors
                          @if ($tab === 'plazos') border-primary text-foreground @else border-transparent text-muted-foreground hover:border-border hover:text-foreground @endif">
                    <span class="inline-flex items-center gap-1.5">
                        <x-ui.icon name="calendar-check" class="size-4" />
                        Plazos
                    </span>
                </a>

                <a href="{{ $urlFeriados }}"
                   @if ($tab === 'feriados') aria-current="page" @endif
                   class="border-b-2 px-4 py-2.5 text-sm font-medium transition-colors
                          @if ($tab === 'feriados') border-primary text-foreground @else border-transparent text-muted-foreground hover:border-border hover:text-foreground @endif">
                    <span class="inline-flex items-center gap-1.5">
                        <x-ui.icon name="calendar-days" class="size-4" />
                        Feriados
                        <span class="rounded-full bg-muted px-1.5 text-[11px] tabular text-muted-foreground">{{ $feriados->count() }}</span>
                    </span>
                </a>
            </nav>

            {{-- Filtro por año: sirve a las dos pestañas. --}}
            <form method="GET" action="{{ route('admin.calendario.index') }}" class="flex items-end gap-2 pb-1">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <label for="anio" class="sr-only">Año</label>
                <input type="number" name="anio" id="anio" min="2010" max="2100" value="{{ $anio }}"
                       class="input w-28 tabular">
                <button type="submit" class="btn btn-secondary">Ver</button>
            </form>
        </div>

        @if ($tab === 'plazos')
            @include('admin.calendario.partials.plazos')
        @else
            @include('admin.calendario.partials.feriados')
        @endif

    </div>
@endsection
