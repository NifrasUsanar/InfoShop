<?php

namespace Tests\Feature\Pos;

use App\Models\CashLog;
use App\Models\Collection;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Phase 2 - the journal of the master and the counter that reads it.
 *
 * The master writes down every change to a row a counter mirrors. A counter that
 * has pulled the whole table once takes the changes afterwards, so a shop
 * with thousands of products does not rewrite them every few minutes.
 */
class ChangeFeedTest extends TestCase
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

    public function test_the_master_writes_down_a_change(): void
    {
        config(['pos.mode' => 'master']);

        $product = Product::create([
            'name' => 'Cola',
            'sku' => 'COLA-'.uniqid(),
            'unit' => 'pcs',
            'is_stock_managed' => 1,
        ]);

        $entry = DB::table('sync_changes')->where('row_id', $product->id)->first();

        $this->assertNotNull($entry, 'The master did not write the change down.');
        $this->assertSame('products', $entry->table_name);
        $this->assertSame('upsert', $entry->op);

        $payload = json_decode($entry->payload, true);

        $this->assertSame('Cola', $payload['name']);
        $this->assertSame($product->id, $payload['id']);
    }

    public function test_a_counter_keeps_no_journal(): void
    {
        $this->asClient();

        Product::create([
            'name' => 'Cola',
            'sku' => 'COLA-'.uniqid(),
            'unit' => 'pcs',
            'is_stock_managed' => 1,
        ]);

        $this->assertSame(0, DB::table('sync_changes')->count());
    }

    public function test_the_counter_takes_the_changes_instead_of_the_whole_table(): void
    {
        $this->asClient();
        $this->cashier();

        Store::create([
            'name' => 'Main Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'MS',
            'current_sale_number' => 12,
        ]);

        $product = Product::create([
            'name' => 'Cola',
            'sku' => 'COLA-1',
            'unit' => 'pcs',
            'is_stock_managed' => 1,
        ]);

        // The counter has pulled the whole table before, so it stands at a
        // known place in the journal.
        Cache::put('pos.sync_watermark', 3, now()->addDays(365));

        Http::fake(function ($request) use ($product) {
            if (str_contains($request->url(), '/api/sync/changes')) {
                return Http::response([
                    'status' => 'success',
                    'data' => [],
                    'changes' => [[
                        'id' => 4,
                        'table_name' => 'products',
                        'row_id' => $product->id,
                        'op' => 'upsert',
                        'payload' => [
                            'id' => $product->id,
                            'name' => 'Cola Light',
                            'sku' => 'COLA-1',
                            'unit' => 'pcs',
                            'is_stock_managed' => 1,
                            'is_active' => 1,
                        ],
                        'changed_at' => '2026-12-26T10:00:00+00:00',
                    ]],
                    'current' => 4,
                    'has_more' => false,
                ]);
            }

            if (str_contains($request->url(), '/api/sync/files')) {
                return Http::response(['status' => 'success', 'data' => [], 'count' => 0]);
            }

            return Http::response([
                'status' => 'success',
                'data' => [],
                'count' => 0,
            ]);
        });

        $answer = app(\App\Services\Pos\ClientSyncService::class)->pull();

        $this->assertTrue($answer['ok'], json_encode($answer));

        // The change came in, the table was not pulled whole.
        $this->assertSame('Cola Light', Product::find($product->id)->name);
        $this->assertSame(4, Cache::get('pos.sync_watermark'));

        Http::assertNotSent(fn ($request) => ($request->data()['table'] ?? null) === 'products');
    }

    public function test_the_master_writes_down_collection_and_product_links(): void
    {
        config(['pos.mode' => 'master']);

        $collection = Collection::create([
            'name' => 'Drinks',
            'collection_type' => 'category',
            'slug' => 'drinks',
        ]);

        $product = Product::create([
            'name' => 'Cola',
            'sku' => 'COLA-'.uniqid(),
            'unit' => 'pcs',
            'is_stock_managed' => 1,
        ]);

        app(\App\Services\Replica\CollectionProducts::class)->sync($product, [$collection->id]);

        $link = DB::table('collection_product')
            ->where('collection_id', $collection->id)
            ->where('product_id', $product->id)
            ->first();

        $this->assertNotNull($link);
        $this->assertNotNull(
            DB::table('sync_changes')->where('table_name', 'collections')->where('row_id', $collection->id)->first(),
            'The new collection was not written down.'
        );

        $entry = DB::table('sync_changes')
            ->where('table_name', 'collection_product')
            ->where('row_id', $link->id)
            ->where('op', 'upsert')
            ->first();

        $this->assertNotNull($entry, 'The new collection link was not written down.');

        $payload = json_decode($entry->payload, true);

        $this->assertSame($collection->id, (int) $payload['collection_id']);
        $this->assertSame($product->id, (int) $payload['product_id']);

        // Taking the product out of the collection is written down as well.
        app(\App\Services\Replica\CollectionProducts::class)->sync($product, []);

        $this->assertNotNull(
            DB::table('sync_changes')
                ->where('table_name', 'collection_product')
                ->where('row_id', $link->id)
                ->where('op', 'delete')
                ->first(),
            'The removed collection link was not written down.'
        );
    }

    public function test_the_counter_takes_collection_changes_from_the_feed(): void
    {
        $this->asClient();
        $this->cashier();

        Store::create([
            'name' => 'Main Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'MS',
            'current_sale_number' => 0,
        ]);

        $product = Product::create([
            'name' => 'Cola',
            'sku' => 'COLA-1',
            'unit' => 'pcs',
            'is_stock_managed' => 1,
        ]);

        Cache::put('pos.sync_watermark', 10, now()->addDays(365));

        $round = 0;

        Http::fake(function ($request) use (&$round, $product) {
            if (str_contains($request->url(), '/api/sync/changes')) {
                if ($round === 0) {
                    $round = 1;

                    return Http::response([
                        'status' => 'success',
                        'data' => [],
                        'changes' => [
                            [
                                'id' => 11,
                                'table_name' => 'collections',
                                'row_id' => 5,
                                'op' => 'upsert',
                                'payload' => [
                                    'id' => 5,
                                    'collection_type' => 'category',
                                    'name' => 'Drinks',
                                    'slug' => 'drinks',
                                ],
                            ],
                            [
                                'id' => 12,
                                'table_name' => 'collection_product',
                                'row_id' => 9,
                                'op' => 'upsert',
                                'payload' => [
                                    'id' => 9,
                                    'collection_id' => 5,
                                    'product_id' => $product->id,
                                ],
                            ],
                        ],
                        'current' => 12,
                        'oldest' => 1,
                        'has_more' => false,
                    ]);
                }

                return Http::response([
                    'status' => 'success',
                    'data' => [],
                    'changes' => [[
                        'id' => 13,
                        'table_name' => 'collections',
                        'row_id' => 5,
                        'op' => 'delete',
                        'payload' => null,
                    ]],
                    'current' => 13,
                    'oldest' => 1,
                    'has_more' => false,
                ]);
            }

            if (str_contains($request->url(), '/api/sync/files')) {
                return Http::response(['status' => 'success', 'data' => [], 'count' => 0]);
            }

            return Http::response(['status' => 'success', 'data' => [], 'count' => 0]);
        });

        app(\App\Services\Pos\ClientSyncService::class)->pull();

        $this->assertSame('Drinks', Collection::find(5)?->name);
        $this->assertTrue(DB::table('collection_product')->where('id', 9)->exists());

        app(\App\Services\Pos\ClientSyncService::class)->pull();

        $this->assertNull(Collection::find(5));
        $this->assertFalse(DB::table('collection_product')->where('id', 9)->exists());
    }

    public function test_the_counter_reads_more_than_one_page_of_changes_in_a_round(): void
    {
        $this->asClient();
        $this->cashier();

        Store::create([
            'name' => 'Main Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'MS',
            'current_sale_number' => 0,
        ]);

        $first = Product::create([
            'name' => 'Cola A',
            'sku' => 'COLA-A',
            'unit' => 'pcs',
            'is_stock_managed' => 1,
        ]);

        $second = Product::create([
            'name' => 'Cola B',
            'sku' => 'COLA-B',
            'unit' => 'pcs',
            'is_stock_managed' => 1,
        ]);

        Cache::put('pos.sync_watermark', 20, now()->addDays(365));

        Http::fake(function ($request) use ($first, $second) {
            if (str_contains($request->url(), '/api/sync/changes')) {
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
                $since = (int) ($query['since'] ?? 0);

                if ($since < 21) {
                    return Http::response([
                        'status' => 'success',
                        'data' => [],
                        'changes' => [[
                            'id' => 21,
                            'table_name' => 'products',
                            'row_id' => $first->id,
                            'op' => 'upsert',
                            'payload' => [
                                'id' => $first->id,
                                'name' => 'Cola A light',
                                'sku' => 'COLA-A',
                                'unit' => 'pcs',
                                'is_stock_managed' => 1,
                                'is_active' => 1,
                            ],
                        ]],
                        'current' => 22,
                        'oldest' => 1,
                        'has_more' => true,
                    ]);
                }

                return Http::response([
                    'status' => 'success',
                    'data' => [],
                    'changes' => [[
                        'id' => 22,
                        'table_name' => 'products',
                        'row_id' => $second->id,
                        'op' => 'upsert',
                        'payload' => [
                            'id' => $second->id,
                            'name' => 'Cola B light',
                            'sku' => 'COLA-B',
                            'unit' => 'pcs',
                            'is_stock_managed' => 1,
                            'is_active' => 1,
                        ],
                    ]],
                    'current' => 22,
                    'oldest' => 1,
                    'has_more' => false,
                ]);
            }

            if (str_contains($request->url(), '/api/sync/files')) {
                return Http::response(['status' => 'success', 'data' => [], 'count' => 0]);
            }

            return Http::response(['status' => 'success', 'data' => [], 'count' => 0]);
        });

        app(\App\Services\Pos\ClientSyncService::class)->pull();

        $this->assertSame('Cola A light', $first->fresh()->name);
        $this->assertSame('Cola B light', $second->fresh()->name);
        $this->assertSame(22, Cache::get('pos.sync_watermark'));
    }

    public function test_the_feed_starts_even_when_the_journal_is_empty(): void
    {
        $this->asClient();
        $this->cashier();

        Store::create([
            'name' => 'Main Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'MS',
            'current_sale_number' => 0,
        ]);

        $pulled = [];

        Http::fake(function ($request) use (&$pulled) {
            if (str_contains($request->url(), '/api/sync/changes')) {
                return Http::response([
                    'status' => 'success',
                    'data' => [],
                    'changes' => [],
                    'count' => 0,
                    'current' => 0,
                    'oldest' => 0,
                    'has_more' => false,
                ]);
            }

            if (str_contains($request->url(), '/api/sync/files')) {
                return Http::response(['status' => 'success', 'data' => [], 'count' => 0]);
            }

            $table = $request->data()['table'] ?? null;

            if ($table) {
                $pulled[] = $table;
            }

            return Http::response(['status' => 'success', 'data' => [], 'count' => 0]);
        });

        $sync = app(\App\Services\Pos\ClientSyncService::class);

        // The first round pulls everything and remembers the empty journal.
        $sync->pull();

        $this->assertSame(0, Cache::get('pos.sync_watermark'));

        // The next round takes the feed instead of the big tables again.
        $pulled = [];
        $sync->pull();

        foreach (['products', 'contacts', 'batches', 'stocks', 'collections', 'collection_product'] as $table) {
            $this->assertNotContains($table, $pulled, 'The table '.$table.' was pulled whole again.');
        }
    }

    public function test_a_product_the_master_dropped_is_dropped_on_the_counter_too(): void
    {
        $this->asClient();
        $this->cashier();

        $product = Product::create([
            'name' => 'Cola',
            'sku' => 'COLA-1',
            'unit' => 'pcs',
            'is_stock_managed' => 1,
        ]);

        Cache::put('pos.sync_watermark', 3, now()->addDays(365));

        Http::fake(function ($request) use ($product) {
            if (str_contains($request->url(), '/api/sync/changes')) {
                return Http::response([
                    'status' => 'success',
                    'data' => [],
                    'changes' => [[
                        'id' => 4,
                        'table_name' => 'products',
                        'row_id' => $product->id,
                        'op' => 'delete',
                        'payload' => null,
                        'changed_at' => '2026-12-26T10:00:00+00:00',
                    ]],
                    'current' => 4,
                    'has_more' => false,
                ]);
            }

            if (str_contains($request->url(), '/api/sync/files')) {
                return Http::response(['status' => 'success', 'data' => [], 'count' => 0]);
            }

            return Http::response(['status' => 'success', 'data' => [], 'count' => 0]);
        });

        app(\App\Services\Pos\ClientSyncService::class)->pull();

        $this->assertTrue(
            Product::withTrashed()->find($product->id)?->trashed(),
            'The counter still sells a product the master dropped.'
        );
    }

    public function test_a_cash_movement_goes_up_to_the_master(): void
    {
        $this->asClient();
        $this->cashier();

        $store = Store::create([
            'name' => 'Main Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'MS',
            'current_sale_number' => 0,
        ]);

        // A cash drop of the counter: it belongs to no sale, so only the counter
        // knows about it.
        $log = CashLog::create([
            'transaction_date' => '2026-12-26',
            'transaction_type' => 'cash_in',
            'amount' => 50,
            'source' => 'cash_drop',
            'description' => 'Float for the morning',
            'store_id' => $store->id,
        ]);

        $this->assertNotNull($log->sync_id, 'The cash movement has no sync id.');

        Http::fake([
            'master.test/api/sync/cash-logs' => Http::response([
                'status' => 'success',
                'synced' => [['sync_id' => $log->sync_id, 'cash_log_id' => 7, 'duplicate' => false]],
                'errors' => [],
            ]),
        ]);

        $answer = app(\App\Services\Pos\ClientSyncService::class)->push();

        $this->assertSame(1, $answer['cash_logs']['pushed']);
        $this->assertNotNull($log->fresh()->synced_at);

        Http::assertSent(function ($request) use ($log) {
            if (! str_contains($request->url(), '/api/sync/cash-logs')) {
                return false;
            }

            $logs = $request->data()['cash_logs'];

            return $logs[0]['amount'] === 50.0
                && $logs[0]['transaction_type'] === 'cash_in'
                && $logs[0]['sync_id'] === $log->sync_id
                && $logs[0]['register_no'] !== null;
        });
    }

    public function test_a_counter_that_fell_behind_the_journal_pulls_everything_again(): void
    {
        $this->asClient();
        $this->cashier();

        Store::create([
            'name' => 'Main Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'MS',
            'current_sale_number' => 0,
        ]);

        $product = Product::create([
            'name' => 'Cola',
            'sku' => 'COLA-1',
            'unit' => 'pcs',
            'is_stock_managed' => 1,
        ]);

        // The counter stands far behind: the entries between the watermark and
        // the oldest one that is left are gone.
        Cache::put('pos.sync_watermark', 2, now()->addDays(365));

        Http::fake(function ($request) use ($product) {
            if (str_contains($request->url(), '/api/sync/changes')) {
                return Http::response([
                    'status' => 'success',
                    'data' => [],
                    'changes' => [],
                    'current' => 900,
                    'oldest' => 500,
                    'has_more' => false,
                ]);
            }

            if (str_contains($request->url(), '/api/sync/files')) {
                return Http::response(['status' => 'success', 'data' => [], 'count' => 0]);
            }

            // The whole table comes, the way it came before the feed.
            return Http::response([
                'status' => 'success',
                'data' => [[
                    'id' => $product->id,
                    'name' => 'Cola from the table',
                    'sku' => 'COLA-1',
                    'unit' => 'pcs',
                    'is_stock_managed' => 1,
                    'is_active' => 1,
                ]],
                'count' => 1,
            ]);
        });

        app(\App\Services\Pos\ClientSyncService::class)->pull();

        $this->assertSame('Cola from the table', $product->fresh()->name);
        $this->assertSame(900, Cache::get('pos.sync_watermark'));
    }

    public function test_the_journal_is_pruned(): void
    {
        config(['pos.mode' => 'master']);

        $old = DB::table('sync_changes')->insertGetId([
            'table_name' => 'products',
            'row_id' => 1,
            'op' => 'upsert',
            'payload' => '{}',
            'changed_at' => now()->subDays(60),
            'created_at' => now()->subDays(60),
            'updated_at' => now()->subDays(60),
        ]);

        $fresh = DB::table('sync_changes')->insertGetId([
            'table_name' => 'products',
            'row_id' => 2,
            'op' => 'upsert',
            'payload' => '{}',
            'changed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('pos:prune-journal --days=30')->assertSuccessful();

        $this->assertNull(DB::table('sync_changes')->where('id', $old)->first());
        $this->assertNotNull(DB::table('sync_changes')->where('id', $fresh)->first());
    }

    public function test_the_counter_fetches_a_picture_and_gives_back_one_the_master_dropped(): void
    {
        Storage::fake('public');

        $this->asClient();
        $this->cashier();

        $path = 'pictures/cola.png';

        // The list of the pictures the master keeps. It changes between the
        // two rounds.
        $manifest = [['path' => $path, 'size' => 5, 'updated_at' => '2026-12-26T10:00:00+00:00']];

        Http::fake(function ($request) use ($path, &$manifest) {
            if (str_contains($request->url(), '/api/sync/files')) {
                return Http::response([
                    'status' => 'success',
                    'data' => $manifest,
                    'count' => count($manifest),
                ]);
            }

            if (str_contains($request->url(), '/api/sync/file')) {
                return Http::response('hello', 200);
            }

            if (str_contains($request->url(), '/api/sync/changes')) {
                return Http::response([
                    'status' => 'success',
                    'data' => [],
                    'changes' => [],
                    'current' => 1,
                    'oldest' => 1,
                    'has_more' => false,
                ]);
            }

            return Http::response(['status' => 'success', 'data' => [], 'count' => 0]);
        });

        app(\App\Services\Pos\ClientSyncService::class)->pull();

        Storage::disk('public')->assertExists($path);
        $this->assertSame('hello', Storage::disk('public')->get($path));

        // The master does not keep the picture any more: the counter gives it
        // back.
        $manifest = [];

        app(\App\Services\Pos\ClientSyncService::class)->pull();

        Storage::disk('public')->assertMissing($path);
    }

    public function test_the_counter_fetches_the_masters_logo_with_its_settings(): void
    {
        Cache::flush();
        Storage::fake('public');

        $this->asClient();
        $this->cashier();

        $oldPath = 'uploads/2026/11/old-logo.png';
        $newPath = 'uploads/2026/12/new-logo.png';

        $settings = [[
            'id' => 50,
            'meta_key' => 'shop_logo',
            'meta_value' => 'storage/'.$oldPath,
            'store_id' => 1,
        ]];

        $manifest = [['path' => $oldPath, 'size' => 3, 'updated_at' => '2026-11-01T10:00:00+00:00']];

        Http::fake(function ($request) use (&$settings, &$manifest) {
            if (str_contains($request->url(), '/api/sync/files')) {
                return Http::response([
                    'status' => 'success',
                    'data' => $manifest,
                    'count' => count($manifest),
                ]);
            }

            if (str_contains($request->url(), '/api/sync/file')) {
                return Http::response(str_contains($request->url(), 'old-logo') ? 'old' : 'new', 200);
            }

            if (($request->data()['table'] ?? null) === 'settings') {
                return Http::response([
                    'status' => 'success',
                    'data' => $settings,
                    'count' => count($settings),
                ]);
            }

            return Http::response(['status' => 'success', 'data' => [], 'count' => 0]);
        });

        $answer = app(\App\Services\Pos\ClientSyncService::class)->pull();

        $this->assertTrue($answer['ok'], json_encode($answer));
        Storage::disk('public')->assertExists($oldPath);
        $this->assertSame('old', Storage::disk('public')->get($oldPath));
        $this->assertSame('storage/'.$oldPath, Setting::where('meta_key', 'shop_logo')->value('meta_value'));

        // The shop uploads another logo: the counter takes the new file and
        // gives the old one back.
        $settings = [[
            'id' => 50,
            'meta_key' => 'shop_logo',
            'meta_value' => 'storage/'.$newPath,
            'store_id' => 1,
        ]];

        $manifest = [['path' => $newPath, 'size' => 3, 'updated_at' => '2026-12-26T10:00:00+00:00']];

        app(\App\Services\Pos\ClientSyncService::class)->pull();

        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($newPath);
        $this->assertSame('new', Storage::disk('public')->get($newPath));
        $this->assertSame('storage/'.$newPath, Setting::where('meta_key', 'shop_logo')->value('meta_value'));
    }

    public function test_the_master_lists_its_logo_with_the_pictures(): void
    {
        config(['pos.mode' => 'master']);
        Storage::fake('public');

        Storage::disk('public')->put('uploads/2026/12/logo.png', 'logo-bytes');
        Setting::updateOrCreate(
            ['meta_key' => 'shop_logo'],
            ['meta_value' => 'storage/uploads/2026/12/logo.png']
        );

        $store = Store::create([
            'name' => 'Main Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'MS',
            'current_sale_number' => 0,
        ]);

        $admin = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);

        $admin->assignRole(\Spatie\Permission\Models\Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']));

        $registration = $this->postJson('/api/clients/register', [
            'name' => 'Counter 1',
            'email' => $admin->email,
            'password' => 'password',
        ])->json();

        $response = $this->withHeader('Authorization', 'Bearer '.$registration['token'])
            ->withHeader('X-Client-Id', $registration['client_id'])
            ->getJson('/api/sync/files')
            ->assertStatus(200);

        $logo = collect($response->json('data'))->firstWhere('path', 'uploads/2026/12/logo.png');

        $this->assertNotNull($logo, json_encode($response->json()));
        $this->assertSame(10, (int) $logo['size']);
        $this->assertSame('logo.png', $logo['file_name']);
    }

    public function test_the_cash_of_a_sale_stays_with_the_master(): void
    {
        $this->asClient();
        $this->cashier();

        $store = Store::create([
            'name' => 'Main Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'MS',
            'current_sale_number' => 0,
        ]);

        // The cash a counter takes for a sale is written down by the master,
        // when it books the sale.
        $log = CashLog::create([
            'transaction_date' => '2026-12-26',
            'transaction_type' => 'cash_in',
            'amount' => 50,
            'source' => 'sales',
            'store_id' => $store->id,
        ]);

        $this->assertNull($log->sync_id);

        Http::fake([
            'master.test/api/sync/cash-logs' => Http::response(['status' => 'success', 'synced' => [], 'errors' => []]),
        ]);

        $answer = app(\App\Services\Pos\ClientSyncService::class)->push();

        $this->assertSame(0, $answer['cash_logs']['pushed']);

        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/api/sync/cash-logs'));
    }

    public function test_the_master_books_a_cash_movement_only_once(): void
    {
        config(['pos.mode' => 'master']);

        $store = Store::create([
            'name' => 'Main Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'MS',
            'current_sale_number' => 0,
        ]);

        $admin = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);

        $admin->assignRole(\Spatie\Permission\Models\Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']));

        $registration = $this->postJson('/api/clients/register', [
            'name' => 'Counter 1',
            'email' => $admin->email,
            'password' => 'password',
        ])->json();

        $token = $registration['token'];
        $clientId = $registration['client_id'];

        $payload = [
            'cash_logs' => [[
                'sync_id' => 'cash-sync-1',
                'transaction_date' => '2026-12-26',
                'transaction_type' => 'cash_in',
                'amount' => 25,
                'source' => 'other',
                'store_id' => $store->id,
                'register_no' => $registration['register_no'],
            ]],
        ];

        // The counter says which counter it is, and the token has to agree.
        $first = $this->withHeader('Authorization', 'Bearer '.$token)
            ->withHeader('X-Client-Id', $clientId)
            ->postJson('/api/sync/cash-logs', $payload)
            ->assertStatus(200);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->withHeader('X-Client-Id', $clientId)
            ->postJson('/api/sync/cash-logs', $payload)
            ->assertStatus(200);

        $this->assertSame([], $first->json('errors'), json_encode($first->json()));
        $this->assertSame(1, CashLog::where('sync_id', 'cash-sync-1')->count());

        $register = \App\Models\Register::where('register_no', $registration['register_no'])->firstOrFail();
        $this->assertSame(
            (int) $register->id,
            (int) CashLog::where('sync_id', 'cash-sync-1')->value('register_id')
        );
    }

    public function test_a_token_of_another_counter_is_refused(): void
    {
        config(['pos.mode' => 'master']);

        $store = Store::create([
            'name' => 'Main Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'MS',
            'current_sale_number' => 0,
        ]);

        $admin = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);

        $admin->assignRole(\Spatie\Permission\Models\Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']));

        $registration = $this->postJson('/api/clients/register', [
            'name' => 'Counter 1',
            'email' => $admin->email,
            'password' => 'password',
        ])->json();

        $token = $registration['token'];
        $clientId = $registration['client_id'];

        // The token belongs to one counter and says it is another one.
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->withHeader('X-Client-Id', 'till-99')
            ->getJson('/api/sync/changes')
            ->assertStatus(403);

        // The same token, saying what it is, is let through.
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->withHeader('X-Client-Id', $clientId)
            ->getJson('/api/sync/changes')
            ->assertStatus(200);
    }

    public function test_a_counter_that_does_not_say_which_counter_it_is_is_refused(): void
    {
        config(['pos.mode' => 'master']);

        $store = Store::create([
            'name' => 'Main Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'MS',
            'current_sale_number' => 0,
        ]);

        $admin = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);

        $admin->assignRole(\Spatie\Permission\Models\Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']));

        $token = $this->postJson('/api/clients/register', [
            'name' => 'Counter 1',
            'email' => $admin->email,
            'password' => 'password',
        ])->json('token');

        // A counter without its name on the request is not a counter we know.
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/sync/changes')
            ->assertStatus(403);
    }

    public function test_a_token_of_the_staff_may_not_claim_to_be_a_counter(): void
    {
        config(['pos.mode' => 'master']);

        $user = User::factory()->create([
            'user_name' => 'cashier'.uniqid(),
            'user_role' => 'cashier',
        ]);

        $token = $user->createToken('infopos-flutter')->plainTextToken;

        // The mobile apps have no counter: they are let through as they are.
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/sync/changes')
            ->assertStatus(200);

        // But they may not stand in for one either.
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->withHeader('X-Client-Id', 'till-99')
            ->getJson('/api/sync/changes')
            ->assertStatus(403);
    }
}
