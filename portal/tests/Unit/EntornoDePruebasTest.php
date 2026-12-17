<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Guardia de entorno: la suite debe correr en testing y contra
 * cargas_rem_test, nunca contra la base real cargas_rem del .env local.
 */
class EntornoDePruebasTest extends TestCase
{
    public function test_la_suite_corre_en_ambiente_testing(): void
    {
        $this->assertSame('testing', app()->environment());
    }

    public function test_la_suite_usa_cargas_rem_test(): void
    {
        $this->assertSame('mysql', config('database.default'));
        $this->assertSame('cargas_rem_test', config('database.connections.mysql.database'));
    }
}
