<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function refreshApplication(): void
    {
        parent::refreshApplication();

        $database = (string) config('database.connections.mysql.database');

        if ($database !== 'rozh_gallery_testing') {
            throw new RuntimeException(
                "Refusing to use database [{$database}]. Tests must use rozh_gallery_testing."
            );
        }
    }
}
