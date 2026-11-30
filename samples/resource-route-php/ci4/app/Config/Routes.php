<?php

$routes->resource('applications', [
    'controller' => 'ApplicationController',
    'filter' => 'auth',
    'placeholder' => '(:num)',
]);

$routes->resource('reports', [
    'controller' => 'ReportController',
    'only' => ['index', 'show'],
]);
