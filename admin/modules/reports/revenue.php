<?php
/* =========================================================
   HOTEL LUX - REVENUE & FINANCIAL REPORT
   File: admin/modules/reports/revenue.php
   Version: Premium Financial Dashboard - Responsive
========================================================= */

declare(strict_types=1);

date_default_timezone_set('Asia/Kolkata');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/db.php';

hotelLuxRequirePermission('revenue');

/* =========================================================
   HELPERS
========================================================= */

function revenueEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function revenueMoney($amount): string
{
    return '₹' . number_format((float)$amount, 2);
}

function revenueValidDate($date, $fallback): string
{
    if (!is_string($date)) {
        return $fallback;
    }

    $parsed = DateTime::createFromFormat('!Y-m-d', $date);

    if (!$parsed || $parsed->format('Y-m-d') !== $date) {
        return $fallback;
    }

    return $date;
}

function revenueFetchOne(mysqli $conn, string $sql, string $types = '', array $params = []): array
{
    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        return [];
    }

    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }

    if (!$stmt->execute()) {
        $stmt->close();
        return [];
    }

    $result = $stmt->get_result();
    $row = $result ? ($result->fetch_assoc() ?? []) : [];

    $stmt->close();

    return $row;
}

function revenueFetchAll(mysqli $conn, string $sql, string $types = '', array $params = []): array
{
    $rows = [];

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        return [];
    }

    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }

    if (!$stmt->execute()) {
        $stmt->close();
        return [];
    }

    $result = $stmt->get_result();

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
    }

    $stmt->close();

    return $rows;
}

function revenueStatusClass($status): string
{
    $status = strtolower(trim((string)$status));

    if (in_array($status, ['paid', 'success', 'successful', 'completed'], true)) {
        return 'status-paid';
    }

    if (in_array($status, ['pending', 'processing'], true)) {
        return 'status-pending';
    }

    if (in_array($status, ['failed', 'cancelled', 'canceled', 'rejected'], true)) {
        return 'status-failed';
    }

    return 'status-other';
}

/* =========================================================
   DATE FILTERS
========================================================= */

$today = date('Y-m-d');
$monthStart = date('Y-m-01');

$startDate = revenueValidDate(
    $_GET['start_date'] ?? '',
    $monthStart
);

$endDate = revenueValidDate(
    $_GET['end_date'] ?? '',
    $today
);

if ($startDate > $endDate) {
    $startDate = $monthStart;
    $endDate = $today;
}

$startDateTime = $startDate . ' 00:00:00';
$endDateTime = $endDate . ' 23:59:59';

$selectedPeriodLabel =
    date('d M Y', strtotime($startDate)) .
    ' - ' .
    date('d M Y', strtotime($endDate));

/* =========================================================
   REVENUE SUMMARY
========================================================= */

$revenueSummary = revenueFetchOne(
    $conn,
    "SELECT
        COALESCE(SUM(amount), 0) AS total_revenue,
        COUNT(*) AS total_transactions,
        COALESCE(AVG(amount), 0) AS average_transaction
     FROM payments
     WHERE payment_status = 'paid'
       AND created_at BETWEEN ? AND ?",
    'ss',
    [$startDateTime, $endDateTime]
);

$selectedRevenue = (float)($revenueSummary['total_revenue'] ?? 0);
$totalTransactions = (int)($revenueSummary['total_transactions'] ?? 0);
$averageTransaction = (float)($revenueSummary['average_transaction'] ?? 0);

/* =========================================================
   TODAY'S REVENUE
========================================================= */

$todaySummary = revenueFetchOne(
    $conn,
    "SELECT COALESCE(SUM(amount), 0) AS total
     FROM payments
     WHERE payment_status = 'paid'
       AND created_at BETWEEN ? AND ?",
    'ss',
    [$today . ' 00:00:00', $today . ' 23:59:59']
);

$todayRevenue = (float)($todaySummary['total'] ?? 0);

/* =========================================================
   THIS MONTH'S REVENUE
========================================================= */

$currentMonthStart = date('Y-m-01');

$monthlySummary = revenueFetchOne(
    $conn,
    "SELECT COALESCE(SUM(amount), 0) AS total
     FROM payments
     WHERE payment_status = 'paid'
       AND created_at BETWEEN ? AND ?",
    'ss',
    [$currentMonthStart . ' 00:00:00', $today . ' 23:59:59']
);

$monthlyRevenue = (float)($monthlySummary['total'] ?? 0);

/* =========================================================
   EXPENSE SUMMARY
========================================================= */

$expenseSummary = revenueFetchOne(
    $conn,
    "SELECT
        COALESCE(SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END), 0) AS paid_expenses,
        COALESCE(SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END), 0) AS pending_expenses,
        COUNT(*) AS total_expense_records
     FROM expenses
     WHERE expense_date BETWEEN ? AND ?",
    'ss',
    [$startDate, $endDate]
);

$paidExpenses = (float)($expenseSummary['paid_expenses'] ?? 0);
$pendingExpenses = (float)($expenseSummary['pending_expenses'] ?? 0);
$totalExpenseRecords = (int)($expenseSummary['total_expense_records'] ?? 0);

$netOperatingSurplus = $selectedRevenue - $paidExpenses;

/* =========================================================
   TODAY AND MONTHLY EXPENSES
========================================================= */

$todayExpenseSummary = revenueFetchOne(
    $conn,
    "SELECT COALESCE(SUM(amount), 0) AS total
     FROM expenses
     WHERE status = 'paid'
       AND expense_date = ?",
    's',
    [$today]
);

$todayExpenses = (float)($todayExpenseSummary['total'] ?? 0);

$monthlyExpenseSummary = revenueFetchOne(
    $conn,
    "SELECT COALESCE(SUM(amount), 0) AS total
     FROM expenses
     WHERE status = 'paid'
       AND expense_date BETWEEN ? AND ?",
    'ss',
    [$currentMonthStart, $today]
);

$monthlyExpenses = (float)($monthlyExpenseSummary['total'] ?? 0);

/* =========================================================
   PAYMENT METHOD BREAKDOWN
========================================================= */

