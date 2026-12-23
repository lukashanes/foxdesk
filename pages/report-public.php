<?php
/**
 * Public Report View - Client-Facing Time Report
 * Accessible via shareable link token
 */

// Increase timeout for data-heavy reports
set_time_limit(60);

// Enable output buffering to prevent partial output
ob_start();

// Get report share token parameter
$token = $_GET['token'] ?? '';

if (empty($token)) {
    http_response_code(400);
    die('<!DOCTYPE html><html><head><meta charset="UTF-8"><title>' . e(t('Error')) . '</title></head><body style="font-family:sans-serif;max-width:600px;margin:100px auto;text-align:center;"><h1 style="color:#dc2626;">' . e(t('Invalid report token')) . '</h1></body></html>');
}

// Fetch report template
$template = get_report_template_by_public_token($token);

if (!$template) {
    $limited = public_failure_limited('public.share', 30);
    http_response_code($limited ? 429 : 404);
    die('<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Error</title></head><body style="font-family:sans-serif;max-width:600px;margin:100px auto;text-align:center;"><h1 style="color:#dc2626;">' . e(t($limited ? 'Too many attempts. Please wait and try again.' : 'Report not found or access denied')) . '</h1></body></html>');
}

// Set language for this report (save original and override temporarily)
$_report_original_lang = $_SESSION['lang'] ?? null;
$_report_original_override = $_SESSION['lang_override'] ?? null;
if (!empty($template['report_language'])) {
    $_SESSION['lang'] = $template['report_language'];
    $_SESSION['lang_override'] = true;
}

