<?php
date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/../../includes/auth_check.php';

hotelLuxRequirePermission('expenses');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['expense_csrf_token'])) {
    $_SESSION['expense_csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['expense_csrf_token'];

$canManage = hotelLuxCanAccess('expenses_manage');
$canDelete = hotelLuxCanAccess('expenses_delete');

$baseUrl = '/hotel-booking/admin/modules/expenses/';

function expenseEscape($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function expenseMoney($amount)
{
    return '₹' . number_format((float)$amount, 2);
}

function expenseValidDate($date, $fallback)
{
    if (!is_string($date)) {
        return $fallback;
    }

    $parsed = DateTime::createFromFormat('!Y-m-d', $date);

    return ($parsed && $parsed->format('Y-m-d') === $date)
        ? $date
        : $fallback;
}

function expensePageUrl($pageNumber, $params, $baseUrl)
{
    $params['page'] = $pageNumber;

    return $baseUrl . '?' . http_build_query($params);
}

/*
|--------------------------------------------------------------------------
| FLASH MESSAGES
|--------------------------------------------------------------------------
*/

$expenseSuccess = $_SESSION['expense_flash_success'] ?? '';
$expenseError = $_SESSION['expense_flash_error'] ?? '';

unset(
    $_SESSION['expense_flash_success'],
    $_SESSION['expense_flash_error']
);

/*
|--------------------------------------------------------------------------
| FILTERS
|--------------------------------------------------------------------------
*/

$today = date('Y-m-d');
$firstDay = date('Y-m-01');

$startDate = expenseValidDate(
    $_GET['start_date'] ?? $firstDay,
    $firstDay
);

$endDate = expenseValidDate(
    $_GET['end_date'] ?? $today,
    $today
);

if ($startDate > $endDate) {
    [$startDate, $endDate] = [$endDate, $startDate];
}

$search = trim((string)($_GET['search'] ?? ''));
$categoryFilter = trim((string)($_GET['category'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));

$allowedStatuses = ['paid', 'pending'];

if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}

$perPage = 10;
$page = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * $perPage;

$searchPattern = '%' . $search . '%';

/*
|--------------------------------------------------------------------------
| CATEGORY OPTIONS
|--------------------------------------------------------------------------
*/

$categories = [];

$categoryQuery = $conn->query("
    SELECT DISTINCT e.category
    FROM expenses AS e
    WHERE e.category IS NOT NULL
      AND e.category != ''
    ORDER BY e.category ASC
");

if ($categoryQuery) {
    while ($row = $categoryQuery->fetch_assoc()) {
        $categories[] = $row['category'];
    }
}

/*
|--------------------------------------------------------------------------
| SUMMARY STATISTICS
|--------------------------------------------------------------------------
*/

$summary = [
    'total' => 0,
    'paid' => 0,
    'pending' => 0,
    'count' => 0
];

$summarySql = "
    SELECT
        COALESCE(SUM(e.amount), 0) AS total_amount,

        COALESCE(
            SUM(
                CASE
                    WHEN e.status = 'paid' THEN e.amount
                    ELSE 0
                END
            ), 0
        ) AS paid_amount,

        COALESCE(
            SUM(
                CASE
                    WHEN e.status = 'pending' THEN e.amount
                    ELSE 0
                END
            ), 0
        ) AS pending_amount,

        COUNT(e.id) AS total_count

    FROM expenses AS e

    WHERE e.expense_date BETWEEN ? AND ?
";

$summaryStmt = $conn->prepare($summarySql);

if (!$summaryStmt) {
    die('Unable to prepare expense summary query.');
}

$summaryStmt->bind_param('ss', $startDate, $endDate);
$summaryStmt->execute();

$summaryResult = $summaryStmt->get_result();

if ($summaryResult && $summaryResult->num_rows > 0) {
    $summaryRow = $summaryResult->fetch_assoc();

    $summary['total'] = $summaryRow['total_amount'];
    $summary['paid'] = $summaryRow['paid_amount'];
    $summary['pending'] = $summaryRow['pending_amount'];
    $summary['count'] = $summaryRow['total_count'];
}

$summaryStmt->close();

/*
|--------------------------------------------------------------------------
| EXPENSE RECORD COUNT
|--------------------------------------------------------------------------
*/

$countSql = "
    SELECT COUNT(e.id) AS total_records

    FROM expenses AS e

    LEFT JOIN admins AS a
        ON a.id = e.recorded_by

    WHERE e.expense_date BETWEEN ? AND ?

      AND (? = '' OR e.category = ?)

      AND (? = '' OR e.status = ?)

      AND (
          ? = ''
          OR e.title LIKE ?
          OR e.description LIKE ?
      )
";

$countStmt = $conn->prepare($countSql);

if (!$countStmt) {
    die('Unable to prepare expense count query.');
}

$countStmt->bind_param(
    'sssssssss',
    $startDate,
    $endDate,
    $categoryFilter,
    $categoryFilter,
    $statusFilter,
    $statusFilter,
    $search,
    $searchPattern,
    $searchPattern
);

$countStmt->execute();

$countResult = $countStmt->get_result();
$countRow = $countResult->fetch_assoc();

$totalRecords = (int)($countRow['total_records'] ?? 0);

$countStmt->close();

$totalPages = max(1, (int)ceil($totalRecords / $perPage));

if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

/*
|--------------------------------------------------------------------------
| FETCH EXPENSE RECORDS
|--------------------------------------------------------------------------
*/

$listSql = "
    SELECT
        e.id,
        e.expense_date,
        e.category,
        e.title,
        e.description,
        e.amount,
        e.payment_method,
        e.reference_no,
        e.status,
        e.recorded_by,
        e.created_at,
        e.updated_at,

        a.name AS recorder_name

    FROM expenses AS e

    LEFT JOIN admins AS a
        ON a.id = e.recorded_by

    WHERE e.expense_date BETWEEN ? AND ?

      AND (? = '' OR e.category = ?)

      AND (? = '' OR e.status = ?)

      AND (
          ? = ''
          OR e.title LIKE ?
          OR e.description LIKE ?
      )

    ORDER BY e.expense_date DESC, e.id DESC

    LIMIT ? OFFSET ?
";

$listStmt = $conn->prepare($listSql);

if (!$listStmt) {
    die('Unable to prepare expense listing query.');
}

$listStmt->bind_param(
    'sssssssssii',
    $startDate,
    $endDate,
    $categoryFilter,
    $categoryFilter,
    $statusFilter,
    $statusFilter,
    $search,
    $searchPattern,
    $searchPattern,
    $perPage,
    $offset
);

$listStmt->execute();

$expensesResult = $listStmt->get_result();

/*
|--------------------------------------------------------------------------
| PAGINATION URL
|--------------------------------------------------------------------------
*/

$queryParams = [
    'start_date' => $startDate,
    'end_date' => $endDate,
    'search' => $search,
    'category' => $categoryFilter,
    'status' => $statusFilter
];

require_once __DIR__ . '/../../includes/header.php';
?>

<!-- Flatpickr calendar stylesheet -->
<link
    rel="stylesheet"
    href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css"
>

<style>
/* =========================================================
   HOTEL LUX - PREMIUM EXPENSE MANAGEMENT
========================================================= */

.expense-page {
    --ex-primary: #6957c8;
    --ex-primary-dark: #5543b2;
    --ex-primary-soft: #f1efff;
    --ex-text: #20283a;
    --ex-muted: #8490a2;
    --ex-border: #eaecf2;
    --ex-surface: #ffffff;

    max-width: 1600px;
    margin: 0 auto;
    padding: 28px;
    color: var(--ex-text);
    font-family: inherit;
}

.expense-page *,
.expense-page *::before,
.expense-page *::after {
    box-sizing: border-box;
}

/* HEADER */

.ex-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 24px;
    margin-bottom: 27px;
}

.ex-header-content {
    min-width: 0;
}

.ex-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    color: var(--ex-primary);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.2px;
    text-transform: uppercase;
    margin-bottom: 9px;
}

.ex-eyebrow::before {
    content: "";
    width: 19px;
    height: 2px;
    background: var(--ex-primary);
    border-radius: 5px;
}

.ex-header h1 {
    margin: 0;
    color: #1d2639;
    font-size: 28px;
    line-height: 1.25;
    font-weight: 800;
    letter-spacing: -.9px;
}

.ex-header-description {
    margin: 8px 0 0;
    color: #8993a4;
    font-size: 13px;
    line-height: 1.6;
}

.ex-header-meta {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 9px;
    margin-top: 16px;
}

.ex-period {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    min-height: 35px;
    padding: 0 12px;
    border: 1px solid var(--ex-border);
    border-radius: 8px;
    background: #fff;
    color: #7b8597;
    font-size: 11px;
}

.ex-period i {
    color: var(--ex-primary);
}

.ex-period strong {
    color: #394357;
    font-weight: 700;
}

.ex-primary-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    min-height: 43px;
    padding: 0 18px;
    border: 1px solid var(--ex-primary);
    border-radius: 9px;
    background: var(--ex-primary);
    color: #fff !important;
    text-decoration: none !important;
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
    box-shadow: 0 5px 14px rgba(105, 87, 200, .17);
    transition: .2s ease;
}

.ex-primary-btn:hover {
    background: var(--ex-primary-dark);
    border-color: var(--ex-primary-dark);
    transform: translateY(-2px);
    box-shadow: 0 8px 19px rgba(105, 87, 200, .23);
}

/* ALERTS */

.ex-alert {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 14px 16px;
    margin-bottom: 18px;
    border: 1px solid transparent;
    border-radius: 10px;
    font-size: 12px;
    line-height: 1.6;
}

.ex-alert-icon {
    width: 24px;
    height: 24px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    border-radius: 50%;
    font-size: 11px;
}

.ex-alert strong {
    font-weight: 750;
}

.ex-alert-success {
    background: #f0faf4;
    border-color: #d5efdf;
    color: #247849;
}

.ex-alert-success .ex-alert-icon {
    background: #d9f3e3;
}

.ex-alert-error {
    background: #fff4f4;
    border-color: #f5d9dc;
    color: #b63848;
}

.ex-alert-error .ex-alert-icon {
    background: #ffe1e4;
}

/* SUMMARY CARDS */

.ex-summary {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 25px;
}

.ex-stat {
    position: relative;
    min-width: 0;
    padding: 20px;
    overflow: hidden;
    background: var(--ex-surface);
    border: 1px solid var(--ex-border);
    border-radius: 12px;
    transition: transform .2s ease, box-shadow .2s ease;
}

.ex-stat:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 26px rgba(31, 41, 65, .065);
}

