<?php
// routes/api.php

$router = new Router();

// Public routes
$router->post('/api/auth/login', 'AuthController@login');
$router->post('/api/auth/refresh', 'AuthController@refresh');
$router->post('/api/auth/logout', 'AuthController@logout');

// Protected routes
$router->group(['middleware' => JWTAuthMiddleware::class], function($router) {
    
    // Front Office
    $router->get('/api/reservations', 'ReservationController@index', ['permission' => 'reservation.view']);
    $router->post('/api/reservations', 'ReservationController@store', ['permission' => 'reservation.create']);
    $router->put('/api/reservations/{id}/checkin', 'ReservationController@checkin', ['permission' => 'reservation.checkin']);
    
    // Rooms
    $router->get('/api/rooms', 'RoomController@index');
    $router->put('/api/rooms/{id}/status', 'RoomController@updateStatus', ['permission' => 'room.update']);
    
    // F&B / POS
    $router->get('/api/fb/menu', 'FBController@menu');
    $router->post('/api/fb/orders', 'FBController@createOrder', ['permission' => 'fb.order']);
    $router->post('/api/fb/orders/{id}/send', 'FBController@sendToKitchen', ['permission' => 'fb.kitchen']);
    
    // KDS (kitchen staff only)
    $router->get('/api/kds/stream', 'KDSController@stream', ['permission' => 'kds.view']);
    $router->put('/api/kds/tickets/{id}/start', 'KDSController@start', ['permission' => 'kds.action']);
    
    // Inventory (F&B + Management)
    $router->get('/api/inventory/stock', 'InventoryController@stock', ['permission' => 'inventory.view']);
    $router->post('/api/inventory/movements', 'InventoryController@move', ['permission' => 'inventory.manage']);
    
    // Night Audit (Accounting only)
    $router->post('/api/night-audit/run', 'NightAuditController@run', ['permission' => 'audit.run']);
    
    // Admin
    $router->get('/api/users', 'UserController@index', ['permission' => 'user.manage']);
    $router->get('/api/audit-logs', 'AuditLogController@index', ['permission' => 'audit.view']);
});
?>