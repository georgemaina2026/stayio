<?php
error_reporting(E_COMPILE_ERROR | E_ERROR | E_CORE_ERROR);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
require_once('roots.php');

require 'conn.php';
//require_once ('getDataFunctions.php');
//require ($root_path . 'include/inc_environment_global.php');

$conn = mysqli_connect($HostName, $HostUser, $HostPass, $DatabaseName);

$limit = $_REQUEST['limit'];
$start = $_REQUEST['start'];
$formStatus = $_REQUEST['formStatus'];
$searchParam = $_REQUEST['searchParam'];
$locParam=$_REQUEST['location'];
$orderNo="151";  //$_REQUEST['orderNo'];
//$category=GetItemCategory($_REQUEST[partcode]);


$ID = $_POST['ID'];
$tableName = $_POST['tableName'];
$fieldParam = $_POST['fieldParam'];
$valueParam = $_POST['fieldValue'];
$itemdetails = $_POST;

$pid=$_REQUEST['pid'];
$bill_number=$_REQUEST['bill_number'];
$refNo=$_REQUEST['refNo'];
$payMode=$_REQUEST['payMode'];
$glAccount=$_REQUEST['glAccount'];
$glDesc=$_REQUEST['glDesc'];
$patientControl=$_REQUEST['patientControl'];


$currUser=$_SESSION["sess_login_username"];

$units = 'each';

$dt=date('Y-m-d');
$firstDay= date("Y-m-01", strtotime($dt));
$lastDay=date("Y-m-t", strtotime($dt));

if($_REQUEST['startDate']<>''){
    $date=date_create($_REQUEST['startDate']);
    $startDate=date_format($date,"Y-m-d");
}else{
    $startDate=$firstDay;
}

if($_REQUEST['endDate']<>''){
    $date=date_create($_REQUEST['endDate']);
    $endDate=date_format($date,"Y-m-d");
}else{
    $endDate=$lastDay;
}

$task = ($_REQUEST['task']) ? ($_REQUEST['task']) : '';

switch ($task) {
    case "saveGlAccount":
        if ($formStatus == 'insert') {
            createGlAccount($_POST);
        } else if ($formStatus == 'update') {
            updateGlAccount($_POST);
        }
        break;
    case "updateItems":
        if ($formStatus == 'update') {
            updateItem($itemdetails, $tableName, $fieldParam, $valueParam);
        } else {
            insertItem($itemdetails, $tableName, $fieldParam, $valueParam);
        }
        break;
    case "deleteItem":
        deleteItem($tableName, $fieldParam, $valueParam);
        break;
    case "getPos":
        getPos();
        break;
    case "startSessions":
        startSessions();
        break;
    case "resumeShiftSession":
        resumeShiftSession();
        break;
    case "closeSession":
        closeSession();
        break;
    case "checkSession":
        checkSession();
        break;
    case "getSessionManagement":
        getSessionManagement();
        break;
    case "endShiftDay":
        endShiftDay();
        break;
    case "getStockLevels":
        getStockLevels($start, $limit,$partcode);
        break;
    case "getNextReceiptNumber":
        getNextReceiptNumber($cashpoint);
        break;
    case "generateOrder":
        generateOrder();
        break;
    case "getPosBills":
        getPosBills();
        break;
    case "posUpdatePayment":
        posUpdatePayment();
        break;
    case "saveUserPin":
        saveUserPin();
        break;
    case "getPosUsers":
        getPosUsers();
        break;
    case "validateShift":
        validateShift();
        break;
    case "savePosProduct":
        savePosProduct();
        break;
    case "getPosProducts":
        getPosProducts();
        break;
    case "getSalesReport":
        getSalesReport();
        break;
    case "stkPush":
        stkPush($phone, $amount, $account_no);
        break;
    case "check_payment_status":
        check_payment_status($transactionID);
        break;
    case "getPackages":
        getPackages();
        break;  
    case "getMenus":
        getMenus();
        break;
    case "saveMenu":
        saveMenu();
        break;     
    default:
        echo "{'failure':true}";
        break;
}//end switch 


function saveMenu() {
    global $conn;
    header('Content-Type: application/json');

    $data = json_decode(file_get_contents('php://input'), true);
    $packageName = $data['package_name'] ?? '';
    $menuDate = $data['menu_date'] ?? '';
    $products = $data['products'] ?? [];
    
    if (empty($packageName) || empty($menuDate) || empty($products)) {
        echo json_encode(['success' => false, 'message' => 'Missing required parameters']);
        exit;
    }
    
    // Step 1: Get option_name for the package
    $optionQuery = "SELECT option_name FROM care_ke_hospitality_Packages WHERE package_name = ? LIMIT 1";
    $stmt = $conn->prepare($optionQuery);
    $stmt->bind_param("s", $packageName);
    $stmt->execute();
    $result = $stmt->get_result(); // Fetch result as an associative array

    if ($row = $result->fetch_assoc()) {
        $optionName = $row['option_name']; // Assign the fetched value
    } else {
        echo json_encode(['success' => false, 'message' => 'Package not found']);
        exit;
    }
    $stmt->close();
    
    // Step 2: Delete existing records for the same package, date, and option
    $deleteQuery = "DELETE FROM care_ke_hospitality_dailyMenu WHERE package_name = ? AND menu_date = ? AND option_name = ?";
    $stmt = $conn->prepare($deleteQuery);
    $stmt->bind_param("sss", $packageName, $menuDate, $optionName);
    $stmt->execute();
    $stmt->close();
    
    // Step 3: Insert new menu items
    $insertQuery = "INSERT INTO care_ke_hospitality_dailyMenu (package_name, product_name, menu_date, option_name) VALUES (?, ?, ?, ?)";
    $stmt = $conn->prepare($insertQuery);
    
    foreach ($products as $product) {
        $stmt->bind_param("ssss", $packageName, $product, $menuDate, $optionName);
        $stmt->execute();
    }
    
    $stmt->close();
    echo json_encode(['success' => true, 'message' => 'Menu saved successfully.']);
}

