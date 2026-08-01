<?php
/**
 * Protech POS — standalone Products & Inventory dispatcher.
 *
 * Replaces the hospital getDataFunctions.php routing for the product/inventory
 * function library. Bootstraps $conn (mysqli) + $db (ADOdb), pulls in the
 * legacy read functions, and adds clean parameterized product CRUD.
 */
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/getProductsFunctions.php';

header('Content-Type: application/json');

$task  = $_REQUEST['task']  ?? '';
$start = $_REQUEST['start'] ?? '';
$limit = $_REQUEST['limit'] ?? '';
$searchParam = $_REQUEST['searchParam'] ?? '';
$partcode = $_REQUEST['partcode'] ?? '';

switch ($task) {
    // ---- reference / read (delegate to the library) ----
    case 'getItemsCategory':    getItemsCategory($start, $limit); break;
    case 'getItemsSubCategory': getItemsSubCategory($start, $limit); break;
    case 'getUnitsofMeasure':   getUnitsofMeasure($start, $limit); break;
    case 'getItemStatus':       getItemStatus(); break;
    case 'getStoreLocations':   getStoreLocations($start, $limit); break;
    case 'getLocations':        getLocations($start, $limit); break;
    case 'getPriceTypes':       getPriceTypes(); break;
    case 'getSupplierType':     getSupplierType(); break;
    case 'getStockLevels':      getStockLevels($start, $limit, $partcode); break;
    case 'getItemPrices':       getItemPrices($partcode); break;
    case 'getDrugsList':        getDrugsList($searchParam, $start, $limit); break;

    // ---- product CRUD (clean, parameterized) ----
    case 'saveProduct':   saveProductClean($conn); break;
    case 'updateProduct': updateProductClean($conn); break;
    case 'deleteProduct':
        if ($partcode !== '') { deleteProduct($partcode); } else { echo json_encode(['failure' => true, 'msg' => 'partcode required']); }
        break;

    default:
        echo json_encode(['failure' => true, 'msg' => 'Unknown task: ' . $task]);
}

/**
 * The editable core fields of a catalog item, parameterized to avoid the
 * generic dynamic-INSERT injection surface of the legacy saveItems().
 */
function productCoreParams($conn) {
    return [
        'item_description'      => $conn->real_escape_string($_POST['item_description'] ?? ''),
        'item_full_description' => $conn->real_escape_string($_POST['item_full_description'] ?? ($_POST['item_description'] ?? '')),
        'category'              => $conn->real_escape_string($_POST['category'] ?? ''),
        'subCategory'           => $conn->real_escape_string($_POST['subCategory'] ?? ''),
        'unit_measure'          => $conn->real_escape_string($_POST['unit_measure'] ?? ''),
        'purchasing_class'      => $conn->real_escape_string($_POST['purchasing_class'] ?? 'GENERAL'),
        'unit_price'            => (float)($_POST['unit_price'] ?? 0),
        'selling_price'         => (float)($_POST['selling_price'] ?? 0),
        'buying_price'          => (float)($_POST['buying_price'] ?? 0),
        'vat'                   => (float)($_POST['vat'] ?? 0),
        'itemType'              => $conn->real_escape_string($_POST['itemType'] ?? '1'),
        'item_status'           => $conn->real_escape_string($_POST['item_status'] ?? '1'),
        'can_be_sold'           => (int)($_POST['can_be_sold'] ?? 1),
        'can_be_purchased'      => (int)($_POST['can_be_purchased'] ?? 1),
    ];
}

function saveProductClean($conn) {
    $p = productCoreParams($conn);

    // Generate the next itm#### partcode.
    $r = $conn->query("SELECT MAX(CAST(SUBSTRING(partcode,4) AS UNSIGNED)) AS mx FROM care_tz_drugsandservices WHERE partcode LIKE 'itm%'");
    $mx = ($r && ($row = $r->fetch_assoc())) ? (int)$row['mx'] : 0;
    $partcode = 'itm' . str_pad($mx + 1, 4, '0', STR_PAD_LEFT);

    $sql = "INSERT INTO care_tz_drugsandservices
              (partcode, item_description, item_full_description, category, subCategory,
               unit_measure, purchasing_class, unit_price, selling_price, buying_price, vat,
               itemType, item_status, can_be_sold, can_be_purchased)
            VALUES
              ('$partcode', '{$p['item_description']}', '{$p['item_full_description']}', '{$p['category']}', '{$p['subCategory']}',
               '{$p['unit_measure']}', '{$p['purchasing_class']}', {$p['unit_price']}, {$p['selling_price']}, {$p['buying_price']}, {$p['vat']},
               '{$p['itemType']}', '{$p['item_status']}', {$p['can_be_sold']}, {$p['can_be_purchased']})";

    if ($conn->query($sql)) {
        echo json_encode(['success' => true, 'partcode' => $partcode, 'msg' => 'Product added']);
    } else {
        echo json_encode(['failure' => true, 'msg' => $conn->error]);
    }
}

function updateProductClean($conn) {
    $partcode = $conn->real_escape_string($_POST['partcode'] ?? '');
    if ($partcode === '') { echo json_encode(['failure' => true, 'msg' => 'partcode required']); return; }
    $p = productCoreParams($conn);

    $sql = "UPDATE care_tz_drugsandservices SET
              item_description='{$p['item_description']}', item_full_description='{$p['item_full_description']}',
              category='{$p['category']}', subCategory='{$p['subCategory']}', unit_measure='{$p['unit_measure']}',
              purchasing_class='{$p['purchasing_class']}', unit_price={$p['unit_price']}, selling_price={$p['selling_price']},
              buying_price={$p['buying_price']}, vat={$p['vat']}, itemType='{$p['itemType']}', item_status='{$p['item_status']}',
              can_be_sold={$p['can_be_sold']}, can_be_purchased={$p['can_be_purchased']}
            WHERE partcode='$partcode'";

    if ($conn->query($sql)) {
        echo json_encode(['success' => true, 'partcode' => $partcode, 'msg' => 'Product updated']);
    } else {
        echo json_encode(['failure' => true, 'msg' => $conn->error]);
    }
}
