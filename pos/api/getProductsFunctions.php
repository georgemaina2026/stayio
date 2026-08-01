<?php

// $limit = $_REQUEST['limit'];
// $start = $_REQUEST['start'];
// $formStatus = $_REQUEST['formStatus'];
// $searchParam = $_REQUEST['searchParam'];
// $locParam=$_REQUEST['location'];

// $item_number = $_POST['PartCode'];
// $partcode = $_POST['PartCode'];
// $item_description = $_POST['Item_Description'];
// $item_full_description = $_POST['Item_Full_Description'];
// $unit_price = $_POST['Unit_Price'];
// $purchasing_class = $_POST['Purchasing_Class'];
// $category = $_POST['Category'];
// $itemStatus = $_POST['Item_Status'];
// $sellingPrice = $_POST['selling_price'];
// $maximum = $_POST['Minimum'];
// $minimum = $_POST['Maximum'];
// $reorder = $_POST['Reorderlevel'];
// $unitMeasure = $_POST['Unit_Measure'];
// $gl_sales_acct = $_POST['gl_sales_acct'];
// $gl_inventory_acct = $_POST['gl_inventory_acct'];
// $gl_costofsales_acct = $_POST['gl_costofsales_acct'];

// $Purchasing_Unit = $_POST['Purchasing_Unit'];
// $Unit_qty = $_POST['Unit_Qty'];
// $MoreInfo = $_POST['MoreInfo'];
// $SalesArea = $_POST['salesAreas'];
// $presLevel = $_POST['PresLevel'];
// $presNHIF = $_POST['PresNHIF'];
// $isStockItem=$_POST['stockItem'];
// $chargeInAdmission=$_POST['ChargeInAdmission'];
// $isConsultation=$_POST['isConsultation'];
// $orderNo=$_REQUEST['orderNo'];
// $buyingPrice=$_REQUEST['buying_price'];

//$category=GetItemCategory($_REQUEST[partcode]);
$units = 'each';

function deleteProduct($partcode){
    global $db;
    $debug=false;

    $partcode=$_REQUEST['partcode'];
    $sql = "DELETE FROM `care_tz_drugsandservices` WHERE partcode='$partcode'";

    if ($debug) echo $sql;

    if($db->Execute($sql)){
        echo '{"success":true}';
    }else{
        echo '{"Failure":true}';
    }
}

function insertDrugsExpiry($expiryValues){
    global $db;
    $debug=false;

    $partcode=$expiryValues['partcode'];
    $batchNo=$expiryValues['batchNo'];
    $date=date_create($expiryValues['expiryDate']);
    $expiryDate=date_format($date,"Y-m-d");
    $status=$expiryValues['status'];
    $dateUpdated=date('Y-m-d H:i:s');
    $inputUser=$_SESSION["sess_login_username"];
    $date2=date_create($expiryValues['dateReceived']);
    $dateReceived=date_format($date2,"Y-m-d");
    $qtyInStore=$expiryValues['qtyInStore'];

    $sql = "INSERT INTO `care_ke_drugsexpiry` (
        `partcode`,`dateReceived`,`qtyInStore`,`batchNo`,
        `expiryDate`,`status`, `dateUpdated`, `inputUser`)
      VALUES  (
          '$partcode','$dateReceived','$qtyInStore','$batchNo',
          '$expiryDate','$status','$dateUpdated', '$inputUser')";

    if ($debug) echo $sql;

    if($db->Execute($sql)){
        echo '{"success":true}';
    }else{
        echo '{"Failure":true}';
    }
}


function updateDrugsExpiry(){
    global $db;
    $debug=false;

    $ID=$_REQUEST['ID'];
    $batchNo=$_REQUEST['batchNo'];
   // $expiryDate=$_REQUEST['expiryDate'];
    $date=date_create($_REQUEST['expiryDate']);
    $expiryDate=date_format($date,"Y-m-d");
    $status=$_REQUEST['status'];
    $dateUpdated=date('Y-m-d H:i:s');
    $inputUser=$currUser=$_SESSION["sess_login_username"];

    $sql = "update `care_ke_drugsexpiry`
    set
      `batchNo` = '$batchNo',
      `expiryDate` = '$expiryDate',
      `status` = '$status',
      `dateUpdated` = '$dateUpdated',
      `inputUser` = '$inputUser'
    where `ID` = '$ID'";

    if ($debug) echo $sql;

    if($db->Execute($sql)){
        echo '{"success":true}';
    }else{
        echo '{"Failure":true}';
    }
}


function getDrugsList($searchParam,$start,$limit) {
    global $db;
    $debug = false;

    $storeLoc=$_REQUEST['storeLoc'];
    $availablestores= $_REQUEST['availablestores'];
    //echo 'Store Locations '.$availablestores;
    $levels=$_REQUEST['levels'];
    $formStatus=$_REQUEST['formStatus'];
    $searchParam=$_REQUEST['searchParam'];
    $suppStore=$_REQUEST['suppStore'];

    // Convert string to array if needed
    if (is_string($availablestores)) {
        $availablestores = json_decode(str_replace("'", '"', $availablestores), true);
    }
    $in_clause =  "'" . implode("','", $availablestores) . "'";

    $sql = "SELECT d.`partcode`,d.`item_description`,c.`item_Cat`,d.`unit_price`
                    ,d.buying_price,c.`catID`
                    ,s.quantity,s.`loccode`,d.unit_measure,d.purchasing_unit
            FROM care_tz_drugsandservices d 
            LEFT JOIN care_tz_itemscat c ON d.`category`=c.`catID` 
            LEFT JOIN care_ke_locstock s ON d.`partcode`=s.stockid
            where partcode<>''";


            //Mt. Kenya code=========================
            // if($formStatus=='Orders'){
            //      $sql.=" AND s.quantity>-1  AND s.`loccode` IN('DISPENS','MAIN','GEN')";
            // } elseif($formStatus=='Prescription'){
            //         $sql.=" AND s.quantity>0 and s.`loccode` IN ('DISPENS')";
            // }
            //============================================================
    
            //    //Dreamland code=========================
            // if($formStatus=='Orders'){
            //      $sql.=" AND s.quantity>-1  AND s.`loccode` IN('DISPENS','THR','EYE','DMCC','MAIN','GEN')";
            // } elseif($formStatus=='Prescription'){
            //         $sql.=" AND s.quantity>0 and s.`loccode` IN ('DISPENS','THR','EYE','DMCC')";
            // }
            // //============================================================
    
        
        if($formStatus=='Orders'){
                $sql.=" AND s.quantity>0  AND s.`loccode`='$suppStore'";

        } elseif($formStatus=='Prescription'){
                $sql.=" AND s.quantity>0 and s.`loccode` IN ($in_clause)";

        }elseif($formStatus=='purchases'){
                $sql.=" AND s.quantity>-1 and s.`loccode` IN ($in_clause)";
        }
            
    if($searchParam<>''){
        $sql=$sql." and  d.item_description like '%$searchParam%' OR partcode='$searchParam'";
    }
    
    $sql=$sql." order by d.`item_description` asc";

    if ($debug)
        echo $sql;

    $result = $db->Execute($sql);
    $total = $result->RecordCount();
    echo '[';
    $counter = 0;
    while ($row = $result->FetchRow()) {
        $description = preg_replace('/[^a-zA-Z0-9_ -]/s', '', $row['item_description']);

        echo '{"PartCode":"' . $row['partcode'] . '","Description":"' . $description
            . '","CatID":"' . $row['catID']. '","Category":"' . $row['item_Cat'] 
            . '","Price":"' . $row['unit_price'] . '","QtyInStore":"' . $row['quantity'] . '","Store":"' . $row['loccode']
            . '","buying_price":"' . $row['buying_price']. '","unit_measure":"' . $row['unit_measure']
            . '","purchasing_unit":"' . $row['purchasing_unit']. '"}';

        $counter++;

        if ($counter <> $total) {
            echo ",";
        }
    }
    echo ']';
}

function getDrugsExpiry(){
    global $conn;
    $debug = false;

    $sql = "SELECT  e.`ID`, d.`partcode`,d.`item_description`, MAX(`dateReceived`) AS datereceived, l.`quantity`,`batchNo`, `expiryDate`,`status`,`dateUpdated`, `inputUser`
                FROM `care_ke_drugsexpiry` e LEFT JOIN care_tz_drugsandservices d ON e. partcode=d.`partcode`
                LEFT JOIN `care_ke_locstock` l ON e.`partcode`=l.`stockid`
                WHERE l.`loccode`='MAIN'
                GROUP BY e.`partcode`";

    if ($debug) echo $sql;
            
    $request = $conn->query($sql);

    $data = array();

    while ($row = $request->fetch_assoc()) {
        $data[] = $row;
    }

    echo json_encode($data, JSON_NUMERIC_CHECK);
}


function getSupplierType(){
    global $conn;
    $debug = false;
 
    $sql = "SELECT `typeid`, `typename` FROM `suppliertype`";
 
    if($debug) echo $sql;
    $req = $conn -> query($sql);
    if($req->num_rows>0){
        while($row[]= $req->fetch_assoc()){
            $item = $row;
            $json=json_encode($item, JSON_NUMERIC_CHECK);
        }      
       
    }else{
        echo '{"failure":true}';
    }
 
    echo $json;
    $conn -> close();
}

function clearStockCount(){
    global $db;
    $debug = false;

    $sql = "DELETE FROM `care_ke_stockcounts`";

        if ($debug) echo $sql;

    if($db->Execute($sql)){

        $sql2 = "DELETE FROM `care_ke_stockcounts_temp`";
        if($db->Execute($sql2)){
            echo '{"success":true,"msg":"Stock Count Cleared"}';
        }else{
            echo '{"Failure":true,"msg":"Unable to clear Temp Stock Count Table"}';
        }        
    }else{
        echo '{"Failure":true,"msg":"Unable to clear Stock Count table"}';
    }

}

function getStocksInfo() {

    $json_data = $_POST['updateStock'];
    $strData = json_decode($json_data);

    if (!empty($strData)) {
        updateStockCount($strData);
    } else {
        getStockCounts();
    }
}

function getStockCounts(){
    global $conn;
    $debug = false;
    $storeId = $_REQUEST['storeId'];

    $sql = "SELECT * FROM care_ke_stockcounts";

    if($storeId <>''){
        $sql .=" WHERE `loccode`='$storeId'";
    }

    if($debug) echo $sql;

    $request = $conn->query($sql);

    while ($row[] = $request->fetch_assoc()) {
        $item = $row;
        $json = json_encode($item,JSON_NUMERIC_CHECK);
    }
    echo $json;

}


