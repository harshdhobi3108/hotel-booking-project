<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HOTEL LUX - KITCHEN DISPLAY SYSTEM
|--------------------------------------------------------------------------
| File: restaurant/kitchen/index.php
| - Active kitchen orders
| - Order status workflow: pending -> accepted -> preparing -> ready
| - Special instructions and item-level notes
| - Status history logging
| - Redesigned premium light/purple kitchen display UI
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../../admin/includes/auth_check.php';

if (!function_exists('hotelLuxRequirePermission')) {
    http_response_code(403);
    exit('Access denied.');
}

hotelLuxRequirePermission('restaurant_kitchen');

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

if (empty($_SESSION['restaurant_kitchen_csrf'])) {
    $_SESSION['restaurant_kitchen_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['restaurant_kitchen_csrf'];
$adminId = (int)($_SESSION['admin_id'] ?? 0);

$kitchenStatuses = ['pending', 'accepted', 'preparing', 'ready'];

$statusLabels = [
    'pending'   => 'New Order',
    'accepted'  => 'Accepted',
    'preparing' => 'Preparing',
    'ready'     => 'Ready',
];

function kitchenEscape(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function kitchenStatusClass(string $status): string
{
    return match ($status) {
        'pending'   => 'k-status-new',
        'accepted'  => 'k-status-accepted',
        'preparing' => 'k-status-preparing',
        'ready'     => 'k-status-ready',
        default     => 'k-status-neutral',
    };
}

function kitchenFlash(string $type, string $message): void
{
    $_SESSION['restaurant_kitchen_flash'] = [
        'type' => $type,
        'message' => $message,
    ];
}

function kitchenRedirect(): never
{
    header('Location: index.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| ORDER STATUS ACTION
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = (string)($_POST['csrf_token'] ?? '');

    if (!hash_equals($csrfToken, $postedToken)) {
        kitchenFlash('error', 'Security verification failed. Please try again.');
        kitchenRedirect();
    }

    $orderId = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT);
    $newStatus = (string)($_POST['new_status'] ?? '');

    if (!$orderId || $orderId < 1 || !in_array($newStatus, $kitchenStatuses, true)) {
        kitchenFlash('error', 'Invalid order or status.');
        kitchenRedirect();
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
        $order = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$order) {
            throw new RuntimeException('Order not found.');
        }

        $oldStatus = (string)$order['order_status'];

        $validTransitions = [
            'pending'   => ['accepted'],
            'accepted'  => ['preparing'],
            'preparing' => ['ready'],
            'ready'     => [],
        ];

        if (!in_array($newStatus, $validTransitions[$oldStatus] ?? [], true)) {
            throw new RuntimeException('This order cannot be moved to that status.');
        }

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

        $conn->commit();
        kitchenFlash('success', 'Order updated to ' . ($statusLabels[$newStatus] ?? $newStatus) . '.');
    } catch (Throwable $e) {
        $conn->rollback();
        kitchenFlash('error', $e->getMessage() ?: 'Unable to update order.');
    }

    kitchenRedirect();
}

/*
|--------------------------------------------------------------------------
| FETCH ACTIVE ORDERS
|--------------------------------------------------------------------------
*/

$orders = [];

$sql = "
    SELECT
        o.id,
        o.order_number,
        o.table_id,
        o.customer_type,
        o.customer_name,
        o.room_id,
        o.order_status,
        o.special_instructions,
        o.created_at,
        t.table_number,
        t.table_name
    FROM restaurant_orders o
    LEFT JOIN restaurant_tables t ON t.id = o.table_id
    WHERE o.order_status IN ('pending', 'accepted', 'preparing', 'ready')
    ORDER BY
        FIELD(o.order_status, 'pending', 'accepted', 'preparing', 'ready'),
        o.created_at ASC,
        o.id ASC
";

$result = $conn->query($sql);

while ($row = $result->fetch_assoc()) {
    $orders[] = $row;
}

$orderItems = [];

if ($orders) {
    $orderIds = array_map(static fn(array $order): int => (int)$order['id'], $orders);
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));

    $itemsSql = "
        SELECT
            restaurant_order_id,
            item_name,
            quantity,
            special_instructions
        FROM restaurant_order_items
        WHERE restaurant_order_id IN ($placeholders)
        ORDER BY id ASC
    ";

    $itemsStmt = $conn->prepare($itemsSql);
    $types = str_repeat('i', count($orderIds));
    $itemsStmt->bind_param($types, ...$orderIds);
    $itemsStmt->execute();

    $itemsResult = $itemsStmt->get_result();

    while ($item = $itemsResult->fetch_assoc()) {
        $orderItems[(int)$item['restaurant_order_id']][] = $item;
    }

    $itemsStmt->close();
}

