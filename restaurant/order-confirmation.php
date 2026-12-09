<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HOTEL LUX - MULTIPLE ORDER CONFIRMATION
|--------------------------------------------------------------------------
| File: restaurant/order-confirmation.php
|
| Features:
| - New customer empty-order screen
| - Latest order confirmation
| - Multiple orders per customer QR session
| - Active order overview
| - Individual order tracking links
| - Strict table-token and session validation
| - Table-wise order isolation
| - One-time cart clearing after successful order confirmation
| - Responsive premium customer layout
|--------------------------------------------------------------------------
*/

define('HOTELLUX_RESTAURANT_ACCESS', true);

require_once __DIR__ . '/config/restaurant_config.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

/*
|--------------------------------------------------------------------------
| HELPERS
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

function money($amount): string
{
    return '₹' . number_format((float)$amount, 2);
}

function getOrderStatusLabel(string $status): string
{
    $labels = [
        'pending'   => 'Awaiting confirmation',
        'accepted'  => 'Order accepted',
        'preparing' => 'Being prepared',
        'ready'     => 'Ready to serve',
        'served'    => 'Served',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled'
    ];

    return $labels[$status] ?? ucfirst(
        str_replace('_', ' ', $status)
    );
}

function getOrderStatusClass(string $status): string
{
    return match ($status) {
        'cancelled' => 'cancelled',
        'completed', 'ready', 'served' => 'success',
        'accepted', 'preparing' => 'progress',
        default => 'pending'
    };
}

/*
|--------------------------------------------------------------------------
| VALIDATE CUSTOMER TABLE SESSION
|--------------------------------------------------------------------------
*/

$tableToken = (string)(
    $_SESSION['restaurant_customer_table_token'] ?? ''
);

$tableId = (int)(
    $_SESSION['restaurant_customer_table_id'] ?? 0
);

$tableNumber = (string)(
    $_SESSION['restaurant_customer_table_number'] ?? ''
);

$latestOrderId = (int)(
    $_SESSION['restaurant_customer_order_id'] ?? 0
);

$sessionOrderIds = $_SESSION['restaurant_customer_order_ids'] ?? [];

/*
|--------------------------------------------------------------------------
| CHECK TABLE SESSION
|--------------------------------------------------------------------------
*/

if (
    !preg_match('/\A[a-fA-F0-9]{64}\z/', $tableToken) ||
    $tableId <= 0
) {
    http_response_code(403);

    exit(
        'Order session expired. Please scan your restaurant table QR code again.'
    );
}

/*
|--------------------------------------------------------------------------
| VERIFY TABLE SESSION AGAINST DATABASE
|--------------------------------------------------------------------------
*/

