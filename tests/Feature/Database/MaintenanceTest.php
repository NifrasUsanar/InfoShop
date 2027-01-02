<?php

namespace Tests\Feature\Database;

use App\Http\Controllers\DevDatabaseController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * The maintenance endpoints work the same way on both drivers.
 *
 * The suite runs on SQLite, so these tests are the SQLite side of the
 * contract; the MySQL side answers with the same JSON shape.
 */
class MaintenanceTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $user = User::factory()->create(['user_role' => 'admin']);
        $user->assignRole($role);

        return $user;
    }

    public function test_the_maintenance_page_lists_the_tables_and_their_columns(): void
    {
        $this->actingAs($this->admin());

        $response = $this->get('/api/maintenance/database/tables');
        $response->assertOk();

        $tables = collect($response->json('tables'))->keyBy('name');

        $this->assertTrue($tables->has('users'));
        $this->assertTrue($tables->has('sales'));
        $this->assertGreaterThan(0, $tables['users']['rows']);
        $this->assertSame('PRI', collect($tables['users']['columnDetails'])->firstWhere('name', 'id')['key']);
        $this->assertSame('UNI', collect($tables['users']['columnDetails'])->firstWhere('name', 'email')['key']);
    }

    public function test_the_maintenance_page_lists_the_migrations(): void
    {
        $this->actingAs($this->admin());

        $response = $this->get('/api/maintenance/database/migrations');
        $response->assertOk();

        $summary = $response->json('summary');

        // Every migration the shop has run so far is on the books; newer
        // migrations on disk may still be pending - that is a normal state
        // of an installation between updates.
        $this->assertGreaterThanOrEqual(33, $summary['total']);
        $this->assertGreaterThanOrEqual(33, $summary['executed']);
        $this->assertSame($summary['total'] - $summary['executed'], $summary['pending']);
    }

    public function test_the_developer_database_controller_reads_the_columns_on_sqlite(): void
    {
        User::factory()->create();

        $request = Request::create('/dev-db', 'GET', ['table' => 'users', 'action' => 'columns']);
        $response = app(DevDatabaseController::class)->query($request);

        $this->assertSame(200, $response->getStatusCode());

        $columns = collect(json_decode(json_encode($response->getData(true)['columns']), true));
        $id = $columns->firstWhere('name', 'id');

        $this->assertNotNull($id, 'The columns of users were not read.');
        $this->assertNotEmpty($id['type']);
    }
}
