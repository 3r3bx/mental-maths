<?php
/*
 * Watch Vault settings.
 *
 * Copy this file to config.php and change what you need. Anything you leave
 * out of config.php keeps the value below. With no config.php at all, the
 * app runs on SQLite with these defaults.
 */
return [
    'app_name' => 'Watch Vault',

    'db' => [
        // 'sqlite' (a single file, no server needed) or 'mysql' (MySQL or MariaDB).
        'driver' => 'sqlite',

        // SQLite: where the database file lives. The folder must be writable
        // by the web server. Keep it out of reach of the web (data/ ships with
        // an .htaccess that blocks it, but outside the web root is best).
        'sqlite_path' => __DIR__ . '/data/watchvault.sqlite',

        // MySQL / MariaDB: create an empty database first; the app makes its tables.
        'host'    => 'localhost',
        'port'    => 3306,
        'name'    => 'watchvault',
        'user'    => '',
        'pass'    => '',
        'charset' => 'utf8mb4',
    ],

    // Largest photo accepted, in megabytes. PHP's own upload_max_filesize and
    // post_max_size must be at least this big (see .user.ini and .htaccess).
    'max_image_mb' => 30,

    // Longest side, in pixels, of the display copy and the thumbnail that are
    // made from each photo. The original is always kept as it was uploaded.
    'medium_px' => 1600,
    'thumb_px'  => 480,

    'session_name' => 'watchvault',
];