//get menus
function getMenus() {
    global $conn;
    header('Content-Type: application/json');

    $packageName = $_GET['package_name'] ?? '';
    $menuDate = $_GET['menu_date'] ?? '';

    if (empty($packageName) || empty($menuDate)) {
        echo json_encode(['success' => false, 'message' => 'Missing required parameters']);
        exit;
    }

    // **Step 1: Fetch option_name from Packages**
    $optionQuery = "SELECT option_name FROM care_ke_hospitality_Packages WHERE package_name = ? LIMIT 1";
    $stmt = $conn->prepare($optionQuery);
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
        exit;
    }

    $stmt->bind_param("s", $packageName);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($row = $result->fetch_assoc()) {
        $optionName = $row['option_name'];
    } else {
        echo json_encode(['success' => false, 'message' => 'Package not found']);
        exit;
    }

    $stmt->close();

    // **Step 2: Fetch products**
    $query = "SELECT product_name FROM care_ke_hospitality_dailyMenu WHERE package_name = ? AND menu_date = ? AND option_name = ?";
    $stmt = $conn->prepare($query);
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
        exit;
    }

    $stmt->bind_param("sss", $packageName, $menuDate, $optionName);
    $stmt->execute();
    $result = $stmt->get_result();

    $products = [];
    while ($row = $result->fetch_assoc()) {
        $products[] = $row;
    }

    $stmt->close();

    // **Return JSON response**
    echo json_encode([
        'success' => true,
        'products' => $products,
        'option_name' => $optionName,
        'no_menu' => empty($products) // **If no products exist, return no_menu: true**
    ]);
}



//getpackages
function getPackages(){
        global $conn;
        $debug = false;
    
        $sql = "SELECT DISTINCT package_name, option_name FROM care_ke_hospitality_Packages GROUP BY option_name, package_name";
    
        if ($debug) echo $sql;
    
        $request = $conn->query($sql);            
        $data = array();
    
        while ($row = $request->fetch_assoc()) {
            $data[] = $row;
        }
    
        echo json_encode($data, JSON_NUMERIC_CHECK);
    

}

function mpesaConfig() {
    static $cfg = null;
    if ($cfg === null) { $cfg = require __DIR__ . '/config/mpesa.php'; }
    return $cfg;
}
function mpesaBaseUrl() {
    $c = mpesaConfig();
    return $c['urls'][$c['environment']] ?? $c['urls']['sandbox'];
}

function generateAccessToken() {
    $c = mpesaConfig();
    $consumerKey = $c['consumerKey'];
    $consumerSecret = $c['consumerSecret'];

    $url = mpesaBaseUrl() . '/oauth/v1/generate?grant_type=client_credentials';

    $credentials = base64_encode($consumerKey . ':' . $consumerSecret);
    $headers = ['Authorization: Basic ' . $credentials];

    $curl = curl_init($url);
    curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);

    $response = curl_exec($curl);
    curl_close($curl);

    $result = json_decode($response, true);

    if (isset($result['access_token'])) {
        return $result['access_token'];
    } else {
        // Log error for debugging
        error_log('Error generating access token: ' . print_r($result, true));
        return null;
    }
}


function stkPush($phone, $amount, $account_no) {
    global $conn;

    $phone = $_POST['mpesaNo'];
    $amount = $_POST['amount'];
    $account_no = $_POST['accountNo'];

    if (empty($phone) || empty($amount) || empty($account_no)) {
        header('Content-Type: application/json');
        echo json_encode(["success" => false, "message" => "Missing required parameters."]);
        exit;
    }

    $accessToken = generateAccessToken();
    if (!$accessToken) {
        header('Content-Type: application/json');
        echo json_encode(["success" => false, "message" => "Failed to generate access token."]);
        exit;
    }

    $mpCfg = mpesaConfig();
    $url = mpesaBaseUrl() . '/mpesa/stkpush/v1/processrequest';
    $businessShortCode = $mpCfg['shortCode'];
    $lipaNaMpesaPasskey = $mpCfg['passkey'];
    $callbackURL = $mpCfg['callbackURL'];

    $timestamp = date('YmdHis');
    $password = base64_encode($businessShortCode . $lipaNaMpesaPasskey . $timestamp);
    $phoneNumber = preg_replace('/^0/', '254', $phone);

    $request = [
        "BusinessShortCode" => $businessShortCode,
        "Password" => $password,
        "Timestamp" => $timestamp,
        "TransactionType" => "CustomerPayBillOnline",
        "Amount" => $amount,
        "PartyA" => $phoneNumber,
        "PartyB" => $businessShortCode,
        "PhoneNumber" => $phoneNumber,
        "CallBackURL" => $callbackURL,
        "AccountReference" => $account_no,
        "TransactionDesc" => "Payment for order #$account_no"
    ];

    $headers = [
        'Authorization: Bearer ' . $accessToken,
        'Content-Type: application/json'
    ];

    $curl = curl_init($url);
    curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($curl, CURLOPT_POST, true);
    curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($request));
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);

    $response = curl_exec($curl);
    $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);

    if ($response === false) {
        $error = curl_error($curl);
        echo json_encode(["success" => false, "message" => "cURL error: $error"]);
        exit;
    }

    $decodedResponse = json_decode($response, true);
    if (isset($decodedResponse['CheckoutRequestID'])) {
        $checkoutRequestID = $decodedResponse['CheckoutRequestID'];
        
        // Insert into database with status 'pending'
        $stmt = $conn->prepare("
            INSERT INTO care_ke_hospitality_mpesaPayments 
            (transaction_id, amount, phone_number, status, result_desc) 
            VALUES (?, ?, ?, 'pending', 'Waiting for payment...')
        ");
        $stmt->bind_param("sds", $checkoutRequestID, $amount, $phoneNumber);
        $stmt->execute();
        $stmt->close();
    }

    echo json_encode($decodedResponse);
    exit;
}

