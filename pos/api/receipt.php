<?php
/**
 * Protech POS — receipt data endpoint.
 * Returns company header + bill + line items for a bill_number as JSON.
 * The front-end renders a print-friendly (thermal-style) receipt from this.
 */
error_reporting(E_COMPILE_ERROR | E_ERROR | E_CORE_ERROR);
ini_set('display_errors', 0);
require_once 'roots.php';
require 'conn.php';
header('Content-Type: application/json');

$conn = mysqli_connect($HostName, $HostUser, $HostPass, $DatabaseName);
$bill = $conn->real_escape_string($_REQUEST['bill_number'] ?? '');
if ($bill === '') { echo json_encode(['failure' => true, 'msg' => 'bill_number required']); exit; }

$company = [];
$cr = $conn->query("SELECT CompanyName, PhysicalAddress, Address, Town, Tel, Email, Website, Footer_text, Thank_note FROM care_ke_company LIMIT 1");
if ($cr && $cr->num_rows) { $company = $cr->fetch_assoc(); }

$b = null;
$br = $conn->query("SELECT bill_number, customer_name, servedBy, point_sale, `date`, subtotal, discount, tax, total, total_paid, cash_paid, mpesa_paid, change_due, payment_method, paymentStatus
                    FROM care_ke_hospitality_bills WHERE bill_number = '$bill' ORDER BY ID DESC LIMIT 1");
if ($br && $br->num_rows) { $b = $br->fetch_assoc(); }
if (!$b) { echo json_encode(['failure' => true, 'msg' => 'Bill not found']); exit; }

$items = [];
$ir = $conn->query("SELECT `Description`, quantity, price, total FROM care_ke_hospitality_billitems WHERE bill_number = '$bill' ORDER BY id");
if ($ir) { while ($row = $ir->fetch_assoc()) { $items[] = $row; } }

// App identity for receipt branding + the QR target URL.
$app = require __DIR__ . '/config/app.php';
$appInfo = [
    'company'   => $app['company'],
    'tagline'   => $app['tagline'],
    'address'   => $app['address'],
    'pobox'     => $app['pobox'],
    'phone'     => $app['phone'],
    'email'     => $app['email'],
    'website'   => $app['website'],
    'app_url'   => $app['app_url'],
    'version'   => $app['version'],
    'copyright' => $app['copyright'],
    // Public link a customer's phone opens when scanning the receipt QR:
    'receipt_url' => rtrim($app['app_url'], '/') . '/api/viewReceipt.php?bill=' . urlencode($bill),
];

echo json_encode(['success' => true, 'company' => $company, 'bill' => $b, 'items' => $items, 'app' => $appInfo], JSON_NUMERIC_CHECK);
