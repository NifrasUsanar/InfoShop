<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use App\Notifications\SaleCreated;
use App\Services\SaleReceiptEmailService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SaleReceiptEmailTemplateTest extends TestCase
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

    private function admin(): User
    {
        $store = Store::create([
            'name' => 'Main Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'MS',
            'current_sale_number' => 0,
        ]);

        return User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);
    }

    public function test_sale_receipt_email_template_is_saved_and_cleaned(): void
    {
        $response = $this->actingAs($this->admin())->postJson('/api/email-template/sale-receipt', [
            'template' => [
                'version' => 1,
                'page' => [
                    'width_px' => 640,
                    'padding_px' => 24,
                    'font_family' => 'Arial, sans-serif',
                    'font_size' => 14,
                    'color' => '#111827',
                    'background' => '#f3f4f6',
                    'card_background' => '#ffffff',
                    'card_radius' => 16,
                ],
                'elements' => [
                    [
                        'id' => 'email-heading',
                        'type' => 'heading',
                        'text' => 'Your receipt',
                        'style' => [
                            'align' => 'center',
                            'font_size' => 22,
                            'font_weight' => 700,
                            'margin_left' => 10,
                            'margin_right' => 10,
                            'padding_top' => 4,
                            'border_radius' => 6,
                        ],
                    ],
                    [
                        'id' => 'email-items',
                        'type' => 'items_table',
                        'show_header' => false,
                        'columns' => [
                            ['field' => 'name', 'label' => 'Item', 'width' => '60%', 'align' => 'left'],
                            ['field' => 'total', 'label' => 'Total', 'width' => '40%', 'align' => 'right'],
                        ],
                        'style' => ['font_size' => 12],
                    ],
                    [
                        'id' => 'email-totals',
                        'type' => 'totals',
                        'rows' => ['subtotal' => true, 'total' => true, 'paid' => true],
                        'style' => ['align' => 'right'],
                    ],
                    [
                        'id' => 'bogus',
                        'type' => 'not_a_block',
                    ],
                ],
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('template.page.width_px', 640)
            ->assertJsonPath('template.page.card_radius', 16)
            ->assertJsonCount(3, 'template.elements')
            ->assertJsonPath('template.elements.0.style.margin_left', 10)
            ->assertJsonPath('template.elements.0.style.padding_top', 4)
            ->assertJsonPath('template.elements.0.style.border_radius', 6)
            ->assertJsonPath('template.elements.1.show_header', false)
            ->assertJsonPath('template.elements.2.rows.subtotal', true)
            ->assertJsonPath('template.elements.2.rows.balance', false);

        $this->assertNotNull(DB::table('settings')->where('meta_key', 'sale_receipt_email_template')->first());
    }

    public function test_a_malformed_email_template_is_refused(): void
    {
        $this->actingAs($this->admin())
            ->postJson('/api/email-template/sale-receipt', ['template' => 'not json'])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');
    }

    public function test_default_email_template_renders_inline_css_email_html(): void
    {
        $template = SaleReceiptEmailService::template();
        $settings = [
            'shop_name' => 'Main Store',
            'currency_settings' => json_encode([
                'currency_symbol' => 'Rs.',
                'currency_code' => 'LKR',
                'symbol_position' => 'before',
                'decimal_separator' => '.',
                'thousands_separator' => ',',
                'decimal_places' => '2',
                'negative_format' => 'minus',
                'show_currency_code' => 'no',
            ]),
        ];
        $data = [
            'shop_logo' => null,
            'shop_name' => 'Main Store',
            'shop_address' => '42 Galle Road',
            'shop_contact' => '0112345678',
            'receipt_number' => 'INV-0001',
            'receipt_date' => '01 Jan 2027, 10:30 AM',
            'cashier' => 'Cashier',
            'customer' => 'Walk-in Customer',
            'items' => [
                ['name' => 'Sample Product', 'qty' => 2, 'price' => 450, 'discount' => 0, 'total' => 900],
            ],
            'subtotal' => 900,
            'discount' => 0,
            'total' => 900,
            'paid' => 1000,
            'balance' => -100,
            'change' => 100,
            'receipt_note' => 'Thank you!',
            'receipt_note2' => '',
            'receipt_url' => 'https://example.com/receipt/token',
        ];

        $html = SaleReceiptEmailService::render($template, $data, $settings);

        $this->assertStringContainsString('<!DOCTYPE html>', $html);
        $this->assertStringContainsString('Main Store', $html);
        $this->assertStringContainsString('Sample Product', $html);
        $this->assertStringContainsString('Receipt No: INV-0001', $html);
        $this->assertStringContainsString('https://example.com/receipt/token', $html);
        $this->assertStringContainsString('inline-block', $html);
        $this->assertStringContainsString('background:#f3f4f6', $html);
    }

    public function test_sale_created_notification_uses_the_designed_email_template(): void
    {
        $store = Store::create([
            'name' => 'Main Store',
            'address' => '42 Galle Road',
            'contact_number' => '0112345678',
            'sale_prefix' => 'MS',
            'current_sale_number' => 0,
        ]);
        $admin = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);
        Setting::updateOrCreate(['meta_key' => 'shop_name'], ['meta_value' => 'Main Store']);
        Setting::updateOrCreate(['meta_key' => 'currency_settings'], ['meta_value' => json_encode([
            'currency_symbol' => 'Rs.',
            'currency_code' => 'LKR',
            'symbol_position' => 'before',
            'decimal_separator' => '.',
            'thousands_separator' => ',',
            'decimal_places' => '2',
            'negative_format' => 'minus',
            'show_currency_code' => 'no',
        ])]);
        Setting::updateOrCreate(['meta_key' => 'sale_receipt_note'], ['meta_value' => 'Thank you!']);

        $contact = Contact::create(['name' => 'Walk-in', 'type' => 'customer']);
        $sale = Sale::create([
            'invoice_number' => 'MS-0042',
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'created_by' => $admin->id,
            'sale_date' => '2027-01-01',
            'sale_time' => '10:00:00',
            'total_amount' => 100,
            'discount' => 0,
            'amount_received' => 100,
            'profit_amount' => 0,
            'status' => 'completed',
            'payment_status' => 'completed',
        ]);

        $html = SaleReceiptEmailService::htmlForSale($sale);
        $this->assertNotNull($html);
        $this->assertStringContainsString('MS-0042', $html);
        $this->assertStringContainsString('Main Store', $html);

        $mail = (new SaleCreated($sale))->toMail(new \stdClass());
        $this->assertSame('emails.sale-receipt', $mail->view);
        $this->assertStringContainsString('MS-0042', $mail->viewData['html']);
    }
}