/*
|--------------------------------------------------------------------------
| SUMMARY
|--------------------------------------------------------------------------
*/

$counts = [
    'pending' => 0,
    'accepted' => 0,
    'preparing' => 0,
    'ready' => 0,
];

foreach ($orders as $order) {
    $status = (string)$order['order_status'];

    if (isset($counts[$status])) {
        $counts[$status]++;
    }
}

$flash = $_SESSION['restaurant_kitchen_flash'] ?? null;
unset($_SESSION['restaurant_kitchen_flash']);

require_once __DIR__ . '/../../admin/includes/header.php';
?>

<style>
/* =========================================================
   HOTEL LUX — KITCHEN DISPLAY REDESIGN
   Light surface · Premium purple · Clear kitchen workflow
========================================================= */

.kitchen-page {
    --k-ink: #242139;
    --k-muted: #858198;
    --k-line: #e8e4f1;
    --k-purple: #6554c0;
    --k-purple-dark: #4d3b9c;
    --k-surface: #ffffff;
    --k-page: #f6f4fb;

    color: var(--k-ink);
    padding: 22px 0 42px;
}

.kitchen-page,
.kitchen-page * {
    box-sizing: border-box;
}

.kitchen-page button,
.kitchen-page input {
    font: inherit;
}

/* Header */

.k-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 24px;
    padding: 25px 28px;
    margin-bottom: 22px;
    background: linear-gradient(115deg, #ffffff 0%, #fbfaff 68%, #f2efff 100%);
    border: 1px solid var(--k-line);
    border-radius: 20px;
    box-shadow: 0 8px 28px rgba(42, 31, 91, .045);
}

.k-header-main {
    min-width: 0;
}

.k-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    color: var(--k-purple);
    font-size: 10px;
    font-weight: 850;
    letter-spacing: 1.7px;
    text-transform: uppercase;
    margin-bottom: 10px;
}

.k-eyebrow::before {
    content: "";
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #8b7ce0;
    box-shadow: 0 0 0 4px #efebff;
}

.k-header h1 {
    margin: 0;
    color: var(--k-ink);
    font-size: clamp(26px, 3vw, 35px);
    line-height: 1.15;
    font-weight: 850;
    letter-spacing: -1.1px;
}

.k-header p {
    margin: 9px 0 0;
    color: var(--k-muted);
    font-size: 13px;
}

.k-header-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 10px;
    flex-wrap: wrap;
}

.k-refresh-control {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    min-height: 42px;
    padding: 0 13px;
    color: #68627d;
    background: #fff;
    border: 1px solid #e5e0f0;
    border-radius: 11px;
    font-size: 11px;
    font-weight: 750;
    white-space: nowrap;
    cursor: pointer;
}

.k-refresh-control input {
    width: 15px;
    height: 15px;
    accent-color: var(--k-purple);
    cursor: pointer;
}

.k-refresh-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 42px;
    padding: 0 17px;
    color: #fff;
    background: linear-gradient(135deg, #7565d1, #51409f);
    border: 0;
    border-radius: 11px;
    font-size: 11px;
    font-weight: 850;
    cursor: pointer;
    box-shadow: 0 7px 16px rgba(101, 84, 192, .2);
    transition: transform .18s ease, box-shadow .18s ease;
}

.k-refresh-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 20px rgba(101, 84, 192, .26);
}

/* Summary tiles */

.k-summary {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 27px;
}

.k-summary-card {
    position: relative;
    overflow: hidden;
    min-height: 116px;
    padding: 19px 20px;
    background: var(--k-surface);
    border: 1px solid var(--k-line);
    border-radius: 16px;
    box-shadow: 0 7px 24px rgba(42, 31, 91, .035);
}

