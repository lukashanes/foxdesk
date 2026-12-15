<?php
/**
 * Client Reports Management
 * List, manage, and share professional time reports
 */

if (!is_admin()) {
    header('Location: index.php');
    exit;
}

$current_user = current_user();
$page_title = t('Client Reports');

if (($_GET['review'] ?? '') === '1') {
    require BASE_PATH . '/includes/modules/reports/review-page.php';
    return;
}

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_token();

    $action = $_POST['action'] ?? '';
    $report_id = (int) ($_POST['report_id'] ?? 0);

    if ($action === 'delete' && $report_id > 0) {
        if (delete_report_template($report_id)) {
            flash(t('Report deleted successfully.'), 'success');
        } else {
            flash(t('Failed to delete report.'), 'error');
        }
    } elseif ($action === 'archive' && $report_id > 0) {
        if (update_report_template($report_id, ['is_archived' => 1])) {
            flash(t('Report archived successfully.'), 'success');
        } else {
            flash(t('Failed to archive report.'), 'error');
        }
    } elseif ($action === 'duplicate' && $report_id > 0) {
        $source = get_report_template($report_id);
        if ($source) {
            // Calculate date increment: shift period forward by its own length
            $from_dt = new DateTime($source['date_from']);
            $to_dt = new DateTime($source['date_to']);
            $interval = $from_dt->diff($to_dt);
            $new_from = clone $to_dt;
            $new_from->modify('+1 day');
            $new_to = clone $new_from;
            $new_to->add($interval);

            $dup_data = [
                'organization_id' => $source['organization_id'],
                'created_by_user_id' => $current_user['id'],
                'title' => $source['title'],
                'report_language' => $source['report_language'],
                'date_from' => $new_from->format('Y-m-d'),
                'date_to' => $new_to->format('Y-m-d'),
                'executive_summary' => $source['executive_summary'] ?? '',
                'show_financials' => $source['show_financials'] ?? 1,
                'show_team_attribution' => $source['show_team_attribution'] ?? 1,
                'show_cost_breakdown' => $source['show_cost_breakdown'] ?? 0,
                'custom_billable_rate' => $source['custom_billable_rate'] ?? null,
                'group_by' => $source['group_by'] ?? 'none',
                'rounding_minutes' => $source['rounding_minutes'] ?? 15,
                'theme_color' => $source['theme_color'] ?? null,
                'hide_branding' => $source['hide_branding'] ?? 0,
                'is_draft' => 1,
            ];

            $new_id = create_report_template($dup_data);
            if ($new_id) {
                flash(t('Report duplicated as draft with next period dates.'), 'success');
            } else {
                flash(t('Failed to duplicate report.'), 'error');
            }
        }
    } elseif ($action === 'create_share' && $report_id > 0) {
        // Public links are created only on an explicit request, never by viewing the list.
        $template = get_report_template($report_id);
        if ($template && empty($template['is_draft'])) {
            $share_token = create_report_template_share($report_id, (int) $template['organization_id'], isset($template['reviewed_work']) ? 90 : null);
            flash($share_token ? t('Saved') : t('Failed to create share link.'), $share_token ? 'success' : 'error');
        }
    } elseif ($action === 'publish' && $report_id > 0) {
        if (update_report_template($report_id, ['is_draft' => 0])) {
            $template = get_report_template($report_id);
            $share_token = create_report_template_share($report_id, $template['organization_id']);
            flash(t('Report published successfully!'), 'success');
        } else {
            flash(t('Failed to publish report.'), 'error');
        }
    } elseif ($action === 'set_expiration' && $report_id > 0) {
        $expires_at = trim($_POST['expires_at'] ?? '');
        $update_data = [];

        if ($expires_at === '') {
            // Remove expiration
            $update_data['expires_at'] = null;
        } else {
            // Set expiration
            $timestamp = strtotime($expires_at);
            if ($timestamp === false || $timestamp <= time()) {
                flash(t('Expiration must be in the future.'), 'error');
            } else {
                $update_data['expires_at'] = date('Y-m-d H:i:s', $timestamp);
            }
        }

        if (!empty($update_data)) {
            if (update_report_template($report_id, $update_data)) {
                flash($expires_at === '' ? t('Expiration removed.') : t('Expiration date set successfully.'), 'success');
            } else {
                flash(t('Failed to update expiration.'), 'error');
            }
        }
    }

    redirect('admin', ['section' => 'reports-list']);
}

