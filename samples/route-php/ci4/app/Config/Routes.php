<?php

$routes->get('applications', 'ApplicationController::index');

$routes->post('applications/create', 'ApplicationController::create');

$routes->get('applications/(:num)', 'ApplicationController::show/$1');

$routes->delete('applications/(:num)', 'ApplicationController::delete');

$routes->get('reports/(:segment)', 'ReportController::show');
