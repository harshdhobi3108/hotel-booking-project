<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HOTEL LUX - RESTAURANT PAYMENTS MANAGEMENT
|--------------------------------------------------------------------------
| File: restaurant/admin/payments.php
|
| Features:
| - Cash / Card / Room Charge / Other manual payments
| - Razorpay single-use UPI QR generation
| - Direct QR generation from outstanding orders
| - Active QR display and Test Payment simulator
| - Exact outstanding balance collection
| - Webhook-controlled real UPI payment confirmation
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
require_once __DIR__ . '/../includes/razorpay_qr.php';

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

function rpGetOrderPaymentStatus(mysqli $conn, int $orderId): void
{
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

function rpTestPaymentUrl(int $qrRowId): string
{
    return 'simulate_qr_payment.php?qr_row_id=' . $qrRowId;
}

/* =========================================================
   RAZORPAY TEST MODE CHECK
========================================================= */

$razorpayKeyId = rpqEnv('RAZORPAY_KEY_ID');
$isRazorpayTestMode = str_starts_with($razorpayKeyId, 'rzp_test_');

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
        | CREATE RAZORPAY UPI QR
        |--------------------------------------------------------------------------
        */

        if ($action === 'create_qr') {
            $orderId = (int)($_POST['order_id'] ?? 0);

            if ($orderId <= 0) {
                throw new RuntimeException('Please select a valid restaurant order.');
            }

            $qr = rpqCreateForOrder(
                $conn,
                $orderId,
                rpGetAdminId()
            );

            if (!is_array($qr) || empty($qr['qr_row_id'])) {
                throw new RuntimeException(
                    'QR generation did not return a valid local QR record.'
                );
            }

            $_SESSION['restaurant_payment_qr_display'] = [
                'qr_row_id' => (int)$qr['qr_row_id'],
                'order_id' => $orderId
            ];

            rpFlash(
                'success',
                'UPI QR generated successfully. Ask the customer to scan and pay before it expires.'
            );

            rpRedirect();
        }

        /*
        |--------------------------------------------------------------------------
        | RECORD MANUAL PAYMENT
        |--------------------------------------------------------------------------
        | UPI is intentionally excluded.
        | UPI must use Razorpay QR.
        |--------------------------------------------------------------------------
        */

        if ($action === 'record_payment') {
            $orderId = (int)($_POST['order_id'] ?? 0);
            $amount = round((float)($_POST['amount'] ?? 0), 2);

            $method = (string)($_POST['payment_method'] ?? '');
            $status = (string)($_POST['payment_status'] ?? 'paid');

            $reference = trim(
                (string)($_POST['transaction_reference'] ?? '')
            );

            $allowedMethods = [
                'cash',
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
                throw new RuntimeException(
                    'Payment amount must be greater than zero.'
                );
            }

            if (!in_array($method, $allowedMethods, true)) {
                throw new RuntimeException(
                    'Invalid payment method. UPI payments must use Generate UPI QR.'
                );
            }

            if (!in_array($status, $allowedStatuses, true)) {
                throw new RuntimeException('Invalid payment status.');
            }

            if (strlen($reference) > 150) {
                throw new RuntimeException(
                    'Transaction reference cannot exceed 150 characters.'
                );
            }

            $conn->begin_transaction();

            $stmt = $conn->prepare("
                SELECT id, total_amount, order_status
                FROM restaurant_orders
                WHERE id = ?
                FOR UPDATE
            ");

            $stmt->bind_param('i', $orderId);
            $stmt->execute();

            $order = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$order) {
                throw new RuntimeException(
                    'Selected restaurant order does not exist.'
                );
            }

            if ($order['order_status'] === 'cancelled') {
                throw new RuntimeException(
                    'Payment cannot be recorded for a cancelled order.'
                );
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
            $outstanding = max(
                0,
                round($orderTotal - $alreadyPaid, 2)
            );

            if ($outstanding <= 0) {
                throw new RuntimeException(
                    'This order has no outstanding balance.'
                );
            }

            if ($amount > $outstanding + 0.001) {
                throw new RuntimeException(
                    'Payment amount cannot exceed the outstanding balance of ' .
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

            rpFlash('success', 'Payment record created successfully.');
            rpRedirect();
        }

        /*
        |--------------------------------------------------------------------------
        | UPDATE MANUAL PAYMENT STATUS
        |--------------------------------------------------------------------------
        | UPI and QR payments cannot be manually updated.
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
                SELECT
                    p.id,
                    p.restaurant_order_id,
                    p.amount,
                    p.payment_status,
                    p.payment_method,
                    q.id AS qr_row_id

                FROM restaurant_payments p

                LEFT JOIN restaurant_payment_qr q
                    ON q.restaurant_payment_id = p.id

                WHERE p.id = ?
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
            $method = (string)$payment['payment_method'];

            if ($method === 'upi' || !empty($payment['qr_row_id'])) {
                throw new RuntimeException(
                    'UPI/QR payment status is controlled by Razorpay webhook and cannot be changed manually.'
                );
            }

            if ($oldStatus === 'refunded') {
                throw new RuntimeException(
                    'A refunded payment cannot be changed.'
                );
            }

            if ($oldStatus === $newStatus) {
                throw new RuntimeException(
                    'Payment already has this status.'
                );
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
                throw new RuntimeException(
                    'Related restaurant order not found.'
                );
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
                    round((float)$order['total_amount'] - $alreadyPaid, 2)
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
                $message .=
                    ' Ensure the actual refund has been processed separately.';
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

        error_log('Restaurant payment admin error: ' . $e->getMessage());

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

        COALESCE(
            SUM(CASE WHEN p.payment_status = 'paid'
                THEN p.amount ELSE 0 END), 0
        ) AS paid_amount,

        COALESCE(
            SUM(CASE WHEN p.payment_status = 'pending'
                THEN p.amount ELSE 0 END), 0
        ) AS pending_amount,

        COALESCE(
            SUM(CASE WHEN p.payment_status = 'refunded'
                THEN p.amount ELSE 0 END), 0
        ) AS refunded_amount,

        COALESCE(
            SUM(CASE WHEN p.payment_status = 'failed'
                THEN p.amount ELSE 0 END), 0
        ) AS failed_amount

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

        q.id AS qr_row_id,
        q.qr_code_id,
        q.status AS qr_status,
        q.expires_at AS qr_expires_at,
        q.image_url AS qr_image_url,

        o.order_number,
        o.customer_name,
        o.customer_phone,
        o.total_amount,
        o.payment_status AS order_payment_status,

        t.table_number

    FROM restaurant_payments p

    INNER JOIN restaurant_orders o
        ON o.id = p.restaurant_order_id

    LEFT JOIN restaurant_payment_qr q
        ON q.restaurant_payment_id = p.id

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
   ORDERS AVAILABLE FOR PAYMENT + ACTIVE QR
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
        ), 0) AS paid_amount,

        q.id AS active_qr_row_id,
        q.qr_code_id AS active_qr_code_id,
        q.image_url AS active_qr_image_url,
        q.status AS active_qr_status,
        q.expires_at AS active_qr_expires_at

    FROM restaurant_orders o

    LEFT JOIN restaurant_payment_qr q
        ON q.id = (
            SELECT q2.id
            FROM restaurant_payment_qr q2
            WHERE q2.restaurant_order_id = o.id
              AND q2.status IN ('active', 'creating')
              AND q2.expires_at > NOW()
            ORDER BY q2.id DESC
            LIMIT 1
        )

    WHERE o.payment_status IN ('unpaid', 'partially_paid')
      AND o.order_status != 'cancelled'

    ORDER BY o.created_at DESC
");

$availableOrders = [];

if ($ordersResult) {
    while ($row = $ordersResult->fetch_assoc()) {
        $row['outstanding'] = max(
            0,
            round(
                (float)$row['total_amount'] - (float)$row['paid_amount'],
                2
            )
        );

        if ($row['outstanding'] > 0) {
            $availableOrders[] = $row;
        }
    }
}

/* =========================================================
   QR DISPLAY
========================================================= */

$qrDisplay = null;

$qrRowId = 0;

if (!empty($_GET['show_qr'])) {
    $qrRowId = (int)$_GET['show_qr'];
} elseif (!empty($_SESSION['restaurant_payment_qr_display'])) {
    $qrSession = $_SESSION['restaurant_payment_qr_display'];

    unset($_SESSION['restaurant_payment_qr_display']);

    $qrRowId = (int)($qrSession['qr_row_id'] ?? 0);
}

if ($qrRowId > 0) {
    $stmt = $conn->prepare("
        SELECT
            q.id,
            q.restaurant_order_id,
            q.qr_code_id,
            q.image_url,
            q.expected_amount_paise,
            q.status,
            q.expires_at,

            p.payment_status,

            o.order_number,
            o.customer_name

        FROM restaurant_payment_qr q

        INNER JOIN restaurant_orders o
            ON o.id = q.restaurant_order_id

        INNER JOIN restaurant_payments p
            ON p.id = q.restaurant_payment_id

        WHERE q.id = ?
        LIMIT 1
    ");

    $stmt->bind_param('i', $qrRowId);
    $stmt->execute();

    $qrDisplay = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();

    if ($qrDisplay) {
        $qrDisplay['amount_rupees'] =
            ((int)$qrDisplay['expected_amount_paise']) / 100;

        $qrImageUrl = (string)($qrDisplay['image_url'] ?? '');
        $qrImageParts = $qrImageUrl !== ''
            ? parse_url($qrImageUrl)
            : false;

        if (
            !$qrImageParts ||
            strtolower((string)($qrImageParts['scheme'] ?? '')) !== 'https'
        ) {
            $qrDisplay['image_url'] = '';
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

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">

<style>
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

.rp-status.paid,
.rp-status.active {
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

.rp-status.refunded,
.rp-status.expired,
.rp-status.closed {
    color: #77758e;
    background: #f0eff5;
}

.rp-status.review {
    color: #bd7a21;
    background: #fff5e6;
}

.rp-status.creating {
    color: #6957c8;
    background: #f0edff;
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
    flex-wrap: wrap;
}

.rp-action-btn {
    border: 1px solid #e7e5ef;
    background: white;
    color: #65627b;
    border-radius: 6px;
    padding: 7px 10px;
    font-size: 10px;
    font-weight: 800;
    cursor: pointer;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    white-space: nowrap;
}

.rp-action-btn:hover {
    border-color: var(--rp-primary);
    color: var(--rp-primary);
}

.rp-action-btn.primary {
    background: var(--rp-primary);
    border-color: var(--rp-primary);
    color: white;
}

.rp-action-btn.primary:hover {
    background: var(--rp-primary-dark);
    color: white;
}

.rp-action-btn.test {
    background: #fff7e9;
    border-color: #f1d6a8;
    color: #986019;
}

.rp-action-btn.test:hover {
    background: #ffefd2;
    color: #81500e;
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

/* QR DISPLAY */

.rp-qr-panel {
    padding: 22px;
}

.rp-qr-layout {
    display: flex;
    align-items: center;
    gap: 28px;
    flex-wrap: wrap;
}

.rp-qr-image {
    width: 220px;
    max-width: 100%;
    padding: 12px;
    border: 1px solid var(--rp-border);
    border-radius: 12px;
    background: white;
}

.rp-qr-image img {
    display: block;
    width: 100%;
    height: auto;
}

.rp-qr-amount {
    font-size: 30px;
    font-weight: 800;
    color: var(--rp-primary-dark);
    margin: 7px 0 15px;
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
    flex-wrap: wrap;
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

.rp-qr-note {
    font-size: 11px;
    color: #85849a;
    line-height: 1.6;
    margin-top: 10px;
}

.rp-hidden {
    display: none !important;
}

.rp-order-balance {
    color: var(--rp-primary-dark);
    font-weight: 800;
    white-space: nowrap;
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

    .rp-modal-footer {
        flex-wrap: wrap;
    }
}

/* =========================================================
   PREMIUM WORKFLOW + RESPONSIVE TABLE LAYER
========================================================= */
.rp-page {
    background:
        radial-gradient(circle at 92% 0%, rgba(105,87,200,.075), transparent 27rem),
        #f6f6fb;
}
.rp-container { max-width: 1680px; }
.rp-heading { align-items:center; }
.rp-heading h1 { letter-spacing:-.7px; }
.rp-primary-btn { box-shadow:0 7px 18px rgba(105,87,200,.18); }
.rp-stat { box-shadow:0 3px 12px rgba(31,27,65,.025); transition:transform .18s ease, box-shadow .18s ease; }
.rp-stat:hover { transform:translateY(-2px); box-shadow:0 9px 24px rgba(31,27,65,.07); }
.rp-stat-value { font-variant-numeric:tabular-nums; overflow-wrap:anywhere; }
.rp-panel { box-shadow:0 4px 18px rgba(31,27,65,.035); }
.rp-panel-head { background:linear-gradient(180deg,#fff,#fdfcff); }
.rp-table th { position:sticky; top:0; z-index:1; }
.rp-table td { line-height:1.45; }
.rp-order-balance { display:inline-flex; padding:6px 9px; border-radius:7px; background:#f0edff; }
.rp-status { letter-spacing:.1px; }
.rp-actions { min-width:130px; }
.rp-action-btn { min-height:31px; transition:all .16s ease; }
.rp-action-btn:focus-visible,.rp-primary-btn:focus-visible,.rp-filter-btn:focus-visible {
    outline:3px solid rgba(105,87,200,.25); outline-offset:2px;
}
.rp-filters { grid-template-columns:minmax(220px,1.65fr) repeat(4,minmax(130px,1fr)) auto auto; }
.rp-filter-btn:hover { background:var(--rp-primary-dark); }
.rp-reset-btn:hover { border-color:#c9c2ef; color:var(--rp-primary); }
.rp-input,.rp-select { min-width:0; }
.rp-modal { border:1px solid rgba(255,255,255,.7); }
.rp-modal-head { position:sticky; top:0; z-index:2; background:#fff; }
.rp-modal-footer { position:sticky; bottom:0; z-index:2; background:#fff; border-top:1px solid var(--rp-border); }
.rp-modal-field select,.rp-modal-field input { max-width:100%; }
.rp-balance-box { display:flex; align-items:center; justify-content:space-between; gap:12px; }
.rp-balance-box strong { margin:0; font-variant-numeric:tabular-nums; }
.rp-qr-layout { align-items:flex-start; }
.rp-qr-image { box-shadow:0 8px 24px rgba(31,27,65,.06); }
.rp-qr-image img { image-rendering:auto; }
.rp-pagination-links { flex-wrap:wrap; }
.rp-empty { min-height:170px; display:flex; flex-direction:column; align-items:center; justify-content:center; }

@media (max-width: 1100px) {
    .rp-filters { grid-template-columns:repeat(3,minmax(0,1fr)); }
    .rp-filters .rp-field:first-child { grid-column:span 2; }
}
@media (max-width: 760px) {
    .rp-page { padding:14px 12px 24px; }
    .rp-heading { align-items:stretch; gap:15px; }
    .rp-heading .rp-primary-btn { width:100%; }
    .rp-stats { gap:9px; }
    .rp-stat { min-width:0; padding:13px 12px; border-radius:11px; }
    .rp-stat-label { font-size:9px; letter-spacing:.35px; line-height:1.35; }
    .rp-stat-value { font-size:clamp(16px,4.3vw,21px); margin-top:10px; }
    .rp-stat-foot { font-size:9px; line-height:1.4; }
    .rp-stat-icon { width:29px; height:29px; flex:0 0 29px; }
    .rp-panel { border-radius:11px; }
    .rp-panel-head { align-items:flex-start; }
    .rp-filters { grid-template-columns:repeat(2,minmax(0,1fr)); padding:13px; gap:11px; }
    .rp-filters .rp-field:first-child { grid-column:1/-1; }
    .rp-filters .rp-filter-btn,.rp-filters .rp-reset-btn { width:100%; }
    .rp-field label { font-size:9px; }
    .rp-input,.rp-select { height:42px; font-size:12px; }
    .rp-table-wrap { overflow:visible; padding:0 11px 11px; }
    .rp-table.rp-outstanding-table,
    .rp-table.rp-history-table {
        display:block; width:100%; min-width:0 !important; border-collapse:separate; border-spacing:0;
    }
    .rp-table.rp-outstanding-table thead,
    .rp-table.rp-history-table thead { display:none; }
    .rp-table.rp-outstanding-table tbody,
    .rp-table.rp-history-table tbody { display:grid; gap:11px; }
    .rp-table.rp-outstanding-table tbody tr,
    .rp-table.rp-history-table tbody tr {
        display:grid; grid-template-columns:repeat(2,minmax(0,1fr));
        gap:0 12px; padding:8px 12px; border:1px solid #ebe9f3;
        border-radius:11px; background:#fff; box-shadow:0 3px 10px rgba(31,27,65,.035);
    }
    .rp-table.rp-outstanding-table tbody tr:hover,
    .rp-table.rp-history-table tbody tr:hover { background:#fff; }
    .rp-table.rp-outstanding-table td,
    .rp-table.rp-history-table td {
        display:flex; flex-direction:column; align-items:flex-start; justify-content:center;
        min-width:0; padding:10px 2px; border-bottom:1px solid #f0eff5;
        overflow-wrap:anywhere; font-size:12px;
    }
    .rp-table.rp-outstanding-table td::before,
    .rp-table.rp-history-table td::before {
        content:attr(data-mobile-label); display:block; margin-bottom:5px;
        color:#89879c; font-size:9px; font-weight:800; text-transform:uppercase;
        letter-spacing:.55px;
    }
    /* Labels are supplied by column position so the database/business markup stays untouched. */
    .rp-outstanding-table td:nth-child(1)::before { content:"Order"; }
    .rp-outstanding-table td:nth-child(2)::before { content:"Customer"; }
    .rp-outstanding-table td:nth-child(3)::before { content:"Order total"; }
    .rp-outstanding-table td:nth-child(4)::before { content:"Already paid"; }
    .rp-outstanding-table td:nth-child(5)::before { content:"Balance due"; }
    .rp-outstanding-table td:nth-child(6)::before { content:"QR status"; }
    .rp-outstanding-table td:nth-child(7)::before { content:"Next action"; }
    .rp-history-table td:nth-child(1)::before { content:"Payment ID"; }
    .rp-history-table td:nth-child(2)::before { content:"Restaurant order"; }
    .rp-history-table td:nth-child(3)::before { content:"Customer"; }
    .rp-history-table td:nth-child(4)::before { content:"Amount"; }
    .rp-history-table td:nth-child(5)::before { content:"Method"; }
    .rp-history-table td:nth-child(6)::before { content:"Reference"; }
    .rp-history-table td:nth-child(7)::before { content:"Payment status"; }
    .rp-history-table td:nth-child(8)::before { content:"Date & time"; }
    .rp-history-table td:nth-child(9)::before { content:"Available actions"; }
    .rp-table.rp-outstanding-table td:last-child,
    .rp-table.rp-history-table td:last-child { grid-column:1/-1; border-bottom:0; }
    .rp-table.rp-outstanding-table td:nth-last-child(2),
    .rp-table.rp-history-table td:nth-last-child(2) { border-bottom:1px solid #f0eff5; }
    .rp-table.rp-history-table td:nth-child(6),
    .rp-table.rp-history-table td:nth-child(8) { grid-column:1/-1; }
    .rp-table.rp-history-table td:nth-child(9) { padding-top:11px; }
    .rp-table.rp-history-table .rp-actions { width:100%; min-width:0; }
    .rp-table.rp-history-table .rp-actions form { display:inline-flex; }
    .rp-table.rp-outstanding-table td[colspan],
    .rp-table.rp-history-table td[colspan] { grid-column:1/-1; border:0; }
    .rp-table.rp-outstanding-table td[colspan]::before,
    .rp-table.rp-history-table td[colspan]::before { display:none; }
    .rp-table.rp-outstanding-table tbody tr:has(td[colspan]),
    .rp-table.rp-history-table tbody tr:has(td[colspan]) { display:block; padding:0; }
    .rp-empty { min-height:145px; padding:25px 12px; }
    .rp-actions { gap:7px; }
    .rp-action-btn { min-height:35px; padding:8px 10px; }
    .rp-pagination { padding:13px; }
    .rp-pagination-links { width:100%; }
    .rp-qr-panel { padding:15px; }
    .rp-qr-layout { gap:16px; }
    .rp-qr-image { width:min(220px,100%); }
    .rp-qr-amount { font-size:26px; }
    .rp-modal-backdrop { padding:0; align-items:flex-end; }
    .rp-modal { max-width:none; max-height:94dvh; border-radius:16px 16px 0 0; }
    .rp-modal-head { padding:16px; }
    .rp-modal-body { padding:16px; }
    .rp-modal-footer { padding:13px 16px calc(13px + env(safe-area-inset-bottom)); }
    .rp-modal-footer > button { flex:1 1 auto; }
    .rp-balance-box { align-items:flex-start; flex-direction:column; gap:5px; }
    .rp-balance-box strong { font-size:20px; }
}
@media (max-width: 390px) {
    .rp-stats { grid-template-columns:1fr 1fr; }
    .rp-filters { grid-template-columns:1fr; }
    .rp-filters .rp-field:first-child { grid-column:auto; }
    .rp-table.rp-outstanding-table tbody tr,
    .rp-table.rp-history-table tbody tr { grid-template-columns:1fr 1fr; gap:0 9px; padding:7px 10px; }
    .rp-history-table td:nth-child(6),.rp-history-table td:nth-child(8) { grid-column:1/-1; }
}


/* =========================================================
   CUSTOM SELECTS — BODY-PORTALLED, VIEWPORT AWARE
========================================================= */
.rp-native-select-hidden {
    position: absolute !important;
    width: 1px !important;
    height: 1px !important;
    margin: -1px !important;
    padding: 0 !important;
    overflow: hidden !important;
    clip: rect(0, 0, 0, 0) !important;
    white-space: nowrap !important;
    border: 0 !important;
    opacity: 0 !important;
    pointer-events: none !important;
}
.rp-custom-select { position: relative; width: 100%; min-width: 0; }
.rp-custom-select-trigger {
    width: 100%; min-height: 39px; display: flex; align-items: center;
    justify-content: space-between; gap: 10px; padding: 0 11px;
    border: 1px solid #e4e2ec; border-radius: 7px; background: #fff;
    color: var(--rp-ink); font: inherit; font-size: 12px; text-align: left;
    cursor: pointer; transition: border-color .2s, box-shadow .2s;
}
.rp-custom-select-trigger:hover { border-color: #cfc7f5; }
.rp-custom-select.is-open .rp-custom-select-trigger,
.rp-custom-select-trigger:focus-visible {
    outline: none; border-color: var(--rp-primary);
    box-shadow: 0 0 0 3px rgba(105,87,200,.10);
}
.rp-custom-select-trigger-text { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.rp-custom-select-trigger > i { flex: 0 0 auto; color: #9290a5; font-size: 10px; transition: transform .18s; }
.rp-custom-select.is-open .rp-custom-select-trigger > i { transform: rotate(180deg); }
.rp-custom-select-menu {
    position: fixed; z-index: 1000005; display: none; overflow-y: auto;
    overscroll-behavior: contain; padding: 5px; border: 1px solid #e8e5f1;
    border-radius: 9px; background: #fff; box-shadow: 0 12px 32px rgba(35,30,70,.18);
    max-height: min(260px, calc(100dvh - 20px));
}
.rp-custom-select-menu.is-visible { display: block; }
.rp-custom-select-option {
    width: 100%; min-height: 37px; display: flex; align-items: center;
    justify-content: space-between; gap: 10px; padding: 8px 10px;
    border: 0; border-radius: 6px; background: transparent; color: #596477;
    font: inherit; font-size: 11px; text-align: left; cursor: pointer;
}
.rp-custom-select-option:hover, .rp-custom-select-option.is-highlighted { background: #f5f3ff; color: #5e4db8; }
.rp-custom-select-option.is-selected { background: #f0edff; color: #5d4bb9; font-weight: 750; }
.rp-custom-select-option i { color: var(--rp-primary); font-size: 10px; }
.rp-custom-select-menu::-webkit-scrollbar { width: 5px; }
.rp-custom-select-menu::-webkit-scrollbar-thumb { background: #d8d3e9; border-radius: 10px; }
.rp-modal-field .rp-custom-select-trigger { min-height: 43px; }

/* FLATPICKR — SAME PURPLE SYSTEM, MOBILE VIEWPORT SAFE */
.rp-date-input { cursor: pointer; background: #fff !important; padding-right: 34px !important; }
.flatpickr-calendar {
    z-index: 1000010 !important; width: 307px; max-width: calc(100vw - 20px);
    box-sizing: border-box; font-family: inherit; border: 1px solid #e9e5f2 !important;
    border-radius: 12px !important; box-shadow: 0 14px 38px rgba(35,30,70,.18) !important;
    overflow: hidden;
}
.flatpickr-calendar.open { z-index: 1000010 !important; }
.flatpickr-months { padding-top: 5px; }
.flatpickr-current-month { font-size: 14px !important; font-weight: 750 !important; }
.flatpickr-weekdays, span.flatpickr-weekday { background: #f8f7fc !important; }
span.flatpickr-weekday { color: #7d8495 !important; font-size: 10px !important; font-weight: 750 !important; }
.flatpickr-day.selected, .flatpickr-day.startRange, .flatpickr-day.endRange,
.flatpickr-day.selected:hover, .flatpickr-day.startRange:hover, .flatpickr-day.endRange:hover {
    background: #6957c8 !important; border-color: #6957c8 !important;
}
.flatpickr-day.today { border-color: #a99de5 !important; }
.flatpickr-day:hover { background: #f0edff !important; border-color: #f0edff !important; }
.flatpickr-calendar.arrowTop:before, .flatpickr-calendar.arrowTop:after,
.flatpickr-calendar.arrowBottom:before, .flatpickr-calendar.arrowBottom:after { display: none; }
@media (max-width: 650px) {
    .rp-custom-select-trigger { min-height: 44px; }
    .rp-modal-field .rp-custom-select-trigger { min-height: 45px; }
    .flatpickr-calendar { width: min(307px, calc(100vw - 20px)) !important; max-width: calc(100vw - 20px) !important; }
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

    <!-- ACTIVE / RECENT QR DISPLAY -->

    <?php if ($qrDisplay): ?>

        <?php
            $displayQrIsActive =
                $qrDisplay['status'] === 'active' &&
                strtotime((string)$qrDisplay['expires_at']) > time() &&
                $qrDisplay['payment_status'] === 'pending';
        ?>

        <div class="rp-panel rp-qr-panel">

            <div class="rp-panel-head" style="padding:0 0 17px;">
                <div>
                    <h2 class="rp-panel-title">Razorpay UPI QR</h2>

                    <div class="rp-panel-subtitle">
                        <?= rpEscape(
                            $qrDisplay['order_number'] ?:
                            ('Order #' . $qrDisplay['restaurant_order_id'])
                        ) ?>
                        · <?= rpEscape(
                            $qrDisplay['customer_name'] ?: 'Walk-in Customer'
                        ) ?>
                    </div>
                </div>

                <span class="rp-status <?= rpEscape($qrDisplay['status']) ?>">
                    <?= rpEscape(
                        ucwords(str_replace('_', ' ', $qrDisplay['status']))
                    ) ?>
                </span>
            </div>

            <div class="rp-qr-layout">

                <?php if (
                    $qrDisplay['image_url'] !== '' &&
                    $displayQrIsActive
                ): ?>

                    <div class="rp-qr-image">
                        <img
                            src="<?= rpEscape($qrDisplay['image_url']) ?>"
                            alt="Razorpay UPI QR Code"
                        >
                    </div>

                <?php else: ?>

                    <div style="padding:20px;border:1px solid #f5d3d7;background:#fff0f1;border-radius:10px;color:#b53645;">
                        QR image is unavailable or this QR is no longer active.
                        Check the transaction history before generating another QR.
                    </div>

                <?php endif; ?>

                <div style="min-width:220px;">

                    <div class="rp-stat-label">Exact amount to collect</div>

                    <div class="rp-qr-amount">
                        <?= rpMoney($qrDisplay['amount_rupees']) ?>
                    </div>

                    <div style="font-size:12px;color:#85849a;line-height:1.9;">
                        <strong>QR ID:</strong>
                        <?= rpEscape($qrDisplay['qr_code_id'] ?: '—') ?><br>

                        <strong>Expires:</strong>
                        <?= rpEscape(date(
                            'd M Y, h:i A',
                            strtotime($qrDisplay['expires_at'])
                        )) ?><br>

                        <strong>Status:</strong>
                        <?= rpEscape(
                            ucwords(str_replace('_', ' ', $qrDisplay['status']))
                        ) ?>
                    </div>

                    <?php if ($displayQrIsActive && $isRazorpayTestMode): ?>
                        <div style="margin-top:16px;">
                            <a
                                href="<?= rpEscape(
                                    rpTestPaymentUrl((int)$qrDisplay['id'])
                                ) ?>"
                                class="rp-action-btn test"
                                onclick="return confirm('Open the local Test Payment simulator for this active QR?');"
                            >
                                Test Payment
                            </a>
                        </div>
                    <?php endif; ?>

                    <p class="rp-qr-note">
                        Real payments are confirmed only after Razorpay verifies
                        the transaction through the configured webhook.
                        Never mark a QR payment as paid manually.
                    </p>

                </div>
            </div>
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

    <!-- OUTSTANDING ORDERS / DIRECT QR GENERATION -->

    <div class="rp-panel">

        <div class="rp-panel-head">
            <div>
                <h2 class="rp-panel-title">Outstanding Restaurant Orders</h2>
                <div class="rp-panel-subtitle">
                    Collect the remaining balance or generate a single-use Razorpay UPI QR.
                </div>
            </div>
        </div>

        <div class="rp-table-wrap">
            <table class="rp-table rp-outstanding-table" style="min-width:850px;">

                <thead>
                    <tr>
                        <th>Order</th>
                        <th>Customer</th>
                        <th>Order Total</th>
                        <th>Paid</th>
                        <th>Outstanding</th>
                        <th>QR Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (!$availableOrders): ?>

                    <tr>
                        <td colspan="7">
                            <div class="rp-empty">
                                <div class="rp-empty-icon">✓</div>
                                <h3>No outstanding orders</h3>
                                <p>All restaurant orders are fully paid or there are no active orders.</p>
                            </div>
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($availableOrders as $order): ?>

                        <?php
                            $hasActiveQr = !empty($order['active_qr_row_id']);

                            $activeQrId = (int)($order['active_qr_row_id'] ?? 0);

                            $activeQrImage = (string)($order['active_qr_image_url'] ?? '');
                            $activeQrParts = $activeQrImage !== ''
                                ? parse_url($activeQrImage)
                                : false;

                            if (
                                !$activeQrParts ||
                                strtolower((string)($activeQrParts['scheme'] ?? '')) !== 'https'
                            ) {
                                $activeQrImage = '';
                            }
                        ?>

                        <tr>

                            <td>
                                <span class="rp-order-number">
                                    <?= rpEscape(
                                        $order['order_number'] ?:
                                        ('Order #' . $order['id'])
                                    ) ?>
                                </span>

                                <span class="rp-muted">
                                    Order #<?= (int)$order['id'] ?>
                                </span>
                            </td>

                            <td>
                                <span class="rp-customer">
                                    <?= rpEscape(
                                        $order['customer_name'] ?: 'Walk-in Customer'
                                    ) ?>
                                </span>
                            </td>

                            <td>
                                <?= rpMoney($order['total_amount']) ?>
                            </td>

                            <td>
                                <?= rpMoney($order['paid_amount']) ?>
                            </td>

                            <td>
                                <span class="rp-order-balance">
                                    <?= rpMoney($order['outstanding']) ?>
                                </span>
                            </td>

                            <td>
                                <?php if ($hasActiveQr): ?>
                                    <span class="rp-status active">Active QR</span>
                                    <span class="rp-muted">
                                        Expires
                                        <?= rpEscape(date(
                                            'h:i A',
                                            strtotime($order['active_qr_expires_at'])
                                        )) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="rp-muted">No active QR</span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <div class="rp-actions">

                                    <?php if ($hasActiveQr): ?>

                                        <a
                                            href="payments.php?show_qr=<?= $activeQrId ?>"
                                            class="rp-action-btn"
                                        >
                                            View QR
                                        </a>

                                        <?php if ($isRazorpayTestMode): ?>
                                            <a
                                                href="<?= rpEscape(
                                                    rpTestPaymentUrl($activeQrId)
                                                ) ?>"
                                                class="rp-action-btn test"
                                                onclick="return confirm('Open the local Test Payment simulator for this active QR?');"
                                            >
                                                Test Payment
                                            </a>
                                        <?php endif; ?>

                                    <?php else: ?>

                                        <form method="POST" onsubmit="return confirm('Generate a single-use Razorpay UPI QR for the exact outstanding balance of this order?');">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= rpEscape($csrfToken) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="create_qr"
                                            >

                                            <input
                                                type="hidden"
                                                name="order_id"
                                                value="<?= (int)$order['id'] ?>"
                                            >

                                            <button
                                                type="submit"
                                                class="rp-action-btn primary"
                                            >
                                                Generate UPI QR
                                            </button>

                                        </form>

                                    <?php endif; ?>

                                </div>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>
            </table>
        </div>
    </div>

    <!-- PAYMENT HISTORY -->

    <div class="rp-panel">

        <div class="rp-panel-head">
            <div>
                <h2 class="rp-panel-title">Payment Transactions</h2>

                <div class="rp-panel-subtitle">
                    <?= number_format($totalRecords) ?> matching payment records
                    · UPI/QR confirmations are controlled by Razorpay webhook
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
                        <option
                            value="<?= rpEscape($status) ?>"
                            <?= $statusFilter === $status ? 'selected' : '' ?>
                        >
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
                        <option
                            value="<?= rpEscape($method) ?>"
                            <?= $methodFilter === $method ? 'selected' : '' ?>
                        >
                            <?= ucwords(str_replace('_', ' ', $method)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="rp-field">
                <label>From Date</label>

                <input
                    type="text"
                    name="date_from"
                    class="rp-input rp-date-input"
                    inputmode="none"
                    autocomplete="off"
                    value="<?= rpEscape($dateFrom) ?>"
                >
            </div>

            <div class="rp-field">
                <label>To Date</label>

                <input
                    type="text"
                    name="date_to"
                    class="rp-input rp-date-input"
                    inputmode="none"
                    autocomplete="off"
                    value="<?= rpEscape($dateTo) ?>"
                >
            </div>

            <button type="submit" class="rp-filter-btn">Apply</button>

            <a href="payments.php" class="rp-reset-btn">Reset</a>

        </form>

        <!-- TABLE -->

        <div class="rp-table-wrap">

            <table class="rp-table rp-history-table">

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

                            $isQrPayment = !empty($payment['qr_row_id']);
                            $isUpiPayment = $paymentMethod === 'upi';
                            $isGatewayPayment = $isQrPayment || $isUpiPayment;

                            $paymentQrIsActive =
                                $isQrPayment &&
                                $payment['qr_status'] === 'active' &&
                                !empty($payment['qr_expires_at']) &&
                                strtotime((string)$payment['qr_expires_at']) > time() &&
                                $paymentStatus === 'pending';

                            $paymentQrId = (int)($payment['qr_row_id'] ?? 0);
                        ?>

                        <tr>

                            <td>
                                <span class="rp-payment-id">
                                    #PAY-<?= str_pad(
                                        (string)$payment['payment_id'],
                                        5,
                                        '0',
                                        STR_PAD_LEFT
                                    ) ?>
                                </span>
                            </td>

                            <td>
                                <span class="rp-order-number">
                                    <?= rpEscape(
                                        $payment['order_number'] ?:
                                        ('Order #' . $payment['restaurant_order_id'])
                                    ) ?>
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
                                    <?= rpEscape(
                                        $payment['customer_name'] ?: 'Walk-in Customer'
                                    ) ?>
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
                                    <?= rpEscape(
                                        $methodLabels[$paymentMethod] ??
                                        ucfirst($paymentMethod)
                                    ) ?>
                                </span>
                            </td>

                            <td>
                                <span class="rp-reference">
                                    <?= rpEscape(
                                        $payment['transaction_reference'] ?: '—'
                                    ) ?>
                                </span>

                                <?php if ($isQrPayment): ?>
                                    <span class="rp-muted">
                                        QR: <?= rpEscape(
                                            $payment['qr_code_id'] ?: '—'
                                        ) ?>
                                    </span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <span class="rp-status <?= rpEscape($paymentStatus) ?>">
                                    <?= rpEscape($paymentStatus) ?>
                                </span>

                                <?php if ($isQrPayment && !empty($payment['qr_status'])): ?>
                                    <span class="rp-muted">
                                        QR <?= rpEscape($payment['qr_status']) ?>
                                    </span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <?= rpEscape(date(
                                    'd M Y',
                                    strtotime($payment['created_at'])
                                )) ?>

                                <span class="rp-muted">
                                    <?= rpEscape(date(
                                        'h:i A',
                                        strtotime($payment['created_at'])
                                    )) ?>
                                </span>
                            </td>

                            <td>
                                <div class="rp-actions">

                                    <?php if ($isQrPayment): ?>

                                        <a
                                            href="payments.php?show_qr=<?= $paymentQrId ?>"
                                            class="rp-action-btn"
                                        >
                                            View QR
                                        </a>

                                        <?php if (
                                            $paymentQrIsActive &&
                                            $isRazorpayTestMode
                                        ): ?>

                                            <a
                                                href="<?= rpEscape(
                                                    rpTestPaymentUrl($paymentQrId)
                                                ) ?>"
                                                class="rp-action-btn test"
                                                onclick="return confirm('Open the local Test Payment simulator for this active QR?');"
                                            >
                                                Test Payment
                                            </a>

                                        <?php endif; ?>

                                    <?php elseif (
                                        $isUpiPayment &&
                                        $paymentStatus === 'pending'
                                    ): ?>

                                        <form method="POST" onsubmit="return confirm('Generate a new Razorpay UPI QR for the remaining outstanding balance of this order?');">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= rpEscape($csrfToken) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="create_qr"
                                            >

                                            <input
                                                type="hidden"
                                                name="order_id"
                                                value="<?= (int)$payment['restaurant_order_id'] ?>"
                                            >

                                            <button
                                                type="submit"
                                                class="rp-action-btn primary"
                                            >
                                                Generate QR
                                            </button>

                                        </form>

                                    <?php endif; ?>

                                    <?php if (
                                        in_array($paymentStatus, ['pending', 'failed'], true) &&
                                        !$isGatewayPayment
                                    ): ?>

                                        <form
                                            method="POST"
                                            onsubmit="return confirm('Mark this manual payment as paid?');"
                                        >
                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= rpEscape($csrfToken) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="update_status"
                                            >

                                            <input
                                                type="hidden"
                                                name="payment_id"
                                                value="<?= (int)$payment['payment_id'] ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="new_status"
                                                value="paid"
                                            >

                                            <button type="submit" class="rp-action-btn">
                                                Mark Paid
                                            </button>
                                        </form>

                                    <?php endif; ?>

                                    <?php if (
                                        $paymentStatus === 'paid' &&
                                        !$isGatewayPayment
                                    ): ?>

                                        <form
                                            method="POST"
                                            onsubmit="return confirm('Mark this payment as refunded? Only do this after the actual refund has been processed.');"
                                        >
                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= rpEscape($csrfToken) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="update_status"
                                            >

                                            <input
                                                type="hidden"
                                                name="payment_id"
                                                value="<?= (int)$payment['payment_id'] ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="new_status"
                                                value="refunded"
                                            >

                                            <button type="submit" class="rp-action-btn danger">
                                                Refund
                                            </button>
                                        </form>

                                    <?php endif; ?>

                                    <?php if (
                                        $paymentStatus === 'pending' &&
                                        !$isGatewayPayment
                                    ): ?>

                                        <form
                                            method="POST"
                                            onsubmit="return confirm('Mark this payment as failed?');"
                                        >
                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= rpEscape($csrfToken) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="update_status"
                                            >

                                            <input
                                                type="hidden"
                                                name="payment_id"
                                                value="<?= (int)$payment['payment_id'] ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="new_status"
                                                value="failed"
                                            >

                                            <button type="submit" class="rp-action-btn danger">
                                                Failed
                                            </button>
                                        </form>

                                    <?php endif; ?>

                                    <?php if (
                                        $isGatewayPayment &&
                                        $paymentStatus !== 'paid' &&
                                        !$isQrPayment
                                    ): ?>
                                        <span class="rp-muted">QR not linked</span>
                                    <?php endif; ?>

                                    <?php if (
                                        in_array($paymentStatus, ['refunded', 'failed'], true) &&
                                        !$isGatewayPayment
                                    ): ?>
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

                $baseUrl = 'payments.php' .
                    ($baseQuery ? '?' . $baseQuery . '&' : '?');
            ?>

            <div class="rp-pagination">

                <div class="rp-pagination-info">
                    Showing
                    <?= number_format(min($totalRecords, $offset + 1)) ?>
                    –
                    <?= number_format(min(
                        $totalRecords,
                        $offset + count($payments)
                    )) ?>
                    of <?= number_format($totalRecords) ?> records
                </div>

                <div class="rp-pagination-links">

                    <?php if ($page > 1): ?>
                        <a
                            class="rp-page-link"
                            href="<?= rpEscape($baseUrl . 'page=' . ($page - 1)) ?>"
                        >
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
                        <a
                            class="rp-page-link"
                            href="<?= rpEscape($baseUrl . 'page=' . ($page + 1)) ?>"
                        >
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

            <button
                type="button"
                class="rp-modal-close"
                onclick="rpCloseModal()"
            >
                ×
            </button>
        </div>

        <form method="POST" id="rpPaymentForm">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= rpEscape($csrfToken) ?>"
            >

            <input
                type="hidden"
                name="action"
                id="rpFormAction"
                value="record_payment"
            >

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
                                data-balance="<?= rpEscape(
                                    number_format(
                                        (float)$order['outstanding'],
                                        2,
                                        '.',
                                        ''
                                    )
                                ) ?>"
                                data-active-qr="<?= !empty($order['active_qr_row_id']) ? '1' : '0' ?>"
                            >
                                <?= rpEscape(
                                    $order['order_number'] ?:
                                    ('Order #' . $order['id'])
                                ) ?>

                                — <?= rpEscape(
                                    $order['customer_name'] ?: 'Walk-in'
                                ) ?>

                                — Balance <?= rpMoney($order['outstanding']) ?>

                                <?= !empty($order['active_qr_row_id']) ? '(Active QR)' : '' ?>
                            </option>

                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="rp-balance-box">
                    <span>Outstanding Balance</span>
                    <strong id="rpOutstanding">₹0.00</strong>
                </div>

                <div class="rp-modal-grid" id="rpManualPaymentFields">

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

                        <select
                            name="payment_method"
                            id="rpPaymentMethod"
                            required
                            onchange="rpPaymentMethodChanged()"
                        >
                            <option value="cash">Cash</option>
                            <option value="card">Card</option>
                            <option value="room_charge">Room Charge</option>
                            <option value="other">Other</option>
                            <option value="upi">UPI — Generate QR</option>
                        </select>
                    </div>

                    <div class="rp-modal-field">
                        <label>Payment Status *</label>

                        <select
                            name="payment_status"
                            id="rpPaymentStatus"
                            required
                        >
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
                            id="rpTransactionReference"
                            maxlength="150"
                            placeholder="Transaction ID / reference"
                        >
                    </div>

                </div>

                <div
                    class="rp-qr-note rp-hidden"
                    id="rpUpiMessage"
                >
                    UPI collection uses a Razorpay single-use QR.
                    The QR will be generated for the exact outstanding balance.
                    Manual UPI payment recording is disabled.
                </div>

                <div class="rp-qr-note">
                    Cash, Card, Room Charge and Other payments can be recorded
                    manually. UPI payments must be collected using a Razorpay
                    single-use QR code.
                </div>

            </div>

            <div class="rp-modal-footer">

                <button
                    type="button"
                    class="rp-secondary-btn"
                    onclick="rpCloseModal()"
                >
                    Cancel
                </button>

                <button
                    type="button"
                    class="rp-secondary-btn rp-hidden"
                    id="rpGenerateQrButton"
                    onclick="rpSubmitQr()"
                    style="border-color:#6957c8;color:#6957c8;"
                >
                    Generate UPI QR
                </button>

                <button
                    type="submit"
                    class="rp-primary-btn"
                    id="rpSavePaymentButton"
                    onclick="rpSetManualAction()"
                >
                    Save Payment
                </button>

            </div>

        </form>

    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    /* Flatpickr date filters: ISO value is retained for PHP GET handling. */
    if (typeof flatpickr === 'function') {
        document.querySelectorAll('.rp-date-input').forEach(function (input) {
            flatpickr(input, {
                dateFormat: 'Y-m-d',
                altInput: true,
                altFormat: 'd M Y',
                allowInput: false,
                disableMobile: true,
                appendTo: document.body,
                position: 'auto',
                monthSelectorType: 'static',
                static: false,
                onReady: function (selectedDates, dateStr, instance) {
                    if (instance.altInput) {
                        instance.altInput.classList.add('rp-input', 'rp-date-input');
                        instance.altInput.setAttribute('readonly', 'readonly');
                        instance.altInput.setAttribute('aria-label', input.name === 'date_from' ? 'From date' : 'To date');
                    }
                }
            });
        });
    }

    /* Custom select UI. Original selects remain the source of truth for form values. */
    const selects = Array.from(document.querySelectorAll(
        '.rp-filters select, #rpOrderSelect, #rpPaymentMethod, #rpPaymentStatus'
    ));
    const dropdowns = [];

    function closeOthers(except) {
        dropdowns.forEach(function (item) { if (item !== except) item.close(); });
    }

    function createDropdown(select) {
        if (!select || select.dataset.rpCustomised === '1') return;
        const wrapper = document.createElement('div');
        wrapper.className = 'rp-custom-select';
        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'rp-custom-select-trigger';
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');
        const label = document.createElement('span');
        label.className = 'rp-custom-select-trigger-text';
        const arrow = document.createElement('i');
        arrow.className = 'fa-solid fa-chevron-down';
        trigger.append(label, arrow);

        const menu = document.createElement('div');
        menu.className = 'rp-custom-select-menu';
        menu.setAttribute('role', 'listbox');
        menu.setAttribute('tabindex', '-1');
        select.parentNode.insertBefore(wrapper, select.nextSibling);
        wrapper.appendChild(trigger);
        select.classList.add('rp-native-select-hidden');
        select.setAttribute('aria-hidden', 'true');
        select.tabIndex = -1;
        select.dataset.rpCustomised = '1';
        document.body.appendChild(menu);

        let buttons = [];
        let highlighted = Math.max(0, select.selectedIndex);
        let isOpen = false;

        function update() {
            const opt = select.options[select.selectedIndex];
            label.textContent = opt ? opt.textContent.trim() : 'Select an option';
            buttons.forEach(function (button, index) {
                const selected = index === select.selectedIndex;
                button.classList.toggle('is-selected', selected);
                button.setAttribute('aria-selected', selected ? 'true' : 'false');
                const old = button.querySelector('i');
                if (old) old.remove();
                if (selected) {
                    const check = document.createElement('i');
                    check.className = 'fa-solid fa-check';
                    button.appendChild(check);
                }
            });
        }

        function build() {
            menu.innerHTML = '';
            buttons = [];
            Array.from(select.options).forEach(function (option, index) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'rp-custom-select-option';
                button.textContent = option.textContent.trim();
                button.disabled = option.disabled;
                button.setAttribute('role', 'option');
                button.addEventListener('click', function () {
                    if (option.disabled) return;
                    select.selectedIndex = index;
                    select.dispatchEvent(new Event('change', { bubbles: true }));
                    update();
                    close();
                    trigger.focus();
                });
                menu.appendChild(button);
                buttons.push(button);
            });
            update();
        }

        function position() {
            if (!isOpen) return;
            const rect = trigger.getBoundingClientRect();
            const margin = 10;
            const viewportW = document.documentElement.clientWidth;
            const viewportH = window.visualViewport ? window.visualViewport.height : window.innerHeight;
            const width = Math.min(Math.max(rect.width, 180), viewportW - margin * 2);
            const left = Math.max(margin, Math.min(rect.left, viewportW - width - margin));
            const below = viewportH - rect.bottom - margin;
            const above = rect.top - margin;
            const openUp = below < 190 && above > below;
            const maxHeight = Math.max(110, Math.min(260, (openUp ? above : below) - 8));
            menu.style.width = width + 'px';
            menu.style.left = left + 'px';
            menu.style.maxHeight = maxHeight + 'px';
            menu.style.top = openUp ? 'auto' : (rect.bottom + 6) + 'px';
            menu.style.bottom = openUp ? (window.innerHeight - rect.top + 6) + 'px' : 'auto';
        }

        function open() {
            closeOthers(api);
            build();
            isOpen = true;
            wrapper.classList.add('is-open');
            menu.classList.add('is-visible');
            trigger.setAttribute('aria-expanded', 'true');
            highlighted = Math.max(0, select.selectedIndex);
            position();
            highlight();
        }
        function close() {
            isOpen = false;
            wrapper.classList.remove('is-open');
            menu.classList.remove('is-visible');
            trigger.setAttribute('aria-expanded', 'false');
        }
        function highlight() {
            buttons.forEach(function (button, index) {
                button.classList.toggle('is-highlighted', index === highlighted);
            });
            if (buttons[highlighted]) buttons[highlighted].scrollIntoView({ block: 'nearest' });
        }
        const api = { close: close };
        trigger.addEventListener('click', function () { isOpen ? close() : open(); });
        trigger.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                if (!isOpen) open();
                else {
                    const step = event.key === 'ArrowDown' ? 1 : -1;
                    highlighted = Math.max(0, Math.min(buttons.length - 1, highlighted + step));
                    highlight();
                }
            } else if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                if (!isOpen) open();
                else if (buttons[highlighted]) buttons[highlighted].click();
            } else if (event.key === 'Escape') close();
        });
        select.addEventListener('change', update);
        document.addEventListener('pointerdown', function (event) {
            if (isOpen && !wrapper.contains(event.target) && !menu.contains(event.target)) close();
        });
        menu.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') { close(); trigger.focus(); }
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                highlighted = Math.max(0, Math.min(buttons.length - 1, highlighted + (event.key === 'ArrowDown' ? 1 : -1)));
                highlight();
            }
        });
        update();
        dropdowns.push(api);
        window.addEventListener('resize', position, { passive: true });
        window.addEventListener('scroll', position, true);
        if (window.visualViewport) {
            window.visualViewport.addEventListener('resize', position);
            window.visualViewport.addEventListener('scroll', position);
        }
    }

    selects.forEach(createDropdown);
});
</script>

<script>
function rpOpenModal() {
    document.getElementById('rpPaymentModal').classList.add('show');
    document.body.style.overflow = 'hidden';
}

function rpCloseModal() {
    document.getElementById('rpPaymentModal').classList.remove('show');
    document.body.style.overflow = '';
}

function rpSetManualAction() {
    document.getElementById('rpFormAction').value = 'record_payment';
}

function rpPaymentMethodChanged() {
    const method = document.getElementById('rpPaymentMethod').value;

    const manualFields = document.getElementById('rpManualPaymentFields');
    const upiMessage = document.getElementById('rpUpiMessage');
    const generateButton = document.getElementById('rpGenerateQrButton');
    const saveButton = document.getElementById('rpSavePaymentButton');

    const amount = document.getElementById('rpAmount');
    const paymentStatus = document.getElementById('rpPaymentStatus');
    const reference = document.getElementById('rpTransactionReference');

    if (method === 'upi') {
        manualFields.classList.add('rp-hidden');
        upiMessage.classList.remove('rp-hidden');
        generateButton.classList.remove('rp-hidden');
        saveButton.classList.add('rp-hidden');

        amount.required = false;
        paymentStatus.required = false;
        reference.required = false;

        return;
    }

    manualFields.classList.remove('rp-hidden');
    upiMessage.classList.add('rp-hidden');
    generateButton.classList.add('rp-hidden');
    saveButton.classList.remove('rp-hidden');

    amount.required = true;
    paymentStatus.required = true;
    reference.required = false;

    document.getElementById('rpFormAction').value = 'record_payment';
}

function rpSubmitQr() {
    const form = document.getElementById('rpPaymentForm');
    const orderSelect = document.getElementById('rpOrderSelect');

    if (!orderSelect.value) {
        alert('Please select a restaurant order first.');
        orderSelect.focus();
        return;
    }

    const option = orderSelect.options[orderSelect.selectedIndex];

    if (option.dataset.activeQr === '1') {
        alert(
            'An active QR already exists for this order. Use the View QR or Test Payment button in the outstanding orders section.'
        );
        return;
    }

    if (!confirm(
        'Generate a single-use Razorpay UPI QR for the exact outstanding balance of this order?'
    )) {
        return;
    }

    document.getElementById('rpFormAction').value = 'create_qr';

    document.getElementById('rpAmount').required = false;
    document.getElementById('rpPaymentMethod').required = false;
    document.getElementById('rpPaymentStatus').required = false;

    form.submit();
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

    rpPaymentMethodChanged();
}

document.getElementById('rpPaymentForm').addEventListener('submit', function(event) {
    const action = document.getElementById('rpFormAction').value;

    if (action === 'create_qr') {
        return;
    }

    const method = document.getElementById('rpPaymentMethod').value;

    if (method === 'upi') {
        event.preventDefault();
        alert('UPI payments must use Generate UPI QR.');
        return;
    }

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

    if (amount <= 0) {
        event.preventDefault();
        alert('Enter a valid payment amount.');
        return;
    }

    if (amount > balance + 0.001) {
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