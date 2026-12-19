<?php

return [
    'gateway_companies' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('GATEWAY_RECEIPT_COMPANY_IDS', '')),
    ))),
];
