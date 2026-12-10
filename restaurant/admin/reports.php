<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HOTEL LUX - RESTAURANT REPORTS
|--------------------------------------------------------------------------
| File: restaurant/admin/reports.php
|
| Features:
| - Restaurant sales overview
| - Collected payments and refunds
| - Order and payment status breakdown
| - Daily sales report
| - Payment method breakdown
| - Best-selling menu items
| - Date range filters
| - CSV export
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../../admin/includes/auth_check.php';

if (!function_exists('hotelLuxRequirePermission')) {
    http_response_code(403);
    exit('Access denied.');
}

hotelLuxRequirePermission('restaurant_reports');

if (!defined('HOTELLUX_RESTAURANT_ACCESS')) {
    define('HOTELLUX_RESTAURANT_ACCESS', true);
}

require_once __DIR__ . '/../config/restaurant_config.php';
require_once __DIR__ . '/../includes/functions.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    http_response_code(500);
    exit('Database connection unavailable.');
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

/* =========================================================
   HELPERS
========================================================= */

function rrEscape($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function rrMoney($value): string
{
    return '₹' . number_format((float)$value, 2);
}

function rrBind(mysqli_stmt $stmt, string $types, array &$params): void
{
    if (!$params) {
        return;
    }

    $references = [];

    foreach ($params as $key => &$value) {
        $references[$key] = &$value;
    }

    array_unshift($references, $types);

    call_user_func_array([$stmt, 'bind_param'], $references);
}

function rrValidDate(string $date): bool
{
    $parsed = DateTime::createFromFormat('!Y-m-d', $date);

    return $parsed !== false && $parsed->format('Y-m-d') === $date;
}


/*
 * Fetch all rows from a prepared statement.
 */

function rrFetchAll(
    mysqli $conn,
    string $sql,
    string $types = '',
    array $params = []
): array {
    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        throw new RuntimeException('Unable to prepare report query.');
    }

    rrBind($stmt, $types, $params);
    $stmt->execute();

    $result = $stmt->get_result();
    $rows = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];

    $stmt->close();

    return $rows;
}

function rrFetchOne(
    mysqli $conn,
    string $sql,
    string $types = '',
    array $params = []
): array {
    $rows = rrFetchAll($conn, $sql, $types, $params);

    return $rows[0] ?? [];
}

/* =========================================================
   DATE FILTERS
========================================================= */

$today = date('Y-m-d');
$firstDay = date('Y-m-01');

$dateFrom = (string)($_GET['date_from'] ?? $firstDay);
$dateTo = (string)($_GET['date_to'] ?? $today);

if (!rrValidDate($dateFrom)) {
    $dateFrom = $firstDay;
}

if (!rrValidDate($dateTo)) {
    $dateTo = $today;
}

if ($dateFrom > $dateTo) {
    $temporary = $dateFrom;
    $dateFrom = $dateTo;
    $dateTo = $temporary;
}

/*
 * Use an exclusive next-day boundary.
 * This includes every timestamp on the selected end date.
 */
$toExclusive = date(
    'Y-m-d',
    strtotime($dateTo . ' +1 day')
);

$orderDateCondition = "
    o.created_at >= ?
    AND o.created_at < ?
";

$paymentDateCondition = "
    p.created_at >= ?
    AND p.created_at < ?
";

$dateParams = [$dateFrom, $toExclusive];
$dateTypes = 'ss';

/* =========================================================
   CSV EXPORT
========================================================= */

$export = (string)($_GET['export'] ?? '');

if ($export === 'csv') {
    $csvRows = rrFetchAll(
        $conn,
        "
        SELECT
            p.id,
            o.order_number,
            o.customer_name,
            p.amount,
            p.payment_method,
            p.payment_status,
            p.transaction_reference,
            p.created_at

        FROM restaurant_payments p

        INNER JOIN restaurant_orders o
            ON o.id = p.restaurant_order_id

        WHERE $paymentDateCondition

        ORDER BY p.created_at DESC, p.id DESC
        ",
        $dateTypes,
        $dateParams
    );

    $filename = 'hotellux-restaurant-payments-' .
        $dateFrom . '-to-' . $dateTo . '.csv';

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $output = fopen('php://output', 'w');

    // Excel UTF-8 compatibility.
    fwrite($output, "\xEF\xBB\xBF");

    fputcsv($output, [
        'Payment ID',
        'Order Number',
        'Customer',
        'Amount',
        'Payment Method',
        'Payment Status',
        'Transaction Reference',
        'Date'
    ]);

    foreach ($csvRows as $row) {
        fputcsv($output, [
            $row['id'],
            $row['order_number'],
            $row['customer_name'],
            $row['amount'],
            $row['payment_method'],
            $row['payment_status'],
            $row['transaction_reference'],
            $row['created_at']
        ]);
    }

    fclose($output);
    exit;
}

/* =========================================================
   REPORT DATA
========================================================= */