function check_payment_status($transactionID) {
    global $conn;

    $transactionID = trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $transactionID));
    error_log("Sanitized transaction ID: [" . $transactionID . "]");

    $stmt = $conn->prepare("SELECT result_code, result_desc, transaction_id, mpesa_receipt_number, status 
                            FROM care_ke_hospitality_mpesaPayments 
                            WHERE transaction_id LIKE CONCAT('%', ?, '%') 
                            ORDER BY id DESC LIMIT 1");
    $stmt->bind_param("s", $transactionID);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $responseFromDB = $result->fetch_assoc();
        $transactionID = $responseFromDB['transaction_id'];
        $mpesaReceiptNumber = $responseFromDB['mpesa_receipt_number'];
        $status = $responseFromDB['status'];
        $resultDesc = $responseFromDB['result_desc'];

        error_log("Database match found for transaction ID: " . $transactionID);

       
        $message = $resultDesc;
    } else {
        error_log("No match found in database for transaction ID: [" . $transactionID . "]");
        $status = "not_found";
        $message = "Transaction not found in the database.";
        $transactionID = "NOT_FOUND_" . time();
        $mpesaReceiptNumber = null;
    }

    $stmt->close();

    echo json_encode([
        "status" => $status,
        "message" => $message,
        "transactionID" => $mpesaReceiptNumber ?? $transactionID
    ]);
}


function getSalesReport(){
    global $conn;
    $debug = false;
    $report = $_GET['report'];
            $startDate = $_GET['startDate'];
            $endDate = $_GET['endDate'];

            $whereClause = "";
            if ($startDate && $endDate) {
                $whereClause = "AND DATE(pr.date) BETWEEN '$startDate' AND '$endDate'";
            }

// Query Mapping for Each Report
            $queries = [
                'Daily Sales Summary' => "
                    SELECT DATE(pr.date) AS salesDate, SUM(pr.total_paid) AS totalSales
                    FROM care_ke_hospitality_bills pr
                    WHERE pr.paymentStatus = 'paid' $whereClause
                    GROUP BY DATE(pr.date)
                    ORDER BY salesDate DESC",
                    
                'Sales by Product' => "
                    SELECT pri.`Description` AS productName, SUM(pri.quantity) AS totalQuantitySold, SUM(pri.total) AS totalRevenue
                    FROM `care_ke_hospitality_billitems` pri
                    JOIN care_ke_hospitality_bills pr ON pri.bill_number = pr.bill_number
                    WHERE pr.paymentStatus = 'paid' $whereClause
                    GROUP BY pri.`Description`
                    ORDER BY totalRevenue DESC",
                    
                'Sales by Category' => "
                    SELECT p.category AS productCategory, SUM(pri.quantity) AS totalQuantitySold, SUM(pri.total) AS totalRevenue
                    FROM care_ke_hospitality_billitems pri
                    JOIN care_ke_hospitality_bills pr ON pri.`bill_number` = pr.`bill_number`
                    JOIN `care_tz_drugsandservices` p ON pri.`Description` = p.`item_description`
                    WHERE pr.paymentStatus = 'paid' $whereClause
                    GROUP BY p.category
                    ORDER BY totalRevenue DESC",
                    
                'Sales by Waiter/Cashier' => "
                    SELECT pr.`servedBy` AS waiterOrCashier, COUNT(pr.id) AS totalTransactions, SUM(pr.total_paid) AS totalSales
                    FROM care_ke_hospitality_bills pr
                    WHERE pr.paymentStatus = 'paid' $whereClause
                    GROUP BY pr.`servedBy`
                    ORDER BY totalSales DESC",
                    
            'Sales by Payment Method' => "
                    SELECT CASE
                    WHEN pr.payment_method = 'Mpesa/Cash' THEN 'Both Mpesa & Cash'
                    ELSE pr.payment_method
                    END AS paymentMethod,
                    COUNT(pr.ID) AS totalTransactions,
                    SUM(pr.total_paid) AS totalSales,
                    COALESCE(SUM(pr.cash_paid), 0) AS totalCashPaid,
                    COALESCE(SUM(pr.mpesa_paid), 0) AS totalMpesaPaid
                    FROM care_ke_hospitality_bills pr
                    WHERE pr.paymentStatus = 'paid' AND pr.payment_method <> 'order' $whereClause
                    GROUP BY paymentMethod
                    ORDER BY totalSales DESC",
                
                'Sales Tax Report' => "
                    SELECT DATE(pr.date) AS salesDate, SUM(pr.tax) AS VATCollected
                    FROM care_ke_hospitality_bills pr
                    WHERE pr.paymentStatus <> 'unpaid' $whereClause
                    GROUP BY DATE(pr.date)
                    ORDER BY salesDate DESC"
        ];

        if (!array_key_exists($report, $queries)) {
            echo json_encode(['error' => 'Invalid Report Selected']);
            exit;
        }

        // Execute the query
        $sql = $queries[$report];
        $result = $conn->query($sql);
        $data = [];

        while ($row = $result->fetch_assoc()) {
            $data[] = $row;
        }

        // Return JSON response
        echo json_encode($data);
}

