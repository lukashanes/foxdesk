<?php

/** Run real entry points in a temporary app with only storage and identity substituted. */
function security_fixture_app(array $files, array $fixtures): string
{
    $root = getenv('FOXDESK_TEST_SOURCE') ?: dirname(__DIR__);
    $target = tempnam(sys_get_temp_dir(), 'foxdesk-security-');
    if ($target === false || !unlink($target) || !mkdir($target)) {
        throw new RuntimeException('Cannot create a temporary security fixture.');
    }
    register_shutdown_function(static function () use ($target): void {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($target, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $entry) {
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($target);
    });
    foreach ($files as $file) {
        if (is_file($root . '/' . $file)) {
            $fixtures[$file] = file_get_contents($root . '/' . $file);
        }
    }
    foreach ($fixtures as $file => $contents) {
        $path = $target . '/' . $file;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0700, true);
        }
        file_put_contents($path, $contents);
    }
    return $target;
}

function security_fixture_request(string $root, string ...$arguments): array
{
    $process = proc_open([PHP_BINARY, '-d', 'error_log=' . $root . '/errors.log',
        $root . '/request.php', ...$arguments],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
    if (!is_resource($process)) {
        throw new RuntimeException('Could not start the PHP request fixture.');
    }
    fclose($pipes[0]);
    $body = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    $errors = is_file($root . '/errors.log') ? file_get_contents($root . '/errors.log') : '';
    if ($status !== 0 || $stderr !== '') {
        throw new RuntimeException("The security fixture request failed (exit status $status).\n"
            . "stderr: $stderr\nPHP error log: $errors");
    }
    return [$body, $errors];
}
