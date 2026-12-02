
<?php
/* =========================================================
   HOTEL LUX - REVENUE & FINANCIAL REPORT
   File: admin/modules/reports/revenue.php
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

    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }

    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc() ?? [];
    $stmt->close();

    return $row;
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

/* =========================================================
   REVENUE SUMMARY
   Revenue is based on successful payments.created_at.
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
   Only paid expenses are deducted from revenue.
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

/* =========================================================
   NET OPERATING SURPLUS
   This is a simple recorded cash-flow indicator,
   not a complete accounting profit calculation.
========================================================= */

$netOperatingSurplus = $selectedRevenue - $paidExpenses;

/* =========================================================
   EXPENSE TOTALS FOR TODAY AND THIS MONTH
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

$paymentMethods = [];

$stmt = $conn->prepare(
    "SELECT
        COALESCE(NULLIF(payment_method, ''), 'Other') AS method,
        COUNT(*) AS transactions,
        COALESCE(SUM(amount), 0) AS total
     FROM payments
     WHERE payment_status = 'paid'
       AND created_at BETWEEN ? AND ?
     GROUP BY payment_method
     ORDER BY total DESC"
);

$stmt->bind_param('ss', $startDateTime, $endDateTime);
$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $paymentMethods[] = $row;
}

$stmt->close();

/* =========================================================
   DAILY REVENUE CHART
========================================================= */

$dailyRevenue = [];

$stmt = $conn->prepare(
    "SELECT
        DATE(created_at) AS revenue_date,
        COALESCE(SUM(amount), 0) AS total
     FROM payments
     WHERE payment_status = 'paid'
       AND created_at BETWEEN ? AND ?
     GROUP BY DATE(created_at)
     ORDER BY revenue_date ASC"
);

$stmt->bind_param('ss', $startDateTime, $endDateTime);
$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $dailyRevenue[] = $row;
}

$stmt->close();

$chartLabels = [];
$chartValues = [];

foreach ($dailyRevenue as $row) {
    $chartLabels[] = date('d M', strtotime($row['revenue_date']));
    $chartValues[] = (float)$row['total'];
}

/* =========================================================
   PAYMENT HISTORY
========================================================= */

$paymentHistory = [];

$stmt = $conn->prepare(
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
        o.booking_status
     FROM payments p
     LEFT JOIN orders o ON p.order_id = o.id
     WHERE p.created_at BETWEEN ? AND ?
     ORDER BY p.created_at DESC
     LIMIT 100"
);

$stmt->bind_param('ss', $startDateTime, $endDateTime);
$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $paymentHistory[] = $row;
}

$stmt->close();

/* =========================================================
   RECENT EXPENSE HISTORY
========================================================= */

$expenseHistory = [];

$stmt = $conn->prepare(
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
     LIMIT 100"
);

$stmt->bind_param('ss', $startDate, $endDate);
$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $expenseHistory[] = $row;
}

$stmt->close();

/* =========================================================
   PAGE
========================================================= */

$pageTitle = 'Revenue & Financial Reports';

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.report-page {
    padding: 24px;
    color: #1e293b;
}

.report-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
    margin-bottom: 24px;
}

.report-heading h1 {
    font-size: 27px;
    font-weight: 750;
    margin: 0;
    color: #172033;
}

.report-heading p {
    color: #64748b;
    margin: 6px 0 0;
    font-size: 14px;
}

.report-card {
    background: #fff;
    border: 1px solid #e8eaf0;
    border-radius: 16px;
    padding: 21px;
    box-shadow: 0 4px 16px rgba(15, 23, 42, .035);
    min-width: 0;
}

.report-card h3 {
    font-size: 15px;
    font-weight: 700;
    margin: 0 0 17px;
    color: #334155;
}

.filter-card {
    margin-bottom: 22px;
}

.filter-form {
    display: flex;
    align-items: end;
    gap: 14px;
    flex-wrap: wrap;
}

