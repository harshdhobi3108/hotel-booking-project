<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HOTEL LUX - CUSTOMER CHECKOUT
|--------------------------------------------------------------------------
| File: restaurant/checkout.php
|--------------------------------------------------------------------------
*/

define('HOTELLUX_RESTAURANT_ACCESS', true);

require_once __DIR__ . '/config/restaurant_config.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function checkoutEscape($value): string
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

/* QR token validation */
$pageError = '';
$table = null;

$rawToken = $_GET['token'] ?? '';
$token = is_string($rawToken) ? trim($rawToken) : '';

if (
    strlen($token) !== 64 ||
    preg_match('/\A[a-fA-F0-9]{64}\z/', $token) !== 1
) {
    http_response_code(400);
    $pageError = 'Invalid QR code. Please scan your restaurant table QR code again.';
} else {
    $stmt = $conn->prepare("
        SELECT id, table_number, table_name, capacity, status
        FROM restaurant_tables
        WHERE qr_token = ?
        LIMIT 1
    ");

    if (!$stmt) {
        error_log('HotelLux Checkout: ' . $conn->error);
        http_response_code(500);
        $pageError = 'Unable to verify your restaurant table. Please try again.';
    } else {
        $stmt->bind_param('s', $token);

        if (!$stmt->execute()) {
            error_log('HotelLux Checkout: ' . $stmt->error);
            http_response_code(500);
            $pageError = 'Unable to verify your restaurant table. Please try again.';
        } else {
            $result = $stmt->get_result();
            $table = $result ? $result->fetch_assoc() : null;

            if (!$table) {
                http_response_code(404);
                $pageError = 'This QR code is not registered with our restaurant.';
            } elseif (strtolower((string)$table['status']) !== 'active') {
                http_response_code(403);
                $pageError = 'This restaurant table is currently inactive.';
                $table = null;
            }
        }

        $stmt->close();
    }
}

/* CSRF token */
if ($pageError === '') {
    if (
        empty($_SESSION['restaurant_checkout_csrf']) ||
        !is_string($_SESSION['restaurant_checkout_csrf'])
    ) {
        $_SESSION['restaurant_checkout_csrf'] = bin2hex(random_bytes(32));
    }
}

/* Page configuration */
$restaurantName = defined('RESTAURANT_NAME')
    ? RESTAURANT_NAME
    : 'HotelLux Restaurant';

$baseUrl = rtrim(RESTAURANT_BASE_URL, '/');

$tableName = '';

if ($table) {
    $tableName = !empty($table['table_name'])
        ? (string)$table['table_name']
        : (string)$table['table_number'];
}

$menuUrl = $baseUrl . '/menu.php?token=' . urlencode($token);
$csrfToken = $_SESSION['restaurant_checkout_csrf'] ?? '';

$customerPageTitle = 'Complete Your Order';
$customerPageSubtitle = 'Review your dishes and confirm your dining information.';
$tableNumber = $table ? (string)$table['table_number'] : '';
$customerFooterText = 'Thank you for choosing HotelLux. We look forward to serving you again.';
$activeCustomerNav = 'checkout';

/* Customer login */
$isLoggedIn = (int)($_SESSION['user_id'] ?? 0) > 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#2b1d35">
    <meta name="robots" content="noindex, nofollow">

    <title>Checkout | <?= checkoutEscape($restaurantName) ?></title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">

    <style>
        :root {
            --plum:#30213b;
            --plum-dark:#24172f;
            --plum-light:#493653;
            --gold:#b8945b;
            --gold-dark:#967344;
            --gold-soft:#e7d6b9;
            --cream:#f7f3ec;
            --surface:#fffefa;
            --surface-warm:#fbf8f2;
            --text:#302b32;
            --muted:#827b78;
            --border:#eae3d9;
            --green:#25815a;
            --red:#bd4d4d;
            --shadow-card:0 5px 22px rgba(47,34,44,.055);
            --radius-card:16px;
        }

        * { box-sizing:border-box; }

        html {
            scroll-behavior:smooth;
            -webkit-text-size-adjust:100%;
        }

        body {
            margin:0;
            min-height:100vh;
            background:var(--cream);
            color:var(--text);
            font-family:'DM Sans',sans-serif;
            -webkit-font-smoothing:antialiased;
            overflow-x:hidden;
        }

        button,input,textarea,select { font:inherit; }
        button { -webkit-tap-highlight-color:transparent; }
        a { color:inherit;text-decoration:none; }

        [hidden] { display:none !important; }

        .page-container {
            width:100%;
            max-width:1050px;
            margin:0 auto;
            padding:0 22px;
        }

        .intro-section { padding:35px 0 25px; }

        .intro-eyebrow {
            display:flex;
            align-items:center;
            gap:10px;
            color:var(--gold-dark);
            font-size:10px;
            font-weight:800;
            letter-spacing:2.1px;
            text-transform:uppercase;
        }

        .intro-eyebrow::before {
            content:"";
            width:26px;
            height:1px;
            background:var(--gold);
        }

        .intro-section h1 {
            margin:11px 0 0;
            color:var(--plum);
            font-family:'Playfair Display',serif;
            font-size:clamp(30px,5vw,42px);
            font-weight:600;
            line-height:1.12;
        }

        .intro-section p {
            max-width:570px;
            margin:12px 0 0;
            color:var(--muted);
            font-size:13px;
            line-height:1.8;
        }

        .checkout-layout {
            display:grid;
            grid-template-columns:minmax(0,1.4fr) minmax(290px,.85fr);
            align-items:start;
            gap:24px;
            padding-bottom:45px;
        }

        .checkout-main {
            display:flex;
            flex-direction:column;
            gap:20px;
            min-width:0;
        }

        .checkout-card {
            padding:25px;
            border:1px solid var(--border);
            border-radius:var(--radius-card);
            background:var(--surface);
            box-shadow:var(--shadow-card);
        }

        .section-heading {
            display:flex;
            align-items:center;
            gap:13px;
            margin-bottom:22px;
        }

        .section-icon {
            display:flex;
            align-items:center;
            justify-content:center;
            width:42px;
            height:42px;
            flex-shrink:0;
            border:1px solid #e9ddca;
            border-radius:11px;
            background:#f6f0e6;
            color:var(--gold-dark);
        }

        .section-icon svg { width:19px;height:19px; }

        .section-heading h2 {
            margin:0;
            color:var(--plum);
            font-family:'Playfair Display',serif;
            font-size:23px;
            font-weight:600;
        }

        .section-heading p {
            margin:5px 0 0;
            color:var(--muted);
            font-size:10px;
        }

        .form-group { margin-bottom:19px; }
        .form-group:last-child { margin-bottom:0; }

        .form-label {
            display:block;
            margin-bottom:8px;
            color:#514950;
            font-size:11px;
            font-weight:700;
        }

        .required { color:var(--red); }

        .form-control {
            display:block;
            width:100%;
            min-height:49px;
            padding:13px 14px;
            border:1px solid #e5ddd2;
            border-radius:8px;
            outline:none;
            background:var(--surface-warm);
            color:var(--text);
            font-size:12px;
            transition:border-color .2s,box-shadow .2s,background .2s;
        }

        .form-control::placeholder { color:#aaa198; }

        .form-control:focus {
            border-color:var(--gold);
            background:white;
            box-shadow:0 0 0 3px rgba(184,148,91,.12);
        }

        textarea.form-control {
            min-height:105px;
            resize:vertical;
            line-height:1.7;
        }

        .form-hint {
            margin-top:7px;
            color:#968c82;
            font-size:10px;
            line-height:1.6;
        }

        .form-row {
            display:grid;
            grid-template-columns:repeat(2,minmax(0,1fr));
            gap:14px;
        }

        .customer-type-options {
            display:grid;
            grid-template-columns:repeat(2,minmax(0,1fr));
            gap:12px;
        }

        .choice-card {
            display:flex;
            align-items:flex-start;
            gap:11px;
            min-width:0;
            padding:15px;
            border:1px solid #e7dfd4;
            border-radius:10px;
            background:var(--surface-warm);
            cursor:pointer;
            transition:border-color .2s,background .2s,box-shadow .2s;
        }

        .choice-card:has(input:checked) {
            border-color:var(--gold);
            background:#fbf7ef;
            box-shadow:0 0 0 2px rgba(184,148,91,.10);
        }

        .choice-card input {
            width:16px;
            height:16px;
            margin:2px 0 0;
            flex-shrink:0;
            accent-color:var(--plum);
        }

        .choice-copy { min-width:0; }

        .choice-copy strong {
            display:block;
            color:var(--plum);
            font-size:12px;
            font-weight:800;
        }

        .choice-copy small {
            display:block;
            margin-top:5px;
            color:var(--muted);
            font-size:10px;
            line-height:1.5;
        }

        .payment-options {
            display:grid;
            grid-template-columns:repeat(3,minmax(0,1fr));
            gap:10px;
        }

        .payment-option {
            position:relative;
            display:flex;
            flex-direction:column;
            align-items:center;
            justify-content:center;
            gap:9px;
            min-height:91px;
            padding:12px 7px;
            border:1px solid #e7dfd4;
            border-radius:10px;
            background:var(--surface-warm);
            text-align:center;
            cursor:pointer;
            transition:border-color .2s,background .2s;
        }

        .payment-option:has(input:checked) {
            border-color:var(--gold);
            background:#fbf7ef;
            box-shadow:0 0 0 2px rgba(184,148,91,.10);
        }

        .payment-option input {
            position:absolute;
            top:9px;
            right:9px;
            width:14px;
            height:14px;
            accent-color:var(--plum);
        }

        .payment-icon {
            display:flex;
            align-items:center;
            justify-content:center;
            width:32px;
            height:32px;
            border-radius:9px;
            background:#f0e8dc;
            color:var(--plum);
        }

        .payment-icon svg { width:18px;height:18px; }

        .payment-option strong {
            color:var(--plum);
            font-size:11px;
            font-weight:800;
        }

        .payment-help {
            margin-top:15px;
            padding:13px 14px;
            border:1px solid #eae3d9;
            border-radius:8px;
            background:#fbf8f2;
            color:#766e67;
            font-size:10px;
            line-height:1.7;
        }

        .payment-help strong {
            display:block;
            margin-bottom:4px;
            color:var(--plum);
            font-size:11px;
        }

        .room-charge-notice {
            margin-top:15px;
            padding:13px;
            border:1px solid #eadfcd;
            border-radius:8px;
            background:#faf5eb;
            color:#76664e;
            font-size:10px;
            line-height:1.7;
        }

        .room-charge-notice strong {
            display:block;
            margin-bottom:4px;
            color:var(--plum);
            font-size:11px;
        }

        .login-notice {
            margin-top:12px;
            padding:12px 13px;
            border:1px solid #eadfcd;
            border-radius:8px;
            background:#faf5eb;
            color:#76664e;
            font-size:10px;
            line-height:1.7;
        }

        .summary-card {
            position:sticky;
            top:20px;
            overflow:hidden;
            border:1px solid var(--border);
            border-radius:var(--radius-card);
            background:var(--surface);
            box-shadow:var(--shadow-card);
        }

        .summary-header {
            padding:21px 22px;
            background:radial-gradient(ellipse at 100% 0%,rgba(184,148,91,.18),transparent 60%),linear-gradient(125deg,#24172f,#30213b);
            color:white;
        }

        .summary-header small {
            display:block;
            color:var(--gold-soft);
            font-size:9px;
            font-weight:800;
            letter-spacing:1.8px;
            text-transform:uppercase;
        }

        .summary-header h2 {
            margin:7px 0 0;
            color:white;
            font-family:'Playfair Display',serif;
            font-size:25px;
            font-weight:600;
        }

        .summary-body { padding:21px; }

        .table-summary {
            display:flex;
            align-items:center;
            justify-content:space-between;
            gap:10px;
            margin-bottom:17px;
            padding:12px 13px;
            border:1px solid #eee5d8;
            border-radius:8px;
            background:var(--surface-warm);
        }

        .table-summary span {
            color:var(--muted);
            font-size:10px;
        }

        .table-summary strong {
            color:var(--plum);
            font-size:11px;
        }

        .cart-empty {
            padding:24px 12px;
            border:1px dashed #ded3c5;
            border-radius:9px;
            color:var(--muted);
            font-size:11px;
            line-height:1.7;
            text-align:center;
        }

        .cart-empty strong {
            display:block;
            margin-bottom:5px;
            color:var(--plum);
            font-size:13px;
        }

        .cart-items {
            display:flex;
            flex-direction:column;
            gap:13px;
            margin-bottom:18px;
        }

        .cart-item {
            display:flex;
            align-items:flex-start;
            justify-content:space-between;
            gap:10px;
            padding-bottom:13px;
            border-bottom:1px solid #f0eae1;
        }

        .cart-item-info { min-width:0; }

        .cart-item-info strong {
            display:block;
            color:var(--plum);
            font-size:11px;
            line-height:1.5;
            overflow-wrap:anywhere;
        }

        .cart-item-info small {
            display:block;
            margin-top:4px;
            color:var(--muted);
            font-size:10px;
        }

        .cart-item-price {
            flex-shrink:0;
            color:var(--plum);
            font-size:11px;
            font-weight:800;
            white-space:nowrap;
        }

        .summary-divider {
            height:1px;
            margin:16px 0;
            background:#eee7de;
        }

        .summary-line {
            display:flex;
            align-items:center;
            justify-content:space-between;
            gap:10px;
            margin-bottom:12px;
            color:#77706a;
            font-size:11px;
        }

        .summary-line strong {
            color:var(--text);
            font-weight:700;
        }

        .summary-total {
            display:flex;
            align-items:center;
            justify-content:space-between;
            gap:10px;
            margin-top:16px;
            padding-top:17px;
            border-top:1px solid #e9dfd2;
        }

        .summary-total span {
            color:var(--plum);
            font-size:12px;
            font-weight:800;
        }

        .summary-total strong {
            color:var(--plum);
            font-size:23px;
            font-weight:800;
        }

        .summary-note {
            margin-top:15px;
            color:#93897e;
            font-size:9px;
            line-height:1.7;
        }

        .place-order-button {
            display:flex;
            align-items:center;
            justify-content:center;
            width:100%;
            min-height:53px;
            margin-top:19px;
            padding:13px 16px;
            border:1px solid var(--plum);
            border-radius:8px;
            background:var(--plum);
            color:white;
            font-size:11px;
            font-weight:800;
            letter-spacing:.8px;
            cursor:pointer;
            transition:background .2s,transform .2s;
            touch-action:manipulation;
        }

        .place-order-button:hover {
            border-color:var(--plum-light);
            background:var(--plum-light);
        }

        .place-order-button:active { transform:scale(.985); }

        .place-order-button:disabled {
            opacity:.55;
            cursor:not-allowed;
        }

        .secure-note {
            display:flex;
            align-items:center;
            justify-content:center;
            gap:7px;
            margin-top:13px;
            color:#92887e;
            font-size:9px;
        }

        .secure-note svg {
            width:13px;
            height:13px;
            color:var(--green);
        }

        .back-menu {
            display:inline-flex;
            align-items:center;
            gap:8px;
            margin-top:5px;
            color:var(--gold-dark);
            font-size:11px;
            font-weight:800;
        }

        .back-menu:hover { color:var(--plum); }
        .back-menu svg { width:15px;height:15px; }

        .error-page {
            display:flex;
            align-items:center;
            justify-content:center;
            min-height:100vh;
            min-height:100dvh;
            padding:24px;
            background:var(--cream);
        }

        .error-card {
            width:100%;
            max-width:420px;
            padding:38px 26px;
            border:1px solid var(--border);
            border-radius:17px;
            background:var(--surface);
            box-shadow:var(--shadow-card);
            text-align:center;
        }

        .error-brand {
            color:var(--plum);
            font-family:'Playfair Display',serif;
            font-size:29px;
        }

        .error-card h1 {
            margin:24px 0 10px;
            color:var(--plum);
            font-family:'Playfair Display',serif;
            font-size:25px;
            font-weight:600;
        }

        .error-card p {
            color:var(--muted);
            font-size:13px;
            line-height:1.8;
        }

        @media(max-width:760px) {
            .page-container { padding:0 16px; }
            .intro-section { padding:29px 0 22px; }
            .intro-section h1 { font-size:34px; }
            .intro-section p { font-size:12px; }

            .checkout-layout {
                grid-template-columns:minmax(0,1fr);
                gap:19px;
                padding-bottom:30px;
            }

            .checkout-main { gap:17px; }

            .checkout-card {
                padding:20px 17px;
                border-radius:14px;
            }

            .section-heading { margin-bottom:19px; }
            .section-heading h2 { font-size:21px; }
            .summary-card { position:static; }
            .summary-header { padding:19px; }
            .summary-body { padding:18px; }
        }

        @media(max-width:380px) {
            .page-container { padding:0 12px; }
            .intro-section h1 { font-size:30px; }
            .checkout-card { padding:17px 14px; }

            .customer-type-options {
                grid-template-columns:minmax(0,1fr);
            }

            .payment-options { gap:7px; }

            .payment-option {
                min-height:85px;
                padding:10px 5px;
            }

            .payment-option strong { font-size:10px; }

            .form-row {
                grid-template-columns:minmax(0,1fr);
                gap:0;
            }
        }

        @media(prefers-reduced-motion:reduce) {
            *,*::before,*::after {
                scroll-behavior:auto!important;
                animation-duration:.01ms!important;
                transition-duration:.01ms!important;
            }
        }
    </style>
</head>

<body>

<?php if ($pageError !== ''): ?>

    <main class="error-page">
        <div class="error-card">
            <div class="error-brand">HotelLux</div>
            <h1>Unable to Open Checkout</h1>
            <p><?= checkoutEscape($pageError) ?></p>
            <p>Please contact our restaurant staff for assistance.</p>
        </div>
    </main>

<?php else: ?>

    <?php require_once __DIR__ . '/includes/customer-header.php'; ?>

    <main class="page-container">

        <section class="intro-section">
            <div class="intro-eyebrow">Almost there</div>
            <h1>Complete Your Order</h1>
            <p>
                Just a few details before our kitchen starts preparing
                your selected dishes. Please review your order and
                confirm your dining information.
            </p>
        </section>

        <form
            id="restaurantCheckoutForm"
            action="<?= checkoutEscape($baseUrl) ?>/place_order.php"
            method="POST"
            autocomplete="on"
        >
            <input type="hidden" name="csrf_token" value="<?= checkoutEscape($csrfToken) ?>">
            <input type="hidden" name="table_token" value="<?= checkoutEscape($token) ?>">
            <input type="hidden" name="cart_items" id="cartItemsInput" value="">

            <div class="checkout-layout">

                <div class="checkout-main">

                    <!-- CUSTOMER INFORMATION -->
                    <section class="checkout-card">

                        <div class="section-heading">
                            <div class="section-icon">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                                    <circle cx="12" cy="8" r="4"/>
                                    <path d="M5 21v-2a7 7 0 0 1 14 0v2"/>
                                </svg>
                            </div>

                            <div>
                                <h2>Your Information</h2>
                                <p>Tell us who is placing this order</p>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="form-label">
                                I am dining as <span class="required">*</span>
                            </label>

                            <div class="customer-type-options">

                                <label class="choice-card">
                                    <input
                                        type="radio"
                                        name="customer_type"
                                        value="WALK_IN"
                                        checked
                                        required
                                    >
                                    <span class="choice-copy">
                                        <strong>Walk-in Guest</strong>
                                        <small>Dining at the restaurant</small>
                                    </span>
                                </label>

                                <label class="choice-card">
                                    <input
                                        type="radio"
                                        name="customer_type"
                                        value="HOTEL_GUEST"
                                        required
                                    >
                                    <span class="choice-copy">
                                        <strong>Hotel Guest</strong>
                                        <small>Currently staying at HotelLux</small>
                                    </span>
                                </label>

                            </div>

                            <div class="login-notice" id="hotelLoginNotice" hidden>
                                Please log in to your HotelLux customer account to place
                                an order as a Hotel Guest. Your active hotel booking
                                will be verified when you submit the order.
                            </div>
                        </div>

                        <div class="form-row">

                            <div class="form-group">
                                <label class="form-label" for="customerName">
                                    Full Name <span class="required">*</span>
                                </label>

                                <input
                                    type="text"
                                    id="customerName"
                                    name="customer_name"
                                    class="form-control"
                                    placeholder="Enter your full name"
                                    maxlength="100"
                                    autocomplete="name"
                                    required
                                >
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="customerPhone">
                                    Mobile Number <span class="required">*</span>
                                </label>

                                <input
                                    type="tel"
                                    id="customerPhone"
                                    name="customer_phone"
                                    class="form-control"
                                    placeholder="+91 98765 43210"
                                    maxlength="30"
                                    autocomplete="tel"
                                    inputmode="tel"
                                    required
                                >
                            </div>

                        </div>

                        <div class="form-group">
                            <label class="form-label" for="specialInstructions">
                                Special Instructions
                            </label>

                            <textarea
                                id="specialInstructions"
                                name="special_instructions"
                                class="form-control"
                                placeholder="Any allergies, preferences or special requests?"
                                maxlength="1000"
                            ></textarea>

                            <div class="form-hint">
                                Please mention any important food preferences or preparation requests.
                            </div>
                        </div>

                    </section>

                    <!-- PAYMENT METHOD -->
                    <section class="checkout-card">

                        <div class="section-heading">
                            <div class="section-icon">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                                    <rect x="2.5" y="5" width="19" height="14" rx="2"/>
                                    <path d="M2.5 10h19M7 15h3"/>
                                </svg>
                            </div>

                            <div>
                                <h2>Payment Method</h2>
                                <p>Select how you would like to pay</p>
                            </div>
                        </div>

                        <div class="payment-options">

                            <!-- CASH -->
                            <label class="payment-option">
                                <input
                                    type="radio"
                                    name="payment_mode"
                                    value="cash"
                                    checked
                                    required
                                >

                                <span class="payment-icon">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                                        <rect x="2" y="5" width="20" height="14" rx="2"/>
                                        <circle cx="12" cy="12" r="3"/>
                                        <path d="M6 9h.01M18 15h.01"/>
                                    </svg>
                                </span>

                                <strong>Cash</strong>
                            </label>

                            <!-- UPI -->
                            <label class="payment-option">
                                <input
                                    type="radio"
                                    name="payment_mode"
                                    value="upi"
                                    required
                                >

                                <span class="payment-icon">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                                        <path d="m13 2-9 12h7l-1 8 10-13h-7z"/>
                                    </svg>
                                </span>

                                <strong>UPI</strong>
                            </label>

                            <!-- CARD -->
                            <label class="payment-option">
                                <input
                                    type="radio"
                                    name="payment_mode"
                                    value="card"
                                    required
                                >

                                <span class="payment-icon">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                                        <rect x="2" y="5" width="20" height="14" rx="2"/>
                                        <path d="M2 10h20M6 15h4"/>
                                    </svg>
                                </span>

                                <strong>Card</strong>
                            </label>

                            <!-- ROOM CHARGE -->
                            <label
                                class="payment-option"
                                id="roomChargeOption"
                                hidden
                            >
                                <input
                                    type="radio"
                                    name="payment_mode"
                                    value="room_charge"
                                    id="roomChargeRadio"
                                >

                                <span class="payment-icon">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                                        <path d="M3 21V8l9-5 9 5v13"/>
                                        <path d="M7 21v-7h10v7M9 10h.01M15 10h.01"/>
                                    </svg>
                                </span>

                                <strong>Room Charge</strong>
                            </label>

                        </div>

                        <div class="payment-help" id="paymentHelp">
                            <strong id="paymentHelpTitle">Cash Payment</strong>
                            <span id="paymentHelpText">
                                Pay cash directly to our restaurant staff. Your payment
                                will be marked as paid after staff confirms collection.
                            </span>
                        </div>

                        <div class="room-charge-notice" id="roomChargeNotice" hidden>
                            <strong>Hotel Room Payment</strong>
                            Your restaurant order will be added to your active hotel
                            booking. The amount remains pending until it is collected
                            with your hotel bill at checkout. Your booking is verified
                            securely when you submit the order.
                        </div>

                    </section>

                    <a href="<?= checkoutEscape($menuUrl) ?>" class="back-menu">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path d="m15 18-6-6 6-6"/>
                        </svg>
                        Back to Menu
                    </a>

                </div>

                <!-- ORDER SUMMARY -->
                <aside class="summary-card">

                    <div class="summary-header">
                        <small>Your Selection</small>
                        <h2>Order Summary</h2>
                    </div>

                    <div class="summary-body">

                        <div class="table-summary">
                            <span>Dining Table</span>
                            <strong><?= checkoutEscape($tableName) ?></strong>
                        </div>

                        <div class="cart-empty" id="cartEmpty">
                            <strong>Your cart is empty</strong>
                            Your selected dishes will appear here.
                        </div>

                        <div class="cart-items" id="cartItems" hidden></div>

                        <div class="summary-divider"></div>

                        <div class="summary-line">
                            <span>Items</span>
                            <strong id="summaryItemCount">0</strong>
                        </div>

                        <div class="summary-line">
                            <span>Subtotal</span>
                            <strong id="summarySubtotal">₹0.00</strong>
                        </div>

                        <div class="summary-line">
                            <span>Taxes</span>
                            <strong>As applicable</strong>
                        </div>

                        <div class="summary-total">
                            <span>Order Subtotal</span>
                            <strong id="summaryTotal">₹0.00</strong>
                        </div>

                        <p class="summary-note">
                            Final taxes and charges, if applicable, will be calculated
                            and confirmed by the server when your order is submitted.
                        </p>

                        <button
                            type="submit"
                            class="place-order-button"
                            id="placeOrderButton"
                            disabled
                        >
                            PLACE YOUR ORDER
                        </button>

                        <div class="secure-note">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <rect x="4" y="10" width="16" height="11" rx="2"/>
                                <path d="M8 10V7a4 4 0 1 1 8 0v3"/>
                                <path d="M12 14v3"/>
                            </svg>
                            Your order details are securely submitted
                        </div>

                    </div>
                </aside>

            </div>
        </form>

    </main>

    <?php require_once __DIR__ . '/includes/customer-footer.php'; ?>
    <?php require_once __DIR__ . '/includes/customer-bottom-nav.php'; ?>

    <script>
        document.addEventListener('DOMContentLoaded', function () {

            const token = <?= json_encode($token) ?>;
            const isLoggedIn = <?= $isLoggedIn ? 'true' : 'false' ?>;

            const cartStorageKey = 'hotellux_restaurant_cart_' + token;

            const cartItemsContainer = document.getElementById('cartItems');
            const cartEmpty = document.getElementById('cartEmpty');
            const cartItemsInput = document.getElementById('cartItemsInput');

            const itemCountElement = document.getElementById('summaryItemCount');
            const subtotalElement = document.getElementById('summarySubtotal');
            const totalElement = document.getElementById('summaryTotal');

            const submitButton = document.getElementById('placeOrderButton');
            const checkoutForm = document.getElementById('restaurantCheckoutForm');

            const roomChargeOption = document.getElementById('roomChargeOption');
            const roomChargeRadio = document.getElementById('roomChargeRadio');
            const roomChargeNotice = document.getElementById('roomChargeNotice');

            const hotelLoginNotice = document.getElementById('hotelLoginNotice');

            const paymentHelpTitle = document.getElementById('paymentHelpTitle');
            const paymentHelpText = document.getElementById('paymentHelpText');

            let isSubmitting = false;

            function escapeHtml(value) {
                return String(value ?? '').replace(/[&<>"']/g, function (character) {
                    return {
                        '&': '&amp;',
                        '<': '&lt;',
                        '>': '&gt;',
                        '"': '&quot;',
                        "'": '&#039;'
                    }[character];
                });
            }

            function formatPrice(value) {
                return '₹' + Number(value).toFixed(2);
            }

            function getCart() {
                try {
                    const stored = localStorage.getItem(cartStorageKey);

                    if (!stored) return [];

                    const parsed = JSON.parse(stored);

                    if (!Array.isArray(parsed)) return [];

                    return parsed.map(function (item) {

                        const id = Number(item.id ?? item.item_id);
                        const quantity = Number(item.quantity);
                        const name = String(item.name ?? item.item_name ?? '');
                        const price = Number(item.price ?? item.item_price ?? 0);

                        if (
                            !Number.isInteger(id) ||
                            id <= 0 ||
                            !Number.isInteger(quantity) ||
                            quantity < 1 ||
                            quantity > 20 ||
                            !Number.isFinite(price) ||
                            price < 0
                        ) {
                            return null;
                        }

                        return { id, name, price, quantity };

                    }).filter(Boolean);

                } catch (error) {
                    console.error('HotelLux checkout: Unable to read cart.', error);
                    return [];
                }
            }

            function renderCart() {

                const cart = getCart();

                cartItemsContainer.innerHTML = '';

                let subtotal = 0;
                let totalQuantity = 0;

                const validItems = [];

                cart.forEach(function (item) {

                    const lineTotal = item.price * item.quantity;

                    subtotal += lineTotal;
                    totalQuantity += item.quantity;

                    validItems.push({
                        id: item.id,
                        quantity: item.quantity
                    });

                    const row = document.createElement('div');
                    row.className = 'cart-item';

                    row.innerHTML = `
                        <div class="cart-item-info">
                            <strong>${escapeHtml(item.name || 'Menu Item')}</strong>
                            <small>${item.quantity} × ${formatPrice(item.price)}</small>
                        </div>
                        <div class="cart-item-price">${formatPrice(lineTotal)}</div>
                    `;

                    cartItemsContainer.appendChild(row);
                });

                const hasItems = validItems.length > 0;

                cartEmpty.hidden = hasItems;
                cartItemsContainer.hidden = !hasItems;

                itemCountElement.textContent = String(totalQuantity);
                subtotalElement.textContent = formatPrice(subtotal);
                totalElement.textContent = formatPrice(subtotal);

                cartItemsInput.value = JSON.stringify(validItems);

                submitButton.disabled = !hasItems || isSubmitting;
            }

            function getSelectedCustomerType() {
                return checkoutForm.querySelector(
                    'input[name="customer_type"]:checked'
                )?.value || 'WALK_IN';
            }

            function getSelectedPaymentMode() {
                return checkoutForm.querySelector(
                    'input[name="payment_mode"]:checked'
                )?.value || 'cash';
            }

            function updatePaymentHelp() {

                const paymentMode = getSelectedPaymentMode();
                const customerType = getSelectedCustomerType();

                const messages = {
                    cash: {
                        title: 'Cash Payment',
                        text: 'Pay cash directly to our restaurant staff. Your payment will be marked as paid after staff confirms collection.'
                    },
                    upi: {
                        title: 'UPI Payment via Razorpay',
                        text: 'After placing your order, you will be redirected to the secure Razorpay payment process. Your payment will be confirmed after server-side verification.'
                    },
                    card: {
                        title: 'Card Payment via Razorpay',
                        text: 'After placing your order, you can securely complete your card payment through Razorpay. Your payment will be confirmed after server-side verification.'
                    },
                    room_charge: {
                        title: 'Hotel Room Charge',
                        text: 'Your restaurant order will be linked to your active hotel booking. The amount will be collected with your hotel bill at checkout.'
                    }
                };

                const selected = messages[paymentMode] || messages.cash;

                paymentHelpTitle.textContent = selected.title;
                paymentHelpText.textContent = selected.text;

                if (customerType === 'WALK_IN' && paymentMode === 'room_charge') {
                    paymentHelpTitle.textContent = 'Room Charge Unavailable';
                    paymentHelpText.textContent = 'Room Charge is only available for eligible Hotel Guests.';
                }
            }

            function updateCustomerTypeUI() {

                const customerType = getSelectedCustomerType();
                const isHotelGuest = customerType === 'HOTEL_GUEST';

                /*
                 * Room Charge is displayed only for a logged-in Hotel Guest.
                 * Backend must independently verify active booking eligibility.
                 */
                const canUseRoomCharge = isHotelGuest && isLoggedIn;

                roomChargeOption.hidden = !canUseRoomCharge;
                roomChargeRadio.disabled = !canUseRoomCharge;

                roomChargeNotice.hidden = !canUseRoomCharge;

                hotelLoginNotice.hidden = !isHotelGuest || isLoggedIn;

                if (!canUseRoomCharge && roomChargeRadio.checked) {

                    roomChargeRadio.checked = false;

                    const cashRadio = checkoutForm.querySelector(
                        'input[name="payment_mode"][value="cash"]'
                    );

                    if (cashRadio) {
                        cashRadio.checked = true;
                    }
                }

                updatePaymentHelp();
            }

            /* Customer type changes */
            checkoutForm.querySelectorAll(
                'input[name="customer_type"]'
            ).forEach(function (radio) {

                radio.addEventListener('change', function () {
                    updateCustomerTypeUI();
                });

            });

            /* Payment method changes */
            checkoutForm.querySelectorAll(
                'input[name="payment_mode"]'
            ).forEach(function (radio) {

                radio.addEventListener('change', updatePaymentHelp);

            });

            /* Initial render */
            updateCustomerTypeUI();
            updatePaymentHelp();
            renderCart();

            /* Cart synchronization */
            window.addEventListener('storage', function (event) {

                if (event.key === cartStorageKey || event.key === null) {
                    renderCart();
                }

            });

            /* Secure checkout form validation */
            checkoutForm.addEventListener('submit', function (event) {

                if (isSubmitting) {
                    event.preventDefault();
                    return;
                }

                const cart = getCart();

                if (cart.length === 0) {
                    event.preventDefault();
                    alert('Your cart is empty. Please select dishes from the menu.');
                    return;
                }

                const customerType = getSelectedCustomerType();
                const paymentMode = getSelectedPaymentMode();

                /*
                 * Current place_order.php requires login for HOTEL_GUEST.
                 * Do not allow unauthenticated Hotel Guest submission.
                 */
                if (customerType === 'HOTEL_GUEST' && !isLoggedIn) {
                    event.preventDefault();

                    alert(
                        'Please log in to your HotelLux customer account before placing an order as a Hotel Guest.'
                    );

                    return;
                }

                /* Room Charge eligibility */
                if (paymentMode === 'room_charge') {

                    if (!isLoggedIn || customerType !== 'HOTEL_GUEST') {
                        event.preventDefault();

                        alert(
                            'Room Charge is available only for logged-in Hotel Guests.'
                        );

                        return;
                    }
                }

                if (!checkoutForm.checkValidity()) {
                    event.preventDefault();
                    checkoutForm.reportValidity();
                    return;
                }

                cartItemsInput.value = JSON.stringify(
                    cart.map(function (item) {
                        return {
                            id: item.id,
                            quantity: item.quantity
                        };
                    })
                );

                isSubmitting = true;

                submitButton.disabled = true;
                submitButton.textContent = 'SUBMITTING ORDER...';

            });

        });
    </script>

<?php endif; ?>

</body>
</html>