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
 * La cookie «recordarme» antigua tampoco sirve: al cambiar `activo` se rota
 * `remember_token` (ver App\Models\User::booted) y, además, aquí se comprueba
 * `puedeEntrar()` en cada petición.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario instanceof User && ! $usuario->puedeEntrar()) {
            Auth::guard('web')->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()
                ->route('login')
                ->withErrors(['email' => 'Su cuenta está desactivada. Contacte al administrador del portal.']);
        }

        return $next($request);
    }
}
