<?php
// Included only from the admin-only report history route.
require_once __DIR__ . '/reviewed-work.php';
if (!is_admin()) {
    http_response_code(403);
    exit;
}
header('Cache-Control: private, no-store');
$reviewRoute = ['section' => 'reports-list', 'review' => 1];
$clients = array_column(get_organizations(), 'name', 'id');
$nameCounts = array_count_values($clients);
$posted = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($posted) {
    require_csrf_token();
}
$input = $posted ? $_POST : $_GET;
$client = (int) ($input['client'] ?? (count($clients) === 1 ? array_key_first($clients) : 0));
$month = (string) ($input['month'] ?? date('Y-m'));
try {
    [$from, $to] = reviewed_month($month);
} catch (InvalidArgumentException $e) {
    redirect('admin', $reviewRoute);
}
$savedId = (int) ($input['saved'] ?? 0);
$share = null;
$warning = '';
$selection = 'all';
$copy = null;
$skipped = 0;
$omitted = [];
if ($savedId > 0) {
    $template = get_report_template($savedId);
    if (!$template || !($copy = reviewed_decode($template)) || !($share = reviewed_active_share($template))) {
        redirect('admin', ['section' => 'reports-list']);
    }
    $client = (int) $template['organization_id'];
    $month = substr($copy['from'], 0, 7);
    if ($posted && ($_POST['action'] ?? '') === 'revoke') {
        if (!revoke_report_template_shares($savedId)) {
            flash(t('Error'), 'error');
            redirect('admin', $reviewRoute + ['saved' => $savedId]);
        }
        redirect('admin', $reviewRoute + ['client' => $client, 'month' => $month]);
    }
    $link = rtrim(APP_URL, '/') . '/index.php?page=report-public&token=' . rawurlencode($share['token']);
    $autoCopy = ($_SESSION['copy_reviewed_link'] ?? null) === $savedId;
    unset($_SESSION['copy_reviewed_link']);
} elseif (isset($clients[$client])) {
    $entries = reviewed_entries($client, $from, $to);
    $rows = reviewed_rows($entries, $omitted);
    $skipped = count($entries) - count($rows);
    $copy = ['version' => 1, 'client' => $clients[$client], 'lang' => get_app_language(),
        'from' => $from, 'to' => $to, 'rows' => $rows];
    $_SESSION['review_secret'] ??= bin2hex(random_bytes(32));
    $workspace = function_exists('current_tenant_id') ? current_tenant_id() : 0;
    $version = json_encode([$workspace, current_user()['id'], $client, $copy], JSON_THROW_ON_ERROR);
    $digest = hash_hmac('sha256', $version, $_SESSION['review_secret']);
    if ($posted) {
        if (!$rows || !hash_equals($digest, (string) ($_POST['digest'] ?? ''))) {
            $warning = t('review.changed');
        } else {
            try {
                $selected = reviewed_selection($rows, (string) ($_POST['selection'] ?? ''));
                // Preserve manual exclusions on retry if the link could not be saved.
                $selection = (string) $_POST['selection'];
                $id = reviewed_publish($client, array_replace($copy, ['rows' => $selected]));
                $_SESSION['copy_reviewed_link'] = $id;
                redirect('admin', $reviewRoute + ['saved' => $id]);
            } catch (Throwable $e) {
                error_log('Client report creation failed: ' . get_class($e));
                $warning = t('Failed to create share link.');
            }
        }
    }
}
$page_title = t('Client Reports');
$editable = !$share && !empty($copy['rows']);
$advanced = ['section' => 'report-builder', 'date_from' => $from, 'date_to' => $to];
if (isset($clients[$client])) {
    $advanced['organization_id'] = $client;
}
require BASE_PATH . '/includes/header.php';
?>
<link rel="stylesheet" href="assets/css/reviewed-work.css?v=<?= filemtime(BASE_PATH . '/assets/css/reviewed-work.css') ?>">
<div class="rw" data-review>
    <div class="rw-bar">
        <h1 class="page-header-title"><?= e($page_title) ?></h1>
        <a href="<?= e(url('admin', ['section' => 'reports-list'])) ?>"><?= e(t('Report history')) ?></a>
    </div>
    <?php if (!$share): ?>
        <form class="rw-filters" method="get" action="index.php" data-review-filters>
            <input type="hidden" name="page" value="admin">
            <input type="hidden" name="section" value="reports-list">
            <input type="hidden" name="review" value="1">
            <label><?= e(t('Client')) ?>
                <select required name="client" class="form-select">
                    <option value=""><?= e(t('review.choose')) ?></option>
                    <?php foreach ($clients as $id => $name): ?>
                        <option value="<?= (int) $id ?>" <?= $client === (int) $id ? 'selected' : '' ?>><?= e(bidi_isolate($name . ($nameCounts[$name] > 1 ? ' · #' . (int) $id : ''))) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label><?= e(t('Month')) ?>
                <input required name="month" type="month" pattern="[0-9]{4}-[0-9]{2}" class="form-input" value="<?= e($month) ?>">
            </label>
            <noscript><button class="btn btn-primary"><?= e(t('Apply')) ?></button></noscript>
        </form>
        <?php if ($warning): ?><p role="alert" class="rw-warn"><?= e($warning) ?></p><?php endif; ?>
        <?php if ($copy): ?>
            <div class="rw-info">
                <span><?= e(t('review.scope')) ?></span>
                <?php if ($skipped): ?>
                    <details>
                        <summary><?= e(t('review.omitted')) ?> (<?= $skipped ?>)</summary>
                        <?php foreach ($omitted as $reason => $count): ?>
                            <div><?= e($reason === '0 min' ? $reason : t($reason)) ?> (<?= $count ?>)</div>
                        <?php endforeach; ?>
                        <a href="<?= e(url('admin', ['section' => 'reports', 'tab' => 'time', 'organizations[]' => $client, 'time_range' => 'custom', 'from_date' => $from, 'to_date' => $to])) ?>"><?= e(t('Time entries')) ?></a>
                    </details>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <?php if ($editable): ?>
            <form method="post" data-review-publish>
                <?= csrf_field() ?>
                <input type="hidden" name="client" value="<?= $client ?>">
                <input type="hidden" name="month" value="<?= e($month) ?>">
                <input type="hidden" name="digest" value="<?= e($digest) ?>">
                <input type="hidden" name="selection" value="<?= e($selection) ?>">
                <?php require __DIR__ . '/review-sheet.php'; ?>
        <?php elseif ($copy): ?>
            <p class="rw-empty"><?= e(t('review.empty')) ?></p>
        <?php endif; ?>
        <div class="rw-bar rw-actions">
            <?php if ($editable): ?>
                <button type="button" class="rw-quiet" data-review-edit hidden data-done="<?= e(t('Done')) ?>"><?= e(t('review.select')) ?></button>
            <?php endif; ?>
            <div class="rw-foot">
                <a href="<?= e(url('admin', ['section' => 'reports', 'tab' => 'time'])) ?>"><?= e(t('Time entries')) ?></a>
                <a href="<?= e(url('admin', $advanced)) ?>"><?= e(t('Advanced')) ?></a>
            </div>
            <?php if ($editable): ?>
                <button class="btn btn-primary" type="submit"><?= get_icon('link', 'w-4 h-4') ?><?= e(t('review.share')) ?></button>
            <?php endif; ?>
        </div>
        <?php if ($editable): ?>
            </form>
        <?php endif; ?>
    <?php else: ?>
        <div class="rw-ready">
            <label for="rw-url"><?= e(t('Share link')) ?></label>
            <?php if ($share['expires_at']): ?><span><?= e(t('Expires')) ?> · <?= e(date('d.m.Y', strtotime($share['expires_at']))) ?></span><?php endif; ?>
            <input id="rw-url" class="form-input" readonly value="<?= e($link) ?>">
            <button type="button" class="btn btn-primary" hidden data-review-copy data-auto="<?= (int) $autoCopy ?>" data-success="<?= e(t('Copied!')) ?>" data-failure="<?= e(t('review.manual')) ?>"><?= e(t('review.copy')) ?></button>
            <span role="status"></span>
        </div>
        <?php require __DIR__ . '/review-sheet.php'; ?>
        <div class="rw-bar rw-actions">
            <a href="<?= e(url('admin', $reviewRoute + ['client' => $client, 'month' => $month])) ?>"><?= e(t('Back')) ?></a>
            <a href="<?= e($link) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('Share link')) ?></a>
            <form method="post" data-review-revoke data-confirm="<?= e(t('review.revoke')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="revoke">
                <input type="hidden" name="saved" value="<?= $savedId ?>">
                <button class="rw-quiet" type="submit"><?= e(t('Revoke')) ?></button>
            </form>
        </div>
    <?php endif; ?>
</div>
<script src="assets/js/reviewed-work.js?v=<?= filemtime(BASE_PATH . '/assets/js/reviewed-work.js') ?>"></script>
<?php require BASE_PATH . '/includes/footer.php'; ?>