function updateStockCount($strData){
    global $conn;
    $debug = false;

    $qtycounted = $strData->qtycounted;
    $id = $strData->id;
    $dateUpdated = date('Y-m-d');
    $reference = "Updated";

    $sql = "UPDATE care_ke_stockcounts SET qtycounted = '$qtycounted', dateUpdated='$dateUpdated', reference='$reference' WHERE id = '$id' ";

    if($debug) echo $sql;

    if($conn->query($sql)){
        echo '{"success":true,"msg":"Update to table -care_ke_stockcounts- is a success"}';
    }else{
        echo '{"failure":true,"msg":"Update into table -care_ke_stockcounts- failed"}';
    }
}

function createNewStock(){
    global $conn;
    $debug = false;
    $dateUpdated = date('Y-m-d');
    $reference = "Created";

    $sql = "INSERT INTO `care_ke_stockcounts` (`stockid`,`loccode`,`itemDescription`,`quantity`,`dateUpdated`,`reference`)
            SELECT l.`stockid`,l.`loccode`,d.`item_description`,l.`quantity`, '$dateUpdated','$reference' FROM care_ke_locstock l
            LEFT JOIN care_tz_drugsandservices d ON l.`stockid` = d.`partcode`";

    if($debug) echo $sql;

    if($conn->query($sql)){
        echo '{"success":true,"msg":"Insertion to table -care_ke_stockcounts- is a success"}';
    }else{
        echo '{"failure":true,"msg":"Insertion into table -care_ke_stockcounts- failed"}';
    }
}

function importStockCount() {
    global $conn;
    $debug = false;

    $stockData = $_REQUEST['jsonData'];
    $data = json_decode($stockData, true);    
    $error = 0;
     
    foreach($data as $row){
        $stockid = $row['Stockid'];
        $itemDescription = $row['ItemDescription'];
        $loccode = $row['Loccode'];
        $quantity = $row['Quantity'];
        $qtycounted = $row['Qtycounted'];
        $reference = "Imported"; 
        $dateUpdated = date('Y-m-d');
        
        
        $stmt = "INSERT INTO care_ke_stockcounts_temp (stockid, itemDescription, loccode, quantity, qtycounted, reference, dateUpdated) 
                VALUES ('$stockid', '$itemDescription', '$loccode', '$quantity', '$qtycounted', '$reference','$dateUpdated')";
        
        if ($debug) echo $stmt; 

        if($conn->query($stmt)){
            $error = 0;
        }else{
            $error = 1;
        }
        
    }

    if($error == 0){
        echo '{"success":true,"msg":"Insertion to table -care_ke_stockcounts- is a success"}';
    }else{
        echo '{"failure":true,"msg":"Insertion into table -care_ke_stockcounts- failed"}';
    }
    
}

function displayTempStock(){
    global $conn;
    $debug = false;

    $sql = "SELECT * FROM care_ke_stockcounts_temp";

    if($debug) echo $sql;

    $request = $conn->query($sql);

    while ($row[] = $request->fetch_assoc()) {
        $item = $row;
        $json = json_encode($item,JSON_NUMERIC_CHECK);
    }
    echo $json;

}

function approveImportStock(){
    global $conn;
    $debug = false;
    $reference = "Approved";

    $sql1 = "UPDATE `care_ke_stockcounts`
             JOIN `care_ke_stockcounts_temp` ON `care_ke_stockcounts`.`stockid` = `care_ke_stockcounts_temp`.`stockid`
             SET `care_ke_stockcounts`.`qtycounted` = `care_ke_stockcounts_temp`.`qtycounted` , `care_ke_stockcounts`.`reference`='$reference' ";

    if ($debug) echo $sql1;

    if ($conn->query($sql1) === TRUE) {
        echo '{"Success":true,"Msg":"Update successful"}';

       
    } else {
        echo "Error updating records: " . $conn->error;
    }
}

function processApprovedStock($items_obj){
    global $conn;
    $debug = false;
    $comment = "Updated from StockCount";
    $error = 0;
    $sql = "SELECT `id`,`stockid`,`loccode`,`qtycounted`, d.`unit_price` FROM care_ke_stockcounts c
            LEFT JOIN care_tz_drugsandservices d ON c.`stockid` = d.`partcode`
            WHERE c.`reference` IN ('Approved', 'Updated')";

    if ($debug) echo $sql;

    $request = $conn->query($sql);

    while($row = $request->fetch_row()){
        $stockid = $row[1];
        $qtycounted = $row[3];
        $loccode = $row[2];
        $unitprice = $row[4];
        $id = $row[0];
        $currUser = $_SESSION['sess_login_username'];
        $reference = "Processed";

        $sql1 = "UPDATE `care_ke_locstock`        
        SET `quantity`='$qtycounted', `comment`='$comment' 
        WHERE `stockid`='$stockid'";

        if ($debug) echo $sql1;

        $conn->query($sql1);

        $sql2 = "UPDATE `care_ke_stockcounts` SET `reference`='$reference'  WHERE `id` = '$id' ";

        if($conn->query($sql2)){
            $error = 0;
            updateStockMoves($stockid, $loccode, $loccode, $qtycounted, $currUser, $items_obj,'',$unitprice);
        }else{
            $error=1;
        }        

    }

    $sql2 = "DELETE FROM `care_ke_stockcounts_temp`";
   $conn->query($sql2);
      

    if($error == 0){
        echo '{"success":true,"msg":"Update is a success!!"}';
    }else{
        echo '{"failure":true,"msg":"Update has failed!! '.$sql.'"}';
    }

}  
function  cancelPurchaseOrder($orderNo,$currUser){
    global $conn;
    $debug=false;

    $approveDate=date('Y-m-d H:i:s');

    $StatusComment="'".date('Y-m-d H:i:s') ." - " . _('Order Cancelled by $currUser') ."<br />'";
    $sql= "update purchorders set status='Cancelled',stat_comment=concat(stat_comment , $StatusComment) where orderno='$orderNo'";
            
    if($debug) echo $sql;
    
    if($conn->query($sql)){
       //updatePatientStatus('0',$orderNo,"Purchases","Removed item from Order","Removed item from Order",$currUser);
        echo '{"success":true}';
    }else{
        echo '{"failure":true}';
    }
    
    $conn->close();
}
function  removeOrderItem($ID,$orderNo,$currUser){
    global $conn;
    $debug=false;

    $approveDate=date('Y-m-d H:i:s');

    $sql= "delete from purchorderdetails where podetailitem='$ID'";
            
    if($debug) echo $sql;
    
    if($conn->query($sql)){
        updatePatientStatus('0',$orderNo,"Purchases","Removed item from Order","Removed item from Order",$currUser);
        echo '{"success":true}';
    }else{
        echo '{"failure":true}';
    }
    
    $conn->close();
}

function receiveOrder($orderNo,$currUser,$supplierno,$items_obj){
    global $conn;
    $debug=false;

    $orderData = $_REQUEST['gridData'];
    $data = json_decode($orderData, true);
   // echo $data;

    $inputUser=$_REQUEST['inputUser'];
    $stockAccount=$_REQUEST['stockAccount'];
    $creditControl=$_REQUEST['creditControl'];
    
    $storeLoc=$_REQUEST['storeLoc'];
    $availablestores= $_REQUEST['availablestores'];
    //echo 'Store Locations '.$availablestores;
    $levels=$_REQUEST['levels'];
    $formStatus=$_REQUEST['formStatus'];
    $searchParam=$_REQUEST['searchParam'];

    // Convert string to array if needed
    if (is_string($availablestores)) {
        $availablestores = json_decode(str_replace("'", '"', $availablestores), true);
    }
    $in_clause =  "'" . implode("','", $availablestores) . "'";

    // inputUser:localStorage.getItem('UserName'),
    // stockAccount:localStorage.getItem('StockControl'),
    // creditControl:localStorage.getItem('CreditorsControl')


    if(!empty($data)){
        

        $period=date('Y');
    
        $error=0;
        $total=0;
        $transDate='';
        $paymentTerm='';
        $GRN=getTransNo('19');
        $completed=0;
        $totalRecords=count($data);

        foreach ($data as $row) {
           $ID = $row['ID']; 
           $itemcode = $row['itemcode'];
           $itemdescription = $row['itemdescription'];
           $quantityord = $row['quantityord'];
           $unitprice = $row['unitprice'];
           $quantityrecd = $row['quantityrecd'];
           $date1 = new DateTime($row['orderDate']);
           $receivedDate = $date1->format("Y-m-d");
           $receivedTime=date('H:i:s');
           $supplierno=$row['supplierno'];
           $orderno=$row['orderno'];
           $initiator=$row['initiator'];

           $date2 = new DateTime($row['expiryDate']);
           $expiryDate = $date2->format("Y-m-d");

           if($row['batchNo']<>''){
                $batchNo=$row['batchNo'];
           }else{
                $batchNo='0';
           }
           
           $conversionFactor=$row['conversionfactor'];
    
            // $qty_to_order = $row['Qty_to_Order'];
    
            // Get current quantity received
            $currentQtySql = "SELECT quantityrecd FROM purchorderdetails WHERE podetailitem = '$ID'";
            $currentQtyResult = $conn->query($currentQtySql);
            $currentQtyRow = $currentQtyResult->fetch_assoc();
            $currentQtyRecd = $currentQtyRow['quantityrecd'] ? $currentQtyRow['quantityrecd'] : 0;
            
            $newTotalQty = $currentQtyRecd + $quantityrecd;
            $isCompleted = ($newTotalQty >= $quantityord) ? '1' : '0';
            
            $SQL = "UPDATE purchorderdetails SET quantityrecd = quantityrecd + '$quantityrecd', stdcostunit='$unitprice', completed='$isCompleted' WHERE podetailitem = '$ID'";
            if($debug) echo $SQL;
    
            if($conn->query($SQL)){
                if ($quantityrecd>0 && $quantityrecd<= $quantityord){
                        $SQL = "INSERT INTO grns (grnno,orderNo,podetailitem,itemcode,itemdescription,deliverydate,qtyrecd,supplierid,stdcostunit,receivedBy,expiryDate,batchNo,conversionFactor)
                                VALUES ('$GRN','$orderno','$ID','$itemcode','$itemdescription','$receivedDate','$quantityrecd','$supplierno','$unitprice','$inputUser','$expiryDate','$batchNo','$conversionFactor')";
                                if($debug) echo $SQL;
            
                                $conn->query($SQL);


                                if($items_obj->getPurchasingClass($itemcode)=='Drug_list')
                                {
                                    $sql="INSERT INTO `care_ke_drugsexpiry` (
                                        `partcode`,`dateReceived`,`qtyInStore`,`batchNo`,`expiryDate`, `status`,`dateUpdated`,`inputUser`)
                                    VALUES('$itemcode', '$receivedDate', '$quantityrecd','$batchNo','$expiryDate','Active','$receivedDate','$inputUser')";
                                    
                                    if($debug) echo $sql;
                                    $conn->query($sql);

                                }
            
                                // updateTransNo('12');
                                $newQty=$quantityrecd*$conversionFactor;

                                updateStockMoves($itemcode,  $storeLoc,  $storeLoc,$newQty, $currUser, $items_obj,$supplierno,$unitprice);

                                $sql="UPDATE care_ke_locstock SET quantity=(quantity + $newQty)  WHERE stockid='$itemcode' AND loccode= '$storeLoc'";
                                if($debug) echo $sql;
                                $conn->query($sql);

                                $sql="UPDATE care_tz_drugsandservices SET buying_price='$unitprice',purchasing_unit='$conversionFactor' where partcode='$itemcode'";
                                if($debug) echo $sql;
                                $conn->query($sql);

                                if($isCompleted == '1'){
                                    $completed += 1;
                                }
                              
                       }
                        echo '{"success":true}';
                        
            }

            

            $total=$total+$row['totals'];
            $transDate= $receivedDate;
            $paymentTerm=$row['paymentTerm'];
    
        }

        
        $sql = "update `care_ke_transactionnos` set transNo=transNo+1 where typeID=19";
        if ($debug) echo $sql;
        $conn->query($sql);


        if ($completed == $totalRecords && $totalRecords > 0) {
            $StatusComment = "'" . date('Y-m-d H:i:s') . " - " . _('Order Completed on entry of GRN') . "<br />'";
            $sql = "UPDATE purchorders SET status='Completed', stat_comment=concat(stat_comment , $StatusComment) WHERE orderno='$orderno'";

            if ($debug) echo $sql;
            $conn->query($sql);
        } else {
            // If not all lines are completed, keep the order pending.
            $StatusComment = "'" . date('Y-m-d H:i:s') . " - " . _('Order still pending after partial GRN receipt') . "<br />'";
            $sql = "UPDATE purchorders SET status='Pending', stat_comment=concat(stat_comment , $StatusComment) WHERE orderno='$orderno'";

            if ($debug) echo $sql;
            $conn->query($sql);
        }

        postReceiveOrderLedgers($orderno,$transDate, $total,$paymentTerm,$inputUser, $stockAccount, $creditControl);
    
        $conn->close();
    }else{
        echo '{"failure":true}';
    }
   
}