function getPosProducts(){
    global $conn;
    $start=$_REQUEST['start'];
    if($_REQUEST['limit']<>''){
        $limit=$_REQUEST['limit'];
    }else{
        $limit=300; //$_REQUEST['   limit'];
    }
    
    $debug = false;

    $category = $_REQUEST['category'];
    $formStatus=$_REQUEST['formStatus'];
    
    // Start the base query
    $sql = "SELECT partcode,item_description,item_full_description,
                        `unit_measure`,unit_price,unit_price_1,selling_price,buying_price,purchasing_class, c.`item_Cat` AS category,
                        s.`Description` AS subCategory,preparation,d.item_status,
                        d.`reorderlevel`,`minimum`,maximum,gl_sales_acct,gl_inventory_acct,gl_costofsales_acct,PresLevel,PresNHIF,d.salesAreas,
                        purchasing_unit,unit_qty,MoreInfo,isStockItem,ChargeInAdmission,isConsultation,imageUrl,
                        itemType,vat,d.service_charge,d.catering_levy,can_be_sold,can_be_purchased,c.`pos`,SUM(l.`quantity`) AS quantity
                    FROM care_tz_drugsandservices d 
                    LEFT JOIN  care_tz_itemscat c ON d.`category`=c.`catID` 
                    LEFT JOIN care_tz_itemssubcat s ON d.subCategory=s.ID
                    LEFT JOIN `care_ke_locstock` l ON d.`partcode`=l.`stockid`
                    WHERE partcode <> '' ";

                if($formStatus=='posProducts'){
                    $sql.=" AND c.pos ='1'";
                }
                else{
                    $sql.=" AND c.pos IN('0','1')";
                }
        

            if (!empty($category)) {
                $sql .= " AND d.category ='$category'";
            }

    // Collapse the per-stock-location fan-out to one row per product
    // (quantity above is SUM'd across locations).
    $sql .= " GROUP BY d.partcode";

    if ($start <> '' && $limit <> ''){
        $sql.=" LIMIT $start,$limit";
    }
    

    // Debug SQL (if needed)
    if ($debug) echo $sql;

    $result=$conn->query($sql);

    if($result){

        $data=$result->fetch_all(MYSQLI_ASSOC);
        
        $sql2="SELECT COUNT(*) AS total FROM `care_tz_drugsandservices`";
        $tresults=$conn->query($sql2);
        $row=$tresults->fetch_assoc();
        $total=$row["total"];

        

        $response=[
            "total"=>$total,
            "data"=>$data
        ];
        echo json_encode($response);
    }else{
        echo json_encode(["error"=> "Query Failed"]);
    }
    
    $conn->close();

}

function savePosProduct(){
    global $conn;
    $debug = false;

    $productName = $_POST['productName'];
    $price = $_POST['price'];
    $availableStock = $_POST['availableStock'];
    $category = $_POST['category'];
    $qtyMeasure = $_POST['qtyMeasure'];


    // Insert into database
    $sql = "INSERT INTO `posproducts` (productName, imageUrl, price, availableStock, category, qtyMeasure) 
            VALUES ('$productName', '$imageUrl', '$price', '$availableStock', '$category', '$qtyMeasure')";

    if ($debug) echo $sql;

    if ($conn->query($sql)) {
        echo json_encode(["success" => true, "msg" => "Product saved successfully"]);
    } else {
        echo json_encode(["failure" => true, "msg" => "Unable to save"]);
    }
}

function validateShift() {
    global $conn;
    
    $username = $_POST['username'];
    $pin = $_POST['pin'];

    // Step 1: Validate if the username and PIN are correct
    $sql = "SELECT * FROM `posUsers` WHERE `username` = '$username' AND `pin` = '$pin' LIMIT 1";
    $result = $conn->query($sql);

    if ($result->num_rows === 0) {
        echo json_encode([
            'success' => false,
            'message' => 'Incorrect PIN. Try again.'
        ]);
        return;
    }

    // Step 2: Check if the user has an active shift
    $sql = "SELECT `sessionID`, `status`, `pointSale`, `shiftDayStatus` 
            FROM `pos_sessions` 
            WHERE `openBy` = '$username' AND `shiftDayStatus` = 'opened' 
            ORDER BY `sessionID` DESC 
            LIMIT 1";

    $result = $conn->query($sql);
    
    if ($result->num_rows > 0) {
        $session = $result->fetch_assoc();
        
        echo json_encode([
            'success' => true,
            'shift_active' => true,
            'message' => 'Your shift is already active. Please proceed to the "Resume Shift" button.',
            'sessionId' => $session['sessionID'],
            'status' => $session['status'],
            'pointSale' => $session['pointSale'],
            'shiftDayStatus' => $session['shiftDayStatus']
        ]);
    } else {
        echo json_encode([
            'success' => true,
            'shift_active' => false,
            'message' => 'PIN validated. Starting shift...'
        ]);
    }
}

function saveUserPin(){
    global $conn;
    $debug = false;

    $username = $_POST['username'];
    $pin = $_POST['pin'];
    $createdby = $_POST['createdby'];
    $date = date('Y-m-d H:i:s');
    

    $sql = "INSERT INTO `posUsers` (username, pin,createdby,dateCreated) 
            VALUES ('$username','$pin', '$createdby', '$date')";

    if ($debug) echo $sql;

   
    if ($conn->query($sql)) {
        echo '{"success":true}'; 
    } else {
        echo '{"failure":true,"msg":"Unable to save"}';
    }

}

function getPosUsers(){
    global $conn;
    $debug = false;

    $sql = "SELECT `id`,username FROM posUsers";

    if ($debug) echo $sql;

    $request = $conn->query($sql);            
    $data = array();

    while ($row = $request->fetch_assoc()) {
        $data[] = $row;
    }

    echo json_encode($data, JSON_NUMERIC_CHECK);
}


