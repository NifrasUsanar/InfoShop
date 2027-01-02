<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\Setting;
use App\Models\UnitType;
use App\Services\InvoiceNumberService;
use Illuminate\Support\Facades\File;

class SettingController extends Controller
{
    public function index()
    {
        $imageUrl = '';
        $imageUrl = config('app.public_path_prefix');

        $settings = Setting::all();
        $settingArray = $settings->pluck('meta_value', 'meta_key')->all();
        $settingArray['shop_logo'] = $imageUrl . $settingArray['shop_logo'];
        $settingArray['tinymce'] = asset('tinymce/tinymce.min.js');
        // Render the 'Settings' component with data
        return Inertia::render('Settings/Settings', [
            'settings' => $settingArray,
            'unitTypes' => UnitType::ordered()->get(),
            'pageLabel' => 'Settings',
        ]);
    }

    public function quoteTemplate()
    {
        $imageUrl = '';
        $imageUrl = config('app.public_path_prefix');
        $id = 2;

        $settings = Setting::all();
        $settingArray = $settings->pluck('meta_value', 'meta_key')->all();
        $settingArray['shop_logo'] = $imageUrl . $settingArray['shop_logo'];
        $sale = \App\Models\Sale::select(
            'sales.id',
            'contact_id',            // Customer ID
            'sale_date',              // Sale date
            'total_amount',           // Total amount (Total amount after discount [net_total - discount])
            'discount',                // Discount
            'amount_received',         // Amount received
            'profit_amount',          // Profit amount
            'status',                  // Sale status
            'stores.address',
            'contacts.name', // Customer name from contacts
            'sales.created_by',
            'invoice_number',
            'stores.sale_prefix',
            'stores.contact_number',
            'sales.created_at'
        )
            ->leftJoin('contacts', 'sales.contact_id', '=', 'contacts.id') // Join with contacts table using customer_id
            ->join('stores', 'sales.store_id', '=', 'stores.id')
            ->where('sales.id', $id)
            ->first();

        $user = \App\Models\User::find($sale->created_by);

        $salesItems = \App\Models\SaleItem::select(
            'sale_items.quantity',
            'sale_items.unit_price',
            'sale_items.discount',
            'products.name',
        )
            ->leftJoin('products', 'sale_items.product_id', '=', 'products.id') // Join with contacts table using customer_id
            ->where('sale_items.sale_id', $id)
            ->get();

        $templateName = 'quote-template.html'; // or get this from the request
        $templatePath = storage_path("app/public/templates/{$templateName}");
        $content = File::exists($templatePath) ? File::get($templatePath) : '';

        // $templatePath = resource_path('views/templates/quote-template.html');
        // $content = File::exists($templatePath) ? File::get($templatePath) : '';

        return Inertia::render('Settings/QuoteTemplate', [
            'pageLabel' => 'Quote Template',
            'template' => $content,
            'sale' => $sale,
            'salesItems' => $salesItems,
            'settings' => $settingArray,
            'user_name' => $user->name,
            'template_name' => $templateName,
        ]);
    }

    public function receiptTemplate()
    {
        $imageUrl = '';
        $imageUrl = config('app.public_path_prefix');
        $id = 2;

        $settings = Setting::all();
        $settingArray = $settings->pluck('meta_value', 'meta_key')->all();
        $settingArray['shop_logo'] = $imageUrl . $settingArray['shop_logo'];
        $sale = \App\Models\Sale::select(
            'sales.id',
            'contact_id',            // Customer ID
            'sale_date',              // Sale date
            'total_amount',           // Total amount (Total amount after discount [net_total - discount])
            'discount',                // Discount
            'amount_received',         // Amount received
            'profit_amount',          // Profit amount
            'status',                  // Sale status
            'stores.address',
            'contacts.name', // Customer name from contacts
            'sales.created_by',
            'invoice_number',
            'stores.sale_prefix',
            'stores.contact_number',
            'sales.created_at'
        )
            ->leftJoin('contacts', 'sales.contact_id', '=', 'contacts.id') // Join with contacts table using customer_id
            ->join('stores', 'sales.store_id', '=', 'stores.id')
            ->where('sales.id', $id)
            ->first();

        $user = \App\Models\User::find($sale->created_by);

        $salesItems = \App\Models\SaleItem::select(
            'sale_items.quantity',
            'sale_items.unit_price',
            'sale_items.discount',
            'products.name',
        )
            ->leftJoin('products', 'sale_items.product_id', '=', 'products.id') // Join with contacts table using customer_id
            ->where('sale_items.sale_id', $id)
            ->get();

        $templateName = 'receipt-template.html'; // or get this from the request
        $templatePath = storage_path("app/public/templates/{$templateName}");
        $content = File::exists($templatePath) ? File::get($templatePath) : '';

        // $templatePath = resource_path('views/templates/quote-template.html');
        // $content = File::exists($templatePath) ? File::get($templatePath) : '';

        return Inertia::render('Settings/QuoteTemplate', [
            'pageLabel' => 'Receipt Template',
            'template' => $content,
            'sale' => $sale,
            'salesItems' => $salesItems,
            'settings' => $settingArray,
            'user_name' => $user->name,
            'template_name' => $templateName,
        ]);
    }

    public function barcodeTemplate()
    {
        $imageUrl = '';
        $imageUrl = config('app.public_path_prefix');

        $settings = Setting::whereIn('meta_key', [
            'show_barcode_store',
            'show_barcode_product_price',
            'show_barcode_product_name',
            'barcode_settings',
            'shop_logo',
        ])->get();
        $settingArray = $settings->pluck('meta_value', 'meta_key')->all();
        $settingArray['shop_logo'] = $imageUrl . $settingArray['shop_logo'];

        $templateName = 'barcode-template.html'; // or get this from the request
        $templatePath = storage_path("app/public/templates/{$templateName}");
        $content = File::exists($templatePath) ? File::get($templatePath) : '';

        $product = [
            'name' => 'ABC Product - XML',       // Product name
            'barcode' => '8718719850268',    // Product barcode
            'price' => 1000           // Price from the product batch
        ];

        // $templatePath = resource_path('views/templates/quote-template.html');
        // $content = File::exists($templatePath) ? File::get($templatePath) : '';

        return Inertia::render('Settings/BarcodeTemplate', [
            'pageLabel' => 'Barcode Template',
            'template' => $content,
            'barcode_settings' => $settingArray,
            'product' => $product,
            'template_name' => $templateName,
        ]);
    }

