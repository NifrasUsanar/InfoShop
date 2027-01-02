<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        // SQLite stores the affinity only; decimal values already round-trip
        // without changing the column declaration. MySQL/MariaDB need an
        // explicit MODIFY so fractional quantities are not truncated.
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE sale_items MODIFY quantity DECIMAL(10,2) NOT NULL');
            DB::statement('ALTER TABLE quantity_adjustments MODIFY previous_quantity DECIMAL(10,2) NOT NULL');
            DB::statement('ALTER TABLE quantity_adjustments MODIFY adjusted_quantity DECIMAL(10,2) NOT NULL');
        }
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE sale_items MODIFY quantity INTEGER NOT NULL');
            DB::statement('ALTER TABLE quantity_adjustments MODIFY previous_quantity INTEGER NOT NULL');
            DB::statement('ALTER TABLE quantity_adjustments MODIFY adjusted_quantity INTEGER NOT NULL');
        }
    }
};