try {

    /*
    |--------------------------------------------------------------------------
    | ORDER SUMMARY
    |--------------------------------------------------------------------------
    */

    $orderSummary = rrFetchOne(
        $conn,
        "
        SELECT
            COUNT(*) AS total_orders,

            COALESCE(SUM(
                CASE
                    WHEN o.order_status != 'cancelled'
                    THEN o.total_amount
                    ELSE 0
                END
            ), 0) AS gross_sales,

            COALESCE(SUM(
                CASE
                    WHEN o.order_status = 'cancelled'
                    THEN 1
                    ELSE 0
                END
            ), 0) AS cancelled_orders,

            COALESCE(SUM(
                CASE
                    WHEN o.payment_status = 'paid'
                    THEN 1 ELSE 0
                END
            ), 0) AS paid_orders,

            COALESCE(SUM(
                CASE
                    WHEN o.payment_status = 'partially_paid'
                    THEN 1 ELSE 0
                END
            ), 0) AS partial_orders,

            COALESCE(SUM(
                CASE
                    WHEN o.payment_status = 'unpaid'
                    THEN 1 ELSE 0
                END
            ), 0) AS unpaid_orders,

            COALESCE(SUM(
                CASE
                    WHEN o.order_status = 'completed'
                    THEN 1 ELSE 0
                END
            ), 0) AS completed_orders,

            COALESCE(SUM(
                CASE
                    WHEN o.order_status IN ('pending', 'accepted', 'preparing', 'ready', 'served')
                    THEN 1 ELSE 0
                END
            ), 0) AS active_orders

        FROM restaurant_orders o

        WHERE $orderDateCondition
        ",
        $dateTypes,
        $dateParams
    );

    $totalOrders = (int)($orderSummary['total_orders'] ?? 0);
    $grossSales = (float)($orderSummary['gross_sales'] ?? 0);

    $cancelledOrders = (int)($orderSummary['cancelled_orders'] ?? 0);
    $paidOrders = (int)($orderSummary['paid_orders'] ?? 0);
    $partialOrders = (int)($orderSummary['partial_orders'] ?? 0);
    $unpaidOrders = (int)($orderSummary['unpaid_orders'] ?? 0);

    $completedOrders = (int)($orderSummary['completed_orders'] ?? 0);
    $activeOrders = (int)($orderSummary['active_orders'] ?? 0);

    /*
    |--------------------------------------------------------------------------
    | PAYMENT SUMMARY
    |--------------------------------------------------------------------------
    */

    $paymentSummary = rrFetchOne(
        $conn,
        "
        SELECT
            COUNT(*) AS total_transactions,

            COALESCE(SUM(
                CASE WHEN p.payment_status = 'paid'
                THEN p.amount ELSE 0 END
            ), 0) AS collected,

            COALESCE(SUM(
                CASE WHEN p.payment_status = 'pending'
                THEN p.amount ELSE 0 END
            ), 0) AS pending_amount,

            COALESCE(SUM(
                CASE WHEN p.payment_status = 'refunded'
                THEN p.amount ELSE 0 END
            ), 0) AS refunded,

            COALESCE(SUM(
                CASE WHEN p.payment_status = 'failed'
                THEN p.amount ELSE 0 END
            ), 0) AS failed_amount

        FROM restaurant_payments p

        WHERE $paymentDateCondition
        ",
        $dateTypes,
        $dateParams
    );

    $totalTransactions = (int)($paymentSummary['total_transactions'] ?? 0);
    $collected = (float)($paymentSummary['collected'] ?? 0);
    $pendingAmount = (float)($paymentSummary['pending_amount'] ?? 0);
    $refunded = (float)($paymentSummary['refunded'] ?? 0);
    $failedAmount = (float)($paymentSummary['failed_amount'] ?? 0);

    $netCollected = $collected - $refunded;

    $averageOrderValue = $totalOrders > 0
        ? $grossSales / max(1, $totalOrders - $cancelledOrders)
        : 0;

    $collectionRate = $grossSales > 0
        ? min(100, max(0, ($netCollected / $grossSales) * 100))
        : 0;

    /*
    |--------------------------------------------------------------------------
    | PAYMENT METHOD BREAKDOWN
    |--------------------------------------------------------------------------
    */

    $paymentMethods = rrFetchAll(
        $conn,
        "
        SELECT
            p.payment_method,
            COUNT(*) AS transactions,

            COALESCE(SUM(
                CASE WHEN p.payment_status = 'paid'
                THEN p.amount ELSE 0 END
            ), 0) AS paid_amount,

            COALESCE(SUM(
                CASE WHEN p.payment_status = 'pending'
                THEN p.amount ELSE 0 END
            ), 0) AS pending_amount,

            COALESCE(SUM(
                CASE WHEN p.payment_status = 'refunded'
                THEN p.amount ELSE 0 END
            ), 0) AS refunded_amount

        FROM restaurant_payments p

        WHERE $paymentDateCondition

        GROUP BY p.payment_method

        ORDER BY paid_amount DESC
        ",
        $dateTypes,
        $dateParams
    );

    /*
    |--------------------------------------------------------------------------
    | DAILY SALES TREND
    |--------------------------------------------------------------------------
    */

    $dailySales = rrFetchAll(
        $conn,
        "
        SELECT
            DATE(o.created_at) AS report_date,
            COUNT(*) AS total_orders,

            COALESCE(SUM(
                CASE
                    WHEN o.order_status != 'cancelled'
                    THEN o.total_amount ELSE 0
                END
            ), 0) AS sales_amount

        FROM restaurant_orders o

        WHERE $orderDateCondition

        GROUP BY DATE(o.created_at)

        ORDER BY report_date ASC
        ",
        $dateTypes,
        $dateParams
    );

    /*
    |--------------------------------------------------------------------------
    | BEST-SELLING MENU ITEMS
    |--------------------------------------------------------------------------
    */

    $topItems = rrFetchAll(
        $conn,
        "
        SELECT
            oi.menu_item_id,
            oi.item_name,

            COALESCE(SUM(oi.quantity), 0) AS total_quantity,

            COALESCE(SUM(oi.line_total), 0) AS total_revenue

        FROM restaurant_order_items oi

        INNER JOIN restaurant_orders o
            ON o.id = oi.restaurant_order_id

        WHERE $orderDateCondition
          AND o.order_status != 'cancelled'

        GROUP BY oi.menu_item_id, oi.item_name

        ORDER BY total_quantity DESC, total_revenue DESC

        LIMIT 10
        ",
        $dateTypes,
        $dateParams
    );

    /*
    |--------------------------------------------------------------------------
    | ORDER STATUS BREAKDOWN
    |--------------------------------------------------------------------------
    */

    $orderStatuses = rrFetchAll(
        $conn,
        "
        SELECT
            o.order_status,
            COUNT(*) AS total

        FROM restaurant_orders o

        WHERE $orderDateCondition

        GROUP BY o.order_status

        ORDER BY total DESC
        ",
        $dateTypes,
        $dateParams
    );

    /*
    |--------------------------------------------------------------------------
    | PAYMENT STATUS BREAKDOWN
    |--------------------------------------------------------------------------
    */

    $paymentStatuses = rrFetchAll(
        $conn,
        "
        SELECT
            o.payment_status,
            COUNT(*) AS total

        FROM restaurant_orders o

        WHERE $orderDateCondition

        GROUP BY o.payment_status

        ORDER BY total DESC
        ",
        $dateTypes,
        $dateParams
    );

    /*
    |--------------------------------------------------------------------------
    | RECENT RESTAURANT ORDERS
    |--------------------------------------------------------------------------
    */

    $recentOrders = rrFetchAll(
        $conn,
        "
        SELECT
            o.id,
            o.order_number,
            o.customer_name,
            o.total_amount,
            o.order_status,
            o.payment_status,
            o.created_at,

            t.table_number

        FROM restaurant_orders o

        LEFT JOIN restaurant_tables t
            ON t.id = o.table_id

        WHERE $orderDateCondition

        ORDER BY o.created_at DESC

        LIMIT 8
        ",
        $dateTypes,
        $dateParams
    );

} catch (Throwable $e) {
    error_log('HotelLux Restaurant Reports Error: ' . $e->getMessage());

    http_response_code(500);
    exit('Unable to generate restaurant reports. Please check the server error log.');
}

