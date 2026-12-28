<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    /**
     * The foreign keys are watched during a test run.
     *
     * The tests run on sqlite, which keeps quiet about a row that points at
     * a row that is not there. The books of the shop do not keep quiet: a
     * counter that writes a stock for a batch it has never seen is refused by
     * the database. A test run has to hear that too.
     */
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::statement('PRAGMA foreign_keys=ON');
        }
    }
}
