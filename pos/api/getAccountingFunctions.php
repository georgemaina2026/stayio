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
$orderNo=$_REQUEST['orderNo'];
$supplierNo=$_REQUEST['supplierno'];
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


$inputUser=$_REQUEST['unputUser'];
$accno=$_REQUEST['accno'];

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
    case "getChartMaster":
        getChartMaster($searchParam);
        break;
    case "getAccountGroups":
        getAccountGroups();
        break;
    case "getAccountSection":
        getAccountSection();
        break;
    case "processOrder":
        processOrder();
        break;
    case "getGlTrans":  //
        getGlTrans();
        break;
    case "getGlTransactions":  //getGlTransactions
        getGlTransactions();
        break;
    case "getGlLedgerTransactions":
        getGlLedgerTransactions($searchParam,$startDate,$endDate);
        break;  
    case 'saveJournalEntry':
        saveJournalEntry($_POST);
        break;
    case 'getJournalEntries':
        getJournalEntries($searchParam,$startDate,$endDate);
        break;
    case "getJournalEntriesTemp":
        getJournalEntriesTemp();
        break;
    case "processJournal":
        processJournal();
        break;
    case "getSupplierTrans":
        getSupplierTrans($startDate,$endDate,$supplierNo);
        break;
    case "saveGlAccount":
        if ($formStatus == 'insert') {
            createGlAccount($_POST);
        } else if ($formStatus == 'update') {
            updateGlAccount($_POST);
        }
        break;
    case "getFixedAssets":
        getFixedAssets();
        break;

    case "getAssetCategories":
        getAssetCategories();
        break;

    case "insertOrUpdateAsset":
        insertOrUpdateAsset();
        break;
    case "createAssetCat":
        createAssetCat();
        break;
    case "deleteAssetCat":
        deleteAssetCat();
        break;
    case "updateAssetCat":
        updateAssetCat();
        break;
    case "getCutomerTrans":
        getCutomerTrans();
        break;
    case "getInvoiceItems":
        getInvoiceItems($orderNo);
        break;
    case "postSupplierInvoice":
        postSupplierInvoice($inputUser);
        break;
    case "postCustomerInvoice":
        postCustomerInvoice($pid,$bill_number,$inputUser);
        break;
    case "postCustomerReceipt":
        postCustomerReceipt($pid,$bill_number,$refNo,$payMode,$glAccount,$glDesc,$patientControl,$inputUser);
        break;
    case "getPaymentTerms":
        getPaymentTerms();
        break;
    case "getGlJournals":
        getGlJournals();
        break;
    case "getGlJournalTypes":
        getGlJournalTypes();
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
    case "postServicedOrders":
        postServicedOrders();
        break;
    case "generateTriaBalance":
        generateTriaBalance();
        break;
    case "getTrialbalanceData":
        getTrialbalanceData();
        break;
    case "generateBalanceSheet":
        generateBalanceSheet();
        break;
    case "getBalanceSheet":
        getBalanceSheet();
        break;
    case "generateProfitLoss":
        generateProfitLoss();
        break;
    case "getProfitLoss":
        getProfitLoss();
        break;
    case "getHangingEntries":
        getHangingEntries();
        break;
    case "deleteHangingEntry":
        deleteHangingEntry();
        break;
    case "updateHangingJournalEntry":
        updateHangingJournalEntry();
        break;
    case "clearHangingEntries":
        clearHangingEntries();
        break;
    case "saveLocations":
        saveLocations();
        break;
    case "updateLocations":
        updateLocations();
        break;
    case "getInterBankTransactions":
        getInterBankTransactions();
        break;
    case "updateInterBank":
        if ($formStatus == 'update') {
            updateInterBankJournals($inputUser);
        } else {
            postInterBankJournals($inputUser);
        }
        break;
    case "getBankAccounts":
        getBankAccounts();
        break;
    case "getCurrencies":
        getCurrencies();
        break;
    case "getTransNumbers":
        getTransNumbers();
        break;
    case "updateTransNumbers":
        updateTransNumbers();
        break; 
    case "getAgingSuppliers":
        getAgingSuppliers();
        break;
    case "getAgingDebtors":
        getAgingDebtors();
        break;
    case "getBankReconciliation":
        getBankReconciliation();
        break;
    case "generateBankReconciliation":
        generateBankReconciliation();
        break;
    case "saveBankReceipt":
        saveBankReceipt($inputUser);
        break;
    case "saveBankPayment":
        saveBankPayment($inputUser);
        break;
    case "saveCashBanking":
        saveCashBanking($inputUser);
        break;
    case "getBankTransactions":
        getBankTransactions();
        break;
    case "generateBankTransactionSlip":
        generateBankTransactionSlip();
        break;
    case "getCashFlowStatement":
        getCashFlowStatement();
        break;
    case "postConsultantInvoice";
        postConsultantInvoice($inputUser);   
        break;
    case "getConsultantsInvoice":
        getConsultantsInvoice();
        break;
    case "getConsultants":
        getConsultants();
        break;
    case "removeGlAccount":
        removeGlAccount();
        break;
    case "finalizeAccountInvoice":
        finalizeAccountInvoice($accno,$inputUser);
        break;
    case "finalizeAllInvoice":
        finalizeAllInvoice($accno,$inputUser);
        break;
    default:
        echo "{'failure':true}";
        break;
}//end switch


function removeGlAccount(){
    global $conn;
    $debug = false; 
    
    $accountCode = $_POST['glAcc'];
    
    //Check if there are gl transactions for this account
    $sql = "SELECT COUNT(*) as count FROM `account_journals` WHERE `accountcode` = '$accountCode'";

    if ($debug) echo $sql;

    $result = $conn->query($sql);
    $row = $result->fetch_assoc();
    if ($row['count'] > 0) {
        echo '{"failure":true,"msg":"Cannot delete this account, it has transactions"}';
        return;
    }

    // Check if GL is in Accounts Interbank
    $sql1 = "SELECT COUNT(*) as count FROM `account_interbank` WHERE `destAccountNo` = '$accountCode' OR `payingAccountNo` = '$accountCode'";

    if ($debug) echo $sql1;
    $result1 = $conn->query($sql1);
    $row1 = $result1->fetch_assoc();
    if ($row1['count'] > 0) {
        echo '{"failure":true,"msg":"Cannot delete this account, it is used in interbank transactions"}';
        return;
    }

    // Check if GL is in Account Suppliers
    $sql2 = "SELECT COUNT(*) as count FROM `account_supptrans` WHERE `account` = '$accountCode'";
    if ($debug) echo $sql2;
    $result2 = $conn->query($sql2);
    $row2 = $result2->fetch_assoc();
    if ($row2['count'] > 0) {
        echo '{"failure":true,"msg":"Cannot delete this account, it is used in supplier transactions"}';
        return;
    }

    // Check if GL is in Account Gl Journals
    $sql3 = "SELECT COUNT(*) as count FROM `accounts_gl_journals` WHERE `defaultAccount` = '$accountCode'";
    if ($debug) echo $sql3;
    $result3 = $conn->query($sql3);
    $row3 = $result3->fetch_assoc();
    if ($row3['count'] > 0) {
        echo '{"failure":true,"msg":"Cannot delete this account, it is used in GL Journals"}';
        return;
    }

    // If all checks pass, proceed to delete the account

    $sqla = "DELETE FROM `account_chartmaster` WHERE `accountcode` = '$accountCode'";
    if ($debug) echo $sqla;
    if ($conn->query($sqla)) {
        echo '{"success":true,"msg":"Account deleted successfully"}';
    } else {
        echo '{"failure":true,"msg":"Unable to delete account"}';
    }
}

function postConsultantInvoice($inputUser){
    global $conn;
    $debug=false;

        $inputDate=date('Y-m-d H:i:s');
        $transNO=getTransNo(18);
        $inputby=$inputUser;
        $invoiceNo=$_POST['invoiceNo'];
        $consultant=$_POST['consultant'];
        $description = $_POST['description'];
        $invoice_amount = $_POST['invoice_amount'];
        $amount_paid = $_POST['amount_paid'];
        $balance = $_POST['balance'];
        $inputby=$_POST['inputUser'];
        
        

        $bill_number=$_POST['bill_number'];
        $pid=$_POST['pid'];
        $patient=$_POST['patient'];

        $date=date_create($_POST['invoice_date']);
        $invoice_date=date_format($date,"Y-m-d");

        $date2=date_create($_POST['duedate']);
        $duedate=date_format($date2,"Y-m-d");


        $sql="insert into `care_ke_consultantsinvoice` (
            `invoiceNo`,`pid`,`patient`,`bill_number`,`consultant`,`invoice_date`,
            `description`,`invoice_amount`,`amount_paid`,`balance`,`inputby`,`inputDate`)
          values
            ('$invoiceNo','$pid','$patient','$bill_number','$consultant','$invoice_date',
            '$description','$invoice_amount','0','0','$inputby','$inputDate')";

        if($debug) echo $sql;

        if($conn->query($sql)){
            $success=true;

            // $sql = "update `care_ke_transactionnos` set transNo=transNo+1 where typeID=18";
            // if ($debug) echo $sql;
            // $conn->query($sql);

            // $sql = "update `purchorders` set `status`='Posted',`paymentStatus`='Pending',invoiceNo='$invoiceNo' where orderNo='$orderNo'";
            // if ($debug) echo $sql;
            // $conn->query($sql);

            // //debit the invoice received
            // postJournalEntries($transNO,$date,$supplier,$invoiceNo,'normal','',$account,$Total,'0','0','debit',$inputUser);
            // //credit the invoice received
            // postJournalEntries($transNO,$date,'Cash',$invoiceNo,'normal','','0','0',$account, $Total,'credit',$inputUser);
        }else{
            $success=false;
        }

        if($success){
            echo '{"success":true}';
        }else{
            echo '{"failure":true]';
        }
            
}

function getConsultantsInvoice(){
    global $conn;
    $debug = false;

    $sql = "select `ID`,`invoiceNo`,`pid`,`patient`,`bill_number`,`consultant`,`invoice_date`,`duedate`,
            `description`,`invoice_amount`,`amount_paid`,`balance`,`inputby`,
            `inputdate`
            from  `care_ke_consultantsinvoice`";
    
    if ($debug) echo $sql;

    $request = $conn->query($sql);
    $data = [];

    if ($request->num_rows > 0) {
        while ($row = $request->fetch_assoc()) {
            $data[] = $row;
        }
        echo json_encode($data, JSON_NUMERIC_CHECK);
    } else {
        echo json_encode([]);
    }

    $conn->close();
}

function getConsultants(){
    global $conn;
    $debug = false;

    $sql = "select `ID`,`consultant`,`consultantType`,`phone`,`address`,`email` from `care_ke_consultants`";
    
    if ($debug) echo $sql;

    $request = $conn->query($sql);
    $data = [];

    if ($request->num_rows > 0) {
        while ($row = $request->fetch_assoc()) {
            $data[] = $row;
        }
        echo json_encode($data, JSON_NUMERIC_CHECK);
    } else {
        echo json_encode([]);
    }

    $conn->close();
}


function getCashFlowStatement(){
    global $conn;
    $debug = false;

    $sql = "SELECT cash_point,rev_desc,pay_mode,SUM(amount) AS amount FROM `care_ke_receipts` WHERE currdate>'2024-12-31'
            GROUP BY rev_desc,pay_mode";
    
    if ($debug) echo $sql;

    $request = $conn->query($sql);
    $data = [];

    if ($request->num_rows > 0) {
        while ($row = $request->fetch_assoc()) {
            $data[] = $row;
        }
        echo json_encode($data, JSON_NUMERIC_CHECK);
    } else {
        echo json_encode([]);
    }

    $conn->close();
}


function getAgingDebtors(){
    global $conn;
    $debug = false;

    $sql = "SELECT t.ID,t.`accno`,d.`name`,t.`transtype`,t.`transdate`,SUM(`amount`) AS amount,
                CASE 
                    WHEN DATEDIFF(CURDATE(), transdate) <= 30 THEN SUM(`amount`)
                    ELSE 0
                END AS '_30', 
                CASE 
                    WHEN DATEDIFF(CURDATE(), transdate) > 30 AND DATEDIFF(CURDATE(), transdate) <= 60 THEN SUM(`amount`)
                    ELSE 0
                END AS '_60',
                CASE 
                    WHEN DATEDIFF(CURDATE(), transdate) > 60 AND DATEDIFF(CURDATE(), transdate) <= 90 THEN SUM(`amount`)
                    ELSE 0
                END AS '_90',
                CASE 
                    WHEN DATEDIFF(CURDATE(), transdate) > 90 THEN SUM(`amount`)
                    ELSE 0
                END AS 'Above90'
            FROM 
                `care_ke_debtortrans` t LEFT JOIN `care_ke_debtors` d ON t.accno=d.accno
            WHERE 
                transdate IS NOT NULL AND transdate>'2023-12-31' and t.accno<>''
            GROUP BY d.accno, t.transdate
            ORDER BY 
                d.`accno`, transdate";
    
    if ($debug) echo $sql;

    $request = $conn->query($sql);
    $data = [];

    if ($request->num_rows > 0) {
        while ($row = $request->fetch_assoc()) {
            $data[] = $row;
        }
        echo json_encode($data, JSON_NUMERIC_CHECK);
    } else {
        echo json_encode([]);
    }

    $conn->close();


} 


function getAgingSuppliers(){

    global $conn;
    $debug = false;

    $sql = "SELECT ID, s.supplierno, s.supplier, t.`transDate`, duedate, `debit`,
        CASE 
            WHEN DATEDIFF(CURDATE(), duedate) <= 30 THEN SUM(`debit`)
            ELSE 0
        END AS '_30',
        CASE 
            WHEN DATEDIFF(CURDATE(), duedate) > 30 AND DATEDIFF(CURDATE(), duedate) <= 60 THEN SUM(`debit`)
            ELSE 0
        END AS '_60',
        CASE 
            WHEN DATEDIFF(CURDATE(), duedate) > 60 AND DATEDIFF(CURDATE(), duedate) <= 90 THEN SUM(`debit`)
            ELSE 0
        END AS '_90',
        CASE 
            WHEN DATEDIFF(CURDATE(), duedate) > 90 THEN SUM(`debit`)
            ELSE 0
        END AS 'Above90'
    FROM 
        `account_supptrans` t LEFT JOIN `suppliers` s ON t.supplierno=s.supplierno
    WHERE 
        duedate IS NOT NULL
       GROUP BY s.supplierno
    ORDER BY 
        `supplierno`, duedate";
    
    if ($debug) echo $sql;

    $request = $conn->query($sql);
    $data = [];

    if ($request->num_rows > 0) {
        while ($row = $request->fetch_assoc()) {
            $data[] = $row;
        }
        echo json_encode($data, JSON_NUMERIC_CHECK);
    } else {
        echo json_encode([]);
    }

    $conn->close();


} 


