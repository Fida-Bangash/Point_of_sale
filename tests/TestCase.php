<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Older tests sell without opening the cash drawer. Set directly (not via env) so a cached
        // config can't override it. CashDayRulesTest switches it back on after parent::setUp().
        config(['pos.require_open_day' => false]);
    }
}
