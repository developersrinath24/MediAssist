<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');

// Patient registration
$routes->get('register', 'AuthController::register');
$routes->post('register', 'AuthController::store');

// AJAX email availability
$routes->post('check-email', 'AuthController::checkEmail');