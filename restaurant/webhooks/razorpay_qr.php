<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HotelLux Restaurant - Razorpay QR Webhook
|--------------------------------------------------------------------------
| File: restaurant/webhooks/razorpay_qr.php
|
| Features:
| - Razorpay webhook signature verification
| - QR credited event processing
| - Exact amount verification (paise)
| - INR and UPI method verification
| - Captured payment verification
| - QR active-status verification
| - Duplicate event protection
| - Duplicate gateway payment protection
| - Outstanding balance validation
| - Transaction-safe payment updates
| - Automatic restaurant order payment synchronization
|--------------------------------------------------------------------------
*/

define('HOTELLUX_RESTAURANT_ACCESS', true);

require_once __DIR__ . '/../config/restaurant_config.php';
require_once __DIR__ . '/../includes/razorpay_qr.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

/*
|--------------------------------------------------------------------------
| JSON RESPONSE
|--------------------------------------------------------------------------
*/

function rpqWebhookResponse(int $status, string $message): never
{
    http_response_code($status);

    echo json_encode([
        'success' => $status >= 200 && $status < 300,
        'message' => $message
    ]);

    exit;
}

/*
|--------------------------------------------------------------------------
| REQUEST METHOD
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    rpqWebhookResponse(405, 'Method not allowed.');
}

/*
|--------------------------------------------------------------------------
| READ RAW REQUEST BODY
|--------------------------------------------------------------------------
*/

$rawBody = file_get_contents('php://input');

if (!is_string($rawBody) || $rawBody === '') {
    rpqWebhookResponse(400, 'Empty request body.');
}

/*
|--------------------------------------------------------------------------
| WEBHOOK SIGNATURE VERIFICATION
|--------------------------------------------------------------------------
*/

$signature = trim(
    (string)($_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '')
);

$webhookSecret = (string)(
    $_ENV['RAZORPAY_RESTAURANT_WEBHOOK_SECRET']
    ?? getenv('RAZORPAY_RESTAURANT_WEBHOOK_SECRET')
    ?: ''
);

if ($webhookSecret === '' || $signature === '') {
    error_log(
        'HotelLux Restaurant Webhook: Missing secret or signature.'
    );

    rpqWebhookResponse(500, 'Webhook configuration error.');
}

$expectedSignature = hash_hmac(
    'sha256',
    $rawBody,
    $webhookSecret
);

if (!hash_equals($expectedSignature, $signature)) {
    error_log(
        'HotelLux Restaurant Webhook: Invalid signature.'
    );

    rpqWebhookResponse(400, 'Invalid webhook signature.');
}

/*
|--------------------------------------------------------------------------
| DECODE JSON
|--------------------------------------------------------------------------
*/

$payload = json_decode($rawBody, true);

if (!is_array($payload)) {
    rpqWebhookResponse(400, 'Invalid JSON payload.');
}

$eventType = (string)($payload['event'] ?? '');

/*
|--------------------------------------------------------------------------
| HANDLE ONLY QR CREDITED EVENT
|--------------------------------------------------------------------------
*/

if ($eventType !== 'qr_code.credited') {
    rpqWebhookResponse(200, 'Event ignored.');
}

/*
|--------------------------------------------------------------------------
| EXTRACT PAYMENT AND QR DETAILS
|--------------------------------------------------------------------------
*/

$payment = $payload['payload']['payment']['entity'] ?? [];
$qrCode = $payload['payload']['qr_code']['entity'] ?? [];

if (!is_array($payment) || !is_array($qrCode)) {
    rpqWebhookResponse(400, 'Invalid payment or QR payload.');
}

$gatewayPaymentId = trim(
    (string)($payment['id'] ?? '')
);

$qrCodeId = trim(
    (string)($qrCode['id'] ?? '')
);

if ($gatewayPaymentId === '' || $qrCodeId === '') {
    rpqWebhookResponse(
        400,
        'Missing payment or QR reference.'
    );
}

/*
|--------------------------------------------------------------------------
| EVENT IDENTIFICATION
|--------------------------------------------------------------------------
*/

$eventHeader = trim(
    (string)($_SERVER['HTTP_X_RAZORPAY_EVENT_ID'] ?? '')
);

