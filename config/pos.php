<?php

return [

    /*
    |--------------------------------------------------------------------------
    | POS mode
    |--------------------------------------------------------------------------
    |
    | "master" — a standalone installation. It owns its data and, when tills are
    |            registered against it, acts as the sync hub for them.
    |
    | "client" — an offline till. It mirrors a master and pushes its own sales
    |            back to it.
    |
    | The launcher writes these values into the generated .env.
    |
    */

    'mode' => env('POS_MODE', 'master'),

    /*
    |--------------------------------------------------------------------------
    | Master connection (client mode only)
    |--------------------------------------------------------------------------
    */

    'master_url' => env('POS_MASTER_URL'),

    'client_id' => env('POS_CLIENT_ID'),

    'client_token' => env('POS_API_TOKEN'),

    /*
    |--------------------------------------------------------------------------
    | Register
    |--------------------------------------------------------------------------
    |
    | The register this till invoices under. Assigned by the master when the
    | till is registered; the client caches it after the handshake. Leave it
    | empty to fall back to the store's own register.
    |
    */

    'register_no' => env('POS_REGISTER_NO'),

];
