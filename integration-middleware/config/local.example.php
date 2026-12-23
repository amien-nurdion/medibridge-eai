<?php
/**
 * Salin menjadi config/local.php untuk konfigurasi lokal. Jangan commit ke GitHub.
 */
return [
    'db_host' => '127.0.0.1',
    'db_port' => '3306',
    'db_name' => 'integration_db',
    'db_user' => 'root',
    'db_pass' => '',

    'base_url' => '/medibridge-eai/integration-middleware',
    'clinic_base_url' => 'http://127.0.0.1/medibridge-eai/clinic-system',
    'pharmacy_base_url' => 'http://127.0.0.1:5000',

    // API Key masuk dari Klinik -> Middleware
    'clinic_inbound_api_key' => 'CHANGE_ME_CLINIC_TO_MIDDLEWARE_KEY',
    // API Key keluar dari Middleware -> Callback Klinik
    'clinic_outbound_api_key' => 'CHANGE_ME_MIDDLEWARE_TO_CLINIC_KEY',
    // API Key keluar dari Middleware -> API Farmasi
    'pharmacy_outbound_api_key' => 'CHANGE_ME_MW_TO_PHARMACY_KEY',
    // API Key masuk dari Webhook Farmasi -> Middleware
    'pharmacy_webhook_api_key' => 'CHANGE_ME_PHARMACY_TO_MW_KEY',
];