function postReceiveOrderLedgers($orderno,$transDate,$Total,$paymentTerm,$inputUser, $stockAccount, $creditControl){
    global $conn;
    $debug=false;

    $transNO=getTransNo(11);
    $stockaccount=getAccountName($stockAccount);
    $creditcontrol=getAccountName($creditControl);
    
        //debit the Inventory account or Stock account
        postJournalEntries($transNO,$transDate, $stockaccount,'Receive Order '.$orderno,'normal','',$stockAccount, $Total,0,0,'debit',$inputUser);
        //credit the credit control or accounts payable
        postJournalEntries($transNO,$transDate,$creditcontrol,'Receive Order '.$orderno,'normal','',0,0,$creditControl, $Total,'credit',$inputUser);
   
    

     $sql = "update `care_ke_transactionnos` set transNo=transNo+1 where typeID=11";
     if ($debug) echo $sql;

     if($conn->query($sql)){
        return true;
     }else{
        return false;
     }

}



// function updateTransNo($transType) {
//     global $conn;
//     $debug = false;
//     $sql = "update `care_ke_transactionnos` set transNo=transNo+1 where typeID=$transType";
//     if ($debug)
//         echo $sql;
//     $conn->query($sql);
// }


function updateSupplierDetails(){
    global $conn;
    $debug=false;

    $supplierno= $_POST['supplierno'];
    $supplier= $_POST['supplier'];
    $salesPerson= $_POST['salesPerson'];
    $address= $_POST['address'];
    $postal= $_POST['postal'];
    $street= $_POST['street'];
    $town= $_POST['town'];
    $country= $_POST['country'];
    $mobile= $_POST['mobile'];
    $telephone= $_POST['telephone'];
    $email=  $_POST['email'];
    $paymentTerms= $_POST['paymentTerms'];

    $sql="UPDATE  `suppliers`
            SET  Supplier='$supplier',salesPerson= '$salesPerson',
            address= '$address' ,postalCode='$postal',street= '$street',city= '$town',country= '$country',
            mobile= '$mobile',telephone= '$mobile',email= '$email',paymentTerms= '$paymentTerms'
        WHERE `supplierno` = '$supplierno'";

        if ($debug)
        echo $sql;
        $conn->query($sql);
}


function updateStockMoves($stockid, $sup_storeId, $store_loc, $qty, $input_user, $items_obj,$supplierno,$unitprice) {
   // getCurrentQty($stockid, $store_loc);
    $currQty = getCurrentQty($stockid, $store_loc);
    $newqoh = $currQty['quantity']+$qty;

    $moveDetails['stockid'] = $stockid;
    $moveDetails['type'] = 12;
    $moveDetails['loccode'] = 'Main';
    $moveDetails['pid'] = '';
    $moveDetails['price'] = $unitprice;
    $moveDetails['reference'] = "Received Order from Supplier $supplierno by " . $input_user;
    $moveDetails['qty'] = $qty;
    $moveDetails['standardcost'] = $unitprice;
    $moveDetails['newqoh'] = $newqoh;
    $moveDetails['narrative'] = "Received Order from Supplier $supplierno by " . $input_user;
    $moveDetails['sup_storeId'] = 'Main';

    $items_obj->updateStockMovement($moveDetails);
}

