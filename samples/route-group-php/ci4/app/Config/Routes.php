<?php

$routes->group('api', [
    'filter' => 'auth',
], function ($routes) {

    $routes->get(
        'applications',
        'ApplicationController::index',
        ['as' => 'applications.index']
    );

    $routes->post(
        'applications',
        'ApplicationController::create',
        ['filter' => 'permission:create']
    );

    $routes->group('admin', [
        'filter' => 'admin',
    ], function ($routes) {

        $routes->get(
            'reports',
            'ReportController::index'
        );

        $routes->delete(
            'applications/(:num)',
            'ApplicationController::delete/$1',
            ['filter' => 'permission:delete']
        );
    });
});

$routes->get('health', 'HealthController::index');