/* =========================================================
   CHART DATA
========================================================= */

$chartLabels = [];
$chartValues = [];

foreach ($dailySales as $day) {
    $chartLabels[] = date('d M', strtotime($day['report_date']));
    $chartValues[] = (float)$day['sales_amount'];
}

$maxDailySales = max($chartValues ?: [0]);

$methodLabels = [
    'cash' => 'Cash',
    'upi' => 'UPI',
    'card' => 'Card',
    'room_charge' => 'Room Charge',
    'other' => 'Other'
];

$methodIcons = [
    'cash' => '▣',
    'upi' => '⌁',
    'card' => '▤',
    'room_charge' => '⌂',
    'other' => '◈'
];

$statusColors = [
    'pending' => '#c78a37',
    'accepted' => '#6a5ac8',
    'preparing' => '#3684bb',
    'ready' => '#16865b',
    'served' => '#278a83',
    'completed' => '#16865b',
    'cancelled' => '#d34d5c',
    'paid' => '#16865b',
    'partially_paid' => '#c78a37',
    'unpaid' => '#d34d5c'
];

/* =========================================================
   HEADER
========================================================= */

require_once __DIR__ . '/../../admin/includes/header.php';

?>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">

<style>
/* =========================================================
   HOTEL LUX RESTAURANT REPORTS
========================================================= */

:root {
    --rr-primary: #6957c8;
    --rr-primary-dark: #5141ad;
    --rr-ink: #25243a;
    --rr-muted: #85849a;
    --rr-border: #eae9f1;
    --rr-bg: #f7f7fb;
    --rr-white: #fff;
    --rr-green: #16865b;
    --rr-orange: #c68128;
    --rr-red: #d34d5c;
}

.rr-page {
    padding: 24px;
    background: var(--rr-bg);
    min-height: calc(100vh - 100px);
    color: var(--rr-ink);
}

.rr-container {
    max-width: 1600px;
    margin: auto;
}

.rr-heading {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 23px;
}

.rr-eyebrow {
    color: var(--rr-primary);
    text-transform: uppercase;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 2px;
    margin-bottom: 8px;
}

.rr-heading h1 {
    font-family: Georgia, "Times New Roman", serif;
    font-size: 30px;
    font-weight: 600;
    margin: 0;
}

.rr-heading p {
    color: var(--rr-muted);
    font-size: 13px;
    margin: 8px 0 0;
}

.rr-actions {
    display: flex;
    gap: 9px;
    flex-wrap: wrap;
}

.rr-btn {
    border: 0;
    border-radius: 8px;
    background: var(--rr-primary);
    color: white;
    padding: 11px 15px;
    font-size: 11px;
    font-weight: 800;
    cursor: pointer;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    transition: .2s ease;
}

.rr-btn:hover {
    color: white;
    background: var(--rr-primary-dark);
    transform: translateY(-1px);
}

.rr-btn.secondary {
    color: var(--rr-primary);
    background: white;
    border: 1px solid #ded9f5;
}

.rr-btn.secondary:hover {
    background: #f5f2ff;
    color: var(--rr-primary-dark);
}

.rr-filter {
    background: white;
    border: 1px solid var(--rr-border);
    border-radius: 12px;
    padding: 16px 18px;
    margin-bottom: 19px;
    display: flex;
    align-items: end;
    gap: 12px;
    flex-wrap: wrap;
}

.rr-filter-field {
    min-width: 175px;
}

.rr-filter-field label {
    display: block;
    font-size: 10px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .6px;
    color: var(--rr-muted);
    margin-bottom: 7px;
}

.rr-filter-field input {
    width: 100%;
    height: 39px;
    padding: 0 11px;
    border: 1px solid #e4e2ec;
    border-radius: 7px;
    outline: none;
    font-size: 12px;
    color: var(--rr-ink);
}

.rr-filter-field input:focus {
    border-color: var(--rr-primary);
    box-shadow: 0 0 0 3px rgba(105, 87, 200, .10);
}

.rr-filter-field input.flatpickr-input {
    cursor: pointer;
    background: #fff;
    padding-right: 38px;
    font-variant-numeric: tabular-nums;
}

.rr-filter-field {
    position: relative;
}

.rr-filter-field::after {
    content: "▦";
    position: absolute;
    right: 13px;
    bottom: 10px;
    color: var(--rr-primary);
    font-size: 14px;
    pointer-events: none;
}

