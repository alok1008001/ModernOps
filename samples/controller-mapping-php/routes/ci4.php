<?php

$routes->get('applications', 'ApplicationController::index');

$routes->get('applications/(:num)', 'ApplicationController::show/$1');

$routes->post('applications', 'ApplicationController::create');

$routes->delete('applications/(:num)', 'ApplicationController::delete');