.ex-stat::after {
    content: "";
    position: absolute;
    right: -22px;
    bottom: -35px;
    width: 100px;
    height: 100px;
    border-radius: 50%;
    background: var(--ex-stat-soft);
    opacity: .55;
    pointer-events: none;
}

.ex-stat-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}

.ex-stat-label {
    color: #788497;
    font-size: 11px;
    font-weight: 700;
}

.ex-stat-icon {
    position: relative;
    z-index: 1;
    width: 39px;
    height: 39px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    border-radius: 10px;
    background: var(--ex-stat-soft);
    color: var(--ex-stat-color);
    font-size: 15px;
}

.ex-stat-value {
    position: relative;
    z-index: 1;
    margin-top: 17px;
    color: #20283a;
    font-size: 25px;
    line-height: 1.25;
    font-weight: 800;
    letter-spacing: -.7px;
    overflow-wrap: anywhere;
}

.ex-stat-note {
    position: relative;
    z-index: 1;
    margin-top: 7px;
    color: #a0a8b5;
    font-size: 10px;
    line-height: 1.5;
}

.ex-stat-purple {
    --ex-stat-color: #6957c8;
    --ex-stat-soft: #f0edff;
}

.ex-stat-green {
    --ex-stat-color: #239764;
    --ex-stat-soft: #e9f8f0;
}

.ex-stat-orange {
    --ex-stat-color: #d58a2d;
    --ex-stat-soft: #fff4e7;
}

.ex-stat-blue {
    --ex-stat-color: #4384d5;
    --ex-stat-soft: #eaf3ff;
}

/* MAIN PANEL */

.ex-panel {
    overflow: visible;
    background: #fff;
    border: 1px solid var(--ex-border);
    border-radius: 13px;
    box-shadow: 0 3px 12px rgba(30, 40, 65, .018);
}

.ex-panel-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    padding: 21px 23px;
    border-bottom: 1px solid #edf0f4;
}

.ex-panel-title {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
}

