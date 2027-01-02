<?php

return [

    /*
    |--------------------------------------------------------------------------
    | POS mode
    |--------------------------------------------------------------------------
    |
    | "master" - a standalone installation. It owns its data and, when counters
    |            are registered against it, acts as the sync hub for them.
    |
    | "client" - an offline counter. It mirrors a master and pushes its own sales
    |            back to it.
    |
    | The launcher writes these values into the generated .env.
    |
    */

    'mode' => env('POS_MODE', 'master'),

    /*
    |--------------------------------------------------------------------------
    | The shop's public address
    |--------------------------------------------------------------------------
    |
    | The address the counters of the shop reach this master at. The launcher
    | writes its local address (`http://<lan-ip>:<port>`) into POS_SHOP_URL; the
    | shop owner may override it on the Counters page (the `shop_url` setting).
    | The setup codes carry it, so a counter needs no password of the master.
    |
    */

    'shop_url' => env('POS_SHOP_URL'),

    /*
    |--------------------------------------------------------------------------
    | Master connection (client mode only)
    |--------------------------------------------------------------------------
    |
    | The url of the master this counter mirrors, the id this counter is known by
    | and the token that proves it. The token is a Sanctum personal access
    | token issued by the master's admin.
    |
    */

    'master_url' => env('POS_MASTER_URL'),

    /*
    | Should an HTTPS master present a certificate this machine trusts?
    |
    | True by default: the certificate is what proves the counter is talking
    | to its own master. A shop that runs its master with a self-signed
    | certificate turns this off; the launcher writes the same choice into
    | the environment as POS_VERIFY_TLS.
    */

    'verify_tls' => (bool) env('POS_VERIFY_TLS', true),

    'client_id' => env('POS_CLIENT_ID'),

    'client_token' => env('POS_API_TOKEN'),

    /*
    |--------------------------------------------------------------------------
    | Register and store
    |--------------------------------------------------------------------------
    |
    | The register this counter invoices under and the store it belongs to. Both
    | are assigned by the master when the counter is registered; the client
    | caches them after the handshake. They are only read from the
    | environment as a dev rig override - the launcher does not write them.
    |
    */

    'register_no' => env('POS_REGISTER_NO'),

    'store_id' => env('POS_STORE_ID'),

    /*
    |--------------------------------------------------------------------------
    | Sync
    |--------------------------------------------------------------------------
    |
    | How often the counter pulls from the master, in minutes.
    |
    */

    'sync_interval_minutes' => (int) env('POS_SYNC_INTERVAL_MINUTES', 5),

    /*
    |--------------------------------------------------------------------------
    | Replicated tables
    |--------------------------------------------------------------------------
    |
    | The tables a client mirrors from its master. Everything the application
    | owns is replicated - the client's database is a copy of the master's -
    | except the tables listed below, which are either machine local or
    | dangerous to hand out.
    |
    | The master owns the data; a client only creates sales and its own
    | contacts.
    |
    */

    'replicable_tables' => [
        'activity_log',
        'attachments',
        'authentication_log',
        'cash_logs',
        'charges',
        'cheques',
        'collection_product',
        'collections',
        'contacts',
        'custom_fields',
        'employee_balance_logs',
        'employees',
        'expenses',
        'inventory_item_stores',
        'inventory_items',
        'inventory_transaction_items',
        'inventory_transactions',
        'loyalty_point_transactions',
        'model_has_permissions',
        'model_has_roles',
        'permissions',
        'payment_methods',
        'product_batches',
        'product_stocks',
        'products',
        'purchase_items',
        'purchase_transactions',
        'purchases',
        'quantity_adjustments',
        'quotation_items',
        'quotations',
        'registers',
        'reload_and_bill_metas',
        'role_has_permissions',
        'roles',
        'sale_adjustments',
        'sale_items',
        'sale_templates',
        'sales',
        'settings',
        'shifts',
        'held_carts',
        'stores',
        'transactions',
        'users',
    ],

    /*
    |--------------------------------------------------------------------------
    | Excluded tables
    |--------------------------------------------------------------------------
    |
    | Never replicated. A counter that received these could impersonate another
    | counter, hijack a master session, run the master's queue jobs or replay a
    | password reset.
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Master-only sections
    |--------------------------------------------------------------------------
    |
    | The sections only a master has. A client mirrors the data of these
    | sections from its master, so it does not show them in its navigation:
    | charges, collections, expenses, purchases, settings and users are the
    | master's business.
    |
    | Contacts are not in this list: a counter creates its own customers and
    | vendors - a walk-in customer of a sale - and those go up to the master
    | with the sale.
    |
    | Products are not in this list either: a counter looks its products up -
    | the price on the shelf is the price of the master - so it shows the
    | product page.
    |
    | The names are the permission names the navigation uses, so one list
    | drives it.
    |
    | A client may not change master-owned data wherever it meets it: the
    | pages are read-only (resources/js/Components/MasterOnly.jsx) and the
    | server refuses every write with a 403 (RequireMasterMode).
    |
    */

    'master_only_sections' => [
        'charges',
        'collections',
        'custom_fields',
        'expenses',
        'payment_methods',
        'purchases',
        'transfers',
        'settings',
        'users',
    ],

    'excluded_tables' => [
        'cache',
        'cache_locks',
        'failed_jobs',
        'job_batches',
        'jobs',
        'migrations',
        'password_reset_tokens',
        'personal_access_tokens',
        'sessions',
        'telescope_entries',
        'telescope_entries_relations',
    ],

];