$paymentMethods = revenueFetchAll(
    $conn,
    "SELECT
        COALESCE(NULLIF(TRIM(payment_method), ''), 'Other') AS method,
        COUNT(*) AS transactions,
        COALESCE(SUM(amount), 0) AS total
     FROM payments
     WHERE payment_status = 'paid'
       AND created_at BETWEEN ? AND ?
     GROUP BY COALESCE(NULLIF(TRIM(payment_method), ''), 'Other')
     ORDER BY total DESC",
    'ss',
    [$startDateTime, $endDateTime]
);

/* =========================================================
   DAILY REVENUE
========================================================= */

$dailyRevenueRows = revenueFetchAll(
    $conn,
    "SELECT
        DATE(created_at) AS revenue_date,
        COALESCE(SUM(amount), 0) AS total
     FROM payments
     WHERE payment_status = 'paid'
       AND created_at BETWEEN ? AND ?
     GROUP BY DATE(created_at)
     ORDER BY revenue_date ASC",
    'ss',
    [$startDateTime, $endDateTime]
);

$dailyRevenueMap = [];

foreach ($dailyRevenueRows as $row) {
    $dailyRevenueMap[$row['revenue_date']] = (float)$row['total'];
}

$chartLabels = [];
$chartValues = [];

$periodStart = new DateTime($startDate);
$periodEnd = new DateTime($endDate);
$periodEnd->modify('+1 day');

$datePeriod = new DatePeriod(
    $periodStart,
    new DateInterval('P1D'),
    $periodEnd
);

foreach ($datePeriod as $date) {
    $dateKey = $date->format('Y-m-d');

    $chartLabels[] = $date->format('d M');
    $chartValues[] = $dailyRevenueMap[$dateKey] ?? 0;
}

/* =========================================================
   ROOM PERFORMANCE ANALYTICS
========================================================= */

$roomPerformance = revenueFetchAll(
    $conn,
    "SELECT
        r.id AS room_id,
        r.name AS room_name,
        r.price AS room_price,
        r.status AS room_status,
        COUNT(DISTINCT CASE
            WHEN p.id IS NOT NULL THEN o.id
            ELSE NULL
        END) AS paid_bookings,
        COUNT(p.id) AS transactions,
        COALESCE(SUM(p.amount), 0) AS total_revenue,
        COALESCE(AVG(p.amount), 0) AS average_payment
     FROM rooms r
     LEFT JOIN orders o
        ON o.room_id = r.id
     LEFT JOIN payments p
        ON p.order_id = o.id
       AND p.payment_status = 'paid'
       AND p.created_at BETWEEN ? AND ?
     GROUP BY
        r.id,
        r.name,
        r.price,
        r.status
     ORDER BY total_revenue DESC, r.name ASC",
    'ss',
    [$startDateTime, $endDateTime]
);

$totalRooms = count($roomPerformance);
$roomsWithRevenue = 0;
$topRoomName = '—';
$topRoomRevenue = 0;
$totalRoomBookings = 0;

foreach ($roomPerformance as $room) {
    $roomRevenue = (float)$room['total_revenue'];

    if ($roomRevenue > 0) {
        $roomsWithRevenue++;
    }

    $totalRoomBookings += (int)$room['paid_bookings'];

    if ($roomRevenue > $topRoomRevenue) {
        $topRoomRevenue = $roomRevenue;
        $topRoomName = $room['room_name'];
    }
}

/* =========================================================
   PAYMENT HISTORY
========================================================= */

$paymentHistory = revenueFetchAll(
    $conn,
    "SELECT
        p.id,
        p.order_id,
        p.user_id,
        p.amount,
        p.payment_method,
        p.razorpay_payment_id,
        p.payment_status,
        p.created_at,
        o.user_name,
        o.email,
        o.room_id,
        o.booking_status,
        r.name AS room_name
     FROM payments p
     LEFT JOIN orders o ON p.order_id = o.id
     LEFT JOIN rooms r ON o.room_id = r.id
     WHERE p.created_at BETWEEN ? AND ?
     ORDER BY p.created_at DESC
     LIMIT 100",
    'ss',
    [$startDateTime, $endDateTime]
);

/* =========================================================
   EXPENSE HISTORY
========================================================= */

$expenseHistory = revenueFetchAll(
    $conn,
    "SELECT
        id,
        expense_date,
        category,
        title,
        amount,
        payment_method,
        reference_no,
        status,
        recorded_by,
        created_at
     FROM expenses
     WHERE expense_date BETWEEN ? AND ?
     ORDER BY expense_date DESC, id DESC
     LIMIT 100",
    'ss',
    [$startDate, $endDate]
);

/* =========================================================
   PAGE
========================================================= */

$pageTitle = 'Revenue & Financial Reports';

require_once __DIR__ . '/../../includes/header.php';
?>

<!-- FLATPICKR CSS -->

<link
    rel="stylesheet"
    href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css"
>

<style>
/* =========================================================
   HOTEL LUX - PREMIUM FINANCIAL DASHBOARD
========================================================= */

.report-page {
    --rp-primary: #7047eb;
    --rp-primary-dark: #5835cf;
    --rp-primary-soft: #f3efff;
    --rp-text: #172033;
    --rp-muted: #8490a3;
    --rp-border: #e9edf4;
    --rp-surface: #ffffff;
    --rp-green: #159957;
    --rp-red: #dc4b4b;
    --rp-orange: #d98a25;

    width: 100%;
    max-width: 1700px;
    min-width: 0;
    margin: 0 auto;
    padding: 27px;
    color: var(--rp-text);
    font-family: inherit;
    overflow-x: clip;
}

.report-page *,
.report-page *::before,
.report-page *::after {
    box-sizing: border-box;
}

.report-page > * {
    min-width: 0;
}

/* Header */

.report-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    flex-wrap: wrap;
    margin-bottom: 25px;
}

.report-heading h1 {
    color: var(--rp-text);
    font-size: 26px;
    line-height: 1.3;
    font-weight: 850;
    letter-spacing: -.7px;
    margin: 0;
}

.report-heading p {
    margin: 7px 0 0;
    color: var(--rp-muted);
    font-size: 13px;
}

.heading-period {
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 11px 15px;
    border: 1px solid var(--rp-border);
    background: #fff;
    border-radius: 10px;
    color: #667085;
    font-size: 12px;
    font-weight: 700;
}

.period-icon {
    width: 29px;
    height: 29px;
    display: grid;
    place-items: center;
    border-radius: 8px;
    color: var(--rp-primary);
    background: var(--rp-primary-soft);
    font-size: 14px;
}

