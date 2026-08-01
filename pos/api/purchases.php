<?php
/**
 * Protech POS — standalone Suppliers & Purchases dispatcher.
 * Clean, parameterized replacements for the legacy supplier/PO functions
 * (which had trailing-null arrays and mid-request $conn->close() quirks).
 */
require __DIR__ . '/bootstrap.php';   // provides $conn (mysqli) + $currUser
header('Content-Type: application/json');

$task = $_REQUEST['task'] ?? '';

switch ($task) {
    // ---- suppliers ----
    case 'getSuppliers':    getSuppliers($conn); break;
    case 'getSupplierType': getSupplierType($conn); break;
    case 'saveSupplier':    saveSupplier($conn); break;
    case 'updateSupplier':  updateSupplier($conn); break;
    case 'deleteSupplier':  deleteSupplier($conn); break;
    // ---- purchase orders ----
    case 'getPurchaseOrders': getPurchaseOrders($conn); break;
    case 'getOrderItems':     getOrderItems($conn); break;
    case 'createPurchaseOrder': createPurchaseOrder($conn); break;
    case 'receivePurchaseOrder': receivePurchaseOrder($conn, $currUser); break;
    default: echo json_encode(['failure' => true, 'msg' => 'Unknown task: ' . $task]);
}

/* ------------------------------------------------------------------ suppliers */
function getSuppliers($conn) {
    $s = $conn->real_escape_string($_REQUEST['searchParams'] ?? '');
    $where = "WHERE supplierno <> ''";
    if ($s !== '') { $where .= " AND (supplier LIKE '%$s%' OR supplierno LIKE '%$s%' OR mobile LIKE '%$s%')"; }
    $sql = "SELECT supplierno, supplier, TRIM(mobile) AS mobile, telephone, email,
                   supptype, paymentterms, city, country, currBalance, salesPerson
            FROM suppliers $where ORDER BY supplier ASC";
    $res = $conn->query($sql);
    $rows = [];
    if ($res) { while ($r = $res->fetch_assoc()) { $rows[] = $r; } }
    echo json_encode($rows, JSON_NUMERIC_CHECK);
}

function getSupplierType($conn) {
    $res = $conn->query("SELECT ID AS typeid, Description AS typename FROM suppliertype ORDER BY Description");
    $rows = [];
    if ($res) { while ($r = $res->fetch_assoc()) { $rows[] = $r; } }
    echo json_encode($rows, JSON_NUMERIC_CHECK);
}

function nextSupplierNo($conn) {
    $r = $conn->query("SELECT MAX(CAST(supplierno AS UNSIGNED)) AS mx FROM suppliers WHERE supplierno REGEXP '^[0-9]+$'");
    $mx = ($r && ($row = $r->fetch_assoc())) ? (int)$row['mx'] : 0;
    return (string)($mx + 1);
}

function supplierParams($conn) {
    return [
        'supplier'     => $conn->real_escape_string($_POST['supplier'] ?? ''),
        'mobile'       => $conn->real_escape_string($_POST['mobile'] ?? ''),
        'telephone'    => $conn->real_escape_string($_POST['telephone'] ?? ''),
        'email'        => $conn->real_escape_string($_POST['email'] ?? ''),
        'address'      => $conn->real_escape_string($_POST['address'] ?? ''),
        'city'         => $conn->real_escape_string($_POST['city'] ?? ''),
        'country'      => $conn->real_escape_string($_POST['country'] ?? ''),
        'supptype'     => $conn->real_escape_string($_POST['supptype'] ?? ''),
        'paymentterms' => $conn->real_escape_string($_POST['paymentterms'] ?? ''),
        'salesPerson'  => $conn->real_escape_string($_POST['salesPerson'] ?? ''),
    ];
}

function saveSupplier($conn) {
    $p = supplierParams($conn);
    if ($p['supplier'] === '') { echo json_encode(['failure' => true, 'msg' => 'Supplier name required']); return; }
    $no = trim($_POST['supplierno'] ?? '');
    if ($no === '') { $no = nextSupplierNo($conn); }
    $no = $conn->real_escape_string($no);

    $exists = $conn->query("SELECT 1 FROM suppliers WHERE supplierno='$no' LIMIT 1");
    if ($exists && $exists->num_rows > 0) { echo json_encode(['failure' => true, 'msg' => 'Supplier number already exists']); return; }

    $sql = "INSERT INTO suppliers (supplierno, supplier, mobile, telephone, email, address, city, country, supptype, paymentterms, salesPerson, suppliersince)
            VALUES ('$no','{$p['supplier']}','{$p['mobile']}','{$p['telephone']}','{$p['email']}','{$p['address']}','{$p['city']}','{$p['country']}','{$p['supptype']}','{$p['paymentterms']}','{$p['salesPerson']}', CURDATE())";
    if ($conn->query($sql)) { echo json_encode(['success' => true, 'supplierno' => $no, 'msg' => 'Supplier added']); }
    else { echo json_encode(['failure' => true, 'msg' => $conn->error]); }
}

