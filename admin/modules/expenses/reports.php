<?php
date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/db.php';

hotelLuxRequirePermission('expenses');

function expenseReportsEscape($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function expenseReportsMoney($amount)
{
    return '₹' . number_format((float)$amount, 2);
}

function expenseReportsValidDate($date, $fallback)
{
    if (!is_string($date)) {
        return $fallback;
    }

    $parsed = DateTime::createFromFormat('!Y-m-d', $date);

    return ($parsed && $parsed->format('Y-m-d') === $date)
        ? $date
        : $fallback;
}

function expenseReportsBindFilters($stmt, $startDate, $endDate, $category, $status)
{
    $stmt->bind_param(
        'ssssss',
        $startDate,
        $endDate,
        $category,
        $category,
        $status,
        $status
    );
}

$today = date('Y-m-d');
$firstDay = date('Y-m-01');

$startDate = expenseReportsValidDate($_GET['start_date'] ?? $firstDay, $firstDay);
$endDate = expenseReportsValidDate($_GET['end_date'] ?? $today, $today);

if ($startDate > $endDate) {
    [$startDate, $endDate] = [$endDate, $startDate];
}

$categoryFilter = trim((string)($_GET['category'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));

if (!in_array($statusFilter, ['paid', 'pending'], true)) {
    $statusFilter = '';
}

$baseUrl = '/hotel-booking/admin/modules/expenses/';

$exportUrl = $baseUrl . 'export.php?' . http_build_query([
    'start_date' => $startDate,
    'end_date' => $endDate,
    'category' => $categoryFilter,
    'status' => $statusFilter
]);

$whereSql = "
    WHERE e.expense_date BETWEEN ? AND ?
      AND (? = '' OR e.category = ?)
      AND (? = '' OR e.status = ?)
";

/* CATEGORY OPTIONS */

$categories = [];

$categoryResult = $conn->query("
    SELECT DISTINCT category
    FROM expenses
    WHERE category IS NOT NULL AND category != ''
    ORDER BY category ASC
");

if ($categoryResult) {
    while ($row = $categoryResult->fetch_assoc()) {
        $categories[] = $row['category'];
    }
}

/* SUMMARY */

$summary = [
    'total' => 0,
    'paid' => 0,
    'pending' => 0,
    'count' => 0,
    'average' => 0
];

$summarySql = "
    SELECT
        COALESCE(SUM(e.amount), 0) AS total_amount,
        COALESCE(SUM(CASE WHEN e.status = 'paid' THEN e.amount ELSE 0 END), 0) AS paid_amount,
        COALESCE(SUM(CASE WHEN e.status = 'pending' THEN e.amount ELSE 0 END), 0) AS pending_amount,
        COUNT(e.id) AS total_count,
        COALESCE(AVG(e.amount), 0) AS average_amount
    FROM expenses e
    $whereSql
";

$summaryStmt = $conn->prepare($summarySql);

if (!$summaryStmt) {
    die('Unable to prepare expense report summary.');
}

expenseReportsBindFilters($summaryStmt, $startDate, $endDate, $categoryFilter, $statusFilter);
$summaryStmt->execute();

$summaryRow = $summaryStmt->get_result()->fetch_assoc();

if ($summaryRow) {
    $summary['total'] = (float)$summaryRow['total_amount'];
    $summary['paid'] = (float)$summaryRow['paid_amount'];
    $summary['pending'] = (float)$summaryRow['pending_amount'];
    $summary['count'] = (int)$summaryRow['total_count'];
    $summary['average'] = (float)$summaryRow['average_amount'];
}

$summaryStmt->close();

/* MONTHLY TREND */

$monthlyLabels = [];
$monthlyValues = [];

$monthlySql = "
    SELECT
        DATE_FORMAT(e.expense_date, '%Y-%m') AS month_key,
        SUM(e.amount) AS total_amount
    FROM expenses e
    $whereSql
    GROUP BY DATE_FORMAT(e.expense_date, '%Y-%m')
    ORDER BY month_key ASC
";

$monthlyStmt = $conn->prepare($monthlySql);

if (!$monthlyStmt) {
    die('Unable to prepare monthly expense report.');
}

expenseReportsBindFilters($monthlyStmt, $startDate, $endDate, $categoryFilter, $statusFilter);
$monthlyStmt->execute();

$monthlyResult = $monthlyStmt->get_result();

while ($row = $monthlyResult->fetch_assoc()) {
    $monthlyLabels[] = date('M Y', strtotime($row['month_key'] . '-01'));
    $monthlyValues[] = (float)$row['total_amount'];
}

$monthlyStmt->close();

/* CATEGORY BREAKDOWN */

$categoryLabels = [];
$categoryValues = [];

$categorySql = "
    SELECT
        e.category,
        SUM(e.amount) AS total_amount
    FROM expenses e
    $whereSql
    GROUP BY e.category
    ORDER BY total_amount DESC
";

$categoryStmt = $conn->prepare($categorySql);

if (!$categoryStmt) {
    die('Unable to prepare category expense report.');
}

expenseReportsBindFilters($categoryStmt, $startDate, $endDate, $categoryFilter, $statusFilter);
$categoryStmt->execute();

$categoryResult = $categoryStmt->get_result();

while ($row = $categoryResult->fetch_assoc()) {
    $categoryLabels[] = $row['category'];
    $categoryValues[] = (float)$row['total_amount'];
}

$categoryStmt->close();

/* PAYMENT STATUS BREAKDOWN */

$statusLabels = [];
$statusValues = [];

$statusSql = "
    SELECT
        e.status,
        COUNT(e.id) AS record_count,
        COALESCE(SUM(e.amount), 0) AS total_amount
    FROM expenses e
    $whereSql
    GROUP BY e.status
    ORDER BY e.status ASC
";

$statusStmt = $conn->prepare($statusSql);

if (!$statusStmt) {
    die('Unable to prepare payment status report.');
}

expenseReportsBindFilters($statusStmt, $startDate, $endDate, $categoryFilter, $statusFilter);
$statusStmt->execute();

$statusResult = $statusStmt->get_result();

while ($row = $statusResult->fetch_assoc()) {
    $statusLabels[] = ucfirst($row['status']);
    $statusValues[] = (float)$row['total_amount'];
}

$statusStmt->close();

/* TOP EXPENSE RECORDS */

$topExpenses = [];

$topSql = "
    SELECT
        e.id,
        e.expense_date,
        e.title,
        e.category,
        e.amount,
        e.status
    FROM expenses e
    $whereSql
    ORDER BY e.amount DESC, e.expense_date DESC
    LIMIT 8
";

$topStmt = $conn->prepare($topSql);

if (!$topStmt) {
    die('Unable to prepare top expense report.');
}

expenseReportsBindFilters($topStmt, $startDate, $endDate, $categoryFilter, $statusFilter);
$topStmt->execute();

$topResult = $topStmt->get_result();

while ($row = $topResult->fetch_assoc()) {
    $topExpenses[] = $row;
}

$topStmt->close();

$paidPercentage = $summary['total'] > 0
    ? ($summary['paid'] / $summary['total']) * 100
    : 0;

$pendingPercentage = $summary['total'] > 0
    ? ($summary['pending'] / $summary['total']) * 100
    : 0;

$chartMonthlyLabels = json_encode(
    $monthlyLabels,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
);

$chartMonthlyValues = json_encode($monthlyValues);

$chartCategoryLabels = json_encode(
    $categoryLabels,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
);

$chartCategoryValues = json_encode($categoryValues);

$chartStatusLabels = json_encode(
    $statusLabels,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
);

$chartStatusValues = json_encode($statusValues);

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.exp-report-page {
    --erp-primary: #6957c8;
    --erp-primary-dark: #5543b1;
    --erp-text: #20243a;
    --erp-muted: #858da0;
    --erp-border: #e9eaf1;
    --erp-surface: #ffffff;
    --erp-background: #f7f7fb;

    max-width: 1600px;
    margin: 0 auto;
    padding: 24px;
    color: var(--erp-text);
    font-family: inherit;
}

.exp-report-page *,
.exp-report-page *::before,
.exp-report-page *::after {
    box-sizing: border-box;
}

.exp-report-heading {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 20px;
    flex-wrap: wrap;
    margin-bottom: 25px;
}

.exp-report-heading-main {
    min-width: 0;
}

.exp-report-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    color: var(--erp-primary);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.15px;
    text-transform: uppercase;
    margin-bottom: 9px;
}

.exp-report-eyebrow i {
    font-size: 11px;
}

.exp-report-heading h1 {
    margin: 0;
    font-size: 27px;
    line-height: 1.25;
    font-weight: 800;
    letter-spacing: -.85px;
    color: var(--erp-text);
}

.exp-report-heading p {
    margin: 8px 0 0;
    color: var(--erp-muted);
    font-size: 12.5px;
    line-height: 1.6;
}

.exp-report-period {
    display: inline-flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 14px;
    padding: 9px 12px;
    background: #fff;
    border: 1px solid var(--erp-border);
    border-radius: 8px;
    color: #798196;
    font-size: 11px;
}

.exp-report-period i {
    color: var(--erp-primary);
}

.exp-report-period strong {
    color: #3b4357;
    font-weight: 750;
}

.exp-report-actions {
    display: flex;
    gap: 9px;
    flex-wrap: wrap;
}

.exp-report-btn {
    min-height: 41px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 0 15px;
    border: 1px solid transparent;
    border-radius: 8px;
    font-size: 11.5px;
    font-weight: 750;
    text-decoration: none !important;
    transition: background .2s ease, border-color .2s ease, transform .2s ease, box-shadow .2s ease;
}

.exp-report-btn-primary {
    background: var(--erp-primary);
    color: #fff !important;
    box-shadow: 0 5px 14px rgba(105,87,200,.17);
}

.exp-report-btn-primary:hover {
    background: var(--erp-primary-dark);
    transform: translateY(-1px);
    box-shadow: 0 8px 18px rgba(105,87,200,.23);
}

.exp-report-btn-light {
    border-color: var(--erp-border);
    background: #fff;
    color: #5e687d !important;
}

.exp-report-btn-light:hover {
    border-color: #d5cef7;
    color: var(--erp-primary) !important;
    background: #fbfaff;
}

.exp-report-filters {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr)) auto;
    gap: 13px;
    align-items: end;
    padding: 18px;
    margin-bottom: 20px;
    background: var(--erp-surface);
    border: 1px solid var(--erp-border);
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(27,35,60,.025);
}

