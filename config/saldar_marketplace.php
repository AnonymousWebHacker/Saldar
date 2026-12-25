<?php

return [
    'releases_file' => env('SALDAR_MARKETPLACE_RELEASES_FILE'),
    'public_keys' => json_decode((string) env('SALDAR_MARKETPLACE_PUBLIC_KEYS', '{}'), true) ?: [],
    'artifact_hosts' => array_filter(array_map('trim', explode(',', (string) env('SALDAR_MARKETPLACE_ARTIFACT_HOSTS', '')))),

    'modules' => [
        'sunat-manager' => [
            'module_name' => 'SunatManager',
            'name' => 'SUNAT Manager',
            'short_description' => 'Revisa comprobantes, gastos y conciliación tributaria peruana en un entorno de prueba.',
            'catalog_version' => '0.4.1',
        ],
        'payment-gateway-manager' => [
            'module_name' => 'PaymentGatewayManager',
            'name' => 'Payment Gateway Manager',
            'short_description' => 'Configura pasarelas por empresa y vincula los cobros confirmados con sus facturas.',
            'catalog_version' => '1.3.0',
        ],
        'sms-manager' => [
            'module_name' => 'SmsManager',
            'name' => 'SMS Manager',
            'short_description' => 'Envía avisos de facturas y recordatorios por SMS desde un teléfono Android vinculado.',
            'catalog_version' => '0.2.0',
        ],
        'invoice-designs' => [
            'module_name' => 'InvoiceDesigns',
            'name' => 'Invoice Designs',
            'short_description' => 'Personaliza el PDF de tus facturas con diseños predefinidos y vista previa.',
            'catalog_version' => '0.1.1',
        ],
    ],
];
