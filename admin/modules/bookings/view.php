<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/db.php';

/* =========================================
   HELPER FUNCTIONS
========================================= */

if (!function_exists('e')) {
    function e($value): string {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('formatDate')) {
    function formatDate($date, $format = 'd M Y'): string {
        if (empty($date)) {
            return '—';
        }

        $timestamp = strtotime((string)$date);
        return $timestamp !== false ? date($format, $timestamp) : '—';
    }
}

if (!function_exists('money')) {
    function money($amount): string {
        return '₹' . number_format((float)$amount, 2);
    }
}

if (!function_exists('getReservationStatusClass')) {
    function getReservationStatusClass($status): string {
        switch (strtolower(trim((string)$status))) {
            case 'confirmed': return 'confirmed';
            case 'pending': return 'pending';
            case 'cancelled': return 'cancelled';
            default: return 'unknown';
        }
    }
}

if (!function_exists('getPaymentStatusClass')) {
    function getPaymentStatusClass($status): string {
        switch (strtolower(trim((string)$status))) {
            case 'paid': return 'paid';
            case 'pending': return 'pending';
            case 'failed': return 'failed';
            case 'refunded': return 'refunded';
            default: return 'unknown';
        }
    }
}

/* =========================================
   VALIDATE BOOKING ID
========================================= */

$bookingId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$bookingId || $bookingId <= 0) {
    header('Location: list.php');
    exit;
}

$bookingId = (int)$bookingId;

/* =========================================
   FETCH RESERVATION DETAILS
========================================= */

$sql = "
    SELECT
        o.id,
        o.user_id,
        o.user_name,
        o.email,
        o.room_id,
        o.booking_date,
        o.check_out,
        o.booking_time,
        o.amount,
        o.payment_method,
        o.booking_status,
        o.cancelled_at,
        o.created_at,
        o.refund_amount,
        r.name AS room_name,
        r.price AS room_price,
        r.location AS room_location
    FROM orders o
    LEFT JOIN rooms r ON o.room_id = r.id
    WHERE o.id = ?
    LIMIT 1
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    error_log('Reservation details query failed: ' . $conn->error);
    die('Unable to load reservation details. Please try again later.');
}

$stmt->bind_param("i", $bookingId);
$stmt->execute();

$booking = $stmt->get_result()->fetch_assoc();

$stmt->close();

if (!$booking) {
    header('Location: list.php');
    exit;
}

/* =========================================
   FETCH STAY WORKFLOW
========================================= */

$workflow = null;
$stayLogs = [];