/* Common panels */

.report-card,
.stat-card {
    min-width: 0;
    background: var(--rp-surface);
    border: 1px solid var(--rp-border);
    border-radius: 15px;
    box-shadow: 0 3px 14px rgba(25, 35, 60, .035);
}

.report-card {
    padding: 22px;
}

.section-card {
    margin-bottom: 21px;
}

.section-title {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 19px;
}

.section-title h3 {
    margin: 0;
    color: var(--rp-text);
    font-size: 15px;
    font-weight: 850;
    letter-spacing: -.2px;
}

.section-title span {
    color: #98a2b3;
    font-size: 11px;
}

/* Filters */

.filter-card {
    margin-bottom: 22px;
    padding: 19px 21px;
}

.filter-header {
    display: flex;
    align-items: center;
    gap: 9px;
    margin-bottom: 16px;
}

.filter-header-icon {
    width: 32px;
    height: 32px;
    display: grid;
    place-items: center;
    color: var(--rp-primary);
    background: var(--rp-primary-soft);
    border-radius: 9px;
    font-size: 14px;
}

.filter-header strong {
    color: var(--rp-text);
    font-size: 13px;
    font-weight: 800;
}

.filter-header span {
    display: block;
    margin-top: 2px;
    color: var(--rp-muted);
    font-size: 11px;
}

.filter-form {
    display: flex;
    align-items: end;
    flex-wrap: wrap;
    gap: 13px;
}

.filter-field {
    display: flex;
    flex-direction: column;
    gap: 7px;
    min-width: 0;
}

.filter-field label {
    color: #667085;
    font-size: 10px;
    font-weight: 850;
    text-transform: uppercase;
    letter-spacing: .055em;
}

.filter-field input {
    width: 205px;
    max-width: 100%;
    min-height: 41px;
    padding: 9px 12px;
    color: #344054;
    background: #fff;
    border: 1px solid #dfe4ec;
    border-radius: 8px;
    font-family: inherit;
    font-size: 12px;
    outline: none;
    transition: border-color .2s, box-shadow .2s;
}

.filter-field input:focus {
    border-color: var(--rp-primary);
    box-shadow: 0 0 0 3px rgba(112, 71, 235, .09);
}

.btn-report {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    gap: 8px;
    min-height: 41px;
    padding: 10px 17px;
    border: 1px solid transparent;
    border-radius: 8px;
    background: var(--rp-primary);
    color: #fff;
    font-family: inherit;
    font-size: 12px;
    font-weight: 800;
    text-decoration: none;
    cursor: pointer;
    transition: .2s ease;
}

.btn-report:hover {
    color: #fff;
    background: var(--rp-primary-dark);
    transform: translateY(-1px);
}

.btn-reset {
    color: #475467;
    background: #f4f6fa;
    border-color: #e9edf3;
}

.btn-reset:hover {
    color: #344054;
    background: #e9edf4;
}

/* KPI Cards */

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 19px;
}

.stat-card {
    position: relative;
    overflow: hidden;
    padding: 20px;
    transition: transform .2s ease, box-shadow .2s ease;
}

.stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 9px 25px rgba(20, 30, 55, .07);
}

.stat-card::after {
    content: "";
    position: absolute;
    left: 0;
    top: 0;
    bottom: 0;
    width: 3px;
    background: var(--card-accent, #7047eb);
}

.stat-label {
    padding-right: 44px;
    margin-bottom: 13px;
    color: #8490a3;
    font-size: 10px;
    font-weight: 850;
    letter-spacing: .055em;
    text-transform: uppercase;
}

.stat-value {
    color: var(--rp-text);
    font-size: 23px;
    line-height: 1.35;
    font-weight: 850;
    letter-spacing: -.65px;
    overflow-wrap: anywhere;
}

.stat-note {
    margin-top: 8px;
    color: #98a2b3;
    font-size: 11px;
}

.stat-icon {
    position: absolute;
    top: 17px;
    right: 17px;
    width: 36px;
    height: 36px;
    display: grid;
    place-items: center;
    border-radius: 10px;
    font-size: 15px;
    font-weight: 850;
}

.purple-icon {
    color: #7047eb;
    background: #f1edff;
}

.green-icon {
    color: #159957;
    background: #e8f8ef;
}

.orange-icon {
    color: #d98a25;
    background: #fff4e5;
}

.red-icon {
    color: #dc4b4b;
    background: #fff0f0;
}

.blue-icon {
    color: #3478d4;
    background: #eaf3ff;
}

/* Main content */

.content-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.65fr) minmax(290px, 1fr);
    gap: 19px;
    margin-bottom: 21px;
}

.chart-wrap {
    position: relative;
    width: 100%;
    height: 310px;
    margin-top: 15px;
    min-width: 0;
}

/* Payment methods */

.breakdown-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 15px 0;
    border-bottom: 1px solid #f0f2f6;
}

.breakdown-row:last-child {
    border-bottom: 0;
}

.breakdown-left {
    display: flex;
    align-items: center;
    gap: 11px;
    min-width: 0;
}

.breakdown-icon {
    flex: 0 0 34px;
    width: 34px;
    height: 34px;
    display: grid;
    place-items: center;
    border-radius: 9px;
    color: var(--rp-primary);
    background: #f3efff;
    font-size: 12px;
    font-weight: 850;
    text-transform: uppercase;
}

.breakdown-method {
    color: #475467;
    font-size: 12px;
    font-weight: 750;
    text-transform: capitalize;
    overflow-wrap: anywhere;
}

.breakdown-count {
    display: block;
    margin-top: 4px;
    color: #98a2b3;
    font-size: 10px;
}

.breakdown-amount {
    color: var(--rp-text);
    font-size: 12px;
    font-weight: 850;
    white-space: nowrap;
}

/* Financial overview */

.financial-overview {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 12px;
}

.financial-item {
    min-width: 0;
    padding: 17px;
    background: #f8f9fc;
    border: 1px solid #edf0f5;
    border-radius: 11px;
}

.financial-item span {
    display: block;
    margin-bottom: 10px;
    color: #8490a2;
    font-size: 10px;
    font-weight: 850;
    text-transform: uppercase;
    letter-spacing: .045em;
}