function posUpdatePayment() {
    global $conn;

    $data = json_decode(file_get_contents('php://input'), true);

    // Validate required fields
    if (!isset($data['receipt_no'], $data['paymentMethod'], $data['totalPaid'], $data['paidBy'], $data['servedBy'])) {
        echo json_encode(["failure" => true, "msg" => "Missing required fields"]);
        exit;
    }

    // Extract values
    $billNo = $data['receipt_no'];
    $paymentMethod = $data['paymentMethod'];
    $totalPaid = $data['totalPaid'];
    $paidBy = $data['paidBy'];
    $servedBy = $data['servedBy'];
    $cashPaid = $data['cashPaid'] ?? 0;
    $mpesaPaid = $data['mpesaPaid'] ?? 0;
    $eftPaid = $data['eftPaid'] ?? 0;
    $referenceCode = $data['eftRef'] ?? NULL;
    $paymentDate = date('Y-m-d H:i:s');

    // Start transaction
    $conn->begin_transaction();

    // Insert new payment record
    $sql = "INSERT INTO care_ke_hospitality_payments (bill_number, payment_date, payment_method, amount_paid, paid_by, reference_code, servedBy, cashPaid, mpesaPaid, eftPaid)
            VALUES ('$billNo', '$paymentDate', '$paymentMethod', '$totalPaid', '$paidBy', '$referenceCode', '$servedBy', '$cashPaid', '$mpesaPaid', '$eftPaid')";
    
    if (!$conn->query($sql)) {
        $conn->rollback();
        echo json_encode(["failure" => true, "msg" => "Error inserting payment"]);
        exit;
    }

    // Fetch current total paid and total amount
    $fetchSql = "SELECT total, total_paid, payment_method FROM care_ke_hospitality_bills WHERE bill_number = '$billNo' FOR UPDATE";
    $result = $conn->query($fetchSql);
    
    if (!$result || $result->num_rows == 0) {
        $conn->rollback();
        echo json_encode(["failure" => true, "msg" => "Receipt not found"]);
        exit;
    }

    $row = $result->fetch_assoc();
    $total = $row['total'];
    $totalPaidBefore = $row['total_paid'];
    $prevPaymentMethod = $row['payment_method'];

    $newTotalPaid = $totalPaidBefore + $totalPaid;
    $newBalance = max($total - $newTotalPaid, 0);

    $status = ($newBalance == 0) ? 'paid' : 'partial';

    // Determine new payment method dynamically
    $newPaymentMethod = $paymentMethod;

// Check if both MPESA & Cash are used
if ($cashPaid > 0 && $mpesaPaid > 0) {
    $newPaymentMethod = "Both";  
} elseif ($cashPaid > 0) {
    $newPaymentMethod = "Cash";
} elseif ($mpesaPaid > 0) {
    $newPaymentMethod = "Mpesa";
} elseif ($eftPaid > 0) {
    $newPaymentMethod = "EFT";
}

// If previous payment method was "Both", keep it consistent
if ($prevPaymentMethod === "Both" && $newPaymentMethod !== "Both") {
    $newPaymentMethod = "Both";  // Ensure consistency if "Both" was previously set
}

// Update pos_receipts with new total_paid, balance, status, and payment method
$updateSql = "UPDATE care_ke_hospitality_bills 
              SET total_paid = '$newTotalPaid', 
                  balance = '$newBalance', 
                  paymentStatus = '$status', 
                  payment_method = '$newPaymentMethod' 
              WHERE bill_number = '$billNo'";

if (!$conn->query($updateSql)) {
    $conn->rollback();
    echo json_encode(["failure" => true, "msg" => "Error updating receipt"]);
    exit;
}

    $conn->commit();
    echo json_encode([
        "success" => true,
        "msg" => "Payment updated successfully",
        "newBalance" => $newBalance,
        "status" => $status,
        "updatedPaymentMethod" => $newPaymentMethod
    ]);

    exit;
}

function getPosBills() {
    global $conn;
    $debug = false;
    $showAll = isset($_GET['showAll']) ? $_GET['showAll'] : 'false';

    $sql = "SELECT `id`, bill_number AS receipt_no, customer_name, customer_type, shift_no, `date`, total, balance, paymentStatus 
            FROM `care_ke_hospitality_bills`";

    // If showAll is 'false', only fetch unpaid/partially paid bills
    if ($showAll !== 'true') {
        $sql .= " WHERE balance > 0";
    }

    $sql .= " ORDER BY `date` DESC";

    if ($debug) echo $sql;

    $request = $conn->query($sql);            
    $data = array();

    while ($row = $request->fetch_assoc()) {
        // Fetch related items for each receipt_no
        $receipt_no = $row['receipt_no'];
        
        $itemSql = "SELECT `id`, `bill_number`, `Description`, `quantity`, `price`, `total`
                    FROM `care_ke_hospitality_billitems` 
                    WHERE `bill_number` = ?";
        
        // Prepare statement to prevent SQL injection
        if ($stmt = $conn->prepare($itemSql)) {
            $stmt->bind_param("s", $receipt_no); // Bind receipt_no to the query
            $stmt->execute();
            $itemResult = $stmt->get_result();
            $items = array();

            while ($item = $itemResult->fetch_assoc()) {
                $items[] = $item;
            }

            // Add the related items to the row data
            $row['receiptItems'] = $items;

            $stmt->close();
        }

        // Add the modified row to the data
        $data[] = $row;
    }

    echo json_encode($data, JSON_NUMERIC_CHECK);
}