$workflowStmt = $conn->prepare("
    SELECT *
    FROM booking_stay_workflows
    WHERE order_id = ?
    LIMIT 1
");

if ($workflowStmt) {
    $workflowStmt->bind_param("i", $bookingId);
    $workflowStmt->execute();

    $workflow = $workflowStmt->get_result()->fetch_assoc();

    $workflowStmt->close();
}

/* =========================================
   FETCH STAY ACTIVITY LOGS
========================================= */

$logStmt = $conn->prepare("
    SELECT
        id,
        actor_type,
        actor_user_id,
        actor_staff_id,
        actor_role,
        action,
        old_status,
        new_status,
        description,
        created_at
    FROM booking_stay_logs
    WHERE order_id = ?
    ORDER BY created_at DESC, id DESC
    LIMIT 30
");

if ($logStmt) {
    $logStmt->bind_param("i", $bookingId);
    $logStmt->execute();

    $logResult = $logStmt->get_result();

    while ($log = $logResult->fetch_assoc()) {
        $stayLogs[] = $log;
    }

    $logStmt->close();
}

/* =========================================
   WORKFLOW DEFAULTS AND PERMISSIONS
========================================= */

$checkinStatus = $workflow['checkin_status'] ?? 'not_requested';
$checkoutStatus = $workflow['checkout_status'] ?? 'not_requested';

$paymentVerified = (int)($workflow['payment_verified'] ?? 0);
$roomCleared = (int)($workflow['room_cleared'] ?? 0);
$checkoutOverride = (int)($workflow['checkout_override'] ?? 0);

$actualCheckinAt = $workflow['actual_checkin_at'] ?? null;
$actualCheckoutAt = $workflow['actual_checkout_at'] ?? null;

$canManageCheckin = hotelLuxCanAccess('checkin_manage');
$canManageCheckout = hotelLuxCanAccess('checkout_manage');
$canVerifyPayment = hotelLuxCanAccess('checkout_payment_verify');
$canCollectCheckoutPayment = hotelLuxCanAccess('checkout_payment_verify');
$canClearRoom = hotelLuxCanAccess('checkout_clearance');
$canOverrideCheckout = hotelLuxCanAccess('checkout_override');

/* =========================================
   CSRF TOKEN
========================================= */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* =========================================
   FLASH MESSAGES
========================================= */

$staySuccess = trim((string)($_GET['stay_success'] ?? ''));
$stayError = trim((string)($_GET['stay_error'] ?? ''));

$successMessages = [
    'approve_checkin' => 'Guest check-in approved successfully.',
    'reject_checkin' => 'Check-in request rejected.',
    'verify_payment' => 'Payment verification recorded.',
    'checkout_payment_collected' => 'Checkout payment collected successfully. Restaurant room charges have been settled.',
    'clear_room' => 'Room clearance successfully recorded.',
    'reject_checkout' => 'Checkout request rejected.',
    'complete_checkout' => 'Guest checkout completed successfully.',
    'override_checkout' => 'Authorized checkout override completed.'
];

$staySuccessMessage = $successMessages[$staySuccess] ?? '';
$stayErrorMessage = $stayError;

/* =========================================
   FETCH HOTEL PAYMENT HISTORY
========================================= */

$payments = [];
$paymentTotal = 0.00;
$paymentCount = 0;

$paymentStmt = $conn->prepare("
    SELECT
        id,
        order_id,
        user_id,
        amount,
        payment_method,
        payment_status,
        created_at
    FROM payments
    WHERE order_id = ?
    ORDER BY created_at DESC, id DESC
");

if ($paymentStmt) {
    $paymentStmt->bind_param("i", $bookingId);
    $paymentStmt->execute();

    $paymentResult = $paymentStmt->get_result();

    while ($payment = $paymentResult->fetch_assoc()) {
        $payments[] = $payment;

        if (strtolower(trim((string)$payment['payment_status'])) === 'paid') {
            $paymentTotal += (float)$payment['amount'];
        }
    }

    $paymentStmt->close();
} else {
    error_log('Hotel payment history query failed: ' . $conn->error);
}

$paymentTotal = round($paymentTotal, 2);
$paymentCount = count($payments);

/* =========================================
   FETCH RESTAURANT ROOM CHARGES

   Only pending HOTEL_GUEST Room Charges
   linked to this booking are included.

   These records are NOT modified here.
========================================= */

$roomCharges = [];
$roomChargeTotal = 0.00;
$roomChargeQueryError = false;

$roomChargeStmt = $conn->prepare("
    SELECT
        rp.id AS payment_id,
        rp.restaurant_order_id,
        rp.amount,
        rp.payment_method,
        rp.payment_status,
        rp.transaction_reference,
        rp.created_at,
        ro.order_number,
        ro.customer_name,
        ro.order_status,
        ro.payment_status AS order_payment_status,
        ro.total_amount
    FROM restaurant_payments rp
    INNER JOIN restaurant_orders ro
        ON ro.id = rp.restaurant_order_id
    WHERE ro.booking_id = ?
      AND ro.customer_type = 'HOTEL_GUEST'
      AND rp.payment_method = 'room_charge'
      AND rp.payment_status = 'pending'
    ORDER BY rp.created_at ASC, rp.id ASC
");

if ($roomChargeStmt) {
    $roomChargeStmt->bind_param("i", $bookingId);

    if ($roomChargeStmt->execute()) {
        $roomChargeResult = $roomChargeStmt->get_result();

        while ($charge = $roomChargeResult->fetch_assoc()) {
            $roomCharges[] = $charge;
            $roomChargeTotal += (float)$charge['amount'];
        }
    } else {
        $roomChargeQueryError = true;
        error_log('Restaurant room charge query execution failed: ' . $roomChargeStmt->error);
    }

    $roomChargeStmt->close();
} else {
    $roomChargeQueryError = true;
    error_log('Restaurant room charge query preparation failed: ' . $conn->error);
}

$roomChargeTotal = round($roomChargeTotal, 2);

/* =========================================
   FINANCIAL SUMMARY
========================================= */

$bookingAmount = round((float)($booking['amount'] ?? 0), 2);
$refundAmount = round((float)($booking['refund_amount'] ?? 0), 2);

/*
 * Already-paid hotel payments reduce only
 * the hotel booking balance.
 *
 * Restaurant Room Charges are added separately.
 */

$hotelOutstanding = max(0, round($bookingAmount - $paymentTotal, 2));

$checkoutPayable = round(
    $hotelOutstanding + $roomChargeTotal,
    2
);

$status = strtolower(trim((string)($booking['booking_status'] ?? 'pending')));
$statusClass = getReservationStatusClass($status);

/* =========================================
   STAY DURATION
========================================= */

$numberOfNights = 0;

try {
    $checkIn = new DateTime((string)$booking['booking_date']);
    $checkOut = new DateTime((string)$booking['check_out']);

    if ($checkOut >= $checkIn) {
        $numberOfNights = $checkIn->diff($checkOut)->days;
    }
} catch (Exception $exception) {
    $numberOfNights = 0;
}

/* =========================================
   RESERVATION INFORMATION
========================================= */

$guestName = trim((string)($booking['user_name'] ?? ''));
$guestEmail = trim((string)($booking['email'] ?? ''));

$roomName = $booking['room_name'] ?: 'Room unavailable';
$roomLocation = $booking['room_location'] ?: 'Location not available';

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.reservation-view-page {
    --rv-navy:#172235;
    --rv-purple:#6556b8;
    --rv-purple-light:#f1efff;
    --rv-text:#263247;
    --rv-muted:#8993a3;
    --rv-border:#e8ecf2;
    --rv-white:#fff;
    --rv-green:#21815a;
    --rv-orange:#a9761e;
    --rv-red:#bf4b4b;

    width:100%;
    max-width:1500px;
    margin:0 auto;
    padding:24px 28px 30px;
    color:var(--rv-text);
    font-family:'Inter',-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;
    box-sizing:border-box;
    -webkit-font-smoothing:antialiased;
}

.reservation-view-page *,
.reservation-view-page *::before,
.reservation-view-page *::after {
    box-sizing:border-box;
}

.reservation-view-page .page-header {
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:24px;
    flex-wrap:wrap;
    margin-bottom:25px;
    padding-bottom:21px;
    border-bottom:1px solid var(--rv-border);
}

.reservation-view-page .page-title {
    margin:0;
    color:var(--rv-navy);
    font-size:27px;
    font-weight:800;
    letter-spacing:-.8px;
}

.reservation-view-page .page-subtitle {
    margin:7px 0 0;
    color:var(--rv-muted);
    font-size:12px;
}

.reservation-view-page .booking-reference {
    display:inline-flex;
    gap:7px;
    margin-top:12px;
    padding:7px 11px;
    color:var(--rv-purple);
    background:var(--rv-purple-light);
    border:1px solid #e7e2ff;
    border-radius:6px;
    font-size:10px;
    font-weight:750;
}

.reservation-view-page .header-actions,
.reservation-view-page .workflow-actions {
    display:flex;
    align-items:center;
    flex-wrap:wrap;
    gap:9px;
}

.reservation-view-page .btn {
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:8px;
    min-height:39px;
    padding:0 15px;
    border:1px solid transparent;
    border-radius:7px;
    text-decoration:none;
    cursor:pointer;
    font-size:11px;
    font-weight:700;
}

.reservation-view-page .btn-back,
.reservation-view-page .btn-print {
    color:#536176;
    background:#fff;
    border-color:var(--rv-border);
}

.reservation-view-page .btn-primary {
    color:#fff;
    background:var(--rv-purple);
    border-color:var(--rv-purple);
}

.reservation-view-page .layout {
    display:grid;
    grid-template-columns:minmax(0,1.7fr) minmax(290px,.85fr);
    gap:20px;
    align-items:start;
}

.reservation-view-page .main-column,
.reservation-view-page .side-column {
    display:flex;
    flex-direction:column;
    gap:19px;
    min-width:0;
}

.reservation-view-page .card {
    min-width:0;
    padding:22px;
    background:var(--rv-white);
    border:1px solid var(--rv-border);
    border-radius:12px;
    box-shadow:0 2px 8px rgba(20,35,60,.025);
}

.reservation-view-page .card-header {
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:12px;
    margin-bottom:21px;
}

.reservation-view-page .card-title {
    display:flex;
    align-items:center;
    gap:10px;
    margin:0;
    color:var(--rv-navy);
    font-size:14px;
    font-weight:750;
}

.reservation-view-page .card-title-icon {
    display:flex;
    align-items:center;
    justify-content:center;
    width:32px;
    height:32px;
    color:var(--rv-purple);
    background:var(--rv-purple-light);
    border-radius:8px;
}

.reservation-view-page .card-subtitle {
    color:#98a1af;
    font-size:10px;
}

.reservation-view-page .info-grid {
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:23px 20px;
}

.reservation-view-page .info-label {
    margin-bottom:8px;
    color:#8993a3;
    font-size:9px;
    font-weight:750;
    letter-spacing:.65px;
    text-transform:uppercase;
}

.reservation-view-page .info-value {
    color:#29364b;
    font-size:12px;
    font-weight:650;
    line-height:1.6;
    overflow-wrap:anywhere;
}

.reservation-view-page .room-box {
    display:flex;
    align-items:center;
    gap:15px;
    padding:17px;
    background:#f8f7fc;
    border:1px solid #ebe7f7;
    border-radius:10px;
}

.reservation-view-page .room-icon {
    display:flex;
    align-items:center;
    justify-content:center;
    flex-shrink:0;
    width:45px;
    height:45px;
    color:var(--rv-purple);
    background:#eeeaff;
    border-radius:10px;
}

.reservation-view-page .room-name {
    margin-bottom:5px;
    color:#26344a;
    font-size:14px;
    font-weight:750;
}

.reservation-view-page .room-location {
    color:#8791a2;
    font-size:10px;
    line-height:1.5;
}

.reservation-view-page .stay-heading {
    margin:21px 0 12px;
    color:#8490a1;
    font-size:9px;
    font-weight:750;
    letter-spacing:.6px;
    text-transform:uppercase;
}

.reservation-view-page .stay-grid {
    display:grid;
    grid-template-columns:repeat(3,minmax(0,1fr));
    gap:10px;
}

.reservation-view-page .stay-item {
    padding:14px;
    background:#fafbfc;
    border:1px solid #edf0f4;
    border-radius:8px;
}

.reservation-view-page .stay-item-label {
    margin-bottom:9px;
    color:#929baa;
    font-size:9px;
}

.reservation-view-page .stay-item-value {
    color:#29364b;
    font-size:12px;
    font-weight:750;
}

.reservation-view-page .additional-details {
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:18px;
    margin-top:20px;
    padding-top:19px;
    border-top:1px solid #edf0f4;
}

.reservation-view-page .workflow-card {
    border-top:3px solid var(--rv-purple);
}

.reservation-view-page .workflow-section {
    padding:16px 0;
    border-bottom:1px solid #edf0f4;
}

.reservation-view-page .workflow-section:last-child {
    border-bottom:none;
    padding-bottom:0;
}

.reservation-view-page .workflow-heading {
    display:flex;
    justify-content:space-between;
    align-items:center;
    flex-wrap:wrap;
    gap:10px;
    margin-bottom:12px;
}

.reservation-view-page .workflow-heading strong {
    color:var(--rv-navy);
    font-size:12px;
}

.reservation-view-page .workflow-status {
    display:inline-flex;
    align-items:center;
    padding:6px 9px;
    border-radius:5px;
    font-size:9px;
    font-weight:750;
    text-transform:capitalize;
}

.reservation-view-page .workflow-status.requested {
    color:#a9761e;
    background:#fff5e2;
}

.reservation-view-page .workflow-status.checked_in,
.reservation-view-page .workflow-status.completed,
.reservation-view-page .workflow-status.verified,
.reservation-view-page .workflow-status.cleared {
    color:#21815a;
    background:#eaf7ef;
}

.reservation-view-page .workflow-status.rejected {
    color:#bf4b4b;
    background:#fff0f0;
}

.reservation-view-page .workflow-status.not_requested {
    color:#697587;
    background:#eef0f4;
}

.reservation-view-page .workflow-meta {
    color:#8993a3;
    font-size:10px;
    line-height:1.8;
    overflow-wrap:anywhere;
}

.reservation-view-page .workflow-meta strong {
    color:#354258;
}

.reservation-view-page .workflow-form {
    margin-top:13px;
    padding:14px;
    background:#fafbfc;
    border:1px solid #edf0f4;
    border-radius:8px;
}

.reservation-view-page .workflow-form label {
    display:block;
    margin-bottom:6px;
    color:#536176;
    font-size:10px;
    font-weight:700;
}

.reservation-view-page .workflow-form input,
.reservation-view-page .workflow-form textarea,
.reservation-view-page .workflow-form select {
    display:block;
    width:100%;
    min-height:38px;
    margin-bottom:12px;
    padding:9px 11px;
    color:#29364b;
    background:#fff;
    border:1px solid #e2e7ee;
    border-radius:6px;
    font-family:inherit;
    font-size:11px;
}

.reservation-view-page .workflow-form textarea {
    min-height:75px;
    resize:vertical;
}

.reservation-view-page .workflow-btn {
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:7px;
    min-height:35px;
    padding:0 12px;
    color:#fff;
    background:var(--rv-purple);
    border:1px solid var(--rv-purple);
    border-radius:6px;
    cursor:pointer;
    font-size:10px;
    font-weight:700;
}

.reservation-view-page .workflow-btn.success {
    background:#21815a;
    border-color:#21815a;
}

.reservation-view-page .workflow-btn.danger {
    color:#bf4b4b;
    background:#fff;
    border-color:#f0d5d5;
}

.reservation-view-page .workflow-btn:disabled {
    opacity:.5;
    cursor:not-allowed;
}

.reservation-view-page .workflow-notice {
    padding:11px 13px;
    color:#697587;
    background:#f7f8fb;
    border:1px solid #e9edf2;
    border-radius:7px;
    font-size:10px;
    line-height:1.7;
    overflow-wrap:anywhere;
}

.reservation-view-page .workflow-alert {
    margin-bottom:18px;
    padding:13px 15px;
    border-radius:7px;
    font-size:11px;
    line-height:1.6;
}

.reservation-view-page .workflow-alert.success {
    color:#176d49;
    background:#eaf7ef;
    border:1px solid #ccebd9;
}

.reservation-view-page .workflow-alert.error {
    color:#a53636;
    background:#fff0f0;
    border:1px solid #f3d3d3;
}

.reservation-view-page .workflow-warning {
    margin-top:10px;
    padding:10px;
    color:#94661c;
    background:#fff8e9;
    border:1px solid #f2e5c7;
    border-radius:6px;
    font-size:10px;
    line-height:1.6;
}

.reservation-view-page .status-card-content {
    display:flex;
    align-items:center;
    gap:13px;
    padding:15px;
    background:#fafbfc;
    border:1px solid #edf0f4;
    border-radius:9px;
}

.reservation-view-page .status-icon {
    display:flex;
    align-items:center;
    justify-content:center;
    width:39px;
    height:39px;
    border-radius:9px;
}

.reservation-view-page .status-icon.confirmed {
    color:#21815a;
    background:#eaf7ef;
}

.reservation-view-page .status-icon.pending {
    color:#a9761e;
    background:#fff5e2;
}

.reservation-view-page .status-icon.cancelled {
    color:#bf4b4b;
    background:#fff0f0;
}

.reservation-view-page .status-icon.unknown {
    color:#697587;
    background:#eef0f4;
}

.reservation-view-page .status-label {
    margin-bottom:5px;
    color:#929baa;
    font-size:9px;
}

.reservation-view-page .status-badge,
.reservation-view-page .payment-badge {
    display:inline-flex;
    align-items:center;
    padding:6px 9px;
    border-radius:5px;
    font-size:9px;
    font-weight:750;
    text-transform:capitalize;
}

.reservation-view-page .status-badge.confirmed,
.reservation-view-page .payment-badge.paid {
    color:#21815a;
    background:#eaf7ef;
}

.reservation-view-page .status-badge.pending,
.reservation-view-page .payment-badge.pending {
    color:#a9761e;
    background:#fff5e2;
}

.reservation-view-page .status-badge.cancelled,
.reservation-view-page .payment-badge.failed {
    color:#bf4b4b;
    background:#fff0f0;
}

.reservation-view-page .status-badge.unknown {
    color:#697587;
    background:#eef0f4;
}

.reservation-view-page .payment-badge.refunded {
    color:#6655b4;
    background:#f1efff;
}

.reservation-view-page .status-meta {
    display:flex;
    flex-direction:column;
    gap:16px;
    margin-top:21px;
}

.reservation-view-page .amount-card {
    padding:19px;
    color:#fff;
    background:#202c42;
    border-radius:10px;
}

.reservation-view-page .amount-card-label {
    color:#c2cbd9;
    font-size:10px;
    font-weight:600;
}

.reservation-view-page .amount-card-value {
    margin-top:11px;
    font-size:27px;
    font-weight:800;
    letter-spacing:-.8px;
}

.reservation-view-page .amount-card-caption {
    margin-top:7px;
    color:#aeb8c8;
    font-size:9px;
}

.reservation-view-page .financial-list {
    margin-top:14px;
}

.reservation-view-page .amount-row {
    display:flex;
    justify-content:space-between;
    align-items:flex-start;
    gap:12px;
    padding:13px 0;
    border-bottom:1px solid #edf0f4;
    font-size:10px;
}

.reservation-view-page .amount-row:last-child {
    border-bottom:none;
}

.reservation-view-page .amount-row-label {
    color:#8993a3;
    line-height:1.5;
}

.reservation-view-page .amount-row-value {
    color:#29364b;
    font-size:10px;
    font-weight:750;
    text-align:right;
    overflow-wrap:anywhere;
}

.reservation-view-page .amount-row-value.positive {
    color:var(--rv-green);
}

.reservation-view-page .amount-row-value.refund {
    color:var(--rv-red);
}

.reservation-view-page .amount-row-value.warning {
    color:var(--rv-orange);
}

.reservation-view-page .amount-row.total {
    margin-top:5px;
    padding-top:16px;
    border-top:1px solid #dfe4eb;
    border-bottom:none;
}

.reservation-view-page .amount-row.total .amount-row-label,
.reservation-view-page .amount-row.total .amount-row-value {
    color:var(--rv-navy);
    font-size:12px;
    font-weight:800;
}

.reservation-view-page .payment-count {
    padding:6px 9px;
    color:var(--rv-purple);
    background:var(--rv-purple-light);
    border-radius:6px;
    font-size:9px;
    font-weight:750;
    white-space:nowrap;
}

.reservation-view-page .table-wrap {
    width:100%;
    overflow-x:auto;
}

.reservation-view-page .payment-table {
    width:100%;
    min-width:560px;
    border-collapse:collapse;
}

.reservation-view-page .payment-table th {
    padding:12px 13px;
    color:#8590a1;
    background:#f8f9fb;
    border-bottom:1px solid #e9edf2;
    text-align:left;
    text-transform:uppercase;
    letter-spacing:.5px;
    font-size:9px;
    font-weight:750;
    white-space:nowrap;
}

.reservation-view-page .payment-table td {
    padding:14px 13px;
    color:#536176;
    border-bottom:1px solid #edf0f4;
    font-size:10px;
    white-space:nowrap;
}

.reservation-view-page .payment-table tr:last-child td {
    border-bottom:none;
}

.reservation-view-page .payment-id {
    color:var(--rv-purple);
    font-weight:750;
}

.reservation-view-page .payment-amount {
    color:#28364b;
    font-weight:750;
}

.reservation-view-page .empty-state {
    display:flex;
    flex-direction:column;
    align-items:center;
    justify-content:center;
    padding:34px 15px;
    text-align:center;
}

.reservation-view-page .empty-icon {
    display:flex;
    align-items:center;
    justify-content:center;
    width:45px;
    height:45px;
    margin-bottom:12px;
    color:#8172c9;
    background:#f2efff;
    border-radius:11px;
}

.reservation-view-page .empty-state h3 {
    margin:0 0 6px;
    color:#354258;
    font-size:12px;
}

.reservation-view-page .empty-state p {
    margin:0;
    color:#929baa;
    font-size:10px;
    line-height:1.6;
}

.reservation-view-page .workflow-log {
    padding:13px 0;
    border-bottom:1px solid #edf0f4;
}

.reservation-view-page .workflow-log:last-child {
    border-bottom:none;
}

.reservation-view-page .workflow-log-title {
    display:flex;
    align-items:center;
    flex-wrap:wrap;
    gap:8px;
    color:#354258;
    font-size:11px;
    font-weight:750;
}

.reservation-view-page .workflow-log-description {
    margin-top:5px;
    color:#7f8999;
    font-size:10px;
    line-height:1.6;
}

.reservation-view-page .workflow-log-time {
    margin-top:6px;
    color:#a0a8b4;
    font-size:9px;
}

.reservation-view-page .cancel-box {
    padding:16px;
    background:#fff6f6;
    border:1px solid #f6dddd;
    border-radius:9px;
}

.reservation-view-page .cancel-box-heading {
    margin-bottom:9px;
    color:#b84242;
    font-size:11px;
    font-weight:750;
}

.reservation-view-page .cancel-box p {
    margin:0;
    color:#8d6666;
    font-size:10px;
    line-height:1.7;
}

.reservation-view-page .page-footer {
    display:flex;
    justify-content:space-between;
    gap:12px;
    margin-top:22px;
    padding-top:15px;
    border-top:1px solid var(--rv-border);
    color:#99a2af;
    font-size:9px;
}

@media(max-width:1100px) {
    .reservation-view-page {padding:20px;}

    .reservation-view-page .layout {
        grid-template-columns:minmax(0,1.35fr) minmax(260px,.9fr);
        gap:15px;
    }

    .reservation-view-page .card {padding:18px;}
}

@media(max-width:850px) {
    .reservation-view-page .layout {grid-template-columns:1fr;}

    .reservation-view-page .side-column {
        display:grid;
        grid-template-columns:repeat(2,minmax(0,1fr));
    }
}

@media(max-width:600px) {
    .reservation-view-page {padding:15px 12px 24px;}

    .reservation-view-page .page-title {font-size:22px;}

    .reservation-view-page .header-actions {width:100%;}

    .reservation-view-page .header-actions .btn {
        flex:1;
        padding:0 9px;
    }

    .reservation-view-page .card {padding:16px;}

    .reservation-view-page .stay-grid {grid-template-columns:1fr;}

    .reservation-view-page .side-column {display:flex;}

    .reservation-view-page .page-footer {flex-direction:column;}

    .reservation-view-page .workflow-actions .workflow-btn {
        width:100%;
    }
}

@media print {
    @page {size:A4;margin:12mm;}

    .reservation-view-page {
        max-width:none;
        padding:0;
    }

    .reservation-view-page .header-actions {
        display:none!important;
    }

    .reservation-view-page .layout {
        grid-template-columns:1.5fr .9fr;
        gap:12px;
    }

    .reservation-view-page .main-column,
    .reservation-view-page .side-column {
        gap:12px;
    }

    .reservation-view-page .card {
        padding:14px;
        box-shadow:none;
        break-inside:avoid;
    }

    .reservation-view-page .payment-table {min-width:0;}

    .reservation-view-page .workflow-form,
    .reservation-view-page .workflow-actions,
    .reservation-view-page .workflow-btn {
        display:none!important;
    }
}
</style>

<div class="reservation-view-page">

    <?php if ($staySuccessMessage !== ''): ?>
        <div class="workflow-alert success">
            <i class="fa-solid fa-circle-check"></i>
            <?php echo e($staySuccessMessage); ?>
        </div>
    <?php endif; ?>

    <?php if ($stayErrorMessage !== ''): ?>
        <div class="workflow-alert error">
            <i class="fa-solid fa-circle-exclamation"></i>
            <?php echo e($stayErrorMessage); ?>
        </div>
    <?php endif; ?>

    <header class="page-header">
        <div>
            <h1 class="page-title">Reservation Details</h1>

            <p class="page-subtitle">
                Review guest information, accommodation details and payment records.
            </p>

            <div class="booking-reference">
                <i class="fa-solid fa-hashtag"></i>
                HL-<?php echo (int)$booking['id']; ?>
            </div>
        </div>

        <div class="header-actions">

            <a href="list.php" class="btn btn-back">
                <i class="fa-solid fa-arrow-left"></i>
                Back to Reservations
            </a>

            <?php if ($status === 'confirmed'): ?>
                <a href="edit.php?id=<?php echo (int)$booking['id']; ?>" class="btn btn-primary">
                    <i class="fa-solid fa-pen-to-square"></i>
                    Edit Reservation
                </a>
            <?php endif; ?>

            <button type="button" onclick="window.print()" class="btn btn-print">
                <i class="fa-solid fa-print"></i>
                Print
            </button>

        </div>
    </header>

    <div class="layout">

        <main class="main-column">

            <!-- GUEST INFORMATION -->

            <section class="card">
                <div class="card-header">
                    <h2 class="card-title">
                        <span class="card-title-icon">
                            <i class="fa-solid fa-user"></i>
                        </span>
                        Guest Information
                    </h2>

                    <span class="card-subtitle">Customer profile</span>
                </div>

                <div class="info-grid">

                    <div>
                        <div class="info-label">Guest Name</div>
                        <div class="info-value">
                            <?php echo e($guestName ?: 'Not available'); ?>
                        </div>
                    </div>

                    <div>
                        <div class="info-label">Customer ID</div>
                        <div class="info-value">
                            #<?php echo (int)$booking['user_id']; ?>
                        </div>
                    </div>

                    <div>
                        <div class="info-label">Email Address</div>
                        <div class="info-value">
                            <?php echo e($guestEmail ?: 'Not available'); ?>
                        </div>
                    </div>

                    <div>
                        <div class="info-label">Reservation Reference</div>
                        <div class="info-value">
                            HL-<?php echo (int)$booking['id']; ?>
                        </div>
                    </div>

                </div>
            </section>

            <!-- ROOM AND STAY DETAILS -->

            <section class="card">
                <div class="card-header">
                    <h2 class="card-title">
                        <span class="card-title-icon">
                            <i class="fa-solid fa-bed"></i>
                        </span>
                        Room & Stay Details
                    </h2>

                    <span class="card-subtitle">Accommodation information</span>
                </div>

                <div class="room-box">
                    <div class="room-icon">
                        <i class="fa-solid fa-hotel"></i>
                    </div>

                    <div>
                        <div class="room-name"><?php echo e($roomName); ?></div>

                        <div class="room-location">
                            <i class="fa-solid fa-location-dot"></i>
                            <?php echo e($roomLocation); ?>
                            &nbsp;·&nbsp;
                            Room ID: <?php echo (int)$booking['room_id']; ?>
                        </div>
                    </div>
                </div>

                <div class="stay-heading">Stay Schedule</div>

                <div class="stay-grid">

                    <div class="stay-item">
                        <div class="stay-item-label">Check-in</div>
                        <div class="stay-item-value">
                            <?php echo e(formatDate($booking['booking_date'])); ?>
                        </div>
                    </div>

                    <div class="stay-item">
                        <div class="stay-item-label">Check-out</div>
                        <div class="stay-item-value">
                            <?php echo e(formatDate($booking['check_out'])); ?>
                        </div>
                    </div>

                    <div class="stay-item">
                        <div class="stay-item-label">Duration</div>
                        <div class="stay-item-value">
                            <?php echo (int)$numberOfNights; ?>
                            <?php echo $numberOfNights === 1 ? 'Night' : 'Nights'; ?>
                        </div>
                    </div>

                </div>

                <div class="additional-details">

                    <div>
                        <div class="info-label">Booking Time</div>
                        <div class="info-value">
                            <?php echo e($booking['booking_time'] ?: '—'); ?>
                        </div>
                    </div>

                    <div>
                        <div class="info-label">Room Price</div>
                        <div class="info-value">
                            <?php echo e(money($booking['room_price'])); ?>
                        </div>
                    </div>

                </div>
            </section>

            <!-- STAY MANAGEMENT -->

            <section class="card workflow-card">

                <div class="card-header">
                    <h2 class="card-title">
                        <span class="card-title-icon">
                            <i class="fa-solid fa-concierge-bell"></i>
                        </span>
                        Stay Management
                    </h2>

                    <span class="card-subtitle">Staff operations</span>
                </div>

                <?php if ($status !== 'confirmed'): ?>

                    <div class="workflow-notice">
                        Stay management is unavailable because this reservation is not confirmed.
                    </div>

                <?php else: ?>

                    <!-- CHECK-IN -->

                    <div class="workflow-section">

                        <div class="workflow-heading">
                            <strong>
                                <i class="fa-solid fa-door-open"></i>
                                &nbsp; Guest Check-in
                            </strong>

                            <span class="workflow-status <?php echo e($checkinStatus); ?>">
                                <?php echo e(str_replace('_', ' ', $checkinStatus)); ?>
                            </span>
                        </div>

                        <?php if (!empty($workflow['checkin_requested_at'])): ?>
                            <div class="workflow-meta">
                                Requested:
                                <strong>
                                    <?php echo e(formatDate($workflow['checkin_requested_at'], 'd M Y, h:i A')); ?>
                                </strong>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($workflow['expected_arrival_time'])): ?>
                            <div class="workflow-meta">
                                Expected arrival:
                                <strong>
                                    <?php echo e(date('h:i A', strtotime($workflow['expected_arrival_time']))); ?>
                                </strong>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($workflow['guest_count'])): ?>
                            <div class="workflow-meta">
                                Guest count:
                                <strong><?php echo (int)$workflow['guest_count']; ?></strong>
                            </div>
                        <?php endif; ?>

                        <?php if ($checkinStatus === 'requested' && $canManageCheckin): ?>

                            <form method="POST" action="stay_action.php" class="workflow-form">

                                <input type="hidden" name="order_id"
                                       value="<?php echo (int)$bookingId; ?>">

                                <input type="hidden" name="csrf_token"
                                       value="<?php echo e($_SESSION['csrf_token']); ?>">

                                <label>Staff notes</label>

                                <textarea name="staff_notes"
                                          maxlength="2000"
                                          placeholder="Add check-in verification notes"></textarea>

                                <div class="workflow-actions">

                                    <button type="submit"
                                            name="action"
                                            value="approve_checkin"
                                            class="workflow-btn success">

                                        <i class="fa-solid fa-check"></i>
                                        Approve Check-in
                                    </button>

                                    <button type="submit"
                                            name="action"
                                            value="reject_checkin"
                                            class="workflow-btn danger"
                                            onclick="return confirm('Reject this check-in request? A reason is required.');">

                                        <i class="fa-solid fa-xmark"></i>
                                        Reject Request
                                    </button>

                                </div>

                                <p class="workflow-meta">
                                    A reason in staff notes is required before rejecting.
                                </p>

                            </form>

                        <?php elseif ($checkinStatus === 'checked_in'): ?>

                            <div class="workflow-notice">
                                <i class="fa-solid fa-circle-check"></i>
                                Guest check-in has been completed.
                                <br>
                                Actual check-in:
                                <strong>
                                    <?php echo e(formatDate($actualCheckinAt, 'd M Y, h:i A')); ?>
                                </strong>
                            </div>

                        <?php elseif ($checkinStatus === 'requested'): ?>

                            <div class="workflow-notice">
                                Check-in request is awaiting staff approval.
                                Your role does not have check-in management permission.
                            </div>

                        <?php elseif ($checkinStatus === 'rejected'): ?>

                            <div class="workflow-notice">
                                The check-in request was rejected. The customer may submit another request.
                            </div>

                        <?php else: ?>

                            <div class="workflow-notice">
                                No check-in request has been submitted by the customer yet.
                            </div>

                        <?php endif; ?>

                    </div>

                    <!-- PAYMENT VERIFICATION -->

                    <div class="workflow-section">

                        <div class="workflow-heading">
                            <strong>
                                <i class="fa-solid fa-money-check-dollar"></i>
                                &nbsp; Payment Verification
                            </strong>

                            <span class="workflow-status <?php echo $paymentVerified ? 'verified' : 'not_requested'; ?>">
                                <?php echo $paymentVerified ? 'Verified' : 'Not Verified'; ?>
                            </span>
                        </div>

                        <div class="workflow-meta">
                            Successfully paid:
                            <strong><?php echo e(money($paymentTotal)); ?></strong>
                        </div>

                        <div class="workflow-meta">
                            Booking amount:
                            <strong><?php echo e(money($bookingAmount)); ?></strong>
                        </div>

                        <?php if (!empty($workflow['payment_verified_at'])): ?>
                            <div class="workflow-meta">
                                Verified on:
                                <strong>
                                    <?php echo e(formatDate($workflow['payment_verified_at'], 'd M Y, h:i A')); ?>
                                </strong>
                            </div>
                        <?php endif; ?>

                        <?php if ($paymentVerified): ?>

                            <div class="workflow-notice" style="margin-top:10px;">
                                <i class="fa-solid fa-circle-check"></i>
                                Payment verification has been recorded.
                            </div>

                        <?php elseif ($checkinStatus === 'checked_in' && $canVerifyPayment): ?>

                            <form method="POST" action="stay_action.php" class="workflow-form">

                                <input type="hidden" name="order_id"
                                       value="<?php echo (int)$bookingId; ?>">

                                <input type="hidden" name="csrf_token"
                                       value="<?php echo e($_SESSION['csrf_token']); ?>">

                                <input type="hidden" name="action"
                                       value="verify_payment">

                                <label>Verification notes (optional)</label>

                                <textarea name="staff_notes"
                                          maxlength="2000"
                                          placeholder="Reference number or verification notes"></textarea>

                                <button type="submit" class="workflow-btn success">
                                    <i class="fa-solid fa-shield-halved"></i>
                                    Confirm Payment Verification
                                </button>

                            </form>

                            <div class="workflow-warning">
                                Only verify after independently confirming the payment through your payment records or Razorpay dashboard.
                                Restaurant room charges are shown separately and must be collected during hotel checkout.
                                This verification action does not collect money.
                            </div>

                        <?php else: ?>

                            <div class="workflow-notice">
                                Payment verification is available after check-in and requires the appropriate staff permission.
                            </div>

                        <?php endif; ?>

                    </div>

                    <!-- HOUSEKEEPING CLEARANCE -->

                    <div class="workflow-section">

                        <div class="workflow-heading">
                            <strong>
                                <i class="fa-solid fa-broom"></i>
                                &nbsp; Housekeeping Clearance
                            </strong>

                            <span class="workflow-status <?php echo $roomCleared ? 'cleared' : 'not_requested'; ?>">
                                <?php echo $roomCleared ? 'Cleared' : 'Not Cleared'; ?>
                            </span>
                        </div>

                        <?php if (!empty($workflow['room_cleared_at'])): ?>
                            <div class="workflow-meta">
                                Clearance recorded:
                                <strong>
                                    <?php echo e(formatDate($workflow['room_cleared_at'], 'd M Y, h:i A')); ?>
                                </strong>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($workflow['room_clearance_notes'])): ?>
                            <div class="workflow-meta">
                                Notes:
                                <strong><?php echo e($workflow['room_clearance_notes']); ?></strong>
                            </div>
                        <?php endif; ?>

                        <?php if ($roomCleared): ?>

                            <div class="workflow-notice" style="margin-top:10px;">
                                <i class="fa-solid fa-circle-check"></i>
                                Housekeeping has confirmed room clearance.
                            </div>

                        <?php elseif ($checkinStatus === 'checked_in' && !$actualCheckoutAt && $canClearRoom): ?>

                            <form method="POST" action="stay_action.php" class="workflow-form">

                                <input type="hidden" name="order_id"
                                       value="<?php echo (int)$bookingId; ?>">

                                <input type="hidden" name="csrf_token"
                                       value="<?php echo e($_SESSION['csrf_token']); ?>">

                                <input type="hidden" name="action"
                                       value="clear_room">

                                <label>Housekeeping notes (optional)</label>

                                <textarea name="staff_notes"
                                          maxlength="2000"
                                          placeholder="Room inspection and clearance notes"></textarea>

                                <button type="submit" class="workflow-btn success">
                                    <i class="fa-solid fa-check"></i>
                                    Confirm Room Clearance
                                </button>

                            </form>

                        <?php else: ?>

                            <div class="workflow-notice">
                                Room clearance is awaiting housekeeping confirmation or is not currently available.
                            </div>

                        <?php endif; ?>

                    </div>

                    <!-- CHECKOUT -->

                    <div class="workflow-section">

                        <div class="workflow-heading">
                            <strong>
                                <i class="fa-solid fa-right-from-bracket"></i>
                                &nbsp; Guest Checkout
                            </strong>

                            <span class="workflow-status <?php echo e($checkoutStatus); ?>">
                                <?php echo e(str_replace('_', ' ', $checkoutStatus)); ?>
                            </span>
                        </div>

                        <?php if (!empty($workflow['checkout_requested_at'])): ?>
                            <div class="workflow-meta">
                                Checkout requested:
                                <strong>
                                    <?php echo e(formatDate($workflow['checkout_requested_at'], 'd M Y, h:i A')); ?>
                                </strong>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($workflow['checkout_request_notes'])): ?>
                            <div class="workflow-meta">
                                Customer notes:
                                <strong><?php echo e($workflow['checkout_request_notes']); ?></strong>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($actualCheckoutAt)): ?>

                            <div class="workflow-notice">
                                <i class="fa-solid fa-circle-check"></i>
                                Checkout completed.
                                <br>
                                Actual checkout:
                                <strong>
                                    <?php echo e(formatDate($actualCheckoutAt, 'd M Y, h:i A')); ?>
                                </strong>
                            </div>

                        <?php elseif ($checkinStatus !== 'checked_in'): ?>

                            <div class="workflow-notice">
                                Guest check-in must be completed before checkout.
                            </div>

                        <?php elseif ($checkoutStatus === 'requested'): ?>

                            <!-- CHECKOUT FINANCIAL BREAKDOWN -->

                            <div class="workflow-form">

                                <div style="font-size:12px;font-weight:750;color:#263247;margin-bottom:13px;">
                                    <i class="fa-solid fa-file-invoice-dollar"></i>
                                    Checkout Financial Breakdown
                                </div>

                                <div class="amount-row">
                                    <span class="amount-row-label">
                                        Hotel Booking Outstanding
                                    </span>

                                    <strong class="amount-row-value">
                                        <?php echo e(money($hotelOutstanding)); ?>
                                    </strong>
                                </div>

                                <div class="amount-row">
                                    <span class="amount-row-label">
                                        Restaurant Room Charges
                                    </span>

                                    <strong class="amount-row-value warning">
                                        <?php echo e(money($roomChargeTotal)); ?>
                                    </strong>
                                </div>

                                <div class="amount-row total">
                                    <span class="amount-row-label">
                                        Total Checkout Payable
                                    </span>

                                    <strong class="amount-row-value">
                                        <?php echo e(money($checkoutPayable)); ?>
                                    </strong>
                                </div>

                                <div class="workflow-warning">
                                    Restaurant room charges are included in the checkout amount.
                                    They will be marked as paid only after successful checkout payment recording.
                                </div>

                            </div>

                            <!-- COLLECT CHECKOUT PAYMENT -->

                            <?php if ($canCollectCheckoutPayment && !$roomChargeQueryError && $checkoutPayable > 0.01): ?>

                                <form
                                    method="POST"
                                    action="stay_action.php"
                                    class="workflow-form"
                                    onsubmit="return confirm('Confirm that you have actually received the full checkout payment of <?php echo e(money($checkoutPayable)); ?>?');"
                                >

                                    <input type="hidden" name="order_id"
                                           value="<?php echo (int)$bookingId; ?>">

                                    <input type="hidden" name="csrf_token"
                                           value="<?php echo e($_SESSION['csrf_token']); ?>">

                                    <input type="hidden" name="action"
                                           value="collect_checkout_payment">

                                    <div style="font-size:12px;font-weight:750;color:#263247;margin-bottom:13px;">
                                        <i class="fa-solid fa-cash-register"></i>
                                        Collect Checkout Payment
                                    </div>

                                    <label>Checkout Payment Amount</label>

                                    <input
                                        type="number"
                                        name="payment_amount"
                                        value="<?php echo e(number_format($checkoutPayable, 2, '.', '')); ?>"
                                        min="0.01"
                                        step="0.01"
                                        required
                                    >

                                    <label>Payment Method</label>

                                    <select name="payment_method" required>
                                        <option value="">Select payment method</option>
                                        <option value="cash">Cash</option>
                                        <option value="upi">UPI</option>
                                        <option value="card">Card</option>
                                        <option value="other">Other</option>
                                    </select>

                                    <label>Payment Collection Notes (optional)</label>

                                    <textarea
                                        name="staff_notes"
                                        maxlength="2000"
                                        placeholder="Transaction reference or checkout payment notes"
                                    ></textarea>

                                    <button type="submit" class="workflow-btn success">
                                        <i class="fa-solid fa-money-bill-transfer"></i>
                                        Collect Checkout Payment
                                    </button>

                                    <p class="workflow-meta">
                                        The complete outstanding amount must be collected.
                                        Partial checkout collection is not supported by this workflow.
                                    </p>

                                </form>

                            <?php elseif ($roomChargeQueryError): ?>

                                <div class="workflow-warning">
                                    Restaurant Room Charge information could not be loaded.
                                    Payment collection is disabled to prevent an incorrect checkout amount.
                                    Please reload the page or check the database query.
                                </div>

                            <?php elseif ($checkoutPayable <= 0.01): ?>

                                <div class="workflow-notice">
                                    <i class="fa-solid fa-circle-check"></i>
                                    No outstanding checkout payment is currently due.
                                </div>

                            <?php else: ?>

                                <div class="workflow-notice">
                                    Your staff role does not have permission to collect checkout payments.
                                </div>

                            <?php endif; ?>

                            <!-- CHECKOUT COMPLETION -->

                            <?php if ($canManageCheckout): ?>

                                <form method="POST" action="stay_action.php" class="workflow-form">

                                    <input type="hidden" name="order_id"
                                           value="<?php echo (int)$bookingId; ?>">

                                    <input type="hidden" name="csrf_token"
                                           value="<?php echo e($_SESSION['csrf_token']); ?>">

                                    <label>Checkout Staff Notes (optional)</label>

                                    <textarea
                                        name="staff_notes"
                                        maxlength="2000"
                                        placeholder="Checkout inspection notes"
                                    ></textarea>

                                    <div class="workflow-actions">

                                        <button
                                            type="submit"
                                            name="action"
                                            value="complete_checkout"
                                            class="workflow-btn success"
                                            <?php echo (
                                                !$paymentVerified ||
                                                !$roomCleared ||
                                                $checkoutPayable > 0.01 ||
                                                $roomChargeQueryError
                                            ) ? 'disabled title="Payment verification, full payment collection and room clearance are required"' : ''; ?>
                                        >
                                            <i class="fa-solid fa-check-double"></i>
                                            Complete Checkout
                                        </button>

                                        <button
                                            type="submit"
                                            name="action"
                                            value="reject_checkout"
                                            class="workflow-btn danger"
                                            onclick="return confirm('Reject this checkout request? A reason is required.');"
                                        >
                                            <i class="fa-solid fa-xmark"></i>
                                            Reject Checkout
                                        </button>

                                    </div>

                                    <?php if (
                                        !$paymentVerified ||
                                        !$roomCleared ||
                                        $checkoutPayable > 0.01 ||
                                        $roomChargeQueryError
                                    ): ?>

                                        <div class="workflow-warning">

                                            Checkout completion requires:

                                            <?php if (!$paymentVerified): ?>
                                                <br>• Payment verification.
                                            <?php endif; ?>

                                            <?php if (!$roomCleared): ?>
                                                <br>• Housekeeping clearance.
                                            <?php endif; ?>

                                            <?php if ($checkoutPayable > 0.01): ?>
                                                <br>• Full checkout payment collection.
                                                <br>• Outstanding:
                                                <?php echo e(money($checkoutPayable)); ?>
                                            <?php endif; ?>

                                            <?php if ($roomChargeQueryError): ?>
                                                <br>• Successful Room Charge verification.
                                            <?php endif; ?>

                                        </div>

                                    <?php endif; ?>

                                    <p class="workflow-meta">
                                        A reason in staff notes is required before rejecting.
                                    </p>

                                </form>

                            <?php endif; ?>

                        <?php elseif ($checkoutStatus === 'rejected'): ?>

                            <div class="workflow-notice">
                                Checkout request has been rejected.
                                The customer may submit another request.
                            </div>

                        <?php else: ?>

                            <div class="workflow-notice">
                                No checkout request has been submitted yet.
                            </div>

                        <?php endif; ?>

                    </div>

                    <!-- MANAGEMENT OVERRIDE -->

                    <?php if (
                        $canOverrideCheckout &&
                        $checkinStatus === 'checked_in' &&
                        !$actualCheckoutAt &&
                        in_array($checkoutStatus, ['requested', 'rejected'], true)
                    ): ?>

                        <div class="workflow-section">

                            <div class="workflow-heading">
                                <strong>
                                    <i class="fa-solid fa-shield-halved"></i>
                                    &nbsp; Management Override
                                </strong>

                                <span class="workflow-status rejected">
                                    Restricted
                                </span>
                            </div>

                            <div class="workflow-warning">
                                This action bypasses normal checkout workflow approvals only.
                                It does not bypass outstanding payment collection or restaurant Room Charge settlement.
                                Use it only with proper authorization and a documented reason.
                            </div>

                            <form method="POST" action="stay_action.php" class="workflow-form">

                                <input type="hidden" name="order_id"
                                       value="<?php echo (int)$bookingId; ?>">

                                <input type="hidden" name="csrf_token"
                                       value="<?php echo e($_SESSION['csrf_token']); ?>">

                                <input type="hidden" name="action"
                                       value="override_checkout">

                                <label>Mandatory override reason</label>

                                <textarea
                                    name="override_reason"
                                    required
                                    maxlength="2000"
                                    placeholder="Explain why normal checkout requirements are being overridden"
                                ></textarea>

                                <label>Additional management notes</label>

                                <textarea
                                    name="staff_notes"
                                    maxlength="2000"
                                    placeholder="Additional notes (optional)"
                                ></textarea>

                                <button
                                    type="submit"
                                    class="workflow-btn danger"
                                    onclick="return confirm('This will complete checkout using a management override. Continue only if authorized.');"
                                >
                                    <i class="fa-solid fa-shield-halved"></i>
                                    Authorize Checkout Override
                                </button>

                            </form>

                        </div>

                    <?php endif; ?>

                    <?php if ($checkoutOverride): ?>

                        <div class="workflow-warning">
                            <strong>Management override recorded.</strong>

                            <br>
                            Reason:
                            <?php echo e($workflow['checkout_override_reason'] ?? 'Not available'); ?>

                            <?php if (!empty($workflow['checkout_override_at'])): ?>
                                <br>
                                Date:
                                <?php echo e(formatDate($workflow['checkout_override_at'], 'd M Y, h:i A')); ?>
                            <?php endif; ?>
                        </div>

                    <?php endif; ?>

                <?php endif; ?>

            </section>

            <!-- RESTAURANT ROOM CHARGES -->

            <section class="card">

                <div class="card-header">

                    <h2 class="card-title">
                        <span class="card-title-icon">
                            <i class="fa-solid fa-utensils"></i>
                        </span>
                        Restaurant Room Charges
                    </h2>

                    <span class="payment-count">
                        <?php echo count($roomCharges); ?> Pending
                    </span>

                </div>

                <div class="workflow-notice" style="margin-bottom:16px;">
                    Restaurant bills charged to this guest's room are collected during hotel checkout.
                    These amounts are not treated as payments received by the restaurant yet.
                </div>

                <?php if ($roomChargeQueryError): ?>

                    <div class="workflow-alert error">
                        Unable to load restaurant Room Charges. Financial totals may be incomplete.
                        Please check the database query before processing checkout.
                    </div>

                <?php elseif (!empty($roomCharges)): ?>

                    <div class="table-wrap">

                        <table class="payment-table">

                            <thead>
                                <tr>
                                    <th>Restaurant Order</th>
                                    <th>Customer</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                    <th>Date</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach ($roomCharges as $charge): ?>

                                    <tr>

                                        <td>
                                            <span class="payment-id">
                                                <?php
                                                echo e(
                                                    $charge['order_number']
                                                    ?: ('Order #' . (int)$charge['restaurant_order_id'])
                                                );
                                                ?>
                                            </span>
                                        </td>

                                        <td>
                                            <?php echo e($charge['customer_name'] ?: $guestName); ?>
                                        </td>

                                        <td>
                                            <span class="payment-amount">
                                                <?php echo e(money($charge['amount'])); ?>
                                            </span>
                                        </td>

                                        <td>
                                            <span class="payment-badge pending">
                                                Pending at checkout
                                            </span>
                                        </td>

                                        <td>
                                            <?php echo e(formatDate($charge['created_at'], 'd M Y, h:i A')); ?>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                    <div class="financial-list">

                        <div class="amount-row">

                            <span class="amount-row-label">
                                Total pending restaurant room charges
                            </span>

                            <strong class="amount-row-value warning">
                                <?php echo e(money($roomChargeTotal)); ?>
                            </strong>

                        </div>

                    </div>

                <?php else: ?>

                    <div class="empty-state">

                        <div class="empty-icon">
                            <i class="fa-solid fa-utensils"></i>
                        </div>

                        <h3>No Pending Restaurant Room Charges</h3>

                        <p>
                            There are currently no unpaid restaurant room-charge transactions linked to this booking.
                        </p>

                    </div>

                <?php endif; ?>

            </section>

            <!-- HOTEL PAYMENT HISTORY -->

            <section class="card">

                <div class="card-header">

                    <h2 class="card-title">
                        <span class="card-title-icon">
                            <i class="fa-solid fa-credit-card"></i>
                        </span>
                        Hotel Payment History
                    </h2>

                    <span class="payment-count">
                        <?php echo number_format($paymentCount); ?> Records
                    </span>

                </div>

                <?php if (!empty($payments)): ?>

                    <div class="table-wrap">

                        <table class="payment-table">

                            <thead>
                                <tr>
                                    <th>Payment ID</th>
                                    <th>Payment Method</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                    <th>Transaction Date</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach ($payments as $payment): ?>

                                    <?php
                                    $paymentStatus = strtolower(trim((string)($payment['payment_status'] ?? '')));
                                    $paymentClass = getPaymentStatusClass($paymentStatus);
                                    ?>

                                    <tr>

                                        <td>
                                            <span class="payment-id">
                                                #<?php echo (int)$payment['id']; ?>
                                            </span>
                                        </td>

                                        <td>
                                            <?php echo e($payment['payment_method'] ?: '—'); ?>
                                        </td>

                                        <td>
                                            <span class="payment-amount">
                                                <?php echo e(money($payment['amount'])); ?>
                                            </span>
                                        </td>

                                        <td>
                                            <span class="payment-badge <?php echo e($paymentClass); ?>">
                                                <?php echo e($paymentStatus ?: 'Unknown'); ?>
                                            </span>
                                        </td>

                                        <td>
                                            <?php echo e(formatDate($payment['created_at'], 'd M Y, h:i A')); ?>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php else: ?>

                    <div class="empty-state">

                        <div class="empty-icon">
                            <i class="fa-solid fa-receipt"></i>
                        </div>

                        <h3>No Hotel Payment Records</h3>

                        <p>
                            No hotel payment transactions are available for this reservation.
                        </p>

                    </div>

                <?php endif; ?>

            </section>

            <!-- STAY ACTIVITY HISTORY -->

            <section class="card">

                <div class="card-header">

                    <h2 class="card-title">
                        <span class="card-title-icon">
                            <i class="fa-solid fa-clock-rotate-left"></i>
                        </span>
                        Stay Activity History
                    </h2>

                    <span class="card-subtitle">
                        Latest 30 activities
                    </span>

                </div>

                <?php if (!empty($stayLogs)): ?>

                    <?php foreach ($stayLogs as $log): ?>

                        <?php
                        $actionLabel = ucwords(
                            str_replace('_', ' ', (string)$log['action'])
                        );

                        $logStatusClass = in_array(
                            $log['new_status'],
                            ['completed', 'checked_in', 'verified', 'cleared', 'paid'],
                            true
                        ) ? 'completed' : (
                            $log['new_status'] === 'rejected'
                                ? 'rejected'
                                : 'requested'
                        );
                        ?>

                        <div class="workflow-log">

                            <div class="workflow-log-title">

                                <?php echo e($actionLabel); ?>

                                <span class="workflow-status <?php echo e($logStatusClass); ?>">
                                    <?php echo e($log['actor_role'] ?: $log['actor_type']); ?>
                                </span>

                            </div>

                            <?php if (!empty($log['description'])): ?>

                                <div class="workflow-log-description">
                                    <?php echo nl2br(e($log['description'])); ?>
                                </div>

                            <?php endif; ?>

                            <div class="workflow-log-time">

                                <?php echo e(formatDate($log['created_at'], 'd M Y, h:i A')); ?>

                                <?php if (!empty($log['old_status']) || !empty($log['new_status'])): ?>

                                    &nbsp;·&nbsp;

                                    <?php echo e($log['old_status'] ?: '—'); ?>

                                    →
                                    <?php echo e($log['new_status'] ?: '—'); ?>

                                <?php endif; ?>

                            </div>

                        </div>

                    <?php endforeach; ?>

                <?php else: ?>

                    <div class="empty-state">

                        <div class="empty-icon">
                            <i class="fa-solid fa-clock-rotate-left"></i>
                        </div>

                        <h3>No Stay Activity Yet</h3>

                        <p>
                            Customer and staff workflow activities will appear here.
                        </p>

                    </div>

                <?php endif; ?>

            </section>

        </main>

        <!-- RIGHT SIDEBAR -->

        <aside class="side-column">

            <!-- RESERVATION STATUS -->

            <section class="card">

                <div class="card-header">
                    <h2 class="card-title">
                        <span class="card-title-icon">
                            <i class="fa-solid fa-clipboard-check"></i>
                        </span>
                        Reservation Status
                    </h2>
                </div>

                <div class="status-card-content">

                    <div class="status-icon <?php echo e($statusClass); ?>">

                        <?php if ($status === 'confirmed'): ?>

                            <i class="fa-solid fa-check"></i>

                        <?php elseif ($status === 'cancelled'): ?>

                            <i class="fa-solid fa-xmark"></i>

                        <?php elseif ($status === 'pending'): ?>

                            <i class="fa-solid fa-clock"></i>

                        <?php else: ?>

                            <i class="fa-solid fa-circle-info"></i>

                        <?php endif; ?>

                    </div>

                    <div>

                        <div class="status-label">Current Status</div>

                        <span class="status-badge <?php echo e($statusClass); ?>">
                            <?php echo e($status); ?>
                        </span>

                    </div>

                </div>

                <div class="status-meta">

                    <div>
                        <div class="info-label">Reservation Created</div>

                        <div class="info-value">
                            <?php echo e(formatDate($booking['created_at'], 'd M Y, h:i A')); ?>
                        </div>
                    </div>

                    <?php if (!empty($booking['cancelled_at'])): ?>

                        <div>
                            <div class="info-label">Cancellation Date</div>

                            <div class="info-value">
                                <?php echo e(formatDate($booking['cancelled_at'], 'd M Y, h:i A')); ?>
                            </div>
                        </div>

                    <?php endif; ?>

                </div>

            </section>

            <!-- FINANCIAL SUMMARY -->

            <section class="card">

                <div class="card-header">
                    <h2 class="card-title">
                        <span class="card-title-icon">
                            <i class="fa-solid fa-wallet"></i>
                        </span>
                        Financial Summary
                    </h2>
                </div>

                <div class="amount-card">

                    <div class="amount-card-label">
                        <i class="fa-solid fa-indian-rupee-sign"></i>
                        Remaining Checkout Payable
                    </div>

                    <div class="amount-card-value">
                        <?php echo e(money($checkoutPayable)); ?>
                    </div>

                    <div class="amount-card-caption">
                        Hotel outstanding + pending restaurant room charges
                    </div>

                </div>

                <div class="financial-list">

                    <div class="amount-row">
                        <span class="amount-row-label">Booking Amount</span>

                        <strong class="amount-row-value">
                            <?php echo e(money($bookingAmount)); ?>
                        </strong>
                    </div>

                    <div class="amount-row">
                        <span class="amount-row-label">Hotel Payments Received</span>

                        <strong class="amount-row-value positive">
                            <?php echo e(money($paymentTotal)); ?>
                        </strong>
                    </div>

                    <div class="amount-row">
                        <span class="amount-row-label">Hotel Outstanding</span>

                        <strong class="amount-row-value warning">
                            <?php echo e(money($hotelOutstanding)); ?>
                        </strong>
                    </div>

                    <div class="amount-row">
                        <span class="amount-row-label">Restaurant Room Charges</span>

                        <strong class="amount-row-value warning">
                            <?php echo e(money($roomChargeTotal)); ?>
                        </strong>
                    </div>

                    <div class="amount-row">
                        <span class="amount-row-label">Refund Amount</span>

                        <strong class="amount-row-value refund">
                            <?php echo e(money($refundAmount)); ?>
                        </strong>
                    </div>

                    <div class="amount-row">
                        <span class="amount-row-label">Payment Method</span>

                        <strong class="amount-row-value">
                            <?php echo e($booking['payment_method'] ?: '—'); ?>
                        </strong>
                    </div>

                    <div class="amount-row total">
                        <span class="amount-row-label">Checkout Payable</span>

                        <strong class="amount-row-value">
                            <?php echo e(money($checkoutPayable)); ?>
                        </strong>
                    </div>

                </div>

                <div class="workflow-warning">
                    This is a calculated outstanding amount. It does not mean payment has been collected.
                    Restaurant room charges remain pending until hotel checkout payment is successfully recorded.
                </div>

            </section>

            <!-- CANCELLATION INFORMATION -->

            <?php if ($status === 'cancelled'): ?>

                <section class="card">

                    <div class="cancel-box">

                        <div class="cancel-box-heading">
                            <i class="fa-solid fa-circle-exclamation"></i>
                            Reservation Cancelled
                        </div>

                        <p>
                            This reservation has been cancelled. The payment and refund amounts shown here
                            reflect the records currently stored in the system. Cancellation does not itself
                            confirm that a refund has been processed.
                        </p>

                    </div>

                </section>

            <?php endif; ?>

        </aside>

    </div>

    <footer class="page-footer">

        <span>HotelLux Administration</span>

        <span>
            Reservation Reference: HL-<?php echo (int)$booking['id']; ?>
        </span>

    </footer>

</div>