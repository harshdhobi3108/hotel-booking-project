<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HOTEL LUX - RESTAURANT ORDER MANAGEMENT
|--------------------------------------------------------------------------
| File: restaurant/admin/orders.php
| Features:
| - Secure role/permission check
| - Order search and filters
| - Order status updates with status history
| - Payment status and payment mode updates
| - Premium responsive admin UI
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../../admin/includes/auth_check.php';

if (!function_exists('hotelLuxRequirePermission')) {
    http_response_code(403);
    exit('Access denied.');
}

hotelLuxRequirePermission('restaurant_orders');

if (!defined('HOTELLUX_RESTAURANT_ACCESS')) {
    define('HOTELLUX_RESTAURANT_ACCESS', true);
}

require_once __DIR__ . '/../config/restaurant_config.php';
require_once __DIR__ . '/../includes/functions.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    http_response_code(500);
    exit('Database connection is unavailable.');
}

$conn->set_charset('utf8mb4');

if (empty($_SESSION['restaurant_orders_csrf'])) {
    $_SESSION['restaurant_orders_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['restaurant_orders_csrf'];
$adminId   = (int)($_SESSION['admin_id'] ?? 0);

$allowedOrderStatuses = [
    'pending',
    'accepted',
    'preparing',
    'ready',
    'served',
    'completed',
    'cancelled',
];

$allowedPaymentStatuses = [
    'unpaid',
    'partially_paid',
    'paid',
    'refunded',
];

$allowedPaymentModes = [
    'cash',
    'upi',
    'card',
    'room_charge',
    'other',
];

$allowedOrderStatusLabels = [
    'pending'   => 'Pending',
    'accepted'  => 'Accepted',
    'preparing' => 'Preparing',
    'ready'     => 'Ready',
    'served'    => 'Served',
    'completed' => 'Completed',
    'cancelled' => 'Cancelled',
];

$allowedPaymentStatusLabels = [
    'unpaid'         => 'Unpaid',
    'partially_paid' => 'Partially Paid',
    'paid'           => 'Paid',
    'refunded'       => 'Refunded',
];

$allowedPaymentModeLabels = [
    'cash'        => 'Cash',
    'upi'         => 'UPI',
    'card'        => 'Card',
    'room_charge' => 'Room Charge',
    'other'       => 'Other',
];

function restaurantOrderEscape(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function restaurantOrderMoney(mixed $amount): string
{
    return '₹' . number_format((float)$amount, 2);
}

function restaurantOrderStatusClass(string $status): string
{
    return match ($status) {
        'pending'   => 'status-pending',
        'accepted'  => 'status-accepted',
        'preparing' => 'status-preparing',
        'ready'     => 'status-ready',
        'served'    => 'status-served',
        'completed' => 'status-completed',
        'cancelled' => 'status-cancelled',
        default     => 'status-neutral',
    };
}

function restaurantPaymentStatusClass(string $status): string
{
    return match ($status) {
        'paid'           => 'payment-paid',
        'partially_paid' => 'payment-partial',
        'refunded'       => 'payment-refunded',
        default          => 'payment-unpaid',
    };
}

function restaurantOrderFlash(string $type, string $message): void
{
    $_SESSION['restaurant_orders_flash'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

function restaurantOrderRedirect(array $params = []): never
{
    $query = http_build_query($params);
    header('Location: orders.php' . ($query !== '' ? '?' . $query : ''));
    exit;
}

/*
|--------------------------------------------------------------------------
| POST ACTIONS
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = (string)($_POST['csrf_token'] ?? '');

    if (!hash_equals($csrfToken, $postedToken)) {
        restaurantOrderFlash('error', 'Security verification failed. Please try again.');
        restaurantOrderRedirect();
    }

    $action = (string)($_POST['action'] ?? '');
    $orderId = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT);

    if (!$orderId || $orderId < 1) {
        restaurantOrderFlash('error', 'Invalid order selected.');
        restaurantOrderRedirect();
    }

    /*
    |--------------------------------------------------------------------------
    | Update order status
    |--------------------------------------------------------------------------
    */
    if ($action === 'update_order_status') {
        $newStatus = (string)($_POST['order_status'] ?? '');

        if (!in_array($newStatus, $allowedOrderStatuses, true)) {
            restaurantOrderFlash('error', 'Invalid order status.');
            restaurantOrderRedirect();
        }

        try {
            $conn->begin_transaction();

            $stmt = $conn->prepare(
                "SELECT order_status
                 FROM restaurant_orders
                 WHERE id = ?
                 FOR UPDATE"
            );
            $stmt->bind_param('i', $orderId);
            $stmt->execute();
            $orderResult = $stmt->get_result();
            $order = $orderResult->fetch_assoc();
            $stmt->close();

            if (!$order) {
                throw new RuntimeException('Order not found.');
            }

            $oldStatus = (string)$order['order_status'];

            if ($oldStatus !== $newStatus) {
                $updateStmt = $conn->prepare(
                    "UPDATE restaurant_orders
                     SET order_status = ?, updated_at = NOW()
                     WHERE id = ?"
                );
                $updateStmt->bind_param('si', $newStatus, $orderId);
                $updateStmt->execute();
                $updateStmt->close();

                $note = trim((string)($_POST['status_note'] ?? ''));
                $logStmt = $conn->prepare(
                    "INSERT INTO restaurant_order_status_logs
                     (restaurant_order_id, old_status, new_status, changed_by_admin_id, note, created_at)
                     VALUES (?, ?, ?, ?, ?, NOW())"
                );
                $logStmt->bind_param(
                    'issis',
                    $orderId,
                    $oldStatus,
                    $newStatus,
                    $adminId,
                    $note
                );
                $logStmt->execute();
                $logStmt->close();
            }

            $conn->commit();
            restaurantOrderFlash('success', 'Order status updated successfully.');
        } catch (Throwable $e) {
            $conn->rollback();
            restaurantOrderFlash('error', $e->getMessage() ?: 'Unable to update order status.');
        }

        restaurantOrderRedirect([
            'search' => (string)($_POST['return_search'] ?? ''),
            'status' => (string)($_POST['return_status'] ?? ''),
            'payment' => (string)($_POST['return_payment'] ?? ''),
            'page' => (string)($_POST['return_page'] ?? '1'),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Update payment details
    |--------------------------------------------------------------------------
    */
    if ($action === 'update_payment') {
        $paymentStatus = (string)($_POST['payment_status'] ?? '');
        $paymentMode   = (string)($_POST['payment_mode'] ?? '');

        if (
            !in_array($paymentStatus, $allowedPaymentStatuses, true) ||
            !in_array($paymentMode, $allowedPaymentModes, true)
        ) {
            restaurantOrderFlash('error', 'Invalid payment details.');
            restaurantOrderRedirect();
        }

        try {
            $conn->begin_transaction();

            $stmt = $conn->prepare(
                "SELECT id
                 FROM restaurant_orders
                 WHERE id = ?
                 FOR UPDATE"
            );
            $stmt->bind_param('i', $orderId);
            $stmt->execute();
            $orderExists = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$orderExists) {
                throw new RuntimeException('Order not found.');
            }

            $updateStmt = $conn->prepare(
                "UPDATE restaurant_orders
                 SET payment_status = ?, payment_mode = ?, updated_at = NOW()
                 WHERE id = ?"
            );
            $updateStmt->bind_param('ssi', $paymentStatus, $paymentMode, $orderId);
            $updateStmt->execute();
            $updateStmt->close();

            $conn->commit();
            restaurantOrderFlash('success', 'Payment details updated successfully.');
        } catch (Throwable $e) {
            $conn->rollback();
            restaurantOrderFlash('error', $e->getMessage() ?: 'Unable to update payment details.');
        }

        restaurantOrderRedirect([
            'search' => (string)($_POST['return_search'] ?? ''),
            'status' => (string)($_POST['return_status'] ?? ''),
            'payment' => (string)($_POST['return_payment'] ?? ''),
            'page' => (string)($_POST['return_page'] ?? '1'),
        ]);
    }

    restaurantOrderFlash('error', 'Invalid request action.');
    restaurantOrderRedirect();
}

/*
|--------------------------------------------------------------------------
| FILTERS + PAGINATION
|--------------------------------------------------------------------------
*/

$search = trim((string)($_GET['search'] ?? ''));
$statusFilter = (string)($_GET['status'] ?? '');
$paymentFilter = (string)($_GET['payment'] ?? '');

if (!in_array($statusFilter, $allowedOrderStatuses, true)) {
    $statusFilter = '';
}

if (!in_array($paymentFilter, $allowedPaymentStatuses, true)) {
    $paymentFilter = '';
}

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;

$whereParts = [];
$bindTypes = '';
$bindValues = [];

if ($search !== '') {
    $whereParts[] = "(
        o.order_number LIKE ?
        OR o.customer_name LIKE ?
        OR o.customer_phone LIKE ?
        OR CAST(o.id AS CHAR) LIKE ?
        OR CAST(o.table_id AS CHAR) LIKE ?
    )";

    $searchLike = '%' . $search . '%';
    $bindTypes .= 'sssss';
    array_push(
        $bindValues,
        $searchLike,
        $searchLike,
        $searchLike,
        $searchLike,
        $searchLike
    );
}

if ($statusFilter !== '') {
    $whereParts[] = 'o.order_status = ?';
    $bindTypes .= 's';
    $bindValues[] = $statusFilter;
}

if ($paymentFilter !== '') {
    $whereParts[] = 'o.payment_status = ?';
    $bindTypes .= 's';
    $bindValues[] = $paymentFilter;
}

$whereSql = $whereParts ? 'WHERE ' . implode(' AND ', $whereParts) : '';

/*
|--------------------------------------------------------------------------
| SUMMARY METRICS
|--------------------------------------------------------------------------
*/

$summary = [
    'total_orders' => 0,
    'pending'      => 0,
    'preparing'    => 0,
    'ready'        => 0,
    'paid_total'   => 0,
];

$summaryResult = $conn->query(
    "SELECT
        COUNT(*) AS total_orders,
        SUM(order_status = 'pending') AS pending,
        SUM(order_status = 'preparing') AS preparing,
        SUM(order_status = 'ready') AS ready,
        COALESCE(SUM(CASE WHEN payment_status = 'paid' THEN total_amount ELSE 0 END), 0) AS paid_total
     FROM restaurant_orders"
);

if ($summaryResult && $summaryRow = $summaryResult->fetch_assoc()) {
    $summary = array_merge($summary, $summaryRow);
}

/*
|--------------------------------------------------------------------------
| COUNT FILTERED ORDERS
|--------------------------------------------------------------------------
*/

$countSql = "SELECT COUNT(*) AS total FROM restaurant_orders o $whereSql";
$countStmt = $conn->prepare($countSql);

if ($bindTypes !== '') {
    $countStmt->bind_param($bindTypes, ...$bindValues);
}

$countStmt->execute();
$totalRows = (int)($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
$countStmt->close();

$totalPages = max(1, (int)ceil($totalRows / $perPage));

if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

/*
|--------------------------------------------------------------------------
| FETCH ORDERS
|--------------------------------------------------------------------------
*/

$orderSql = "
    SELECT
        o.*,
        t.table_number,
        t.table_name
    FROM restaurant_orders o
    LEFT JOIN restaurant_tables t ON t.id = o.table_id
    $whereSql
    ORDER BY o.created_at DESC, o.id DESC
    LIMIT ? OFFSET ?
";

$orderStmt = $conn->prepare($orderSql);

$orderBindTypes = $bindTypes . 'ii';
$orderBindValues = $bindValues;
$orderBindValues[] = $perPage;
$orderBindValues[] = $offset;

$orderStmt->bind_param($orderBindTypes, ...$orderBindValues);
$orderStmt->execute();
$ordersResult = $orderStmt->get_result();

$orders = [];
$orderIds = [];

while ($row = $ordersResult->fetch_assoc()) {
    $orders[] = $row;
    $orderIds[] = (int)$row['id'];
}
$orderStmt->close();

/*
|--------------------------------------------------------------------------
| FETCH ITEMS FOR CURRENT PAGE
|--------------------------------------------------------------------------
*/

$orderItems = [];

if ($orderIds) {
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $itemsSql = "
        SELECT restaurant_order_id, item_name, item_price, quantity, line_total, special_instructions
        FROM restaurant_order_items
        WHERE restaurant_order_id IN ($placeholders)
        ORDER BY id ASC
    ";

    $itemsStmt = $conn->prepare($itemsSql);
    $itemsTypes = str_repeat('i', count($orderIds));
    $itemsStmt->bind_param($itemsTypes, ...$orderIds);
    $itemsStmt->execute();
    $itemsResult = $itemsStmt->get_result();

    while ($item = $itemsResult->fetch_assoc()) {
        $orderItems[(int)$item['restaurant_order_id']][] = $item;
    }

    $itemsStmt->close();
}

/*
|--------------------------------------------------------------------------
| FLASH MESSAGE
|--------------------------------------------------------------------------
*/

$flash = $_SESSION['restaurant_orders_flash'] ?? null;
unset($_SESSION['restaurant_orders_flash']);

require_once __DIR__ . '/../../admin/includes/header.php';
?>

<style>
:root {
    --rl-primary: #6554c0;
    --rl-primary-dark: #4b3a9d;
    --rl-ink: #24233a;
    --rl-muted: #77758b;
    --rl-line: #e9e7f2;
    --rl-soft: #f7f6fb;
    --rl-card: #ffffff;
    --rl-radius: 18px;
    --rl-shadow: 0 12px 35px rgba(35, 28, 80, .06);
}

.restaurant-orders-page {
    color: var(--rl-ink);
    padding: 24px 0 40px;
}

.restaurant-orders-page * {
    box-sizing: border-box;
}

.rl-page-heading {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 18px;
    margin-bottom: 25px;
}

.rl-eyebrow {
    color: var(--rl-primary);
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 1.7px;
    text-transform: uppercase;
    margin-bottom: 8px;
}

.rl-page-heading h1 {
    font-size: clamp(25px, 3vw, 32px);
    font-weight: 800;
    letter-spacing: -.8px;
    margin: 0;
    color: #25233b;
}

.rl-page-heading p {
    color: var(--rl-muted);
    margin: 8px 0 0;
    font-size: 14px;
}

.rl-heading-icon {
    width: 54px;
    height: 54px;
    border-radius: 17px;
    background: linear-gradient(145deg, #7666d0, #4d3c9e);
    color: #fff;
    display: grid;
    place-items: center;
    font-size: 23px;
    box-shadow: 0 10px 22px rgba(101, 84, 192, .22);
    flex: 0 0 auto;
}

.rl-stats-grid {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 22px;
}

.rl-stat-card {
    background: var(--rl-card);
    border: 1px solid var(--rl-line);
    border-radius: 16px;
    padding: 18px;
    box-shadow: var(--rl-shadow);
    min-width: 0;
}

.rl-stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    color: var(--rl-muted);
    font-size: 12px;
    font-weight: 700;
}

.rl-stat-icon {
    width: 34px;
    height: 34px;
    border-radius: 11px;
    display: grid;
    place-items: center;
    background: #f0edff;
    color: var(--rl-primary);
    font-size: 15px;
}

.rl-stat-value {
    font-size: 25px;
    font-weight: 800;
    letter-spacing: -.5px;
    margin-top: 13px;
    line-height: 1.2;
    overflow-wrap: anywhere;
}

.rl-stat-foot {
    color: #9693a8;
    font-size: 11px;
    margin-top: 6px;
}

.rl-panel {
    background: var(--rl-card);
    border: 1px solid var(--rl-line);
    border-radius: var(--rl-radius);
    box-shadow: var(--rl-shadow);
    overflow: hidden;
}

.rl-panel-header {
    padding: 21px 23px;
    border-bottom: 1px solid var(--rl-line);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
}

.rl-panel-header h2 {
    font-size: 17px;
    font-weight: 800;
    margin: 0;
}

.rl-panel-header p {
    color: var(--rl-muted);
    font-size: 12px;
    margin: 5px 0 0;
}

.rl-order-count {
    background: #f0edff;
    color: var(--rl-primary-dark);
    border-radius: 999px;
    padding: 7px 11px;
    font-size: 12px;
    font-weight: 800;
    white-space: nowrap;
}

.rl-filters {
    display: grid;
    grid-template-columns: minmax(220px, 1.6fr) minmax(150px, .8fr) minmax(150px, .8fr) auto;
    gap: 12px;
    padding: 18px 23px;
    background: #fcfbfe;
    border-bottom: 1px solid var(--rl-line);
}

.rl-field {
    min-width: 0;
}

.rl-field label {
    display: block;
    color: #77758b;
    font-size: 11px;
    font-weight: 800;
    margin-bottom: 7px;
    text-transform: uppercase;
    letter-spacing: .5px;
}

.rl-control {
    width: 100%;
    min-height: 42px;
    border: 1px solid #e3e0ee;
    background: #fff;
    border-radius: 10px;
    color: #302d47;
    padding: 9px 12px;
    outline: none;
    font-size: 13px;
    transition: border-color .2s, box-shadow .2s;
}

.rl-control:focus {
    border-color: #8a7bdd;
    box-shadow: 0 0 0 3px rgba(101, 84, 192, .10);
}

.rl-filter-actions {
    display: flex;
    align-items: flex-end;
    gap: 8px;
}

.rl-btn {
    border: 0;
    min-height: 42px;
    border-radius: 10px;
    padding: 0 16px;
    font-size: 12px;
    font-weight: 800;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    text-decoration: none;
    transition: transform .15s, background .15s;
    white-space: nowrap;
}

.rl-btn:hover {
    transform: translateY(-1px);
}

.rl-btn-primary {
    color: #fff;
    background: linear-gradient(135deg, #7160cc, #51409f);
    box-shadow: 0 6px 14px rgba(101, 84, 192, .17);
}

.rl-btn-light {
    background: #f0eef7;
    color: #625b80;
}

.rl-table-wrap {
    width: 100%;
    overflow-x: auto;
}

.rl-orders-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    min-width: 1050px;
}

.rl-orders-table thead th {
    background: #fbfaff;
    color: #8b879e;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: .7px;
    text-transform: uppercase;
    padding: 14px 16px;
    text-align: left;
    border-bottom: 1px solid var(--rl-line);
    white-space: nowrap;
}

.rl-orders-table tbody td {
    padding: 17px 16px;
    border-bottom: 1px solid #f0eef6;
    vertical-align: top;
    font-size: 12px;
}

.rl-orders-table tbody tr:last-child td {
    border-bottom: 0;
}

.rl-orders-table tbody tr:hover {
    background: #fdfcff;
}

.rl-order-number {
    color: #4d3d9e;
    font-size: 12px;
    font-weight: 800;
    display: block;
}

.rl-order-date {
    color: #9692a7;
    display: block;
    font-size: 11px;
    margin-top: 5px;
}

.rl-customer-name {
    color: #302d47;
    font-weight: 800;
    font-size: 12px;
}

.rl-customer-meta {
    color: #9290a4;
    font-size: 11px;
    margin-top: 5px;
    line-height: 1.5;
}

.rl-table-pill {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: #f3f1fa;
    color: #5f577f;
    border-radius: 8px;
    padding: 7px 9px;
    font-weight: 800;
    font-size: 11px;
    white-space: nowrap;
}

.rl-status,
.rl-payment-status {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    border-radius: 999px;
    padding: 6px 9px;
    font-size: 10px;
    font-weight: 800;
    white-space: nowrap;
}

.rl-status::before,
.rl-payment-status::before {
    content: "";
    width: 5px;
    height: 5px;
    border-radius: 50%;
    background: currentColor;
}

.status-pending { background: #fff4df; color: #a96c0a; }
.status-accepted { background: #eaf2ff; color: #3b6fc0; }
.status-preparing { background: #f0eaff; color: #7051bd; }
.status-ready { background: #e5f8ef; color: #23845b; }
.status-served { background: #e8f6f8; color: #267d8a; }
.status-completed { background: #e8f6ed; color: #27824d; }
.status-cancelled { background: #fff0f0; color: #b44b4b; }
.status-neutral { background: #f1f0f5; color: #777; }

.payment-paid { background: #e6f7ed; color: #23804f; }
.payment-partial { background: #fff4df; color: #a96c0a; }
.payment-unpaid { background: #fff0f0; color: #b44b4b; }
.payment-refunded { background: #f0eaff; color: #7051bd; }

.rl-items {
    display: flex;
    flex-direction: column;
    gap: 7px;
    min-width: 180px;
    max-width: 260px;
}

.rl-item-line {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    color: #57536c;
    font-size: 11px;
}

.rl-item-line strong {
    color: #302d47;
    white-space: nowrap;
}

.rl-item-note {
    color: #a09caf;
    font-size: 10px;
    line-height: 1.4;
    margin-top: 2px;
}

.rl-total {
    font-size: 13px;
    font-weight: 900;
    color: #28243e;
    white-space: nowrap;
}

.rl-order-actions {
    min-width: 190px;
}

.rl-action-form {
    display: grid;
    gap: 7px;
}

.rl-action-form .rl-control {
    min-height: 35px;
    padding: 7px 9px;
    font-size: 11px;
}

.rl-action-form .rl-btn {
    min-height: 34px;
    font-size: 10px;
    padding: 0 10px;
}

.rl-empty {
    text-align: center;
    padding: 60px 20px;
    color: #8b879e;
}

.rl-empty-icon {
    font-size: 32px;
    margin-bottom: 12px;
}

.rl-empty h3 {
    color: #302d47;
    font-size: 16px;
    margin: 0 0 7px;
}

.rl-empty p {
    margin: 0;
    font-size: 12px;
}

.rl-pagination {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 14px;
    padding: 17px 23px;
    border-top: 1px solid var(--rl-line);
    color: #8b879e;
    font-size: 12px;
}

.rl-page-links {
    display: flex;
    gap: 6px;
}

.rl-page-link {
    min-width: 33px;
    height: 33px;
    display: grid;
    place-items: center;
    border-radius: 9px;
    color: #6b6684;
    background: #f4f2fa;
    text-decoration: none;
    font-weight: 800;
}

.rl-page-link.active {
    background: var(--rl-primary);
    color: #fff;
}

.rl-alert {
    border-radius: 12px;
    padding: 13px 16px;
    margin-bottom: 18px;
    font-size: 13px;
    font-weight: 700;
}

.rl-alert-success {
    background: #eaf8ef;
    color: #247c4d;
    border: 1px solid #d2efdd;
}

.rl-alert-error {
    background: #fff0f0;
    color: #a83f3f;
    border: 1px solid #f5dada;
}

.rl-order-note {
    margin-top: 8px;
    color: #8f8aa2;
    font-size: 10px;
    max-width: 180px;
    line-height: 1.4;
}

@media (max-width: 1200px) {
    .rl-stats-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}

@media (max-width: 850px) {
    .rl-filters {
        grid-template-columns: 1fr 1fr;
    }

    .rl-filter-actions {
        grid-column: 1 / -1;
    }
}

@media (max-width: 600px) {
    .restaurant-orders-page {
        padding-top: 15px;
    }

    .rl-page-heading {
        margin-bottom: 18px;
    }

    .rl-stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }

    .rl-stat-card {
        padding: 14px;
    }

    .rl-stat-value {
        font-size: 21px;
    }

    .rl-filters {
        grid-template-columns: 1fr;
        padding: 15px;
    }

    .rl-panel-header {
        padding: 17px 15px;
    }

    .rl-pagination {
        padding: 15px;
        flex-direction: column;
        align-items: flex-start;
    }
}
</style>

<div class="restaurant-orders-page">
    <div class="rl-page-heading">
        <div>
            <div class="rl-eyebrow">Restaurant Operations</div>
            <h1>Order Management</h1>
            <p>Track incoming orders, manage preparation status and update payment records.</p>
        </div>
        <div class="rl-heading-icon" aria-hidden="true">♨</div>
    </div>

    <?php if (is_array($flash) && !empty($flash['message'])): ?>
        <div class="rl-alert <?= ($flash['type'] ?? '') === 'success' ? 'rl-alert-success' : 'rl-alert-error' ?>">
            <?= restaurantOrderEscape($flash['message']) ?>
        </div>
    <?php endif; ?>

    <div class="rl-stats-grid">
        <div class="rl-stat-card">
            <div class="rl-stat-top">
                <span>Total Orders</span>
                <span class="rl-stat-icon">▤</span>
            </div>
            <div class="rl-stat-value"><?= number_format((int)$summary['total_orders']) ?></div>
            <div class="rl-stat-foot">All restaurant orders</div>
        </div>

        <div class="rl-stat-card">
            <div class="rl-stat-top">
                <span>Pending</span>
                <span class="rl-stat-icon">◷</span>
            </div>
            <div class="rl-stat-value"><?= number_format((int)$summary['pending']) ?></div>
            <div class="rl-stat-foot">Awaiting acceptance</div>
        </div>

        <div class="rl-stat-card">
            <div class="rl-stat-top">
                <span>Preparing</span>
                <span class="rl-stat-icon">♨</span>
            </div>
            <div class="rl-stat-value"><?= number_format((int)$summary['preparing']) ?></div>
            <div class="rl-stat-foot">Currently in kitchen</div>
        </div>

        <div class="rl-stat-card">
            <div class="rl-stat-top">
                <span>Ready</span>
                <span class="rl-stat-icon">✓</span>
            </div>
            <div class="rl-stat-value"><?= number_format((int)$summary['ready']) ?></div>
            <div class="rl-stat-foot">Ready to be served</div>
        </div>

        <div class="rl-stat-card">
            <div class="rl-stat-top">
                <span>Paid Order Value</span>
                <span class="rl-stat-icon">₹</span>
            </div>
            <div class="rl-stat-value"><?= restaurantOrderMoney($summary['paid_total']) ?></div>
            <div class="rl-stat-foot">Orders marked as paid</div>
        </div>
    </div>

    <section class="rl-panel">
        <div class="rl-panel-header">
            <div>
                <h2>Restaurant Orders</h2>
                <p>Review order details and update order progress.</p>
            </div>
            <div class="rl-order-count"><?= number_format($totalRows) ?> orders</div>
        </div>

        <form method="GET" class="rl-filters">
            <div class="rl-field">
                <label for="order-search">Search Orders</label>
                <input
                    type="search"
                    id="order-search"
                    name="search"
                    class="rl-control"
                    placeholder="Order number, guest, phone, table..."
                    value="<?= restaurantOrderEscape($search) ?>"
                >
            </div>

            <div class="rl-field">
                <label for="order-status-filter">Order Status</label>
                <select id="order-status-filter" name="status" class="rl-control">
                    <option value="">All statuses</option>
                    <?php foreach ($allowedOrderStatuses as $status): ?>
                        <option value="<?= restaurantOrderEscape($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>>
                            <?= restaurantOrderEscape($allowedOrderStatusLabels[$status]) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="rl-field">
                <label for="payment-status-filter">Payment</label>
                <select id="payment-status-filter" name="payment" class="rl-control">
                    <option value="">All payments</option>
                    <?php foreach ($allowedPaymentStatuses as $status): ?>
                        <option value="<?= restaurantOrderEscape($status) ?>" <?= $paymentFilter === $status ? 'selected' : '' ?>>
                            <?= restaurantOrderEscape($allowedPaymentStatusLabels[$status]) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="rl-filter-actions">
                <button type="submit" class="rl-btn rl-btn-primary">Apply Filters</button>
                <a href="orders.php" class="rl-btn rl-btn-light">Reset</a>
            </div>
        </form>

        <?php if (!$orders): ?>
            <div class="rl-empty">
                <div class="rl-empty-icon">▤</div>
                <h3>No orders found</h3>
                <p>Try changing the search or filter options.</p>
            </div>
        <?php else: ?>
            <div class="rl-table-wrap">
                <table class="rl-orders-table">
                    <thead>
                        <tr>
                            <th>Order</th>
                            <th>Guest</th>
                            <th>Table</th>
                            <th>Items</th>
                            <th>Total</th>
                            <th>Order Status</th>
                            <th>Payment</th>
                            <th>Manage</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($orders as $order): ?>
                        <?php
                            $orderId = (int)$order['id'];
                            $orderStatus = (string)$order['order_status'];
                            $paymentStatus = (string)$order['payment_status'];
                            $customerType = (string)($order['customer_type'] ?? '');
                            $tableLabel = !empty($order['table_number'])
                                ? 'Table ' . $order['table_number']
                                : (!empty($order['table_id']) ? 'Table ' . $order['table_id'] : '—');
                            $itemRows = $orderItems[$orderId] ?? [];
                        ?>
                        <tr>
                            <td>
                                <span class="rl-order-number"><?= restaurantOrderEscape($order['order_number']) ?></span>
                                <span class="rl-order-date">
                                    <?= restaurantOrderEscape(date('d M Y, h:i A', strtotime((string)$order['created_at']))) ?>
                                </span>
                            </td>

                            <td>
                                <div class="rl-customer-name">
                                    <?= restaurantOrderEscape($order['customer_name'] ?: 'Guest') ?>
                                </div>
                                <div class="rl-customer-meta">
                                    <?= restaurantOrderEscape($order['customer_phone'] ?: 'Phone not provided') ?><br>
                                    <?= $customerType === 'HOTEL_GUEST' ? 'Hotel Guest' : 'Walk-in Guest' ?>
                                    <?php if (!empty($order['room_id'])): ?>
                                        · Room <?= restaurantOrderEscape($order['room_id']) ?>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <td>
                                <span class="rl-table-pill"><?= restaurantOrderEscape($tableLabel) ?></span>
                                <?php if (!empty($order['table_name'])): ?>
                                    <div class="rl-customer-meta"><?= restaurantOrderEscape($order['table_name']) ?></div>
                                <?php endif; ?>
                            </td>

                            <td>
                                <div class="rl-items">
                                    <?php if (!$itemRows): ?>
                                        <span class="rl-customer-meta">No item details</span>
                                    <?php else: ?>
                                        <?php foreach ($itemRows as $item): ?>
                                            <div>
                                                <div class="rl-item-line">
                                                    <span>
                                                        <?= restaurantOrderEscape($item['item_name']) ?>
                                                        × <?= (int)$item['quantity'] ?>
                                                    </span>
                                                    <strong><?= restaurantOrderMoney($item['line_total']) ?></strong>
                                                </div>
                                                <?php if (!empty($item['special_instructions'])): ?>
                                                    <div class="rl-item-note">
                                                        Note: <?= restaurantOrderEscape($item['special_instructions']) ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>

                                <?php if (!empty($order['special_instructions'])): ?>
                                    <div class="rl-order-note">
                                        Order note: <?= restaurantOrderEscape($order['special_instructions']) ?>
                                    </div>
                                <?php endif; ?>
                            </td>

                            <td>
                                <div class="rl-total"><?= restaurantOrderMoney($order['total_amount']) ?></div>
                                <div class="rl-customer-meta">
                                    Subtotal <?= restaurantOrderMoney($order['subtotal']) ?><br>
                                    Tax <?= restaurantOrderMoney($order['tax_amount']) ?>
                                    <?php if ((float)$order['discount_amount'] > 0): ?>
                                        <br>Discount <?= restaurantOrderMoney($order['discount_amount']) ?>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <td>
                                <span class="rl-status <?= restaurantOrderStatusClass($orderStatus) ?>">
                                    <?= restaurantOrderEscape($allowedOrderStatusLabels[$orderStatus] ?? ucfirst($orderStatus)) ?>
                                </span>
                            </td>

                            <td>
                                <span class="rl-payment-status <?= restaurantPaymentStatusClass($paymentStatus) ?>">
                                    <?= restaurantOrderEscape($allowedPaymentStatusLabels[$paymentStatus] ?? ucfirst($paymentStatus)) ?>
                                </span>
                                <div class="rl-customer-meta">
                                    <?= restaurantOrderEscape($allowedPaymentModeLabels[$order['payment_mode'] ?? ''] ?? ucfirst((string)($order['payment_mode'] ?? 'Not set'))) ?>
                                </div>
                            </td>

                            <td class="rl-order-actions">
                                <form method="POST" class="rl-action-form">
                                    <input type="hidden" name="csrf_token" value="<?= restaurantOrderEscape($csrfToken) ?>">
                                    <input type="hidden" name="action" value="update_order_status">
                                    <input type="hidden" name="order_id" value="<?= $orderId ?>">
                                    <input type="hidden" name="return_search" value="<?= restaurantOrderEscape($search) ?>">
                                    <input type="hidden" name="return_status" value="<?= restaurantOrderEscape($statusFilter) ?>">
                                    <input type="hidden" name="return_payment" value="<?= restaurantOrderEscape($paymentFilter) ?>">
                                    <input type="hidden" name="return_page" value="<?= $page ?>">

                                    <select name="order_status" class="rl-control" aria-label="Order status">
                                        <?php foreach ($allowedOrderStatuses as $status): ?>
                                            <option value="<?= restaurantOrderEscape($status) ?>" <?= $orderStatus === $status ? 'selected' : '' ?>>
                                                <?= restaurantOrderEscape($allowedOrderStatusLabels[$status]) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>

                                    <input
                                        type="text"
                                        name="status_note"
                                        class="rl-control"
                                        maxlength="255"
                                        placeholder="Optional status note"
                                    >

                                    <button type="submit" class="rl-btn rl-btn-primary">Update Status</button>
                                </form>

                                <form method="POST" class="rl-action-form" style="margin-top:10px;">
                                    <input type="hidden" name="csrf_token" value="<?= restaurantOrderEscape($csrfToken) ?>">
                                    <input type="hidden" name="action" value="update_payment">
                                    <input type="hidden" name="order_id" value="<?= $orderId ?>">
                                    <input type="hidden" name="return_search" value="<?= restaurantOrderEscape($search) ?>">
                                    <input type="hidden" name="return_status" value="<?= restaurantOrderEscape($statusFilter) ?>">
                                    <input type="hidden" name="return_payment" value="<?= restaurantOrderEscape($paymentFilter) ?>">
                                    <input type="hidden" name="return_page" value="<?= $page ?>">

                                    <select name="payment_status" class="rl-control" aria-label="Payment status">
                                        <?php foreach ($allowedPaymentStatuses as $status): ?>
                                            <option value="<?= restaurantOrderEscape($status) ?>" <?= $paymentStatus === $status ? 'selected' : '' ?>>
                                                <?= restaurantOrderEscape($allowedPaymentStatusLabels[$status]) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>

                                    <select name="payment_mode" class="rl-control" aria-label="Payment mode">
                                        <?php foreach ($allowedPaymentModes as $mode): ?>
                                            <option value="<?= restaurantOrderEscape($mode) ?>" <?= ($order['payment_mode'] ?? '') === $mode ? 'selected' : '' ?>>
                                                <?= restaurantOrderEscape($allowedPaymentModeLabels[$mode]) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>

                                    <button type="submit" class="rl-btn rl-btn-light">Update Payment</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="rl-pagination">
                <div>
                    Showing <?= number_format($totalRows ? $offset + 1 : 0) ?>
                    – <?= number_format(min($offset + $perPage, $totalRows)) ?>
                    of <?= number_format($totalRows) ?> orders
                </div>

                <?php if ($totalPages > 1): ?>
                    <div class="rl-page-links">
                        <?php if ($page > 1): ?>
                            <a class="rl-page-link" href="?<?= http_build_query([
                                'search' => $search,
                                'status' => $statusFilter,
                                'payment' => $paymentFilter,
                                'page' => $page - 1,
                            ]) ?>" aria-label="Previous page">‹</a>
                        <?php endif; ?>

                        <?php
                        $startPage = max(1, $page - 2);
                        $endPage = min($totalPages, $page + 2);
                        for ($p = $startPage; $p <= $endPage; $p++):
                        ?>
                            <a
                                class="rl-page-link <?= $p === $page ? 'active' : '' ?>"
                                href="?<?= http_build_query([
                                    'search' => $search,
                                    'status' => $statusFilter,
                                    'payment' => $paymentFilter,
                                    'page' => $p,
                                ]) ?>"
                            ><?= $p ?></a>
                        <?php endfor; ?>

                        <?php if ($page < $totalPages): ?>
                            <a class="rl-page-link" href="?<?= http_build_query([
                                'search' => $search,
                                'status' => $statusFilter,
                                'payment' => $paymentFilter,
                                'page' => $page + 1,
                            ]) ?>" aria-label="Next page">›</a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php
require_once __DIR__ . '/../../admin/includes/footer.php';
?>