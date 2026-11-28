<?php

// auto_prepend_file for the PHP CLI and the disposable HTTP test server.
if (!function_exists('xdebug_start_code_coverage') || !in_array('coverage', xdebug_info('mode'), true)) {
    throw new RuntimeException('Load Xdebug with coverage mode enabled.');
}

$coverageDirectory = getenv('FOXDESK_COVERAGE_DIR');
$coverageRoot = realpath(getenv('FOXDESK_COVERAGE_ROOT') ?: dirname(__DIR__, 2));
if (!$coverageDirectory || !is_dir($coverageDirectory) || $coverageRoot === false) {
    throw new RuntimeException('Set FOXDESK_COVERAGE_DIR to an existing snapshot directory.');
}

xdebug_set_filter(XDEBUG_FILTER_CODE_COVERAGE, XDEBUG_PATH_INCLUDE, [$coverageRoot . DIRECTORY_SEPARATOR]);
xdebug_start_code_coverage(XDEBUG_CC_UNUSED | XDEBUG_CC_DEAD_CODE);
register_shutdown_function(static function () use ($coverageRoot, $coverageDirectory): void {
    $snapshot = [];
    foreach (xdebug_get_code_coverage() as $file => $lines) {
        $relative = str_replace('\\', '/', substr($file, strlen($coverageRoot) + 1));
        if (str_starts_with($relative, 'tests/')) {
            continue;
        }
        $snapshot[$relative] = $lines;
    }
    $file = $coverageDirectory . '/coverage-' . bin2hex(random_bytes(8)) . '.json';
    if (file_put_contents($file, json_encode($snapshot, JSON_THROW_ON_ERROR)) === false) {
        throw new RuntimeException('Could not write the coverage snapshot.');
    }
});
