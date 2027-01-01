<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class QuotationPrintTest extends TestCase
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

    private function createQuotation(): array
    {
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

        $contact = Contact::create(['name' => 'Alice Traders', 'type' => 'customer']);
        $product = Product::create(['name' => 'Widget', 'unit' => 'PC']);
        $now = now()->format('Y-m-d H:i:s');

        $quotationId = DB::table('quotations')->insertGetId([
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'quotation_number' => 'QTN0001',
            'quotation_date' => '2026-12-30',
            'expiry_date' => '2027-01-10',
            'subtotal' => 100,
            'discount' => 0,
            'total' => 100,
            'profit' => 0,
            'created_by' => $admin->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('quotation_items')->insert([
            'quotation_id' => $quotationId,
            'product_id' => $product->id,
            'price' => 100,
            'quantity' => 1,
            'total' => 100,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return [$admin, $quotationId];
    }

    public function test_quotation_view_falls_back_to_default_template_when_setting_is_missing(): void
    {
        [$admin, $quotationId] = $this->createQuotation();

        Setting::updateOrCreate(['meta_key' => 'shop_name'], ['meta_value' => 'Main Store']);
        Setting::updateOrCreate(['meta_key' => 'shop_logo'], ['meta_value' => 'storage/uploads/logo.png']);
        Setting::where('meta_key', 'quotation-template')->delete();

        $response = $this->actingAs($admin)->get("/quotations/{$quotationId}");
        $response->assertOk();

        $page = $response->viewData('page');
        $props = $page['props'];

        $this->assertSame('Quotation/QuotationView', $page['component']);
        $this->assertStringContainsString('{{shop_name}}', $props['template']);
        $this->assertStringContainsString('{{#quotation.quotation_items}}', $props['template']);
        $this->assertSame('Main Store', $props['shop_name']);
        $this->assertStringContainsString('storage/uploads/logo.png', $props['shop_logo']);
        $this->assertCount(1, $props['quotation']['quotation_items']);
    }

    public function test_quotation_view_uses_saved_template_when_present(): void
    {
        [$admin, $quotationId] = $this->createQuotation();

        Setting::updateOrCreate(
            ['meta_key' => 'quotation-template'],
            ['meta_value' => '<p>Custom {{quotation.quotation_number}}</p>']
        );

        $response = $this->actingAs($admin)->get("/quotations/{$quotationId}");
        $response->assertOk();

        $props = $response->viewData('page')['props'];

        $this->assertSame('<p>Custom {{quotation.quotation_number}}</p>', $props['template']);
    }
}
