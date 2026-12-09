@extends('layouts.panel')

@section('titulo', 'Cambiar versión de plantilla')

@section('contenido')
    @php
        $nombresMes = [1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril', 5 => 'mayo', 6 => 'junio',
            7 => 'julio', 8 => 'agosto', 9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre'];
    @endphp

    <div class="mx-auto max-w-4xl space-y-6">

        <x-ui.page-header
            titulo="Cambiar versión"
            subtitulo="Aplica una versión nueva en un tramo de meses, para una serie."
            :migas="['Panel' => route('panel'), 'Plantillas' => route('admin.plantillas.index', ['anio' => $anio]), 'Cambiar versión' => null]"
        />

        <x-ui.alert tono="info">
            Es la operación de todos los días cuando la Unidad publica una planilla nueva: se elige
            <strong>desde qué mes rige</strong> y, si el cambio no llega a fin de año,
            <strong>hasta qué mes</strong>. Los cambios posteriores que ya existan no se pisan.
        </x-ui.alert>

        {{-- Previsualización: qué va a pasar, antes de confirmar. --}}
        <x-ui.card class="p-5">
            <h2 class="text-sm font-semibold">Qué va a pasar</h2>

            <dl class="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                <div class="flex justify-between gap-3">
                    <dt class="text-muted-foreground">Serie</dt>
                    <dd class="text-end font-medium">{{ $serie->codigo }} — {{ $serie->nombre }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-muted-foreground">Desde</dt>
                    <dd class="text-end font-medium">{{ $nombresMes[$desdeMes] }} {{ $anio }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-muted-foreground">Hasta</dt>
                    <dd class="text-end font-medium">
                        {{ $nombresMes[$hastaMes ?? 12] }} {{ $anio }}
                        @if ($hastaMes === null)
                            <span class="text-muted-foreground">(hasta diciembre)</span>
                        @endif
                    </dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-muted-foreground">Meses a crear</dt>
                    <dd class="text-end font-medium tabular">{{ $plan['crea'] }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-muted-foreground">Meses a actualizar</dt>
                    <dd class="text-end font-medium tabular">{{ $plan['actualiza'] }}</dd>
                </div>
            </dl>

            @if ($plan['meses'] !== [])
                <p class="mt-3 text-xs text-muted-foreground">
                    Cubre:
                    @foreach ($plan['meses'] as $mes)
                        <span class="tabular">{{ $nombresMes[$mes] }}</span>@if (! $loop->last), @endif
                    @endforeach
                </p>
            @endif

            @if ($plan['respeta'] !== [])
                <x-ui.alert tono="warn" class="mt-3">
                    <span class="font-medium">Se respetan los cambios posteriores de:</span>
                    @foreach ($plan['respeta'] as $mes)
                        <span class="tabular">{{ $nombresMes[$mes] }}</span>@if (! $loop->last), @endif
                    @endforeach
                </x-ui.alert>
            @endif
        </x-ui.card>

        <form method="POST" action="{{ route('admin.plantillas.aplicar') }}" class="space-y-6">
            @csrf

            <x-ui.card class="p-5">
                <div class="space-y-4">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.field nombre="anio" etiqueta="Año" :error="$errors->first('anio')" requerido>
                            <input type="number" name="anio" id="anio" min="{{ (int) config('rem.anio_minimo') }}" max="2100"
                                   value="{{ old('anio', $anio) }}" class="input tabular" required>
                        </x-ui.field>

                        <x-ui.field nombre="serie_id" etiqueta="Serie" :error="$errors->first('serie_id')" requerido>
                            <select name="serie_id" id="serie_id" class="select" required>
                                @foreach ($series as $opcion)
                                    <option value="{{ $opcion->id }}" @selected(old('serie_id', $serie->id) == $opcion->id)>
                                        {{ $opcion->codigo }} — {{ $opcion->nombre }}
                                    </option>
                                @endforeach
                            </select>
                        </x-ui.field>

                        <x-ui.field nombre="desde_mes" etiqueta="Desde el mes" :error="$errors->first('desde_mes')" requerido>
                            <select name="desde_mes" id="desde_mes" class="select" required>
                                @foreach ($nombresMes as $numero => $nombre)
                                    <option value="{{ $numero }}" @selected(old('desde_mes', $desdeMes) == $numero)>
                                        {{ sprintf('%02d', $numero) }} · {{ $nombre }}
                                    </option>
                                @endforeach
                            </select>
                        </x-ui.field>

                        <x-ui.field nombre="hasta_mes" etiqueta="Hasta el mes" :error="$errors->first('hasta_mes')"
                                     ayuda="Si lo deja vacío, se aplica hasta diciembre.">
                            <select name="hasta_mes" id="hasta_mes" class="select"
                                    @if ($errors->has('hasta_mes')) aria-invalid="true" aria-describedby="hasta_mes-error" @endif>
                                <option value="">Hasta diciembre</option>
                                @foreach ($nombresMes as $numero => $nombre)
                                    <option value="{{ $numero }}" @selected((string) old('hasta_mes', $hastaMes) === (string) $numero)>
                                        {{ sprintf('%02d', $numero) }} · {{ $nombre }}
                                    </option>
                                @endforeach
                            </select>
                        </x-ui.field>

                        <x-ui.field nombre="version" etiqueta="Versión" :error="$errors->first('version')" requerido
                                     ayuda="Tal como aparece en la portada, p. ej. «Versión 1.2: Febrero 2026».">
                            <input type="text" name="version" id="version" maxlength="20"
                                   value="{{ old('version') }}" class="input" required>
                        </x-ui.field>

                        <x-ui.field nombre="serie_excel" etiqueta="Serie del Excel" :error="$errors->first('serie_excel')" requerido>
                            <input type="text" name="serie_excel" id="serie_excel" maxlength="60"
                                   value="{{ old('serie_excel', $serie->codigo) }}" class="input" required>
                        </x-ui.field>

                        <x-ui.field nombre="serie_interna" etiqueta="Serie interna" :error="$errors->first('serie_interna')" requerido>
                            <input type="text" name="serie_interna" id="serie_interna" maxlength="60"
                                   value="{{ old('serie_interna') }}" class="input" required>
                        </x-ui.field>
                    </div>

                    <x-ui.field nombre="hojas" etiqueta="Hojas y rangos" :error="$errors->first('hojas')"
                                 ayuda="Una por línea, con el formato NOMBRE|RANGO. Se aplican al par (año, serie interna).">
                        <textarea name="hojas" id="hojas" rows="8" class="textarea font-mono text-xs">{{ $hojas }}</textarea>
                    </x-ui.field>
                </div>
            </x-ui.card>

            <div class="flex items-center gap-2">
                <button type="submit" class="btn btn-primary">
                    <x-ui.icon name="check" class="size-4" />
                    Aplicar {{ $hastaMes === null ? 'desde '.$nombresMes[$desdeMes] : 'de '.$nombresMes[$desdeMes].' a '.$nombresMes[$hastaMes] }}
                </button>
                <a href="{{ route('admin.plantillas.index', ['anio' => $anio]) }}" class="btn btn-ghost">Cancelar</a>
            </div>
        </form>

    </div>
@endsection
