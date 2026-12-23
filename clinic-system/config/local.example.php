<?php
/**
 * Salin file ini menjadi config/local.php untuk konfigurasi lokal.
 * Jangan commit config/local.php ke GitHub.
 */
return [
    'db_host' => '127.0.0.1',
    'db_port' => '3306',
    'db_name' => 'clinic_db',
    'db_user' => 'root',
    'db_pass' => '',

    'base_url' => '/medibridge-eai/clinic-system',
    'middleware_base_url' => 'http://127.0.0.1/medibridge-eai/integration-middleware',

    // API Key untuk mengirim request ke Integration Middleware (server-side only)
    'middleware_api_key' => 'CHANGE_ME_CLINIC_TO_MIDDLEWARE_KEY',

    // API Key yang diterima Klinik dari Middleware saat webhook callback
    'clinic_api_key' => 'CHANGE_ME_MIDDLEWARE_TO_CLINIC_KEY',
];
