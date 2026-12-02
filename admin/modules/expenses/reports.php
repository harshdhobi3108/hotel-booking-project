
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
    max-width: 1600px;
    margin: 0 auto;
    color: #20243a;
}

.exp-report-page * {
    box-sizing: border-box;
}

.exp-report-heading {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 18px;
    flex-wrap: wrap;
    margin-bottom: 23px;
}

.exp-report-heading h1 {
    font-size: 26px;
    font-weight: 800;
    letter-spacing: -.7px;
    color: #20243a;
}

.exp-report-heading p {
    color: #8992a3;
    font-size: 12.5px;
    margin-top: 6px;
}

.exp-report-actions {
    display: flex;
    gap: 9px;
    flex-wrap: wrap;
}

.exp-report-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 11px 15px;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 700;
    text-decoration: none;
    transition: .2s ease;
}

.exp-report-btn-primary {
    background: #6957c8;
    color: #fff !important;
    box-shadow: 0 5px 14px rgba(105,87,200,.17);
}

.exp-report-btn-primary:hover {
    background: #5745b4;
    transform: translateY(-1px);
}

.exp-report-btn-light {
    border: 1px solid #e7e9ef;
    background: #fff;
    color: #626d80 !important;
}

.exp-report-btn-light:hover {
    border-color: #cfc8f4;
    color: #6957c8 !important;
}

.exp-report-period {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    margin-top: 12px;
    padding: 8px 11px;
    border: 1px solid #e9eaf0;
    background: #fff;
    border-radius: 7px;
    color: #778195;
    font-size: 11px;
}

.exp-report-filters {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr)) auto;
    gap: 12px;
    align-items: end;
    padding: 17px;
    margin-bottom: 20px;
    background: #fff;
    border: 1px solid #e9eaf0;
    border-radius: 12px;
}

.exp-report-field label {
    display: block;
    margin-bottom: 7px;
    font-size: 10.5px;
    font-weight: 700;
    color: #788296;
}

.exp-report-field input,
.exp-report-field select {
    width: 100%;
    height: 39px;
    border: 1px solid #e4e7ee;
    border-radius: 7px;
    padding: 0 10px;
    background: #fff;
    color: #354052;
    outline: none;
    font-family: inherit;
    font-size: 12px;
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
    height: 39px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 7px;
    padding: 0 14px;
    border: 0;
    background: #6957c8;
    color: #fff;
    font-family: inherit;
    font-size: 11px;
    font-weight: 700;
    text-decoration: none;
    cursor: pointer;
}

.exp-report-filter-buttons a {
    background: #f3f4f8;
    color: #6e788b;
    padding: 0 12px;
}

.exp-report-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 20px;
}

.exp-report-stat {
    background: #fff;
    border: 1px solid #e9eaf0;
    border-radius: 12px;
    padding: 18px;
    min-width: 0;
}

.exp-report-stat-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}

.exp-report-stat-label {
    color: #8790a0;
    font-size: 11px;
    font-weight: 650;
}

.exp-report-stat-icon {
    width: 36px;
    height: 36px;
    border-radius: 9px;
    display: flex;
    align-items: center;
    justify-content: center;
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
    margin-top: 14px;
    color: #202a3d;
    font-size: 23px;
    font-weight: 800;
    letter-spacing: -.6px;
    overflow-wrap: anywhere;
}

.exp-report-stat-note {
    margin-top: 6px;
    color: #a0a7b3;
    font-size: 10.5px;
}

.exp-report-payment {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 14px;
    margin-bottom: 20px;
}

.exp-report-payment-card {
    background: #fff;
    border: 1px solid #e9eaf0;
    border-radius: 12px;
    padding: 18px;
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
    font-weight: 700;
}

.exp-report-payment-amount {
    font-size: 19px;
    font-weight: 800;
    margin-top: 9px;
    color: #263148;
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
    margin-top: 13px;
}

.exp-report-progress span {
    display: block;
    height: 100%;
    border-radius: inherit;
}

.exp-report-paid-bar {
    background: #28a66b;
}

.exp-report-pending-bar {
    background: #e6a03c;
}

.exp-report-chart-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.5fr) minmax(0, 1fr);
    gap: 16px;
    margin-bottom: 20px;
}

.exp-report-panel {
    background: #fff;
    border: 1px solid #e9eaf0;
    border-radius: 12px;
    overflow: hidden;
    min-width: 0;
}

.exp-report-panel-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 18px 19px;
    border-bottom: 1px solid #eef0f4;
}

.exp-report-panel-header h2 {
    font-size: 13px;
    font-weight: 800;
    color: #273147;
}

.exp-report-panel-header p {
    font-size: 10.5px;
    color: #9aa2b0;
    margin-top: 5px;
}

.exp-report-chart {
    position: relative;
    height: 285px;
    padding: 18px;
}

.exp-report-chart-small {
    height: 285px;
}

