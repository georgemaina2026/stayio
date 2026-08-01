<?php
/**
 * Protech POS — application identity & deployment configuration.
 * Referenced by receipts (QR + branding), the login footer, and anywhere the
 * public URL is needed. Details sourced from protechconcepts.co.ke.
 */
return [
    'app_name'   => 'Protech POS',
    'version'    => '1.0.0',
    'company'    => 'Protech Concepts Limited',
    'tagline'    => 'Innovative Smart Solutions',
    'address'    => 'Pride Tower, Woodvale Groove, Westlands, Nairobi, Kenya',
    'pobox'      => 'P.O. Box 50728-00100, GPO Nairobi',
    'phone'      => '+254 722 361 118 | +254 720 692 433',
    'email'      => 'info@protechconcepts.co.ke',
    'reg_no'     => 'PVT-MKU2Z2Z',
    'kra_pin'    => 'P051701466D',
    'website'    => 'https://protechconcepts.co.ke',
    // Public URL where this app is (or will be) hosted:
    'app_url'    => 'https://pos.protechconcepts.co.ke',
    'copyright'  => '© ' . date('Y') . ' Protech Concepts Limited. All rights reserved.',
];