function updatePrintStatus($orderNo,$currUser){
    global $conn;
    $debug=false;

    $datePrinted=date('Y-m-d H:i:s');
    $StatusComment="";
    $StatusComment.=date('Y-m-d H:i:s').' - ' . ('Order Printed by') . $currUser . '<br />';
    $comment=htmlspecialchars($StatusComment,ENT_QUOTES,'UTF-8');

    $sql= "UPDATE purchorders set `status`='Printed',dateprinted='$datePrinted',allowprint='No',stat_comment='$comment',requisitionStatus='Receive' where orderno='$orderNo'";
            
    if($debug) echo $sql;
    
    if($conn->query($sql)){
       
        echo '{"success":true}';
        updatePatientStatus('0',$orderNo,"Purchases","Purchase order Printed","Purchase order Printed",$currUser);
    }else{
        echo '{"failure":true}';
    }
    
    $conn->close();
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



function postPurchaseLedgers($orderNo,$transDate,$Total,$paymentTerm,$inputUser){
    global $conn;
    $debug=false;

    $transNO=getTransNo(11);
    $stockAccount=$_REQUEST['stockAccount'];
    $controlAccount=$_REQUEST['creditControl'];   
    
   // if($paymentTerm<>'Ca'){
        //debit the Inventory account or Stock account
        postJournalEntries($transNO,$transDate,'Purchase Order',$orderNo,'normal','',$stockAccount,$Total,'','','debit',$inputUser);
        //credit the credit control or accounts payable
        postJournalEntries($transNO,$transDate,'Purchase Order',$orderNo,'normal','','','',$controlAccount, $Total,'credit',$inputUser);
   // }
    

     $sql = "update `care_ke_transactionnos` set transNo=transNo+1 where typeID=11";
     if ($debug) echo $sql;

     if($conn->query($sql)){
        return true;
     }else{
        return false;
     }

}

function approveOrder($orderNo,$currUser){
    global $conn;
    $debug=false;

    $approveDate=date('Y-m-d H:i:s');

    $sql= "UPDATE purchorders set `status`='Approved',approvedby='$currUser',dateapproved='$approveDate' where orderno='$orderNo'";
            
    if($debug) echo $sql;
    
    if($conn->query($sql)){

       // postPurchaseLedgers($orderNo,$approveDate);

        updatePatientStatus('0',$orderNo,"Purchases","Purchase order Approved","Purchase order Approved",$currUser);
        echo '{"success":true}';
    }else{
        echo '{"failure":true}';
    }
    
    $conn->close();
}

function ordersListItems($orderNo){
    global $conn;
    $debug=false;

   
   //$orderNo=25;

    $sql= "SELECT d.podetailitem as ID,p.orderno, supplierno, orderDate,dateprinted,allowprint,`initiator`,requisitionno, intostocklocation
            ,revisedDate,deliveryby,p.deliverydate,p.paymentterms,`status`, 
            requisitionStatus,paymentterms,d.`itemcode`,d.`itemdescription`,d.`unitprice`,d.`quantityord`
            ,(d.`unitprice` * d.`quantityord`) as totals,quantityrecd,conversionfactor
            FROM purchorders  p LEFT JOIN  `purchorderdetails` d ON p.`orderno`=d.`orderno`
            WHERE p.orderno='$orderNo' and d.completed=0 ORDER BY orderDate DESC";

                if($debug)  echo $sql;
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
               $conn->close();
}

function getOrderedItems($orderNo){
    global $conn;
    $debug=false;

   //$orderNo=25;

    $sql= "SELECT `itemcode` AS PartCode,`itemdescription` AS Description,l.`quantity` AS QtyInStore,d.`unit_price` AS Price,d.`unit_measure`,
                p.`conversionfactor` AS purchasing_unit,p.`unitprice` AS buying_price,p.`quantityord` AS Qty, 
                (p.`quantityord`*p.`conversionfactor`) AS TotalQty,(p.`unitprice`*p.`quantityord`) as Total
                FROM `purchorderdetails` p 
                LEFT JOIN `care_ke_locstock` l ON p.`itemcode`=l.`stockid`
                LEFT JOIN `care_tz_drugsandservices` d ON p.`itemcode`=d.`partcode`
                WHERE l.`loccode`='MAIN' AND p.`orderno`=$orderNo";

                if($debug)  echo $sql;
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
               $conn->close();
}

function ordersList($sParams){
    global $conn;
    $debug=false;

    $ordersParam=$_REQUEST['ordersParam'];
    $startDate=$_REQUEST['startDate'];
    $endDate=$_REQUEST['endDate'];
    $orderStatus=$_REQUEST['orderStatus'];


    $sql= "SELECT p.orderno, s.`supplierno`,s.`supplier`, p.orderDate,p.deliverydate,p.dateprinted,p.initiator,
                    SUM(d.`quantityord` * d.`unitprice`) AS total,p.status,p.allowprint,p.paymentterms
                FROM purchorders p LEFT JOIN `purchorderdetails` d ON p.`orderno`=d.`orderno`
                LEFT JOIN suppliers s ON p.`supplierno`=s.`supplierno`  where supplier<>''";


                if($ordersParam<>''){
                    $sql.=" AND p.orderno='$ordersParam' OR supplier like '%$ordersParam%'";
                }

                if($startDate<>'' and $endDate<>''){
                    $sql.=" AND p.orderDate between '$startDate' AND ' $endDate'";
                }

                if($orderStatus<>''){
                    $sql.=" AND p.status='$orderStatus'";
                }

                $sql.=" GROUP BY p.`orderno` order by orderno desc ";

                if($debug)  echo $sql;
                $request=$conn->query($sql);
               if($request->num_rows>0){
                   while($row[]=$request->fetch_row()){
                       $item=$row;
                       $json=json_encode($item,JSON_NUMERIC_CHECK);
                   }
                }else{
                    echo '';
                }
              
               echo $json;
               $conn->close();
}

function saveInternalOrder($bill_obj){
    global $db;
    $debug = false;

    $date1 = new DateTime($_POST['orderDate']);
    $orderDate = $date1->format("Y-m-d");
    $orderTime=date('H:i:s');

    $inputUser = $_SESSION['sess_login_username'];
//    $orderNo=$_POST['orderNo'];
    $orderData = $_REQUEST['gridData'];
    $data = json_decode($orderData, true);
    $department = $_POST['department'];
    $supStore = $_POST['suppStore'];
    $supName=$_REQUEST['suppName'];
    $deptName=$_REQUEST['deptName'];
    $period=date('Y');

    $orderNo=$bill_obj->getTransNo(4);
    $error=0;
    foreach ($data as $row) {
       $partcode = $row['PartCode'];
       $description = $row['Description'];
       $qty = $row['Qty'];
       $price = $row['Price'];
        // $qty_to_order = $row['Qty_to_Order'];

        $sql = "INSERT INTO care_ke_internalreq
              ( req_no,STATUS,req_date,req_time,store_loc,Store_desc,sup_storeId,sup_storeDesc,
                item_id,Item_desc,qty,period,input_user)
	            VALUES('$orderNo','pending','$orderDate','$orderTime','$department','$deptName',
                '$supStore','$supName','$partcode','$description',
                '$qty','$period','$inputUser'
                );";
        if ($debug) echo $sql;

        if ($db->Execute($sql)) {
           
            $error=0;
        } else {
            $error=1;
        }
    }

    if ($error==0) {
        $sqls="UPDATE care_ke_transactionnos set transNo=transNo+1 where typeID='4'";
        updatePatientStatus('0',$orderNo,"Orders","Internal order Created","Internal order Created",$inputUser);
        $db->Execute($sqls);
        echo '{"success":true}';
    } else {
        echo '{"Failure":true}';
    }
}



function createSuppliersOrder($bill_obj){
    global $db;
    $debug = false;

    $date1 = new DateTime($_POST['orderDate']);
    $orderDate = $date1->format("Y-m-d H:i:s");
    $orderTime=date('H:i:s');
    $inputUser =$_SESSION['sess_login_userid'];
    $orderData = $_REQUEST['gridData'];
    $data = json_decode($orderData, true);

    updateSupplierDetails();

    $supStore = $_POST['suppStore'];
    $period=date('Y');
    $orderNo=$bill_obj->getTransNo(11);

    $subTotal=$_POST['subTotal'];
    $vat=$_POST['vat'];
    $total=$_POST['total'];

    $_POST['Status']="Pending";
    $StatusComment="";
    
    $StatusComment.=date('Y-m-d H:i:s').' - ' . ('Order Created by') . $inputUser . '<br />';

    $_POST['stat_comment']=htmlspecialchars($StatusComment,ENT_QUOTES,'UTF-8');

    unset($_POST['subTotal']);
    unset($_POST['vat']);
    unset($_POST['total']);
    unset($_POST['formStatus']);
    unset($_POST['supplier']);

    $orddate = new DateTime($_POST['orderDate']);
    $_POST['orderDate']=$orddate->format("Y-m-d");
    $delDate = new DateTime($_POST['deliverydate']);
    $_POST['deliverydate']=$delDate->format("Y-m-d");

    $_POST['initiator']=$_SESSION['sess_login_userid'];

    $sql="INSERT INTO purchorders(";
    $count1=0;
    foreach($_POST as $key => $value) {
        $sql.= "$key";
        $count1++;
        if($count1<count($_POST)){
            $sql.=",";
        }
      }
    $sql.=") VALUES(";
    $count2=0;
    foreach($_POST as $key => $value) {
        $sql.= '"'.$value.'"';
        $count2++;
        if($count2<count($_POST)){
            $sql.=",";
        }
    }
    $sql.=")";
    
    if($debug) echo $sql;


    if(createOrderItems()){
        $db->Execute($sql);
        $orderNo=  $db->Insert_ID();
        updatePatientStatus('0',$orderNo,"Purchases","purchase order Created","Purchase order Created",$inputUser);
        echo '{"success":true,"OrderNo":"'.$orderNo.'"}';
    }else{
        echo '{"failure":true}';
    }

   

}

function updateOrderItems(){
    global $db;
    $debug=false;

    $orderNo=$_REQUEST['orderNo'];
    $date1 = new DateTime($_POST['orderDate']);
    $orderDate = $date1->format("Y-m-d H:i:s");
    $orderTime=date('H:i:s');
    $inputUser =$_SESSION['sess_login_userid'];
    $orderData = $_REQUEST['gridData'];
    $data = json_decode($orderData, true);

    $sql="DELETE FROM purchorderdetails WHERE orderno='$orderNo'";
    $db->Execute($sql);
    
    $error=0;
    foreach ($data as $row) {
        $partcode = $row['PartCode'];
        $description = $row['Description'];
        $qty = $row['Qty'];
        $price = $row['Price'];
        $buyingPrice=$row['buying_price'];

        $conversionfactor=$row['purchasing_unit'];
        // $qty_to_order = $row['Qty_to_Order'];
        $statusUser="Order created by ".$inputUser ." on ".date("Y-m-d H:i:s");
    
        $sql="INSERT INTO `purchorderdetails` (
                    `orderno`,`itemcode`,`deliverydate`,`itemdescription`,`glcode`,`qtyinvoiced`,
                    `unitprice`,`actprice`,`stdcostunit`,`quantityord`,`quantityrecd`,`shiptref`,`jobref`,
                    `completed`,`suppliersunit`,`suppliers_partno`,`assetid`,`conversionfactor`)
                VALUES('$orderNo','$partcode','$orderDate','$description','1460','0',
                    '$buyingPrice','$buyingPrice','$buyingPrice','$qty','0', '0','0',
                    '0','each','$partcode','0', '$conversionfactor')";
                if($debug) echo $sql;

            if ($db->Execute($sql)) {
                $error=0;
            }else{
                $error=1;
            }

        }

    if ($error==0) {
        $sqls="UPDATE care_ke_transactionnos set transNo=transNo+1 where typeID='11'";
        $db->Execute($sqls);
       echo '{"success":true}';
    } else {
        echo '{"failure":true}';
    }
 
}


function createOrderItems(){
    global $db;
    $debug=false;

    $orderNo=$_REQUEST['orderNo'];
    $date1 = new DateTime($_POST['orderDate']);
    $orderDate = $date1->format("Y-m-d H:i:s");
    $orderTime=date('H:i:s');
    $inputUser =$_SESSION['sess_login_userid'];
    $orderData = $_REQUEST['gridData'];
    $data = json_decode($orderData, true);
    
    $error=0;
    foreach ($data as $row) {
        $partcode = $row['PartCode'];
        $description = $row['Description'];
        $qty = $row['Qty'];
        $price = $row['Price'];
        $buyingPrice=$row['buying_price'];

        $conversionfactor=$row['purchasing_unit'];
        // $qty_to_order = $row['Qty_to_Order'];
        $statusUser="Order created by ".$inputUser ." on ".date("Y-m-d H:i:s");
    
        $sql="INSERT INTO `purchorderdetails` (
                    `orderno`,`itemcode`,`deliverydate`,`itemdescription`,`glcode`,`qtyinvoiced`,
                    `unitprice`,`actprice`,`stdcostunit`,`quantityord`,`quantityrecd`,`shiptref`,`jobref`,
                    `completed`,`suppliersunit`,`suppliers_partno`,`assetid`,`conversionfactor`)
                VALUES('$orderNo','$partcode','$orderDate','$description','1460','0',
                    '$buyingPrice','$buyingPrice','$buyingPrice','$qty','0', '0','0',
                    '0','each','$partcode','0', '$conversionfactor')";
                if($debug) echo $sql;

            if ($db->Execute($sql)) {
                $error=0;
            }else{
                $error=1;
            }

        }

    if ($error==0) {
        $sqls="UPDATE care_ke_transactionnos set transNo=transNo+1 where typeID='11'";
        $db->Execute($sqls);
        return true;
    } else {
        return false;
    }
}

function saveSupplier(){
    global $conn;
    $debug=false;
 
    $supplierno = $_POST['supplierno'];
    $supplier = $_POST['supplier'];

    $sql="select * from suppliers where supplierno='$supplierno'";
    if($debug) echo $sql;
    $response=$conn->query($sql);
    if ($response->num_rows > 0) {
        echo '{"Failure":true}';
    }else{
        $postalCode = $_POST['postalCode'];
        $address = $_POST['address'];
        $county = $_POST['county'];
        $country = $_POST['country'];
        $street = $_POST['street'];
        $city = $_POST['city'];
        $telephone = $_POST['telephone'];
        $mobile = $_POST['mobile'];
        $supptype = $_POST['supptype'];
        $currcode = $_POST['currcode'];
        $suppliersince =date('Y-m-d');
        $paymentterms = $_POST['paymentterms'];
        $bankact = $_POST['bankact'];
        $bankref = $_POST['bankact'];
        $bankpartics = $_POST['bankpartics'];
        $remittance = $_POST['remittance'];
        $taxgroupid = $_POST['taxgroupid'];
        $taxref = $_POST['taxref'];
        $email = $_POST['email'];
        $currBalance = $_POST['currBalance'];
        $salesPerson = $_POST['salesPerson'];
   
 
    $sql="INSERT INTO `suppliers` (
        `supplierno`,`supplier`,`address`,`postalCode`,`county`,
        `country`,`street`,`city`,`telephone`,`mobile`,
        `supptype`,`currcode`,`suppliersince`,`paymentterms`,`bankact`,
        `bankref`,`bankpartics`,`remittance`, `taxgroupid`,`taxref`,
        `email`,`currBalance`,`salesPerson`
      )
      VALUES
        (
          '$supplierno','$supplier','$address','$postalCode','$county',
          '$country','$street','$city','$telephone','$mobile','$supptype',
          '$currcode','$suppliersince','$paymentterms',
          '$paymentterms','$bankref','$bankpartics','$remittance','$taxgroupid',
          '$taxref','$email','$currBalance','$salesPerson'
        )";
 
 
        if($debug) echo $sql;
 
        if($conn->query($sql)){
            echo '{"Success":true}';
        }else{
            echo '{"Failure":true,"msg":"The supplier already exists try another supplier number, or name"}';
        }
    }

    
 
}
 