function getTransNumbers(){

    global $conn;
    $debug = false;

    $sql = "SELECT `typeID`,`typeName`,`prefix`,`transNo`,`type` from `care_ke_transactionnos`";
    
    if ($debug) echo $sql;

    $request = $conn->query($sql);
    $data = [];

    if ($request->num_rows > 0) {
        while ($row = $request->fetch_assoc()) {
            $data[] = $row;
        }
        echo json_encode($data, JSON_NUMERIC_CHECK);
    } else {
        echo json_encode([]);
    }

    $conn->close();


} 

function updateTransNumbers(){
    global $conn;
    $debug = false;

    global $conn;
    $debug = false;

    $typeID = $_POST['typeID'];
    $typeName = $_POST['typeName'];
    $prefix = $_POST['prefix'];
    $type = $_POST['type'];
    $transNo = $_POST['transNo'];


    // Construct the SQL UPDATE statement
    $sql = "UPDATE `care_ke_transactionnos` SET `typeName` = '$typeName',`prefix` = '$prefix', `transNo` = '$transNo',`type` = '$type' WHERE `typeID` = '$typeID'";

    if ($debug) echo $sql;

    // Execute the query and check for success
    if ($conn->query($sql)) {
        echo '{"success":true}'; 
    } else {
        echo '{"failure":true,"msg":"Unable to update"}';
    }
} 

function postInterBankJournals($inputUser ){
    global $conn;
    $debug=false;

    $transDate=$_POST['transDate'];
    $description=$_POST['description'];
    $bank=$_POST['payingAccountNo'];
    $destAccountNo=$_POST['destAccountNo'];
    $destGlAccountNo=$_POST['destGlAccountNo'];
    $destAccountName=$_POST['destAccountName'];
    $destGlAccountNo=$_POST['destGlAccountNo'];
    $payingAccountName=$_POST['payingAccountName'];
    $payingAccountNo=$_POST['payingAccountNo'];
    $paymentMode=$_POST['paymentMode'];
    $status=$_POST['status'];
    $currency=$_POST['currency'];
    $inputDate=date('Y-m-d H:i:s');

    $reference=$_POST['destAccountNo'].' '.$_POST['destAccountName'];
    $reference2=$_POST['payingAccountNo'].' '.$_POST['payingAccountName'];
    $amount=$_POST['amount'];
    $journalNo = getTransNo(17);

    $sql="INSERT INTO `account_interbank` (
            `journalNo`,`transDate`,`description`,`destAccountNo`,`destAccountName`, `paymentMode`, `reference`, `status`,
            `payingAccountNo`,`payingAccountName`,`currency`,`amount`,`inputUser`,`inputDate`)
        VALUES
            ('$journalNo','$transDate','$description','$destAccountNo','$destAccountName','$paymentMode','$reference','$status',
            '$payingAccountNo','$payingAccountName','$currency','$amount','$inputUser','$inputDate')";

            if ($debug) echo $sql;

   
            if ($conn->query($sql)) {
                 //debit the invoice received
                postJournalEntries($journalNo,$transDate, $description, $reference,'normal',$bank, $destGlAccountNo,$amount,'','0','debit',$inputUser);
                //credit the invoice received
                postJournalEntries($journalNo,$transDate, $description, $reference2,'normal', $payingAccountNo,'','0', $payingAccountNo, $amount,'credit',$inputUser);
                
                $sql2 = "UPDATE care_ke_transactionnos SET transNo = transNo + 1 WHERE typeID = '17'";
                if($debug) echo $sql2;
                $conn->query($sql2);
       
                echo '{"success":true}'; 
            } else {
                echo '{"failure":true,"msg":"Unable to save"}';
            }

       
}

function updateInterBankJournals( $inputUser){
    global $conn;
    $debug=false;

    $transDate=$_POST['transDate'];
    $description=$_POST['description'];
    $bank=$_POST['payingAccountNo'];
    $destAccountNo=$_POST['destAccountNo'];
    $destGlAccountNo=$_POST['destGlAccountNo'];
    $destAccountName=$_POST['destAccountName'];
    $destGlAccountNo=$_POST['destGlAccountNo'];
    $payingAccountName=$_POST['payingAccountName'];
    $payingAccountNo=$_POST['payingAccountNo'];
    $paymentMode=$_POST['paymentMode'];
    $status=$_POST['status'];
    $currency=$_POST['currency'];
    $inputDate=date('Y-m-d H:i:s');

    $reference=$_POST['destAccountNo'].' '.$_POST['destAccountName'];
    $reference2=$_POST['payingAccountNo'].' '.$_POST['payingAccountName'];
    $amount=$_POST['amount'];
    $journalNo = getTransNo(17);

    $sql="INSERT INTO `account_interbank` (
            `journalNo`,`transDate`,`description`,`destAccountNo`,`destAccountName`, `paymentMode`, `reference`, `status`,
            `payingAccountNo`,`payingAccountName`,`currency`,`amount`,`inputUser`,`inputDate`)
        VALUES
            ('$journalNo','$transDate','$description','$destAccountNo','$destAccountName','$paymentMode','$reference','$status',
            '$payingAccountNo','$payingAccountName','$currency','$amount','$inputUser','$inputDate')";

            if ($debug) echo $sql;

   
            if ($conn->query($sql)) {
                 //debit the invoice received
                postJournalEntries($journalNo,$transDate, $description, $reference,'normal',$bank, $destGlAccountNo,$amount,'','','debit',$inputUser);
                //credit the invoice received
                postJournalEntries($journalNo,$transDate, $description, $reference2,'normal', $payingAccountNo,'','', $payingAccountNo, $amount,'credit',$inputUser);
                echo '{"success":true}'; 
            } else {
                echo '{"failure":true,"msg":"Unable to save"}';
            }

       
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

function getHangingEntries(){
    global $conn;
    $debug=false;

    $sql="Select * from account_journals_logs";
    if($debug) echo $sql;

    $request = $conn->query($sql);            
    $data = array();

    while ($row = $request->fetch_assoc()) {
        $data[] = $row;
    }

    echo json_encode($data, JSON_NUMERIC_CHECK);
}

function deleteHangingEntry(){
    global $conn;
    $debug = false;
    
    $journalNumber = $_REQUEST['journalNo'];

    $sql = "DELETE
            FROM
                `account_journals_logs`
            WHERE `journalNo` = '$journalNumber';";

    if ($debug) echo $sql;

    if($conn->query($sql)){
        echo '{"success":true,"msg":"Hanging Entry Deleted"}';
    }else{
        echo '{"Failure":true, "msg":"Unable to Delete Hanging Entry"}';        
    }
}

function updateHangingJournalEntry(){
    global $conn;
    $debug = false;

    $ID = $_REQUEST['ID'];
    $journalNo = $_REQUEST['journalNo'];
    $accountCode = $_REQUEST['accountcode'];
    $accountName = getAccountName($accountCode);      

    $sql = "UPDATE
            `care2x`.`account_journals_logs`
            SET
            `accountcode` = '$accountCode',
            `description` = '$accountName'
            WHERE `ID` = '$ID' AND `journalNo` = '$journalNo' ";

    if ($debug) echo $sql;

    if ($accountCode){
        if($accountName){
            if($conn->query($sql)){
                echo '{"success":true,"msg":"Hanging Entry Updated"}';
            }else{
                echo '{"Failure":true, "msg":"Unable to Update Hanging Entry - Database Issue "}';        
            }
        }else{
            echo '{"Failure":true, "msg":"Unable to Update Hanging Entry - Account Does not Exist in Chart Master"}';
        }
    }else{
        echo '{"Failure":true, "msg":"Unable to Update Hanging Entry - Account Code not captured"}';
    }

}


function clearHangingEntries(){
    global $conn;
    $debug = false;

    $sql = "INSERT INTO `account_journals` (
            `journalNo`, `journalDate`, `accountcode`, `description`, `reference`, `type`, 
            `bank_account`, `debit`, `credit`, `status`, `voucherNo`, `inputdate`, `inputuser`
            )
            SELECT 
            `journalNo`, `journalDate`, `accountcode`, `description`, `reference`, `type`, 
            `bank_account`, `debit`, `credit`, `status`, `voucherNo`, `inputdate`, `inputuser`
            FROM 
            `account_journals_logs`
            WHERE 
            `journalNo` IN (
                SELECT `journalNo`
                FROM (
                    SELECT `journalNo`
                    FROM `account_journals_logs`
                    GROUP BY `journalNo`
                    HAVING 
                    COUNT(*) = COUNT(`accountcode`) 
                    AND COUNT(*) = COUNT(`description`) 
                ) AS temp
            );";

    if ($debug) echo $sql;

    if($conn->query($sql)){
        $sql2 = "DELETE FROM `account_journals_logs`
                  WHERE `journalNo` IN (
                      SELECT `journalNo`
                      FROM (
                          SELECT `journalNo`
                          FROM `account_journals_logs`
                          GROUP BY `journalNo`
                          HAVING 
                          COUNT(*) = COUNT(`accountcode`) 
                          AND COUNT(*) = COUNT(`description`) 
                      ) AS temp
                  );";

        if($debug) echo $sql2;
        $conn->query($sql2);
        
        echo '{"success":true,"msg":"Successfully Cleared Complete Hanging Entries"}';
    }else{
        echo '{"Failure":true, "msg":"Unable to Complete Hanging Entry"}';        
    }
}

function getProfitLoss(){
    global $conn;
    $debug=false;
        $sql="SELECT 
                g.`groupname` AS group_name, 
                a.`accountname` AS account_name, 
                a.`groupname` AS account_type, 
                SUM(je.`debit`) AS total_debit, 
                SUM(je.`credit`) AS total_credit,
                (SUM(je.`credit`) - SUM(je.`debit`)) AS balance
                FROM `account_groups` g
                LEFT JOIN `account_chartmaster` a ON g.`groupname` = a.`accountcode`
                LEFT JOIN `account_gltrans` je ON a.`accountcode` = je.`account`
                WHERE g.`groupname` IN ('SALES', 'INCOME', 'COST OF GOODS SOLD', 'EXPENSE', 'PERSONNEL COST',
                'OPERATIONAL COSTS', 'SUPPLIES', 'STAFF IMPRESTS')
                GROUP BY g.`groupname`, a.`accountname`, a.`groupname`
                ORDER BY g.`groupname`";

    if($debug) echo $sql;

    $request = $conn->query($sql);
    $json = '{"failure":true}';

    if ($request->num_rows > 0) {
        while ($row[] = $request->fetch_assoc()) {
            $item = $row;
            $json = json_encode($item, JSON_NUMERIC_CHECK);
        }
    }

    echo $json;
    $conn->close();

}

function generateProfitLoss(){
    global $conn;
    $debug=false;

    ?>
    <link rel="stylesheet" href="css/reportsCss.css">
    <?php

            // Fetch income (revenue) and expense accounts by their respective groups
              $sql="SELECT 
                g.`groupname` AS group_name, 
                a.`accountname` AS account_name, 
                a.`groupname` AS account_type, 
                SUM(je.`debit`) AS total_debit, 
                SUM(je.`credit`) AS total_credit,
                (SUM(je.`credit`) - SUM(je.`debit`)) AS balance
                FROM `account_groups` g
                LEFT JOIN `account_chartmaster` a ON g.`groupname` = a.`accountcode`
                LEFT JOIN `account_gltrans` je ON a.`accountcode` = je.`account`
                WHERE g.`groupname` IN ('SALES', 'INCOME', 'COST OF GOODS SOLD', 'EXPENSE', 'PERSONNEL COST',
                'OPERATIONAL COSTS', 'SUPPLIES', 'STAFF IMPRESTS')
                GROUP BY g.`groupname`, a.`accountname`, a.`groupname`
                ORDER BY g.`groupname`";

            
                    if($debug) echo $sql;
                    $results = $conn->query($sql);

            // Organize data by revenue and expense
            $revenues = $expenses = [];
            $totalRevenue = $totalExpenses = 0;

            foreach ($results as $row) {
                if (in_array($row['group_name'], ['SALES', 'INCOME'])) {
                    $revenues[] = $row;
                    $totalRevenue += $row['balance'];
                } elseif (in_array($row['group_name'], ['COST OF GOODS SOLD', 'EXPENSE', 'PERSONNEL COST', 'OPERATIONAL COSTS', 'SUPPLIES', 'STAFF IMPRESTS'])) {
                    $expenses[] = $row;
                    $totalExpenses += abs($row['balance']); // Use abs() for expenses, as they are typically negative
                }
            }

            // Calculate net profit or loss
            $netProfit = $totalRevenue - $totalExpenses;

            $plOutput='';
            $plOutput.= "<div class=book>";

            $title=' BALANCE SHEET';

            $plOutput.="<div class=page>";
            $$plOutput.= "<div class=subpage>";

            // Display the Profit and Loss Report
            $plOutput.= "<h2>Profit and Loss Report</h2>";

            // Display Revenues
            $plOutput.= "<h3>Revenues</h3>";
            $plOutput.= "<table border='0'>";
            $plOutput.= "<tr><th>Account</th><th>Amount</th></tr>";
            foreach ($revenues as $revenue) {
                $plOutput.= "<tr><td>{$revenue['account_name']} ({$revenue['group_name']})</td><td>" . number_format($revenue['balance'], 2) . "</td></tr>";
            }
            $plOutput.= "<tr><th>Total Revenue</th><th>" . number_format($totalRevenue, 2) . "</th></tr>";
            $plOutput.= "</table><br>";

            // Display Expenses
            $plOutput.= "<h3>Expenses</h3>";
            $plOutput.= "<table border='0'>";
            $plOutput.= "<tr><th>Account</th><th>Amount</th></tr>";
            foreach ($expenses as $expense) {
                $plOutput.= "<tr><td>{$expense['account_name']} ({$expense['group_name']})</td><td>" . number_format($expense['balance'], 2) . "</td></tr>";
            }
            $plOutput.= "<tr><th>Total Expenses</th><th>" . number_format($totalExpenses, 2) . "</th></tr>";
            $plOutput.= "</table><br>";

            // Display Net Profit
            $plOutput.= "<h3>Net Profit (or Loss)</h3>";
            $plOutput.= "<table border='0'>";
            $plOutput.= "<tr><th>Net Profit</th><th>" . number_format($netProfit, 2) . "</th></tr>";
            $plOutput.= "</table><br>";

            $plOutput.="</div>
                        <div class=pageNos></div>
                    </div>";


            echo $plOutput;

}

function getBalanceSheet(){
    global $conn;
    $debug=false;
        $sql="SELECT 
                    g.`groupname` AS group_name,
                    a.`accountname` AS account_name,
                    a.`groupname` AS account_type,
                    SUM(je.`debit`) AS total_debit,
                    SUM(je.`credit`) AS total_credit,
                    (SUM(je.debit) - SUM(je.credit)) AS balance
                FROM `account_groups` g
                LEFT JOIN account_chartmaster a ON g.`groupname` = a.`groupname`
                LEFT JOIN `account_gltrans` je ON a.`accountcode` = je.`account`
                GROUP BY g.`groupname`, a.`accountname`, a.`groupname`
                ORDER BY g.`groupname`";

    if($debug) echo $sql;

    $request = $conn->query($sql);
    $json = '{"failure":true}';

    if ($request->num_rows > 0) {
        while ($row[] = $request->fetch_assoc()) {
            $item = $row;
            $json = json_encode($item, JSON_NUMERIC_CHECK);
        }
    }

    echo $json;
    $conn->close();

}

