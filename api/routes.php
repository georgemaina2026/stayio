<?php

// routes.php
$router->post('/api/fb/orders/{id}/send', 'FBOrderController@sendToKitchen');
$router->get('/api/kds/tickets', 'KDSController@index');
$router->get('/api/kds/tickets/{id}', 'KDSController@show');
$router->put('/api/kds/tickets/{id}/start', 'KDSController@startTicket');
$router->put('/api/kds/tickets/{id}/ready', 'KDSController@readyTicket');
$router->put('/api/kds/tickets/{id}/bump', 'KDSController@bumpTicket');
$router->put('/api/kds/tickets/{id}/recall', 'KDSController@recallTicket');
$router->put('/api/kds/items/{id}/start', 'KDSController@startItem');
$router->put('/api/kds/items/{id}/ready', 'KDSController@readyItem');
$router->put('/api/kds/items/{id}/void', 'KDSController@voidItem');

// routes.php
$router->post('/api/ota/webhook/bookingcom', 'OTAController@bookingComWebhook');
$router->post('/api/ota/webhook/expedia', 'OTAController@expediaWebhook');

// cron job: every 5 minutes
$router->get('/api/ota/sync', 'OTAController@scheduledSync');