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
 * Una sesión autenticada heredada (anterior a esta versión del portal) que no
 * traiga `auth_session_version` NO se adopta: se rechaza una vez con el mismo
 * logout/invalidate/regenerateToken y se le pide un login nuevo. Solo se
 * estampa la versión al salir cuando la petición entró como invitada (sin la
 * clave de autenticación del guard) y terminó autenticada en esa misma
 * petición: es el caso del POST de login y del inicio por cookie «recordarme».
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

    private const MENSAJE_LEGADA = 'Su sesión es anterior a la actualización de seguridad del portal y ya no es válida. Inicie sesión nuevamente.';

    public function handle(Request $request, Closure $next): Response
    {
        // El guard web del portal es SessionGuard; getName() devuelve la clave
        // de sesión donde Laravel guarda el id autenticado.
        $claveAutenticacion = Auth::guard('web')->getName();

        // Debe leerse ANTES de resolver el usuario: si la sesión ya trae la
        // clave del guard, venía autenticada de una petición anterior. Si no
        // la trae, la petición entra como invitada y podría autenticarse ahora
        // (login POST o cookie «recordarme»).
        $veniaAutenticada = $request->session()->has($claveAutenticacion);

        $usuario = $request->user();

        if ($usuario instanceof User) {
            if (! $usuario->puedeEntrar()) {
                return $this->expulsar($request, self::MENSAJE_DESACTIVADA);
            }

            $versionActual = (int) $usuario->session_version;

            if (! $request->session()->has(self::CLAVE_VERSION)) {
                if ($veniaAutenticada) {
                    // Sesión heredada sin sello: no se adopta su versión actual
                    // porque podría haber cambiado tras una desactivación y
                    // reactivación. Debe volver a iniciar sesión.
                    return $this->expulsar($request, self::MENSAJE_LEGADA);
                }

                // Invitada que se autenticó en esta petición (recaller): se
                // estampa al salir, no aquí.
            } elseif ((int) $request->session()->get(self::CLAVE_VERSION) !== $versionActual) {
                return $this->expulsar($request, self::MENSAJE_VERSION);
            }
        }

        $respuesta = $next($request);

        // Solo se estampa la autenticación originada en esta misma petición:
        // la petición entró sin la clave del guard y termina autenticada
        // (POST de login o inicio por cookie «recordarme»). Una sesión que ya
        // venía autenticada sin estampa fue rechazada arriba.
        $usuario = $request->user();

        if (! $veniaAutenticada
            && $usuario instanceof User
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