$eventId = $eventHeader !== ''
    ? $eventHeader
    : hash('sha256', $rawBody);

$payloadHash = hash('sha256', $rawBody);

/*
|--------------------------------------------------------------------------
| PROCESS WEBHOOK
|--------------------------------------------------------------------------
*/

try {

    $conn->begin_transaction();

    /*
    |--------------------------------------------------------------------------
    | 1. IDEMPOTENCY CHECK
    |--------------------------------------------------------------------------
    */

    $stmt = $conn->prepare("
        INSERT IGNORE INTO restaurant_payment_webhook_events (
            event_id,
            event_type,
            payload_sha256,
            processing_status
        )
        VALUES (?, ?, ?, 'processed')
    ");

    $stmt->bind_param(
        'sss',
        $eventId,
        $eventType,
        $payloadHash
    );

    $stmt->execute();

    $newEvent = ($stmt->affected_rows === 1);

    $stmt->close();

    if (!$newEvent) {

        $conn->commit();

        rpqWebhookResponse(
            200,
            'Duplicate event ignored.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | 2. LOCK QR RECORD
    |--------------------------------------------------------------------------
    */

    $stmt = $conn->prepare("
        SELECT
            id,
            restaurant_payment_id,
            restaurant_order_id,
            expected_amount_paise,
            gateway_payment_id,
            status
        FROM restaurant_payment_qr
        WHERE qr_code_id = ?
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->bind_param('s', $qrCodeId);

    $stmt->execute();

    $qrRecord = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (!$qrRecord) {

        $stmt = $conn->prepare("
            UPDATE restaurant_payment_webhook_events
            SET processing_status = 'review'
            WHERE event_id = ?
        ");

        $stmt->bind_param('s', $eventId);

        $stmt->execute();
        $stmt->close();

        $conn->commit();

        error_log(
            'HotelLux Restaurant: Unknown QR code: ' . $qrCodeId
        );

        rpqWebhookResponse(
            200,
            'Unknown QR code. Logged for review.'
        );
    }

    $qrRowId = (int)$qrRecord['id'];

    $paymentId = (int)$qrRecord['restaurant_payment_id'];

    $orderId = (int)$qrRecord['restaurant_order_id'];

    $expectedPaise = (int)$qrRecord['expected_amount_paise'];

    /*
    |--------------------------------------------------------------------------
    | 3. LOCK LOCAL PAYMENT RECORD
    |--------------------------------------------------------------------------
    */

    $stmt = $conn->prepare("
        SELECT
            id,
            restaurant_order_id,
            amount,
            payment_method,
            payment_status
        FROM restaurant_payments
        WHERE id = ?
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->bind_param('i', $paymentId);

    $stmt->execute();

    $localPayment = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (!$localPayment) {
        throw new RuntimeException(
            'Local restaurant payment record is missing.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | 4. VERIFY ORDER ASSOCIATION
    |--------------------------------------------------------------------------
    */

    if ((int)$localPayment['restaurant_order_id'] !== $orderId) {
        throw new RuntimeException(
            'QR payment and order association mismatch.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | 5. HANDLE ALREADY PROCESSED PAYMENT
    |--------------------------------------------------------------------------
    */

    if (
        $qrRecord['gateway_payment_id'] === $gatewayPaymentId
        && $localPayment['payment_status'] === 'paid'
    ) {

        $conn->commit();

        rpqWebhookResponse(
            200,
            'Payment already processed.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | 6. QR STATUS VALIDATION
    |--------------------------------------------------------------------------
    */

    if ($qrRecord['status'] !== 'active') {

        $stmt = $conn->prepare("
            UPDATE restaurant_payment_webhook_events
            SET processing_status = 'review'
            WHERE event_id = ?
        ");

        $stmt->bind_param('s', $eventId);

        $stmt->execute();
        $stmt->close();

        $conn->commit();

        error_log(
            'HotelLux Restaurant: Payment received for inactive QR. '
            . 'QR=' . $qrCodeId
            . ' Payment=' . $gatewayPaymentId
        );

        rpqWebhookResponse(
            200,
            'QR is not active. Payment requires review.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | 7. PREVENT DUPLICATE GATEWAY PAYMENT
    |--------------------------------------------------------------------------
    */

    $stmt = $conn->prepare("
        SELECT id
        FROM restaurant_payment_qr
        WHERE gateway_payment_id = ?
          AND id <> ?
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->bind_param(
        'si',
        $gatewayPaymentId,
        $qrRowId
    );

    $stmt->execute();

    $duplicateGatewayPayment = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if ($duplicateGatewayPayment) {

        $stmt = $conn->prepare("
            UPDATE restaurant_payment_webhook_events
            SET processing_status = 'review'
            WHERE event_id = ?
        ");

        $stmt->bind_param('s', $eventId);

        $stmt->execute();
        $stmt->close();

        $conn->commit();

        error_log(
            'HotelLux Restaurant: Gateway payment already linked. '
            . 'Payment=' . $gatewayPaymentId
        );

        rpqWebhookResponse(
            200,
            'Gateway payment already linked to another QR.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | 8. VERIFY GATEWAY PAYMENT DETAILS
    |--------------------------------------------------------------------------
    */

    $gatewayAmount = (int)($payment['amount'] ?? 0);

    $gatewayCurrency = strtoupper(
        (string)($payment['currency'] ?? '')
    );

    $gatewayStatus = strtolower(
        (string)($payment['status'] ?? '')
    );

    $gatewayMethod = strtolower(
        (string)($payment['method'] ?? '')
    );

    /*
     * Require explicit captured confirmation.
     */

    $captured = (
        $gatewayStatus === 'captured'
        && (
            ($payment['captured'] ?? false) === true
            || ($payment['captured'] ?? null) === 1
        )
    );

    /*
     * Verify local payment amount also.
     */

    $localPaymentPaise = (int)round(
        (float)$localPayment['amount'] * 100
    );

    $amountMatches = (
        $gatewayAmount === $expectedPaise
        && $gatewayAmount === $localPaymentPaise
    );

    $validPayment = (
        $captured
        && $gatewayCurrency === 'INR'
        && $gatewayMethod === 'upi'
        && $amountMatches
        && $localPayment['payment_method'] === 'upi'
        && $localPayment['payment_status'] === 'pending'
    );

    /*
    |--------------------------------------------------------------------------
    | 9. INVALID PAYMENT - MANUAL REVIEW
    |--------------------------------------------------------------------------
    */

    if (!$validPayment) {

        $stmt = $conn->prepare("
            UPDATE restaurant_payment_qr
            SET
                status = 'review',
                gateway_payment_id = ?
            WHERE id = ?
        ");

        $stmt->bind_param(
            'si',
            $gatewayPaymentId,
            $qrRowId
        );

        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare("
            UPDATE restaurant_payment_webhook_events
            SET processing_status = 'review'
            WHERE event_id = ?
        ");

        $stmt->bind_param('s', $eventId);

        $stmt->execute();
        $stmt->close();

        $conn->commit();

        error_log(
            'HotelLux Restaurant: Payment verification failed. '
            . 'QR=' . $qrCodeId
            . ' Payment=' . $gatewayPaymentId
            . ' Amount=' . $gatewayAmount
            . ' Currency=' . $gatewayCurrency
            . ' Status=' . $gatewayStatus
        );

        rpqWebhookResponse(
            200,
            'Payment details require manual review.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | 10. LOCK RESTAURANT ORDER
    |--------------------------------------------------------------------------
    */

    $stmt = $conn->prepare("
        SELECT
            id,
            total_amount,
            order_status
        FROM restaurant_orders
        WHERE id = ?
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->bind_param('i', $orderId);

    $stmt->execute();

    $order = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (!$order) {
        throw new RuntimeException(
            'Restaurant order was not found.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | 11. CHECK OTHER PAID COLLECTIONS
    |--------------------------------------------------------------------------
    */

    $stmt = $conn->prepare("
        SELECT COALESCE(SUM(amount), 0) AS paid_amount
        FROM restaurant_payments
        WHERE restaurant_order_id = ?
          AND payment_status = 'paid'
          AND id <> ?
    ");

    $stmt->bind_param('ii', $orderId, $paymentId);

    $stmt->execute();

    $summary = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    $totalPaise = (int)round(
        (float)$order['total_amount'] * 100
    );

    $alreadyPaidPaise = (int)round(
        (float)($summary['paid_amount'] ?? 0) * 100
    );

    $outstandingPaise = $totalPaise - $alreadyPaidPaise;

    /*
    |--------------------------------------------------------------------------
    | 12. OUTSTANDING BALANCE VALIDATION
    |--------------------------------------------------------------------------
    */

    if (
        $outstandingPaise <= 0
        || $gatewayAmount > $outstandingPaise
    ) {

        $stmt = $conn->prepare("
            UPDATE restaurant_payment_qr
            SET
                status = 'review',
                gateway_payment_id = ?
            WHERE id = ?
        ");

        $stmt->bind_param(
            'si',
            $gatewayPaymentId,
            $qrRowId
        );

        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare("
            UPDATE restaurant_payment_webhook_events
            SET processing_status = 'review'
            WHERE event_id = ?
        ");

        $stmt->bind_param('s', $eventId);

        $stmt->execute();
        $stmt->close();

        $conn->commit();

        error_log(
            'HotelLux Restaurant: Overpayment review required. '
            . 'Order=' . $orderId
            . ' Payment=' . $gatewayPaymentId
            . ' Outstanding=' . $outstandingPaise
            . ' Received=' . $gatewayAmount
        );

        rpqWebhookResponse(
            200,
            'Payment requires reconciliation.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | 13. MARK LOCAL PAYMENT AS PAID
    |--------------------------------------------------------------------------
    */

    $stmt = $conn->prepare("
        UPDATE restaurant_payments
        SET
            payment_status = 'paid',
            transaction_reference = ?
        WHERE id = ?
          AND payment_status = 'pending'
    ");

    $stmt->bind_param(
        'si',
        $gatewayPaymentId,
        $paymentId
    );

    $stmt->execute();

    if ($stmt->affected_rows !== 1) {

        $stmt->close();

        throw new RuntimeException(
            'Unable to update restaurant payment.'
        );
    }

    $stmt->close();

    /*
    |--------------------------------------------------------------------------
    | 14. UPDATE QR RECORD
    |--------------------------------------------------------------------------
    */

    $stmt = $conn->prepare("
        UPDATE restaurant_payment_qr
        SET
            status = 'paid',
            gateway_payment_id = ?
        WHERE id = ?
          AND status = 'active'
    ");

    $stmt->bind_param(
        'si',
        $gatewayPaymentId,
        $qrRowId
    );

    $stmt->execute();

    if ($stmt->affected_rows !== 1) {

        $stmt->close();

        throw new RuntimeException(
            'Unable to update restaurant QR status.'
        );
    }

    $stmt->close();

    /*
    |--------------------------------------------------------------------------
    | 15. SYNCHRONIZE ORDER PAYMENT STATUS
    |--------------------------------------------------------------------------
    */

    if (!function_exists('rpqSyncOrderStatus')) {
        throw new RuntimeException(
            'Order payment synchronization function is missing.'
        );
    }

    rpqSyncOrderStatus($conn, $orderId);

    /*
    |--------------------------------------------------------------------------
    | 16. COMMIT
    |--------------------------------------------------------------------------
    */

    $conn->commit();

    error_log(
        'HotelLux Restaurant QR payment successfully captured. '
        . 'Order=' . $orderId
        . ' Payment=' . $gatewayPaymentId
    );

    rpqWebhookResponse(
        200,
        'Payment verified successfully.'
    );

} catch (Throwable $e) {

    /*
    |--------------------------------------------------------------------------
    | ROLLBACK ON ERROR
    |--------------------------------------------------------------------------
    */

    try {
        $conn->rollback();
    } catch (Throwable $ignored) {
        // Ignore rollback errors.
    }

    error_log(
        'HotelLux Restaurant QR webhook error: '
        . $e->getMessage()
    );

    /*
     * Return 500 so Razorpay can retry transient failures.
     */

    rpqWebhookResponse(
        500,
        'Webhook processing failed.'
    );
}