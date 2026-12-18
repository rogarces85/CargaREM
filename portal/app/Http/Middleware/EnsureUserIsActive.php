<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * SEC-02: una cuenta desactivada pierde el acceso aunque conserve la sesión.
 *
 * `activo` se comprueba al iniciar sesión, pero una sesión ya abierta seguía
 * siendo válida después de que un administrador desactivara la cuenta. Este
 * middleware corre en el grupo web: si el usuario autenticado ya no puede
 * entrar, cierra el guard web, invalida la sesión, regenera el token CSRF y
 * redirige al login con un error visible.
 *
 * Además, la sesión queda ligada a `users.session_version`. Si un administrador
 * desactiva y reactiva la cuenta antes de que la sesión antigua vuelva a pedir
 * nada, `activo` vuelve a ser true y el hash de la contraseña no cambió; la
 * versión sí cambió (se incrementa al cambiar `activo`), así que esa sesión
 * antigua se rechaza con el mismo logout/invalidate/regenerateToken y un error
 * distinto del de cuenta desactivada.
 *
 * La cookie «recordarme» antigua tampoco sirve: al cambiar `activo` se rota
 * `remember_token` (ver App\Models\User::booted) y, además, aquí se comprueba
 * `puedeEntrar()` en cada petición.
 */
class EnsureUserIsActive
{
    /** Clave de sesión donde se guarda la versión de cuenta con la que se abrió. */
    private const CLAVE_VERSION = 'auth_session_version';

    private const MENSAJE_DESACTIVADA = 'Su cuenta está desactivada. Contacte al administrador del portal.';

    private const MENSAJE_VERSION = 'Su sesión dejó de ser válida tras un cambio en la cuenta. Inicie sesión nuevamente.';

    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario instanceof User) {
            if (! $usuario->puedeEntrar()) {
                return $this->expulsar($request, self::MENSAJE_DESACTIVADA);
            }

            $versionActual = (int) $usuario->session_version;

            if (! $request->session()->has(self::CLAVE_VERSION)) {
                // Compatibilidad con sesiones anteriores a esta columna y con
                // actingAs en pruebas: la primera petición las liga a la
                // versión actual de la cuenta.
                $request->session()->put(self::CLAVE_VERSION, $versionActual);
            } elseif ((int) $request->session()->get(self::CLAVE_VERSION) !== $versionActual) {
                return $this->expulsar($request, self::MENSAJE_VERSION);
            }
        }

        $respuesta = $next($request);

        // Un login ocurrido en esta misma petición no tenía usuario al entrar.
        // Se estampa al salir para que la sesión quede ligada desde el inicio y
        // no se adopte una versión posterior si la cuenta se desactiva y
        // reactiva antes de la primera visita autenticada.
        $usuario = $request->user();

        if ($usuario instanceof User
            && $usuario->puedeEntrar()
            && ! $request->session()->has(self::CLAVE_VERSION)) {
            $request->session()->put(self::CLAVE_VERSION, (int) $usuario->session_version);
        }

        return $respuesta;
    }

    private function expulsar(Request $request, string $mensaje): Response
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()
            ->route('login')
            ->withErrors(['email' => $mensaje]);
    }
}
