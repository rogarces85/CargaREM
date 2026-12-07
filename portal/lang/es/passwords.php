<?php

/*
 * Mensajes de restablecimiento de contraseña en español.
 *
 * El portal no envía correos de recuperación (D-030: la clave la restablece
 * el administrador), pero el archivador de contraseñas de Laravel usa estas
 * claves, y sin ellas el usuario vería "passwords.token" en pantalla.
 */
return [

    /*
    |--------------------------------------------------------------------------
    | Restablecimiento de contraseña
    |--------------------------------------------------------------------------
    |
    | Mensajes que entrega el gestor de contraseñas de Laravel cuando falla o
    | termina una actualización de contraseña.
    |
    */

    'reset'     => 'Su contraseña fue restablecida.',
    'sent'      => 'Le enviamos por correo el enlace para restablecer la contraseña.',
    'throttled' => 'Espere antes de volver a intentarlo.',
    'token'     => 'El código de restablecimiento de contraseña no es válido.',
    'user'      => 'No encontramos un usuario con ese correo electrónico.',

];
