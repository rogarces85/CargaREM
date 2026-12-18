<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SEC-02: versión de sesión por usuario.
 *
 * Una sesión anterior a una desactivación no debe revivir si la cuenta se
 * reactiva antes de que esa sesión vuelva a hacer una petición. El hash de la
 * contraseña no cambia al activar/desactivar y `activo` vuelve a ser true, así
 * que hace falta un contador propio: `session_version`.
 *
 * La columna es aditiva y con valor por defecto 0 para las filas existentes.
 * `User::booted()` la incrementa solo cuando cambia `activo`; el middleware
 * EnsureUserIsActive compara la versión de la sesión con la de la cuenta.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedBigInteger('session_version')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('session_version');
        });
    }
};