$tableStatement = $conn->prepare("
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

if (!$tableStatement) {

    error_log(
        'HotelLux table verification error: ' . $conn->error
    );

    http_response_code(500);

    exit('Unable to verify your restaurant table. Please try again.');
}

$tableStatement->bind_param(
    'is',
    $tableId,
    $tableToken
);

if (!$tableStatement->execute()) {

    error_log(
        'HotelLux table verification execution error: ' .
        $tableStatement->error
    );

    $tableStatement->close();

    http_response_code(500);

    exit('Unable to verify your restaurant table. Please try again.');
}

$tableResult = $tableStatement->get_result();

$verifiedTable = $tableResult
    ? $tableResult->fetch_assoc()
    : null;

$tableStatement->close();

if (
    !$verifiedTable ||
    strtolower((string)$verifiedTable['status']) !== 'active'
) {
    unset(
        $_SESSION['restaurant_customer_order_id'],
        $_SESSION['restaurant_customer_order_ids'],
        $_SESSION['restaurant_customer_table_token'],
        $_SESSION['restaurant_customer_table_id'],
        $_SESSION['restaurant_customer_table_number'],
        $_SESSION['restaurant_cart_clear_after_order']
    );

    http_response_code(403);

    exit(
        'Your restaurant table session is no longer valid. Please scan the table QR code again.'
    );
}

$tableNumber = (string)$verifiedTable['table_number'];

$_SESSION['restaurant_customer_table_number'] = $tableNumber;

/*
|--------------------------------------------------------------------------
| NORMALIZE CUSTOMER ORDER IDS
|--------------------------------------------------------------------------
*/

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
| BACKWARD COMPATIBILITY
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
| BASE URL AND CUSTOMER LAYOUT
|--------------------------------------------------------------------------
*/

$baseUrl = rtrim(RESTAURANT_BASE_URL, '/');

$menuUrl = $baseUrl .
    '/menu.php?token=' .
    urlencode($tableToken);

$customerPageTitle = 'Your Orders';

$customerPageSubtitle =
    'View and manage your restaurant orders.';

$customerFooterText =
    'Thank you for dining with HotelLux. We look forward to serving you again.';

$activeCustomerNav = 'order';

/*
|--------------------------------------------------------------------------
| NEW CUSTOMER - NO ORDERS YET
|--------------------------------------------------------------------------
*/

if (empty($sessionOrderIds)) {

    http_response_code(200);

    $customerPageTitle = 'Your Orders';

    $customerPageSubtitle =
        'Your orders will appear here after you place them.';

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

        <title>Your Orders | HotelLux</title>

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
                --shadow: 0 15px 45px rgba(48,33,59,.065);
            }

            * {
                box-sizing: border-box;
            }

            html {
                min-height: 100%;
                background: var(--cream);
            }

            body {
                min-height: 100vh;
                min-height: 100dvh;
                margin: 0;
                display: flex;
                flex-direction: column;
                background:
                    radial-gradient(
                        circle at 50% 0%,
                        rgba(184,148,91,.10),
                        transparent 34%
                    ),
                    var(--cream);
                color: var(--text);
                font-family: 'DM Sans', sans-serif;
                -webkit-font-smoothing: antialiased;
                overflow-x: hidden;
            }

            .empty-page {
                flex: 1 0 auto;
                width: min(100% - 30px, 660px);
                display: flex;
                align-items: center;
                justify-content: center;
                margin: 0 auto;
                padding: 35px 0;
            }

            .empty-card {
                width: 100%;
                padding: 43px 27px;
                border: 1px solid var(--border);
                border-radius: 19px;
                background: var(--surface);
                box-shadow: var(--shadow);
                text-align: center;
            }

            .empty-icon {
                width: 78px;
                height: 78px;
                display: grid;
                place-items: center;
                margin: 0 auto 22px;
                border: 1px solid #e7d9c2;
                border-radius: 50%;
                background: #f5efe4;
                color: var(--gold-dark);
                box-shadow: 0 0 0 7px rgba(184,148,91,.06);
            }

            .empty-icon svg {
                width: 34px;
                height: 34px;
            }

            .eyebrow {
                margin-bottom: 10px;
                color: var(--gold-dark);
                font-size: 10px;
                font-weight: 800;
                letter-spacing: 2.3px;
                text-transform: uppercase;
            }

            .empty-card h1 {
                margin: 0;
                color: var(--plum);
                font-family: 'Playfair Display', serif;
                font-size: clamp(29px, 6vw, 36px);
                font-weight: 600;
            }

            .description {
                max-width: 380px;
                margin: 13px auto 0;
                color: var(--muted);
                font-size: 13px;
                line-height: 1.85;
            }

            .table-label {
                display: inline-flex;
                align-items: center;
                gap: 7px;
                margin-top: 21px;
                padding: 9px 14px;
                border: 1px solid #eee4d5;
                border-radius: 30px;
                background: #fbf8f2;
                color: var(--gold-dark);
                font-size: 11px;
                font-weight: 800;
            }

            .table-label svg {
                width: 14px;
                height: 14px;
            }

            .menu-button {
                display: flex;
                min-height: 52px;
                align-items: center;
                justify-content: center;
                gap: 10px;
                margin-top: 28px;
                padding: 13px 20px;
                border: 1px solid var(--plum);
                border-radius: 10px;
                background: var(--plum);
                color: #fff;
                font-size: 12px;
                font-weight: 800;
                letter-spacing: .3px;
                text-decoration: none;
                transition: background .2s, transform .2s;
            }

            .menu-button:hover {
                transform: translateY(-2px);
                background: var(--plum-light);
            }

            .menu-button svg {
                width: 17px;
                height: 17px;
            }

            body > footer,
            body > .customer-footer,
            body > .hl-customer-footer {
                flex-shrink: 0;
                width: 100%;
                margin-top: auto;
            }

            @media (max-width: 480px) {
                .empty-page {
                    width: calc(100% - 24px);
                }

                .empty-card {
                    padding: 35px 20px;
                }
            }

            @media (prefers-reduced-motion: reduce) {
                *,
                *::before,
                *::after {
                    transition-duration: .01ms !important;
                }
            }

        </style>

    </head>

    <body>

        <?php require_once __DIR__ . '/includes/customer-header.php'; ?>

        <main class="empty-page">

            <section class="empty-card">

                <div class="empty-icon">

                    <svg
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.7"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    >
                        <path d="M6 2v20M10 2v7a4 4 0 0 1-4 4M18 2v20M18 2c-3 3-3 8 0 10"/>
                    </svg>

                </div>

                <div class="eyebrow">
                    YOUR DINING EXPERIENCE
                </div>

                <h1>
                    No Orders Yet
                </h1>

                <p class="description">
                    You haven't placed an order yet.
                    Explore our menu, discover your favourites
                    and place your first order. Your order details
                    will appear here once your order is placed.
                </p>

                <div class="table-label">

                    <svg
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    >
                        <path d="M3 10h18M5 10V6l7-3 7 3v4M5 10v10M19 10v10M3 20h18"/>
                    </svg>

                    Dining at Table <?= e($tableNumber) ?>

                </div>

                <a
                    class="menu-button"
                    href="<?= e($menuUrl) ?>"
                >

                    Explore Our Menu

                    <svg
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    >
                        <path d="M5 12h14m-7-7 7 7-7 7"/>
                    </svg>

                </a>

            </section>

        </main>

        <?php require_once __DIR__ . '/includes/customer-footer.php'; ?>

        <?php
        $activeCustomerNav = 'order';
        require_once __DIR__ . '/includes/customer-bottom-nav.php';
        ?>

    </body>
    </html>

    <?php

    exit;
}

