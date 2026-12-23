<?php

/** Record the source of a PHP failure without its message, trace or arguments. */
function foxdesk_log_runtime_error(int $severity, string $file, int $line): void
{
    error_log(sprintf('FoxDesk PHP error %d at %s:%d', $severity, basename($file), $line));
}

function foxdesk_register_runtime_error_log(): void
{
    ini_set('display_errors', '0');
    ini_set('log_errors', '0');
    ini_set('zend.exception_ignore_args', '1');
    set_exception_handler(static function (Throwable $error): void {
        foxdesk_log_runtime_error(E_ERROR, $error->getFile(), $error->getLine());
        http_response_code(500);
    });
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        if (error_reporting() & $severity) {
            foxdesk_log_runtime_error($severity, $file, $line);
        }
        return true;
    });
    register_shutdown_function(static function (): void {
        $error = error_get_last();
        if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
            foxdesk_log_runtime_error($error['type'], $error['file'], $error['line']);
        }
    });
}
