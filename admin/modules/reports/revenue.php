
<?php
/* =========================================================
   HOTEL LUX - REVENUE & FINANCIAL REPORT
   File: admin/modules/reports/revenue.php
   Version: Premium Financial Dashboard
========================================================= */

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
   Based on successful payment records.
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
   Fixed grouping for NULL / empty payment methods.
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

/*
 * Create a complete date series.
 * Dates without revenue will show zero in the chart.
 */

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
   Revenue is based on paid payments linked to bookings.
   All rooms are displayed, including rooms with zero revenue.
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

<style>
/* =========================================================
   HOTEL LUX - PREMIUM FINANCIAL DASHBOARD
========================================================= */

.report-page {
    padding: 26px;
    color: #1e293b;
    max-width: 1700px;
    margin: 0 auto;
}

.report-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 18px;
    flex-wrap: wrap;
    margin-bottom: 25px;
}

.report-heading h1 {
    font-size: 27px;
    font-weight: 800;
    margin: 0;
    color: #172033;
    letter-spacing: -.6px;
}

.report-heading p {
    color: #7b8798;
    margin: 7px 0 0;
    font-size: 13px;
}

.heading-period {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 9px 13px;
    border: 1px solid #e8eaf1;
    background: #fff;
    border-radius: 9px;
    color: #64748b;
    font-size: 12px;
    font-weight: 700;
}

/* Cards */

.report-card,
.stat-card {
    background: #fff;
    border: 1px solid #e9ebf2;
    border-radius: 15px;
    box-shadow: 0 4px 18px rgba(15, 23, 42, .035);
    min-width: 0;
}

.report-card {
    padding: 22px;
}

.report-card h3 {
    font-size: 15px;
    font-weight: 750;
    margin: 0;
    color: #263247;
}

.section-card {
    margin-bottom: 22px;
}

.section-title {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 19px;
}

.section-title h3 {
    font-size: 16px;
    font-weight: 800;
    color: #172033;
    margin: 0;
}

.section-title span {
    color: #94a3b8;
    font-size: 11px;
}

/* Filter */

.filter-card {
    margin-bottom: 22px;
    padding: 19px 21px;
}

.filter-form {
    display: flex;
    align-items: end;
    gap: 13px;
    flex-wrap: wrap;
}

.filter-field {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.filter-field label {
    font-size: 11px;
    font-weight: 800;
    color: #64748b;
    text-transform: uppercase;
    letter-spacing: .04em;
}

.filter-field input {
    min-width: 185px;
    padding: 10px 12px;
    border: 1px solid #dfe4ed;
    border-radius: 8px;
    color: #334155;
    background: #fff;
    font-size: 13px;
    outline: none;
    transition: .2s;
}

.filter-field input:focus {
    border-color: #7652f5;
    box-shadow: 0 0 0 3px rgba(118, 82, 245, .09);
}

.btn-report {
    border: 0;
    border-radius: 8px;
    padding: 11px 17px;
    background: #6d4aff;
    color: #fff;
    font-weight: 750;
    cursor: pointer;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    font-size: 12px;
    transition: .2s;
}

.btn-report:hover {
    background: #5735e8;
    color: #fff;
    transform: translateY(-1px);
}

.btn-reset {
    background: #f1f5f9;
    color: #475569;
}

.btn-reset:hover {
    background: #e2e8f0;
    color: #334155;
}

/* Statistics */

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 20px;
}

.stat-card {
    padding: 20px;
    position: relative;
    overflow: hidden;
    transition: transform .2s, box-shadow .2s;
}

.stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 9px 24px rgba(15, 23, 42, .065);
}

.stat-label {
    color: #7b8798;
    font-size: 11px;
    font-weight: 800;
    margin-bottom: 13px;
    text-transform: uppercase;
    letter-spacing: .035em;
    padding-right: 42px;
}

.stat-value {
    font-size: 23px;
    font-weight: 850;
    color: #172033;
    overflow-wrap: anywhere;
    letter-spacing: -.5px;
}

.stat-note {
    font-size: 11px;
    color: #94a3b8;
    margin-top: 8px;
}

.stat-icon {
    position: absolute;
    right: 17px;
    top: 17px;
    width: 36px;
    height: 36px;
    border-radius: 10px;
    display: grid;
    place-items: center;
    font-size: 16px;
    font-weight: 800;
}

