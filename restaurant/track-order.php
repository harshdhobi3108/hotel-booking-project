<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HOTEL LUX - CUSTOMER ORDER TRACKING & FEEDBACK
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
| - Customer feedback for served/completed orders
| - One feedback per order
| - CSRF protected feedback submission
| - Published feedback and admin reply display
| - Premium Plum / Ivory / Gold customer interface
| - Responsive mobile-safe custom feedback dropdowns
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
    exit('Order session expired. Please scan your restaurant table QR code again.');
}

/*
|--------------------------------------------------------------------------
| VERIFY TABLE SESSION
|--------------------------------------------------------------------------
*/

$tableStmt = $conn->prepare("
    SELECT id, table_number, table_name, status
    FROM restaurant_tables
    WHERE id = ?
      AND qr_token = ?
    LIMIT 1
");

if (!$tableStmt) {
    error_log('HotelLux tracking: Table verification preparation failed: ' . $conn->error);
    http_response_code(500);
    exit('Unable to verify your restaurant table.');
}

$tableStmt->bind_param('is', $sessionTableId, $tableToken);

if (!$tableStmt->execute()) {
    error_log('HotelLux tracking: Table verification failed: ' . $tableStmt->error);
    $tableStmt->close();
    http_response_code(500);
    exit('Unable to verify your restaurant table.');
}

$tableResult = $tableStmt->get_result();
$verifiedTable = $tableResult ? $tableResult->fetch_assoc() : null;
$tableStmt->close();

if (
    !$verifiedTable ||
    strtolower((string)$verifiedTable['status']) !== 'active'
) {
    http_response_code(403);
    exit('This restaurant table is no longer available. Please scan a valid table QR code.');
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
        error_log('HotelLux tracking: Order lookup preparation failed: ' . $conn->error);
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
        error_log('HotelLux tracking: Order lookup execution failed: ' . $stmt->error);
        $stmt->close();
        return null;
    }

    $result = $stmt->get_result();
    $order = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    return $order ?: null;
}

/*
|--------------------------------------------------------------------------
| FIND LATEST VALID CUSTOMER ORDER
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
    exit('Order not found for this restaurant table. Please return to your menu or contact restaurant staff.');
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

$currentStatus = strtolower(trim((string)$order['order_status']));

if (!isset($statusLabels[$currentStatus])) {
    $currentStatus = 'pending';
}

$currentProgress = array_search($currentStatus, $progressSteps, true);

$paymentStatus = ucfirst(
    str_replace('_', ' ', (string)$order['payment_status'])
);

$createdTimestamp = strtotime((string)$order['created_at']);
$createdAt = $createdTimestamp
    ? date('d M Y, h:i A', $createdTimestamp)
    : 'Date unavailable';

$updatedTimestamp = strtotime((string)$order['updated_at']);
$updatedAt = $updatedTimestamp
    ? date('d M Y, h:i A', $updatedTimestamp)
    : $createdAt;

$isTerminal = in_array($currentStatus, ['completed', 'cancelled'], true);

/*
|--------------------------------------------------------------------------
| CUSTOMER FEEDBACK - CSRF TOKEN
|--------------------------------------------------------------------------
*/

if (
    empty($_SESSION['restaurant_feedback_csrf']) ||
    !is_string($_SESSION['restaurant_feedback_csrf'])
) {
    $_SESSION['restaurant_feedback_csrf'] = bin2hex(random_bytes(32));
}

$feedbackCsrfToken = $_SESSION['restaurant_feedback_csrf'];

/*
|--------------------------------------------------------------------------
| CUSTOMER FEEDBACK - FLASH MESSAGE
|--------------------------------------------------------------------------
*/

$feedbackNotice = $_SESSION['restaurant_feedback_notice'] ?? null;
unset($_SESSION['restaurant_feedback_notice']);

