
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

$summaryStmt->bind_param(
    'ss',
    $startDate,
    $endDate
);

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

<style>
.expense-page {
    padding: 26px;
    max-width: 1600px;
    margin: 0 auto;
    color: #172033;
}

.expense-page * {
    box-sizing: border-box;
}

.expense-alert {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 14px 17px;
    margin-bottom: 20px;
    border-radius: 10px;
    font-size: 13px;
    line-height: 1.5;
}

.expense-alert-success {
    background: #ecfdf5;
    border: 1px solid #bbf7d0;
    color: #166534;
}

.expense-alert-error {
    background: #fff1f2;
    border: 1px solid #fecdd3;
    color: #be123c;
}

.expense-alert-icon {
    font-weight: 800;
    flex-shrink: 0;
}

.expense-heading {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 26px;
    flex-wrap: wrap;
}

.expense-heading h1 {
    margin: 0;
    font-size: 27px;
    font-weight: 750;
    letter-spacing: -0.7px;
    color: #172033;
}

.expense-heading p {
    margin: 7px 0 0;
    color: #7c8799;
    font-size: 13.5px;
}

.expense-primary-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    padding: 12px 19px;
    border: none;
    border-radius: 9px;
    background: #6957c8;
    color: #fff !important;
    font-size: 13px;
    font-weight: 650;
    text-decoration: none !important;
    transition: all .2s ease;
    box-shadow: 0 5px 14px rgba(105, 87, 200, .18);
}

.expense-primary-btn:hover {
    background: #5745b4;
    transform: translateY(-1px);
    box-shadow: 0 8px 18px rgba(105, 87, 200, .24);
}

.expense-period {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 9px 12px;
    border: 1px solid #e8eaf0;
    background: #fff;
    border-radius: 8px;
    color: #697386;
    font-size: 12px;
    margin-top: 13px;
}

.expense-summary {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 17px;
    margin-bottom: 25px;
}

.expense-stat {
    position: relative;
    overflow: hidden;
    background: #fff;
    border: 1px solid #eceef3;
    border-radius: 13px;
    padding: 20px;
    min-width: 0;
    transition: transform .2s ease, box-shadow .2s ease;
}

.expense-stat:hover {
    transform: translateY(-3px);
    box-shadow: 0 9px 25px rgba(25, 35, 60, .06);
}

.expense-stat-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}

.expense-stat-label {
    font-size: 12px;
    font-weight: 600;
    color: #7b8495;
}

.expense-stat-icon {
    width: 39px;
    height: 39px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 10px;
    font-size: 15px;
}

.stat-purple .expense-stat-icon {
    background: #f0edff;
    color: #6957c8;
}

.stat-green .expense-stat-icon {
    background: #e8f8ef;
    color: #239b61;
}

.stat-orange .expense-stat-icon {
    background: #fff3e5;
    color: #dc8b28;
}

.stat-blue .expense-stat-icon {
    background: #eaf3ff;
    color: #4384d5;
}

.expense-stat-value {
    margin-top: 16px;
    font-size: 25px;
    line-height: 1.2;
    font-weight: 750;
    letter-spacing: -.6px;
    color: #172033;
    overflow-wrap: anywhere;
}

.expense-stat-note {
    margin-top: 7px;
    font-size: 11px;
    color: #9aa2b0;
}

.expense-panel {
    background: #fff;
    border: 1px solid #eceef3;
    border-radius: 13px;
    overflow: hidden;
}

.expense-panel-header {
    padding: 21px 22px;
    border-bottom: 1px solid #eef0f4;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
}

.expense-panel-header h2 {
    font-size: 16px;
    font-weight: 720;
    margin: 0;
    color: #202a3d;
}

.expense-panel-header p {
    font-size: 11.5px;
    color: #919aaa;
    margin: 5px 0 0;
}

.expense-record-count {
    color: #7465c8;
    background: #f2efff;
    padding: 7px 11px;
    border-radius: 7px;
    font-size: 11px;
    font-weight: 650;
}

.expense-filters {
    display: grid;
    grid-template-columns: minmax(190px, 1.6fr) repeat(4, minmax(125px, 1fr)) auto;
    gap: 11px;
    padding: 17px 22px;
    border-bottom: 1px solid #eef0f4;
    background: #fcfcfe;
    align-items: end;
}

.expense-field label {
    display: block;
    margin-bottom: 7px;
    color: #687386;
    font-size: 11px;
    font-weight: 650;
}

.expense-field input,
.expense-field select {
    width: 100%;
    height: 39px;
    border: 1px solid #e4e7ee;
    border-radius: 7px;
    background: #fff;
    color: #354052;
    padding: 0 10px;
    outline: none;
    font-size: 12px;
    transition: border .2s, box-shadow .2s;
}

