<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Builds and parses sale invoice numbers from the shop's numbering format.
 *
 * The format is stored in the `settings` table under `invoice_number_settings`
 * as JSON: {"format": "{year}/{register}/{serial}", "serial_padding": 4}.
 */
class InvoiceNumberService
{
    public const DEFAULT_FORMAT = '{year}/{register}/{serial}';

    public const DEFAULT_PADDING = 4;

    public const TOKENS = [
        'year' => '4-digit sale year',
        'month' => '2-digit sale month',
        'day' => '2-digit sale day',
        'store' => 'Store sale prefix',
        'register' => 'Register code',
        'serial' => 'Next serial number (required)',
    ];

    /**
     * @return array{format: string, serial_padding: int}
     */
    public static function settings(): array
    {
        $defaults = [
            'format' => self::DEFAULT_FORMAT,
            'serial_padding' => self::DEFAULT_PADDING,
        ];

        try {
            if (! Schema::hasTable('settings')) {
                return $defaults;
            }

            $raw = Setting::where('meta_key', 'invoice_number_settings')->value('meta_value');

            if (! $raw) {
                return $defaults;
            }

            $parsed = is_string($raw) ? json_decode($raw, true) : $raw;

            if (! is_array($parsed)) {
                return $defaults;
            }

            $format = trim((string) ($parsed['format'] ?? self::DEFAULT_FORMAT));

            if (self::validationError($format) !== null) {
                $format = self::DEFAULT_FORMAT;
            }

            $padding = (int) ($parsed['serial_padding'] ?? self::DEFAULT_PADDING);

            return [
                'format' => $format,
                'serial_padding' => max(1, min(10, $padding ?: self::DEFAULT_PADDING)),
            ];
        } catch (\Throwable $e) {
            return $defaults;
        }
    }

    /**
     * @return array{format: string, serial_padding: int}
     */
    public static function saveSettings(string $format, int $padding): array
    {
        $format = trim($format);
        $padding = max(1, min(10, $padding));

        Setting::updateOrCreate(
            ['meta_key' => 'invoice_number_settings'],
            [
                'meta_value' => json_encode([
                    'format' => $format,
                    'serial_padding' => $padding,
                ]),
            ]
        );

        return [
            'format' => $format,
            'serial_padding' => $padding,
        ];
    }

    public static function validationError(?string $format): ?string
    {
        $format = trim((string) $format);

        if ($format === '') {
            return 'Enter an invoice number format.';
        }

        if (strlen($format) > 80) {
            return 'The invoice number format must be 80 characters or fewer.';
        }

        $serialCount = substr_count($format, '{serial}');

        if ($serialCount === 0) {
            return 'The format must include the {serial} token.';
        }

        if ($serialCount > 1) {
            return 'Use the {serial} token only once.';
        }

        if (preg_match_all('/\{([a-zA-Z0-9_]+)\}/', $format, $matches)) {
            foreach ($matches[1] as $token) {
                if (! array_key_exists($token, self::TOKENS)) {
                    return 'Unknown token {'.$token.'}.';
                }
            }
        }

        $literals = preg_replace(
            '/\{(year|month|day|store|register|serial)\}/',
            '',
            $format
        );

        if (! preg_match('/^[A-Za-z0-9\s\-_\/.#]*$/', $literals)) {
            return 'Format can only contain letters, numbers, spaces and - _ / . #';
        }

        return null;
    }

    /**
     * Format the next invoice number for a sale.
     *
     * Context keys: sale_date, register (code), store (prefix), serial.
     *
     * @param  array{sale_date?: mixed, register?: string, store?: string, serial?: int|string}  $context
     */
    public static function formatInvoice(array $context): string
    {
        $settings = self::settings();
        $date = $context['sale_date'] ?? null;

        try {
            $date = $date instanceof \DateTimeInterface
                ? Carbon::instance($date)
                : Carbon::parse($date ?? 'now');
        } catch (\Throwable $e) {
            $date = Carbon::now();
        }

        $serial = max(1, (int) ($context['serial'] ?? 0));

        $replacements = [
            '{year}' => $date->format('Y'),
            '{month}' => $date->format('m'),
            '{day}' => $date->format('d'),
            '{store}' => trim((string) ($context['store'] ?? '')),
            '{register}' => trim((string) ($context['register'] ?? '')),
            '{serial}' => str_pad(
                (string) $serial,
                $settings['serial_padding'],
                '0',
                STR_PAD_LEFT
            ),
        ];

        return trim(strtr($settings['format'], $replacements));
    }

