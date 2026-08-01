<?php
/**
 * Protech POS — system admin dispatcher.
 * Manage login users (user_list), and view/force-close shifts & sessions.
 * PIN users are handled by sessions.php (listPinUsers/savePinUser/deletePinUser).
 */
require __DIR__ . '/bootstrap.php';   // $conn + session
header('Content-Type: application/json');

$task = $_REQUEST['task'] ?? '';
switch ($task) {
    case 'getUsers':      getUsers($conn); break;
    case 'saveUser':      saveUser($conn); break;
    case 'deleteUser':    deleteUser($conn); break;
    case 'resetPassword': resetPassword($conn); break;
    case 'getSessions':   getSessions($conn); break;
    case 'forceClose':    forceClose($conn); break;
    default: echo json_encode(['failure' => true, 'msg' => 'Unknown task: ' . $task]);
}

function getUsers($conn) {
    $r = $conn->query("SELECT ID, username, CONCAT(FirstName,' ',lastName) AS fullname, FirstName, lastName,
                              UserGroup, Email, loginStatus, lastLoginDate, locked_until
                       FROM user_list WHERE deleted=0 ORDER BY username");
    $rows = []; if ($r) { while ($x = $r->fetch_assoc()) { $rows[] = $x; } }
    echo json_encode($rows, JSON_NUMERIC_CHECK);
}

function saveUser($conn) {
    $u  = $conn->real_escape_string(trim($_POST['username'] ?? ''));
    $fn = $conn->real_escape_string($_POST['FirstName'] ?? '');
    $ln = $conn->real_escape_string($_POST['lastName'] ?? '');
    $ug = $conn->real_escape_string($_POST['UserGroup'] ?? '1');
    $em = $conn->real_escape_string($_POST['Email'] ?? '');
    $id = (int)($_POST['ID'] ?? 0);
    if ($u === '') { echo json_encode(['failure' => true, 'msg' => 'Username required']); return; }

    if ($id > 0) {
        $ok = $conn->query("UPDATE user_list SET username='$u', FirstName='$fn', lastName='$ln', UserGroup='$ug', Email='$em' WHERE ID=$id");
        // optional password change
        if (!empty($_POST['password'])) {
            $p = md5($_POST['password']);
            $conn->query("UPDATE user_list SET Password='$p' WHERE ID=$id");
        }
    } else {
        if ($conn->query("SELECT 1 FROM user_list WHERE username='$u' AND deleted=0")->num_rows) { echo json_encode(['failure' => true, 'msg' => 'Username already exists']); return; }
        $p = md5($_POST['password'] ?? 'changeme');
        $ok = $conn->query("INSERT INTO user_list (username, Password, FirstName, lastName, UserGroup, Email, deleted, failed_attempts)
                            VALUES ('$u','$p','$fn','$ln','$ug','$em',0,0)");
    }
    echo json_encode($ok ? ['success' => true] : ['failure' => true, 'msg' => $conn->error]);
}

function deleteUser($conn) {
    $id = (int)($_POST['ID'] ?? 0);
    $by = $conn->real_escape_string($_SESSION['sess_login_username'] ?? 'admin');
    echo json_encode($conn->query("UPDATE user_list SET deleted=1, deletedAt=NOW(), deletedBy='$by' WHERE ID=$id")
        ? ['success' => true] : ['failure' => true]);
}

function resetPassword($conn) {
    $id = (int)($_POST['ID'] ?? 0);
    $p = md5($_POST['password'] ?? 'changeme');
    echo json_encode($conn->query("UPDATE user_list SET Password='$p', failed_attempts=0, locked_until=NULL WHERE ID=$id")
        ? ['success' => true] : ['failure' => true]);
}

function getSessions($conn) {
    $r = $conn->query("SELECT sessionID, rec_type, shift_no, openBy, pointSale, openingDate, openingtime,
                              closing_date, status, shiftDayStatus
                       FROM pos_sessions ORDER BY sessionID DESC LIMIT 200");
    $rows = []; if ($r) { while ($x = $r->fetch_assoc()) { $rows[] = $x; } }
    echo json_encode($rows, JSON_NUMERIC_CHECK);
}

function forceClose($conn) {
    $id = (int)($_POST['sessionID'] ?? 0);
    $by = $conn->real_escape_string($_SESSION['sess_login_username'] ?? 'admin');
    echo json_encode($conn->query("UPDATE pos_sessions SET status='closed', shiftDayStatus='closed', closing_date=NOW(), closingBy='$by' WHERE sessionID=$id")
        ? ['success' => true] : ['failure' => true]);
}