.exp-report-filter-heading {
    grid-column: 1 / -1;
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 1px;
    color: #344057;
    font-size: 12px;
    font-weight: 800;
}

.exp-report-filter-heading i {
    color: var(--erp-primary);
}

.exp-report-field {
    min-width: 0;
    position: relative;
}

.exp-report-field label {
    display: block;
    margin-bottom: 7px;
    color: #707b90;
    font-size: 10.5px;
    font-weight: 750;
}

.exp-report-field input,
.exp-report-field select {
    width: 100%;
    min-width: 0;
    height: 42px;
    border: 1px solid #e3e6ee;
    border-radius: 8px;
    padding: 0 12px;
    background: #fff;
    color: #354052;
    outline: none;
    font-family: inherit;
    font-size: 12px;
    transition: border .2s ease, box-shadow .2s ease;
}

.exp-report-field input:focus,
.exp-report-field select:focus {
    border-color: #8b7bd7;
    box-shadow: 0 0 0 3px rgba(105,87,200,.09);
}

.exp-report-filter-buttons {
    display: flex;
    gap: 7px;
}

.exp-report-filter-buttons button,
.exp-report-filter-buttons a {
    height: 42px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    border: 0;
    border-radius: 8px;
    padding: 0 14px;
    background: var(--erp-primary);
    color: #fff;
    font-family: inherit;
    font-size: 11px;
    font-weight: 750;
    text-decoration: none;
    cursor: pointer;
    transition: background .2s ease, transform .2s ease;
}

.exp-report-filter-buttons button:hover {
    background: var(--erp-primary-dark);
}

.exp-report-filter-buttons a {
    width: 42px;
    padding: 0;
    background: #f1f2f7;
    color: #687287;
}

.exp-report-filter-buttons a:hover {
    background: #ebe7ff;
    color: var(--erp-primary);
}

/* CUSTOM DROPDOWN */

.exp-report-field select.erp-native-select-hidden {
    position: absolute !important;
    width: 1px !important;
    height: 1px !important;
    min-height: 1px !important;
    padding: 0 !important;
    margin: 0 !important;
    opacity: 0 !important;
    pointer-events: none !important;
    overflow: hidden !important;
    clip: rect(0, 0, 0, 0) !important;
    white-space: nowrap !important;
}

.erp-select-wrapper {
    position: relative;
    width: 100%;
    min-width: 0;
}

.erp-select-trigger {
    width: 100%;
    min-height: 42px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 0 12px;
    border: 1px solid #e3e6ee;
    border-radius: 8px;
    background: #fff;
    color: #354052;
    font-family: inherit;
    font-size: 12px;
    text-align: left;
    cursor: pointer;
    transition: border .2s ease, box-shadow .2s ease, background .2s ease;
}

