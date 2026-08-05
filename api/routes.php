<?php

declare(strict_types=1);

/*
 * Route table.
 *
 * Routes require authentication unless declared inside a group with
 * 'auth' => false, so a route added without thought fails closed. The third
 * argument to each verb is the permission the caller must hold; omitting it
 * requires only a valid session.
 *
 * Permission names match the JSON arrays seeded into roles.permissions, and the
 * same strings drive Stayio.util.Session#can on the client, which hides
 * controls the user cannot action. The server check here is the one that counts.
 *
 * @var Stayio\Core\Router $router
 */

// ---------------------------------------------------------------------------
// Public — no session required
// ---------------------------------------------------------------------------

$router->group(['auth' => false], static function ($router): void {
    $router->post('/api/auth/login', 'AuthController@login');
    $router->post('/api/auth/pin', 'AuthController@pin');

    /*
     * OTA webhooks. A channel cannot present a Stayio token, so these are open
     * by necessity. Nothing is trusted beyond being stored: the payload is
     * queued verbatim and only mapped onto a reservation by an authenticated
     * import, which is where the room-type mapping is applied.
     */
    $router->post('/api/ota/webhook/{channel}', 'IntegrationsController@otaWebhook');

    // The access token is expired by definition here; the refresh token is the
    // credential being presented.
    $router->post('/api/auth/refresh', 'AuthController@refresh');

    // Liveness probe for the load balancer and the deployment smoke test.
    $router->get('/api/health', 'HealthController@show');
});

// ---------------------------------------------------------------------------
// Session
// ---------------------------------------------------------------------------

$router->post('/api/auth/logout', 'AuthController@logout');
$router->get('/api/auth/me', 'AuthController@me');

// ---------------------------------------------------------------------------
// Property configuration
// ---------------------------------------------------------------------------

// Currency, tax rate, business date and check-in times. Every authenticated
// client needs these to render money and dates correctly, so no permission.
$router->get('/api/config', 'ConfigController@index');

// ---------------------------------------------------------------------------
// Rooms & housekeeping status
// ---------------------------------------------------------------------------

$router->get('/api/rooms', 'RoomController@index', 'room.view');
$router->get('/api/rooms/{id}', 'RoomController@show', 'room.view');
$router->post('/api/rooms', 'RoomController@store', 'room.manage');
$router->put('/api/rooms/{id}', 'RoomController@update', 'room.manage');
$router->put('/api/rooms/{id}/status', 'RoomController@updateStatus', 'room.status');
$router->get('/api/room-types', 'RoomController@types', 'room.view');
$router->get('/api/floors', 'RoomController@floors', 'room.view');

// ---------------------------------------------------------------------------
// Availability & rates
// ---------------------------------------------------------------------------

$router->get('/api/availability', 'AvailabilityController@index', 'availability.view');
$router->get('/api/availability/search', 'AvailabilityController@search', 'reservation.view');
$router->put('/api/availability', 'AvailabilityController@update', 'availability.manage');
$router->get('/api/rate-plans', 'RateController@index', 'rate.view');
$router->get('/api/rate-plans/{id}/quote', 'RateController@quote', 'reservation.view');

// ---------------------------------------------------------------------------
// Guests
// ---------------------------------------------------------------------------

$router->get('/api/guests', 'GuestController@index', 'guest.view');
$router->get('/api/guests/{id}', 'GuestController@show', 'guest.view');
$router->post('/api/guests', 'GuestController@store', 'guest.manage');
$router->put('/api/guests/{id}', 'GuestController@update', 'guest.manage');

// ---------------------------------------------------------------------------
// Reservations
// ---------------------------------------------------------------------------

$router->get('/api/reservations', 'ReservationController@index', 'reservation.view');
$router->get('/api/reservations/{id}', 'ReservationController@show', 'reservation.view');
$router->get('/api/reservations/{id}/assignable', 'ReservationController@assignable', 'reservation.view');
$router->post('/api/reservations', 'ReservationController@store', 'reservation.create');
$router->put('/api/reservations/{id}', 'ReservationController@update', 'reservation.update');
$router->put('/api/reservations/{id}/assign', 'ReservationController@assignRoom', 'reservation.update');
$router->put('/api/reservations/{id}/checkin', 'ReservationController@checkIn', 'reservation.checkin');
$router->put('/api/reservations/{id}/checkout', 'ReservationController@checkOut', 'reservation.checkout');
$router->put('/api/reservations/{id}/cancel', 'ReservationController@cancel', 'reservation.cancel');