    /**
     * Preview what the next number looks like with sample values.
     */
    public static function preview(array $overrides = []): string
    {
        $context = array_merge([
            'sale_date' => Carbon::now(),
            'register' => 'C1',
            'store' => 'MAIN',
            'serial' => 1,
        ], $overrides);

        $settings = self::settings();
        $padding = (int) ($overrides['serial_padding'] ?? $settings['serial_padding']);

        $context['serial'] = $overrides['serial'] ?? 1;

        $preview = strtr($settings['format'], [
            '{year}' => $context['sale_date']->format('Y'),
            '{month}' => $context['sale_date']->format('m'),
            '{day}' => $context['sale_date']->format('d'),
            '{store}' => (string) $context['store'],
            '{register}' => (string) $context['register'],
            '{serial}' => str_pad((string) $context['serial'], max(1, $padding), '0', STR_PAD_LEFT),
        ]);

        return trim($preview);
    }

    /**
     * Parse an invoice number into token values using the configured format,
     * falling back to the legacy `{year}/{register}/{serial}` slash form.
     *
     * @return array<string, string>|null
     */
    public static function parsedTokens(?string $invoiceNumber): ?array
    {
        if ($invoiceNumber === null || trim($invoiceNumber) === '') {
            return null;
        }

        $settings = self::settings();
        $parsed = self::parseWithFormat(trim($invoiceNumber), $settings['format']);

        if ($parsed !== null) {
            return $parsed;
        }

        if ($settings['format'] !== self::DEFAULT_FORMAT) {
            $parsed = self::parseWithFormat(trim($invoiceNumber), self::DEFAULT_FORMAT);

            if ($parsed !== null) {
                return $parsed;
            }
        }

        // Old custom-format / legacy numbers with three slash-separated parts.
        $parts = explode('/', trim($invoiceNumber));

        if (count($parts) >= 3) {
            $serial = end($parts);

            if (ctype_digit((string) $serial)) {
                return [
                    'year' => (string) $parts[0],
                    'register' => (string) $parts[1],
                    'serial' => (string) $serial,
                ];
            }
        }

        // Last resort: a trailing number after a separator (e.g. "INV-0042").
        if (preg_match('/(\d+)\s*$/', trim($invoiceNumber), $matches)) {
            return ['serial' => $matches[1]];
        }

        return null;
    }

    public static function serialFromInvoiceNumber(?string $invoiceNumber): ?int
    {
        $tokens = self::parsedTokens($invoiceNumber);

        if ($tokens === null || empty($tokens['serial'])) {
            return null;
        }

        $serial = (int) $tokens['serial'];

        return $serial > 0 ? $serial : null;
    }

    public static function registerCodeFromInvoiceNumber(?string $invoiceNumber): ?string
    {
        $tokens = self::parsedTokens($invoiceNumber);

        if ($tokens === null || ! isset($tokens['register'])) {
            return null;
        }

        $code = strtoupper(trim((string) $tokens['register']));

        return $code !== '' ? $code : null;
    }

    public static function storeCodeFromInvoiceNumber(?string $invoiceNumber): ?string
    {
        $tokens = self::parsedTokens($invoiceNumber);

        if ($tokens === null || ! isset($tokens['store'])) {
            return null;
        }

        $store = trim((string) $tokens['store']);

        return $store !== '' ? $store : null;
    }

    /**
     * @return array<string, string>|null
     */
    private static function parseWithFormat(string $invoiceNumber, string $format): ?array
    {
        $pieces = preg_split(
            '/(\{[a-zA-Z0-9_]+\})/',
            $format,
            -1,
            PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY
        );

        if (! is_array($pieces) || $pieces === []) {
            return null;
        }

        $patterns = [
            'year' => '\d{4}',
            'month' => '\d{1,2}',
            'day' => '\d{1,2}',
            'serial' => '\d+',
            'register' => '[A-Za-z0-9._-]+',
            'store' => '[A-Za-z0-9._-]+',
        ];

        $pattern = '^';
        $groups = [];

        foreach ($pieces as $piece) {
            if (preg_match('/^\{([a-zA-Z0-9_]+)\}$/', $piece, $match)) {
                $token = $match[1];

                if (! isset($patterns[$token])) {
                    return null;
                }

                $group = 't'.count($groups);
                $groups[$group] = $token;
                $pattern .= '(?<'.$group.'>'.$patterns[$token].')';
            } else {
                $pattern .= preg_quote($piece, '/');
            }
        }

        $pattern .= '$';

        if (! preg_match('/'.$pattern.'/u', $invoiceNumber, $matches)) {
            return null;
        }

        $tokens = [];

        foreach ($groups as $group => $token) {
            $value = (string) ($matches[$group] ?? '');

            if ($value === '') {
                return null;
            }

            $tokens[$token] = $value;
        }

        return $tokens;
    }
}
