<?php
/**
 * Protech POS — M-Pesa STK callback endpoint.
 * Safaricom POSTs the payment result here; we update the pending row in
 * care_ke_hospitality_mpesaPayments keyed by CheckoutRequestID.
 */
require_once __DIR__ . '/conn.php';
$conn = mysqli_connect($HostName, $HostUser, $HostPass, $DatabaseName);

$logFile = __DIR__ . '/logs/mpesa_callback.log';
@mkdir(__DIR__ . '/logs', 0775, true);

$input = file_get_contents('php://input');
@file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $input . "\n", FILE_APPEND);

if (!$conn) { http_response_code(500); echo json_encode(['status' => 'error', 'message' => 'DB connection failed']); exit; }

$response = json_decode($input, true);

if (isset($response['Body']['stkCallback']['ResultCode'])) {
    $resultCode = $response['Body']['stkCallback']['ResultCode'];
    $resultDesc = $response['Body']['stkCallback']['ResultDesc'];
    $checkoutRequestID = $response['Body']['stkCallback']['CheckoutRequestID'] ?? ('UNKNOWN_' . time());
    // Receipt number lives in CallbackMetadata on success.
    $mpesaReceiptNumber = $response['Body']['stkCallback']['CallbackMetadata']['Item'][1]['Value'] ?? $checkoutRequestID;
    $status = ($resultCode == 0) ? 'success' : 'failed';

    $stmt = $conn->prepare("UPDATE care_ke_hospitality_mpesaPayments
        SET mpesa_receipt_number = ?, status = ?, result_code = ?, result_desc = ?, transaction_date = NOW()
        WHERE transaction_id = ?");
    $stmt->bind_param("ssiss", $mpesaReceiptNumber, $status, $resultCode, $resultDesc, $checkoutRequestID);
    $stmt->execute();
    $stmt->close();
}

// Always ACK so Safaricom stops retrying.
header('Content-Type: application/json');
echo json_encode(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