.filter-field {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.filter-field label {
    font-size: 12px;
    font-weight: 700;
    color: #64748b;
}

.filter-field input {
    min-width: 180px;
    padding: 10px 12px;
    border: 1px solid #dbe1ea;
    border-radius: 9px;
    color: #334155;
    background: #fff;
}

.btn-report {
    border: 0;
    border-radius: 9px;
    padding: 11px 18px;
    background: #6d4aff;
    color: #fff;
    font-weight: 700;
    cursor: pointer;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 13px;
}

.btn-report:hover {
    background: #5735e8;
    color: #fff;
}

.btn-reset {
    background: #f1f5f9;
    color: #475569;
}

.btn-reset:hover {
    background: #e2e8f0;
    color: #334155;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 22px;
}

.stat-card {
    background: #fff;
    border: 1px solid #e8eaf0;
    border-radius: 15px;
    padding: 19px;
    box-shadow: 0 4px 16px rgba(15, 23, 42, .035);
    position: relative;
    overflow: hidden;
}

.stat-label {
    color: #64748b;
    font-size: 12px;
    font-weight: 700;
    margin-bottom: 12px;
}

.stat-value {
    font-size: 24px;
    font-weight: 800;
    color: #172033;
    overflow-wrap: anywhere;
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
    width: 37px;
    height: 37px;
    border-radius: 11px;
    display: grid;
    place-items: center;
    font-size: 17px;
}

.purple-icon { background: #f0ebff; color: #7047eb; }
.green-icon { background: #e8f8ef; color: #159957; }
.orange-icon { background: #fff3e5; color: #e58a22; }
.red-icon { background: #fff0f0; color: #dc4b4b; }
.blue-icon { background: #eaf3ff; color: #3478d4; }

.content-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.7fr) minmax(280px, 1fr);
    gap: 20px;
    margin-bottom: 22px;
}

.chart-wrap {
    height: 300px;
    position: relative;
}

.breakdown-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 13px 0;
    border-bottom: 1px solid #f0f2f6;
    font-size: 13px;
}

.breakdown-row:last-child {
    border-bottom: 0;
}

.breakdown-method {
    color: #475569;
    font-weight: 600;
    text-transform: capitalize;
}

.breakdown-amount {
    font-weight: 750;
    color: #172033;
}

.breakdown-count {
    display: block;
    color: #94a3b8;
    font-size: 11px;
    margin-top: 3px;
}

.section-card {
    margin-bottom: 22px;
}

.section-title {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 17px;
    flex-wrap: wrap;
}

.section-title h3 {
    margin: 0;
    font-size: 17px;
    font-weight: 750;
    color: #172033;
}

.section-title span {
    color: #94a3b8;
    font-size: 12px;
}

.table-wrap {
    overflow-x: auto;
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
    color: #64748b;
    font-size: 11px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .04em;
    white-space: nowrap;
}

.report-table td {
    padding: 13px;
    border-bottom: 1px solid #f0f2f6;
    font-size: 12px;
    color: #475569;
    vertical-align: middle;
}

.report-table tr:last-child td {
    border-bottom: 0;
}

.table-primary {
    color: #172033;
    font-weight: 700;
}

.table-muted {
    display: block;
    color: #94a3b8;
    font-size: 11px;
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

.status-paid,
.status-success {
    color: #15803d;
    background: #dcfce7;
}

.status-pending {
    color: #b45309;
    background: #fef3c7;
}

.status-failed,
.status-cancelled {
    color: #b91c1c;
    background: #fee2e2;
}

.status-other {
    color: #475569;
    background: #f1f5f9;
}

.empty-state {
    padding: 30px 15px;
    text-align: center;
    color: #94a3b8;
    font-size: 13px;
}

.financial-note {
    margin-top: 13px;
    font-size: 11px;
    line-height: 1.6;
    color: #94a3b8;
}

.surplus-positive {
    color: #159957;
}

.surplus-negative {
    color: #dc4b4b;
}

@media (max-width: 1100px) {
    .stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 760px) {
    .report-page {
        padding: 15px;
    }

    .content-grid {
        grid-template-columns: 1fr;
    }

    .filter-field,
    .filter-field input {
        width: 100%;
    }

    .filter-form {
        align-items: stretch;
    }

    .filter-form .btn-report {
        flex: 1;
    }
}

@media (max-width: 480px) {
    .stats-grid {
        grid-template-columns: 1fr;
    }

    .stat-value {
        font-size: 22px;
    }
}
</style>

<div class="report-page">

    <!-- PAGE HEADER -->
    <div class="report-heading">
        <div>
            <h1>Revenue & Financial Reports</h1>
            <p>Monitor hotel revenue, expenses and financial performance.</p>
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
                    required
                >
            </div>

            <button type="submit" class="btn-report">
                Apply Filters
            </button>

            <a href="revenue.php" class="btn-report btn-reset">
                Reset
            </a>

        </form>
    </div>

    <!-- REVENUE STATS -->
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
            <div class="stat-note">
                <?= number_format($totalTransactions) ?> paid transactions
            </div>
        </div>

    </div>

    <!-- EXPENSE STATS -->
    <div class="stats-grid">

        <div class="stat-card">
            <div class="stat-icon red-icon">−</div>
            <div class="stat-label">Paid Expenses</div>
            <div class="stat-value"><?= revenueMoney($paidExpenses) ?></div>
            <div class="stat-note">For selected date range</div>
        </div>

        <div class="stat-card">
            <div class="stat-icon orange-icon">◷</div>
            <div class="stat-label">Pending Expenses</div>
            <div class="stat-value"><?= revenueMoney($pendingExpenses) ?></div>
            <div class="stat-note">Not yet deducted from surplus</div>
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
            <span><?= revenueEscape($startDate) ?> to <?= revenueEscape($endDate) ?></span>
        </div>

        <div class="breakdown-row">
            <span class="breakdown-method">Total Paid Revenue</span>
            <span class="breakdown-amount"><?= revenueMoney($selectedRevenue) ?></span>
        </div>

        <div class="breakdown-row">
            <span class="breakdown-method">Less: Paid Expenses</span>
            <span class="breakdown-amount"><?= revenueMoney($paidExpenses) ?></span>
        </div>

        <div class="breakdown-row">
            <span class="breakdown-method">Pending Expenses (not deducted)</span>
            <span class="breakdown-amount"><?= revenueMoney($pendingExpenses) ?></span>
        </div>

        <div class="breakdown-row">
            <strong class="table-primary">Net Operating Surplus</strong>
            <strong class="breakdown-amount <?= $netOperatingSurplus >= 0 ? 'surplus-positive' : 'surplus-negative' ?>">
                <?= revenueMoney($netOperatingSurplus) ?>
            </strong>
        </div>

        <p class="financial-note">
            This is a basic operational indicator calculated as paid payment records
            minus paid expense records for the selected period. It is not a complete
            accounting profit calculation and does not include unrecorded costs,
            taxes, depreciation or other adjustments.
        </p>
    </div>

    <!-- CHART + PAYMENT BREAKDOWN -->
    <div class="content-grid">

        <div class="report-card">
            <h3>Daily Revenue Trend</h3>
            <div class="chart-wrap">
                <canvas id="revenueChart"></canvas>
            </div>
        </div>

        <div class="report-card">
            <h3>Payment Method Breakdown</h3>

            <?php if (empty($paymentMethods)): ?>
                <div class="empty-state">No payment records found for this period.</div>
            <?php else: ?>

                <?php foreach ($paymentMethods as $method): ?>
                    <div class="breakdown-row">
                        <div>
                            <div class="breakdown-method">
                                <?= revenueEscape($method['method']) ?>
                            </div>
                            <span class="breakdown-count">
                                <?= number_format((int)$method['transactions']) ?> transactions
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

    <!-- PAYMENT HISTORY -->
    <div class="report-card section-card">

        <div class="section-title">
            <h3>Payment History</h3>
            <span>Latest 100 payment records in selected period</span>
        </div>

        <div class="table-wrap">
            <table class="report-table">
                <thead>
                    <tr>
                        <th>Payment ID</th>
                        <th>Booking</th>
                        <th>Customer</th>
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
                        <td colspan="8">
                            <div class="empty-state">No payment history found.</div>
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($paymentHistory as $payment): ?>

                        <?php
                        $paymentStatus = strtolower((string)($payment['payment_status'] ?? 'other'));

                        $statusClass = 'status-other';

                        if ($paymentStatus === 'paid') {
                            $statusClass = 'status-paid';
                        } elseif ($paymentStatus === 'pending') {
                            $statusClass = 'status-pending';
                        } elseif (in_array($paymentStatus, ['failed', 'cancelled'], true)) {
                            $statusClass = 'status-failed';
                        }
                        ?>

                        <tr>
                            <td class="table-primary">
                                #<?= (int)$payment['id'] ?>
                            </td>

                            <td>
                                <?= $payment['order_id'] !== null
                                    ? '#' . (int)$payment['order_id']
                                    : '—' ?>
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
                                <?= revenueEscape($payment['payment_method'] ?: 'Other') ?>
                            </td>

                            <td>
                                <?= revenueEscape($payment['razorpay_payment_id'] ?: '—') ?>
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
                <?= number_format($totalExpenseRecords) ?> records in selected period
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
                                No expenses recorded for this period.
                            </div>
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($expenseHistory as $expense): ?>

                        <?php
                        $expenseStatus = strtolower((string)$expense['status']);
                        $expenseStatusClass = $expenseStatus === 'paid'
                            ? 'status-paid'
                            : 'status-pending';
                        ?>

                        <tr>
                            <td class="table-primary">
                                #<?= (int)$expense['id'] ?>
                            </td>

                            <td>
                                <?= date('d M Y', strtotime($expense['expense_date'])) ?>
                            </td>

                            <td class="table-primary">
                                <?= revenueEscape($expense['title']) ?>
                            </td>

                            <td>
                                <?= revenueEscape($expense['category']) ?>
                            </td>

                            <td>
                                <?= revenueEscape($expense['payment_method'] ?: 'Other') ?>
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

    const labels = <?= json_encode($chartLabels, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
    const values = <?= json_encode($chartValues, JSON_NUMERIC_CHECK) ?>;

    if (typeof Chart === 'undefined') {
        chartCanvas.parentElement.innerHTML =
            '<div class="empty-state">Chart library could not be loaded.</div>';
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
                pointBackgroundColor: '#7652f5'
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
                            return '₹' + Number(value).toLocaleString('en-IN');
                        }
                    },
                    grid: {
                        color: '#f1f3f7'
                    }
                },

                x: {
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
