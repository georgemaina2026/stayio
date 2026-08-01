<?php
/**
 * Protech POS — Home dashboard aggregate endpoint.
 * One call returns every dashlet: sales KPIs, pay-mode split, sales by staff,
 * top items, stock position (value + low stock), credits outstanding, a
 * 14-day trend, and a simple month-end projection.
 */
require __DIR__ . '/bootstrap.php';   // $conn
header('Content-Type: application/json');

function q1($conn, $sql, $def = []) {
    $r = $conn->query($sql);
    return ($r && $r->num_rows) ? $r->fetch_assoc() : $def;
}
function qa($conn, $sql) {
    $rows = [];
    $r = $conn->query($sql);
    if ($r) { while ($x = $r->fetch_assoc()) { $rows[] = $x; } }
    return $rows;
}

$today = date('Y-m-d');
$monthStart = date('Y-m-01');
$paid = "paymentStatus='paid'";

/* ---- sales KPIs ---- */
$t = q1($conn, "SELECT COUNT(*) c, COALESCE(SUM(total_paid),0) t FROM care_ke_hospitality_bills WHERE $paid AND DATE(`date`)='$today'", ['c'=>0,'t'=>0]);
$m = q1($conn, "SELECT COUNT(*) c, COALESCE(SUM(total_paid),0) t FROM care_ke_hospitality_bills WHERE $paid AND DATE(`date`)>='$monthStart'", ['c'=>0,'t'=>0]);

/* ---- pay-mode split (this month) ---- */
$pay = q1($conn, "SELECT COALESCE(SUM(cash_paid),0) cash, COALESCE(SUM(mpesa_paid),0) mpesa, COALESCE(SUM(visa_paid),0) visa
                  FROM care_ke_hospitality_bills WHERE $paid AND DATE(`date`)>='$monthStart'", ['cash'=>0,'mpesa'=>0,'visa'=>0]);

/* ---- sales by staff (this month) ---- */
$staff = qa($conn, "SELECT servedBy, COUNT(*) txns, COALESCE(SUM(total_paid),0) total
                    FROM care_ke_hospitality_bills WHERE $paid AND DATE(`date`)>='$monthStart'
                    GROUP BY servedBy ORDER BY total DESC LIMIT 8");

/* ---- sales by category (this month, for the pie chart) ---- */
$byCat = qa($conn, "SELECT COALESCE(c.item_Cat,'Other') name, SUM(i.total) revenue
                    FROM care_ke_hospitality_billitems i
                    JOIN care_ke_hospitality_bills b ON i.bill_number=b.bill_number
                    LEFT JOIN care_tz_drugsandservices d ON i.Description = d.item_description
                    LEFT JOIN care_tz_itemscat c ON d.category = c.catID
                    WHERE b.$paid AND DATE(b.`date`)>='$monthStart'
                    GROUP BY c.item_Cat ORDER BY revenue DESC LIMIT 8");

/* ---- top items by quantity & revenue (this month) ---- */
$top = qa($conn, "SELECT i.Description name, SUM(i.quantity) qty, SUM(i.total) revenue
                  FROM care_ke_hospitality_billitems i
                  JOIN care_ke_hospitality_bills b ON i.bill_number=b.bill_number
                  WHERE b.$paid AND DATE(b.`date`)>='$monthStart'
                  GROUP BY i.Description ORDER BY revenue DESC LIMIT 8");

/* ---- stock position ---- */
$stock = q1($conn, "SELECT COUNT(DISTINCT l.stockid) items, COALESCE(SUM(l.quantity),0) units,
                           COALESCE(SUM(l.quantity * COALESCE(d.buying_price,0)),0) cost_value,
                           COALESCE(SUM(l.quantity * COALESCE(NULLIF(d.selling_price,0), d.unit_price, 0)),0) sell_value
                    FROM care_ke_locstock l JOIN care_tz_drugsandservices d ON l.stockid=d.partcode
                    WHERE l.quantity > 0", ['items'=>0,'units'=>0,'cost_value'=>0,'sell_value'=>0]);
$low = qa($conn, "SELECT l.stockid, d.item_description, l.loccode, l.quantity, l.reorderlevel
                  FROM care_ke_locstock l JOIN care_tz_drugsandservices d ON l.stockid=d.partcode
                  WHERE l.reorderlevel > 0 AND l.quantity <= l.reorderlevel
                  ORDER BY (l.quantity / NULLIF(l.reorderlevel,0)) ASC LIMIT 8");
$lowCount = q1($conn, "SELECT COUNT(*) c FROM care_ke_locstock l WHERE l.reorderlevel > 0 AND l.quantity <= l.reorderlevel", ['c'=>0]);

/* ---- credits (pay-later) outstanding ---- */
$credit = q1($conn, "SELECT COUNT(*) c, COALESCE(SUM(total-total_paid),0) t
                     FROM care_ke_hospitality_bills WHERE paymentStatus <> 'paid' AND total > total_paid", ['c'=>0,'t'=>0]);
$debtors = qa($conn, "SELECT customer_name, COALESCE(SUM(total-total_paid),0) balance, COUNT(*) orders
                      FROM care_ke_hospitality_bills WHERE paymentStatus <> 'paid' AND total > total_paid
                      GROUP BY customer_name ORDER BY balance DESC LIMIT 6");

/* ---- 30-day trend ---- */
$trend = qa($conn, "SELECT DATE(`date`) d, COALESCE(SUM(total_paid),0) t
                    FROM care_ke_hospitality_bills WHERE $paid AND `date` >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
                    GROUP BY DATE(`date`) ORDER BY d");

/* ---- projection: average of last 30 trading days → month-end estimate ---- */
$avgRow = q1($conn, "SELECT COALESCE(AVG(dt),0) a FROM (
                        SELECT COALESCE(SUM(total_paid),0) dt FROM care_ke_hospitality_bills
                        WHERE $paid AND `date` >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                        GROUP BY DATE(`date`)) x", ['a'=>0]);
$daysInMonth = (int)date('t');
$dayOfMonth = (int)date('j');
$avgDaily = (float)$avgRow['a'];
$projMonth = (float)$m['t'] + $avgDaily * max(0, $daysInMonth - $dayOfMonth);

echo json_encode([
    'success' => true,
    'today'   => ['sales' => (float)$t['t'], 'txns' => (int)$t['c']],
    'month'   => ['sales' => (float)$m['t'], 'txns' => (int)$m['c']],
    'paymode' => ['cash' => (float)$pay['cash'], 'mpesa' => (float)$pay['mpesa'], 'visa' => (float)$pay['visa']],
    'staff'   => $staff,
    'byCategory' => $byCat,
    'topItems'=> $top,
    'stock'   => ['items' => (int)$stock['items'], 'units' => (float)$stock['units'],
                  'cost_value' => (float)$stock['cost_value'], 'sell_value' => (float)$stock['sell_value'],
                  'low_count' => (int)$lowCount['c'], 'low' => $low],
    'credit'  => ['open_orders' => (int)$credit['c'], 'outstanding' => (float)$credit['t'], 'debtors' => $debtors],
    'trend'   => $trend,
    'projection' => ['avg_daily' => $avgDaily, 'month_end' => $projMonth,
                     'days_elapsed' => $dayOfMonth, 'days_in_month' => $daysInMonth],
], JSON_NUMERIC_CHECK);
