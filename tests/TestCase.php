<?php

namespace Bretterer\VarlockLaravel\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use Bretterer\VarlockLaravel\VarlockServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [
            VarlockServiceProvider::class,
        ];
    }

    protected function getPackageAliases($app): array
    {
        return [
            'Varlock' => \Bretterer\VarlockLaravel\Facades\Varlock::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('varlock.auto_load', false);
    }
}