function generateBalanceSheet() {
    global $conn;
    $debug = false;
 
    ?>
    <link rel="stylesheet" href="css/reportsCss.css">
    <style>
        body {
            font-family: "Segoe UI", Arial, sans-serif;
            font-size: 14px;
            color: #000;
        }
        h2, h4 {
            text-align: center;
            margin: 0;
        }
        .header-line {
            border-bottom: 2px solid #000;
            margin: 10px 0;
        }
        table.balance-sheet {
            width: 100%;
            border-collapse: collapse;
        }
        .balance-sheet td {
            padding: 5px 8px;
            vertical-align: top;
        }
        .balance-sheet td:last-child {
            text-align: right;
        }
        .section-title {
            font-weight: bold;
            text-decoration: underline;
            font-size: 15px;
            padding-top: 10px;
        }
        .parent-group {
            font-weight: bold;
            border-bottom: 1px solid #000;
            padding-top: 8px;
        }
        .account-name {
            padding-left: 25px;
        }
        .total-row td {
            border-top: 1px solid #000;
            font-weight: bold;
        }
        .grand-total td {
            border-top: 2px solid #000;
            font-weight: bold;
            padding-top: 6px;
        }
    </style>
    <?php
 
    // Helper: format negative numbers in parentheses
    function formatAmount($amount) {
        return $amount < 0
            ? '(' . number_format(abs($amount), 2) . ')'
            : number_format($amount, 2);
    }
 
    // --- SQL Query ---
    $sql = "
        SELECT
            a.groupname,
            a.parentaccount,
            a.accountname,
            a.accountcode,
            SUM(b.debit) AS total_debit,
            SUM(b.credit) AS total_credit,
            (SUM(b.debit) - SUM(b.credit)) AS balance
        FROM account_chartmaster a
        LEFT JOIN account_journals b ON a.accountcode = b.accountcode
        WHERE a.groupname IN ('CURRENT ASSETS','NON CURRENT ASSET','LIABILITIES','EQUITY','CASH AND BANK BALANCES')
        GROUP BY a.parentaccount
        ORDER BY FIELD(a.groupname,
            'NON CURRENT ASSET','CURRENT ASSETS','CASH AND BANK BALANCES',
            'EQUITY','LIABILITIES'
        ), a.parentaccount
    ";
 
    if ($debug) echo "<pre>$sql</pre>";
 
    $results = $conn->query($sql);
 
    // --- Organize into nested structure ---
    $balanceSheet = [];
    foreach ($results as $row) {
        $group = strtoupper($row['groupname']);
        $parent = $row['parentaccount'] ?: 'Ungrouped';
        $balanceSheet[$group][$parent][] = [
            'account_name' => $row['accountname'],
            'balance' => $row['balance']
        ];
    }
 
    // --- Display ---
    echo "<div class='book'><div class='page'><div class='subpage'>";
    echo "<h2>BALANCE SHEET</h2>";
    echo "<h4>As at " . date('F d, Y') . "</h4>";
    echo "<div class='header-line'></div>";
    echo "<table class='balance-sheet'>";
 
    $totalAssets = 0;
    $totalLiabilitiesEquity = 0;
 
    // ==============================
    // ASSETS SECTION
    // ==============================
    echo "<tr><td colspan='2' class='section-title'>ASSETS</td></tr>";
 
    foreach (['NON CURRENT ASSET', 'CURRENT ASSETS', 'CASH AND BANK BALANCES'] as $section) {
        if (!empty($balanceSheet[$section])) {
            echo "<tr><td colspan='2' class='parent-group'>$section</td></tr>";
 
            $sectionTotal = 0;
 
            foreach ($balanceSheet[$section] as $parent => $accounts) {
                echo "<tr><td colspan='2' style='font-weight:bold; padding-left:10px;'>$parent</td></tr>";
 
                $parentTotal = 0;
                foreach ($accounts as $acc) {
                    echo "<tr>
                            <td class='account-name'>{$acc['account_name']}</td>
                            <td>" . formatAmount($acc['balance']) . "</td>
                          </tr>";
                    $parentTotal += $acc['balance'];
                }
 
                echo "<tr class='total-row'>
                        <td>Total $parent</td>
                        <td>" . formatAmount($parentTotal) . "</td>
                      </tr>";
 
                $sectionTotal += $parentTotal;
            }
 
            echo "<tr class='total-row'><td>Total $section</td><td>" . formatAmount($sectionTotal) . "</td></tr>";
            $totalAssets += $sectionTotal;
        }
    }
 
    echo "<tr class='grand-total'><td>Total Assets</td><td>" . formatAmount($totalAssets) . "</td></tr>";
 
    // ==============================
    // EQUITY AND LIABILITIES SECTION
    // ==============================
    echo "<tr><td colspan='2' class='section-title'>EQUITY AND LIABILITIES</td></tr>";
 
    foreach (['EQUITY', 'LIABILITIES'] as $section) {
        if (!empty($balanceSheet[$section])) {
            echo "<tr><td colspan='2' class='parent-group'>$section</td></tr>";
 
            $sectionTotal = 0;
 
            foreach ($balanceSheet[$section] as $parent => $accounts) {
                echo "<tr><td colspan='2' style='font-weight:bold; padding-left:10px;'>$parent</td></tr>";
 
                $parentTotal = 0;
                foreach ($accounts as $acc) {
                    echo "<tr>
                            <td class='account-name'>{$acc['account_name']}</td>
                            <td>" . formatAmount($acc['balance']) . "</td>
                          </tr>";
                    $parentTotal += $acc['balance'];
                }
 
                echo "<tr class='total-row'>
                        <td>Total $parent</td>
                        <td>" . formatAmount($parentTotal) . "</td>
                      </tr>";
 
                $sectionTotal += $parentTotal;
            }
 
            echo "<tr class='total-row'><td>Total $section</td><td>" . formatAmount($sectionTotal) . "</td></tr>";
            $totalLiabilitiesEquity += $sectionTotal;
        }
    }
 
    echo "<tr class='grand-total'><td>Total Equity and Liabilities</td><td>" . formatAmount($totalLiabilitiesEquity) . "</td></tr>";
 
    // --- Check Balance ---
    $difference = $totalAssets - $totalLiabilitiesEquity;
    if (abs($difference) > 1) {
        echo "<tr><td colspan='2' style='color:red; font-weight:bold;'>⚠ Difference Detected: " . formatAmount($difference) . "</td></tr>";
    }
 
    echo "</table>";
    echo "</div></div></div>";
}

function getTrialbalanceData(){
    global $conn;
    $debug=false;
        $sql="SELECT   a.`accountcode`, 
        a.`accountname`,
        SUM(je.`debit`) AS total_debit, 
        SUM(je.`credit`) AS total_credit
    FROM account_chartmaster a
    LEFT JOIN account_gltrans je ON a.`accountcode` = je.`account`
    where je.`credit` is not null and je.`debit` is not null
    GROUP BY a.`accountcode`, a.`accountname`";

    if($debug) echo $sql;

    $request = $conn->query($sql);
    $json = '{"failure":true}';

    if ($request->num_rows > 0) {
        while ($row[] = $request->fetch_assoc()) {
            $item = $row;
            $json = json_encode($item, JSON_NUMERIC_CHECK);
        }
    }

    echo $json;
    $conn->close();

}

function generateTriaBalance(){
    global $conn;
    $debug=false;
    ?>
    <link rel="stylesheet" href="css/reportsCss.css">
    <?php

     $sql="SELECT   a.`accountcode`, 
                a.`accountname`,
                SUM(je.`debit`) AS total_debit, 
                SUM(je.`credit`) AS total_credit
            FROM account_chartmaster a
            LEFT JOIN account_gltrans je ON a.`accountcode` = je.`account`
            where je.`credit` is not null and je.`debit` is not null
            GROUP BY a.`accountcode`, a.`accountname`";

            if($debug) echo $sql;
            $result = $conn->query($sql);

            $triaBalanaceOutput='';
          
            $triaBalanaceOutput=$triaBalanaceOutput. "<div class=book>";

            $title='TRIAL BALANCE';

            $triaBalanaceOutput=$triaBalanaceOutput. "<div class=page>";
            $triaBalanaceOutput=$triaBalanaceOutput. "<div class=subpage>
                    <table border=0 width='100%'>
                        <tr>
                            <td colspan=4 class=invTitle>$title</td>
                        </tr>";
            
                        $totalDebit = 0;
                        $totalCredit = 0;
        

                        $triaBalanaceOutput=$triaBalanaceOutput."<tr><th>ACCOUNT CODE</th><th>ACCOUNT</th><th>DEBIT</th><th>CREDIT</th></tr>";

            while ($row = $result->fetch_assoc()) {

                     "<tr>";
                $triaBalanaceOutput=$triaBalanaceOutput. "<td>" . $row['accountcode'] . "</td>";
                $triaBalanaceOutput=$triaBalanaceOutput. "<td>" . $row['accountname'] . "</td>";
                $triaBalanaceOutput=$triaBalanaceOutput. "<td align=right>" . number_format($row['total_debit'], 2) . "</td>";
                $triaBalanaceOutput=$triaBalanaceOutput. "<td align=right>" . number_format($row['total_credit'], 2) . "</td>";
                $triaBalanaceOutput=$triaBalanaceOutput. "</tr>";
                
                $totalDebit += $row['total_debit'];
                $totalCredit += $row['total_credit'];
            }    
            
            $triaBalanaceOutput=$triaBalanaceOutput. "<tr><th colspan=2 align=right>Total</th><th align=right>" . number_format($totalDebit, 2) . "</th>";
            $triaBalanaceOutput=$triaBalanaceOutput. "<th align=right>" . number_format($totalCredit, 2) . "</th></tr>";
            $triaBalanaceOutput=$triaBalanaceOutput. "</table>
                </div>
                 <div class=pageNos></div>
            </div>";

            $triaBalanaceOutput=$triaBalanaceOutput."</div>";
        
            echo $triaBalanaceOutput;

}

