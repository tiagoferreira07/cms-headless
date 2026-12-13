<?php

return [

    // One install = one client site. Its name, used when the site is first created.
    'site' => [
        'name' => env('CMS_SITE_NAME') ?: env('APP_NAME', 'CMS'),
        // Name the demo seeder gives the site: a fictional studio, unless CMS_SITE_NAME is set.
        'demo_name' => env('CMS_SITE_NAME') ?: 'Oficina Norte',
    ],

    // HSTS on https responses also covers subdomains. Turn off (CMS_HSTS_INCLUDE_SUBDOMAINS=false)
    // when the client's domain has subdomains that still have no HTTPS.
    'hsts_include_subdomains' => (bool) env('CMS_HSTS_INCLUDE_SUBDOMAINS', true),

    'demo' => [
        // Password of the demo users (admin and editor). Empty: the seeder makes a random one and prints it.
        'password' => env('CMS_DEMO_PASSWORD'),
    ],

    // Public API: requests per minute for each API key.
    'api' => [
        'rate_limit' => (int) env('CMS_API_RATE_LIMIT', 120),
        'max_per_page' => 100,
        'cache_seconds' => (int) env('CMS_API_CACHE_SECONDS', 60),
    ],

    'admin' => [
        'login_attempts_per_minute' => 5,
    ],

    'webhooks' => [
        // Allow http:// and private/local addresses (for local development only).
        'allow_private' => (bool) env('CMS_WEBHOOKS_ALLOW_PRIVATE', false),
    ],

    'pages' => [
        // Layouts a page can use (resources/views/site/<template>.blade.php). Add more per client.
        'templates' => ['default'],
    ],

    'media' => [
        'disk' => env('CMS_MEDIA_DISK', 'public'),
        'max_kb' => (int) env('CMS_MEDIA_MAX_KB', 10240),
        'extensions' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'pdf', 'mp4', 'webm'],
    ],

];