.ex-panel-title-icon {
    width: 39px;
    height: 39px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    border-radius: 10px;
    background: var(--ex-primary-soft);
    color: var(--ex-primary);
    font-size: 14px;
}

.ex-panel-header h2 {
    margin: 0;
    color: #253047;
    font-size: 15px;
    font-weight: 800;
}

.ex-panel-header p {
    margin: 5px 0 0;
    color: #98a1b0;
    font-size: 11px;
}

.ex-record-count {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 8px 11px;
    border: 1px solid #e8e3ff;
    border-radius: 7px;
    background: #f6f4ff;
    color: #6957c8;
    font-size: 10px;
    font-weight: 750;
    white-space: nowrap;
}

/* FILTERS */

.ex-filters {
    display: grid;
    grid-template-columns: minmax(190px, 1.55fr) repeat(4, minmax(115px, 1fr)) auto;
    align-items: end;
    gap: 12px;
    padding: 18px 22px;
    background: #fbfbfd;
    border-bottom: 1px solid #edf0f4;
    position: relative;
    z-index: 5;
}

.ex-field {
    min-width: 0;
    position: relative;
}

.ex-field label {
    display: block;
    margin-bottom: 7px;
    color: #687487;
    font-size: 10px;
    font-weight: 750;
}

.ex-field input,
.ex-field select {
    display: block;
    width: 100%;
    height: 40px;
    padding: 0 11px;
    outline: none;
    border: 1px solid #e3e6ed;
    border-radius: 7px;
    background: #fff;
    color: #354156;
    font-family: inherit;
    font-size: 11px;
    transition: border-color .2s, box-shadow .2s;
}

.ex-field input::placeholder {
    color: #aab1bd;
}

.ex-field input:focus,
.ex-field select:focus {
    border-color: #9b8de0;
    box-shadow: 0 0 0 3px rgba(105, 87, 200, .09);
}

/* Hide original select but keep it inside the form for submission */

.ex-native-select {
    position: absolute !important;
    width: 1px !important;
    height: 1px !important;
    padding: 0 !important;
    margin: -1px !important;
    overflow: hidden !important;
    clip: rect(0, 0, 0, 0) !important;
    white-space: nowrap !important;
    border: 0 !important;
    opacity: 0 !important;
    pointer-events: none !important;
}

/* CUSTOM DROPDOWN */

.ex-custom-select {
    position: relative;
    width: 100%;
    min-width: 0;
}

.ex-custom-select-trigger {
    width: 100%;
    min-height: 40px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 0 11px;
    border: 1px solid #e3e6ed;
    border-radius: 7px;
    background: #fff;
    color: #354156;
    font-family: inherit;
    font-size: 11px;
    font-weight: 600;
    text-align: left;
    cursor: pointer;
    transition: border-color .2s, box-shadow .2s, background .2s;
}

.ex-custom-select-trigger:hover {
    border-color: #cfc7f5;
}

.ex-custom-select.is-open .ex-custom-select-trigger,
.ex-custom-select-trigger:focus-visible {
    outline: none;
    border-color: #9b8de0;
    box-shadow: 0 0 0 3px rgba(105, 87, 200, .09);
}

