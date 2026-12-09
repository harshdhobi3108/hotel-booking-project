<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HOTEL LUX - RESTAURANT PAYMENTS MANAGEMENT
|--------------------------------------------------------------------------
| File: restaurant/admin/payments.php
|
| Features:
| - Record restaurant payments
| - Cash / UPI / Card / Room Charge / Other
| - Paid / Pending / Failed / Refunded
| - Partial payment support
| - Outstanding balance validation
| - Automatic order payment-status synchronization
| - Payment history, search, filters and pagination
| - CSRF protection and database transactions
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../../admin/includes/auth_check.php';

if (!function_exists('hotelLuxRequirePermission')) {
    http_response_code(403);
    exit('Access denied.');
}

hotelLuxRequirePermission('restaurant_payments');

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

function rpEscape($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function rpMoney($amount): string
{
    return '₹' . number_format((float)$amount, 2);
}

function rpBind(mysqli_stmt $stmt, string $types, array &$params): void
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

function rpFlash(string $type, string $message): void
{
    $_SESSION['restaurant_payment_flash'] = [
        'type' => $type,
        'message' => $message
    ];
}

function rpRedirect(): never
{
    header('Location: payments.php');
    exit;
}

function rpGetFlash(): ?array
{
    $flash = $_SESSION['restaurant_payment_flash'] ?? null;
    unset($_SESSION['restaurant_payment_flash']);

    return is_array($flash) ? $flash : null;
}

function rpGetOrderPaymentStatus(
    mysqli $conn,
    int $orderId
): void {
    $stmt = $conn->prepare("
        SELECT total_amount
        FROM restaurant_orders
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->bind_param('i', $orderId);
    $stmt->execute();

    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$order) {
        throw new RuntimeException('Restaurant order not found.');
    }

    $stmt = $conn->prepare("
        SELECT COALESCE(SUM(amount), 0) AS paid_amount
        FROM restaurant_payments
        WHERE restaurant_order_id = ?
          AND payment_status = 'paid'
    ");

    $stmt->bind_param('i', $orderId);
    $stmt->execute();

    $payment = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $total = (float)$order['total_amount'];
    $paid = (float)($payment['paid_amount'] ?? 0);

    if ($paid >= $total && $total > 0) {
        $status = 'paid';
    } elseif ($paid > 0) {
        $status = 'partially_paid';
    } else {
        $status = 'unpaid';
    }

    $stmt = $conn->prepare("
        UPDATE restaurant_orders
        SET payment_status = ?
        WHERE id = ?
    ");

    $stmt->bind_param('si', $status, $orderId);
    $stmt->execute();
    $stmt->close();
}

function rpGetAdminId(): int
{
    return (int)($_SESSION['admin_id'] ?? 0);
}

/* =========================================================
   CSRF
========================================================= */

if (empty($_SESSION['restaurant_payment_csrf'])) {
    $_SESSION['restaurant_payment_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['restaurant_payment_csrf'];

/* =========================================================
   POST ACTIONS
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = (string)($_POST['csrf_token'] ?? '');

    if (
        $submittedToken === '' ||
        !hash_equals($csrfToken, $submittedToken)
    ) {
        rpFlash('error', 'Security verification failed. Please try again.');
        rpRedirect();
    }

    $action = (string)($_POST['action'] ?? '');

    try {
        /*
        |--------------------------------------------------------------------------
        | RECORD PAYMENT
        |--------------------------------------------------------------------------
        */

        if ($action === 'record_payment') {
            $orderId = (int)($_POST['order_id'] ?? 0);
            $amount = round((float)($_POST['amount'] ?? 0), 2);

            $method = (string)($_POST['payment_method'] ?? '');
            $status = (string)($_POST['payment_status'] ?? 'paid');

            $reference = trim((string)($_POST['transaction_reference'] ?? ''));

            $allowedMethods = [
                'cash',
                'upi',
                'card',
                'room_charge',
                'other'
            ];

            $allowedStatuses = [
                'paid',
                'pending',
                'failed'
            ];

            if ($orderId <= 0) {
                throw new RuntimeException('Please select a valid order.');
            }

            if ($amount <= 0) {
                throw new RuntimeException('Payment amount must be greater than zero.');
            }

            if (!in_array($method, $allowedMethods, true)) {
                throw new RuntimeException('Invalid payment method.');
            }

            if (!in_array($status, $allowedStatuses, true)) {
                throw new RuntimeException('Invalid payment status.');
            }

            if (strlen($reference) > 255) {
                throw new RuntimeException('Transaction reference is too long.');
            }

            $conn->begin_transaction();

            $stmt = $conn->prepare("
                SELECT id, total_amount
                FROM restaurant_orders
                WHERE id = ?
                FOR UPDATE
            ");

            $stmt->bind_param('i', $orderId);
            $stmt->execute();

            $order = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$order) {
                throw new RuntimeException('Selected restaurant order does not exist.');
            }

            $stmt = $conn->prepare("
                SELECT COALESCE(SUM(amount), 0) AS paid_amount
                FROM restaurant_payments
                WHERE restaurant_order_id = ?
                  AND payment_status = 'paid'
            ");

            $stmt->bind_param('i', $orderId);
            $stmt->execute();

            $paymentSummary = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            $orderTotal = (float)$order['total_amount'];
            $alreadyPaid = (float)($paymentSummary['paid_amount'] ?? 0);
            $outstanding = max(0, $orderTotal - $alreadyPaid);

            if ($status === 'paid' && $amount > $outstanding + 0.001) {
                throw new RuntimeException(
                    'Payment exceeds the outstanding balance of ' .
                    rpMoney($outstanding) . '.'
                );
            }

            $adminId = rpGetAdminId();

            $stmt = $conn->prepare("
                INSERT INTO restaurant_payments (
                    restaurant_order_id,
                    amount,
                    payment_method,
                    payment_status,
                    transaction_reference,
                    received_by_admin_id,
                    created_at
                ) VALUES (?, ?, ?, ?, ?, ?, NOW())
            ");

            $stmt->bind_param(
                'idsssi',
                $orderId,
                $amount,
                $method,
                $status,
                $reference,
                $adminId
            );

            $stmt->execute();
            $stmt->close();

            rpGetOrderPaymentStatus($conn, $orderId);

            $conn->commit();

            rpFlash(
                'success',
                'Payment record created successfully.'
            );

            rpRedirect();
        }

        /*
        |--------------------------------------------------------------------------
        | UPDATE PAYMENT STATUS
        |--------------------------------------------------------------------------
        */

        if ($action === 'update_status') {
            $paymentId = (int)($_POST['payment_id'] ?? 0);
            $newStatus = (string)($_POST['new_status'] ?? '');

            $allowedStatuses = [
                'paid',
                'failed',
                'refunded'
            ];

            if ($paymentId <= 0) {
                throw new RuntimeException('Invalid payment record.');
            }

            if (!in_array($newStatus, $allowedStatuses, true)) {
                throw new RuntimeException('Invalid payment status.');
            }

            $conn->begin_transaction();

            $stmt = $conn->prepare("
                SELECT id, restaurant_order_id, amount, payment_status
                FROM restaurant_payments
                WHERE id = ?
                FOR UPDATE
            ");

            $stmt->bind_param('i', $paymentId);
            $stmt->execute();

            $payment = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$payment) {
                throw new RuntimeException('Payment record not found.');
            }

            $orderId = (int)$payment['restaurant_order_id'];
            $oldStatus = (string)$payment['payment_status'];
            $amount = (float)$payment['amount'];

            if ($oldStatus === 'refunded') {
                throw new RuntimeException('A refunded payment cannot be changed.');
            }

            if ($oldStatus === $newStatus) {
                throw new RuntimeException('Payment already has this status.');
            }

            $stmt = $conn->prepare("
                SELECT id, total_amount
                FROM restaurant_orders
                WHERE id = ?
                FOR UPDATE
            ");

            $stmt->bind_param('i', $orderId);
            $stmt->execute();

            $order = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$order) {
                throw new RuntimeException('Related restaurant order not found.');
            }

            if ($newStatus === 'paid') {
                $stmt = $conn->prepare("
                    SELECT COALESCE(SUM(amount), 0) AS paid_amount
                    FROM restaurant_payments
                    WHERE restaurant_order_id = ?
                      AND payment_status = 'paid'
                      AND id != ?
                ");

                $stmt->bind_param('ii', $orderId, $paymentId);
                $stmt->execute();

                $summary = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                $alreadyPaid = (float)($summary['paid_amount'] ?? 0);
                $outstanding = max(
                    0,
                    (float)$order['total_amount'] - $alreadyPaid
                );

                if ($amount > $outstanding + 0.001) {
                    throw new RuntimeException(
                        'Cannot mark this payment as paid. Outstanding balance is ' .
                        rpMoney($outstanding) . '.'
                    );
                }
            }

            $stmt = $conn->prepare("
                UPDATE restaurant_payments
                SET payment_status = ?
                WHERE id = ?
            ");

            $stmt->bind_param('si', $newStatus, $paymentId);
            $stmt->execute();
            $stmt->close();

            rpGetOrderPaymentStatus($conn, $orderId);

            $conn->commit();

            $message = match ($newStatus) {
                'paid' => 'Payment marked as paid.',
                'failed' => 'Payment marked as failed.',
                'refunded' => 'Payment marked as refunded.',
                default => 'Payment status updated.'
            };

            if ($newStatus === 'refunded') {
                $message .= ' Please ensure the actual refund has been processed separately.';
            }

            rpFlash('success', $message);
            rpRedirect();
        }

        throw new RuntimeException('Invalid request action.');

    } catch (Throwable $e) {
        try {
            $conn->rollback();
        } catch (Throwable $ignored) {
        }

        rpFlash('error', $e->getMessage());
        rpRedirect();
    }
}

/* =========================================================
   FILTERS
========================================================= */

$search = trim((string)($_GET['search'] ?? ''));
$statusFilter = (string)($_GET['status'] ?? '');
$methodFilter = (string)($_GET['method'] ?? '');

$dateFrom = trim((string)($_GET['date_from'] ?? ''));
$dateTo = trim((string)($_GET['date_to'] ?? ''));

$validStatuses = ['paid', 'pending', 'failed', 'refunded'];
$validMethods = ['cash', 'upi', 'card', 'room_charge', 'other'];

if (!in_array($statusFilter, $validStatuses, true)) {
    $statusFilter = '';
}

if (!in_array($methodFilter, $validMethods, true)) {
    $methodFilter = '';
}

if ($dateFrom !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $dateFrom = '';
}

if ($dateTo !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $dateTo = '';
}

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;

/* =========================================================
   BUILD FILTER QUERY
========================================================= */

$where = [];
$params = [];
$types = '';

if ($search !== '') {
    $where[] = "(
        CAST(p.id AS CHAR) LIKE ?
        OR CAST(o.id AS CHAR) LIKE ?
        OR o.order_number LIKE ?
        OR o.customer_name LIKE ?
        OR p.transaction_reference LIKE ?
    )";

    $term = '%' . $search . '%';

    for ($i = 0; $i < 5; $i++) {
        $params[] = $term;
        $types .= 's';
    }
}

if ($statusFilter !== '') {
    $where[] = 'p.payment_status = ?';
    $params[] = $statusFilter;
    $types .= 's';
}

if ($methodFilter !== '') {
    $where[] = 'p.payment_method = ?';
    $params[] = $methodFilter;
    $types .= 's';
}

if ($dateFrom !== '') {
    $where[] = 'DATE(p.created_at) >= ?';
    $params[] = $dateFrom;
    $types .= 's';
}

if ($dateTo !== '') {
    $where[] = 'DATE(p.created_at) <= ?';
    $params[] = $dateTo;
    $types .= 's';
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

/* =========================================================
   SUMMARY STATISTICS
========================================================= */

$summarySql = "
    SELECT
        COUNT(*) AS total_records,
        COALESCE(SUM(CASE WHEN p.payment_status = 'paid' THEN p.amount ELSE 0 END), 0) AS paid_amount,
        COALESCE(SUM(CASE WHEN p.payment_status = 'pending' THEN p.amount ELSE 0 END), 0) AS pending_amount,
        COALESCE(SUM(CASE WHEN p.payment_status = 'refunded' THEN p.amount ELSE 0 END), 0) AS refunded_amount,
        COALESCE(SUM(CASE WHEN p.payment_status = 'failed' THEN p.amount ELSE 0 END), 0) AS failed_amount
    FROM restaurant_payments p
    INNER JOIN restaurant_orders o
        ON o.id = p.restaurant_order_id
    $whereSql
";

$stmt = $conn->prepare($summarySql);

$summaryParams = $params;
rpBind($stmt, $types, $summaryParams);

$stmt->execute();
$summary = $stmt->get_result()->fetch_assoc() ?: [];
$stmt->close();

/* =========================================================
   COUNT RECORDS
========================================================= */

$countSql = "
    SELECT COUNT(*) AS total
    FROM restaurant_payments p
    INNER JOIN restaurant_orders o
        ON o.id = p.restaurant_order_id
    $whereSql
";

$stmt = $conn->prepare($countSql);

$countParams = $params;
rpBind($stmt, $types, $countParams);

$stmt->execute();
$totalRecords = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
$stmt->close();

$totalPages = max(1, (int)ceil($totalRecords / $perPage));

if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

/* =========================================================
   PAYMENT RECORDS
========================================================= */

$listSql = "
    SELECT
        p.id AS payment_id,
        p.restaurant_order_id,
        p.amount,
        p.payment_method,
        p.payment_status,
        p.transaction_reference,
        p.received_by_admin_id,
        p.created_at,

        o.order_number,
        o.customer_name,
        o.customer_phone,
        o.total_amount,
        o.payment_status AS order_payment_status,

        t.table_number

    FROM restaurant_payments p

    INNER JOIN restaurant_orders o
        ON o.id = p.restaurant_order_id

    LEFT JOIN restaurant_tables t
        ON t.id = o.table_id

    $whereSql

    ORDER BY p.created_at DESC, p.id DESC
    LIMIT ? OFFSET ?
";

$listParams = $params;
$listTypes = $types . 'ii';

$listParams[] = $perPage;
$listParams[] = $offset;

$stmt = $conn->prepare($listSql);
rpBind($stmt, $listTypes, $listParams);

$stmt->execute();
$result = $stmt->get_result();

$payments = [];

while ($row = $result->fetch_assoc()) {
    $payments[] = $row;
}

$stmt->close();

/* =========================================================
   ORDERS AVAILABLE FOR PAYMENT
========================================================= */

$ordersResult = $conn->query("
    SELECT
        o.id,
        o.order_number,
        o.customer_name,
        o.total_amount,
        o.payment_status,

        COALESCE((
            SELECT SUM(p.amount)
            FROM restaurant_payments p
            WHERE p.restaurant_order_id = o.id
              AND p.payment_status = 'paid'
        ), 0) AS paid_amount

    FROM restaurant_orders o

    WHERE o.payment_status IN ('unpaid', 'partially_paid')

    ORDER BY o.created_at DESC
");

$availableOrders = [];

if ($ordersResult) {
    while ($row = $ordersResult->fetch_assoc()) {
        $row['outstanding'] = max(
            0,
            (float)$row['total_amount'] - (float)$row['paid_amount']
        );

        if ($row['outstanding'] > 0) {
            $availableOrders[] = $row;
        }
    }
}

$flash = rpGetFlash();

$paidAmount = (float)($summary['paid_amount'] ?? 0);
$pendingAmount = (float)($summary['pending_amount'] ?? 0);
$refundedAmount = (float)($summary['refunded_amount'] ?? 0);
$failedAmount = (float)($summary['failed_amount'] ?? 0);

$totalRecords = (int)($summary['total_records'] ?? 0);

/* =========================================================
   ADMIN HEADER
========================================================= */

require_once __DIR__ . '/../../admin/includes/header.php';

?>

<style>
/* =========================================================
   HOTEL LUX RESTAURANT PAYMENTS
========================================================= */

:root {
    --rp-primary: #6957c8;
    --rp-primary-dark: #5141ad;
    --rp-ink: #25243a;
    --rp-muted: #85849a;
    --rp-border: #eae9f1;
    --rp-bg: #f7f7fb;
    --rp-white: #ffffff;
    --rp-green: #16865b;
    --rp-red: #d34d5c;
    --rp-orange: #c68128;
}

.rp-page {
    padding: 24px;
    background: var(--rp-bg);
    min-height: calc(100vh - 100px);
    color: var(--rp-ink);
}

.rp-container {
    max-width: 1600px;
    margin: 0 auto;
}

.rp-heading {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 25px;
}

.rp-eyebrow {
    color: var(--rp-primary);
    text-transform: uppercase;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 2px;
    margin-bottom: 8px;
}

.rp-heading h1 {
    font-family: Georgia, "Times New Roman", serif;
    font-size: 30px;
    font-weight: 600;
    margin: 0;
    color: var(--rp-ink);
}

.rp-heading p {
    color: var(--rp-muted);
    font-size: 13px;
    margin: 8px 0 0;
}

.rp-primary-btn {
    border: 0;
    border-radius: 9px;
    background: var(--rp-primary);
    color: white;
    padding: 12px 17px;
    font-size: 12px;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    cursor: pointer;
    text-decoration: none;
    transition: .2s ease;
}

.rp-primary-btn:hover {
    background: var(--rp-primary-dark);
    color: white;
    transform: translateY(-1px);
}

.rp-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 22px;
}

.rp-stat {
    position: relative;
    background: var(--rp-white);
    border: 1px solid var(--rp-border);
    border-radius: 13px;
    padding: 19px;
    overflow: hidden;
}

.rp-stat::before {
    content: "";
    position: absolute;
    left: 0;
    top: 0;
    bottom: 0;
    width: 4px;
    background: var(--rp-primary);
}

.rp-stat.paid::before { background: var(--rp-green); }
.rp-stat.pending::before { background: var(--rp-orange); }
.rp-stat.refunded::before { background: #7b79a0; }

.rp-stat-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}

.rp-stat-label {
    color: var(--rp-muted);
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .7px;
}

.rp-stat-icon {
    width: 34px;
    height: 34px;
    border-radius: 9px;
    background: #f0edff;
    color: var(--rp-primary);
    display: grid;
    place-items: center;
    font-size: 15px;
}

.rp-stat.paid .rp-stat-icon {
    color: var(--rp-green);
    background: #e9f7f0;
}

.rp-stat.pending .rp-stat-icon {
    color: var(--rp-orange);
    background: #fff5e7;
}

.rp-stat.refunded .rp-stat-icon {
    color: #777591;
    background: #f0eff6;
}

.rp-stat-value {
    font-size: 25px;
    font-weight: 800;
    margin-top: 13px;
    letter-spacing: -.7px;
    color: var(--rp-ink);
}

.rp-stat-foot {
    color: var(--rp-muted);
    font-size: 11px;
    margin-top: 5px;
}

.rp-panel {
    background: white;
    border: 1px solid var(--rp-border);
    border-radius: 13px;
    margin-bottom: 20px;
    overflow: hidden;
}

.rp-panel-head {
    padding: 17px 20px;
    border-bottom: 1px solid var(--rp-border);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
}

.rp-panel-title {
    font-size: 14px;
    font-weight: 800;
    color: var(--rp-ink);
    margin: 0;
}

.rp-panel-subtitle {
    font-size: 11px;
    color: var(--rp-muted);
    margin-top: 4px;
}

.rp-filters {
    padding: 16px 20px;
    display: grid;
    grid-template-columns: minmax(190px, 1.6fr) repeat(4, minmax(120px, 1fr)) auto auto;
    gap: 10px;
    align-items: end;
}

.rp-field label {
    display: block;
    font-size: 10px;
    color: #77758d;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .5px;
    margin-bottom: 7px;
}

.rp-input,
.rp-select {
    width: 100%;
    height: 39px;
    padding: 0 11px;
    border: 1px solid #e4e2ec;
    border-radius: 7px;
    background: #fff;
    color: var(--rp-ink);
    outline: none;
    font-size: 12px;
}

.rp-input:focus,
.rp-select:focus {
    border-color: var(--rp-primary);
    box-shadow: 0 0 0 3px rgba(105,87,200,.09);
}

.rp-filter-btn {
    height: 39px;
    padding: 0 15px;
    border-radius: 7px;
    border: 1px solid var(--rp-primary);
    color: white;
    background: var(--rp-primary);
    font-size: 11px;
    font-weight: 800;
    cursor: pointer;
}

.rp-reset-btn {
    height: 39px;
    padding: 0 13px;
    border: 1px solid var(--rp-border);
    background: white;
    border-radius: 7px;
    color: #77758d;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 11px;
    font-weight: 700;
}

.rp-table-wrap {
    width: 100%;
    overflow-x: auto;
}

.rp-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 1050px;
}

.rp-table th {
    padding: 12px 17px;
    background: #faf9fd;
    color: #89879c;
    font-size: 10px;
    font-weight: 800;
    text-align: left;
    text-transform: uppercase;
    letter-spacing: .6px;
    border-bottom: 1px solid var(--rp-border);
    white-space: nowrap;
}

.rp-table td {
    padding: 14px 17px;
    border-bottom: 1px solid #f0eff5;
    font-size: 12px;
    vertical-align: middle;
}

.rp-table tbody tr:hover {
    background: #fcfbff;
}

.rp-table tbody tr:last-child td {
    border-bottom: 0;
}

.rp-payment-id {
    font-weight: 800;
    color: var(--rp-primary);
}

.rp-order-number {
    font-weight: 800;
    color: var(--rp-ink);
}

.rp-customer {
    font-weight: 700;
    color: #38364d;
}

.rp-muted {
    display: block;
    color: var(--rp-muted);
    font-size: 10px;
    margin-top: 4px;
}

.rp-amount {
    font-size: 13px;
    font-weight: 800;
    white-space: nowrap;
}

.rp-method {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 9px;
    background: #f5f4fa;
    border-radius: 6px;
    font-size: 10px;
    font-weight: 800;
    color: #59566e;
    white-space: nowrap;
}

.rp-status {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    border-radius: 20px;
    padding: 6px 10px;
    font-size: 10px;
    font-weight: 800;
    text-transform: capitalize;
    white-space: nowrap;
}

.rp-status::before {
    content: "";
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: currentColor;
}

.rp-status.paid {
    color: #16865b;
    background: #eaf7f0;
}

.rp-status.pending {
    color: #bd7a21;
    background: #fff5e6;
}

.rp-status.failed {
    color: #cf4857;
    background: #fff0f1;
}

.rp-status.refunded {
    color: #77758e;
    background: #f0eff5;
}

.rp-reference {
    color: #6e6b83;
    font-size: 11px;
    max-width: 150px;
    overflow-wrap: anywhere;
}

.rp-actions {
    display: flex;
    gap: 6px;
    align-items: center;
}

.rp-action-btn {
    border: 1px solid #e7e5ef;
    background: white;
    color: #65627b;
    border-radius: 6px;
    padding: 6px 9px;
    font-size: 10px;
    font-weight: 800;
    cursor: pointer;
}

.rp-action-btn:hover {
    border-color: var(--rp-primary);
    color: var(--rp-primary);
}

.rp-action-btn.danger:hover {
    border-color: var(--rp-red);
    color: var(--rp-red);
}

.rp-empty {
    padding: 55px 20px;
    text-align: center;
    color: var(--rp-muted);
}

.rp-empty-icon {
    font-size: 30px;
    margin-bottom: 12px;
    color: #aaa6c1;
}

.rp-empty h3 {
    color: var(--rp-ink);
    font-size: 15px;
    margin: 0 0 6px;
}

.rp-empty p {
    font-size: 12px;
    margin: 0;
}

.rp-pagination {
    padding: 15px 20px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    border-top: 1px solid var(--rp-border);
    gap: 15px;
}

.rp-pagination-info {
    font-size: 11px;
    color: var(--rp-muted);
}

.rp-pagination-links {
    display: flex;
    gap: 5px;
}

.rp-page-link {
    min-width: 30px;
    height: 30px;
    border: 1px solid var(--rp-border);
    border-radius: 6px;
    display: grid;
    place-items: center;
    color: #77758d;
    font-size: 11px;
    text-decoration: none;
    padding: 0 8px;
}

.rp-page-link.active {
    color: white;
    background: var(--rp-primary);
    border-color: var(--rp-primary);
}

.rp-alert {
    padding: 12px 15px;
    border-radius: 8px;
    margin-bottom: 18px;
    font-size: 12px;
    font-weight: 700;
}

.rp-alert.success {
    color: #13754e;
    background: #e9f7f0;
    border: 1px solid #ccebdc;
}

.rp-alert.error {
    color: #b53645;
    background: #fff0f1;
    border: 1px solid #f5d3d7;
}

/* MODAL */

.rp-modal-backdrop {
    position: fixed;
    inset: 0;
    z-index: 9999;
    background: rgba(23, 21, 42, .55);
    display: none;
    align-items: center;
    justify-content: center;
    padding: 18px;
}

.rp-modal-backdrop.show {
    display: flex;
}

.rp-modal {
    background: white;
    border-radius: 14px;
    width: 100%;
    max-width: 540px;
    max-height: 92vh;
    overflow-y: auto;
    box-shadow: 0 25px 80px rgba(0,0,0,.2);
}

.rp-modal-head {
    padding: 20px 22px;
    border-bottom: 1px solid var(--rp-border);
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.rp-modal-head h2 {
    font-family: Georgia, serif;
    font-size: 21px;
    margin: 0;
}

.rp-modal-close {
    border: 0;
    background: #f2f1f7;
    width: 30px;
    height: 30px;
    border-radius: 50%;
    cursor: pointer;
    color: #65627b;
    font-size: 17px;
}

.rp-modal-body {
    padding: 21px 22px;
}

.rp-modal-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 14px;
}

.rp-modal-field {
    margin-bottom: 15px;
}

.rp-modal-field.full {
    grid-column: 1 / -1;
}

.rp-modal-field label {
    display: block;
    font-size: 10px;
    font-weight: 800;
    color: #77758d;
    text-transform: uppercase;
    letter-spacing: .5px;
    margin-bottom: 7px;
}

.rp-modal-field input,
.rp-modal-field select {
    width: 100%;
    height: 42px;
    border: 1px solid #e4e2ec;
    border-radius: 7px;
    padding: 0 11px;
    outline: none;
    color: var(--rp-ink);
    background: white;
    font-size: 12px;
}

.rp-modal-field input:focus,
.rp-modal-field select:focus {
    border-color: var(--rp-primary);
}

.rp-balance-box {
    background: #f5f3ff;
    border: 1px solid #e7e2ff;
    border-radius: 9px;
    padding: 12px 14px;
    margin-bottom: 17px;
}

.rp-balance-box span {
    color: #77718f;
    font-size: 10px;
    font-weight: 800;
    text-transform: uppercase;
}

.rp-balance-box strong {
    display: block;
    color: var(--rp-primary-dark);
    font-size: 21px;
    margin-top: 4px;
}

.rp-modal-footer {
    padding: 15px 22px 20px;
    display: flex;
    justify-content: flex-end;
    gap: 9px;
}

.rp-secondary-btn {
    background: white;
    border: 1px solid var(--rp-border);
    color: #77758d;
    border-radius: 8px;
    padding: 11px 15px;
    font-size: 11px;
    font-weight: 800;
    cursor: pointer;
}

.rp-order-option {
    display: flex;
    justify-content: space-between;
    gap: 10px;
}

@media (max-width: 1100px) {
    .rp-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .rp-filters {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}

@media (max-width: 650px) {
    .rp-page {
        padding: 14px;
    }

    .rp-heading {
        flex-direction: column;
    }

    .rp-heading h1 {
        font-size: 25px;
    }

    .rp-stats {
        grid-template-columns: 1fr 1fr;
        gap: 9px;
    }

    .rp-stat {
        padding: 14px;
    }

    .rp-stat-value {
        font-size: 19px;
    }

    .rp-filters {
        grid-template-columns: 1fr 1fr;
        padding: 14px;
    }

    .rp-filters .rp-field:first-child {
        grid-column: 1 / -1;
    }

    .rp-panel-head {
        padding: 14px;
    }

    .rp-pagination {
        flex-direction: column;
        align-items: flex-start;
    }

    .rp-modal-grid {
        grid-template-columns: 1fr;
    }

    .rp-modal-field.full {
        grid-column: auto;
    }
}
</style>

<div class="rp-page">
<div class="rp-container">

    <!-- PAGE HEADING -->

    <div class="rp-heading">
        <div>
            <div class="rp-eyebrow">HotelLux / Restaurant Management</div>
            <h1>Restaurant Payments</h1>
            <p>Manage collections, payment records and outstanding restaurant balances.</p>
        </div>

        <button type="button" class="rp-primary-btn" onclick="rpOpenModal()">
            <span>＋</span> Record Payment
        </button>
    </div>

    <!-- FLASH MESSAGE -->

    <?php if ($flash): ?>
        <div class="rp-alert <?= rpEscape($flash['type']) ?>">
            <?= rpEscape($flash['message']) ?>
        </div>
    <?php endif; ?>

    <!-- SUMMARY CARDS -->

    <div class="rp-stats">

        <div class="rp-stat paid">
            <div class="rp-stat-top">
                <div class="rp-stat-label">Successful Collections</div>
                <div class="rp-stat-icon">₹</div>
            </div>
            <div class="rp-stat-value"><?= rpMoney($paidAmount) ?></div>
            <div class="rp-stat-foot">Payments with paid status</div>
        </div>

        <div class="rp-stat pending">
            <div class="rp-stat-top">
                <div class="rp-stat-label">Pending Payments</div>
                <div class="rp-stat-icon">◷</div>
            </div>
            <div class="rp-stat-value"><?= rpMoney($pendingAmount) ?></div>
            <div class="rp-stat-foot">Awaiting payment confirmation</div>
        </div>

        <div class="rp-stat refunded">
            <div class="rp-stat-top">
                <div class="rp-stat-label">Refunded Amount</div>
                <div class="rp-stat-icon">↶</div>
            </div>
            <div class="rp-stat-value"><?= rpMoney($refundedAmount) ?></div>
            <div class="rp-stat-foot">Records marked as refunded</div>
        </div>

        <div class="rp-stat">
            <div class="rp-stat-top">
                <div class="rp-stat-label">Failed Payments</div>
                <div class="rp-stat-icon">!</div>
            </div>
            <div class="rp-stat-value"><?= rpMoney($failedAmount) ?></div>
            <div class="rp-stat-foot">Unsuccessful payment attempts</div>
        </div>

    </div>

    <!-- PAYMENT HISTORY -->

    <div class="rp-panel">

        <div class="rp-panel-head">
            <div>
                <h2 class="rp-panel-title">Payment Transactions</h2>
                <div class="rp-panel-subtitle">
                    <?= number_format($totalRecords) ?> matching payment records
                </div>
            </div>
        </div>

        <!-- FILTERS -->

        <form method="GET" class="rp-filters">

            <div class="rp-field">
                <label>Search</label>
                <input
                    type="text"
                    name="search"
                    class="rp-input"
                    placeholder="Payment ID, order, customer..."
                    value="<?= rpEscape($search) ?>"
                >
            </div>

            <div class="rp-field">
                <label>Payment Status</label>
                <select name="status" class="rp-select">
                    <option value="">All Statuses</option>
                    <?php foreach ($validStatuses as $status): ?>
                        <option value="<?= rpEscape($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>>
                            <?= ucfirst($status) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="rp-field">
                <label>Payment Method</label>
                <select name="method" class="rp-select">
                    <option value="">All Methods</option>
                    <?php foreach ($validMethods as $method): ?>
                        <option value="<?= rpEscape($method) ?>" <?= $methodFilter === $method ? 'selected' : '' ?>>
                            <?= ucwords(str_replace('_', ' ', $method)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="rp-field">
                <label>From Date</label>
                <input
                    type="date"
                    name="date_from"
                    class="rp-input"
                    value="<?= rpEscape($dateFrom) ?>"
                >
            </div>

            <div class="rp-field">
                <label>To Date</label>
                <input
                    type="date"
                    name="date_to"
                    class="rp-input"
                    value="<?= rpEscape($dateTo) ?>"
                >
            </div>

            <button type="submit" class="rp-filter-btn">Apply</button>

            <a href="payments.php" class="rp-reset-btn">Reset</a>

        </form>

        <!-- TABLE -->

        <div class="rp-table-wrap">
            <table class="rp-table">

                <thead>
                    <tr>
                        <th>Payment</th>
                        <th>Restaurant Order</th>
                        <th>Customer</th>
                        <th>Amount</th>
                        <th>Method</th>
                        <th>Reference</th>
                        <th>Status</th>
                        <th>Date & Time</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (!$payments): ?>

                    <tr>
                        <td colspan="9">
                            <div class="rp-empty">
                                <div class="rp-empty-icon">₹</div>
                                <h3>No payment records found</h3>
                                <p>Try changing your filters or record a new payment.</p>
                            </div>
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($payments as $payment): ?>

                        <?php
                            $paymentStatus = (string)$payment['payment_status'];
                            $paymentMethod = (string)$payment['payment_method'];

                            $methodIcons = [
                                'cash' => '▣',
                                'upi' => '⌁',
                                'card' => '▤',
                                'room_charge' => '⌂',
                                'other' => '◈'
                            ];

                            $methodLabels = [
                                'cash' => 'Cash',
                                'upi' => 'UPI',
                                'card' => 'Card',
                                'room_charge' => 'Room Charge',
                                'other' => 'Other'
                            ];
                        ?>

                        <tr>

                            <td>
                                <span class="rp-payment-id">
                                    #PAY-<?= str_pad((string)$payment['payment_id'], 5, '0', STR_PAD_LEFT) ?>
                                </span>
                            </td>

                            <td>
                                <span class="rp-order-number">
                                    <?= rpEscape($payment['order_number'] ?: ('Order #' . $payment['restaurant_order_id'])) ?>
                                </span>
                                <span class="rp-muted">
                                    Order #<?= (int)$payment['restaurant_order_id'] ?>
                                    <?php if (!empty($payment['table_number'])): ?>
                                        · Table <?= rpEscape($payment['table_number']) ?>
                                    <?php endif; ?>
                                </span>
                            </td>

                            <td>
                                <span class="rp-customer">
                                    <?= rpEscape($payment['customer_name'] ?: 'Walk-in Customer') ?>
                                </span>
                                <span class="rp-muted">
                                    <?= rpEscape($payment['customer_phone'] ?? '') ?>
                                </span>
                            </td>

                            <td>
                                <span class="rp-amount">
                                    <?= rpMoney($payment['amount']) ?>
                                </span>
                            </td>

                            <td>
                                <span class="rp-method">
                                    <?= $methodIcons[$paymentMethod] ?? '◈' ?>
                                    <?= rpEscape($methodLabels[$paymentMethod] ?? ucfirst($paymentMethod)) ?>
                                </span>
                            </td>

                            <td>
                                <span class="rp-reference">
                                    <?= rpEscape($payment['transaction_reference'] ?: '—') ?>
                                </span>
                            </td>

                            <td>
                                <span class="rp-status <?= rpEscape($paymentStatus) ?>">
                                    <?= rpEscape($paymentStatus) ?>
                                </span>
                            </td>

                            <td>
                                <?= rpEscape(date('d M Y', strtotime($payment['created_at']))) ?>
                                <span class="rp-muted">
                                    <?= rpEscape(date('h:i A', strtotime($payment['created_at']))) ?>
                                </span>
                            </td>

                            <td>
                                <div class="rp-actions">

                                    <?php if ($paymentStatus === 'pending' || $paymentStatus === 'failed'): ?>

                                        <form method="POST" onsubmit="return confirm('Mark this payment as paid?');">
                                            <input type="hidden" name="csrf_token" value="<?= rpEscape($csrfToken) ?>">
                                            <input type="hidden" name="action" value="update_status">
                                            <input type="hidden" name="payment_id" value="<?= (int)$payment['payment_id'] ?>">
                                            <input type="hidden" name="new_status" value="paid">

                                            <button type="submit" class="rp-action-btn">
                                                Mark Paid
                                            </button>
                                        </form>

                                    <?php endif; ?>

                                    <?php if ($paymentStatus === 'paid'): ?>

                                        <form method="POST" onsubmit="return confirm('Mark this payment as refunded? Only do this after the actual refund has been processed.');">
                                            <input type="hidden" name="csrf_token" value="<?= rpEscape($csrfToken) ?>">
                                            <input type="hidden" name="action" value="update_status">
                                            <input type="hidden" name="payment_id" value="<?= (int)$payment['payment_id'] ?>">
                                            <input type="hidden" name="new_status" value="refunded">

                                            <button type="submit" class="rp-action-btn danger">
                                                Refund
                                            </button>
                                        </form>

                                    <?php endif; ?>

                                    <?php if ($paymentStatus === 'pending'): ?>

                                        <form method="POST" onsubmit="return confirm('Mark this payment as failed?');">
                                            <input type="hidden" name="csrf_token" value="<?= rpEscape($csrfToken) ?>">
                                            <input type="hidden" name="action" value="update_status">
                                            <input type="hidden" name="payment_id" value="<?= (int)$payment['payment_id'] ?>">
                                            <input type="hidden" name="new_status" value="failed">

                                            <button type="submit" class="rp-action-btn danger">
                                                Failed
                                            </button>
                                        </form>

                                    <?php endif; ?>

                                    <?php if ($paymentStatus === 'refunded' || $paymentStatus === 'failed'): ?>
                                        <span class="rp-muted">No actions</span>
                                    <?php endif; ?>

                                </div>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>
        </div>

        <!-- PAGINATION -->

        <?php if ($totalRecords > 0): ?>

            <?php
                $queryParams = $_GET;
                unset($queryParams['page']);
                $baseQuery = http_build_query($queryParams);
                $baseUrl = 'payments.php' . ($baseQuery ? '?' . $baseQuery . '&' : '?');
            ?>

            <div class="rp-pagination">

                <div class="rp-pagination-info">
                    Showing
                    <?= number_format(min($totalRecords, $offset + 1)) ?>
                    –
                    <?= number_format(min($totalRecords, $offset + count($payments))) ?>
                    of <?= number_format($totalRecords) ?> records
                </div>

                <div class="rp-pagination-links">

                    <?php if ($page > 1): ?>
                        <a class="rp-page-link" href="<?= rpEscape($baseUrl . 'page=' . ($page - 1)) ?>">
                            ‹
                        </a>
                    <?php endif; ?>

                    <?php
                        $startPage = max(1, $page - 2);
                        $endPage = min($totalPages, $page + 2);
                    ?>

                    <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
                        <a
                            class="rp-page-link <?= $p === $page ? 'active' : '' ?>"
                            href="<?= rpEscape($baseUrl . 'page=' . $p) ?>"
                        >
                            <?= $p ?>
                        </a>
                    <?php endfor; ?>

                    <?php if ($page < $totalPages): ?>
                        <a class="rp-page-link" href="<?= rpEscape($baseUrl . 'page=' . ($page + 1)) ?>">
                            ›
                        </a>
                    <?php endif; ?>

                </div>

            </div>

        <?php endif; ?>

    </div>

</div>
</div>

<!-- =======================================================
     RECORD PAYMENT MODAL
======================================================= -->

<div class="rp-modal-backdrop" id="rpPaymentModal">

    <div class="rp-modal">

        <div class="rp-modal-head">
            <div>
                <div class="rp-eyebrow">Restaurant Collection</div>
                <h2>Record Payment</h2>
            </div>

            <button type="button" class="rp-modal-close" onclick="rpCloseModal()">
                ×
            </button>
        </div>

        <form method="POST" id="rpPaymentForm">

            <input type="hidden" name="csrf_token" value="<?= rpEscape($csrfToken) ?>">
            <input type="hidden" name="action" value="record_payment">

            <div class="rp-modal-body">

                <div class="rp-modal-field">
                    <label>Select Restaurant Order *</label>

                    <select
                        name="order_id"
                        id="rpOrderSelect"
                        required
                        onchange="rpUpdateBalance()"
                    >
                        <option value="">Choose an outstanding order</option>

                        <?php foreach ($availableOrders as $order): ?>

                            <option
                                value="<?= (int)$order['id'] ?>"
                                data-balance="<?= rpEscape(number_format((float)$order['outstanding'], 2, '.', '')) ?>"
                            >
                                <?= rpEscape($order['order_number'] ?: ('Order #' . $order['id'])) ?>
                                — <?= rpEscape($order['customer_name'] ?: 'Walk-in') ?>
                                — Balance <?= rpMoney($order['outstanding']) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="rp-balance-box">
                    <span>Outstanding Balance</span>
                    <strong id="rpOutstanding">₹0.00</strong>
                </div>

                <div class="rp-modal-grid">

                    <div class="rp-modal-field">
                        <label>Payment Amount *</label>
                        <input
                            type="number"
                            name="amount"
                            id="rpAmount"
                            min="0.01"
                            step="0.01"
                            placeholder="Enter amount"
                            required
                        >
                    </div>

                    <div class="rp-modal-field">
                        <label>Payment Method *</label>
                        <select name="payment_method" required>
                            <option value="cash">Cash</option>
                            <option value="upi">UPI</option>
                            <option value="card">Card</option>
                            <option value="room_charge">Room Charge</option>
                            <option value="other">Other</option>
                        </select>
                    </div>

                    <div class="rp-modal-field">
                        <label>Payment Status *</label>
                        <select name="payment_status" required>
                            <option value="paid">Paid / Received</option>
                            <option value="pending">Pending</option>
                            <option value="failed">Failed</option>
                        </select>
                    </div>

                    <div class="rp-modal-field">
                        <label>Transaction Reference</label>
                        <input
                            type="text"
                            name="transaction_reference"
                            maxlength="255"
                            placeholder="UPI ID / transaction ID"
                        >
                    </div>

                </div>

                <div style="font-size:11px;color:#85849a;line-height:1.6;">
                    Only payments marked as Paid will reduce the outstanding order balance.
                    For UPI and card payments, enter the transaction reference where available.
                </div>

            </div>

            <div class="rp-modal-footer">
                <button type="button" class="rp-secondary-btn" onclick="rpCloseModal()">
                    Cancel
                </button>

                <button type="submit" class="rp-primary-btn">
                    Save Payment
                </button>
            </div>

        </form>

    </div>

</div>

<script>
function rpOpenModal() {
    document.getElementById('rpPaymentModal').classList.add('show');
    document.body.style.overflow = 'hidden';
}

function rpCloseModal() {
    document.getElementById('rpPaymentModal').classList.remove('show');
    document.body.style.overflow = '';
}

function rpUpdateBalance() {
    const select = document.getElementById('rpOrderSelect');
    const amount = document.getElementById('rpAmount');
    const output = document.getElementById('rpOutstanding');

    const option = select.options[select.selectedIndex];

    if (!option || !option.value) {
        output.textContent = '₹0.00';
        amount.removeAttribute('max');
        return;
    }

    const balance = parseFloat(option.dataset.balance || '0');

    output.textContent = '₹' + balance.toLocaleString('en-IN', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });

    amount.max = balance.toFixed(2);
}

document.getElementById('rpPaymentForm').addEventListener('submit', function(event) {
    const select = document.getElementById('rpOrderSelect');
    const amountInput = document.getElementById('rpAmount');

    if (!select.value) {
        event.preventDefault();
        alert('Please select a restaurant order.');
        return;
    }

    const option = select.options[select.selectedIndex];
    const balance = parseFloat(option.dataset.balance || '0');
    const amount = parseFloat(amountInput.value || '0');

    const status = this.querySelector('[name="payment_status"]').value;

    if (amount <= 0) {
        event.preventDefault();
        alert('Enter a valid payment amount.');
        return;
    }

    if (status === 'paid' && amount > balance + 0.001) {
        event.preventDefault();
        alert('Payment amount cannot exceed the outstanding balance.');
        return;
    }

    if (!confirm('Are you sure you want to save this payment record?')) {
        event.preventDefault();
    }
});

document.getElementById('rpPaymentModal').addEventListener('click', function(event) {
    if (event.target === this) {
        rpCloseModal();
    }
});

document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        rpCloseModal();
    }
});
</script>

<?php
require_once __DIR__ . '/../../admin/includes/footer.php';
?>