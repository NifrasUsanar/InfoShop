<?php

namespace Tests\Feature\Pos;

use App\Models\CashLog;
use App\Models\Contact;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use App\Services\ShiftReportService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ShiftTest extends TestCase
{
    use RefreshDatabase;

    public function createApplication()
    {
        $app = require __DIR__.'/../../../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]);

        return $app;
    }

    private function store(): Store
    {
        return Store::create([
            'name' => 'Test Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'TS',
            'current_sale_number' => 0,
        ]);
    }

    private function userWithRole(string $role, bool $requiresShift): User
    {
        $roleModel = Role::firstOrCreate(
            ['name' => $role, 'guard_name' => 'web'],
            ['requires_open_shift' => $requiresShift]
        );

        if ($requiresShift) {
            $roleModel->update(['requires_open_shift' => true]);
        }

        $user = User::factory()->create([
            'user_name' => $role.uniqid(),
            'user_role' => $role,
            'store_id' => 1,
        ]);
        $user->assignRole($roleModel);

        return $user;
    }

    public function test_a_role_that_requires_a_shift_is_blocked_until_a_shift_is_open(): void
    {
        $this->store();
        $cashier = $this->userWithRole('cashier', true);
        $this->actingAs($cashier);

        $this->postJson('/pos/filter', [])
            ->assertStatus(403)
            ->assertJsonPath('code', 'shift_required');

        $this->postJson('/shifts/open', [
            'store_id' => 1,
            'opening_float' => 1000,
        ])->assertStatus(201)->assertJsonPath('success', true);

        $shift = Shift::firstOrFail();
        $this->assertSame('open', $shift->status);
        $this->assertSame((int) $cashier->id, (int) $shift->user_id);
        $this->assertSame(1000.0, (float) $shift->opening_float);

        $this->postJson('/pos/filter', [])
            ->assertStatus(200);
    }

    public function test_a_role_without_the_flag_can_sell_without_an_open_shift(): void
    {
        $this->store();
        $admin = $this->userWithRole('admin', false);
        $this->actingAs($admin);

        $this->postJson('/pos/filter', [])
            ->assertStatus(200);
    }

    public function test_closing_a_shift_records_expected_cash_and_variance(): void
    {
        $store = $this->store();
        $cashier = $this->userWithRole('cashier', true);
        $this->actingAs($cashier);

        Contact::create(['name' => 'Guest', 'type' => 'customer']);

        $shift = Shift::create([
            'user_id' => $cashier->id,
            'store_id' => $store->id,
            'opened_at' => now(),
            'opening_float' => 1000,
            'status' => 'open',
        ]);

        $cashIn = CashLog::create([
            'transaction_date' => now()->toDateString(),
            'transaction_type' => 'cash_in',
            'amount' => 500,
            'source' => 'deposit',
            'description' => 'Cash deposit',
            'store_id' => $store->id,
            'created_by' => $cashier->id,
        ]);

        $cashOut = CashLog::create([
            'transaction_date' => now()->toDateString(),
            'transaction_type' => 'cash_out',
            'amount' => -100,
            'source' => 'withdrawal',
            'description' => 'Cash withdrawal',
            'store_id' => $store->id,
            'created_by' => $cashier->id,
        ]);

        Sale::create([
            'store_id' => $store->id,
            'contact_id' => 1,
            'sale_date' => now()->toDateString(),
            'sale_time' => now()->format('H:i:s'),
            'total_amount' => 500,
            'discount' => 0,
            'amount_received' => 500,
            'profit_amount' => 100,
            'status' => 'completed',
            'payment_status' => 'completed',
            'created_by' => $cashier->id,
            'shift_id' => $shift->id,
        ]);

        $this->assertSame((int) $shift->id, (int) $cashIn->fresh()->shift_id);
        $this->assertSame((int) $shift->id, (int) $cashOut->fresh()->shift_id);

        $expected = ShiftReportService::forShift($shift)['expected_cash'];
        $this->assertSame(1400.0, (float) $expected);

        $this->postJson("/shifts/{$shift->id}/close", [
            'counted_cash' => 1350,
            'closing_note' => 'Short by 50',
        ])->assertStatus(200)->assertJsonPath('success', true);

        $shift->refresh();

        $this->assertSame('closed', $shift->status);
        $this->assertSame(1400.0, (float) $shift->expected_cash);
        $this->assertSame(1350.0, (float) $shift->counted_cash);
        $this->assertSame(-50.0, (float) $shift->variance);
        $this->assertSame('Short by 50', $shift->closing_note);

        $this->get("/shifts/{$shift->id}/report")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Shift/Report')
                ->where('report.shift.status', 'closed')
                ->where('report.variance', -50)
            );
    }

    public function test_shift_history_supports_filters_search_and_pagination(): void
    {
        $store = $this->store();
        $secondStore = Store::create([
            'name' => 'Second Store',
            'address' => 'Elsewhere',
            'contact_number' => '1111',
            'sale_prefix' => 'SS',
            'current_sale_number' => 0,
        ]);
        $admin = $this->userWithRole('admin', false);
        $admin->update(['name' => 'Admin User']);
        $alice = $this->userWithRole('cashier', true);
        $alice->update(['name' => 'Alice Cashier']);
        $bob = $this->userWithRole('cashier-b', true);
        $bob->update(['name' => 'Bob Cashier']);

        Shift::create([
            'user_id' => $alice->id,
            'store_id' => $store->id,
            'opened_at' => '2027-01-01 08:00:00',
            'opening_float' => 500,
            'status' => 'open',
        ]);

        Shift::create([
            'user_id' => $bob->id,
            'store_id' => $secondStore->id,
            'opened_at' => '2026-12-31 08:00:00',
            'closed_at' => '2026-12-31 16:00:00',
            'opening_float' => 200,
            'counted_cash' => 200,
            'status' => 'closed',
        ]);

        $this->actingAs($admin);

        $this->get('/shifts')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Shift/Index')
                ->where('filters.status', 'all')
                ->where('shifts.total', 2)
            );

        $this->get('/shifts?status=open')
            ->assertInertia(fn ($page) => $page->where('shifts.total', 1));

        $this->get('/shifts?user_id='.$bob->id)
            ->assertInertia(fn ($page) => $page
                ->where('shifts.total', 1)
                ->where('shifts.data.0.cashier', 'Bob Cashier')
            );

        $this->get('/shifts?store_id='.$secondStore->id)
            ->assertInertia(fn ($page) => $page
                ->where('shifts.total', 1)
                ->where('shifts.data.0.store', 'Second Store')
            );

        $this->get('/shifts?start_date=2027-01-01&end_date=2027-01-01')
            ->assertInertia(fn ($page) => $page
                ->where('shifts.total', 1)
                ->where('shifts.data.0.cashier', 'Alice Cashier')
            );

        $this->get('/shifts?query=Bob')
            ->assertInertia(fn ($page) => $page->where('shifts.total', 1));

        $this->get('/shifts?per_page=1')
            ->assertInertia(fn ($page) => $page
                ->where('shifts.total', 2)
                ->where('shifts.per_page', 1)
                ->has('shifts.data', 1)
            );

        // A non-admin only sees shifts for the store they are working in.
        $this->actingAs($alice);
        $this->get('/shifts?store_id='.$secondStore->id)
            ->assertInertia(fn ($page) => $page
                ->where('shifts.total', 1)
                ->where('shifts.data.0.cashier', 'Alice Cashier')
            );
    }

    public function test_counter_shifts_get_a_sync_id_and_wait_for_push(): void
    {
        $store = $this->store();
        $cashier = $this->userWithRole('cashier', true);

        config(['pos.mode' => 'client']);

        $shift = Shift::create([
            'user_id' => $cashier->id,
            'store_id' => $store->id,
            'opened_at' => now(),
            'opening_float' => 500,
            'status' => 'open',
        ]);

        $this->assertNotEmpty($shift->sync_id);
        $this->assertNull($shift->synced_at);

        // Pretend an earlier round had already pushed it, then close it offline.
        $shift->synced_at = now();
        $shift->saveQuietly();
        $shift->update(['status' => 'closed', 'closed_at' => now()]);

        $this->assertNull($shift->fresh()->synced_at);
    }

    public function test_only_the_owner_or_an_admin_can_close_a_shift(): void
    {
        $store = $this->store();
        $owner = $this->userWithRole('cashier', true);
        $other = $this->userWithRole('cashier-other', true);

        $shift = Shift::create([
            'user_id' => $owner->id,
            'store_id' => $store->id,
            'opened_at' => now(),
            'opening_float' => 0,
            'status' => 'open',
        ]);

        $this->actingAs($other)
            ->postJson("/shifts/{$shift->id}/close", ['counted_cash' => 0])
            ->assertStatus(403);

        $this->assertSame('open', $shift->fresh()->status);
    }
}
