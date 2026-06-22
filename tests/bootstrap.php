<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'Support' . DIRECTORY_SEPARATOR . 'MockFactory.php';

CoreControllerMockFactory::boot();

if (defined('FCPATH') && is_dir(FCPATH)) {
    @chdir(FCPATH);
    register_shutdown_function(static function (): void {
        if (defined('FCPATH') && is_dir(FCPATH)) {
            @chdir(FCPATH);
        }
    });
}

require_once APPPATH . 'core' . DIRECTORY_SEPARATOR . 'MY_Controller.php';