function postServicedOrders(){
    global $conn;
    $debug = false;
 
    $req_no = $_REQUEST['req_no'];
    $totalCost = $_REQUEST['totalCost'];
    $expenseAccount = $_REQUEST['expenseAccount'];
    $stockAccount = $_REQUEST['stockAccount'];
    $stockAccountName = getAccountName($_REQUEST['stockAccount']);
    $expenseAccountName = getAccountName($_REQUEST['expenseAccount']);
    $jounralNo = getTransNo(16);
    $inputUser=$_POST['inputUser'];
 
    $sql = "SELECT
                a.req_no, a.sup_storeId, a.sup_storeDesc, a.store_loc, a.Store_desc, a.qty_issued, a.issue_date, a.item_id,
                b.item_description, b.gl_sales_acct, b.buying_price, c.`st_name`
            FROM care_ke_internalserv a
            LEFT JOIN care_tz_drugsandservices b ON b.partcode = a.item_id
            LEFT JOIN care_ke_stlocation c ON c.st_id = a.`store_loc`
            WHERE a.req_no = $req_no";
    if($debug) echo $sql;
    $result = $conn->query($sql);
 
    if(!$expenseAccount){
 
            if ($result->num_rows > 0) {
                $items = [];
                $issue_date = null;
                $store_loc = '';
                $supStoreDesc = '';
               
                $row = $result->fetch_assoc();
                $issue_date = $row['issue_date'];
                $store_loc = $row['store_loc'];
                $ordering_store_name = $row['st_name'];
                $supStoreDesc = $row['sup_storeDesc'];
                // function postJournalEntriesLogs($creditorjournal,$trandate,$description,$reference,$type,$bank,
                //         $debitAccount,$debitAmount,$creditAccount, $creditAmount,$transType,$inputUser){

       
                //Debit
                postJournalEntriesLogs($jounralNo, $issue_date, $stockAccountName,  'Internal Order '. $req_no.' From Store: '. $ordering_store_name, 'Pending', '', $stockAccount, $totalCost, 0, 0, 'debit',$inputUser);                
                //Credit
                postJournalEntriesLogs($jounralNo, $issue_date, $expenseAccountName, 'Internal Order '. $req_no.' From Store: '. $ordering_store_name, 'Pending', '', 0, 0, $expenseAccount, $totalCost, 'credit',$inputUser);
       
                $sql2 = "UPDATE care_ke_transactionnos SET transNo = transNo + 1 WHERE typeID = '14'";
                if($debug) echo $sql2;
                $conn->query($sql2);
       
                echo '{"success":true,"msg":"Internal order serviced and journal entries posted to logs successfully!"}';
            } else {
       
                echo '{"Failure":true,"msg":"No records found"}';
            }
       
    }else{
        if(!$stockAccount){
            echo '{"Failure":true,"msg":"No Stock Account found"}';
        }else{
            if ($result->num_rows > 0) {
                $items = [];
                $issue_date = null;
                $store_loc = '';
                $supStoreDesc = '';
               
                $row = $result->assoc();
                $issue_date = $row['issue_date'];
                $store_loc = $row['store_loc'];
                $ordering_store_name = $row['st_name'];
                $supStoreDesc = $row['sup_storeDesc'];
 
                //Debit
                postJournalEntries($jounralNo, $issue_date, $stockAccountName,  'Internal Order '. $req_no.' From Store: '. $ordering_store_name, 'Pending', '', $stockAccount, $totalCost, 0, 0, 'debit',$inputUser);                
                //Credit
                postJournalEntries($jounralNo, $issue_date, $expenseAccountName,'Internal Order '. $req_no.' From Store: '. $ordering_store_name, 'Pending', '', 0, 0, $expenseAccount, $totalCost, 'credit',$inputUser);
       
                $sql2 = "UPDATE care_ke_transactionnos SET transNo = transNo + 1 WHERE typeID = '14'";
                if($debug) echo $sql2;
                $conn->query($sql2);
       
                echo '{"success":true,"msg":"Internal order serviced and journal entries posted successfully!"}';
            } else {
       
                echo '{"Failure":true,"msg":"No records found"}';
            }
        }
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

function postJournalEntriesLogs($creditorjournal,$trandate,$description,$reference,$type,$bank,
                        $debitAccount,$debitAmount,$creditAccount, $creditAmount,$transType,$inputUser){
    global $conn;
    $debug=false;
 
 
    $status='Posted';
    $inputDate=date('Y-m-d H:i:s');

    if($inputUser==''){
        $inputUser=$_SESSION["sess_login_username"];
    }else{
        $inputUser=$inputUser;
    }
 
    if($transType=='debit'){
        $transType=$debitAccount;
    }else{
        $transType=$creditAccount;
    }
 
    // $date=date_create($trandate);
    // $trandate=date_format($date,"Y-m-d");
 
    $sql="INSERT INTO `account_journals_logs` (
            `journalNo`,`journalDate`,`accountcode`,`description`,`reference`,`type`,`bank_account`,
            `debit`,`credit`,`status`,`inputdate`, `inputuser`)
        values(
            '$creditorjournal','$inputDate','$transType','$description','$reference','$type', '$bank',
            '$debitAmount','$creditAmount','$status','$inputDate','$inputUser')";
 
            if ($debug) echo $sql;
   
            if($conn->query($sql)){
                 return true;
            }else{
               return false;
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

function getGlJournalTypes() {
    global $conn;
    $debug=false;

    $sql = "SELECT * FROM account_journal_type";

    if($debug) echo $sql;

    $request = $conn->query($sql);

    while ($row[] = $request->fetch_assoc()) {
        $item = $row;
        $json = json_encode($item, JSON_NUMERIC_CHECK);
    }

    echo $json;  

}

function getGlJournals($inputUser) {
    global $conn;
    $debug=false;

    $sql = "SELECT j.*,t.`journalType`,c.`accountname` as defaultAccount FROM accounts_gl_journals j left join `account_journal_type` t
                on j.`journalType`=t.`ID` left join `account_chartmaster` c ON j.`defaultAccount`=c.`accountcode`";

    if($debug) echo $sql;

    $request = $conn->query($sql);

    while ($row[] = $request->fetch_assoc()) {
        $item = $row;
        $json = json_encode($item, JSON_NUMERIC_CHECK);
    }

    echo $json;  

}

        
function postJournalEntries($creditorjournal,$trandate,$description,$reference,$type,$bank,
                        $debitAccount,$debitAmount,$creditAccount, $creditAmount,$transType,$inputUser){
    global $conn;
    $debug=false;


    $status='Posted';
    $inputDate=date('Y-m-d H:i:s');
    $inputUser=$_SESSION["sess_login_username"];

    if($transType=='debit'){
        $transType=$debitAccount;
    }else{
        $transType=$creditAccount;
    }

    // $date=date_create($trandate);
    // $trandate=date_format($date,"Y-m-d");

    $sql="INSERT INTO `account_journals` (
            `journalNo`,`journalDate`,`accountcode`,`description`,`reference`,`type`,`bank_account`,
            `debit`,`credit`,`status`,`inputdate`, `inputuser`)
        values(
            '$creditorjournal','$inputDate','$transType','$description','$reference','$type', '$bank',
            '$debitAmount','$creditAmount','$status','$inputDate','$inputUser')";

            if ($debug) echo $sql;
    
            if($conn->query($sql)){
                 return true;
            }else{
               return false;
            }   
        
}

function getPaymentTerms(){
    global $conn;
    $debug = false ;

    $sql = "select * from `care_ke_paymentterms`";

    if($debug) echo $sql;

    $request = $conn->query($sql);

    while ($row[] = $request->fetch_assoc()) {
        $item = $row;
        $json = json_encode($item, JSON_NUMERIC_CHECK);
    }

    echo $json;  
}

function getInvoiceItems($orderNo){
    global $conn;
    $debug = false ;

    $sql = "SELECT d.`orderno`,d.`podetailitem`,g.itemcode,g.itemdescription,qtyrecd,d.`conversionfactor`,
                    g.stdCostunit,(g.stdCostunit*qtyrecd) AS totalCost FROM `grns` g LEFT JOIN `purchorderdetails` d ON g.`podetailitem`=d.`podetailitem`
            WHERE d.`orderno`='$orderNo'";

    if($debug) echo $sql;

    $request = $conn->query($sql);

    while ($row[] = $request->fetch_assoc()) {
        $item = $row;
        $json = json_encode($item, JSON_NUMERIC_CHECK);
    }

    echo $json;  
}

// function postPurchaseLedgers(){

//     $transNO=getTransNo(23);


//      //debit the invoice received
//      postJournalEntries($transNO,$date,$supplier,$invoiceNo,'normal','',$account,$Total,'','','debit');
//      //credit the invoice received
//      postJournalEntries($transNO,$date,'Cash',$invoiceNo,'normal','','','',$account, $Total,'credit');
// }

function postSupplierInvoice($inputUser){
    global $conn;
    $debug=false;

        $inputDate=date('Y-m-d H:i:s');
        $transNO=getTransNo(18);
        $inputUser=$_REQUEST['inputUser'];
        $invoiceNo=$_POST['suppreference'];
        $orderNo=$_POST['orderNo'];
        $Total = str_replace(',', '', $_POST['Total']);

        $account=$_POST['account'];
        $supplierno=$_POST['supplierno'];
        $supplier=$_POST['supplier'];

        $date=date_create($_POST['trandate']);
        $trandate=date_format($date,"Y-m-d");

        $date2=date_create($_POST['duedate']);
        $duedate=date_format($date2,"Y-m-d");


        $sql="INSERT into `account_supptrans` (
                `transno`, `transType`,`supplierno`,`suppreference`,`transDate`,`duedate`,`rate`,`debit`,`credit`,`ovgst`,
                `diffonexch`,`settled`, `account`,`alloc`,`transtext`,`hold`,`chequeNo`, `orderNo`,`invoiceNo`,`voucherNo`, `inputdate`,`inputUser`
            )VALUES  (
            '$transNO', '18', '$supplierno', '$invoiceNo','$trandate','$duedate','1','$Total','0','0',
                '0','0','$account','0','Invoice No $invoiceNo','0','','$orderNo','$invoiceNo','','$inputDate','$inputUser')";

        if($debug) echo $sql;

        if($conn->query($sql)){
            $success=true;

            $sql = "update `care_ke_transactionnos` set transNo=transNo+1 where typeID=18";
            if ($debug) echo $sql;
            $conn->query($sql);

            $sql = "update `purchorders` set `status`='Posted',`paymentStatus`='Pending',invoiceNo='$invoiceNo' where orderNo='$orderNo'";
            if ($debug) echo $sql;
            $conn->query($sql);

            //debit the invoice received
            postJournalEntries($transNO,$date,$supplier,$invoiceNo,'normal','',$account,$Total,'0','0','debit',$inputUser); //debit creditors control
            //credit the invoice received
            postJournalEntries($transNO,$date,'Cash',$invoiceNo,'normal','','0','0',$account, $Total,'credit',$inputUser); // 
        }else{
            $success=false;
        }

        if($success){
            echo '{"success":true}';
        }else{
            echo '{"failure":true]';
        }
            
}

function getItGlAccountt($partCode,$accoutType){
    global $conn;
    $debug=false;

    $sql="Select $accoutType FROM care_tz_drugsadnservices where partcode='$partCode'" ;

    if($debug) echo $sql;
    $results=$conn->query($sql);
    if($results->num_rows > 0){
        $row=$results->fetch_assoc();
        $accountCode= $row[0];
    }

return $accountCode;

}

function getAccountName($accountCode){
    global $conn;
    $debug=false;

    $sql= "SELECT accountname from account_chartmaster where accountcode='$accountCode'";
    if($debug) echo $sql;
    $results=$conn->query($sql);
    if($results->num_rows > 0){
        $row = $results->fetch_row();
        $accountName=$row[0];
    }

    return $accountName;
}



function postCustomerReceipt($pid,$bill_number,$refNo,$payMode,$glAccount,$glDesc,$patientControl,$inputUser){
    global $conn;
    $debug=false;

    $sql="select bill_date,p.pid,concat(p.`name_first`,' ',p.`name_2`,' ',p.`name_last`) as pnames,b.`bill_number`,
                 b.`encounter_nr`,sum(b.`total`) as totalBill,b.service_type,b.batch_no,d.`gl_sales_acct`,c.`accountname`,
                 sum(d.buying_price) as buying_price,d.`purchasing_class`,d.`gl_costofsales_acct`,d.`gl_inventory_acct`   from care_ke_billing b left join care_person p
            ON b.`pid`=p.`pid` left join `care_tz_drugsandservices` d on b.`partcode`=d.`partcode`
            left join account_chartmaster c on d.`gl_sales_acct`=c.`accountcode`
             where p.pid='$pid' and b.`bill_number`='$bill_number' and  b.`encounter_class_nr`=2 and b.updateTrans=0 and b.service_type='Payment'
            GROUP BY d.`purchasing_class`";
    
            $success=false;
            $transNO=getTransNo(2);
            if($debug) echo $sql;
            $results=$conn->query($sql);
            while($row=$results->fetch_assoc()){


                $date=$row["bill_date"];
                $inputDate=date('Y-m-d H:i:s');
                $inputUser=$inputUser;
                $pid=$row['pid'];
                $names=$row['pnames'];
                $billNumber=$row['bill_number'];
                $totalBill=$row['totalBill'];
                $batchNo=$row['batch_no'];
                $revAccountCode=$row['gl_sales_acct'];
                $revAccountName=getAccountName($row['gl_sales_acct']);
                $serviceType=$row['service_type'];
                $buying_price=$row['buying_price'];
                $purchsing_class=$row['purchasing_class'];
                $gl_costofsales_acct=$row['gl_costofsales_acct'];
                $gl_inventory_acct=$row['gl_inventory_acct'];

                $sql="insert into `account_customertrans` (`transNo`,`transType`,`transDate`,`dueDate`,`pid`,
                        `customer`,`account`,`reference`,`amount`,`total`,`status`,`inputDate`,`inputUser`,`payment`)
                        values('$transNO','Receipt','$date','$date','$pid','$names','$glAccount','$batchNo',
                        '$totalBill','$totalBill','Pending','$inputDate','$inputUser','PAID')";
                if($conn->query($sql)){
                    $success=true;

                
                     //debit the invoice received
                   postJournalEntries($transNO,$date,$glDesc,$purchsing_class .' '.$billNumber,'Normal','',$glAccount, $totalBill,0, 0,'debit',$inputUser);
                    
                    //credit the invoice received
                    postJournalEntries($transNO,$date,$revAccountName, $purchsing_class .' '.$billNumber,'normal','',0,0 ,$revAccountCode,$totalBill,'credit',$inputUser);

                    if($purchsing_class=='drug_list'){
                        //Cost of Goods Sold
                        $costAccountName=getAccountName($gl_costofsales_acct);
                        postJournalEntries($transNO,$date,  $costAccountName,$purchsing_class .' '.$billNumber,'Normal','', $gl_costofsales_acct,  $buying_price,0, 0,'debit',$inputUser);
                    
                        //credit the INventory received
                        $invAccountName=getAccountName($gl_inventory_acct);
                        postJournalEntries($transNO,$date,$invAccountName, $purchsing_class .' '.$billNumber,'normal','',0,0 ,$gl_inventory_acct, $buying_price,'credit',$inputUser);
                    }

                    $sql = "update `care_ke_transactionnos` set transNo=transNo+1 where typeID=2";
                    if ($debug) echo $sql;
                    $conn->query($sql);

                    $sql = "update `care_ke_billing` set updateTrans=1 where bill_number='$billNumber'";
                    if ($debug) echo $sql;
                    $conn->query($sql);
                }else{
                    $success=false;
                }
            }

            if($success){
                echo '{"success":true}';
            }else{
                echo '{"failure":true}';
            }
}

function finalizeAccountInvoice($accno,$inputUser){
    global $conn;
    $debug=false;

        if ($accno) {
             $sql = "SELECT distinct b.pid, b.bill_number, b.finalised, b.encounter_nr,e.encounter_date ,p.insurance_ID FROM  care_encounter e 
                    LEFT JOIN care_ke_billing b ON  e.pid=b.pid
                    LEFT JOIN care_person p on b.pid=p.pid
                      WHERE p.insurance_ID NOT IN ('CASH','-1','') AND e.`encounter_class_nr` = '2' AND b.`status` <> 'Finalized' and e.`is_discharged`=1 and b.`finalised`=0";
                      
                      if($debug) echo $sql;

                $results=$conn->query($sql);
                $numRows=$results->num_rows;
                if($numRows<1){
                    $finalResults['success'] = false;
                    $finalResults['message'] = "Bill is already finalized!!";                   
                     exit();
                }else{
                        while ($rows = $results->fetch_row()) {
                                $bill_number = $rows[1];
                                $enc_nr = $rows['encounter_nr'];
                                $pid = $rows[0];
                                $encounterNr = $rows[3];
                                $accno=$rows['insurance_ID'];
                                $enclass = 2;
                                $encounterDate = $rows[4];
                                $sql2 = "SELECT SUM(total) AS total FROM care_ke_billing WHERE pid = '$pid' AND `encounter_class_nr` = '2'
                                            AND service_type NOT IN ('payment') AND bill_number = $bill_number";
            
                                $result2 =   $conn->query($sql2);
                                $row2 = $result2->fetch_row();
            
                                $finalResults['bill'] = $row2[0];
            
                                $sql3 = "SELECT sum(total) as total FROM care_ke_billing WHERE pid = '$pid' and `encounter_class_nr`='2'
                                    and service_type in ('Payment') and bill_number = $bill_number";
 
                                    $result3 =   $conn->query($sql3);
                                    $row3 = $result3->fetch_row();
                
                                    $finalResults['paid'] = $row3[0];
                                    
                                    $balance = intval( $finalResults['bill'] -  $finalResults['paid']);
                                    $finalResults['balance'] = $balance;
                                    
                
                                    $trnsNo = getTransNo(15);
                                    $sql5 = "INSERT into
                                                `care_ke_debtortrans`(`transno`,`transtype`,`accno`, `pid`,`transdate`,`bill_number`,`amount`,`lastTransDate`,`lasttransTime`,`settled`,encounter_nr,accountNo)
                                            VALUES
                                                ('$trnsNo','15','$accno', '$pid','" . date('Y-m-d') . "','$bill_number','$balance','" . date('Y-m-d'). "','" . date('H:i:s') . "',0,'$encounterNr','$accno')";
                                            
                                    if ($debug)echo $sql5;
                                    if (  $conn->query($sql5)) {
                                        $sql3 = "update care_ke_transactionnos set transNo=transNo+1 where typeid=15";
                                        if ($debug) echo $sql3;
                                        $conn->query($sql3);
                                    }

                                        $sql6 = "UPDATE care_ke_billing SET `status`='Finalized',  finalised='1',finalisedBy='$inputUser' WHERE pid='$pid' and
                                                bill_number='$bill_number'";
                
                                        if (  $conn->query($sql6)) {
                                            $finalResults['success'] = true;
                                            $finalResults['message'] = "Account $accno finalized successfully!";
                                        }
                        }
                } 
           
        } else {
            $finalResults['success'] = false;
            $finalResults['message'] = "Please Select Account number to Finalize =";
        }
        echo json_encode($finalResults);

}
function finalizeAllInvoice($accno,$inputUser){
    global $conn;
    $debug=false;

        //if ($accno) {
         $sql = "SELECT distinct b.pid, b.bill_number, b.finalised, b.encounter_nr,e.encounter_date ,p.insurance_ID FROM  care_encounter e 
                    LEFT JOIN care_ke_billing b ON  e.pid=b.pid
                    LEFT JOIN care_person p on b.pid=p.pid
                      WHERE p.insurance_ID NOT IN ('CASH','-1','') AND e.`encounter_class_nr` = '2' AND b.`status` <> 'Finalized' and e.`is_discharged`=1 and b.`finalised`=0";
                      
                      if($debug) echo $sql;

                $results=$conn->query($sql);
                $numRows=$results->num_rows;
                if($numRows<1){
                    $finalResults['success'] = false;
                    $finalResults['message'] = "Bill is already finalized!!";                   
                     exit();
                }else{
                        while ($rows = $results->fetch_row()) {
                                $bill_number = $rows[1];
                                $enc_nr = $rows['encounter_nr'];
                                $pid = $rows[0];
                                $encounterNr = $rows[3];
                                $accno=$rows['insurance_ID'];
                                $enclass = 2;
                                $encounterDate = $rows[4];
                                $sql2 = "SELECT SUM(total) AS total FROM care_ke_billing WHERE pid = '$pid' AND `encounter_class_nr` = '2'
                                            AND service_type NOT IN ('payment') AND bill_number = $bill_number";
            
                                $result2 =   $conn->query($sql2);
                                $row2 = $result2->fetch_row();
            
                                $finalResults['bill'] = $row2[0];
            
                                $sql3 = "SELECT sum(total) as total FROM care_ke_billing WHERE pid = '$pid' and `encounter_class_nr`='2'
                                    and service_type in ('Payment') and bill_number = $bill_number";
 
                                    $result3 =   $conn->query($sql3);
                                    $row3 = $result3->fetch_row();
                
                                    $finalResults['paid'] = $row3[0];
                                    
                                    $balance = intval( $finalResults['bill'] -  $finalResults['paid']);
                                    $finalResults['balance'] = $balance;
                                    
                
                                    $trnsNo = getTransNo(15);
                                    $sql5 = "INSERT into
                                                `care_ke_debtortrans`(`transno`,`transtype`,`accno`, `pid`,`transdate`,`bill_number`,`amount`,`lastTransDate`,`lasttransTime`,`settled`,encounter_nr,accountNo)
                                            VALUES
                                                ('$trnsNo','15','$accno', '$pid','" . date('Y-m-d') . "','$bill_number','$balance','" . date('Y-m-d'). "','" . date('H:i:s') . "',0,'$encounterNr','$accno')";
                                            
                                    if ($debug)echo $sql5;
                                    if (  $conn->query($sql5)) {
                                        $sql3 = "update care_ke_transactionnos set transNo=transNo+1 where typeid=15";
                                        if ($debug) echo $sql3;
                                        $conn->query($sql3);
                                    }

                                        $sql6 = "UPDATE care_ke_billing SET `status`='Finalized',  finalised='1',finalisedBy='$inputUser' WHERE pid='$pid' and
                                                bill_number='$bill_number'";
                
                                        if (  $conn->query($sql6)) {
                                            $finalResults['success'] = true;
                                            $finalResults['message'] = "Account $accno finalized successfully!";
                                        }
                        }
                } 
           
        // } else {
        //     $finalResults['success'] = false;
        //     $finalResults['message'] = "Please Select Account number to Finalize =";
        // }
        echo json_encode($finalResults);

}

