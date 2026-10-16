<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Append-only security event log: application/logs/security-YYYY-MM-DD.log,
 * one JSON object per line. Never pass raw tokens, passwords or secrets in
 * $context - only identifiers (user id, role, branch, route, reason).
 */
class SecurityLog
{
    public static function write(string $event, array $context = array()): void
    {
        // REMOTE_ADDR directly: CI's ip_address() raises a PHP 8.2
        // deprecation notice, and proxy headers are client-controlled anyway.
        $record = array_merge(array(
            'time'   => date('c'),
            'event'  => $event,
            'ip'     => $_SERVER['REMOTE_ADDR'] ?? null,
            'method' => $_SERVER['REQUEST_METHOD'] ?? null,
            'uri'    => isset($_SERVER['REQUEST_URI']) ? strtok((string) $_SERVER['REQUEST_URI'], '?') : null,
        ), $context);

        $line = json_encode($record, JSON_UNESCAPED_SLASHES) . PHP_EOL;
        $dir = APPPATH . 'logs' . DIRECTORY_SEPARATOR;
        if (!is_dir($dir) || @file_put_contents($dir . 'security-' . date('Y-m-d') . '.log', $line, FILE_APPEND | LOCK_EX) === false) {
            if (function_exists('log_message')) {
                log_message('error', 'SECURITY ' . $line);
            }
        }
    }
}
