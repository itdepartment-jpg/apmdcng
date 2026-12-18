<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Tests using RefreshDatabase drop every table. Refuse to boot unless the
     * connection is an in-memory SQLite database, so a missing or cached test
     * config can never wipe the development or production database. This runs
     * before any testing trait touches the database.
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $connection = $app['config']->get('database.default');
        $database = $app['config']->get("database.connections.{$connection}.database");

        if ($connection !== 'sqlite' || $database !== ':memory:') {
            throw new RuntimeException(
                "Refusing to run tests against [{$connection}:{$database}]. ".
                'Tests must use the in-memory SQLite database set in phpunit.xml.'
            );
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Pages render without needing a fresh `npm run build`.
        $this->withoutVite();
    }
}