.ex-custom-select-trigger-text {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.ex-custom-select-trigger i {
    flex-shrink: 0;
    color: #8c96a7;
    font-size: 10px;
    transition: transform .2s ease;
}

.ex-custom-select.is-open .ex-custom-select-trigger i {
    transform: rotate(180deg);
}

.ex-custom-select-menu {
    position: absolute;
    top: calc(100% + 7px);
    left: 0;
    right: 0;
    z-index: 10050;
    display: none;
    max-height: 250px;
    overflow-y: auto;
    overscroll-behavior: contain;
    padding: 5px;
    border: 1px solid #e8e5f1;
    border-radius: 9px;
    background: #fff;
    box-shadow: 0 12px 32px rgba(35, 30, 70, .15);
}

.ex-custom-select.is-open .ex-custom-select-menu {
    display: block;
}

.ex-custom-select-option {
    width: 100%;
    min-height: 37px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 8px 10px;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: #596477;
    font-family: inherit;
    font-size: 11px;
    text-align: left;
    cursor: pointer;
    transition: background .15s, color .15s;
}

.ex-custom-select-option:hover,
.ex-custom-select-option.is-highlighted {
    background: #f5f3ff;
    color: #5e4db8;
}

.ex-custom-select-option.is-selected {
    background: #f0edff;
    color: #5d4bb9;
    font-weight: 750;
}

.ex-custom-select-option i {
    color: #6957c8;
    font-size: 10px;
}

.ex-custom-select-menu::-webkit-scrollbar {
    width: 5px;
}

.ex-custom-select-menu::-webkit-scrollbar-thumb {
    background: #d8d3e9;
    border-radius: 10px;
}

.ex-filter-actions {
    display: flex;
    align-items: center;
    gap: 7px;
}

.ex-filter-btn {
    height: 40px;
    padding: 0 14px;
    border: 1px solid var(--ex-primary);
    border-radius: 7px;
    background: var(--ex-primary);
    color: #fff;
    font-family: inherit;
    font-size: 11px;
    font-weight: 700;
    cursor: pointer;
    white-space: nowrap;
    transition: .2s ease;
}

.ex-filter-btn:hover {
    background: var(--ex-primary-dark);
    border-color: var(--ex-primary-dark);
}

.ex-reset-btn {
    width: 40px;
    height: 40px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    border: 1px solid #e3e6ed;
    border-radius: 7px;
    background: #fff;
    color: #788396;
    text-decoration: none;
    transition: .2s ease;
}

.ex-reset-btn:hover {
    color: var(--ex-primary);
    border-color: #d9d2ff;
    background: #f5f3ff;
}

/* DATE INPUT */

.ex-date-input {
    cursor: pointer;
    background: #fff !important;
    padding-right: 32px !important;
}

.ex-date-field {
    position: relative;
}

.ex-date-field::after {
    content: "\f073";
    position: absolute;
    right: 12px;
    bottom: 13px;
    color: #8c82c5;
    font-family: "Font Awesome 6 Free";
    font-weight: 400;
    font-size: 12px;
    pointer-events: none;
}

/* FLATPICKR CALENDAR */

.flatpickr-calendar {
    z-index: 1000000 !important;
    width: 307px;
    max-width: calc(100vw - 20px);
    box-sizing: border-box;
    font-family: inherit;
    border: 1px solid #e9e5f2 !important;
    border-radius: 12px !important;
    box-shadow: 0 14px 38px rgba(35, 30, 70, .18) !important;
    overflow: hidden;
}

.flatpickr-calendar.open {
    z-index: 1000000 !important;
}

.flatpickr-months {
    padding-top: 5px;
}

.flatpickr-current-month {
    font-size: 14px !important;
    font-weight: 750 !important;
}

.flatpickr-weekdays {
    background: #f8f7fc !important;
}

span.flatpickr-weekday {
    background: #f8f7fc !important;
    color: #7d8495 !important;
    font-size: 10px !important;
    font-weight: 750 !important;
}

.flatpickr-day {
    max-width: 36px;
    height: 36px;
    line-height: 36px;
    border-radius: 8px !important;
    color: #465267;
    font-size: 11px;
}

.flatpickr-day.selected,
.flatpickr-day.startRange,
.flatpickr-day.endRange,
.flatpickr-day.selected:hover {
    background: #6957c8 !important;
    border-color: #6957c8 !important;
    color: #fff !important;
}

.flatpickr-day.today {
    border-color: #8b80bd !important;
}

.flatpickr-day:hover {
    background: #f1eef9 !important;
    border-color: #f1eef9 !important;
}

.flatpickr-prev-month,
.flatpickr-next-month {
    fill: #6957c8 !important;
}

.flatpickr-months .flatpickr-month {
    height: 43px;
}

.flatpickr-months .flatpickr-prev-month,
.flatpickr-months .flatpickr-next-month {
    top: 7px;
}

/* TABLE */

.ex-table-wrap {
    width: 100%;
    overflow-x: auto;
    border-radius: 0 0 13px 13px;
}

.ex-table {
    width: 100%;
    min-width: 1000px;
    border-collapse: collapse;
}

.ex-table thead {
    background: #f8f9fc;
}

.ex-table th {
    padding: 14px 16px;
    border-bottom: 1px solid #e9ecf2;
    color: #8b95a5;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: .65px;
    text-align: left;
    text-transform: uppercase;
    white-space: nowrap;
}

.ex-table td {
    padding: 15px 16px;
    border-bottom: 1px solid #f0f1f5;
    color: #536075;
    font-size: 11px;
    vertical-align: middle;
}

.ex-table tbody tr {
    transition: background .16s ease;
}

.ex-table tbody tr:hover {
    background: #fbfaff;
}

.ex-table tbody tr:last-child td {
    border-bottom: none;
}

.ex-details {
    min-width: 175px;
    max-width: 250px;
}

.ex-expense-title {
    color: #293348;
    font-size: 12px;
    font-weight: 750;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

.ex-description {
    margin-top: 4px;
    color: #98a1af;
    font-size: 10px;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

.ex-reference {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    margin-top: 5px;
    color: #8791a2;
    font-size: 9px;
}

.ex-reference i {
    color: #a69bdc;
}

.ex-date {
    color: #566176;
    font-size: 11px;
    font-weight: 600;
    white-space: nowrap;
}

.ex-category {
    display: inline-flex;
    align-items: center;
    padding: 6px 9px;
    border: 1px solid #eae6ff;
    border-radius: 6px;
    background: #f5f3ff;
    color: #6957c8;
    font-size: 10px;
    font-weight: 700;
    white-space: nowrap;
}

.ex-amount {
    color: #202b40;
    font-size: 12px;
    font-weight: 800;
    white-space: nowrap;
}

.ex-method {
    color: #697588;
    font-size: 11px;
    font-weight: 600;
    text-transform: capitalize;
    white-space: nowrap;
}

.ex-status {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 6px 9px;
    border-radius: 20px;
    font-size: 9px;
    font-weight: 800;
    text-transform: capitalize;
    white-space: nowrap;
}

.ex-status::before {
    content: "";
    width: 6px;
    height: 6px;
    flex-shrink: 0;
    border-radius: 50%;
    background: currentColor;
}

.ex-status-paid {
    background: #eaf8f0;
    color: #218653;
}

.ex-status-pending {
    background: #fff4e5;
    color: #c17c20;
}

.ex-recorder {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    color: #687487;
    font-size: 10px;
    font-weight: 600;
    white-space: nowrap;
}

.ex-recorder-avatar {
    width: 26px;
    height: 26px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
    background: #f0edff;
    color: #6957c8;
    font-size: 10px;
}

/* ACTIONS */

.ex-actions {
    display: flex;
    align-items: center;
    gap: 6px;
}

.ex-action {
    width: 31px;
    height: 31px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border: 1px solid #e8eaf0;
    border-radius: 7px;
    background: #fff;
    color: #7a8596;
    text-decoration: none;
    cursor: pointer;
    font-size: 10px;
    transition: all .18s ease;
}

.ex-action:hover {
    border-color: #dcd5ff;
    background: #f4f1ff;
    color: #6957c8;
}

.ex-action-view:hover {
    border-color: #d2e3ff;
    background: #edf5ff;
    color: #4384d5;
}

.ex-action-delete:hover {
    border-color: #ffd9dc;
    background: #fff1f2;
    color: #d94d5c;
}

.ex-delete-form {
    display: inline;
    margin: 0;
}

/* EMPTY STATE */

.ex-empty {
    padding: 65px 22px;
    text-align: center;
}

.ex-empty-icon {
    width: 62px;
    height: 62px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 16px;
    border: 1px solid #e9e5ff;
    border-radius: 17px;
    background: #f4f2ff;
    color: #6957c8;
    font-size: 22px;
}

.ex-empty h3 {
    margin: 0 0 7px;
    color: #293348;
    font-size: 14px;
    font-weight: 800;
}

.ex-empty p {
    max-width: 400px;
    margin: 0 auto;
    color: #969faf;
    font-size: 11px;
    line-height: 1.7;
}

/* PAGINATION */

.ex-pagination {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 13px;
    padding: 17px 22px;
    border-top: 1px solid #edf0f4;
    background: #fff;
}

.ex-pagination-info {
    color: #8a94a4;
    font-size: 10px;
}

.ex-pagination-info strong {
    color: #465267;
    font-weight: 800;
}

.ex-pagination-links {
    display: flex;
    align-items: center;
    gap: 5px;
}

.ex-pagination-links a,
.ex-pagination-links span {
    min-width: 32px;
    height: 32px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0 9px;
    border: 1px solid #e7e9ef;
    border-radius: 7px;
    background: #fff;
    color: #6e798c;
    text-decoration: none;
    font-size: 10px;
    font-weight: 650;
    transition: .18s ease;
}

.ex-pagination-links a:hover {
    border-color: #d9d2ff;
    background: #f5f3ff;
    color: #6957c8;
}

.ex-pagination-links .active {
    border-color: var(--ex-primary);
    background: var(--ex-primary);
    color: #fff;
}

.ex-pagination-links .disabled {
    opacity: .35;
    pointer-events: none;
}

/* RESPONSIVE */

@media (max-width: 1250px) {
    .ex-filters {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .ex-summary {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 760px) {
    .expense-page {
        padding: 20px 14px;
    }

    .ex-header {
        flex-direction: column;
        gap: 17px;
    }

    .ex-header h1 {
        font-size: 24px;
    }

    .ex-header-action {
        width: 100%;
    }

    .ex-primary-btn {
        width: 100%;
    }

    .ex-summary {
        gap: 11px;
    }

    .ex-stat {
        padding: 15px;
    }

    .ex-stat-value {
        font-size: 21px;
    }

    .ex-stat-icon {
        width: 34px;
        height: 34px;
        font-size: 13px;
    }

    .ex-panel-header {
        padding: 17px 15px;
    }

    .ex-filters {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        padding: 16px 15px;
        gap: 12px;
    }

    .ex-field-search,
    .ex-filter-actions {
        grid-column: 1 / -1;
    }

    .ex-filter-btn {
        flex: 1;
    }

    .ex-pagination {
        padding: 15px;
    }

    .ex-custom-select-trigger {
        min-height: 44px;
    }

    .ex-field input,
    .ex-field select {
        min-height: 44px;
    }

    .ex-filter-btn,
    .ex-reset-btn {
        height: 44px;
    }

    .ex-custom-select-menu {
        max-height: 220px;
    }

    .flatpickr-calendar {
        width: min(307px, calc(100vw - 20px)) !important;
        max-width: calc(100vw - 20px) !important;
    }
}

@media (max-width: 420px) {
    .expense-page {
        padding: 16px 10px;
    }

    .ex-summary {
        grid-template-columns: 1fr;
    }

    .ex-stat {
        padding: 16px;
    }

    .ex-filters {
        grid-template-columns: 1fr;
    }

    .ex-field-search,
    .ex-filter-actions {
        grid-column: auto;
    }

    .ex-panel-title {
        gap: 9px;
    }

    .ex-panel-title-icon {
        width: 34px;
        height: 34px;
    }

    .ex-record-count {
        padding: 7px 8px;
        font-size: 9px;
    }

    .ex-pagination {
        align-items: flex-start;
        flex-direction: column;
    }
}

@media (prefers-reduced-motion: reduce) {
    .expense-page *,
    .expense-page *::before,
    .expense-page *::after {
        transition: none !important;
    }
}
</style>

<div class="expense-page">

    <!-- PAGE HEADER -->

    <div class="ex-header">

        <div class="ex-header-content">

            <div class="ex-eyebrow">Finance & Accounting</div>

            <h1>Expense Management</h1>

            <p class="ex-header-description">
                Monitor operational spending, review payment status and manage hotel expenses.
            </p>

            <div class="ex-header-meta">
                <div class="ex-period">
                    <i class="fa-regular fa-calendar"></i>
                    <span>Reporting period</span>
                    <strong>
                        <?= date('d M Y', strtotime($startDate)); ?>
                        –
                        <?= date('d M Y', strtotime($endDate)); ?>
                    </strong>
                </div>
            </div>

        </div>

        <?php if ($canManage): ?>
            <div class="ex-header-action">
                <a href="<?= $baseUrl; ?>add.php" class="ex-primary-btn">
                    <i class="fa-solid fa-plus"></i>
                    Add New Expense
                </a>
            </div>
        <?php endif; ?>

    </div>

    <!-- FLASH MESSAGES -->

    <?php if ($expenseSuccess !== ''): ?>
        <div class="ex-alert ex-alert-success" role="status">
            <span class="ex-alert-icon">
                <i class="fa-solid fa-check"></i>
            </span>
            <div>
                <strong>Success</strong>
                <div><?= expenseEscape($expenseSuccess); ?></div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($expenseError !== ''): ?>
        <div class="ex-alert ex-alert-error" role="alert">
            <span class="ex-alert-icon">
                <i class="fa-solid fa-exclamation"></i>
            </span>
            <div>
                <strong>Unable to complete action</strong>
                <div><?= expenseEscape($expenseError); ?></div>
            </div>
        </div>
    <?php endif; ?>

    <!-- FINANCIAL SUMMARY -->

    <div class="ex-summary">

        <div class="ex-stat ex-stat-purple">
            <div class="ex-stat-top">
                <span class="ex-stat-label">Total Expenses</span>
                <span class="ex-stat-icon">
                    <i class="fa-solid fa-wallet"></i>
                </span>
            </div>

            <div class="ex-stat-value">
                <?= expenseMoney($summary['total']); ?>
            </div>

            <div class="ex-stat-note">
                Total recorded expenses in selected period
            </div>
        </div>

        <div class="ex-stat ex-stat-green">
            <div class="ex-stat-top">
                <span class="ex-stat-label">Paid Expenses</span>
                <span class="ex-stat-icon">
                    <i class="fa-solid fa-circle-check"></i>
                </span>
            </div>

            <div class="ex-stat-value">
                <?= expenseMoney($summary['paid']); ?>
            </div>

            <div class="ex-stat-note">
                Expenses successfully settled
            </div>
        </div>

        <div class="ex-stat ex-stat-orange">
            <div class="ex-stat-top">
                <span class="ex-stat-label">Pending Expenses</span>
                <span class="ex-stat-icon">
                    <i class="fa-solid fa-clock"></i>
                </span>
            </div>

            <div class="ex-stat-value">
                <?= expenseMoney($summary['pending']); ?>
            </div>

            <div class="ex-stat-note">
                Expenses awaiting payment
            </div>
        </div>

        <div class="ex-stat ex-stat-blue">
            <div class="ex-stat-top">
                <span class="ex-stat-label">Expense Records</span>
                <span class="ex-stat-icon">
                    <i class="fa-solid fa-receipt"></i>
                </span>
            </div>

            <div class="ex-stat-value">
                <?= number_format((int)$summary['count']); ?>
            </div>

            <div class="ex-stat-note">
                Total expense entries in selected period
            </div>
        </div>

    </div>

    <!-- EXPENSE RECORDS PANEL -->

    <div class="ex-panel">

        <div class="ex-panel-header">

            <div class="ex-panel-title">

                <div class="ex-panel-title-icon">
                    <i class="fa-solid fa-file-invoice-dollar"></i>
                </div>

                <div>
                    <h2>Expense Records</h2>
                    <p>Review and manage recorded hotel expenses.</p>
                </div>

            </div>

            <span class="ex-record-count">
                <i class="fa-solid fa-layer-group"></i>
                <?= number_format($totalRecords); ?> Records
            </span>

        </div>

        <!-- FILTERS -->

        <form method="GET" class="ex-filters" id="expenseFilterForm">

            <div class="ex-field ex-field-search">
                <label for="expense-search">Search Expenses</label>

                <input
                    type="text"
                    id="expense-search"
                    name="search"
                    placeholder="Search title or description..."
                    value="<?= expenseEscape($search); ?>"
                >
            </div>

            <div class="ex-field">
                <label for="expense-category">Category</label>

                <select id="expense-category" name="category">
                    <option value="">All Categories</option>

                    <?php foreach ($categories as $category): ?>
                        <option
                            value="<?= expenseEscape($category); ?>"
                            <?= $categoryFilter === $category ? 'selected' : ''; ?>
                        >
                            <?= expenseEscape($category); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="ex-field">
                <label for="expense-status">Payment Status</label>

                <select id="expense-status" name="status">
                    <option value="">All Statuses</option>

                    <option
                        value="paid"
                        <?= $statusFilter === 'paid' ? 'selected' : ''; ?>
                    >
                        Paid
                    </option>

                    <option
                        value="pending"
                        <?= $statusFilter === 'pending' ? 'selected' : ''; ?>
                    >
                        Pending
                    </option>
                </select>
            </div>

            <div class="ex-field ex-date-field">
                <label for="expense-start-date">From Date</label>

                <input
                    type="text"
                    class="ex-date-input"
                    id="expense-start-date"
                    name="start_date"
                    value="<?= expenseEscape($startDate); ?>"
                    placeholder="Select start date"
                    autocomplete="off"
                    required
                >
            </div>

            <div class="ex-field ex-date-field">
                <label for="expense-end-date">To Date</label>

                <input
                    type="text"
                    class="ex-date-input"
                    id="expense-end-date"
                    name="end_date"
                    value="<?= expenseEscape($endDate); ?>"
                    placeholder="Select end date"
                    autocomplete="off"
                    required
                >
            </div>

            <div class="ex-filter-actions">

                <button type="submit" class="ex-filter-btn">
                    <i class="fa-solid fa-filter"></i>
                    Apply Filters
                </button>

                <a
                    href="<?= $baseUrl; ?>index.php"
                    class="ex-reset-btn"
                    title="Reset filters"
                    aria-label="Reset filters"
                >
                    <i class="fa-solid fa-rotate-left"></i>
                </a>

            </div>

        </form>

        <!-- EXPENSE TABLE -->

        <div class="ex-table-wrap">

            <table class="ex-table">

                <thead>
                    <tr>
                        <th>Expense Details</th>
                        <th>Date</th>
                        <th>Category</th>
                        <th>Amount</th>
                        <th>Payment Method</th>
                        <th>Status</th>
                        <th>Recorded By</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($expensesResult && $expensesResult->num_rows > 0): ?>

                    <?php while ($expense = $expensesResult->fetch_assoc()): ?>

                        <tr>

                            <td>
                                <div class="ex-details">

                                    <div class="ex-expense-title">
                                        <?= expenseEscape($expense['title']); ?>
                                    </div>

                                    <?php if (!empty($expense['description'])): ?>
                                        <div class="ex-description">
                                            <?= expenseEscape($expense['description']); ?>
                                        </div>
                                    <?php endif; ?>

                                    <?php if (!empty($expense['reference_no'])): ?>
                                        <div class="ex-reference">
                                            <i class="fa-solid fa-hashtag"></i>
                                            <?= expenseEscape($expense['reference_no']); ?>
                                        </div>
                                    <?php endif; ?>

                                </div>
                            </td>

                            <td>
                                <span class="ex-date">
                                    <?= date('d M Y', strtotime($expense['expense_date'])); ?>
                                </span>
                            </td>

                            <td>
                                <span class="ex-category">
                                    <?= expenseEscape($expense['category']); ?>
                                </span>
                            </td>

                            <td>
                                <span class="ex-amount">
                                    <?= expenseMoney($expense['amount']); ?>
                                </span>
                            </td>

                            <td>
                                <span class="ex-method">
                                    <?= expenseEscape(
                                        ucwords(str_replace('_', ' ', $expense['payment_method'] ?? 'cash'))
                                    ); ?>
                                </span>
                            </td>

                            <td>
                                <span class="ex-status ex-status-<?= expenseEscape($expense['status']); ?>">
                                    <?= expenseEscape($expense['status']); ?>
                                </span>
                            </td>

                            <td>
                                <span class="ex-recorder">
                                    <span class="ex-recorder-avatar">
                                        <i class="fa-solid fa-user"></i>
                                    </span>

                                    <?= expenseEscape($expense['recorder_name'] ?: 'System'); ?>
                                </span>
                            </td>

                            <td>
                                <div class="ex-actions">

                                    <!-- VIEW -->

                                    <a
                                        href="<?= $baseUrl; ?>view.php?id=<?= (int)$expense['id']; ?>"
                                        class="ex-action ex-action-view"
                                        title="View Expense Details"
                                        aria-label="View expense details"
                                    >
                                        <i class="fa-solid fa-eye"></i>
                                    </a>

                                    <!-- EDIT -->

                                    <?php if ($canManage): ?>
                                        <a
                                            href="<?= $baseUrl; ?>edit.php?id=<?= (int)$expense['id']; ?>"
                                            class="ex-action"
                                            title="Edit Expense"
                                            aria-label="Edit expense"
                                        >
                                            <i class="fa-solid fa-pen"></i>
                                        </a>
                                    <?php endif; ?>

                                    <!-- DELETE -->

                                    <?php if ($canDelete): ?>
                                        <form
                                            method="POST"
                                            action="<?= $baseUrl; ?>delete.php"
                                            class="ex-delete-form"
                                            onsubmit="return confirm('Are you sure you want to delete this expense? This action cannot be undone.');"
                                        >

                                            <input
                                                type="hidden"
                                                name="id"
                                                value="<?= (int)$expense['id']; ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= expenseEscape($csrfToken); ?>"
                                            >

                                            <button
                                                type="submit"
                                                class="ex-action ex-action-delete"
                                                title="Delete Expense"
                                                aria-label="Delete expense"
                                            >
                                                <i class="fa-solid fa-trash"></i>
                                            </button>

                                        </form>
                                    <?php endif; ?>

                                </div>
                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="8">

                            <div class="ex-empty">

                                <div class="ex-empty-icon">
                                    <i class="fa-solid fa-receipt"></i>
                                </div>

                                <h3>No Expenses Found</h3>

                                <p>
                                    No expense records match your selected filters.
                                    Try adjusting the date range, category or search criteria.
                                </p>

                            </div>

                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

        <!-- PAGINATION -->

        <?php if ($totalRecords > 0): ?>

            <div class="ex-pagination">

                <div class="ex-pagination-info">
                    Showing
                    <strong><?= min($offset + 1, $totalRecords); ?></strong>
                    to
                    <strong><?= min($offset + $perPage, $totalRecords); ?></strong>
                    of
                    <strong><?= number_format($totalRecords); ?></strong>
                    records
                </div>

                <div class="ex-pagination-links">

                    <a
                        href="<?= expenseEscape(expensePageUrl(max(1, $page - 1), $queryParams, $baseUrl)); ?>"
                        class="<?= $page <= 1 ? 'disabled' : ''; ?>"
                        aria-label="Previous page"
                    >
                        <i class="fa-solid fa-chevron-left"></i>
                    </a>

                    <?php
                    $startPage = max(1, $page - 2);
                    $endPage = min($totalPages, $page + 2);
                    ?>

                    <?php for ($i = $startPage; $i <= $endPage; $i++): ?>

                        <a
                            href="<?= expenseEscape(expensePageUrl($i, $queryParams, $baseUrl)); ?>"
                            class="<?= $page === $i ? 'active' : ''; ?>"
                            <?= $page === $i ? 'aria-current="page"' : ''; ?>
                        >
                            <?= $i; ?>
                        </a>

                    <?php endfor; ?>

                    <a
                        href="<?= expenseEscape(expensePageUrl(min($totalPages, $page + 1), $queryParams, $baseUrl)); ?>"
                        class="<?= $page >= $totalPages ? 'disabled' : ''; ?>"
                        aria-label="Next page"
                    >
                        <i class="fa-solid fa-chevron-right"></i>
                    </a>

                </div>

            </div>

        <?php endif; ?>

    </div>

</div>

<?php
$listStmt->close();
?>

<!-- Flatpickr calendar script -->
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {

    /* =====================================================
       CUSTOM DROPDOWNS
    ===================================================== */

    const nativeSelects = [
        document.getElementById('expense-category'),
        document.getElementById('expense-status')
    ].filter(Boolean);

    const customDropdowns = [];

    function closeAllDropdowns(exceptDropdown = null) {
        customDropdowns.forEach(function (dropdown) {
            if (dropdown !== exceptDropdown) {
                dropdown.close();
            }
        });
    }

    function createCustomDropdown(selectElement) {

        if (!selectElement || selectElement.dataset.customized === 'true') {
            return;
        }

        const wrapper = document.createElement('div');
        wrapper.className = 'ex-custom-select';

        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'ex-custom-select-trigger';
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');

        const triggerText = document.createElement('span');
        triggerText.className = 'ex-custom-select-trigger-text';

        const arrow = document.createElement('i');
        arrow.className = 'fa-solid fa-chevron-down';

        trigger.appendChild(triggerText);
        trigger.appendChild(arrow);

        const menu = document.createElement('div');
        menu.className = 'ex-custom-select-menu';
        menu.setAttribute('role', 'listbox');

        selectElement.classList.add('ex-native-select');
        selectElement.setAttribute('aria-hidden', 'true');
        selectElement.tabIndex = -1;
        selectElement.dataset.customized = 'true';

        selectElement.parentNode.insertBefore(wrapper, selectElement.nextSibling);

        wrapper.appendChild(trigger);
        wrapper.appendChild(menu);

        let optionButtons = [];
        let highlightedIndex = -1;

        function getSelectedIndex() {
            return Math.max(0, selectElement.selectedIndex);
        }

        function updateTrigger() {
            const selectedOption = selectElement.options[selectElement.selectedIndex];

            triggerText.textContent = selectedOption
                ? selectedOption.textContent.trim()
                : 'Select an option';

            optionButtons.forEach(function (button, index) {
                const isSelected = index === selectElement.selectedIndex;

                button.classList.toggle('is-selected', isSelected);
                button.setAttribute('aria-selected', isSelected ? 'true' : 'false');

                const checkIcon = button.querySelector('i');

                if (checkIcon) {
                    checkIcon.remove();
                }

                if (isSelected) {
                    const icon = document.createElement('i');
                    icon.className = 'fa-solid fa-check';
                    button.appendChild(icon);
                }
            });
        }

        function buildOptions() {
            menu.innerHTML = '';
            optionButtons = [];

            Array.from(selectElement.options).forEach(function (option, index) {

                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'ex-custom-select-option';
                button.setAttribute('role', 'option');
                button.dataset.index = String(index);
                button.textContent = option.textContent.trim();

                if (option.disabled) {
                    button.disabled = true;
                }

                button.addEventListener('click', function () {
                    if (option.disabled) {
                        return;
                    }

                    selectElement.selectedIndex = index;

                    selectElement.dispatchEvent(
                        new Event('change', { bubbles: true })
                    );

                    updateTrigger();
                    close();
                    trigger.focus();
                });

                menu.appendChild(button);
                optionButtons.push(button);
            });

            updateTrigger();
        }

        function highlightOption(index) {
            const enabledIndexes = optionButtons
                .map(function (button, i) {
                    return button.disabled ? -1 : i;
                })
                .filter(function (i) {
                    return i !== -1;
                });

            if (!enabledIndexes.length) {
                return;
            }

            if (index < 0) {
                index = enabledIndexes[enabledIndexes.length - 1];
            }

            if (index >= optionButtons.length) {
                index = enabledIndexes[0];
            }

            if (optionButtons[index] && optionButtons[index].disabled) {
                const next = enabledIndexes.find(function (i) {
                    return i > index;
                });

                index = next !== undefined ? next : enabledIndexes[0];
            }

            highlightedIndex = index;

            optionButtons.forEach(function (button, i) {
                button.classList.toggle('is-highlighted', i === highlightedIndex);
            });

            if (optionButtons[highlightedIndex]) {
                optionButtons[highlightedIndex].scrollIntoView({
                    block: 'nearest'
                });
            }
        }

        function open() {
            closeAllDropdowns(api);

            wrapper.classList.add('is-open');
            trigger.setAttribute('aria-expanded', 'true');

            highlightedIndex = getSelectedIndex();
            highlightOption(highlightedIndex);
        }

        function close() {
            wrapper.classList.remove('is-open');
            trigger.setAttribute('aria-expanded', 'false');

            optionButtons.forEach(function (button) {
                button.classList.remove('is-highlighted');
            });
        }

        trigger.addEventListener('click', function () {
            if (wrapper.classList.contains('is-open')) {
                close();
            } else {
                open();
            }
        });

        trigger.addEventListener('keydown', function (event) {

            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();

                if (!wrapper.classList.contains('is-open')) {
                    open();
                }

                highlightOption(
                    getSelectedIndex() + (event.key === 'ArrowDown' ? 1 : -1)
                );
            }

            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();

                if (!wrapper.classList.contains('is-open')) {
                    open();
                } else if (optionButtons[highlightedIndex]) {
                    optionButtons[highlightedIndex].click();
                }
            }

            if (event.key === 'Escape') {
                close();
            }

            if (event.key === 'Home' && wrapper.classList.contains('is-open')) {
                event.preventDefault();
                highlightOption(0);
            }

            if (event.key === 'End' && wrapper.classList.contains('is-open')) {
                event.preventDefault();
                highlightOption(optionButtons.length - 1);
            }
        });

        menu.addEventListener('keydown', function (event) {

            if (event.key === 'ArrowDown') {
                event.preventDefault();
                highlightOption(highlightedIndex + 1);
            }

            if (event.key === 'ArrowUp') {
                event.preventDefault();
                highlightOption(highlightedIndex - 1);
            }

            if (event.key === 'Enter' && optionButtons[highlightedIndex]) {
                event.preventDefault();
                optionButtons[highlightedIndex].click();
            }

            if (event.key === 'Escape') {
                close();
                trigger.focus();
            }
        });

        selectElement.addEventListener('change', updateTrigger);

        buildOptions();

        const api = {
            wrapper: wrapper,
            close: close
        };

        customDropdowns.push(api);
    }

    nativeSelects.forEach(createCustomDropdown);

    document.addEventListener('click', function (event) {
        customDropdowns.forEach(function (dropdown) {
            if (!dropdown.wrapper.contains(event.target)) {
                dropdown.close();
            }
        });
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeAllDropdowns();
        }
    });

    /* =====================================================
       FLATPICKR DATE PICKERS
    ===================================================== */

    const startDateInput = document.getElementById('expense-start-date');
    const endDateInput = document.getElementById('expense-end-date');

    if (typeof flatpickr === 'function') {

        let endPicker = null;

        const startPicker = flatpickr(startDateInput, {
            dateFormat: 'Y-m-d',
            altInput: true,
            altFormat: 'd M Y',
            altInputClass: 'ex-date-input',
            allowInput: false,
            clickOpens: true,
            disableMobile: true,
            appendTo: document.body,
            position: 'auto',
            monthSelectorType: 'static',
            animate: true,
            onReady: function (selectedDates, dateStr, instance) {
                if (instance.altInput) {
                    instance.altInput.setAttribute('placeholder', 'Select start date');
                    instance.altInput.setAttribute('readonly', 'readonly');
                    instance.altInput.setAttribute('aria-label', 'From Date');
                }
            },
            onChange: function (selectedDates) {
                if (selectedDates.length && endPicker) {
                    endPicker.set('minDate', selectedDates[0]);

                    if (
                        endPicker.selectedDates.length &&
                        endPicker.selectedDates[0] < selectedDates[0]
                    ) {
                        endPicker.setDate(selectedDates[0], true);
                    }
                }
            }
        });

        endPicker = flatpickr(endDateInput, {
            dateFormat: 'Y-m-d',
            altInput: true,
            altFormat: 'd M Y',
            altInputClass: 'ex-date-input',
            allowInput: false,
            clickOpens: true,
            disableMobile: true,
            appendTo: document.body,
            position: 'auto',
            monthSelectorType: 'static',
            animate: true,
            onReady: function (selectedDates, dateStr, instance) {
                if (instance.altInput) {
                    instance.altInput.setAttribute('placeholder', 'Select end date');
                    instance.altInput.setAttribute('readonly', 'readonly');
                    instance.altInput.setAttribute('aria-label', 'To Date');
                }

                if (startPicker.selectedDates.length) {
                    instance.set('minDate', startPicker.selectedDates[0]);
                }
            },
            onChange: function (selectedDates) {
                if (selectedDates.length && startPicker.selectedDates.length) {
                    if (selectedDates[0] < startPicker.selectedDates[0]) {
                        startPicker.setDate(selectedDates[0], true);
                    }
                }
            }
        });

    } else {

        /*
         * Fallback if Flatpickr CDN cannot load.
         * Browser's native date picker remains available.
         */

        if (startDateInput) {
            startDateInput.type = 'date';
        }

        if (endDateInput) {
            endDateInput.type = 'date';
        }

    }

    /* =====================================================
       DATE RANGE VALIDATION
    ===================================================== */

    const filterForm = document.getElementById('expenseFilterForm');

    if (filterForm) {
        filterForm.addEventListener('submit', function (event) {

            const startValue = startDateInput.value;
            const endValue = endDateInput.value;

            if (startValue && endValue && startValue > endValue) {
                event.preventDefault();

                alert('The From Date cannot be later than the To Date.');

                if (startDateInput._flatpickr) {
                    startDateInput._flatpickr.open();
                } else {
                    startDateInput.focus();
                }
            }
        });
    }

});
</script>

<?php
require_once __DIR__ . '/../../includes/footer.php';
?>