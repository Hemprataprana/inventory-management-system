<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * RefreshDatabase erases the database it runs on, so refuse anything that is not a test database.
     * This runs before the migrations, so a wrong setting can never wipe real data.
     */
    protected function setUpTraits()
    {
        $connection = config('database.default');
        $database = (string) config("database.connections.{$connection}.database");
        if (! str_ends_with($database, '_test') && $database !== ':memory:') {
            throw new RuntimeException(
                "Refusing to run tests on database '{$database}'. Use a database whose name ends in _test (see phpunit.xml)."
            );
        }
        return parent::setUpTraits();
    }

    /**
     * Every request starts with a fresh auth guard and JWT state. Inside one test the app object is reused,
     * so without this the guard would remember the user of the previous request.
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('tymon.jwt');
        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }
}