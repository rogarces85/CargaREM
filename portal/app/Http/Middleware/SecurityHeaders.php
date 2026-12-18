<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeceras de seguridad en todas las respuestas (T-F6-01).
 *
 * El portal no se incrusta en otro sitio, no adivina tipos de contenido y no
 * filtra a dónde navega el usuario. La CSP limita de dónde puede venir el
 * código que se ejecuta.
 *
 * SEC-03: cada respuesta lleva un nonce aleatorio propio. Se registra en Vite
 * antes de renderizar para que los tags de @vite lo hereden, y las vistas lo
 * ponen en sus <script> inline con Vite::cspNonce(). El navegador solo ejecuta
 * scripts del propio origen o con ese nonce; ya no se permite 'unsafe-inline'
 * en script-src.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // El nonce debe existir antes de que las vistas rendericen @vite y sus
        // scripts inline. Str::random usa el generador aleatorio seguro de PHP.
        $nonce = Vite::useCspNonce(Str::random(40));

        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'geolocation=(), microphone=(), camera=()');

        $response->headers->set('Content-Security-Policy', $this->politica($nonce));

        // HSTS solo tiene sentido sobre HTTPS: en HTTP el navegador lo ignora,
        // y enviarlo en local complica las pruebas.
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    private function politica(string $nonce): string
    {
        $partes = [
            "default-src 'self'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
            "object-src 'none'",
            "img-src 'self' data:",
            "font-src 'self' https://fonts.gstatic.com data:",
            // SEC-03b (pendiente, va con el cambio visual): los estilos en
            // línea siguen permitidos a sabiendas porque las vistas usan
            // atributos style y los componentes generan estilos propios. No
            // tiene relación con AdminLTE, que ya no existe en el portal.
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
            // SEC-03: los scripts inline de las vistas (tema, modales de
            // revisión, contadores de asignaciones) y los bundles de Vite
            // llevan el nonce de esta respuesta. Sin 'unsafe-inline'.
            "script-src 'self' 'nonce-".$nonce."'",
            "connect-src 'self'",
        ];

        return implode('; ', $partes);
    }
}