.erp-select-trigger:hover,
.erp-select-trigger[aria-expanded="true"] {
    border-color: #8b7bd7;
    box-shadow: 0 0 0 3px rgba(105,87,200,.09);
}

.erp-select-trigger:focus-visible {
    outline: 2px solid #8878dc;
    outline-offset: 2px;
}

.erp-select-trigger .erp-select-value {
    min-width: 0;
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
}

.erp-select-trigger .erp-select-arrow {
    flex-shrink: 0;
    color: #8b82b9;
    font-size: 11px;
    transition: transform .2s ease;
}

.erp-select-trigger[aria-expanded="true"] .erp-select-arrow {
    transform: rotate(180deg);
}

.erp-select-menu {
    position: fixed;
    z-index: 999999;
    display: none;
    padding: 6px;
    border: 1px solid #e7e3f6;
    border-radius: 10px;
    background: #fff;
    box-shadow: 0 12px 35px rgba(30,25,65,.16);
    overflow-y: auto;
    overscroll-behavior: contain;
    -webkit-overflow-scrolling: touch;
}

.erp-select-menu.erp-open {
    display: block;
}

.erp-select-option {
    width: 100%;
    min-height: 39px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 9px 11px;
    border: 0;
    border-radius: 7px;
    background: transparent;
    color: #485268;
    font-family: inherit;
    font-size: 12px;
    text-align: left;
    cursor: pointer;
    overflow-wrap: anywhere;
}

.erp-select-option:hover,
.erp-select-option.erp-highlighted {
    background: #f4f1ff;
    color: #6250bd;
}

.erp-select-option.erp-selected {
    background: #eeeaff;
    color: #5d4bb9;
    font-weight: 750;
}

.erp-select-option i {
    flex-shrink: 0;
    font-size: 11px;
    color: #6957c8;
}

.exp-report-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 20px;
}

.exp-report-stat {
    position: relative;
    min-width: 0;
    overflow: hidden;
    padding: 19px;
    background: var(--erp-surface);
    border: 1px solid var(--erp-border);
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(27,35,60,.025);
    transition: transform .2s ease, box-shadow .2s ease;
}

.exp-report-stat:hover {
    transform: translateY(-3px);
    box-shadow: 0 9px 22px rgba(27,35,60,.065);
}

.exp-report-stat::after {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    width: 3px;
    height: 100%;
    background: var(--stat-accent, var(--erp-primary));
    opacity: .85;
}

.exp-report-stat:nth-child(1) { --stat-accent: #6957c8; }
.exp-report-stat:nth-child(2) { --stat-accent: #259c68; }
.exp-report-stat:nth-child(3) { --stat-accent: #d99739; }
.exp-report-stat:nth-child(4) { --stat-accent: #4384d5; }

.exp-report-stat-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}

.exp-report-stat-label {
    color: #818b9e;
    font-size: 11px;
    font-weight: 700;
}

.exp-report-stat-icon {
    flex-shrink: 0;
    width: 38px;
    height: 38px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 10px;
    font-size: 14px;
}

.exp-report-stat:nth-child(1) .exp-report-stat-icon {
    background: #f0edff;
    color: #6957c8;
}

.exp-report-stat:nth-child(2) .exp-report-stat-icon {
    background: #e9f8ef;
    color: #239b61;
}

.exp-report-stat:nth-child(3) .exp-report-stat-icon {
    background: #fff3e5;
    color: #d78b2d;
}

.exp-report-stat:nth-child(4) .exp-report-stat-icon {
    background: #eaf3ff;
    color: #4384d5;
}

.exp-report-stat-value {
    margin-top: 15px;
    color: #202a3d;
    font-size: 24px;
    line-height: 1.3;
    font-weight: 800;
    letter-spacing: -.7px;
    overflow-wrap: anywhere;
}

.exp-report-stat-note {
    margin-top: 6px;
    color: #9aa2b1;
    font-size: 10.5px;
    line-height: 1.5;
}

.exp-report-payment {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 15px;
    margin-bottom: 20px;
}

.exp-report-payment-card {
    min-width: 0;
    padding: 19px;
    background: #fff;
    border: 1px solid var(--erp-border);
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(27,35,60,.025);
}

.exp-report-payment-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
}

.exp-report-payment-title {
    color: #788296;
    font-size: 11px;
    font-weight: 750;
}

.exp-report-payment-amount {
    margin-top: 8px;
    color: #263148;
    font-size: 21px;
    font-weight: 800;
    letter-spacing: -.4px;
}

.exp-report-payment-percent {
    font-size: 11px;
    color: #929aaa;
}

.exp-report-progress {
    width: 100%;
    height: 7px;
    border-radius: 10px;
    background: #f0f1f5;
    overflow: hidden;
    margin-top: 15px;
}

.exp-report-progress span {
    display: block;
    height: 100%;
    border-radius: inherit;
    transition: width .4s ease;
}

.exp-report-paid-bar {
    background: linear-gradient(90deg, #239b61, #42bd83);
}

.exp-report-pending-bar {
    background: linear-gradient(90deg, #d78b2d, #edb65d);
}

.exp-report-chart-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.5fr) minmax(0, 1fr);
    gap: 16px;
    margin-bottom: 20px;
}

.exp-report-panel {
    min-width: 0;
    overflow: hidden;
    background: #fff;
    border: 1px solid var(--erp-border);
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(27,35,60,.025);
}

.exp-report-panel-header {
    min-height: 68px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 16px 19px;
    border-bottom: 1px solid #eef0f4;
}

.exp-report-panel-header h2 {
    margin: 0;
    color: #273147;
    font-size: 13px;
    font-weight: 800;
}

.exp-report-panel-header p {
    margin: 5px 0 0;
    color: #9aa2b0;
    font-size: 10.5px;
    line-height: 1.5;
}

.exp-report-panel-icon {
    flex-shrink: 0;
    width: 34px;
    height: 34px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 9px;
    background: #f2efff;
    color: #8273d0;
    font-size: 13px;
}

.exp-report-chart {
    position: relative;
    height: 295px;
    padding: 19px;
}

.exp-report-chart-small {
    height: 295px;
}

.exp-report-chart canvas {
    position: relative;
    z-index: 1;
}

.exp-report-bottom-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr);
    gap: 16px;
}

.exp-report-table-wrap {
    width: 100%;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}

.exp-report-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 540px;
}

.exp-report-table th {
    background: #f8f9fc;
    padding: 13px 15px;
    text-align: left;
    color: #8993a5;
    font-size: 9.5px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .5px;
    white-space: nowrap;
}