function generateOrder(){
    global $conn;
    $debug = false;

    // Get the data from the incoming request
    $data = json_decode(file_get_contents('php://input'), true);

    // Extract variables from the input data
    $bill_number = $data['receiptNo'];
    $customerName = $data['customerName'];
    $customerType = $data['customerType'];
    $shiftNo = $data['ShiftNo'];
    $pointSale = $data['pointSale'];
    $server = $data['server'];
    $date = str_replace('T', ' ', rtrim($data['date'], 'Z'));
    $subtotal = $data['subtotal'];
    $discount = $data['discount'];
    $tax = $data['tax'];
    $total = $data['total'];
    $cashPaid = $data['cashPaid'];
    $mpesaPaid = $data['mpesaPaid'];
    $visaPaid = isset($data['visaPaid']) ? (float)$data['visaPaid'] : 0;
    $payRef = isset($data['payRef']) ? mysqli_real_escape_string($conn, $data['payRef']) : '';
    $balance = $data['balance'];
    $change = $data['change'];
    $paymentMethod = $data['paymentMethod'];
    $paymentStatus = $data['paymentStatus'];
    $items = $data['items'];

    // Simple debug output  
    if ($debug) {
        echo "Receipt Data:\n";
        echo "Receipt No: $bill_number\n";
        echo "Customer Name: $customerName\n";
        echo "Total: $total\n";
        echo "Date: $date\n";
    }
    // Calculate the initial total paid amount (cash + mpesa + visa)
    $totalPaid = $cashPaid + $mpesaPaid + $visaPaid;

    // Insert the receipt into the database
    $sql = "INSERT INTO care_ke_hospitality_bills
            (bill_number, customer_name, customer_type, shift_no, point_sale, `servedBy`, `date`, subtotal, discount, tax, total, cash_paid, mpesa_paid, visa_paid, balance, change_due, payment_method,paymentStatus,total_paid)
            VALUES ('$bill_number', '$customerName', '$customerType', '$shiftNo', '$pointSale', '$server', '$date', '$subtotal', '$discount', '$tax', '$total', '$cashPaid', '$mpesaPaid', '$visaPaid', '$balance', '$change', '$paymentMethod','$paymentStatus','$totalPaid')";

    if ($debug) {
        echo "SQL Query for Receipt Insert:\n";
        echo $sql . "\n";
    }

    if ($conn->query($sql)) {
        // Get the last inserted ID for receipt
        $bill_number = $conn->insert_id;

        // Insert items into the receipt_items table
        foreach ($items as $item) {
            $itemName = $item['itemName'];
            $quantity = $item['quantity'];
            $price = $item['price'];
            $total = $item['total'];
            $server = $data['server'];
            $date = date('Y-m-d H:i:s');
            $bill_number = $data['receiptNo'];

            $itemSql = "INSERT INTO care_ke_hospitality_billitems 
                        (bill_number, `Description`, quantity, price, total,inputDate,inputUser) 
                        VALUES ('$bill_number', '$itemName', '$quantity', '$price', '$total','$date','$server')";

            if ($debug) {
                echo "SQL Query for Item Insert:\n";
                echo $itemSql . "\n";
            }

            if (!$conn->query($itemSql)) {
                echo '{"failure":true,"msg":"Error inserting items"}';
                exit;
            }

            // // Update Available Stock if the item is a product
            // $productSql = "SELECT availableStock FROM posproducts WHERE productName = '$itemName'";
            // $result = $conn->query($productSql);

            // if ($result->num_rows > 0) {
            //     $product = $result->fetch_assoc();
            //     $availableStock = $product['availableStock'];

            //     if ($availableStock > 0) { // Only reduce stock if availableStock > 0
            //         if ($availableStock >= $quantity) {
            //             // Reduce the availableStock
            //             $newStock = $availableStock - $quantity;
            //             $updateStockSql = "UPDATE posproducts SET availableStock = $newStock WHERE productName = '$itemName'";

            //             if (!$conn->query($updateStockSql)) {
            //                 echo '{"failure":true,"msg":"Error updating stock"}';
            //                 exit;
            //             }
            //         }
            //     }
            // } else {
            //     echo '{"failure":true,"msg":"Product not found: ' . $itemName . '"}';
            //     exit;
            // }
        }

        // If there is an initial payment, insert into pos_payments
        if ($totalPaid > 0) {
            $refSql = ($payRef !== '') ? "'$payRef'" : "NULL";
            $paymentSql = "INSERT INTO care_ke_hospitality_payments (bill_number, payment_date, payment_method, amount_paid, paid_by, reference_code, cashPaid, mpesaPaid, eftPaid)
                           VALUES ('$bill_number', '$date', '$paymentMethod', '$totalPaid', '$server', $refSql, '$cashPaid', '$mpesaPaid', '$visaPaid')";

            if (!$conn->query($paymentSql)) {
                echo '{"failure":true,"msg":"Error inserting initial payment"}';
                exit;
            }
        }

        // Update the next receipt number
        $updateSql = "UPDATE pos_sessions SET nextBillNo = nextBillNo + 1";

        if ($debug) {
            echo "SQL Query for Bill Number Update:\n";
            echo $updateSql . "\n";
        }

        if ($conn->query($updateSql)) {
            // Fetch the updated nextReceiptNo
            $nextReceiptSql = "SELECT nextBillNo FROM pos_sessions";
            $result = $conn->query($nextReceiptSql);
            $nextReceiptNo = $result->fetch_assoc()['nextBillNo'];

            echo json_encode([
                'success' => true,
                'msg' => 'Receipt generated successfully.',
                'nextReceiptNo' => $nextReceiptNo  // Return the updated next receipt number
            ]);
        } else {
            echo '{"failure":true,"msg":"Error updating next receipt number"}';
        }
    } else {
        echo '{"failure":true,"msg":"Error inserting receipt"}';
    }

    exit;
}


function getNextReceiptNumber() {
    global $conn;

    // Start transaction
    $conn->begin_transaction();

    try {
        // Lock the row to prevent race conditions
        $query = $conn->prepare("SELECT transNo FROM `care_ke_transactionnos` WHERE typeid = 22 FOR UPDATE");
        $query->execute();
        $result = $query->get_result();

        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $currentBillNo = (int)$row['transNo'];
            $newBillNo = $currentBillNo + 1;

            // Update `care_ke_transactionnos` with the new bill number
            $updateTransNoQuery = $conn->prepare("UPDATE care_ke_transactionnos SET transNo = ? WHERE typeid = 22");
            $updateTransNoQuery->bind_param("i", $newBillNo);
            $updateTransNoQuery->execute();

            // Update `pos_sessions` for ALL points of sale (removes the WHERE condition)
            $updateSessionQuery = $conn->prepare("UPDATE pos_sessions SET nextBillNo = ?");
            $updateSessionQuery->bind_param("i", $newBillNo);
            $updateSessionQuery->execute();

            // Commit transaction
            $conn->commit();

            echo json_encode(["success" => true, "receiptNo" => $currentBillNo]);
        } else {
            $conn->rollback();
            echo json_encode(["success" => false, "msg" => "Transaction number not found."]);
        }
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(["success" => false, "msg" => "Database error: " . $e->getMessage()]);
    }

    exit;
}


function endShiftDay(){
    global $conn;
    $debug = false;

    // Retrieve POST data
    $sessionId = $_POST['sessionId'];
    $closedBy = $_POST['closedBy'];
    $pointSale = $_POST['pointSale'];
    $status = 'closed';
    $shiftDayStatus = 'closed';
    $shiftDayClosed = $_POST['endDate'];
    $history = "Shift closed at: $shiftDayClosed BY: $closedBy on point sale:$pointSale";
    $closingDate = date('Y-m-d H:i:s');
    

    // Update the session status to 'closed'
    $sql = "UPDATE `pos_sessions` SET `closing_date` = '$closingDate', `status`= '$status', `shiftDayStatus` = '$shiftDayStatus',`shiftDayClosed` = '$shiftDayClosed',
                `history` = '$history' WHERE `sessionID` = '$sessionId'";

    if ($debug) echo $sql;
    if ($conn->query($sql)) {
        echo json_encode([
            'success' => true,
            'msg' => 'Shift closed successfully.'
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'msg' => 'Error closing Shift: ' . $conn->error
        ]);
    }

}