    public function customCSS()
    {
        $templatePath = public_path('css/custom.css');
        $content = File::exists($templatePath) ? File::get($templatePath) : '';

        // $templatePath = resource_path('views/templates/quote-template.html');
        // $content = File::exists($templatePath) ? File::get($templatePath) : '';

        return Inertia::render('Settings/CustomCSS', [
            'pageLabel' => 'Custom CSS',
            'customCSS' => $content,
        ]);
    }

    public function updateCustomCSS(Request $request)
    {
        $validated = $request->validate([
            'template' => 'required|string',
        ]);

        $filePath = public_path('css/custom.css');
        file_put_contents($filePath, $request->template);

        return response()->json(['message' => 'Template updated successfully!'], 200);
    }
    public function updateTemplate(Request $request)
    {
        $validated = $request->validate([
            'template' => 'required|string',
            'template_name' => 'required'
        ]);

        //$templateName = 'quote-template.html'; // or get this from the request
        $templateName = $request->template_name;
        $templatePath = storage_path("app/public/templates/{$templateName}");
        // $templatePath = storage_path('views/templates/quote-template.html');
        File::put($templatePath, $validated['template']);

        return response()->json(['message' => 'Template updated successfully!'], 200);
    }

    public function update(Request $request)
    {
        $setting_type = $request->setting_type;
        $settingsData = $request->only(['sale_receipt_note', 'shop_name', 'sale_print_padding_right', 'sale_print_padding_left', 'sale_print_font', 'show_barcode_store', 'show_barcode_product_price', 'show_barcode_product_name', 'show_receipt_shop_name', 'sale_receipt_second_note', 'auto_open_print_dialog',]);

        if ($setting_type == 'shop_information') {
            $request->validate([
                'shop_name' => 'required|string',
                'shop_logo' => 'image|mimes:jpeg,png,jpg,gif|max:2048',
            ]);
        }
        else if ($setting_type == 'currency')
        {
            $currencySettings = [
                'currency_symbol' => $request->input('currency_symbol'),
                'currency_code' => $request->input('currency_code'),
                'symbol_position' => $request->input('symbol_position'),
                'decimal_separator' => $request->input('decimal_separator'),
                'thousands_separator' => $request->input('thousands_separator'),
                'decimal_places' => $request->input('decimal_places'),
                'negative_format' => $request->input('negative_format'),
                'show_currency_code' => $request->input('show_currency_code'),
            ];
            $settingsData['currency_settings'] = json_encode($currencySettings);
        }
        else if ($setting_type == "receipt")
        {
            // Keep receipt values sane no matter what the form sent: padding
            // is a pixel value between 0 and 40, and the shop-name toggle is 1/0.
            $settingsData['sale_print_padding_left'] = max(0, min(40, (int) $request->input('sale_print_padding_left', 0)));
            $settingsData['sale_print_padding_right'] = max(0, min(40, (int) $request->input('sale_print_padding_right', 0)));
            $settingsData['show_receipt_shop_name'] = ((int) $request->input('show_receipt_shop_name', 1)) === 1 ? 1 : 0;
            $settingsData['sale_receipt_note'] = (string) $request->input('sale_receipt_note', '');
            $settingsData['sale_receipt_second_note'] = (string) $request->input('sale_receipt_second_note', '');
        }
        else if ($setting_type == "barcode") 
        {
            $settingsData['show_barcode_store'] = $request->has('show_barcode_store') ? 'on' : 'off';
            $settingsData['show_barcode_product_price'] = $request->has('show_barcode_product_price') ? 'on' : 'off';
            $settingsData['show_barcode_product_name'] = $request->has('show_barcode_product_name') ? 'on' : 'off';

            // Add barcode settings JSON string to settingsData if it exists
            if ($request->has('barcodeSettings')) {
                $settingsData['barcode_settings'] = $request->input('barcodeSettings');
            }
        }
        else if ($setting_type == 'invoice_numbering')
        {
            $format = trim((string) $request->input('invoice_number_format', InvoiceNumberService::DEFAULT_FORMAT));
            $padding = (int) $request->input('invoice_serial_padding', InvoiceNumberService::DEFAULT_PADDING);
            $error = InvoiceNumberService::validationError($format);

            if ($error !== null) {
                return response()->json([
                    'message' => $error,
                    'errors' => ['invoice_number_format' => [$error]],
                ], 422);
            }

            $settingsData['invoice_number_settings'] = json_encode([
                'format' => $format,
                'serial_padding' => max(1, min(10, $padding ?: InvoiceNumberService::DEFAULT_PADDING)),
            ]);
        }
        else if ($setting_type == 'misc_settings') {
            $miscSettings = [
                'optimize_image_size' => $request->input('optimize_image_size'),
                'optimize_image_width' => $request->input('optimize_image_width'),
                'cheque_alert' => $request->input('cheque_alert'),
                'product_alert' => $request->input('product_alert'),
                'cart_first_focus' => $request->input('cart_first_focus') ?: 'quantity',
                'enable_unit_discount' => $request->input('enable_unit_discount') ?: 'yes',
                'enable_flat_item_discount' => $request->input('enable_flat_item_discount') ?: 'no',
                // Free quantity on a cart line (e.g. "buy 2 get 1 free").
                // Off by default so existing shops see no change.
                'enable_free_quantity' => $request->input('enable_free_quantity') ?: 'no',
            ];
            $settingsData['misc_settings'] = json_encode($miscSettings);
        } 
        else if ($setting_type == 'modules') 
        {
            $settingsData['modules'] = $request->input('modules');
        } 
        else if ($setting_type == 'mail_settings') 
        {
            $miscSettings['mail_host'] = $request->input('mail_host');
            $miscSettings['mail_port'] = $request->input('mail_port');
            $miscSettings['mail_username'] = $request->input('mail_username');
            $miscSettings['mail_password'] = $request->input('mail_password');
            $miscSettings['mail_encryption'] = $request->input('mail_encryption');
            $miscSettings['mail_from_address'] = $request->input('mail_from_address');
            $miscSettings['mail_from_name'] = $request->input('mail_from_name');
            $miscSettings['admin_email'] = $request->input('admin_email');
            $settingsData['mail_settings'] = json_encode($miscSettings);
        }
        else if ($setting_type == 'telegram_settings')
        {
            $miscSettings['token'] = $request->input('token');
            $miscSettings['chat_id'] = $request->input('chat_id');
            $settingsData['telegram_settings'] = json_encode($miscSettings);
        }
        else if ($setting_type == 'loyalty_points_settings')
        {
            $loyaltyPointsSettings = [
                'amount_per_point' => $request->input('amount_per_point'), // 50 Rs = 1 point
                'max_points_per_purchase' => $request->input('max_points_per_purchase'), // Max points per purchase
                'points_expiration_days' => $request->input('points_expiration_days'), // Days before points expire
                'min_points_for_redeem' => $request->input('min_points_for_redeem'), // Min points for redemption
            ];
            $settingsData['loyalty_points_settings'] = json_encode($loyaltyPointsSettings);
        }

        foreach ($settingsData as $metaKey => $metaValue) {
            if ($metaValue !== null) { // Ensure the value is not null before updating
                Setting::updateOrCreate(
                    ['meta_key' => $metaKey],
                    ['meta_value' => $metaValue]
                );
            }
        }

        // Handle image upload if a file is present
        if ($request->hasFile('shop_logo')) {
            $image = $request->file('shop_logo');

            // Retrieve the current shop logo path from the database
            $currentImage = Setting::where('meta_key', 'shop_logo')->first();

            if ($currentImage) {
                $currentImagePath = public_path($currentImage->meta_value);

                // Check if the file exists and delete it
                if (file_exists($currentImagePath)) {
                    unlink($currentImagePath);
                }
            }

            $folderPath = 'uploads/' . date('Y') . '/' . date('m');
            $imageUrl = $image->store($folderPath, 'public');

            // Update the 'shop_logo' setting in the database with the image path
            Setting::updateOrCreate(
                ['meta_key' => 'shop_logo'],
                ['meta_value' => 'storage/' . $imageUrl]
            );
        }

        // Handle image upload if a file is present for app_icon
        if ($request->hasFile('app_icon')) {
            $image = $request->file('app_icon');

            // Retrieve the current shop logo path from the database
            $currentImage = Setting::where('meta_key', 'app_icon')->first();

            if ($currentImage) {
                $currentImagePath = public_path($currentImage->meta_value);

                // Check if the file exists and delete it
                if (file_exists($currentImagePath)) {
                    unlink($currentImagePath);
                }
            }

            $folderPath = 'uploads/' . date('Y') . '/' . date('m');
            $imageUrl = $image->store($folderPath, 'public');

            // Update the 'app_icon' setting in the database with the image path
            Setting::updateOrCreate(
                ['meta_key' => 'app_icon'],
                ['meta_value' => 'storage/' . $imageUrl]
            );
        }

        return response()->json(['message' => 'Setting has been updated successfully!'], 200);
    }

