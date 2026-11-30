<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Establecimiento;
use App\Models\User;
use App\Services\Avisar;
use App\Support\RolUi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

/**
 * Gestión de usuarios (MOD-01, RF-013 a RF-016, RF-042).
 *
 * Un usuario nunca se elimina: se desactiva (R-ID-04). El historial —quién
 * subió, quién aprobó, quién abrió un plazo— cuelga de su id, y borrarlo
 * dejaría los envíos sin autor. «Gestión completa» aquí significa todo lo demás:
 * buscarlos, ver su ficha, activarlos y desactivarlos, y resetear su clave sin
 * pasar por el formulario de edición.
 *
 * El administrador no puede desactivarse ni quitarse el rol (R-ID-05), para no
 * perder el último acceso administrativo; además no puede dejar el sistema sin
 * ningún administrador activo.
 *
 * La v3 agrega el reparto de establecimientos en el mismo formulario: dar de
 * alta a un revisor sin establecimientos lo deja con una bandeja vacía, y eso
 * pasa por ser un fallo del sistema antes que una configuración pendiente.
 */
class UsuarioController extends Controller
{
    public function __construct(private readonly Avisar $avisar)
    {
    }

    public function index(Request $request): View
    {
        $filtros = $request->only(['q', 'rol', 'estado']);

        $consulta = User::query()->with(['roles', 'establecimientos']);

        if (! empty($filtros['q'])) {
            $texto = trim((string) $filtros['q']);

            $consulta->where(function ($q) use ($texto) {
                $q->where('name', 'like', "%{$texto}%")
                    ->orWhere('email', 'like', "%{$texto}%");
            });
        }

        if (! empty($filtros['rol'])) {
            $consulta->role($filtros['rol']);
        }

        if (($filtros['estado'] ?? '') === 'activos') {
            $consulta->where('activo', true);
        } elseif (($filtros['estado'] ?? '') === 'inactivos') {
            $consulta->where('activo', false);
        }

        return view('admin.usuarios.index', [
            'usuarios' => $consulta->orderBy('name')->paginate(25)->withQueryString(),
            'filtros'  => $filtros,
            'roles'    => RolUi::opciones(Role::orderBy('name')->pluck('name')->all()),
        ]);
    }

    /** Ficha de sólo lectura: quién es, qué alcanza y qué hizo. */
    public function show(User $usuario): View
    {
        return view('admin.usuarios.show', [
            'usuario' => $usuario->load(['roles', 'establecimientos', 'servicio']),
            'rol'     => $usuario->getRoleNames()->first(),
            'acciones' => Auditoria::query()
                ->where('usuario_id', $usuario->id)
                ->orderByDesc('created_at')
                ->limit(15)
                ->get(),
        ]);
    }

