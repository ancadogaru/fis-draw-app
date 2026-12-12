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

    'fis_api' => [
        'base_url' => env('FIS_API_URL', 'https://api.fis-ski.com'),
        'token' => env('FIS_API_TOKEN'),
    ],
];