// Report history: filtered, paged and read-only.
require_once BASE_PATH . '/includes/modules/work/time-ledger.php';
require_once BASE_PATH . '/includes/modules/reports/report-history.php';
$history = report_history_model($_GET);
$reports = $history['rows'];
$history_link = static function (array $changes): string {
    $params = $_GET;
    unset($params['page']);
    return url('admin', array_merge($params, ['section' => 'reports-list'], $changes));
};

include BASE_PATH . '/includes/header.php';
?>

<div class="admin-legacy-page">
    <section class="admin-hero">
        <div>
            <p class="admin-eyebrow"><?php echo e(t('Reports')); ?></p>
            <h1 class="page-header-title"><?php echo e(t('Client Reports')); ?></h1>
        </div>
        <div class="admin-hero-actions">
            <a href="<?php echo url('admin', ['section' => 'reports-list', 'review' => 1]); ?>" class="btn btn-primary btn-sm">
                <?php echo get_icon('plus', 'w-3.5 h-3.5'); ?><?php echo e(t('Create report')); ?>
            </a>
        </div>
    </section>

    <form method="get" class="card agenda-toolbar" data-report-history-filters>
        <input type="hidden" name="page" value="admin"><input type="hidden" name="section" value="reports-list">
        <label><?php echo e(t('Search')); ?><input type="search" name="search" class="form-input" value="<?php echo e($history['search']); ?>"></label>
        <label><?php echo e(t('Client')); ?><select name="client" class="form-select"><option value="0"><?php echo e(t('All')); ?></option><?php foreach (get_organizations(true) as $client): ?><option value="<?php echo (int) $client['id']; ?>" <?php echo (int) $client['id'] === $history['client'] ? 'selected' : ''; ?>><?php echo e($client['name']); ?></option><?php endforeach; ?></select></label>
        <label><?php echo e(t('Status')); ?><select name="draft" class="form-select"><option value=""><?php echo e(t('All')); ?></option><option value="1" <?php echo ($_GET['draft'] ?? '') === '1' ? 'selected' : ''; ?>><?php echo e(t('Draft')); ?></option><option value="0" <?php echo ($_GET['draft'] ?? '') === '0' ? 'selected' : ''; ?>><?php echo e(t('Published')); ?></option></select></label>
        <button class="btn btn-secondary" type="submit"><?php echo e(t('Apply')); ?></button>
    </form>
    <!-- Reports List -->
    <?php if (empty($reports)): ?>
        <div class="card card-body p-12 text-center">
            <div class="mb-4 text-theme-muted"><?php echo get_icon('file', 'w-16 h-16 mx-auto'); ?></div>
            <h3 class="text-lg font-semibold mb-2 text-theme-primary"><?php echo e(t('No Reports Yet')); ?>
            </h3>
            <p class="mb-2 text-theme-muted">
                <?php echo e(t('Get started by creating your first client report')); ?>
            </p>
            <a href="<?php echo url('admin', ['section' => 'reports-list', 'review' => 1]); ?>" class="btn btn-primary">
                <?php echo get_icon('plus', 'w-4 h-4 mr-2 inline-block'); ?>     <?php echo e(t('Create First Report')); ?>
            </a>
        </div>
    <?php else: ?>
        <div class="admin-list-card admin-table">
            <table class="w-full">
                <thead style="background: var(--surface-secondary); border-color: var(--border-light);" class="border-b">
                    <tr>
                        <th class="px-6 py-3 text-left th-label">
                            <?php echo e(t('Report')); ?>
                        </th>
                        <th class="px-6 py-3 text-left th-label">
                            <?php echo e(t('Client')); ?>
                        </th>
                        <th class="px-6 py-3 text-left th-label">
                            <?php echo e(t('Period')); ?>
                        </th>
                        <th class="px-6 py-3 text-left th-label">
                            <?php echo e(t('Status')); ?>
                        </th>
                        <th class="px-6 py-3 text-left th-label"><?php echo e(t('Time')); ?></th>
                        <th class="px-6 py-3 text-left th-label">
                            <?php echo e(t('Created')); ?>
                        </th>
                        <th class="px-6 py-3 text-right th-label">
                            <?php echo e(t('Actions')); ?>
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y border-theme-light">
                    <?php foreach ($reports as $report): ?>
                        <tr class="tr-hover">
                            <td class="px-6 py-4">
                                <div class="font-medium text-theme-primary"><?php echo e($report['title']); ?>
                                </div>
                                <div class="text-xs text-theme-muted">
                                    <?php echo get_icon('globe', 'w-3 h-3 mr-1 inline-block'); ?>
                                    <?php echo e(strtoupper($report['report_language'])); ?>
                                </div>
                            </td>
                            <td class="px-6 py-4 text-sm text-theme-secondary">
                                <?php echo e($report['organization_name']); ?>
                            </td>
                            <td class="px-6 py-4 text-sm text-theme-secondary">
                                <?php echo date('M j', strtotime($report['date_from'])); ?> -
                                <?php echo date('M j, Y', strtotime($report['date_to'])); ?>
                            </td>
                            <td class="px-6 py-4">
                                <?php if ($report['is_draft']): ?>
                                    <span class="badge-inline bg-yellow-100 text-yellow-800">
                                        <?php echo get_icon('edit', 'w-3 h-3 mr-1 inline-block'); ?>             <?php echo e(t('Draft')); ?>
                                    </span>
                                <?php else: ?>
                                    <span class="badge-inline bg-green-100 text-green-800">
                                        <?php echo get_icon('check', 'w-3 h-3 mr-1 inline-block'); ?>
                                        <?php echo e(t('Published')); ?>
                                    </span>
                                <?php endif; ?>
                                <?php if (!empty($report['expires_at'])): ?>
                                    <?php
                                    $expires_timestamp = strtotime($report['expires_at']);
                                    $is_expired = $expires_timestamp < time();
                                    ?>
                                    <div class="mt-1">
                                        <span
                                            class="badge-inline <?php echo $is_expired ? 'bg-red-100 text-red-800' : 'bg-orange-100 text-orange-800'; ?>">
                                            <?php echo get_icon('clock', 'w-3 h-3 mr-1 inline-block'); ?>
                                            <?php echo $is_expired ? e(t('Expired')) : e(t('Expires')) . ' ' . format_date($report['expires_at'], 'M j'); ?>
                                        </span>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap" title="<?php echo e(t('Saved')); ?>"><?php echo $report['saved_minutes'] !== null ? e(format_duration_minutes((int) $report['saved_minutes'])) : '—'; ?></td>
                            <td class="px-6 py-4 text-sm text-theme-secondary">
                                <?php echo date('M j, Y', strtotime($report['created_at'])); ?>
                                <div class="text-xs text-theme-muted">
                                    <?php echo e(t('by')); ?>
                                    <?php echo e($report['first_name'] . ' ' . $report['last_name']); ?>
                                </div>
                            </td>
                            <td class="px-6 py-4 text-right">
                                <div class="flex items-center justify-end gap-2">
                                    <?php if (!$report['is_draft'] && !empty($report['share_token'])): ?>
                                        <!-- View Public Report -->
                                        <?php $report_share_url = APP_URL . '/index.php?page=report-public&token=' . rawurlencode((string) ($report['share_token'] ?? '')); ?>
                                        <a href="<?php echo e($report_share_url); ?>" target="_blank"
                                            class="text-blue-600 hover:text-blue-800 text-sm font-medium">
                                            <?php echo get_icon('external-link', 'w-3.5 h-3.5 mr-1 inline-block'); ?>
                                            <?php echo e(t('View')); ?>
                                        </a>

                                        <!-- Copy Share Link -->
                                        <button
                                            onclick="copyShareLink('<?php echo e($report_share_url); ?>', this)"
                                            class="text-green-600 hover:text-green-800 text-sm font-medium inline-flex items-center">
                                            <?php echo get_icon('link', 'w-3.5 h-3.5 mr-1 inline-block'); ?>
                                            <?php echo e(t('Share')); ?>
                                        </button>

                                        <!-- Download PDF -->
                                        <button
                                            onclick="downloadPDF('<?php echo e($report_share_url); ?>')"
                                            class="text-purple-600 hover:text-purple-800 text-sm font-medium inline-flex items-center">
                                            <?php echo get_icon('file-pdf', 'w-3.5 h-3.5 mr-1 inline-block'); ?>
                                            <?php echo e(t('PDF')); ?>
                                        </button>

                                        <!-- Set Expiration -->
                                        <?php
                                        $exp_val = '';
                                        if (!empty($report['expires_at']) && strpos($report['expires_at'], '0000-00-00') === false) {
                                            $ts = strtotime($report['expires_at']);
                                            if ($ts) {
                                                $exp_val = date('Y-m-d\TH:i', $ts);
                                            }
                                        }
                                        ?>
                                        <button
                                            onclick="openExpirationModal(<?php echo (int) $report['id']; ?>, '<?php echo $exp_val; ?>')"
                                            class="text-orange-600 hover:text-orange-800 text-sm font-medium inline-flex items-center">
                                            <?php echo get_icon('clock', 'w-3.5 h-3.5 mr-1 inline-block'); ?>
                                            <?php echo e(t('Expiration')); ?>
                                        </button>
                                    <?php elseif (!$report['is_draft']): ?>
                                        <!-- Published without a public link: create one explicitly -->
                                        <form method="post" class="inline">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="create_share">
                                            <input type="hidden" name="report_id" value="<?php echo (int) $report['id']; ?>">
                                            <button type="submit" class="text-blue-600 hover:text-blue-800 text-sm font-medium">
                                                <?php echo get_icon('link', 'w-3.5 h-3.5 mr-1 inline-block'); ?>
                                                <?php echo e(t('Create share link')); ?>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <!-- Publish Draft -->
                                        <form method="POST" class="inline">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="publish">
                                            <input type="hidden" name="report_id" value="<?php echo $report['id']; ?>">
                                            <button type="submit" class="text-green-600 hover:text-green-800 text-sm font-medium">
                                                <?php echo get_icon('send', 'w-3.5 h-3.5 mr-1 inline-block'); ?>
                                                <?php echo e(t('Publish')); ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if (isset($report['reviewed_work'])): ?>
                                        <?php if (!empty($report['share_token'])): ?>
                                            <a class="text-blue-600 text-sm font-medium" href="<?= e(url('admin', ['section' => 'reports-list', 'review' => 1, 'saved' => (int) $report['id']])) ?>"><?= e(t('Share link')) ?></a>
                                        <?php endif; ?>
                                    <?php else: ?>
                                    <!-- Edit -->
                                    <a href="<?php echo url('admin', ['section' => 'report-builder', 'edit' => $report['id']]); ?>"
                                        class="text-blue-600 hover:text-blue-800 text-sm font-medium inline-flex items-center">
                                        <?php echo get_icon('edit', 'w-3.5 h-3.5 mr-1 inline-block'); ?>
                                        <?php echo e(t('Edit')); ?>
                                    </a>

                                    <!-- Duplicate (next period) -->
                                    <form method="POST" class="inline">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="duplicate">
                                        <input type="hidden" name="report_id" value="<?php echo $report['id']; ?>">
                                        <button type="submit" class="text-indigo-600 hover:text-indigo-800 text-sm font-medium"
                                            title="<?php echo e(t('Duplicate with next period dates')); ?>">
                                            <?php echo get_icon('copy', 'w-3.5 h-3.5 mr-1 inline-block'); ?>
                                            <?php echo e(t('Duplicate')); ?>
                                        </button>
                                    </form>

                                    <?php endif; ?>
                                    <!-- Delete -->
                                    <form method="POST" class="inline"
                                        onsubmit="return confirm('<?php echo e(t('Are you sure you want to delete this report?')); ?>');">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="report_id" value="<?php echo $report['id']; ?>">
                                        <button type="submit" class="text-red-600 hover:text-red-800 text-sm font-medium">
                                            <?php echo get_icon('trash', 'w-3.5 h-3.5 mr-1 inline-block'); ?>
                                            <?php echo e(t('Delete')); ?>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <?php if ((int) $history['paging']['count'] > 10): ?>
    <nav class="registry-pagination" aria-label="<?php echo e(t('Report history')); ?>">
        <span><?php echo (int) $history['paging']['page'] . ' / ' . (int) $history['paging']['pages'] . ' · ' . (int) $history['paging']['count']; ?></span>
        <?php foreach (['10', '20', '50', 'all'] as $size): ?><a class="btn btn-secondary btn-sm" href="<?php echo e($history_link(['page_size' => $size, 'p' => 1])); ?>" <?php echo $history['paging']['size'] === $size ? 'aria-current="page"' : ''; ?>><?php echo $size === 'all' ? e(t('All')) : $size; ?></a><?php endforeach; ?>
        <a class="btn btn-secondary btn-sm" href="<?php echo e($history_link(['p' => max(1, $history['paging']['page'] - 1)])); ?>" <?php echo $history['paging']['page'] <= 1 ? 'aria-disabled="true" tabindex="-1"' : ''; ?>><?php echo e(t('Previous')); ?></a>
        <a class="btn btn-secondary btn-sm" href="<?php echo e($history_link(['p' => min($history['paging']['pages'], $history['paging']['page'] + 1)])); ?>" <?php echo $history['paging']['page'] >= $history['paging']['pages'] ? 'aria-disabled="true" tabindex="-1"' : ''; ?>><?php echo e(t('Next')); ?></a>
    </nav>
    <?php endif; ?>
