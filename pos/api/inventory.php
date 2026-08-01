<?php
/**
 * Protech POS — inventory operations dispatcher.
 *  - Admin stock adjustments (breakage/expiry/count corrections), audited in
 *    care_ke_adjustments AND care_ke_stockmovement.
 *  - Store→counter transfers: counter staff request items, the person in
 *    charge actions the transfer; both stock rows update and two movement
 *    ledger rows (out/in) are written.
 *
 * POS-native movement type codes (ledger starts empty in protech_pos):
 *   20 = adjustment, 21 = transfer out, 22 = transfer in.
 */
require __DIR__ . '/bootstrap.php';   // $conn + $_SESSION + $currUser
header('Content-Type: application/json');

$task = $_REQUEST['task'] ?? '';
switch ($task) {
    case 'adjustStock':    adjustStock($conn, $currUser); break;
    case 'adjustmentLog':  adjustmentLog($conn); break;
    case 'createRequest':  createRequest($conn, $currUser); break;
    case 'listRequests':   listRequests($conn); break;
    case 'actionRequest':  actionRequest($conn, $currUser); break;
    case 'directTransfer': directTransfer($conn, $currUser); break;
    case 'movementLog':    movementLog($conn); break;
    case 'itemStatement':  itemStatement($conn); break;
    case 'stockValuation': stockValuation($conn); break;
    default: echo json_encode(['failure' => true, 'msg' => 'Unknown task: ' . $task]);
}

function isAdmin() {
    return (string)($_SESSION['userGroup'] ?? '') === '1';
}