.financial-item strong {
    display: block;
    color: #263247;
    font-size: 17px;
    font-weight: 850;
    overflow-wrap: anywhere;
}

.surplus-positive {
    color: #159957 !important;
}

.surplus-negative {
    color: #dc4b4b !important;
}

.financial-note {
    margin: 15px 0 0;
    padding: 12px 14px;
    color: #7c8799;
    background: #f8f9fc;
    border-left: 3px solid #b9a5ff;
    border-radius: 5px;
    font-size: 11px;
    line-height: 1.7;
}

/* Room analytics */

.room-summary-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
    margin-bottom: 20px;
}

.room-summary-item {
    min-width: 0;
    padding: 16px;
    background: #f8f9fc;
    border: 1px solid #edf0f5;
    border-radius: 10px;
}

.room-summary-item span {
    display: block;
    margin-bottom: 8px;
    color: #8490a2;
    font-size: 10px;
    font-weight: 850;
    text-transform: uppercase;
    letter-spacing: .045em;
}

.room-summary-item strong {
    display: block;
    color: #263247;
    font-size: 20px;
    font-weight: 850;
}

.room-name {
    color: #263247;
    font-weight: 800;
}

.room-status {
    display: inline-flex;
    align-items: center;
    padding: 5px 10px;
    border-radius: 20px;
    color: #475467;
    background: #f1f3f7;
    font-size: 10px;
    font-weight: 800;
    text-transform: capitalize;
    white-space: nowrap;
}

.room-revenue {
    color: #159957 !important;
    font-weight: 850;
}

/* Tables */

.table-wrap {
    width: 100%;
    max-width: 100%;
    overflow-x: auto;
    overflow-y: hidden;
    border: 1px solid #edf0f5;
    border-radius: 10px;
    -webkit-overflow-scrolling: touch;
}

.report-table {
    width: 100%;
    min-width: 760px;
    border-collapse: separate;
    border-spacing: 0;
}

.report-table th {
    padding: 13px 14px;
    color: #7b8798;
    background: #f8f9fc;
    border-bottom: 1px solid #edf0f5;
    text-align: left;
    font-size: 10px;
    font-weight: 850;
    letter-spacing: .055em;
    text-transform: uppercase;
    white-space: nowrap;
}

.report-table td {
    padding: 14px;
    color: #596579;
    border-bottom: 1px solid #f0f2f6;
    font-size: 11px;
    vertical-align: middle;
}

.report-table tbody tr:hover {
    background: #fafaff;
}

.report-table tbody tr:last-child td {
    border-bottom: 0;
}

.table-primary {
    color: #263247 !important;
    font-weight: 800;
}

.table-muted {
    display: block;
    margin-top: 4px;
    color: #98a2b3;
    font-size: 10px;
    font-weight: 500;
    overflow-wrap: anywhere;
}

.status-pill {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 850;
    text-transform: capitalize;
    white-space: nowrap;
}

.status-paid {
    color: #15803d;
    background: #dcfce7;
}

.status-pending {
    color: #b45309;
    background: #fef3c7;
}

.status-failed {
    color: #b91c1c;
    background: #fee2e2;
}

.status-other {
    color: #475569;
    background: #f1f5f9;
}

/* Empty states */

.empty-state {
    padding: 34px 15px;
    color: #98a2b3;
    text-align: center;
    font-size: 11px;
    line-height: 1.6;
}

.empty-state strong {
    display: block;
    margin-bottom: 5px;
    color: #667085;
    font-size: 12px;
    font-weight: 800;
}

/* =========================================================
   RESPONSIVE LAYOUT
========================================================= */