// Today's arrivals, departures and in-house list — the front desk dashboard.
$router->get('/api/frontdesk/summary', 'ReservationController@summary', 'reservation.view');

// ---------------------------------------------------------------------------
// Folios & payments
// ---------------------------------------------------------------------------

// Guests in house with an open folio. Declared before /api/folios/{id} so the
// literal path is matched first — otherwise 'in-house' is captured as an id.
$router->get('/api/folios/in-house', 'FolioController@inHouse', 'folio.view');

$router->get('/api/folios', 'FolioController@index', 'folio.view');
$router->get('/api/folios/{id}', 'FolioController@show', 'folio.view');
$router->get('/api/folios/{id}/transactions', 'FolioController@transactions', 'folio.view');
$router->post('/api/folios/{id}/charges', 'FolioController@postCharge', 'folio.post');
$router->post('/api/folios/{id}/payments', 'FolioController@postPayment', 'folio.payment');
// Corrections are reversing entries; nothing in the ledger is ever updated.
$router->post('/api/folios/{id}/reverse', 'FolioController@reverse', 'folio.adjust');
$router->put('/api/folios/{id}/close', 'FolioController@close', 'folio.close');

// ---------------------------------------------------------------------------
// F&B / POS
// ---------------------------------------------------------------------------

$router->get('/api/fb/outlets', 'FBOutletController@index', 'fb.view');
$router->get('/api/fb/menu', 'FBMenuController@index', 'fb.view');
$router->get('/api/fb/menu/categories', 'FBMenuController@categories', 'fb.view');
$router->put('/api/fb/menu/{id}/availability', 'FBMenuController@setAvailability', 'menu.manage');

$router->get('/api/fb/orders', 'FBOrderController@index', 'fb.view');
$router->get('/api/fb/orders/{id}', 'FBOrderController@show', 'fb.view');
$router->post('/api/fb/orders', 'FBOrderController@store', 'pos.order');
$router->put('/api/fb/orders/{id}', 'FBOrderController@update', 'pos.order');
$router->post('/api/fb/orders/{id}/items', 'FBOrderController@addItem', 'pos.order');
$router->delete('/api/fb/orders/{id}/items/{itemId}', 'FBOrderController@voidItem', 'pos.void');
// Fires the order to the kitchen: creates one ticket per station involved.
$router->post('/api/fb/orders/{id}/send', 'FBOrderController@sendToKitchen', 'pos.order');
$router->post('/api/fb/orders/{id}/discount', 'FBOrderController@applyDiscount', 'pos.discount');
$router->post('/api/fb/orders/{id}/settle', 'FBOrderController@settle', 'pos.settle');
// Look up an in-house guest so a bill can be charged to their room.
$router->get('/api/fb/room-lookup', 'FBOrderController@roomLookup', 'pos.settle');

// ---------------------------------------------------------------------------
// Kitchen Display
// ---------------------------------------------------------------------------

$router->get('/api/kds/stations', 'KDSController@stations', 'kds.view');
$router->get('/api/kds/tickets', 'KDSController@index', 'kds.view');
$router->get('/api/kds/tickets/{id}', 'KDSController@show', 'kds.view');
$router->get('/api/kds/expo', 'KDSController@expo', 'kds.view');

$router->put('/api/kds/tickets/{id}/start', 'KDSController@startTicket', 'kds.action');
$router->put('/api/kds/tickets/{id}/ready', 'KDSController@readyTicket', 'kds.action');
$router->put('/api/kds/tickets/{id}/bump', 'KDSController@bumpTicket', 'kds.action');
$router->put('/api/kds/tickets/{id}/recall', 'KDSController@recallTicket', 'kds.action');

$router->put('/api/kds/items/{id}/start', 'KDSController@startItem', 'kds.action');
$router->put('/api/kds/items/{id}/ready', 'KDSController@readyItem', 'kds.action');
$router->put('/api/kds/items/{id}/void', 'KDSController@voidItem', 'kds.action');

$router->put('/api/kds/alerts/{id}/acknowledge', 'KDSController@acknowledgeAlert', 'kds.action');

/*
 * The SSE stream is served by api/Stream/kds.php directly, not through this
 * router: it holds the connection open for minutes, which does not fit the
 * router's single-response lifecycle. See the .htaccess exemption.
 */

// ---------------------------------------------------------------------------
// Housekeeping
// ---------------------------------------------------------------------------

