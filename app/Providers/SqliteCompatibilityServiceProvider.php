<?php

namespace App\Providers;

use App\Support\SqliteCollation;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Makes SQLite answer the MySQL idioms InfoShop uses.
 *
 * The main piece is the UNICODE_CI collation, so `ORDER BY name COLLATE
 * UNICODE_CI` (see App\Support\Sql::orderByCi) sorts the same way on SQLite
 * as utf8mb4_unicode_ci does on MySQL/MariaDB.
 */
class SqliteCompatibilityServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Every connection InfoShop opens - the default one as well as the
        // extra ones (the converter opens a second SQLite file) - gets the
        // collation as soon as PDO is there.
        Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event) {
            SqliteCollation::register($event->connection);
        });

        SqliteCollation::register();
    }
}