.k-summary-card::after {
    content: "";
    position: absolute;
    top: 0;
    left: 0;
    width: 4px;
    height: 100%;
    background: var(--tile-color, #6554c0);
}

.k-summary-label {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    color: #77728b;
    font-size: 11px;
    font-weight: 800;
}

.k-summary-count {
    margin-top: 12px;
    color: var(--k-ink);
    font-size: 31px;
    line-height: 1;
    font-weight: 850;
    letter-spacing: -1px;
    font-variant-numeric: tabular-nums;
}

.k-summary-dot {
    width: 9px;
    height: 9px;
    border-radius: 50%;
    background: currentColor;
    box-shadow: 0 0 0 4px var(--dot-halo, #f1edff);
}

.k-summary-new {
    --tile-color: #d49a38;
    --dot-halo: #fff4df;
    color: #b87912;
}

.k-summary-accepted {
    --tile-color: #5787d2;
    --dot-halo: #eaf2ff;
    color: #4776c5;
}

.k-summary-preparing {
    --tile-color: #8065ca;
    --dot-halo: #f0eaff;
    color: #7455bd;
}

.k-summary-ready {
    --tile-color: #35a575;
    --dot-halo: #e5f8ef;
    color: #25835b;
}

/* Flash message */

.k-alert {
    padding: 13px 16px;
    margin-bottom: 18px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 750;
}

.k-alert-success {
    color: #247b4c;
    background: #eaf8ef;
    border: 1px solid #d2efdd;
}

.k-alert-error {
    color: #a83f3f;
    background: #fff0f0;
    border: 1px solid #f5dada;
}

/* Board title and active count */

.k-board-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    margin: 0 0 16px;
}

.k-board-title-wrap {
    display: flex;
    align-items: center;
    gap: 11px;
}

.k-board-heading h2 {
    margin: 0;
    color: var(--k-ink);
    font-size: 18px;
    font-weight: 850;
    letter-spacing: -.35px;
}

.k-board-live {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 8px;
    color: #8b6b24;
    background: #fff7e6;
    border: 1px solid #f5e6c2;
    border-radius: 7px;
    font-size: 9px;
    font-weight: 850;
    letter-spacing: .6px;
    text-transform: uppercase;
}

.k-board-live::before {
    content: "";
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: #d8a23e;
}

.k-board-count {
    padding: 8px 12px;
    color: #64558e;
    background: #f0edfa;
    border: 1px solid #e5def8;
    border-radius: 10px;
    font-size: 11px;
    font-weight: 800;
    white-space: nowrap;
}

/* Ticket grid */

.k-orders-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 18px;
    align-items: stretch;
}

.k-order-card {
    --ticket-color: #6554c0;
    position: relative;
    display: flex;
    flex-direction: column;
    min-width: 0;
    overflow: hidden;
    background: #fff;
    border: 1px solid var(--k-line);
    border-radius: 17px;
    box-shadow: 0 8px 26px rgba(42, 31, 91, .045);
    transition: transform .18s ease, box-shadow .18s ease;
}

.k-order-card::before {
    content: "";
    position: absolute;
    z-index: 1;
    top: 0;
    left: 0;
    width: 100%;
    height: 4px;
    background: var(--ticket-color);
}

.k-order-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 14px 32px rgba(42, 31, 91, .09);
}

.k-order-card.status-pending {
    --ticket-color: #d49a38;
}

.k-order-card.status-accepted {
    --ticket-color: #5787d2;
}

.k-order-card.status-preparing {
    --ticket-color: #8065ca;
}

.k-order-card.status-ready {
    --ticket-color: #35a575;
}

/* Ticket top */

.k-order-top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    padding: 20px 18px 15px;
    border-bottom: 1px solid #f0edf6;
}

.k-order-number {
    color: #4e3d9e;
    font-size: 14px;
    font-weight: 900;
    letter-spacing: -.2px;
    overflow-wrap: anywhere;
}

.k-order-time {
    display: flex;
    align-items: center;
    gap: 5px;
    margin-top: 6px;
    color: #9893a9;
    font-size: 10px;
    font-weight: 650;
}

.k-order-time::before {
    content: "◷";
    font-size: 12px;
}

/* Status pills */

.k-status {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    flex-shrink: 0;
    height: fit-content;
    padding: 7px 9px;
    border-radius: 8px;
    font-size: 9px;
    font-weight: 900;
    letter-spacing: .25px;
    white-space: nowrap;
}

.k-status::before {
    content: "";
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: currentColor;
}

.k-status-new {
    color: #a96c0a;
    background: #fff4df;
}

.k-status-accepted {
    color: #3b6fc0;
    background: #eaf2ff;
}

.k-status-preparing {
    color: #7051bd;
    background: #f0eaff;
}

.k-status-ready {
    color: #23845b;
    background: #e5f8ef;
}

.k-status-neutral {
    color: #777;
    background: #f1f0f5;
}

/* Guest and table strip */

.k-order-meta {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 13px 18px;
    background: #fbfaff;
    border-bottom: 1px solid #f1eef7;
}

.k-table-name {
    color: #302d47;
    font-size: 13px;
    font-weight: 900;
}

.k-guest-type {
    margin-top: 4px;
    color: #9290a4;
    font-size: 10px;
    font-weight: 650;
}

.k-table-badge {
    max-width: 48%;
    padding: 7px 10px;
    overflow: hidden;
    color: #5e5481;
    background: #f0edfa;
    border: 1px solid #e7e1f6;
    border-radius: 8px;
    font-size: 10px;
    font-weight: 850;
    text-overflow: ellipsis;
    white-space: nowrap;
}

/* Items */

.k-items {
    flex: 1;
    padding: 17px 18px 12px;
}

