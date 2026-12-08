<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HOTEL LUX - CUSTOMER ORDER TRACKING
|--------------------------------------------------------------------------
| File: restaurant/track-order.php
|
| Features:
| - Secure QR table session validation
| - Multiple order session support
| - Latest valid order selection
| - Table-wise order ownership verification
| - Live AJAX order status updates
| - Automatic refresh every 8 seconds
| - Completed / cancelled order handling
| - Premium Plum / Ivory / Gold customer interface
|--------------------------------------------------------------------------
*/

define('HOTELLUX_RESTAURANT_ACCESS', true);

require_once __DIR__ . '/config/restaurant_config.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

/*
|--------------------------------------------------------------------------
| HELPER
|--------------------------------------------------------------------------
*/

function e($value): string
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

/*
|--------------------------------------------------------------------------
| CUSTOMER TABLE SESSION VALIDATION
|--------------------------------------------------------------------------
*/

$tableToken = (string)(
    $_SESSION['restaurant_customer_table_token'] ?? ''
);

$sessionTableId = (int)(
    $_SESSION['restaurant_customer_table_id'] ?? 0
);

if (
    $sessionTableId <= 0 ||
    !preg_match('/\A[a-fA-F0-9]{64}\z/', $tableToken)
) {
    http_response_code(403);

    exit(
        'Order session expired. Please scan your restaurant table QR code again.'
    );
}

/*
|--------------------------------------------------------------------------
| VERIFY TABLE SESSION
|--------------------------------------------------------------------------
*/

