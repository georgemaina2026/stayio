<?php
/**
 * Protech POS — QR code image endpoint.
 * GET data=<text> [&size=4] → PNG. Used on printed receipts ("scan with your
 * phone"). Uses the bundled phpqrcode library — no external service.
 */
error_reporting(E_COMPILE_ERROR | E_ERROR | E_CORE_ERROR);
require_once __DIR__ . '/../classes/phpqrcode/qrlib.php';

$data = $_GET['data'] ?? '';
$size = min(10, max(2, (int)($_GET['size'] ?? 4)));
if ($data === '') { http_response_code(400); exit('data required'); }

header('Content-Type: image/png');
header('Cache-Control: public, max-age=86400');
QRcode::png($data, false, QR_ECLEVEL_M, $size, 1);
