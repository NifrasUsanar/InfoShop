<?php

$repository = env('UPDATE_REPOSITORY', 'NifrasUsanar/InfoShop');

return [
    /*
    |--------------------------------------------------------------------------
    | GitHub release source
    |--------------------------------------------------------------------------
    |
    | The update check and download always use the fixed repository and
    | manifest below. The browser never sends a download URL: the manifest
    | points at a release asset and the updater verifies that the asset is
    | from the configured repository before downloading it.
    |
    */

    'repository' => $repository,

    'manifest_url' => env(
        'UPDATE_MANIFEST_URL',
        "https://github.com/{$repository}/releases/latest/download/version.json"
    ),

    'allowed_download_prefixes' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env(
            'UPDATE_DOWNLOAD_PREFIXES',
            "https://github.com/{$repository}/releases/download/"
        ))
    ))),

    'cache_key' => 'infoshop:update-check',

    'cache_minutes' => (int) env('UPDATE_CACHE_MINUTES', 360),

    'connect_timeout' => (int) env('UPDATE_CONNECT_TIMEOUT', 10),

    'timeout' => (int) env('UPDATE_TIMEOUT', 600),

    'max_download_bytes' => (int) env('UPDATE_MAX_DOWNLOAD_BYTES', 250 * 1024 * 1024),

    'min_free_bytes' => 100 * 1024 * 1024,

    /*
    |--------------------------------------------------------------------------
    | Runtime folders
    |--------------------------------------------------------------------------
    |
    | The app-core release package carries only the Laravel runtime folders.
    | The updater replaces the same whitelist. User data (.env, storage,
    | uploads, custom CSS, public/storage) is never part of the package and
    | is preserved by the updater.
    |
    */

    'app_folders' => [
        'app',
        'bootstrap',
        'config',
        'database',
        'lang',
        'public',
        'resources',
        'routes',
        'vendor',
    ],

    'required_folders' => [
        'app',
        'bootstrap',
        'config',
        'database',
        'resources',
        'routes',
    ],

    // Folders whose old contents are removed before the new release is copied.
    // The others are merged so local additions survive.
    'replace_folders' => [
        'app',
        'config',
        'lang',
        'routes',
        'vendor',
    ],

    // Paths under public/ that belong to the installation, not the package.
    'preserve_public_paths' => [
        'storage',
        'hot',
        'build',
    ],

    'preserve_public_files' => [
        'css/custom.css',
    ],
];
