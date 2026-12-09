<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HOTEL LUX - STAY WORKFLOW ACTION HANDLER
|--------------------------------------------------------------------------
| File: admin/modules/bookings/stay_action.php
|
| Actions:
| - Check-in approval / rejection
| - Payment verification
| - Actual checkout payment collection
| - Housekeeping clearance
| - Checkout approval / rejection
| - Checkout completion
| - Authorized checkout override
|
| ROOM CHARGE RULE:
| Restaurant Room Charges are unpaid folio entries.
| They become paid ONLY after the full hotel checkout balance
| is successfully recorded in the payments table.
|--------------------------------------------------------------------------
*/

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/db.php';

date_default_timezone_set('Asia/Kolkata');

/* =========================================================
   HELPERS
========================================================= */

function stayActionRedirect(
    int $orderId,
    string $status,
    string $message
): void {
    header(
        'Location: view.php?id=' . $orderId .
        '&stay_' . $status . '=' . urlencode($message)
    );
    exit();
}

function stayActionLog(
    mysqli $conn,
    int $orderId,
    int $staffId,
    string $role,
    string $action,
    ?string $oldStatus,
    ?string $newStatus,
    string $description
): void {
    $stmt = $conn->prepare("
        INSERT INTO booking_stay_logs (
            order_id,
            actor_type,
            actor_user_id,
            actor_staff_id,
            actor_role,
            action,
            old_status,
            new_status,
            description,
            created_at
        ) VALUES (
            ?, 'staff', NULL, ?, ?, ?, ?, ?, ?, NOW()
        )
    ");

    if (!$stmt) {
        throw new Exception('Unable to prepare activity log.');
    }

    $stmt->bind_param(
        "iisssss",
        $orderId,
        $staffId,
        $role,
        $action,
        $oldStatus,
        $newStatus,
        $description
    );

    if (!$stmt->execute()) {
        $stmt->close();
        throw new Exception('Unable to save activity log.');
    }

    $stmt->close();
}

function stayActionText($value, int $maxLength = 2000): string
{
    $value = trim((string)($value ?? ''));

    if (mb_strlen($value, 'UTF-8') > $maxLength) {
        throw new Exception(
            'Text cannot exceed ' . $maxLength . ' characters.'
        );
    }

    return $value;
}

/**
 * Sum pending restaurant Room Charges for a booking.
 */
function stayGetRoomChargeBalance(
    mysqli $conn,
    int $bookingId
): float {
    $stmt = $conn->prepare("
        SELECT COALESCE(SUM(rp.amount), 0) AS balance
        FROM restaurant_payments rp
        INNER JOIN restaurant_orders ro
            ON ro.id = rp.restaurant_order_id
        WHERE ro.booking_id = ?
          AND ro.customer_type = 'HOTEL_GUEST'
          AND rp.payment_method = 'room_charge'
          AND rp.payment_status = 'pending'
    ");

    if (!$stmt) {
        throw new Exception('Unable to calculate Room Charges.');
    }

    $stmt->bind_param("i", $bookingId);

    if (!$stmt->execute()) {
        $stmt->close();
        throw new Exception('Unable to read Room Charges.');
    }

    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return round((float)($row['balance'] ?? 0), 2);
}

/**
 * Count pending Room Charge entries.
 */
function stayGetPendingRoomChargeCount(
    mysqli $conn,
    int $bookingId
): int {
    $stmt = $conn->prepare("
        SELECT COUNT(*) AS total
        FROM restaurant_payments rp
        INNER JOIN restaurant_orders ro
            ON ro.id = rp.restaurant_order_id
        WHERE ro.booking_id = ?
          AND ro.customer_type = 'HOTEL_GUEST'
          AND rp.payment_method = 'room_charge'
          AND rp.payment_status = 'pending'
    ");

    if (!$stmt) {
        throw new Exception('Unable to check Room Charges.');
    }

    $stmt->bind_param("i", $bookingId);

    if (!$stmt->execute()) {
        $stmt->close();
        throw new Exception('Unable to check pending Room Charges.');
    }

    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return (int)($row['total'] ?? 0);
}

/**
 * Total successfully paid hotel booking payments.
 */
function stayGetHotelPaidTotal(
    mysqli $conn,
    int $bookingId
): float {
    $stmt = $conn->prepare("
        SELECT COALESCE(SUM(amount), 0) AS total_paid
        FROM payments
        WHERE order_id = ?
          AND payment_status = 'paid'
    ");

    if (!$stmt) {
        throw new Exception('Unable to calculate hotel payments.');
    }

    $stmt->bind_param("i", $bookingId);

    if (!$stmt->execute()) {
        $stmt->close();
        throw new Exception('Unable to read hotel payments.');
    }

    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return round((float)($row['total_paid'] ?? 0), 2);
}

/**
 * Recalculate restaurant order payment status after Room Charge settlement.
 */
function stayRefreshRestaurantOrderPaymentStatus(
    mysqli $conn,
    int $restaurantOrderId
): void {
    $stmt = $conn->prepare("
        SELECT
            ro.total_amount,
            COALESCE(
                SUM(
                    CASE
                        WHEN rp.payment_status = 'paid'
                        THEN rp.amount
                        ELSE 0
                    END
                ),
                0
            ) AS paid_total
        FROM restaurant_orders ro
        LEFT JOIN restaurant_payments rp
            ON rp.restaurant_order_id = ro.id
        WHERE ro.id = ?
        GROUP BY ro.id, ro.total_amount
        LIMIT 1
    ");

    if (!$stmt) {
        throw new Exception('Unable to refresh restaurant order.');
    }

    $stmt->bind_param("i", $restaurantOrderId);

    if (!$stmt->execute()) {
        $stmt->close();
        throw new Exception('Unable to calculate restaurant payment status.');
    }

    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        return;
    }

    $total = round((float)$row['total_amount'], 2);
    $paid = round((float)$row['paid_total'], 2);

    if ($paid >= $total) {
        $status = 'paid';
    } elseif ($paid > 0) {
        $status = 'partially_paid';
    } else {
        $status = 'unpaid';
    }

    $update = $conn->prepare("
        UPDATE restaurant_orders
        SET payment_status = ?, updated_at = NOW()
        WHERE id = ?
    ");

    if (!$update) {
        throw new Exception('Unable to update restaurant order status.');
    }

    $update->bind_param("si", $status, $restaurantOrderId);

    if (!$update->execute()) {
        $update->close();
        throw new Exception('Restaurant order status update failed.');
    }

    $update->close();
}

/**
 * Collect the full outstanding hotel checkout balance.
 *
 * Booking amount + pending Room Charges - already paid hotel payments.
 *
 * Room Charges are settled only after the hotel payment insert succeeds.
 */
function stayCollectCheckoutPayment(
    mysqli $conn,
    int $bookingId,
    int $userId,
    int $staffId,
    string $paymentMethod,
    string $notes
): float {

    $allowedMethods = ['cash', 'upi', 'card', 'other'];

    if (!in_array($paymentMethod, $allowedMethods, true)) {
        throw new Exception('Invalid checkout payment method.');
    }

    /*
     * Lock pending Room Charge rows to prevent simultaneous settlement.
     */
    $chargeStmt = $conn->prepare("
        SELECT
            rp.id,
            rp.restaurant_order_id,
            rp.amount
        FROM restaurant_payments rp
        INNER JOIN restaurant_orders ro
            ON ro.id = rp.restaurant_order_id
        WHERE ro.booking_id = ?
          AND ro.customer_type = 'HOTEL_GUEST'
          AND rp.payment_method = 'room_charge'
          AND rp.payment_status = 'pending'
        FOR UPDATE
    ");

    if (!$chargeStmt) {
        throw new Exception('Unable to lock Room Charges.');
    }

    $chargeStmt->bind_param("i", $bookingId);

    if (!$chargeStmt->execute()) {
        $chargeStmt->close();
        throw new Exception('Unable to load Room Charges.');
    }

    $chargeResult = $chargeStmt->get_result();

    $chargeIds = [];
    $restaurantOrderIds = [];
    $roomChargeTotal = 0.00;

    while ($charge = $chargeResult->fetch_assoc()) {
        $chargeIds[] = (int)$charge['id'];

        $restaurantOrderIds[] = (int)$charge['restaurant_order_id'];

        $roomChargeTotal += (float)$charge['amount'];
    }

    $chargeStmt->close();

    $roomChargeTotal = round($roomChargeTotal, 2);

    /*
     * Load the booking amount.
     */
    $bookingStmt = $conn->prepare("
        SELECT amount, user_id
        FROM orders
        WHERE id = ?
        LIMIT 1
        FOR UPDATE
    ");

    if (!$bookingStmt) {
        throw new Exception('Unable to load booking amount.');
    }

    $bookingStmt->bind_param("i", $bookingId);

    if (!$bookingStmt->execute()) {
        $bookingStmt->close();
        throw new Exception('Unable to read booking amount.');
    }

    $booking = $bookingStmt->get_result()->fetch_assoc();
    $bookingStmt->close();

    if (!$booking) {
        throw new Exception('Booking not found.');
    }

    $bookingAmount = round((float)$booking['amount'], 2);
    $userId = (int)$booking['user_id'];

    /*
     * Calculate already received hotel payments.
     */
    $paidTotal = stayGetHotelPaidTotal($conn, $bookingId);

    $totalBill = round($bookingAmount + $roomChargeTotal, 2);
    $balance = round($totalBill - $paidTotal, 2);

    if ($balance <= 0) {
        throw new Exception(
            'No outstanding checkout balance is available to collect.'
        );
    }

    /*
     * The payment must equal the complete outstanding balance.
     * This avoids settling Room Charges against a partial payment.
     */
    $submittedAmount = filter_var(
        $_POST['payment_amount'] ?? null,
        FILTER_VALIDATE_FLOAT
    );

    if ($submittedAmount === false || $submittedAmount <= 0) {
        throw new Exception('Enter a valid checkout payment amount.');
    }

    $submittedAmount = round((float)$submittedAmount, 2);

    if (abs($submittedAmount - $balance) > 0.01) {
        throw new Exception(
            'Please collect the exact outstanding balance of ₹' .
            number_format($balance, 2) . '.'
        );
    }

    /*
     * Record actual hotel payment.
     */
    $paymentStmt = $conn->prepare("
        INSERT INTO payments (
            order_id,
            user_id,
            amount,
            payment_method,
            payment_status,
            created_at
        ) VALUES (?, ?, ?, ?, 'paid', NOW())
    ");

    if (!$paymentStmt) {
        throw new Exception('Unable to prepare checkout payment.');
    }

    $paymentStmt->bind_param(
        "iids",
        $bookingId,
        $userId,
        $submittedAmount,
        $paymentMethod
    );

    if (!$paymentStmt->execute()) {
        $paymentStmt->close();
        throw new Exception('Checkout payment could not be recorded.');
    }

    $paymentId = (int)$paymentStmt->insert_id;
    $paymentStmt->close();

    if ($paymentId <= 0) {
        throw new Exception('Checkout payment record was not created.');
    }

    /*
     * Only after successful payment insert:
     * mark pending Room Charge rows as paid.
     */
    if (!empty($chargeIds)) {
        $updateCharge = $conn->prepare("
            UPDATE restaurant_payments
            SET payment_status = 'paid'
            WHERE id = ?
              AND payment_method = 'room_charge'
              AND payment_status = 'pending'
        ");

        if (!$updateCharge) {
            throw new Exception('Unable to prepare Room Charge settlement.');
        }

        foreach ($chargeIds as $chargeId) {
            $updateCharge->bind_param("i", $chargeId);

            if (!$updateCharge->execute()) {
                $updateCharge->close();
                throw new Exception('Room Charge settlement failed.');
            }
        }

        $updateCharge->close();

        /*
         * Update each affected restaurant order.
         */
        foreach (array_unique($restaurantOrderIds) as $restaurantOrderId) {
            stayRefreshRestaurantOrderPaymentStatus(
                $conn,
                (int)$restaurantOrderId
            );
        }
    }

    stayActionLog(
        $conn,
        $bookingId,
        $staffId,
        (string)($_SESSION['admin_role'] ?? ''),
        'checkout_payment_collected',
        'outstanding',
        'paid',
        'Checkout payment of ₹' .
        number_format($submittedAmount, 2) .
        ' collected using ' . strtoupper($paymentMethod) .
        '. Payment ID: ' . $paymentId .
        '. Room Charges settled: ₹' .
        number_format($roomChargeTotal, 2) .
        ($notes !== '' ? '. Notes: ' . $notes : '')
    );

    return $submittedAmount;
}

/* =========================================================
   REQUEST METHOD
========================================================= */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: list.php');
    exit();
}

/* =========================================================
   BOOKING ID
========================================================= */

$orderId = filter_var(
    $_POST['order_id'] ?? null,
    FILTER_VALIDATE_INT
);

if (!$orderId || $orderId <= 0) {
    header('Location: list.php?error=invalid_booking');
    exit();
}

$orderId = (int)$orderId;

/* =========================================================
   CSRF
========================================================= */

$submittedToken = $_POST['csrf_token'] ?? '';
$sessionToken = $_SESSION['csrf_token'] ?? '';

if (
    !is_string($submittedToken) ||
    !is_string($sessionToken) ||
    $submittedToken === '' ||
    $sessionToken === '' ||
    !hash_equals($sessionToken, $submittedToken)
) {
    stayActionRedirect($orderId, 'error', 'security');
}

/* =========================================================
   ACTION
========================================================= */

$action = trim((string)($_POST['action'] ?? ''));

$allowedActions = [
    'approve_checkin',
    'reject_checkin',
    'verify_payment',
    'collect_checkout_payment',
    'clear_room',
    'reject_checkout',
    'complete_checkout',
    'override_checkout'
];

if (!in_array($action, $allowedActions, true)) {
    stayActionRedirect($orderId, 'error', 'invalid_action');
}

/* =========================================================
   STAFF SESSION
========================================================= */

$staffId = (int)($_SESSION['admin_id'] ?? 0);
$staffRole = (string)($_SESSION['admin_role'] ?? '');

if ($staffId <= 0 || $staffRole === '') {
    header('Location: /hotel-booking/admin/login.php');
    exit();
}

/* =========================================================
   PERMISSIONS
========================================================= */

$permissionMap = [
    'approve_checkin'          => 'checkin_manage',
    'reject_checkin'           => 'checkin_manage',
    'verify_payment'           => 'checkout_payment_verify',
    'collect_checkout_payment' => 'checkout_payment_verify',
    'clear_room'               => 'checkout_clearance',
    'reject_checkout'          => 'checkout_manage',
    'complete_checkout'        => 'checkout_manage',
    'override_checkout'        => 'checkout_override'
];

$requiredPermission = $permissionMap[$action] ?? '';

if (
    $requiredPermission === '' ||
    !hotelLuxCanAccess($requiredPermission)
) {
    http_response_code(403);
    exit('Access denied. You do not have permission for this operation.');
}

/* =========================================================
   PROCESS
========================================================= */

try {
    $notes = stayActionText($_POST['staff_notes'] ?? '', 2000);

    $overrideReason = stayActionText(
        $_POST['override_reason'] ?? '',
        2000
    );

    if (
        in_array($action, ['reject_checkin', 'reject_checkout'], true) &&
        $notes === ''
    ) {
        throw new Exception('Please provide a rejection reason.');
    }

    if ($action === 'override_checkout' && $overrideReason === '') {
        throw new Exception('An override reason is mandatory.');
    }

    $conn->begin_transaction();

    /*
     * Lock booking.
     */
    $bookingStmt = $conn->prepare("
        SELECT id, user_id, amount, booking_status
        FROM orders
        WHERE id = ?
        LIMIT 1
        FOR UPDATE
    ");

    if (!$bookingStmt) {
        throw new Exception('Unable to prepare reservation lookup.');
    }

    $bookingStmt->bind_param("i", $orderId);

    if (!$bookingStmt->execute()) {
        $bookingStmt->close();
        throw new Exception('Unable to load reservation.');
    }

    $booking = $bookingStmt->get_result()->fetch_assoc();
    $bookingStmt->close();

    if (!$booking) {
        throw new Exception('Reservation not found.');
    }

    if ($booking['booking_status'] !== 'confirmed') {
        throw new Exception(
            'Stay management is available only for confirmed reservations.'
        );
    }

    /*
     * Ensure workflow row exists.
     */
    $createStmt = $conn->prepare("
        INSERT INTO booking_stay_workflows (
            order_id,
            checkin_status,
            guest_count,
            checkout_status,
            payment_verified,
            room_cleared,
            checkout_override,
            created_at,
            updated_at
        ) VALUES (?, 'not_requested', 1, 'not_requested', 0, 0, 0, NOW(), NOW())
        ON DUPLICATE KEY UPDATE order_id = VALUES(order_id)
    ");

    if (!$createStmt) {
        throw new Exception('Unable to initialize stay workflow.');
    }

    $createStmt->bind_param("i", $orderId);

    if (!$createStmt->execute()) {
        $createStmt->close();
        throw new Exception('Unable to initialize stay workflow.');
    }

    $createStmt->close();

    /*
     * Lock workflow row.
     */
    $workflowStmt = $conn->prepare("
        SELECT *
        FROM booking_stay_workflows
        WHERE order_id = ?
        LIMIT 1
        FOR UPDATE
    ");

    if (!$workflowStmt) {
        throw new Exception('Unable to prepare workflow lookup.');
    }

    $workflowStmt->bind_param("i", $orderId);

    if (!$workflowStmt->execute()) {
        $workflowStmt->close();
        throw new Exception('Unable to load stay workflow.');
    }

    $workflow = $workflowStmt->get_result()->fetch_assoc();
    $workflowStmt->close();

    if (!$workflow) {
        throw new Exception('Stay workflow not found.');
    }

    $oldCheckinStatus = (string)$workflow['checkin_status'];
    $oldCheckoutStatus = (string)$workflow['checkout_status'];

    /* =====================================================
       1. APPROVE CHECK-IN
    ===================================================== */

    if ($action === 'approve_checkin') {
        if ($oldCheckinStatus !== 'requested') {
            throw new Exception('Only pending check-in requests can be approved.');
        }

        if (!empty($workflow['actual_checkin_at'])) {
            throw new Exception('Guest has already been checked in.');
        }

        $stmt = $conn->prepare("
            UPDATE booking_stay_workflows
            SET checkin_status = 'checked_in',
                actual_checkin_at = NOW(),
                checkin_verified_by = ?,
                checkin_staff_notes = ?,
                updated_at = NOW()
            WHERE order_id = ?
        ");

        if (!$stmt) {
            throw new Exception('Unable to prepare check-in approval.');
        }

        $stmt->bind_param("isi", $staffId, $notes, $orderId);

        if (!$stmt->execute()) {
            $stmt->close();
            throw new Exception('Check-in approval failed.');
        }

        $stmt->close();

        stayActionLog(
            $conn, $orderId, $staffId, $staffRole,
            'checkin_approved',
            $oldCheckinStatus,
            'checked_in',
            $notes !== '' ? $notes : 'Guest check-in approved by staff.'
        );
    }

    /* =====================================================
       2. REJECT CHECK-IN
    ===================================================== */

    elseif ($action === 'reject_checkin') {
        if ($oldCheckinStatus !== 'requested') {
            throw new Exception('Only pending check-in requests can be rejected.');
        }

        if (!empty($workflow['actual_checkin_at'])) {
            throw new Exception('An already completed check-in cannot be rejected.');
        }

        $stmt = $conn->prepare("
            UPDATE booking_stay_workflows
            SET checkin_status = 'rejected',
                checkin_verified_by = ?,
                checkin_staff_notes = ?,
                updated_at = NOW()
            WHERE order_id = ?
        ");

        if (!$stmt) {
            throw new Exception('Unable to prepare check-in rejection.');
        }

        $stmt->bind_param("isi", $staffId, $notes, $orderId);

        if (!$stmt->execute()) {
            $stmt->close();
            throw new Exception('Check-in rejection failed.');
        }

        $stmt->close();

        stayActionLog(
            $conn, $orderId, $staffId, $staffRole,
            'checkin_rejected',
            $oldCheckinStatus,
            'rejected',
            $notes
        );
    }

    /* =====================================================
       3. VERIFY PAYMENT
       This is verification only, not payment collection.
    ===================================================== */

    elseif ($action === 'verify_payment') {
        if ($oldCheckinStatus !== 'checked_in') {
            throw new Exception('Payment verification is available after check-in.');
        }

        if (!empty($workflow['payment_verified'])) {
            throw new Exception('Payment has already been verified.');
        }

        $stmt = $conn->prepare("
            UPDATE booking_stay_workflows
            SET payment_verified = 1,
                payment_verified_by = ?,
                payment_verified_at = NOW(),
                updated_at = NOW()
            WHERE order_id = ?
        ");

        if (!$stmt) {
            throw new Exception('Unable to prepare payment verification.');
        }

        $stmt->bind_param("ii", $staffId, $orderId);

        if (!$stmt->execute()) {
            $stmt->close();
            throw new Exception('Payment verification failed.');
        }

        $stmt->close();

        stayActionLog(
            $conn, $orderId, $staffId, $staffRole,
            'payment_verified',
            'unverified',
            'verified',
            $notes !== '' ? $notes : 'Payment verified by staff. No payment was collected by this action.'
        );
    }

    /* =====================================================
       4. COLLECT CHECKOUT PAYMENT
    ===================================================== */

    elseif ($action === 'collect_checkout_payment') {
        if ($oldCheckinStatus !== 'checked_in') {
            throw new Exception('Guest must be checked in before checkout payment collection.');
        }

        if (!empty($workflow['actual_checkout_at'])) {
            throw new Exception('This guest has already checked out.');
        }

        $paymentMethod = strtolower(
            trim((string)($_POST['payment_method'] ?? ''))
        );

        $collectedAmount = stayCollectCheckoutPayment(
            $conn,
            $orderId,
            (int)$booking['user_id'],
            $staffId,
            $paymentMethod,
            $notes
        );
    }

    /* =====================================================
       5. HOUSEKEEPING CLEARANCE
    ===================================================== */

    elseif ($action === 'clear_room') {
        if ($oldCheckinStatus !== 'checked_in') {
            throw new Exception('Room clearance can be recorded after check-in.');
        }

        if (!empty($workflow['actual_checkout_at'])) {
            throw new Exception('This guest has already checked out.');
        }

        if (!empty($workflow['room_cleared'])) {
            throw new Exception('Room clearance has already been recorded.');
        }

        $stmt = $conn->prepare("
            UPDATE booking_stay_workflows
            SET room_cleared = 1,
                room_cleared_by = ?,
                room_cleared_at = NOW(),
                room_clearance_notes = ?,
                updated_at = NOW()
            WHERE order_id = ?
        ");

        if (!$stmt) {
            throw new Exception('Unable to prepare room clearance.');
        }

        $stmt->bind_param("isi", $staffId, $notes, $orderId);

        if (!$stmt->execute()) {
            $stmt->close();
            throw new Exception('Room clearance update failed.');
        }

        $stmt->close();

        stayActionLog(
            $conn, $orderId, $staffId, $staffRole,
            'room_cleared',
            'not_cleared',
            'cleared',
            $notes !== '' ? $notes : 'Housekeeping confirmed room clearance.'
        );
    }

    /* =====================================================
       6. REJECT CHECKOUT
    ===================================================== */

    elseif ($action === 'reject_checkout') {
        if ($oldCheckinStatus !== 'checked_in') {
            throw new Exception('Checkout cannot be processed before check-in.');
        }

        if ($oldCheckoutStatus !== 'requested') {
            throw new Exception('Only pending checkout requests can be rejected.');
        }

        if (!empty($workflow['actual_checkout_at'])) {
            throw new Exception('This reservation has already been checked out.');
        }

        $stmt = $conn->prepare("
            UPDATE booking_stay_workflows
            SET checkout_status = 'rejected',
                checkout_staff_notes = ?,
                updated_at = NOW()
            WHERE order_id = ?
        ");

        if (!$stmt) {
            throw new Exception('Unable to prepare checkout rejection.');
        }

        $stmt->bind_param("si", $notes, $orderId);

        if (!$stmt->execute()) {
            $stmt->close();
            throw new Exception('Checkout rejection failed.');
        }

        $stmt->close();

        stayActionLog(
            $conn, $orderId, $staffId, $staffRole,
            'checkout_rejected',
            $oldCheckoutStatus,
            'rejected',
            $notes
        );
    }

    /* =====================================================
       7. COMPLETE CHECKOUT
    ===================================================== */

    elseif ($action === 'complete_checkout') {
        if ($oldCheckinStatus !== 'checked_in') {
            throw new Exception('Guest must be checked in before checkout.');
        }

        if ($oldCheckoutStatus !== 'requested') {
            throw new Exception('Only pending checkout requests can be completed.');
        }

        if (!empty($workflow['actual_checkout_at'])) {
            throw new Exception('This reservation has already been checked out.');
        }

        if (empty($workflow['payment_verified'])) {
            throw new Exception('Payment must be verified before checkout completion.');
        }

        if (empty($workflow['room_cleared'])) {
            throw new Exception('Housekeeping must confirm room clearance first.');
        }

        $pendingRoomChargeCount = stayGetPendingRoomChargeCount(
            $conn,
            $orderId
        );

        $roomChargeBalance = stayGetRoomChargeBalance(
            $conn,
            $orderId
        );

        $paidTotal = stayGetHotelPaidTotal($conn, $orderId);

        $totalBill = round(
            (float)$booking['amount'] + $roomChargeBalance,
            2
        );

        $outstanding = round($totalBill - $paidTotal, 2);

        if ($pendingRoomChargeCount > 0 || $roomChargeBalance > 0) {
            throw new Exception(
                'Pending restaurant Room Charges remain. Collect checkout payment first. Outstanding Room Charges: ₹' .
                number_format($roomChargeBalance, 2)
            );
        }

        if ($outstanding > 0.01) {
            throw new Exception(
                'Hotel checkout balance is still outstanding: ₹' .
                number_format($outstanding, 2) .
                '. Collect payment before completing checkout.'
            );
        }

        $stmt = $conn->prepare("
            UPDATE booking_stay_workflows
            SET checkout_status = 'completed',
                actual_checkout_at = NOW(),
                checkout_completed_by = ?,
                checkout_staff_notes = ?,
                updated_at = NOW()
            WHERE order_id = ?
        ");

        if (!$stmt) {
            throw new Exception('Unable to prepare checkout completion.');
        }

        $stmt->bind_param("isi", $staffId, $notes, $orderId);

        if (!$stmt->execute()) {
            $stmt->close();
            throw new Exception('Checkout completion failed.');
        }

        $stmt->close();

        stayActionLog(
            $conn, $orderId, $staffId, $staffRole,
            'checkout_completed',
            $oldCheckoutStatus,
            'completed',
            $notes !== '' ? $notes : 'Checkout completed after payment collection and room clearance.'
        );
    }

    /* =====================================================
       8. AUTHORIZED CHECKOUT OVERRIDE

       Override bypasses workflow approvals only.
       It does NOT bypass outstanding payment.
    ===================================================== */

    elseif ($action === 'override_checkout') {
        if ($oldCheckinStatus !== 'checked_in') {
            throw new Exception('Guest must be checked in before checkout override.');
        }

        if (!in_array($oldCheckoutStatus, ['requested', 'rejected'], true)) {
            throw new Exception('Override is available only for pending or rejected checkout requests.');
        }

        if (!empty($workflow['actual_checkout_at'])) {
            throw new Exception('This reservation has already been checked out.');
        }

        $roomChargeBalance = stayGetRoomChargeBalance($conn, $orderId);
        $pendingRoomChargeCount = stayGetPendingRoomChargeCount($conn, $orderId);
        $paidTotal = stayGetHotelPaidTotal($conn, $orderId);

        $totalBill = round(
            (float)$booking['amount'] + $roomChargeBalance,
            2
        );

        $outstanding = round($totalBill - $paidTotal, 2);

        if ($pendingRoomChargeCount > 0 || $roomChargeBalance > 0) {
            throw new Exception(
                'Override blocked. Pending Room Charges: ₹' .
                number_format($roomChargeBalance, 2) .
                '. Collect checkout payment first.'
            );
        }

        if ($outstanding > 0.01) {
            throw new Exception(
                'Override cannot bypass payment collection. Outstanding balance: ₹' .
                number_format($outstanding, 2)
            );
        }

        $combinedNotes = 'OVERRIDE REASON: ' . $overrideReason;

        if ($notes !== '') {
            $combinedNotes .= "\nSTAFF NOTES: " . $notes;
        }

        $stmt = $conn->prepare("
            UPDATE booking_stay_workflows
            SET checkout_status = 'completed',
                actual_checkout_at = NOW(),
                checkout_completed_by = ?,
                checkout_staff_notes = ?,
                checkout_override = 1,
                checkout_override_by = ?,
                checkout_override_reason = ?,
                checkout_override_at = NOW(),
                updated_at = NOW()
            WHERE order_id = ?
        ");

        if (!$stmt) {
            throw new Exception('Unable to prepare checkout override.');
        }

        $stmt->bind_param(
            "isisi",
            $staffId,
            $combinedNotes,
            $staffId,
            $overrideReason,
            $orderId
        );

        if (!$stmt->execute()) {
            $stmt->close();
            throw new Exception('Checkout override failed.');
        }

        $stmt->close();

        stayActionLog(
            $conn, $orderId, $staffId, $staffRole,
            'checkout_overridden',
            $oldCheckoutStatus,
            'completed',
            $combinedNotes
        );
    }

    /* =====================================================
       COMMIT
    ===================================================== */

    $conn->commit();

    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    $successMessage = $action;

    if ($action === 'collect_checkout_payment') {
        $successMessage = 'checkout_payment_collected';
    }

    stayActionRedirect($orderId, 'success', $successMessage);

} catch (Throwable $e) {

    try {
        $conn->rollback();
    } catch (Throwable $rollbackError) {
        error_log(
            'HotelLux rollback error: ' . $rollbackError->getMessage()
        );
    }

    error_log(
        'HotelLux stay workflow error: ' . $e->getMessage()
    );

    stayActionRedirect(
        $orderId,
        'error',
        $e->getMessage()
    );
}