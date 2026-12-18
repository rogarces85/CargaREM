@extends('layouts.panel')

@section('titulo', $usuario->name)

@section('contenido')
    @php $rol = $usuario->getRoleNames()->first(); @endphp

    <div class="mx-auto max-w-4xl space-y-6">

        <x-ui.page-header
            :titulo="$usuario->name"
            :subtitulo="$usuario->email"
            :migas="['Panel' => route('panel'), 'Usuarios' => route('admin.usuarios.index'), $usuario->name => null]"
        >
            <x-slot:acciones>
                <a href="{{ route('admin.usuarios.edit', $usuario) }}" class="btn btn-secondary">
                    <x-ui.icon name="pencil" class="size-4" />
                    Editar
                </a>
                <a href="{{ route('admin.usuarios.index') }}" class="btn btn-ghost">Volver</a>
            </x-slot:acciones>
        </x-ui.page-header>

        {{-- Identidad y estado. --}}
        <x-ui.card class="p-5">
            <div class="flex flex-wrap items-center gap-3">
                <x-ui.avatar :texto="$usuario->name" tamano="md" />

                <div class="min-w-0 flex-1">
                    <p class="font-medium">{{ $usuario->name }}</p>
                    <p class="text-xs text-muted-foreground">{{ $usuario->email }}</p>
                </div>

                @if ($rol)
                    <x-ui.badge :tono="\App\Support\RolUi::tono($rol)">{{ \App\Support\RolUi::etiqueta($rol) }}</x-ui.badge>
                @endif
                <x-ui.badge :tono="$usuario->activo ? 'ok' : 'idle'">
                    {{ $usuario->activo ? 'Activo' : 'Desactivado' }}
                </x-ui.badge>
            </div>

            @if ($rol)
                <p class="mt-3 text-sm text-muted-foreground">{{ \App\Support\RolUi::descripcion($rol) }}</p>
            @endif

            <dl class="mt-4 grid gap-x-6 gap-y-2 border-t border-border pt-4 text-sm sm:grid-cols-2">
                <div class="flex justify-between gap-3">
                    <dt class="text-muted-foreground">Alta</dt>
                    <dd class="text-end">{{ $usuario->created_at?->format('d-m-Y H:i') ?? '—' }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-muted-foreground">Último acceso</dt>
                    <dd class="text-end">{{ $usuario->ultimo_acceso?->format('d-m-Y H:i') ?? 'Nunca' }}</dd>
                </div>
            </dl>
        </x-ui.card>

        {{-- Alcance. --}}
        <x-ui.card class="p-5">
            <h2 class="text-sm font-semibold">Establecimientos asignados</h2>

            @if ($usuario->establecimientos->isEmpty())
                <p class="mt-2 text-sm text-muted-foreground">
                    Sin asignaciones.
                    @if ($rol === 'revisor' || $rol === 'encargado')
                        Mientras no tenga al menos uno, su bandeja estará vacía: no ve nada por diseño.
                    @endif
                </p>
            @else
                <ul class="mt-3 flex flex-wrap gap-1.5">
                    @foreach ($usuario->establecimientos->sortBy('nombre') as $establecimiento)
                        <li class="rounded border border-border bg-muted px-2 py-1 text-xs">
                            <span class="font-mono">{{ $establecimiento->codigo }}</span>
                            <span class="text-muted-foreground">{{ $establecimiento->nombre }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.card>

        {{-- Acciones que no pasan por el formulario. --}}
        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui.card class="p-5">
                <h2 class="text-sm font-semibold">{{ $usuario->activo ? 'Desactivar cuenta' : 'Activar cuenta' }}</h2>
                <p class="mt-1 text-xs text-muted-foreground">
                    @if ($usuario->activo)
                        Deja de poder entrar y su sesión abierta se cierra en la siguiente petición. No se borra nada: su historial se conserva.
                    @else
                        Vuelve a poder entrar con su contraseña de siempre.
                    @endif
                </p>

                @if ($usuario->id === auth()->id())
                    <p class="mt-3 text-xs text-muted-foreground">No puede desactivar su propia cuenta.</p>
                @else
                    <form method="POST" action="{{ route('admin.usuarios.alternar', $usuario) }}" class="mt-3"
                          @if ($usuario->activo) data-confirmar="¿Desactivar la cuenta de {{ $usuario->name }}? Dejará de poder entrar y su sesión abierta se cerrará." @endif>
                        @csrf
                        <button type="submit" class="btn {{ $usuario->activo ? 'btn-danger' : 'btn-primary' }} btn-sm">
                            {{ $usuario->activo ? 'Desactivar' : 'Activar' }}
                        </button>
                    </form>
                @endif
            </x-ui.card>

            <x-ui.card class="p-5">
                <h2 class="text-sm font-semibold">Resetear contraseña</h2>
                <p class="mt-1 text-xs text-muted-foreground">
                    Para cuando la olvidó. Sus sesiones abiertas en otros dispositivos se cierran en su siguiente petición.
                </p>

                @if ($usuario->id === auth()->id())
                    <p class="mt-3 text-xs text-muted-foreground">
                        La suya se cambia en <a href="{{ route('perfil.edit') }}" class="link">Mi cuenta</a>.
                    </p>
                @else
                    <form method="POST" action="{{ route('admin.usuarios.clave', $usuario) }}" class="mt-3 space-y-3"
                          data-confirmar="¿Cambiar la contraseña de {{ $usuario->name }}? Sus sesiones abiertas se cerrarán.">
                        @csrf
                        <x-ui.field nombre="password" etiqueta="Contraseña nueva" :error="$errors->first('password')" requerido>
                            <input type="password" name="password" id="password" class="input" minlength="12" required>
                        </x-ui.field>
                        <x-ui.field nombre="password_confirmation" etiqueta="Repítala" requerido>
                            <input type="password" name="password_confirmation" id="password_confirmation" class="input" minlength="12" required>
                        </x-ui.field>
                        <button type="submit" class="btn btn-primary btn-sm">Cambiar contraseña</button>
                    </form>
                @endif
            </x-ui.card>
        </div>

        {{-- Historial: qué hizo este usuario en el sistema. --}}
        <x-ui.card class="p-0">
            <h2 class="border-b border-border px-5 py-3 text-sm font-semibold">Últimas acciones</h2>

            @if ($acciones->isEmpty())
                <p class="px-5 py-6 text-center text-xs text-muted-foreground">Sin acciones registradas.</p>
            @else
                <ul class="divide-y divide-border">
                    @foreach ($acciones as $accion)
                        <li class="flex flex-wrap items-baseline justify-between gap-2 px-5 py-2.5">
                            <span class="font-mono text-xs">{{ $accion->evento }}</span>
                            <span class="text-xs text-muted-foreground">
                                {{ $accion->entidad }}{{ $accion->entidad_id ? ' #'.$accion->entidad_id : '' }}
                                · {{ $accion->created_at?->format('d-m-Y H:i') }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.card>

    </div>
@endsection