/** Set an item's quantity at a location; requires an admin session. */
function adjustStock($conn, $currUser) {
    if (!isAdmin()) { echo json_encode(['failure' => true, 'msg' => 'Only an administrator can adjust stock. Log in as admin.']); return; }
    $code = $conn->real_escape_string($_POST['partcode'] ?? '');
    $loc  = $conn->real_escape_string($_POST['loccode'] ?? '');
    $newQty = (float)($_POST['new_qty'] ?? -1);
    $reason = $conn->real_escape_string(trim($_POST['reason'] ?? ''));
    if ($code === '' || $loc === '' || $newQty < 0 || $reason === '') {
        echo json_encode(['failure' => true, 'msg' => 'Item, location, new quantity and reason are all required']); return;
    }
    $r = $conn->query("SELECT ID, quantity FROM care_ke_locstock WHERE stockid='$code' AND loccode='$loc' LIMIT 1");
    if (!$r || !$r->num_rows) { echo json_encode(['failure' => true, 'msg' => 'No stock row for that item/location']); return; }
    $row = $r->fetch_assoc();
    $prev = (float)$row['quantity'];
    $delta = $newQty - $prev;
    $cu = $conn->real_escape_string($currUser);

    $conn->begin_transaction();
    $ok1 = $conn->query("UPDATE care_ke_locstock SET quantity=$newQty WHERE ID=" . (int)$row['ID']);
    $ok2 = $conn->query("INSERT INTO care_ke_adjustments (item_number, st_id, prev_qty, new_qty, user, adjDate, adjTime, Reason)
                         VALUES ('$code','$loc',$prev,$newQty,'$cu',CURDATE(),CURTIME(),'$reason')");
    $ok3 = $conn->query("INSERT INTO care_ke_stockmovement (stockid, type, transno, loccode, trandate, price, reference, qty, newqoh, narrative, inputuser)
                         VALUES ('$code', 20, 0, '$loc', NOW(), 0, 'ADJ: $reason', $delta, $newQty, 'Stock adjustment', '$cu')");
    if ($ok1 && $ok2 && $ok3) { $conn->commit(); echo json_encode(['success' => true, 'prev' => $prev, 'now' => $newQty]); }
    else { $conn->rollback(); echo json_encode(['failure' => true, 'msg' => $conn->error]); }
}

function adjustmentLog($conn) {
    $r = $conn->query("SELECT a.ID, a.item_number, d.item_description, a.st_id, a.prev_qty, a.new_qty,
                              (a.new_qty - a.prev_qty) AS delta, a.user, a.adjDate, a.adjTime, a.Reason
                       FROM care_ke_adjustments a
                       LEFT JOIN care_tz_drugsandservices d ON a.item_number = d.partcode
                       ORDER BY a.ID DESC LIMIT 300");
    $rows = []; if ($r) { while ($x = $r->fetch_assoc()) { $rows[] = $x; } }
    echo json_encode($rows, JSON_NUMERIC_CHECK);
}

/** Counter person asks the store for items. */
function createRequest($conn, $currUser) {
    $code = $conn->real_escape_string($_POST['partcode'] ?? '');
    $desc = $conn->real_escape_string($_POST['item_description'] ?? '');
    $from = $conn->real_escape_string($_POST['from_loc'] ?? 'MAIN');
    $to   = $conn->real_escape_string($_POST['to_loc'] ?? 'BAR');
    $qty  = (float)($_POST['qty'] ?? 0);
    $cu = $conn->real_escape_string($currUser);
    if ($code === '' || $qty <= 0) { echo json_encode(['failure' => true, 'msg' => 'Item and quantity required']); return; }
    if ($from === $to) { echo json_encode(['failure' => true, 'msg' => 'From and To locations must differ']); return; }
    $ok = $conn->query("INSERT INTO pos_stock_requests (partcode, item_description, from_loc, to_loc, qty, requested_by)
                        VALUES ('$code','$desc','$from','$to',$qty,'$cu')");
    echo json_encode($ok ? ['success' => true, 'id' => $conn->insert_id] : ['failure' => true, 'msg' => $conn->error]);
}

function listRequests($conn) {
    $status = $conn->real_escape_string($_REQUEST['status'] ?? '');
    $where = $status !== '' && $status !== 'all' ? "WHERE status='$status'" : '';
    $r = $conn->query("SELECT * FROM pos_stock_requests $where ORDER BY id DESC LIMIT 300");
    $rows = []; if ($r) { while ($x = $r->fetch_assoc()) { $rows[] = $x; } }
    echo json_encode($rows, JSON_NUMERIC_CHECK);
}

/** Person in charge approves (transfers) or rejects a request. */
function actionRequest($conn, $currUser) {
    $id = (int)($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? '';
    $cu = $conn->real_escape_string($currUser);
    $r = $conn->query("SELECT * FROM pos_stock_requests WHERE id=$id AND status='pending' LIMIT 1");
    if (!$r || !$r->num_rows) { echo json_encode(['failure' => true, 'msg' => 'Request not found or already actioned']); return; }
    $req = $r->fetch_assoc();

    if ($action === 'reject') {
        $conn->query("UPDATE pos_stock_requests SET status='rejected', actioned_by='$cu', actioned_at=NOW() WHERE id=$id");
        echo json_encode(['success' => true, 'status' => 'rejected']); return;
    }
    $res = performTransfer($conn, $req['partcode'], $req['from_loc'], $req['to_loc'], (float)$req['qty'], $cu, 'REQ#' . $id);
    if ($res === true) {
        $conn->query("UPDATE pos_stock_requests SET status='transferred', actioned_by='$cu', actioned_at=NOW() WHERE id=$id");
        echo json_encode(['success' => true, 'status' => 'transferred']);
    } else { echo json_encode(['failure' => true, 'msg' => $res]); }
}

/** In-charge moves stock immediately (no request step). */
function directTransfer($conn, $currUser) {
    $code = $conn->real_escape_string($_POST['partcode'] ?? '');
    $from = $conn->real_escape_string($_POST['from_loc'] ?? '');
    $to   = $conn->real_escape_string($_POST['to_loc'] ?? '');
    $qty  = (float)($_POST['qty'] ?? 0);
    if ($code === '' || $from === '' || $to === '' || $qty <= 0) { echo json_encode(['failure' => true, 'msg' => 'Item, locations and quantity required']); return; }
    if ($from === $to) { echo json_encode(['failure' => true, 'msg' => 'From and To locations must differ']); return; }
    $res = performTransfer($conn, $code, $from, $to, $qty, $conn->real_escape_string($currUser), 'DIRECT');
    echo json_encode($res === true ? ['success' => true] : ['failure' => true, 'msg' => $res]);
}

/** Atomic stock move: decrement source, increment destination, ledger both. */
function performTransfer($conn, $code, $from, $to, $qty, $cu, $ref) {
    $code = $conn->real_escape_string($code);
    $from = $conn->real_escape_string($from);
    $to = $conn->real_escape_string($to);

    $src = $conn->query("SELECT ID, quantity FROM care_ke_locstock WHERE stockid='$code' AND loccode='$from' LIMIT 1");
    if (!$src || !$src->num_rows) { return "No stock row for $code at $from"; }
    $s = $src->fetch_assoc();
    if ((float)$s['quantity'] < $qty) { return 'Insufficient stock at ' . $from . ' (have ' . $s['quantity'] . ', need ' . $qty . ')'; }

    $conn->begin_transaction();
    $newFrom = (float)$s['quantity'] - $qty;
    $ok = $conn->query("UPDATE care_ke_locstock SET quantity=$newFrom WHERE ID=" . (int)$s['ID']);

    $dst = $conn->query("SELECT ID, quantity FROM care_ke_locstock WHERE stockid='$code' AND loccode='$to' LIMIT 1");
    if ($dst && $dst->num_rows) {
        $d = $dst->fetch_assoc();
        $newTo = (float)$d['quantity'] + $qty;
        $ok = $ok && $conn->query("UPDATE care_ke_locstock SET quantity=$newTo WHERE ID=" . (int)$d['ID']);
    } else {
        $newTo = $qty;
        $ok = $ok && $conn->query("INSERT INTO care_ke_locstock (loccode, stockid, quantity) VALUES ('$to','$code',$qty)");
    }

    $ok = $ok && $conn->query("INSERT INTO care_ke_stockmovement (stockid, type, transno, loccode, trandate, price, reference, qty, newqoh, narrative, inputuser)
                               VALUES ('$code', 21, 0, '$from', NOW(), 0, 'XFER $from->$to $ref', -$qty, $newFrom, 'Transfer out', '$cu')");
    $ok = $ok && $conn->query("INSERT INTO care_ke_stockmovement (stockid, type, transno, loccode, trandate, price, reference, qty, newqoh, narrative, inputuser)
                               VALUES ('$code', 22, 0, '$to', NOW(), 0, 'XFER $from->$to $ref', $qty, $newTo, 'Transfer in', '$cu')");

    if ($ok) { $conn->commit(); return true; }
    $conn->rollback(); return $conn->error ?: 'Transfer failed';
}

/** Single Item Statement: full movement history for one item (running QOH per location). */
function itemStatement($conn) {
    $code = $conn->real_escape_string($_REQUEST['partcode'] ?? '');
    if ($code === '') { echo json_encode(['failure' => true, 'msg' => 'partcode required']); return; }
    // opening/current position per location
    $stock = [];
    $s = $conn->query("SELECT loccode, quantity FROM care_ke_locstock WHERE stockid='$code'");
    if ($s) { while ($x = $s->fetch_assoc()) { $stock[] = $x; } }
    // sales of this item (billitems match on description)
    $d = $conn->query("SELECT item_description, buying_price, selling_price, unit_price FROM care_tz_drugsandservices WHERE partcode='$code' LIMIT 1");
    $item = ($d && $d->num_rows) ? $d->fetch_assoc() : null;
    $moves = [];
    $m = $conn->query("SELECT trandate, type, loccode, qty, newqoh, reference, narrative, inputuser
                       FROM care_ke_stockmovement WHERE stockid='$code' ORDER BY stkmoveno DESC LIMIT 300");
    if ($m) { while ($x = $m->fetch_assoc()) { $moves[] = $x; } }
    $sold = ['qty' => 0, 'revenue' => 0];
    if ($item) {
        $desc = $conn->real_escape_string($item['item_description']);
        $sq = $conn->query("SELECT COALESCE(SUM(i.quantity),0) q, COALESCE(SUM(i.total),0) t
                            FROM care_ke_hospitality_billitems i
                            JOIN care_ke_hospitality_bills b ON i.bill_number=b.bill_number
                            WHERE i.Description='$desc' AND b.paymentStatus='paid'");
        if ($sq && $sq->num_rows) { $r = $sq->fetch_assoc(); $sold = ['qty' => (float)$r['q'], 'revenue' => (float)$r['t']]; }
    }
    echo json_encode(['success' => true, 'item' => $item, 'stock' => $stock, 'movements' => $moves, 'sold' => $sold], JSON_NUMERIC_CHECK);
}

/** Stock valuation: on-hand × buying price per item/location. */
function stockValuation($conn) {
    $r = $conn->query("SELECT l.stockid, d.item_description, c.item_Cat AS category, l.loccode, l.quantity,
                              COALESCE(d.buying_price,0) AS buying_price,
                              (l.quantity * COALESCE(d.buying_price,0)) AS buy_value,
                              COALESCE(NULLIF(d.selling_price,0), d.unit_price, 0) AS selling_price,
                              (l.quantity * COALESCE(NULLIF(d.selling_price,0), d.unit_price, 0)) AS sell_value
                       FROM care_ke_locstock l
                       JOIN care_tz_drugsandservices d ON l.stockid=d.partcode
                       LEFT JOIN care_tz_itemscat c ON d.category=c.catID
                       WHERE l.quantity > 0
                       ORDER BY d.item_description, l.loccode");
    $rows = []; if ($r) { while ($x = $r->fetch_assoc()) { $rows[] = $x; } }
    echo json_encode($rows, JSON_NUMERIC_CHECK);
}

function movementLog($conn) {
    $r = $conn->query("SELECT m.stkmoveno, m.stockid, d.item_description, m.type, m.loccode, m.trandate,
                              m.reference, m.qty, m.newqoh, m.narrative, m.inputuser
                       FROM care_ke_stockmovement m
                       LEFT JOIN care_tz_drugsandservices d ON m.stockid = d.partcode
                       ORDER BY m.stkmoveno DESC LIMIT 300");
    $rows = []; if ($r) { while ($x = $r->fetch_assoc()) { $rows[] = $x; } }
    echo json_encode($rows, JSON_NUMERIC_CHECK);
}