.expense-field input:focus,
.expense-field select:focus {
    border-color: #8a7bd9;
    box-shadow: 0 0 0 3px rgba(105, 87, 200, .09);
}

.expense-filter-actions {
    display: flex;
    gap: 7px;
}

.expense-filter-btn {
    height: 39px;
    padding: 0 13px;
    border: none;
    border-radius: 7px;
    background: #6957c8;
    color: #fff;
    font-size: 12px;
    font-weight: 650;
    cursor: pointer;
}

.expense-reset-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    height: 39px;
    width: 39px;
    border: 1px solid #e4e7ee;
    border-radius: 7px;
    color: #788294;
    background: #fff;
    text-decoration: none;
}

.expense-table-wrap {
    width: 100%;
    overflow-x: auto;
}

.expense-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 950px;
}

.expense-table thead {
    background: #f8f9fc;
}

.expense-table th {
    padding: 13px 17px;
    text-align: left;
    color: #8992a2;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: .55px;
    text-transform: uppercase;
    white-space: nowrap;
    border-bottom: 1px solid #edf0f4;
}

.expense-table td {
    padding: 15px 17px;
    border-bottom: 1px solid #f0f1f5;
    color: #465165;
    font-size: 12px;
    vertical-align: middle;
}

.expense-table tbody tr {
    transition: background .15s ease;
}

.expense-table tbody tr:hover {
    background: #fbfaff;
}

.expense-title {
    color: #202a3d;
    font-weight: 650;
    font-size: 12.5px;
    max-width: 210px;
    overflow-wrap: anywhere;
}

.expense-description {
    margin-top: 4px;
    color: #9aa2af;
    font-size: 10.5px;
    max-width: 220px;
    overflow-wrap: anywhere;
}

.expense-category {
    display: inline-block;
    padding: 6px 9px;
    background: #f3f1ff;
    color: #6957c8;
    border-radius: 6px;
    font-size: 10.5px;
    font-weight: 650;
    white-space: nowrap;
}

.expense-amount {
    font-weight: 750;
    color: #202a3d;
    white-space: nowrap;
}

.expense-status {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 9px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 700;
    text-transform: capitalize;
}

.expense-status::before {
    content: '';
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: currentColor;
}

.status-paid {
    background: #e9f8ef;
    color: #239b61;
}

.status-pending {
    background: #fff4e6;
    color: #d78b2d;
}

.expense-method {
    text-transform: capitalize;
    color: #697386;
}

.expense-recorder {
    color: #6e788a;
    font-size: 11px;
}

.expense-actions {
    display: flex;
    align-items: center;
    gap: 7px;
}

.expense-action {
    width: 31px;
    height: 31px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border: 1px solid #e9ebf1;
    border-radius: 7px;
    background: #fff;
    color: #697386;
    text-decoration: none;
    cursor: pointer;
    font-size: 11px;
    transition: all .2s ease;
}

.expense-action:hover {
    background: #f2efff;
    color: #6957c8;
    border-color: #ded8ff;
}

.expense-action.view:hover {
    background: #eaf3ff;
    color: #4384d5;
    border-color: #cfe2ff;
}

.expense-action.delete:hover {
    background: #fff0f0;
    color: #d84e4e;
    border-color: #ffdada;
}

.expense-delete-form {
    display: inline;
    margin: 0;
}

.expense-empty {
    text-align: center;
    padding: 65px 20px;
}

.expense-empty-icon {
    width: 60px;
    height: 60px;
    border-radius: 17px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 15px;
    background: #f2efff;
    color: #6957c8;
    font-size: 23px;
}

.expense-empty h3 {
    color: #273247;
    font-size: 15px;
    margin: 0 0 7px;
}

.expense-empty p {
    color: #939bab;
    font-size: 12px;
    margin: 0;
}

.expense-pagination {
    padding: 17px 22px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    border-top: 1px solid #eef0f4;
    flex-wrap: wrap;
}

.expense-pagination-info {
    font-size: 11px;
    color: #8b94a3;
}

.expense-pagination-links {
    display: flex;
    align-items: center;
    gap: 5px;
}

.expense-pagination-links a,
.expense-pagination-links span {
    min-width: 31px;
    height: 31px;
    padding: 0 9px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border: 1px solid #e8eaf0;
    border-radius: 6px;
    color: #697386;
    background: #fff;
    text-decoration: none;
    font-size: 11px;
}

.expense-pagination-links .active {
    background: #6957c8;
    border-color: #6957c8;
    color: #fff;
}

.expense-pagination-links .disabled {
    opacity: .4;
    pointer-events: none;
}

