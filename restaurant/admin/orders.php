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
:root{
    --rl-primary:#6957c8;--rl-primary-dark:#5140a5;--rl-ink:#25243a;
    --rl-muted:#77758b;--rl-line:#e9e7f1;--rl-soft:#f7f6fb;
    --rl-card:#fff;--rl-radius:18px;--rl-shadow:0 12px 34px rgba(39,31,87,.065);
}
.restaurant-orders-page{color:var(--rl-ink);padding:24px 0 42px;min-width:0}
.restaurant-orders-page *{box-sizing:border-box}
.rl-page-heading{display:flex;align-items:center;justify-content:space-between;gap:18px;margin-bottom:24px}
.rl-eyebrow{color:var(--rl-primary);font-size:10px;font-weight:800;letter-spacing:1.8px;text-transform:uppercase;margin-bottom:8px}
.rl-page-heading h1{font-size:clamp(25px,3vw,34px);font-weight:800;letter-spacing:-1px;margin:0;color:#25233b;line-height:1.15}
.rl-page-heading p{color:var(--rl-muted);margin:9px 0 0;font-size:13px;line-height:1.6}
.rl-heading-icon{width:58px;height:58px;border-radius:18px;background:linear-gradient(145deg,#8172dc,#5140a5);color:#fff;display:grid;place-items:center;font-size:24px;box-shadow:0 12px 25px rgba(105,87,200,.23);flex:0 0 auto}
.rl-stats-grid{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:13px;margin-bottom:22px}
.rl-stat-card{position:relative;overflow:hidden;background:var(--rl-card);border:1px solid var(--rl-line);border-radius:16px;padding:17px 18px;box-shadow:var(--rl-shadow);min-width:0}
.rl-stat-card:after{content:"";position:absolute;width:75px;height:75px;border-radius:50%;right:-34px;bottom:-43px;background:rgba(105,87,200,.055)}
.rl-stat-top{display:flex;justify-content:space-between;align-items:center;gap:8px;color:var(--rl-muted);font-size:11px;font-weight:750}
.rl-stat-icon{width:35px;height:35px;border-radius:11px;display:grid;place-items:center;background:#f0edff;color:var(--rl-primary);font-size:15px;flex:0 0 auto}
.rl-stat-value{font-size:clamp(20px,2vw,26px);font-weight:850;letter-spacing:-.7px;margin-top:13px;line-height:1.2;overflow-wrap:anywhere;color:#29263f}
.rl-stat-foot{color:#9693a8;font-size:10px;margin-top:6px}
.rl-panel{background:var(--rl-card);border:1px solid var(--rl-line);border-radius:var(--rl-radius);box-shadow:var(--rl-shadow);overflow:visible}
.rl-panel-header{padding:21px 23px;border-bottom:1px solid var(--rl-line);display:flex;align-items:center;justify-content:space-between;gap:16px;border-radius:var(--rl-radius) var(--rl-radius) 0 0}
.rl-panel-header h2{font-size:17px;font-weight:800;margin:0;color:#29263f}
.rl-panel-header p{color:var(--rl-muted);font-size:12px;margin:5px 0 0}
.rl-order-count{background:#f0edff;color:var(--rl-primary-dark);border:1px solid #e5e0ff;border-radius:999px;padding:7px 12px;font-size:11px;font-weight:850;white-space:nowrap}
.rl-filters{display:grid;grid-template-columns:minmax(220px,1.55fr) minmax(155px,.8fr) minmax(155px,.8fr) auto;gap:13px;padding:18px 23px;background:#fcfbfe;border-bottom:1px solid var(--rl-line)}
.rl-field{min-width:0}.rl-field label{display:block;color:#77758b;font-size:10px;font-weight:850;margin-bottom:7px;text-transform:uppercase;letter-spacing:.65px}
.rl-control{width:100%;min-height:43px;border:1px solid #e3e0ee;background:#fff;border-radius:11px;color:#302d47;padding:10px 12px;outline:none;font-size:12px;transition:border-color .18s,box-shadow .18s}
.rl-control:focus{border-color:#8a7bdd;box-shadow:0 0 0 3px rgba(105,87,200,.11)}
.rl-filter-actions{display:flex;align-items:flex-end;gap:8px}
.rl-btn{border:0;min-height:42px;border-radius:11px;padding:0 15px;font-size:11px;font-weight:850;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;gap:7px;text-decoration:none;transition:transform .16s,box-shadow .16s,background .16s;white-space:nowrap}
.rl-btn:hover{transform:translateY(-1px)}.rl-btn-primary{color:#fff;background:linear-gradient(135deg,#7665d2,#5140a5);box-shadow:0 6px 14px rgba(105,87,200,.18)}.rl-btn-primary:hover{box-shadow:0 9px 18px rgba(105,87,200,.25)}
.rl-btn-light{background:#f0eef7;color:#625b80;border:1px solid #e8e5f1}
.rl-table-wrap{width:100%;overflow-x:auto;border-radius:0 0 var(--rl-radius) var(--rl-radius)}
.rl-orders-table{width:100%;border-collapse:separate;border-spacing:0;min-width:1120px}
.rl-orders-table thead th{background:#fbfaff;color:#8b879e;font-size:9px;font-weight:850;letter-spacing:.8px;text-transform:uppercase;padding:14px 14px;text-align:left;border-bottom:1px solid var(--rl-line);white-space:nowrap}
.rl-orders-table tbody td{padding:16px 14px;border-bottom:1px solid #f0eef6;vertical-align:top;font-size:11px;background:#fff}
.rl-orders-table tbody tr:last-child td{border-bottom:0}.rl-orders-table tbody tr:hover td{background:#fdfcff}
.rl-order-number{color:#5140a5;font-size:12px;font-weight:850;display:block;letter-spacing:.1px}
.rl-order-date{color:#9692a7;display:block;font-size:10px;margin-top:5px;white-space:nowrap}
.rl-customer-name{color:#302d47;font-weight:850;font-size:12px}.rl-customer-meta{color:#9290a4;font-size:10px;margin-top:5px;line-height:1.55}
.rl-table-pill{display:inline-flex;align-items:center;justify-content:center;background:#f3f1fa;color:#5f577f;border:1px solid #ebe7f7;border-radius:8px;padding:7px 9px;font-weight:850;font-size:10px;white-space:nowrap}
.rl-status,.rl-payment-status{display:inline-flex;align-items:center;gap:6px;border-radius:999px;padding:6px 9px;font-size:9px;font-weight:850;white-space:nowrap}
.rl-status:before,.rl-payment-status:before{content:"";width:5px;height:5px;border-radius:50%;background:currentColor}
.status-pending{background:#fff4df;color:#a96c0a}.status-accepted{background:#eaf2ff;color:#3b6fc0}.status-preparing{background:#f0eaff;color:#7051bd}.status-ready{background:#e5f8ef;color:#23845b}.status-served{background:#e8f6f8;color:#267d8a}.status-completed{background:#e8f6ed;color:#27824d}.status-cancelled{background:#fff0f0;color:#b44b4b}.status-neutral{background:#f1f0f5;color:#777}
.payment-paid{background:#e6f7ed;color:#23804f}.payment-partial{background:#fff4df;color:#a96c0a}.payment-unpaid{background:#fff0f0;color:#b44b4b}.payment-refunded{background:#f0eaff;color:#7051bd}
.rl-items{display:flex;flex-direction:column;gap:7px;min-width:175px;max-width:260px}
.rl-item-line{display:flex;justify-content:space-between;gap:10px;color:#57536c;font-size:10px;line-height:1.4}.rl-item-line strong{color:#302d47;white-space:nowrap}
.rl-item-note{color:#a09caf;font-size:9px;line-height:1.4;margin-top:3px}
.rl-total{font-size:13px;font-weight:900;color:#28243e;white-space:nowrap}
.rl-order-actions{min-width:190px;width:190px}.rl-action-form{display:grid;gap:7px;padding:10px;background:#faf9fd;border:1px solid #efedf5;border-radius:12px}
.rl-action-form+.rl-action-form{margin-top:9px!important}.rl-action-form .rl-control{min-height:36px;padding:7px 9px;font-size:10px}.rl-action-form .rl-btn{min-height:34px;font-size:10px;padding:0 10px;width:100%}

.rl-order-list{display:grid;gap:16px;padding:18px 22px;background:#f8f7fc}
.rl-order-card{background:#fff;border:1px solid #e9e6f2;border-radius:16px;overflow:visible;box-shadow:0 5px 18px rgba(39,31,87,.045);min-width:0}
.rl-order-card-head{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:16px 18px;background:#fcfbff;border-bottom:1px solid #efedf5;border-radius:16px 16px 0 0}
.rl-order-identity{min-width:0}.rl-order-number{font-size:14px}.rl-order-date{font-size:11px}
.rl-order-badges{display:flex;gap:7px;flex-wrap:wrap;justify-content:flex-end}
.rl-order-overview{display:grid;grid-template-columns:1.25fr 1fr 1.15fr 1fr;gap:14px;padding:17px 18px;border-bottom:1px solid #f0eef6}
.rl-overview-block{display:flex;flex-direction:column;align-items:flex-start;gap:4px;min-width:0}
.rl-info-label{font-size:9px;font-weight:850;letter-spacing:.7px;text-transform:uppercase;color:#918ca4}
.rl-overview-block>strong{font-size:12px;color:#302d47;overflow-wrap:anywhere}
.rl-overview-block small{font-size:10px;line-height:1.45;color:#89859b;overflow-wrap:anywhere}
.rl-bill-block .rl-total{font-size:17px;color:#28243e}
.rl-order-items-section{padding:15px 18px;border-bottom:1px solid #f0eef6}
.rl-section-heading{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:10px}
.rl-section-heading strong,.rl-manage-title strong{font-size:11px;color:#39354f;font-weight:850}
.rl-section-heading span{font-size:10px;color:#8c879f;background:#f3f1f9;border-radius:20px;padding:4px 8px}
.rl-order-item-list{display:grid;gap:7px}
.rl-order-item{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;padding:9px 11px;background:#faf9fd;border:1px solid #f0eef6;border-radius:9px}
.rl-order-item-name{display:flex;align-items:baseline;gap:9px;flex-wrap:wrap;min-width:0}
.rl-order-item-name strong{font-size:11px;color:#4b4760}.rl-order-item-name span{font-size:10px;color:#7d7891;background:#efedf6;border-radius:6px;padding:3px 6px}
.rl-order-item-name small{flex-basis:100%;font-size:10px;color:#9a7690}.rl-item-price{font-size:11px;color:#302d47;white-space:nowrap}
.rl-no-items{font-size:11px;color:#9994a8;margin:0}.rl-order-note{max-width:none;margin-top:10px;padding:8px 10px;background:#fff9ed;border-radius:8px;color:#94733c;font-size:10px}
.rl-order-manage{padding:15px 18px 18px;background:#fdfcff;border-radius:0 0 16px 16px}
.rl-manage-title{display:flex;flex-direction:column;gap:3px;margin-bottom:11px}.rl-manage-title span{font-size:10px;color:#8f8aa2}
.rl-manage-forms{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.rl-action-form{padding:12px;background:#fff;border:1px solid #eae7f3;border-radius:11px}
.rl-action-form label{font-size:9px;font-weight:850;letter-spacing:.45px;text-transform:uppercase;color:#817b96;margin-bottom:-2px}
.rl-action-form .rl-control{min-height:39px;font-size:11px}.rl-action-form .rl-btn{min-height:38px;font-size:10px}
.rl-action-form+.rl-action-form{margin-top:0!important}
.rl-empty{text-align:center;padding:62px 20px;color:#8b879e}.rl-empty-icon{font-size:30px;margin-bottom:12px;color:#a49bcf}.rl-empty h3{color:#302d47;font-size:16px;margin:0 0 7px}.rl-empty p{margin:0;font-size:12px}
.rl-pagination{display:flex;justify-content:space-between;align-items:center;gap:14px;padding:17px 23px;border-top:1px solid var(--rl-line);color:#8b879e;font-size:11px}
.rl-page-links{display:flex;gap:6px;flex-wrap:wrap}.rl-page-link{min-width:34px;height:34px;display:grid;place-items:center;border-radius:9px;color:#6b6684;background:#f4f2fa;text-decoration:none;font-weight:850;border:1px solid transparent}.rl-page-link:hover{border-color:#dcd5fa}.rl-page-link.active{background:var(--rl-primary);color:#fff}
.rl-alert{border-radius:12px;padding:13px 16px;margin-bottom:18px;font-size:12px;font-weight:750}.rl-alert-success{background:#eaf8ef;color:#247c4d;border:1px solid #d2efdd}.rl-alert-error{background:#fff0f0;color:#a83f3f;border:1px solid #f5dada}
.rl-order-note{margin-top:8px;color:#8f8aa2;font-size:9px;max-width:180px;line-height:1.45}
/* Custom select: native control remains the submitted form value. */
.rl-select-native{position:absolute!important;width:1px!important;height:1px!important;opacity:0!important;pointer-events:none!important;clip:rect(0,0,0,0)!important;overflow:hidden!important}
.rl-select-wrap{position:relative;width:100%;min-width:0}
.rl-select-trigger{width:100%;min-height:42px;padding:9px 34px 9px 12px;border:1px solid #e3e0ee;border-radius:11px;background:#fff;color:#302d47;font-family:inherit;font-size:12px;font-weight:650;line-height:1.3;text-align:left;position:relative;cursor:pointer;display:flex;align-items:center;overflow:hidden}
.rl-select-trigger:after{content:"";position:absolute;right:13px;top:50%;width:7px;height:7px;border-right:1.7px solid #77718f;border-bottom:1.7px solid #77718f;transform:translateY(-70%) rotate(45deg);transition:transform .15s}
.rl-select-trigger[aria-expanded="true"]{border-color:#8a7bdd;box-shadow:0 0 0 3px rgba(105,87,200,.10)}
.rl-select-trigger[aria-expanded="true"]:after{transform:translateY(-25%) rotate(225deg)}
.rl-action-form .rl-select-trigger{min-height:36px;padding:7px 30px 7px 9px;font-size:10px;border-radius:9px}
.rl-select-menu{position:fixed;z-index:99999;display:none;max-height:min(320px,calc(100dvh - 20px));overflow-y:auto;overscroll-behavior:contain;background:#fff;border:1px solid #e7e2f5;border-radius:12px;padding:5px;box-shadow:0 16px 42px rgba(32,25,74,.19);scrollbar-width:thin}
.rl-select-menu.is-open{display:block}
.rl-select-option{width:100%;border:0;background:transparent;color:#4c4862;text-align:left;padding:10px 11px;border-radius:8px;font-size:12px;font-weight:650;cursor:pointer;display:flex;align-items:center;justify-content:space-between;gap:12px}
.rl-select-option:hover,.rl-select-option:focus{outline:none;background:#f4f1ff;color:#5140a5}
.rl-select-option[aria-selected="true"]{background:#eeeaff;color:#5140a5;font-weight:850}
.rl-select-option[aria-selected="true"]:after{content:"✓";font-weight:900}
.rl-action-form .rl-select-option{font-size:11px;padding:9px}
@media(max-width:1200px){.rl-stats-grid{grid-template-columns:repeat(3,minmax(0,1fr))}.rl-filters{grid-template-columns:minmax(190px,1.3fr) minmax(145px,.8fr) minmax(145px,.8fr) auto}}
@media(max-width:850px){.rl-filters{grid-template-columns:1fr 1fr}.rl-filter-actions{grid-column:1/-1}.rl-filter-actions .rl-btn{flex:1}.rl-order-overview{grid-template-columns:1fr 1fr}.rl-manage-forms{grid-template-columns:1fr 1fr}}
@media(max-width:640px){
 .rl-order-list{padding:11px;gap:12px}
 .rl-order-card-head{padding:13px;align-items:flex-start;flex-direction:column;gap:9px}
 .rl-order-badges{justify-content:flex-start}
 .rl-order-overview{grid-template-columns:1fr 1fr;gap:13px;padding:13px}
 .rl-order-items-section{padding:13px}
 .rl-order-manage{padding:13px}
 .rl-manage-forms{grid-template-columns:1fr;gap:9px}
 .rl-action-form{padding:11px}

 .restaurant-orders-page{padding:15px 0 28px}
 .rl-page-heading{align-items:flex-start;margin-bottom:17px;gap:10px}
 .rl-page-heading h1{font-size:25px}.rl-page-heading p{font-size:12px;max-width:290px}
 .rl-heading-icon{width:45px;height:45px;border-radius:14px;font-size:19px}
 .rl-stats-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:9px;margin-bottom:16px}
 .rl-stat-card{padding:13px;border-radius:13px}.rl-stat-top{font-size:10px}.rl-stat-icon{width:29px;height:29px;border-radius:9px;font-size:12px}
 .rl-stat-value{font-size:20px;margin-top:10px}.rl-stat-foot{font-size:9px}
 .rl-panel{border-radius:15px}.rl-panel-header{padding:16px 14px;align-items:flex-start}.rl-panel-header h2{font-size:15px}.rl-panel-header p{font-size:10px;line-height:1.45}
 .rl-order-count{font-size:10px;padding:6px 8px}
 .rl-filters{grid-template-columns:1fr;padding:14px;gap:11px}
 .rl-filter-actions{grid-column:auto;display:grid;grid-template-columns:1fr 1fr}
 .rl-filter-actions .rl-btn{width:100%;padding:0 9px}
 .rl-table-wrap{overflow:visible;padding:11px;background:#f8f7fc;border-radius:0 0 15px 15px}
 .rl-orders-table{display:block;min-width:0;width:100%}
 .rl-orders-table thead{display:none}
 .rl-orders-table tbody{display:grid;gap:12px}
 .rl-orders-table tbody tr{display:block;background:#fff;border:1px solid #eae7f3;border-radius:14px;overflow:visible;box-shadow:0 5px 16px rgba(39,31,87,.045)}
 .rl-orders-table tbody tr:hover td{background:#fff}
 .rl-orders-table tbody td{display:grid;grid-template-columns:minmax(82px,29%) minmax(0,1fr);gap:10px;padding:11px 12px;border-bottom:1px solid #f1eff6;font-size:11px;min-width:0;overflow-wrap:anywhere}
 .rl-orders-table tbody td:before{content:attr(data-label);color:#89849d;font-size:9px;font-weight:850;text-transform:uppercase;letter-spacing:.55px;padding-top:2px}
 .rl-orders-table tbody td:first-child{background:#fbfaff;border-radius:13px 13px 0 0}
 .rl-orders-table tbody td:last-child{border-bottom:0;display:block;padding:12px}
 .rl-orders-table tbody td:last-child:before{display:block;margin-bottom:9px}
 .rl-order-date{white-space:normal}.rl-items{min-width:0;max-width:none;width:100%}
 .rl-item-line{font-size:10px}.rl-order-actions{width:auto;min-width:0}
 .rl-action-form{padding:10px;grid-template-columns:1fr;gap:7px}
 .rl-action-form+.rl-action-form{margin-top:9px!important}
 .rl-action-form .rl-btn{min-height:38px;font-size:10px}
 .rl-pagination{padding:14px;flex-direction:column;align-items:flex-start}
 .rl-page-links{width:100%}
 .rl-select-menu{max-height:min(280px,calc(100dvh - 16px));border-radius:11px}
}
@media(max-width:370px){
 .rl-orders-table tbody td{grid-template-columns:75px minmax(0,1fr);gap:7px;padding:10px}
 .rl-stat-card{padding:11px}.rl-stat-value{font-size:18px}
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
            <div class="rl-order-list">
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
                    <article class="rl-order-card">
                        <div class="rl-order-card-head">
                            <div class="rl-order-identity">
                                <span class="rl-order-number"><?= restaurantOrderEscape($order['order_number']) ?></span>
                                <span class="rl-order-date">Placed <?= restaurantOrderEscape(date('d M Y, h:i A', strtotime((string)$order['created_at']))) ?></span>
                            </div>
                            <div class="rl-order-badges">
                                <span class="rl-status <?= restaurantOrderStatusClass($orderStatus) ?>"><?= restaurantOrderEscape($allowedOrderStatusLabels[$orderStatus] ?? ucfirst($orderStatus)) ?></span>
                                <span class="rl-payment-status <?= restaurantPaymentStatusClass($paymentStatus) ?>"><?= restaurantOrderEscape($allowedPaymentStatusLabels[$paymentStatus] ?? ucfirst($paymentStatus)) ?></span>
                            </div>
                        </div>

                        <div class="rl-order-overview">
                            <div class="rl-overview-block">
                                <span class="rl-info-label">Customer</span>
                                <strong><?= restaurantOrderEscape($order['customer_name'] ?: 'Guest') ?></strong>
                                <small><?= restaurantOrderEscape($order['customer_phone'] ?: 'Phone not provided') ?></small>
                                <small><?= $customerType === 'HOTEL_GUEST' ? 'Hotel Guest' : 'Walk-in Guest' ?><?php if (!empty($order['room_id'])): ?> · Room <?= restaurantOrderEscape($order['room_id']) ?><?php endif; ?></small>
                            </div>
                            <div class="rl-overview-block">
                                <span class="rl-info-label">Dining Location</span>
                                <strong><?= restaurantOrderEscape($tableLabel) ?></strong>
                                <small><?= !empty($order['table_name']) ? restaurantOrderEscape($order['table_name']) : 'Restaurant table' ?></small>
                            </div>
                            <div class="rl-overview-block rl-bill-block">
                                <span class="rl-info-label">Order Total</span>
                                <strong class="rl-total"><?= restaurantOrderMoney($order['total_amount']) ?></strong>
                                <small>Subtotal <?= restaurantOrderMoney($order['subtotal']) ?> · Tax <?= restaurantOrderMoney($order['tax_amount']) ?></small>
                                <?php if ((float)$order['discount_amount'] > 0): ?><small>Discount <?= restaurantOrderMoney($order['discount_amount']) ?></small><?php endif; ?>
                            </div>
                            <div class="rl-overview-block">
                                <span class="rl-info-label">Payment Method</span>
                                <strong><?= restaurantOrderEscape($allowedPaymentModeLabels[$order['payment_mode'] ?? ''] ?? ucfirst((string)($order['payment_mode'] ?? 'Not set'))) ?></strong>
                                <small>Current payment status shown above</small>
                            </div>
                        </div>

                        <div class="rl-order-items-section">
                            <div class="rl-section-heading"><strong>Items in this order</strong><span><?= count($itemRows) ?> <?= count($itemRows) === 1 ? 'item' : 'items' ?></span></div>
                            <?php if (!$itemRows): ?>
                                <p class="rl-no-items">No item details available.</p>
                            <?php else: ?>
                                <div class="rl-order-item-list">
                                    <?php foreach ($itemRows as $item): ?>
                                        <div class="rl-order-item">
                                            <div class="rl-order-item-name"><strong><?= restaurantOrderEscape($item['item_name']) ?></strong><span>Qty: <?= (int)$item['quantity'] ?></span>
                                                <?php if (!empty($item['special_instructions'])): ?><small>Item note: <?= restaurantOrderEscape($item['special_instructions']) ?></small><?php endif; ?>
                                            </div>
                                            <strong class="rl-item-price"><?= restaurantOrderMoney($item['line_total']) ?></strong>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($order['special_instructions'])): ?>
                                <div class="rl-order-note"><strong>Customer note:</strong> <?= restaurantOrderEscape($order['special_instructions']) ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="rl-order-manage">
                            <div class="rl-manage-title"><strong>Update this order</strong><span>Choose the new status or payment details, then save.</span></div>
                            <div class="rl-manage-forms">
                                <form method="POST" class="rl-action-form">
                                    <input type="hidden" name="csrf_token" value="<?= restaurantOrderEscape($csrfToken) ?>">
                                    <input type="hidden" name="action" value="update_order_status">
                                    <input type="hidden" name="order_id" value="<?= $orderId ?>">
                                    <input type="hidden" name="return_search" value="<?= restaurantOrderEscape($search) ?>">
                                    <input type="hidden" name="return_status" value="<?= restaurantOrderEscape($statusFilter) ?>">
                                    <input type="hidden" name="return_payment" value="<?= restaurantOrderEscape($paymentFilter) ?>">
                                    <input type="hidden" name="return_page" value="<?= $page ?>">
                                    <label>Order progress</label>
                                    <select name="order_status" class="rl-control" aria-label="Order status">
                                        <?php foreach ($allowedOrderStatuses as $status): ?>
                                            <option value="<?= restaurantOrderEscape($status) ?>" <?= $orderStatus === $status ? 'selected' : '' ?>><?= restaurantOrderEscape($allowedOrderStatusLabels[$status]) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input type="text" name="status_note" class="rl-control" maxlength="255" placeholder="Optional note (e.g. delayed by 10 min)">
                                    <button type="submit" class="rl-btn rl-btn-primary">Save Order Status</button>
                                </form>

                                <form method="POST" class="rl-action-form">
                                    <input type="hidden" name="csrf_token" value="<?= restaurantOrderEscape($csrfToken) ?>">
                                    <input type="hidden" name="action" value="update_payment">
                                    <input type="hidden" name="order_id" value="<?= $orderId ?>">
                                    <input type="hidden" name="return_search" value="<?= restaurantOrderEscape($search) ?>">
                                    <input type="hidden" name="return_status" value="<?= restaurantOrderEscape($statusFilter) ?>">
                                    <input type="hidden" name="return_payment" value="<?= restaurantOrderEscape($paymentFilter) ?>">
                                    <input type="hidden" name="return_page" value="<?= $page ?>">
                                    <label>Payment status</label>
                                    <select name="payment_status" class="rl-control" aria-label="Payment status">
                                        <?php foreach ($allowedPaymentStatuses as $status): ?>
                                            <option value="<?= restaurantOrderEscape($status) ?>" <?= $paymentStatus === $status ? 'selected' : '' ?>><?= restaurantOrderEscape($allowedPaymentStatusLabels[$status]) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <label>Payment method</label>
                                    <select name="payment_mode" class="rl-control" aria-label="Payment mode">
                                        <?php foreach ($allowedPaymentModes as $mode): ?>
                                            <option value="<?= restaurantOrderEscape($mode) ?>" <?= ($order['payment_mode'] ?? '') === $mode ? 'selected' : '' ?>><?= restaurantOrderEscape($allowedPaymentModeLabels[$mode]) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="rl-btn rl-btn-light">Save Payment Details</button>
                                </form>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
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

<script>
(function () {
    'use strict';

    const selects = Array.from(document.querySelectorAll('.restaurant-orders-page select.rl-control'));
    if (!selects.length) return;

    let active = null;

    function closeActive() {
        if (!active) return;
        active.trigger.setAttribute('aria-expanded', 'false');
        active.menu.classList.remove('is-open');
        active = null;
    }

    function positionMenu(state) {
        if (!state || !state.menu.classList.contains('is-open')) return;
        const rect = state.trigger.getBoundingClientRect();
        const viewportWidth = document.documentElement.clientWidth;
        const viewportHeight = window.visualViewport ? window.visualViewport.height : window.innerHeight;
        const viewportTop = window.visualViewport ? window.visualViewport.offsetTop : 0;
        const gap = 6;
        const margin = 8;
        const width = Math.min(Math.max(rect.width, 170), viewportWidth - margin * 2);
        const spaceBelow = viewportTop + viewportHeight - rect.bottom - gap - margin;
        const spaceAbove = rect.top - viewportTop - gap - margin;
        const estimated = Math.min(state.menu.scrollHeight || 240, 300);
        const openAbove = spaceBelow < Math.min(estimated, 190) && spaceAbove > spaceBelow;
        const maxHeight = Math.max(110, Math.min(300, openAbove ? spaceAbove : spaceBelow));
        let left = Math.min(Math.max(margin, rect.left), viewportWidth - width - margin);
        let top = openAbove
            ? Math.max(viewportTop + margin, rect.top - Math.min(estimated, maxHeight) - gap)
            : Math.min(rect.bottom + gap, viewportTop + viewportHeight - maxHeight - margin);

        state.menu.style.width = width + 'px';
        state.menu.style.left = left + 'px';
        state.menu.style.top = top + 'px';
        state.menu.style.maxHeight = maxHeight + 'px';
    }

    function refresh(state) {
        const selected = state.select.options[state.select.selectedIndex];
        state.trigger.textContent = selected ? selected.textContent.trim() : 'Select';
        state.options.forEach((button, index) => {
            button.setAttribute('aria-selected', index === state.select.selectedIndex ? 'true' : 'false');
        });
    }

    function openMenu(state) {
        if (active && active !== state) closeActive();
        active = state;
        state.menu.classList.add('is-open');
        state.trigger.setAttribute('aria-expanded', 'true');
        positionMenu(state);
        const selected = state.options[state.select.selectedIndex] || state.options[0];
        if (selected) selected.focus({preventScroll:true});
    }

    selects.forEach((select, index) => {
        const wrap = document.createElement('div');
        wrap.className = 'rl-select-wrap';
        select.parentNode.insertBefore(wrap, select);
        wrap.appendChild(select);
        select.classList.add('rl-select-native');

        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'rl-select-trigger';
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');
        trigger.setAttribute('aria-label', select.getAttribute('aria-label') || select.name || 'Choose an option');
        wrap.appendChild(trigger);

        const menu = document.createElement('div');
        menu.className = 'rl-select-menu';
        menu.setAttribute('role', 'listbox');
        menu.setAttribute('aria-label', select.getAttribute('aria-label') || select.name || 'Options');
        document.body.appendChild(menu);

        const state = {select, trigger, menu, options:[]};

        Array.from(select.options).forEach((option, optionIndex) => {
            const item = document.createElement('button');
            item.type = 'button';
            item.className = 'rl-select-option';
            item.textContent = option.textContent.trim();
            item.setAttribute('role', 'option');
            item.setAttribute('aria-selected', option.selected ? 'true' : 'false');
            item.disabled = option.disabled;
            item.addEventListener('click', () => {
                select.selectedIndex = optionIndex;
                select.dispatchEvent(new Event('change', {bubbles:true}));
                refresh(state);
                closeActive();
                trigger.focus({preventScroll:true});
            });
            item.addEventListener('keydown', event => {
                if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                    event.preventDefault();
                    const direction = event.key === 'ArrowDown' ? 1 : -1;
                    const next = (optionIndex + direction + state.options.length) % state.options.length;
                    state.options[next].focus();
                } else if (event.key === 'Escape') {
                    event.preventDefault();
                    closeActive();
                    trigger.focus({preventScroll:true});
                } else if (event.key === 'Tab') {
                    closeActive();
                }
            });
            menu.appendChild(item);
            state.options.push(item);
        });

        trigger.addEventListener('click', () => {
            if (active === state) {
                closeActive();
            } else {
                openMenu(state);
            }
        });
        trigger.addEventListener('keydown', event => {
            if (event.key === 'ArrowDown' || event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                openMenu(state);
            }
        });
        select.addEventListener('change', () => refresh(state));
        refresh(state);
    });

    document.addEventListener('click', event => {
        if (!active) return;
        if (active.trigger.contains(event.target) || active.menu.contains(event.target)) return;
        closeActive();
    });

    document.addEventListener('keydown', event => {
        if (event.key === 'Escape') closeActive();
    });

    window.addEventListener('resize', () => positionMenu(active), {passive:true});
    window.addEventListener('scroll', () => positionMenu(active), {passive:true, capture:true});
    if (window.visualViewport) {
        window.visualViewport.addEventListener('resize', () => positionMenu(active), {passive:true});
        window.visualViewport.addEventListener('scroll', () => positionMenu(active), {passive:true});
    }
})();
</script>

<?php
require_once __DIR__ . '/../../admin/includes/footer.php';
?>