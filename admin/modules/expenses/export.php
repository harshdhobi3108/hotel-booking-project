
<?php

date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/db.php';

hotelLuxRequirePermission('expenses');

/*
|--------------------------------------------------------------------------
| LOAD DOMPDF
|--------------------------------------------------------------------------
*/

$autoloadPath = __DIR__ . '/../../../vendor/autoload.php';

if (!file_exists($autoloadPath)) {
    http_response_code(500);
    exit('PDF library not found. Please check the Composer vendor directory.');
}

require_once $autoloadPath;

if (!class_exists('\Dompdf\Dompdf')) {
    http_response_code(500);
    exit('Dompdf is not installed correctly.');
}

/*
|--------------------------------------------------------------------------
| HELPER FUNCTIONS
|--------------------------------------------------------------------------
*/

function expensePdfEscape($value)
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function expensePdfMoney($amount)
{
    return 'Rs. ' . number_format((float)$amount, 2);
}

function expensePdfValidDate($date, $fallback)
{
    if (!is_string($date)) {
        return $fallback;
    }

    $parsed = DateTime::createFromFormat('!Y-m-d', $date);

    return (
        $parsed &&
        $parsed->format('Y-m-d') === $date
    ) ? $date : $fallback;
}

function expensePdfFormatDate($date)
{
    $timestamp = strtotime((string)$date);

    return $timestamp
        ? date('d M Y', $timestamp)
        : '-';
}

