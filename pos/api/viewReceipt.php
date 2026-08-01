<?php
/**
 * Protech POS — public receipt viewer.
 * The QR code on a printed receipt points here; customers scan it with a
 * phone camera to see their receipt online. Renders phone-friendly HTML.
 */
error_reporting(E_COMPILE_ERROR | E_ERROR | E_CORE_ERROR);
require_once __DIR__ . '/roots.php';
require __DIR__ . '/conn.php';
$app = require __DIR__ . '/config/app.php';

$conn = mysqli_connect($HostName, $HostUser, $HostPass, $DatabaseName);
$bill = $conn ? $conn->real_escape_string($_GET['bill'] ?? '') : '';

$company = []; $b = null; $items = [];
if ($conn && $bill !== '') {
    $cr = $conn->query("SELECT CompanyName, PhysicalAddress, Address, Town, Tel, Email, Website, Footer_text, Thank_note FROM care_ke_company LIMIT 1");
    if ($cr && $cr->num_rows) { $company = $cr->fetch_assoc(); }
    $br = $conn->query("SELECT * FROM care_ke_hospitality_bills WHERE bill_number='$bill' ORDER BY ID DESC LIMIT 1");
    if ($br && $br->num_rows) { $b = $br->fetch_assoc(); }
    if ($b) {
        $ir = $conn->query("SELECT `Description`, quantity, price, total FROM care_ke_hospitality_billitems WHERE bill_number='$bill' ORDER BY id");
        if ($ir) { while ($row = $ir->fetch_assoc()) { $items[] = $row; } }
    }
}
function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES); }
function m($v) { return number_format((float)$v, 2); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Receipt <?= e($bill) ?> · <?= e($app['app_name']) ?></title>
<style>
body{font-family:'Courier New',monospace;background:#F4F6FB;margin:0;padding:16px;display:flex;justify-content:center}
.r{background:#fff;max-width:340px;width:100%;padding:20px;border-radius:12px;box-shadow:0 10px 30px rgba(30,30,70,.12);font-size:13px;color:#111}
h2{text-align:center;font-size:16px;margin:0 0 2px}
.c{text-align:center;margin:1px 0;color:#333}
hr{border:0;border-top:1px dashed #999;margin:10px 0}
table{width:100%;border-collapse:collapse}
td{padding:2px 0;vertical-align:top}
.q{text-align:center;width:28px}.rt{text-align:right}
thead td{border-bottom:1px dashed #999;font-weight:bold}
.tot div{display:flex;justify-content:space-between;padding:1px 0}
.g{font-weight:bold;font-size:15px}
.badge{display:inline-block;background:#14B8A6;color:#fff;border-radius:10px;padding:2px 12px;font-family:system-ui;font-size:12px;font-weight:700}
.badge.unpaid{background:#DC2626}
.f{text-align:center;margin-top:10px;color:#333}
.web{text-align:center;margin-top:8px;font-family:system-ui;font-size:11px;color:#6B7280}
</style>
</head>
<body>
<div class="r">
<?php if (!$b): ?>
    <h2><?= e($app['app_name']) ?></h2>
    <hr><div class="c">Receipt not found.</div>
<?php else: ?>
    <h2><?= e($company['CompanyName'] ?? $app['app_name']) ?></h2>
    <div class="c"><?= e(trim(($company['PhysicalAddress'] ?? '') . ', ' . ($company['Town'] ?? ''), ' ,')) ?></div>
    <?php if (!empty($company['Address'])): ?><div class="c"><?= e($company['Address']) ?></div><?php endif; ?>
    <div class="c">Tel: <?= e($company['Tel'] ?? '') ?></div>
    <?php if (!empty($company['Email'])): ?><div class="c"><?= e($company['Email']) ?></div><?php endif; ?>
    <hr>
    <div class="c">Receipt #<?= e($b['bill_number']) ?> &middot; <?= e($b['date']) ?></div>
    <div class="c">Served by: <?= e($b['servedBy']) ?> &middot; <?= e($b['point_sale']) ?></div>
    <div class="c" style="margin-top:6px"><span class="badge <?= $b['paymentStatus'] === 'paid' ? '' : 'unpaid' ?>"><?= e(strtoupper($b['paymentStatus'])) ?></span></div>
    <table style="margin-top:8px">
        <thead><tr><td>Item</td><td class="q">Qty</td><td class="rt">Price</td><td class="rt">Total</td></tr></thead>
        <tbody>
        <?php foreach ($items as $it): ?>
            <tr><td><?= e($it['Description']) ?></td><td class="q"><?= e($it['quantity']) ?></td>
                <td class="rt"><?= m($it['price']) ?></td><td class="rt"><?= m($it['total']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <hr>
    <div class="tot">
        <div class="g"><span>TOTAL</span><span>KES <?= m($b['total']) ?></span></div>
        <div><span>Paid (<?= e($b['payment_method']) ?>)</span><span><?= m($b['total_paid']) ?></span></div>
        <?php if ((float)$b['total'] - (float)$b['total_paid'] > 0.001): ?>
        <div><span>Balance due</span><span><?= m((float)$b['total'] - (float)$b['total_paid']) ?></span></div>
        <?php else: ?>
        <div><span>Change</span><span><?= m($b['change_due']) ?></span></div>
        <?php endif; ?>
    </div>
    <hr>
    <div class="f"><?= e($company['Thank_note'] ?? 'Thank you!') ?><br><?= e($company['Footer_text'] ?? '') ?></div>
<?php endif; ?>
    <div class="web"><?= e($app['copyright']) ?><br>
        Powered by <?= e($app['company']) ?> — <?= e($app['tagline']) ?><br>
        <?= e($app['address']) ?><br>
        <?= e($app['phone']) ?> &middot; <?= e($app['email']) ?><br>
        <?= e(preg_replace('#^https?://#', '', $app['website'])) ?> &middot; v<?= e($app['version']) ?></div>
</div>
</body>
</html>
