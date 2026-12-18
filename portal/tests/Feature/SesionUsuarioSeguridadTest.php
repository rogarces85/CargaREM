<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * SEC-02: la sesión y el «recordarme» no sobreviven a una desactivación ni a
 * un cambio de contraseña; el cambio propio en Perfil sí conserva la sesión.
 *
 * Estas pruebas usan peticiones HTTP reales con el driver de sesión `file`
 * sobre un directorio temporal de la prueba, cookies cifradas reales y un
 * guard nuevo en cada petición. No usan `actingAs`: así se comprueba de verdad
 * que la sesión anterior deja de autenticar en la siguiente petición.
 * `SESSION_DRIVER` del proyecto no se modifica (phpunit.xml sigue con `array`
 * para el resto de la suite; aquí se aísla el almacén en un directorio temporal).
 */
class SesionUsuarioSeguridadTest extends TestCase
{
    use RefreshDatabase;

    private string $directorioSesiones;

    private string $nombreRecaller;

    private string $nombreAutenticacion;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->directorioSesiones = sys_get_temp_dir().DIRECTORY_SEPARATOR.'rem-sesiones-test-'.bin2hex(random_bytes(8));

        if (! mkdir($this->directorioSesiones, 0777, true) && ! is_dir($this->directorioSesiones)) {
            $this->fail('No se pudo crear el directorio temporal de sesiones de la prueba.');
        }

        config([
            'session.driver' => 'file',
            'session.files' => $this->directorioSesiones,
        ]);

