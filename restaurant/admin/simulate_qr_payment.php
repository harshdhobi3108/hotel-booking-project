<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HOTEL LUX - LOCAL UPI QR TEST PAYMENT SIMULATOR
|--------------------------------------------------------------------------
| File: restaurant/admin/simulate_qr_payment.php
|
| Test Mode only.
| This does not create a real Razorpay payment.
| Actual Razorpay webhook verification remains unchanged.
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
require_once __DIR__ . '/../includes/razorpay_qr.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    http_response_code(500);
    exit('Database connection unavailable.');
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

/* =========================================================
   TEST MODE GUARD
========================================================= */

$keyId = rpqEnv('RAZORPAY_KEY_ID');

if (!str_starts_with($keyId, 'rzp_test_')) {
    http_response_code(403);
    exit('Test simulator is available only in Razorpay Test Mode.');
}

/* =========================================================
   HELPERS
========================================================= */

function rpSimEscape(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function rpSimRedirect(string $message, string $type = 'error'): never
{
    $_SESSION['restaurant_qr_sim_flash'] = [
        'message' => $message,
        'type' => $type
    ];

    header('Location: payments.php');
    exit;
}

/* =========================================================
   CSRF
========================================================= */

if (empty($_SESSION['restaurant_qr_sim_csrf'])) {
    $_SESSION['restaurant_qr_sim_csrf'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['restaurant_qr_sim_csrf'];

$qrRowId = (int)($_GET['qr_row_id'] ?? $_POST['qr_row_id'] ?? 0);

if ($qrRowId <= 0) {
    http_response_code(400);
    exit('Invalid QR reference.');
}

/* =========================================================
   POST - SIMULATE SUCCESSFUL PAYMENT
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedCsrf = (string)($_POST['csrf_token'] ?? '');

    if (
        $submittedCsrf === '' ||
        !hash_equals($csrf, $submittedCsrf)
    ) {
        rpSimRedirect('Security verification failed.');
    }

    $conn->begin_transaction();

    try {

        /*
         * Lock QR record.
         */

        $stmt = $conn->prepare("
            SELECT
                id,
                restaurant_payment_id,
                restaurant_order_id,
                expected_amount_paise,
                status,
                expires_at,
                gateway_payment_id
            FROM restaurant_payment_qr
            WHERE id = ?
            LIMIT 1
            FOR UPDATE
        ");

        $stmt->bind_param('i', $qrRowId);
        $stmt->execute();

        $qr = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$qr) {
            throw new RuntimeException('QR record not found.');
        }

        if ($qr['status'] !== 'active') {
            throw new RuntimeException('Only active QR codes can be simulated.');
        }

        if (strtotime((string)$qr['expires_at']) <= time()) {
            throw new RuntimeException('This QR code has expired.');
        }

        if (!empty($qr['gateway_payment_id'])) {
            throw new RuntimeException('This QR already has a payment reference.');
        }

        $paymentId = (int)$qr['restaurant_payment_id'];
        $orderId = (int)$qr['restaurant_order_id'];

        /*
         * Lock payment.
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

        $payment = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$payment) {
            throw new RuntimeException('Related payment record not found.');
        }

        if (
            (int)$payment['restaurant_order_id'] !== $orderId ||
            $payment['payment_method'] !== 'upi' ||
            $payment['payment_status'] !== 'pending'
        ) {
            throw new RuntimeException('Payment record is not eligible for simulation.');
        }

        /*
         * Lock order.
         */

        $stmt = $conn->prepare("
            SELECT id, total_amount, order_status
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
            throw new RuntimeException('Restaurant order not found.');
        }

        if ($order['order_status'] === 'cancelled') {
            throw new RuntimeException('Cancelled orders cannot receive payments.');
        }

        /*
         * Verify exact outstanding amount.
         */

        $stmt = $conn->prepare("
            SELECT COALESCE(SUM(amount), 0) AS paid_amount
            FROM restaurant_payments
            WHERE restaurant_order_id = ?
              AND payment_status = 'paid'
        ");

        $stmt->bind_param('i', $orderId);
        $stmt->execute();

        $summary = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $outstandingPaise = (int)round(
            (
                (float)$order['total_amount'] -
                (float)($summary['paid_amount'] ?? 0)
            ) * 100
        );

        $expectedPaise = (int)$qr['expected_amount_paise'];

        if ($outstandingPaise <= 0 || $expectedPaise !== $outstandingPaise) {
            throw new RuntimeException(
                'QR amount does not match the current outstanding balance. Do not simulate this payment.'
            );
        }

        /*
         * Synthetic reference.
         * This is NOT a Razorpay payment ID.
         */

        $simulationReference = 'TEST_SIM_' . strtoupper(bin2hex(random_bytes(8)));

        /*
         * Mark local payment as paid.
         */

        $stmt = $conn->prepare("
            UPDATE restaurant_payments
            SET
                payment_status = 'paid',
                transaction_reference = ?
            WHERE id = ?
              AND payment_status = 'pending'
        ");

        $stmt->bind_param('si', $simulationReference, $paymentId);
        $stmt->execute();

        if ($stmt->affected_rows !== 1) {
            $stmt->close();
            throw new RuntimeException('Payment could not be updated.');
        }

        $stmt->close();

        /*
         * Mark QR as paid.
         * Synthetic ID is explicitly identifiable as a test.
         */

        $stmt = $conn->prepare("
            UPDATE restaurant_payment_qr
            SET
                status = 'paid',
                gateway_payment_id = ?
            WHERE id = ?
              AND status = 'active'
        ");

        $stmt->bind_param('si', $simulationReference, $qrRowId);
        $stmt->execute();

        if ($stmt->affected_rows !== 1) {
            $stmt->close();
            throw new RuntimeException('QR status could not be updated.');
        }

        $stmt->close();

        /*
         * Audit event.
         */

        $eventId = 'test_sim_event_' . bin2hex(random_bytes(12));

        $auditPayload = json_encode([
            'event' => 'test.qr_payment_simulated',
            'qr_row_id' => $qrRowId,
            'payment_id' => $paymentId,
            'order_id' => $orderId,
            'amount_paise' => $expectedPaise,
            'simulation_reference' => $simulationReference,
            'admin_id' => (int)($_SESSION['admin_id'] ?? 0),
            'created_at' => date('c')
        ], JSON_UNESCAPED_SLASHES);

        $payloadHash = hash('sha256', (string)$auditPayload);

        $stmt = $conn->prepare("
            INSERT INTO restaurant_payment_webhook_events (
                event_id,
                event_type,
                payload_sha256,
                processing_status,
                created_at
            ) VALUES (?, 'test.qr_payment_simulated', ?, 'processed', NOW())
        ");

        $stmt->bind_param('ss', $eventId, $payloadHash);
        $stmt->execute();
        $stmt->close();

        /*
         * Synchronize order payment status.
         */

        rpqSyncOrderStatus($conn, $orderId);

        $conn->commit();

        $_SESSION['restaurant_qr_sim_success'] = [
            'order_id' => $orderId,
            'payment_id' => $paymentId,
            'amount' => $expectedPaise / 100,
            'reference' => $simulationReference
        ];

        header('Location: payments.php');
        exit;

    } catch (Throwable $e) {

        $conn->rollback();

        error_log(
            'HotelLux QR simulator error: ' . $e->getMessage()
        );

        rpSimRedirect($e->getMessage());
    }
}

/* =========================================================
   LOAD QR DETAILS
========================================================= */

$stmt = $conn->prepare("
    SELECT
        q.id,
        q.restaurant_order_id,
        q.restaurant_payment_id,
        q.expected_amount_paise,
        q.status,
        q.expires_at,
        q.qr_code_id,

        p.payment_status,
        p.payment_method,

        o.order_number,
        o.customer_name,
        o.order_status

    FROM restaurant_payment_qr q

    INNER JOIN restaurant_payments p
        ON p.id = q.restaurant_payment_id

    INNER JOIN restaurant_orders o
        ON o.id = q.restaurant_order_id

    WHERE q.id = ?
    LIMIT 1
");

$stmt->bind_param('i', $qrRowId);
$stmt->execute();

$qr = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$qr) {
    http_response_code(404);
    exit('QR record not found.');
}

$isEligible = (
    $qr['status'] === 'active' &&
    $qr['payment_status'] === 'pending' &&
    $qr['payment_method'] === 'upi' &&
    $qr['order_status'] !== 'cancelled' &&
    strtotime((string)$qr['expires_at']) > time()
);

$flash = $_SESSION['restaurant_qr_sim_flash'] ?? null;
unset($_SESSION['restaurant_qr_sim_flash']);

require_once __DIR__ . '/../../admin/includes/header.php';
?>

<style>
.rps-page {
    min-height: 75vh;
    padding: 35px 18px;
    background: #f7f7fb;
}

.rps-card {
    max-width: 580px;
    margin: 0 auto;
    background: #fff;
    border: 1px solid #eae9f1;
    border-radius: 16px;
    overflow: hidden;
}

.rps-head {
    padding: 23px;
    background: #25243a;
    color: white;
}

.rps-head small {
    color: #c7bfff;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 2px;
    text-transform: uppercase;
}

.rps-head h1 {
    font-family: Georgia, serif;
    font-size: 25px;
    margin: 8px 0 0;
}

.rps-body {
    padding: 25px;
}

.rps-warning {
    padding: 13px;
    border-radius: 9px;
    background: #fff5e6;
    border: 1px solid #f0dfbd;
    color: #91601b;
    font-size: 12px;
    line-height: 1.6;
    margin-bottom: 20px;
}

.rps-error {
    padding: 12px;
    background: #fff0f1;
    color: #b53645;
    border-radius: 8px;
    font-size: 12px;
    margin-bottom: 15px;
}

.rps-detail {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    padding: 13px 0;
    border-bottom: 1px solid #f0eff5;
    font-size: 12px;
}

.rps-detail span {
    color: #85849a;
}

.rps-detail strong {
    color: #25243a;
    text-align: right;
}

.rps-amount {
    text-align: center;
    padding: 22px 0;
}

.rps-amount small {
    color: #85849a;
    font-size: 10px;
    font-weight: 800;
    text-transform: uppercase;
}

.rps-amount strong {
    display: block;
    color: #5141ad;
    font-size: 35px;
    margin-top: 5px;
}

.rps-button {
    display: block;
    width: 100%;
    padding: 14px;
    border: 0;
    border-radius: 9px;
    background: #6957c8;
    color: white;
    font-size: 12px;
    font-weight: 800;
    cursor: pointer;
}

.rps-button:hover {
    background: #5141ad;
}

.rps-button:disabled {
    opacity: .5;
    cursor: not-allowed;
}

.rps-back {
    display: block;
    margin-top: 15px;
    text-align: center;
    color: #6957c8;
    text-decoration: none;
    font-size: 12px;
    font-weight: 700;
}
</style>

<div class="rps-page">
    <div class="rps-card">

        <div class="rps-head">
            <small>HotelLux · Test Environment</small>
            <h1>UPI QR Payment Simulator</h1>
        </div>

        <div class="rps-body">

            <div class="rps-warning">
                <strong>Test Mode only.</strong>
                This tool creates a local simulated payment record.
                No money is transferred and no real Razorpay payment is made.
                The real Razorpay webhook verification remains unchanged.
            </div>

            <?php if ($flash): ?>
                <div class="rps-error">
                    <?= rpSimEscape($flash['message'] ?? '') ?>
                </div>
            <?php endif; ?>

            <div class="rps-detail">
                <span>Order</span>
                <strong>
                    <?= rpSimEscape($qr['order_number'] ?: ('Order #' . $qr['restaurant_order_id'])) ?>
                </strong>
            </div>

            <div class="rps-detail">
                <span>Customer</span>
                <strong>
                    <?= rpSimEscape($qr['customer_name'] ?: 'Walk-in Customer') ?>
                </strong>
            </div>

            <div class="rps-detail">
                <span>QR Code ID</span>
                <strong><?= rpSimEscape($qr['qr_code_id'] ?: '—') ?></strong>
            </div>

            <div class="rps-detail">
                <span>QR Status</span>
                <strong><?= rpSimEscape(ucwords($qr['status'])) ?></strong>
            </div>

            <div class="rps-detail">
                <span>Expires</span>
                <strong>
                    <?= rpSimEscape(date('d M Y, h:i A', strtotime($qr['expires_at']))) ?>
                </strong>
            </div>

            <div class="rps-amount">
                <small>Simulated Payment Amount</small>
                <strong>
                    ₹<?= number_format(((int)$qr['expected_amount_paise']) / 100, 2) ?>
                </strong>
            </div>

            <?php if ($isEligible): ?>

                <form method="POST"
                      onsubmit="return confirm('Simulate a successful UPI payment in the local test database? No real money will be transferred.');">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= rpSimEscape($csrf) ?>">

                    <input type="hidden"
                           name="qr_row_id"
                           value="<?= (int)$qrRowId ?>">

                    <button type="submit" class="rps-button">
                        Simulate Successful Payment
                    </button>

                </form>

            <?php else: ?>

                <div class="rps-warning">
                    This QR is not eligible for simulation. It may be expired,
                    already paid, cancelled, or no longer pending.
                </div>

            <?php endif; ?>

            <a href="payments.php" class="rps-back">
                ← Back to Restaurant Payments
            </a>

        </div>
    </div>
</div>

<?php
require_once __DIR__ . '/../../admin/includes/footer.php';
?>