<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * SEC-02 / B1-R: rotar una sola vez los «recordarme» legados al desplegar.
 *
 * Las cookies «recordarme» emitidas antes de SEC-02 pudieron sobrevivir a un
 * ciclo activo false→true bajo el código viejo, que no rotaba remember_token.
 * Una cookie así entra como autenticación nueva por recaller y la versión de
 * sesión no basta para distinguirla de un login legítimo. Al desplegar se
 * rota TODOS los remember_token no nulos existentes: cualquier cookie antigua
 * deja de casar con users.remember_token y el usuario debe iniciar sesión de
 * nuevo.
 *
 * Se actualiza con query builder (sin eventos Eloquent) y solo la columna
 * remember_token: no se tocan session_version ni updated_at. Los usuarios con
 * token nulo quedan con nulo. Los tokens nuevos son aleatorios de 60
 * caracteres, uno distinto por fila.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')
            ->whereNotNull('remember_token')
            ->orderBy('id')
            ->chunkById(100, function ($usuarios): void {
                foreach ($usuarios as $usuario) {
                    DB::table('users')
                        ->where('id', $usuario->id)
                        ->whereNotNull('remember_token')
                        ->update(['remember_token' => Str::random(60)]);
                }
            });
    }

    public function down(): void
    {
        /*
         * No-op deliberado: los tokens anteriores eran credenciales de cookies
         * «recordarme» y no se guardan en ningún sitio. Restaurarlos (aunque
         * se pudiera) volvería a hacer válidas las cookies antiguas que esta
         * migración invalida; además no existe forma de recuperar sus valores.
         * Un rollback solo revierte el registro de la migración, no los tokens.
         */
    }
};
