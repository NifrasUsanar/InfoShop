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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The counter a sale is invoiced under is kept on the sale.
 *
 * The invoice number already carries the register number, but a report that
 * asks "which counter made this sale" should not have to take a number apart.
 * The master fills the column for the sales it books, a counter fills it for the
 * sales it rings up, and the old rows are filled from the numbers they carry.
 */
class RegisterOnSaleTest extends TestCase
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

    private function contact(): Contact
    {
        return Contact::create(['name' => 'Walk-in', 'type' => 'customer']);
    }

    private function productWithStock(Store $store, int $quantity = 10): array
    {
        $product = Product::create([
            'name' => 'Cola',
            'sku' => 'COLA-'.uniqid(),
            'unit' => 'pcs',
            'is_stock_managed' => 1,
        ]);

        $batch = ProductBatch::create([
            'product_id' => $product->id,
            'batch_number' => 'B-'.uniqid(),
            'cost' => 5,
            'price' => 10,
        ]);

        ProductStock::create([
            'store_id' => $store->id,
            'batch_id' => $batch->id,
            'product_id' => $product->id,
            'quantity' => $quantity,
        ]);

        return [$product, $batch];
    }

    private function checkoutPayload(Store $store, Contact $contact, Product $product, ProductBatch $batch): array
    {
        return [
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'net_total' => 10,
            'amount_received' => 10,
            'discount' => 0,
            'payment_method' => 'Cash',
            'payments' => [],
            'cartItems' => [[
                'id' => $product->id,
                'batch_id' => $batch->id,
                'name' => $product->name,
                'quantity' => 1,
                'price' => 10,
                'cost' => 5,
                'discount' => 0,
                'flat_discount' => 0,
                'is_stock_managed' => 1,
            ]],
        ];
    }

    public function test_the_sales_table_has_the_register_column(): void
    {
        $this->assertTrue(Schema::hasColumn('sales', 'register_id'));
    }

    public function test_an_invoice_number_names_its_register(): void
    {
        $this->assertSame(3, Register::registerNoFromInvoiceNumber('2026/03/0042'));
        $this->assertSame(42, Register::serialFromInvoiceNumber('2026/03/0042'));
        $this->assertNull(Register::registerNoFromInvoiceNumber('not-an-invoice'));
        $this->assertNull(Register::registerNoFromInvoiceNumber(null));
    }

    public function test_a_sale_on_the_master_carries_its_register(): void
    {
        config(['pos.mode' => 'master']);

        $store = $this->store();

        // Every store owns a register - the one the shop's own counter
        // invoices under until a counter of its own is registered.
        $register = Register::defaultFor($store->id);

        $contact = $this->contact();
        [$product, $batch] = $this->productWithStock($store);

        $cashier = User::factory()->create([
            'user_name' => 'cashier'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);

        $this->actingAs($cashier)
            ->postJson(route('pos.checkout'), $this->checkoutPayload($store, $contact, $product, $batch))
            ->assertStatus(201);

        $sale = Sale::firstOrFail();

        $this->assertSame($register->id, (int) $sale->register_id);
        $this->assertSame($register->id, $sale->register->id);
        $this->assertStringStartsWith(
            now()->year.'/'.str_pad($register->register_no, 2, '0', STR_PAD_LEFT).'/',
            (string) $sale->invoice_number
        );
    }

    public function test_a_sale_on_a_counter_carries_the_register_of_that_counter(): void
    {
        config(['pos.mode' => 'client', 'pos.register_no' => 7]);

        $store = $this->store();
        $register = Register::create([
            'register_no' => 7,
            'store_id' => $store->id,
            'label' => 'Counter 7',
            'current_serial' => 0,
            'status' => 'active',
            'sync_uuid' => 'till-7',
        ]);

        $contact = $this->contact();
        [$product, $batch] = $this->productWithStock($store);

        $cashier = User::factory()->create([
            'user_name' => 'cashier'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);

        $this->actingAs($cashier)
            ->postJson(route('pos.checkout'), $this->checkoutPayload($store, $contact, $product, $batch))
            ->assertStatus(201);

        $sale = Sale::firstOrFail();

        $this->assertSame($register->id, (int) $sale->register_id);
        $this->assertStringContainsString('/07/', (string) $sale->invoice_number);
    }

    public function test_a_sale_carries_the_register_code_in_its_invoice_number(): void
    {
        config(['pos.mode' => 'client', 'pos.register_no' => 7]);

        $store = $this->store();
        $register = Register::create([
            'register_no' => 7,
            'code' => 'C1',
            'store_id' => $store->id,
            'label' => 'Front counter',
            'current_serial' => 0,
            'status' => 'active',
            'sync_uuid' => 'till-7',
        ]);

        $contact = $this->contact();
        [$product, $batch] = $this->productWithStock($store);

        $cashier = User::factory()->create([
            'user_name' => 'cashier'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);

        $this->actingAs($cashier)
            ->postJson(route('pos.checkout'), $this->checkoutPayload($store, $contact, $product, $batch))
            ->assertStatus(201);

        $sale = Sale::firstOrFail();
        $expected = now()->year.'/C1/0001';

        $this->assertSame($expected, $sale->invoice_number);
        $this->assertSame(1, Register::serialFromInvoiceNumber($expected));
        $this->assertSame($register->id, Register::fromInvoiceNumber($expected)?->id);
    }

    public function test_a_pushed_sale_carries_the_register_of_the_counter_that_made_it(): void
    {
        config(['pos.mode' => 'master']);

        $store = $this->store();
        $contact = $this->contact();
        [$product, $batch] = $this->productWithStock($store);

        $clientId = (string) \Illuminate\Support\Str::uuid();
        $register = Register::createForTill($store, 'Counter 3', $clientId);

        $invoice = now()->year.'/'.str_pad($register->register_no, 2, '0', STR_PAD_LEFT).'/0001';

        $owner = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);

        $token = $owner->createToken('till-'.$clientId);
        $token->accessToken->forceFill(['client_id' => $clientId])->save();

        $payload = [
            'store_id' => $store->id,
            'sales' => [[
                'sync_id' => 'pushed-sale-1',
                'invoice_number' => $invoice,
                'contact_id' => $contact->id,
                'sale_date' => now()->toDateString(),
                'sale_time' => '10:00:00',
                'net_total' => 10,
                'discount' => 0,
                'total_charge_amount' => 0,
                'amount_received' => 10,
                'profit_amount' => 5,
                'payment_status' => 'completed',
                'created_by' => $owner->id,
                'cartItems' => [[
                    'id' => $product->id,
                    'batch_id' => $batch->id,
                    'quantity' => 1,
                    'price' => 10,
                    'cost' => 5,
                    'discount' => 0,
                    'flat_discount' => 0,
                    'is_stock_managed' => 1,
                ]],
                'charges' => [],
                'payments' => [['payment_method' => 'Cash', 'amount' => 10]],
            ]],
        ];

        $this->withHeader('Authorization', 'Bearer '.$token->plainTextToken)
            ->withHeader('X-Client-Id', $clientId)
            ->postJson('/api/sync/sales', $payload)
            ->assertOk()
            ->assertJson(['synced_count' => 1]);

        $sale = Sale::where('sync_id', 'pushed-sale-1')->firstOrFail();

        $this->assertSame($invoice, $sale->invoice_number);
        $this->assertSame($register->id, (int) $sale->register_id);
        // The counter of the counter moved past the number it brought.
        $this->assertSame(1, (int) $register->fresh()->current_serial);
    }

    public function test_the_old_rows_are_filled_from_their_invoice_numbers(): void
    {
        config(['pos.mode' => 'master']);

        $store = $this->store();
        $register = Register::create([
            'register_no' => 2,
            'store_id' => $store->id,
            'label' => 'Old counter',
            'current_serial' => 0,
            'status' => 'active',
        ]);

        $contact = $this->contact();

        // A sale from before the column existed: written straight into the
        // table, so no model hook has filled the register.
        $id = DB::table('sales')->insertGetId([
            'invoice_number' => now()->year.'/02/0042',
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'sale_date' => now()->toDateString(),
            'total_amount' => 10,
            'discount' => 0,
            'amount_received' => 10,
            'profit_amount' => 5,
            'status' => 'completed',
            'payment_status' => 'completed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Running the migration again only fills what is missing.
        $migration = require database_path('migrations/2026_12_27_090000_add_register_id_to_sales_table.php');
        $migration->up();

        $this->assertSame($register->id, (int) DB::table('sales')->where('id', $id)->value('register_id'));
    }
}
