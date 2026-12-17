<?php

use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Session\Middleware\AuthenticateSession;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->append(SecurityHeaders::class);

        /*
         * Endurecimiento de sesión (SEC-02):
         * - EnsureUserIsActive expulsa en la siguiente petición a una cuenta
         *   desactivada, aunque conserve su sesión o su cookie «recordarme».
         * - AuthenticateSession liga la sesión al hash de la contraseña: si un
         *   administrador la resetea, las sesiones anteriores se invalidan en
         *   su siguiente petición. El usuario que cambia su propia clave en
         *   Perfil conserva la suya porque el middleware guarda el hash nuevo
         *   al terminar esa misma petición.
         */
        $middleware->web(append: [
            EnsureUserIsActive::class,
            AuthenticateSession::class,
        ]);

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