.flatpickr-calendar {
    z-index: 99999 !important;
    border: 1px solid #e8e4f5 !important;
    border-radius: 12px !important;
    box-shadow: 0 14px 38px rgba(35, 28, 76, .18) !important;
    font-family: inherit !important;
    max-width: calc(100vw - 20px) !important;
}

.flatpickr-months .flatpickr-month,
.flatpickr-weekdays,
span.flatpickr-weekday {
    background: #6957c8 !important;
    color: #fff !important;
    fill: #fff !important;
}

.flatpickr-current-month,
.flatpickr-current-month .flatpickr-monthDropdown-months,
.flatpickr-current-month input.cur-year {
    color: #fff !important;
    font-weight: 700 !important;
}

.flatpickr-day.selected,
.flatpickr-day.startRange,
.flatpickr-day.endRange,
.flatpickr-day.selected:hover,
.flatpickr-day.startRange:hover,
.flatpickr-day.endRange:hover {
    background: #6957c8 !important;
    border-color: #6957c8 !important;
}

.flatpickr-day.today {
    border-color: #6957c8 !important;
}

.flatpickr-day:hover {
    background: #f0edff !important;
    border-color: #f0edff !important;
}

.rr-period {
    margin-left: auto;
    color: var(--rr-muted);
    font-size: 11px;
    padding-bottom: 11px;
}

.rr-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 18px;
}

.rr-stat {
    position: relative;
    overflow: hidden;
    background: white;
    border: 1px solid var(--rr-border);
    border-radius: 12px;
    padding: 18px;
}

.rr-stat::after {
    content: "";
    position: absolute;
    width: 90px;
    height: 90px;
    right: -30px;
    bottom: -43px;
    border-radius: 50%;
    background: var(--rr-tint, #f0edff);
}

.rr-stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.rr-stat-label {
    font-size: 10px;
    font-weight: 800;
    color: var(--rr-muted);
    text-transform: uppercase;
    letter-spacing: .6px;
}

.rr-stat-icon {
    width: 34px;
    height: 34px;
    display: grid;
    place-items: center;
    border-radius: 9px;
    color: var(--rr-stat-color, var(--rr-primary));
    background: var(--rr-tint, #f0edff);
    font-size: 15px;
}

.rr-stat-value {
    font-size: 24px;
    font-weight: 800;
    margin-top: 13px;
    letter-spacing: -.6px;
    overflow-wrap: anywhere;
}

.rr-stat-note {
    font-size: 10px;
    color: var(--rr-muted);
    margin-top: 5px;
}

.rr-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.55fr) minmax(290px, .85fr);
    gap: 17px;
    margin-bottom: 18px;
}

.rr-grid.equal {
    grid-template-columns: repeat(2, minmax(0, 1fr));
}

.rr-panel {
    background: white;
    border: 1px solid var(--rr-border);
    border-radius: 12px;
    overflow: hidden;
    margin-bottom: 18px;
}

.rr-panel-head {
    padding: 17px 19px;
    border-bottom: 1px solid var(--rr-border);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}

.rr-panel-head h2 {
    font-size: 13px;
    font-weight: 800;
    margin: 0;
}

.rr-panel-head p {
    color: var(--rr-muted);
    font-size: 10px;
    margin: 4px 0 0;
}

.rr-panel-body {
    padding: 19px;
}

.rr-chart {
    display: flex;
    align-items: stretch;
    gap: 8px;
    height: 225px;
    padding-top: 10px;
    overflow-x: auto;
}

.rr-chart-col {
    flex: 1;
    min-width: 35px;
    display: flex;
    flex-direction: column;
    justify-content: flex-end;
    align-items: center;
    gap: 7px;
}

.rr-chart-value {
    color: #77758d;
    font-size: 9px;
    font-weight: 700;
    white-space: nowrap;
}

.rr-chart-bar-wrap {
    height: 165px;
    width: 100%;
    display: flex;
    align-items: flex-end;
    justify-content: center;
    border-bottom: 1px solid #eae8f0;
    background: repeating-linear-gradient(
        to bottom,
        transparent 0,
        transparent 39px,
        #f3f2f7 40px
    );
}

