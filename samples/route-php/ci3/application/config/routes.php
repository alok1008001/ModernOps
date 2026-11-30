<?php

$route['default_controller'] = 'welcome';

$route['404_override'] = '';

$route['translate_uri_dashes'] = false;

$route['employees'] = 'employees/index';

$route['employees/(:num)'] = 'employees/show/$1';

$route['employees/create']['post'] = 'employees/create';

$route['employees/(:num)']['delete'] = 'employees/delete/$1';

$route['dashboard']['get'] = 'dashboard/index';
