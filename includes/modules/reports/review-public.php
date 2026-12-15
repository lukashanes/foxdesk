<?php
require_once __DIR__ . '/reviewed-work.php';
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
$copy = reviewed_decode($template);
if (!$copy) {
    if (function_exists('render_public_report_unavailable_page')) {
        render_public_report_unavailable_page();
    }
    http_response_code(404);
    echo e(t('Report not found or access denied'));
    exit;
}
$editable = false;
$lang = $template['report_language'];
?>
<!doctype html>
<html lang="<?= e($lang) ?>" dir="<?= e(get_app_direction($lang)) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($template['title']) ?> · <?= e($copy['client']) ?></title>
    <link rel="stylesheet" href="assets/css/reviewed-work.css?v=<?= filemtime(BASE_PATH . '/assets/css/reviewed-work.css') ?>">
</head>
<body class="rw-public">
    <main class="rw">
        <h1><?= e($template['title']) ?></h1>
        <?php require __DIR__ . '/review-sheet.php'; ?>
    </main>
</body>
</html>
