<?php

namespace App\Services;

use App\Models\Setting;
use Carbon\Carbon;

/**
 * Builds and renders the designed sale receipt email.
 *
 * The email output is table/div based with inline styles so it works in
 * common email clients. The stored template is the same structured JSON the
 * React email designer edits.
 */
class SaleReceiptEmailService
{
    public static function template(): array
    {
        $setting = Setting::where('meta_key', 'sale_receipt_email_template')->first();
        $raw = $setting?->meta_value;
        $template = null;

        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $template = $decoded;
            }
        }

        if (! is_array($template)) {
            $path = resource_path('email-templates/sale-receipt-default.json');
            $template = is_file($path)
                ? (json_decode((string) file_get_contents($path), true) ?: [])
                : [];
        }

        $template['page'] = array_merge([
            'width_px' => 600,
            'padding_px' => 28,
            'font_family' => 'Arial, sans-serif',
            'font_size' => 14,
            'color' => '#1f2937',
            'background' => '#f3f4f6',
            'card_background' => '#ffffff',
            'card_radius' => 12,
        ], is_array($template['page'] ?? null) ? $template['page'] : []);

        $template['elements'] = is_array($template['elements'] ?? null)
            ? $template['elements']
            : [];

        return $template;
    }

    public static function htmlForSale($sale): ?string
    {
        try {
            $saleId = is_array($sale) ? ($sale['id'] ?? null) : ($sale->id ?? null);
            if (! $saleId) {
                return null;
            }

            [$data, $settings] = self::dataForSale((int) $saleId);

            return self::render(self::template(), $data, $settings);
        } catch (\Throwable $e) {
            logger()->warning('Sale receipt email render failed: '.$e->getMessage());

            return null;
        }
    }

    /**
     * @return array{0: array, 1: array}
     */
    public static function dataForSale(int $saleId): array
    {
        $receipt = ReceiptDataService::getReceiptData($saleId);
        $sale = $receipt['sale'];
        $salesItems = $receipt['salesItems'];
        $settings = $receipt['settings'];
        $userName = $receipt['user_name'];

        $logoPath = (string) ($settings['shop_logo'] ?? '');
        $shopLogo = null;
        if ($logoPath !== '') {
            if (str_starts_with($logoPath, 'data:') || str_starts_with($logoPath, 'http')) {
                $shopLogo = $logoPath;
            } else {
                $shopLogo = rtrim((string) config('app.url'), '/').'/'.ltrim($logoPath, '/');
            }
        }

        $items = collect($salesItems)
            ->filter(fn ($item) => empty($item->charge_id))
            ->map(function ($item) {
                $quantity = (float) ($item->quantity ?? 0);
                $price = (float) ($item->unit_price ?? 0);
                $unitDiscount = (float) ($item->discount ?? 0);
                $flatDiscount = (float) ($item->flat_discount ?? 0);
                $discountTotal = $unitDiscount * $quantity + $flatDiscount;
                $total = $quantity * ($price - $unitDiscount) - $flatDiscount;

                return [
                    'name' => $item->name ?: ($item->description ?: 'Item'),
                    'qty' => $quantity,
                    'price' => $price,
                    'discount' => $discountTotal,
                    'total' => $total,
                    'free_quantity' => (float) ($item->free_quantity ?? 0),
                    'account_number' => $item->account_number ?? null,
                ];
            })
            ->values()
            ->all();

        $charges = collect($salesItems)
            ->filter(fn ($item) => ! empty($item->charge_id))
            ->map(fn ($item) => [
                'description' => $item->description ?: 'Charge',
                'rate_type' => $item->rate_type ?: 'fixed',
                'rate_value' => (float) ($item->rate_value ?? 0),
                'amount' => (float) ($item->unit_price ?? 0),
            ])
            ->values()
            ->all();

        $subtotal = array_sum(array_column($items, 'total'));
        $discount = (float) ($sale->discount ?? 0);
        $total = (float) ($sale->total_amount ?? 0);
        $paid = (float) ($sale->amount_received ?? 0);
        $receiptDate = $sale->created_at
            ? Carbon::parse($sale->created_at)->format('d M Y, g:i A')
            : '';
        $token = $sale->public_token ?? $sale->id;

        $data = [
            'shop_logo' => $shopLogo,
            'shop_name' => $settings['shop_name'] ?? '',
            'shop_address' => $sale->address ?? '',
            'shop_contact' => $sale->contact_number ?? '',
            'receipt_number' => $sale->invoice_number ?? ($sale->sale_prefix ?? ''),
            'receipt_date' => $receiptDate,
            'cashier' => $userName,
            'customer' => $sale->name ?: 'Walk-in Customer',
            'items' => $items,
            'charges' => $charges,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'total' => $total,
            'paid' => $paid,
            'balance' => $paid - $total,
            'change' => max(0, $paid - $total),
            'receipt_note' => $settings['sale_receipt_note'] ?? '',
            'receipt_note2' => $settings['sale_receipt_second_note'] ?? '',
            'receipt_url' => url('/receipt/'.$token),
        ];

        return [$data, $settings];
    }

    public static function render(array $template, array $data, array $settings): string
    {
        $page = array_merge([
            'width_px' => 600,
            'padding_px' => 28,
            'font_family' => 'Arial, sans-serif',
            'font_size' => 14,
            'color' => '#1f2937',
            'background' => '#f3f4f6',
            'card_background' => '#ffffff',
            'card_radius' => 12,
        ], $template['page'] ?? []);

        $width = max(320, min(900, (int) ($page['width_px'] ?? 600)));
        $padding = self::num($page['padding_px'] ?? 28);
        $radius = self::num($page['card_radius'] ?? 12);
        $fontFamily = self::esc($page['font_family'] ?? 'Arial, sans-serif');
        $fontSize = self::num($page['font_size'] ?? 14);
        $color = self::esc($page['color'] ?? '#1f2937');
        $background = self::esc($page['background'] ?? '#f3f4f6');
        $cardBackground = self::esc($page['card_background'] ?? '#ffffff');

        $rows = '';
        foreach (($template['elements'] ?? []) as $element) {
            if (! is_array($element)) {
                continue;
            }
            $rows .= self::renderBlock($element, $data, $settings, $page);
        }

        return '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'
            .self::esc(($settings['shop_name'] ?? 'Receipt').' - '.($data['receipt_number'] ?? ''))
            .'</title><style>@media only screen and (max-width:600px){.email-columns>tbody>tr>td{display:block!important;width:100%!important;padding-left:0!important;padding-right:0!important;box-sizing:border-box!important;}}</style></head><body style="margin:0;padding:0;background:'.$background.';">'
            .'<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:'.$background.';">'
            .'<tr><td align="center" style="padding:24px 12px;">'
            .'<table role="presentation" width="'.$width.'" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:'.$width.'px;background:'.$cardBackground.';border-radius:'.$radius.'px;">'
            .'<tr><td style="padding:'.$padding.'px;font-family:'.$fontFamily.';font-size:'.$fontSize.'px;line-height:1.5;color:'.$color.';">'
            .$rows
            .'</td></tr></table></td></tr></table></body></html>';
    }

    private static function renderBlock(array $element, array $data, array $settings, array $page): string
    {
        $style = is_array($element['style'] ?? null) ? $element['style'] : [];
        $type = (string) ($element['type'] ?? '');
        $outer = self::outerStyle($style, $type === 'button');

        switch ($type) {
            case 'logo':
                $logo = $data['shop_logo'] ?? null;
                $width = max(20, min(500, (int) ($style['logo_width'] ?? 120)));
                $align = $style['align'] ?? 'center';
                $margin = $align === 'left' ? '0 auto 0 0' : ($align === 'right' ? '0 0 0 auto' : '0 auto');
                $inner = $logo
                    ? '<img src="'.self::esc($logo).'" alt="Shop logo" width="'.$width.'" style="display:block;width:'.$width.'px;max-width:100%;height:auto;border:0;margin:'.$margin.';">'
                    : '<div style="width:'.$width.'px;padding:8px 0;text-align:'.$align.';color:#9ca3af;font-size:11px;margin:'.$margin.';">Shop logo</div>';
                break;

            case 'shop_name':
                $inner = '<div style="font-size:inherit;font-weight:inherit;">'
                    .self::esc(self::labeledValue(
                        self::elementLabel($element, 'shop_name', ''),
                        $data['shop_name'] ?? ''
                    )).'</div>';
                break;

            case 'shop_info':
                $infoText = self::labeledValue(
                    self::elementLabel($element, 'shop_info', ''),
                    $data['shop_address'] ?? ''
                );
                $inner = '<div>'.self::esc($infoText).'</div>'
                    .(! empty($data['shop_contact']) ? '<div>'.self::esc($data['shop_contact']).'</div>' : '');
                break;

            case 'receipt_number':
                $inner = '<div>'.self::esc(self::labeledValue(
                    self::elementLabel($element, 'receipt_number', 'Receipt No:'),
                    $data['receipt_number'] ?? ''
                )).'</div>';
                break;

            case 'receipt_date':
                $inner = '<div>'.self::esc(self::labeledValue(
                    self::elementLabel($element, 'receipt_date', 'Date:'),
                    $data['receipt_date'] ?? ''
                )).'</div>';
                break;

            case 'cashier':
                $inner = '<div>'.self::esc(self::labeledValue(
                    self::elementLabel($element, 'cashier', 'Cashier:'),
                    $data['cashier'] ?? ''
                )).'</div>';
                break;

            case 'customer':
                $inner = '<div>'.self::esc(self::labeledValue(
                    self::elementLabel($element, 'customer', 'Customer:'),
                    $data['customer'] ?? ''
                )).'</div>';
                break;

            case 'heading':
            case 'text':
                if (($element['binding'] ?? 'custom') !== 'custom' && $type === 'text') {
                    $value = $data[$element['binding']] ?? '';
                } else {
                    $value = $element['text'] ?? '';
                }
                $inner = '<div>'.nl2br(self::esc((string) $value)).'</div>';
                break;

            case 'button':
                $url = ($element['url_binding'] ?? 'receipt_url') === 'custom'
                    ? ($element['url'] ?? '#')
                    : ($data[$element['url_binding'] ?? 'receipt_url'] ?? '#');
                $linkPadding = self::paddingStyle($style) ?: '10px 18px';
                $linkRadius = self::num($style['border_radius'] ?? 8);
                $inner = '<div style="text-align:'.self::esc($style['align'] ?? 'center').';">'
                    .'<a href="'.self::esc($url).'" target="_blank" rel="noopener" style="display:inline-block;text-decoration:none;'
                    .'color:'.self::esc($style['color'] ?? '#ffffff').';background:'.self::esc($style['background'] ?? '#2563eb').';'
                    .'font-size:'.self::num($style['font_size'] ?? 14).'px;font-weight:'.(int) ($style['font_weight'] ?? 600).';'
                    .'padding:'.$linkPadding.';border-radius:'.$linkRadius.'px;">'
                    .self::esc($element['label'] ?? 'View receipt')
                    .'</a></div>';
                break;

            case 'items_table':
                $inner = self::renderItemsTable($element, $data, $settings);
                break;

            case 'totals':
                $inner = self::renderTotals($element, $data, $settings);
                break;

            case 'columns':
                $inner = self::renderColumnsBlock($element, $data, $settings, $page);
                break;

            case 'divider':
                $lineWidth = self::num($style['line_width'] ?? 1);
                $lineStyle = self::esc($style['line_style'] ?? 'dashed');
                $lineColor = self::esc($style['color'] ?? '#e5e7eb');
                $inner = '<hr style="border:0;border-top:'.$lineWidth.'px '.$lineStyle.' '.$lineColor.';margin:0;width:100%;">';
                break;

            case 'spacer':
                $height = self::num($style['height'] ?? 12);
                $inner = '<div style="height:'.$height.'px;line-height:'.$height.'px;font-size:0;">&nbsp;</div>';
                break;

            default:
                return '';
        }

        $innerStyle = self::innerStyle(
            $style,
            $page,
            in_array($type, ['button', 'divider', 'spacer'], true),
            $type === 'button'
        );

        return '<div style="'.$outer.'"><div style="'.$innerStyle.'">'.$inner.'</div></div>';
    }

    private static function elementLabel(array $element, string $key, string $default): string
    {
        if (array_key_exists('label', $element) && $element['label'] !== null) {
            return (string) $element['label'];
        }

        return $default;
    }

    private static function rowLabel(array $element, string $key, string $default): string
    {
        $labels = is_array($element['labels'] ?? null) ? $element['labels'] : [];
        if (array_key_exists($key, $labels) && $labels[$key] !== null) {
            return (string) $labels[$key];
        }

        return $default;
    }

    private static function labeledValue(string $label, $value): string
    {
        $text = $value === null ? '' : (string) $value;
        if ($label === '') {
            return $text;
        }

        return rtrim($label.' '.$text);
    }

    private static function renderColumnsBlock(array $element, array $data, array $settings, array $page): string
    {
        $style = is_array($element['style'] ?? null) ? $element['style'] : [];
        $count = ((int) ($style['column_count'] ?? 2)) === 3 ? 3 : 2;
        $gap = max(0, min(100, self::num($style['column_gap'] ?? 16)));
        $source = is_array($element['columns'] ?? null) ? array_values($element['columns']) : [];
        $width = round(100 / $count, 2).'%';
        $halfGap = $gap / 2;

        $requestedValign = $style['column_valign'] ?? 'top';
        $valign = in_array($requestedValign, ['top', 'middle', 'bottom'], true)
            ? $requestedValign
            : 'top';
        $html = '<table role="presentation" class="email-columns" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse;">';
        $html .= '<tr>';
        for ($index = 0; $index < $count; $index += 1) {
            $cell = is_array($source[$index] ?? null) ? $source[$index] : [];
            $paddingLeft = $index === 0 ? 0 : $halfGap;
            $paddingRight = $index === $count - 1 ? 0 : $halfGap;
            $html .= '<td width="'.self::esc($width).'" valign="'.$valign.'" style="width:'.$width.';vertical-align:'.$valign.';padding-left:'
                .$paddingLeft.'px;padding-right:'.$paddingRight.'px;">';
            foreach ($cell as $child) {
                if (is_array($child) && ($child['type'] ?? '') !== 'columns') {
                    $html .= self::renderBlock($child, $data, $settings, $page);
                }
            }
            $html .= '</td>';
        }
        $html .= '</tr></table>';

        return $html;
    }

    private static function renderItemsTable(array $element, array $data, array $settings): string
    {
        $columns = is_array($element['columns'] ?? null) ? $element['columns'] : [];
        if (empty($columns)) {
            return '';
        }
        $style = is_array($element['style'] ?? null) ? $element['style'] : [];
        $cellPadding = self::num($style['cell_padding'] ?? 6);
        $borderWidth = array_key_exists('table_row_border_width', $style) && $style['table_row_border_width'] !== ''
            ? max(0, min(10, self::num($style['table_row_border_width'])))
            : 1;
        $borderColor = isset($style['table_row_border_color']) && $style['table_row_border_color'] !== ''
            ? self::esc($style['table_row_border_color'])
            : null;
        $headerBorder = $borderWidth > 0
            ? 'border-bottom:'.$borderWidth.'px solid '.($borderColor ?? '#e5e7eb').';'
            : '';
        $rowBorder = $borderWidth > 0
            ? 'border-bottom:'.$borderWidth.'px solid '.($borderColor ?? '#f1f2f4').';'
            : '';
        $headerBackground = ! empty($style['table_header_background']) && $style['table_header_background'] !== 'transparent'
            ? 'background:'.self::esc($style['table_header_background']).';'
            : '';
        $headerColor = ! empty($style['table_header_color'])
            ? 'color:'.self::esc($style['table_header_color']).';'
            : '';
        $striped = ! empty($style['table_striped']);
        $stripeColor = self::esc($style['table_stripe_color'] ?? '#f8fafc');

        $html = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse;font-size:inherit;">';
        if (($element['show_header'] ?? true) !== false) {
            $html .= '<thead><tr>';
            foreach ($columns as $column) {
                $align = in_array($column['align'] ?? 'left', ['left', 'center', 'right'], true) ? $column['align'] : 'left';
                $width = self::esc($column['width'] ?? '');
                $html .= '<th style="text-align:'.$align.';padding:'.$cellPadding.'px 0;font-weight:700;'.$headerBorder.$headerBackground.$headerColor
                    .($width !== '' ? 'width:'.$width.';' : '').'">'.self::esc($column['label'] ?? '').'</th>';
            }
            $html .= '</tr></thead>';
        }
        $html .= '<tbody>';
        foreach (($data['items'] ?? []) as $index => $item) {
            $rowBackground = $striped && $index % 2 === 1 ? 'background:'.$stripeColor.';' : '';
            $html .= '<tr'.($rowBackground !== '' ? ' style="'.$rowBackground.'"' : '').'>';
            foreach ($columns as $column) {
                $field = $column['field'] ?? '';
                $align = in_array($column['align'] ?? 'left', ['left', 'center', 'right'], true) ? $column['align'] : 'left';
                $value = $item[$field] ?? '';
                if (in_array($field, ['price', 'discount'], true)) {
                    $value = self::money((float) $value, $settings, false);
                } elseif ($field === 'total') {
                    $value = (float) $value === 0.0 ? 'Free' : self::money((float) $value, $settings, false);
                } elseif ($field === 'qty') {
                    $value = (string) $value;
                }
                $html .= '<td style="text-align:'.$align.';padding:'.$cellPadding.'px 0;'.$rowBorder.'vertical-align:top;">'
                    .self::esc((string) $value).'</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</tbody></table>';

        return $html;
    }

    private static function renderTotals(array $element, array $data, array $settings): string
    {
        $rows = is_array($element['rows'] ?? null) ? $element['rows'] : [];
        $style = is_array($element['style'] ?? null) ? $element['style'] : [];
        $entries = [];
        foreach ([
            'subtotal' => 'Subtotal',
            'discount' => 'Discount',
            'total' => 'Total',
            'paid' => 'Paid',
            'balance' => 'Balance',
            'change' => 'Change',
        ] as $key => $label) {
            if (! empty($rows[$key])) {
                $entries[$key] = $label;
            }
        }
        if (empty($entries)) {
            return '';
        }

        $totalBackground = ! empty($style['total_row_background']) && $style['total_row_background'] !== 'transparent'
            ? 'background:'.self::esc($style['total_row_background']).';'
            : '';
        $totalColor = ! empty($style['total_row_color'])
            ? 'color:'.self::esc($style['total_row_color']).';'
            : '';
        $totalBold = ($style['total_row_bold'] ?? true) !== false;
        $html = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse;font-size:inherit;">';
        foreach ($entries as $key => $defaultLabel) {
            $label = self::rowLabel($element, $key, $defaultLabel);
            $isTotal = $key === 'total';
            $bold = ($isTotal && $totalBold) || (int) ($style['font_weight'] ?? 400) === 700;
            $value = self::money((float) ($data[$key] ?? 0), $settings, false);
            $cellPadding = $isTotal && ($totalBackground !== '' || $totalColor !== '') ? '4px 6px' : '2px 0';
            $totalCellStyle = $isTotal ? $totalBackground.$totalColor : '';
            $html .= '<tr>'
                .'<td style="padding:'.$cellPadding.';text-align:left;font-weight:'.($bold ? '700' : '400').';'.$totalCellStyle.'">'.self::esc($label).'</td>'
                .'<td style="padding:'.$cellPadding.';text-align:right;font-weight:'.($bold ? '700' : '400').';white-space:nowrap;'.$totalCellStyle.'">'.self::esc($value).'</td>'
                .'</tr>';
        }
        $html .= '</table>';

        return $html;
    }

    private static function outerStyle(array $style, bool $skipPadding): string
    {
        $parts = [
            'padding-top:'.self::num($style['margin_top'] ?? 0).'px',
            'padding-right:'.self::num($style['margin_right'] ?? 0).'px',
            'padding-bottom:'.self::num($style['margin_bottom'] ?? 0).'px',
            'padding-left:'.self::num($style['margin_left'] ?? 0).'px',
        ];

        if (isset($style['width']) && $style['width'] !== '') {
            $parts[] = 'width:'.self::num($style['width']).'px';
        }
        if (isset($style['max_width']) && $style['max_width'] !== '') {
            $parts[] = 'max-width:'.self::num($style['max_width']).'px';
        }
        if (isset($style['min_height']) && $style['min_height'] !== '') {
            $parts[] = 'min-height:'.self::num($style['min_height']).'px';
        }
        if (isset($style['opacity']) && $style['opacity'] !== '') {
            $parts[] = 'opacity:'.round(max(0, min(100, self::num($style['opacity']))) / 100, 2);
        }
        if (! empty($style['box_shadow_enabled'])) {
            $parts[] = 'box-shadow:'.self::num($style['box_shadow_x'] ?? 0).'px '
                .self::num($style['box_shadow_y'] ?? 2).'px '
                .self::num($style['box_shadow_blur'] ?? 8).'px '
                .self::num($style['box_shadow_spread'] ?? 0).'px '
                .self::esc($style['box_shadow_color'] ?? '#000000');
        }
        if (! empty($style['background_image'])) {
            $image = self::esc($style['background_image']);
            $size = in_array($style['background_size'] ?? 'cover', ['cover', 'contain', 'auto'], true)
                ? $style['background_size']
                : 'cover';
            $position = self::esc($style['background_position'] ?? 'center');
            $parts[] = 'background-image:url(\''.$image.'\')';
            $parts[] = 'background-size:'.$size;
            $parts[] = 'background-position:'.$position;
            $parts[] = 'background-repeat:no-repeat';
        }

        return implode(';', $parts).';';
    }

    private static function innerStyle(array $style, array $page, bool $skipPadding = false, bool $skipDecorations = false): string
    {
        $parts = [
            'text-align:'.self::esc($style['align'] ?? 'left'),
            'font-family:'.self::esc($style['font_family'] ?? $page['font_family'] ?? 'Arial, sans-serif'),
            'font-size:'.self::num($style['font_size'] ?? $page['font_size'] ?? 14).'px',
            'font-weight:'.(int) ($style['font_weight'] ?? 400),
            'color:'.self::esc($style['color'] ?? $page['color'] ?? '#1f2937'),
            'line-height:'.self::num($style['line_height'] ?? 1.5),
        ];

        if (! empty($style['italic'])) {
            $parts[] = 'font-style:italic';
        }
        if (isset($style['letter_spacing']) && $style['letter_spacing'] !== '') {
            $parts[] = 'letter-spacing:'.self::num($style['letter_spacing']).'px';
        }
        $transform = $style['text_transform'] ?? (! empty($style['uppercase']) ? 'uppercase' : 'none');
        if (in_array($transform, ['uppercase', 'lowercase', 'capitalize'], true)) {
            $parts[] = 'text-transform:'.$transform;
        }
        $decoration = $style['text_decoration'] ?? 'none';
        if (in_array($decoration, ['underline', 'line-through'], true)) {
            $parts[] = 'text-decoration:'.$decoration;
        }
        if (! $skipDecorations) {
            if (! empty($style['background']) && $style['background'] !== 'transparent') {
                $parts[] = 'background:'.self::esc($style['background']);
            }
            if (! empty($style['border_style']) && $style['border_style'] !== 'none') {
                $parts[] = 'border:'.self::num($style['border_width'] ?? 1).'px '.self::esc($style['border_style']).' '
                    .self::esc($style['border_color'] ?? ($page['color'] ?? '#1f2937'));
            }
            if (isset($style['border_radius']) && $style['border_radius'] !== '') {
                $parts[] = 'border-radius:'.self::num($style['border_radius']).'px';
            }
        }
        if (! $skipPadding) {
            $padding = self::paddingStyle($style);
            if ($padding !== '') {
                $parts[] = 'padding:'.$padding;
            }
        }

        return implode(';', $parts).';';
    }

    private static function paddingStyle(array $style): string
    {
        $sides = ['padding_top', 'padding_right', 'padding_bottom', 'padding_left'];
        if (array_filter($sides, fn ($key) => isset($style[$key]) && $style[$key] !== '') !== []) {
            return self::num($style['padding_top'] ?? 0).'px '.self::num($style['padding_right'] ?? 0).'px '
                .self::num($style['padding_bottom'] ?? 0).'px '.self::num($style['padding_left'] ?? 0).'px';
        }
        if (isset($style['padding']) && $style['padding'] !== '') {
            return self::num($style['padding']).'px';
        }

        return '';
    }

    private static function money(float $amount, array $settings, bool $symbol = true): string
    {
        $currency = json_decode((string) ($settings['currency_settings'] ?? ''), true);
        if (! is_array($currency)) {
            $currency = [];
        }
        $decimals = (int) ($currency['decimal_places'] ?? 2);
        $decSep = $currency['decimal_separator'] ?? '.';
        $thousandsSep = $currency['thousands_separator'] ?? ',';
        $negative = $amount < 0;
        $number = number_format(abs($amount), $decimals, $decSep, $thousandsSep);
        $result = $number;

        if ($symbol) {
            $currencySymbol = $currency['currency_symbol'] ?? 'Rs.';
            $currencyCode = $currency['currency_code'] ?? '';
            $showCode = ($currency['show_currency_code'] ?? 'no') === 'yes' && $currencyCode !== '';
            $currencyPart = $showCode
                ? $currencySymbol.' ('.$currencyCode.')'
                : $currencySymbol;
            $result = ($currency['symbol_position'] ?? 'before') === 'after'
                ? $number.' '.$currencyPart
                : $currencyPart.' '.$number;
        }

        if ($negative) {
            $result = ($currency['negative_format'] ?? 'minus') === 'parentheses'
                ? '('.$result.')'
                : '-'.$result;
        }

        return $result;
    }

    private static function num($value): float
    {
        if ($value === '' || $value === null) {
            return 0.0;
        }

        return is_numeric($value) ? (float) $value : 0.0;
    }

    private static function esc($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}