function expensePdfBindFilters(
    $stmt,
    $startDate,
    $endDate,
    $category,
    $status
) {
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

/*
|--------------------------------------------------------------------------
| VALIDATE FILTERS
|--------------------------------------------------------------------------
*/

$today = date('Y-m-d');
$firstDay = date('Y-m-01');

$startDate = expensePdfValidDate(
    $_GET['start_date'] ?? $firstDay,
    $firstDay
);

$endDate = expensePdfValidDate(
    $_GET['end_date'] ?? $today,
    $today
);

if ($startDate > $endDate) {
    [$startDate, $endDate] = [$endDate, $startDate];
}

$categoryFilter = trim((string)($_GET['category'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));

if (!in_array($statusFilter, ['paid', 'pending'], true)) {
    $statusFilter = '';
}

/*
|--------------------------------------------------------------------------
| COMMON FILTER
|--------------------------------------------------------------------------
*/

$whereSql = "
    WHERE e.expense_date BETWEEN ? AND ?
      AND (? = '' OR e.category = ?)
      AND (? = '' OR e.status = ?)
";

/*
|--------------------------------------------------------------------------
| SUMMARY STATISTICS
|--------------------------------------------------------------------------
*/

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

        COUNT(e.id) AS total_count,

        COALESCE(AVG(e.amount), 0) AS average_amount

    FROM expenses AS e

    $whereSql
";

$summaryStmt = $conn->prepare($summarySql);

if (!$summaryStmt) {
    error_log('HotelLux PDF Summary Error: ' . $conn->error);
    http_response_code(500);
    exit('Unable to prepare expense summary.');
}

expensePdfBindFilters(
    $summaryStmt,
    $startDate,
    $endDate,
    $categoryFilter,
    $statusFilter
);

if (!$summaryStmt->execute()) {
    error_log('HotelLux PDF Summary Execution Error: ' . $summaryStmt->error);
    http_response_code(500);
    exit('Unable to generate expense summary.');
}

$summary = $summaryStmt->get_result()->fetch_assoc() ?: [];
$summaryStmt->close();

$totalAmount = (float)($summary['total_amount'] ?? 0);
$paidAmount = (float)($summary['paid_amount'] ?? 0);
$pendingAmount = (float)($summary['pending_amount'] ?? 0);
$totalCount = (int)($summary['total_count'] ?? 0);
$averageAmount = (float)($summary['average_amount'] ?? 0);

/*
|--------------------------------------------------------------------------
| CATEGORY BREAKDOWN
|--------------------------------------------------------------------------
*/

$categorySql = "
    SELECT
        e.category,
        SUM(e.amount) AS total_amount

    FROM expenses AS e

    $whereSql

    GROUP BY e.category

    ORDER BY total_amount DESC
";

$categoryStmt = $conn->prepare($categorySql);

if (!$categoryStmt) {
    error_log('HotelLux PDF Category Error: ' . $conn->error);
    http_response_code(500);
    exit('Unable to prepare category report.');
}

expensePdfBindFilters(
    $categoryStmt,
    $startDate,
    $endDate,
    $categoryFilter,
    $statusFilter
);

if (!$categoryStmt->execute()) {
    error_log('HotelLux PDF Category Execution Error: ' . $categoryStmt->error);
    http_response_code(500);
    exit('Unable to generate category report.');
}

$categoryResult = $categoryStmt->get_result();
$categoryRows = [];

while ($row = $categoryResult->fetch_assoc()) {
    $categoryRows[] = $row;
}

$categoryStmt->close();

/*
|--------------------------------------------------------------------------
| EXPENSE TRANSACTION DETAILS
|--------------------------------------------------------------------------
*/

$expenseSql = "
    SELECT
        e.id,
        e.expense_date,
        e.category,
        e.title,
        e.amount,
        e.payment_method,
        e.reference_no,
        e.status

    FROM expenses AS e

    $whereSql

    ORDER BY e.expense_date DESC, e.id DESC
";

$expenseStmt = $conn->prepare($expenseSql);

if (!$expenseStmt) {
    error_log('HotelLux PDF Expense Error: ' . $conn->error);
    http_response_code(500);
    exit('Unable to prepare transaction report.');
}

expensePdfBindFilters(
    $expenseStmt,
    $startDate,
    $endDate,
    $categoryFilter,
    $statusFilter
);

if (!$expenseStmt->execute()) {
    error_log('HotelLux PDF Expense Execution Error: ' . $expenseStmt->error);
    http_response_code(500);
    exit('Unable to generate transaction report.');
}

$expenseResult = $expenseStmt->get_result();
$expenseRows = [];

while ($row = $expenseResult->fetch_assoc()) {
    $expenseRows[] = $row;
}

$expenseStmt->close();

/*
|--------------------------------------------------------------------------
| REPORT METADATA
|--------------------------------------------------------------------------
*/

$generatedAt = date('d M Y, h:i A');

$filterDescription = [];

if ($categoryFilter !== '') {
    $filterDescription[] = 'Category: ' . $categoryFilter;
}

if ($statusFilter !== '') {
    $filterDescription[] = 'Payment Status: ' . ucfirst($statusFilter);
}

$filterText = !empty($filterDescription)
    ? implode(' | ', $filterDescription)
    : 'All Categories & Payment Statuses';

$paidPercentage = $totalAmount > 0
    ? ($paidAmount / $totalAmount) * 100
    : 0;

$pendingPercentage = $totalAmount > 0
    ? ($pendingAmount / $totalAmount) * 100
    : 0;

/*
|--------------------------------------------------------------------------
| BUILD CATEGORY ROWS
|--------------------------------------------------------------------------
*/

$categoryHtml = '';

if (!empty($categoryRows)) {

    foreach ($categoryRows as $row) {

        $amount = (float)$row['total_amount'];

        $share = $totalAmount > 0
            ? ($amount / $totalAmount) * 100
            : 0;

        $categoryHtml .= '
            <tr>
                <td class="category-name">'
                    . expensePdfEscape($row['category']) .
                '</td>

                <td class="numeric">'
                    . expensePdfMoney($amount) .
                '</td>

                <td class="numeric share-cell">
                    ' . number_format($share, 1) . '%
                </td>
            </tr>
        ';
    }

} else {

    $categoryHtml = '
        <tr>
            <td colspan="3" class="empty-cell">
                No category data available for this reporting period.
            </td>
        </tr>
    ';
}

/*
|--------------------------------------------------------------------------
| BUILD TRANSACTION ROWS
|--------------------------------------------------------------------------
*/

$transactionHtml = '';

if (!empty($expenseRows)) {

    foreach ($expenseRows as $row) {

        $status = $row['status'] ?? '';

        $statusClass = $status === 'paid'
            ? 'status-paid'
            : 'status-pending';

        $paymentMethod = ucwords(
            str_replace(
                '_',
                ' ',
                $row['payment_method'] ?? 'cash'
            )
        );

        $reference = trim((string)($row['reference_no'] ?? ''));

        $referenceHtml = $reference !== ''
            ? '<div class="reference-text">' . expensePdfEscape($reference) . '</div>'
            : '<span class="muted">—</span>';

        $transactionHtml .= '
            <tr>

                <td class="id-cell">
                    #' . (int)$row['id'] . '
                </td>

                <td class="date-cell">
                    ' . expensePdfFormatDate($row['expense_date']) . '
                </td>

                <td class="expense-cell">
                    <div class="expense-title">'
                        . expensePdfEscape($row['title']) .
                    '</div>
                </td>

                <td>
                    ' . expensePdfEscape($row['category']) . '
                </td>

                <td>
                    ' . expensePdfEscape($paymentMethod) . '
                </td>

                <td>
                    ' . $referenceHtml . '
                </td>

                <td>
                    <span class="status-badge ' . $statusClass . '">'
                        . ucfirst(expensePdfEscape($status)) .
                    '</span>
                </td>

                <td class="numeric amount-cell">
                    ' . expensePdfMoney($row['amount']) . '
                </td>

            </tr>
        ';
    }

    $transactionHtml .= '
        <tr class="total-row">
            <td colspan="7">
                TOTAL EXPENSE AMOUNT
            </td>

            <td class="numeric">
                ' . expensePdfMoney($totalAmount) . '
            </td>
        </tr>
    ';

} else {

    $transactionHtml = '
        <tr>
            <td colspan="8" class="empty-cell">
                No expense transactions found for the selected filters.
            </td>
        </tr>
    ';
}

/*
|--------------------------------------------------------------------------
| PREMIUM PDF HTML
|--------------------------------------------------------------------------
*/

$html = '
<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<style>

/* =========================================================
   PAGE CONFIGURATION
========================================================= */

@page {
    margin: 34px 32px 55px 32px;
}

* {
    box-sizing: border-box;
}

body {
    font-family: DejaVu Sans, sans-serif;
    color: #253047;
    font-size: 9px;
    line-height: 1.5;
    background: #ffffff;
}

table {
    border-collapse: collapse;
    width: 100%;
}

/* =========================================================
   BRAND HEADER
========================================================= */

.brand-header {
    width: 100%;
    padding-bottom: 17px;
    border-bottom: 3px solid #6754bd;
    margin-bottom: 20px;
}

.brand-name {
    font-size: 25px;
    font-weight: bold;
    letter-spacing: 1px;
    color: #51439a;
}

.brand-tagline {
    color: #8992a5;
    font-size: 8px;
    margin-top: 3px;
    letter-spacing: 1px;
}

.document-label {
    font-size: 8px;
    font-weight: bold;
    color: #8b91a2;
    letter-spacing: 1.4px;
    margin-top: 21px;
}

.document-title {
    font-size: 22px;
    font-weight: bold;
    color: #202a40;
    margin-top: 4px;
}

.document-subtitle {
    color: #788398;
    font-size: 9px;
    margin-top: 5px;
}

.metadata-table {
    margin-top: 15px;
}

.metadata-table td {
    background: #f7f6fc;
    border: 1px solid #ebe8f6;
    padding: 9px 11px;
    width: 50%;
}

.meta-label {
    font-size: 7px;
    font-weight: bold;
    color: #9299a9;
    letter-spacing: 0.8px;
}

.meta-value {
    color: #343c53;
    font-size: 9px;
    font-weight: bold;
    margin-top: 4px;
}

/* =========================================================
   SECTION HEADINGS
========================================================= */

.section-heading {
    font-size: 11px;
    font-weight: bold;
    color: #273249;
    margin-top: 21px;
    margin-bottom: 9px;
}

.section-description {
    font-size: 8px;
    color: #9299a9;
    margin-top: -5px;
    margin-bottom: 10px;
}

/* =========================================================
   SUMMARY CARDS
========================================================= */

.summary-table {
    border-spacing: 7px 0;
    margin-left: -7px;
    width: calc(100% + 14px);
}

.summary-table td {
    width: 25%;
    padding: 13px 12px;
    background: #f7f6fc;
    border: 1px solid #e9e5f5;
    vertical-align: top;
}

.card-label {
    color: #8992a5;
    font-size: 7px;
    font-weight: bold;
    letter-spacing: 0.8px;
    text-transform: uppercase;
}

.card-value {
    color: #273249;
    font-size: 13px;
    font-weight: bold;
    margin-top: 9px;
}

.card-note {
    color: #9aa1af;
    font-size: 7px;
    margin-top: 5px;
}

.card-accent {
    border-top: 3px solid #6754bd !important;
}

.card-paid {
    border-top: 3px solid #29966d !important;
}

.card-pending {
    border-top: 3px solid #d49a45 !important;
}

.card-records {
    border-top: 3px solid #6483bd !important;
}

/* =========================================================
   PAYMENT SUMMARY
========================================================= */

.payment-panel {
    margin-top: 14px;
    background: #fafafe;
    border: 1px solid #e9eaf1;
}

.payment-panel td {
    width: 50%;
    padding: 12px 14px;
}

.payment-label {
    color: #8992a5;
    font-size: 8px;
    font-weight: bold;
}

.payment-amount {
    color: #273249;
    font-size: 12px;
    font-weight: bold;
    margin-top: 5px;
}

.payment-percentage {
    color: #8992a5;
    font-size: 8px;
    margin-top: 3px;
}

.payment-divider {
    border-right: 1px solid #e8eaf0;
}

.payment-bar {
    width: 100%;
    height: 6px;
    margin-top: 7px;
    background: #e8e9ef;
}

.paid-bar {
    height: 6px;
    background: #29966d;
}

.pending-bar {
    height: 6px;
    background: #d49a45;
}

/* =========================================================
   CATEGORY TABLE
========================================================= */

.category-table th {
    background: #f0eef9;
    color: #55499b;
    font-size: 8px;
    font-weight: bold;
    text-align: left;
    padding: 9px 10px;
    border-bottom: 1px solid #ded9f0;
}

.category-table td {
    padding: 9px 10px;
    border-bottom: 1px solid #eceef3;
    font-size: 8px;
}

.category-name {
    font-weight: bold;
    color: #354057;
}

.share-cell {
    color: #6754bd;
    font-weight: bold;
}

/* =========================================================
   TRANSACTION TABLE
========================================================= */

.transaction-table {
    table-layout: fixed;
}

.transaction-table thead {
    display: table-header-group;
}

.transaction-table tr {
    page-break-inside: avoid;
}

.transaction-table th {
    background: #292d49;
    color: #ffffff;
    font-size: 7px;
    font-weight: bold;
    text-align: left;
    padding: 10px 6px;
}

.transaction-table td {
    padding: 9px 6px;
    border-bottom: 1px solid #eceef3;
    color: #4c566c;
    font-size: 7px;
    vertical-align: middle;
    word-wrap: break-word;
}

.transaction-table tbody tr:nth-child(even) {
    background: #fafafe;
}

.transaction-table .numeric {
    text-align: right;
    white-space: nowrap;
}

.id-cell {
    color: #8992a5 !important;
    font-weight: bold;
}

.date-cell {
    white-space: nowrap;
}

.expense-title {
    font-weight: bold;
    color: #29344b;
}

.reference-text {
    color: #81899b;
    font-size: 7px;
    word-wrap: break-word;
}

.amount-cell {
    color: #29344b !important;
    font-weight: bold;
}

.status-badge {
    display: inline-block;
    padding: 4px 6px;
    font-size: 7px;
    font-weight: bold;
}

.status-paid {
    color: #207d58;
    background: #e9f6ef;
}

.status-pending {
    color: #a96d1c;
    background: #fff4e3;
}

/* =========================================================
   TOTAL & EMPTY STATES
========================================================= */

.total-row td {
    background: #f0eef9 !important;
    color: #443982 !important;
    font-weight: bold;
    border-top: 1px solid #ded9f0;
    padding-top: 11px;
    padding-bottom: 11px;
}

.empty-cell {
    text-align: center;
    padding: 22px 10px !important;
    color: #9299a9 !important;
    background: #fafafe !important;
}

/* =========================================================
   ADDITIONAL INFORMATION
========================================================= */

.report-note {
    margin-top: 15px;
    padding: 10px 12px;
    background: #f7f6fc;
    border-left: 3px solid #6754bd;
    color: #778195;
    font-size: 8px;
}

.muted {
    color: #a0a6b3;
}

.average-note {
    margin-top: 10px;
    font-size: 8px;
    color: #858da0;
}

/* =========================================================
   FOOTER
========================================================= */

</style>

</head>

<body>

<!-- BRAND HEADER -->

<div class="brand-header">

    <div class="brand-name">
        HotelLux
    </div>

    <div class="brand-tagline">
        HOTEL MANAGEMENT & FINANCIAL OPERATIONS
    </div>

    <div class="document-label">
        FINANCIAL STATEMENT
    </div>

    <div class="document-title">
        Expense Report
    </div>

    <div class="document-subtitle">
        A detailed overview of hotel expenses and payment activity.
    </div>

    <table class="metadata-table">

        <tr>

            <td>
                <div class="meta-label">
                    REPORTING PERIOD
                </div>

                <div class="meta-value">
                    ' . expensePdfFormatDate($startDate) . '
                    &nbsp; — &nbsp;
                    ' . expensePdfFormatDate($endDate) . '
                </div>
            </td>

            <td>
                <div class="meta-label">
                    REPORT GENERATED
                </div>

                <div class="meta-value">
                    ' . expensePdfEscape($generatedAt) . '
                </div>
            </td>

        </tr>

        <tr>

            <td colspan="2">
                <div class="meta-label">
                    APPLIED FILTERS
                </div>

                <div class="meta-value">
                    ' . expensePdfEscape($filterText) . '
                </div>
            </td>

        </tr>

    </table>

</div>

<!-- FINANCIAL OVERVIEW -->

<div class="section-heading">
    Financial Overview
</div>

<div class="section-description">
    Key expense metrics for the selected reporting period.
</div>

<table class="summary-table">

    <tr>

        <td class="card-accent">

            <div class="card-label">
                Total Expenses
            </div>

            <div class="card-value">
                ' . expensePdfMoney($totalAmount) . '
            </div>

            <div class="card-note">
                Overall expense value
            </div>

        </td>

        <td class="card-paid">

            <div class="card-label">
                Paid Amount
            </div>

            <div class="card-value">
                ' . expensePdfMoney($paidAmount) . '
            </div>

            <div class="card-note">
                Settled expenses
            </div>

        </td>

        <td class="card-pending">

            <div class="card-label">
                Pending Amount
            </div>

            <div class="card-value">
                ' . expensePdfMoney($pendingAmount) . '
            </div>

            <div class="card-note">
                Outstanding expenses
            </div>

        </td>

        <td class="card-records">

            <div class="card-label">
                Total Records
            </div>

            <div class="card-value">
                ' . number_format($totalCount) . '
            </div>

            <div class="card-note">
                Expense transactions
            </div>

        </td>

    </tr>

</table>

<div class="average-note">
    Average expense per transaction:
    <strong>' . expensePdfMoney($averageAmount) . '</strong>
</div>

<!-- PAYMENT SUMMARY -->

<div class="section-heading">
    Payment Status Analysis
</div>

<table class="payment-panel">

    <tr>

        <td class="payment-divider">

            <div class="payment-label">
                PAID EXPENSES
            </div>

            <div class="payment-amount">
                ' . expensePdfMoney($paidAmount) . '
            </div>

            <div class="payment-percentage">
                ' . number_format($paidPercentage, 1) . '% of total expenses
            </div>

            <div class="payment-bar">
                <div class="paid-bar"
                     style="width:' . min(100, max(0, $paidPercentage)) . '%;">
                </div>
            </div>

        </td>

        <td>

            <div class="payment-label">
                PENDING EXPENSES
            </div>

            <div class="payment-amount">
                ' . expensePdfMoney($pendingAmount) . '
            </div>

            <div class="payment-percentage">
                ' . number_format($pendingPercentage, 1) . '% of total expenses
            </div>

            <div class="payment-bar">
                <div class="pending-bar"
                     style="width:' . min(100, max(0, $pendingPercentage)) . '%;">
                </div>
            </div>

        </td>

    </tr>

</table>

<!-- CATEGORY BREAKDOWN -->

<div class="section-heading">
    Category Breakdown
</div>

<div class="section-description">
    Expense distribution grouped by category.
</div>

<table class="category-table">

    <thead>
        <tr>
            <th style="width:50%;">Expense Category</th>
            <th style="width:30%; text-align:right;">Total Amount</th>
            <th style="width:20%; text-align:right;">Share</th>
        </tr>
    </thead>

    <tbody>

        ' . $categoryHtml . '

    </tbody>

</table>

<!-- TRANSACTION DETAILS -->

<div class="section-heading">
    Expense Transactions
</div>

<div class="section-description">
    Detailed transaction register containing ' . number_format($totalCount) . ' expense records.
</div>

<table class="transaction-table">

    <thead>

        <tr>
            <th style="width:6%;">ID</th>
            <th style="width:11%;">Date</th>
            <th style="width:19%;">Expense Details</th>
            <th style="width:14%;">Category</th>
            <th style="width:13%;">Payment Method</th>
            <th style="width:13%;">Reference</th>
            <th style="width:10%;">Status</th>
            <th style="width:14%; text-align:right;">Amount</th>
        </tr>

    </thead>

    <tbody>

        ' . $transactionHtml . '

    </tbody>

</table>

<div class="report-note">
    <strong>Report Information:</strong>
    This document reflects expense records matching the selected filters.
    Amounts are displayed in Indian Rupees. Please verify the underlying
    transaction records before using this report for financial reconciliation.
</div>

</body>

</html>
';

/*
|--------------------------------------------------------------------------
| GENERATE PDF
|--------------------------------------------------------------------------
*/

try {

    $options = new \Dompdf\Options();

    $options->set('isRemoteEnabled', false);
    $options->set('defaultFont', 'DejaVu Sans');
    $options->set('isHtml5ParserEnabled', true);

    $pdf = new \Dompdf\Dompdf($options);

    $pdf->loadHtml($html, 'UTF-8');

    $pdf->setPaper('A4', 'landscape');

    $pdf->render();

    /*
    |--------------------------------------------------------------------------
    | PROFESSIONAL PAGE FOOTER
    |--------------------------------------------------------------------------
    */

    $canvas = $pdf->getCanvas();

    $fontMetrics = $pdf->getFontMetrics();

    $font = $fontMetrics->getFont('DejaVu Sans', 'normal');
    $boldFont = $fontMetrics->getFont('DejaVu Sans', 'bold');

    $canvasWidth = $canvas->get_width();
    $canvasHeight = $canvas->get_height();

    $canvas->line(
        32,
        $canvasHeight - 38,
        $canvasWidth - 32,
        $canvasHeight - 38,
        [0.88, 0.88, 0.92],
        0.7
    );

    $canvas->page_text(
        32,
        $canvasHeight - 28,
        'HOTELLUX  |  FINANCIAL REPORT',
        $boldFont,
        7,
        [0.35, 0.29, 0.60]
    );

    $canvas->page_text(
        $canvasWidth - 220,
        $canvasHeight - 28,
        'CONFIDENTIAL  |  INTERNAL USE ONLY',
        $font,
        7,
        [0.53, 0.56, 0.63]
    );

    $canvas->page_text(
        $canvasWidth - 75,
        $canvasHeight - 28,
        'Page {PAGE_NUM} of {PAGE_COUNT}',
        $font,
        7,
        [0.35, 0.29, 0.60]
    );

    /*
    |--------------------------------------------------------------------------
    | DOWNLOAD PDF
    |--------------------------------------------------------------------------
    */

    $filename = 'HotelLux_Expense_Report_' . date('Ymd_His') . '.pdf';

    $pdf->stream($filename, [
        'Attachment' => true
    ]);

    exit;

} catch (\Throwable $exception) {

    error_log(
        'HotelLux Expense PDF Error: ' . $exception->getMessage()
    );

    http_response_code(500);

    exit(
        'Unable to generate the expense PDF. Please check the server error log.'
    );
}