.exp-report-table td {
    padding: 14px 15px;
    border-top: 1px solid #f0f1f5;
    color: #596478;
    font-size: 11px;
    vertical-align: middle;
}

.exp-report-table tbody tr {
    transition: background .15s ease;
}

.exp-report-table tbody tr:hover {
    background: #fbfaff;
}

.exp-report-table td strong {
    color: #273147;
    font-weight: 750;
}

.exp-report-table .amount {
    color: #273147;
    font-weight: 800;
    white-space: nowrap;
}

.exp-report-status {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 6px 9px;
    border-radius: 20px;
    font-size: 9px;
    font-weight: 800;
    text-transform: capitalize;
}

.exp-report-status::before {
    content: '';
    width: 5px;
    height: 5px;
    border-radius: 50%;
    background: currentColor;
}

.exp-report-status.paid {
    color: #218957;
    background: #e9f8ef;
}

.exp-report-status.pending {
    color: #bd7a22;
    background: #fff3e2;
}

.exp-report-empty {
    padding: 35px 15px;
    text-align: center;
    color: #929aaa;
    font-size: 11px;
    line-height: 1.6;
}

.exp-report-empty i {
    display: block;
    font-size: 23px;
    color: #c5c0e8;
    margin-bottom: 10px;
}

.exp-report-category-list {
    padding: 5px 19px 15px;
}

.exp-report-category-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 13px 0;
    border-bottom: 1px solid #f0f1f5;
}

.exp-report-category-row:last-child {
    border-bottom: 0;
}

.exp-report-category-name {
    color: #4f5b71;
    font-size: 11px;
    font-weight: 700;
    overflow-wrap: anywhere;
}

.exp-report-category-amount {
    color: #273147;
    font-size: 11px;
    font-weight: 800;
    white-space: nowrap;
}

.exp-report-category-share {
    color: #9aa2b0;
    font-size: 9.5px;
    margin-top: 4px;
}

/* FLATPICKR CALENDAR */

.flatpickr-calendar {
    z-index: 999990 !important;
    font-family: inherit !important;
    border: 1px solid #e7e3f6 !important;
    border-radius: 12px !important;
    box-shadow: 0 12px 35px rgba(30,25,65,.16) !important;
    overflow: hidden;
    max-width: calc(100vw - 20px) !important;
}

.flatpickr-calendar.open {
    display: inline-block;
}

.flatpickr-calendar.arrowTop::before,
.flatpickr-calendar.arrowTop::after,
.flatpickr-calendar.arrowBottom::before,
.flatpickr-calendar.arrowBottom::after {
    display: none !important;
}

.flatpickr-months {
    padding-top: 5px;
}

.flatpickr-current-month {
    font-size: 14px !important;
    font-weight: 700 !important;
}

.flatpickr-day {
    border-radius: 7px !important;
    max-width: 38px !important;
    height: 38px !important;
    line-height: 38px !important;
}

.flatpickr-day.selected,
.flatpickr-day.startRange,
.flatpickr-day.endRange {
    background: #6957c8 !important;
    border-color: #6957c8 !important;
}

.flatpickr-day.today {
    border-color: #6957c8 !important;
}

.flatpickr-day:hover {
    background: #f0edff !important;
    border-color: #f0edff !important;
    color: #5543b1 !important;
}

