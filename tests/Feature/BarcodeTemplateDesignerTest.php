<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BarcodeTemplateDesignerTest extends TestCase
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

    public function test_a_barcode_label_template_is_saved_and_cleaned(): void
    {
        $response = $this->actingAs($this->admin())->postJson('/api/barcode-template/designer', [
            'template' => [
                'version' => 1,
                'page' => [
                    'width_mm' => 50,
                    'padding_mm' => 2,
                    'font_family' => 'Arial, sans-serif',
                    'font_size' => 11,
                ],
                'elements' => [
                    [
                        'id' => 'barcode-1',
                        'type' => 'barcode',
                        'style' => [
                            'align' => 'center',
                            'barcode_format' => 'CODE39',
                            'barcode_width' => 2,
                            'barcode_height' => 40,
                            'barcode_show_value' => false,
                            'margin_left' => 4,
                            'padding_top' => 3,
                            'border_radius' => 5,
                        ],
                    ],
                    [
                        'id' => 'product-1',
                        'type' => 'product_name',
                        'style' => [
                            'font_weight' => 700,
                            'padding_right' => 2,
                            'margin_bottom' => 3,
                        ],
                    ],
                    [
                        'id' => 'invalid-type',
                        'type' => 'shop_logo',
                    ],
                ],
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('template.page.width_mm', 50)
            ->assertJsonCount(2, 'template.elements')
            ->assertJsonPath('template.elements.0.style.barcode_format', 'CODE39')
            ->assertJsonPath('template.elements.0.style.barcode_show_value', false)
            ->assertJsonPath('template.elements.0.style.margin_left', 4)
            ->assertJsonPath('template.elements.0.style.padding_top', 3)
            ->assertJsonPath('template.elements.0.style.border_radius', 5);

        $saved = DB::table('settings')->where('meta_key', 'barcode_template_json')->first();
        $this->assertNotNull($saved);
        $decoded = json_decode($saved->meta_value, true);
        $this->assertSame(50, $decoded['page']['width_mm']);
        $this->assertCount(2, $decoded['elements']);
        $this->assertSame(700, (int) $decoded['elements'][1]['style']['font_weight']);
    }

    public function test_barcode_api_returns_both_legacy_and_designer_templates(): void
    {
        DB::table('settings')->insert([
            [
                'meta_key' => 'barcode_template',
                'meta_value' => '<div class="legacy">{{product_name}}</div>',
            ],
            [
                'meta_key' => 'barcode_template_json',
                'meta_value' => json_encode([
                    'version' => 1,
                    'page' => ['width_mm' => 40],
                    'elements' => [
                        ['id' => 'b1', 'type' => 'barcode', 'style' => []],
                    ],
                ]),
            ],
        ]);

        $this->actingAs($this->admin())
            ->getJson('/api/barcode-template')
            ->assertOk()
            ->assertJsonPath('template', '<div class="legacy">{{product_name}}</div>')
            ->assertJsonPath('designer_template.page.width_mm', 40)
            ->assertJsonPath('designer_template.elements.0.type', 'barcode');
    }

    public function test_a_malformed_barcode_designer_template_is_refused(): void
    {
        $this->actingAs($this->admin())
            ->postJson('/api/barcode-template/designer', ['template' => 'not json'])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');
    }
}