.exp-report-bottom-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr);
    gap: 16px;
}

.exp-report-table-wrap {
    width: 100%;
    overflow-x: auto;
}

.exp-report-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 540px;
}

.exp-report-table th {
    background: #f9fafe;
    padding: 12px 15px;
    text-align: left;
    color: #929aaa;
    font-size: 9.5px;
    text-transform: uppercase;
    letter-spacing: .45px;
    white-space: nowrap;
}

.exp-report-table td {
    padding: 13px 15px;
    border-top: 1px solid #f0f1f5;
    color: #596478;
    font-size: 11px;
}

.exp-report-table td strong {
    color: #273147;
    font-weight: 700;
}

.exp-report-table .amount {
    color: #273147;
    font-weight: 800;
    white-space: nowrap;
}

.exp-report-status {
    display: inline-block;
    padding: 5px 8px;
    border-radius: 20px;
    font-size: 9px;
    font-weight: 800;
    text-transform: capitalize;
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
}

.exp-report-empty i {
    display: block;
    font-size: 23px;
    color: #c5c0e8;
    margin-bottom: 10px;
}

.exp-report-category-list {
    padding: 4px 18px 15px;
}

.exp-report-category-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 12px 0;
    border-bottom: 1px solid #f0f1f5;
}

.exp-report-category-row:last-child {
    border-bottom: 0;
}

.exp-report-category-name {
    color: #556075;
    font-size: 11px;
    font-weight: 650;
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

@media (max-width: 1100px) {
    .exp-report-filters {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .exp-report-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 800px) {
    .exp-report-chart-grid,
    .exp-report-bottom-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 560px) {
    .exp-report-heading h1 {
        font-size: 23px;
    }

    .exp-report-actions {
        width: 100%;
    }

    .exp-report-actions a {
        flex: 1;
    }

    .exp-report-filters {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        padding: 13px;
    }

    .exp-report-filter-buttons {
        grid-column: 1 / -1;
    }

    .exp-report-filter-buttons button {
        flex: 1;
    }

    .exp-report-stats {
        gap: 9px;
    }

    .exp-report-stat {
        padding: 14px;
    }

    .exp-report-stat-value {
        font-size: 19px;
    }

    .exp-report-stat-icon {
        width: 31px;
        height: 31px;
    }

    .exp-report-payment {
        grid-template-columns: 1fr;
        gap: 9px;
    }

    .exp-report-chart {
        height: 250px;
        padding: 12px;
    }

    .exp-report-panel-header {
        padding: 15px;
    }
}

@media (max-width: 360px) {
    .exp-report-filters {
        grid-template-columns: 1fr;
    }

    .exp-report-filter-buttons {
        grid-column: auto;
    }

    .exp-report-stats {
        grid-template-columns: 1fr;
    }
}
</style>

<div class="exp-report-page">

    <div class="exp-report-heading">
        <div>
            <h1>Expense Reports &amp; Analytics</h1>
            <p>Financial overview, spending patterns and payment performance.</p>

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

        <div class="exp-report-field">
            <label>From Date</label>
            <input type="date" name="start_date" value="<?= expenseReportsEscape($startDate); ?>">
        </div>

        <div class="exp-report-field">
            <label>To Date</label>
            <input type="date" name="end_date" value="<?= expenseReportsEscape($endDate); ?>">
        </div>

        <div class="exp-report-field">
            <label>Expense Category</label>
            <select name="category">
                <option value="">All Categories</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= expenseReportsEscape($category); ?>" <?= $categoryFilter === $category ? 'selected' : ''; ?>>
                        <?= expenseReportsEscape($category); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="exp-report-field">
            <label>Payment Status</label>
            <select name="status">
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
                <i class="fa-solid fa-chart-area" style="color:#8273d0;"></i>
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
                <i class="fa-solid fa-chart-pie" style="color:#8273d0;"></i>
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
                <i class="fa-solid fa-ranking-star" style="color:#8273d0;"></i>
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
                                <td><strong><?= expenseReportsEscape($expense['title']); ?></strong></td>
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
                <i class="fa-solid fa-layer-group" style="color:#8273d0;"></i>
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
                                <div class="exp-report-category-name"><?= expenseReportsEscape($categoryName); ?></div>
                                <div class="exp-report-category-share"><?= number_format($categoryShare, 1); ?>% of filtered total</div>
                            </div>
                            <div class="exp-report-category-amount"><?= expenseReportsMoney($categoryAmount); ?></div>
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

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {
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
                    pointBackgroundColor: '#7664cf'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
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
                        grid: { display: false },
                        border: { display: false }
                    },
                    y: {
                        beginAtZero: true,
                        grid: { color: '#f0f1f5' },
                        border: { display: false },
                        ticks: {
                            callback: function(value) {
                                return '₹' + Number(value).toLocaleString('en-IN');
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
                            font: { size: 10 }
                        }
                    },
                    tooltip: {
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
