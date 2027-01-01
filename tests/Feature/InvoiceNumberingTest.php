<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductStock;
use App\Models\Register;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use App\Services\InvoiceNumberService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InvoiceNumberingTest extends TestCase
{
    use RefreshDatabase;

    public function createApplication()
    {
        $app = require __DIR__.'/../../bootstrap/app.php';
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

    private function makeStore(string $prefix = 'MS'): Store
    {
        return Store::create([
            'name' => 'Main Store',
            'address' => '42 Galle Road',
            'contact_number' => '0112345678',
            'sale_prefix' => $prefix,
            'current_sale_number' => 0,
        ]);
    }

    private function admin(Store $store): User
    {
        return User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);
    }

    private function createSale(Store $store, string $date = '2027-01-02'): Sale
    {
        $contact = Contact::create(['name' => 'Walk-in', 'type' => 'customer']);

        return Sale::create([
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'sale_date' => $date,
            'sale_time' => '10:00:00',
            'total_amount' => 100,
            'discount' => 0,
            'amount_received' => 100,
            'profit_amount' => 0,
            'status' => 'completed',
            'payment_status' => 'completed',
        ]);
    }

    public function test_default_invoice_number_format_continues_to_work(): void
    {
        $store = $this->makeStore();
        $sale = $this->createSale($store, '2027-03-09');

        $this->assertSame('2027/01/0001', $sale->invoice_number);
        $this->assertSame(1, (int) $sale->register->current_serial);
    }

    public function test_admin_can_save_custom_invoice_format_and_it_is_used_for_new_sales(): void
    {
        $store = $this->makeStore('MS');
        $admin = $this->admin($store);

        $response = $this->actingAs($admin)->postJson('/settings-update', [
            'setting_type' => 'invoice_numbering',
            'invoice_number_format' => 'INV-{year}{month}{day}-{store}-{register}-{serial}',
            'invoice_serial_padding' => 5,
        ]);

        $response->assertOk()
            ->assertJsonPath('message', 'Setting has been updated successfully!');

        $saved = json_decode(
            DB::table('settings')->where('meta_key', 'invoice_number_settings')->value('meta_value'),
            true
        );

        $this->assertSame('INV-{year}{month}{day}-{store}-{register}-{serial}', $saved['format']);
        $this->assertSame(5, $saved['serial_padding']);

        $first = $this->createSale($store, '2027-01-02');
        $this->assertSame('INV-20270102-MS-01-00001', $first->invoice_number);

        $second = $this->createSale($store, '2027-01-02');
        $this->assertSame('INV-20270102-MS-01-00002', $second->invoice_number);
        $this->assertSame($first->register_id, $second->register_id);
    }

    public function test_default_slash_format_with_custom_padding_works(): void
    {
        $store = $this->makeStore('MS');

        InvoiceNumberService::saveSettings('{year}/{register}/{serial}', 3);

        $sale = $this->createSale($store, '2027-12-31');
        $this->assertSame('2027/01/001', $sale->invoice_number);
    }

    public function test_invalid_invoice_formats_are_rejected(): void
    {
        $store = $this->makeStore();
        $admin = $this->admin($store);

        $missingSerial = $this->actingAs($admin)->postJson('/settings-update', [
            'setting_type' => 'invoice_numbering',
            'invoice_number_format' => 'INV-{year}-{register}',
            'invoice_serial_padding' => 4,
        ]);
        $missingSerial->assertStatus(422)
            ->assertJsonPath('errors.invoice_number_format.0', 'The format must include the {serial} token.');

        $duplicateSerial = $this->actingAs($admin)->postJson('/settings-update', [
            'setting_type' => 'invoice_numbering',
            'invoice_number_format' => '{year}-{serial}-{serial}',
            'invoice_serial_padding' => 4,
        ]);
        $duplicateSerial->assertStatus(422)
            ->assertJsonPath('errors.invoice_number_format.0', 'Use the {serial} token only once.');

        $unknownToken = $this->actingAs($admin)->postJson('/settings-update', [
            'setting_type' => 'invoice_numbering',
            'invoice_number_format' => '{year}-{branch}-{serial}',
            'invoice_serial_padding' => 4,
        ]);
        $unknownToken->assertStatus(422)
            ->assertJsonPath('errors.invoice_number_format.0', 'Unknown token {branch}.');

        $this->assertNull(Setting::where('meta_key', 'invoice_number_settings')->first());
    }

    public function test_custom_invoice_numbers_can_be_parsed_and_advance_the_register_serial(): void
    {
        $store = $this->makeStore('MS');
        $register = Register::defaultFor($store->id);

        InvoiceNumberService::saveSettings('INV-{year}{month}{day}-{store}-{register}-{serial}', 5);

        $this->assertSame(
            42,
            InvoiceNumberService::serialFromInvoiceNumber('INV-20270102-MS-01-00042')
        );
        $this->assertSame(
            '01',
            InvoiceNumberService::registerCodeFromInvoiceNumber('INV-20270102-MS-01-00042')
        );

        $resolved = Register::fromInvoiceNumber('INV-20270102-MS-01-00042');
        $this->assertNotNull($resolved);
        $this->assertSame($register->id, $resolved->id);

        $register->advancePast('INV-20270102-MS-01-00042');

        $this->assertSame(42, (int) $register->fresh()->current_serial);
    }

    public function test_legacy_invoice_numbers_still_parse_after_format_change(): void
    {
        $store = $this->makeStore('MS');
        $register = Register::defaultFor($store->id);

        InvoiceNumberService::saveSettings('INV-{year}-{serial}', 4);

        $this->assertSame(42, Register::serialFromInvoiceNumber('2026/01/0042'));

        $legacyResolved = Register::fromInvoiceNumber('2026/01/0042');
        $this->assertNotNull($legacyResolved);
        $this->assertSame($register->id, $legacyResolved->id);
    }

    public function test_settings_index_exposes_invoice_number_settings(): void
    {
        $store = $this->makeStore();
        $admin = $this->admin($store);

        Setting::updateOrCreate(['meta_key' => 'shop_logo'], ['meta_value' => '']);
        InvoiceNumberService::saveSettings('{year}-{serial}', 6);

        $response = $this->actingAs($admin)->get('/settings');

        $response->assertOk();
        $page = $response->viewData('page');
        $settings = $page['props']['settings'] ?? [];

        $this->assertArrayHasKey('invoice_number_settings', $settings);
        $this->assertStringContainsString('{year}-{serial}', $settings['invoice_number_settings']);
    }

    public function test_master_accepts_a_custom_invoice_number_pushed_from_a_counter_and_advances_its_register(): void
    {
        config(['pos.mode' => 'master']);

        $store = $this->makeStore('TS');
        $contact = Contact::create(['name' => 'Walk-in', 'type' => 'customer']);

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
            'quantity' => 10,
        ]);

        InvoiceNumberService::saveSettings('INV-{year}-{store}-{register}-{serial}', 5);

        $clientId = (string) \Illuminate\Support\Str::uuid();
        $register = Register::createForTill($store, 'Counter 3', $clientId, 'C3');
        $invoice = 'INV-2027-TS-C3-00007';

        $owner = $this->admin($store);
        $token = $owner->createToken('till-'.$clientId);
        $token->accessToken->forceFill(['client_id' => $clientId])->save();

        $payload = [
            'store_id' => $store->id,
            'sales' => [[
                'sync_id' => 'pushed-custom-invoice-1',
                'invoice_number' => $invoice,
                'contact_id' => $contact->id,
                'sale_date' => '2027-01-02',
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

        $sale = Sale::where('sync_id', 'pushed-custom-invoice-1')->firstOrFail();

        $this->assertSame($invoice, $sale->invoice_number);
        $this->assertSame($register->id, (int) $sale->register_id);
        $this->assertSame(7, (int) $register->fresh()->current_serial);
    }
}