// Check if report has expired
if (!empty($template['expires_at'])) {
    $expires_timestamp = strtotime($template['expires_at']);
    if ($expires_timestamp !== false && $expires_timestamp < time()) {
        $expired_on_label = function_exists('format_date')
            ? format_date(date('Y-m-d H:i:s', $expires_timestamp), 'd.m.Y H:i')
            : date('d.m.Y H:i', $expires_timestamp);
        http_response_code(410);
        die('<!DOCTYPE html><html><head><meta charset="UTF-8"><title>' . e(t('Report Expired')) . '</title></head><body><div style="font-family: sans-serif; max-width: 600px; margin: 100px auto; text-align: center;">
            <h1 style="color: #dc2626; font-size: 24px; margin-bottom: 16px;">' . e(t('Report Expired')) . '</h1>
            <p style="color: #6b7280; font-size: 16px;">' . e(t('This report link has expired and is no longer accessible.')) . '</p>
            <p style="color: #9ca3af; font-size: 14px; margin-top: 24px;">' . e(t('Expired on')) . ': ' . e($expired_on_label) . '</p>
        </div></body></html>');
    }
}

// A reviewed copy must never fall back to live data, even if it is unreadable.
if (isset($template['reviewed_work'])) {
    $_SESSION['lang'] = $_report_original_lang;
    $_SESSION['lang_override'] = $_report_original_override;
    require BASE_PATH . '/includes/modules/reports/review-public.php';
    return;
}

// This is a public page - no authentication required
$page_title = t('Time Report');

// Generate fresh data (no caching per requirements)
$time_entries = get_report_time_entries($template);
$kpis = calculate_report_kpis($time_entries, $template);
$chart_data = generate_report_chart_data($time_entries, $template);
$ticket_detail_model = report_ticket_detail_model($time_entries, $template, true);
$ticket_detail_rows = $ticket_detail_model['tickets'];

// Get branding settings
$report_company_logo = get_setting('report_company_logo', '');
$report_company_name = get_setting('report_company_name', defined('APP_NAME') ? APP_NAME : 'FoxDesk');
$show_branding = !$template['hide_branding'] && get_setting('report_show_branding', '1') == '1';

// Theme color
$theme_color = $template['theme_color'] ?: $template['organization_theme_color'] ?: '#3B82F6';

// Helper function to darken a hex color
function darken_color($hex, $percent = 20)
{
    $hex = ltrim($hex, '#');
    if (strlen($hex) == 3) {
        $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    $r = hexdec(substr($hex, 0, 2));
    $g = hexdec(substr($hex, 2, 2));
    $b = hexdec(substr($hex, 4, 2));
    $r = max(0, $r - ($r * $percent / 100));
    $g = max(0, $g - ($g * $percent / 100));
    $b = max(0, $b - ($b * $percent / 100));
    return sprintf('#%02x%02x%02x', $r, $g, $b);
}
$theme_color_dark = darken_color($theme_color, 25);

// Format dates
$date_from_formatted = function_exists('format_date')
    ? format_date($template['date_from'], 'd.m.Y')
    : date('d.m.Y', strtotime($template['date_from']));
$date_to_formatted = function_exists('format_date')
    ? format_date($template['date_to'], 'd.m.Y')
    : date('d.m.Y', strtotime($template['date_to']));
$extract_report_tags = static function ($value) {
    if ($value === null || $value === '') {
        return [];
    }
    if (function_exists('get_ticket_tags_array')) {
        return array_slice(get_ticket_tags_array($value), 0, 4);
    }
    $parts = array_filter(array_map('trim', explode(',', (string) $value)));
    return array_slice(array_values($parts), 0, 4);
};
?>
<!DOCTYPE html>
<html lang="<?php echo e($template['report_language'] ?? 'en'); ?>" dir="<?php echo get_app_direction($template['report_language'] ?? 'en'); ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?php echo e($template['title']); ?> - <?php echo e($template['organization_name']); ?></title>

    <!-- Icons are inline SVG from get_icon(); no icon font is loaded. -->

    <!-- Chart.js -->
    <script src="assets/vendor/chartjs/4.4.0/chart.umd.js?v=<?php echo e((string) APP_VERSION); ?>"></script>

    <?php
    // The report is a self-contained document: it does not load the application theme,
    // so every rule it needs lives here. Colours are fixed (light) on purpose: the page is
    // read by clients and printed.
    $report_accent = preg_match('/^#[0-9a-fA-F]{3}(?:[0-9a-fA-F]{3})?$/', (string) $theme_color) ? (string) $theme_color : '#2563eb';
    ?>
    <style>
        @font-face {
            font-family: 'Inter';
            font-style: normal;
            font-weight: 100 900;
            font-display: swap;
            src: url(assets/fonts/inter-latin-ext.woff2) format('woff2');
            unicode-range: U+0100-02BA, U+02BD-02C5, U+02C7-02CC, U+02CE-02D7, U+02DD-02FF, U+0304, U+0308, U+0329, U+1D00-1DBF, U+1E00-1E9F, U+1EF2-1EFF, U+2020, U+20A0-20AB, U+20AD-20C0, U+2113, U+2C60-2C7F, U+A720-A7FF;
        }

        @font-face {
            font-family: 'Inter';
            font-style: normal;
            font-weight: 100 900;
            font-display: swap;
            src: url(assets/fonts/inter-latin.woff2) format('woff2');
            unicode-range: U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC, U+0304, U+0308, U+0329, U+2000-206F, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD;
        }

        :root {
            --rp-accent: <?php echo $report_accent; ?>;
            --rp-ink: #0f172a;
            --rp-text: #334155;
            --rp-muted: #64748b;
            --rp-line: #e2e8f0;
            --rp-line-soft: #eef2f6;
            --rp-paper: #ffffff;
            --rp-desk: #f4f6f9;
        }

        *,
        *::before,
        *::after {
            box-sizing: border-box;
        }

        html {
            -webkit-text-size-adjust: 100%;
        }

        body {
            margin: 0;
            background: var(--rp-desk);
            color: var(--rp-text);
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            font-size: 15px;
            line-height: 1.5;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }

        h1,
        h2,
        p,
        dl,
        dd,
        dt {
            margin: 0;
        }

        .hidden {
            display: none;
        }

        .rp-sheet {
            max-inline-size: 980px;
            margin: 40px auto;
            padding: 48px 56px 40px;
            background: var(--rp-paper);
            border: 1px solid var(--rp-line);
            border-radius: 4px;
        }

        /* Head: who issued the report, what it is. */
        .rp-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 24px;
            padding-block-end: 20px;
            border-block-end: 2px solid var(--rp-ink);
        }

        .rp-brand {
            color: var(--rp-ink);
            font-size: 20px;
            font-weight: 700;
            letter-spacing: -0.01em;
        }

        .rp-brand img,
        .rp-client img {
            display: block;
            max-block-size: 44px;
            max-inline-size: 200px;
            object-fit: contain;
        }

        .rp-kind {
            color: var(--rp-muted);
            font-size: 12px;
            font-weight: 600;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }

        .rp-title {
            padding-block: 28px 24px;
        }

        .rp-title h1 {
            color: var(--rp-ink);
            font-size: 30px;
            font-weight: 700;
            line-height: 1.2;
            letter-spacing: -0.02em;
            overflow-wrap: anywhere;
        }

        .rp-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 12px 48px;
            margin-block-start: 18px;
        }

        .rp-meta dt {
            color: var(--rp-muted);
            font-size: 12px;
            font-weight: 500;
        }

        .rp-meta dd {
            color: var(--rp-ink);
            font-size: 15px;
            font-weight: 600;
        }

        .rp-summary {
            padding: 16px 20px;
            border-inline-start: 3px solid var(--rp-accent);
            background: #f8fafc;
            border-radius: 0 4px 4px 0;
            color: var(--rp-text);
        }

        .rp-summary h2 {
            margin-block-end: 4px;
            color: var(--rp-muted);
            font-size: 12px;
            font-weight: 600;
            letter-spacing: 0.06em;
            text-transform: uppercase;
        }

        /* The four numbers sit in one ruled strip, the amount last and strongest. */
        .rp-kpis {
            display: grid;
            grid-template-columns: repeat(var(--rp-kpi-count, 4), minmax(0, 1fr));
            margin-block-start: 28px;
            border: 1px solid var(--rp-line);
            border-radius: 4px;
        }

        .rp-kpi {
            padding: 16px 20px;
            border-inline-start: 1px solid var(--rp-line);
        }

        .rp-kpi:first-child {
            border-inline-start: 0;
        }

        .rp-kpi span {
            display: block;
            color: var(--rp-muted);
            font-size: 12px;
            font-weight: 500;
        }

        .rp-kpi strong {
            display: block;
            margin-block-start: 2px;
            color: var(--rp-ink);
            font-size: 24px;
            font-weight: 700;
            letter-spacing: -0.01em;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }

        .rp-kpi--money {
            background: #f8fafc;
            border-radius: 0 4px 4px 0;
        }

        .rp-kpi--money strong {
            color: var(--rp-accent);
        }

        .rp-block {
            margin-block-start: 36px;
        }

        .rp-block > h2 {
            margin-block-end: 12px;
            color: var(--rp-ink);
            font-size: 17px;
            font-weight: 700;
            letter-spacing: -0.01em;
        }

        .rp-chart {
            block-size: 200px;
        }

        /* Work log: one ruled list, a ticket per row, details inside. */
        .report-ticket-list {
            border-block-start: 1px solid var(--rp-line);
        }

        .report-ticket-card {
            border-block-end: 1px solid var(--rp-line);
        }

        .report-ticket-summary {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            inline-size: 100%;
            padding: 14px 4px;
            border: 0;
            background: none;
            color: inherit;
            font: inherit;
            text-align: start;
            cursor: pointer;
        }

        .report-ticket-summary:hover .report-ticket-summary__title {
            color: var(--rp-accent);
        }

        .report-ticket-summary:focus-visible {
            outline: 2px solid var(--rp-accent);
            outline-offset: 2px;
            border-radius: 4px;
        }

        .report-ticket-summary__main {
            display: flex;
            align-items: center;
            gap: 12px;
            min-inline-size: 0;
        }

        .report-ticket-summary__icon {
            display: grid;
            flex: none;
            place-items: center;
            inline-size: 20px;
            block-size: 20px;
            color: var(--rp-muted);
            transition: transform 0.15s ease;
        }

        .report-ticket-summary__icon svg {
            inline-size: 16px;
            block-size: 16px;
        }

        [dir="rtl"] .report-ticket-summary__icon {
            transform: scaleX(-1);
        }

        .report-ticket-summary[aria-expanded="true"] .report-ticket-summary__icon {
            transform: rotate(90deg);
        }

        .report-ticket-summary__title {
            display: block;
            color: var(--rp-ink);
            font-size: 15px;
            font-weight: 600;
            overflow-wrap: anywhere;
        }

        .report-ticket-summary__meta {
            display: block;
            color: var(--rp-muted);
            font-size: 13px;
        }

        .report-ticket-summary__totals {
            display: flex;
            flex: none;
            align-items: baseline;
            gap: 24px;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }

        .report-ticket-summary__totals strong {
            color: var(--rp-ink);
            font-size: 15px;
            font-weight: 600;
        }

        .report-ticket-summary__totals span {
            min-inline-size: 96px;
            color: var(--rp-ink);
            font-size: 15px;
            font-weight: 600;
            text-align: end;
        }

        .report-ticket-details {
            padding: 0 4px 16px 36px;
        }

        .rp-entries {
            inline-size: 100%;
            border-collapse: collapse;
            font-size: 14px;
        }

        .rp-entries th {
            padding: 6px 12px 6px 0;
            border-block-end: 1px solid var(--rp-line);
            color: var(--rp-muted);
            font-size: 12px;
            font-weight: 500;
            text-align: start;
            white-space: nowrap;
        }

        .rp-entries td {
            padding: 10px 12px 10px 0;
            border-block-end: 1px solid var(--rp-line-soft);
            vertical-align: top;
        }

        .rp-entries tr:last-child td {
            border-block-end: 0;
        }

        .rp-entries th:last-child,
        .rp-entries td:last-child {
            padding-inline-end: 0;
        }

        .rp-entries .rp-num {
            text-align: end;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }

        .rp-entries td.rp-num {
            color: var(--rp-ink);
            font-weight: 500;
        }

        .rp-entries .rp-date,
        .rp-entries .rp-who,
        .rp-entries .rp-range {
            color: var(--rp-muted);
            white-space: nowrap;
            font-variant-numeric: tabular-nums;
        }

        .report-comment-body > :first-child {
            margin-block-start: 0;
        }

        .report-comment-body > :last-child {
            margin-block-end: 0;
        }

        .report-comment-body p,
        .report-comment-body ul,
        .report-comment-body ol {
            margin-block: 0 6px;
        }

        .report-comment-body ul,
        .report-comment-body ol {
            padding-inline-start: 20px;
        }

        .report-comment-body a {
            color: var(--rp-accent);
        }

        .rp-note {
            color: var(--rp-muted);
            font-size: 13px;
        }

        .rp-total {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 16px;
            padding: 16px 4px 0;
            border-block-start: 2px solid var(--rp-ink);
            margin-block-start: -1px;
        }

        .rp-total > span {
            color: var(--rp-ink);
            font-size: 15px;
            font-weight: 700;
        }

        .rp-total__values {
            display: flex;
            align-items: baseline;
            gap: 24px;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }

        .rp-total__values strong {
            color: var(--rp-ink);
            font-size: 15px;
            font-weight: 700;
        }

        .rp-total__values .rp-total__money {
            min-inline-size: 96px;
            color: var(--rp-accent);
            font-size: 22px;
            text-align: end;
        }

        .rp-empty {
            padding: 32px 0;
            color: var(--rp-muted);
            text-align: center;
        }

        .rp-foot {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            margin-block-start: 36px;
            padding-block-start: 16px;
            border-block-start: 1px solid var(--rp-line);
            color: var(--rp-muted);
            font-size: 13px;
        }

        .rp-foot a {
            color: inherit;
        }

        .rp-print {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 14px;
            border: 1px solid var(--rp-line);
            border-radius: 4px;
            background: var(--rp-paper);
            color: var(--rp-ink);
            font: inherit;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
        }

        .rp-print:hover {
            border-color: #cbd5e1;
            background: #f8fafc;
        }

        .rp-print svg {
            inline-size: 16px;
            block-size: 16px;
        }

        @media screen and (max-width: 720px) {
            body {
                background: var(--rp-paper);
            }

            .rp-sheet {
                margin: 0;
                padding: 24px 20px 28px;
                border: 0;
                border-radius: 0;
            }

            .rp-title h1 {
                font-size: 24px;
            }

            .rp-meta {
                gap: 12px 32px;
            }

            .rp-kpis {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .rp-kpi {
                padding: 12px 14px;
            }

            .rp-kpi:nth-child(odd) {
                border-inline-start: 0;
            }

            .rp-kpi:nth-child(n + 3) {
                border-block-start: 1px solid var(--rp-line);
            }

            .rp-kpi strong {
                font-size: 20px;
            }

            .rp-kpi--money {
                border-radius: 0 0 4px 0;
            }

            .rp-chart {
                block-size: 160px;
            }

            .report-ticket-summary {
                align-items: flex-start;
                padding-inline: 0;
            }

            .report-ticket-summary__totals {
                flex-direction: column;
                align-items: flex-end;
                gap: 0;
            }

            .report-ticket-summary__totals span {
                min-inline-size: 0;
                color: var(--rp-muted);
                font-size: 13px;
                font-weight: 500;
            }

            .report-ticket-details {
                padding: 0 0 12px;
            }

            /* Each entry becomes a small block: text first, then who, when and how much. */
            .rp-entries thead {
                display: none;
            }

            .rp-entries tr {
                display: flex;
                flex-wrap: wrap;
                gap: 2px 12px;
                padding-block: 10px;
                border-block-end: 1px solid var(--rp-line-soft);
            }

            .rp-entries tr:last-child {
                border-block-end: 0;
            }

            .rp-entries td {
                padding: 0;
                border: 0;
                font-size: 13px;
            }

            .rp-entries td.rp-work {
                order: -1;
                flex: 0 0 100%;
                font-size: 14px;
            }

            .rp-entries td.rp-money {
                margin-inline-start: auto;
            }

            .rp-total {
                padding-inline: 0;
            }

            .rp-total__values {
                gap: 16px;
            }

            .rp-total__values .rp-total__money {
                min-inline-size: 0;
            }

            .rp-foot {
                flex-direction: column-reverse;
                align-items: flex-start;
            }
        }

        @media print {
            @page {
                margin: 14mm;
            }

            body {
                background: #fff;
                font-size: 10pt;
            }

            .rp-sheet {
                max-inline-size: none;
                margin: 0;
                padding: 0;
                border: 0;
            }

            .no-print {
                display: none !important;
            }

            .report-ticket-details {
                display: block !important;
            }

            .report-ticket-summary__icon {
                display: none;
            }

            /* Compact on paper: a month of work should fit on two or three A4 pages. */
            .rp-head { padding-block-end: 12px; }
            .rp-title { padding-block: 16px 14px; }
            .rp-title h1 { font-size: 20pt; }
            .rp-meta { margin-block-start: 10px; }
            .rp-summary { padding: 10px 14px; }
            .rp-kpis { margin-block-start: 16px; }
            .rp-kpi { padding: 8px 12px; }
            .rp-kpi strong { font-size: 14pt; }
            .rp-block { margin-block-start: 20px; }
            .rp-block > h2 { margin-block-end: 8px; font-size: 12pt; }
            .rp-chart { block-size: 130px; }
            .report-ticket-summary { padding-block: 8px; break-after: avoid; }
            .report-ticket-summary__title, .report-ticket-summary__totals strong, .report-ticket-summary__totals span { font-size: 10.5pt; }
            .rp-entries td { font-size: 9pt; }
            .rp-entries th { font-size: 8pt; }
            .report-ticket-details { padding: 0 0 8px; }
            .rp-total { padding-block-start: 10px; }
            .rp-foot { margin-block-start: 20px; }

            .rp-entries tr,
            .rp-kpis,
            .rp-total {
                break-inside: avoid;
            }

            a[href]::after {
                content: none !important;
            }
        }
    </style>
</head>

<?php
$report_has_money = !empty($template['show_financials']);
$report_has_row_money = $report_has_money && !empty($template['show_cost_breakdown']);
$report_has_team = !empty($template['show_team_attribution']);
// Clock times are worth a column only when at least one entry really has them;
// a manual entry would just repeat its duration there.
$report_has_clock_times = false;
foreach ($ticket_detail_rows as $report_ticket_row) {
    foreach ($report_ticket_row['entries'] as $report_entry_row) {
        if (preg_match('/^\d{1,2}:\d{2}\s*-\s*\d{1,2}:\d{2}$/', (string) $report_entry_row['time_range'])) {
            $report_has_clock_times = true;
            break 2;
        }
    }
}
$report_kpi_count = 2 + ($report_has_team ? 1 : 0) + ($report_has_money ? 1 : 0);
?>

<body>
    <main class="rp-sheet" style="--rp-kpi-count: <?php echo (int) $report_kpi_count; ?>;">

        <header class="rp-head">
            <div class="rp-brand">
                <?php if ($report_company_logo): ?>
                    <img src="<?php echo e(upload_url($report_company_logo)); ?>" alt="<?php echo e($report_company_name); ?>">
                <?php else: ?>
                    <bdi dir="auto"><?php echo e($report_company_name); ?></bdi>
                <?php endif; ?>
            </div>
            <div class="rp-kind"><?php echo e(t('Time Report')); ?></div>
        </header>

        <section class="rp-title">
            <h1 dir="auto"><?php echo e($template['title']); ?></h1>
            <dl class="rp-meta">
                <div class="rp-client">
                    <dt><?php echo e(t('Client')); ?></dt>
                    <dd>
                        <?php if ($template['organization_logo']): ?>
                            <img src="<?php echo e(upload_url($template['organization_logo'])); ?>"
                                alt="<?php echo e($template['organization_name']); ?>">
                        <?php else: ?>
                            <bdi dir="auto"><?php echo e($template['organization_name']); ?></bdi>
                        <?php endif; ?>
                    </dd>
                </div>
                <div>
                    <dt><?php echo e(t('Period')); ?></dt>
                    <dd><bdi><?php echo e($date_from_formatted); ?></bdi> – <bdi><?php echo e($date_to_formatted); ?></bdi></dd>
                </div>
            </dl>
        </section>

        <?php if (!empty($template['executive_summary'])): ?>
            <section class="rp-summary">
                <h2><?php echo e(t('Executive Summary')); ?></h2>
                <div dir="auto"><?php echo nl2br(e($template['executive_summary'])); ?></div>
            </section>
        <?php endif; ?>

        <section class="rp-kpis">
            <div class="rp-kpi">
                <span><?php echo e(t('Total Time')); ?></span>
                <strong><?php echo e(format_duration_minutes((int) ($kpis['total_minutes'] ?? 0))); ?></strong>
            </div>
            <div class="rp-kpi">
                <span><?php echo e(t('Tasks')); ?></span>
                <strong><?php echo (int) $kpis['total_tasks']; ?></strong>
            </div>
            <?php if ($report_has_team): ?>
                <div class="rp-kpi">
                    <span><?php echo e(t('Team Members')); ?></span>
                    <strong><?php echo (int) $kpis['team_member_count']; ?></strong>
                </div>
            <?php endif; ?>
            <?php if ($report_has_money): ?>
                <div class="rp-kpi rp-kpi--money">
                    <span><?php echo e(t('Total Amount')); ?></span>
                    <strong><?php echo format_money($kpis['total_cost']); ?></strong>
                </div>
            <?php endif; ?>
        </section>

        <section class="rp-block">
            <h2><?php echo e(t('Time Distribution')); ?></h2>
            <div class="rp-chart">
                <canvas id="timeChart"></canvas>
            </div>
        </section>

        <section class="rp-block">
            <h2><?php echo e(t('Detailed Time Log')); ?></h2>

            <?php if (count($ticket_detail_rows) > 0): ?>
                <div class="report-ticket-list">
                    <?php foreach ($ticket_detail_rows as $ticket): ?>
                        <?php $detail_id = 'report-ticket-' . (int) $ticket['id']; ?>
                        <div class="report-ticket-card">
                            <button type="button"
                                class="report-ticket-summary"
                                data-report-ticket-row
                                aria-expanded="false"
                                aria-controls="<?php echo e($detail_id); ?>"
                                onclick="toggleReportTicket('<?php echo e($detail_id); ?>', this)">
                                <span class="report-ticket-summary__main">
                                    <span class="report-ticket-summary__icon" aria-hidden="true"><?php echo get_icon('chevron-right'); ?></span>
                                    <span>
                                        <span class="report-ticket-summary__title" dir="auto"><?php echo e($ticket['title']); ?></span>
                                        <span class="report-ticket-summary__meta">
                                            <?php echo e($ticket['code']); ?> · <?php echo e((string) $ticket['entries_count']); ?> <?php echo e(t('work records')); ?>
                                        </span>
                                    </span>
                                </span>
                                <span class="report-ticket-summary__totals">
                                    <strong><?php echo e(format_duration_minutes($ticket['minutes'])); ?></strong>
                                    <?php if ($report_has_money): ?>
                                        <span><?php echo e(format_money($ticket['amount'])); ?></span>
                                    <?php endif; ?>
                                </span>
                            </button>

                            <div id="<?php echo e($detail_id); ?>" class="report-ticket-details hidden" data-report-ticket-details>
                                <table class="rp-entries">
                                    <thead>
                                        <tr>
                                            <th><?php echo e(t('Date')); ?></th>
                                            <th><?php echo e(t('Work details')); ?></th>
                                            <?php if ($report_has_team): ?>
                                                <th><?php echo e(t('Member')); ?></th>
                                            <?php endif; ?>
                                            <?php if ($report_has_clock_times): ?>
                                                <th><?php echo e(t('Time Range')); ?></th>
                                            <?php endif; ?>
                                            <th class="rp-num"><?php echo e(t('Duration')); ?></th>
                                            <?php if ($report_has_row_money): ?>
                                                <th class="rp-num"><?php echo e(t('Amount')); ?></th>
                                            <?php endif; ?>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($ticket['entries'] as $entry): ?>
                                            <?php $entry_has_clock = (bool) preg_match('/^\d{1,2}:\d{2}\s*-\s*\d{1,2}:\d{2}$/', (string) $entry['time_range']); ?>
                                            <tr data-report-comment-row>
                                                <td class="rp-date">
                                                    <?php echo e($entry['date'] !== '' && function_exists('format_date') ? format_date($entry['date'], 'd.m.Y') : $entry['date']); ?>
                                                </td>
                                                <td class="rp-work" dir="auto">
                                                    <?php if ($entry['comment_html'] !== ''): ?>
                                                        <div class="report-comment-body">
                                                            <?php echo safe_html($entry['comment_html']); ?>
                                                        </div>
                                                    <?php else: ?>
                                                        <div><?php echo e($entry['summary']); ?></div>
                                                        <div class="rp-note"><?php echo e(t('No public comment was added for this time entry.')); ?></div>
                                                    <?php endif; ?>
                                                </td>
                                                <?php if ($report_has_team): ?>
                                                    <td class="rp-who"><bdi dir="auto"><?php echo e($entry['agent_name']); ?></bdi></td>
                                                <?php endif; ?>
                                                <?php if ($report_has_clock_times): ?>
                                                    <td class="rp-range"><?php echo $entry_has_clock ? e($entry['time_range']) : ''; ?></td>
                                                <?php endif; ?>
                                                <td class="rp-num"><?php echo e(format_duration_minutes($entry['duration_minutes'])); ?></td>
                                                <?php if ($report_has_row_money): ?>
                                                    <td class="rp-num rp-money"><?php echo e(format_money($entry['amount'])); ?></td>
                                                <?php endif; ?>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="rp-total">
                    <span><?php echo e(t('Total')); ?></span>
                    <span class="rp-total__values">
                        <strong><?php echo e(format_duration_minutes((int) ($kpis['total_minutes'] ?? 0))); ?></strong>
                        <?php if ($report_has_money): ?>
                            <strong class="rp-total__money"><?php echo format_money($kpis['total_cost']); ?></strong>
                        <?php endif; ?>
                    </span>
                </div>
            <?php else: ?>
                <p class="rp-empty"><?php echo e(t('No time entries found for this period')); ?></p>
            <?php endif; ?>
        </section>

        <footer class="rp-foot">
            <div>
                <?php if ($show_branding): ?>
                    <?php echo e(t('Generated by')); ?> <strong><bdi dir="auto"><?php echo e($report_company_name); ?></bdi></strong>
                <?php endif; ?>
            </div>
            <button type="button" onclick="window.print()" class="rp-print no-print">
                <?php echo get_icon('print'); ?><?php echo e(t('Print')); ?>
            </button>
        </footer>

    </main>

    <script>
        // Chart.js - Time Distribution
        document.addEventListener('DOMContentLoaded', function () {
            const chartElement = document.getElementById('timeChart');
            if (!chartElement || typeof Chart === 'undefined') {
                return;
            }

            const chartData = <?php echo json_encode($chart_data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
            if (!chartData || !chartData.labels || !chartData.datasets || !chartData.datasets[0]) {
                return;
            }

            const accent = getComputedStyle(document.documentElement).getPropertyValue('--rp-accent').trim() || '#2563eb';
            const hoursLabel = <?php echo json_encode(t('Hours'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
            Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
            Chart.defaults.font.size = 11;
            Chart.defaults.color = '#64748b';

            new Chart(chartElement.getContext('2d'), {
                type: 'bar',
                data: {
                    labels: chartData.labels,
                    datasets: [{
                        label: chartData.datasets[0].label,
                        data: chartData.datasets[0].data,
                        backgroundColor: accent,
                        borderWidth: 0,
                        borderRadius: 2,
                        maxBarThickness: 18
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: function (context) {
                                    return context.parsed.y + ' ' + hoursLabel;
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            border: { display: false },
                            grid: { color: '#eef2f6' },
                            ticks: { maxTicksLimit: 5 },
                            title: { display: true, text: hoursLabel }
                        },
                        x: {
                            border: { color: '#e2e8f0' },
                            grid: { display: false },
                            ticks: { maxRotation: 0, autoSkip: true, autoSkipPadding: 12 }
                        }
                    }
                }
            });
        });

        function toggleReportTicket(detailId, button) {
            const detail = document.getElementById(detailId);
            if (!detail) return;

            const isOpening = detail.classList.contains('hidden');
            detail.classList.toggle('hidden', !isOpening);
            if (button) {
                button.setAttribute('aria-expanded', isOpening ? 'true' : 'false');
            }
        }
    </script>

</body>

</html>
<?php
// Restore original session language
if ($_report_original_lang !== null) {
    $_SESSION['lang'] = $_report_original_lang;
} else {
    unset($_SESSION['lang']);
}
if ($_report_original_override !== null) {
    $_SESSION['lang_override'] = $_report_original_override;
} else {
    unset($_SESSION['lang_override']);
}
// Flush output buffer
ob_end_flush();
