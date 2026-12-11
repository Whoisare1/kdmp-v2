<?php

namespace Tests\Unit;

use App\Models\Akuntansi\Jurnal;
use Tests\TestCase;

class EntitasConnectionTest extends TestCase
{
    public function test_entitas_relation_uses_the_main_database_connection(): void
    {
        $relation = (new Jurnal())->entitas();

        $this->assertSame(config('database.default'), $relation->getRelated()->getConnectionName());
    }
}
