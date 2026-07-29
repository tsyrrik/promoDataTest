<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertStringEndsWith(
            '_test',
            DB::connection()->getDatabaseName(),
            'Тесты разрешено запускать только в отдельной базе с суффиксом _test.',
        );
    }
}