function postCustomerInvoice($pid,$bill_number,$inputUser){
    global $conn;
    $debug=false;

    $formStatus=$_REQUEST['formStatus'];

    if($formStatus=='OP' || $formStatus=='2'){
        $admType=2;
    }else{
        $admType=1;
    }

    $sql="select bill_date,p.pid,concat(p.`name_first`,' ',p.`name_2`,' ',p.`name_last`) as pnames,b.`bill_number`,
                 b.`encounter_nr`,sum(b.`total`) as totalBill,b.service_type,b.batch_no,d.`gl_sales_acct`,c.`accountname` 
                 ,sum(d.buying_price) as buying_price,d.`purchasing_class`,d.`gl_costofsales_acct`,d.`gl_inventory_acct`
          from care_ke_billing b left join care_person p ON b.`pid`=p.`pid` 
          left join `care_tz_drugsandservices` d on b.`partcode`=d.`partcode`
          left join account_chartmaster c on d.`gl_sales_acct`=c.`accountcode`
          where p.pid='$pid' and b.`bill_number`='$bill_number' and  b.`encounter_class_nr`='$admType' 
          and b.updateTrans='0' and b.service_type<>'Payment'
          GROUP BY d.`purchasing_class`";
    
            $success=false;
            $transNO=getTransNo(2);
            if($debug) echo $sql;
            $results=$conn->query($sql);
            while($row=$results->fetch_assoc()){


                $date=$row["bill_date"];
                $inputDate=date('Y-m-d H:i:s');
                $inputUser=$_SESSION["sess_login_username"];
                $pid=$row['pid'];
                $names=$row['pnames'];
                $billNumber=$row['bill_number'];
                $totalBill=$row['totalBill'];
                $batchNo=$row['batch_no'];
                $revAccountCode=$row['gl_sales_acct'];
                $revAccountName=getAccountName($row['gl_sales_acct']);
                $serviceType=$row['service_type'];
                $buying_price=$row['buying_price'];
                $purchasing_class=$row['purchasing_class'];
                $gl_costofsales_acct=$row['gl_costofsales_acct'];
                $gl_inventory_acct=$row['gl_inventory_acct'];


                $sql="insert into `account_customertrans` (`transNo`,`transType`,`transDate`,`dueDate`,`pid`,
                        `customer`,`account`,`reference`,`amount`,`total`,`status`,`inputDate`,`inputUser`,`payment`)
                        values('$transNO','Receipt','$date','$date','$pid','$names','2480','$batchNo',
                        '$totalBill','$totalBill','Pending','$inputDate','$inputUser','Pending')";
                if($conn->query($sql)){
                    $success=true;

                     //debit the invoice received
                   postJournalEntries($transNO,$date,'PATIENT CONTROL ACCOUNT',$serviceType .' '.$billNumber,'Normal','',2480, $totalBill,0, 0,'debit',$inputUser);
                    
                    //credit the invoice received
                    postJournalEntries($transNO,$date,$revAccountName, $serviceType .' '.$billNumber,'normal','',0,0 ,$revAccountCode,$totalBill,'credit',$inputUser);

                    if($purchasing_class=='drug_list'){
                        //Cost of Goods Sold
                        $costAccountName=getAccountName($gl_costofsales_acct);
                        postJournalEntries($transNO,$date,  $costAccountName,$purchasing_class .' '.$billNumber,'Normal','', $gl_costofsales_acct,  $buying_price,0, 0,'debit',$inputUser);
                    
                        //credit the INventory received
                        $invAccountName=getAccountName($gl_inventory_acct);
                        postJournalEntries($transNO,$date,$invAccountName, $purchasing_class .' '.$billNumber,'normal','',0,0 ,$gl_inventory_acct, $buying_price,'credit',$inputUser);
                    }

                    $sql = "update `care_ke_transactionnos` set transNo=transNo+1 where typeID=2";
                    if ($debug) echo $sql;
                    $conn->query($sql);

                    // $sql = "update `care_ke_billing` set updateTrans=1 where bill_number='$billNumber'";
                    // if ($debug) echo $sql;
                    // $conn->query($sql);
                }else{
                    $success=false;
                }
            }

            if($success){
                echo '{"success":true}';
            }else{
                echo '{"failure":true}';
            }
}
function postInvoices(){
    global $conn;
    $debug=false;


    $sql="select bill_date,p.pid,concat(p.`name_first`,' ',p.`name_2`,' ',p.`name_last`) as pnames,b.`bill_number`,
            b.`encounter_nr`,sum(b.`total`) as totalBill,b.service_type from care_ke_billing b left join care_person p
            on b.`pid`=p.`pid` where b.`bill_date`>'2024-06-01' and b.`encounter_class_nr`=2 and b.updateTrans='0' and b.service_type<>'Payment'
            group by b.`bill_number`";
    
            $success=false;
            if($debug) echo $sql;
            $results=$conn->query($sql);
            while($row=$results->fetch_assoc()){
                $date=date("",strtotime($row["bill_date"]));
                $inputDate=date('Y-m-d H:i:s');
                $transNO=getTransNo(2);
                $inputUser=$_SESSION["sess_login_username"];
                $pid=$row['pid'];
                $names=$row['pnames'];
                $billNumber=$row['bill_number'];
                $sql="insert into `account_customertrans` (`transNo`,`transType`,`transDate`,`dueDate`,`pid`,
                        `customer`,`account`,`reference`,`amount`,`total`,`status`,`inputDate`,`inputUser`)
                        values('$transNO','Invoice','$date','$date','$pid','$names','2480','INVOICE NO $billNumber',
                        'totalBill','totalBill','Pending','$inputDate','$inputUser')";
                if($conn->query($sql)){
                    $success=true;
                }else{
                    $success=false;
                }
            }
}



function insertOrUpdateAsset (){
    global $conn;
    $debug = false;

    $formStatus = $_POST['formStatus'];
    
    $assetId = $_POST['assetId'];
    $serialno = $_POST['serialNumber'];
    $barcode = $_POST['barCode'];
    $assetlocation = $_POST['assetLocation'];
    $cost = $_POST['cost'];
    $dtp=date_create($_POST['datePurchased']);
    $datepurchased =date_format($dtp,"Y-m-d");    
    $assetcategoryid = $_POST['assetCategory'];
    $description = $_POST['itemShortDescription'];
    $longdescription = $_POST['assetLongDescription'];
    $depntype = $_POST['depreciationType'];
    $depnrate = $_POST['depreciationRate'];

    if($formStatus == "New" && $assetId ==''){
        $sql = "SELECT * FROM `fixedassets` WHERE `serialno`= '$serialno'";

        if($debug) echo $sql;
        
        $result = $conn->query($sql);

        if ($result->num_rows > 0){
            echo '{"failure":true,"msg":"Asset addition failed - item Exists already !!"}';
        }else{
            $sql2 = "INSERT INTO `fixedassets` (
                `serialno`,`barcode`,`assetlocation`,`cost`,`accumdepn`,
                `datepurchased`,`disposalproceeds`,`assetcategoryid`,`description`,
                `longdescription`,`depntype`,`depnrate`,`disposaldate`
                )
                VALUES
                (
                    '$serialno','$barcode','$assetlocation','$cost','0',
                    '$datepurchased','0','$assetcategoryid','$description',
                    '$longdescription','$depntype','$depnrate','0000-00-00'
                );";
        
            if($debug) echo $sql2;
    
            if($conn->query($sql)){
                echo '{"success":true,"msg":"New Asset Added Successfully!!"}';
            }else{
                echo '{"failure":true,"msg":"New Asset addition failed !!"}';
            }
        }
        
    }else if($formStatus == "Update" && $assetId <>''){
        $sql = "UPDATE
                    `fixedassets`
                SET
                    `serialno` = '$serialno',`barcode` = '$barcode',`assetlocation` = '$assetlocation',
                    `cost` = '$cost',`datepurchased` = '$datepurchased',`assetcategoryid` = '$assetcategoryid',
                    `description` = '$description',`longdescription` = '$longdescription',`depntype` = '$depntype',
                    `depnrate` = '$depnrate'
                WHERE 
                    `assetid` = '$assetId';

                ";

        if($debug) echo $sql;

        if($conn->query($sql)){
            echo '{"success":true,"msg":"Updated Asset Successfully!!"}';
        }else{
            echo '{"failure":true,"msg":"Update for Asset failed !!"}';
        }
    } else{
        echo '{"failure":"true","msg":"Unable to either add or update Asset !!"}';
    }

}

function createAssetCat(){
    global $conn;
    $debug = false;

    $categoryid = $_POST['assetCategoryId'];
    $categorydescription = $_POST['assetCategoryName'];
    $costact = $_POST['fixedAssetCostGL'];
    $depnact = $_POST['profitLossDepGL'];
    $disposalact = $_POST['profitLossDispGL'];
    $accumdepnact = $_POST['balanceSheetAccDepGL'];
    $defaultdepnrate = $_POST['depreciationType'];
    $defaultdepntype = $_POST['depreciationRate'];

    $sql = "SELECT * FROM `fixedassetcategories` WHERE `categoryid`= '$categoryid'";

    if($debug) echo $sql;

    $result = $conn->query($sql);

    if ($result->num_rows > 0) {
        echo '{"failure":true,"msg":"Asset Category addition failed - item Exists already !!"}';
    } else {
        $sql2 = "INSERT INTO `fixedassetcategories` (
            `categoryid`,`categorydescription`,`costact`,`depnact`,
            `disposalact`,`accumdepnact`,`defaultdepnrate`,`defaultdepntype`
        )
        VALUES
        (
            '$categoryid','$categorydescription','$costact','$depnact',
            '$disposalact','$accumdepnact','$defaultdepnrate','$defaultdepntype'
        );";
        
        if($debug) echo $sql2;

        if($conn->query($sql2)){
            echo '{"success":true,"msg":"Created Asset Category Successfully!!"}';
        } else {
            echo '{"failure":true,"msg":"Creation for Asset Category failed !!"}';
        }
    }    
}

function updateAssetCat(){
    global $conn;
    $debug = false;

    $categoryid = $_POST['assetCategoryId'];
    $categorydescription = $_POST['assetCategoryName'];
    $costact = $_POST['fixedAssetCostGL'];
    $depnact = $_POST['profitLossDepGL'];
    $disposalact = $_POST['profitLossDispGL'];
    $accumdepnact = $_POST['balanceSheetAccDepGL'];
    $defaultdepnrate = $_POST['depreciationType'];
    $defaultdepntype = $_POST['depreciationRate'];

    $sql = "SELECT * FROM `fixedassetcategories` WHERE `categoryid`= '$categoryid'";

    if($debug) echo $sql;

    $result = $conn->query($sql);

    if ($result->num_rows > 0) {
        $sql2 = "UPDATE
                    `fixedassetcategories`
                SET
                    `categorydescription` = '$categorydescription',
                    `costact` = '$costact',
                    `depnact` = '$depnact',
                    `disposalact` = '$disposalact',
                    `accumdepnact` = '$accumdepnact',
                    `defaultdepnrate` = '$defaultdepnrate',
                    `defaultdepntype` = '$defaultdepntype'
                WHERE `categoryid` = '$categoryid';";

        if($debug) echo $sql2;

        if($conn->query($sql2)){
            echo '{"success":true,"msg":"Updated Asset Category Successfully!!"}';
        } else {
            echo '{"failure":true,"msg":"Update for Asset Category failed !!"}';
        }
    } else {
        echo '{"failure":true,"msg":"Update for Asset Category failed - item Does not Exist !!"}';
    }
}


function deleteAssetCat(){
    global $conn;
    $debug = false;

    $categoryid = $_POST['assetCategoryId'];

    $sql = "SELECT * FROM `fixedassetcategories` WHERE `categoryid`= '$categoryid'";

    $result = $conn->query($sql);

    if ($result->num_rows > 0){
        $sql2="DELETE
            FROM
            `fixedassetcategories`
            WHERE `categoryid` = '$categoryid';";
        
        if($debug) echo $sql2;

        if($conn->query($sql2)){
            echo '{"success":true,"msg":"Asset Category Successfully Deleted!!"}';
        }else{
            echo '{"failure":true,"msg":"Asset Category Delete failed !!"}';
        }
    }else{
        echo '{"failure":true,"msg":"Asset Category Deletion failed - item does not Exist !!"}';
    }

    $sql="DELETE
        FROM
        `fixedassetcategories`
        WHERE `categoryid` = '$categoryid';";
    
    if($debug) echo $sql;

    if($conn->query($sql)){
        echo '{"success":true,"msg":"Asset Category Successfully Deleted!!"}';
    }else{
        echo '{"failure":true,"msg":"Asset Category Delete failed !!"}';
    }
}

