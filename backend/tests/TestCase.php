<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * In production every request runs in a fresh PHP process. In tests the app
     * is reused, so the JWT guard would remember the previous request's token/user.
     */
    protected function resetAuth(): void
    {
        $this->app->forgetScopedInstances();
        $this->app['auth']->forgetGuards();
    }
}
