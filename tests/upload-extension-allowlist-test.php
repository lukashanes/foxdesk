<?php
/**
 * An uploaded file is opened later on somebody else's computer, where the
 * extension decides what happens. Plain text named .js, .vbs or .hta used to
 * be accepted, and so did a name with a trailing dot that Windows drops.
 */

define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/functions.php';
require_once BASE_PATH . '/includes/upload-functions.php';
require_once BASE_PATH . '/includes/email-ingest-functions.php';

$failures = 0;
$check = static function (bool $ok, string $message) use (&$failures): void {
    if (!$ok) {
        $failures++;
        echo 'FAIL ' . $message . PHP_EOL;
    }
};
$accepts = static function (string $name, string $mime): bool {
    $clean = upload_clean_original_name($name);
    return upload_extension_matches_type(pathinfo($clean, PATHINFO_EXTENSION), $mime);
};

$docx = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
$xlsx = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
foreach ([
    ['foto.jpg', 'image/jpeg'], ['foto.JPEG', 'image/jpeg'], ['foto.jfif', 'image/jpeg'], ['foto.png', 'image/jpeg'],
    ['snímek 1.png', 'image/png'], ['a.gif', 'image/gif'], ['a.webp', 'image/webp'], ['favicon.ico', 'image/png'],
    ['favicon.ico', 'image/vnd.microsoft.icon'], ['logo.svg', 'image/svg+xml'], ['faktura.pdf', 'application/pdf'],
    ['smlouva.doc', 'application/msword'], ['ceny.xls', 'application/vnd.ms-excel'], ['a.docx', $docx], ['a.xlsx', $xlsx],
    ['a.docx', 'application/zip'], ['a.xlsx', 'application/zip'], ['a.zip', 'application/zip'],
    ['a.rar', 'application/x-rar-compressed'], ['a.txt', 'text/plain'], ['a.log', 'text/plain'], ['a.md', 'text/plain'],
    ['a.csv', 'text/plain'], ['screenshot', 'image/png'], ['v1.2.final.pdf', 'application/pdf'],
] as [$name, $mime]) {
    $check($accepts($name, $mime), "{$name} as {$mime} is accepted");
}

foreach (['js', 'jse', 'vbs', 'vbe', 'wsf', 'ps1', 'hta', 'lnk', 'url', 'reg', 'scr', 'jar', 'iso', 'bat', 'cmd', 'html', 'htm', 'svg', 'php', 'php7', 'pht', 'xlsm', 'docm', 'pdf'] as $ext) {
    foreach (["a.{$ext}", 'a.' . strtoupper($ext), "a.{$ext}.", "a.{$ext} ", "a.{$ext}. .", "a.txt.{$ext}", "a.{$ext}\x00", "../../a.{$ext}", "..\\a.{$ext}"] as $name) {
        $check(!$accepts($name, 'text/plain'), json_encode($name) . ' as plain text is refused');
    }
}
foreach (['html', 'svg', 'js', 'php', 'php7', 'pdf', 'zip'] as $ext) {
    $check(!$accepts("a.{$ext}", 'image/png'), "An image named .{$ext} is refused");
}
$check(!$accepts('a.docm', 'application/zip') && !$accepts('a.jar', 'application/zip'), 'A ZIP container named .docm or .jar is refused');
$check(!$accepts(str_repeat('a', 252) . '.js.txt', 'text/plain'), 'Shortening a long name cannot reveal a refused extension');
$check(!$accepts('a.bin', 'application/octet-stream'), 'An unknown type is refused');
$check(upload_clean_original_name(' .. ') === 'attachment', 'An empty name gets a default');
$check(upload_clean_original_name('Příloha č. 1.pdf') === 'Příloha č. 1.pdf', 'Diacritics stay in the name');

$source = (string) file_get_contents(BASE_PATH . '/includes/upload-functions.php');
$body = substr($source, (int) strpos($source, 'function upload_file('));
$check(strpos($body, 'upload_extension_matches_type(') < strpos($body, 'move_uploaded_file('), 'The check runs before the file is saved');

foreach (['js', 'vbs', 'ps1', 'hta', 'lnk', 'scr', 'exe', 'msi', 'jar'] as $ext) {
    $check(in_array($ext, email_ingest_executable_extensions(), true), "E-mail attachments refuse .{$ext}");
}
foreach (['pdf', 'docx', 'xlsx', 'png', 'zip', 'txt', 'html', 'eml'] as $ext) {
    $check(!in_array($ext, email_ingest_executable_extensions(), true), "E-mail attachments keep .{$ext}");
}
putenv('IMAP_DENY_EXTENSIONS=html, JS');
$settings_available = true;
try {
    $deny = email_ingest_config()['deny_extensions'];
} catch (Throwable $e) {
    $settings_available = false;
}
if ($settings_available) {
    $check(in_array('html', $deny, true) && in_array('exe', $deny, true), 'A custom deny list adds to the executable types');
}
putenv('IMAP_DENY_EXTENSIONS');

if ($failures > 0) {
    exit(1);
}
echo 'Upload extension allowlist OK' . ($settings_available ? '' : ' (custom deny list not checked: no settings)') . PHP_EOL;
