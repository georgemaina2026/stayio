<?php
/**
 * Protech POS — shifts, sessions & PIN dispatcher.
 * Model: a counter SHIFT (rec_type='shift') opened by the salesperson holds
 * many service-person SESSIONS (rec_type='session', shift_no = shift's id),
 * each opened/closed with a 4-digit PIN. Sales (care_ke_hospitality_bills)
 * carry shift_no + servedBy so shift/session Z-reports can be produced.
 */
require __DIR__ . '/bootstrap.php';   // $conn (mysqli) + session
header('Content-Type: application/json');

$task = $_REQUEST['task'] ?? '';
switch ($task) {
    case 'validatePin':   validatePin($conn); break;
    case 'listPinUsers':  listPinUsers($conn); break;
    case 'savePinUser':   savePinUser($conn); break;
    case 'deletePinUser': deletePinUser($conn); break;

    case 'openShift':     openShift($conn); break;
    case 'currentShift':  currentShift($conn); break;
    case 'closeShift':    closeShift($conn); break;

    case 'openSession':   openSession($conn); break;
    case 'closeSession':  closeSession($conn); break;
    case 'listSessions':  listSessions($conn); break;

    case 'shiftSummary':  echo json_encode(summary($conn, (int)($_REQUEST['shiftId'] ?? 0), null)); break;
    case 'sessionSummary':echo json_encode(summary($conn, (int)($_REQUEST['shiftId'] ?? 0), $_REQUEST['server'] ?? '')); break;
    case 'sessionsReport': sessionsReport($conn); break;
    case 'listShifts':     listShifts($conn); break;
    default: echo json_encode(['failure' => true, 'msg' => 'Unknown task: ' . $task]);
}

function validatePin($conn) {
    $pin = $conn->real_escape_string(trim($_REQUEST['pin'] ?? ''));
    if ($pin === '') { echo json_encode(['success' => false, 'msg' => 'PIN required']); return; }
    $r = $conn->query("SELECT id, username FROM posUsers WHERE pin = '$pin' LIMIT 1");
    if ($r && $r->num_rows) { $u = $r->fetch_assoc(); echo json_encode(['success' => true, 'username' => $u['username'], 'id' => $u['id']]); }
    else { echo json_encode(['success' => false, 'msg' => 'Incorrect PIN']); }
}

function listPinUsers($conn) {
    $r = $conn->query("SELECT id, username, pin, createdby, dateCreated FROM posUsers ORDER BY username");
    $rows = []; if ($r) { while ($x = $r->fetch_assoc()) { $rows[] = $x; } }
    echo json_encode($rows, JSON_NUMERIC_CHECK);
}
function savePinUser($conn) {
    $u = $conn->real_escape_string(trim($_POST['username'] ?? ''));
    $p = $conn->real_escape_string(trim($_POST['pin'] ?? ''));
    $by = $conn->real_escape_string($_SESSION['sess_login_username'] ?? 'admin');
    if ($u === '' || !preg_match('/^\d{4}$/', $p)) { echo json_encode(['failure' => true, 'msg' => 'Username and a 4-digit PIN required']); return; }
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) { $ok = $conn->query("UPDATE posUsers SET username='$u', pin='$p' WHERE id=$id"); }
    else {
        if ($conn->query("SELECT 1 FROM posUsers WHERE pin='$p'")->num_rows) { echo json_encode(['failure' => true, 'msg' => 'PIN already in use']); return; }
        $ok = $conn->query("INSERT INTO posUsers (username, pin, createdby, dateCreated) VALUES ('$u','$p','$by',NOW())");
    }
    echo json_encode($ok ? ['success' => true] : ['failure' => true, 'msg' => $conn->error]);
}
function deletePinUser($conn) {
    $id = (int)($_POST['id'] ?? 0);
    echo json_encode($conn->query("DELETE FROM posUsers WHERE id=$id") ? ['success' => true] : ['failure' => true]);
}