    public function create(): View
    {
        return $this->formulario(new User(), route('admin.usuarios.store'), 'POST', 'Nuevo usuario');
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'name'        => ['required', 'string', 'max:150'],
            'email'       => ['required', 'email', 'max:190', Rule::unique('users', 'email')],
            'password'    => ['required', 'string', 'min:12'],
            'rol'         => ['required', Rule::in(Role::pluck('name')->all())],
            'activo'      => ['boolean'],
            'establecimientos'   => ['array'],
            'establecimientos.*' => ['integer', 'exists:establecimientos,id'],
        ]);

        $usuario = DB::transaction(function () use ($datos) {
            $usuario = User::create([
                'name'     => $datos['name'],
                'email'    => $datos['email'],
                'password' => Hash::make($datos['password']),
                'activo'   => (bool) ($datos['activo'] ?? true),
            ]);

            $usuario->syncRoles([$datos['rol']]);
            $usuario->establecimientos()->sync($datos['establecimientos'] ?? []);

            return $usuario;
        });

        // R-ALC-01: un revisor o un encargado sin establecimientos no ve nada.
        // El aviso al administrador convierte un síntoma mudo en una tarea.
        if ($this->repartePorEstablecimiento($usuario) && $usuario->establecimientos()->count() === 0) {
            $this->avisar->sinAsignacion($usuario);
        }

        return redirect()
            ->route('admin.usuarios.index')
            ->with('ok', 'Usuario creado.');
    }

    public function edit(User $usuario): View
    {
        return $this->formulario($usuario, route('admin.usuarios.update', $usuario), 'PUT', 'Editar usuario');
    }

    public function update(Request $request, User $usuario): RedirectResponse
    {
        $datos = $request->validate([
            'name'        => ['required', 'string', 'max:150'],
            'email'       => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($usuario->id)],
            'password'    => ['nullable', 'string', 'min:12'],
            'rol'         => ['required', Rule::in(Role::pluck('name')->all())],
            'activo'      => ['boolean'],
            'establecimientos'   => ['array'],
            'establecimientos.*' => ['integer', 'exists:establecimientos,id'],
        ]);

        // R-ID-05: el administrador no puede desactivarse ni cambiarse el rol
        // a sí mismo. Evita perder el último acceso administrativo.
        if ($usuario->id === $request->user()->id) {
            if (! (bool) ($datos['activo'] ?? true)) {
                return back()->withErrors(['activo' => 'No puede desactivar su propia cuenta.']);
            }

            if ($datos['rol'] !== 'admin') {
                return back()->withErrors(['rol' => 'No puede quitarse el rol de administrador.']);
            }
        }

        if (! empty($datos['password']) && $usuario->id === $request->user()->id) {
            return back()->withErrors(['password' => 'Use su perfil para cambiar su propia contraseña.']);
        }

        DB::transaction(function () use ($usuario, $datos, $request) {
            $usuario->fill([
                'name'   => $datos['name'],
                'email'  => $datos['email'],
                'activo' => (bool) ($datos['activo'] ?? true),
            ]);

            if (! empty($datos['password'])) {
                $usuario->password = Hash::make($datos['password']);
            }

            $usuario->save();
            $usuario->syncRoles([$datos['rol']]);

            // El administrador no se reparte a sí mismo: su alcance es global y
            // sincronizar vacío le borraría cualquier asignación previa sin que
            // la pantalla la muestre.
            if ($usuario->id !== $request->user()->id) {
                $usuario->establecimientos()->sync($datos['establecimientos'] ?? []);
            }
        });

        if ($this->repartePorEstablecimiento($usuario) && $usuario->establecimientos()->count() === 0) {
            $this->avisar->sinAsignacion($usuario);
        }

        return redirect()
            ->route('admin.usuarios.index')
            ->with('ok', 'Usuario actualizado.');
    }

    /**
     * Activa o desactiva un usuario (R-ID-04).
     *
     * Es la alternativa a borrar: el historial se conserva y el usuario
     * simplemente no puede entrar.
     */
    public function alternar(Request $request, User $usuario): RedirectResponse
    {
        // R-ID-05: nadie se desactiva a sí mismo.
        if ($usuario->id === $request->user()->id) {
            return back()->withErrors(['activo' => 'No puede desactivar su propia cuenta.']);
        }

        $nuevoEstado = ! $usuario->activo;

        // No dejar el sistema sin administradores activos: sería perder el
        // único acceso que puede repartir permisos.
        if (! $nuevoEstado && $this->ultimoAdminActivo($usuario)) {
            return back()->withErrors([
                'activo' => 'Es el último administrador activo: no se puede desactivar.',
            ]);
        }

        $usuario->update(['activo' => $nuevoEstado]);

        return redirect()
            ->back()
            ->with('ok', $usuario->activo
                ? "{$usuario->name} puede volver a entrar."
                : "{$usuario->name} quedó desactivado. Su historial se conserva.");
    }

    /**
     * Reset de la contraseña como acción propia (RF-014).
     *
     * No pasa por el formulario de edición: cuando alguien olvida su clave, el
     * administrador no debería tener que revisar el resto del perfil.
     */
    public function clave(Request $request, User $usuario): RedirectResponse
    {
        // La propia clave se cambia en «Mi cuenta», con la actual.
        if ($usuario->id === $request->user()->id) {
            return back()->withErrors([
                'password' => 'Use su perfil para cambiar su propia contraseña.',
            ]);
        }

        $datos = $request->validate([
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ], [
            'password.required'  => 'Escriba la contraseña nueva.',
            'password.min'       => 'La contraseña necesita al menos 12 caracteres.',
            'password.confirmed' => 'Las dos contraseñas no coinciden.',
        ]);

        $usuario->update(['password' => Hash::make($datos['password'])]);

        return redirect()
            ->back()
            ->with('ok', "Contraseña de {$usuario->name} actualizada. Sus sesiones abiertas no se cierran.");
    }

    /** ¿Es el último administrador activo del sistema? */
    private function ultimoAdminActivo(User $usuario): bool
    {
        if (! $usuario->hasRole('admin')) {
            return false;
        }

        return User::query()
            ->where('activo', true)
            ->whereHas('roles', fn ($q) => $q->where('name', 'admin'))
            ->whereKeyNot($usuario->id)
            ->doesntExist();
    }

    /** ¿El rol de este usuario se define por establecimientos asignados? */
    private function repartePorEstablecimiento(User $usuario): bool
    {
        return $usuario->hasAnyRole(['revisor', 'encargado']);
    }

    private function formulario(User $usuario, string $accion, string $metodo, string $prefijo): View
    {
        return view('admin.usuarios.form', [
            'titulo'    => $prefijo,
            'usuario'   => $usuario,
            'accion'    => $accion,
            'metodo'    => $metodo,
            'roles'     => RolUi::opciones(Role::orderBy('name')->pluck('name')->all()),
            'rolActual' => $usuario->exists ? $usuario->getRoleNames()->first() : 'encargado',
            'asignados' => $usuario->exists
                ? $usuario->establecimientos()->pluck('establecimientos.id')->all()
                : [],
            // Solo los activos: asignar un establecimiento dado de baja no da
            // acceso a nada y ensucia la lista.
            'establecimientos' => Establecimiento::where('activo', true)
                ->orderByRaw('comuna IS NULL')
                ->orderBy('comuna')
                ->orderBy('nombre')
                ->get()
                ->groupBy(fn (Establecimiento $e) => $e->comuna ?: 'Sin comuna'),
        ]);
    }
}
