<?php

declare(strict_types=1);

return [
    'timezone' => env('GRAPHER_TIMEZONE', 'Asia/Jakarta'),
    'rrd_dir' => env('GRAPHER_RRD_DIR'),
    'rrdtool' => env('GRAPHER_RRDTOOL', 'rrdtool'),
    'rrdcached' => env('GRAPHER_RRDCACHED'),
    'vite_dev_server' => env('GRAPHER_VITE_DEV_SERVER'),
    'cache_ttl_seconds' => (int) env('GRAPHER_CACHE_TTL_SECONDS', 30),
    'cache_stale_seconds' => (int) env('GRAPHER_CACHE_STALE_SECONDS', 120),
    'rrd_timeout_seconds' => (int) env('GRAPHER_RRD_TIMEOUT_SECONDS', 5),
    'rrd_concurrency' => (int) env('GRAPHER_RRD_CONCURRENCY', 4),
    // 0 = auto (2 x RRD step + 60s grace). Set > 0 to force a fixed threshold in seconds.
    'staleness_seconds' => (int) env('GRAPHER_STALENESS_SECONDS', 0),
    'max_custom_days' => (int) env('GRAPHER_MAX_CUSTOM_DAYS', 31),
];