function getSuppliers($supplierno){
    global $conn;
    $debug=false;

    $searchParams=$_REQUEST['searchParams'];

    $sql="SELECT * from suppliers where supplierNo<>''";

    if($searchParams<>''){
        $sql .= " and supplierno='$searchParams' or supplier like '%".$searchParams."%'";
    }


    
    if($debug) echo $sql;
    $request=$conn->query($sql);
   if($request->num_rows>0){
       while($row[]=$request->fetch_assoc()){
           $item=$row;
           $json=json_encode($item,JSON_NUMERIC_CHECK);
       }
    }else{
        echo '{"Failure":true}';
    }
  
   echo $json;
   $conn->close();


}


function removeUser(){
    global $db;
    $debug=false;

    $Username=$_REQUEST['UserName'];
    $StoreID= $_REQUEST['StoreID'];

    $sql="Delete from `care_ke_storeusers` where Username='$Username' and st_id='$StoreID'";
    if($debug) echo $sql;

    if($db->Execute($sql)){
        echo "{success:true,'msg':'User Successfully removed from Location'}";
    }else{
        ECHO "{failure:true,'msg':'Failed to remove user from Location'}";
    }
}

function InsertUsers(){
    global $db;
    $debug=false;

    $Username=$_POST['UserName'];
    $StoreID= $_POST['StoreID'];
    $IssueDrugs= $_POST['issueDrugs'];
    $ServiceDrugs= $_POST['serviceDrugs'];

    $sql="INSERT INTO `care_ke_storeusers` (
                    `Username`,`st_id`,IssueDrugs,ServiceDrugs
                  ) VALUES('$Username','$StoreID','$IssueDrugs','$ServiceDrugs') ;";
    if($debug) echo $sql;

    if($db->Execute($sql)){
        echo "{success:true,'msg':'User Successfully added to Location'}";
    }else{
        ECHO "{failure:true,'msg':'Failed to add user to Location'}";
    }
}