function updateSupplier($conn) {
    $no = $conn->real_escape_string($_POST['supplierno'] ?? '');
    if ($no === '') { echo json_encode(['failure' => true, 'msg' => 'supplierno required']); return; }
    $p = supplierParams($conn);
    $sql = "UPDATE suppliers SET supplier='{$p['supplier']}', mobile='{$p['mobile']}', telephone='{$p['telephone']}',
                email='{$p['email']}', address='{$p['address']}', city='{$p['city']}', country='{$p['country']}',
                supptype='{$p['supptype']}', paymentterms='{$p['paymentterms']}', salesPerson='{$p['salesPerson']}'
            WHERE supplierno='$no'";
    if ($conn->query($sql)) { echo json_encode(['success' => true, 'supplierno' => $no, 'msg' => 'Supplier updated']); }
    else { echo json_encode(['failure' => true, 'msg' => $conn->error]); }
}

function deleteSupplier($conn) {
    $no = $conn->real_escape_string($_POST['supplierno'] ?? ($_REQUEST['supplierno'] ?? ''));
    if ($no === '') { echo json_encode(['failure' => true, 'msg' => 'supplierno required']); return; }
    if ($conn->query("DELETE FROM suppliers WHERE supplierno='$no'")) { echo json_encode(['success' => true]); }
    else { echo json_encode(['failure' => true, 'msg' => $conn->error]); }
}

/* ------------------------------------------------------------- purchase orders */
function getPurchaseOrders($conn) {
    $s = $conn->real_escape_string($_REQUEST['ordersParam'] ?? '');
    $status = $conn->real_escape_string($_REQUEST['orderStatus'] ?? '');
    $where = "WHERE s.supplier <> ''";
    if ($s !== '')      { $where .= " AND (p.orderno LIKE '%$s%' OR s.supplier LIKE '%$s%')"; }
    if ($status !== '') { $where .= " AND p.status='$status'"; }
    $sql = "SELECT p.orderno, p.supplierno, s.supplier, p.orderDate, p.deliverydate, p.status,
                   p.paymentterms, p.initiator,
                   COALESCE(SUM(d.quantityord * d.unitprice),0) AS total,
                   COALESCE(SUM(d.quantityrecd),0) AS received_qty,
                   COALESCE(SUM(d.quantityord),0) AS ordered_qty
            FROM purchorders p
            LEFT JOIN purchorderdetails d ON p.orderno=d.orderno
            LEFT JOIN suppliers s ON p.supplierno=s.supplierno
            $where
            GROUP BY p.orderno ORDER BY p.orderno DESC LIMIT 500";
    $res = $conn->query($sql);
    $rows = [];
    if ($res) { while ($r = $res->fetch_assoc()) { $rows[] = $r; } }
    echo json_encode($rows, JSON_NUMERIC_CHECK);
}

function getOrderItems($conn) {
    $orderno = (int)($_REQUEST['orderno'] ?? 0);
    $sql = "SELECT d.podetailitem, d.itemcode, d.itemdescription, d.quantityord, d.unitprice,
                   d.quantityrecd, (d.quantityord*d.unitprice) AS total, d.suppliersunit
            FROM purchorderdetails d WHERE d.orderno=$orderno ORDER BY d.podetailitem";
    $res = $conn->query($sql);
    $rows = [];
    if ($res) { while ($r = $res->fetch_assoc()) { $rows[] = $r; } }
    echo json_encode($rows, JSON_NUMERIC_CHECK);
}