.rr-chart-bar {
    width: min(30px, 72%);
    min-height: 3px;
    border-radius: 5px 5px 0 0;
    background: linear-gradient(180deg, #9888ed, #6957c8);
    transition: height .3s ease;
}

.rr-chart-date {
    font-size: 9px;
    color: var(--rr-muted);
    white-space: nowrap;
}

.rr-empty-chart {
    height: 200px;
    display: grid;
    place-items: center;
    text-align: center;
    color: var(--rr-muted);
    font-size: 12px;
}

.rr-collection-box {
    padding: 18px;
    border-radius: 10px;
    background: linear-gradient(125deg, #5141ad, #7967d8);
    color: white;
    margin-bottom: 16px;
}

.rr-collection-label {
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 1px;
    opacity: .8;
    font-weight: 800;
}

.rr-collection-value {
    font-size: 27px;
    font-weight: 800;
    margin: 9px 0 5px;
}

.rr-collection-note {
    font-size: 10px;
    opacity: .8;
}

.rr-progress-title {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin: 12px 0 7px;
    font-size: 11px;
    font-weight: 700;
}

.rr-progress-title span:last-child {
    color: var(--rr-muted);
}

.rr-progress {
    height: 8px;
    border-radius: 20px;
    overflow: hidden;
    background: #efedf5;
}

.rr-progress-fill {
    height: 100%;
    border-radius: 20px;
    background: var(--rr-primary);
}

.rr-progress-fill.green { background: var(--rr-green); }
.rr-progress-fill.orange { background: var(--rr-orange); }
.rr-progress-fill.red { background: var(--rr-red); }

.rr-method-row {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 13px 0;
    border-bottom: 1px solid #f0eff5;
}

.rr-method-row:last-child {
    border-bottom: 0;
}

.rr-method-icon {
    width: 36px;
    height: 36px;
    flex: 0 0 36px;
    display: grid;
    place-items: center;
    border-radius: 9px;
    background: #f1effa;
    color: var(--rr-primary);
    font-weight: 800;
}

.rr-method-content {
    flex: 1;
    min-width: 0;
}

.rr-method-name {
    font-size: 11px;
    font-weight: 800;
}

.rr-method-sub {
    color: var(--rr-muted);
    font-size: 9px;
    margin-top: 4px;
}

.rr-method-amount {
    font-size: 12px;
    font-weight: 800;
    text-align: right;
    white-space: nowrap;
}

.rr-rank-row {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 0;
    border-bottom: 1px solid #f0eff5;
}

.rr-rank-row:last-child {
    border-bottom: 0;
}

.rr-rank {
    width: 27px;
    height: 27px;
    flex: 0 0 27px;
    display: grid;
    place-items: center;
    border-radius: 7px;
    background: #f1effa;
    color: var(--rr-primary);
    font-size: 10px;
    font-weight: 800;
}

.rr-rank-name {
    flex: 1;
    min-width: 0;
    font-size: 11px;
    font-weight: 800;
    overflow-wrap: anywhere;
}

.rr-rank-sub {
    color: var(--rr-muted);
    font-size: 9px;
    margin-top: 4px;
}

.rr-rank-value {
    text-align: right;
    font-size: 12px;
    font-weight: 800;
    white-space: nowrap;
}

.rr-status-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 11px 0;
    border-bottom: 1px solid #f0eff5;
    font-size: 11px;
}

.rr-status-row:last-child {
    border-bottom: 0;
}

.rr-status-name {
    display: flex;
    align-items: center;
    gap: 8px;
    text-transform: capitalize;
    font-weight: 700;
}

.rr-status-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
}

.rr-status-count {
    font-weight: 800;
}

.rr-table-wrap {
    width: 100%;
    overflow-x: auto;
}

.rr-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
}

.rr-table th {
    background: #faf9fd;
    padding: 12px 16px;
    color: #89879c;
    text-align: left;
    font-size: 9px;
    text-transform: uppercase;
    letter-spacing: .6px;
    border-bottom: 1px solid var(--rr-border);
}

.rr-table td {
    padding: 13px 16px;
    border-bottom: 1px solid #f0eff5;
    font-size: 11px;
    vertical-align: middle;
}

.rr-table tr:last-child td {
    border-bottom: 0;
}

.rr-order-number {
    font-weight: 800;
    color: var(--rr-primary);
}

.rr-customer {
    font-weight: 700;
}

.rr-muted {
    display: block;
    color: var(--rr-muted);
    font-size: 9px;
    margin-top: 4px;
}

.rr-badge {
    display: inline-flex;
    padding: 5px 8px;
    border-radius: 20px;
    font-size: 9px;
    font-weight: 800;
    text-transform: capitalize;
    white-space: nowrap;
}

.rr-empty {
    padding: 35px 15px;
    text-align: center;
    color: var(--rr-muted);
    font-size: 11px;
}

.rr-footer-note {
    padding: 12px 15px;
    border-radius: 8px;
    background: #f1effa;
    color: #686184;
    font-size: 10px;
    line-height: 1.7;
    margin-bottom: 18px;
}

