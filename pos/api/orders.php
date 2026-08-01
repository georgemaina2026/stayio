<?php
/**
 * Protech POS — pay-later orders & payment receiving.
 * An "order" is a bill with paymentStatus='unpaid' (or 'partial') linked to a
 * credit customer. Cashier receives payments (Cash / M-Pesa / Visa with swipe
 * receipt no) from the orders list; every receipt lands in
 * care_ke_hospitality_payments with its reference, and the bill's totals and
 * status update accordingly.
 */
require __DIR__ . '/bootstrap.php';
header('Content-Type: application/json');

$task = $_REQUEST['task'] ?? '';
switch ($task) {
    case 'listOrders':     listOrders($conn); break;
    case 'orderItems':     orderItems($conn); break;
    case 'receivePayment': receivePayment($conn); break;
    case 'mpesaLog':       mpesaLog($conn); break;
    default: echo json_encode(['failure' => true, 'msg' => 'Unknown task: ' . $task]);
}

function listOrders($conn) {
    $status = $conn->real_escape_string($_REQUEST['status'] ?? '');
    $s = $conn->real_escape_string($_REQUEST['search'] ?? '');
    $where = "WHERE 1=1";
    if ($status === 'open')      { $where .= " AND paymentStatus <> 'paid'"; }
    elseif ($status !== '' && $status !== 'all') { $where .= " AND paymentStatus = '$status'"; }
    if ($s !== '') { $where .= " AND (bill_number LIKE '%$s%' OR customer_name LIKE '%$s%')"; }
    $sql = "SELECT ID, bill_number, customer_name, servedBy, shift_no, `date`, total, total_paid,
                   (total - total_paid) AS balance, paymentStatus, payment_method
            FROM care_ke_hospitality_bills $where ORDER BY ID DESC LIMIT 300";
    $r = $conn->query($sql);
    $rows = []; if ($r) { while ($x = $r->fetch_assoc()) { $rows[] = $x; } }
    echo json_encode($rows, JSON_NUMERIC_CHECK);
}

function orderItems($conn) {
    $b = $conn->real_escape_string($_REQUEST['bill_number'] ?? '');
    $r = $conn->query("SELECT `Description`, quantity, price, total FROM care_ke_hospitality_billitems WHERE bill_number='$b' ORDER BY id");
    $rows = []; if ($r) { while ($x = $r->fetch_assoc()) { $rows[] = $x; } }
    echo json_encode($rows, JSON_NUMERIC_CHECK);
}

/**
 * Receive a payment against an order (or any bill).
 * POST: bill_number, method (Cash|Mpesa|Visa), amount, reference (mpesa code /
 * visa swipe receipt no), received_by.
 */
function receivePayment($conn) {
    $bill = $conn->real_escape_string($_POST['bill_number'] ?? '');
    $method = $conn->real_escape_string($_POST['method'] ?? 'Cash');
    $amount = (float)($_POST['amount'] ?? 0);
    $ref = $conn->real_escape_string($_POST['reference'] ?? '');
    $by = $conn->real_escape_string($_POST['received_by'] ?? ($_SESSION['sess_login_username'] ?? 'cashier'));
    if ($bill === '' || $amount <= 0) { echo json_encode(['failure' => true, 'msg' => 'Bill number and amount required']); return; }
    if ($method === 'Visa' && $ref === '') { echo json_encode(['failure' => true, 'msg' => 'Swipe receipt number required for Visa']); return; }

    $r = $conn->query("SELECT ID, total, total_paid, cash_paid, mpesa_paid, visa_paid FROM care_ke_hospitality_bills WHERE bill_number='$bill' ORDER BY ID DESC LIMIT 1");
    if (!$r || !$r->num_rows) { echo json_encode(['failure' => true, 'msg' => 'Order not found']); return; }
    $b = $r->fetch_assoc();
    $balance = (float)$b['total'] - (float)$b['total_paid'];
    if ($amount > $balance + 0.001) { echo json_encode(['failure' => true, 'msg' => 'Amount exceeds balance (KES ' . number_format($balance, 2) . ')']); return; }

    $conn->begin_transaction();
    $cash = $method === 'Cash' ? $amount : 0;
    $mpesa = $method === 'Mpesa' ? $amount : 0;
    $visa = $method === 'Visa' ? $amount : 0;
    $ok1 = $conn->query("INSERT INTO care_ke_hospitality_payments
        (bill_number, payment_date, payment_method, amount_paid, paid_by, reference_code, servedBy, cashPaid, mpesaPaid, eftPaid)
        VALUES ('$bill', NOW(), '$method', $amount, '$by', " . ($ref !== '' ? "'$ref'" : "NULL") . ", '$by', $cash, $mpesa, $visa)");

    $newPaid = (float)$b['total_paid'] + $amount;
    $newStatus = ($newPaid + 0.001 >= (float)$b['total']) ? 'paid' : 'partial';
    $ok2 = $conn->query("UPDATE care_ke_hospitality_bills SET
        total_paid = $newPaid,
        cash_paid = cash_paid + $cash,
        mpesa_paid = mpesa_paid + $mpesa,
        visa_paid = visa_paid + $visa,
        payment_method = '$method',
        paymentStatus = '$newStatus'
        WHERE ID = " . (int)$b['ID']);

    if ($ok1 && $ok2) { $conn->commit(); echo json_encode(['success' => true, 'newStatus' => $newStatus, 'balance' => (float)$b['total'] - $newPaid]); }
    else { $conn->rollback(); echo json_encode(['failure' => true, 'msg' => $conn->error]); }
}

/** M-Pesa Daraja message log (STK pushes + callback results). */
function mpesaLog($conn) {
    $r = $conn->query("SELECT id, transaction_id, mpesa_receipt_number, amount, phone_number, transaction_date, status, result_code, result_desc
                       FROM care_ke_hospitality_mpesaPayments ORDER BY id DESC LIMIT 300");
    $rows = []; if ($r) { while ($x = $r->fetch_assoc()) { $rows[] = $x; } }
    echo json_encode($rows, JSON_NUMERIC_CHECK);
}
