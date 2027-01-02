<?php

namespace Tests\Feature\Pos;

use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Store;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FeaturedSyncTest extends TestCase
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
            'name' => 'Main Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'MS',
            'current_sale_number' => 0,
        ]);
    }

    private function admin(Store $store): User
    {
        $user = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);
        $this->actingAs($user);

        return $user;
    }

    private function asClient(Store $store): void
    {
        config([
            'pos.mode' => 'client',
            'pos.master_url' => 'http://master.test',
            'pos.client_token' => 'token',
            'pos.client_id' => 'till-01',
            'pos.register_no' => 7,
            'pos.store_id' => $store->id,
        ]);
    }

    public function test_toggling_a_batch_updates_both_featured_flags_and_the_journal(): void
    {
        config(['pos.mode' => 'master']);
        $store = $this->store();
        $this->admin($store);

        $product = Product::create([
            'name' => 'Cola',
            'sku' => 'COLA-'.uniqid(),
            'unit' => 'pcs',
            'is_stock_managed' => 1,
        ]);

        $batch = ProductBatch::create([
            'product_id' => $product->id,
            'batch_number' => 'B-1',
            'cost' => 5,
            'price' => 10,
            'is_active' => 1,
            'is_featured' => 0,
        ]);

        $this->postJson("/productbatch/{$batch->id}/toggle-featured")
            ->assertOk()
            ->assertJsonPath('is_featured', true);

        $this->assertTrue((bool) $batch->fresh()->is_featured);
        $this->assertTrue((bool) $product->fresh()->is_featured);

        $productPayload = json_decode(
            DB::table('sync_changes')
                ->where('table_name', 'products')
                ->where('row_id', $product->id)
                ->orderByDesc('id')
                ->value('payload'),
            true
        );

        $batchPayload = json_decode(
            DB::table('sync_changes')
                ->where('table_name', 'batches')
                ->where('row_id', $batch->id)
                ->orderByDesc('id')
                ->value('payload'),
            true
        );

        $this->assertTrue((bool) ($productPayload['is_featured'] ?? false));
        $this->assertTrue((bool) ($batchPayload['is_featured'] ?? false));
    }

    public function test_the_client_applies_featured_changes_from_the_feed(): void
    {
        config(['pos.mode' => 'master']);
        $store = $this->store();
        $this->admin($store);

        $product = Product::create([
            'name' => 'Cola',
            'sku' => 'COLA-'.uniqid(),
            'unit' => 'pcs',
            'is_stock_managed' => 1,
        ]);

        $batch = ProductBatch::create([
            'product_id' => $product->id,
            'batch_number' => 'B-1',
            'cost' => 5,
            'price' => 10,
            'is_active' => 1,
            'is_featured' => 0,
        ]);

        $this->postJson("/productbatch/{$batch->id}/toggle-featured")->assertOk();

        $productChange = DB::table('sync_changes')
            ->where('table_name', 'products')
            ->where('row_id', $product->id)
            ->orderByDesc('id')
            ->first();

        $batchChange = DB::table('sync_changes')
            ->where('table_name', 'batches')
            ->where('row_id', $batch->id)
            ->orderByDesc('id')
            ->first();

        $changes = [$productChange, $batchChange];
        $transform = fn ($row) => [
            'id' => (int) $row->id,
            'table_name' => $row->table_name,
            'row_id' => (int) $row->row_id,
            'op' => $row->op,
            'payload' => json_decode($row->payload, true),
            'changed_at' => (string) $row->changed_at,
        ];

        // Start the client with both flags off.
        DB::table('products')->where('id', $product->id)->update(['is_featured' => 0]);
        DB::table('product_batches')->where('id', $batch->id)->update(['is_featured' => 0]);

        $this->asClient($store);
        $lastId = max(array_map(fn ($row) => (int) $row->id, $changes));

        Http::fake(function ($request) use ($changes, $transform, $lastId) {
            if (str_contains($request->url(), '/api/sync/changes')) {
                $data = array_map($transform, $changes);

                return Http::response([
                    'status' => 'success',
                    'data' => $data,
                    'changes' => $data,
                    'current' => $lastId,
                    'oldest' => 1,
                    'has_more' => false,
                ]);
            }

            if (str_contains($request->url(), '/api/sync/files')) {
                return Http::response(['status' => 'success', 'data' => [], 'count' => 0]);
            }

            return Http::response(['status' => 'success', 'data' => [], 'count' => 0]);
        });

        Cache::put('pos.sync_watermark', max(0, $lastId - 1), now()->addDays(365));

        $answer = app(\App\Services\Pos\ClientSyncService::class)->pull();

        $this->assertTrue($answer['ok'], json_encode($answer));
        $this->assertTrue((bool) Product::find($product->id)->is_featured);
        $this->assertTrue((bool) ProductBatch::find($batch->id)->is_featured);
    }

    public function test_the_client_applies_featured_values_on_a_full_pull(): void
    {
        $store = $this->store();
        $this->asClient($store);
        $this->admin($store);

        Http::fake(function ($request) {
            $table = $request->data()['table'] ?? null;

            if ($table === 'products') {
                return Http::response(['status' => 'success', 'data' => [[
                    'id' => 8, 'name' => 'Cola', 'sku' => 'COLA-1', 'unit' => 'pcs',
                    'product_type' => 'simple', 'quantity' => 10, 'alert_quantity' => 5,
                    'is_stock_managed' => true, 'is_active' => true, 'is_featured' => true,
                    'discount' => 0, 'updated_at' => '2026-12-26T10:00:00+00:00',
                ]], 'count' => 1]);
            }

            if ($table === 'batches') {
                return Http::response(['status' => 'success', 'data' => [[
                    'batch_id' => 5, 'product_id' => 8, 'contact_id' => null,
                    'batch_number' => 'B-1', 'cost' => 5, 'price' => 10,
                    'discount' => 0, 'discount_percentage' => 0,
                    'is_active' => true, 'is_featured' => true,
                    'updated_at' => '2026-12-26T10:00:00+00:00',
                ]], 'count' => 1]);
            }

            if (str_contains($request->url(), '/api/sync/files')) {
                return Http::response(['status' => 'success', 'data' => [], 'count' => 0]);
            }

            return Http::response(['status' => 'success', 'data' => [], 'count' => 0]);
        });

        $answer = app(\App\Services\Pos\ClientSyncService::class)->pull();

        $this->assertTrue($answer['ok'], json_encode($answer));
        $this->assertTrue((bool) Product::find(8)->is_featured);
        $this->assertTrue((bool) ProductBatch::find(5)->is_featured);
    }
}
