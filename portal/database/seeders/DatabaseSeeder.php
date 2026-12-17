<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Orden obligatorio: los permisos existen antes que los usuarios que los
     * reciben, las series antes que la matriz que las referencia y el Servicio
     * antes de la matriz de completitud.
     *
     * `L1MinimumSeeder` solo se llama en local/testing: crea usuarios demo con
     * REM_DEMO_PASSWORD y fuera de esos entornos no debe ejecutarse. El seeder
     * además tiene su propia guarda para llamadas directas.
     */
    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
            FeriadosSeeder::class,
        ]);

        if (app()->environment(['local', 'testing'])) {
            $this->call(L1MinimumSeeder::class);
        } else {
            $this->command?->warn('L1MinimumSeeder omitido: solo corre en local/testing y no se crean usuarios demo en '.app()->environment().'.');
        }

        $this->call(CatalogoSeeder::class);
    }
}