/* ---------------- shifts ---------------- */
function openShift($conn) {
    $by = $conn->real_escape_string($_POST['openBy'] ?? '');
    $ps = $conn->real_escape_string($_POST['pointSale'] ?? 'MAIN');
    $ob = (float)($_POST['opening_balance'] ?? 0);
    // reuse an already-open shift for this point of sale
    $r = $conn->query("SELECT sessionID FROM pos_sessions WHERE rec_type='shift' AND pointSale='$ps' AND shiftDayStatus='opened' ORDER BY sessionID DESC LIMIT 1");
    if ($r && $r->num_rows) { echo json_encode(['success' => true, 'shiftId' => (int)$r->fetch_assoc()['sessionID'], 'reused' => true]); return; }
    $ok = $conn->query("INSERT INTO pos_sessions (rec_type, openBy, openingDate, openingtime, pointSale, status, shiftDayStatus, opening_balance, nextBillNo)
                        VALUES ('shift','$by',CURDATE(),CURTIME(),'$ps','active','opened',$ob,0)");
    echo json_encode($ok ? ['success' => true, 'shiftId' => $conn->insert_id] : ['failure' => true, 'msg' => $conn->error]);
}
function currentShift($conn) {
    $ps = $conn->real_escape_string($_REQUEST['pointSale'] ?? 'MAIN');
    $r = $conn->query("SELECT sessionID AS shiftId, openBy, openingDate, openingtime FROM pos_sessions WHERE rec_type='shift' AND pointSale='$ps' AND shiftDayStatus='opened' ORDER BY sessionID DESC LIMIT 1");
    if ($r && $r->num_rows) { echo json_encode(array_merge(['success' => true], $r->fetch_assoc())); }
    else { echo json_encode(['success' => false]); }
}
function closeShift($conn) {
    $id = (int)($_POST['shiftId'] ?? 0);
    $by = $conn->real_escape_string($_SESSION['sess_login_username'] ?? ($_POST['closingBy'] ?? 'admin'));
    $sum = summary($conn, $id, null);
    // close the shift and any still-open sessions under it
    $conn->query("UPDATE pos_sessions SET status='closed', shiftDayStatus='closed', closing_date=NOW(), closingBy='$by' WHERE sessionID=$id");
    $conn->query("UPDATE pos_sessions SET status='closed', closing_date=NOW() WHERE rec_type='session' AND shift_no=$id AND status='active'");
    echo json_encode(['success' => true, 'summary' => $sum]);
}

/* ---------------- sessions ---------------- */
function openSession($conn) {
    $by = $conn->real_escape_string($_POST['openBy'] ?? '');
    $shift = (int)($_POST['shiftId'] ?? 0);
    $ps = $conn->real_escape_string($_POST['pointSale'] ?? 'MAIN');
    // resume an active session for this user under the shift, if any
    $r = $conn->query("SELECT sessionID FROM pos_sessions WHERE rec_type='session' AND shift_no=$shift AND openBy='$by' AND status='active' ORDER BY sessionID DESC LIMIT 1");
    if ($r && $r->num_rows) { echo json_encode(['success' => true, 'sessionId' => (int)$r->fetch_assoc()['sessionID'], 'reused' => true]); return; }
    $ok = $conn->query("INSERT INTO pos_sessions (rec_type, shift_no, openBy, openingDate, openingtime, pointSale, status, shiftDayStatus)
                        VALUES ('session',$shift,'$by',CURDATE(),CURTIME(),'$ps','active','opened')");
    echo json_encode($ok ? ['success' => true, 'sessionId' => $conn->insert_id] : ['failure' => true, 'msg' => $conn->error]);
}
function closeSession($conn) {
    $id = (int)($_POST['sessionId'] ?? 0);
    $r = $conn->query("SELECT openBy, shift_no FROM pos_sessions WHERE sessionID=$id LIMIT 1");
    $srv = ($r && $r->num_rows) ? $r->fetch_assoc() : ['openBy' => '', 'shift_no' => 0];
    $sum = summary($conn, (int)$srv['shift_no'], $srv['openBy']);
    $conn->query("UPDATE pos_sessions SET status='closed', closing_date=NOW() WHERE sessionID=$id");
    echo json_encode(['success' => true, 'summary' => $sum]);
}
function listSessions($conn) {
    $shift = (int)($_REQUEST['shiftId'] ?? 0);
    $r = $conn->query("SELECT sessionID, openBy, openingtime, closing_date, status FROM pos_sessions WHERE rec_type='session' AND shift_no=$shift ORDER BY sessionID DESC");
    $rows = []; if ($r) { while ($x = $r->fetch_assoc()) { $rows[] = $x; } }
    echo json_encode($rows, JSON_NUMERIC_CHECK);
}

/* ---------------- reports ---------------- */

/** Shifts list (for report pickers). */
function listShifts($conn) {
    $r = $conn->query("SELECT sessionID AS shiftId, openBy, pointSale, openingDate, openingtime, closing_date, shiftDayStatus
                       FROM pos_sessions WHERE rec_type='shift' ORDER BY sessionID DESC LIMIT 100");
    $rows = []; if ($r) { while ($x = $r->fetch_assoc()) { $rows[] = $x; } }
    echo json_encode($rows, JSON_NUMERIC_CHECK);
}

/**
 * Per-session report for a shift: one row per service-person session with
 * transaction counts and per-paymode totals. Bills are attributed to a
 * session by shift + servedBy + the session's open/close time window.
 * Optional filters: server (service person), payMode (Cash|Mpesa|Visa|order).
 */
function sessionsReport($conn) {
    $shiftId = (int)($_REQUEST['shiftId'] ?? 0);
    $server  = $conn->real_escape_string($_REQUEST['server'] ?? '');
    $payMode = $conn->real_escape_string($_REQUEST['payMode'] ?? '');
    if (!$shiftId) { echo json_encode([]); return; }

    $where = "rec_type='session' AND shift_no=$shiftId";
    if ($server !== '') { $where .= " AND openBy='$server'"; }
    $rs = $conn->query("SELECT sessionID, openBy, openingDate, openingtime, closing_date, status FROM pos_sessions WHERE $where ORDER BY sessionID");
    $rows = [];
    if ($rs) {
        while ($s = $rs->fetch_assoc()) {
            $srv = $conn->real_escape_string($s['openBy']);
            $from = $s['openingDate'] . ' ' . $s['openingtime'];
            $to = $s['closing_date'] ?: date('Y-m-d H:i:s');
            $bw = "shift_no=$shiftId AND servedBy='$srv' AND paymentStatus='paid'
                   AND `date` BETWEEN '" . $conn->real_escape_string($from) . "' AND '" . $conn->real_escape_string($to) . "'";
            if ($payMode !== '' && $payMode !== 'all') { $bw .= " AND payment_method='$payMode'"; }
            $t = $conn->query("SELECT COUNT(*) c, COALESCE(SUM(total_paid),0) t, COALESCE(SUM(cash_paid),0) cash,
                                      COALESCE(SUM(mpesa_paid),0) mpesa, COALESCE(SUM(visa_paid),0) visa
                               FROM care_ke_hospitality_bills WHERE $bw");
            $row = $t ? $t->fetch_assoc() : ['c' => 0, 't' => 0, 'cash' => 0, 'mpesa' => 0, 'visa' => 0];
            $rows[] = [
                'sessionID' => (int)$s['sessionID'], 'openBy' => $s['openBy'],
                'opened' => $from, 'closed' => $s['closing_date'], 'status' => $s['status'],
                'transactions' => (int)$row['c'], 'cash' => (float)$row['cash'],
                'mpesa' => (float)$row['mpesa'], 'visa' => (float)$row['visa'], 'total' => (float)$row['t'],
            ];
        }
    }
    echo json_encode($rows, JSON_NUMERIC_CHECK);
}

/* ---------------- Z-report summary ---------------- */
function summary($conn, $shiftId, $server) {
    $where = "shift_no='" . $conn->real_escape_string($shiftId) . "' AND paymentStatus='paid'";
    if ($server !== null && $server !== '') { $where .= " AND servedBy='" . $conn->real_escape_string($server) . "'"; }
    $payMode = isset($_REQUEST['payMode']) ? $conn->real_escape_string($_REQUEST['payMode']) : '';
    if ($payMode !== '' && $payMode !== 'all') { $where .= " AND payment_method='$payMode'"; }
    $tot = $conn->query("SELECT COUNT(*) c, COALESCE(SUM(total_paid),0) t, COALESCE(SUM(cash_paid),0) cash, COALESCE(SUM(mpesa_paid),0) mpesa, COALESCE(SUM(visa_paid),0) visa FROM care_ke_hospitality_bills WHERE $where");
    $row = $tot ? $tot->fetch_assoc() : ['c' => 0, 't' => 0, 'cash' => 0, 'mpesa' => 0, 'visa' => 0];
    $byServer = [];
    $s = $conn->query("SELECT servedBy, COUNT(*) c, COALESCE(SUM(total_paid),0) t FROM care_ke_hospitality_bills WHERE $where GROUP BY servedBy");
    if ($s) { while ($x = $s->fetch_assoc()) { $byServer[] = $x; } }
    return ['transactions' => (int)$row['c'], 'total' => (float)$row['t'], 'cash' => (float)$row['cash'], 'mpesa' => (float)$row['mpesa'], 'visa' => (float)$row['visa'], 'byServer' => $byServer];
}