/*
|--------------------------------------------------------------------------
| CUSTOMER FEEDBACK - FORM SUBMISSION
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['action'] ?? '') === 'submit_restaurant_feedback'
) {

    $feedbackError = '';

    $submittedToken = (string)($_POST['feedback_csrf'] ?? '');

    if (
        $submittedToken === '' ||
        !hash_equals($feedbackCsrfToken, $submittedToken)
    ) {
        $feedbackError = 'Your session has expired. Please refresh the page and try again.';
    }

    /*
    |--------------------------------------------------------------------------
    | REVALIDATE ORDER OWNERSHIP
    |--------------------------------------------------------------------------
    */

    $verifiedFeedbackOrder = null;

    if ($feedbackError === '') {
        $verifiedFeedbackOrder = getCustomerOrder(
            $conn,
            $orderId,
            $tableToken,
            $sessionTableId
        );

        if (!$verifiedFeedbackOrder) {
            $feedbackError = 'This order could not be verified. Please scan your table QR code again.';
        }
    }

    /*
    |--------------------------------------------------------------------------
    | CHECK ORDER ELIGIBILITY
    |--------------------------------------------------------------------------
    */

    if ($feedbackError === '') {
        $feedbackOrderStatus = strtolower(
            trim((string)$verifiedFeedbackOrder['order_status'])
        );

        if (!in_array($feedbackOrderStatus, ['served', 'completed'], true)) {
            $feedbackError = 'Feedback can only be submitted after your order has been served.';
        }
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDATE RATINGS
    |--------------------------------------------------------------------------
    */

    $overallRating = filter_var(
        $_POST['overall_rating'] ?? null,
        FILTER_VALIDATE_INT
    );

    $foodRating = filter_var(
        $_POST['food_rating'] ?? null,
        FILTER_VALIDATE_INT
    );

    $serviceRating = filter_var(
        $_POST['service_rating'] ?? null,
        FILTER_VALIDATE_INT
    );

    $ambienceRating = filter_var(
        $_POST['ambience_rating'] ?? null,
        FILTER_VALIDATE_INT
    );

    if ($feedbackError === '') {
        if (
            $overallRating === false ||
            $overallRating < 1 ||
            $overallRating > 5
        ) {
            $feedbackError = 'Please select a valid overall rating from 1 to 5.';
        }
    }

    $optionalRatings = [
        'Food' => $foodRating,
        'Service' => $serviceRating,
        'Ambience' => $ambienceRating
    ];

    foreach ($optionalRatings as $ratingName => $ratingValue) {
        if (
            $feedbackError !== '' ||
            $ratingValue === false ||
            $ratingValue === null
        ) {
            continue;
        }

        if ($ratingValue < 1 || $ratingValue > 5) {
            $feedbackError = 'Please select a valid ' . strtolower($ratingName) . ' rating.';
            break;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | NORMALIZE OPTIONAL RATINGS
    |--------------------------------------------------------------------------
    */

    if ($foodRating === false || $foodRating === null) {
        $foodRating = null;
    }

    if ($serviceRating === false || $serviceRating === null) {
        $serviceRating = null;
    }

    if ($ambienceRating === false || $ambienceRating === null) {
        $ambienceRating = null;
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDATE REVIEW MESSAGE
    |--------------------------------------------------------------------------
    */

    $reviewMessage = trim((string)($_POST['review_message'] ?? ''));

    $messageLength = function_exists('mb_strlen')
        ? mb_strlen($reviewMessage, 'UTF-8')
        : strlen($reviewMessage);

    if ($feedbackError === '' && $messageLength > 2000) {
        $feedbackError = 'Your review must not exceed 2000 characters.';
    }

    /*
    |--------------------------------------------------------------------------
    | INSERT FEEDBACK
    |--------------------------------------------------------------------------
    */

    if ($feedbackError === '') {

        $insertFeedback = $conn->prepare("
            INSERT INTO restaurant_feedback (
                restaurant_order_id,
                overall_rating,
                food_rating,
                service_rating,
                ambience_rating,
                review_message
            )
            VALUES (?, ?, ?, ?, ?, ?)
        ");

        if (!$insertFeedback) {
            error_log('HotelLux feedback: Insert preparation failed: ' . $conn->error);
            $feedbackError = 'Unable to submit your feedback right now. Please try again.';
        } else {

            $insertFeedback->bind_param(
                'iiiiis',
                $orderId,
                $overallRating,
                $foodRating,
                $serviceRating,
                $ambienceRating,
                $reviewMessage
            );

            if ($insertFeedback->execute()) {

                $insertFeedback->close();

                $_SESSION['restaurant_feedback_csrf'] = bin2hex(random_bytes(32));

                $_SESSION['restaurant_feedback_notice'] = [
                    'type' => 'success',
                    'message' => 'Thank you! Your feedback has been submitted successfully.'
                ];

                header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
                exit;

            } else {

                $insertErrorNumber = $insertFeedback->errno;

                error_log('HotelLux feedback: Insert failed: ' . $insertFeedback->error);

                $insertFeedback->close();

                if ($insertErrorNumber === 1062) {
                    $feedbackError = 'You have already submitted feedback for this order.';
                } else {
                    $feedbackError = 'Unable to submit your feedback right now. Please try again.';
                }
            }
        }
    }

    if ($feedbackError !== '') {
        $feedbackNotice = [
            'type' => 'error',
            'message' => $feedbackError
        ];
    }
}

/*
|--------------------------------------------------------------------------
| LOAD EXISTING FEEDBACK
|--------------------------------------------------------------------------
*/

$existingFeedback = null;

$feedbackStmt = $conn->prepare("
    SELECT
        id,
        restaurant_order_id,
        overall_rating,
        food_rating,
        service_rating,
        ambience_rating,
        review_message,
        status,
        admin_reply,
        replied_at,
        created_at
    FROM restaurant_feedback
    WHERE restaurant_order_id = ?
    LIMIT 1
");

if ($feedbackStmt) {

    $feedbackStmt->bind_param('i', $orderId);

    if ($feedbackStmt->execute()) {
        $feedbackResult = $feedbackStmt->get_result();
        $existingFeedback = $feedbackResult ? $feedbackResult->fetch_assoc() : null;
    } else {
        error_log('HotelLux feedback: Feedback lookup failed: ' . $feedbackStmt->error);
    }

    $feedbackStmt->close();

} else {
    error_log('HotelLux feedback: Feedback lookup preparation failed: ' . $conn->error);
}

/*
|--------------------------------------------------------------------------
| FEEDBACK ELIGIBILITY
|--------------------------------------------------------------------------
*/

$canSubmitFeedback = (
    in_array($currentStatus, ['served', 'completed'], true) &&
    !$existingFeedback
);

/*
|--------------------------------------------------------------------------
| AJAX STATUS ENDPOINT
|--------------------------------------------------------------------------
*/

if (isset($_GET['ajax']) && $_GET['ajax'] === 'status') {

    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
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

    $ajaxStatus = strtolower(trim((string)$ajaxOrder['order_status']));

    if (!isset($statusLabels[$ajaxStatus])) {
        $ajaxStatus = 'pending';
    }

    $ajaxUpdatedTimestamp = strtotime((string)$ajaxOrder['updated_at']);

    $ajaxUpdatedAt = $ajaxUpdatedTimestamp
        ? date('d M Y, h:i A', $ajaxUpdatedTimestamp)
        : $createdAt;

    $ajaxProgress = array_search($ajaxStatus, $progressSteps, true);

    $ajaxTerminal = in_array($ajaxStatus, ['completed', 'cancelled'], true);

    echo json_encode([
        'success' => true,
        'status' => $ajaxStatus,
        'status_label' => $statusLabels[$ajaxStatus],
        'payment_status' => (string)$ajaxOrder['payment_status'],
        'updated_at' => $ajaxUpdatedAt,
        'progress' => $ajaxProgress === false ? -1 : $ajaxProgress,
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

$paymentClass = strtolower((string)$order['payment_status']) === 'paid'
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

    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">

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
                radial-gradient(circle at 50% 0%, rgba(184,148,91,.10), transparent 35%),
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
            background: linear-gradient(115deg, rgba(48,33,59,.035), rgba(184,148,91,.07));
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
            background: linear-gradient(to bottom, var(--gold), var(--border));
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
            background: linear-gradient(115deg, var(--plum), var(--plum-light));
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

        a:focus-visible,
        button:focus-visible,
        select:focus-visible,
        textarea:focus-visible {
            outline: 3px solid var(--gold);
            outline-offset: 4px;
        }

        /*
        |--------------------------------------------------------------------------
        | PREMIUM CUSTOMER FEEDBACK
        |--------------------------------------------------------------------------
        */

        .feedback-card {
            position: relative;
            overflow: visible;
            isolation: auto;
        }

        .feedback-card .section-heading {
            margin-bottom: 17px;
        }

        .feedback-card .section-icon {
            background: linear-gradient(145deg, #f8f0e3, #efe4d3);
            color: var(--gold-dark);
        }

        .feedback-intro {
            margin: 0 0 23px;
            padding: 13px 15px;
            border-left: 3px solid var(--gold);
            border-radius: 0 10px 10px 0;
            background: #fbf7f0;
            color: var(--muted);
            font-size: 12px;
            line-height: 1.8;
        }

        .feedback-alert {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            margin-bottom: 20px;
            padding: 14px 16px;
            border-radius: 12px;
            font-size: 12px;
            line-height: 1.7;
        }

        .feedback-alert.success {
            border: 1px solid #d4e9d9;
            background: var(--green-soft);
            color: var(--green);
        }

        .feedback-alert.error {
            border: 1px solid #f0d4d1;
            background: var(--red-soft);
            color: var(--red);
        }

        .feedback-alert svg {
            width: 18px;
            height: 18px;
            flex: 0 0 18px;
        }

        #feedbackForm {
            display: flex;
            flex-direction: column;
            gap: 3px;
        }

        .feedback-field {
            position: relative;
            margin-bottom: 17px;
        }

        .feedback-label {
            display: block;
            margin-bottom: 9px;
            color: var(--plum);
            font-size: 12px;
            font-weight: 800;
        }

        .feedback-optional {
            margin-left: 4px;
            color: var(--muted);
            font-size: 10px;
            font-weight: 500;
        }

        .feedback-select,
        .feedback-textarea {
            display: block;
            width: 100%;
            min-width: 0;
            min-height: 51px;
            padding: 13px 15px;
            border: 1px solid var(--border);
            border-radius: 12px;
            background: #fffefa;
            color: var(--text);
            font-family: 'DM Sans', sans-serif;
            font-size: 13px;
            outline: none;
            transition: border-color .2s ease, box-shadow .2s ease;
        }

        .feedback-select {
            cursor: pointer;
        }

        .feedback-select:focus,
        .feedback-textarea:focus {
            border-color: var(--gold);
            box-shadow: 0 0 0 3px rgba(184,148,91,.13);
        }

        .feedback-textarea {
            min-height: 125px;
            resize: vertical;
            line-height: 1.7;
        }

        .feedback-hint {
            margin-top: 8px;
            color: var(--muted);
            font-size: 10px;
            line-height: 1.6;
        }

        /*
        |--------------------------------------------------------------------------
        | CUSTOM DROPDOWN TRIGGER
        |--------------------------------------------------------------------------
        */

        .feedback-custom-select {
            position: relative;
            width: 100%;
        }

        .feedback-custom-select.is-enhanced .feedback-select {
            position: absolute;
            width: 1px;
            height: 1px;
            padding: 0;
            margin: -1px;
            overflow: hidden;
            clip: rect(0, 0, 0, 0);
            white-space: nowrap;
            border: 0;
            opacity: 0;
            pointer-events: none;
        }

        .feedback-select-trigger {
            display: flex;
            width: 100%;
            min-height: 51px;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            padding: 13px 15px;
            border: 1px solid var(--border);
            border-radius: 12px;
            background: #fffefa;
            color: var(--text);
            font-family: 'DM Sans', sans-serif;
            font-size: 13px;
            font-weight: 500;
            text-align: left;
            cursor: pointer;
            transition: border-color .2s ease, box-shadow .2s ease, background .2s ease;
        }

        .feedback-select-trigger:hover {
            border-color: #d4c3a8;
            background: #fffdf8;
        }

        .feedback-select-trigger[aria-expanded="true"] {
            border-color: var(--gold);
            box-shadow: 0 0 0 3px rgba(184,148,91,.12);
        }

        .feedback-select-trigger .trigger-placeholder {
            color: #938b84;
        }

        .feedback-select-trigger .trigger-value {
            color: var(--plum);
            font-weight: 700;
        }

        .feedback-select-trigger svg {
            width: 17px;
            height: 17px;
            flex: 0 0 17px;
            color: var(--gold-dark);
            transition: transform .2s ease;
        }

        .feedback-select-trigger[aria-expanded="true"] svg {
            transform: rotate(180deg);
        }

        /*
        |--------------------------------------------------------------------------
        | DROPDOWN MENU - FIXED TO VIEWPORT
        |--------------------------------------------------------------------------
        */

        .feedback-dropdown-menu {
            position: fixed;
            z-index: 999999;
            display: none;
            max-width: calc(100vw - 16px);
            padding: 6px;
            overflow-x: hidden;
            overflow-y: auto;
            overscroll-behavior: contain;
            border: 1px solid #e8dfd2;
            border-radius: 13px;
            background: #fffefa;
            box-shadow: 0 16px 45px rgba(36,23,47,.18);
            scrollbar-width: thin;
            scrollbar-color: #c8b18e #f7f3ec;
            -webkit-overflow-scrolling: touch;
        }

        .feedback-dropdown-menu.is-open {
            display: block;
            animation: feedbackMenuIn .16s ease-out;
        }

        @keyframes feedbackMenuIn {
            from {
                opacity: 0;
                transform: translateY(4px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .feedback-dropdown-option {
            display: flex;
            width: 100%;
            min-height: 43px;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            padding: 11px 12px;
            border: 0;
            border-radius: 8px;
            background: transparent;
            color: var(--text);
            font-family: 'DM Sans', sans-serif;
            font-size: 12px;
            font-weight: 600;
            text-align: left;
            cursor: pointer;
            transition: background .15s ease, color .15s ease;
        }

        .feedback-dropdown-option:hover,
        .feedback-dropdown-option:focus-visible {
            background: #f7f1e7;
            color: var(--plum);
            outline: none;
        }

        .feedback-dropdown-option[aria-selected="true"] {
            background: #f2eadc;
            color: var(--plum);
            font-weight: 800;
        }

        .feedback-dropdown-option .option-check {
            width: 15px;
            height: 15px;
            flex: 0 0 15px;
            color: var(--gold-dark);
            opacity: 0;
        }

        .feedback-dropdown-option[aria-selected="true"] .option-check {
            opacity: 1;
        }

        .feedback-submit {
            display: flex;
            width: 100%;
            min-height: 53px;
            justify-content: center;
            align-items: center;
            gap: 9px;
            padding: 14px 20px;
            border: 0;
            border-radius: 12px;
            background: linear-gradient(115deg, var(--plum), var(--plum-light));
            box-shadow: 0 8px 20px rgba(48,33,59,.15);
            color: #fff;
            font-family: 'DM Sans', sans-serif;
            font-size: 12px;
            font-weight: 800;
            cursor: pointer;
            transition: transform .2s ease, box-shadow .2s ease;
        }

        .feedback-submit:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 24px rgba(48,33,59,.2);
        }

        .feedback-submit:disabled {
            opacity: .65;
            cursor: not-allowed;
            transform: none;
        }

        .feedback-submit svg {
            width: 17px;
            height: 17px;
        }

        .feedback-locked {
            padding: 18px;
            border: 1px solid #efe4d3;
            border-radius: 12px;
            background: #fbf6ed;
            color: var(--muted);
            font-size: 12px;
            line-height: 1.7;
        }

        .feedback-locked strong {
            display: block;
            margin-bottom: 5px;
            color: var(--plum);
            font-size: 13px;
        }

        .feedback-existing {
            padding: 20px;
            border: 1px solid var(--border);
            border-radius: 14px;
            background: #fffefa;
        }

        .feedback-existing-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-bottom: 15px;
        }

        .feedback-existing-title {
            color: var(--plum);
            font-family: 'Playfair Display', serif;
            font-size: 19px;
            font-weight: 600;
        }

        .feedback-status {
            display: inline-flex;
            padding: 6px 10px;
            border-radius: 30px;
            font-size: 9px;
            font-weight: 800;
            letter-spacing: .5px;
            text-transform: uppercase;
        }

        .feedback-status.pending {
            background: #fff3dc;
            color: #94651d;
        }

        .feedback-status.published {
            background: var(--green-soft);
            color: var(--green);
        }

        .feedback-status.hidden {
            background: #f1eeeb;
            color: #756d68;
        }

        .feedback-rating {
            margin-bottom: 13px;
            color: var(--gold-dark);
            font-size: 20px;
            letter-spacing: 2px;
        }

        .feedback-rating-number {
            margin-left: 7px;
            color: var(--muted);
            font-size: 11px;
            letter-spacing: 0;
        }

        .feedback-review-text {
            margin: 0;
            color: var(--text);
            font-size: 12px;
            line-height: 1.8;
            overflow-wrap: anywhere;
            white-space: pre-wrap;
        }

        .feedback-admin-reply {
            margin-top: 17px;
            padding: 15px;
            border-left: 3px solid var(--gold);
            border-radius: 0 10px 10px 0;
            background: #fbf6ed;
        }

        .feedback-admin-reply strong {
            display: block;
            margin-bottom: 7px;
            color: var(--plum);
            font-size: 11px;
        }

        .feedback-admin-reply p {
            margin: 0;
            color: var(--muted);
            font-size: 12px;
            line-height: 1.7;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .feedback-pending-note {
            margin-top: 13px;
            color: var(--muted);
            font-size: 11px;
            line-height: 1.65;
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

            .feedback-existing-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .feedback-select-trigger {
                min-height: 50px;
                font-size: 12px;
            }

            .feedback-dropdown-menu {
                border-radius: 11px;
            }

            .feedback-dropdown-option {
                min-height: 45px;
                font-size: 12px;
            }
        }

        @media (max-width: 350px) {
            .reference-bottom {
                flex-direction: column;
                gap: 13px;
            }

            .feedback-card {
                padding: 16px;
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
        <div class="eyebrow">YOUR DINING EXPERIENCE</div>
        <h1>Order Progress</h1>
        <p>Follow each stage of your restaurant order.</p>
    </section>

    <!-- ORDER REFERENCE -->

    <section class="card reference-card">

        <div class="reference-top">

            <div class="reference-label">ORDER REFERENCE</div>

            <div class="order-number">
                <?= e($order['order_number']) ?>
            </div>

            <div class="reference-meta">

                <div class="meta-item">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M3 10h18"></path>
                        <path d="M5 10V6l7-3 7 3v4"></path>
                        <path d="M5 10v10"></path>
                        <path d="M19 10v10"></path>
                        <path d="M3 20h18"></path>
                    </svg>
                    <?= e($tableDisplay) ?>
                </div>

                <div class="meta-item">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="9"></circle>
                        <path d="M12 7v5l3 2"></path>
                    </svg>
                    Placed <?= e($createdAt) ?>
                </div>

            </div>

        </div>

        <div class="reference-bottom">

            <div>
                <div class="small-label">ORDER TYPE</div>
                <div class="small-value">Dine-in</div>
            </div>

            <div>
                <div class="small-label">TOTAL AMOUNT</div>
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
                <h2 class="card-title">Order Status</h2>
                <p class="card-subtitle">Your order's latest progress.</p>
            </div>

            <div class="section-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M3 12h4l3 8 4-16 3 8h4"></path>
                </svg>
            </div>

        </div>

        <div class="current-box">

            <div class="current-label">CURRENT ORDER STATUS</div>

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

                $stepIndex = array_search($stepKey, $progressSteps, true);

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

                <div class="step <?= e(implode(' ', $classes)) ?>" data-step="<?= e($stepKey) ?>">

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

        <div id="cancelledMessage" class="terminal-message cancelled" <?= $currentStatus === 'cancelled' ? 'style="display:flex"' : '' ?>>

            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="9"></circle>
                <path d="m9 9 6 6"></path>
                <path d="m15 9-6 6"></path>
            </svg>

            <span>Your order has been cancelled. Please contact our restaurant team for assistance.</span>

        </div>

        <div id="completedMessage" class="terminal-message completed" <?= $currentStatus === 'completed' ? 'style="display:flex"' : '' ?>>

            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="9"></circle>
                <path d="m8 12 3 3 5-6"></path>
            </svg>

            <span>Your order has been completed. Thank you for dining with HotelLux.</span>

        </div>

    </section>

    <!-- CUSTOMER FEEDBACK -->

    <section class="card feedback-card">

        <div class="section-heading">

            <div>
                <h2 class="card-title">Share Your Experience</h2>
                <p class="card-subtitle">Your feedback helps us improve our dining experience.</p>
            </div>

            <div class="section-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="m12 3 2.7 5.5 6.1.9-4.4 4.3 1 6.1-5.4-2.9-5.4 2.9 1-6.1-4.4-4.3 6.1-.9L12 3Z"></path>
                </svg>
            </div>

        </div>

        <p class="feedback-intro">
            We would love to know how your experience was. You can submit one review for this order.
        </p>

        <?php if (is_array($feedbackNotice) && !empty($feedbackNotice['message'])): ?>

            <div class="feedback-alert <?= e($feedbackNotice['type'] ?? 'success') ?>">

                <?php if (($feedbackNotice['type'] ?? '') === 'error'): ?>

                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <circle cx="12" cy="12" r="9"></circle>
                        <path d="M12 8v5"></path>
                        <path d="M12 16.5h.01"></path>
                    </svg>

                <?php else: ?>

                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <circle cx="12" cy="12" r="9"></circle>
                        <path d="m8 12 3 3 5-6"></path>
                    </svg>

                <?php endif; ?>

                <span><?= e($feedbackNotice['message']) ?></span>

            </div>

        <?php endif; ?>

        <?php if ($existingFeedback): ?>

            <?php

            $feedbackStatus = strtolower((string)$existingFeedback['status']);

            if (!in_array($feedbackStatus, ['pending', 'published', 'hidden'], true)) {
                $feedbackStatus = 'pending';
            }

            $overallRatingDisplay = max(
                1,
                min(5, (int)$existingFeedback['overall_rating'])
            );

            ?>

            <div class="feedback-existing" id="existingFeedback">

                <div class="feedback-existing-heading">

                    <div class="feedback-existing-title">
                        Your Submitted Feedback
                    </div>

                    <span class="feedback-status <?= e($feedbackStatus) ?>">
                        <?= e($feedbackStatus) ?>
                    </span>

                </div>

                <div class="feedback-rating">
                    <?= str_repeat('★', $overallRatingDisplay) ?><?= str_repeat('☆', 5 - $overallRatingDisplay) ?>
                    <span class="feedback-rating-number"><?= $overallRatingDisplay ?>/5</span>
                </div>

                <?php if (!empty($existingFeedback['review_message'])): ?>

                    <p class="feedback-review-text"><?= e($existingFeedback['review_message']) ?></p>

                <?php else: ?>

                    <p class="feedback-review-text">You submitted a rating without a written comment.</p>

                <?php endif; ?>

                <?php if ($feedbackStatus === 'published' && !empty($existingFeedback['admin_reply'])): ?>

                    <div class="feedback-admin-reply">
                        <strong>Response from HotelLux</strong>
                        <p><?= e($existingFeedback['admin_reply']) ?></p>
                    </div>

                <?php elseif ($feedbackStatus === 'pending'): ?>

                    <div class="feedback-pending-note">
                        Your feedback has been received and is awaiting review by our restaurant team.
                    </div>

                <?php elseif ($feedbackStatus === 'hidden'): ?>

                    <div class="feedback-pending-note">
                        Your feedback has been received. Thank you for sharing your experience with us.
                    </div>

                <?php endif; ?>

            </div>

        <?php elseif ($canSubmitFeedback): ?>

            <form method="POST" action="" id="feedbackForm" autocomplete="off">

                <input type="hidden" name="action" value="submit_restaurant_feedback">

                <input type="hidden" name="feedback_csrf" value="<?= e($feedbackCsrfToken) ?>">

                <div class="feedback-field">

                    <label class="feedback-label" for="overallRating">
                        Overall Experience <span style="color:#bd4d4d">*</span>
                    </label>

                    <select class="feedback-select" id="overallRating" name="overall_rating" required>
                        <option value="">Select your overall rating</option>
                        <option value="5">5 - Excellent</option>
                        <option value="4">4 - Very Good</option>
                        <option value="3">3 - Good</option>
                        <option value="2">2 - Fair</option>
                        <option value="1">1 - Poor</option>
                    </select>

                </div>

                <div class="feedback-field">

                    <label class="feedback-label" for="foodRating">
                        Food Quality <span class="feedback-optional">(Optional)</span>
                    </label>

                    <select class="feedback-select" id="foodRating" name="food_rating">
                        <option value="">Select food rating</option>
                        <option value="5">5 - Excellent</option>
                        <option value="4">4 - Very Good</option>
                        <option value="3">3 - Good</option>
                        <option value="2">2 - Fair</option>
                        <option value="1">1 - Poor</option>
                    </select>

                </div>

                <div class="feedback-field">

                    <label class="feedback-label" for="serviceRating">
                        Service Quality <span class="feedback-optional">(Optional)</span>
                    </label>

                    <select class="feedback-select" id="serviceRating" name="service_rating">
                        <option value="">Select service rating</option>
                        <option value="5">5 - Excellent</option>
                        <option value="4">4 - Very Good</option>
                        <option value="3">3 - Good</option>
                        <option value="2">2 - Fair</option>
                        <option value="1">1 - Poor</option>
                    </select>

                </div>

                <div class="feedback-field">

                    <label class="feedback-label" for="ambienceRating">
                        Restaurant Ambience <span class="feedback-optional">(Optional)</span>
                    </label>

                    <select class="feedback-select" id="ambienceRating" name="ambience_rating">
                        <option value="">Select ambience rating</option>
                        <option value="5">5 - Excellent</option>
                        <option value="4">4 - Very Good</option>
                        <option value="3">3 - Good</option>
                        <option value="2">2 - Fair</option>
                        <option value="1">1 - Poor</option>
                    </select>

                </div>

                <div class="feedback-field">

                    <label class="feedback-label" for="reviewMessage">
                        Your Review <span class="feedback-optional">(Optional)</span>
                    </label>

                    <textarea
                        class="feedback-textarea"
                        id="reviewMessage"
                        name="review_message"
                        maxlength="2000"
                        placeholder="Tell us what you liked or what we could improve..."
                    ></textarea>

                    <div class="feedback-hint">
                        Maximum 2000 characters.
                    </div>

                </div>

                <button type="submit" class="feedback-submit" id="feedbackSubmit">

                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="m22 2-7 20-4-9-9-4Z"></path>
                        <path d="M22 2 11 13"></path>
                    </svg>

                    Submit Feedback

                </button>

            </form>

        <?php else: ?>

            <div class="feedback-locked">
                <strong>Feedback will be available after serving.</strong>
                Once your order is marked as served or completed, you can share your experience here.
            </div>

        <?php endif; ?>

    </section>

    <!-- PAYMENT SUMMARY -->

    <section class="card">

        <div class="section-heading">

            <div>
                <h2 class="card-title">Payment Summary</h2>
                <p class="card-subtitle">Your order and payment overview.</p>
            </div>

            <div class="section-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="2" y="5" width="20" height="14" rx="3"></rect>
                    <path d="M2 10h20"></path>
                    <path d="M6 15h4"></path>
                </svg>
            </div>

        </div>

        <div class="detail-row">
            <span class="detail-label">Total amount</span>
            <span class="detail-value total-value">
                <?= $currencySymbol . number_format((float)$order['total_amount'], 2) ?>
            </span>
        </div>

        <div class="divider"></div>

        <div class="detail-row">
            <span class="detail-label">Payment status</span>
            <span class="payment-status <?= e($paymentClass) ?>" id="paymentStatus">
                <?= e($paymentStatus) ?>
            </span>
        </div>

    </section>

    <!-- AUTO REFRESH STATUS -->

    <div class="refresh-note <?= $isTerminal ? 'paused' : '' ?>" id="refreshNote">

        <span class="refresh-dot"></span>

        <span id="refreshText">
            <?= $isTerminal
                ? 'Order tracking completed.'
                : 'Automatically checking for order updates.' ?>
        </span>

    </div>

    <!-- BACK TO ORDER DETAILS -->

    <a class="back-btn" href="<?= e(rtrim(RESTAURANT_BASE_URL, '/')) ?>/order-confirmation.php">

        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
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

    const currentStatusElement = document.getElementById('currentStatus');
    const currentCaption = document.getElementById('currentCaption');
    const paymentStatusElement = document.getElementById('paymentStatus');
    const cancelledMessage = document.getElementById('cancelledMessage');
    const completedMessage = document.getElementById('completedMessage');
    const refreshNote = document.getElementById('refreshNote');
    const refreshText = document.getElementById('refreshText');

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

            const stepIndex = steps.indexOf(element.dataset.step);
            const icon = element.querySelector('.step-icon');

            element.classList.remove('done', 'active');

            if (status === 'completed') {
                element.classList.add('done');
                icon.textContent = '✓';
                return;
            }

            if (currentIndex !== -1 && stepIndex < currentIndex) {
                element.classList.add('done');
                icon.textContent = '✓';

            } else if (currentIndex !== -1 && stepIndex === currentIndex) {
                element.classList.add('active');
                icon.textContent = String(stepIndex + 1).padStart(2, '0');

            } else {
                icon.textContent = String(stepIndex + 1).padStart(2, '0');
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

            refreshNote.classList.remove('paused', 'error');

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
                throw new Error('Unable to refresh order status.');
            }

            const data = await response.json();

            if (!data.success) {
                throw new Error('Order status unavailable.');
            }

            const feedbackFormExists =
                document.getElementById('feedbackForm') !== null;

            const existingFeedbackExists =
                document.getElementById('existingFeedback') !== null;

            if (
                ['served', 'completed'].includes(data.status) &&
                !feedbackFormExists &&
                !existingFeedbackExists
            ) {
                window.location.reload();
                return;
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
    | MOBILE-SAFE CUSTOM FEEDBACK DROPDOWNS
    |--------------------------------------------------------------------------
    | Native select remains the real form field.
    | The custom menu is appended to BODY and positioned using viewport
    | coordinates so it cannot be clipped by the feedback card.
    |--------------------------------------------------------------------------
    */

    const feedbackDropdowns = [];

    let activeDropdown = null;

    const dropdownArrow = `
        <svg viewBox="0 0 24 24" fill="none"
             stroke="currentColor" stroke-width="1.8"
             stroke-linecap="round" stroke-linejoin="round"
             aria-hidden="true">
            <path d="m6 9 6 6 6-6"></path>
        </svg>
    `;

    const checkIcon = `
        <svg class="option-check" viewBox="0 0 24 24"
             fill="none" stroke="currentColor"
             stroke-width="2" stroke-linecap="round"
             stroke-linejoin="round" aria-hidden="true">
            <path d="m5 12 4 4L19 6"></path>
        </svg>
    `;

    function closeDropdown(dropdown, restoreFocus = false) {

        if (!dropdown || !dropdown.menu) {
            return;
        }

        dropdown.menu.classList.remove('is-open');
        dropdown.trigger.setAttribute('aria-expanded', 'false');

        if (activeDropdown === dropdown) {
            activeDropdown = null;
        }

        if (restoreFocus) {
            dropdown.trigger.focus();
        }
    }

    function closeAllDropdowns(except = null) {

        feedbackDropdowns.forEach((dropdown) => {
            if (dropdown !== except) {
                closeDropdown(dropdown);
            }
        });
    }

    function updateDropdownValue(dropdown) {

        const select = dropdown.select;
        const selectedOption = select.options[select.selectedIndex];

        const label = selectedOption
            ? selectedOption.textContent.trim()
            : '';

        const value = select.value;

        dropdown.triggerText.textContent = label;

        if (value === '') {
            dropdown.triggerText.classList.add('trigger-placeholder');
            dropdown.triggerText.classList.remove('trigger-value');
        } else {
            dropdown.triggerText.classList.remove('trigger-placeholder');
            dropdown.triggerText.classList.add('trigger-value');
        }

        dropdown.options.forEach((button) => {

            const selected = button.dataset.value === value;

            button.setAttribute(
                'aria-selected',
                selected ? 'true' : 'false'
            );

        });
    }

    function positionDropdown(dropdown) {

        if (
            !dropdown ||
            !dropdown.menu.classList.contains('is-open')
        ) {
            return;
        }

        const triggerRect = dropdown.trigger.getBoundingClientRect();

        const viewportWidth = document.documentElement.clientWidth;
        const viewportHeight = window.innerHeight;

        const edgeGap = 8;
        const verticalGap = 6;

        const availableWidth = Math.max(0, viewportWidth - edgeGap * 2);

        const menuWidth = Math.min(
            triggerRect.width,
            availableWidth
        );

        let left = triggerRect.left;

        left = Math.max(
            edgeGap,
            Math.min(left, viewportWidth - menuWidth - edgeGap)
        );

        const spaceBelow =
            viewportHeight - triggerRect.bottom - verticalGap - edgeGap;

        const spaceAbove =
            triggerRect.top - verticalGap - edgeGap;

        const preferredHeight = Math.min(
            260,
            dropdown.options.length * 49 + 12
        );

        const openAbove =
            spaceBelow < Math.min(190, preferredHeight) &&
            spaceAbove > spaceBelow;

        const availableHeight = Math.max(
            90,
            openAbove ? spaceAbove : spaceBelow
        );

        const menuHeight = Math.min(
            preferredHeight,
            availableHeight
        );

        dropdown.menu.style.width = menuWidth + 'px';
        dropdown.menu.style.maxHeight = menuHeight + 'px';
        dropdown.menu.style.left = left + 'px';

        if (openAbove) {

            dropdown.menu.style.top = 'auto';
            dropdown.menu.style.bottom =
                (viewportHeight - triggerRect.top + verticalGap) + 'px';

        } else {

            dropdown.menu.style.bottom = 'auto';
            dropdown.menu.style.top =
                (triggerRect.bottom + verticalGap) + 'px';
        }
    }

    function openDropdown(dropdown) {

        closeAllDropdowns(dropdown);

        activeDropdown = dropdown;

        dropdown.menu.classList.add('is-open');
        dropdown.trigger.setAttribute('aria-expanded', 'true');

        positionDropdown(dropdown);

        const selectedButton = dropdown.options.find(
            button => button.dataset.value === dropdown.select.value
        );

        if (selectedButton) {
            selectedButton.focus({ preventScroll: true });
        } else if (dropdown.options.length) {
            dropdown.options[0].focus({ preventScroll: true });
        }
    }

    function selectDropdownOption(dropdown, optionButton) {

        const selectedValue = optionButton.dataset.value;

        dropdown.select.value = selectedValue;

        dropdown.select.dispatchEvent(
            new Event('change', { bubbles: true })
        );

        updateDropdownValue(dropdown);

        closeDropdown(dropdown, true);
    }

    function initializeCustomDropdown(select) {

        if (
            !select ||
            select.dataset.customDropdownInitialized === 'true'
        ) {
            return;
        }

        const wrapper = document.createElement('div');
        wrapper.className = 'feedback-custom-select';

        select.parentNode.insertBefore(wrapper, select);
        wrapper.appendChild(select);

        const trigger = document.createElement('button');

        trigger.type = 'button';
        trigger.className = 'feedback-select-trigger';
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');
        trigger.setAttribute(
            'aria-label',
            select.labels && select.labels.length
                ? select.labels[0].textContent.trim()
                : 'Select rating'
        );

        const triggerText = document.createElement('span');

        const arrowHolder = document.createElement('span');
        arrowHolder.innerHTML = dropdownArrow;

        trigger.appendChild(triggerText);
        trigger.appendChild(arrowHolder.firstElementChild);

        wrapper.appendChild(trigger);

        const menu = document.createElement('div');

        menu.className = 'feedback-dropdown-menu';
        menu.setAttribute('role', 'listbox');
        menu.setAttribute('aria-label', trigger.getAttribute('aria-label'));

        document.body.appendChild(menu);

        const dropdown = {
            select,
            wrapper,
            trigger,
            triggerText,
            menu,
            options: []
        };

        Array.from(select.options).forEach((option) => {

            const button = document.createElement('button');

            button.type = 'button';
            button.className = 'feedback-dropdown-option';
            button.setAttribute('role', 'option');
            button.dataset.value = option.value;
            button.disabled = option.disabled;

            const label = document.createElement('span');
            label.textContent = option.textContent.trim();

            button.appendChild(label);

            const checkHolder = document.createElement('span');
            checkHolder.innerHTML = checkIcon;

            button.appendChild(checkHolder.firstElementChild);

            button.addEventListener('click', () => {
                selectDropdownOption(dropdown, button);
            });

            button.addEventListener('keydown', (event) => {

                const currentIndex = dropdown.options.indexOf(button);

                if (event.key === 'ArrowDown') {
                    event.preventDefault();

                    const next = dropdown.options[
                        Math.min(currentIndex + 1, dropdown.options.length - 1)
                    ];

                    if (next) next.focus();

                } else if (event.key === 'ArrowUp') {
                    event.preventDefault();

                    const previous = dropdown.options[
                        Math.max(currentIndex - 1, 0)
                    ];

                    if (previous) previous.focus();

                } else if (event.key === 'Escape') {
                    event.preventDefault();
                    closeDropdown(dropdown, true);
                }

            });

            menu.appendChild(button);
            dropdown.options.push(button);
        });

        trigger.addEventListener('click', () => {

            if (menu.classList.contains('is-open')) {
                closeDropdown(dropdown);
            } else {
                openDropdown(dropdown);
            }

        });

        trigger.addEventListener('keydown', (event) => {

            if (
                event.key === 'ArrowDown' ||
                event.key === 'Enter' ||
                event.key === ' '
            ) {
                event.preventDefault();
                openDropdown(dropdown);
            }

        });

        select.addEventListener('change', () => {
            updateDropdownValue(dropdown);
        });

        select.dataset.customDropdownInitialized = 'true';

        feedbackDropdowns.push(dropdown);

        updateDropdownValue(dropdown);

        wrapper.classList.add('is-enhanced');
    }

    /*
    |--------------------------------------------------------------------------
    | INITIALIZE ALL FOUR RATING DROPDOWNS
    |--------------------------------------------------------------------------
    */

    document.querySelectorAll(
        '#feedbackForm .feedback-select'
    ).forEach(initializeCustomDropdown);

    /*
    |--------------------------------------------------------------------------
    | DROPDOWN OUTSIDE CLICK
    |--------------------------------------------------------------------------
    */

    document.addEventListener('pointerdown', (event) => {

        if (!activeDropdown) {
            return;
        }

        const clickedTrigger =
            activeDropdown.wrapper.contains(event.target);

        const clickedMenu =
            activeDropdown.menu.contains(event.target);

        if (!clickedTrigger && !clickedMenu) {
            closeDropdown(activeDropdown);
        }

    });

    /*
    |--------------------------------------------------------------------------
    | CLOSE DROPDOWN ON ESCAPE
    |--------------------------------------------------------------------------
    */

    document.addEventListener('keydown', (event) => {

        if (event.key === 'Escape' && activeDropdown) {
            closeDropdown(activeDropdown, true);
        }

    });

    /*
    |--------------------------------------------------------------------------
    | KEEP MENU INSIDE VIEWPORT ON SCROLL / RESIZE
    |--------------------------------------------------------------------------
    */

    window.addEventListener('resize', () => {

        if (activeDropdown) {
            positionDropdown(activeDropdown);
        }

    }, { passive: true });

    window.addEventListener('scroll', () => {

        if (activeDropdown) {
            positionDropdown(activeDropdown);
        }

    }, { passive: true, capture: true });

    /*
    |--------------------------------------------------------------------------
    | CLOSE DROPDOWN WHEN PAGE VISIBILITY CHANGES
    |--------------------------------------------------------------------------
    */

    document.addEventListener('visibilitychange', () => {

        if (document.hidden && activeDropdown) {
            closeDropdown(activeDropdown);
        }

    });

    /*
    |--------------------------------------------------------------------------
    | FEEDBACK FORM SUBMIT UX
    |--------------------------------------------------------------------------
    */

    const feedbackForm = document.getElementById('feedbackForm');

    if (feedbackForm) {

        feedbackForm.addEventListener('submit', function (event) {

            const overallRating =
                document.getElementById('overallRating');

            if (!overallRating || !overallRating.value) {

                event.preventDefault();

                const overallDropdown = feedbackDropdowns.find(
                    dropdown => dropdown.select.id === 'overallRating'
                );

                if (overallDropdown) {
                    openDropdown(overallDropdown);
                    overallDropdown.trigger.focus();
                }

                return;
            }

            const submitButton =
                document.getElementById('feedbackSubmit');

            if (submitButton) {

                submitButton.disabled = true;

                submitButton.textContent =
                    'Submitting feedback...';

            }

        });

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