function getFixedAssets(){
    global $conn;
    $debug = false ;

    $sql = "SELECT
            `assetid`,`serialno`,`barcode`,`assetlocation`,`cost`,
            `accumdepn`,`datepurchased`,`disposalproceeds`,`assetcategoryid`,`description`,
            `longdescription`,`depntype`,`depnrate`,`disposaldate`
            FROM
            `fixedassets` ";

    if($debug) echo $sql;

    $request = $conn->query($sql);

    while ($row[] = $request->fetch_assoc()) {
        $item = $row;
        $json = json_encode($item, JSON_NUMERIC_CHECK);
    }

    echo $json;  
}

function getAssetCategories(){
    global $conn;
    $debug = false ;

    $sql = "SELECT
                `categoryid`,`categorydescription`,`costact`,`depnact`,
                `disposalact`,`accumdepnact`,`defaultdepnrate`,`defaultdepntype`
            FROM
                `fixedassetcategories`";

    if($debug) echo $sql;

    $request = $conn->query($sql);

    while ($row[] = $request->fetch_assoc()) {
    $item = $row;
    $json = json_encode($item, JSON_NUMERIC_CHECK);
    }

    echo $json;  
}


function updateGlAccount($accountDetails) {
    global $conn;
    $debug = false;
 
    $name = $_SESSION['sess_login_username'];
    
    unset($accountDetails['formStatus']);
  

    $sql = 'UPDATE account_chartmaster SET ';
    foreach ($accountDetails as $key => $value) {
        $sql .= $key . '="' . $value . '", ';
    }
    $sql = substr($sql, 0, -2) . ' WHERE accountcode="' . $accountDetails['accountcode'] . '"';
 
    if ($debug)
        echo $sql;
 
    if ($conn->query($sql)) {
        $results = '{"success": true }';
    } else {
        $results = '{"failure": true,"errNo":"Could not create for GL Account"}'; // Return the error message(s)
    }
    echo $results;
}


function validateGlAccount($accountcode) {
    global $conn;
    $debug = false;

    $psql = "select accountcode,accountname from account_chartmaster where accountcode='$accountcode'";

    if ($debug) echo $psql;

    $result = $conn->query($psql);
        if ($result->num_rows>0) {
            //echo "Success";
            return true;
        } else {
            return false;
        }
}

function createGlAccount($accountDetails) {
    global $conn;
    $debug = false;
    
    // echo "account code is ".$accountDetails['accountcode'];
    if ($accountDetails['accountcode'] == '') {
        $results = '{"failure":true,"errNo":"GL Account not created, check account code and name"}';
    } else {
        // echo "account code is ".$accountDetails['accountcode'] ." validate=".validateGlAccount($accountDetails['accountcode']);
        if (validateGlAccount($accountDetails['accountcode'])) {
            $results = '{"failure":true,"errNo":"The GL has been created already"}';
        } else {
            //echo "account code 2 is ".$accountDetails['accountcode'];
            $name = $_SESSION['sess_login_username'];
            $FieldNames='';
            $FieldValues='';

            unset($accountDetails['formStatus']);
            // unset($accountDetails['BookingNo']);

            foreach ($accountDetails as $key => $value) {
                $FieldNames.=$key . ', ';
                $FieldValues.='"' . $value . '", ';
            }

            $sql = 'INSERT INTO account_chartmaster (' . substr($FieldNames, 0, -2) . ') ' .
                    'VALUES (' . substr($FieldValues, 0, -2) . ') ';
            if ($debug)
                echo $sql;
            if ($conn->query($sql)) {
                $results = '{"success": true}'; // Return the error message(s)
            } else {
                $results = '{"success": false,"errNo":"2"}'; // Return the error message(s)
            }
        }
    }
    echo $results;
}

function getCutomerTrans(){
    global $conn;
    $debug=false;

    $startDate=$_REQUEST['startDate'];
    $endDate=$_REQUEST['endDate'];
    $searchParam=$_REQUEST['searchParam'];
    $transType=$_REQUEST['transType'];

    $sql="select `ID`,`transNo`,`transType`,`transDate`,`dueDate`,`pid`,`customer`,`account`,`reference`,`amount`,`total`,
    `payment`, `status`,`inputDate`, `inputUser` from `account_customertrans` where transNo<>''";

    if($searchParam<>''){
        $sql.=" AND pid='$searchParam' OR customer like '%$searchParam%'";
    }
    
    if($startDate<>'' &&  $endDate<>''){
        $sql.=" AND transDate between '$startDate' and '$endDate'";
    }

    if( $transType<>''){
        $sql.=" AND transType='$transType'";
    }

    $sql.=" order by transDate desc";

    if($debug) echo $sql;

    $request = $conn->query($sql);
    $data = array();

    while ($row = $request->fetch_assoc()) {
        $data[] = $row;
    }

    echo json_encode($data, JSON_NUMERIC_CHECK);

}

function getSupplierTrans($startDate,$endDate,$supplierNo){
   global $conn;
    $debug = false;

    $sql1 = "SELECT SUM(credit - debit) AS openingBalance 
             FROM care_ke_payments 
             WHERE pDate < '$startDate' AND voucher_no <> ''";
    $request1 = $conn->query($sql1);
    if($request1 && $request1->num_rows > 0){
        $row = $request1->fetch_assoc();
        $openingBalance = $row['openingBalance'] ?? 0;
    }


    $sql = "SELECT t.*,$openingBalance +SUM(credit - debit) OVER (ORDER BY `transDate` ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW) AS runningTotal
    , s.`supplier`, n.`typeName` AS transType 
            FROM `account_supptrans` t 
            LEFT JOIN suppliers s ON t.`supplierno`=s.`supplierno` 
            LEFT JOIN care_ke_transactionnos n ON t.`transType`=n.`typeID` WHERE t.ID<>''";

    if ($supplierNo <> '') {
        $sql .= " AND t.supplierno='$supplierNo'";
    }

    if ($startDate <> '' && $endDate <> '') {
        $sql .= " AND t.transDate BETWEEN '$startDate' AND '$endDate' ";
    }

    $sql .= " ORDER BY t.transDate DESC";

    if ($debug) echo $sql;

    $request = $conn->query($sql);
    $data = [];

    while ($row = $request->fetch_assoc()) {
        $data[] = $row;
    }

    echo json_encode($data, JSON_NUMERIC_CHECK);

}

function processJournal(){
    global $conn;
    $debug=false;
    $journalNo=getTransNo(22);    //$_REQUEST['journalNo'];
    $debit=$_REQUEST['debit'];
    $credit=$_REQUEST['credit'];
    $refrence=$_REQUEST['refrence'];
    $accountcode=$_REQUEST['accountcode'];
    $inputUser=$_REQUEST['inputUser'];

    // Balance guard: never process a journal whose debits do not equal its credits.
    $balSql="SELECT COALESCE(SUM(debit),0) AS td, COALESCE(SUM(credit),0) AS tc FROM account_journals_temp";
    $balRow=$conn->query($balSql)->fetch_assoc();
    $totalDebit=round((float)$balRow['td'],2);
    $totalCredit=round((float)$balRow['tc'],2);
    if($totalDebit<=0 || $totalCredit<=0 || $totalDebit!==$totalCredit){
        echo json_encode(array(
            'failure'=>true,
            'msg'=>'The journal must balance ie debits equal to credits before it can be processed. Debits='.number_format($totalDebit,2).', Credits='.number_format($totalCredit,2).'.'
        ));
        return;
    }

    $sql="SELECT `journalNo`,`date`,`accountcode`,`description`,`reference`,`type`,`bank_account`,
            `debit`,`credit`, `status`, `inputdate`, `inputuser` FROM account_journals_temp";
    if($debug) echo $sql;
    $request = $conn->query($sql);

    while ($row = $request->fetch_row()) {
    
        $sql="INSERT INTO `account_journals` (
            `journalNo`,`journalDate`,`accountcode`,`description`,`reference`,`type`,`bank_account`,
            `debit`,`credit`,`status`,`inputdate`, `inputuser`)
            VALUES (
            '".$row[0]."','".date('Y-m-d')."','".$row[2]."','".$row[3]."',
            '".$row[4]."','".$row[5]."','".$row[6]."',
            '".$row[7]."','".$row[8]."','".$row[9]."','".date('Y-m.d H:i:s')."','".$inputUser."')";

        if($debug) echo $sql;
        if(!$conn->query($sql)){
            echo '{"failure":true,"msg":"Error processing journal entry"}';
            return;
        }else{
          
        }
    }

     if( $accountcode=='1110'){
                //update the transaction number
                //$credit=-$credit;
            $sql="INSERT INTO `care_ke_payments`
                (`Cash_Point`,`Voucher_No`,`Pay_mode`,`pdate`,`ptime`,`gl_acc`,`gl_desc`,
                `cheque_no`,`payee`,`toward`,`control`,`ledger`,`ledger_code`,`ledger_desc`,
                `credit`,`input_User`,`total`,`printed`,weberp_syncd,department)
            VALUES (
                'P06','$journalNo','CAS','".date('Y-m-d')."','".date('H:i:s')."','".$accountcode."',
                '". $refrence."','','PETTY CASH BF','PETTY CASH BF','".$credit."','GL','1110','CASH IN HAND- PETTY CASH',
                '".$credit."','".$inputUser."','-".$debit."','0','0','Finance')" ;
        if($debug) echo $sql;
        $conn->query($sql);
        
    }
         
         
        $sql2="DELETE FROM account_journals_temp";
        $conn->query($sql2);

        $sql3="update care_ke_transactionnos set transno=transno+1 where typeid=22";
    if($conn->query($sql3)){
        echo '{"success":true}';
    }else{
        echo '{"failure":true}';
    }
    
   
}

function saveJournalEntry($jounalValues){
    global $conn;
    $debug=false;

    $accountcode=$jounalValues['accountcode'];
    $accountname=$_REQUEST['accountName'];
    $description=$jounalValues['description'];
    $date=date_create($jounalValues['inputDate']);
    $inputdate=date_format($date,"Y-m-d H:i:s");
    $reference=$jounalValues['refrence'];
    $dateUpdated=date('Y-m-d H:i:s');
    $inputUser=$_SESSION["sess_login_username"];
    $journalNo= getTransNo(22); //$jounalValues['journalNo'];

    $type=$jounalValues['type'];
    $bank_account=$jounalValues['bank_account'];

    if($jounalValues['debit']<>''){
        $debit=$jounalValues['debit'];
    }else{
        $debit=0;
    }

    if($jounalValues['credit']<>''){
        $credit=$jounalValues['credit'];
    }else{
        $credit=0;
    }

    $status='Pending';

    $sql = "insert into `account_journals_temp` (
        `journalNo`,`date`,`accountcode`,`description`,`reference`,`type`,`bank_account`,
        `debit`,`credit`, `status`,`inputdate`,`inputuser`)
      values(
          '$journalNo','$inputdate','$accountcode','$accountname','$reference','$type', '$bank_account',
          '$debit','$credit','$status','$inputdate','$inputUser')";

    if ($debug) echo $sql;

    if($conn->query($sql)){
        // $sql="update care_ke_transactionnos set transNo=transNo+1 where typeID=14";
        // $conn->query($sql)

        echo '{"success":true}';
    }else{
        echo '{"Failure":true}';
    }
}


function getJournalEntriesTemp(){
    global $conn;
    $debug=false;

    $sql="Select * from account_journals_temp";
    if($debug) echo $sql;

    $request = $conn->query($sql);            
    $data = array();

    while ($row = $request->fetch_assoc()) {
        $data[] = $row;
    }

    echo json_encode($data, JSON_NUMERIC_CHECK);

}

function getJournalEntries($searchParam,$startDate,$endDate){
    global $conn;
    $debug=false;

     $sql="Select * from account_journals WHERE journalNo<>''";

    if($searchParam<>''){
        $sql.=" AND journalNo='$searchParam'";
    }

    if($startDate<>'' and $endDate<>''){
        $sql.=" AND `journalDate` between '$startDate' AND ' $endDate'";
    }

    $sql.=" ORDER BY journalNo desc limit 100";

    if($debug) echo $sql;

    $request = $conn->query($sql);

    $data = array();

    while ($row = $request->fetch_assoc()) {
        $data[] = $row;
    }

    echo json_encode($data, JSON_NUMERIC_CHECK);

}

function getGlLedgerTransactions($searchParam,$startDate,$endDate){
    global $conn;
    $debug=false;

    $dt=date('Y-m-d');
    $firstDay= date("Y-m-01", strtotime($dt));
    $lastDay=date("Y-m-t", strtotime($dt));
    $searchParam=$_REQUEST['searchParam'];


    if($startDate<>''){
        $date=date_create($_REQUEST['startDate']);
        $startDate=date_format($date,"Y-m-d");
    }else{
        $startDate=$firstDay;
    }

    if($endDate<>''){
        $date=date_create($_REQUEST['endDate']);
        $endDate=date_format($date,"Y-m-d");
    }else{
        $endDate=$lastDay;
        $endDate=$_REQUEST['endDate'];            
        $startDate=$_REQUEST['startDate'];
    }


    $sql="select a.`groupname`,g.account,a.`accountname`,sum(debit) as debit,sum(credit) as credit from `account_gltrans` g
            left join account_chartmaster a on a.`accountcode`=g.`account`
            where debit>0 or credit>0
            group by account";

    if($searchParam<>''){
        $sql.=" AND (g.`account`='$searchParam' OR c.`accountname` like '%$searchParam%')";
    }


    if($debug) echo $sql;

    $request = $conn->query($sql);

    while ($row[] = $request->fetch_assoc()) {
        $item = $row;
        $json = json_encode($item, JSON_NUMERIC_CHECK);
    }

    echo $json;  

}

function getGlTransactions(){
    global $conn;
    $debug=false;

    $dt=date('Y-m-d');
    $firstDay= date("Y-m-01", strtotime($dt));
    $lastDay=date("Y-m-t", strtotime($dt));
    $searchParam=$_REQUEST['searchParam'];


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
        $endDate=$_REQUEST['endDate'];            
        $startDate=$_REQUEST['startDate'];
    }

     $sql1 = "SELECT (SUM(credit) - (debit)) AS openingBalance 
             FROM account_gltrans
             WHERE trandate < '$startDate'";
    $request1 = $conn->query($sql1);
    if($request1->num_rows > 0){
        $row = $request1->fetch_assoc();
        $openingBalance = $row['openingBalance'];
    }

    $sql="Select `counterindex`,`typeno`,`trandate`,g.`account`,c.`accountname`,`narrative`,`description`,`voucherNo`,`chequeno`,
                `debit`, credit,$openingBalance +SUM(credit - debit) OVER (ORDER BY `counterindex` ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW) AS runningTotal from `account_gltrans` g 
                left join  `account_chartmaster` c on g.`account`=c.`accountcode` 
                where g.`trandate` between '$startDate' and '$endDate' ";

    if($searchParam<>''){
        $sql.=" AND (g.`account`='$searchParam' OR c.`accountname` like '%$searchParam%')";
    }

    if($debug) echo $sql;

     $item = [];
    $request = $conn->query($sql);
    if($request && $request->num_rows > 0){
        while($row = $request->fetch_assoc()){
            $item[] = $row;
        }
    } else {
        echo "no Data Found";
    }
   
     $response = [
        "success" => true,
        "openingBalance" => $openingBalance,
        "data" => $item
    ];

    header('Content-Type: application/json');
    echo json_encode($response, JSON_NUMERIC_CHECK);
    $conn->close(); 

}