function getSessionManagement(){
    global $conn;
    $debug = false;

    $sql = "select `sessionID`,`openBy`,`openingDate`,`openingtime`,`resumedate`,`closing_date`,`pointSale`,`status`,`counterTimes`,`opening_balance`,
            `bills_unpaid`,`paid`,`balance`,`shiftDayStatus`,`shiftDayClosed` from `pos_sessions`";

    if ($debug) echo $sql;

    $request = $conn->query($sql);            
    $data = array();

    while ($row = $request->fetch_assoc()) {
        $data[] = $row;
    }

    echo json_encode($data, JSON_NUMERIC_CHECK);
}

function checkSession(){
    global $conn;
    $openBy = $_POST['openBy']; // Current waiter/user

    // Query to find active or closed sessions for this user
    $sql = "SELECT `sessionID`, `status`,`pointSale`, shiftDayStatus FROM `pos_sessions` WHERE `openBy` = '$openBy' AND shiftDayStatus= 'opened' ORDER BY `sessionID` DESC LIMIT 1";

    $result = $conn->query($sql);
    if ($result->num_rows > 0) {
        $session = $result->fetch_assoc();
        echo json_encode([
            'success' => true,
            'sessionId' => $session['sessionID'],
            'status' => $session['status'],
            'pointSale' => $session['pointSale'],
            'shiftDayStatus' => $session['shiftDayStatus']

        ]);
    } else {
        echo json_encode([
            'success' => false,
            'msg' => 'No sessions found for the current waiter.'
        ]);
    }

}

function closeSession(){
    global $conn;
    $sessionId = $_POST['sessionId'];
    $closeTime = date('Y-m-d H:i:s'); 
    
    
    // Update the session status to 'closed'
    $sql = "UPDATE `pos_sessions` SET `status` = 'closed', `closing_date` = '$closeTime' WHERE `sessionID` = '$sessionId' ";
    
    if ($conn->query($sql)) {
        echo json_encode([
            'success' => true,
            'msg' => 'Session closed successfully.'
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'msg' => 'Error closing session: ' . $conn->error
        ]);
    }

}
function resumeShiftSession(){
    global $conn;
    $sessionId = $_POST['sessionId']; // Get the session ID from the frontend
    $resumedate = date('Y-m-d H:i:s');
    
    // Update the session status to 'active'
    $sql = "UPDATE `pos_sessions` SET `status` = 'active', resumedate= '$resumedate', `counterTimes` = `counterTimes` + 1 WHERE `sessionID` = '$sessionId' ";
    
    if ($conn->query($sql)) {
        echo json_encode([
            'success' => true,
            'msg' => 'Session resumed successfully.'
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'msg' => 'Error resuming session: ' . $conn->error
        ]);
    }
}

function startSessions() {
    global $conn;
    $debug = false;

    // Retrieve POST data
    $openBy = $_POST['openBy'];
    $openingDate = $_POST['openingDate'];
    $formattedDate = date('Y-m-d', strtotime($openingDate));
    $openingtime = $_POST['openingtime'];
    $pointSale = $_POST['pointSale'];
    $status = 'active';
    $shiftDayStatus = 'opened';
    $timer_counter = $_POST['timer_counter'];
    $opening_balance = $_POST['opening_balance'];
    $paid = $_POST['paid'];
    $history = $_POST['history'];
    $description = $_POST['description'];
    $balance = $_POST['balance'];
    $billsunpaid = $_POST['bills_unpaid'];

    // Prepare SQL for inserting
    $sql = "INSERT INTO `pos_sessions` 
            (`openBy`, `openingDate`, `openingtime`, `pointSale`, `status`, `opening_balance`, 
             `bills_unpaid`, `paid`, `balance`, `history`, `description`,shiftDayStatus)
            VALUES ('$openBy', '$formattedDate', '$openingtime', '$pointSale', '$status', 
                    '$opening_balance', '$billsunpaid', '$paid', '$balance', '$history', '$description','$shiftDayStatus')";

    if ($debug) {
        echo $sql;
    }

    // Execute the query
    if ($conn->query($sql)) {
        // Retrieve the auto-generated session ID
        $sessionId = $conn->insert_id;

        // Send success response with sessionId and openBy
        echo json_encode([
            'success' => true,
            'msg' => 'Session started successfully.',
            'sessionId' => $sessionId,
            'openBy' => $openBy
        ]);
    } else {
        // Return failure response with error details
        echo json_encode([
            'success' => false,
            'msg' => 'Error starting session: ' . $conn->error
        ]);
    }
}

function getPos() {
    global $conn;
    $debug = false;

    $itemName = $_POST['name']; // Expecting a single name or comma-separated names
    $namesArray = explode(',', $itemName); // Split names if multiple are sent
    $escapedNames = array_map(function($name) use ($conn) {
        return "'" . $conn->real_escape_string(trim($name)) . "'";
    }, $namesArray);

    $namesList = implode(',', $escapedNames); // Join names for SQL IN clause

    $sql = "SELECT * FROM pos_breakfast WHERE itemName IN ($namesList)";
    if ($debug) echo $sql;

    $request = $conn->query($sql);            
    $data = array();

    while ($row = $request->fetch_assoc()) {
        $data[] = $row;
    }

    echo json_encode($data, JSON_NUMERIC_CHECK);
}

function getCurrencies(){
    global $conn;
    $debug=false;

    $sql="Select * from currencies";
    if($debug) echo $sql;

    $request = $conn->query($sql);            
    $data = array();

    while ($row = $request->fetch_assoc()) {
        $data[] = $row;
    }

    echo json_encode($data, JSON_NUMERIC_CHECK);
}

function getBankAccounts(){
    global $conn;
    $debug=false;

    $sql="Select * from account_banks";
    if($debug) echo $sql;

    $request = $conn->query($sql);            
    $data = array();

    while ($row = $request->fetch_assoc()) {
        $data[] = $row;
    }

    echo json_encode($data, JSON_NUMERIC_CHECK);
}