.k-items-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 8px;
    color: #9994aa;
    font-size: 9px;
    font-weight: 900;
    letter-spacing: 1px;
    text-transform: uppercase;
}

.k-item {
    display: flex;
    align-items: flex-start;
    gap: 11px;
    padding: 11px 0;
    border-bottom: 1px dashed #eeeaf5;
}

.k-item:last-child {
    border-bottom: 0;
}

.k-quantity {
    display: grid;
    place-items: center;
    flex-shrink: 0;
    min-width: 34px;
    height: 34px;
    color: #5d4caf;
    background: #f1effa;
    border: 1px solid #e7e1f7;
    border-radius: 10px;
    font-size: 12px;
    font-weight: 900;
}

.k-item-name {
    color: #302d47;
    font-size: 13px;
    font-weight: 800;
    line-height: 1.45;
    overflow-wrap: anywhere;
}

.k-item-note {
    margin-top: 7px;
    padding: 7px 9px;
    color: #95651c;
    background: #fff8e9;
    border-left: 3px solid #e5bd6b;
    border-radius: 5px 8px 8px 5px;
    font-size: 10px;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

/* Order-level instructions */

.k-special-note {
    margin: 0 18px 14px;
    padding: 12px 13px;
    color: #92651c;
    background: #fff8e9;
    border: 1px solid #f6e7c6;
    border-radius: 10px;
    font-size: 11px;
    line-height: 1.55;
    overflow-wrap: anywhere;
}

.k-special-note strong {
    display: flex;
    align-items: center;
    gap: 6px;
    margin-bottom: 5px;
    color: #8b611c;
    font-size: 9px;
    font-weight: 900;
    letter-spacing: .7px;
    text-transform: uppercase;
}

.k-special-note strong::before {
    content: "!";
    display: grid;
    place-items: center;
    width: 15px;
    height: 15px;
    color: #fff;
    background: #c28b2d;
    border-radius: 50%;
    font-size: 10px;
}

/* Action footer */

.k-card-footer {
    padding: 15px 18px 18px;
    background: #fcfbfe;
    border-top: 1px solid #f0eef6;
}

.k-action-form {
    display: grid;
    gap: 9px;
}

.k-note-input {
    width: 100%;
    min-height: 38px;
    padding: 9px 11px;
    color: #39354f;
    background: #fff;
    border: 1px solid #e5e1ef;
    border-radius: 9px;
    outline: none;
    font-size: 11px;
}

.k-note-input::placeholder {
    color: #aaa5b8;
}

.k-note-input:focus {
    border-color: #8a7bdd;
    box-shadow: 0 0 0 3px rgba(101, 84, 192, .09);
}

.k-action-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    width: 100%;
    min-height: 44px;
    padding: 10px 14px;
    color: #fff;
    background: linear-gradient(135deg, #7160cc, #51409f);
    border: 0;
    border-radius: 10px;
    font-size: 11px;
    font-weight: 900;
    cursor: pointer;
    transition: transform .16s ease, box-shadow .16s ease;
}

.k-action-btn::after {
    content: "→";
    font-size: 15px;
    font-weight: 500;
}

.k-action-btn:hover {
    transform: translateY(-1px);
    box-shadow: 0 8px 17px rgba(101, 84, 192, .2);
}

.k-action-accepted {
    background: linear-gradient(135deg, #5685d2, #3767b2);
}

.k-action-preparing {
    background: linear-gradient(135deg, #8064cf, #5d43a8);
}

.k-action-ready {
    background: linear-gradient(135deg, #35a575, #218257);
}

.k-ready-label {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 42px;
    color: #23845b;
    background: #e5f8ef;
    border: 1px solid #cdeedd;
    border-radius: 10px;
    font-size: 11px;
    font-weight: 850;
}

.k-ready-label::before {
    content: "✓";
    display: grid;
    place-items: center;
    width: 18px;
    height: 18px;
    color: #fff;
    background: #35a575;
    border-radius: 50%;
    font-size: 11px;
}

/* Empty board */

.k-empty {
    padding: 70px 20px;
    text-align: center;
    background: linear-gradient(145deg, #fff, #fbfaff);
    border: 1px dashed #dcd5ef;
    border-radius: 20px;
}

.k-empty-icon {
    display: grid;
    place-items: center;
    width: 66px;
    height: 66px;
    margin: 0 auto 17px;
    color: #25835b;
    background: #eaf8ef;
    border: 1px solid #d2efdd;
    border-radius: 21px;
    font-size: 27px;
    font-weight: 800;
}

.k-empty h3 {
    margin: 0 0 8px;
    color: var(--k-ink);
    font-size: 19px;
    font-weight: 850;
}

.k-empty p {
    margin: 0;
    color: var(--k-muted);
    font-size: 12px;
}

/* Responsive */

@media (max-width: 1200px) {
    .k-orders-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 800px) {
    .k-header {
        align-items: flex-start;
        flex-direction: column;
        padding: 22px;
    }

    .k-header-actions {
        justify-content: flex-start;
        width: 100%;
    }

    .k-summary {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .k-orders-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 480px) {
    .kitchen-page {
        padding-top: 12px;
    }

    .k-header {
        padding: 19px 17px;
        border-radius: 16px;
    }

    .k-header h1 {
        font-size: 27px;
    }

    .k-header-actions {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 8px;
    }

    .k-refresh-control,
    .k-refresh-btn {
        justify-content: center;
        width: 100%;
        padding: 0 9px;
        font-size: 10px;
    }

    .k-summary {
        gap: 9px;
        margin-bottom: 22px;
    }

    .k-summary-card {
        min-height: 100px;
        padding: 15px 14px 15px 17px;
        border-radius: 13px;
    }

    .k-summary-label {
        font-size: 10px;
    }

    .k-summary-count {
        margin-top: 11px;
        font-size: 27px;
    }

    .k-board-heading {
        align-items: flex-start;
    }

    .k-board-heading h2 {
        font-size: 16px;
    }

    .k-board-live {
        display: none;
    }

    .k-board-count {
        padding: 7px 9px;
        font-size: 10px;
    }

    .k-order-card {
        border-radius: 15px;
    }

    .k-order-top {
        padding: 18px 15px 14px;
    }

    .k-order-meta {
        padding: 12px 15px;
    }

    .k-items {
        padding: 15px;
    }

    .k-special-note {
        margin: 0 15px 13px;
    }

    .k-card-footer {
        padding: 13px 15px 15px;
    }

    .k-table-badge {
        max-width: 45%;
    }
}

@media (prefers-reduced-motion: reduce) {
    .k-order-card,
    .k-refresh-btn,
    .k-action-btn {
        transition: none;
    }
}

/* =========================================================
   KITCHEN WORKFLOW CONTROLS — QUICK SCAN & PRIORITY
========================================================= */
.k-toolbar {
    display: grid;
    grid-template-columns: minmax(220px, 1fr) auto;
    gap: 12px;
    align-items: center;
    margin: 0 0 18px;
    padding: 14px;
    background: #fff;
    border: 1px solid var(--k-line);
    border-radius: 15px;
    box-shadow: 0 5px 18px rgba(42, 31, 91, .035);
}
.k-search-wrap { position: relative; min-width: 0; }
.k-search-wrap::before {
    content: "⌕";
    position: absolute;
    left: 13px;
    top: 50%;
    transform: translateY(-53%);
    color: #8c86a2;
    font-size: 22px;
    pointer-events: none;
}
.k-search {
    width: 100%;
    min-height: 43px;
    padding: 10px 13px 10px 39px;
    color: #302d47;
    background: #fbfaff;
    border: 1px solid #e7e2f0;
    border-radius: 10px;
    outline: none;
    font-size: 12px;
}
.k-search:focus { border-color: #8a7bdd; box-shadow: 0 0 0 3px rgba(101,84,192,.09); }
.k-filter-list { display: flex; flex-wrap: wrap; gap: 7px; justify-content: flex-end; }
.k-filter-btn {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    min-height: 38px;
    padding: 0 11px;
    color: #68627d;
    background: #fff;
    border: 1px solid #e8e4f1;
    border-radius: 9px;
    font-size: 10px;
    font-weight: 800;
    cursor: pointer;
    transition: .16s ease;
}
.k-filter-btn:hover { border-color: #b9afe7; color: #51409f; }
.k-filter-btn.is-active { color: #fff; background: #5b49ad; border-color: #5b49ad; box-shadow: 0 4px 11px rgba(91,73,173,.18); }
.k-filter-count {
    display: inline-grid;
    place-items: center;
    min-width: 19px;
    height: 19px;
    padding: 0 5px;
    color: inherit;
    background: rgba(127,116,163,.12);
    border-radius: 6px;
    font-size: 9px;
    font-variant-numeric: tabular-nums;
}
.k-filter-btn.is-active .k-filter-count { background: rgba(255,255,255,.2); }
.k-order-card[hidden] { display: none !important; }
.k-order-card.is-overdue { border-color: #efc5c5; box-shadow: 0 8px 25px rgba(183,70,70,.08); }
.k-order-age {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    margin-top: 7px;
    padding: 5px 8px;
    color: #68627d;
    background: #f5f3fa;
    border-radius: 7px;
    font-size: 9px;
    font-weight: 850;
    font-variant-numeric: tabular-nums;
}
.k-order-age.is-waiting { color: #a56a13; background: #fff4df; }
.k-order-age.is-overdue { color: #a43e3e; background: #fff0f0; }
.k-order-progress {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 4px;
    padding: 0 18px 14px;
}
.k-progress-step { height: 4px; border-radius: 99px; background: #eeebf4; }
.k-progress-step.is-done { background: var(--ticket-color); }
.k-board-tools { display: flex; align-items: center; gap: 9px; color: #8b869d; font-size: 10px; font-weight: 700; }
.k-no-results {
    display: none;
    padding: 35px 18px;
    text-align: center;
    color: #817b94;
    background: #fff;
    border: 1px dashed #dcd5ef;
    border-radius: 15px;
    font-size: 12px;
}
.k-no-results.is-visible { display: block; }
.k-order-customer-label { color: #9690a6; font-size: 9px; font-weight: 800; text-transform: uppercase; letter-spacing: .6px; margin-bottom: 4px; }
.k-order-meta-main { min-width: 0; }
.k-order-meta-main .k-guest-type { line-height: 1.5; }
.k-action-hint { color: #928ca2; font-size: 9px; line-height: 1.4; }
.k-ready-label { cursor: default; }

@media (max-width: 800px) {
    .k-toolbar { grid-template-columns: 1fr; }
    .k-filter-list { justify-content: flex-start; }
}
@media (max-width: 480px) {
    .k-toolbar { padding: 11px; gap: 10px; }
    .k-filter-list { display: grid; grid-template-columns: repeat(2, minmax(0,1fr)); }
    .k-filter-btn { justify-content: center; }
    .k-board-tools { display: none; }
    .k-order-progress { padding-left: 15px; padding-right: 15px; }
}

</style>

<div class="kitchen-page">
    <div class="k-header">
        <div class="k-header-main">
            <div class="k-eyebrow">Restaurant Operations</div>
            <h1>Kitchen Display</h1>
            <p>Manage incoming tickets and keep preparation moving smoothly.</p>
        </div>

        <div class="k-header-actions">
            <label class="k-refresh-control">
                <input type="checkbox" id="k-auto-refresh" checked>
                Auto-refresh · 30 sec
            </label>

            <button type="button" class="k-refresh-btn" onclick="window.location.reload()">
                ↻ Refresh Now
            </button>
        </div>
    </div>

    <?php if (is_array($flash) && !empty($flash['message'])): ?>
        <div class="k-alert <?= ($flash['type'] ?? '') === 'success' ? 'k-alert-success' : 'k-alert-error' ?>">
            <?= kitchenEscape($flash['message']) ?>
        </div>
    <?php endif; ?>

    <div class="k-summary">
        <div class="k-summary-card">
            <div class="k-summary-label k-summary-new">
                <span>New Orders</span>
                <span class="k-summary-dot"></span>
            </div>
            <div class="k-summary-count"><?= number_format($counts['pending']) ?></div>
        </div>

        <div class="k-summary-card">
            <div class="k-summary-label k-summary-accepted">
                <span>Accepted</span>
                <span class="k-summary-dot"></span>
            </div>
            <div class="k-summary-count"><?= number_format($counts['accepted']) ?></div>
        </div>

        <div class="k-summary-card">
            <div class="k-summary-label k-summary-preparing">
                <span>Preparing</span>
                <span class="k-summary-dot"></span>
            </div>
            <div class="k-summary-count"><?= number_format($counts['preparing']) ?></div>
        </div>

        <div class="k-summary-card">
            <div class="k-summary-label k-summary-ready">
                <span>Ready to Serve</span>
                <span class="k-summary-dot"></span>
            </div>
            <div class="k-summary-count"><?= number_format($counts['ready']) ?></div>
        </div>
    </div>

    <div class="k-board-heading">
        <div class="k-board-title-wrap">
            <h2>Active Kitchen Tickets</h2>
            <span class="k-board-live">Live Board</span>
        </div>

        <span class="k-board-count">
            <?= count($orders) ?>
            active <?= count($orders) === 1 ? 'order' : 'orders' ?>
        </span>
    </div>

    <?php if ($orders): ?>
        <div class="k-toolbar" aria-label="Kitchen order filters">
            <div class="k-search-wrap">
                <input type="search" id="k-order-search" class="k-search"
                       placeholder="Search order number, guest, table or item..."
                       autocomplete="off" aria-label="Search kitchen orders">
            </div>
            <div class="k-filter-list" role="group" aria-label="Filter orders by status">
                <button type="button" class="k-filter-btn is-active" data-filter="all">
                    All <span class="k-filter-count"><?= count($orders) ?></span>
                </button>
                <button type="button" class="k-filter-btn" data-filter="pending">
                    New <span class="k-filter-count"><?= $counts['pending'] ?></span>
                </button>
                <button type="button" class="k-filter-btn" data-filter="accepted">
                    Accepted <span class="k-filter-count"><?= $counts['accepted'] ?></span>
                </button>
                <button type="button" class="k-filter-btn" data-filter="preparing">
                    Preparing <span class="k-filter-count"><?= $counts['preparing'] ?></span>
                </button>
                <button type="button" class="k-filter-btn" data-filter="ready">
                    Ready <span class="k-filter-count"><?= $counts['ready'] ?></span>
                </button>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!$orders): ?>
        <div class="k-empty">
            <div class="k-empty-icon">✓</div>
            <h3>Kitchen is all caught up</h3>
            <p>New restaurant orders will appear here automatically.</p>
        </div>
    <?php else: ?>
        <div class="k-orders-grid">
            <?php foreach ($orders as $order): ?>
                <?php
                    $orderId = (int)$order['id'];
                    $status = (string)$order['order_status'];
                    $items = $orderItems[$orderId] ?? [];

                    $tableLabel = !empty($order['table_number'])
                        ? 'Table ' . $order['table_number']
                        : (!empty($order['table_id']) ? 'Table ' . $order['table_id'] : 'No table');

                    $guestType = (string)($order['customer_type'] ?? '') === 'HOTEL_GUEST'
                        ? 'Hotel Guest'
                        : 'Walk-in Guest';

                    $nextStatus = match ($status) {
                        'pending' => 'accepted',
                        'accepted' => 'preparing',
                        'preparing' => 'ready',
                        default => '',
                    };

                    $nextButtonLabel = match ($status) {
                        'pending' => 'Accept Order',
                        'accepted' => 'Start Preparing',
                        'preparing' => 'Mark as Ready',
                        default => '',
                    };

                    $buttonClass = match ($status) {
                        'pending' => 'k-action-accepted',
                        'accepted' => 'k-action-preparing',
                        'preparing' => 'k-action-ready',
                        default => '',
                    };
                ?>

                <article class="k-order-card status-<?= kitchenEscape($status) ?>"
                         data-status="<?= kitchenEscape($status) ?>"
                         data-created-at="<?= (int)strtotime((string)$order['created_at']) ?>"
                         data-search="<?= kitchenEscape(strtolower(
                             (string)$order['order_number'] . ' ' .
                             (string)$order['customer_name'] . ' ' .
                             (string)$tableLabel . ' ' .
                             (string)$guestType . ' ' .
                             implode(' ', array_map(static fn(array $item): string =>
                                 (string)$item['item_name'] . ' ' . (string)($item['special_instructions'] ?? ''),
                                 $items
                             )) . ' ' . (string)($order['special_instructions'] ?? '')
                         )) ?>">

                    <div class="k-order-top">
                        <div>
                            <div class="k-order-number">
                                <?= kitchenEscape($order['order_number']) ?>
                            </div>

                            <div class="k-order-time">
                                <?= kitchenEscape(date('d M · h:i A', strtotime((string)$order['created_at']))) ?>
                            </div>
                            <div class="k-order-age" data-age>Calculating wait time…</div>
                        </div>

                        <span class="k-status <?= kitchenStatusClass($status) ?>">
                            <?= kitchenEscape($statusLabels[$status] ?? ucfirst($status)) ?>
                        </span>
                    </div>

                    <div class="k-order-progress" aria-label="Order progress">
                        <?php foreach (['pending', 'accepted', 'preparing', 'ready'] as $stepIndex => $stepStatus): ?>
                            <span class="k-progress-step <?= array_search($status, ['pending', 'accepted', 'preparing', 'ready'], true) >= $stepIndex ? 'is-done' : '' ?>"></span>
                        <?php endforeach; ?>
                    </div>

                    <div class="k-order-meta">
                        <div>
                            <div class="k-table-name"><?= kitchenEscape($tableLabel) ?></div>
                            <div class="k-guest-type">
                                <?= kitchenEscape($guestType) ?>

                                <?php if (!empty($order['room_id'])): ?>
                                    · Room <?= kitchenEscape($order['room_id']) ?>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php if (!empty($order['customer_name'])): ?>
                            <span class="k-table-badge">
                                <?= kitchenEscape($order['customer_name']) ?>
                            </span>
                        <?php endif; ?>
                    </div>

                    <div class="k-items">
                        <div class="k-items-heading">Order Items</div>

                        <?php if (!$items): ?>
                            <div class="k-item-name">No item details found.</div>
                        <?php else: ?>
                            <?php foreach ($items as $item): ?>
                                <div class="k-item">
                                    <div class="k-quantity"><?= (int)$item['quantity'] ?>×</div>

                                    <div>
                                        <div class="k-item-name">
                                            <?= kitchenEscape($item['item_name']) ?>
                                        </div>

                                        <?php if (!empty($item['special_instructions'])): ?>
                                            <div class="k-item-note">
                                                <?= kitchenEscape($item['special_instructions']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($order['special_instructions'])): ?>
                        <div class="k-special-note">
                            <strong>Order Instructions</strong>
                            <?= kitchenEscape($order['special_instructions']) ?>
                        </div>
                    <?php endif; ?>

                    <div class="k-card-footer">
                        <?php if ($nextStatus !== ''): ?>
                            <form method="POST" class="k-action-form">
                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= kitchenEscape($csrfToken) ?>"
                                >

                                <input type="hidden" name="order_id" value="<?= $orderId ?>">

                                <input
                                    type="hidden"
                                    name="new_status"
                                    value="<?= kitchenEscape($nextStatus) ?>"
                                >

                                <input
                                    type="text"
                                    name="status_note"
                                    class="k-note-input"
                                    maxlength="255"
                                    placeholder="Add kitchen note (optional)"
                                >

                                <button
                                    type="submit"
                                    class="k-action-btn <?= kitchenEscape($buttonClass) ?>"
                                >
                                    <?= kitchenEscape($nextButtonLabel) ?>
                                </button>
                            </form>
                        <?php else: ?>
                            <div class="k-ready-label">Ready for service</div>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
        <div class="k-no-results" id="k-no-results">
            No matching orders. Try another order number, guest name, table or item.
        </div>
    <?php endif; ?>
</div>

<script>
(function () {
    const toggle = document.getElementById('k-auto-refresh');
    const searchInput = document.getElementById('k-order-search');
    const filterButtons = Array.from(document.querySelectorAll('.k-filter-btn'));
    const orderCards = Array.from(document.querySelectorAll('.k-order-card'));
    const noResults = document.getElementById('k-no-results');
    let refreshTimer = null;
    let activeFilter = 'all';

    function applyFilters() {
        const query = (searchInput ? searchInput.value : '').trim().toLowerCase();
        let visible = 0;

        orderCards.forEach(function (card) {
            const statusMatches = activeFilter === 'all' || card.dataset.status === activeFilter;
            const searchMatches = !query || (card.dataset.search || '').includes(query);
            const show = statusMatches && searchMatches;
            card.hidden = !show;
            if (show) visible++;
        });

        if (noResults) noResults.classList.toggle('is-visible', visible === 0);
    }

    filterButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            activeFilter = button.dataset.filter || 'all';
            filterButtons.forEach(function (item) {
                const selected = item === button;
                item.classList.toggle('is-active', selected);
                item.setAttribute('aria-pressed', selected ? 'true' : 'false');
            });
            applyFilters();
        });
    });

    if (searchInput) searchInput.addEventListener('input', applyFilters);

    function updateWaitTimes() {
        const now = Math.floor(Date.now() / 1000);
        orderCards.forEach(function (card) {
            const created = parseInt(card.dataset.createdAt || '0', 10);
            const ageElement = card.querySelector('[data-age]');
            if (!created || !ageElement) return;

            const minutes = Math.max(0, Math.floor((now - created) / 60));
            let label = minutes < 1 ? 'Just received' : 'Waiting ' + minutes + ' min';
            ageElement.classList.remove('is-waiting', 'is-overdue');
            card.classList.remove('is-overdue');

            if (minutes >= 30) {
                label += ' · Attention';
                ageElement.classList.add('is-overdue');
                card.classList.add('is-overdue');
            } else if (minutes >= 15) {
                ageElement.classList.add('is-waiting');
            }
            ageElement.textContent = label;
        });
    }

    function stopAutoRefresh() {
        if (refreshTimer !== null) {
            window.clearTimeout(refreshTimer);
            refreshTimer = null;
        }
    }

    function hasUnsavedInput() {
        const active = document.activeElement;
        return !!(active && active.matches('.k-note-input, #k-order-search'));
    }

    function scheduleRefresh() {
        stopAutoRefresh();
        if (!toggle || !toggle.checked) return;

        refreshTimer = window.setTimeout(function () {
            if (document.hidden || hasUnsavedInput()) {
                scheduleRefresh();
                return;
            }
            window.location.reload();
        }, 30000);
    }

    if (toggle) {
        toggle.addEventListener('change', scheduleRefresh);
    }

    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) {
            updateWaitTimes();
            scheduleRefresh();
        }
    });

    updateWaitTimes();
    window.setInterval(updateWaitTimes, 60000);
    scheduleRefresh();
})();
</script>

<?php
require_once __DIR__ . '/../../admin/includes/footer.php';
?>