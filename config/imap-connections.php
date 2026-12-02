<?php

return [
    'allowed_endpoints' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('IMAP_ALLOWED_ENDPOINTS', '')),
    ))),
];
