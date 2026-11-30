<?php

$routes->post(
    'applications',
    'Sample\Controllers\ApplicationController::create',
    ['filter' => 'auth']
);
