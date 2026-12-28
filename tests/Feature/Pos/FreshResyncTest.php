<?php

namespace Tests\Feature\Pos;

use App\Models\Contact;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductStock;
use App\Models\Register;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Phase 3 - the fresh resync of a counter from its master.
 *
 * A resync sends what the counter made first, backs up the local database and
 * downloads every master table whole. Rows the master no longer has are
 * removed the way the change feed removes them; the counter's own sales,
 * staff, customers and register stay.
 */
class FreshResyncTest extends TestCase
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
            'foreign_key_constraints' => true,
        ]);

        return $app;
    }

    private function asClient(): void
    {
        config([
            'pos.mode' => 'client',
            'pos.master_url' => 'http://master.test',
            'pos.client_token' => 'token',
            'pos.client_id' => 'till-01',
            'pos.register_no' => 7,
            'pos.store_id' => 1,
        ]);
    }

    private function cashier(): User
    {
        $user = User::factory()->create([
            'user_name' => 'cashier'.uniqid(),
            'user_role' => 'admin',
            'store_id' => 1,
        ]);

        $this->actingAs($user);

        return $user;
    }

    /**
     * A fake master that answers every table with `$tables`, an empty journal
     * and the push refusals in `$pushErrors`.
     */
    private function fakeMaster(array $tables = [], array $pushErrors = []): void
    {
        $defaults = [
            'stores' => [],
            'settings' => [],
            'charges' => [],
            'collections' => [],
            'products' => [],
            'contacts' => [],
            'batches' => [],
            'stocks' => [],
            'collection_product' => [],
            'registers' => [],
            'users' => [],
            'roles' => [],
            'permissions' => [],
            'role_has_permissions' => [],
            'model_has_roles' => [],
        ];

        $answers = array_merge($defaults, $tables);

        Http::fake(function ($request) use ($answers, $pushErrors) {
            $url = $request->url();

            if (str_contains($url, '/api/sync/changes')) {
                return Http::response([
                    'status' => 'success',
                    'data' => [],
                    'changes' => [],
                    'current' => 12,
                    'oldest' => 0,
                    'has_more' => false,
                ]);
            }

            if (str_contains($url, '/api/sync/files')) {
                return Http::response(['status' => 'success', 'data' => [], 'count' => 0]);
            }

            if (str_contains($url, '/api/sync/contacts')) {
                return Http::response([
                    'status' => 'success',
                    'synced' => $pushErrors['contacts_synced'] ?? [],
                    'errors' => $pushErrors['contacts'] ?? [],
                ]);
            }

            if (str_contains($url, '/api/sync/cash-logs')) {
                return Http::response([
                    'status' => 'success',
                    'synced' => [],
                    'errors' => $pushErrors['cash_logs'] ?? [],
                ]);
            }

            if (str_contains($url, '/api/sync/sales')) {
                return Http::response([
                    'status' => 'success',
                    'synced' => $pushErrors['sales_synced'] ?? [],
                    'errors' => $pushErrors['sales'] ?? [],
                ]);
            }

            if (str_contains($url, '/api/sync/health') || str_contains($url, '/api/sync/verify')) {
                return Http::response(['status' => 'success', 'data' => []]);
            }

            $table = $request->data()['table'] ?? null;

            if ($table !== null) {
                return Http::response([
                    'status' => 'success',
                    'data' => $answers[$table] ?? [],
                    'count' => count($answers[$table] ?? []),
                ]);
            }

            return Http::response(['status' => 'success', 'data' => []]);
        });
    }

    public function test_a_fresh_resync_pulls_every_table_whole_and_removes_rows_the_master_no_longer_has(): void
    {
        $this->asClient();
        $this->cashier();

        $store = Store::create([
            'name' => 'Test Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'TS',
            'current_sale_number' => 0,
        ]);

        $localAdmin = User::factory()->create([
            'user_name' => 'local-admin'.uniqid(),
            'user_role' => 'super-admin',
            'store_id' => $store->id,
            'source' => 'local',
        ]);

        $keepMasterUser = User::factory()->create([
            'user_name' => 'master-admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);

        $staleMasterUser = User::factory()->create([
            'user_name' => 'stale-admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);

        $masterContact = Contact::create(['name' => 'Guest Old', 'type' => 'customer']);
        $staleContact = Contact::create(['name' => 'Gone Customer', 'type' => 'customer']);
        $ownContact = Contact::create([
            'name' => 'Counter Customer',
            'type' => 'customer',
            'sync_id' => 'own-sync-1',
        ]);
        // The two master contacts carry no sync id: the counter only mirrors them.
        DB::table('contacts')->whereIn('id', [$masterContact->id, $staleContact->id])
            ->update(['synced_at' => now(), 'sync_id' => null]);
        DB::table('contacts')->where('id', $ownContact->id)->update(['synced_at' => now()]);

        $keepProduct = Product::create([
            'name' => 'Cola Old',
            'sku' => 'COLA-KEEP',
            'unit' => 'pcs',
            'is_stock_managed' => 1,
        ]);

        $staleProduct = Product::create([
            'name' => 'Gone Product',
            'sku' => 'COLA-GONE',
            'unit' => 'pcs',
            'is_stock_managed' => 1,
        ]);

        $keepBatch = ProductBatch::create([
            'product_id' => $keepProduct->id,
            'batch_number' => 'B-KEEP',
            'cost' => 5,
            'price' => 10,
        ]);

        $staleBatch = ProductBatch::create([
            'product_id' => $staleProduct->id,
            'batch_number' => 'B-GONE',
            'cost' => 5,
            'price' => 10,
        ]);

        $keepStock = ProductStock::create([
            'store_id' => $store->id,
            'batch_id' => $keepBatch->id,
            'product_id' => $keepProduct->id,
            'quantity' => 3,
        ]);

        $staleStock = ProductStock::create([
            'store_id' => $store->id,
            'batch_id' => $staleBatch->id,
            'product_id' => $staleProduct->id,
            'quantity' => 1,
        ]);

        $keepCollection = DB::table('collections')->insertGetId([
            'collection_type' => 'product',
            'name' => 'Drinks Old',
            'slug' => 'drinks',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $staleCollection = DB::table('collections')->insertGetId([
            'collection_type' => 'product',
            'name' => 'Gone Collection',
            'slug' => 'gone',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $keepLink = DB::table('collection_product')->insertGetId([
            'collection_id' => $keepCollection,
            'product_id' => $keepProduct->id,
        ]);

        $staleLink = DB::table('collection_product')->insertGetId([
            'collection_id' => $staleCollection,
            'product_id' => $staleProduct->id,
        ]);

        DB::table('settings')->insert([
            ['meta_key' => 'shop_name', 'meta_value' => 'Old Name', 'store_id' => $store->id],
            ['meta_key' => 'stale_key', 'meta_value' => 'x', 'store_id' => $store->id],
        ]);

        $register = Register::create([
            'register_no' => 7,
            'code' => 'C07',
            'store_id' => $store->id,
            'label' => 'Counter 7',
            'current_serial' => 42,
            'status' => 'active',
            'sync_uuid' => 'till-01',
        ]);

        $sale = Sale::create([
            'invoice_number' => '2026/C07/0042',
            'sync_id' => 'sale-own-1',
            'synced_at' => now(),
            'store_id' => $store->id,
            'contact_id' => $masterContact->id,
            'sale_date' => '2026-12-26',
            'total_amount' => 10,
            'amount_received' => 10,
            'status' => 'completed',
            'payment_status' => 'completed',
        ]);

        // Rows the master still has that were soft-deleted locally must come back.
        DB::table('products')->where('id', $keepProduct->id)->update(['deleted_at' => now()]);
        DB::table('product_batches')->where('id', $keepBatch->id)->update(['deleted_at' => now()]);
        DB::table('product_stocks')->where('id', $keepStock->id)->update(['deleted_at' => now()]);
        DB::table('contacts')->where('id', $masterContact->id)->update(['deleted_at' => now()]);
        DB::table('users')->where('id', $keepMasterUser->id)->update(['deleted_at' => now()]);

        // The counter already pulled before, so it used the change feed.
        Cache::put('pos.sync_watermark', 5, now()->addDays(365));

        $this->fakeMaster([
            'stores' => [[
                'id' => $store->id,
                'name' => 'Test Store',
                'address' => 'Somewhere',
                'contact_number' => '0000',
                'sale_prefix' => 'TS',
                'current_sale_number' => 12,
            ]],
            'settings' => [[
                'id' => 1,
                'meta_key' => 'shop_name',
                'meta_value' => 'New Name',
                'store_id' => $store->id,
            ]],
            'products' => [[
                'id' => $keepProduct->id,
                'name' => 'Cola Fresh',
                'description' => null,
                'sku' => 'COLA-KEEP',
                'barcode' => null,
                'image_path' => null,
                'unit' => 'pcs',
                'brand_id' => null,
                'category_id' => null,
                'product_type' => 'simple',
                'quantity' => 10,
                'alert_quantity' => 5,
                'is_stock_managed' => 1,
                'is_active' => 1,
                'is_featured' => 0,
                'discount' => 0,
                'meta_data' => null,
            ]],
            'batches' => [[
                'batch_id' => $keepBatch->id,
                'product_id' => $keepProduct->id,
                'contact_id' => null,
                'batch_number' => 'B-KEEP',
                'expiry_date' => null,
                'cost' => 5,
                'price' => 10,
                'discount' => 0,
                'discount_percentage' => 0,
                'is_active' => 1,
                'is_featured' => 0,
            ]],
            'stocks' => [[
                'id' => $keepStock->id,
                'batch_id' => $keepBatch->id,
                'product_id' => $keepProduct->id,
                'store_id' => $store->id,
                'quantity' => 9,
            ]],
            'contacts' => [[
                'id' => $masterContact->id,
                'name' => 'Guest Fresh',
                'email' => null,
                'phone' => null,
                'whatsapp' => null,
                'address' => null,
                'balance' => 0,
                'loyalty_points' => 0,
                'type' => 'customer',
                'sync_id' => null,
            ]],
            'collections' => [[
                'id' => $keepCollection,
                'collection_type' => 'product',
                'name' => 'Drinks Fresh',
                'slug' => 'drinks',
                'description' => null,
                'parent_id' => null,
            ]],
            'collection_product' => [[
                'id' => $keepLink,
                'collection_id' => $keepCollection,
                'product_id' => $keepProduct->id,
            ]],
            'users' => [[
                'id' => $keepMasterUser->id,
                'name' => 'Master Admin',
                'user_name' => $keepMasterUser->user_name,
                'email' => $keepMasterUser->email,
                'password' => $keepMasterUser->password,
                'store_id' => $store->id,
                'user_role' => 'admin',
                'is_active' => 1,
            ]],
            'registers' => [[
                'id' => 999,
                'register_no' => 7,
                'code' => 'C07',
                'store_id' => $store->id,
                'label' => 'Counter 7',
                'prefix' => null,
                'current_serial' => 10,
                'status' => 'active',
                'sync_uuid' => 'till-01',
            ]],
        ]);

        $result = app(\App\Services\Pos\ClientSyncService::class)->resync();

        $this->assertTrue($result['ok'], json_encode($result));
        $this->assertSame(12, Cache::get('pos.sync_watermark'));

        // Refreshed rows come from the master, stale ones go.
        $this->assertSame('Cola Fresh', Product::find($keepProduct->id)->name);
        $this->assertNull(DB::table('products')->where('id', $keepProduct->id)->value('deleted_at'));
        $this->assertNotNull(DB::table('products')->where('id', $staleProduct->id)->value('deleted_at'));

        $this->assertNull(DB::table('product_batches')->where('id', $keepBatch->id)->value('deleted_at'));
        $this->assertNotNull(DB::table('product_batches')->where('id', $staleBatch->id)->value('deleted_at'));

        $this->assertSame(9.0, (float) DB::table('product_stocks')->where('id', $keepStock->id)->value('quantity'));
        $this->assertNull(DB::table('product_stocks')->where('id', $keepStock->id)->value('deleted_at'));
        $this->assertNotNull(DB::table('product_stocks')->where('id', $staleStock->id)->value('deleted_at'));

        $this->assertSame('New Name', DB::table('settings')->where('meta_key', 'shop_name')->value('meta_value'));
        $this->assertNull(DB::table('settings')->where('meta_key', 'stale_key')->first());

        $this->assertSame('Drinks Fresh', DB::table('collections')->where('id', $keepCollection)->value('name'));
        $this->assertNull(DB::table('collections')->where('id', $staleCollection)->first());
        $this->assertNotNull(DB::table('collection_product')->where('id', $keepLink)->first());
        $this->assertNull(DB::table('collection_product')->where('id', $staleLink)->first());

        $this->assertSame('Guest Fresh', Contact::find($masterContact->id)->name);
        $this->assertNull(DB::table('contacts')->where('id', $masterContact->id)->value('deleted_at'));
        $this->assertNotNull(DB::table('contacts')->where('id', $staleContact->id)->value('deleted_at'));
        $this->assertNull(DB::table('contacts')->where('id', $ownContact->id)->value('deleted_at'));

        $this->assertNull(DB::table('users')->where('id', $keepMasterUser->id)->value('deleted_at'));
        $this->assertNotNull(DB::table('users')->where('id', $staleMasterUser->id)->value('deleted_at'));
        $this->assertNull(DB::table('users')->where('id', $localAdmin->id)->value('deleted_at'));

        // Counter-owned data stays.
        $this->assertSame($sale->id, Sale::find($sale->id)->id);
        $this->assertSame(42, (int) Register::find($register->id)->current_serial);
    }

    public function test_a_fresh_resync_stops_before_changing_anything_when_a_sale_cannot_be_sent(): void
    {
        $this->asClient();
        $this->cashier();

        $store = Store::create([
            'name' => 'Test Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'TS',
            'current_sale_number' => 0,
        ]);

        $contact = Contact::create([
            'name' => 'Guest',
            'type' => 'customer',
            'sync_id' => 'guest-sync',
        ]);
        DB::table('contacts')->where('id', $contact->id)->update(['synced_at' => now(), 'master_id' => 1]);

        $staleProduct = Product::create([
            'name' => 'Gone Product',
            'sku' => 'COLA-GONE',
            'unit' => 'pcs',
            'is_stock_managed' => 1,
        ]);

        $sale = Sale::create([
            'invoice_number' => '2026/C07/0001',
            'sync_id' => 'sale-wait',
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'sale_date' => '2026-12-26',
            'total_amount' => 10,
            'amount_received' => 10,
            'status' => 'completed',
            'payment_status' => 'completed',
        ]);

        Cache::put('pos.sync_watermark', 5, now()->addDays(365));

        $this->fakeMaster([], [
            'sales' => [['sync_id' => 'sale-wait', 'error' => 'The master refused the sale.']],
        ]);

        $result = app(\App\Services\Pos\ClientSyncService::class)->resync();

        $this->assertFalse($result['ok']);
        $this->assertSame('failed', Sale::find($sale->id)->sync_state, json_encode($result['pushed']));
        $this->assertStringContainsString('refused sales: 1', (string) $result['error']);
        $this->assertStringContainsString('nothing was erased', (string) $result['error']);

        // Nothing was touched: the local rows and the watermark stay.
        $this->assertNull(DB::table('products')->where('id', $staleProduct->id)->value('deleted_at'));
        $this->assertSame('failed', Sale::find($sale->id)->sync_state);
        $this->assertSame(5, Cache::get('pos.sync_watermark'));

        Http::assertNotSent(function ($request) {
            $table = $request->data()['table'] ?? null;

            return str_contains($request->url(), '/api/sync') && $table !== null;
        });
    }

    public function test_a_fresh_resync_is_refused_on_a_master(): void
    {
        config(['pos.mode' => 'master']);

        $result = app(\App\Services\Pos\ClientSyncService::class)->resync();

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('master', (string) $result['error']);
    }

    public function test_the_resync_command_asks_before_it_does_anything(): void
    {
        $this->asClient();
        $this->fakeMaster([]);

        $this->artisan('pos:resync')
            ->expectsConfirmation(
                'This sends the waiting sales and customers, backs up the local database and downloads all master data again. Continue?',
                'no'
            )
            ->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_the_resync_command_pulls_everything_with_force(): void
    {
        $this->asClient();
        $this->fakeMaster([]);

        $exit = Artisan::call('pos:resync', ['--force' => true]);
        $output = Artisan::output();

        $this->assertSame(0, $exit, $output);
        $this->assertStringContainsString('Fresh resync complete', $output);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/api/sync')
            && (($request->data()['table'] ?? null) === 'products'));
    }

    public function test_the_resync_command_does_nothing_on_a_master(): void
    {
        config(['pos.mode' => 'master']);

        $exit = Artisan::call('pos:resync', ['--force' => true]);
        $output = Artisan::output();

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('master', $output);
    }
}