function getGlTrans(){
    global $conn;
    $debug=false;

    $sql="Select * from account_gltrans where type='10'";

    if($debug) echo $sql;

    $request = $conn->query($sql);

    while ($row[] = $request->fetch_assoc()) {
    $item = $row;
    $json = json_encode($item, JSON_NUMERIC_CHECK);
    }

    echo $json;  

}

function getTransNo($transType) {
    global $conn;
    $debug = false;
    $sql = "select `prefix`,`transNo` from `care_ke_transactionnos` where typeID=$transType";
    if ($debug)
        echo $sql;
    $result = $conn->query($sql);
    $row = $result->fetch_row();

    if($row[0]<>''){
        $currNo = $row[0].$row[1];
    }else{
        $currNo =$row[1];
    }
    
    return $currNo;
}


function processOrder(){
    global $conn;
    $debug=false;

    $orderNo=getTransNo(11);
    $supplierno=$_REQUEST['supplierNo'];

    $sql="INSERT INTO `purchorders` (
        `orderno`,`supplierno`,`comments`,`orddate`,`rate`,`dateprinted`,`allowprint`,`initiator`,
        `requisitionno`,`intostocklocation`,`deladd1`,`deladd2`,`deladd3`,`deladd4`,`deladd5`,`deladd6`,
        `tel`,`suppdeladdress1`,`suppdeladdress2`,`suppdeladdress3`,`suppdeladdress4`,`suppdeladdress5`,
        `suppdeladdress6`,`suppliercontact`,`supptel`,`contact`,`version`,`revised`,`realorderno`,
        `deliveryby`,`deliverydate`,`status`, `requisitionStatus`,`stat_comment`,`paymentterms`,`port`
      )
      VALUES ('$orderNo','$supplierno', 'comments', 'orddate', 'rate','dateprinted','allowprint','initiator',
          'requisitionno', 'intostocklocation','deladd1','deladd2','deladd3','deladd4','deladd5','deladd6',
          'tel','suppdeladdress1','suppdeladdress2','suppdeladdress3','suppdeladdress4','suppdeladdress5',
          'suppdeladdress6','suppliercontact','supptel','contact','version','revised','realorderno','deliveryby',
          'deliverydate','status','requisitionStatus','stat_comment','paymentterms','port')";


          $sql2="insert into `purchorderdetails` (
            `podetailitem`,`orderno`,`itemcode`,`deliverydate`,`itemdescription`,`glcode`,`qtyinvoiced`,
            `unitprice`,`actprice`,`stdcostunit`,`quantityord`,`quantityrecd`,`shiptref`,`jobref`,
            `completed`,`suppliersunit`,`suppliers_partno`,`assetid`,`conversionfactor`)
          values ('podetailitem','orderNo','itemcode','deliverydate','itemdescription','glcode','qtyinvoiced',
             'unitprice','actprice','stdcostunit','quantityord','quantityrecd','shiptref','jobref',
              'completed','suppliersunit','suppliers_partno','assetid','conversionfactor')";

}

function getAccountSection(){
    global $conn;
    $debug=false;

    $sql= "SELECT * FROM  account_section ";

    if($debug) echo $sql;
    $request=$conn->query($sql);
    if($request->num_rows>0){
        while($row[]=$request->fetch_assoc()){
            $item=$row;
            $json=json_encode($item,JSON_NUMERIC_CHECK);
        }
    }else{
        echo '';
    }
    
    echo $json;
    $conn->close();;
                
}

function getAccountGroups(){
    global $conn;
    $debug=false;

    $sql= "SELECT  * FROM  account_groups ";

    if($debug) echo $sql;
    $request=$conn->query($sql);
    if($request->num_rows>0){
        while($row[]=$request->fetch_assoc()){
            $item=$row;
            $json=json_encode($item,JSON_NUMERIC_CHECK);
        }
    }else{
        echo '';
    }
    
    echo $json;
    $conn->close();;
                
}
function getChartMaster($searchParam){
    global $conn;
    $debug=false;

    $sql= "SELECT accountcode,accountname,g.groupname,
                CASE WHEN g.pandl=0 THEN 'Balance Sheet' ELSE 'Profit/Loss' END AS acttype
                FROM account_chartmaster c,account_groups g
                WHERE c.groupname=g.groupname";

            if($searchParam<>''){
                $sql.=" AND c.accountcode='$searchParam' OR c.accountname like '%$searchParam%'";
            }

            $sql.=" ORDER BY c.accountname asc";

    if($debug) echo $sql;
    $request=$conn->query($sql);
    if($request->num_rows>0){
        while($row[]=$request->fetch_assoc()){
            $item=$row;
            $json=json_encode($item,JSON_NUMERIC_CHECK);
        }
    }else{
        echo '';
    }
    
    echo $json;
    $conn->close();;

}

function getBankReconciliation(){
    global $conn;
    $bankAccount = $conn->real_escape_string($_REQUEST['bankAccount']);

    $dt = date('Y-m-d');
    $firstDay = date("Y-m-01", strtotime($dt));
    $lastDay  = date("Y-m-t",  strtotime($dt));

    if ($_REQUEST['startDate'] != '') {
        $date = date_create($_REQUEST['startDate']);
        $startDate = date_format($date, "Y-m-d");
    } else {
        $startDate = $firstDay;
    }
    if ($_REQUEST['endDate'] != '') {
        $date = date_create($_REQUEST['endDate']);
        $endDate = date_format($date, "Y-m-d");
    } else {
        $endDate = $lastDay;
    }

    // Opening balance: all journal entries BEFORE the start date
    $sqlOpen = "SELECT COALESCE(SUM(debit), 0) AS total_debit, COALESCE(SUM(credit), 0) AS total_credit
                FROM account_journals
                WHERE accountcode = '$bankAccount' AND journalDate < '$startDate'";
    $openResult     = $conn->query($sqlOpen);
    $openRow        = $openResult ? $openResult->fetch_assoc() : ['total_debit' => 0, 'total_credit' => 0];
    $openingBalance = floatval($openRow['total_debit']) - floatval($openRow['total_credit']);

    // Transactions in the period
    $sqlTrans = "SELECT journalNo, DATE_FORMAT(journalDate, '%Y-%m-%d') AS journalDate,
                        description, reference, type,
                        COALESCE(debit, 0) AS debit,
                        COALESCE(credit, 0) AS credit,
                        COALESCE(status, '') AS status,
                        COALESCE(voucherNo, '') AS voucherNo
                 FROM account_journals
                 WHERE accountcode = '$bankAccount'
                   AND journalDate BETWEEN '$startDate' AND '$endDate'
                 ORDER BY journalDate, journalNo";

    $transResult  = $conn->query($sqlTrans);
    $transactions = [];
    $totalDebits  = 0;
    $totalCredits = 0;

    if ($transResult && $transResult->num_rows > 0) {
        while ($row = $transResult->fetch_assoc()) {
            $totalDebits  += floatval($row['debit']);
            $totalCredits += floatval($row['credit']);
            $transactions[] = $row;
        }
    }

    $closingBalance = $openingBalance + $totalDebits - $totalCredits;

    header('Content-Type: application/json');
    echo json_encode([
        'success'        => true,
        'openingBalance' => $openingBalance,
        'totalDebits'    => $totalDebits,
        'totalCredits'   => $totalCredits,
        'closingBalance' => $closingBalance,
        'transactions'   => $transactions
    ], JSON_NUMERIC_CHECK);
    $conn->close();
}