@media (max-width: 1250px) {
    .stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .financial-overview {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 900px) {
    .report-page {
        padding: 19px;
    }

    .content-grid {
        grid-template-columns: minmax(0, 1fr);
    }
}

@media (max-width: 600px) {
    .report-page {
        width: 100%;
        padding: 12px !important;
        margin: 0;
    }

    .report-heading {
        flex-direction: column;
        align-items: stretch;
        gap: 13px;
        margin-bottom: 17px;
    }

    .report-heading h1 {
        font-size: 20px;
        line-height: 1.35;
    }

    .report-heading p {
        font-size: 12px;
        line-height: 1.5;
    }

    .heading-period {
        width: 100%;
        padding: 10px 12px;
    }

    .filter-card {
        padding: 15px !important;
    }

    .filter-form {
        flex-direction: column;
        align-items: stretch;
        gap: 12px;
        width: 100%;
    }

    .filter-field {
        width: 100%;
        gap: 6px;
    }

    .filter-field input {
        width: 100% !important;
        max-width: 100% !important;
        min-height: 44px;
        font-size: 14px;
    }

    .filter-form .btn-report {
        width: 100%;
        min-height: 44px;
    }

    .stats-grid {
        grid-template-columns: minmax(0, 1fr);
        gap: 10px;
        margin-bottom: 13px;
    }

    .stat-card {
        width: 100%;
        padding: 17px;
    }

    .stat-value {
        font-size: 20px;
    }

    .report-card {
        width: 100%;
        padding: 15px !important;
        border-radius: 12px;
    }

    .content-grid {
        grid-template-columns: minmax(0, 1fr);
        gap: 13px;
    }

    .financial-overview {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 9px;
    }

    .financial-item {
        padding: 12px;
    }

    .financial-item strong {
        font-size: 15px;
    }

    .room-summary-grid {
        grid-template-columns: minmax(0, 1fr);
        gap: 9px;
    }

    .section-title {
        align-items: flex-start;
        flex-direction: column;
        gap: 6px;
    }

    .section-title h3 {
        font-size: 14px;
    }

    .chart-wrap {
        height: 240px;
    }

    .report-table {
        min-width: 760px;
    }

    .breakdown-row {
        gap: 8px;
    }

    .breakdown-amount {
        font-size: 11px;
    }
}

@media (max-width: 380px) {
    .report-page {
        padding: 9px !important;
    }

    .financial-overview {
        grid-template-columns: minmax(0, 1fr);
    }

    .report-heading h1 {
        font-size: 19px;
    }
}

/* =========================================================
   FLATPICKR CALENDAR - MOBILE CENTERED MODAL
========================================================= */

/* Overlay */

.calendar-mobile-overlay {
    position: fixed;
    inset: 0;
    z-index: 99998;
    background: rgba(15, 23, 42, .52);
    backdrop-filter: blur(2px);
    -webkit-backdrop-filter: blur(2px);
    display: none;
}

.calendar-mobile-overlay.active {
    display: block;
}

/* Calendar general */

.flatpickr-calendar {
    z-index: 99999 !important;
    font-family: inherit !important;
    border-radius: 13px !important;
    box-shadow: 0 15px 45px rgba(0, 0, 0, .18) !important;
    overflow: hidden !important;
}

.flatpickr-calendar.arrowTop::before,
.flatpickr-calendar.arrowTop::after,
.flatpickr-calendar.arrowBottom::before,
.flatpickr-calendar.arrowBottom::after {
    display: none !important;
}

/* Mobile calendar */

@media (max-width: 600px) {

    .flatpickr-calendar.mobile-centered-calendar,
    .flatpickr-calendar.mobile-centered-calendar.open {
        position: fixed !important;

        top: 50% !important;
        left: 50% !important;
        right: auto !important;
        bottom: auto !important;

        transform: translate(-50%, -50%) !important;

        width: min(330px, calc(100vw - 24px)) !important;
        min-width: 0 !important;
        max-width: calc(100vw - 24px) !important;

        margin: 0 !important;
        padding: 0 !important;

        z-index: 99999 !important;
        border-radius: 14px !important;
        overflow: hidden !important;
    }

    .flatpickr-calendar.mobile-centered-calendar .flatpickr-innerContainer,
    .flatpickr-calendar.mobile-centered-calendar .flatpickr-rContainer,
    .flatpickr-calendar.mobile-centered-calendar .flatpickr-days,
    .flatpickr-calendar.mobile-centered-calendar .dayContainer {
        width: 100% !important;
        min-width: 0 !important;
        max-width: 100% !important;
        box-sizing: border-box !important;
    }

    .flatpickr-calendar.mobile-centered-calendar .flatpickr-day {
        flex-basis: 14.2857% !important;
        max-width: 14.2857% !important;
        height: 38px !important;
        line-height: 38px !important;
        margin: 0 !important;
    }

    .flatpickr-calendar.mobile-centered-calendar .flatpickr-months {
        width: 100% !important;
        padding-top: 5px;
    }

    .flatpickr-calendar.mobile-centered-calendar .flatpickr-month {
        width: 100% !important;
    }

    .flatpickr-calendar.mobile-centered-calendar .flatpickr-current-month {
        width: 75%;
        font-size: 14px;
    }

    .flatpickr-calendar.mobile-centered-calendar .flatpickr-weekdays {
        width: 100% !important;
    }

    .flatpickr-calendar.mobile-centered-calendar .flatpickr-weekday {
        font-size: 10px;
    }

    .flatpickr-calendar.mobile-centered-calendar .flatpickr-time {
        width: 100%;
    }
}

@media (max-width: 380px) {
    .flatpickr-calendar.mobile-centered-calendar {
        width: calc(100vw - 18px) !important;
        max-width: calc(100vw - 18px) !important;
    }
}
</style>

<div class="report-page">

    <!-- PAGE HEADER -->

    <div class="report-heading">
        <div>
            <h1>Revenue & Financial Reports</h1>
            <p>Monitor hotel revenue, expenses, payment activity and room performance.</p>
        </div>

        <div class="heading-period">
            <div class="period-icon">▦</div>
            <div>
                <div style="font-size:9px;color:#98a2b3;text-transform:uppercase;letter-spacing:.06em;margin-bottom:3px;">
                    Reporting Period
                </div>
                <?= revenueEscape($selectedPeriodLabel) ?>
            </div>
        </div>
    </div>

    <!-- DATE FILTER -->

    <div class="report-card filter-card">

        <div class="filter-header">
            <div class="filter-header-icon">⌕</div>
            <div>
                <strong>Report Filters</strong>
                <span>Select a reporting period to review financial performance.</span>
            </div>
        </div>

        <form method="GET" class="filter-form">

            <div class="filter-field">
                <label for="start_date">Start Date</label>
                <input
                    type="text"
                    id="start_date"
                    name="start_date"
                    class="flatpickr-date"
                    value="<?= revenueEscape($startDate) ?>"
                    placeholder="Select start date"
                    autocomplete="off"
                    readonly
                    required
                >
            </div>

            <div class="filter-field">
                <label for="end_date">End Date</label>
                <input
                    type="text"
                    id="end_date"
                    name="end_date"
                    class="flatpickr-date"
                    value="<?= revenueEscape($endDate) ?>"
                    placeholder="Select end date"
                    autocomplete="off"
                    readonly
                    required
                >
            </div>

            <button type="submit" class="btn-report">
                <span>Apply Filters</span>
                <span>→</span>
            </button>

            <a href="revenue.php" class="btn-report btn-reset">
                Reset Filters
            </a>

        </form>
    </div>

    <!-- REVENUE STATISTICS -->

    <div class="stats-grid">

        <div class="stat-card" style="--card-accent:#7047eb;">
            <div class="stat-icon purple-icon">₹</div>
            <div class="stat-label">Selected Period Revenue</div>
            <div class="stat-value"><?= revenueMoney($selectedRevenue) ?></div>
            <div class="stat-note">
                <?= number_format($totalTransactions) ?> successful transactions
            </div>
        </div>

        <div class="stat-card" style="--card-accent:#159957;">
            <div class="stat-icon green-icon">↗</div>
            <div class="stat-label">Today's Revenue</div>
            <div class="stat-value"><?= revenueMoney($todayRevenue) ?></div>
            <div class="stat-note">Successful payments today</div>
        </div>

        <div class="stat-card" style="--card-accent:#3478d4;">
            <div class="stat-icon blue-icon">▣</div>
            <div class="stat-label">This Month's Revenue</div>
            <div class="stat-value"><?= revenueMoney($monthlyRevenue) ?></div>
            <div class="stat-note">Successful payments this month</div>
        </div>

        <div class="stat-card" style="--card-accent:#d98a25;">
            <div class="stat-icon orange-icon">◷</div>
            <div class="stat-label">Average Transaction</div>
            <div class="stat-value"><?= revenueMoney($averageTransaction) ?></div>
            <div class="stat-note">Average paid transaction value</div>
        </div>

    </div>

    <!-- EXPENSE STATISTICS -->

    <div class="stats-grid">

        <div class="stat-card" style="--card-accent:#dc4b4b;">
            <div class="stat-icon red-icon">−</div>
            <div class="stat-label">Paid Expenses</div>
            <div class="stat-value"><?= revenueMoney($paidExpenses) ?></div>
            <div class="stat-note">Selected reporting period</div>
        </div>

        <div class="stat-card" style="--card-accent:#d98a25;">
            <div class="stat-icon orange-icon">◷</div>
            <div class="stat-label">Pending Expenses</div>
            <div class="stat-value"><?= revenueMoney($pendingExpenses) ?></div>
            <div class="stat-note">Not deducted from surplus</div>
        </div>

        <div class="stat-card" style="--card-accent:#3478d4;">
            <div class="stat-icon blue-icon">▤</div>
            <div class="stat-label">Today's Paid Expenses</div>
            <div class="stat-value"><?= revenueMoney($todayExpenses) ?></div>
            <div class="stat-note">Recorded for today</div>
        </div>

        <div class="stat-card" style="--card-accent:#7047eb;">
            <div class="stat-icon purple-icon">▤</div>
            <div class="stat-label">This Month's Paid Expenses</div>
            <div class="stat-value"><?= revenueMoney($monthlyExpenses) ?></div>
            <div class="stat-note">Recorded this month</div>
        </div>

    </div>

    <!-- FINANCIAL OVERVIEW -->

    <div class="report-card section-card">

        <div class="section-title">
            <h3>Financial Overview</h3>
            <span><?= revenueEscape($selectedPeriodLabel) ?></span>
        </div>

        <div class="financial-overview">

            <div class="financial-item">
                <span>Total Paid Revenue</span>
                <strong><?= revenueMoney($selectedRevenue) ?></strong>
            </div>

            <div class="financial-item">
                <span>Paid Expenses</span>
                <strong><?= revenueMoney($paidExpenses) ?></strong>
            </div>

            <div class="financial-item">
                <span>Pending Expenses</span>
                <strong><?= revenueMoney($pendingExpenses) ?></strong>
            </div>

            <div class="financial-item">
                <span>Net Operating Surplus</span>
                <strong class="<?= $netOperatingSurplus >= 0 ? 'surplus-positive' : 'surplus-negative' ?>">
                    <?= revenueMoney($netOperatingSurplus) ?>
                </strong>
            </div>

        </div>

        <p class="financial-note">
            Net operating surplus is calculated as successful payment records
            minus paid expense records for the selected period. This is an
            operational cash-flow indicator, not a complete accounting profit.
            Refunds, taxes, depreciation and unrecorded costs are not automatically
            adjusted in this calculation.
        </p>

    </div>

    <!-- DAILY REVENUE AND PAYMENT BREAKDOWN -->

    <div class="content-grid">

        <div class="report-card">

            <div class="section-title">
                <h3>Daily Revenue Trend</h3>
                <span>Paid transactions by payment date</span>
            </div>

            <div class="chart-wrap">
                <canvas id="revenueChart"></canvas>
            </div>

        </div>

        <div class="report-card">

            <div class="section-title">
                <h3>Payment Method Breakdown</h3>
                <span>Successful payments only</span>
            </div>

            <?php if (empty($paymentMethods)): ?>

                <div class="empty-state">
                    <strong>No payment data available</strong>
                    No successful payment records found for this period.
                </div>

            <?php else: ?>

                <?php foreach ($paymentMethods as $method): ?>

                    <div class="breakdown-row">

                        <div class="breakdown-left">
                            <div class="breakdown-icon">
                                <?= revenueEscape(substr((string)$method['method'], 0, 1)) ?>
                            </div>

                            <div>
                                <div class="breakdown-method">
                                    <?= revenueEscape($method['method']) ?>
                                </div>

                                <span class="breakdown-count">
                                    <?= number_format((int)$method['transactions']) ?>
                                    transactions
                                </span>
                            </div>
                        </div>

                        <div class="breakdown-amount">
                            <?= revenueMoney($method['total']) ?>
                        </div>

                    </div>

                <?php endforeach; ?>

            <?php endif; ?>

        </div>

    </div>

    <!-- ROOM PERFORMANCE -->

    <div class="report-card section-card">

        <div class="section-title">
            <h3>Room Performance Analytics</h3>
            <span>Revenue attributed through paid booking payments</span>
        </div>

        <div class="room-summary-grid">

            <div class="room-summary-item">
                <span>Total Rooms</span>
                <strong><?= number_format($totalRooms) ?></strong>
            </div>

            <div class="room-summary-item">
                <span>Rooms With Revenue</span>
                <strong><?= number_format($roomsWithRevenue) ?></strong>
            </div>

            <div class="room-summary-item">
                <span>Paid Bookings</span>
                <strong><?= number_format($totalRoomBookings) ?></strong>
            </div>

        </div>

        <div class="table-wrap">

            <table class="report-table">

                <thead>
                    <tr>
                        <th>Room</th>
                        <th>Room Price</th>
                        <th>Paid Bookings</th>
                        <th>Transactions</th>
                        <th>Average Payment</th>
                        <th>Total Revenue</th>
                        <th>Room Status</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (empty($roomPerformance)): ?>

                    <tr>
                        <td colspan="7">
                            <div class="empty-state">
                                <strong>No room records found</strong>
                                Room information is currently unavailable.
                            </div>
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($roomPerformance as $room): ?>

                        <tr>

                            <td>
                                <span class="room-name">
                                    <?= revenueEscape($room['room_name']) ?>
                                </span>
                                <span class="table-muted">
                                    Room ID: #<?= (int)$room['room_id'] ?>
                                </span>
                            </td>

                            <td>
                                <?= revenueMoney($room['room_price']) ?>
                            </td>

                            <td class="table-primary">
                                <?= number_format((int)$room['paid_bookings']) ?>
                            </td>

                            <td>
                                <?= number_format((int)$room['transactions']) ?>
                            </td>

                            <td>
                                <?= revenueMoney($room['average_payment']) ?>
                            </td>

                            <td class="room-revenue">
                                <?= revenueMoney($room['total_revenue']) ?>
                            </td>

                            <td>
                                <span class="room-status">
                                    <?= revenueEscape($room['room_status'] ?: 'Unknown') ?>
                                </span>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

        <p class="financial-note">
            Room revenue is attributed using payments.order_id →
            orders.id → orders.room_id → rooms.id. Only payments marked
            as paid and created within the selected reporting period are included.
            Rooms without revenue are also displayed.
        </p>

    </div>

    <!-- PAYMENT HISTORY -->

    <div class="report-card section-card">

        <div class="section-title">
            <h3>Payment Transaction History</h3>
            <span>Latest 100 payment records in selected period</span>
        </div>

        <div class="table-wrap">

            <table class="report-table">

                <thead>
                    <tr>
                        <th>Payment ID</th>
                        <th>Booking</th>
                        <th>Customer</th>
                        <th>Room</th>
                        <th>Payment Method</th>
                        <th>Transaction Reference</th>
                        <th>Amount</th>
                        <th>Status</th>
                        <th>Date</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (empty($paymentHistory)): ?>

                    <tr>
                        <td colspan="9">
                            <div class="empty-state">
                                <strong>No payment history found</strong>
                                No payment records are available for this period.
                            </div>
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($paymentHistory as $payment): ?>

                        <?php
                        $paymentStatus = strtolower(
                            trim((string)($payment['payment_status'] ?? 'other'))
                        );

                        $statusClass = revenueStatusClass($paymentStatus);
                        ?>

                        <tr>

                            <td class="table-primary">
                                #<?= (int)$payment['id'] ?>
                            </td>

                            <td>
                                <?= $payment['order_id'] !== null
                                    ? '#' . (int)$payment['order_id']
                                    : '—' ?>

                                <?php if (!empty($payment['booking_status'])): ?>
                                    <span class="table-muted">
                                        <?= revenueEscape($payment['booking_status']) ?>
                                    </span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <span class="table-primary">
                                    <?= revenueEscape($payment['user_name'] ?: 'Unknown Customer') ?>
                                </span>
                                <span class="table-muted">
                                    <?= revenueEscape($payment['email'] ?? '') ?>
                                </span>
                            </td>

                            <td>
                                <?= !empty($payment['room_name'])
                                    ? revenueEscape($payment['room_name'])
                                    : '—' ?>
                            </td>

                            <td>
                                <?= revenueEscape(
                                    trim((string)$payment['payment_method']) !== ''
                                        ? $payment['payment_method']
                                        : 'Other'
                                ) ?>
                            </td>

                            <td>
                                <?= revenueEscape(
                                    $payment['razorpay_payment_id'] ?: '—'
                                ) ?>
                            </td>

                            <td class="table-primary">
                                <?= revenueMoney($payment['amount']) ?>
                            </td>

                            <td>
                                <span class="status-pill <?= $statusClass ?>">
                                    <?= revenueEscape($paymentStatus) ?>
                                </span>
                            </td>

                            <td>
                                <?= !empty($payment['created_at'])
                                    ? date('d M Y, h:i A', strtotime($payment['created_at']))
                                    : '—' ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

    <!-- EXPENSE HISTORY -->

    <div class="report-card section-card">

        <div class="section-title">
            <h3>Expense History</h3>
            <span>
                <?= number_format($totalExpenseRecords) ?>
                records in selected period · Latest 100 displayed
            </span>
        </div>

        <div class="table-wrap">

            <table class="report-table">

                <thead>
                    <tr>
                        <th>Expense ID</th>
                        <th>Date</th>
                        <th>Expense</th>
                        <th>Category</th>
                        <th>Payment Method</th>
                        <th>Reference</th>
                        <th>Amount</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (empty($expenseHistory)): ?>

                    <tr>
                        <td colspan="8">
                            <div class="empty-state">
                                <strong>No expense records found</strong>
                                No expenses were recorded during this period.
                            </div>
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($expenseHistory as $expense): ?>

                        <?php
                        $expenseStatus = strtolower(
                            trim((string)($expense['status'] ?? 'other'))
                        );

                        $expenseStatusClass = revenueStatusClass($expenseStatus);
                        ?>

                        <tr>

                            <td class="table-primary">
                                #<?= (int)$expense['id'] ?>
                            </td>

                            <td>
                                <?= !empty($expense['expense_date'])
                                    ? date('d M Y', strtotime($expense['expense_date']))
                                    : '—' ?>
                            </td>

                            <td class="table-primary">
                                <?= revenueEscape($expense['title']) ?>
                            </td>

                            <td>
                                <?= revenueEscape($expense['category']) ?>
                            </td>

                            <td>
                                <?= revenueEscape(
                                    trim((string)$expense['payment_method']) !== ''
                                        ? $expense['payment_method']
                                        : 'Other'
                                ) ?>
                            </td>

                            <td>
                                <?= revenueEscape($expense['reference_no'] ?: '—') ?>
                            </td>

                            <td class="table-primary">
                                <?= revenueMoney($expense['amount']) ?>
                            </td>

                            <td>
                                <span class="status-pill <?= $expenseStatusClass ?>">
                                    <?= revenueEscape($expenseStatus) ?>
                                </span>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

<!-- CALENDAR OVERLAY -->

<div
    id="calendarMobileOverlay"
    class="calendar-mobile-overlay"
    aria-hidden="true"
></div>

<!-- FLATPICKR JAVASCRIPT -->

<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

<!-- CHART.JS -->

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {

    /* =====================================================
       MOBILE RESPONSIVE FLATPICKR CALENDAR
    ===================================================== */

    const startInput = document.getElementById('start_date');
    const endInput = document.getElementById('end_date');
    const overlay = document.getElementById('calendarMobileOverlay');

    if (typeof flatpickr !== 'undefined' && startInput && endInput) {

        const isMobile = window.matchMedia('(max-width: 600px)');

        let activeCalendar = null;

        function showCalendarOverlay() {
            if (!isMobile.matches || !overlay) {
                return;
            }

            overlay.classList.add('active');
            overlay.setAttribute('aria-hidden', 'false');

            document.body.classList.add('calendar-open');
        }

        function hideCalendarOverlay() {
            if (!overlay) {
                return;
            }

            overlay.classList.remove('active');
            overlay.setAttribute('aria-hidden', 'true');

            document.body.classList.remove('calendar-open');
        }

        function positionCalendar(calendar) {

            if (!calendar || !isMobile.matches) {
                return;
            }

            calendar.classList.add('mobile-centered-calendar');

            calendar.style.position = 'fixed';
            calendar.style.top = '50%';
            calendar.style.left = '50%';
            calendar.style.right = 'auto';
            calendar.style.bottom = 'auto';
            calendar.style.transform = 'translate(-50%, -50%)';
            calendar.style.margin = '0';
            calendar.style.zIndex = '99999';

            calendar.style.width = 'min(330px, calc(100vw - 24px))';
            calendar.style.maxWidth = 'calc(100vw - 24px)';
        }

        function createDatePicker(element, options = {}) {

            return flatpickr(element, {

                dateFormat: 'Y-m-d',
                altInput: true,
                altFormat: 'd M Y',

                allowInput: false,
                clickOpens: true,

                disableMobile: true,

                appendTo: document.body,

                position: 'auto',

                maxDate: '<?= revenueEscape($today) ?>',

                monthSelectorType: 'static',

                animate: true,

                locale: {
                    firstDayOfWeek: 1
                },

                ...options,

                onReady: function (selectedDates, dateString, instance) {

                    instance.calendarContainer.classList.add('hotel-calendar');

                    if (isMobile.matches) {
                        positionCalendar(instance.calendarContainer);
                    }

                    if (typeof options.onReady === 'function') {
                        options.onReady(selectedDates, dateString, instance);
                    }
                },

                onOpen: function (selectedDates, dateString, instance) {

                    activeCalendar = instance;

                    if (isMobile.matches) {
                        showCalendarOverlay();
                        positionCalendar(instance.calendarContainer);
                    }

                    if (typeof options.onOpen === 'function') {
                        options.onOpen(selectedDates, dateString, instance);
                    }
                },

                onClose: function (selectedDates, dateString, instance) {

                    if (activeCalendar === instance) {
                        activeCalendar = null;
                    }

                    hideCalendarOverlay();

                    if (typeof options.onClose === 'function') {
                        options.onClose(selectedDates, dateString, instance);
                    }
                }

            });
        }

        /* Start date picker */

        const startPicker = createDatePicker(startInput, {

            defaultDate: '<?= revenueEscape($startDate) ?>',

            onChange: function (selectedDates, dateString) {

                if (!dateString) {
                    endPicker.set('minDate', null);
                    return;
                }

                endPicker.set('minDate', dateString);

                if (endPicker.selectedDates.length > 0) {

                    const selectedStart = new Date(dateString + 'T00:00:00');
                    const selectedEnd = endPicker.selectedDates[0];

                    if (selectedEnd < selectedStart) {
                        endPicker.setDate(dateString, true);
                    }
                }
            }
        });

        /* End date picker */

        const endPicker = createDatePicker(endInput, {

            defaultDate: '<?= revenueEscape($endDate) ?>',

            minDate: '<?= revenueEscape($startDate) ?>',

            onChange: function (selectedDates, dateString) {

                if (dateString) {
                    startPicker.set('maxDate', '<?= revenueEscape($today) ?>');
                }
            }
        });

        /* Keep both calendars within viewport after orientation change */

        window.addEventListener('resize', function () {

            if (activeCalendar && activeCalendar.isOpen) {

                if (isMobile.matches) {
                    showCalendarOverlay();
                    positionCalendar(activeCalendar.calendarContainer);
                } else {
                    hideCalendarOverlay();

                    activeCalendar.calendarContainer.classList.remove(
                        'mobile-centered-calendar'
                    );

                    activeCalendar.calendarContainer.style.position = '';
                    activeCalendar.calendarContainer.style.top = '';
                    activeCalendar.calendarContainer.style.left = '';
                    activeCalendar.calendarContainer.style.transform = '';
                    activeCalendar.calendarContainer.style.width = '';
                    activeCalendar.calendarContainer.style.maxWidth = '';
                }
            }
        });

        /* Close calendar when user taps outside the calendar */

        if (overlay) {

            overlay.addEventListener('click', function () {

                if (activeCalendar && activeCalendar.isOpen) {
                    activeCalendar.close();
                }

                hideCalendarOverlay();
            });
        }

        /* Close on Escape */

        document.addEventListener('keydown', function (event) {

            if (event.key === 'Escape' && activeCalendar) {
                activeCalendar.close();
                hideCalendarOverlay();
            }
        });
    }

    /* =====================================================
       REVENUE CHART
    ===================================================== */

    const chartCanvas = document.getElementById('revenueChart');

    if (!chartCanvas) {
        return;
    }

    const labels = <?= json_encode(
        $chartLabels,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
    ) ?>;

    const values = <?= json_encode(
        $chartValues,
        JSON_NUMERIC_CHECK
    ) ?>;

    if (typeof Chart === 'undefined') {

        chartCanvas.parentElement.innerHTML =
            '<div class="empty-state">Chart library could not be loaded. Please check your internet connection.</div>';

        return;
    }

    new Chart(chartCanvas, {

        type: 'line',

        data: {
            labels: labels,

            datasets: [{
                label: 'Revenue',
                data: values,

                borderColor: '#7652f5',
                backgroundColor: 'rgba(118, 82, 245, 0.10)',

                borderWidth: 2.5,
                fill: true,
                tension: 0.35,

                pointRadius: 3,
                pointHoverRadius: 6,
                pointBackgroundColor: '#7652f5',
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

                    backgroundColor: '#172033',
                    padding: 12,
                    cornerRadius: 8,

                    callbacks: {

                        label: function (context) {

                            return 'Revenue: ₹' +
                                Number(context.parsed.y).toLocaleString('en-IN', {
                                    minimumFractionDigits: 2,
                                    maximumFractionDigits: 2
                                });
                        }

                    }
                }

            },

            scales: {

                y: {

                    beginAtZero: true,

                    ticks: {

                        callback: function (value) {

                            return '₹' +
                                Number(value).toLocaleString('en-IN');
                        },

                        color: '#94a3b8',

                        font: {
                            size: 10
                        }
                    },

                    grid: {
                        color: '#f1f3f7',
                        drawBorder: false
                    }

                },

                x: {

                    ticks: {
                        color: '#94a3b8',

                        font: {
                            size: 10
                        }
                    },

                    grid: {
                        display: false
                    }

                }

            }

        }

    });

});
</script>

<?php
require_once __DIR__ . '/../../includes/footer.php';
?>