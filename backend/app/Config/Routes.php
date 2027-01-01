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

});

// Doctor and staff routes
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