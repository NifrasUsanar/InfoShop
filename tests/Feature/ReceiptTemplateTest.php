<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReceiptTemplateTest extends TestCase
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

    public function test_a_receipt_template_is_saved_and_cleaned(): void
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

        $response = $this->actingAs($admin)->postJson('/settings/receipt-template', [
            'template' => [
                'version' => 1,
                'page' => [
                    'width_mm' => 58,
                    'padding_mm' => 4,
                    'font_family' => 'Courier New, monospace',
                    'font_size' => 12,
                ],
                'elements' => [
                    [
                        'id' => 'logo-1',
                        'type' => 'logo',
                        'binding' => 'shop_logo',
                        'style' => [
                            'align' => 'center',
                            'logo_width' => 90,
                            'margin_left' => 5,
                            'margin_right' => 6,
                            'padding_top' => 2,
                            'padding_bottom' => 3,
                            'border_radius' => 4,
                        ],
                    ],
                    [
                        'id' => 'text-1',
                        'type' => 'text',
                        'binding' => 'custom',
                        'text' => 'Thank you',
                        'style' => ['align' => 'center', 'font_weight' => 700],

                    ],
                    [
                        'id' => 'bogus',
                        'type' => 'not_a_block',
                    ],
                ],
            ],
        ]);

        $response->assertOk()->assertJsonPath('status', 'success');
        $response->assertJsonPath('template.page.width_mm', 58);
        $response->assertJsonCount(2, 'template.elements');
        $response->assertJsonPath('template.elements.0.id', 'logo-1');
        $response->assertJsonPath('template.elements.1.text', 'Thank you');

        $saved = DB::table('settings')->where('meta_key', 'receipt_template')->first();
        $this->assertNotNull($saved);

        $decoded = json_decode($saved->meta_value, true);
        $this->assertSame(58, $decoded['page']['width_mm']);
        $this->assertCount(2, $decoded['elements']);
        $this->assertSame(700, (int) $decoded['elements'][1]['style']['font_weight']);
        $this->assertSame(5, (int) $decoded['elements'][0]['style']['margin_left']);
        $this->assertSame(6, (int) $decoded['elements'][0]['style']['margin_right']);
        $this->assertSame(2, (int) $decoded['elements'][0]['style']['padding_top']);
        $this->assertSame(3, (int) $decoded['elements'][0]['style']['padding_bottom']);
        $this->assertSame(4, (int) $decoded['elements'][0]['style']['border_radius']);
    }

    public function test_receipt_template_keeps_its_version_and_savings_binding(): void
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

        $this->actingAs($admin)
            ->postJson('/settings/receipt-template', [
                'template' => [
                    'version' => 2,
                    'page' => ['width_mm' => 80],
                    'elements' => [
                        [
                            'id' => 'savings-message',
                            'type' => 'text',
                            'binding' => 'total_discount_message',
                            'text' => 'You saved Rs. 200.00 on this bill!',
                            'style' => ['align' => 'center'],
                        ],
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('template.version', 2)
            ->assertJsonPath('template.elements.0.binding', 'total_discount_message');
    }

    public function test_a_malformed_receipt_template_is_refused(): void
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

        $this->actingAs($admin)
            ->postJson('/settings/receipt-template', ['template' => 'not json'])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');
    }
}
