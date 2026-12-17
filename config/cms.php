<?php

return [

    // One install = one client site. Its name, used when the site is first created.
    'site' => [
        'name' => env('CMS_SITE_NAME') ?: env('APP_NAME', 'CMS'),
        // Name the demo seeder gives the site: a fictional studio, unless CMS_SITE_NAME is set.
        'demo_name' => env('CMS_SITE_NAME') ?: 'Oficina Norte',
    ],

    // Proxies in front of the app (TRUSTED_PROXIES): IPs or ranges separated by commas, or "*".
    // Their X-Forwarded-For/-Proto headers are believed, so request()->ip() is the visitor's (bootstrap/app.php).
    'trusted_proxies' => env('TRUSTED_PROXIES'),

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
        // Sign-in, "forgot password" and "reset password": per email and IP...
        'login_attempts_per_minute' => 5,
        // ...and per IP alone, for someone who tries many emails from the same address.
        'login_attempts_per_ip_per_minute' => 20,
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
        // Largest file an editor can upload, in KB: 20 MB by default, for the slideshow's short videos.
        // PHP's upload_max_filesize and post_max_size must allow it too (see .env.example).
        'max_kb' => (int) env('CMS_MEDIA_MAX_KB', 20480),
        'extensions' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'pdf', 'mp4', 'webm'],
        // Widths of the smaller WebP copies made of each JPEG, PNG and WebP image (App\Support\ImageVariants), for
        // srcset: a phone gets the 480 or 960, a large screen the 1600 or 2400. Only the ones narrower than the image.
        'image_widths' => [480, 960, 1600, 2400],
        'image_quality' => 80,
        // Days a deleted file stays in the trash before cms:media-purge takes it off the disk.
        // Pages and entries in the trash stay until someone restores them or deletes them for good.
        'trash_days' => 30,
    ],

];
