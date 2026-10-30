<?php

declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

if (!function_exists('write_log_file')) {
    /**
     * Write custom log data to a log file.
     *
     * @param string $fileName Log file name (without extension), e.g. 'payment_log'
     * @param array  $data     Data to log (associative or indexed array)
     * @param string $level    Log level tag (INFO, ERROR, DEBUG, etc.)
     *
     * @return bool
     */
    function writeLogFile(string $fileName = 'app_log', array $data = [], string $level = 'INFO'): bool
    {
        $logDirectory = config_item('log_path') . 'custom' . DIRECTORY_SEPARATOR;

        if (!is_dir($logDirectory)) {
            mkdir($logDirectory, 0775, true);
        }

        $logPath = $logDirectory . $fileName . '-' . date('Y-m-d') . '.log';

        $timestamp  = date('Y-m-d H:i:s');
        $dataString = print_r($data, true);

        $entry  = str_repeat('-', 40) . PHP_EOL;
        $entry .= "[{$timestamp}] [{$level}]" . PHP_EOL;
        $entry .= $dataString . PHP_EOL;

        $filePointer = fopen($logPath, 'a');

        if ($filePointer === false) {
            return false;
        }

        flock($filePointer, LOCK_EX);
        fwrite($filePointer, $entry);
        flock($filePointer, LOCK_UN);
        fclose($filePointer);

        return true;
    }
}