.purple-icon { background: #f0ebff; color: #7047eb; }
.green-icon { background: #e8f8ef; color: #159957; }
.orange-icon { background: #fff3e5; color: #e58a22; }
.red-icon { background: #fff0f0; color: #dc4b4b; }
.blue-icon { background: #eaf3ff; color: #3478d4; }

/* Main content grid */

.content-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.65fr) minmax(280px, 1fr);
    gap: 20px;
    margin-bottom: 22px;
}

.chart-wrap {
    height: 300px;
    position: relative;
    margin-top: 20px;
}

/* Breakdown */

.breakdown-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 14px 0;
    border-bottom: 1px solid #f0f2f6;
    font-size: 13px;
}

.breakdown-row:last-child {
    border-bottom: 0;
}

.breakdown-method {
    color: #475569;
    font-weight: 650;
    text-transform: capitalize;
}

.breakdown-amount {
    font-weight: 800;
    color: #172033;
    white-space: nowrap;
}

.breakdown-count {
    display: block;
    color: #94a3b8;
    font-size: 11px;
    margin-top: 4px;
}

/* Financial overview */

.financial-overview {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 12px;
    margin-top: 18px;
}

.financial-item {
    padding: 16px;
    background: #f8fafc;
    border: 1px solid #edf0f5;
    border-radius: 10px;
}

.financial-item span {
    display: block;
    font-size: 10px;
    font-weight: 800;
    color: #8490a2;
    text-transform: uppercase;
    letter-spacing: .04em;
    margin-bottom: 9px;
}

.financial-item strong {
    font-size: 17px;
    font-weight: 850;
    color: #263247;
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
    font-size: 11px;
    line-height: 1.7;
    color: #94a3b8;
}

/* Room analytics */

.room-summary-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
    margin-bottom: 19px;
}

.room-summary-item {
    padding: 15px;
    background: #f8fafc;
    border: 1px solid #edf0f5;
    border-radius: 10px;
}

.room-summary-item span {
    display: block;
    font-size: 10px;
    font-weight: 800;
    color: #8490a2;
    text-transform: uppercase;
    letter-spacing: .04em;
    margin-bottom: 8px;
}

.room-summary-item strong {
    display: block;
    color: #263247;
    font-size: 19px;
    font-weight: 850;
}

.room-name {
    color: #172033;
    font-weight: 750;
}

.room-price {
    display: block;
    color: #94a3b8;
    font-size: 10px;
    margin-top: 4px;
}

.room-status {
    display: inline-block;
    font-size: 10px;
    font-weight: 750;
    padding: 5px 9px;
    border-radius: 20px;
    text-transform: capitalize;
    background: #f1f5f9;
    color: #64748b;
}

.room-revenue {
    color: #159957;
    font-weight: 850;
}

/* Tables */

.table-wrap {
    overflow-x: auto;
    width: 100%;
}

.report-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 760px;
}

.report-table th {
    text-align: left;
    padding: 12px 13px;
    background: #f8fafc;
    color: #718096;
    font-size: 10px;
    font-weight: 850;
    text-transform: uppercase;
    letter-spacing: .045em;
    white-space: nowrap;
}

.report-table td {
    padding: 13px;
    border-bottom: 1px solid #f0f2f6;
    font-size: 12px;
    color: #526075;
    vertical-align: middle;
}

.report-table tbody tr:hover {
    background: #fbfcff;
}

.report-table tr:last-child td {
    border-bottom: 0;
}

.table-primary {
    color: #172033;
    font-weight: 750;
}

.table-muted {
    display: block;
    color: #94a3b8;
    font-size: 10px;
    margin-top: 4px;
}