function createPurchaseOrder($conn) {
    $data = json_decode(file_get_contents('php://input'), true);
    if (!$data) { $data = $_POST; }
    $supplierno = $conn->real_escape_string($data['supplierno'] ?? '');
    $initiator  = $conn->real_escape_string($data['initiator'] ?? ($_SESSION['sess_login_username'] ?? 'system'));
    $location   = $conn->real_escape_string($data['intostocklocation'] ?? 'MAIN');
    $terms      = $conn->real_escape_string($data['paymentterms'] ?? '');
    $items      = $data['items'] ?? [];
    if ($supplierno === '' || !count($items)) { echo json_encode(['failure' => true, 'msg' => 'Supplier and at least one item required']); return; }

    $conn->begin_transaction();
    try {
        $r = $conn->query("SELECT MAX(orderno) AS mx FROM purchorders");
        $orderno = (($r && ($row = $r->fetch_assoc())) ? (int)$row['mx'] : 0) + 1;

        $conn->query("INSERT INTO purchorders (orderno, supplierno, orderDate, initiator, intostocklocation, status, paymentterms, allowprint, stat_comment)
                      VALUES ($orderno, '$supplierno', NOW(), '$initiator', '$location', 'Pending', '$terms', 1, '')");

        foreach ($items as $it) {
            $code = $conn->real_escape_string($it['itemcode'] ?? '');
            $desc = $conn->real_escape_string($it['itemdescription'] ?? '');
            $qty  = (float)($it['quantityord'] ?? 0);
            $price = (float)($it['unitprice'] ?? 0);
            // podetailitem is a global AUTO_INCREMENT PK — let MySQL assign it.
            if (!$conn->query("INSERT INTO purchorderdetails (orderno, itemcode, itemdescription, quantityord, unitprice, quantityrecd, conversionfactor, completed)
                          VALUES ($orderno, '$code', '$desc', $qty, $price, 0, 1, 0)")) {
                throw new Exception($conn->error);
            }
        }
        $conn->commit();
        echo json_encode(['success' => true, 'orderno' => $orderno, 'msg' => 'Purchase order created']);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['failure' => true, 'msg' => $e->getMessage()]);
    }
}

function receivePurchaseOrder($conn, $currUser) {
    $orderno = (int)($_REQUEST['orderno'] ?? 0);
    if (!$orderno) { echo json_encode(['failure' => true, 'msg' => 'orderno required']); return; }

    $hdr = $conn->query("SELECT intostocklocation FROM purchorders WHERE orderno=$orderno LIMIT 1");
    if (!$hdr || $hdr->num_rows === 0) { echo json_encode(['failure' => true, 'msg' => 'Order not found']); return; }
    $loc = $hdr->fetch_assoc()['intostocklocation'] ?: 'MAIN';
    $loc = $conn->real_escape_string($loc);

    $conn->begin_transaction();
    try {
        $items = $conn->query("SELECT podetailitem, itemcode, quantityord, unitprice, quantityrecd FROM purchorderdetails WHERE orderno=$orderno");
        while ($it = $items->fetch_assoc()) {
            $code = $conn->real_escape_string($it['itemcode']);
            $outstanding = (float)$it['quantityord'] - (float)$it['quantityrecd'];
            if ($outstanding <= 0) continue;
            $price = (float)$it['unitprice'];

            // upsert stock on hand at the receiving location
            $ex = $conn->query("SELECT ID, quantity FROM care_ke_locstock WHERE stockid='$code' AND loccode='$loc' LIMIT 1");
            if ($ex && $ex->num_rows > 0) {
                $row = $ex->fetch_assoc();
                $newq = (float)$row['quantity'] + $outstanding;
                $conn->query("UPDATE care_ke_locstock SET quantity=$newq WHERE ID=" . (int)$row['ID']);
            } else {
                $newq = $outstanding;
                $conn->query("INSERT INTO care_ke_locstock (loccode, stockid, quantity) VALUES ('$loc','$code',$outstanding)");
            }

            // stock movement ledger
            $cu = $conn->real_escape_string($currUser);
            // type 12 = "Received Order from Supplier" (matches legacy convention)
            $conn->query("INSERT INTO care_ke_stockmovement (stockid, type, transno, loccode, trandate, price, reference, qty, newqoh, narrative, inputuser)
                          VALUES ('$code', 12, $orderno, '$loc', NOW(), $price, 'PO-$orderno received by $cu', $outstanding, $newq, 'Goods received', '$cu')");

            $conn->query("UPDATE purchorderdetails SET quantityrecd=quantityord, completed=1 WHERE orderno=$orderno AND podetailitem=" . (int)$it['podetailitem']);
        }
        $conn->query("UPDATE purchorders SET status='Completed', deliverydate=NOW() WHERE orderno=$orderno");
        $conn->commit();
        echo json_encode(['success' => true, 'msg' => 'Order received; stock updated']);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['failure' => true, 'msg' => $e->getMessage()]);
    }
}