/*
|--------------------------------------------------------------------------
| FETCH ORDERS BELONGING TO THIS EXACT TABLE SESSION
|--------------------------------------------------------------------------
*/

$orders = [];

$orderQuery = $conn->prepare("
    SELECT
        ro.*,
        rt.table_number,
        rt.table_name
    FROM restaurant_orders ro
    INNER JOIN restaurant_tables rt
        ON rt.id = ro.table_id
    WHERE ro.id = ?
      AND ro.table_id = ?
      AND rt.id = ?
      AND rt.qr_token = ?
    LIMIT 1
");

if (!$orderQuery) {

    error_log(
        'HotelLux confirmation query error: ' . $conn->error
    );

    http_response_code(500);

    exit(
        'Unable to load your order details. Please try again later.'
    );
}

foreach ($sessionOrderIds as $sessionOrderId) {

    $orderQuery->bind_param(
        'iiis',
        $sessionOrderId,
        $tableId,
        $tableId,
        $tableToken
    );

    if (!$orderQuery->execute()) {

        error_log(
            'HotelLux confirmation execution error: ' .
            $orderQuery->error
        );

        continue;
    }

    $result = $orderQuery->get_result();

    $sessionOrder = $result
        ? $result->fetch_assoc()
        : null;

    if ($sessionOrder) {
        $orders[(int)$sessionOrder['id']] = $sessionOrder;
    }
}

$orderQuery->close();

/*
|--------------------------------------------------------------------------
| VERIFY OR RECOVER LATEST ORDER
|--------------------------------------------------------------------------
*/

if (
    $latestOrderId <= 0 ||
    !isset($orders[$latestOrderId])
) {

    if (!empty($orders)) {

        $validOrderIds = array_keys($orders);

        $latestOrderId = max($validOrderIds);

        $_SESSION['restaurant_customer_order_id'] =
            $latestOrderId;

    } else {

        http_response_code(404);

        exit(
            'Your order could not be found for this table session. Please return to the menu or contact restaurant staff.'
        );
    }
}

$order = $orders[$latestOrderId];

/*
|--------------------------------------------------------------------------
| ONE-TIME CART CLEAR SIGNAL
|--------------------------------------------------------------------------
| This signal is created by place_order.php only after a successful
| database transaction commit.
|
| The order ID and QR token must both match the current confirmation.
| The signal is consumed only once.
|--------------------------------------------------------------------------
*/

$clearCartAfterOrder = false;

$pendingCartClear = $_SESSION['restaurant_cart_clear_after_order'] ?? null;

if (
    is_array($pendingCartClear) &&
    isset(
        $pendingCartClear['order_id'],
        $pendingCartClear['table_token']
    ) &&
    (int)$pendingCartClear['order_id'] === $latestOrderId &&
    is_string($pendingCartClear['table_token']) &&
    hash_equals($tableToken, $pendingCartClear['table_token'])
) {
    $clearCartAfterOrder = true;

    /*
     * Consume the signal.
     * Refreshing this confirmation page cannot clear a future cart.
     */
    unset($_SESSION['restaurant_cart_clear_after_order']);
}

/*
|--------------------------------------------------------------------------
| SORT ORDERS NEWEST FIRST
|--------------------------------------------------------------------------
*/

uasort(
    $orders,
    static function (array $a, array $b): int {
        return (int)$b['id'] <=> (int)$a['id'];
    }
);

/*
|--------------------------------------------------------------------------
| IDENTIFY ACTIVE ORDERS
|--------------------------------------------------------------------------
*/

$activeStatuses = [
    'pending',
    'accepted',
    'preparing',
    'ready',
    'served'
];

$activeOrders = [];

foreach ($orders as $sessionOrder) {

    $currentStatus = strtolower(
        (string)$sessionOrder['order_status']
    );

    if (in_array($currentStatus, $activeStatuses, true)) {
        $activeOrders[] = $sessionOrder;
    }
}

/*
|--------------------------------------------------------------------------
| FETCH LATEST ORDER ITEMS
|--------------------------------------------------------------------------
*/

$orderItems = [];

$itemStatement = $conn->prepare("
    SELECT
        item_name,
        item_price,
        quantity,
        line_total,
        special_instructions
    FROM restaurant_order_items
    WHERE restaurant_order_id = ?
    ORDER BY id ASC
");

if (!$itemStatement) {

    error_log(
        'HotelLux item query error: ' . $conn->error
    );

    http_response_code(500);

    exit('Unable to load your order items.');
}

$itemStatement->bind_param('i', $latestOrderId);

$itemStatement->execute();

$itemResult = $itemStatement->get_result();

while ($item = $itemResult->fetch_assoc()) {
    $orderItems[] = $item;
}

$itemStatement->close();

/*
|--------------------------------------------------------------------------
| LATEST ORDER INFORMATION
|--------------------------------------------------------------------------
*/

$status = strtolower(
    (string)$order['order_status']
);

$statusLabel = getOrderStatusLabel($status);

$statusClass = getOrderStatusClass($status);

$isCancelled = $status === 'cancelled';

$rawPaymentStatus = strtolower(
    (string)$order['payment_status']
);

$paymentStatus = ucfirst(
    str_replace('_', ' ', $rawPaymentStatus)
);

$paymentClass = match ($rawPaymentStatus) {
    'paid' => 'paid',
    'refunded' => 'refunded',
    default => 'pending'
};

$paymentMode = ucfirst(
    str_replace(
        '_',
        ' ',
        (string)($order['payment_mode'] ?? 'Not selected')
    )
);

$createdTimestamp = strtotime(
    (string)$order['created_at']
);

$createdAt = $createdTimestamp
    ? date('d M Y, h:i A', $createdTimestamp)
    : 'Date unavailable';

$tableDisplay = !empty($order['table_name'])
    ? (string)$order['table_name']
    : 'Table ' . (string)$order['table_number'];

/*
|--------------------------------------------------------------------------
| URLS AND SHARED CUSTOMER LAYOUT
|--------------------------------------------------------------------------
*/

$trackUrl = $baseUrl . '/track-order.php';

$customerPageTitle = $isCancelled
    ? 'Order Cancelled'
    : 'Order Confirmed';

$customerPageSubtitle = $isCancelled
    ? 'This order has been cancelled. You can still view your other active orders below.'
    : 'Your order has been received successfully. Our restaurant team will take care of the rest.';

$tableNumber = (string)$order['table_number'];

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

    <title><?= e($customerPageTitle) ?> | HotelLux</title>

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
            --surface-warm: #fbf8f2;
            --text: #302b32;
            --muted: #827b78;
            --border: #eae3d9;
            --green: #25815a;
            --green-soft: #e8f4eb;
            --red: #bd4d4d;
            --red-soft: #fbeceb;
            --shadow: 0 15px 45px rgba(48, 33, 59, .065);
        }

        *,
        *::before,
        *::after {
            box-sizing: border-box;
        }

        html {
            min-height: 100%;
            width: 100%;
            scroll-behavior: smooth;
            background: var(--cream);
        }

        body {
            width: 100%;
            min-height: 100vh;
            min-height: 100dvh;
            margin: 0;
            padding: 0;
            display: flex;
            flex-direction: column;
            background:
                radial-gradient(
                    circle at 50% 0%,
                    rgba(184,148,91,.10),
                    transparent 34%
                ),
                var(--cream);
            color: var(--text);
            font-family: 'DM Sans', sans-serif;
            -webkit-font-smoothing: antialiased;
            overflow-x: hidden;
        }

        a {
            color: inherit;
        }

        .page {
            flex: 1 0 auto;
            width: min(100% - 30px, 660px);
            margin: 0 auto;
            padding: 29px 0 30px;
        }

        .hero {
            padding: 8px 12px 27px;
            text-align: center;
        }

        .hero-icon {
            width: 76px;
            height: 76px;
            display: grid;
            place-items: center;
            margin: 0 auto 19px;
            border: 1px solid #d2e9d9;
            border-radius: 50%;
            background: var(--green-soft);
            color: var(--green);
            box-shadow: 0 0 0 7px rgba(37,129,90,.045);
        }

        .hero-icon.cancelled {
            border-color: #f1d4d1;
            background: var(--red-soft);
            color: var(--red);
            box-shadow: 0 0 0 7px rgba(189,77,77,.045);
        }

        .hero-icon svg {
            width: 34px;
            height: 34px;
        }

        .eyebrow {
            margin-bottom: 9px;
            color: var(--gold-dark);
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 3px;
            text-transform: uppercase;
        }

        h1 {
            margin: 0 0 10px;
            color: var(--plum);
            font-family: 'Playfair Display', serif;
            font-size: clamp(30px, 6vw, 41px);
            font-weight: 600;
        }

        .hero-description {
            max-width: 440px;
            margin: auto;
            color: var(--muted);
            font-size: 13px;
            line-height: 1.75;
        }

        .card {
            margin-bottom: 15px;
            padding: 23px;
            overflow: hidden;
            border: 1px solid var(--border);
            border-radius: 18px;
            background: var(--surface);
            box-shadow: var(--shadow);
        }

        .reference-card {
            padding: 0;
        }

        .reference-top {
            padding: 22px 23px;
            background: linear-gradient(
                115deg,
                rgba(48,33,59,.035),
                rgba(184,148,91,.07)
            );
        }

        .reference-label {
            margin-bottom: 8px;
            color: var(--muted);
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 1.8px;
        }

        .order-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 11px;
        }

        .order-number {
            color: var(--plum);
            font-size: 19px;
            font-weight: 800;
            overflow-wrap: anywhere;
        }

        .status {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 8px 11px;
            border-radius: 30px;
            font-size: 10px;
            font-weight: 800;
            white-space: nowrap;
        }

        .status-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: currentColor;
        }

        .status.pending {
            color: #94651d;
            background: #fff3dc;
        }

        .status.progress {
            color: #66508a;
            background: #f0ebf8;
        }

        .status.success {
            color: var(--green);
            background: var(--green-soft);
        }

        .status.cancelled {
            color: var(--red);
            background: var(--red-soft);
        }

        .meta-list {
            display: flex;
            flex-wrap: wrap;
            gap: 11px 20px;
            margin-top: 15px;
        }

        .meta-item {
            display: flex;
            align-items: center;
            gap: 7px;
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
            padding: 17px 23px;
            border-top: 1px dashed var(--border);
        }

        .small-label {
            margin-bottom: 5px;
            color: var(--muted);
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 1px;
        }

        .small-value {
            color: var(--plum);
            font-size: 14px;
            font-weight: 800;
        }

        .section-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-bottom: 18px;
        }

        .card-title {
            margin: 0;
            color: var(--plum);
            font-family: 'Playfair Display', serif;
            font-size: 21px;
            font-weight: 600;
        }

        .card-subtitle {
            margin: 5px 0 0;
            color: var(--muted);
            font-size: 12px;
            line-height: 1.6;
        }

        .section-icon {
            width: 39px;
            height: 39px;
            display: grid;
            place-items: center;
            flex: 0 0 auto;
            border-radius: 12px;
            background: #f5efe4;
            color: var(--gold-dark);
        }

        .section-icon svg {
            width: 19px;
            height: 19px;
        }

        .item-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 14px;
            padding: 13px 0;
            border-bottom: 1px solid #f0ebe3;
        }

        .item-row:last-of-type {
            border-bottom: 0;
        }

        .item-name {
            color: var(--text);
            font-size: 13px;
            font-weight: 700;
            line-height: 1.5;
        }

        .item-meta {
            margin-top: 5px;
            color: var(--muted);
            font-size: 11px;
        }

        .item-note {
            margin-top: 7px;
            padding-left: 9px;
            border-left: 2px solid var(--gold);
            color: var(--gold-dark);
            font-size: 11px;
            line-height: 1.6;
        }

        .item-price {
            flex: 0 0 auto;
            color: var(--plum);
            font-size: 13px;
            font-weight: 800;
            white-space: nowrap;
        }

        .divider {
            height: 1px;
            margin: 15px 0;
            background: var(--border);
        }

        .detail-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            padding: 8px 0;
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

        .discount-value {
            color: var(--green);
        }

        .total-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
        }

        .total-label {
            color: var(--plum);
            font-size: 14px;
            font-weight: 800;
        }

        .total-amount {
            color: var(--plum);
            font-family: 'Playfair Display', serif;
            font-size: 28px;
            font-weight: 700;
        }

        .payment-status {
            display: inline-flex;
            padding: 7px 11px;
            border-radius: 30px;
            font-size: 10px;
            font-weight: 800;
        }

        .payment-status.paid {
            color: var(--green);
            background: var(--green-soft);
        }

        .payment-status.pending {
            color: #94651d;
            background: #fff3dc;
        }

        .payment-status.refunded {
            color: var(--red);
            background: var(--red-soft);
        }

        .payment-note {
            display: flex;
            gap: 10px;
            margin-top: 15px;
            padding: 13px;
            border: 1px solid #efe2ca;
            border-radius: 12px;
            background: #fbf5e9;
            color: #705b3d;
            font-size: 11px;
            line-height: 1.7;
        }

        .payment-note svg {
            width: 17px;
            height: 17px;
            flex: 0 0 auto;
        }

        .payment-note.refund-note {
            border-color: #f1d4d1;
            background: var(--red-soft);
            color: #8c4545;
        }

        .instructions {
            padding: 14px;
            border-left: 3px solid var(--gold);
            border-radius: 11px;
            background: var(--surface-warm);
            color: #625b58;
            font-size: 12px;
            line-height: 1.8;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .active-order-count {
            min-width: 27px;
            height: 27px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0 8px;
            border-radius: 20px;
            background: #f5efe4;
            color: var(--gold-dark);
            font-size: 11px;
            font-weight: 800;
        }

        .active-order-card {
            padding: 16px;
            margin-top: 12px;
            border: 1px solid var(--border);
            border-radius: 14px;
            background: #fffefa;
        }

        .active-order-card:first-of-type {
            margin-top: 0;
        }

        .active-order-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 12px;
        }

        .active-order-number {
            color: var(--plum);
            font-size: 13px;
            font-weight: 800;
            overflow-wrap: anywhere;
        }

        .active-order-date {
            margin-top: 5px;
            color: var(--muted);
            font-size: 10px;
        }

        .active-order-bottom {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-top: 14px;
            padding-top: 12px;
            border-top: 1px solid #f0ebe3;
        }

        .active-order-total {
            color: var(--plum);
            font-size: 14px;
            font-weight: 800;
        }

        .active-track-link {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            color: var(--gold-dark);
            font-size: 11px;
            font-weight: 800;
            text-decoration: none;
        }

        .active-track-link:hover {
            color: var(--plum);
        }

        .active-track-link svg {
            width: 14px;
            height: 14px;
        }

        .current-order-tag {
            display: inline-block;
            margin-top: 7px;
            padding: 4px 8px;
            border-radius: 20px;
            background: var(--green-soft);
            color: var(--green);
            font-size: 9px;
            font-weight: 800;
            letter-spacing: .3px;
        }

        .track-button {
            display: flex;
            min-height: 53px;
            justify-content: center;
            align-items: center;
            gap: 10px;
            margin-top: 5px;
            padding: 14px 20px;
            border-radius: 13px;
            background: linear-gradient(
                115deg,
                var(--plum),
                var(--plum-light)
            );
            box-shadow: 0 9px 22px rgba(48,33,59,.17);
            color: white;
            text-decoration: none;
            font-size: 13px;
            font-weight: 800;
            transition: transform .2s ease;
        }

        .track-button:hover {
            transform: translateY(-2px);
        }

        .track-button svg {
            width: 18px;
            height: 18px;
        }

        .menu-button {
            display: flex;
            min-height: 49px;
            justify-content: center;
            align-items: center;
            gap: 9px;
            margin-top: 12px;
            padding: 12px 20px;
            border: 1px solid #d9c9b0;
            border-radius: 13px;
            background: #fffefa;
            color: var(--plum);
            text-decoration: none;
            font-size: 12px;
            font-weight: 800;
        }

        .menu-button:hover {
            background: #f8f1e6;
        }

        body > footer,
        body > .customer-footer,
        body > .hl-customer-footer {
            flex-shrink: 0;
            width: 100%;
            margin-top: auto;
        }

        @media (max-width: 480px) {

            .page {
                width: calc(100% - 24px);
                padding-top: 23px;
                padding-bottom: 24px;
            }

            .hero {
                padding-bottom: 23px;
            }

            .hero-icon {
                width: 70px;
                height: 70px;
            }

            .card {
                padding: 18px;
                border-radius: 16px;
                margin-bottom: 12px;
            }

            .reference-card {
                padding: 0;
            }

            .reference-top {
                padding: 19px;
            }

            .reference-bottom {
                padding: 16px 19px;
            }

            .order-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .card-title {
                font-size: 19px;
            }

            .total-amount {
                font-size: 26px;
            }

            .active-order-card {
                padding: 13px;
            }
        }

        @media (prefers-reduced-motion: reduce) {

            *,
            *::before,
            *::after {
                scroll-behavior: auto !important;
                transition-duration: .01ms !important;
            }
        }

    </style>

