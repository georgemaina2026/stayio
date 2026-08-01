<?php
/**
 * Protech POS — customer management (credit customers).
 * Each customer is linked to the service person (posUsers.username) who
 * serves them; balance tracks outstanding pay-later orders.
 */
require __DIR__ . '/bootstrap.php';
header('Content-Type: application/json');

$task = $_REQUEST['task'] ?? '';
switch ($task) {
    case 'getCustomers':   getCustomers($conn); break;
    case 'saveCustomer':   saveCustomer($conn); break;
    case 'deleteCustomer': deleteCustomer($conn); break;
    case 'customerStatement': customerStatement($conn); break;
    default: echo json_encode(['failure' => true, 'msg' => 'Unknown task: ' . $task]);
}

function getCustomers($conn) {
    $s = $conn->real_escape_string($_REQUEST['search'] ?? '');
    $where = "WHERE status <> 'deleted'";
    if ($s !== '') { $where .= " AND (customer_name LIKE '%$s%' OR phone LIKE '%$s%')"; }
    // live outstanding balance from unpaid/partial orders
    $sql = "SELECT c.*, COALESCE((SELECT SUM(b.total - b.total_paid) FROM care_ke_hospitality_bills b
                                   WHERE b.customer_name = c.customer_name AND b.paymentStatus <> 'paid'), 0) AS outstanding
            FROM pos_customers c $where ORDER BY c.customer_name";
    $r = $conn->query($sql);
    $rows = []; if ($r) { while ($x = $r->fetch_assoc()) { $rows[] = $x; } }
    echo json_encode($rows, JSON_NUMERIC_CHECK);
}

function saveCustomer($conn) {
    $id = (int)($_POST['id'] ?? 0);
    $n  = $conn->real_escape_string(trim($_POST['customer_name'] ?? ''));
    $p  = $conn->real_escape_string($_POST['phone'] ?? '');
    $idn = $conn->real_escape_string($_POST['id_number'] ?? '');
    $cl = (float)($_POST['credit_limit'] ?? 0);
    $sb = $conn->real_escape_string($_POST['served_by'] ?? '');
    $by = $conn->real_escape_string($_SESSION['sess_login_username'] ?? 'admin');
    if ($n === '') { echo json_encode(['failure' => true, 'msg' => 'Customer name required']); return; }
    if ($id > 0) {
        $ok = $conn->query("UPDATE pos_customers SET customer_name='$n', phone='$p', id_number='$idn', credit_limit=$cl, served_by='$sb' WHERE id=$id");
    } else {
        $ok = $conn->query("INSERT INTO pos_customers (customer_name, phone, id_number, credit_limit, served_by, created_by) VALUES ('$n','$p','$idn',$cl,'$sb','$by')");
    }
    echo json_encode($ok ? ['success' => true, 'id' => ($id ?: $conn->insert_id)] : ['failure' => true, 'msg' => $conn->error]);
}

function deleteCustomer($conn) {
    $id = (int)($_POST['id'] ?? 0);
    echo json_encode($conn->query("UPDATE pos_customers SET status='deleted' WHERE id=$id") ? ['success' => true] : ['failure' => true]);
}

/** All bills + payments for one customer (the "customer statement"). */
function customerStatement($conn) {
    $n = $conn->real_escape_string($_REQUEST['customer_name'] ?? '');
    $bills = [];
    $r = $conn->query("SELECT bill_number, `date`, total, total_paid, (total-total_paid) AS balance, paymentStatus, servedBy
                       FROM care_ke_hospitality_bills WHERE customer_name='$n' ORDER BY ID DESC LIMIT 300");
    if ($r) { while ($x = $r->fetch_assoc()) { $bills[] = $x; } }
    echo json_encode(['success' => true, 'bills' => $bills], JSON_NUMERIC_CHECK);
}