        $this->nombreRecaller = $this->app['auth']->guard('web')->getRecallerName();
        $this->nombreAutenticacion = $this->app['auth']->guard('web')->getName();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        if (isset($this->directorioSesiones) && is_dir($this->directorioSesiones)) {
            foreach ((array) glob($this->directorioSesiones.DIRECTORY_SEPARATOR.'*') as $archivo) {
                if (is_file($archivo)) {
                    @unlink($archivo);
                }
            }

            @rmdir($this->directorioSesiones);
        }
    }

    public function test_un_usuario_con_sesion_real_desactivado_es_expulsado_en_la_siguiente_peticion(): void
    {
        $admin = $this->crearUsuario('admin@ssosorno.cl', 'ClaveAdminLarga123', 'admin');
        $usuario = $this->crearUsuario('encargado@ssosorno.cl', 'ClaveUsuarioLarga123', 'encargado');

        $jarAdmin = $this->iniciarSesion($admin, 'ClaveAdminLarga123');
        $jarUsuario = $this->iniciarSesion($usuario, 'ClaveUsuarioLarga123');

        // La sesión real funciona antes de desactivar: no es un actingAs de prueba.
        $this->peticion('GET', '/panel', [], $jarUsuario)->assertOk();

        $tokenAntes = (string) $usuario->fresh()->remember_token;

        $respuestaAdmin = $this->peticion('POST', "/admin/usuarios/{$usuario->id}/activar", [], $jarAdmin);
        $respuestaAdmin->assertRedirect();
        $this->actualizarCookies($respuestaAdmin, $jarAdmin);

        $this->assertFalse($usuario->fresh()->activo);

        $tokenDespues = (string) $usuario->fresh()->remember_token;
        $this->assertNotSame($tokenAntes, $tokenDespues, 'Desactivar debe rotar remember_token');
        $this->assertSame(60, strlen($tokenDespues), 'El token nuevo debe ser Str::random(60)');

        $respuesta = $this->peticion('GET', '/panel', [], $jarUsuario);

        $respuesta->assertRedirect(route('login'));
        $this->assertGuest();

        // La redirección conserva un error visible en el login, no falla en silencio.
        $this->actualizarCookies($respuesta, $jarUsuario);
        $this->peticion('GET', '/login', [], $jarUsuario)
            ->assertOk()
            ->assertSee('Su cuenta está desactivada');
        $this->assertGuest();
    }

    public function test_alternar_activo_y_cambiar_password_rotan_remember_token(): void
    {
        $usuario = $this->crearUsuario('encargado@ssosorno.cl', 'ClaveInicialLarga123', 'encargado', true);

        $inicial = (string) $usuario->remember_token;
        $this->assertSame(60, strlen($inicial));

        $usuario->update(['activo' => false]);
        $trasDesactivar = (string) $usuario->fresh()->remember_token;
        $this->assertNotSame($inicial, $trasDesactivar);
        $this->assertSame(60, strlen($trasDesactivar));

        $usuario->update(['activo' => true]);
        $trasReactivar = (string) $usuario->fresh()->remember_token;
        $this->assertNotSame($trasDesactivar, $trasReactivar);
        $this->assertSame(60, strlen($trasReactivar));

        $usuario->update(['password' => 'ClaveNuevaLarga456']);
        $trasClave = (string) $usuario->fresh()->remember_token;
        $this->assertNotSame($trasReactivar, $trasClave);
        $this->assertSame(60, strlen($trasClave));
        $this->assertTrue(Hash::check('ClaveNuevaLarga456', $usuario->fresh()->password));

        // Un cambio que no toca contraseña ni estado no rota el token.
        $usuario->update(['name' => 'Nombre distinto']);
        $this->assertSame($trasClave, (string) $usuario->fresh()->remember_token);
    }

    public function test_session_version_sube_solo_al_cambiar_activo_y_no_al_cambiar_password(): void
    {
        $usuario = $this->crearUsuario('encargado@ssosorno.cl', 'ClaveInicialLarga123', 'encargado');

        $inicial = (int) $usuario->fresh()->session_version;
        $this->assertSame(0, $inicial);

        $usuario->update(['name' => 'Nombre distinto']);
        $this->assertSame($inicial, (int) $usuario->fresh()->session_version);

        $usuario->update(['password' => 'ClaveNuevaLarga456']);
        $this->assertTrue(Hash::check('ClaveNuevaLarga456', $usuario->fresh()->password));
        $this->assertSame(
            $inicial,
            (int) $usuario->fresh()->session_version,
            'Cambiar la contraseña no debe incrementar session_version'
        );

        $usuario->update(['activo' => false]);
        $this->assertSame($inicial + 1, (int) $usuario->fresh()->session_version);

        $usuario->update(['name' => 'Otro nombre']);
        $this->assertSame($inicial + 1, (int) $usuario->fresh()->session_version);

        // Guardar el mismo estado no es un cambio: no incrementa.
        $usuario->update(['activo' => false]);
        $this->assertSame($inicial + 1, (int) $usuario->fresh()->session_version);

        $usuario->update(['activo' => true]);
        $this->assertSame($inicial + 2, (int) $usuario->fresh()->session_version);

        $usuario->update(['password' => 'OtraClaveLarga789']);
        $this->assertSame(
            $inicial + 2,
            (int) $usuario->fresh()->session_version,
            'Un nuevo cambio de contraseña tampoco incrementa session_version'
        );
    }

    public function test_una_sesion_anterior_no_revive_si_la_cuenta_se_desactiva_y_reactiva(): void
    {
        $admin = $this->crearUsuario('admin@ssosorno.cl', 'ClaveAdminLarga123', 'admin');
        $usuario = $this->crearUsuario('encargado@ssosorno.cl', 'ClaveUsuarioLarga123', 'encargado');

        $jarAdmin = $this->iniciarSesion($admin, 'ClaveAdminLarga123');
        $jarViejo = $this->iniciarSesion($usuario, 'ClaveUsuarioLarga123');

        // La visita autenticada liga la sesión a la versión actual de la cuenta.
        $this->peticion('GET', '/perfil', [], $jarViejo)
            ->assertOk()
            ->assertSee('encargado@ssosorno.cl');

        $versionInicial = (int) $usuario->fresh()->session_version;
        $this->assertSame(0, $versionInicial);

        // Desactivar: activo=false, versión +1 y token rotado.
        $respuestaAdmin = $this->peticion('POST', "/admin/usuarios/{$usuario->id}/activar", [], $jarAdmin);
        $respuestaAdmin->assertRedirect();
        $this->actualizarCookies($respuestaAdmin, $jarAdmin);

        $this->assertFalse($usuario->fresh()->activo);
        $this->assertSame($versionInicial + 1, (int) $usuario->fresh()->session_version);

        // Reactivar antes de que el navegador antiguo vuelva a pedir nada.
        $respuestaAdmin = $this->peticion('POST', "/admin/usuarios/{$usuario->id}/activar", [], $jarAdmin);
        $respuestaAdmin->assertRedirect();
        $this->actualizarCookies($respuestaAdmin, $jarAdmin);

        $this->assertTrue($usuario->fresh()->activo);
        $this->assertSame($versionInicial + 2, (int) $usuario->fresh()->session_version);

        // La cookie de sesión antigua sigue existiendo y la cuenta está activa,
        // pero la versión de la sesión ya no coincide con la de la cuenta.
        $respuestaVieja = $this->peticion('GET', '/perfil', [], $jarViejo);
        $respuestaVieja->assertRedirect(route('login'));
        $this->assertGuest();

        // El motivo es la versión de sesión, con un error distinto al de cuenta
        // desactivada (la cuenta ya está activa otra vez).
        $this->actualizarCookies($respuestaVieja, $jarViejo);
        $this->peticion('GET', '/login', [], $jarViejo)
            ->assertOk()
            ->assertSee('Su sesión dejó de ser válida tras un cambio en la cuenta')
            ->assertDontSee('Su cuenta está desactivada');
        $this->assertGuest();

        // Un login nuevo tras la reactivación sí entra y navega normalmente.
        $jarNuevo = $this->iniciarSesion($usuario->fresh(), 'ClaveUsuarioLarga123');
        $this->peticion('GET', '/perfil', [], $jarNuevo)
            ->assertOk()
            ->assertSee('encargado@ssosorno.cl');
        $this->assertAuthenticatedAs($usuario->fresh());
    }

    public function test_la_sesion_recien_iniciada_tampoco_revive_si_no_llego_a_visitar_una_pagina_autenticada(): void
    {
        $admin = $this->crearUsuario('admin@ssosorno.cl', 'ClaveAdminLarga123', 'admin');
        $usuario = $this->crearUsuario('encargado@ssosorno.cl', 'ClaveUsuarioLarga123', 'encargado');

        $jarAdmin = $this->iniciarSesion($admin, 'ClaveAdminLarga123');
        // Login real y nada más: el propio login ya estampa la versión al salir
        // del middleware, sin esperar a la primera visita autenticada.
        $jarViejo = $this->iniciarSesion($usuario, 'ClaveUsuarioLarga123');

        $respuestaAdmin = $this->peticion('POST', "/admin/usuarios/{$usuario->id}/activar", [], $jarAdmin);
        $respuestaAdmin->assertRedirect();
        $this->actualizarCookies($respuestaAdmin, $jarAdmin);
        $this->assertFalse($usuario->fresh()->activo);

        $respuestaAdmin = $this->peticion('POST', "/admin/usuarios/{$usuario->id}/activar", [], $jarAdmin);
        $respuestaAdmin->assertRedirect();
        $this->actualizarCookies($respuestaAdmin, $jarAdmin);
        $this->assertTrue($usuario->fresh()->activo);
        $this->assertSame(2, (int) $usuario->fresh()->session_version);

        $respuestaVieja = $this->peticion('GET', '/panel', [], $jarViejo);
        $respuestaVieja->assertRedirect(route('login'));
        $this->assertGuest();

        $this->actualizarCookies($respuestaVieja, $jarViejo);
        $this->peticion('GET', '/login', [], $jarViejo)
            ->assertOk()
            ->assertSee('Su sesión dejó de ser válida tras un cambio en la cuenta');
        $this->assertGuest();
    }

    public function test_una_sesion_legada_sin_estampa_no_revive_si_la_cuenta_se_desactiva_y_reactiva(): void
    {
        $admin = $this->crearUsuario('admin@ssosorno.cl', 'ClaveAdminLarga123', 'admin');
        $usuario = $this->crearUsuario('encargado@ssosorno.cl', 'ClaveUsuarioLarga123', 'encargado');

        $jarAdmin = $this->iniciarSesion($admin, 'ClaveAdminLarga123');
        $jarViejo = $this->iniciarSesion($usuario, 'ClaveUsuarioLarga123');

        // El login real deja la estampa; se elimina del archivo de sesión para
        // simular una sesión autenticada heredada de antes de la actualización.
        $datos = $this->datosSesion($jarViejo);
        $this->assertSame((int) $usuario->fresh()->session_version, $datos['auth_session_version'] ?? null);
        $this->assertArrayHasKey($this->nombreAutenticacion, $datos, 'La sesión real debe traer la clave de autenticación del guard');

        $this->quitarEstampaDeSesion($jarViejo);

        $datosLegados = $this->datosSesion($jarViejo);
        $this->assertArrayNotHasKey('auth_session_version', $datosLegados);
        $this->assertArrayHasKey($this->nombreAutenticacion, $datosLegados, 'Sigue siendo una sesión autenticada, solo que sin estampa');

        $versionInicial = (int) $usuario->fresh()->session_version;
        $this->assertSame(0, $versionInicial);

        // El administrador desactiva y reactiva sin que el navegador antiguo
        // haga ninguna petición intermedia.
        $respuestaAdmin = $this->peticion('POST', "/admin/usuarios/{$usuario->id}/activar", [], $jarAdmin);
        $respuestaAdmin->assertRedirect();
        $this->actualizarCookies($respuestaAdmin, $jarAdmin);
        $this->assertFalse($usuario->fresh()->activo);
        $this->assertSame($versionInicial + 1, (int) $usuario->fresh()->session_version);

        $respuestaAdmin = $this->peticion('POST', "/admin/usuarios/{$usuario->id}/activar", [], $jarAdmin);
        $respuestaAdmin->assertRedirect();
        $this->actualizarCookies($respuestaAdmin, $jarAdmin);
        $this->assertTrue($usuario->fresh()->activo);
        $this->assertSame($versionInicial + 2, (int) $usuario->fresh()->session_version);

        // B1: la sesión heredada sin estampa NO debe adoptar la versión actual
        // (2) al llegar ahora; debe rechazarse y quedar invitada.
        $respuestaVieja = $this->peticion('GET', '/perfil', [], $jarViejo);
        $respuestaVieja->assertRedirect(route('login'));
        $this->assertGuest();

        $this->actualizarCookies($respuestaVieja, $jarViejo);
        $this->peticion('GET', '/login', [], $jarViejo)
            ->assertOk()
            ->assertSee('Su sesión es anterior a la actualización de seguridad del portal')
            ->assertDontSee('Su cuenta está desactivada');
        $this->assertGuest();
    }

    public function test_una_sesion_legada_autenticada_sin_estampa_es_rechazada_en_su_primera_peticion(): void
    {
        $usuario = $this->crearUsuario('encargado@ssosorno.cl', 'ClaveUsuarioLarga123', 'encargado');
        $jar = $this->iniciarSesion($usuario, 'ClaveUsuarioLarga123');

        $this->quitarEstampaDeSesion($jar);

        $respuesta = $this->peticion('GET', '/perfil', [], $jar);
        $respuesta->assertRedirect(route('login'));
        $this->assertGuest();

        // El aviso es el de sesión heredada, no el de cuenta desactivada ni un
        // simple redirect de «no autenticado».
        $this->actualizarCookies($respuesta, $jar);
        $this->peticion('GET', '/login', [], $jar)
            ->assertOk()
            ->assertSee('Su sesión es anterior a la actualización de seguridad del portal')
            ->assertDontSee('Su cuenta está desactivada');
        $this->assertGuest();
    }

    public function test_login_normal_y_login_con_recordarme_siguen_funcionando_y_estampan_la_version(): void
    {
        $usuario = $this->crearUsuario('encargado@ssosorno.cl', 'ClaveUsuarioLarga123', 'encargado');
        $version = (int) $usuario->fresh()->session_version;

        // Login normal desde cero: entra, navega y la sesión queda estampada.
        $jarNormal = $this->iniciarSesion($usuario, 'ClaveUsuarioLarga123');

        $datos = $this->datosSesion($jarNormal);
        $this->assertSame($version, $datos['auth_session_version'] ?? null, 'El login normal debe estampar la versión al salir');
        $this->assertArrayHasKey($this->nombreAutenticacion, $datos);

        $this->peticion('GET', '/perfil', [], $jarNormal)
            ->assertOk()
            ->assertSee('encargado@ssosorno.cl');
        $this->assertAuthenticatedAs($usuario->fresh());

        // Login con «recordarme» desde cero: se conserva solo la cookie de
        // recordarme, como un navegador que ya no tiene la cookie de sesión.
        // La petición entra sin clave del guard y se autentica por la recaller;
        // el middleware debe permitirla y estampar la versión al salir.
        $jarRecordar = $this->iniciarSesion($usuario, 'ClaveUsuarioLarga123', true);
        $this->assertArrayHasKey($this->nombreRecaller, $jarRecordar);

        $soloRecorder = [$this->nombreRecaller => $jarRecordar[$this->nombreRecaller]];

        $respuesta = $this->peticion('GET', '/perfil', [], $soloRecorder);
        $respuesta->assertOk()->assertSee('encargado@ssosorno.cl');
        $this->assertAuthenticatedAs($usuario->fresh());

        $this->actualizarCookies($respuesta, $soloRecorder);
        $this->assertArrayHasKey((string) config('session.cookie'), $soloRecorder, 'La autenticación por recaller debe emitir una sesión nueva');

        $datosRecaller = $this->datosSesion($soloRecorder);
        $this->assertArrayHasKey($this->nombreAutenticacion, $datosRecaller);
        $this->assertSame($version, $datosRecaller['auth_session_version'] ?? null, 'El inicio por «recordarme» debe estampar la versión al salir');

        // La sesión recién creada por la recaller sigue siendo válida.
        $this->peticion('GET', '/perfil', [], $soloRecorder)->assertOk()->assertSee('encargado@ssosorno.cl');
        $this->assertAuthenticatedAs($usuario->fresh());
    }

    public function test_al_resetear_la_clave_de_un_usuario_su_sesion_anterior_se_invalida(): void
    {
        $admin = $this->crearUsuario('admin@ssosorno.cl', 'ClaveAdminLarga123', 'admin');
        $usuario = $this->crearUsuario('encargado@ssosorno.cl', 'ClaveUsuarioLarga123', 'encargado');

        $jarAdmin = $this->iniciarSesion($admin, 'ClaveAdminLarga123');
        $jarUsuario = $this->iniciarSesion($usuario, 'ClaveUsuarioLarga123');

        $this->peticion('GET', '/panel', [], $jarUsuario)->assertOk();

        $tokenAntes = (string) $usuario->fresh()->remember_token;

        $respuestaAdmin = $this->peticion('POST', "/admin/usuarios/{$usuario->id}/clave", [
            'password' => 'ClaveReseteadaLarga789',
            'password_confirmation' => 'ClaveReseteadaLarga789',
        ], $jarAdmin);

        $respuestaAdmin->assertRedirect();
        $this->actualizarCookies($respuestaAdmin, $jarAdmin);

        $this->assertTrue(Hash::check('ClaveReseteadaLarga789', $usuario->fresh()->password));
        $tokenDespues = (string) $usuario->fresh()->remember_token;
        $this->assertNotSame($tokenAntes, $tokenDespues, 'Resetear la clave debe rotar remember_token');
        $this->assertSame(60, strlen($tokenDespues));

        $respuesta = $this->peticion('GET', '/panel', [], $jarUsuario);
        $respuesta->assertRedirect(route('login'));
        $this->assertGuest();

        // El administrador que hizo el reset conserva su propia sesión y la
        // ficha avisa que las sesiones del usuario se cerrarán.
        $this->peticion('GET', '/admin/usuarios/'.$usuario->id, [], $jarAdmin)
            ->assertOk()
            ->assertSee('se cierran en su siguiente petición');
        $this->assertAuthenticatedAs($admin->fresh());

        // La contraseña nueva sí permite iniciar sesión.
        $jarNuevo = $this->iniciarSesion($usuario->fresh(), 'ClaveReseteadaLarga789');
        $this->peticion('GET', '/panel', [], $jarNuevo)->assertOk();
    }

    public function test_cambiar_la_propia_clave_en_perfil_conserva_la_sesion_actual_pero_invalida_las_otras(): void
    {
        $usuario = $this->crearUsuario('encargado@ssosorno.cl', 'ClaveInicialLarga123', 'encargado');

        // Dos dispositivos con sesiones reales independientes del mismo usuario.
        $jarActual = $this->iniciarSesion($usuario, 'ClaveInicialLarga123');
        $jarOtro = $this->iniciarSesion($usuario, 'ClaveInicialLarga123');

        $this->peticion('GET', '/panel', [], $jarActual)->assertOk();
        $this->peticion('GET', '/panel', [], $jarOtro)->assertOk();

        $tokenAntes = (string) $usuario->fresh()->remember_token;

        $respuesta = $this->peticion('PUT', '/perfil', [
            'name' => 'Encargado Prueba',
            'actual' => 'ClaveInicialLarga123',
            'password' => 'ClaveNuevaLarga456',
            'password_confirmation' => 'ClaveNuevaLarga456',
        ], $jarActual);

        $respuesta->assertRedirect(route('perfil.edit'));
        $this->actualizarCookies($respuesta, $jarActual);

        $this->assertTrue(Hash::check('ClaveNuevaLarga456', $usuario->fresh()->password));
        $this->assertNotSame($tokenAntes, (string) $usuario->fresh()->remember_token);

        // El dispositivo que cambió la clave sigue autenticado en la siguiente petición.
        $this->peticion('GET', '/perfil', [], $jarActual)
            ->assertOk()
            ->assertSee('encargado@ssosorno.cl');
        $this->assertAuthenticatedAs($usuario->fresh());

        // El otro dispositivo con la sesión anterior queda fuera en su siguiente petición.
        $respuestaOtro = $this->peticion('GET', '/panel', [], $jarOtro);
        $respuestaOtro->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_un_desactivado_no_puede_entrar_con_una_cookie_recordarme_antigua(): void
    {
        $admin = $this->crearUsuario('admin@ssosorno.cl', 'ClaveAdminLarga123', 'admin');
        $usuario = $this->crearUsuario('encargado@ssosorno.cl', 'ClaveUsuarioLarga123', 'encargado');

        $jarAdmin = $this->iniciarSesion($admin, 'ClaveAdminLarga123');
        $jarUsuario = $this->iniciarSesion($usuario, 'ClaveUsuarioLarga123', true);

        $this->assertArrayHasKey($this->nombreRecaller, $jarUsuario, 'El login con «recordarme» debe emitir la cookie');

        // Solo la cookie «recordarme»: se simula un navegador sin la cookie de sesión.
        $soloRecorder = [$this->nombreRecaller => $jarUsuario[$this->nombreRecaller]];

        // La cookie antigua autentica mientras la cuenta está activa: el token
        // que lleva coincide con users.remember_token.
        $this->peticion('GET', '/panel', [], $soloRecorder)->assertOk();
        $this->assertAuthenticatedAs($usuario->fresh());

        // Token viejo que transporta la cookie, capturado ANTES de desactivar.
        $tokenViejo = (string) $usuario->fresh()->remember_token;
        $this->assertNotSame('', $tokenViejo);

        $respuestaAdmin = $this->peticion('POST', "/admin/usuarios/{$usuario->id}/activar", [], $jarAdmin);
        $respuestaAdmin->assertRedirect();
        $this->actualizarCookies($respuestaAdmin, $jarAdmin);

        $this->assertFalse($usuario->fresh()->activo);
        $this->assertNotSame(
            $tokenViejo,
            (string) $usuario->fresh()->remember_token,
            'La desactivación debe rotar remember_token'
        );

        /*
         * Se restaura el token viejo directamente en la base, sin eventos
         * Eloquent: la cookie «recordarme» vuelve a casar con
         * users.remember_token (mismo id, mismo token y misma contraseña). Así
         * el rechazo NO puede atribuirse a un token mismatch ni a la rotación:
         * lo que impide entrar es EnsureUserIsActive al ver `activo = false`.
         * Si esa guarda desapareciera, esta petición autenticaría de nuevo.
         */
        DB::table('users')->where('id', $usuario->id)->update(['remember_token' => $tokenViejo]);

        $this->assertSame($tokenViejo, (string) $usuario->fresh()->remember_token);
        $this->assertFalse($usuario->fresh()->activo, 'La cuenta sigue desactivada tras restaurar solo el token');

        $respuesta = $this->peticion('GET', '/panel', [], $soloRecorder);
        $respuesta->assertRedirect(route('login'));
        $this->assertGuest();

        // El motivo es la cuenta desactivada (error de EnsureUserIsActive), no
        // un simple «no autenticado» por cookie inválida.
        $this->actualizarCookies($respuesta, $soloRecorder);
        $this->peticion('GET', '/login', [], $soloRecorder)
            ->assertOk()
            ->assertSee('Su cuenta está desactivada');
        $this->assertGuest();
    }

    /**
     * B1-R: una cookie «recordarme» legada que sobrevivió al ciclo
     * activo false→true del código viejo (sin rotar token ni versión) no puede
     * seguir siendo válida después de la migración de rotación.
     */
    public function test_b1r_una_cookie_recordarme_legada_deja_de_autenticar_tras_la_migracion_de_rotacion(): void
    {
        $usuario = $this->crearUsuario('legado.recordarme@ssosorno.cl', 'ClaveUsuarioLarga123', 'encargado');

        $tokenLegado = str_repeat('L', 60);
        DB::table('users')->where('id', $usuario->id)->update(['remember_token' => $tokenLegado]);

        // Login real con «recordarme»: emite la cookie con el token legado.
        $jarRecordar = $this->iniciarSesion($usuario->fresh(), 'ClaveUsuarioLarga123', true);
        $this->assertArrayHasKey($this->nombreRecaller, $jarRecordar);

        $soloRecorderViejo = [$this->nombreRecaller => $jarRecordar[$this->nombreRecaller]];

        // Ciclo bajo el código viejo: activo false→true con query builder, sin
        // eventos Eloquent, sin rotar remember_token y sin tocar session_version.
        DB::table('users')->where('id', $usuario->id)->update(['activo' => false]);
        DB::table('users')->where('id', $usuario->id)->update(['activo' => true]);

        $filaLegada = DB::table('users')->where('id', $usuario->id)->first();
        $this->assertNotNull($filaLegada);
        $this->assertSame($tokenLegado, $filaLegada->remember_token, 'El código viejo no rotaba el token');
        $this->assertSame(0, (int) $filaLegada->session_version);
        $this->assertSame(1, (int) $filaLegada->activo);

        // Antes de la rotación, la cookie vieja SÍ autentica como login fresco
        // por recaller (es el agujero B1-R que la migración debe cerrar).
        $antes = $this->peticion('GET', '/perfil', [], $soloRecorderViejo);
        $antes->assertOk()->assertSee('legado.recordarme@ssosorno.cl');
        $this->assertAuthenticatedAs($usuario->fresh());

        $actualizadoAntes = DB::table('users')->where('id', $usuario->id)->value('updated_at');
        $versionAntes = (int) DB::table('users')->where('id', $usuario->id)->value('session_version');

        // Se ejecuta el up() real de la migración de rotación.
        $migracion = $this->cargarMigracionRotacionRemember();
        $migracion->up();

        $filaRotada = DB::table('users')->where('id', $usuario->id)->first();
        $this->assertNotNull($filaRotada);
        $this->assertNotSame($tokenLegado, $filaRotada->remember_token, 'El token legado debe quedar invalidado');
        $this->assertIsString($filaRotada->remember_token);
        $this->assertSame(60, strlen($filaRotada->remember_token));
        $this->assertSame($versionAntes, (int) $filaRotada->session_version, 'La rotación no toca session_version');
        $this->assertSame($actualizadoAntes, $filaRotada->updated_at, 'La rotación no toca updated_at');
        $this->assertSame(1, (int) $filaRotada->activo);

        // La misma cookie «recordarme» antigua ya no autentica: el token viejo
        // no casa con users.remember_token y la petición redirige al login.
        $despues = $this->peticion('GET', '/perfil', [], $soloRecorderViejo);
        $despues->assertRedirect(route('login'));
        $this->assertGuest();

        // Un login nuevo con «recordarme» tras la rotación funciona y estampa
        // la versión de sesión actual.
        $jarNuevo = $this->iniciarSesion($usuario->fresh(), 'ClaveUsuarioLarga123', true);
        $this->assertArrayHasKey($this->nombreRecaller, $jarNuevo);

        $datosNuevos = $this->datosSesion($jarNuevo);
        $this->assertArrayHasKey($this->nombreAutenticacion, $datosNuevos);
        $this->assertSame(
            (int) $filaRotada->session_version,
            $datosNuevos['auth_session_version'] ?? null,
            'El login nuevo con «recordarme» debe estampar la versión al salir'
        );

        $this->peticion('GET', '/perfil', [], $jarNuevo)
            ->assertOk()
            ->assertSee('legado.recordarme@ssosorno.cl');
        $this->assertAuthenticatedAs($usuario->fresh());

        // También desde cero con solo la cookie «recordarme» nueva.
        $soloRecorderNuevo = [$this->nombreRecaller => $jarNuevo[$this->nombreRecaller]];
        $respuestaNueva = $this->peticion('GET', '/perfil', [], $soloRecorderNuevo);
        $respuestaNueva->assertOk()->assertSee('legado.recordarme@ssosorno.cl');
        $this->assertAuthenticatedAs($usuario->fresh());

        $this->actualizarCookies($respuestaNueva, $soloRecorderNuevo);
        $datosRecallerNuevo = $this->datosSesion($soloRecorderNuevo);
        $this->assertArrayHasKey($this->nombreAutenticacion, $datosRecallerNuevo);
        $this->assertSame(
            (int) $filaRotada->session_version,
            $datosRecallerNuevo['auth_session_version'] ?? null,
            'El inicio por la cookie «recordarme» nueva debe estampar la versión al salir'
        );
    }

    public function test_la_migracion_rota_todos_los_remember_token_no_nulos_sin_tocar_otras_columnas(): void
    {
        $usuarios = [];

        foreach (['rotar.uno@ssosorno.cl', 'rotar.dos@ssosorno.cl', 'nulo@ssosorno.cl', 'vacio@ssosorno.cl'] as $email) {
            $usuarios[$email] = User::factory()->create(['email' => $email]);
        }

        $di = $usuarios['rotar.uno@ssosorno.cl']->id;
        $dd = $usuarios['rotar.dos@ssosorno.cl']->id;
        $dn = $usuarios['nulo@ssosorno.cl']->id;
        $dv = $usuarios['vacio@ssosorno.cl']->id;

        $actualizadoViejo = '2026-01-02 03:04:05';

        DB::table('users')->where('id', $di)->update(['remember_token' => 'token-legado-uno', 'session_version' => 3, 'updated_at' => $actualizadoViejo]);
        DB::table('users')->where('id', $dd)->update(['remember_token' => str_repeat('Z', 60), 'session_version' => 7, 'updated_at' => $actualizadoViejo]);
        DB::table('users')->where('id', $dn)->update(['remember_token' => null, 'session_version' => 2, 'updated_at' => $actualizadoViejo]);
        DB::table('users')->where('id', $dv)->update(['remember_token' => '', 'session_version' => 5, 'updated_at' => $actualizadoViejo]);

        $antes = DB::table('users')->whereIn('id', [$di, $dd, $dn, $dv])->get()->keyBy('id');

        $migracion = $this->cargarMigracionRotacionRemember();
        $migracion->up();

        $despues = DB::table('users')->whereIn('id', [$di, $dd, $dn, $dv])->get()->keyBy('id');

        $nuevosNoNulos = [];

        foreach ([$di, $dd, $dn, $dv] as $id) {
            $this->assertSame(
                (int) $antes[$id]->session_version,
                (int) $despues[$id]->session_version,
                'session_version no debe cambiar'
            );
            $this->assertSame(
                $antes[$id]->updated_at,
                $despues[$id]->updated_at,
                'updated_at no debe cambiar'
            );
        }

        // No nulos (incluido el string vacío): todos pasan a token aleatorio de 60.
        foreach ([$di, $dd, $dv] as $id) {
            $tokenNuevo = $despues[$id]->remember_token;

            $this->assertIsString($tokenNuevo);
            $this->assertSame(60, strlen($tokenNuevo));
            $this->assertNotSame($antes[$id]->remember_token, $tokenNuevo);
            $this->assertArrayNotHasKey($tokenNuevo, $nuevosNoNulos, 'Cada usuario debe recibir un token distinto');

            $nuevosNoNulos[$tokenNuevo] = true;
        }

        $this->assertCount(3, $nuevosNoNulos);

        // Un token nulo puede seguir nulo.
        $this->assertNull($despues[$dn]->remember_token);

        // down() es no-op seguro: no restaura tokens viejos ni reactiva cookies.
        $migracion->down();

        $trasDown = DB::table('users')->whereIn('id', [$di, $dd, $dn, $dv])->get()->keyBy('id');

        foreach ([$di, $dd, $dv] as $id) {
            $this->assertSame($despues[$id]->remember_token, $trasDown[$id]->remember_token);
        }

        $this->assertNull($trasDown[$dn]->remember_token);
    }

    private function cargarMigracionRotacionRemember(): object
    {
        $migracion = require database_path('migrations/2026_12_18_000001_rota_remember_token_legados.php');

        $this->assertIsObject($migracion);
        $this->assertTrue(method_exists($migracion, 'up'));
        $this->assertTrue(method_exists($migracion, 'down'));

        return $migracion;
    }

    /**
     * Lee el archivo de sesión real del cliente (driver file temporal).
     *
     * @param  array<string, string>  $jar
     * @return array<string, mixed>
     */
    private function datosSesion(array $jar): array
    {
        $ruta = $this->rutaArchivoSesion($jar);

        $this->assertFileExists($ruta, 'El archivo de sesión del cliente debe existir');

        $datos = unserialize((string) file_get_contents($ruta));

        $this->assertIsArray($datos);

        return $datos;
    }

    /**
     * Simula una sesión autenticada heredada: conserva la clave de
     * autenticación del guard y el resto del contenido, pero elimina la
     * estampa auth_session_version del archivo de sesión.
     *
     * @param  array<string, string>  $jar
     */
    private function quitarEstampaDeSesion(array $jar): void
    {
        $ruta = $this->rutaArchivoSesion($jar);
        $datos = $this->datosSesion($jar);

        $this->assertArrayHasKey($this->nombreAutenticacion, $datos, 'La sesión debe venir autenticada por el guard');
        $this->assertArrayHasKey('auth_session_version', $datos, 'La sesión debía tener estampa antes de simular la herencia');

        unset($datos['auth_session_version']);

        $this->assertNotFalse(file_put_contents($ruta, serialize($datos)), 'No se pudo reescribir el archivo de sesión de prueba');
    }

    /**
     * @param  array<string, string>  $jar
     */
    private function rutaArchivoSesion(array $jar): string
    {
        $nombreCookie = (string) config('session.cookie');

        $this->assertArrayHasKey($nombreCookie, $jar, 'El tarro debe tener la cookie de sesión cifrada');

        $valor = app('encrypter')->decrypt($jar[$nombreCookie], false);
        $id = CookieValuePrefix::remove($valor);

        $this->assertNotSame('', $id);

        return $this->directorioSesiones.DIRECTORY_SEPARATOR.$id;
    }

    private function crearUsuario(string $email, string $password, string $rol, bool $activo = true): User
    {
        $usuario = User::factory()->create([
            'name' => 'Usuario '.$rol,
            'email' => $email,
            'password' => Hash::make($password),
            'activo' => $activo,
            'remember_token' => Str::random(60),
        ]);

        $usuario->assignRole($rol);

        return $usuario;
    }

    /**
     * Cada llamada simula una petición nueva: guard sin usuario en memoria,
     * almacén de sesión releído del disco y tarro de cookies limpio. Las
     * cookies del cliente se pasan tal como las emitió la respuesta anterior.
     *
     * @param  array<string, mixed>  $datos
     * @param  array<string, string>  $cookies
     */
    private function peticion(string $metodo, string $uri, array $datos = [], array $cookies = []): TestResponse
    {
        $this->app->forgetInstance('session.store');
        $this->app['session']->forgetDrivers();
        $this->app['auth']->forgetGuards();
        // El Redirector es singleton y retiene el Store con el que se creó:
        // en una petición real el contenedor es nuevo; aquí se imita olvidándolo.
        $this->app->forgetInstance('redirect');
        $this->app['cookie']->flushQueuedCookies();

        return $this->call($metodo, $uri, $datos, $cookies, [], [], null);
    }

    /**
     * @return array<string, string>
     */
    private function iniciarSesion(User $usuario, string $password, bool $recordar = false): array
    {
        $cookies = [];

        $respuesta = $this->peticion('POST', '/login', [
            'email' => $usuario->email,
            'password' => $password,
            'remember' => $recordar ? '1' : '0',
        ]);

        $respuesta->assertRedirect('/panel');
        $this->actualizarCookies($respuesta, $cookies);

        $this->assertArrayHasKey((string) config('session.cookie'), $cookies, 'El login debe emitir la cookie de sesión');

        return $cookies;
    }

    /**
     * Incorpora al tarro del cliente las cookies de sesión y «recordarme» que
     * emitió la respuesta, y quita las que el servidor borró.
     *
     * @param  array<string, string>  $jar
     */
    private function actualizarCookies(TestResponse $respuesta, array &$jar): void
    {
        $nombres = [(string) config('session.cookie'), $this->nombreRecaller];

        foreach ($respuesta->headers->getCookies() as $cookie) {
            if (! in_array($cookie->getName(), $nombres, true)) {
                continue;
            }

            $expirada = $cookie->getExpiresTime() !== 0 && $cookie->getExpiresTime() <= time();

            if ($cookie->isCleared() || $expirada || $cookie->getValue() === null || $cookie->getValue() === '') {
                unset($jar[$cookie->getName()]);
            } else {
                $jar[$cookie->getName()] = (string) $cookie->getValue();
            }
        }
    }
}