.status-pill {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 800;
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

.empty-state {
    padding: 32px 15px;
    text-align: center;
    color: #94a3b8;
    font-size: 12px;
}

.empty-state strong {
    display: block;
    color: #64748b;
    margin-bottom: 5px;
}

/* Responsive */

@media (max-width: 1200px) {
    .stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .financial-overview {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 850px) {
    .content-grid {
        grid-template-columns: 1fr;
    }

    .report-page {
        padding: 18px;
    }
}

@media (max-width: 600px) {
    .report-page {
        padding: 13px;
    }

    .report-heading h1 {
        font-size: 22px;
    }

    .stats-grid {
        grid-template-columns: 1fr;
    }

    .filter-form {
        align-items: stretch;
    }

    .filter-field,
    .filter-field input {
        width: 100%;
    }

    .filter-form .btn-report {
        flex: 1;
    }

    .financial-overview {
        grid-template-columns: 1fr 1fr;
    }

    .room-summary-grid {
        grid-template-columns: 1fr;
    }

    .stat-value {
        font-size: 21px;
    }

    .report-card {
        padding: 16px;
    }
}

@media (max-width: 380px) {
    .financial-overview {
        grid-template-columns: 1fr;
    }
}
</style>

<div class="report-page">

    <!-- PAGE HEADER -->

    <div class="report-heading">
        <div>
            <h1>Revenue & Financial Reports</h1>
            <p>Financial performance, room revenue and expense monitoring.</p>
        </div>

        <div class="heading-period">
            <span>Reporting Period:</span>
            <?= revenueEscape($selectedPeriodLabel) ?>
        </div>
    </div>

    <!-- DATE FILTER -->

    <div class="report-card filter-card">
        <form method="GET" class="filter-form">

            <div class="filter-field">
                <label for="start_date">Start Date</label>
                <input
                    type="date"
                    id="start_date"
                    name="start_date"
                    value="<?= revenueEscape($startDate) ?>"
                    max="<?= revenueEscape($today) ?>"
                    required
                >
            </div>

            <div class="filter-field">
                <label for="end_date">End Date</label>
                <input
                    type="date"
                    id="end_date"
                    name="end_date"
                    value="<?= revenueEscape($endDate) ?>"
                    max="<?= revenueEscape($today) ?>"
                    required
                >
            </div>

            <button type="submit" class="btn-report">
                Apply Filters
            </button>

            <a href="revenue.php" class="btn-report btn-reset">
                Reset Filters
            </a>

        </form>
    </div>

    <!-- REVENUE STATISTICS -->

    <div class="stats-grid">

        <div class="stat-card">
            <div class="stat-icon purple-icon">₹</div>
            <div class="stat-label">Selected Period Revenue</div>
            <div class="stat-value"><?= revenueMoney($selectedRevenue) ?></div>
            <div class="stat-note">
                <?= number_format($totalTransactions) ?> successful transactions
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon green-icon">↗</div>
            <div class="stat-label">Today's Revenue</div>
            <div class="stat-value"><?= revenueMoney($todayRevenue) ?></div>
            <div class="stat-note">Successful payments today</div>
        </div>

        <div class="stat-card">
            <div class="stat-icon blue-icon">▣</div>
            <div class="stat-label">This Month's Revenue</div>
            <div class="stat-value"><?= revenueMoney($monthlyRevenue) ?></div>
            <div class="stat-note">Successful payments this month</div>
        </div>

        <div class="stat-card">
            <div class="stat-icon orange-icon">◷</div>
            <div class="stat-label">Average Transaction</div>
            <div class="stat-value"><?= revenueMoney($averageTransaction) ?></div>
            <div class="stat-note">Average paid transaction value</div>
        </div>

    </div>

    <!-- EXPENSE STATISTICS -->

    <div class="stats-grid">

        <div class="stat-card">
            <div class="stat-icon red-icon">−</div>
            <div class="stat-label">Paid Expenses</div>
            <div class="stat-value"><?= revenueMoney($paidExpenses) ?></div>
            <div class="stat-note">Selected reporting period</div>
        </div>

        <div class="stat-card">
            <div class="stat-icon orange-icon">◷</div>
            <div class="stat-label">Pending Expenses</div>
            <div class="stat-value"><?= revenueMoney($pendingExpenses) ?></div>
            <div class="stat-note">Not deducted from surplus</div>
        </div>

        <div class="stat-card">
            <div class="stat-icon blue-icon">▤</div>
            <div class="stat-label">Today's Paid Expenses</div>
            <div class="stat-value"><?= revenueMoney($todayExpenses) ?></div>
            <div class="stat-note">Recorded for today</div>
        </div>

        <div class="stat-card">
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

                        <div>
                            <div class="breakdown-method">
                                <?= revenueEscape($method['method']) ?>
                            </div>

                            <span class="breakdown-count">
                                <?= number_format((int)$method['transactions']) ?>
                                transactions
                            </span>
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

<!-- CHART.JS -->

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {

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