@media (max-width: 1100px) {
    .rr-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .rr-grid,
    .rr-grid.equal {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 650px) {
    .rr-page {
        padding: 13px;
    }

    .rr-heading {
        flex-direction: column;
    }

    .rr-heading h1 {
        font-size: 25px;
    }

    .rr-stats {
        gap: 9px;
    }

    .rr-stat {
        padding: 13px;
    }

    .rr-stat-value {
        font-size: 19px;
    }

    .rr-filter {
        padding: 13px;
    }

    .rr-filter-field {
        flex: 1 1 130px;
        min-width: 0;
    }

    .rr-period {
        margin-left: 0;
        width: 100%;
    }

    .rr-panel-body {
        padding: 14px;
    }

    .rr-collection-value {
        font-size: 23px;
    }

    .flatpickr-calendar {
        width: min(307px, calc(100vw - 20px)) !important;
        left: 10px !important;
        right: 10px !important;
    }
}
</style>

<div class="rr-page">
<div class="rr-container">

    <!-- PAGE HEADER -->

    <div class="rr-heading">
        <div>
            <div class="rr-eyebrow">HotelLux / Restaurant Analytics</div>
            <h1>Restaurant Reports</h1>
            <p>Track restaurant sales, collections, order performance and popular menu items.</p>
        </div>

        <div class="rr-actions">

            <a
                class="rr-btn secondary"
                href="reports.php?<?= rrEscape(http_build_query([
                    'date_from' => $dateFrom,
                    'date_to' => $dateTo,
                    'export' => 'csv'
                ])) ?>"
            >
                ↓ Export Payments CSV
            </a>

            <button class="rr-btn" onclick="window.print()" type="button">
                Print Report
            </button>

        </div>
    </div>

    <!-- DATE FILTER -->

    <form method="GET" class="rr-filter">

        <div class="rr-filter-field">
            <label>Start Date</label>
            <input
                type="text"
                id="rrDateFrom"
                name="date_from"
                inputmode="none"
                autocomplete="off"
                placeholder="Select start date"
                value="<?= rrEscape($dateFrom) ?>"
                required
            >
        </div>

        <div class="rr-filter-field">
            <label>End Date</label>
            <input
                type="text"
                id="rrDateTo"
                name="date_to"
                inputmode="none"
                autocomplete="off"
                placeholder="Select end date"
                value="<?= rrEscape($dateTo) ?>"
                required
            >
        </div>

        <button type="submit" class="rr-btn">
            Apply Date Range
        </button>

        <a href="reports.php" class="rr-btn secondary">
            This Month
        </a>

        <div class="rr-period">
            Report period:
            <strong>
                <?= rrEscape(date('d M Y', strtotime($dateFrom))) ?>
                –
                <?= rrEscape(date('d M Y', strtotime($dateTo))) ?>
            </strong>
        </div>

    </form>

    <!-- MAIN METRICS -->

    <div class="rr-stats">

        <div class="rr-stat" style="--rr-stat-color:#6957c8;--rr-tint:#f0edff;">
            <div class="rr-stat-top">
                <div class="rr-stat-label">Gross Restaurant Sales</div>
                <div class="rr-stat-icon">₹</div>
            </div>

            <div class="rr-stat-value"><?= rrMoney($grossSales) ?></div>

            <div class="rr-stat-note">
                Excludes cancelled orders
            </div>
        </div>

        <div class="rr-stat" style="--rr-stat-color:#16865b;--rr-tint:#e9f7f0;">
            <div class="rr-stat-top">
                <div class="rr-stat-label">Successful Collections</div>
                <div class="rr-stat-icon">✓</div>
            </div>

            <div class="rr-stat-value"><?= rrMoney($collected) ?></div>

            <div class="rr-stat-note">
                Recorded payments marked paid
            </div>
        </div>

        <div class="rr-stat" style="--rr-stat-color:#c68128;--rr-tint:#fff5e7;">
            <div class="rr-stat-top">
                <div class="rr-stat-label">Pending Payment Records</div>
                <div class="rr-stat-icon">◷</div>
            </div>

            <div class="rr-stat-value"><?= rrMoney($pendingAmount) ?></div>

            <div class="rr-stat-note">
                Payment records awaiting confirmation
            </div>
        </div>

        <div class="rr-stat" style="--rr-stat-color:#77758e;--rr-tint:#f0eff5;">
            <div class="rr-stat-top">
                <div class="rr-stat-label">Net Collections</div>
                <div class="rr-stat-icon">↗</div>
            </div>

            <div class="rr-stat-value"><?= rrMoney($netCollected) ?></div>

            <div class="rr-stat-note">
                Successful collections less recorded refunds
            </div>
        </div>

    </div>

    <!-- SALES TREND + COLLECTION SUMMARY -->

    <div class="rr-grid">

        <div class="rr-panel">

            <div class="rr-panel-head">
                <div>
                    <h2>Daily Restaurant Sales</h2>
                    <p>Sales grouped by restaurant order creation date</p>
                </div>
            </div>

            <div class="rr-panel-body">

                <?php if (!$dailySales): ?>

                    <div class="rr-empty-chart">
                        No restaurant sales found for this date range.
                    </div>

                <?php else: ?>

                    <div class="rr-chart">

                        <?php foreach ($dailySales as $index => $day): ?>

                            <?php
                                $sales = (float)$day['sales_amount'];

                                $height = $maxDailySales > 0
                                    ? max(2, ($sales / $maxDailySales) * 100)
                                    : 2;
                            ?>

                            <div class="rr-chart-col">

                                <div class="rr-chart-value">
                                    <?= $sales > 0
                                        ? rrEscape(number_format($sales, 0))
                                        : '—' ?>
                                </div>

                                <div class="rr-chart-bar-wrap">
                                    <div
                                        class="rr-chart-bar"
                                        style="height:<?= rrEscape($height) ?>%;"
                                        title="<?= rrEscape(rrMoney($sales)) ?>"
                                    ></div>
                                </div>

                                <div class="rr-chart-date">
                                    <?= rrEscape(date('d M', strtotime($day['report_date']))) ?>
                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>

            </div>

        </div>

        <div class="rr-panel">

            <div class="rr-panel-head">
                <div>
                    <h2>Collection Performance</h2>
                    <p>Payment collection overview for the selected period</p>
                </div>
            </div>

            <div class="rr-panel-body">

                <div class="rr-collection-box">

                    <div class="rr-collection-label">
                        Net Collections
                    </div>

                    <div class="rr-collection-value">
                        <?= rrMoney($netCollected) ?>
                    </div>

                    <div class="rr-collection-note">
                        Paid records minus refunded records
                    </div>

                </div>

                <div class="rr-progress-title">
                    <span>Collection against gross sales</span>
                    <span><?= number_format($collectionRate, 1) ?>%</span>
                </div>

                <div class="rr-progress">
                    <div
                        class="rr-progress-fill green"
                        style="width:<?= rrEscape($collectionRate) ?>%;"
                    ></div>
                </div>

                <div class="rr-progress-title">
                    <span>Refunded payments</span>
                    <span><?= rrMoney($refunded) ?></span>
                </div>

                <div class="rr-progress">
                    <div
                        class="rr-progress-fill orange"
                        style="width:<?= rrEscape($collected > 0 ? min(100, ($refunded / $collected) * 100) : 0) ?>%;"
                    ></div>
                </div>

                <div class="rr-progress-title">
                    <span>Failed payment records</span>
                    <span><?= rrMoney($failedAmount) ?></span>
                </div>

                <div class="rr-progress">
                    <div
                        class="rr-progress-fill red"
                        style="width:<?= rrEscape($collected + $failedAmount > 0 ? min(100, ($failedAmount / ($collected + $failedAmount)) * 100) : 0) ?>%;"
                    ></div>
                </div>

                <div class="rr-progress-title">
                    <span>Average order value</span>
                    <span><?= rrMoney($averageOrderValue) ?></span>
                </div>

            </div>

        </div>

    </div>

    <!-- PAYMENT METHODS + ORDER STATUS -->

    <div class="rr-grid equal">

        <div class="rr-panel">

            <div class="rr-panel-head">
                <div>
                    <h2>Payment Method Breakdown</h2>
                    <p>Transaction values by payment method</p>
                </div>
            </div>

            <div class="rr-panel-body">

                <?php if (!$paymentMethods): ?>

                    <div class="rr-empty">
                        No payment transactions found.
                    </div>

                <?php else: ?>

                    <?php foreach ($paymentMethods as $method): ?>

                        <?php
                            $methodName = (string)$method['payment_method'];

                            $label = $methodLabels[$methodName]
                                ?? ucwords(str_replace('_', ' ', $methodName));

                            $icon = $methodIcons[$methodName] ?? '◈';
                        ?>

                        <div class="rr-method-row">

                            <div class="rr-method-icon">
                                <?= rrEscape($icon) ?>
                            </div>

                            <div class="rr-method-content">

                                <div class="rr-method-name">
                                    <?= rrEscape($label) ?>
                                </div>

                                <div class="rr-method-sub">
                                    <?= (int)$method['transactions'] ?> transactions
                                    · Pending <?= rrMoney($method['pending_amount']) ?>
                                </div>

                            </div>

                            <div class="rr-method-amount">
                                <?= rrMoney($method['paid_amount']) ?>

                                <span class="rr-muted">
                                    Refunded <?= rrMoney($method['refunded_amount']) ?>
                                </span>
                            </div>

                        </div>

                    <?php endforeach; ?>

                <?php endif; ?>

            </div>

        </div>

        <div class="rr-panel">

            <div class="rr-panel-head">
                <div>
                    <h2>Order Status Overview</h2>
                    <p>Restaurant order workflow distribution</p>
                </div>
            </div>

            <div class="rr-panel-body">

                <?php if (!$orderStatuses): ?>

                    <div class="rr-empty">
                        No restaurant orders found.
                    </div>

                <?php else: ?>

                    <?php foreach ($orderStatuses as $statusRow): ?>

                        <?php
                            $statusName = (string)$statusRow['order_status'];
                            $statusCount = (int)$statusRow['total'];

                            $percentage = $totalOrders > 0
                                ? ($statusCount / $totalOrders) * 100
                                : 0;

                            $color = $statusColors[$statusName] ?? '#85849a';
                        ?>

                        <div class="rr-status-row">

                            <div class="rr-status-name">
                                <span
                                    class="rr-status-dot"
                                    style="background:<?= rrEscape($color) ?>;"
                                ></span>

                                <?= rrEscape(str_replace('_', ' ', $statusName)) ?>
                            </div>

                            <div class="rr-status-count">
                                <?= number_format($statusCount) ?>
                                <span class="rr-muted" style="display:inline;">
                                    (<?= number_format($percentage, 1) ?>%)
                                </span>
                            </div>

                        </div>

                    <?php endforeach; ?>

                <?php endif; ?>

            </div>

        </div>

    </div>

    <!-- PAYMENT STATUS + TOP SELLING ITEMS -->

    <div class="rr-grid equal">

        <div class="rr-panel">

            <div class="rr-panel-head">
                <div>
                    <h2>Order Payment Status</h2>
                    <p>Payment status stored against restaurant orders</p>
                </div>
            </div>

            <div class="rr-panel-body">

                <div class="rr-stats" style="grid-template-columns:repeat(2,minmax(0,1fr));margin:0;">

                    <div class="rr-stat" style="--rr-stat-color:#16865b;--rr-tint:#e9f7f0;">
                        <div class="rr-stat-label">Paid Orders</div>
                        <div class="rr-stat-value"><?= number_format($paidOrders) ?></div>
                    </div>

                    <div class="rr-stat" style="--rr-stat-color:#c68128;--rr-tint:#fff5e7;">
                        <div class="rr-stat-label">Partial Orders</div>
                        <div class="rr-stat-value"><?= number_format($partialOrders) ?></div>
                    </div>

                    <div class="rr-stat" style="--rr-stat-color:#d34d5c;--rr-tint:#fff0f1;">
                        <div class="rr-stat-label">Unpaid Orders</div>
                        <div class="rr-stat-value"><?= number_format($unpaidOrders) ?></div>
                    </div>

                    <div class="rr-stat" style="--rr-stat-color:#77758e;--rr-tint:#f0eff5;">
                        <div class="rr-stat-label">Cancelled Orders</div>
                        <div class="rr-stat-value"><?= number_format($cancelledOrders) ?></div>
                    </div>

                </div>

                <div class="rr-progress-title" style="margin-top:18px;">
                    <span>Completed orders</span>
                    <span><?= number_format($completedOrders) ?></span>
                </div>

                <div class="rr-progress">
                    <div
                        class="rr-progress-fill green"
                        style="width:<?= rrEscape($totalOrders > 0 ? ($completedOrders / $totalOrders) * 100 : 0) ?>%;"
                    ></div>
                </div>

                <div class="rr-progress-title">
                    <span>Active orders</span>
                    <span><?= number_format($activeOrders) ?></span>
                </div>

                <div class="rr-progress">
                    <div
                        class="rr-progress-fill"
                        style="width:<?= rrEscape($totalOrders > 0 ? ($activeOrders / $totalOrders) * 100 : 0) ?>%;"
                    ></div>
                </div>

            </div>

        </div>

        <div class="rr-panel">

            <div class="rr-panel-head">
                <div>
                    <h2>Best-Selling Menu Items</h2>
                    <p>Top 10 items by quantity sold</p>
                </div>
            </div>

            <div class="rr-panel-body">

                <?php if (!$topItems): ?>

                    <div class="rr-empty">
                        No menu item sales found for this period.
                    </div>

                <?php else: ?>

                    <?php foreach ($topItems as $index => $item): ?>

                        <div class="rr-rank-row">

                            <div class="rr-rank">
                                <?= $index + 1 ?>
                            </div>

                            <div class="rr-rank-name">
                                <?= rrEscape($item['item_name']) ?>

                                <div class="rr-rank-sub">
                                    Revenue <?= rrMoney($item['total_revenue']) ?>
                                </div>
                            </div>

                            <div class="rr-rank-value">
                                <?= number_format((float)$item['total_quantity']) ?>

                                <span class="rr-muted">
                                    sold
                                </span>
                            </div>

                        </div>

                    <?php endforeach; ?>

                <?php endif; ?>

            </div>

        </div>

    </div>

    <!-- RECENT ORDERS -->

    <div class="rr-panel">

        <div class="rr-panel-head">
            <div>
                <h2>Recent Restaurant Orders</h2>
                <p>Latest orders in the selected reporting period</p>
            </div>

            <span style="font-size:10px;color:#85849a;">
                <?= count($recentOrders) ?> records
            </span>
        </div>

        <div class="rr-table-wrap">

            <table class="rr-table">

                <thead>
                    <tr>
                        <th>Order Number</th>
                        <th>Customer</th>
                        <th>Table</th>
                        <th>Order Amount</th>
                        <th>Order Status</th>
                        <th>Payment Status</th>
                        <th>Order Date</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (!$recentOrders): ?>

                    <tr>
                        <td colspan="7">
                            <div class="rr-empty">
                                No orders available for this period.
                            </div>
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($recentOrders as $order): ?>

                        <?php
                            $orderStatus = (string)$order['order_status'];
                            $paymentStatus = (string)$order['payment_status'];

                            $orderColor = $statusColors[$orderStatus] ?? '#85849a';
                            $paymentColor = $statusColors[$paymentStatus] ?? '#85849a';
                        ?>

                        <tr>

                            <td>
                                <span class="rr-order-number">
                                    <?= rrEscape($order['order_number'] ?: ('Order #' . $order['id'])) ?>
                                </span>
                            </td>

                            <td>
                                <span class="rr-customer">
                                    <?= rrEscape($order['customer_name'] ?: 'Walk-in Customer') ?>
                                </span>
                            </td>

                            <td>
                                <?= !empty($order['table_number'])
                                    ? 'Table ' . rrEscape($order['table_number'])
                                    : '—' ?>
                            </td>

                            <td>
                                <strong><?= rrMoney($order['total_amount']) ?></strong>
                            </td>

                            <td>
                                <span
                                    class="rr-badge"
                                    style="background:<?= rrEscape($orderColor) ?>18;color:<?= rrEscape($orderColor) ?>;"
                                >
                                    <?= rrEscape(str_replace('_', ' ', $orderStatus)) ?>
                                </span>
                            </td>

                            <td>
                                <span
                                    class="rr-badge"
                                    style="background:<?= rrEscape($paymentColor) ?>18;color:<?= rrEscape($paymentColor) ?>;"
                                >
                                    <?= rrEscape(str_replace('_', ' ', $paymentStatus)) ?>
                                </span>
                            </td>

                            <td>
                                <?= rrEscape(date('d M Y, h:i A', strtotime($order['created_at']))) ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

    <div class="rr-footer-note">
        <strong>Report definitions:</strong>
        Gross sales are based on non-cancelled restaurant orders.
        Successful collections include payment records marked paid.
        Net collections subtract records marked refunded.
        Pending and failed payment records are shown separately.
        Order sales are grouped by order creation date, while payment
        collections are grouped by payment creation date.
        This report does not represent bank-settled amounts.
    </div>