</head>

<body>

<?php require_once __DIR__ . '/includes/customer-header.php'; ?>

<main class="page">

    <!-- LATEST ORDER RESULT -->

    <section class="hero">

        <div class="hero-icon <?= $isCancelled ? 'cancelled' : '' ?>">

            <?php if ($isCancelled): ?>

                <svg
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2.3"
                    stroke-linecap="round"
                >
                    <path d="M18 6 6 18M6 6l12 12"/>
                </svg>

            <?php else: ?>

                <svg
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2.3"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                >
                    <path d="m5 12 4 4L19 6"/>
                </svg>

            <?php endif; ?>

        </div>

        <div class="eyebrow">
            <?= $isCancelled ? 'ORDER UPDATE' : 'THANK YOU FOR YOUR ORDER' ?>
        </div>

        <h1>
            <?= $isCancelled ? 'Order Cancelled' : 'Order Confirmed' ?>
        </h1>

        <p class="hero-description">
            <?= $isCancelled
                ? 'This order has been cancelled. You can still view your other active orders below.'
                : 'Your order has been received successfully. Our restaurant team will take care of the rest.' ?>
        </p>

    </section>

    <!-- LATEST ORDER REFERENCE -->

    <section class="card reference-card">

        <div class="reference-top">

            <div class="reference-label">
                YOUR LATEST ORDER
            </div>

            <div class="order-heading">

                <div class="order-number">
                    <?= e($order['order_number']) ?>
                </div>

                <span class="status <?= e($statusClass) ?>">

                    <span class="status-dot"></span>

                    <?= e($statusLabel) ?>

                </span>

            </div>

            <div class="meta-list">

                <div class="meta-item">

                    <svg
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    >
                        <path d="M3 10h18M5 10V6l7-3 7 3v4M5 10v10M19 10v10M3 20h18"/>
                    </svg>

                    Restaurant order

                </div>

                <div class="meta-item">

                    <svg
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8"
                        stroke-linecap="round"
                    >
                        <circle cx="12" cy="12" r="9"/>
                        <path d="M12 7v5l3 2"/>
                    </svg>

                    <?= e($createdAt) ?>

                </div>

            </div>

        </div>

        <div class="reference-bottom">

            <div>

                <div class="small-label">
                    YOUR TABLE
                </div>

                <div class="small-value">
                    <?= e($tableDisplay) ?>
                </div>

            </div>

            <div>

                <div class="small-label">
                    ORDER TYPE
                </div>

                <div class="small-value">
                    Dine-in
                </div>

            </div>

        </div>

    </section>

    <!-- ALL ACTIVE ORDERS -->

    <section class="card">

        <div class="section-heading">

            <div>

                <h2 class="card-title">
                    Your Active Orders
                </h2>

                <p class="card-subtitle">
                    All orders placed during this table session.
                </p>

            </div>

            <span class="active-order-count">
                <?= count($activeOrders) ?>
            </span>

        </div>

        <?php if (empty($activeOrders)): ?>

            <p class="card-subtitle">
                You currently have no active orders. You can browse the menu and place another order whenever you like.
            </p>

        <?php else: ?>

            <?php foreach ($activeOrders as $activeOrder): ?>

                <?php

                $activeOrderId = (int)$activeOrder['id'];

                $activeStatus = strtolower(
                    (string)$activeOrder['order_status']
                );

                $activeCreated = strtotime(
                    (string)$activeOrder['created_at']
                );

                $activeDate = $activeCreated
                    ? date('d M Y, h:i A', $activeCreated)
                    : 'Date unavailable';

                $activeIsLatest = $activeOrderId === $latestOrderId;

                ?>

                <div class="active-order-card">

                    <div class="active-order-top">

                        <div>

                            <div class="active-order-number">
                                <?= e($activeOrder['order_number']) ?>
                            </div>

                            <div class="active-order-date">
                                <?= e($activeDate) ?>
                            </div>

                            <?php if ($activeIsLatest): ?>

                                <span class="current-order-tag">
                                    LATEST ORDER
                                </span>

                            <?php endif; ?>

                        </div>

                        <span class="status <?= e(getOrderStatusClass($activeStatus)) ?>">

                            <span class="status-dot"></span>

                            <?= e(getOrderStatusLabel($activeStatus)) ?>

                        </span>

                    </div>

                    <div class="active-order-bottom">

                        <span class="active-order-total">
                            <?= money($activeOrder['total_amount']) ?>
                        </span>

                        <a
                            class="active-track-link"
                            href="<?= e($trackUrl) ?>"
                        >

                            Track order

                            <svg
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                            >
                                <path d="M5 12h14m-7-7 7 7-7 7"/>
                            </svg>

                        </a>

                    </div>

                </div>

            <?php endforeach; ?>

        <?php endif; ?>

    </section>

    <!-- LATEST ORDER SUMMARY -->

    <section class="card">

        <div class="section-heading">

            <div>

                <h2 class="card-title">
                    Order Summary
                </h2>

                <p class="card-subtitle">
                    Details of your latest order.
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
                    <path d="M6 2v20M10 2v7a4 4 0 0 1-4 4M18 2v20M18 2c-3 3-3 8 0 10"/>
                </svg>

            </div>

        </div>

        <?php if (empty($orderItems)): ?>

            <p class="card-subtitle">
                No order items were found.
            </p>

        <?php else: ?>

            <?php foreach ($orderItems as $item): ?>

                <div class="item-row">

                    <div>

                        <div class="item-name">
                            <?= e($item['item_name']) ?>
                        </div>

                        <div class="item-meta">
                            <?= money($item['item_price']) ?>
                            ×
                            <?= (int)$item['quantity'] ?>
                        </div>

                        <?php if (!empty($item['special_instructions'])): ?>

                            <div class="item-note">
                                Note:
                                <?= e($item['special_instructions']) ?>
                            </div>

                        <?php endif; ?>

                    </div>

                    <div class="item-price">
                        <?= money($item['line_total']) ?>
                    </div>

                </div>

            <?php endforeach; ?>

        <?php endif; ?>

        <div class="divider"></div>

        <div class="detail-row">

            <span class="detail-label">
                Subtotal
            </span>

            <span class="detail-value">
                <?= money($order['subtotal']) ?>
            </span>

        </div>

        <div class="detail-row">

            <span class="detail-label">
                Tax
            </span>

            <span class="detail-value">
                <?= money($order['tax_amount']) ?>
            </span>

        </div>

        <?php if ((float)$order['discount_amount'] > 0): ?>

            <div class="detail-row">

                <span class="detail-label">
                    Discount
                </span>

                <span class="detail-value discount-value">
                    -<?= money($order['discount_amount']) ?>
                </span>

            </div>

        <?php endif; ?>

        <div class="divider"></div>

        <div class="total-row">

            <span class="total-label">
                Total Amount
            </span>

            <span class="total-amount">
                <?= money($order['total_amount']) ?>
            </span>

        </div>

    </section>

    <!-- PAYMENT DETAILS -->

    <section class="card">

        <div class="section-heading">

            <div>

                <h2 class="card-title">
                    Payment Details
                </h2>

                <p class="card-subtitle">
                    Your selected payment information.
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
                    <rect x="2" y="5" width="20" height="14" rx="3"/>
                    <path d="M2 10h20M6 15h4"/>
                </svg>

            </div>

        </div>

        <div class="detail-row">

            <span class="detail-label">
                Payment method
            </span>

            <span class="detail-value">
                <?= e($paymentMode) ?>
            </span>

        </div>

        <div class="detail-row">

            <span class="detail-label">
                Payment status
            </span>

            <span class="payment-status <?= e($paymentClass) ?>">
                <?= e($paymentStatus) ?>
            </span>

        </div>

        <?php if (in_array(
            $rawPaymentStatus,
            ['unpaid', 'partially_paid', 'pending'],
            true
        )): ?>

            <div class="payment-note">

                <svg
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8"
                    stroke-linecap="round"
                >
                    <circle cx="12" cy="12" r="9"/>
                    <path d="M12 8v4M12 16h.01"/>
                </svg>

                <span>
                    Your payment has not yet been confirmed.
                    Please complete the payment with our restaurant team.
                    Online UPI and card processing is not currently available on this page.
                </span>

            </div>

        <?php elseif ($rawPaymentStatus === 'refunded'): ?>

            <div class="payment-note refund-note">

                <span>
                    Your payment is marked as refunded.
                    Please contact our restaurant team if you need further assistance.
                </span>

            </div>

        <?php endif; ?>

    </section>

    <!-- SPECIAL INSTRUCTIONS -->

    <?php if (!empty($order['special_instructions'])): ?>

        <section class="card">

            <div class="section-heading">

                <div>

                    <h2 class="card-title">
                        Special Instructions
                    </h2>

                    <p class="card-subtitle">
                        Your note for the restaurant team.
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
                        <path d="M12 20h9"/>
                        <path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L8 18l-4 1 1-4Z"/>
                    </svg>

                </div>

            </div>

            <div class="instructions">
                <?= e($order['special_instructions']) ?>
            </div>

        </section>

    <?php endif; ?>

    <!-- TRACK LATEST ORDER -->

    <a
        class="track-button"
        href="<?= e($trackUrl) ?>"
    >

        Track Latest Order

        <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="2"
            stroke-linecap="round"
            stroke-linejoin="round"
        >
            <path d="M5 12h14m-7-7 7 7-7 7"/>
        </svg>

    </a>

    <!-- ADD ANOTHER ORDER -->

    <a
        class="menu-button"
        href="<?= e($menuUrl) ?>"
    >

        + Place Another Order

    </a>

