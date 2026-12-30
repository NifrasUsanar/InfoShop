<?php

namespace Tests\Feature\Purchase;

use App\Models\Contact;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductStock;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseTransaction;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * What a purchase is allowed to change.
 *
 * The form lives in the browser, so the checks that matter are the ones the
 * store() endpoint makes itself: what the items are worth, that a purchase
 * only adds stock for the product types that keep stock, and that a batch
 * number under a product stays one batch.
 */
class PurchaseStoreTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private User $admin;

    private Contact $vendor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->store = Store::create([
            'name' => 'Main Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'MS',
            'current_sale_number' => 0,
        ]);

        $this->admin = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $this->store->id,
        ]);

        $this->vendor = Contact::create(['name' => 'Tech Supplies Co', 'type' => 'vendor']);
    }

    private function productWithBatch(string $productType = 'simple', int $stock = 50, ?Contact $supplier = null): array
    {
        $product = Product::create([
            'name' => 'Stapler '.uniqid(),
            'sku' => 'SKU-'.uniqid(),
            'unit' => 'pcs',
            'product_type' => $productType,
            'is_stock_managed' => $productType === 'simple' ? 1 : 0,
        ]);

        $batch = ProductBatch::create([
            'product_id' => $product->id,
            'batch_number' => 'DEFAULT',
            'cost' => 280,
            'price' => 450,
            'contact_id' => $supplier?->id,
        ]);

        $stockRow = null;

        if ($productType === 'simple') {
            $stockRow = ProductStock::create([
                'store_id' => $this->store->id,
                'batch_id' => $batch->id,
                'product_id' => $product->id,
                'quantity' => $stock,
            ]);
        }

        return [$product, $batch, $stockRow];
    }

    private function purchasePayload(array $cartItem, array $overrides = []): array
    {
        return array_merge([
            'store_id' => $this->store->id,
            'contact_id' => $this->vendor->id,
            'purchase_date' => '2026-12-30',
            'reference_no' => 'PO-1',
            'discount' => 0,
            'net_total' => 560,
            'profit_amount' => 340,
            'cartItems' => [$cartItem],
            'payments' => [
                ['payment_method' => 'Cash', 'amount' => 560],
            ],
        ], $overrides);
    }

    private function simpleItem(Product $product, ProductBatch $batch, array $overrides = []): array
    {
        return array_merge([
            'id' => $product->id,
            'batch_id' => $batch->id,
            'batch_number' => $batch->batch_number,
            'name' => $product->name,
            'product_type' => 'simple',
            'status' => 'existing',
            'quantity' => 2,
            'cost' => 280,
            'price' => 450,
        ], $overrides);
    }

    public function test_a_purchase_increases_the_stock_and_works_the_totals_out_itself(): void
    {
        [$product, $batch, $stock] = $this->productWithBatch();

        $payload = $this->purchasePayload($this->simpleItem($product, $batch), [
            // The client's totals are ignored: the items say 2 x 280 = 560.
            'net_total' => 1,
            'profit_amount' => 99999,
        ]);

        $response = $this->actingAs($this->admin)->postJson('/purchase/store', $payload);

        $response->assertStatus(201);

        $purchase = Purchase::latest('id')->firstOrFail();
        $this->assertEquals(560, (float) $purchase->total_amount);
        $this->assertEquals(340, (float) $purchase->profit_amount);
        $this->assertEquals(560, (float) $purchase->amount_paid);
        $this->assertSame('completed', $purchase->status);
        $this->assertSame('completed', $purchase->payment_status);

        $this->assertEquals(52, (float) $stock->fresh()->quantity);
        $this->assertSame(1, PurchaseItem::where('purchase_id', $purchase->id)->count());
    }

    public function test_a_purchase_paid_on_credit_is_completed_and_owed_through_the_vendor_balance(): void
    {
        [$product, $batch] = $this->productWithBatch();
        $balanceBefore = (float) $this->vendor->balance;

        $payload = $this->purchasePayload($this->simpleItem($product, $batch), [
            'payments' => [
                ['payment_method' => 'Credit', 'amount' => 560],
            ],
        ]);

        $response = $this->actingAs($this->admin)->postJson('/purchase/store', $payload);

        $response->assertStatus(201);

        $purchase = Purchase::latest('id')->firstOrFail();

        $this->assertSame('completed', $purchase->status);
        $this->assertSame('completed', $purchase->payment_status);
        $this->assertEquals(560, (float) $purchase->amount_paid);

        // The debt is carried by the vendor's balance.
        $this->assertEquals($balanceBefore - 560, (float) $this->vendor->fresh()->balance);
        $this->assertSame(
            1,
            PurchaseTransaction::where('purchase_id', $purchase->id)->where('payment_method', 'Credit')->count()
        );
    }

    public function test_a_reload_product_reuses_its_batch_instead_of_creating_a_duplicate(): void
    {
        [$product, $batch] = $this->productWithBatch('reload');

        // The form sends a reload product as a "new" batch (it has no stock).
        $payload = $this->purchasePayload($this->simpleItem($product, $batch, [
            'product_type' => 'reload',
            'status' => 'new',
            'quantity' => 1,
            'cost' => 280,
            'price' => 450,
        ]), [
            'net_total' => 280,
            'payments' => [
                ['payment_method' => 'Cash', 'amount' => 280],
            ],
        ]);

        $response = $this->actingAs($this->admin)->postJson('/purchase/store', $payload);

        $response->assertStatus(201);

        $this->assertSame(1, ProductBatch::where('product_id', $product->id)->count());
        $this->assertSame(
            $batch->id,
            PurchaseItem::latest('id')->firstOrFail()->batch_id,
            'The purchase booked a new batch instead of the existing one.'
        );
        $this->assertSame(0, ProductStock::where('product_id', $product->id)->count());
    }

    public function test_check_batch_reports_an_existing_batch_for_a_reload_product(): void
    {
        [$product, $batch] = $this->productWithBatch('reload');

        $response = $this->actingAs($this->admin)->postJson('/checkBatch', [
            'id' => $product->id,
            'batch_number' => $batch->batch_number,
            'cost' => 280,
        ]);

        $response->assertOk();
        $response->assertJsonPath('status', 'existing');
    }

    public function test_a_new_batch_gets_the_supplier_and_the_stock(): void
    {
        [$product, $batch] = $this->productWithBatch('simple', 50);

        $payload = $this->purchasePayload($this->simpleItem($product, $batch, [
            'status' => 'new',
            'batch_number' => 'NEW-01',
            'quantity' => 3,
        ]), [
            'net_total' => 840,
            'payments' => [
                ['payment_method' => 'Cash', 'amount' => 840],
            ],
        ]);

        $response = $this->actingAs($this->admin)->postJson('/purchase/store', $payload);

        $response->assertStatus(201);

        $newBatch = ProductBatch::where('product_id', $product->id)
            ->where('batch_number', 'NEW-01')
            ->firstOrFail();

        $this->assertSame($this->vendor->id, (int) $newBatch->contact_id);

        $newStock = ProductStock::where('batch_id', $newBatch->id)
            ->where('store_id', $this->store->id)
            ->firstOrFail();

        $this->assertEquals(3, (float) $newStock->quantity);
    }

    public function test_the_store_refuses_an_existing_batch_with_a_different_cost(): void
    {
        [$product, $batch] = $this->productWithBatch();

        $response = $this->actingAs($this->admin)->postJson('/purchase/store', $this->purchasePayload(
            $this->simpleItem($product, $batch, ['cost' => 300])
        ));

        $response->assertStatus(422);
        $this->assertSame(0, Purchase::count());
        $this->assertEquals(50, (float) ProductStock::where('product_id', $product->id)->value('quantity'));
        $this->assertEquals(280, (float) $batch->fresh()->cost);
    }

    public function test_the_store_rejects_bad_quantities_and_costs(): void
    {
        [$product, $batch] = $this->productWithBatch();

        foreach ([
            ['quantity' => 0],
            ['quantity' => -2],
            ['cost' => -5],
            ['price' => -1],
        ] as $bad) {
            $response = $this->actingAs($this->admin)->postJson(
                '/purchase/store',
                $this->purchasePayload($this->simpleItem($product, $batch, $bad))
            );

            $response->assertStatus(422);
        }

        $this->assertSame(0, Purchase::count());
        $this->assertEquals(50, (float) ProductStock::where('product_id', $product->id)->value('quantity'));
    }

    public function test_the_store_rejects_a_discount_or_payment_bigger_than_the_items(): void
    {
        [$product, $batch] = $this->productWithBatch();

        $tooMuchDiscount = $this->actingAs($this->admin)->postJson('/purchase/store', $this->purchasePayload(
            $this->simpleItem($product, $batch),
            ['discount' => 9999]
        ));
        $tooMuchDiscount->assertStatus(422);

        $tooMuchPaid = $this->actingAs($this->admin)->postJson('/purchase/store', $this->purchasePayload(
            $this->simpleItem($product, $batch),
            ['payments' => [['payment_method' => 'Cash', 'amount' => 9999]]]
        ));
        $tooMuchPaid->assertStatus(422);

        $this->assertSame(0, Purchase::count());
        $this->assertEquals(50, (float) ProductStock::where('product_id', $product->id)->value('quantity'));
    }
}
