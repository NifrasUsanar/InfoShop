<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Paths and runtime switches
    |--------------------------------------------------------------------------
    |
    | The installer touches these files during the wizard. They are
    | configurable so tests can point at a temporary environment without
    | modifying the real .env or storage directory.
    |
    */
    'env_path' => base_path('.env'),
    'env_example_path' => base_path('.env.example'),
    'marker_path' => storage_path('installed'),
    // Stable cookie name while the wizard runs: APP_NAME (and therefore
    // Laravel's default session cookie name) changes on the Settings step,
    // which would otherwise drop the wizard session.
    'session_cookie' => 'infoshop_installer_session',
    'create_storage_link' => true,
    'barcode_template_path' => resource_path('views/templates/barcode-template-simple.html'),

    // Existing test suite boots a fake app; installer-gate tests enable this.
    'gate_in_tests' => false,

    /*
    |--------------------------------------------------------------------------
    | Server Requirements
    |--------------------------------------------------------------------------
    |
    | This is the list of server requirements that will be checked during
    | the installation process.
    |
    */
    'requirements' => [
        'php_version' => '8.2',
        'mysql_version' => '8.0',
        'extensions' => [
            'bcmath',
            'ctype',
            'fileinfo',
            'json',
            'mbstring',
            'openssl',
            'pdo',
            'pdo_mysql',
            'tokenizer',
            'xml',
            'curl',
            'zip',
            'gd',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Folder Permissions
    |--------------------------------------------------------------------------
    |
    | This is the list of folders that need to be writable during installation.
    |
    */
    'permissions' => [
        'storage/framework/' => '775',
        'storage/logs/' => '775',
        'bootstrap/cache/' => '775',
    ],

    /*
    |--------------------------------------------------------------------------
    | Database Drivers
    |--------------------------------------------------------------------------
    |
    | Supported database drivers for installation.
    |
    */
    'database_drivers' => [
        'mysql' => 'MySQL',
    ],

    /*
    |--------------------------------------------------------------------------
    | Default Currency Settings
    |--------------------------------------------------------------------------
    */
    'default_currency' => [
        'currency_symbol' => 'Rs.',
        'currency_code' => 'LKR',
        'symbol_position' => 'before',
        'decimal_separator' => '.',
        'thousands_separator' => ',',
        'decimal_places' => '2',
        'negative_format' => 'minus',
        'show_currency_code' => 'no',
    ],

    /*
    |--------------------------------------------------------------------------
    | Default Settings
    |--------------------------------------------------------------------------
    */
    'default_settings' => [
        'shop_logo' => 'infoshop-logo.png',
        'sale_receipt_note' => 'Thank you for your business!',
        'sale_print_padding_right' => '35',
        'sale_print_padding_left' => '2',
        'sale_print_font' => 'Arial, sans-serif',
        'auto_open_print_dialog' => '0',
        'show_barcode_store' => 'on',
        'show_barcode_product_price' => 'on',
        'show_barcode_product_name' => 'on',
        'product_code_increment' => '1000',
        'modules' => 'Cheques',
        'misc_settings' => [
            'optimize_image_size' => '0.5',
            'optimize_image_width' => '400',
            'cheque_alert' => '2',
            'product_alert' => '1',
        ],
        'barcode_settings' => [
            'format' => 'CODE128',
            'width' => 2,
            'height' => 35,
            'fontSize' => 14,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Installation Steps
    |--------------------------------------------------------------------------
    */
    'steps' => [
        'welcome' => 'Welcome',
        'requirements' => 'Server Requirements',
        'database' => 'Database Setup',
        'settings' => 'Application Settings',
        'store' => 'Store & Currency',
        'admin' => 'Admin Account',
        'install' => 'Installation',
        'complete' => 'Complete',
    ],
];