// Literal paths first, so 'attendants' is not captured as a task id.
$router->get('/api/housekeeping/attendants', 'HousekeepingController@attendants', 'housekeeping.view');
$router->get('/api/housekeeping/productivity', 'HousekeepingController@productivity', 'housekeeping.view');
$router->get('/api/housekeeping/minibar-items', 'HousekeepingController@minibarItems', 'minibar.post');

$router->get('/api/housekeeping/tasks', 'HousekeepingController@index', 'housekeeping.view');
$router->post('/api/housekeeping/tasks', 'HousekeepingController@store', 'housekeeping.manage');
$router->put('/api/housekeeping/tasks/{id}/assign', 'HousekeepingController@assign', 'housekeeping.assign');
$router->put('/api/housekeeping/tasks/{id}/start', 'HousekeepingController@start', 'housekeeping.task');
$router->put('/api/housekeeping/tasks/{id}/complete', 'HousekeepingController@complete', 'housekeeping.task');
$router->put('/api/housekeeping/tasks/{id}/verify', 'HousekeepingController@verify', 'housekeeping.verify');
$router->post('/api/housekeeping/minibar', 'HousekeepingController@postMinibar', 'minibar.post');

// ---------------------------------------------------------------------------
// Inventory & procurement
// ---------------------------------------------------------------------------

$router->get('/api/inventory/items', 'InventoryController@items', 'inventory.view');
$router->get('/api/inventory/stock', 'InventoryController@stock', 'inventory.view');
$router->get('/api/inventory/low-stock', 'InventoryController@lowStock', 'inventory.view');
$router->get('/api/inventory/locations', 'InventoryController@locations', 'inventory.view');
$router->get('/api/inventory/categories', 'InventoryController@categories', 'inventory.view');
$router->get('/api/inventory/movements', 'InventoryController@movements', 'inventory.view');
$router->post('/api/inventory/movements', 'InventoryController@move', 'inventory.manage');


// ---------------------------------------------------------------------------
// Night audit
// ---------------------------------------------------------------------------

$router->get('/api/night-audit/preflight', 'NightAuditController@preflight', 'audit.view');
$router->get('/api/night-audit/history', 'NightAuditController@history', 'audit.view');
$router->post('/api/night-audit/run', 'NightAuditController@run', 'audit.run');

// ---------------------------------------------------------------------------
// Dashboard & accounting
//
// Both read from folio_transactions, the one ledger every module posts into,
// which is what makes a single set of books possible.
// ---------------------------------------------------------------------------

$router->get('/api/dashboard', 'ReportsController@dashboard', 'report.view');
$router->get('/api/accounting', 'ReportsController@accounting', 'report.financial');

// ---------------------------------------------------------------------------
// Events & banqueting
// ---------------------------------------------------------------------------

$router->get('/api/events', 'EventController@index', 'event.view');
$router->get('/api/events/{id}', 'EventController@show', 'event.view');
$router->post('/api/events', 'EventController@store', 'event.manage');
$router->post('/api/events/{id}/beo', 'EventController@saveBeo', 'beo.manage');
$router->post('/api/events/{id}/deposits', 'EventController@generateDeposits', 'event.manage');
$router->post('/api/events/deposits/{id}/pay', 'EventController@payDeposit', 'folio.payment');
$router->put('/api/events/{id}/confirm', 'EventController@confirm', 'event.manage');
$router->post('/api/events/{id}/charge', 'EventController@charge', 'folio.post');

// Literal path before the {id} pattern, or 'availability' is captured as an id.
$router->get('/api/venues/availability', 'EventController@checkVenue', 'event.view');
$router->get('/api/venues', 'EventController@venues', 'venue.view');

// ---------------------------------------------------------------------------
// Laundry
// ---------------------------------------------------------------------------

$router->get('/api/laundry/items', 'LaundryController@priceList', 'laundry.view');
$router->get('/api/laundry/orders', 'LaundryController@index', 'laundry.view');
$router->get('/api/laundry/orders/{id}', 'LaundryController@show', 'laundry.view');
$router->post('/api/laundry/orders', 'LaundryController@store', 'laundry.manage');
$router->put('/api/laundry/orders/{id}/status', 'LaundryController@advance', 'laundry.manage');

// ---------------------------------------------------------------------------
// OTA channels
// ---------------------------------------------------------------------------

