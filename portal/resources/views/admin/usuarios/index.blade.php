@extends('layouts.panel')

@section('titulo', 'Usuarios')

@section('contenido')
    <div class="mx-auto max-w-6xl space-y-6">

        <x-ui.page-header
            titulo="Usuarios"
            subtitulo="Quién entra al portal, con qué rol y qué establecimientos alcanza."
            :migas="['Panel' => route('panel'), 'Usuarios' => null]"
        >
            <x-slot:acciones>
                <a href="{{ route('admin.usuarios.create') }}" class="btn btn-primary">
                    <x-ui.icon name="plus" class="size-4" />
                    Nuevo usuario
                </a>
            </x-slot:acciones>
        </x-ui.page-header>

        <x-ui.alert tono="info">
            Los usuarios <strong>no se eliminan: se desactivan</strong>. Así el historial —quién subió,
            quién aprobó, quién abrió un plazo— conserva su autor.
        </x-ui.alert>

        {{-- Filtros. --}}
        <x-ui.card class="p-5">
            <form method="GET" action="{{ route('admin.usuarios.index') }}"
                  class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 lg:items-end">
                <x-ui.field nombre="q" etiqueta="Buscar">
                    <input type="search" name="q" id="q" value="{{ $filtros['q'] ?? '' }}"
                           class="input" placeholder="Nombre o correo">
                </x-ui.field>

                <x-ui.field nombre="rol" etiqueta="Rol">
                    <select name="rol" id="rol" class="select">
                        <option value="">Todos</option>
                        @foreach ($roles as $valor => $etiqueta)
                            <option value="{{ $valor }}" @selected(($filtros['rol'] ?? '') === $valor)>{{ $etiqueta }}</option>
                        @endforeach
                    </select>
                </x-ui.field>

                <x-ui.field nombre="estado" etiqueta="Estado">
                    <select name="estado" id="estado" class="select">
                        <option value="">Todos</option>
                        <option value="activos" @selected(($filtros['estado'] ?? '') === 'activos')>Activos</option>
                        <option value="inactivos" @selected(($filtros['estado'] ?? '') === 'inactivos')>Desactivados</option>
                    </select>
                </x-ui.field>

                <button type="submit" class="btn btn-primary h-10">
                    <x-ui.icon name="search" class="size-4" />
                    Filtrar
                </button>
            </form>
        </x-ui.card>

        @if ($usuarios->isEmpty())
            <x-ui.empty
                icono="users"
                titulo="Sin usuarios con ese filtro"
                texto="Cambie el filtro o cree uno nuevo."
            >
                <x-slot:accion>
                    <a href="{{ route('admin.usuarios.index') }}" class="btn btn-secondary">Ver todos</a>
                </x-slot:accion>
            </x-ui.empty>
        @else
            <x-ui.table>
                <caption class="sr-only">Usuarios del portal</caption>
                <thead>
                    <tr>
                        <th scope="col">Nombre</th>
                        <th scope="col" class="hidden sm:table-cell">Rol</th>
                        <th scope="col" class="hidden md:table-cell">Establecimientos</th>
                        <th scope="col">Estado</th>
                        <th scope="col" class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($usuarios as $usuario)
                        @php $rol = $usuario->getRoleNames()->first(); @endphp
                        <tr>
                            <td>
                                <a href="{{ route('admin.usuarios.show', $usuario) }}"
                                   class="link font-medium">{{ $usuario->name }}</a>
                                <span class="block text-xs text-muted-foreground">{{ $usuario->email }}</span>
                            </td>

                            <td class="hidden sm:table-cell">
                                @if ($rol)
                                    <x-ui.badge :tono="\App\Support\RolUi::tono($rol)">
                                        {{ \App\Support\RolUi::etiqueta($rol) }}
                                    </x-ui.badge>
                                @else
                                    <span class="text-xs text-muted-foreground">Sin rol</span>
                                @endif
                            </td>

                            <td class="hidden tabular text-muted-foreground md:table-cell">
                                {{ $usuario->establecimientos->count() }}
                            </td>

                            <td>
                                <x-ui.badge :tono="$usuario->activo ? 'ok' : 'idle'">
                                    {{ $usuario->activo ? 'Activo' : 'Desactivado' }}
                                </x-ui.badge>
                            </td>

                            <td class="text-end">
                                <div class="inline-flex items-center gap-1">
                                    <a href="{{ route('admin.usuarios.edit', $usuario) }}"
                                       class="btn btn-secondary btn-sm">
                                        <x-ui.icon name="pencil" class="size-3.5" />
                                        Editar
                                    </a>

                                    @if ($usuario->id !== auth()->id())
                                        <form method="POST" action="{{ route('admin.usuarios.alternar', $usuario) }}"
                                              @if ($usuario->activo) data-confirmar="¿Desactivar la cuenta de {{ $usuario->name }}? Dejará de poder entrar y su sesión abierta se cerrará." @endif>
                                            @csrf
                                            <button type="submit" class="btn {{ $usuario->activo ? 'btn-ghost' : 'btn-secondary' }} btn-sm">
                                                {{ $usuario->activo ? 'Desactivar' : 'Activar' }}
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>

            <div>{{ $usuarios->links() }}</div>
        @endif

    </div>
@endsection
