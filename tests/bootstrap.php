<?php

require __DIR__.'/../vendor/autoload.php';

/*
 * Laravel reads $_SERVER before getenv(). PHPUnit's force="true" updates
 * putenv() and $_ENV, and leaves $_SERVER alone. Set all three so a shell
 * that already exported DB_DATABASE=rozh_gallery cannot reach RefreshDatabase.
 */
$testingDatabase = 'rozh_gallery_testing';

putenv('DB_DATABASE='.$testingDatabase);
$_ENV['DB_DATABASE'] = $testingDatabase;
$_SERVER['DB_DATABASE'] = $testingDatabase;