function generateBankReconciliation(){
    global $conn;
    $bankAccount = $conn->real_escape_string($_REQUEST['bankAccount']);

    $dt = date('Y-m-d');
    $firstDay = date("Y-m-01", strtotime($dt));
    $lastDay  = date("Y-m-t",  strtotime($dt));

    if ($_REQUEST['startDate'] != '') {
        $date = date_create($_REQUEST['startDate']);
        $startDate = date_format($date, "Y-m-d");
    } else {
        $startDate = $firstDay;
    }
    if ($_REQUEST['endDate'] != '') {
        $date = date_create($_REQUEST['endDate']);
        $endDate = date_format($date, "Y-m-d");
    } else {
        $endDate = $lastDay;
    }

    // Bank account details
    $sqlBank    = "SELECT * FROM account_banks WHERE glAccount = '$bankAccount' LIMIT 1";
    $bankResult = $conn->query($sqlBank);
    $bankDetails = ($bankResult && $bankResult->num_rows > 0) ? $bankResult->fetch_assoc() : [];
    $bankName   = htmlspecialchars($bankDetails['bankaccountname'] ?? $bankAccount);
    $bankNumber = htmlspecialchars($bankDetails['bankaccountnumber'] ?? '');
    $bankBranch = htmlspecialchars($bankDetails['branch'] ?? '');

    // Opening balance
    $sqlOpen = "SELECT COALESCE(SUM(debit), 0) AS total_debit, COALESCE(SUM(credit), 0) AS total_credit
                FROM account_journals
                WHERE accountcode = '$bankAccount' AND journalDate < '$startDate'";
    $openResult     = $conn->query($sqlOpen);
    $openRow        = $openResult ? $openResult->fetch_assoc() : ['total_debit' => 0, 'total_credit' => 0];
    $openingBalance = floatval($openRow['total_debit']) - floatval($openRow['total_credit']);

    // Period transactions
    $sqlTrans = "SELECT journalNo, DATE_FORMAT(journalDate, '%d/%m/%Y') AS journalDate,
                        description, reference, type,
                        COALESCE(debit, 0) AS debit,
                        COALESCE(credit, 0) AS credit,
                        COALESCE(status, 'Pending') AS status,
                        COALESCE(voucherNo, '') AS voucherNo
                 FROM account_journals
                 WHERE accountcode = '$bankAccount'
                   AND journalDate BETWEEN '$startDate' AND '$endDate'
                 ORDER BY journalDate, journalNo";

    $transResult  = $conn->query($sqlTrans);
    $transactions = [];
    $totalDebits  = 0;
    $totalCredits = 0;

    if ($transResult && $transResult->num_rows > 0) {
        while ($row = $transResult->fetch_assoc()) {
            $totalDebits  += floatval($row['debit']);
            $totalCredits += floatval($row['credit']);
            $transactions[] = $row;
        }
    }

    $closingBalance = $openingBalance + $totalDebits - $totalCredits;
    $runningBalance = $openingBalance;
    $startDateFmt   = date('d/m/Y', strtotime($startDate));
    $endDateFmt     = date('d/m/Y', strtotime($endDate));
    $generatedOn    = date('d/m/Y H:i');

    ?>
    <link rel="stylesheet" href="css/reportsCss.css">
    <style>
        body { font-family: "Segoe UI", Arial, sans-serif; font-size: 13px; color: #222; }
        .br-header { text-align: center; margin-bottom: 8px; }
        .br-header h2 { margin: 0; color: #1a237e; font-size: 18px; }
        .br-header p  { margin: 2px 0; color: #555; font-size: 12px; }
        .section-bar { background: #1565c0; color: #fff; font-weight: bold;
                       padding: 5px 10px; margin: 14px 0 4px 0; font-size: 13px; }
        .recon-table { width: 100%; border-collapse: collapse; font-size: 12px; }
        .recon-table th { background: #4caf50; color: #fff; padding: 6px 8px;
                          text-align: left; border: 1px solid #388e3c; }
        .recon-table td { padding: 4px 8px; border-bottom: 1px solid #e0e0e0; }
        .recon-table tr:nth-child(even) td { background: #f5f5f5; }
        .recon-table .num { text-align: right; font-family: monospace; }
        .recon-table .debit-row  td { color: #1565c0; }
        .recon-table .credit-row td { color: #b71c1c; }
        .recon-table .ob-row     td { font-weight: bold; background: #e8f5e9; }
        .summary-wrap { display: flex; gap: 30px; margin-top: 10px; flex-wrap: wrap; }
        .summary-box  { flex: 1; min-width: 280px; }
        .summ-table   { width: 100%; border-collapse: collapse; font-size: 13px; }
        .summ-table td { padding: 5px 10px; border-bottom: 1px solid #e0e0e0; }
        .summ-table .lbl  { font-weight: bold; text-align: right; width: 65%; }
        .summ-table .amt  { text-align: right; font-family: monospace; }
        .summ-table .grand td { font-weight: bold; font-size: 14px;
                                border-top: 2px solid #333; padding-top: 6px; }
        .recon-box { border: 1px solid #1565c0; padding: 10px 14px;
                     background: #e3f2fd; border-radius: 4px; font-size: 13px; }
        .recon-box h4 { margin: 0 0 8px 0; color: #1565c0; }
        .recon-box table { width: 100%; }
        .recon-box td  { padding: 4px 6px; }
        .recon-box .inp { border-bottom: 1px solid #555; width: 130px;
                          display: inline-block; min-height: 16px; }
        .footer-row { margin-top: 30px; display: flex; justify-content: space-between; font-size: 12px; }
        .footer-row div { text-align: center; width: 30%; border-top: 1px solid #333; padding-top: 4px; }
    </style>
    <?php

    $html  = "<div class='book'><div class='page'><div class='subpage'>";
    $html .= "<div class='br-header'><h2>BANK RECONCILIATION REPORT</h2>";
    $html .= "<p>Bank: <strong>$bankName</strong>";
    if ($bankNumber) $html .= " &nbsp;|&nbsp; Account No: <strong>$bankNumber</strong>";
    if ($bankBranch) $html .= " &nbsp;|&nbsp; Branch: <strong>$bankBranch</strong>";
    $html .= "</p><p>Period: <strong>$startDateFmt</strong> to <strong>$endDateFmt</strong>"
           . " &nbsp;|&nbsp; Generated: $generatedOn</p></div>";

    // GL Ledger table
    $html .= "<div class='section-bar'>GL LEDGER ENTRIES FOR THE PERIOD</div>";
    $html .= "<table class='recon-table'>";
    $html .= "<tr><th>Date</th><th>Voucher No</th><th>Reference</th><th>Description</th>"
           . "<th>Type</th><th class='num'>Debit (Receipts)</th>"
           . "<th class='num'>Credit (Payments)</th><th class='num'>Running Balance</th></tr>";
    $html .= "<tr class='ob-row'><td colspan='5'>Opening Balance (as at $startDateFmt)</td>"
           . "<td></td><td></td><td class='num'>" . number_format($openingBalance, 2) . "</td></tr>";

    foreach ($transactions as $t) {
        $d = floatval($t['debit']);
        $c = floatval($t['credit']);
        $runningBalance += $d - $c;
        $rowClass = ($d > 0 && $c == 0) ? 'debit-row' : 'credit-row';
        $html .= "<tr class='$rowClass'>";
        $html .= "<td>" . htmlspecialchars($t['journalDate']) . "</td>";
        $html .= "<td>" . htmlspecialchars($t['voucherNo']) . "</td>";
        $html .= "<td>" . htmlspecialchars($t['reference'] ?? '') . "</td>";
        $html .= "<td>" . htmlspecialchars($t['description'] ?? '') . "</td>";
        $html .= "<td>" . htmlspecialchars($t['type'] ?? '') . "</td>";
        $html .= "<td class='num'>" . ($d > 0 ? number_format($d, 2) : '') . "</td>";
        $html .= "<td class='num'>" . ($c > 0 ? number_format($c, 2) : '') . "</td>";
        $html .= "<td class='num'>" . number_format($runningBalance, 2) . "</td>";
        $html .= "</tr>";
    }
    if (empty($transactions)) {
        $html .= "<tr><td colspan='8' style='text-align:center;color:#888;padding:12px'>"
               . "No transactions found for this period.</td></tr>";
    }
    $html .= "</table>";

    // Summary section
    $html .= "<div class='section-bar'>RECONCILIATION SUMMARY</div>";
    $html .= "<div class='summary-wrap'>";

    // Left: GL Book Balance
    $html .= "<div class='summary-box'><table class='summ-table'>";
    $html .= "<tr><td class='lbl'>Opening Balance (before $startDateFmt)</td>"
           . "<td class='amt'>" . number_format($openingBalance, 2) . "</td></tr>";
    $html .= "<tr><td class='lbl'>Add: Total Receipts (Debits)</td>"
           . "<td class='amt'>" . number_format($totalDebits, 2) . "</td></tr>";
    $html .= "<tr><td class='lbl'>Less: Total Payments (Credits)</td>"
           . "<td class='amt'>(" . number_format($totalCredits, 2) . ")</td></tr>";
    $html .= "<tr class='grand'><td class='lbl'>Closing GL Book Balance</td>"
           . "<td class='amt'>" . number_format($closingBalance, 2) . "</td></tr>";
    $html .= "</table></div>";

    // Right: Bank Statement reconciliation (manual entry area)
    $html .= "<div class='summary-box'><div class='recon-box'>";
    $html .= "<h4>Bank Statement Reconciliation (Manual)</h4><table>";
    $rows = [
        ['Bank Statement Ending Balance',  ''],
        ['Add: Deposits in Transit',       ''],
        ['Less: Outstanding Cheques',      ''],
        ['Add/Less: Other Adjustments',    ''],
        ['<strong>Adjusted Bank Balance</strong>', ''],
        ['<strong>Difference (should be 0.00)</strong>', ''],
    ];
    foreach ($rows as $r) {
        $html .= "<tr><td>{$r[0]}</td><td><span class='inp'>&nbsp;</span></td></tr>";
    }
    $html .= "</table>";
    $html .= "<p style='font-size:11px;color:#555;margin:8px 0 0 0'>"
           . "GL Closing Book Balance: <strong>" . number_format($closingBalance, 2) . "</strong></p>";
    $html .= "</div></div>";
    $html .= "</div>"; // end summary-wrap

    // Signatures
    $html .= "<div class='footer-row'>";
    $html .= "<div>Prepared By<br><br>___________________________</div>";
    $html .= "<div>Reviewed By<br><br>___________________________</div>";
    $html .= "<div>Date<br><br>___________________________</div>";
    $html .= "</div>";

    $html .= "</div></div></div>";
    echo $html;
    $conn->close();
}

// ─── Bank Transactions (Receipt / Payment / Cash Banking) ────────────────────

function saveBankReceipt($inputUser) {
    global $conn;
    $debug = false;

    $transDate       = $conn->real_escape_string($_POST['transDate']);
    $bankAccount     = $conn->real_escape_string($_POST['bankAccount']);     // GL code of the bank
    $bankAccountName = $conn->real_escape_string($_POST['bankAccountName']);
    $creditGLAccount = $conn->real_escape_string($_POST['creditGLAccount']); // GL to credit (revenue/debtor)
    $description     = $conn->real_escape_string($_POST['description']);
    $reference       = $conn->real_escape_string($_POST['reference']);
    $paymentMode     = $conn->real_escape_string($_POST['paymentMode']);
    $chequeNo        = $conn->real_escape_string($_POST['chequeNo']);
    $amount          = floatval($_POST['amount']);
    $payer           = $conn->real_escape_string($_POST['payer']);

    if (!$transDate || !$bankAccount || !$creditGLAccount || $amount <= 0) {
        echo json_encode(['success' => false, 'msg' => 'Missing required fields: date, bank account, GL account, or amount.']);
        return;
    }

    $journalNo   = 'BR' . date('ymdHis');
    $narration   = $description ?: "Bank Receipt from $payer";

    // DEBIT bank account
    $ok1 = postJournalEntries($journalNo, $transDate, $narration, $reference,
                              'BankReceipt', $bankAccount,
                              $bankAccount, $amount, 0, 0, 'debit', $inputUser);
    // CREDIT source GL account
    $ok2 = postJournalEntries($journalNo, $transDate, $narration, $reference,
                              'BankReceipt', $bankAccount,
                              0, 0, $creditGLAccount, $amount, 'credit', $inputUser);

    if ($ok1 && $ok2) {
        echo json_encode(['success' => true, 'journalNo' => $journalNo,
                          'msg' => "Bank receipt $journalNo saved successfully."]);
    } else {
        echo json_encode(['success' => false, 'msg' => 'Error saving bank receipt. Please try again.']);
    }
    $conn->close();
}

function saveBankPayment($inputUser) {
    global $conn;
    $debug = false;

    $transDate      = $conn->real_escape_string($_POST['transDate']);
    $bankAccount    = $conn->real_escape_string($_POST['bankAccount']);     // GL code of the bank
    $bankAccountName= $conn->real_escape_string($_POST['bankAccountName']);
    $debitGLAccount = $conn->real_escape_string($_POST['debitGLAccount']);  // GL to debit (expense/payable)
    $description    = $conn->real_escape_string($_POST['description']);
    $reference      = $conn->real_escape_string($_POST['reference']);
    $paymentMode    = $conn->real_escape_string($_POST['paymentMode']);
    $chequeNo       = $conn->real_escape_string($_POST['chequeNo']);
    $amount         = floatval($_POST['amount']);
    $payee          = $conn->real_escape_string($_POST['payee']);
    $towards        = $conn->real_escape_string($_POST['towards']);

    if (!$transDate || !$bankAccount || !$debitGLAccount || $amount <= 0) {
        echo json_encode(['success' => false, 'msg' => 'Missing required fields: date, bank account, GL account, or amount.']);
        return;
    }

    $journalNo = 'BP' . date('ymdHis');
    $narration = $description ?: "Bank Payment to $payee - $towards";

    // DEBIT expense / payable GL account
    $ok1 = postJournalEntries($journalNo, $transDate, $narration, $reference,
                              'BankPayment', $bankAccount,
                              $debitGLAccount, $amount, 0, 0, 'debit', $inputUser);
    // CREDIT bank account
    $ok2 = postJournalEntries($journalNo, $transDate, $narration, $reference,
                              'BankPayment', $bankAccount,
                              0, 0, $bankAccount, $amount, 'credit', $inputUser);

    if ($ok1 && $ok2) {
        echo json_encode(['success' => true, 'journalNo' => $journalNo,
                          'msg' => "Bank payment $journalNo saved successfully."]);
    } else {
        echo json_encode(['success' => false, 'msg' => 'Error saving bank payment. Please try again.']);
    }
    $conn->close();
}

function saveCashBanking($inputUser) {
    global $conn;
    $debug = false;

    $transDate       = $conn->real_escape_string($_POST['transDate']);
    $bankAccount     = $conn->real_escape_string($_POST['bankAccount']);     // GL code of the bank
    $bankAccountName = $conn->real_escape_string($_POST['bankAccountName']);
    $cashGLAccount   = $conn->real_escape_string($_POST['cashGLAccount']);   // Cash/petty cash GL to credit
    $description     = $conn->real_escape_string($_POST['description']);
    $depositSlipNo   = $conn->real_escape_string($_POST['depositSlipNo']);
    $amount          = floatval($_POST['amount']);
    $receivedBy      = $conn->real_escape_string($_POST['receivedBy']);

    if (!$transDate || !$bankAccount || !$cashGLAccount || $amount <= 0) {
        echo json_encode(['success' => false, 'msg' => 'Missing required fields: date, bank account, cash GL account, or amount.']);
        return;
    }

    $journalNo = 'CB' . date('ymdHis');
    $narration = $description ?: "Cash Banking Deposit";
    $reference = $depositSlipNo ?: $journalNo;

    // DEBIT bank account (money arrives in bank)
    $ok1 = postJournalEntries($journalNo, $transDate, $narration, $reference,
                              'CashBanking', $bankAccount,
                              $bankAccount, $amount, 0, 0, 'debit', $inputUser);
    // CREDIT cash / petty cash GL account (cash leaves the till)
    $ok2 = postJournalEntries($journalNo, $transDate, $narration, $reference,
                              'CashBanking', $bankAccount,
                              0, 0, $cashGLAccount, $amount, 'credit', $inputUser);

    if ($ok1 && $ok2) {
        echo json_encode(['success' => true, 'journalNo' => $journalNo,
                          'msg' => "Cash banking $journalNo saved successfully."]);
    } else {
        echo json_encode(['success' => false, 'msg' => 'Error saving cash banking. Please try again.']);
    }
    $conn->close();
}

function getBankTransactions() {
    global $conn;
    $debug = false;

    $bankAccount = $conn->real_escape_string($_REQUEST['bankAccount']);

    $dt       = date('Y-m-d');
    $firstDay = date("Y-m-01", strtotime($dt));
    $lastDay  = date("Y-m-t",  strtotime($dt));

    if ($_REQUEST['startDate'] != '') {
        $d = date_create($_REQUEST['startDate']);
        $startDate = date_format($d, "Y-m-d");
    } else {
        $startDate = $firstDay;
    }
    if ($_REQUEST['endDate'] != '') {
        $d = date_create($_REQUEST['endDate']);
        $endDate = date_format($d, "Y-m-d");
    } else {
        $endDate = $lastDay;
    }

    $whereBank = $bankAccount ? "AND j.accountcode = '$bankAccount'" : "";

    $sql = "SELECT j.journalNo, DATE_FORMAT(j.journalDate, '%d/%m/%Y') AS journalDate,
                   j.description, j.reference, j.type,
                   COALESCE(j.debit, 0) AS debit,
                   COALESCE(j.credit, 0) AS credit,
                   COALESCE(j.status, '') AS status,
                   COALESCE(j.voucherNo, '') AS voucherNo,
                   j.inputuser
            FROM account_journals j
            WHERE j.journalDate BETWEEN '$startDate' AND '$endDate'
              $whereBank
            ORDER BY j.journalDate, j.journalNo";

    if ($debug) echo $sql;

    $result = $conn->query($sql);
    $data   = [];

    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $data[] = $row;
        }
    }

    header('Content-Type: application/json');
    echo json_encode($data, JSON_NUMERIC_CHECK);
    $conn->close();
}

function generateBankTransactionSlip() {
    global $conn;
    $debug = false;

    $journalNo = $conn->real_escape_string($_REQUEST['journalNo']);
    $type      = $conn->real_escape_string($_REQUEST['type'] ?? '');

    $sql = "SELECT j.*, b.bankaccountname, b.bankaccountnumber, b.branch,
                   c.accountname AS glAccountName
            FROM account_journals j
            LEFT JOIN account_banks b ON j.bank_account = b.glAccount
            LEFT JOIN account_chartmaster c ON j.accountcode = c.accountcode
            WHERE j.journalNo = '$journalNo'
            LIMIT 2";

    $result = $conn->query($sql);
    $rows   = [];
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
    }

    if (empty($rows)) {
        echo "<p style='color:red'>Transaction $journalNo not found.</p>";
        return;
    }

    $r          = $rows[0];
    $typeLabels = ['BankReceipt' => 'BANK RECEIPT', 'BankPayment' => 'PAYMENT VOUCHER', 'CashBanking' => 'CASH BANKING SLIP'];
    $typeLabel  = $typeLabels[$r['type']] ?? strtoupper($r['type']);
    $totalAmount= floatval($r['debit']) > 0 ? $r['debit'] : $r['credit'];

    ?>
    <link rel="stylesheet" href="css/reportsCss.css">
    <style>
        body { font-family: "Segoe UI", Arial, sans-serif; font-size: 13px; }
        .slip-box { border: 2px solid #1565c0; padding: 20px; max-width: 600px; margin: 20px auto; }
        .slip-title { text-align: center; font-size: 18px; font-weight: bold; color: #1a237e; border-bottom: 2px solid #1565c0; padding-bottom: 8px; margin-bottom: 14px; }
        .slip-row { display: flex; justify-content: space-between; padding: 4px 0; border-bottom: 1px solid #eee; }
        .slip-row .label { font-weight: bold; color: #555; width: 45%; }
        .slip-row .value { text-align: right; width: 55%; }
        .slip-amount { font-size: 20px; font-weight: bold; color: #1565c0; text-align: center; margin: 14px 0; }
        .slip-footer { margin-top: 30px; display: flex; justify-content: space-between; font-size: 11px; }
        .slip-footer div { text-align: center; width: 45%; border-top: 1px solid #333; padding-top: 4px; }
        @media print { body { background: white; } }
    </style>
    <?php

    echo "<div class='book'><div class='page'><div class='subpage'>";
    echo "<div class='slip-box'>";
    echo "<div class='slip-title'>$typeLabel</div>";

    if ($r['bankaccountname']) {
        echo "<div class='slip-row'><span class='label'>Bank Account:</span>"
           . "<span class='value'>" . htmlspecialchars($r['bankaccountname'])
           . " (" . htmlspecialchars($r['bankaccountnumber'] ?? '') . ")</span></div>";
    }
    echo "<div class='slip-row'><span class='label'>Reference No:</span>"
       . "<span class='value'>" . htmlspecialchars($r['journalNo']) . "</span></div>";
    echo "<div class='slip-row'><span class='label'>Date:</span>"
       . "<span class='value'>" . date('d/m/Y', strtotime($r['journalDate'])) . "</span></div>";
    if ($r['reference']) {
        echo "<div class='slip-row'><span class='label'>Ext. Reference:</span>"
           . "<span class='value'>" . htmlspecialchars($r['reference']) . "</span></div>";
    }
    echo "<div class='slip-row'><span class='label'>Description:</span>"
       . "<span class='value'>" . htmlspecialchars($r['description']) . "</span></div>";
    if ($r['glAccountName']) {
        echo "<div class='slip-row'><span class='label'>GL Account:</span>"
           . "<span class='value'>" . htmlspecialchars($r['glAccountName']) . "</span></div>";
    }
    echo "<div class='slip-amount'>KES " . number_format($totalAmount, 2) . "</div>";
    echo "<div class='slip-footer'>";
    echo "<div>Prepared By<br><br>___________________</div>";
    echo "<div>Received By<br><br>___________________</div>";
    echo "</div>";
    echo "</div></div></div></div>";

    $conn->close();
}

?>
 