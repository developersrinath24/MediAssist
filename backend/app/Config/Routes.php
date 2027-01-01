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

// Protected dashboard
$routes->get('dashboard', 'DashboardController::index', [
    'filter' => 'auth',
]);