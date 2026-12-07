<?php
declare(strict_types=1);

return ['routes' => [
    ['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],
    ['name' => 'api#overview', 'url' => '/api/overview', 'verb' => 'GET'],
    ['name' => 'api#groups', 'url' => '/api/groups', 'verb' => 'GET'],
    ['name' => 'api#book', 'url' => '/api/book', 'verb' => 'POST'],
    ['name' => 'api#changeQuantity', 'url' => '/api/bookings/{id}/quantity', 'verb' => 'POST'],
    ['name' => 'api#cancel', 'url' => '/api/bookings/{id}/cancel', 'verb' => 'POST'],
    ['name' => 'api#settings', 'url' => '/api/settings', 'verb' => 'POST'],
    ['name' => 'api#department', 'url' => '/api/departments', 'verb' => 'POST'],
    ['name' => 'api#deleteDepartment', 'url' => '/api/departments/{id}', 'verb' => 'DELETE'],
    ['name' => 'api#week', 'url' => '/api/weeks', 'verb' => 'POST'],
    ['name' => 'api#statistics', 'url' => '/api/statistics', 'verb' => 'GET'],
    ['name' => 'api#resend', 'url' => '/api/bookings/{id}/resend', 'verb' => 'POST'],
    ['name' => 'api#resendCancellation', 'url' => '/api/bookings/{id}/resend-cancellation', 'verb' => 'POST'],
]];
