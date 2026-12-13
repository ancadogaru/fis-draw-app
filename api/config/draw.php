<?php

return [
    'drand' => [
        // quicknet: unchained BLS on G1, a new round every 3 seconds.
        'chain_hash' => env('DRAND_CHAIN_HASH', '52db9ba70e0cc0f6eaf7803dd07447a1f5477735fd3f661792ba94600c84e971'),
        'genesis_time' => (int) env('DRAND_GENESIS_TIME', 1692803367),
        'period' => (int) env('DRAND_PERIOD', 3),
        'relays' => array_values(array_filter(explode(',', env(
            'DRAND_RELAYS',
            'https://api.drand.sh,https://api2.drand.sh,https://api3.drand.sh,https://drand.cloudflare.com'
        )))),
    ],

    'signing' => [
        'key_path' => env('SIGNING_KEY_PATH', storage_path('app/keys/draw-signing.pem')),
    ],

    // Where audit:anchor writes the hourly audit-chain head. Production: an S3 bucket with
    // Object Lock (needs league/flysystem-aws-s3-v3 and the AWS_* settings for the s3 disk).
    'audit_anchor_disk' => env('AUDIT_ANCHOR_DISK', 'local'),

    'ceremony' => [
        'window_minutes' => (int) env('CEREMONY_WINDOW_MINUTES', 10),
        // How long the press waits for the first drand round after it (rounds come every 3 s).
        'reveal_wait_seconds' => (int) env('CEREMONY_REVEAL_WAIT_SECONDS', 10),
    ],

    'fis_api' => [
        'base_url' => env('FIS_API_URL', 'https://api.fis-ski.com'),
        'token' => env('FIS_API_TOKEN'),
    ],
];