$router->get('/api/ota/status', 'IntegrationsController@otaStatus', 'ota.manage');
$router->get('/api/ota/mappings', 'IntegrationsController@otaMappings', 'ota.manage');
$router->post('/api/ota/mappings', 'IntegrationsController@saveOtaMapping', 'ota.manage');
$router->get('/api/ota/availability', 'IntegrationsController@otaAvailability', 'ota.manage');
$router->get('/api/ota/inbox', 'IntegrationsController@otaInbox', 'ota.manage');
$router->post('/api/ota/inbox/{id}/import', 'IntegrationsController@importOtaBooking', 'reservation.create');

// ---------------------------------------------------------------------------
// ITIMS government reporting
// ---------------------------------------------------------------------------

$router->get('/api/itims/config', 'IntegrationsController@itimsConfig', 'itims.manage');
$router->put('/api/itims/config', 'IntegrationsController@saveItimsConfig', 'itims.manage');
$router->get('/api/itims/status', 'IntegrationsController@itimsStatus', 'itims.manage');
$router->get('/api/itims/log', 'IntegrationsController@itimsLog', 'itims.manage');
$router->post('/api/itims/flush', 'IntegrationsController@flushItims', 'itims.manage');
$router->post('/api/itims/log/{id}/retry', 'IntegrationsController@retryItims', 'itims.manage');

// ---------------------------------------------------------------------------
// General ledger
//
// The folio ledger records what a guest owes; the GL records what the business
// earned and spent. Both are needed — a pallet of linen never touches a folio
// but is unmistakably an expense.
// ---------------------------------------------------------------------------

$router->get('/api/gl/accounts', 'LedgerController@accounts', 'report.financial');
$router->get('/api/gl/trial-balance', 'LedgerController@trialBalance', 'report.financial');
$router->get('/api/gl/profit-loss', 'LedgerController@profitAndLoss', 'report.financial');
$router->get('/api/gl/journals', 'LedgerController@journals', 'report.financial');
$router->get('/api/gl/journals/{id}', 'LedgerController@show', 'report.financial');
$router->post('/api/gl/journals', 'LedgerController@post', 'gl.post');
$router->post('/api/gl/journals/{id}/reverse', 'LedgerController@reverse', 'gl.post');
$router->get('/api/gl/accounts/{id}/ledger', 'LedgerController@accountLedger', 'report.financial');
$router->post('/api/gl/post-day', 'LedgerController@postDay', 'gl.post');

// ---------------------------------------------------------------------------
// Purchasing & suppliers — property-wide, not POS-only
// ---------------------------------------------------------------------------

$router->get('/api/purchase-orders', 'PurchaseController@index', 'purchase.view');
$router->get('/api/purchase-orders/{id}', 'PurchaseController@show', 'purchase.view');
$router->post('/api/purchase-orders', 'PurchaseController@store', 'purchase.create');
$router->put('/api/purchase-orders/{id}/send', 'PurchaseController@send', 'purchase.create');
$router->post('/api/purchase-orders/{id}/receive', 'PurchaseController@receive', 'purchase.receive');

$router->get('/api/vendors', 'PurchaseController@vendors', 'purchase.view');
$router->post('/api/vendors', 'PurchaseController@storeVendor', 'purchase.create');
$router->put('/api/vendors/{id}', 'PurchaseController@updateVendor', 'purchase.create');

// ---------------------------------------------------------------------------
// Credit customers — the city ledger
// ---------------------------------------------------------------------------

// Literal path first, or 'aging' is captured as an id.
$router->get('/api/customers/aging', 'CustomerController@aging', 'customer.view');
$router->get('/api/customers', 'CustomerController@index', 'customer.view');
$router->get('/api/customers/{id}', 'CustomerController@show', 'customer.view');
$router->post('/api/customers', 'CustomerController@store', 'customer.manage');
$router->put('/api/customers/{id}', 'CustomerController@update', 'customer.manage');
$router->post('/api/customers/{id}/invoice', 'CustomerController@invoice', 'customer.invoice');
$router->post('/api/customers/{id}/payment', 'CustomerController@payment', 'folio.payment');

// ---------------------------------------------------------------------------
// Administration
// ---------------------------------------------------------------------------

$router->get('/api/users', 'UserController@index', 'user.manage');
$router->post('/api/users', 'UserController@store', 'user.manage');
$router->put('/api/users/{id}', 'UserController@update', 'user.manage');
$router->post('/api/users/{id}/revoke-sessions', 'UserController@revokeSessions', 'user.manage');
$router->get('/api/roles', 'UserController@roles', 'user.manage');
$router->get('/api/audit-logs', 'AuditLogController@index', 'audit.view');
