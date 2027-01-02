<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');

// Patient registration
$routes->get('register', 'AuthController::register');
$routes->post('register', 'AuthController::store');

// AJAX email availability
$routes->post('check-email', 'AuthController::checkEmail');

// Login
$routes->get('login', 'AuthController::login');
$routes->post('login', 'AuthController::authenticate');

// Logout
$routes->post('logout', 'AuthController::logout');

// Common dashboard redirect
$routes->get('dashboard', 'DashboardController::index', [
    'filter' => 'auth',
]);

// Admin routes
$routes->group('admin', [
    'filter' => 'auth:admin',
], static function ($routes) {

    // Dashboard
    $routes->get(
        '/',
        'DashboardController::admin'
    );

    $routes->get('reports', 'Admin\ReportController::index');
    $routes->get('assistant', 'AssistantController::admin');
    $routes->get('knowledge', 'Admin\KnowledgeController::index');
    $routes->post('knowledge', 'Admin\KnowledgeController::save');
    $routes->post('knowledge/(:segment)/delete', 'Admin\KnowledgeController::delete/$1');
    $routes->get('reports/export/excel', 'Admin\ReportController::excel');
    $routes->get('reports/export/pdf', 'Admin\ReportController::pdf');

    // User management
    $routes->get(
        'users',
        'Admin\UserController::index'
    );

    // AJAX user listing
    $routes->get(
        'users/data',
        'Admin\UserController::data'
    );

    // View user
    $routes->get(
        'users/(:num)',
        'Admin\UserController::show/$1'
    );

    // Edit user
    $routes->get(
        'users/(:num)/edit',
        'Admin\UserController::edit/$1'
    );

    // Update user
    $routes->post(
        'users/(:num)/update',
        'Admin\UserController::update/$1'
    );

    // Activate or deactivate
    $routes->post(
        'users/(:num)/status',
        'Admin\UserController::changeStatus/$1'
    );

    // Soft delete
    $routes->post(
        'users/(:num)/delete',
        'Admin\UserController::delete/$1'
    );

    // Restore
    $routes->post(
        'users/(:num)/restore',
        'Admin\UserController::restore/$1'
    );

    // Protected profile image
    $routes->get(
        'users/(:num)/picture',
        'Admin\UserController::picture/$1'
    );

    // Export users to Excel
    $routes->get(
        'users/export/excel',
        'Admin\UserController::exportExcel'
    );

    // Export users to PDF
    $routes->get(
        'users/export/pdf',
        'Admin\UserController::exportPdf'
    );

});

// Availability is restricted to doctors even though staff share the dashboard.
$routes->group('doctor/availability', ['filter' => 'auth:doctor'], static function ($routes) {
    $routes->get('/', 'ScheduleController::doctor');
    $routes->post('/', 'ScheduleController::publish');
    $routes->post('(:num)/block', 'ScheduleController::block/$1');
    $routes->post('(:num)/unblock', 'ScheduleController::unblock/$1');
});

// Doctor and staff routes
$routes->get('doctor/appointments', 'AppointmentController::index', ['filter' => 'auth:doctor']);
$routes->group('doctor', [
    'filter' => 'auth:doctor,staff',
], static function ($routes) {

    $routes->get('/', 'DashboardController::doctor');

});

// Patient routes
$routes->group('patient', [
    'filter' => 'auth:patient',
], static function ($routes) {

    $routes->get('/', 'DashboardController::patient');
    $routes->get('doctors', 'ScheduleController::browse');
    $routes->get('assistant', 'AssistantController::index');
    $routes->post('assistant/chat', 'AssistantController::chat');
    $routes->post('assistant/decision', 'AssistantController::decision');
    $routes->post('assistant/voice/start', 'AssistantController::start');
    $routes->post('assistant/voice/finish', 'AssistantController::finish');
    $routes->get('appointments', 'AppointmentController::index');
    $routes->post('appointments', 'AppointmentController::reserve');
    $routes->post('appointments/(:segment)/cancel', 'Api\V1\CancellationController::browser/$1');
    $routes->post('appointments/(:segment)/verify', 'Api\V1\PaymentController::verify/$1');
    $routes->post('appointments/(:segment)/pay', 'Api\V1\PaymentController::browser/$1');

});

// Forgot password
$routes->get(
    'forgot-password',
    'PasswordController::forgot'
);

$routes->post(
    'forgot-password',
    'PasswordController::sendResetLink'
);

// Reset password
$routes->get(
    'reset-password',
    'PasswordController::reset'
);

$routes->post(
    'reset-password',
    'PasswordController::updatePassword'
);

// REST API - Version 1

$routes->group('api/v1', [
    'namespace' => 'App\Controllers\Api\V1',
], static function ($routes) {
    $routes->get('mcp/session', 'McpController::session', ['filter' => 'apiAuth:patient']);
    $routes->post('mcp', 'McpController::dispatch', ['filter' => 'apiAuth:patient']);

    // Login.
    $routes->post(
        'auth/login',
        'AuthController::login'
    );

    // Refresh token rotation.
    $routes->post(
        'auth/refresh',
        'AuthController::refresh'
    );

    // Authenticated user.
    $routes->get(
        'auth/me',
        'AuthController::me',
        [
            'filter' => 'apiAuth',
        ]
    );

    // Logout current API session.
    $routes->post(
        'auth/logout',
        'AuthController::logout',
        [
            'filter' => 'apiAuth',
        ]
    );

    // Patient directory and bookable slots.
    $routes->post('payments/(:segment)', 'PaymentController::create/$1', ['filter' => 'apiAuth:patient']);
    $routes->get('payments/(:segment)', 'PaymentController::show/$1', ['filter' => 'apiAuth:patient']);
    $routes->post('webhooks/razorpay', 'PaymentController::webhook');
    $routes->post('bookings', 'BookingController::create', ['filter' => 'apiAuth:patient']);
    $routes->post('bookings/(:segment)/cancel', 'CancellationController::cancel/$1', ['filter' => 'apiAuth:patient']);
    $routes->get('bookings', 'BookingController::index', ['filter' => 'apiAuth:patient,doctor']);
    $routes->get('bookings/(:segment)', 'BookingController::show/$1', ['filter' => 'apiAuth:patient,doctor']);

    $routes->get('doctors', 'AvailabilityController::doctors', ['filter' => 'apiAuth:patient']);
    $routes->get('slots', 'AvailabilityController::available', ['filter' => 'apiAuth:patient']);

    // Doctors can manage only their own schedule.
    $routes->get('doctor/slots', 'AvailabilityController::mine', ['filter' => 'apiAuth:doctor']);
    $routes->post('doctor/slots', 'AvailabilityController::publish', ['filter' => 'apiAuth:doctor']);
    $routes->patch('doctor/slots/(:num)/block', 'AvailabilityController::block/$1', ['filter' => 'apiAuth:doctor']);
    $routes->patch('doctor/slots/(:num)/unblock', 'AvailabilityController::unblock/$1', ['filter' => 'apiAuth:doctor']);
});