function getInterBankTransactions(){
    global $conn;
    $debug=false;

    $sql="Select * from account_interbank";
    if($debug) echo $sql;

    $request = $conn->query($sql);            
    $data = array();

    while ($row = $request->fetch_assoc()) {
        $data[] = $row;
    }

    echo json_encode($data, JSON_NUMERIC_CHECK);
}

function saveLocations() {
    global $conn;
    $debug = false;

    $ID = $_POST['st_id'];
    $store = $_POST['store'];
    $mainStore = $_POST['mainStore'];
    $Description = $_POST['st_name'];
    
    $Dispensing = $_POST['Dispensing'];
    $incomeAccount = $_POST['incomeAccount'];
    $expenseAccount = $_POST['expenseAccount'];

    $sql = "INSERT INTO `care_ke_stlocation` (`st_id`, `st_name`,`mainStore`, `Dispensing`, `incomeAccount`, `expenseAccount`,`store`) 
            VALUES ('$ID','$Description', '$mainStore', '$Dispensing', '$incomeAccount', '$expenseAccount','$store');";

    if ($debug) echo $sql;

   
    if ($conn->query($sql)) {
        echo '{"success":true}'; 
    } else {
        echo '{"failure":true,"msg":"Unable to save"}';
    }
}

function updateLocations() {
    global $conn;
    $debug = false;

    // Retrieve parameters from the POST request
    $ID = $_POST['st_id']; // Assuming this is the primary key for the update
    $store = $_POST['store'];
    $mainStore = $_POST['mainStore'];
    $Description = $_POST['st_name'];
    
    $Dispensing = $_POST['Dispensing'];
    $incomeAccount = $_POST['incomeAccount'];
    $expenseAccount = $_POST['expenseAccount'];

    // Construct the SQL UPDATE statement
    $sql = "UPDATE `care_ke_stlocation` 
            SET `st_name` = '$Description', 
                `mainStore` = '$mainStore',  
                `incomeAccount` = '$incomeAccount', 
                `expenseAccount` = '$expenseAccount', 
                `store` = '$store' 
            WHERE `st_id` = '$ID'";

    if ($debug) echo $sql;

    // Execute the query and check for success
    if ($conn->query($sql)) {
        echo '{"success":true}'; 
    } else {
        echo '{"failure":true,"msg":"Unable to update"}';
    }
}




function deleteItem($tableName, $fieldParam, $valueParam) {
    global $db;
    $debug = false;

    $sql = "delete from $tableName where $fieldParam='$valueParam'";
    if ($debug) {
        echo $sql;
    }
    if ($db->Execute($sql)) {
        echo "{success:true}";
    } else {
        echo "{failure:false}";
    }
}

function validateItem($tableName, $fieldParam, $valueParam) {
    global $conn;
    $debug = FALSE;

    $sql = "Select $fieldParam from $tableName where $fieldParam='$valueParam'";
    if ($debug) {
        echo $sql;
    }
    $request=$conn->query($sql);
    if($request->num_rows>0){
        return TRUE;
    } else {
        return FALSE;
    }
}


function insertItem($itemdetails, $tableName, $fieldParam, $valueParam) {
    global $conn;
    $debug = false;

    //$table = $registerdetails['formtype'];
    if (validateItem($tableName, $fieldParam, $itemdetails["$fieldParam"])) {
        echo '{failure:true,"errNo":"'.$itemdetails["$fieldParam"].' Already Exists "}';
    } else {
        unset($itemdetails['formStatus']);
        if($tableName<>'proll_paytypes'){
            unset($itemdetails['ID']);
        }   
        unset($itemdetails['tableName']);
        unset($itemdetails['fieldParam']);
        unset($itemdetails['fieldValue']);

        $FieldNames="";
        $FieldValues="";

        foreach ($itemdetails as $key => $value) {
            $FieldNames.=$key . ', ';
            $FieldValues.='"' . $value . '", ';
        }

        $sql = "INSERT INTO $tableName (" . substr($FieldNames, 0, -2) . ")" .
                'VALUES (' . substr($FieldValues, 0, -2) . ') ';

        if ($debug)
            echo $sql;
        if ($conn->query($sql)) {
            echo '{"success":true}';
        } else {
            echo '{"failure":true,"errNo":"'.$itemdetails["$fieldParam"].'" already exists"}';
        }
    }
}


function updateItem($itemdetails, $tableName, $fieldParam, $valueParam) {
    global $db;
    $debug = false;
    $id = $itemdetails['ID'];
    $paramField=$valueParam;
    $sql = "UPDATE $tableName SET ";
    unset($itemdetails['formStatus']);
    unset($itemdetails['ID']);
    unset($itemdetails['tableName']);
    unset($itemdetails['fieldParam']);
    unset($itemdetails['fieldValue']);

    foreach ($itemdetails as $key => $value) {
        $sql .= $key . '="' . $value . '", ';
    }
    $sql = substr($sql, 0, -2) . " WHERE $valueParam='" .$id . "'";

    if ($debug)
        echo $sql;

    if ($db->Execute($sql)) {
        $results = '{success: true}';
    } else {
        $results = "{failure: true}"; // Return the error message(s)
    }
    echo $results;
}

function getStockLevels() {
    global $conn; 
    $debug = false;

    $sql = "SELECT stockid, d.item_description, loccode, quantity, d.unit_price 
            FROM care_ke_locstock l
            LEFT JOIN care_tz_drugsandservices d ON l.stockid = d.partcode 
            WHERE stockid <> '' AND loccode = 'DISPENS'  limit 1000";

    if ($debug) {
        echo $sql; 
    }

    
    $result = $conn->query($sql);

    if (!$result) {
        echo json_encode(['error' => 'Database query failed: ' . $conn->error]);
        return;
    }

   
    $data = $result->fetch_all(MYSQLI_ASSOC);
    echo json_encode($data, JSON_NUMERIC_CHECK);
}




?>
