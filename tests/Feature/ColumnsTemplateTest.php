<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use App\Services\SaleReceiptEmailService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ColumnsTemplateTest extends TestCase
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

    private function columnsPayload(): array
    {
        return [
            'id' => 'columns-1',
            'type' => 'columns',
            'style' => [
                'column_count' => 3,
                'column_gap' => 14,
                'stack_on_mobile' => true,
                'margin_top' => 4,
            ],
            'columns' => [
                [
                    [
                        'id' => 'child-a',
                        'type' => 'text',
                        'text' => 'Column one',
                        'style' => ['align' => 'left'],
                    ],
                ],
                [
                    [
                        'id' => 'child-b',
                        'type' => 'text',
                        'text' => 'Column two',
                        'style' => ['align' => 'center'],
                    ],
                ],
                [
                    [
                        'id' => 'child-c',
                        'type' => 'text',
                        'text' => 'Column three',
                        'style' => ['align' => 'right'],
                    ],
                    [
                        'id' => 'nested-columns',
                        'type' => 'columns',
                        'style' => ['column_count' => 2],
                        'columns' => [[], []],
                    ],
                ],
            ],
        ];
    }

    public function test_columns_are_saved_for_receipt_templates(): void
    {
        $response = $this->actingAs($this->admin())->postJson('/settings/receipt-template', [
            'template' => [
                'version' => 1,
                'page' => ['width_mm' => 80],
                'elements' => [$this->columnsPayload()],
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('template.elements.0.type', 'columns')
            ->assertJsonPath('template.elements.0.style.column_count', 3)
            ->assertJsonPath('template.elements.0.style.column_gap', 14)
            ->assertJsonPath('template.elements.0.style.stack_on_mobile', true)
            ->assertJsonCount(3, 'template.elements.0.columns')
            ->assertJsonPath('template.elements.0.columns.0.0.text', 'Column one')
            ->assertJsonCount(1, 'template.elements.0.columns.2')
            ->assertJsonPath('template.elements.0.columns.2.0.text', 'Column three');
    }

    public function test_columns_are_saved_for_barcode_templates(): void
    {
        $payload = $this->columnsPayload();
        $payload['columns'][0][0]['type'] = 'product_name';

        $response = $this->actingAs($this->admin())->postJson('/api/barcode-template/designer', [
            'template' => [
                'version' => 1,
                'page' => ['width_mm' => 50],
                'elements' => [$payload],
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('template.elements.0.type', 'columns')
            ->assertJsonPath('template.elements.0.style.column_count', 3)
            ->assertJsonCount(3, 'template.elements.0.columns');
    }

    public function test_columns_are_saved_and_rendered_for_email_templates(): void
    {
        $admin = $this->admin();
        $payload = $this->columnsPayload();
        $payload['columns'][0][0]['type'] = 'heading';

        $response = $this->actingAs($admin)->postJson('/api/email-template/sale-receipt', [
            'template' => [
                'version' => 1,
                'page' => ['width_px' => 600],
                'elements' => [$payload],
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('template.elements.0.type', 'columns')
            ->assertJsonPath('template.elements.0.style.column_count', 3)
            ->assertJsonCount(3, 'template.elements.0.columns');

        $saved = DB::table('settings')->where('meta_key', 'sale_receipt_email_template')->first();
        $template = json_decode($saved->meta_value, true);
        $html = SaleReceiptEmailService::render($template, [
            'shop_name' => 'Main Store',
            'receipt_number' => 'MS-1',
            'items' => [],
        ], ['currency_settings' => '{}']);

        $this->assertStringContainsString('email-columns', $html);
        $this->assertStringContainsString('Column one', $html);
        $this->assertStringContainsString('Column three', $html);
    }

    public function test_advanced_element_styles_are_saved_and_rendered(): void
    {
        $admin = $this->admin();
        $advancedStyle = [
            'width' => 260,
            'max_width' => 400,
            'min_height' => 48,
            'opacity' => 85,
            'box_shadow_enabled' => true,
            'box_shadow_x' => 2,
            'box_shadow_y' => 4,
            'box_shadow_blur' => 12,
            'box_shadow_spread' => 1,
            'box_shadow_color' => '#112233',
            'background' => '#ffffff',
            'background_image' => 'https://example.com/pattern.png',
            'background_size' => 'contain',
            'background_position' => 'top right',
            'border_style' => 'solid',
            'border_width' => 2,
            'border_color' => '#445566',
            'border_radius' => 8,
            'margin_top' => 10,
            'padding_left' => 6,
        ];
        $template = [
            'version' => 1,
            'page' => ['width_px' => 600],
            'elements' => [[
                'id' => 'heading-advanced',
                'type' => 'heading',
                'text' => 'Styled heading',
                'style' => $advancedStyle,
            ]],
        ];

        $response = $this->actingAs($admin)->postJson('/api/email-template/sale-receipt', [
            'template' => $template,
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('template.elements.0.style.width', 260)
            ->assertJsonPath('template.elements.0.style.max_width', 400)
            ->assertJsonPath('template.elements.0.style.min_height', 48)
            ->assertJsonPath('template.elements.0.style.opacity', 85)
            ->assertJsonPath('template.elements.0.style.box_shadow_enabled', true)
            ->assertJsonPath('template.elements.0.style.box_shadow_blur', 12)
            ->assertJsonPath('template.elements.0.style.box_shadow_color', '#112233')
            ->assertJsonPath('template.elements.0.style.background_image', 'https://example.com/pattern.png')
            ->assertJsonPath('template.elements.0.style.background_size', 'contain')
            ->assertJsonPath('template.elements.0.style.background_position', 'top right');

        $saved = DB::table('settings')->where('meta_key', 'sale_receipt_email_template')->first();
        $savedTemplate = json_decode($saved->meta_value, true);
        $html = SaleReceiptEmailService::render($savedTemplate, [
            'shop_name' => 'Main Store',
            'receipt_number' => 'MS-2',
            'items' => [],
        ], ['currency_settings' => '{}']);

        $this->assertStringContainsString('width:260px', $html);
        $this->assertStringContainsString('box-shadow:2px 4px 12px 1px #112233', $html);
        $this->assertStringContainsString('background-image:url(', $html);
        $this->assertStringContainsString('opacity:0.85', $html);
        $this->assertStringContainsString('Styled heading', $html);

        // The same advanced keys are preserved for receipt and barcode templates.
        $receiptResponse = $this->actingAs($admin)->postJson('/settings/receipt-template', [
            'template' => [
                'version' => 1,
                'page' => ['width_mm' => 80],
                'elements' => [[
                    'id' => 'text-advanced',
                    'type' => 'text',
                    'text' => 'Styled receipt',
                    'style' => $advancedStyle,
                ]],
            ],
        ]);
        $receiptResponse->assertOk()
            ->assertJsonPath('template.elements.0.style.box_shadow_enabled', true)
            ->assertJsonPath('template.elements.0.style.background_image', 'https://example.com/pattern.png');

        $barcodeResponse = $this->actingAs($admin)->postJson('/api/barcode-template/designer', [
            'template' => [
                'version' => 1,
                'page' => ['width_mm' => 50],
                'elements' => [[
                    'id' => 'text-advanced',
                    'type' => 'text',
                    'text' => 'Styled label',
                    'style' => $advancedStyle,
                ]],
            ],
        ]);
        $barcodeResponse->assertOk()
            ->assertJsonPath('template.elements.0.style.box_shadow_enabled', true)
            ->assertJsonPath('template.elements.0.style.background_image', 'https://example.com/pattern.png');
    }

    public function test_style_tab_typography_table_totals_and_column_options_are_saved_and_rendered(): void
    {
        $admin = $this->admin();
        $template = [
            'version' => 1,
            'page' => ['width_px' => 600],
            'elements' => [
                [
                    'id' => 'heading-style',
                    'type' => 'heading',
                    'text' => 'Styled heading',
                    'style' => [
                        'italic' => true,
                        'text_decoration' => 'underline',
                        'text_transform' => 'lowercase',
                        'font_weight' => 800,
                    ],
                ],
                [
                    'id' => 'table-style',
                    'type' => 'items_table',
                    'show_header' => true,
                    'columns' => [
                        ['field' => 'name', 'label' => 'Item', 'width' => '60%', 'align' => 'left'],
                        ['field' => 'total', 'label' => 'Total', 'width' => '40%', 'align' => 'right'],
                    ],
                    'style' => [
                        'cell_padding' => 9,
                        'table_header_background' => '#112233',
                        'table_header_color' => '#ffffff',
                        'table_row_border_color' => '#445566',
                        'table_row_border_width' => 2,
                        'table_striped' => true,
                        'table_stripe_color' => '#f0f1f2',
                    ],
                ],
                [
                    'id' => 'totals-style',
                    'type' => 'totals',
                    'rows' => ['subtotal' => true, 'total' => true],
                    'style' => [
                        'total_row_background' => '#ffeeaa',
                        'total_row_color' => '#221100',
                        'total_row_bold' => false,
                    ],
                ],
                [
                    'id' => 'columns-style',
                    'type' => 'columns',
                    'style' => ['column_count' => 2, 'column_valign' => 'middle'],
                    'columns' => [[], []],
                ],
            ],
        ];

        $response = $this->actingAs($admin)->postJson('/api/email-template/sale-receipt', [
            'template' => $template,
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('template.elements.0.style.italic', true)
            ->assertJsonPath('template.elements.0.style.text_decoration', 'underline')
            ->assertJsonPath('template.elements.0.style.text_transform', 'lowercase')
            ->assertJsonPath('template.elements.1.style.cell_padding', 9)
            ->assertJsonPath('template.elements.1.style.table_header_background', '#112233')
            ->assertJsonPath('template.elements.1.style.table_row_border_width', 2)
            ->assertJsonPath('template.elements.1.style.table_striped', true)
            ->assertJsonPath('template.elements.1.style.table_stripe_color', '#f0f1f2')
            ->assertJsonPath('template.elements.2.style.total_row_background', '#ffeeaa')
            ->assertJsonPath('template.elements.2.style.total_row_bold', false)
            ->assertJsonPath('template.elements.3.style.column_valign', 'middle');

        $saved = DB::table('settings')->where('meta_key', 'sale_receipt_email_template')->first();
        $savedTemplate = json_decode($saved->meta_value, true);
        $html = SaleReceiptEmailService::render($savedTemplate, [
            'shop_name' => 'Main Store',
            'receipt_number' => 'MS-3',
            'items' => [
                ['name' => 'Widget', 'qty' => 1, 'price' => 10, 'total' => 10],
                ['name' => 'Gadget', 'qty' => 2, 'price' => 5, 'total' => 10],
            ],
            'subtotal' => 20,
            'total' => 20,
        ], ['currency_settings' => '{}']);

        $this->assertStringContainsString('font-style:italic', $html);
        $this->assertStringContainsString('text-decoration:underline', $html);
        $this->assertStringContainsString('text-transform:lowercase', $html);
        $this->assertStringContainsString('background:#112233', $html);
        $this->assertStringContainsString('color:#ffffff', $html);
        $this->assertStringContainsString('border-bottom:2px solid #445566', $html);
        $this->assertStringContainsString('background:#f0f1f2', $html);
        $this->assertStringContainsString('background:#ffeeaa', $html);
        $this->assertStringContainsString('vertical-align:middle', $html);

        $receiptResponse = $this->actingAs($admin)->postJson('/settings/receipt-template', [
            'template' => [
                'version' => 1,
                'page' => ['width_mm' => 80],
                'elements' => [[
                    'id' => 'text-style',
                    'type' => 'text',
                    'text' => 'Styled',
                    'style' => [
                        'italic' => true,
                        'text_decoration' => 'line-through',
                        'text_transform' => 'capitalize',
                    ],
                ]],
            ],
        ]);
        $receiptResponse->assertOk()
            ->assertJsonPath('template.elements.0.style.italic', true)
            ->assertJsonPath('template.elements.0.style.text_decoration', 'line-through')
            ->assertJsonPath('template.elements.0.style.text_transform', 'capitalize');

        $barcodeResponse = $this->actingAs($admin)->postJson('/api/barcode-template/designer', [
            'template' => [
                'version' => 1,
                'page' => ['width_mm' => 50],
                'elements' => [[
                    'id' => 'text-style',
                    'type' => 'text',
                    'text' => 'Styled',
                    'style' => [
                        'italic' => true,
                        'text_decoration' => 'underline',
                        'text_transform' => 'uppercase',
                    ],
                ]],
            ],
        ]);
        $barcodeResponse->assertOk()
            ->assertJsonPath('template.elements.0.style.italic', true)
            ->assertJsonPath('template.elements.0.style.text_decoration', 'underline')
            ->assertJsonPath('template.elements.0.style.text_transform', 'uppercase');
    }

    public function test_custom_labels_are_saved_and_rendered(): void
    {
        $admin = $this->admin();
        $template = [
            'version' => 1,
            'page' => ['width_px' => 600],
            'elements' => [
                [
                    'id' => 'receipt-number',
                    'type' => 'receipt_number',
                    'label' => 'Bill No:',
                ],
                [
                    'id' => 'receipt-date',
                    'type' => 'receipt_date',
                    'label' => 'Issued on:',
                ],
                [
                    'id' => 'cashier',
                    'type' => 'cashier',
                    'label' => 'Served by:',
                ],
                [
                    'id' => 'customer',
                    'type' => 'customer',
                    'label' => 'Client:',
                ],
                [
                    'id' => 'table',
                    'type' => 'items_table',
                    'show_header' => true,
                    'columns' => [
                        ['field' => 'name', 'label' => 'Description', 'width' => '60%', 'align' => 'left'],
                        ['field' => 'total', 'label' => 'Amount', 'width' => '40%', 'align' => 'right'],
                    ],
                ],
                [
                    'id' => 'totals',
                    'type' => 'totals',
                    'rows' => ['subtotal' => true, 'total' => true],
                    'labels' => [
                        'subtotal' => 'Net',
                        'total' => 'Grand Total',
                    ],
                ],
            ],
        ];

        $response = $this->actingAs($admin)->postJson('/api/email-template/sale-receipt', [
            'template' => $template,
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('template.elements.0.label', 'Bill No:')
            ->assertJsonPath('template.elements.1.label', 'Issued on:')
            ->assertJsonPath('template.elements.2.label', 'Served by:')
            ->assertJsonPath('template.elements.3.label', 'Client:')
            ->assertJsonPath('template.elements.4.columns.0.label', 'Description')
            ->assertJsonPath('template.elements.4.columns.1.label', 'Amount')
            ->assertJsonPath('template.elements.5.labels.subtotal', 'Net')
            ->assertJsonPath('template.elements.5.labels.total', 'Grand Total');

        $saved = DB::table('settings')->where('meta_key', 'sale_receipt_email_template')->first();
        $savedTemplate = json_decode($saved->meta_value, true);
        $html = SaleReceiptEmailService::render($savedTemplate, [
            'shop_name' => 'Main Store',
            'receipt_number' => 'MS-4',
            'receipt_date' => '01 Jan 2027',
            'cashier' => 'Alex',
            'customer' => 'Sam',
            'items' => [
                ['name' => 'Widget', 'qty' => 1, 'price' => 10, 'total' => 10],
            ],
            'subtotal' => 10,
            'total' => 10,
        ], ['currency_settings' => '{}']);

        $this->assertStringContainsString('Bill No: MS-4', $html);
        $this->assertStringContainsString('Issued on: 01 Jan 2027', $html);
        $this->assertStringContainsString('Served by: Alex', $html);
        $this->assertStringContainsString('Client: Sam', $html);
        $this->assertStringContainsString('Description', $html);
        $this->assertStringContainsString('Amount', $html);
        $this->assertStringContainsString('Net', $html);
        $this->assertStringContainsString('Grand Total', $html);

        $receiptResponse = $this->actingAs($admin)->postJson('/settings/receipt-template', [
            'template' => [
                'version' => 1,
                'page' => ['width_mm' => 80],
                'elements' => [
                    [
                        'id' => 'number',
                        'type' => 'receipt_number',
                        'label' => 'Invoice Number:',
                        'style' => [],
                    ],
                    [
                        'id' => 'totals',
                        'type' => 'totals',
                        'rows' => ['total' => true],
                        'labels' => ['total' => 'Amount Due'],
                        'style' => [],
                    ],
                    [
                        'id' => 'meta',
                        'type' => 'meta',
                        'labels' => ['receipt_number' => 'Bill:', 'receipt_date' => 'When:'],
                        'style' => [],
                    ],
                ],
            ],
        ]);
        $receiptResponse->assertOk()
            ->assertJsonPath('template.elements.0.label', 'Invoice Number:')
            ->assertJsonPath('template.elements.1.labels.total', 'Amount Due')
            ->assertJsonPath('template.elements.2.labels.receipt_number', 'Bill:')
            ->assertJsonPath('template.elements.2.labels.receipt_date', 'When:');

        $barcodeResponse = $this->actingAs($admin)->postJson('/api/barcode-template/designer', [
            'template' => [
                'version' => 1,
                'page' => ['width_mm' => 50],
                'elements' => [[
                    'id' => 'name',
                    'type' => 'product_name',
                    'label' => 'Item:',
                    'style' => [],
                ]],
            ],
        ]);
        $barcodeResponse->assertOk()
            ->assertJsonPath('template.elements.0.label', 'Item:');
    }
}
