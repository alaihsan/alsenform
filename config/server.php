<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Server Settings File
    |--------------------------------------------------------------------------
    |
    | What the installer and the page Alamat Server save: when the application
    | was installed and how it is opened from the internet. A file, not a
    | table, so it is known before the database is and on every request.
    |
    */

    'settings_path' => env('SERVER_SETTINGS_PATH', storage_path('app/private/server.json')),

    /*
    |--------------------------------------------------------------------------
    | Installer
    |--------------------------------------------------------------------------
    |
    | A server without any account opens the installer (/pasang) by itself, for
    | who holds the setup code. It closes for good once the admin is made.
    |
    */

    'installer' => (bool) env('SERVER_INSTALLER', true),

    /*
    |--------------------------------------------------------------------------
    | Address On The School Network
    |--------------------------------------------------------------------------
    |
    | Inside the package (docker/compose.yaml) the application cannot see the
    | address of the computer it runs on, so install.sh gives it here, with
    | the port students open. Leave both empty when the application runs on
    | the computer itself: the addresses are then read from its network cards.
    |
    */

    'lan_addresses' => env('SERVER_LAN_ADDRESSES', ''),

    'lan_port' => env('SERVER_LAN_PORT'),

    /*
    |--------------------------------------------------------------------------
    | Package
    |--------------------------------------------------------------------------
    |
    | Whether the application runs from the one-package installer, where the
    | database, HTTPS, the scheduler and the tunnel come with it.
    |
    */

    'is_package' => (bool) env('SERVER_PACKAGE', false),

    // Whether the ports of a domain that leads straight here (80 and 443) are open on the computer.
    'has_public_ports' => (bool) env('SERVER_PUBLIC_PORTS', false),

    /*
    |--------------------------------------------------------------------------
    | Where The Tunnel Leads
    |--------------------------------------------------------------------------
    |
    | The address on this computer that "php artisan tunnel:run" (Cloudflare
    | Tunnel) hands visitors to: lan:serve, or the web server of the package.
    |
    */

    'tunnel_target' => env('TUNNEL_TARGET', 'http://localhost:'.env('SERVER_PORT', 2026)),

    'cloudflared' => env('CLOUDFLARED_BINARY', 'cloudflared'),

    'tunnel_metrics' => env('TUNNEL_METRICS_ADDRESS', '127.0.0.1:20242'),

];
