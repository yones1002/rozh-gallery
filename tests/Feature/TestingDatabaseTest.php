<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TestingDatabaseTest extends TestCase
{
    public function test_the_suite_uses_the_testing_database(): void
    {
        $this->assertSame('rozh_gallery_testing', config('database.connections.mysql.database'));
        $this->assertSame('rozh_gallery_testing', DB::connection()->getDatabaseName());
    }
}
