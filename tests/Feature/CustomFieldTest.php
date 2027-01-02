<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\CustomField;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductStock;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomFieldTest extends TestCase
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

    private function admin(Store $store): User
    {
        return User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);
    }

    private function contact(string $name = 'Walk-in'): Contact
    {
        return Contact::create(['name' => $name, 'type' => 'customer']);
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

    private function createField(array $overrides = []): CustomField
    {
        return CustomField::create(array_merge([
            'entity' => 'product',
            'key' => 'field_'.uniqid(),
            'label' => 'Field',
            'type' => 'text',
            'is_required' => false,
            'is_active' => true,
            'sort_order' => 10,
        ], $overrides));
    }

    public function test_builder_crud_validates_entities_types_and_select_options(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);

        $created = $this->actingAs($admin)->postJson('/custom-fields', [
            'entity' => 'product',
            'label' => 'Warranty Months',
            'type' => 'number',
            'placeholder' => 'e.g. 12',
            'is_required' => true,
            'is_active' => true,
            'sort_order' => 5,
        ]);

        $created->assertCreated();
        $this->assertSame('warranty_months', $created->json('custom_field.key'));
        $this->assertSame('product', $created->json('custom_field.entity'));
        $this->assertTrue($created->json('custom_field.is_required'));

        // Same key in another section is fine.
        $this->actingAs($admin)->postJson('/custom-fields', [
            'entity' => 'customer',
            'label' => 'Customer Tax ID',
            'key' => 'warranty_months',
            'type' => 'text',
        ])->assertCreated();

        // Same key in the same section is rejected.
        $this->actingAs($admin)->postJson('/custom-fields', [
            'entity' => 'product',
            'label' => 'Another Warranty',
            'key' => 'warranty_months',
            'type' => 'text',
        ])->assertStatus(422);

        // Dropdown without options is rejected.
        $this->actingAs($admin)->postJson('/custom-fields', [
            'entity' => 'sale',
            'label' => 'Channel',
            'type' => 'select',
            'options' => [],
        ])->assertStatus(422);

        $this->actingAs($admin)->postJson('/custom-fields', [
            'entity' => 'sale',
            'label' => 'Channel',
            'type' => 'select',
            'options' => ['Store', 'Phone', 'Online'],
            'default_value' => 'Store',
            'is_required' => true,
        ])->assertCreated();

        // Invalid section / type.
        $this->actingAs($admin)->postJson('/custom-fields', [
            'entity' => 'unknown',
            'label' => 'Bad',
            'type' => 'text',
        ])->assertStatus(422);

        $this->actingAs($admin)->postJson('/custom-fields', [
            'entity' => 'sale',
            'label' => 'Bad',
            'type' => 'file',
        ])->assertStatus(422);

        $field = CustomField::where('entity', 'product')->where('key', 'warranty_months')->firstOrFail();

        $updated = $this->actingAs($admin)->putJson("/custom-fields/{$field->id}", [
            'entity' => 'customer', // ignored: entity is fixed
            'key' => 'changed',     // ignored: key is fixed
            'label' => 'Warranty (months)',
            'type' => 'number',
            'is_required' => true,
            'is_active' => false,
            'sort_order' => 2,
        ]);

        $updated->assertOk();
        $field->refresh();
        $this->assertSame('product', $field->entity);
        $this->assertSame('warranty_months', $field->key);
        $this->assertSame('Warranty (months)', $field->label);
        $this->assertFalse($field->is_active);

        $this->actingAs($admin)->deleteJson("/custom-fields/{$field->id}")->assertOk();
        $this->assertNull(CustomField::find($field->id));
    }

    public function test_client_mode_cannot_modify_custom_fields(): void
    {
        config(['pos.mode' => 'client']);

        $store = $this->store();
        $admin = $this->admin($store);

        $this->actingAs($admin)->postJson('/custom-fields', [
            'entity' => 'product',
            'label' => 'Client Field',
            'type' => 'text',
        ])->assertStatus(403);
    }

    public function test_product_store_and_update_save_custom_fields_and_keep_existing_meta_data(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);

        $this->createField([
            'entity' => 'product',
            'key' => 'warranty',
            'label' => 'Warranty months',
            'type' => 'number',
            'is_required' => true,
        ]);
        $this->createField([
            'entity' => 'product',
            'key' => 'color_note',
            'label' => 'Colour note',
            'type' => 'text',
        ]);

        // Required custom field blocks the save.
        $this->actingAs($admin)->postJson('/products', [
            'name' => 'Router',
            'barcode' => 'BC-'.uniqid(),
            'unit' => 'PC',
            'product_type' => 'simple',
            'quantity' => 2,
            'cost' => 5,
            'price' => 10,
            'discount' => 0,
            'discount_percentage' => 0,
            'batch_number' => 'DEFAULT',
            'is_stock_managed' => 1,
            'is_active' => 1,
        ])->assertStatus(422);

        $this->actingAs($admin)->post('/products', [
            'name' => 'Router',
            'barcode' => 'BC-'.uniqid(),
            'unit' => 'PC',
            'product_type' => 'reload',
            'fixed_commission' => 4,
            'quantity' => 2,
            'cost' => 5,
            'price' => 10,
            'discount' => 0,
            'discount_percentage' => 0,
            'batch_number' => 'DEFAULT',
            'is_stock_managed' => 1,
            'is_active' => 1,
            'custom_fields' => [
                'warranty' => 12,
                'color_note' => 'Black',
            ],
        ])->assertRedirect(route('products.index'));

        $product = Product::firstOrFail();
        $this->assertSame(4, (int) ($product->meta_data['fixed_commission'] ?? 0));
        $this->assertEquals(12, $product->meta_data['custom_fields']['warranty']);
        $this->assertSame('Black', $product->meta_data['custom_fields']['color_note']);

        $this->actingAs($admin)->post("/products/{$product->id}", [
            'name' => 'Router',
            'barcode' => $product->barcode,
            'unit' => 'PC',
            'product_type' => 'reload',
            'fixed_commission' => 7,
            'alert_quantity' => 5,
            'is_stock_managed' => 1,
            'is_active' => 1,
            'custom_fields' => [
                'warranty' => 24,
                'color_note' => 'White',
            ],
        ])->assertRedirect(route('products.index'));

        $product->refresh();
        $this->assertSame(7, (int) $product->meta_data['fixed_commission']);
        $this->assertEquals(24, $product->meta_data['custom_fields']['warranty']);
        $this->assertSame('White', $product->meta_data['custom_fields']['color_note']);
    }

    public function test_contact_custom_fields_follow_the_contact_type_and_survive_updates(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);

        $this->createField([
            'entity' => 'customer',
            'key' => 'tax_id',
            'label' => 'Tax ID',
            'type' => 'text',
            'is_required' => true,
        ]);
        $this->createField([
            'entity' => 'vendor',
            'key' => 'payment_terms',
            'label' => 'Payment terms',
            'type' => 'select',
            'options' => ['Cash', '30 days'],
        ]);
        // A customer-only required field must not block a vendor.
        $this->createField([
            'entity' => 'vendor',
            'key' => 'vendor_code',
            'label' => 'Vendor code',
            'type' => 'text',
        ]);

        // The walk-in customer (id 1) is hidden from the customer list.
        $this->contact('Walk-in');

        $this->actingAs($admin)->postJson('/contact', [
            'name' => 'Customer One',
            'type' => 'customer',
        ])->assertStatus(422);

        $created = $this->actingAs($admin)->postJson('/contact', [
            'name' => 'Customer One',
            'type' => 'customer',
            'custom_fields' => ['tax_id' => 'VAT-100'],
        ]);

        $created->assertCreated();
        $contact = Contact::where('name', 'Customer One')->firstOrFail();
        $this->assertSame('VAT-100', $contact->meta_data['custom_fields']['tax_id']);

        $this->actingAs($admin)->postJson("/contact/{$contact->id}", [
            'name' => 'Customer One',
            'type' => 'customer',
            'custom_fields' => ['tax_id' => 'VAT-200'],
        ])->assertOk();

        $contact->refresh();
        $this->assertSame('VAT-200', $contact->meta_data['custom_fields']['tax_id']);

        // Vendor uses the vendor fields instead.
        $this->actingAs($admin)->postJson('/contact', [
            'name' => 'Supplier One',
            'type' => 'vendor',
            'custom_fields' => [
                'payment_terms' => '30 days',
                'vendor_code' => 'SUP-1',
            ],
        ])->assertCreated();

        $vendor = Contact::where('type', 'vendor')->firstOrFail();
        $this->assertSame('30 days', $vendor->meta_data['custom_fields']['payment_terms']);
        $this->assertSame('SUP-1', $vendor->meta_data['custom_fields']['vendor_code']);

        // The list query sends the meta data so the edit dialog can fill it.
        $page = $this->actingAs($admin)->get('/customers')->viewData('page');
        $first = $page['props']['contacts']['data'][0] ?? null;
        $this->assertNotNull($first);
        $this->assertSame('VAT-200', $first['meta_data']['custom_fields']['tax_id']);
    }

    public function test_sale_checkout_validates_and_saves_custom_fields(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);
        $contact = $this->contact();
        [$product, $batch] = $this->productWithStock($store);

        $this->createField([
            'entity' => 'sale',
            'key' => 'delivery_note',
            'label' => 'Delivery note',
            'type' => 'text',
            'is_required' => true,
        ]);
        $this->createField([
            'entity' => 'sale',
            'key' => 'installment',
            'label' => 'Instalment',
            'type' => 'checkbox',
        ]);

        $base = [
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'sale_date' => now()->toDateString(),
            'sale_time' => '10:00:00',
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
            'charges' => [],
        ];

        $this->actingAs($admin)->postJson(route('pos.checkout'), $base)->assertStatus(422);
        $this->assertSame(0, Sale::count());

        // Nested JSON object from the API / backend form.
        $this->actingAs($admin)->postJson(route('pos.checkout'), array_merge($base, [
            'custom_fields' => [
                'delivery_note' => 'Leave at the gate',
                'installment' => '1',
            ],
        ]))->assertStatus(201);

        $sale = Sale::firstOrFail();
        $this->assertSame('Leave at the gate', $sale->meta_data['custom_fields']['delivery_note']);
        $this->assertTrue($sale->meta_data['custom_fields']['installment']);

        // Flat bracket keys from a JSON form are accepted too.
        $this->actingAs($admin)->postJson(route('pos.checkout'), array_merge($base, [
            'custom_fields[delivery_note]' => 'Second sale',
            'custom_fields[installment]' => '0',
        ]))->assertStatus(201);

        $second = Sale::orderByDesc('id')->firstOrFail();
        $this->assertSame('Second sale', $second->meta_data['custom_fields']['delivery_note']);
        $this->assertFalse($second->meta_data['custom_fields']['installment']);
    }

    public function test_purchase_expense_and_employee_forms_save_custom_fields(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);
        $vendor = Contact::create(['name' => 'Supplier', 'type' => 'vendor']);

        $this->createField([
            'entity' => 'purchase',
            'key' => 'grn_no',
            'label' => 'GRN number',
            'type' => 'text',
            'is_required' => true,
        ]);
        $this->createField([
            'entity' => 'expense',
            'key' => 'receipt_no',
            'label' => 'Receipt number',
            'type' => 'text',
        ]);
        $this->createField([
            'entity' => 'employee',
            'key' => 'cnic',
            'label' => 'CNIC',
            'type' => 'text',
        ]);

        $product = Product::create([
            'name' => 'Stapler',
            'sku' => 'SKU-'.uniqid(),
            'unit' => 'pcs',
            'is_stock_managed' => 1,
        ]);
        $batch = ProductBatch::create([
            'product_id' => $product->id,
            'batch_number' => 'DEFAULT',
            'cost' => 280,
            'price' => 450,
        ]);

        $purchasePayload = [
            'store_id' => $store->id,
            'contact_id' => $vendor->id,
            'purchase_date' => '2027-01-02',
            'reference_no' => 'PO-1',
            'discount' => 0,
            'net_total' => 560,
            'cartItems' => [[
                'id' => $product->id,
                'batch_id' => $batch->id,
                'batch_number' => $batch->batch_number,
                'name' => $product->name,
                'product_type' => 'simple',
                'status' => 'existing',
                'quantity' => 2,
                'cost' => 280,
                'price' => 450,
            ]],
            'payments' => [],
        ];

        $this->actingAs($admin)->postJson('/purchase/store', $purchasePayload)->assertStatus(422);

        $this->actingAs($admin)->postJson('/purchase/store', array_merge($purchasePayload, [
            'custom_fields' => ['grn_no' => 'GRN-55'],
        ]))->assertStatus(201);

        $purchase = Purchase::firstOrFail();
        $this->assertSame('GRN-55', $purchase->meta_data['custom_fields']['grn_no']);

        $this->actingAs($admin)->postJson('/expense', [
            'description' => 'Cleaning',
            'amount' => 150,
            'expense_date' => '2027-01-02',
            'store_id' => $store->id,
            'source' => 'drawer',
            'custom_fields' => ['receipt_no' => 'RCP-9'],
        ])->assertOk();

        $expense = Expense::firstOrFail();
        $this->assertSame('RCP-9', $expense->meta_data['custom_fields']['receipt_no']);

        $this->actingAs($admin)->postJson('/employee', [
            'name' => 'Sam',
            'contact_number' => '0700000000',
            'address' => 'Somewhere',
            'joined_at' => '2027-01-02',
            'salary' => 30000,
            'salary_frequency' => 'Monthly',
            'role' => 'Cashier',
            'status' => 'Active',
            'gender' => 'Male',
            'store_id' => $store->id,
            'custom_fields' => ['cnic' => '12345-6789012-3'],
        ])->assertOk();

        $employee = Employee::firstOrFail();
        $this->assertSame('12345-6789012-3', $employee->meta_data['custom_fields']['cnic']);

        $this->actingAs($admin)->postJson("/employee/{$employee->id}", [
            'name' => 'Sam',
            'contact_number' => '0700000000',
            'address' => 'Somewhere',
            'joined_at' => '2027-01-02',
            'salary' => 32000,
            'salary_frequency' => 'Monthly',
            'role' => 'Cashier',
            'status' => 'Active',
            'gender' => 'Male',
            'store_id' => $store->id,
            'custom_fields' => ['cnic' => '99999-0000000-9'],
        ])->assertOk();

        $employee->refresh();
        $this->assertSame('99999-0000000-9', $employee->meta_data['custom_fields']['cnic']);
    }
}
