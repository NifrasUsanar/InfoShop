<?php

namespace Tests\Feature\Pos;

use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductStock;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductSearchTest extends TestCase
{
    use RefreshDatabase;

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

    private function product(Store $store, string $name, string $barcode): Product
    {
        $product = Product::create([
            'name' => $name,
            'barcode' => $barcode,
            'unit' => 'pcs',
            'is_active' => true,
            'is_stock_managed' => true,
        ]);

        return $product;
    }

    private function addBatch(Store $store, Product $product, string $batchNumber, float $price = 100): void
    {
        $batch = ProductBatch::create([
            'product_id' => $product->id,
            'batch_number' => $batchNumber,
            'cost' => 50,
            'price' => $price,
            'is_active' => true,
        ]);

        ProductStock::create([
            'store_id' => $store->id,
            'batch_id' => $batch->id,
            'product_id' => $product->id,
            'quantity' => 10,
        ]);
    }

    private function productWithBatch(Store $store, string $name, string $barcode, string $batchNumber, float $price = 100): Product
    {
        $product = $this->product($store, $name, $barcode);
        $this->addBatch($store, $product, $batchNumber, $price);

        return $product;
    }

    public function test_exact_barcode_returns_only_its_own_batches_and_wins_over_prefix_matches(): void
    {
        $store = $this->store();
        $admin = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);

        $book = $this->product($store, 'LINC BALL POINT PEN', '1479');
        $this->addBatch($store, $book, 'BLUE');
        $this->addBatch($store, $book, 'RED');
        $this->addBatch($store, $book, 'BLACK');
        $this->productWithBatch($store, 'DAILY ACCOUNTS BOOK 400P', '14796009861358', '14012026');

        $response = $this->actingAs($admin)
            ->getJson('/products/search?search_query=1479')
            ->assertOk();

        $products = collect($response->json('products'));

        $this->assertCount(3, $products, 'Only batches of the exact barcode should be returned.');
        $this->assertTrue($products->every(fn ($row) => (int) $row['id'] === $book->id));
        $this->assertEqualsCanonicalizing(['BLUE', 'RED', 'BLACK'], $products->pluck('batch_number')->all());
    }

    public function test_exact_barcode_returns_a_single_batch_for_a_unique_code(): void
    {
        $store = $this->store();
        $admin = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);

        $book = $this->productWithBatch($store, 'KIWI SINGLE RULED 160P', '4793001236160', '17112026');
        $this->productWithBatch($store, 'KIWI SQUARE RULED 160P', '4792347000008', '16112026');

        $response = $this->actingAs($admin)
            ->getJson('/products/search?search_query=4793001236160')
            ->assertOk();

        $products = collect($response->json('products'));

        $this->assertCount(1, $products);
        $this->assertSame($book->id, (int) $products->first()['id']);
        $this->assertSame('4793001236160', $products->first()['barcode']);
    }
}