</main>

<?php require_once __DIR__ . '/includes/customer-footer.php'; ?>

<?php
$activeCustomerNav = 'order';
require_once __DIR__ . '/includes/customer-bottom-nav.php';
?>

<!--
|--------------------------------------------------------------------------
| CLEAR CART AFTER SUCCESSFUL ORDER CONFIRMATION
|--------------------------------------------------------------------------
| This JavaScript is rendered only when:
| 1. The order exists in the verified table session.
| 2. The order ID matches the one-time session signal.
| 3. The QR token matches the current table session.
|
| The signal has already been consumed above, so refreshing this page
| will not clear a new cart.
|--------------------------------------------------------------------------
-->

<?php if ($clearCartAfterOrder): ?>

<script>
(function () {
    'use strict';

    /*
     * Must match customer-cart.js:
     * hotellux_restaurant_cart_ + QR table token
     */
    const cartKey = 'hotellux_restaurant_cart_' +
        <?= json_encode(
            $tableToken,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        ) ?>;

    try {

        localStorage.removeItem(cartKey);

        /*
         * Notify any active cart UI that the cart has been cleared.
         */
        window.dispatchEvent(
            new CustomEvent('hotellux:cart-cleared', {
                detail: {
                    reason: 'order-placed'
                }
            })
        );

    } catch (error) {

        console.error(
            'HotelLux: Unable to clear the restaurant cart.',
            error
        );

    }

})();
</script>

<?php endif; ?>

</body>
</html>