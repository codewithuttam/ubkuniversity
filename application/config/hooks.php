<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/*
| -------------------------------------------------------------------------
| Hooks
| -------------------------------------------------------------------------
| This file lets you define "hooks" to extend CI without hacking the core
| files.  Please see the user guide for info:
|
|	https://codeigniter.com/user_guide/general/hooks.html
|
*/

$hook['post_controller_constructor'] = array(
    // Route -> audience authorization (config/api_access.php). Must run first.
    array(
        'class'    => 'Api_access_gate',
        'function' => 'enforce',
        'filename' => 'Api_access_gate.php',
        'filepath' => 'hooks'
    ),
    array(
        'class'    => 'Db_switcher',
        'function' => 'initialize',
        'filename' => 'Db_switcher.php',
        'filepath' => 'hooks'
    ),
);