</div>

<!-- Expiration Modal -->
<div id="expirationModal" class="fixed inset-0 bg-black bg-opacity-50 hidden items-center justify-center z-50">
    <div class="rounded-xl shadow-xl max-w-md w-full mx-4 p-4" style="background: var(--surface-primary);">
        <h3 class="text-lg font-semibold mb-4 text-theme-primary">
            <span
                class="text-orange-600 inline-block mr-2"><?php echo get_icon('clock', 'w-5 h-5'); ?></span><?php echo e(t('Set Report Expiration')); ?>
        </h3>
        <form method="POST" id="expirationForm">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="set_expiration">
            <input type="hidden" name="report_id" id="expiration_report_id">

            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium mb-2 text-theme-secondary">
                        <?php echo e(t('Expiration Date & Time')); ?>
                    </label>
                    <input type="datetime-local" name="expires_at" id="expires_at_input" class="form-input">
                    <p class="mt-1 text-xs text-theme-muted">
                        <?php echo e(t('Leave empty to remove expiration')); ?>
                    </p>
                </div>

                <div class="flex items-center gap-2 text-xs text-theme-secondary">
                    <span class="text-blue-500"><?php echo get_icon('info-circle', 'w-4 h-4'); ?></span>
                    <span><?php echo e(t('After expiration, the share link will no longer be accessible')); ?></span>
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 mt-3">
                <button type="button" onclick="closeExpirationModal()" class="btn btn-secondary">
                    <?php echo e(t('Cancel')); ?>
                </button>
                <button type="submit" class="btn btn-primary px-4 py-2">
                    <?php echo get_icon('check', 'w-4 h-4 mr-2 inline-block'); ?><?php echo e(t('Save')); ?>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function copyShareLink(url, button) {
        navigator.clipboard.writeText(url).then(() => {
            const originalText = button.innerHTML;
            // SVG icon is PHP-rendered, safe static content
            button.innerHTML = '<?php echo get_icon('check', 'w-3.5 h-3.5 mr-1 inline-block'); ?><?php echo e(t('Copied!')); ?>';
            button.classList.remove('text-green-600', 'hover:text-green-800');
            button.classList.add('text-blue-600');
            setTimeout(() => {
                button.innerHTML = originalText;
                button.classList.remove('text-blue-600');
                button.classList.add('text-green-600', 'hover:text-green-800');
            }, 2000);
        }).catch(() => {
            alert('<?php echo e(t('Failed to copy link. Please copy manually.')); ?>');
        });
    }

    function downloadPDF(url) {
        // Open in new window with focus on print
        const printWindow = window.open(url, '_blank', 'width=1024,height=768');
        if (printWindow) {
            printWindow.onload = function () {
                // Wait for page to fully load, then trigger print
                setTimeout(() => {
                    printWindow.print();
                    // Optional: close window after printing
                    // printWindow.onafterprint = () => printWindow.close();
                }, 1500);
            };
        } else {
            alert('<?php echo e(t('Please allow popups to download PDF')); ?>');
        }
    }

    function openExpirationModal(reportId, currentExpiration) {
        document.getElementById('expiration_report_id').value = reportId;
        document.getElementById('expires_at_input').value = currentExpiration;
        const modal = document.getElementById('expirationModal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }

    function closeExpirationModal() {
        const modal = document.getElementById('expirationModal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    // Close modal on outside click
    document.getElementById('expirationModal')?.addEventListener('click', function (e) {
        if (e.target === this) {
            closeExpirationModal();
        }
    });
</script>

<?php include BASE_PATH . '/includes/footer.php';
