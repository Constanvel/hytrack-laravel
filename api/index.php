<?php

// Titik masuk (entry point) di Vercel. Sistem file fungsinya hanya bisa ditulis di /tmp, jadi
// semua file yang ditulis Laravel saat berjalan diarahkan ke sana. Vercel juga tidak punya langkah
// migrasi saat deploy, jadi setiap instance baru memigrasi database sendiri (config/hytrack.php). Env var asli tetap diutamakan.
$defaults = [
    'HYTRACK_AUTO_MIGRATE' => 'true',
    'APP_CONFIG_CACHE' => '/tmp/config.php',
    'APP_EVENTS_CACHE' => '/tmp/events.php',
    'APP_PACKAGES_CACHE' => '/tmp/packages.php',
    'APP_ROUTES_CACHE' => '/tmp/routes.php',
    'APP_SERVICES_CACHE' => '/tmp/services.php',
    'VIEW_COMPILED_PATH' => '/tmp/views',
    'LOG_CHANNEL' => 'stderr',
];

foreach ($defaults as $key => $value) {
    if (getenv($key) === false) {
        putenv("$key=$value");
        $_ENV[$key] = $_SERVER[$key] = $value;
    }
}

require __DIR__.'/../public/index.php';
