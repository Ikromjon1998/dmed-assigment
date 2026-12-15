<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Storage Disk
    |--------------------------------------------------------------------------
    |
    | The filesystem disk that holds the uploaded images. It must not be
    | publicly reachable: files are only served through the API after an
    | ownership check. Any disk from config/filesystems.php works (e.g. "s3").
    |
    */

    'disk' => env('UPLOADS_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Upload Limits
    |--------------------------------------------------------------------------
    |
    | The size limit comes from the task (5 MB). The dimension limit protects
    | the workers from "decompression bombs": a small file can still decode
    | into a huge bitmap in memory.
    |
    */

    'max_kilobytes' => 5 * 1024,

    'max_dimension' => (int) env('UPLOADS_MAX_DIMENSION', 6000),

    'per_minute' => (int) env('UPLOADS_PER_MINUTE', 120),

    /*
    |--------------------------------------------------------------------------
    | Optimization
    |--------------------------------------------------------------------------
    |
    | Every new file is re-encoded to WebP by a queued job. JPEG sources use
    | the lossy quality below; PNG sources are encoded lossless. The result
    | replaces the original only when it is actually smaller.
    |
    */

    'optimization' => [
        'enabled' => (bool) env('UPLOADS_OPTIMIZE', true),
        'webp_quality' => (int) env('UPLOADS_WEBP_QUALITY', 82),
    ],

];
