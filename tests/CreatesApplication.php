<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;

trait CreatesApplication
{
    /**
     * Creates the application.
     */
    public function createApplication(): Application
    {
        $app = require __DIR__.'/../bootstrap/app.php';

        // config/database.php hard-codes storage/database.sqlite, which may be a
        // developer's real portal database. Swap in an in-memory database before
        // any service provider gets the chance to open a connection.
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app) {
            $app['config']->set('database.default', 'sqlite');
            $app['config']->set('database.connections.sqlite.database', ':memory:');
        });

        $app->make(Kernel::class)->bootstrap();

        return $app;
    }
}