$tableStmt = $conn->prepare("
    SELECT
        id,
        table_number,
        table_name,
        status
    FROM restaurant_tables
    WHERE id = ?
      AND qr_token = ?
    LIMIT 1
");

if (!$tableStmt) {

    error_log(
        'HotelLux tracking: Table verification preparation failed: ' .
        $conn->error
    );

    http_response_code(500);

    exit('Unable to verify your restaurant table.');
}

$tableStmt->bind_param(
    'is',
    $sessionTableId,
    $tableToken
);

if (!$tableStmt->execute()) {

    error_log(
        'HotelLux tracking: Table verification failed: ' .
        $tableStmt->error
    );

    $tableStmt->close();

    http_response_code(500);

    exit('Unable to verify your restaurant table.');
}

$tableResult = $tableStmt->get_result();

$verifiedTable = $tableResult
    ? $tableResult->fetch_assoc()
    : null;

$tableStmt->close();

if (
    !$verifiedTable ||
    strtolower((string)$verifiedTable['status']) !== 'active'
) {
    http_response_code(403);

    exit(
        'This restaurant table is no longer available. Please scan a valid table QR code.'
    );
}

/*
|--------------------------------------------------------------------------
| GET CUSTOMER ORDER IDS
|--------------------------------------------------------------------------
*/

$latestOrderId = (int)(
    $_SESSION['restaurant_customer_order_id'] ?? 0
);

$sessionOrderIds = $_SESSION['restaurant_customer_order_ids'] ?? [];

if (!is_array($sessionOrderIds)) {
    $sessionOrderIds = [];
}

$sessionOrderIds = array_values(
    array_unique(
        array_filter(
            array_map('intval', $sessionOrderIds),
            static function (int $id): bool {
                return $id > 0;
            }
        )
    )
);

/*
|--------------------------------------------------------------------------
| SUPPORT LATEST ORDER ID
|--------------------------------------------------------------------------
*/

if (
    $latestOrderId > 0 &&
    !in_array($latestOrderId, $sessionOrderIds, true)
) {
    $sessionOrderIds[] = $latestOrderId;
}

/*
|--------------------------------------------------------------------------
| NO ORDER YET
|--------------------------------------------------------------------------
*/

if (empty($sessionOrderIds)) {

    header(
        'Location: ' .
        rtrim(RESTAURANT_BASE_URL, '/') .
        '/order-confirmation.php'
    );

    exit;
}

/*
|--------------------------------------------------------------------------
| SECURE ORDER LOOKUP
|--------------------------------------------------------------------------
*/

function getCustomerOrder(
    mysqli $conn,
    int $orderId,
    string $tableToken,
    int $sessionTableId
): ?array {

    $stmt = $conn->prepare("
        SELECT
            ro.id,
            ro.table_id,
            ro.order_number,
            ro.order_status,
            ro.payment_status,
            ro.total_amount,
            ro.created_at,
            ro.updated_at,

            rt.id AS verified_table_id,
            rt.table_number,
            rt.table_name

        FROM restaurant_orders ro

        INNER JOIN restaurant_tables rt
            ON rt.id = ro.table_id

        WHERE
            ro.id = ?
            AND ro.table_id = ?
            AND rt.id = ?
            AND rt.qr_token = ?
            AND LOWER(rt.status) = 'active'

        LIMIT 1
    ");

    if (!$stmt) {

        error_log(
            'HotelLux tracking: Order lookup preparation failed: ' .
            $conn->error
        );

        return null;
    }

    $stmt->bind_param(
        'iiis',
        $orderId,
        $sessionTableId,
        $sessionTableId,
        $tableToken
    );

    if (!$stmt->execute()) {

        error_log(
            'HotelLux tracking: Order lookup execution failed: ' .
            $stmt->error
        );

        $stmt->close();

        return null;
    }

    $result = $stmt->get_result();

    $order = $result
        ? $result->fetch_assoc()
        : null;

    $stmt->close();

    return $order ?: null;
}

/*
|--------------------------------------------------------------------------
| FIND LATEST VALID CUSTOMER ORDER
|--------------------------------------------------------------------------
| Check the latest order first.
| If unavailable, recover another valid order from the same table session.
|--------------------------------------------------------------------------
*/

$candidateOrderIds = [];

if ($latestOrderId > 0) {
    $candidateOrderIds[] = $latestOrderId;
}

$remainingOrderIds = array_reverse($sessionOrderIds);

foreach ($remainingOrderIds as $candidateId) {

    if (!in_array($candidateId, $candidateOrderIds, true)) {
        $candidateOrderIds[] = $candidateId;
    }
}

$order = null;
$orderId = 0;

foreach ($candidateOrderIds as $candidateId) {

    $candidateOrder = getCustomerOrder(
        $conn,
        (int)$candidateId,
        $tableToken,
        $sessionTableId
    );

    if ($candidateOrder) {

        $order = $candidateOrder;

        $orderId = (int)$candidateOrder['id'];

        break;
    }
}

/*
|--------------------------------------------------------------------------
| NO VALID ORDER FOUND
|--------------------------------------------------------------------------
*/

if (!$order) {

    http_response_code(404);

    exit(
        'Order not found for this restaurant table. Please return to your menu or contact restaurant staff.'
    );
}

/*
|--------------------------------------------------------------------------
| UPDATE LATEST ORDER SESSION
|--------------------------------------------------------------------------
*/

$_SESSION['restaurant_customer_order_id'] = $orderId;

/*
|--------------------------------------------------------------------------
| ORDER STATUS CONFIGURATION
|--------------------------------------------------------------------------
*/

$statusLabels = [
    'pending'   => 'Order received',
    'accepted'  => 'Order accepted',
    'preparing' => 'Preparing your food',
    'ready'     => 'Ready to serve',
    'served'    => 'Order served',
    'completed' => 'Order completed',
    'cancelled' => 'Order cancelled'
];

$progressSteps = [
    'pending',
    'accepted',
    'preparing',
    'ready',
    'served',
    'completed'
];

$stepDetails = [
    'pending' => [
        'title' => 'Order received',
        'description' => 'Your order has reached our restaurant.',
        'icon' => '01'
    ],
    'accepted' => [
        'title' => 'Order accepted',
        'description' => 'Our restaurant team has confirmed your order.',
        'icon' => '02'
    ],
    'preparing' => [
        'title' => 'Preparing your food',
        'description' => 'Our kitchen team is preparing your dishes.',
        'icon' => '03'
    ],
    'ready' => [
        'title' => 'Ready to serve',
        'description' => 'Your order is ready to be served.',
        'icon' => '04'
    ],
    'served' => [
        'title' => 'Served at your table',
        'description' => 'Your order has been served. Enjoy your meal.',
        'icon' => '05'
    ],
    'completed' => [
        'title' => 'Order completed',
        'description' => 'Your restaurant order is complete.',
        'icon' => '06'
    ]
];

/*
|--------------------------------------------------------------------------
| NORMALIZE ORDER STATUS
|--------------------------------------------------------------------------
*/

$currentStatus = strtolower(
    trim((string)$order['order_status'])
);

if (!isset($statusLabels[$currentStatus])) {
    $currentStatus = 'pending';
}

$currentProgress = array_search(
    $currentStatus,
    $progressSteps,
    true
);

$paymentStatus = ucfirst(
    str_replace(
        '_',
        ' ',
        (string)$order['payment_status']
    )
);

$createdTimestamp = strtotime(
    (string)$order['created_at']
);

$createdAt = $createdTimestamp
    ? date('d M Y, h:i A', $createdTimestamp)
    : 'Date unavailable';

$updatedTimestamp = strtotime(
    (string)$order['updated_at']
);

$updatedAt = $updatedTimestamp
    ? date('d M Y, h:i A', $updatedTimestamp)
    : $createdAt;

$isTerminal = in_array(
    $currentStatus,
    ['completed', 'cancelled'],
    true
);

/*
|--------------------------------------------------------------------------
| AJAX STATUS ENDPOINT
|--------------------------------------------------------------------------
| Re-verify the order on every AJAX request.
| This prevents an outdated page from exposing a stale order status.
|--------------------------------------------------------------------------
*/

if (
    isset($_GET['ajax']) &&
    $_GET['ajax'] === 'status'
) {

    header('Content-Type: application/json; charset=utf-8');

    header(
        'Cache-Control: no-store, no-cache, must-revalidate, max-age=0'
    );

    header('Pragma: no-cache');

    $ajaxOrder = getCustomerOrder(
        $conn,
        $orderId,
        $tableToken,
        $sessionTableId
    );

    if (!$ajaxOrder) {

        http_response_code(404);

        echo json_encode([
            'success' => false,
            'message' => 'Order is no longer available.'
        ]);

        exit;
    }

    $ajaxStatus = strtolower(
        trim((string)$ajaxOrder['order_status'])
    );

    if (!isset($statusLabels[$ajaxStatus])) {
        $ajaxStatus = 'pending';
    }

    $ajaxUpdatedTimestamp = strtotime(
        (string)$ajaxOrder['updated_at']
    );

    $ajaxUpdatedAt = $ajaxUpdatedTimestamp
        ? date('d M Y, h:i A', $ajaxUpdatedTimestamp)
        : $createdAt;

    $ajaxProgress = array_search(
        $ajaxStatus,
        $progressSteps,
        true
    );

    $ajaxTerminal = in_array(
        $ajaxStatus,
        ['completed', 'cancelled'],
        true
    );

    echo json_encode([
        'success' => true,
        'status' => $ajaxStatus,
        'status_label' => $statusLabels[$ajaxStatus],
        'payment_status' => (string)$ajaxOrder['payment_status'],
        'updated_at' => $ajaxUpdatedAt,
        'progress' => $ajaxProgress === false
            ? -1
            : $ajaxProgress,
        'terminal' => $ajaxTerminal
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

/*
|--------------------------------------------------------------------------
| DISPLAY VARIABLES
|--------------------------------------------------------------------------
*/

$tableDisplay = !empty($order['table_name'])
    ? (string)$order['table_name']
    : 'Table ' . (string)$order['table_number'];

$currencySymbol = '₹';

$paymentClass = strtolower(
    (string)$order['payment_status']
) === 'paid'
    ? 'payment-paid'
    : 'payment-pending';

/*
|--------------------------------------------------------------------------
| SHARED CUSTOMER LAYOUT VARIABLES
|--------------------------------------------------------------------------
*/

$customerPageTitle = 'Track Your Order';

$customerPageSubtitle =
    'Stay updated as our team prepares and serves your order.';

$tableNumber = (string)$order['table_number'];

$customerFooterText =
    'Thank you for choosing HotelLux. We look forward to serving you again.';

$activeCustomerNav = 'track';

?>
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0, viewport-fit=cover"
    >

    <meta name="theme-color" content="#24172f">

    <meta name="robots" content="noindex, nofollow">

    <title>Track Your Order | HotelLux Restaurant</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">

    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@500;600;700&display=swap"
        rel="stylesheet"
    >

    <style>

        :root {
            --plum: #30213b;
            --plum-dark: #24172f;
            --plum-light: #493653;
            --gold: #b8945b;
            --gold-dark: #967344;
            --cream: #f7f3ec;
            --surface: #fffefa;
            --text: #302b32;
            --muted: #827b78;
            --border: #eae3d9;
            --green: #25815a;
            --green-soft: #e8f4eb;
            --red: #bd4d4d;
            --red-soft: #fbeceb;
            --shadow: 0 18px 55px rgba(48, 33, 59, .07);
        }

        * {
            box-sizing: border-box;
        }

        html {
            min-height: 100%;
            background: var(--cream);
        }

        body {
            margin: 0;
            min-height: 100vh;
            min-height: 100dvh;
            display: flex;
            flex-direction: column;
            background:
                radial-gradient(
                    circle at 50% 0%,
                    rgba(184,148,91,.10),
                    transparent 35%
                ),
                var(--cream);
            color: var(--text);
            font-family: 'DM Sans', sans-serif;
            -webkit-font-smoothing: antialiased;
            overflow-x: hidden;
        }

        .page {
            flex: 1 0 auto;
            width: min(100% - 32px, 650px);
            margin: 0 auto;
            padding: 32px 0 40px;
        }

        .intro {
            padding: 10px 12px 26px;
            text-align: center;
        }

        .eyebrow {
            margin-bottom: 10px;
            color: var(--gold-dark);
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 3px;
            text-transform: uppercase;
        }

        .intro h1 {
            margin: 0 0 10px;
            color: var(--plum);
            font-family: 'Playfair Display', serif;
            font-size: clamp(30px, 6vw, 40px);
            font-weight: 600;
            line-height: 1.2;
        }

        .intro p {
            max-width: 420px;
            margin: 0 auto;
            color: var(--muted);
            font-size: 13px;
            line-height: 1.75;
        }

        .card {
            margin-bottom: 16px;
            padding: 25px;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 19px;
            box-shadow: var(--shadow);
        }

        .reference-card {
            padding: 0;
            overflow: hidden;
        }

        .reference-top {
            padding: 23px 25px;
            background: linear-gradient(
                115deg,
                rgba(48,33,59,.035),
                rgba(184,148,91,.07)
            );
        }

        .reference-label,
        .small-label {
            color: var(--muted);
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 1.5px;
        }

        .order-number {
            margin-top: 8px;
            color: var(--plum);
            font-size: 20px;
            font-weight: 800;
            overflow-wrap: anywhere;
        }

        .reference-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 11px 20px;
            margin-top: 15px;
        }

        .meta-item {
            display: flex;
            align-items: center;
            gap: 8px;
            color: var(--muted);
            font-size: 12px;
        }

        .meta-item svg {
            width: 15px;
            height: 15px;
            color: var(--gold-dark);
        }

        .reference-bottom {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            padding: 17px 25px;
            border-top: 1px dashed var(--border);
        }

        .small-value {
            margin-top: 5px;
            color: var(--plum);
            font-size: 14px;
            font-weight: 800;
        }

        .section-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 14px;
            margin-bottom: 21px;
        }

        .card-title {
            margin: 0;
            color: var(--plum);
            font-family: 'Playfair Display', serif;
            font-size: 21px;
            font-weight: 600;
        }

        .card-subtitle {
            margin: 6px 0 0;
            color: var(--muted);
            font-size: 12px;
            line-height: 1.6;
        }

        .section-icon {
            display: grid;
            width: 40px;
            height: 40px;
            flex: 0 0 auto;
            place-items: center;
            border-radius: 12px;
            background: #f5efe4;
            color: var(--gold-dark);
        }

        .section-icon svg {
            width: 20px;
            height: 20px;
        }

        .current-box {
            position: relative;
            overflow: hidden;
            padding: 20px;
            border: 1px solid #efe4d3;
            border-radius: 15px;
            background: linear-gradient(120deg, #fbf6ed, #f8f1e5);
        }

        .current-label {
            color: var(--muted);
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 1.6px;
            text-transform: uppercase;
        }

        .current-status {
            margin-top: 8px;
            color: var(--plum);
            font-family: 'Playfair Display', serif;
            font-size: clamp(23px, 5vw, 28px);
            font-weight: 600;
            line-height: 1.3;
        }

        .current-caption {
            margin-top: 7px;
            color: var(--muted);
            font-size: 12px;
            line-height: 1.6;
        }

        .timeline {
            position: relative;
            margin-top: 27px;
        }

        .step {
            position: relative;
            display: flex;
            gap: 16px;
            min-height: 86px;
        }

        .step:last-child {
            min-height: 54px;
        }

        .step:not(:last-child)::before {
            position: absolute;
            top: 35px;
            left: 16px;
            width: 2px;
            height: calc(100% - 16px);
            background: var(--border);
            content: "";
        }

        .step.done:not(:last-child)::before {
            background: var(--gold);
        }

        .step.active:not(:last-child)::before {
            background: linear-gradient(
                to bottom,
                var(--gold),
                var(--border)
            );
        }

        .step-icon {
            position: relative;
            z-index: 1;
            display: grid;
            width: 34px;
            height: 34px;
            flex: 0 0 34px;
            place-items: center;
            border: 2px solid var(--border);
            border-radius: 50%;
            background: var(--surface);
            color: var(--muted);
            font-size: 10px;
            font-weight: 800;
        }

        .step.done .step-icon {
            border-color: var(--plum);
            background: var(--plum);
            color: white;
        }

        .step.active .step-icon {
            border-color: var(--gold);
            background: var(--gold);
            color: white;
            box-shadow: 0 0 0 5px rgba(184,148,91,.14);
        }

        .step-content {
            padding: 5px 0 23px;
        }

        .step-title {
            color: #a19a95;
            font-size: 13px;
            font-weight: 700;
        }

        .step.done .step-title,
        .step.active .step-title {
            color: var(--plum);
        }

        .step-description {
            margin-top: 5px;
            color: var(--muted);
            font-size: 11px;
            line-height: 1.65;
        }

        .step-state {
            display: none;
            margin-top: 7px;
            color: var(--gold-dark);
            font-size: 9px;
            font-weight: 800;
            letter-spacing: 1px;
            text-transform: uppercase;
        }

        .step.active .step-state {
            display: inline-block;
        }

        .terminal-message {
            display: none;
            align-items: flex-start;
            gap: 12px;
            margin-top: 18px;
            padding: 15px;
            border-radius: 13px;
            font-size: 12px;
            line-height: 1.7;
        }

        .terminal-message svg {
            width: 19px;
            height: 19px;
            flex: 0 0 auto;
        }

        .terminal-message.cancelled {
            border: 1px solid #f0d4d1;
            background: var(--red-soft);
            color: var(--red);
        }

        .terminal-message.completed {
            border: 1px solid #d4e9d9;
            background: var(--green-soft);
            color: var(--green);
        }

        .detail-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 14px;
            padding: 10px 0;
            font-size: 13px;
        }

        .detail-label {
            color: var(--muted);
        }

        .detail-value {
            color: var(--text);
            font-weight: 700;
            text-align: right;
        }

        .total-value {
            color: var(--plum);
            font-family: 'Playfair Display', serif;
            font-size: 25px;
            font-weight: 700;
        }

        .divider {
            height: 1px;
            margin: 12px 0;
            background: var(--border);
        }

        .payment-status {
            display: inline-flex;
            padding: 7px 11px;
            border-radius: 30px;
            font-size: 10px;
            font-weight: 800;
        }

        .payment-paid {
            background: var(--green-soft);
            color: var(--green);
        }

        .payment-pending {
            background: #fff3dc;
            color: #94651d;
        }

        .refresh-note {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 9px;
            margin: 19px 0;
            color: var(--muted);
            font-size: 11px;
            line-height: 1.6;
            text-align: center;
        }

        .refresh-dot {
            position: relative;
            width: 8px;
            height: 8px;
            flex: 0 0 8px;
            border-radius: 50%;
            background: var(--green);
        }

        .refresh-note.paused .refresh-dot {
            background: var(--gold);
        }

        .refresh-note.error .refresh-dot {
            background: var(--red);
        }

        .back-btn {
            display: flex;
            width: 100%;
            min-height: 54px;
            justify-content: center;
            align-items: center;
            gap: 10px;
            padding: 15px 20px;
            border-radius: 13px;
            background: linear-gradient(
                115deg,
                var(--plum),
                var(--plum-light)
            );
            box-shadow: 0 9px 22px rgba(48,33,59,.17);
            color: white;
            text-decoration: none;
            text-align: center;
            font-size: 13px;
            font-weight: 800;
            transition: transform .2s ease, box-shadow .2s ease;
        }

        .back-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 13px 26px rgba(48,33,59,.22);
        }

        .back-btn svg {
            width: 17px;
            height: 17px;
        }

        a:focus-visible {
            outline: 3px solid var(--gold);
            outline-offset: 4px;
        }

        @media (max-width: 480px) {

            .page {
                width: calc(100% - 24px);
                padding-top: 24px;
            }

            .intro {
                padding: 8px 7px 23px;
            }

            .card {
                padding: 19px;
                border-radius: 16px;
                margin-bottom: 13px;
            }

            .reference-card {
                padding: 0;
            }

            .reference-top {
                padding: 20px 19px;
            }

            .reference-bottom {
                padding: 16px 19px;
            }

            .card-title {
                font-size: 19px;
            }

            .current-box {
                padding: 17px;
            }

            .step {
                gap: 13px;
                min-height: 84px;
            }
        }

        @media (max-width: 350px) {

            .reference-bottom {
                flex-direction: column;
                gap: 13px;
            }

        }

        @media (prefers-reduced-motion: reduce) {

            *,
            *::before,
            *::after {
                animation-duration: .01ms !important;
                transition-duration: .01ms !important;
            }

        }

    </style>

</head>

<body>

<?php require_once __DIR__ . '/includes/customer-header.php'; ?>

<main class="page">

    <!-- PAGE INTRO -->

    <section class="intro">

        <div class="eyebrow">
            YOUR DINING EXPERIENCE
        </div>

        <h1>
            Order Progress
        </h1>

        <p>
            Follow each stage of your restaurant order.
        </p>

    </section>

    <!-- ORDER REFERENCE -->

    <section class="card reference-card">

        <div class="reference-top">

            <div class="reference-label">
                ORDER REFERENCE
            </div>

            <div class="order-number">
                <?= e($order['order_number']) ?>
            </div>

            <div class="reference-meta">

                <div class="meta-item">

                    <svg
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    >
                        <path d="M3 10h18"></path>
                        <path d="M5 10V6l7-3 7 3v4"></path>
                        <path d="M5 10v10"></path>
                        <path d="M19 10v10"></path>
                        <path d="M3 20h18"></path>
                    </svg>

                    <?= e($tableDisplay) ?>

                </div>

                <div class="meta-item">

                    <svg
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    >
                        <circle cx="12" cy="12" r="9"></circle>
                        <path d="M12 7v5l3 2"></path>
                    </svg>

                    Placed <?= e($createdAt) ?>

                </div>

            </div>

        </div>

        <div class="reference-bottom">

            <div>

                <div class="small-label">
                    ORDER TYPE
                </div>

                <div class="small-value">
                    Dine-in
                </div>

            </div>

            <div>

                <div class="small-label">
                    TOTAL AMOUNT
                </div>

                <div class="small-value">
                    <?= $currencySymbol . number_format((float)$order['total_amount'], 2) ?>
                </div>

            </div>

        </div>

    </section>

    <!-- ORDER STATUS TIMELINE -->

    <section class="card">

        <div class="section-heading">

            <div>

                <h2 class="card-title">
                    Order Status
                </h2>

                <p class="card-subtitle">
                    Your order's latest progress.
                </p>

            </div>

            <div class="section-icon">

                <svg
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                >
                    <path d="M3 12h4l3 8 4-16 3 8h4"></path>
                </svg>

            </div>

        </div>

        <div class="current-box">

            <div class="current-label">
                CURRENT ORDER STATUS
            </div>

            <div class="current-status" id="currentStatus">
                <?= e($statusLabels[$currentStatus]) ?>
            </div>

            <div class="current-caption" id="currentCaption">

                <?php

                if ($currentStatus === 'cancelled') {

                    echo 'This order has been cancelled.';

                } elseif ($currentStatus === 'completed') {

                    echo 'Your restaurant order is complete.';

                } else {

                    echo 'Our restaurant team is working on your order.';

                }

                ?>

            </div>

        </div>

        <div class="timeline" id="timeline">

            <?php foreach ($stepDetails as $stepKey => $step):

                $stepIndex = array_search(
                    $stepKey,
                    $progressSteps,
                    true
                );

                $isDone = (
                    $currentProgress !== false &&
                    $stepIndex < $currentProgress
                );

                $isActive = (
                    $currentProgress !== false &&
                    $stepIndex === $currentProgress
                );

                if ($currentStatus === 'completed') {

                    $isDone = true;
                    $isActive = false;

                }

                $classes = [];

                if ($isDone) {
                    $classes[] = 'done';
                }

                if ($isActive) {
                    $classes[] = 'active';
                }

            ?>

                <div
                    class="step <?= e(implode(' ', $classes)) ?>"
                    data-step="<?= e($stepKey) ?>"
                >

                    <div class="step-icon">
                        <?= $isDone ? '✓' : e($step['icon']) ?>
                    </div>

                    <div class="step-content">

                        <div class="step-title">
                            <?= e($step['title']) ?>
                        </div>

                        <div class="step-description">
                            <?= e($step['description']) ?>
                        </div>

                        <div class="step-state">
                            Current stage
                        </div>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>

        <!-- CANCELLED MESSAGE -->

        <div
            id="cancelledMessage"
            class="terminal-message cancelled"
            <?= $currentStatus === 'cancelled' ? 'style="display:flex"' : '' ?>
        >

            <svg
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                stroke-linecap="round"
                stroke-linejoin="round"
            >
                <circle cx="12" cy="12" r="9"></circle>
                <path d="m9 9 6 6"></path>
                <path d="m15 9-6 6"></path>
            </svg>

            <span>
                Your order has been cancelled. Please contact our restaurant team for assistance.
            </span>

        </div>

        <!-- COMPLETED MESSAGE -->

        <div
            id="completedMessage"
            class="terminal-message completed"
            <?= $currentStatus === 'completed' ? 'style="display:flex"' : '' ?>
        >

            <svg
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                stroke-linecap="round"
                stroke-linejoin="round"
            >
                <circle cx="12" cy="12" r="9"></circle>
                <path d="m8 12 3 3 5-6"></path>
            </svg>

            <span>
                Your order has been completed. Thank you for dining with HotelLux.
            </span>

        </div>

    </section>

    <!-- PAYMENT SUMMARY -->

    <section class="card">

        <div class="section-heading">

            <div>

                <h2 class="card-title">
                    Payment Summary
                </h2>

                <p class="card-subtitle">
                    Your order and payment overview.
                </p>

            </div>

            <div class="section-icon">

                <svg
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                >
                    <rect x="2" y="5" width="20" height="14" rx="3"></rect>
                    <path d="M2 10h20"></path>
                    <path d="M6 15h4"></path>
                </svg>

            </div>

        </div>

        <div class="detail-row">

            <span class="detail-label">
                Total amount
            </span>

            <span class="detail-value total-value">
                <?= $currencySymbol . number_format((float)$order['total_amount'], 2) ?>
            </span>

        </div>

        <div class="divider"></div>

        <div class="detail-row">

            <span class="detail-label">
                Payment status
            </span>

            <span
                class="payment-status <?= e($paymentClass) ?>"
                id="paymentStatus"
            >
                <?= e($paymentStatus) ?>
            </span>

        </div>

    </section>

    <!-- AUTO REFRESH STATUS -->

    <div
        class="refresh-note <?= $isTerminal ? 'paused' : '' ?>"
        id="refreshNote"
    >

        <span class="refresh-dot"></span>

        <span id="refreshText">

            <?= $isTerminal
                ? 'Order tracking completed.'
                : 'Automatically checking for order updates.' ?>

        </span>

    </div>

    <!-- BACK TO ORDER DETAILS -->

    <a
        class="back-btn"
        href="<?= e(rtrim(RESTAURANT_BASE_URL, '/')) ?>/order-confirmation.php"
    >

        <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="2"
            stroke-linecap="round"
            stroke-linejoin="round"
        >
            <path d="m15 18-6-6 6-6"></path>
        </svg>

        Back to Order Details

    </a>

</main>

<?php require_once __DIR__ . '/includes/customer-footer.php'; ?>

<?php require_once __DIR__ . '/includes/customer-bottom-nav.php'; ?>

<script>
(() => {

    'use strict';

    /*
    |--------------------------------------------------------------------------
    | STATUS CONFIGURATION
    |--------------------------------------------------------------------------
    */

    const statusLabels = {
        pending: 'Order received',
        accepted: 'Order accepted',
        preparing: 'Preparing your food',
        ready: 'Ready to serve',
        served: 'Order served',
        completed: 'Order completed',
        cancelled: 'Order cancelled'
    };

    const statusDescriptions = {
        pending: 'Your order has reached our restaurant.',
        accepted: 'Our restaurant team has confirmed your order.',
        preparing: 'Our kitchen team is preparing your dishes.',
        ready: 'Your order is ready to be served.',
        served: 'Your order has been served at your table.',
        completed: 'Your restaurant order is complete.',
        cancelled: 'This order has been cancelled.'
    };

    const steps = [
        'pending',
        'accepted',
        'preparing',
        'ready',
        'served',
        'completed'
    ];

    /*
    |--------------------------------------------------------------------------
    | ELEMENTS
    |--------------------------------------------------------------------------
    */

    const currentStatusElement =
        document.getElementById('currentStatus');

    const currentCaption =
        document.getElementById('currentCaption');

    const paymentStatusElement =
        document.getElementById('paymentStatus');

    const cancelledMessage =
        document.getElementById('cancelledMessage');

    const completedMessage =
        document.getElementById('completedMessage');

    const refreshNote =
        document.getElementById('refreshNote');

    const refreshText =
        document.getElementById('refreshText');

    /*
    |--------------------------------------------------------------------------
    | REFRESH STATE
    |--------------------------------------------------------------------------
    */

    let terminalState = <?= $isTerminal ? 'true' : 'false' ?>;

    let isRefreshing = false;

    let refreshTimer = null;

    /*
    |--------------------------------------------------------------------------
    | UPDATE TIMELINE
    |--------------------------------------------------------------------------
    */

    function updateTimeline(status) {

        const currentIndex = steps.indexOf(status);

        document.querySelectorAll('[data-step]').forEach((element) => {

            const stepIndex = steps.indexOf(
                element.dataset.step
            );

            const icon = element.querySelector('.step-icon');

            element.classList.remove(
                'done',
                'active'
            );

            if (status === 'completed') {

                element.classList.add('done');

                icon.textContent = '✓';

                return;
            }

            if (
                currentIndex !== -1 &&
                stepIndex < currentIndex
            ) {

                element.classList.add('done');

                icon.textContent = '✓';

            } else if (
                currentIndex !== -1 &&
                stepIndex === currentIndex
            ) {

                element.classList.add('active');

                icon.textContent = String(
                    stepIndex + 1
                ).padStart(2, '0');

            } else {

                icon.textContent = String(
                    stepIndex + 1
                ).padStart(2, '0');

            }

        });

    }

    /*
    |--------------------------------------------------------------------------
    | UPDATE PAYMENT STATUS
    |--------------------------------------------------------------------------
    */

    function updatePaymentStatus(status) {

        const normalized = String(status).toLowerCase();

        paymentStatusElement.textContent = normalized
            .replaceAll('_', ' ')
            .replace(/\b\w/g, char => char.toUpperCase());

        paymentStatusElement.classList.remove(
            'payment-paid',
            'payment-pending'
        );

        paymentStatusElement.classList.add(
            normalized === 'paid'
                ? 'payment-paid'
                : 'payment-pending'
        );

    }

    /*
    |--------------------------------------------------------------------------
    | UPDATE TERMINAL MESSAGES
    |--------------------------------------------------------------------------
    */

    function updateTerminalMessages(status) {

        cancelledMessage.style.display =
            status === 'cancelled' ? 'flex' : 'none';

        completedMessage.style.display =
            status === 'completed' ? 'flex' : 'none';

    }

    /*
    |--------------------------------------------------------------------------
    | UPDATE ORDER UI
    |--------------------------------------------------------------------------
    */

    function updateStatus(data) {

        const status = data.status;

        currentStatusElement.textContent =
            statusLabels[status] || data.status_label;

        currentCaption.textContent =
            statusDescriptions[status] ||
            'Our restaurant team is working on your order.';

        updateTimeline(status);

        updatePaymentStatus(data.payment_status);

        updateTerminalMessages(status);

        if (data.terminal) {

            terminalState = true;

            if (refreshTimer !== null) {

                clearInterval(refreshTimer);

                refreshTimer = null;

            }

            refreshNote.classList.add('paused');

            refreshNote.classList.remove('error');

            refreshText.textContent =
                status === 'cancelled'
                    ? 'Tracking stopped because this order was cancelled.'
                    : 'Your order has been completed.';

        } else {

            refreshNote.classList.remove(
                'paused',
                'error'
            );

            refreshText.textContent =
                'Automatically checking for order updates.';

        }

    }

    /*
    |--------------------------------------------------------------------------
    | REFRESH ORDER STATUS
    |--------------------------------------------------------------------------
    */

    async function refreshOrder() {

        if (isRefreshing || terminalState) {
            return;
        }

        isRefreshing = true;

        try {

            const response = await fetch(
                window.location.pathname +
                '?ajax=status&_=' +
                Date.now(),
                {
                    method: 'GET',
                    cache: 'no-store',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json'
                    }
                }
            );

            if (!response.ok) {

                throw new Error(
                    'Unable to refresh order status.'
                );

            }

            const data = await response.json();

            if (!data.success) {

                throw new Error(
                    'Order status unavailable.'
                );

            }

            updateStatus(data);

        } catch (error) {

            refreshNote.classList.add('error');

            refreshText.textContent =
                'Unable to refresh right now. Retrying shortly.';

        } finally {

            isRefreshing = false;

        }

    }

    /*
    |--------------------------------------------------------------------------
    | INITIALIZE AUTO REFRESH
    |--------------------------------------------------------------------------
    */

    if (!terminalState) {

        refreshTimer = setInterval(
            refreshOrder,
            8000
        );

        refreshOrder();

    }

})();
</script>

</body>
</html>