<?php
// Protech POS — standalone authentication endpoint.
// Simplified from the IHMIS hospital login: authenticates username/password
// (md5) against `user_list` in protech_pos, with the same DHA-style lockout,
// but without the payroll join / audittrail / region lookup coupling.
error_reporting(E_COMPILE_ERROR | E_ERROR | E_CORE_ERROR);
ini_set('display_errors', 0);
require_once 'roots.php';
require 'conn.php';

session_start();
header('Content-Type: application/json');

$conn = mysqli_connect($HostName, $HostUser, $HostPass, $DatabaseName);
if (!$conn) { echo json_encode(['failure' => true, 'Error' => 'Database unavailable']); exit; }

$task = $_REQUEST['task'] ?? 'login';

switch ($task) {
    case 'login':   posLogin($conn);  break;
    case 'logout':  posLogout();       break;
    case 'session': posSession();      break;
    default:        echo json_encode(['failure' => true, 'Error' => 'Unknown task']);
}

function posLogin($conn) {
    $LOCK_THRESHOLD = 5;
    $LOCK_MINUTES   = 15;

    $username = $_REQUEST['username'] ?? '';
    $password = $_REQUEST['password'] ?? '';
    $u    = $conn->real_escape_string($username);
    $pass = md5($password);

    $sql = "SELECT ID, username, UserGroup, clinics, PayrollNo, Password,
                   failed_attempts, locked_until, signatureImg,
                   CONCAT(FirstName,' ',lastName) AS uname
            FROM user_list
            WHERE username = '$u' AND deleted = 0
            LIMIT 1";
    $res = $conn->query($sql);
    $row = ($res && $res->num_rows > 0) ? $res->fetch_assoc() : null;

    if ($row && !empty($row['locked_until']) && strtotime($row['locked_until']) > time()) {
        echo json_encode(['failure' => true, 'Error' => 'Account temporarily locked. Try again later.']);
        return;
    }

    if ($row && $row['Password'] === $pass) {
        $conn->query("UPDATE user_list SET failed_attempts = 0, locked_until = NULL, lastLoginDate = NOW() WHERE ID = " . intval($row['ID']));
        $_SESSION['logged'] = 'Signed True';
        $_SESSION['sess_login_userid']   = $row['username'];
        $_SESSION['sess_login_username'] = $row['username'];
        $_SESSION['userGroup']           = $row['UserGroup'];
        $_SESSION['clinics']             = $row['clinics'];
        $_SESSION['session_emp_name']    = $row['uname'];
        echo json_encode([
            'success'   => true,
            'username'  => $row['username'],
            'userGroup' => $row['UserGroup'],
            'empName'   => $row['uname'],
            'clinics'   => $row['clinics'],
            'signatureImg' => $row['signatureImg'],
        ]);
        return;
    }

    // failed
    if ($row) {
        $lockExpired = !empty($row['locked_until']) && strtotime($row['locked_until']) <= time();
        $attempts = ($lockExpired ? 0 : intval($row['failed_attempts'])) + 1;
        if ($attempts >= $LOCK_THRESHOLD) {
            $conn->query("UPDATE user_list SET failed_attempts = $attempts, locked_until = DATE_ADD(NOW(), INTERVAL $LOCK_MINUTES MINUTE) WHERE ID = " . intval($row['ID']));
        } else {
            $conn->query("UPDATE user_list SET failed_attempts = $attempts, locked_until = NULL WHERE ID = " . intval($row['ID']));
        }
    }
    echo json_encode(['failure' => true, 'Error' => 'Invalid Username or Password']);
}

function posLogout() {
    $_SESSION = [];
    if (session_id()) session_destroy();
    echo json_encode(['success' => true]);
}

function posSession() {
    if (!empty($_SESSION['logged']) && $_SESSION['logged'] === 'Signed True') {
        echo json_encode(['success' => true, 'username' => $_SESSION['sess_login_username'] ?? '',
            'empName' => $_SESSION['session_emp_name'] ?? '', 'userGroup' => $_SESSION['userGroup'] ?? '']);
    } else {
        echo json_encode(['success' => false]);
    }
}