@media (max-width: 1150px) {
    .exp-report-filters {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .exp-report-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 850px) {
    .exp-report-page {
        padding: 18px;
    }

    .exp-report-chart-grid,
    .exp-report-bottom-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 600px) {
    .exp-report-page {
        padding: 15px 12px;
    }

    .exp-report-heading {
        margin-bottom: 19px;
    }

    .exp-report-heading h1 {
        font-size: 23px;
    }

    .exp-report-actions {
        width: 100%;
    }

    .exp-report-actions a {
        flex: 1;
        padding: 0 10px;
    }

    .exp-report-filters {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 11px;
        padding: 14px;
    }

    .exp-report-filter-buttons {
        grid-column: 1 / -1;
    }

    .exp-report-filter-buttons button {
        flex: 1;
    }

    .exp-report-stats {
        gap: 10px;
    }

    .exp-report-stat {
        padding: 15px;
    }

    .exp-report-stat-value {
        font-size: 20px;
    }

    .exp-report-stat-icon {
        width: 33px;
        height: 33px;
    }

    .exp-report-payment {
        grid-template-columns: 1fr;
        gap: 10px;
    }

    .exp-report-chart {
        height: 260px;
        padding: 13px;
    }

    .exp-report-panel-header {
        padding: 15px;
    }

    .exp-report-category-list {
        padding-left: 15px;
        padding-right: 15px;
    }

    .erp-select-menu {
        border-radius: 10px;
        padding: 5px;
    }

    .erp-select-option {
        min-height: 44px;
        font-size: 13px;
        padding: 10px 12px;
    }

    .flatpickr-calendar {
        width: min(307px, calc(100vw - 20px)) !important;
        left: 10px !important;
        right: auto !important;
        margin: 0 auto !important;
        font-size: 12px !important;
    }

    .flatpickr-innerContainer,
    .flatpickr-rContainer,
    .flatpickr-days {
        width: 100% !important;
    }

    .flatpickr-day {
        max-width: calc(100% / 7) !important;
        height: 36px !important;
        line-height: 36px !important;
    }
}

@media (max-width: 370px) {
    .exp-report-filters,
    .exp-report-stats {
        grid-template-columns: 1fr;
    }

    .exp-report-filter-buttons {
        grid-column: auto;
    }

    .exp-report-stat-value {
        font-size: 22px;
    }

    .exp-report-period {
        font-size: 10px;
    }
}

/* Reduced motion */

@media (prefers-reduced-motion: reduce) {
    .exp-report-page *,
    .exp-report-page *::before,
    .exp-report-page *::after {
        scroll-behavior: auto !important;
        transition-duration: .01ms !important;
    }
}
</style>

<div class="exp-report-page">

    <div class="exp-report-heading">
        <div class="exp-report-heading-main">
            <div class="exp-report-eyebrow">
                <i class="fa-solid fa-chart-pie"></i>
                Financial Intelligence
            </div>

            <h1>Expense Reports &amp; Analytics</h1>

            <p>
                Monitor operational spending, analyse expense patterns and review payment performance.
            </p>

            <div class="exp-report-period">
                <i class="fa-regular fa-calendar"></i>
                Reporting period:
                <strong>
                    <?= date('d M Y', strtotime($startDate)); ?>
                    –
                    <?= date('d M Y', strtotime($endDate)); ?>
                </strong>
            </div>
        </div>

        <div class="exp-report-actions">
            <a href="<?= expenseReportsEscape($baseUrl); ?>index.php" class="exp-report-btn exp-report-btn-light">
                <i class="fa-solid fa-arrow-left"></i>
                Expense List
            </a>

            <a href="<?= expenseReportsEscape($exportUrl); ?>" class="exp-report-btn exp-report-btn-primary">
                <i class="fa-solid fa-file-pdf"></i>
                Export PDF
            </a>
        </div>
    </div>

    <form method="GET" class="exp-report-filters">

        <div class="exp-report-filter-heading">
            <i class="fa-solid fa-sliders"></i>
            Report Filters
        </div>

        <div class="exp-report-field">
            <label for="erp-start-date">From Date</label>
            <input
                type="date"
                id="erp-start-date"
                name="start_date"
                value="<?= expenseReportsEscape($startDate); ?>"
                autocomplete="off"
            >
        </div>

        <div class="exp-report-field">
            <label for="erp-end-date">To Date</label>
            <input
                type="date"
                id="erp-end-date"
                name="end_date"
                value="<?= expenseReportsEscape($endDate); ?>"
                autocomplete="off"
            >
        </div>

        <div class="exp-report-field">
            <label for="erp-category">Expense Category</label>
            <select name="category" id="erp-category">
                <option value="">All Categories</option>

                <?php foreach ($categories as $category): ?>
                    <option
                        value="<?= expenseReportsEscape($category); ?>"
                        <?= $categoryFilter === $category ? 'selected' : ''; ?>
                    >
                        <?= expenseReportsEscape($category); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="exp-report-field">
            <label for="erp-status">Payment Status</label>
            <select name="status" id="erp-status">
                <option value="">All Statuses</option>
                <option value="paid" <?= $statusFilter === 'paid' ? 'selected' : ''; ?>>Paid</option>
                <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : ''; ?>>Pending</option>
            </select>
        </div>

        <div class="exp-report-filter-buttons">
            <button type="submit">
                <i class="fa-solid fa-filter"></i>
                Apply Filters
            </button>

            <a href="<?= expenseReportsEscape($baseUrl); ?>reports.php" title="Reset filters">
                <i class="fa-solid fa-rotate-left"></i>
            </a>
        </div>

    </form>

    <div class="exp-report-stats">

        <div class="exp-report-stat">
            <div class="exp-report-stat-top">
                <span class="exp-report-stat-label">Total Expenses</span>
                <span class="exp-report-stat-icon"><i class="fa-solid fa-wallet"></i></span>
            </div>
            <div class="exp-report-stat-value"><?= expenseReportsMoney($summary['total']); ?></div>
            <div class="exp-report-stat-note">Total recorded spending in this period</div>
        </div>

        <div class="exp-report-stat">
            <div class="exp-report-stat-top">
                <span class="exp-report-stat-label">Paid Amount</span>
                <span class="exp-report-stat-icon"><i class="fa-solid fa-circle-check"></i></span>
            </div>
            <div class="exp-report-stat-value"><?= expenseReportsMoney($summary['paid']); ?></div>
            <div class="exp-report-stat-note">Payments successfully settled</div>
        </div>

        <div class="exp-report-stat">
            <div class="exp-report-stat-top">
                <span class="exp-report-stat-label">Pending Amount</span>
                <span class="exp-report-stat-icon"><i class="fa-solid fa-clock"></i></span>
            </div>
            <div class="exp-report-stat-value"><?= expenseReportsMoney($summary['pending']); ?></div>
            <div class="exp-report-stat-note">Payments awaiting settlement</div>
        </div>

        <div class="exp-report-stat">
            <div class="exp-report-stat-top">
                <span class="exp-report-stat-label">Average Expense</span>
                <span class="exp-report-stat-icon"><i class="fa-solid fa-chart-line"></i></span>
            </div>
            <div class="exp-report-stat-value"><?= expenseReportsMoney($summary['average']); ?></div>
            <div class="exp-report-stat-note">
                <?= number_format($summary['count']); ?> expense records
            </div>
        </div>

    </div>

    <div class="exp-report-payment">

        <div class="exp-report-payment-card">
            <div class="exp-report-payment-top">
                <div>
                    <div class="exp-report-payment-title">Paid Payment Ratio</div>
                    <div class="exp-report-payment-amount"><?= number_format($paidPercentage, 1); ?>%</div>
                </div>
                <span class="exp-report-stat-icon" style="background:#e9f8ef;color:#239b61;">
                    <i class="fa-solid fa-check"></i>
                </span>
            </div>

            <div class="exp-report-progress">
                <span class="exp-report-paid-bar" style="width:<?= min(100, max(0, $paidPercentage)); ?>%"></span>
            </div>
        </div>

        <div class="exp-report-payment-card">
            <div class="exp-report-payment-top">
                <div>
                    <div class="exp-report-payment-title">Pending Payment Ratio</div>
                    <div class="exp-report-payment-amount"><?= number_format($pendingPercentage, 1); ?>%</div>
                </div>
                <span class="exp-report-stat-icon" style="background:#fff3e5;color:#d78b2d;">
                    <i class="fa-solid fa-hourglass-half"></i>
                </span>
            </div>

            <div class="exp-report-progress">
                <span class="exp-report-pending-bar" style="width:<?= min(100, max(0, $pendingPercentage)); ?>%"></span>
            </div>
        </div>

    </div>

    <div class="exp-report-chart-grid">

        <section class="exp-report-panel">
            <div class="exp-report-panel-header">
                <div>
                    <h2>Monthly Expense Trend</h2>
                    <p>Monthly spending across the selected reporting period</p>
                </div>
                <span class="exp-report-panel-icon">
                    <i class="fa-solid fa-chart-area"></i>
                </span>
            </div>

            <div class="exp-report-chart">
                <canvas id="monthlyExpenseChart"></canvas>

                <?php if (empty($monthlyValues)): ?>
                    <div class="exp-report-empty" id="monthlyChartEmpty">
                        <i class="fa-solid fa-chart-line"></i>
                        No monthly expense data for this period.
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <section class="exp-report-panel">
            <div class="exp-report-panel-header">
                <div>
                    <h2>Category Distribution</h2>
                    <p>Expense contribution by category</p>
                </div>
                <span class="exp-report-panel-icon">
                    <i class="fa-solid fa-chart-pie"></i>
                </span>
            </div>

            <div class="exp-report-chart exp-report-chart-small">
                <canvas id="categoryExpenseChart"></canvas>

                <?php if (empty($categoryValues)): ?>
                    <div class="exp-report-empty">
                        <i class="fa-solid fa-chart-pie"></i>
                        No category data available.
                    </div>
                <?php endif; ?>
            </div>
        </section>

    </div>

    <div class="exp-report-bottom-grid">

        <section class="exp-report-panel">
            <div class="exp-report-panel-header">
                <div>
                    <h2>Highest Expense Records</h2>
                    <p>Top 8 expenses by recorded amount</p>
                </div>
                <span class="exp-report-panel-icon">
                    <i class="fa-solid fa-ranking-star"></i>
                </span>
            </div>

            <div class="exp-report-table-wrap">
                <table class="exp-report-table">
                    <thead>
                        <tr>
                            <th>Expense</th>
                            <th>Category</th>
                            <th>Date</th>
                            <th>Amount</th>
                            <th>Status</th>
                        </tr>
                    </thead>

                    <tbody>
                    <?php if (!empty($topExpenses)): ?>
                        <?php foreach ($topExpenses as $expense): ?>
                            <tr>
                                <td>
                                    <strong><?= expenseReportsEscape($expense['title']); ?></strong>
                                </td>

                                <td><?= expenseReportsEscape($expense['category']); ?></td>

                                <td><?= date('d M Y', strtotime($expense['expense_date'])); ?></td>

                                <td class="amount"><?= expenseReportsMoney($expense['amount']); ?></td>

                                <td>
                                    <span class="exp-report-status <?= expenseReportsEscape($expense['status']); ?>">
                                        <?= expenseReportsEscape($expense['status']); ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5">
                                <div class="exp-report-empty">
                                    <i class="fa-solid fa-receipt"></i>
                                    No expense records found for the selected filters.
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="exp-report-panel">
            <div class="exp-report-panel-header">
                <div>
                    <h2>Category Performance</h2>
                    <p>Categories ranked by total spending</p>
                </div>
                <span class="exp-report-panel-icon">
                    <i class="fa-solid fa-layer-group"></i>
                </span>
            </div>

            <div class="exp-report-category-list">
                <?php if (!empty($categoryLabels)): ?>
                    <?php foreach ($categoryLabels as $index => $categoryName): ?>
                        <?php
                        $categoryAmount = $categoryValues[$index];
                        $categoryShare = $summary['total'] > 0
                            ? ($categoryAmount / $summary['total']) * 100
                            : 0;
                        ?>

                        <div class="exp-report-category-row">
                            <div>
                                <div class="exp-report-category-name">
                                    <?= expenseReportsEscape($categoryName); ?>
                                </div>
                                <div class="exp-report-category-share">
                                    <?= number_format($categoryShare, 1); ?>% of filtered total
                                </div>
                            </div>

                            <div class="exp-report-category-amount">
                                <?= expenseReportsMoney($categoryAmount); ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="exp-report-empty">
                        <i class="fa-solid fa-layer-group"></i>
                        No category breakdown available.
                    </div>
                <?php endif; ?>
            </div>
        </section>

    </div>

</div>

<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<!-- Flatpickr calendar -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {

    /* =====================================================
       RESPONSIVE CUSTOM DROPDOWNS
       Native select remains the actual form control.
    ===================================================== */

    (function initResponsiveDropdowns() {

        const selects = document.querySelectorAll(
            '.exp-report-filters select'
        );

        let activeDropdown = null;

        function closeDropdown(restoreFocus = false) {
            if (!activeDropdown) return;

            const current = activeDropdown;

            current.menu.classList.remove('erp-open');
            current.trigger.setAttribute('aria-expanded', 'false');

            if (current.trigger.parentNode) {
                current.trigger.parentNode.classList.remove('erp-select-active');
            }

            if (restoreFocus) {
                current.trigger.focus();
            }

            activeDropdown = null;
        }

        function updateDropdownPosition(dropdown) {

            if (!dropdown || !dropdown.menu.classList.contains('erp-open')) {
                return;
            }

            const triggerRect = dropdown.trigger.getBoundingClientRect();
            const viewportWidth = window.innerWidth;
            const viewportHeight = window.innerHeight;

            const margin = 10;
            const gap = 6;

            const menuWidth = Math.min(
                Math.max(triggerRect.width, 190),
                viewportWidth - (margin * 2)
            );

            let left = triggerRect.left;

            if (left + menuWidth > viewportWidth - margin) {
                left = viewportWidth - menuWidth - margin;
            }

            left = Math.max(margin, left);

            const spaceBelow = viewportHeight - triggerRect.bottom - margin - gap;
            const spaceAbove = triggerRect.top - margin - gap;

            const openAbove = spaceBelow < 180 && spaceAbove > spaceBelow;

            const availableHeight = Math.max(
                100,
                openAbove ? spaceAbove : spaceBelow
            );

            dropdown.menu.style.width = menuWidth + 'px';
            dropdown.menu.style.left = left + 'px';
            dropdown.menu.style.maxHeight = Math.min(280, availableHeight) + 'px';

            if (openAbove) {
                dropdown.menu.style.top = 'auto';
                dropdown.menu.style.bottom =
                    (viewportHeight - triggerRect.top + gap) + 'px';
            } else {
                dropdown.menu.style.bottom = 'auto';
                dropdown.menu.style.top =
                    (triggerRect.bottom + gap) + 'px';
            }
        }

        function highlightOption(dropdown, index) {

            const options = dropdown.optionButtons;

            if (!options.length) return;

            index = Math.max(0, Math.min(index, options.length - 1));

            dropdown.highlightedIndex = index;

            options.forEach(function(option, optionIndex) {
                const isHighlighted = optionIndex === index;

                option.classList.toggle('erp-highlighted', isHighlighted);
                option.setAttribute(
                    'aria-selected',
                    isHighlighted ? 'true' : 'false'
                );
            });

            options[index].scrollIntoView({
                block: 'nearest'
            });
        }

        function selectOption(dropdown, optionIndex) {

            const option = dropdown.select.options[optionIndex];

            if (!option || option.disabled) return;

            dropdown.select.selectedIndex = optionIndex;

            dropdown.select.dispatchEvent(
                new Event('change', { bubbles: true })
            );

            updateTriggerLabel(dropdown);
            closeDropdown(true);
        }

        function updateTriggerLabel(dropdown) {

            const selectedOption = dropdown.select.options[
                dropdown.select.selectedIndex
            ];

            const label = selectedOption
                ? selectedOption.textContent.trim()
                : 'Select an option';

            dropdown.valueLabel.textContent = label;

            dropdown.optionButtons.forEach(function(button, index) {

                const selected = index === dropdown.select.selectedIndex;

                button.classList.toggle('erp-selected', selected);

                button.innerHTML = '';

                const text = document.createElement('span');
                text.textContent = dropdown.select.options[index].textContent.trim();

                button.appendChild(text);

                if (selected) {
                    const icon = document.createElement('i');
                    icon.className = 'fa-solid fa-check';
                    button.appendChild(icon);
                }
            });
        }

        function openDropdown(dropdown) {

            if (activeDropdown && activeDropdown !== dropdown) {
                closeDropdown(false);
            }

            activeDropdown = dropdown;

            dropdown.menu.classList.add('erp-open');
            dropdown.trigger.setAttribute('aria-expanded', 'true');

            updateDropdownPosition(dropdown);

            let selectedIndex = dropdown.select.selectedIndex;

            if (selectedIndex < 0) {
                selectedIndex = 0;
            }

            highlightOption(dropdown, selectedIndex);

            if (dropdown.optionButtons[selectedIndex]) {
                dropdown.optionButtons[selectedIndex].focus({
                    preventScroll: true
                });
            }
        }

        selects.forEach(function(select, selectIndex) {

            if (select.dataset.erpCustomReady === '1') {
                return;
            }

            select.dataset.erpCustomReady = '1';

            const wrapper = document.createElement('div');
            wrapper.className = 'erp-select-wrapper';

            select.parentNode.insertBefore(wrapper, select);
            wrapper.appendChild(select);

            select.classList.add('erp-native-select-hidden');
            select.setAttribute('tabindex', '-1');
            select.setAttribute('aria-hidden', 'true');

            const trigger = document.createElement('button');

            trigger.type = 'button';
            trigger.className = 'erp-select-trigger';
            trigger.setAttribute('aria-haspopup', 'listbox');
            trigger.setAttribute('aria-expanded', 'false');

            const valueLabel = document.createElement('span');
            valueLabel.className = 'erp-select-value';

            const arrow = document.createElement('i');
            arrow.className = 'fa-solid fa-chevron-down erp-select-arrow';

            trigger.appendChild(valueLabel);
            trigger.appendChild(arrow);

            wrapper.appendChild(trigger);

            const menu = document.createElement('div');
            menu.className = 'erp-select-menu';
            menu.setAttribute('role', 'listbox');

            menu.id = 'erp-select-menu-' + selectIndex;

            trigger.setAttribute('aria-controls', menu.id);

            const optionButtons = [];

            Array.from(select.options).forEach(function(option, index) {

                const button = document.createElement('button');

                button.type = 'button';
                button.className = 'erp-select-option';
                button.setAttribute('role', 'option');
                button.dataset.index = String(index);
                button.textContent = option.textContent.trim();

                if (option.disabled) {
                    button.disabled = true;
                }

                button.addEventListener('click', function() {
                    selectOption(dropdown, index);
                });

                button.addEventListener('keydown', function(event) {

                    if (event.key === 'ArrowDown') {
                        event.preventDefault();
                        highlightOption(
                            dropdown,
                            Math.min(dropdown.highlightedIndex + 1, optionButtons.length - 1)
                        );
                        optionButtons[dropdown.highlightedIndex].focus();
                    }

                    if (event.key === 'ArrowUp') {
                        event.preventDefault();
                        highlightOption(
                            dropdown,
                            Math.max(dropdown.highlightedIndex - 1, 0)
                        );
                        optionButtons[dropdown.highlightedIndex].focus();
                    }

                    if (event.key === 'Home') {
                        event.preventDefault();
                        highlightOption(dropdown, 0);
                        optionButtons[0].focus();
                    }

                    if (event.key === 'End') {
                        event.preventDefault();
                        highlightOption(dropdown, optionButtons.length - 1);
                        optionButtons[dropdown.highlightedIndex].focus();
                    }

                    if (event.key === 'Enter' || event.key === ' ') {
                        event.preventDefault();
                        selectOption(dropdown, index);
                    }

                    if (event.key === 'Escape') {
                        event.preventDefault();
                        closeDropdown(true);
                    }

                    if (event.key === 'Tab') {
                        closeDropdown(false);
                    }
                });

                menu.appendChild(button);
                optionButtons.push(button);
            });

            document.body.appendChild(menu);

            const dropdown = {
                select: select,
                wrapper: wrapper,
                trigger: trigger,
                menu: menu,
                valueLabel: valueLabel,
                optionButtons: optionButtons,
                highlightedIndex: 0
            };

            trigger.addEventListener('click', function() {

                if (activeDropdown === dropdown) {
                    closeDropdown(false);
                } else {
                    openDropdown(dropdown);
                }
            });

            trigger.addEventListener('keydown', function(event) {

                if (
                    event.key === 'ArrowDown' ||
                    event.key === 'Enter' ||
                    event.key === ' '
                ) {
                    event.preventDefault();
                    openDropdown(dropdown);
                }
            });

            select.addEventListener('change', function() {
                updateTriggerLabel(dropdown);
            });

            updateTriggerLabel(dropdown);
        });

        document.addEventListener('click', function(event) {

            if (!activeDropdown) return;

            const clickedTrigger = activeDropdown.trigger.contains(event.target);
            const clickedMenu = activeDropdown.menu.contains(event.target);

            if (!clickedTrigger && !clickedMenu) {
                closeDropdown(false);
            }
        });

        document.addEventListener('keydown', function(event) {

            if (event.key === 'Escape' && activeDropdown) {
                closeDropdown(true);
            }
        });

        window.addEventListener('resize', function() {

            if (activeDropdown) {
                updateDropdownPosition(activeDropdown);
            }
        });

        window.addEventListener('scroll', function() {

            if (activeDropdown) {
                updateDropdownPosition(activeDropdown);
            }
        }, true);

        if (window.visualViewport) {
            window.visualViewport.addEventListener('resize', function() {
                if (activeDropdown) {
                    updateDropdownPosition(activeDropdown);
                }
            });

            window.visualViewport.addEventListener('scroll', function() {
                if (activeDropdown) {
                    updateDropdownPosition(activeDropdown);
                }
            });
        }

    })();


    /* =====================================================
       RESPONSIVE DATE PICKERS
       Original submitted format remains Y-m-d.
    ===================================================== */

    (function initExpenseCalendars() {

        const dateInputs = document.querySelectorAll(
            '.exp-report-filters input[type="date"]'
        );

        if (typeof flatpickr === 'undefined') {
            console.warn('Flatpickr unavailable. Native date inputs will be used.');
            return;
        }

        dateInputs.forEach(function(input) {

            const instance = flatpickr(input, {
                dateFormat: 'Y-m-d',
                altInput: true,
                altFormat: 'd M Y',
                allowInput: true,
                disableMobile: true,
                clickOpens: true,
                monthSelectorType: 'static',
                animate: true,
                position: 'auto',
                appendTo: document.body,

                onReady: function(selectedDates, dateStr, instance) {
                    instance.altInput.classList.add('erp-calendar-input');
                    instance.altInput.setAttribute(
                        'placeholder',
                        'Select date'
                    );
                    instance.altInput.setAttribute(
                        'autocomplete',
                        'off'
                    );
                },

                onOpen: function(selectedDates, dateStr, instance) {
                    instance.calendarContainer.style.zIndex = '999990';

                    requestAnimationFrame(function() {

                        const calendar = instance.calendarContainer;
                        const rect = calendar.getBoundingClientRect();

                        const margin = 10;

                        if (window.innerWidth <= 600) {

                            calendar.style.position = 'fixed';
                            calendar.style.left = '10px';
                            calendar.style.right = '10px';
                            calendar.style.width = 'auto';
                            calendar.style.maxWidth = 'calc(100vw - 20px)';

                            const calendarHeight = rect.height;
                            const availableBelow =
                                window.innerHeight -
                                instance.altInput.getBoundingClientRect().bottom;

                            if (availableBelow < calendarHeight + 10) {
                                const top = Math.max(
                                    margin,
                                    instance.altInput.getBoundingClientRect().top -
                                    calendarHeight - 8
                                );

                                calendar.style.top = top + 'px';
                            } else {
                                const top = Math.min(
                                    window.innerHeight - calendarHeight - margin,
                                    instance.altInput.getBoundingClientRect().bottom + 6
                                );

                                calendar.style.top = Math.max(margin, top) + 'px';
                            }
                        }
                    });
                },

                onClose: function(selectedDates, dateStr, instance) {
                    instance.calendarContainer.style.left = '';
                    instance.calendarContainer.style.right = '';
                    instance.calendarContainer.style.top = '';
                    instance.calendarContainer.style.width = '';
                    instance.calendarContainer.style.position = '';
                    instance.calendarContainer.style.maxWidth = '';
                }
            });

        });

    })();


    /* =====================================================
       CHART.JS ANALYTICS
    ===================================================== */

    const monthlyLabels = <?= $chartMonthlyLabels ?: '[]'; ?>;
    const monthlyValues = <?= $chartMonthlyValues ?: '[]'; ?>;
    const categoryLabels = <?= $chartCategoryLabels ?: '[]'; ?>;
    const categoryValues = <?= $chartCategoryValues ?: '[]'; ?>;
    const statusLabels = <?= $chartStatusLabels ?: '[]'; ?>;
    const statusValues = <?= $chartStatusValues ?: '[]'; ?>;

    if (typeof Chart === 'undefined') {
        console.error('Chart.js could not be loaded.');
        return;
    }

    Chart.defaults.font.family = "'DM Sans', sans-serif";
    Chart.defaults.color = '#8992a3';

    const currency = function(value) {
        return '₹' + Number(value).toLocaleString('en-IN', {
            maximumFractionDigits: 0
        });
    };

    const monthlyCanvas = document.getElementById('monthlyExpenseChart');

    if (monthlyCanvas && monthlyValues.length) {

        new Chart(monthlyCanvas, {
            type: 'line',

            data: {
                labels: monthlyLabels,

                datasets: [{
                    label: 'Expenses',
                    data: monthlyValues,
                    borderColor: '#7664cf',
                    backgroundColor: 'rgba(118,100,207,.12)',
                    borderWidth: 2.5,
                    fill: true,
                    tension: .35,
                    pointRadius: 3,
                    pointHoverRadius: 6,
                    pointBackgroundColor: '#7664cf',
                    pointBorderColor: '#ffffff',
                    pointBorderWidth: 2
                }]
            },

            options: {
                responsive: true,
                maintainAspectRatio: false,

                interaction: {
                    intersect: false,
                    mode: 'index'
                },

                plugins: {
                    legend: {
                        display: false
                    },

                    tooltip: {
                        backgroundColor: '#25213d',
                        titleColor: '#ffffff',
                        bodyColor: '#f0edff',
                        padding: 11,
                        cornerRadius: 8,
                        displayColors: false,

                        callbacks: {
                            label: function(context) {
                                return ' ₹' + Number(context.raw).toLocaleString('en-IN', {
                                    minimumFractionDigits: 2,
                                    maximumFractionDigits: 2
                                });
                            }
                        }
                    }
                },

                scales: {
                    x: {
                        grid: {
                            display: false
                        },

                        border: {
                            display: false
                        },

                        ticks: {
                            maxRotation: 0,
                            autoSkip: true
                        }
                    },

                    y: {
                        beginAtZero: true,

                        grid: {
                            color: '#f0f1f5'
                        },

                        border: {
                            display: false
                        },

                        ticks: {
                            callback: function(value) {
                                return currency(value);
                            }
                        }
                    }
                }
            }
        });
    }

    const categoryCanvas = document.getElementById('categoryExpenseChart');

    if (categoryCanvas && categoryValues.length) {

        new Chart(categoryCanvas, {
            type: 'doughnut',

            data: {
                labels: categoryLabels,

                datasets: [{
                    data: categoryValues,

                    backgroundColor: [
                        '#7664cf',
                        '#3c9cba',
                        '#36a779',
                        '#e5a34c',
                        '#dc718b',
                        '#6b91d2',
                        '#9c7bc4',
                        '#8b9aab',
                        '#d28c5a',
                        '#5caaa3'
                    ],

                    borderWidth: 3,
                    borderColor: '#ffffff',
                    hoverOffset: 7
                }]
            },

            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '66%',

                plugins: {
                    legend: {
                        position: 'bottom',

                        labels: {
                            usePointStyle: true,
                            pointStyle: 'circle',
                            padding: 15,
                            boxWidth: 7,
                            font: {
                                size: 10
                            }
                        }
                    },

                    tooltip: {
                        backgroundColor: '#25213d',
                        titleColor: '#ffffff',
                        bodyColor: '#f0edff',
                        padding: 11,
                        cornerRadius: 8,

                        callbacks: {
                            label: function(context) {
                                return ' ' + context.label + ': ₹' +
                                    Number(context.raw).toLocaleString('en-IN', {
                                        minimumFractionDigits: 2,
                                        maximumFractionDigits: 2
                                    });
                            }
                        }
                    }
                }
            }
        });
    }

});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
