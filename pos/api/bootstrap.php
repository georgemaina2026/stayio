<?php
/**
 * Shared backend bootstrap for Protech POS endpoints that use the legacy
 * product/inventory function library (getProductsFunctions.php), which expects
 * BOTH a mysqli `$conn` and an ADOdb `$db` global (the hospital framework used
 * to provide these). Here we create them standalone against protech_pos.
 */
error_reporting(E_COMPILE_ERROR | E_ERROR | E_CORE_ERROR);
ini_set('display_errors', 0);

require_once __DIR__ . '/roots.php';
require __DIR__ . '/conn.php';

if (session_status() === PHP_SESSION_NONE) { session_start(); }

// mysqli connection (procedural + OO both used across the codebase)
$conn = mysqli_connect($HostName, $HostUser, $HostPass, $DatabaseName);
if (!$conn) { http_response_code(500); echo json_encode(['failure' => true, 'msg' => 'DB unavailable']); exit; }
$conn->set_charset('utf8mb4');

// ADOdb connection ($db) used by the product/inventory functions
require_once __DIR__ . '/../classes/adodb/adodb.inc.php';
$db = ADONewConnection('mysqli');
$db->Connect($HostName, $HostUser, $HostPass, $DatabaseName);
$db->SetFetchMode(ADODB_FETCH_ASSOC);

// Acting user (used by insert/update audit columns in the library)
$currUser = $_SESSION['sess_login_username'] ?? ($_REQUEST['currUser'] ?? 'system');
