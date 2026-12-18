<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        // BillingController builds pagination links from $_SERVER['HTTP_HOST'],
        // which a web server always sets and the command line never does.
        $_SERVER['HTTP_HOST'] ??= 'localhost';

        parent::setUp();
    }
}
