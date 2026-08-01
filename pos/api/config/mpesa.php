<?php
/**
 * Protech POS — M-Pesa (Safaricom Daraja) configuration.
 *
 * Credentials were previously hardcoded inside getPosFunctions.php. Move real
 * production values here and keep this file out of source control / web access.
 * `environment` toggles the sandbox vs production base URL.
 *
 * NOTE: sandbox values below are Safaricom's public test credentials — replace
 * consumerKey/consumerSecret/shortCode/passkey with your Daraja app's values
 * and set callbackURL to a public HTTPS endpoint reaching this app's
 * api/mpesa_callback.php before going live.
 */
return [
    'environment'    => 'sandbox', // 'sandbox' | 'production'

    'consumerKey'    => 'sRyjX6hnzeoFDuFA7taCoS0ylN0MPYBO4RGI4lCmzEHspIXx',
    'consumerSecret' => 'z6G3GSVFi4RpvULRVJzGMS5FzjGo1BNYlaWkjjd0oFzd1jIPOPJ1GxQ1EJaFMOv6',
    'shortCode'      => '174379',
    'passkey'        => 'bfb279f9aa9bdbcf158e97dd71a467cd2e0c893059b10f78e6b72ada1ed2c919',

    // Public HTTPS URL that Safaricom can POST the result to (api/mpesa_callback.php).
    'callbackURL'    => 'https://example.ngrok-free.app/pos/api/mpesa_callback.php',

    'urls' => [
        'sandbox'    => 'https://sandbox.safaricom.co.ke',
        'production' => 'https://api.safaricom.co.ke',
    ],
];