    /**
     * Save the structured receipt template designed in Settings > Receipt.
     */
    public function saveReceiptTemplate(Request $request)
    {
        $template = $request->input('template');

        if (is_string($template)) {
            $template = json_decode($template, true);
        }

        if (! is_array($template)) {
            return response()->json([
                'status' => 'error',
                'message' => 'The receipt template is not valid JSON.',
            ], 422);
        }

        $template = $this->cleanReceiptTemplate($template);

        Setting::updateOrCreate(
            ['meta_key' => 'receipt_template'],
            ['meta_value' => json_encode($template)]
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Receipt template saved.',
            'template' => $template,
        ]);
    }

    /**
     * Keep the stored receipt template to the block schema the renderer knows.
     */
    private function cleanReceiptTemplate(array $template, bool $allowColumns = true): array
    {
        $allowedTypes = [
            'logo', 'shop_name', 'shop_info', 'meta', 'receipt_number',
            'receipt_date', 'cashier', 'customer', 'items_table', 'totals',
            'charges', 'payments', 'barcode', 'divider', 'spacer', 'text', 'box',
        ];
        if ($allowColumns) {
            $allowedTypes[] = 'columns';
        }

        $allowedStyleKeys = [
            'align', 'font_family', 'font_size', 'font_weight', 'color',
            'line_height', 'letter_spacing', 'margin_top', 'margin_right',
            'margin_bottom', 'margin_left', 'padding', 'padding_top',
            'padding_right', 'padding_bottom', 'padding_left', 'uppercase',
            'logo_width', 'logo_height', 'line_style', 'line_width', 'height',
            'border_style', 'border_width', 'border_color', 'border_radius',
            'background', 'cell_padding', 'barcode_width', 'barcode_height',
            'barcode_font_size', 'barcode_format', 'barcode_show_value',
            'column_count', 'column_gap', 'stack_on_mobile',
            'width', 'max_width', 'min_height', 'opacity',
            'box_shadow_enabled', 'box_shadow_x', 'box_shadow_y',
            'box_shadow_blur', 'box_shadow_spread', 'box_shadow_color',
            'background_image', 'background_size', 'background_position',
            'italic', 'text_decoration', 'text_transform',
            'table_header_background', 'table_header_color',
            'table_row_border_color', 'table_row_border_width',
            'table_striped', 'table_stripe_color',
            'total_row_background', 'total_row_color', 'total_row_bold',
            'column_valign',
        ];

        $aligns = ['left', 'center', 'right'];
        $lineStyles = ['solid', 'dashed', 'dotted', 'none'];
        $columnFields = ['name', 'qty', 'price', 'discount', 'total'];

        $page = is_array($template['page'] ?? null) ? $template['page'] : [];
        $width = (float) ($page['width_mm'] ?? 80);

        $cleanPage = [
            'width_mm' => (int) round($width) === 58 ? 58 : 80,
            'padding_mm' => max(0, min(20, (float) ($page['padding_mm'] ?? 4))),
            'font_family' => substr(trim((string) ($page['font_family'] ?? 'Arial, sans-serif')), 0, 100) ?: 'Arial, sans-serif',
            'font_size' => max(8, min(30, (float) ($page['font_size'] ?? 12))),
            'color' => substr(trim((string) ($page['color'] ?? '#000000')), 0, 30) ?: '#000000',
            'background' => substr(trim((string) ($page['background'] ?? '#ffffff')), 0, 30) ?: '#ffffff',
        ];

        $cleanElements = [];

        foreach ((array) ($template['elements'] ?? []) as $element) {
            if (! is_array($element)) {
                continue;
            }

            $type = (string) ($element['type'] ?? '');

            if (! in_array($type, $allowedTypes, true)) {
                continue;
            }

            $clean = [
                'id' => substr((string) ($element['id'] ?? uniqid($type.'-')), 0, 80),
                'type' => $type,
                'style' => [],
            ];

            if (isset($element['binding'])) {
                $clean['binding'] = substr((string) $element['binding'], 0, 60);
            }

            if (isset($element['text'])) {
                $clean['text'] = substr((string) $element['text'], 0, 2000);
            }

            if (isset($element['label'])) {
                $clean['label'] = substr((string) $element['label'], 0, 120);
            }

            if (isset($element['labels']) && is_array($element['labels'])) {
                $labels = [];
                foreach ($element['labels'] as $labelKey => $labelValue) {
                    if (is_string($labelKey) && preg_match('/^[a-z0-9_]{1,40}$/', $labelKey) && count($labels) < 20) {
                        $labels[$labelKey] = substr((string) $labelValue, 0, 120);
                    }
                }
                $clean['labels'] = $labels;
            }

            if (isset($element['show_header'])) {
                $clean['show_header'] = (bool) $element['show_header'];
            }

            $style = is_array($element['style'] ?? null) ? $element['style'] : [];

            foreach ($allowedStyleKeys as $key) {
                if (! array_key_exists($key, $style)) {
                    continue;
                }

                $value = $style[$key];

                if (in_array($key, ['align'], true)) {
                    $value = in_array($value, $aligns, true) ? $value : 'left';
                } elseif (in_array($key, ['line_style', 'border_style'], true)) {
                    $value = in_array($value, $lineStyles, true) ? $value : 'solid';
                } elseif (in_array($key, ['uppercase', 'barcode_show_value', 'stack_on_mobile', 'box_shadow_enabled', 'italic', 'table_striped', 'total_row_bold'], true)) {
                    $value = (bool) $value;
                } elseif ($key === 'text_decoration') {
                    $value = in_array($value, ['none', 'underline', 'line-through'], true) ? $value : 'none';
                } elseif ($key === 'text_transform') {
                    $value = in_array($value, ['none', 'uppercase', 'lowercase', 'capitalize'], true) ? $value : 'none';
                } elseif ($key === 'column_valign') {
                    $value = in_array($value, ['top', 'middle', 'bottom'], true) ? $value : 'top';
                } elseif ($key === 'table_row_border_width') {
                    $value = max(0, min(10, (float) $value));
                } elseif (in_array($key, ['width', 'max_width', 'min_height'], true)) {
                    $value = max(0, min(2000, (float) $value));
                } elseif ($key === 'opacity') {
                    $value = max(0, min(100, (float) $value));
                } elseif (in_array($key, ['box_shadow_x', 'box_shadow_y', 'box_shadow_spread'], true)) {
                    $value = max(-200, min(200, (float) $value));
                } elseif ($key === 'box_shadow_blur') {
                    $value = max(0, min(200, (float) $value));
                } elseif ($key === 'background_size') {
                    $value = in_array($value, ['cover', 'contain', 'auto'], true) ? $value : 'cover';
                } elseif ($key === 'background_position') {
                    $value = in_array($value, ['center', 'top', 'bottom', 'left', 'right', 'top left', 'top right', 'bottom left', 'bottom right'], true) ? $value : 'center';
                } elseif ($key === 'background_image') {
                    $value = substr(trim((string) $value), 0, 500);
                } elseif ($key === 'barcode_format') {
                    $value = in_array($value, ['CODE128', 'EAN13', 'CODE39', 'UPC'], true)
                        ? $value
                        : 'CODE128';
                } elseif ($key === 'column_count') {
                    $value = (int) $value === 3 ? 3 : 2;
                } elseif ($key === 'column_gap') {
                    $value = max(0, min(100, (float) $value));
                } elseif ($key === 'font_weight') {
                    $value = max(100, min(900, (int) round((float) $value)));
                } elseif (in_array($key, ['font_family', 'color', 'border_color', 'background', 'box_shadow_color', 'table_header_background', 'table_header_color', 'table_row_border_color', 'table_stripe_color', 'total_row_background', 'total_row_color'], true)) {
                    $value = substr(trim((string) $value), 0, 100);
                } elseif ($value === '' || $value === null) {
                    $value = null;
                } else {
                    $value = max(-200, min(500, (float) $value));
                }

                $clean['style'][$key] = $value;
            }

            if ($type === 'items_table') {
                $clean['layout'] = ($element['layout'] ?? 'legacy') === 'single' ? 'single' : 'legacy';
                $columns = [];
                foreach ((array) ($element['columns'] ?? []) as $column) {
                    if (! is_array($column) || ! in_array($column['field'] ?? '', $columnFields, true)) {
                        continue;
                    }

                    $columns[] = [
                        'field' => $column['field'],
                        'label' => substr((string) ($column['label'] ?? $column['field']), 0, 60),
                        'width' => substr((string) ($column['width'] ?? '20%'), 0, 20),
                        'align' => in_array($column['align'] ?? 'left', $aligns, true) ? $column['align'] : 'left',
                    ];
                }
                $clean['columns'] = $columns;
            }

            if (in_array($type, ['totals', 'payments'], true)) {
                $allowedRows = $type === 'totals'
                    ? ['subtotal', 'discount', 'total']
                    : ['paid', 'balance', 'change'];
                $rows = [];
                foreach ($allowedRows as $row) {
                    $rows[$row] = (bool) ($element['rows'][$row] ?? false);
                }
                $clean['rows'] = $rows;
            }

            if ($type === 'columns') {
                $count = ((int) ($clean['style']['column_count'] ?? 2)) === 3 ? 3 : 2;
                $clean['style']['column_count'] = $count;
                $cells = [];
                foreach (array_slice((array) ($element['columns'] ?? []), 0, 3) as $cell) {
                    $cell = is_array($cell) ? $cell : [];
                    $cleanedCell = $this->cleanReceiptTemplate(['elements' => $cell], false);
                    $cells[] = $cleanedCell['elements'];
                }
                while (count($cells) < $count) {
                    $cells[] = [];
                }
                $clean['columns'] = array_slice($cells, 0, $count);
            }

            $cleanElements[] = $clean;
        }

        return [
            'version' => max(1, min(99, (int) ($template['version'] ?? 1))),
            'page' => $cleanPage,
            'elements' => $cleanElements,
        ];
    }

    /**
     * Save the structured barcode label template designed in Settings > Barcode.
     */
    public function saveBarcodeDesignerTemplate(Request $request)
    {
        $template = $request->input('template');

        if (is_string($template)) {
            $template = json_decode($template, true);
        }

        if (! is_array($template)) {
            return response()->json([
                'status' => 'error',
                'message' => 'The barcode template is not valid JSON.',
            ], 422);
        }

        $template = $this->cleanBarcodeTemplate($template);

        Setting::updateOrCreate(
            ['meta_key' => 'barcode_template_json'],
            ['meta_value' => json_encode($template)]
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Barcode label saved.',
            'template' => $template,
        ]);
    }

    /**
     * Keep the stored barcode label template to the block schema the renderer knows.
     */
    private function cleanBarcodeTemplate(array $template, bool $allowColumns = true): array
    {
        $allowedTypes = [
            'barcode', 'product_name', 'price', 'store_name', 'barcode_code',
            'date', 'divider', 'spacer', 'text', 'box',
        ];
        if ($allowColumns) {
            $allowedTypes[] = 'columns';
        }

        $allowedStyleKeys = [
            'align', 'font_family', 'font_size', 'font_weight', 'color',
            'line_height', 'letter_spacing', 'margin_top', 'margin_right',
            'margin_bottom', 'margin_left', 'padding', 'padding_top',
            'padding_right', 'padding_bottom', 'padding_left', 'uppercase',
            'line_style', 'line_width', 'height', 'border_style',
            'border_width', 'border_color', 'border_radius', 'background',
            'barcode_width', 'barcode_height', 'barcode_font_size',
            'barcode_format', 'barcode_show_value',
            'column_count', 'column_gap', 'stack_on_mobile',
            'width', 'max_width', 'min_height', 'opacity',
            'box_shadow_enabled', 'box_shadow_x', 'box_shadow_y',
            'box_shadow_blur', 'box_shadow_spread', 'box_shadow_color',
            'background_image', 'background_size', 'background_position',
            'italic', 'text_decoration', 'text_transform',
            'table_header_background', 'table_header_color',
            'table_row_border_color', 'table_row_border_width',
            'table_striped', 'table_stripe_color',
            'total_row_background', 'total_row_color', 'total_row_bold',
            'column_valign',
        ];

        $aligns = ['left', 'center', 'right'];
        $lineStyles = ['solid', 'dashed', 'dotted', 'none'];
        $barcodeFormats = ['CODE128', 'EAN13', 'CODE39', 'UPC'];

        $page = is_array($template['page'] ?? null) ? $template['page'] : [];

        $cleanPage = [
            'width_mm' => max(20, min(120, (int) round((float) ($page['width_mm'] ?? 40)))),
            'padding_mm' => max(0, min(20, (float) ($page['padding_mm'] ?? 2))),
            'font_family' => substr(trim((string) ($page['font_family'] ?? 'Arial, sans-serif')), 0, 100) ?: 'Arial, sans-serif',
            'font_size' => max(8, min(30, (float) ($page['font_size'] ?? 11))),
            'color' => substr(trim((string) ($page['color'] ?? '#000000')), 0, 30) ?: '#000000',
            'background' => substr(trim((string) ($page['background'] ?? '#ffffff')), 0, 30) ?: '#ffffff',
        ];

        $cleanElements = [];

        foreach ((array) ($template['elements'] ?? []) as $element) {
            if (! is_array($element)) {
                continue;
            }

            $type = (string) ($element['type'] ?? '');

            if (! in_array($type, $allowedTypes, true)) {
                continue;
            }

            $clean = [
                'id' => substr((string) ($element['id'] ?? uniqid($type.'-')), 0, 80),
                'type' => $type,
                'style' => [],
            ];

            if (isset($element['binding'])) {
                $clean['binding'] = substr((string) $element['binding'], 0, 60);
            }

            if (isset($element['text'])) {
                $clean['text'] = substr((string) $element['text'], 0, 2000);
            }

            if (isset($element['label'])) {
                $clean['label'] = substr((string) $element['label'], 0, 120);
            }

            if (isset($element['labels']) && is_array($element['labels'])) {
                $labels = [];
                foreach ($element['labels'] as $labelKey => $labelValue) {
                    if (is_string($labelKey) && preg_match('/^[a-z0-9_]{1,40}$/', $labelKey) && count($labels) < 20) {
                        $labels[$labelKey] = substr((string) $labelValue, 0, 120);
                    }
                }
                $clean['labels'] = $labels;
            }

            $style = is_array($element['style'] ?? null) ? $element['style'] : [];

            foreach ($allowedStyleKeys as $key) {
                if (! array_key_exists($key, $style)) {
                    continue;
                }

                $value = $style[$key];

                if (in_array($key, ['align'], true)) {
                    $value = in_array($value, $aligns, true) ? $value : 'left';
                } elseif (in_array($key, ['line_style', 'border_style'], true)) {
                    $value = in_array($value, $lineStyles, true) ? $value : 'solid';
                } elseif (in_array($key, ['uppercase', 'barcode_show_value', 'stack_on_mobile', 'box_shadow_enabled', 'italic', 'table_striped', 'total_row_bold'], true)) {
                    $value = (bool) $value;
                } elseif ($key === 'text_decoration') {
                    $value = in_array($value, ['none', 'underline', 'line-through'], true) ? $value : 'none';
                } elseif ($key === 'text_transform') {
                    $value = in_array($value, ['none', 'uppercase', 'lowercase', 'capitalize'], true) ? $value : 'none';
                } elseif ($key === 'column_valign') {
                    $value = in_array($value, ['top', 'middle', 'bottom'], true) ? $value : 'top';
                } elseif ($key === 'table_row_border_width') {
                    $value = max(0, min(10, (float) $value));
                } elseif (in_array($key, ['width', 'max_width', 'min_height'], true)) {
                    $value = max(0, min(2000, (float) $value));
                } elseif ($key === 'opacity') {
                    $value = max(0, min(100, (float) $value));
                } elseif (in_array($key, ['box_shadow_x', 'box_shadow_y', 'box_shadow_spread'], true)) {
                    $value = max(-200, min(200, (float) $value));
                } elseif ($key === 'box_shadow_blur') {
                    $value = max(0, min(200, (float) $value));
                } elseif ($key === 'background_size') {
                    $value = in_array($value, ['cover', 'contain', 'auto'], true) ? $value : 'cover';
                } elseif ($key === 'background_position') {
                    $value = in_array($value, ['center', 'top', 'bottom', 'left', 'right', 'top left', 'top right', 'bottom left', 'bottom right'], true) ? $value : 'center';
                } elseif ($key === 'background_image') {
                    $value = substr(trim((string) $value), 0, 500);
                } elseif ($key === 'barcode_format') {
                    $value = in_array($value, $barcodeFormats, true) ? $value : 'CODE128';
                } elseif ($key === 'column_count') {
                    $value = (int) $value === 3 ? 3 : 2;
                } elseif ($key === 'column_gap') {
                    $value = max(0, min(100, (float) $value));
                } elseif ($key === 'font_weight') {
                    $value = max(100, min(900, (int) round((float) $value)));
                } elseif (in_array($key, ['font_family', 'color', 'border_color', 'background', 'box_shadow_color', 'table_header_background', 'table_header_color', 'table_row_border_color', 'table_stripe_color', 'total_row_background', 'total_row_color'], true)) {
                    $value = substr(trim((string) $value), 0, 100);
                } elseif ($value === '' || $value === null) {
                    $value = null;
                } else {
                    $value = max(-200, min(500, (float) $value));
                }

                $clean['style'][$key] = $value;
            }

            if ($type === 'columns') {
                $count = ((int) ($clean['style']['column_count'] ?? 2)) === 3 ? 3 : 2;
                $clean['style']['column_count'] = $count;
                $cells = [];
                foreach (array_slice((array) ($element['columns'] ?? []), 0, 3) as $cell) {
                    $cell = is_array($cell) ? $cell : [];
                    $cleanedCell = $this->cleanBarcodeTemplate(['elements' => $cell], false);
                    $cells[] = $cleanedCell['elements'];
                }
                while (count($cells) < $count) {
                    $cells[] = [];
                }
                $clean['columns'] = array_slice($cells, 0, $count);
            }

            $cleanElements[] = $clean;
        }

        return [
            'version' => 1,
            'page' => $cleanPage,
            'elements' => $cleanElements,
        ];
    }

    /**
     * Save the structured sale receipt email template designed in Settings > Email.
     */
    public function saveSaleReceiptEmailTemplate(Request $request)
    {
        $template = $request->input('template');

        if (is_string($template)) {
            $template = json_decode($template, true);
        }

        if (! is_array($template)) {
            return response()->json([
                'status' => 'error',
                'message' => 'The email template is not valid JSON.',
            ], 422);
        }

        $template = $this->cleanEmailTemplate($template);

        Setting::updateOrCreate(
            ['meta_key' => 'sale_receipt_email_template'],
            ['meta_value' => json_encode($template)]
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Sale receipt email saved.',
            'template' => $template,
        ]);
    }

    /**
     * Keep the stored email template to the block schema the renderer knows.
     */
    private function cleanEmailTemplate(array $template, bool $allowColumns = true): array
    {
        $allowedTypes = [
            'logo', 'shop_name', 'shop_info', 'receipt_number', 'receipt_date',
            'cashier', 'customer', 'heading', 'text', 'button',
            'items_table', 'totals', 'divider', 'spacer',
        ];
        if ($allowColumns) {
            $allowedTypes[] = 'columns';
        }

        $allowedStyleKeys = [
            'align', 'font_family', 'font_size', 'font_weight', 'color',
            'line_height', 'letter_spacing', 'margin_top', 'margin_right',
            'margin_bottom', 'margin_left', 'padding', 'padding_top',
            'padding_right', 'padding_bottom', 'padding_left', 'uppercase',
            'line_style', 'line_width', 'height', 'border_style',
            'border_width', 'border_color', 'border_radius', 'background',
            'logo_width', 'cell_padding',
            'column_count', 'column_gap', 'stack_on_mobile',
            'width', 'max_width', 'min_height', 'opacity',
            'box_shadow_enabled', 'box_shadow_x', 'box_shadow_y',
            'box_shadow_blur', 'box_shadow_spread', 'box_shadow_color',
            'background_image', 'background_size', 'background_position',
            'italic', 'text_decoration', 'text_transform',
            'table_header_background', 'table_header_color',
            'table_row_border_color', 'table_row_border_width',
            'table_striped', 'table_stripe_color',
            'total_row_background', 'total_row_color', 'total_row_bold',
            'column_valign',
        ];

        $aligns = ['left', 'center', 'right'];
        $lineStyles = ['solid', 'dashed', 'dotted', 'none'];
        $columnFields = ['name', 'qty', 'price', 'discount', 'total'];
        $rowKeys = ['subtotal', 'discount', 'total', 'paid', 'balance', 'change'];

        $page = is_array($template['page'] ?? null) ? $template['page'] : [];
        $cleanPage = [
            'width_px' => max(480, min(720, (int) round((float) ($page['width_px'] ?? 600)))),
            'padding_px' => max(0, min(64, (float) ($page['padding_px'] ?? 28))),
            'font_family' => substr(trim((string) ($page['font_family'] ?? 'Arial, sans-serif')), 0, 100) ?: 'Arial, sans-serif',
            'font_size' => max(8, min(32, (float) ($page['font_size'] ?? 14))),
            'color' => substr(trim((string) ($page['color'] ?? '#1f2937')), 0, 30) ?: '#1f2937',
            'background' => substr(trim((string) ($page['background'] ?? '#f3f4f6')), 0, 30) ?: '#f3f4f6',
            'card_background' => substr(trim((string) ($page['card_background'] ?? '#ffffff')), 0, 30) ?: '#ffffff',
            'card_radius' => max(0, min(40, (float) ($page['card_radius'] ?? 12))),
        ];

        $cleanElements = [];

        foreach ((array) ($template['elements'] ?? []) as $element) {
            if (! is_array($element)) {
                continue;
            }

            $type = (string) ($element['type'] ?? '');
            if (! in_array($type, $allowedTypes, true)) {
                continue;
            }

            $clean = [
                'id' => substr((string) ($element['id'] ?? uniqid($type.'-')), 0, 80),
                'type' => $type,
                'style' => [],
            ];

            if (isset($element['binding'])) {
                $clean['binding'] = substr((string) $element['binding'], 0, 60);
            }
            if (isset($element['text'])) {
                $clean['text'] = substr((string) $element['text'], 0, 2000);
            }
            if (isset($element['label'])) {
                $clean['label'] = substr((string) $element['label'], 0, 120);
            }
            if (isset($element['labels']) && is_array($element['labels'])) {
                $labels = [];
                foreach ($element['labels'] as $labelKey => $labelValue) {
                    if (is_string($labelKey) && preg_match('/^[a-z0-9_]{1,40}$/', $labelKey) && count($labels) < 20) {
                        $labels[$labelKey] = substr((string) $labelValue, 0, 120);
                    }
                }
                $clean['labels'] = $labels;
            }
            if (isset($element['url_binding'])) {
                $clean['url_binding'] = substr((string) $element['url_binding'], 0, 60);
            }
            if (isset($element['url'])) {
                $clean['url'] = substr((string) $element['url'], 0, 500);
            }
            if (isset($element['show_header'])) {
                $clean['show_header'] = (bool) $element['show_header'];
            }

            $style = is_array($element['style'] ?? null) ? $element['style'] : [];
            foreach ($allowedStyleKeys as $key) {
                if (! array_key_exists($key, $style)) {
                    continue;
                }

                $value = $style[$key];
                if (in_array($key, ['align'], true)) {
                    $value = in_array($value, $aligns, true) ? $value : 'left';
                } elseif (in_array($key, ['line_style', 'border_style'], true)) {
                    $value = in_array($value, $lineStyles, true) ? $value : 'solid';
                } elseif (in_array($key, ['uppercase', 'stack_on_mobile', 'box_shadow_enabled', 'italic', 'table_striped', 'total_row_bold'], true)) {
                    $value = (bool) $value;
                } elseif ($key === 'text_decoration') {
                    $value = in_array($value, ['none', 'underline', 'line-through'], true) ? $value : 'none';
                } elseif ($key === 'text_transform') {
                    $value = in_array($value, ['none', 'uppercase', 'lowercase', 'capitalize'], true) ? $value : 'none';
                } elseif ($key === 'column_valign') {
                    $value = in_array($value, ['top', 'middle', 'bottom'], true) ? $value : 'top';
                } elseif ($key === 'table_row_border_width') {
                    $value = max(0, min(10, (float) $value));
                } elseif (in_array($key, ['width', 'max_width', 'min_height'], true)) {
                    $value = max(0, min(2000, (float) $value));
                } elseif ($key === 'opacity') {
                    $value = max(0, min(100, (float) $value));
                } elseif (in_array($key, ['box_shadow_x', 'box_shadow_y', 'box_shadow_spread'], true)) {
                    $value = max(-200, min(200, (float) $value));
                } elseif ($key === 'box_shadow_blur') {
                    $value = max(0, min(200, (float) $value));
                } elseif ($key === 'background_size') {
                    $value = in_array($value, ['cover', 'contain', 'auto'], true) ? $value : 'cover';
                } elseif ($key === 'background_position') {
                    $value = in_array($value, ['center', 'top', 'bottom', 'left', 'right', 'top left', 'top right', 'bottom left', 'bottom right'], true) ? $value : 'center';
                } elseif ($key === 'background_image') {
                    $value = substr(trim((string) $value), 0, 500);
                } elseif ($key === 'column_count') {
                    $value = (int) $value === 3 ? 3 : 2;
                } elseif ($key === 'column_gap') {
                    $value = max(0, min(100, (float) $value));
                } elseif ($key === 'font_weight') {
                    $value = max(100, min(900, (int) round((float) $value)));
                } elseif (in_array($key, ['font_family', 'color', 'border_color', 'background', 'box_shadow_color', 'table_header_background', 'table_header_color', 'table_row_border_color', 'table_stripe_color', 'total_row_background', 'total_row_color'], true)) {
                    $value = substr(trim((string) $value), 0, 100);
                } elseif ($value === '' || $value === null) {
                    $value = null;
                } else {
                    $value = max(-200, min(500, (float) $value));
                }
                $clean['style'][$key] = $value;
            }

            if ($type === 'columns') {
                $count = ((int) ($clean['style']['column_count'] ?? 2)) === 3 ? 3 : 2;
                $clean['style']['column_count'] = $count;
                $cells = [];
                foreach (array_slice((array) ($element['columns'] ?? []), 0, 3) as $cell) {
                    $cell = is_array($cell) ? $cell : [];
                    $cleanedCell = $this->cleanEmailTemplate(['elements' => $cell], false);
                    $cells[] = $cleanedCell['elements'];
                }
                while (count($cells) < $count) {
                    $cells[] = [];
                }
                $clean['columns'] = array_slice($cells, 0, $count);
            }

            if ($type === 'items_table') {
                $columns = [];
                foreach ((array) ($element['columns'] ?? []) as $column) {
                    if (! is_array($column) || ! in_array($column['field'] ?? '', $columnFields, true)) {
                        continue;
                    }
                    $columns[] = [
                        'field' => $column['field'],
                        'label' => substr((string) ($column['label'] ?? $column['field']), 0, 60),
                        'width' => substr((string) ($column['width'] ?? '20%'), 0, 20),
                        'align' => in_array($column['align'] ?? 'left', $aligns, true) ? $column['align'] : 'left',
                    ];
                }
                $clean['columns'] = $columns;
            }

            if ($type === 'totals') {
                $rows = [];
                foreach ($rowKeys as $row) {
                    $rows[$row] = (bool) ($element['rows'][$row] ?? false);
                }
                $clean['rows'] = $rows;
            }

            $cleanElements[] = $clean;
        }

        return [
            'version' => 1,
            'page' => $cleanPage,
            'elements' => $cleanElements,
        ];
    }

    public function updateModule($action, Request $request)
    {
        $module = $request->input('module');
        $setting = Setting::where('meta_key', 'modules')->first();
        $modules = $setting ? explode(',', $setting->meta_value) : [];

        if ($action == 'activate') {
            if (!in_array($module, $modules)) {
                $modules[] = $module;
            }
        } elseif ($action == 'deactivate') {
            if (($key = array_search($module, $modules)) !== false) {
                unset($modules[$key]);
            }
        }
    
        $modules = implode(',', array_filter($modules));

        Setting::updateOrCreate(
            ['meta_key' => 'modules'],
            ['meta_value' => $modules]
        );

        return response()->json(['message' => 'Modules have been updated successfully!'], 200);
    }

    public function getTemplate(Request $request)
    {
        $templateName = $request->template_name;
        $setting = Setting::where('meta_key', $templateName)->first();
        $template = $setting && $setting->meta_value ? $setting->meta_value : '';

        if ($template === '' && $templateName === 'quotation-template') {
            $fallbackPath = resource_path('views/templates/quote-template.html');
            $template = File::exists($fallbackPath) ? File::get($fallbackPath) : '';
        }

        return response()->json(['template' => $template], 200);
    }

    public function saveTemplate(Request $request)
    {
        $templateName = $request->template_name;
        $template = $request->template;
        Setting::updateOrCreate(
            ['meta_key' => $templateName],
            ['meta_value' => $template]
        );
        return response()->json(['message' => 'Template updated successfully!'], 200);
    }

    public function getBarcodeTemplate()
    {
        $template = Setting::where('meta_key', 'barcode_template')->first();
        $settings = Setting::where('meta_key', 'barcode_settings')->first();
        $designer = Setting::where('meta_key', 'barcode_template_json')->first();

        $templateContent = $template && $template->meta_value ? $template->meta_value : '';
        $barcodeSettings = $settings && $settings->meta_value ? json_decode($settings->meta_value, true) : [
            'format' => 'CODE128',
            'width' => 2,
            'height' => 35,
            'fontSize' => 14,
        ];
        $designerTemplate = null;
        if ($designer && $designer->meta_value) {
            $decoded = json_decode($designer->meta_value, true);
            if (is_array($decoded)) {
                $designerTemplate = $decoded;
            }
        }

        return response()->json([
            'template' => $templateContent,
            'barcode_settings' => $barcodeSettings,
            'designer_template' => $designerTemplate,
            'message' => 'Barcode template retrieved successfully!'
        ], 200);
    }

    public function saveBarcodeTemplate(Request $request)
    {
        $request->validate([
            'template' => 'required|string',
            'barcode_settings' => 'required|string',
        ]);

        $templateBase64 = $request->input('template');
        $barcodeSettingsJson = $request->input('barcode_settings');

        // Decode Base64 template
        $template = base64_decode($templateBase64, true);
        if ($template === false) {
            return response()->json([
                'message' => 'Invalid template encoding',
                'errors' => ['template must be valid Base64']
            ], 422);
        }

        // Parse JSON string from FormData
        $barcodeSettings = json_decode($barcodeSettingsJson, true);

        if (!is_array($barcodeSettings)) {
            return response()->json([
                'message' => 'Invalid barcode settings format',
                'errors' => ['barcode_settings must be valid JSON']
            ], 422);
        }

        // Validate template content
        $validation = $this->validateBarcodeTemplate($template);
        if (!$validation['valid']) {
            return response()->json([
                'message' => 'Invalid template',
                'errors' => $validation['errors']
            ], 422);
        }

        Setting::updateOrCreate(
            ['meta_key' => 'barcode_template'],
            ['meta_value' => $template]
        );

        Setting::updateOrCreate(
            ['meta_key' => 'barcode_settings'],
            ['meta_value' => json_encode($barcodeSettings)]
        );

        return response()->json([
            'message' => 'Barcode template updated successfully!',
            'template' => $template,
            'barcode_settings' => $barcodeSettings
        ], 200);
    }

    private function validateBarcodeTemplate($template)
    {
        $errors = [];

        // Check for script tags
        if (preg_match('/<script\b[^>]*>(.*?)<\/script>/is', $template)) {
            $errors[] = 'Template cannot contain <script> tags';
        }

        // Whitelist of allowed variables
        $allowedVariables = [
            'product_name',
            'price',
            'barcode_code',
            'store_name',
            'date',
        ];

        // Find all {{variable}} placeholders
        preg_match_all('/\{\{(\w+)\}\}/', $template, $matches);
        $usedVariables = $matches[1];

        // Check if any used variable is not in the whitelist
        $invalidVariables = array_diff($usedVariables, $allowedVariables);
        if (!empty($invalidVariables)) {
            $errors[] = 'Invalid template variables used: ' . implode(', ', $invalidVariables) . '. Allowed: ' . implode(', ', $allowedVariables);
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors,
            'allowed_variables' => $allowedVariables,
        ];
    }

    public function renderBarcodeTemplatePreview(Request $request)
    {
        $request->validate([
            'template' => 'required|string',
            'sample_data' => 'required|string',
        ]);

        $templateBase64 = $request->input('template');
        $sampleDataJson = $request->input('sample_data');

        // Decode Base64 template
        $template = base64_decode($templateBase64, true);
        if ($template === false) {
            return response()->json([
                'message' => 'Invalid template encoding',
                'errors' => ['template must be valid Base64']
            ], 422);
        }

        // Parse JSON string from FormData
        $sampleData = is_string($sampleDataJson) ? json_decode($sampleDataJson, true) : $sampleDataJson;

        if (!is_array($sampleData)) {
            return response()->json([
                'message' => 'Invalid sample data',
                'errors' => ['sample_data must be a valid array']
            ], 422);
        }

        // Validate template
        $validation = $this->validateBarcodeTemplate($template);
        if (!$validation['valid']) {
            return response()->json([
                'message' => 'Invalid template',
                'errors' => $validation['errors']
            ], 422);
        }

        // Simple variable replacement with safety checks
        $rendered = $template;
        foreach ($sampleData as $key => $value) {
            if (in_array($key, $validation['allowed_variables'])) {
                $rendered = str_replace('{{' . $key . '}}', htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8'), $rendered);
            }
        }

        // Replace any unused variables with empty strings
        $rendered = preg_replace('/\{\{(\w+)\}\}/', '', $rendered);

        return response()->json([
            'rendered' => $rendered,
            'message' => 'Preview rendered successfully!'
        ], 200);
    }
}