function getUsers() {
    global $db;
    $debug=FALSE;
    $sql = "SELECT `name`,`login_id` FROM `care_users`";
    
    if ($debug) echo $sql;
    $result = $db->Execute($sql);
    $total = $result->RecordCount();

    echo '{
    "total":"' . $total . '","users":[';
    $counter = 0;
    while ($row = $result->FetchRow()) {

        echo '{"Name":"' . $row['name'] . '","LoginID":"' . $row['login_id'] .'"}';

        $counter++;

        if ($counter <> $total) {
            echo ",";
        }
    }
    echo ']}';
}


function getStoreUsers() {
    global $db;
    $debug=false;
    $sql = "SELECT s.`ID`,`Username`,l.`ID`,s.`st_id`,l.`st_name`,s.IssueDrugs,s.ServiceDrugs FROM `care_ke_storeusers` s
            LEFT JOIN care_ke_stlocation l ON s.`st_id`=l.`st_id`";
    
    if ($debug) echo $sql;
    $result = $db->Execute($sql);
    $total = $result->RecordCount();

    echo '{
    "total":"' . $total . '","storeusers":[';
    $counter = 0;
    while ($row = $result->FetchRow()) {

        echo '{"ID":"' . $row['ID'] . '","UserName":"' . $row['Username'] . '","StoreID":"' . $row['st_id']
        . '","StoreName":"' . $row['st_name']. '","IssueDrugs":"' . $row['IssueDrugs']
            . '","ServiceDrugs":"' . $row['ServiceDrugs'] . '"}';

        $counter++;

        if ($counter <> $total) {
            echo ",";
        }
    }
    echo ']}';
}

function InsertLocations(){
    global $db;
    $debug=false;

    $ID=$_POST['ID'];
    $Description=$_POST['Description'];
    $subStore= ($_POST['subStore']<>'' ? $_POST['subStore']:'0');
    $mainStore=($_POST['mainStore']<>'' ? $_POST['mainStore']:'0');
    $dispensStore=($_POST['dispensStore']<>'' ? $_POST['dispensStore']:'0');

    $sql="Insert into care_ke_stlocation(st_id,st_name,store,mainStore,Dispensing) "
            . "values('$ID','$Description','$subStore','$mainStore',$dispensStore)";
    if($debug) echo $sql;

    if($db->Execute($sql)){
        echo '{"success":true,"msg":"Location successfully saved"}';
    }else{
        ECHO '{"failure":true,"msg":"failed to save Location"}';
    }
}



function InsertSubCategory(){
    global $db;
    $debug=FALSE;
    
    $catID=$_POST['CatID'];
     $itemCat=$_POST['CatName'];
      $parentID=$_POST['ParentID'];
    
    $sql="Insert into care_tz_itemscat(CatID,item_cat,item_type) values('$catID','$itemCat','$parentID')";
    if($debug) echo $sql;
    
    if($db->Execute($sql)){
        echo '{"success":true}';
    }else{
        echo '{"failure":true}';
    }
}


function InsertCategory(){
    global $db;
    $debug=false;
    
    $catName=$_POST['CatName'];
    
    $sql="Insert into care_tz_categories(catName) values('$catName')";
    if($debug) echo $sql;
    
    if($db->Execute($sql)){
        echo '{"success":true}';
    }else{
        echo '{"failure":true}';
    }
}

function insertPriceTypes(){
    global $db;
    $debug=false;

    $priceTypes=$_POST['priceTypes'];

    $sql="Insert into care_ke_pricetypes(priceType) values('$priceTypes')";
    if($debug) echo $sql;

    if($db->Execute($sql)){
        echo "{success:true}";
    }else{
        ECHO "{failure:true}";
    }
}

function  checkDeletePermisssion($userName){
    global $db;

    $sql="Select delete_items from care_users where login_id='$userName'";
   // echo $sql;
    $request=$db->Execute($sql);

    $row=$request->FetchRow();

    if($row[0]=="1"){
        echo "{success:true}";
    }else{
        echo "{failure:true}";
    }

}


function deleteItemLocation() {
    global $db;
    $debug = false;

    $stockid = $_REQUEST['stockid'];
    $loccode = $_REQUEST['loccode'];

    $sql = "DELETE FROM CARE_KE_LOCSTOCK WHERE stockid='$stockid' and loccode='$loccode'";

    if ($debug) {
        echo $sql;
    }
    if ($db->Execute($sql)) {
        echo '{success:true}';
    } else {
        echo "{'failure':'true','stockid':'$stockid'}";
    }
}

function saveItems($itemslist) {
    global $db;
    $debug = false;

    $table = $itemslist['formtype'];
    unset($itemslist['formtype']);
    unset($itemslist['formStatus']);
    unset($itemslist['IdParam']);
    $partcode = $itemslist['partcode'];
    $FieldNames='';
    $FieldValues='';
    foreach ($itemslist as $key => $value) {
        $FieldNames.=$key . ', ';
        $FieldValues.='"' . $value . '", ';
    }

    $sql = 'INSERT INTO ' . $table . ' (' . substr($FieldNames, 0, -2) . ') ' .
        'VALUES (' . substr($FieldValues, 0, -2) . ') ';

    if ($debug)
        echo $sql;
    if ($db->Execute($sql)) {
        //transmitWeberp($itemsList, $stid = true);
        echo '{success:true}';
    } else {
        echo "{'failure':'true','partcodeS':'$partcode'}";
    }
}

function UpdateItems($itemslist) {
    global $db;
    $debug = false;

    $id = $itemslist['IdParam'];
    $tableName=$itemslist['formtype'];

    $sql = "UPDATE $tableName SET ";

    unset($itemslist['formStatus']);
//    unset($itemslist['ID']);
//    unset($itemslist['CatID']);
    unset($itemslist['formtype']);
    unset($itemslist['IdParam']);

    foreach ($itemslist as $key => $value) {
        $sql .= $key . '="' . $value . '", ';
    }

    $sql = substr($sql, 0, -2) . " WHERE $id='" .$itemslist[$id] . "'";

    if ($debug)
        echo $sql;

    if ($db->Execute($sql)) {
        $results = '{success: true }';
    } else {
        $results = "{failure: true}"; // Return the error message(s)
    }
    echo $results;
}

function deleteItems($itemslist) {
    global $db;
    $debug = false;

    $table = $itemslist['formtype'];
    unset($itemslist['formtype']);

    $FieldNames='';
    $FieldValues='';

    foreach ($itemslist as $key => $value) {
        $FieldNames.=$key . ', ';
        $FieldValues.='"' . $value . '", ';
    }

    $sql = 'INSERT INTO ' . $table . ' (' . substr($FieldNames, 0, -2) . ') ' .
            'VALUES (' . substr($FieldValues, 0, -2) . ') ';

    if ($debug)
        echo $sql;
    if ($db->Execute($sql)) {
        echo '{success:true}';
    } else {
        echo "{'failure':'true'}";
    }
}

function deleteItemPrices(){
    global $db;
    $debug=false;
    $partcode=$_REQUEST['partcode'];
    $ID=$_REQUEST['ID'];
//    $priceType=$_REQUEST[priceType];
    if($_REQUEST['priceType']=='Ordinary'){
        $priceType=1;
    }else{
        $priceType=2;
    }

    $sql="delete from care_ke_prices where partcode='$partcode' and ID='$ID'";
    if($debug) echo $sql;

    if($db->Execute($sql)){
        echo "{success:true}";
    }else{
        echo "{failure:true}";
    }
}

function getPriceTypes() {
    global $db;
    $debug = FALSE;

    $sql = "Select ID,DebtorNo,PriceType from care_ke_pricetypes ";

    if ($debug) {
        echo $sql;
    }

    $results = $db->Execute($sql);
    $total = $results->RecordCount();

    echo '[';
    $counter = 0;
    while ($row = $results->FetchRow()) {

        echo '{"ID":"' . $row['ID'] . '","DebtorNo":"' . $row['DebtorNo']. '","PriceType":"' . $row['PriceType'] . '"}';

        $counter++;

        if ($counter <> $total) {
            echo ",";
        }
    }
    echo ']';
}

function getPriceTypeIDFromName($priceType){
    global $db;

    $sql="Select ID from care_ke_pricetypes where PriceType='$priceType'";
    $results=$db->Execute($sql);
    $row=$results->FetchRow();

    return $row[0];
}

function insertNewPrice($rctData) {
    global $db;
    $debug = false;

    unset($rctData['ID']);
    unset($rctData['description']);
    unset($rctData['formStatus']);

    $FieldNames='';
    $FieldValues='';

    foreach ($rctData as $key => $value) {
        $FieldNames.=$key . ', ';
        $FieldValues.='"' . $value . '", ';
    }

    $sql = 'INSERT INTO care_ke_prices (' . substr($FieldNames, 0, -2) . ') ' .
            'VALUES (' . substr($FieldValues, 0, -2) . ') ';
    if ($debug) {
        echo $sql;
    }
    if ($db->Execute($sql)) {
        echo '{"success":true}';
    } else {
        echo '{"failure":true}';
    }
}

function updatePrice($rctData) {
    global $db;
    $debug = false;

    $typeID=getPriceTypeIDFromName($rctData['PriceType']);

    $sql = "update care_ke_prices set
	            price='$rctData[Price]'
          where partcode='$rctData[PartCode]' and priceType='$typeID'";

    if ($debug)  echo $sql;

    if ($db->Execute($sql)) {
        echo '{"success":true}';
    } else {
        echo '{"failure":true}';
    }
}



function getItemPrices2($partcode,$description) {
    global $db;
    $debug = false;

    $searchParam=$_REQUEST['searchParam'];
    $priceType=$_REQUEST['priceType'];

    $sql = "SELECT p.ID,p.`partcode`,d.`item_description`,p.`priceType` as TypeID,p.`debtorno`,t.`PriceType`,p.`price` FROM care_ke_prices p 
            INNER JOIN care_tz_drugsandservices d ON p.`partcode`=d.`partcode`
            INNER JOIN `care_ke_pricetypes` t ON p.`priceType`=t.`ID` where p.partcode<>''";


    if (isset($searchParam)) {
            $sql.=" and p.partcode like '%$searchParam%' OR d.item_description like '%$searchParam%'";
    }
    
    if(isset($priceType) && $priceType<>''){
        $sql.=" and t.ID = '$priceType'";
    }

    $sql.=" ORDER BY p.`partcode` ASC";

    if ($debug) echo $sql;

    $results = $db->Execute($sql);
    $total = $results->RecordCount();

    echo '{
    "total":"' . $total . '","itemprices":[';
    $counter = 0;
    while ($row = $results->FetchRow()) {
        $description=trim(preg_replace('/[^a-zA-Z0-9_ -]/s', '', $row['item_description']));

        echo '{"ID":"' . $row['ID'] . '", "PartCode":"' . $row['partcode'] . '","Description":"' . $description . '","TypeID":"' . $row['TypeID']
            . '","DebtorNo":"' . $row['debtorno'] . '","PriceType":"' . $row['PriceType'] . '","Price":"' . $row['price']. '"}';

        $counter++;

        if ($counter <> $total) {
            echo ",";
        }
    }
    echo ']}';
}

function getItemPrices($partcode) {
    global $db;
    $debug = FALSE;

    $json = $_REQUEST['writePrices'];
    $rctData = json_decode($json, true);

    if (count($rctData) > 0) {
        insertNewPrice($rctData);
    }


    $sql = "Select p.ID,t.PriceType,PartCode,Price from care_ke_prices p left join care_ke_priceTypes t on p.priceType=t.ID";

 //    if (isset($partcode)) {
        $sql.=" where partcode='$partcode'";
 //    }

    if ($debug) {
        echo $sql;
    }

    $results = $db->Execute($sql);
    $total = $results->RecordCount();

    echo '{
    "total":"' . $total . '","itemPrices":[';
    $counter = 0;
    while ($row = $results->FetchRow()) {

        echo '{"ID":"' . $row['ID'] . '","PriceType":"' . $row['PriceType'] . '","PartCode":"' . $row['PartCode']
        . '","Price":"' . $row['Price'] . '"}';

        $counter++;

        if ($counter <> $total) {
            echo ",";
        }
    }
    echo ']}';
}

if (!function_exists('json_esc')) {
    function json_esc($input, $esc_html = true) {
        $result = '';
        if (!is_string($input)) {
            $input = (string) $input;
        }

        $conv = array("\x08" => '\\b', "\t" => '\\t', "\n" => '\\n', "\f" => '\\f', "\r" => '\\r', '"' => '\\"', "'" => "\\'", '\\' => '\\\\');
        if ($esc_html) {
            $conv['<'] = '\\u003C';
            $conv['>'] = '\\u003E';
        }

        for ($i = 0, $len = strlen($input); $i < $len; $i++) {
            if (isset($conv[$input[$i]])) {
                $result .= $conv[$input[$i]];
            }
            else if ($input[$i] < ' ') {
                $result .= sprintf('\\u%04x', ord($input[$i]));
            }
            else {
                $result .= $input[$i];
            }
        }

        return $result;
    }
}


// function getItemsList($searchParam, $start, $limit) {
//     global $db;
//     $debug = true;
//     $category = $_REQUEST['category'];

//     $sql = "SELECT partcode,item_description,item_full_description,
//               `unit_measure`,unit_price,unit_price_1,selling_price,purchasing_class, c.`item_Cat` AS category,item_status,`reorderlevel`
//               ,`minimum`,maximum,gl_sales_acct,gl_inventory_acct,gl_costofsales_acct,PresLevel,PresNHIF,d.SalesAreas,
//               Purchasing_Unit,Unit_qty,MoreInfo,isStockItem,ChargeInAdmission,isConsultation
//             FROM care_tz_drugsandservices d LEFT JOIN  care_tz_itemscat c
//             ON d.`category`=c.`catID` WHERE partcode <> ''";

    
//     if ($searchParam<>'') {
//         $sql.=" and partcode like '%$searchParam%' or item_description like '%$searchParam%'";
//     }

//     if (isset($category)) {
//         $sql.=" and category='$category'";
//     }


//     if (isset($start) && isset($limit)) {
//         $sql.=" limit $start,$limit";
//     }

//     if ($debug)
//         echo $sql;

//     $request = $db->Execute($sql);
//     $pageTotal=$request->RecordCount();

//     $sql2="Select count(partcode) as allItems from care_tz_drugsandservices";
//     $results2=$db->Execute($sql2);
//     $row2=$results2->FetchRow();
//     $total = $row2[0];


//     echo '{"total":"' . $total . '","itemsList":[';
//     $counter = 1;
//     while ($row = $request->FetchRow()) {

// //        $desc= trim(preg_replace('/[^a-zA-Z0-9_ -]/s', '', $row[item_description]));
//         $desc= escapeJsonString($row['item_description']);
// //        $desc2= trim(preg_replace('/[^a-zA-Z0-9_ -]/s', '', $row[item_full_description]));
//         $desc2= escapeJsonString($row['item_full_description']);
		
//       echo '{"PartCode":"' . $row['partcode'] . '","Item_Description":"' . $desc . '","Item_Full_Description":"' . $desc2
//             . '","Unit_Measure":"' . $row['unit_measure']  . '","Unit_Price":"' . $row['unit_price'] . '","Purchasing_Class":"' . $row['purchasing_class'] . '","Category":"' . $row['category']
//             . '","Item_Status":"' . $row['item_status'] . '","Minimum":"' . $row['minimum']. '","Maximum":"' . $row['maximum'] . '","Gl_Sales_Acct":"' . $row['gl_sales_acct']
//             . '","Gl_Inventory_Acct":"' . $row['gl_inventory_acct']. '","Gl_CostOfSales_Acct":"' . $row['gl_costofsales_acct']. '","PresLevel":"' . $row['PresLevel']
//             . '","PresNHIF":"' . $row['PresNHIF'] . '","SalesAreas":"' . $row['SalesAreas']. '","Purchasing_Unit":"' . $row['Purchasing_Unit']
//             . '","Unit_Qty":"' . $row['Unit_qty'] . '","MoreInfo":"' . $row['MoreInfo'] . '","IsStockItem":"' . $row['isStockItem'] 
//             . '","ChargeInAdmission":"' . $row['ChargeInAdmission']. '","isConsultation":"' . $row['isConsultation'].'"}';

//             $counter++;
//         if ($counter<=$pageTotal) {
//             echo "," ;
//         }
                
//     }
//     echo ']}';
// //    echo "<br><br><br>".$counter;
// }

function getUnitsofMeasure($start, $limit) {
    global $db;
    $debug = false;

    $sql = "select id,`name` from care_unit_measurement order by `name` asc";
    if ($debug)
        echo $sql;

    $request = $db->Execute($sql);


    $total = $request->RecordCount();

    echo '{
    "total":"' . $total . '","unitsMeasure":[';
    $counter = 0;
    while ($row = $request->FetchRow()) {

        echo '{"ID":"' . $row['id'] . '","Name":"' . $row['name'] . '"}';

        $counter++;
        if ($counter <> $total) {
            echo ",";
        }
      
    }

    echo ']}';
}

// function getPurchasingClass($start, $limit) {
//     global $db;
//     $debug = false;

//     $sql = "select catID,item_cat,pos,item_type from care_tz_itemscat order by item_cat asc";
//     if ($debug)
//         echo $sql;

//     $request = $db->Execute($sql);
//     $total = $request->RecordCount();

//     echo '[';
//     $counter = 0;
//     while ($row = $request->FetchRow()) {

//         echo '{"ID":"' . $row['catID'] . '","CatName":"' . $row['item_cat'] . '","ItemType":"' . $row['item_type']. '","Pos":"' . $row['pos']. '"}';

//         $counter++;
//         if ($counter <> $total) {
//             echo ",";
//         }
//     }

//     echo ']';
// }

function getItemsCategory($start, $limit) {
    global $db;
    $debug = false;

    $sql = "select catid,item_Cat from `care_tz_itemscat` order by `item_Cat` asc";
    if ($debug)
        echo $sql;

    $request = $db->Execute($sql);
    $total = $request->RecordCount();

    echo '[';
    $counter = 0;
    while ($row = $request->FetchRow()) {

        echo '{"ID":"' . $row['catid'] . '","CatName":"' . $row['item_Cat'] . '"}';

        $counter++;
        if ($counter <> $total) {
            echo ",";
        }
    }

    echo ']';
}

function getItemsSubCategory($start, $limit) {
    global $db;
    $debug = false;
//    $category = $request[query];

    $sql = "select catID,item_cat,pos,item_type from care_tz_itemscat order by item_cat asc ";

    if ($debug)
        echo $sql;

    $request = $db->Execute($sql);
    $total = $request->RecordCount();

    echo '[';
    $counter = 0;
    while ($row = $request->FetchRow()) {

        echo '{"CatID":"' . $row['catID'] . '","CatName":"' . $row['item_cat'] . '","ItemType":"' . $row['item_type']. '","Pos":"' . $row['pos']. '"}';

        $counter++;
        if ($counter <> $total) {
            echo ",";
        }
    }

    echo ']';
}

function getItemStatus() {
    global $db;
    $debug = false;

    $sql = "SELECT ID,Description FROM care_ke_itemstatus";


    if ($debug)
        echo $sql;

    $request = $db->Execute($sql);

    $total = $request->RecordCount();

    echo '{
    "total":"' . $total . '","itemStatus":[';
    $counter = 0;
    while ($row = $request->FetchRow()) {

        echo '{"ID":"' . $row['ID'] . '","Description":"' . $row['Description'] . '"}';

        $counter++;
        if ($counter <> $total) {
            echo ",";
        }
      
    }

    echo ']}';
}

function getLocations($start, $limit) {
    global $conn;
    $debug = false;

    $sql = "SELECT st_id as ID,st_name as Description,store as storeId,mainStore,`incomeAccount`,`expenseAccount` FROM care_ke_stlocation Order by st_name ASC";

    $result = $conn->query($sql);
    if ($result->num_rows > 0) {
        $rows = array();
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
        $json = json_encode($rows, JSON_NUMERIC_CHECK);
        echo $json;
    } else {
        echo '{"failure": true, "message": "No Data Found"}';
    }

    $conn->close();
}


function getStockLevels($start, $limit,$partcode) {
    global $db;
    $debug = false;

    $levels=$_REQUEST['levels'];
    $storeId=$_REQUEST['storeId'];

    $sql = "SELECT l.ID,stockid,d.item_description,loccode,quantity,l.reorderlevel,d.category FROM care_ke_locstock l
            LEFT JOIN care_tz_drugsandservices d on l.stockid=d.partcode WHERE STOCKID<>'' and itemtype='1'";

    if($levels<>''){
        $sql.=" AND quantity $levels";
    }

    if ($storeId != '') {
        $sql .= " AND l.`loccode`='$storeId' OR  d.`item_description` like '%$storeId%' OR l.`stockid` like '%$storeId%'";
    }

    if ($debug)
        echo $sql;

    $request = $db->Execute($sql);
    $total=$request->RecordCount();

    echo '[';
    $counter = 0;
    while ($row = $request->FetchRow()) {
        $catID=(isset($row['category'])?$row['category']:'Non');
        $desc=  preg_replace('/[^a-zA-Z0-9_ -]/s', '',$row['item_description']);
        echo '{"PartCode":"' . $row['stockid']  . '","Item_Description":"' . $desc
            . '","Store":"' . $row['loccode'] . '","Quantity":"' . $row['quantity']
            . '","ReorderLevel":"' . $row['reorderlevel'] .'","ID":"' . $row['ID']
            . '","Category":"'.$catID.'"}';

            $counter++;       
        if ($counter <> $total) {
            echo ",";
        }
       
    }

    echo ']';
}


function getStoreLocations($start, $limit) {
    global $db;
    $debug = false;

    $mainStore=$_REQUEST['mainStore'];
    $formStatus= $_REQUEST['formStatus'];

    $sql = "SELECT st_id,st_name,store,mainStore FROM care_ke_stlocation where store=1 ";
    if($formStatus=='issueDrugs'){
        $sql.=" and Dispensing='1'";
    }
    // serviceOrders: no Dispensing filter — both MAIN and dispensary may act as supplying stores

    $sql.=" order by st_name asc";

    if ($debug)
        echo $sql;

    $request = $db->Execute($sql);
    $total = $request->RecordCount();

    echo '[';
    $counter = 0;
    while ($row = $request->FetchRow()) {
        echo '{"ID":"' . $row['st_id'] . '","Description":"' . $row['st_name'] . '","store":"' . $row['store'] . '","mainStore":"' . $row['mainStore'] . '"}';
        $counter++;
        if ($counter <> $total) {
            echo ",";
        }
      
    }

    echo ']';
}

function updateItemLocation($rctData, $partcode) {
    global $db;
    $debug = false;

    $FieldNames='';
    $FieldValues='';

    $id = $_POST['ID'];
    foreach ($rctData as $key => $value) {
        $FieldNames.=$key . ', ';
        $FieldValues.='"' . $value . '", ';
    }

    $sql = "update care_ke_locstock set
	quantity='$rctData[Quantity]',item_status='$rctData[Item_Status]',LocCode='$rctData[LocCode]'
        where stockid='$rctData[PartCode]' AND ID='$id'";

    if ($debug) {
        echo $sql;
    }
    if ($db->Execute($sql)) {
        echo '{"success":true}';
    } else {
        echo '{"failure":true}';
    }
}

function insertNewItemLocation($rctData) {
    global $db;
    $debug = FALSE;

    $FieldNames='';
    $FieldValues='';


    
    UNSET($rctData['formStatus']);
    UNSET($rctData['ID']);
    $rctData['StockID']=$rctData['PartCode'];
    UNSET($rctData['PartCode']);

    foreach ($rctData as $key => $value) {
        $FieldNames.=$key . ', ';
        $FieldValues.='"' . $value . '", ';
    }

    $sql = 'INSERT INTO care_ke_locstock (' . substr($FieldNames, 0, -2) . ') ' .
            'VALUES (' . substr($FieldValues, 0, -2) . ') ';
    if ($debug) {
        echo $sql;
    }
    if ($db->Execute($sql)) {
        echo '{"success":true,"msg":"Added Item In  Store Successfully"}';
    } else {
        echo '{"failure":true}';
    }
}

function verifyItemLocation($partcode, $loccode) {
    global $db;
    $debug = false;

    $sql = "Select * from care_ke_locstock where stockid='$partcode' and loccode='$loccode'";
    if ($debug)
        echo $sql;

    $results = $db->Execute($sql);
    $rcount = $results->RecordCount();
    if ($rcount > 0) {
        return true;
    } else {
        return false;
    }
}

function getItemLocations($start, $limit) {
    global $db;
    $debug = false;
    $partcode = $_REQUEST['partcode'];

    $searchParam=$_REQUEST['searchParam'];
    $locParam=$_REQUEST['locParam'];

    $json = $_REQUEST['editData'];
    $rctData = json_decode(file_get_contents("php://input"), true);

    $loccode = $rctData['stockid'];

    if (count($rctData) > 0) {
        
        if (verifyItemLocation($rctData['stockid'], $rctData['loccode'])) {
            updateItemLocation($rctData, $partcode);
        } else {
            insertNewItemLocation($rctData);
        }
        getItemLocations2($searchParam,$locParam);
    } else {
        getItemLocations2($searchParam,$locParam);
    }
}

    function getItemLocations2($searchParam,$locParam) {
        global $db;
        $debug = false;

        $searchParam=$_REQUEST['searchParam'];
        $locParam=$_REQUEST['locParam'];

        $sql = "SELECT l.`loccode`,l.`stockid`,d.`item_description`,d.`unit_measure`,d.`units`,l.`quantity`,i.`description`,l.`ID`
                    FROM `care_ke_locstock` l 
                    LEFT JOIN care_tz_drugsandservices d ON l.`stockid`=d.`partcode` 
                    LEFT JOIN care_ke_itemstatus i ON l.item_status=i.id where l.loccode<>''";

        if($searchParam<>''){
            $sql=$sql." and d.item_description like '%$searchParam%' OR l.stockid='$searchParam'";
        }

        if($locParam<>''){
            $sql=$sql." and l.loccode='$locParam'";
        }

        if ($debug) echo $sql;

        $request = $db->Execute($sql);
        $total = $request->RecordCount();

        echo '{
    "total":"' . $total . '","itemLocations":[';
        $counter = 0;
        while ($row = $request->FetchRow()) {
             $desc= trim(preg_replace('/[^a-zA-Z0-9_ -]/s', '', $row['item_description']));
            echo '{"LocCode":"' . $row['loccode'] . '","PartCode":"' . $row['stockid'] . '","Description":"' . $desc
                . '","UnitMeasure":"' . $row['unit_measure'] . '","Conversion":"' . $row['units'] 
                    . '","Quantity":"' . $row['quantity']. '","ReorderLevel":"' . $row['quantity']
                    . '","Item_Status":"' . $row['description']. '","ID":"' . $row['ID']. '"}';

            $counter++;
            if ($counter <> $total) {
                echo ",";
            }

        }

        echo ']}';
    }


function getDispensingLocations($start, $limit) {
    global $db;
    $debug = false;
    $partcode = $_REQUEST['partcode'];

    $sql = "SELECT st_id,st_name,store,mainstore FROM `care_ke_stlocation` WHERE  Dispensing=1";
    if ($debug)
        echo $sql;

    $request = $db->Execute($sql);
    $total = $request->RecordCount();

    echo '{"total":"' . $total . '","dispenseLocations":[';
    $counter = 0;
    while ($row = $request->FetchRow()) {

        echo '{"st_id":"' . $row['st_id'] . '","st_name":"' . $row['st_name'] . '"}';
        $counter++;
        if ($counter <> $total) {
            echo ",";
        }
      
    }

    echo ']}';
}

function GetItemCategory($partcode) {
    global $db;
    $sql = "SELECT category FROM care_tz_drugsandservices where partcode='$partcode';";
//   echo $sql;
    $result = $db->Execute($sql);
    $myrow = $result->FetchRow();
    return $myrow[0];
}

    function GetItemCategoryID($partcode) {
        global $db;
        $sql = "SELECT category FROM care_tz_drugsandservices where partcode='$partcode'";
        //echo $sql;
        $result = $db->Execute($sql);
        $myrow = $result->FetchRow();
        return $myrow[0];
    }

function GetItemCategoryName($item_cat) {
    global $db;
    $debug=false;

    $sql = "SELECT catID FROM care_tz_itemscat where item_cat='$item_cat'";
    if($debug) echo $sql;
    //echo $sql;
    $result = $db->Execute($sql);
    $myrow = $result->FetchRow();
    return $myrow[0];
}

function checkStockid($partcode) {
    global $db;
    $debug=false;
    
    $psql = 'select count(item_number) as pcount from care_tz_drugsandservices where partcode="' . $partcode . '"';
    if($debug) echo $psql;
    $presult = $db->Execute($psql);
    $row = $presult->FetchRow();
    return $row[0];
}

function InsertItems($partcode, $item_description, $item_full_description, $unit_price, $purchasing_class, $category,$subcategory,$preparation,
                    $itemStatus, $sellingprice,$buying_price,$maximum, $minimum, $reorder, $unitMeasure, $gl_sales_acct,
                    $gl_inventory_acct, $gl_costofsales_acct, $weberp_obj,$presLevel,$presNHIF,
                    $purchasing_unit,$unit_qty,$moreinfo,$salesareas,$isStockItem,$chargeinadmission,$isConsultation,$imageUrl,
                    $itemType,$vat,$service_charge,$catering_levy,$can_be_sold,$can_be_purchased,$quantity,$mainQty,$markup,$markup_price,$st_id)
{
    global $db;
    $debug = false;

    $stid = checkStockid($partcode);
//    $catID=GetItemCategoryID($partcode);

    //$errorMsg = 0;
    
   $shortDesc=addslashes($item_description);
   $longDesc=addslashes($item_full_description);
    if ($stid > 0) {
        $errorMsg = 1;
    } else {

        $sql = 'insert into care_tz_drugsandservices(item_number, 
                partcode, item_description, item_full_description, unit_price, purchasing_class,category,subcategory,preparation,
                reorderlevel,minimum,maximum,unit_measure,selling_price,buying_price,item_status, gl_sales_acct,gl_inventory_acct, gl_costofsales_acct
                ,PresLevel,PresNHIF,Purchasing_Unit,Unit_qty,moreinfo,salesAreas,isStockItem,ChargeInAdmission,isConsultation, imageUrl,
                itemType,vat,service_charge,catering_levy,can_be_sold,can_be_purchased,markup,markup_price,st_id)
                values("' . $partcode . '", "' . $partcode . '", "' . $shortDesc . '", "' . $longDesc . '",
                "' . $unit_price . '", "' . $purchasing_class . '","' . $category . '","' . $subcategory . '","' . $preparation . '","' . $reorder . '","' . $minimum . '","' . $maximum . '","' . $unitMeasure
            . '","' . $sellingprice . '","' . $buying_price . '","' . $itemStatus . '","' . $gl_sales_acct . '","' . $gl_inventory_acct
            . '","' . $gl_costofsales_acct . '","' . $presLevel . '","' . $presNHIF
            . '","' . $purchasing_unit . '","' . $unit_qty . '","' . $moreinfo . '","' . $salesareas . '","' . $isStockItem  
            . '","' . $chargeinadmission . '","' . $isConsultation . '","' .  $imageUrl 
            . '","' . $itemType . '","' . $vat . '","' . $service_charge . '","' . $catering_levy . '","' . $can_be_sold . '","' . $can_be_purchased
            . '","' . $markup . '","' . $markup_price.'","' . $st_id.'")';
        
		if ($debug) echo $sql;
		
         if ($db->Execute($sql)) {
             if ($itemType=='1') {
                $sql = "Insert into care_ke_locstock(loccode,stockid,quantity) VALUES ('$st_id','$partcode','0')";
                if ($debug) echo $sql;
                $db->Execute($sql);

                // $sql2 = "Insert into care_ke_locstock(loccode,stockid,quantity) VALUES ('MAIN','$partcode','$quantity')";
                // if ($debug) echo $sql;
                // $db->Execute($sql2);

                 $errorMsg = 0;
            }
            
      
        }else{
             $errorMsg=2;
        }  
    }

    if($errorMsg==0){
        echo '{"success":true, "msg":"Item Successfully Saved"}';
    }else if($errorMsg==1){
        echo '{"failure":true, "msg":"Item Code Already Exists"}';
    }else if($errorMsg==2){
        echo '{"failure":true, "msg":"Could not save Item, Please check your values"}';
    }
}

function checkStockidFromName($item_cat){
    global $db;
    $debug=false;

    $sql="Select CatID from care_tz_itemscat where item_cat='$item_cat'";
    if($debug) echo $sql;
    $results=$db->Execute($sql);
    $count=$results->RecordCount();

    if($count>0){
        return true;
    }else{
        return false;
    }
}

function updateItem($partcode, $item_description, $item_full_description, $unit_price, $purchasing_class, $category,$subcategory,$preparation,
                    $itemStatus, $sellingprice,$buyingprice, $maximum, $minimum, $reorder, $unitMeasure, $gl_sales_acct, $gl_inventory_acct,
                    $gl_costofsales_acct, $weberp_obj,$presLevel,$presNHIF,$purchasing_unit,$unit_qty,$moreinfo,$SalesAreas,
                    $isStockItem,$chargeInAdmission,$isConsultation,$imageUrl,$itemType,$vat,$service_charge,$catering_levy,$can_be_sold,
                    $can_be_purchased,$markup,$markup_price) {
    global $conn;
    $debug = false;

   if(checkStockidFromName($category)){
       $categ=GetItemCategoryName($category);
   }else{
       $categ=$category;
   }

   
   $shortDesc=addslashes($item_description);
   $longDesc=addslashes($item_full_description);

    $sql2 = "update care_tz_drugsandservices set item_number = '$partcode' ,item_description = '$shortDesc'
            ,item_full_description ='$longDesc',unit_price ='$unit_price',purchasing_class ='$purchasing_class'
            ,category='$category',subcategory='$subcategory',preparation='$preparation',reorderlevel='$reorder',minimum='$minimum'
            ,maximum='$maximum',unit_measure='$unitMeasure',buying_price='$buyingprice'
            ,selling_price='$sellingprice',item_status='$itemStatus'
            ,gl_sales_acct='$gl_sales_acct',gl_costofsales_acct='$gl_costofsales_acct', gl_inventory_acct='$gl_inventory_acct',PresLevel='$presLevel'
            ,presNHIF='$presNHIF',purchasing_unit='$purchasing_unit',unit_qty='$unit_qty',moreinfo='$moreinfo'
            ,salesAreas='$SalesAreas',isStockItem='$isStockItem',ChargeInAdmission='$chargeInAdmission'
            ,isConsultation='$isConsultation',imageUrl='$imageUrl', can_be_sold='$can_be_sold',can_be_purchased='$can_be_purchased'
            ,itemType='$itemType',vat='$vat', service_charge='$service_charge',catering_levy='$catering_levy'
            ,markup='$markup',markup_price='$markup_price'
            where partcode ='$partcode'";

    if ($debug)
        echo $sql2;

    if ($conn->query($sql2)) {
        echo '{"success":true,"msg":"Item Updated Successfully Saved"}';
//            transmitWeberp($partcode, $item_description, $item_full_descript'ion, $unit_price, $purchasing_class,
//                $catID, $itemStatus, $sellingPrice, $maximum, $minimum, $reorder, $unitMeasure, $stid = false);
    } else {
        echo '{"failure":true,"msg":"Unable to Update Item"}';
    }

    $conn->close();
}

function transmitWeberp($partcode,$catID,$item_description,$item_full_description,$units,$unit_price,$stid) {

    $billdata['stockid'] = $partcode;
    $billdata['categoryid'] = $catID;
    $billdata['description'] = $item_description;
    $billdata['longdescription'] = $item_full_description;
    $billdata['units'] = $units;
    $billdata['mbflag'] = 'B';
    $billdata['lastcurcostdate'] = date('Y-m-d');
    $billdata['actualcost'] = $unit_price;
    $billdata['lastcost'] = $unit_price;

    if ($weberp_obj = new_weberp()) {
        if ($stid <> "") {
            $weberp_obj->modify_stock_item_in_webERP($billdata);
            $results = '{success: true }';
        } else {
            $weberp_obj->create_stock_item_in_webERP($billdata);
            $results = '{success: true }';
        }
    } else {

        $results = '{success: false }';
    }
}


function stockAdjust($item_number) {
    global $db;
    $item_number = $_REQUEST['item_number'];
    $item_description = $_REQUEST['item_Description'];
    $qty = $_REQUEST['quantity'];
    $roorder = $_REQUEST['reorderlevel'];
    $loccode = $_REQUEST['loccode'];
    $adjDesc = $_REQUEST['comment'];
    $users = $_SESSION['sess_login_username'];


    $sql = 'select quantity from care_ke_locstock where stockid="' . $item_number . '" and loccode="' . $loccode . '"';
    $result = $db->Execute($sql);
    $row = $result->FetchRow();

    $csql = "update care_ke_locstock set
	quantity='$qty',
        reorderlevel='$roorder',
        comment='$adjDesc'
        where stockid='$item_number' and loccode='$loccode'";

    $ksql = "insert into care_ke_adjustments
	(item_number, prev_qty, new_qty, user, adjDate, adjTime, Reason)
	values( '" . $item_number . "', '" . $row[0] . "', '" . $qty . "', '$users',
            '" . date('Y-m-d') . "', '" . date('H:i:s') . "', '" . $adjDesc . "')";

    if ($db->Execute($ksql)) {
        $db->Execute($csql);
        $results = '{success: true }';
    } else {
        // Errors. Set the json to return the fieldnames and the associated error messages
        $results = '{success: false, sql:' . $ksql . '}'; // Return the error message(s)
//        echo $sql;
    }

    echo $results;
}

function deleteItem() {
    global $db;
    $debug = false;
    $partcode = $_POST['partcode'];
    $sql = "DELETE FROM care_ke_locstock where stockid='$partcode'";
    if ($debug)
        echo $sql;
    if ($db->Execute($sql)) {
        $sql1 = "INSERT INTO `care_tz_drugsandservices_del`
                  SELECT * FROM `care_tz_drugsandservices`  WHERE partcode='$partcode'";
        if ($debug)
            echo $sql1;
        if ($db->Execute($sql1)) {
            $query = 'DELETE FROM care_tz_drugsandservices WHERE partcode = "' . $partcode . '"';
            if ($debug)
                echo $query;
            if ($db->Execute($query)) { //returns number of rows deleted

                $accDB=$_SESSION['sess_accountingdb'];
//                $pharmLoc=$_SESSION['sess_pharmloc'];


                $sql1="DELETE FROM $accDB.stockcheckfreeze WHERE STOCKID='$partcode'";
                $db->Execute($sql1);
                $sql2="DELETE FROM $accDB.PRICES WHERE STOCKID='$partcode'";
                $db->Execute($sql2);
                $sql3="DELETE FROM $accDB.LOCSTOCK WHERE STOCKID='$partcode'";
                $db->Execute($sql3);
                $sql4="DELETE FROM $accDB.STOCKMASTER WHERE STOCKID='$partcode'";
                $db->Execute($sql4);



                echo 'Item Successfully deleted from the database';
            } else {
                echo "Unable to delete item from table, Please Contact System Admin";
            }
        } else {
            echo "Unable to log deleted item, Please Contact System Admin";
        }
    } else {
        echo "unable to delete item in store locations,Consult System Admin";
    }
}

?>