@media (max-width: 1200px) {
    .expense-filters {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .expense-summary {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 700px) {
    .expense-page {
        padding: 17px 12px;
    }

    .expense-heading {
        margin-bottom: 19px;
    }

    .expense-heading h1 {
        font-size: 23px;
    }

    .expense-heading .expense-primary-btn {
        width: 100%;
    }

    .expense-summary {
        gap: 10px;
    }

    .expense-stat {
        padding: 15px;
    }

    .expense-stat-value {
        font-size: 20px;
    }

    .expense-stat-icon {
        width: 33px;
        height: 33px;
        font-size: 13px;
    }

    .expense-filters {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        padding: 15px;
    }

    .expense-field.search-field {
        grid-column: 1 / -1;
    }

    .expense-filter-actions {
        grid-column: 1 / -1;
    }

    .expense-filter-btn {
        flex: 1;
    }

    .expense-panel-header {
        padding: 17px 15px;
    }

    .expense-pagination {
        padding: 15px;
    }
}

@media (max-width: 380px) {
    .expense-summary {
        grid-template-columns: 1fr;
    }

    .expense-filters {
        grid-template-columns: 1fr;
    }

    .expense-field.search-field,
    .expense-filter-actions {
        grid-column: auto;
    }
}
</style>

<div class="expense-page">

    <div class="expense-heading">
        <div>
            <h1>Expense Management</h1>
            <p>Monitor hotel expenses, track payments and manage operational spending.</p>

            <div class="expense-period">
                <i class="fa-regular fa-calendar"></i>
                Reporting period:
                <strong>
                    <?= date('d M Y', strtotime($startDate)); ?>
                    –
                    <?= date('d M Y', strtotime($endDate)); ?>
                </strong>
            </div>
        </div>

        <?php if ($canManage): ?>
            <a href="<?= $baseUrl; ?>add.php" class="expense-primary-btn">
                <i class="fa-solid fa-plus"></i>
                Add New Expense
            </a>
        <?php endif; ?>
    </div>

    <?php if ($expenseSuccess !== ''): ?>
        <div class="expense-alert expense-alert-success" role="status">
            <span class="expense-alert-icon">&#10003;</span>
            <div>
                <strong>Success:</strong>
                <?= expenseEscape($expenseSuccess); ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($expenseError !== ''): ?>
        <div class="expense-alert expense-alert-error" role="alert">
            <span class="expense-alert-icon">!</span>
            <div>
                <strong>Error:</strong>
                <?= expenseEscape($expenseError); ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="expense-summary">

        <div class="expense-stat stat-purple">
            <div class="expense-stat-top">
                <span class="expense-stat-label">Total Expenses</span>
                <div class="expense-stat-icon">
                    <i class="fa-solid fa-wallet"></i>
                </div>
            </div>
            <div class="expense-stat-value">
                <?= expenseMoney($summary['total']); ?>
            </div>
            <div class="expense-stat-note">
                All expenses in selected period
            </div>
        </div>

        <div class="expense-stat stat-green">
            <div class="expense-stat-top">
                <span class="expense-stat-label">Paid Expenses</span>
                <div class="expense-stat-icon">
                    <i class="fa-solid fa-circle-check"></i>
                </div>
            </div>
            <div class="expense-stat-value">
                <?= expenseMoney($summary['paid']); ?>
            </div>
            <div class="expense-stat-note">
                Successfully paid expenses
            </div>
        </div>

        <div class="expense-stat stat-orange">
            <div class="expense-stat-top">
                <span class="expense-stat-label">Pending Expenses</span>
                <div class="expense-stat-icon">
                    <i class="fa-solid fa-clock"></i>
                </div>
            </div>
            <div class="expense-stat-value">
                <?= expenseMoney($summary['pending']); ?>
            </div>
            <div class="expense-stat-note">
                Payments awaiting settlement
            </div>
        </div>

        <div class="expense-stat stat-blue">
            <div class="expense-stat-top">
                <span class="expense-stat-label">Expense Records</span>
                <div class="expense-stat-icon">
                    <i class="fa-solid fa-receipt"></i>
                </div>
            </div>
            <div class="expense-stat-value">
                <?= number_format((int)$summary['count']); ?>
            </div>
            <div class="expense-stat-note">
                Total recorded entries in period
            </div>
        </div>

    </div>

    <div class="expense-panel">

        <div class="expense-panel-header">
            <div>
                <h2>Expense Records</h2>
                <p>Review and manage your hotel's recorded expenses.</p>
            </div>

            <span class="expense-record-count">
                <?= number_format($totalRecords); ?> Records Found
            </span>
        </div>

        <form method="GET" class="expense-filters">

            <div class="expense-field search-field">
                <label>Search Expenses</label>
                <input
                    type="text"
                    name="search"
                    placeholder="Search title or description..."
                    value="<?= expenseEscape($search); ?>"
                >
            </div>

            <div class="expense-field">
                <label>Category</label>
                <select name="category">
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

            <div class="expense-field">
                <label>Payment Status</label>
                <select name="status">
                    <option value="">All Statuses</option>
                    <option value="paid" <?= $statusFilter === 'paid' ? 'selected' : ''; ?>>
                        Paid
                    </option>
                    <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : ''; ?>>
                        Pending
                    </option>
                </select>
            </div>

            <div class="expense-field">
                <label>From Date</label>
                <input
                    type="date"
                    name="start_date"
                    value="<?= expenseEscape($startDate); ?>"
                >
            </div>

            <div class="expense-field">
                <label>To Date</label>
                <input
                    type="date"
                    name="end_date"
                    value="<?= expenseEscape($endDate); ?>"
                >
            </div>

            <div class="expense-filter-actions">
                <button type="submit" class="expense-filter-btn">
                    <i class="fa-solid fa-filter"></i>
                    Apply
                </button>

                <a
                    href="<?= $baseUrl; ?>index.php"
                    class="expense-reset-btn"
                    title="Reset filters"
                >
                    <i class="fa-solid fa-rotate-left"></i>
                </a>
            </div>

        </form>

        <div class="expense-table-wrap">

            <table class="expense-table">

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
                                <div class="expense-title">
                                    <?= expenseEscape($expense['title']); ?>
                                </div>

                                <?php if (!empty($expense['description'])): ?>
                                    <div class="expense-description">
                                        <?= expenseEscape($expense['description']); ?>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($expense['reference_no'])): ?>
                                    <div class="expense-description">
                                        Ref: <?= expenseEscape($expense['reference_no']); ?>
                                    </div>
                                <?php endif; ?>
                            </td>

                            <td>
                                <?= date('d M Y', strtotime($expense['expense_date'])); ?>
                            </td>

                            <td>
                                <span class="expense-category">
                                    <?= expenseEscape($expense['category']); ?>
                                </span>
                            </td>

                            <td>
                                <span class="expense-amount">
                                    <?= expenseMoney($expense['amount']); ?>
                                </span>
                            </td>

                            <td>
                                <span class="expense-method">
                                    <?= expenseEscape(
                                        ucwords(str_replace('_', ' ', $expense['payment_method'] ?? 'cash'))
                                    ); ?>
                                </span>
                            </td>

                            <td>
                                <span class="expense-status status-<?= expenseEscape($expense['status']); ?>">
                                    <?= expenseEscape($expense['status']); ?>
                                </span>
                            </td>

                            <td>
                                <span class="expense-recorder">
                                    <?= expenseEscape($expense['recorder_name'] ?: 'System'); ?>
                                </span>
                            </td>

                            <td>
                                <div class="expense-actions">

                                    <!-- VIEW DETAILS: Available to all expense viewers -->
                                    <a
                                        href="<?= $baseUrl; ?>view.php?id=<?= (int)$expense['id']; ?>"
                                        class="expense-action view"
                                        title="View Expense Details"
                                        aria-label="View expense details"
                                    >
                                        <i class="fa-solid fa-eye"></i>
                                    </a>

                                    <!-- EDIT: Requires expenses_manage permission -->
                                    <?php if ($canManage): ?>
                                        <a
                                            href="<?= $baseUrl; ?>edit.php?id=<?= (int)$expense['id']; ?>"
                                            class="expense-action"
                                            title="Edit Expense"
                                            aria-label="Edit expense"
                                        >
                                            <i class="fa-solid fa-pen"></i>
                                        </a>
                                    <?php endif; ?>

                                    <!-- DELETE: Requires expenses_delete permission -->
                                    <?php if ($canDelete): ?>
                                        <form
                                            method="POST"
                                            action="<?= $baseUrl; ?>delete.php"
                                            class="expense-delete-form"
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
                                                class="expense-action delete"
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
                            <div class="expense-empty">
                                <div class="expense-empty-icon">
                                    <i class="fa-solid fa-receipt"></i>
                                </div>

                                <h3>No Expenses Found</h3>

                                <p>
                                    No expense records match your selected filters.
                                    Try changing the date range or search criteria.
                                </p>
                            </div>
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

        <?php if ($totalRecords > 0): ?>

            <div class="expense-pagination">

                <div class="expense-pagination-info">
                    Showing
                    <strong><?= min($offset + 1, $totalRecords); ?></strong>
                    to
                    <strong><?= min($offset + $perPage, $totalRecords); ?></strong>
                    of
                    <strong><?= number_format($totalRecords); ?></strong>
                    records
                </div>

                <div class="expense-pagination-links">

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

require_once __DIR__ . '/../../includes/footer.php';
?>
