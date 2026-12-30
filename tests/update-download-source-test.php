<?php

// The update package may only come from the release downloads of the configured
// repository. No network is used: the address check is a pure function.

$root = dirname(__DIR__);
require_once $root . '/includes/update-check-functions.php';

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};

$assert(function_exists('update_download_url_is_trusted'), 'update_download_url_is_trusted() is missing.');

$repo = FOXDESK_GITHUB_REPO;
$release = "https://github.com/$repo/releases/download";

$accepted = [
    "$release/v0.3.158/foxdesk-update-0.3.158.zip",
    "$release/v1.0.0/foxdesk-update-1.0.0.ZIP",
    "https://GitHub.com/$repo/releases/download/v1.0.0/foxdesk-update-1.0.0.zip",
];
foreach ($accepted as $url) {
    $assert(update_download_url_is_trusted($url), 'Release download must be accepted: ' . $url);
}

$rejected = [
    '',
    'not a url',
    // Another repository or another kind of GitHub address.
    'https://github.com/TEST-someone/TEST-other/releases/download/v9.9.9/foxdesk-update-9.9.9.zip',
    "https://github.com/$repo-fork/releases/download/v9.9.9/foxdesk-update-9.9.9.zip",
    "https://github.com/$repo/archive/refs/heads/main.zip",
    "https://github.com/$repo/files/1/foxdesk-update.zip",
    "https://gist.github.com/$repo/releases/download/v1/foxdesk-update.zip",
    'https://objects.githubusercontent.com/TEST/foxdesk-update.zip',
    'https://raw.githubusercontent.com/TEST/TEST/main/foxdesk-update.zip',
    // The project site announces versions; it does not serve the package.
    'https://foxdesk.net/downloads/foxdesk-update-9.9.9.zip',
    'https://updates.foxdesk.net/foxdesk-update-9.9.9.zip',
    'https://foxdesk.org/foxdesk-update-9.9.9.zip',
    // Scheme, port, credentials and look-alike hosts.
    "http://github.com/$repo/releases/download/v1/foxdesk-update.zip",
    "https://github.com:8443/$repo/releases/download/v1/foxdesk-update.zip",
    "https://github.com@test.invalid/$repo/releases/download/v1/foxdesk-update.zip",
    "https://user:pass@github.com/$repo/releases/download/v1/foxdesk-update.zip",
    "https://github.com.test.invalid/$repo/releases/download/v1/foxdesk-update.zip",
    "https://test.invalid/github.com/$repo/releases/download/v1/foxdesk-update.zip",
    // Path tricks and other file types.
    "$release/v1/../../../../TEST-someone/TEST-other/releases/download/v1/foxdesk-update.zip",
    "$release/v1/%2e%2e/%2e%2e/foxdesk-update.zip",
    "$release/v1/foxdesk-update.zip/extra",
    "$release/v1/foxdesk-update.php",
    "$release/v1/foxdesk-update.zip?redirect=https://test.invalid/x.zip",
    "$release/v1/foxdesk-update.zip#fragment",
    "$release/v1/foxdesk update.zip",
    "$release//foxdesk-update.zip",
];
foreach ($rejected as $url) {
    $assert(!update_download_url_is_trusted($url), 'Address must be refused: ' . $url);
}

// The download itself must go through the check before any request is made.
$source = (string) file_get_contents($root . '/includes/update-check-functions.php');
$start = strpos($source, 'function download_remote_update(');
$assert($start !== false, 'download_remote_update() not found.');
$body = substr($source, $start, 1500);
$check = strpos($body, 'update_download_url_is_trusted($url)');
$open = strpos($body, 'fopen($url');
$assert($check !== false, 'download_remote_update() must call update_download_url_is_trusted().');
$assert($open === false || $check < $open, 'The address check must run before the download starts.');
$assert(download_remote_update('https://github.com/TEST-someone/TEST-other/releases/download/v9/x.zip') === false,
    'download_remote_update() must refuse another repository without downloading.');

echo "Update download source OK\n";