</div>
</div>

<style>
@media print {
    body {
        background: white !important;
    }

    .rr-page {
        background: white !important;
        padding: 0 !important;
    }

    .rr-filter,
    .rr-actions,
    .admin-sidebar,
    .sidebar,
    header,
    footer {
        display: none !important;
    }

    .rr-panel,
    .rr-stat {
        break-inside: avoid;
        box-shadow: none !important;
    }

    .rr-container {
        max-width: 100% !important;
    }
}
</style>

<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (typeof flatpickr !== 'function') return;

    const fromInput = document.getElementById('rrDateFrom');
    const toInput = document.getElementById('rrDateTo');

    if (!fromInput || !toInput) return;

    const fromPicker = flatpickr(fromInput, {
        dateFormat: 'Y-m-d',
        altInput: true,
        altFormat: 'd M Y',
        allowInput: true,
        disableMobile: true,
        appendTo: document.body,
        position: 'auto',
        maxDate: toInput.value || null,
        onChange: function (selectedDates, dateStr) {
            if (toPicker && dateStr) {
                toPicker.set('minDate', dateStr);
                if (toPicker.selectedDates[0] && toPicker.selectedDates[0] < selectedDates[0]) {
                    toPicker.clear();
                }
            } else if (toPicker) {
                toPicker.set('minDate', null);
            }
        }
    });

    const toPicker = flatpickr(toInput, {
        dateFormat: 'Y-m-d',
        altInput: true,
        altFormat: 'd M Y',
        allowInput: true,
        disableMobile: true,
        appendTo: document.body,
        position: 'auto',
        minDate: fromInput.value || null,
        onChange: function (selectedDates, dateStr) {
            if (fromPicker) {
                fromPicker.set('maxDate', dateStr || null);
            }
        }
    });

    // Keep the popup inside the visible mobile viewport after orientation/viewport changes.
    const repositionCalendars = function () {
        [fromPicker, toPicker].forEach(function (picker) {
            if (picker && picker.isOpen) {
                picker._positionCalendar();
            }
        });
    };

    window.addEventListener('resize', repositionCalendars, { passive: true });
    window.addEventListener('orientationchange', repositionCalendars, { passive: true });
    if (window.visualViewport) {
        window.visualViewport.addEventListener('resize', repositionCalendars, { passive: true });
        window.visualViewport.addEventListener('scroll', repositionCalendars, { passive: true });
    }
});
</script>

<?php
require_once __DIR__ . '/../../admin/includes/footer.php';
?>