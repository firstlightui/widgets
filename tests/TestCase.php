<?php

declare(strict_types=1);

namespace FirstlightUI\Widgets\Tests;

use FirstlightUI\Widgets\WidgetsServiceProvider;
use Native\Mobile\NativeServiceProvider;
use Orchestra\Testbench\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            NativeServiceProvider::class,
            WidgetsServiceProvider::class,
        ];
    }
}
