
<?php

/* =========================================================
   HOTEL LUX - STAY WORKFLOW ACTION HANDLER
   Check-in / Checkout / Payment / Housekeeping
========================================================= */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/db.php';

date_default_timezone_set('Asia/Kolkata');

/* =========================================================
   HELPER FUNCTIONS
========================================================= */

function stayActionRedirect($orderId, $status, $message)
{
    $url = 'view.php?id=' . (int)$orderId .
           '&stay_' . $status . '=' . urlencode($message);

    header('Location: ' . $url);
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
) {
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
            ?,
            'staff',
            NULL,
            ?,
            ?,
            ?,
            ?,
            ?,
            ?,
            NOW()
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

function stayActionText($value, $maxLength = 2000)
{
    $value = trim((string)$value);

    if (mb_strlen($value, 'UTF-8') > $maxLength) {
        throw new Exception(
            'The staff note cannot exceed ' . $maxLength . ' characters.'
        );
    }

    return $value;
}

/* =========================================================
   REQUEST METHOD
========================================================= */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: list.php');
    exit();
}

/* =========================================================
   VALIDATE BOOKING ID
========================================================= */

$orderId = filter_var(
    $_POST['order_id'] ?? null,
    FILTER_VALIDATE_INT
);

if (!$orderId || $orderId <= 0) {
    header('Location: list.php?error=invalid_booking');
    exit();
}

/* =========================================================
   CSRF VALIDATION

   Uses the same csrf_token key used by list.php.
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
    stayActionRedirect(
        $orderId,
        'error',
        'security'
    );
}

/* =========================================================
   ACTION
========================================================= */

$action = trim((string)($_POST['action'] ?? ''));

$allowedActions = [
    'approve_checkin',
    'reject_checkin',
    'verify_payment',
    'clear_room',
    'reject_checkout',
    'complete_checkout',
    'override_checkout'
];

if (!in_array($action, $allowedActions, true)) {
    stayActionRedirect(
        $orderId,
        'error',
        'invalid_action'
    );
}

/* =========================================================
   STAFF SESSION
========================================================= */

$staffId = (int)($_SESSION['admin_id'] ?? 0);
$staffRole = $_SESSION['admin_role'] ?? '';

if ($staffId <= 0 || $staffRole === '') {
    header('Location: /hotel-booking/admin/login.php');
    exit();
}

/* =========================================================
   PERMISSION MAPPING
========================================================= */

$permissionMap = [

    'approve_checkin'   => 'checkin_manage',
    'reject_checkin'    => 'checkin_manage',

    'verify_payment'    => 'checkout_payment_verify',

    'clear_room'        => 'checkout_clearance',

    'reject_checkout'   => 'checkout_manage',
    'complete_checkout' => 'checkout_manage',

    'override_checkout' => 'checkout_override'
];

$requiredPermission = $permissionMap[$action] ?? '';

if (
    $requiredPermission === '' ||
    !hotelLuxCanAccess($requiredPermission)
) {
    http_response_code(403);

    exit(
        'Access denied. Your staff role does not have permission ' .
        'to perform this operation.'
    );
}

/* =========================================================
   STAFF NOTES
========================================================= */

try {

    $notes = stayActionText(
        $_POST['staff_notes'] ?? '',
        2000
    );

    $overrideReason = stayActionText(
        $_POST['override_reason'] ?? '',
        2000
    );

    if (
        in_array(
            $action,
            ['reject_checkin', 'reject_checkout'],
            true
        ) &&
        $notes === ''
    ) {
        throw new Exception(
            'Please provide a reason before rejecting this request.'
        );
    }

    if (
        $action === 'override_checkout' &&
        $overrideReason === ''
    ) {
        throw new Exception(
            'An override reason is mandatory.'
        );
    }

    /* =====================================================
       START TRANSACTION
    ===================================================== */

    $conn->begin_transaction();

    /* =====================================================
       LOCK BOOKING
    ===================================================== */

    $bookingStmt = $conn->prepare("
        SELECT
            id,
            booking_status
        FROM orders
        WHERE id = ?
        LIMIT 1
        FOR UPDATE
    ");

    if (!$bookingStmt) {
        throw new Exception('Unable to verify reservation.');
    }

    $bookingStmt->bind_param("i", $orderId);

    if (!$bookingStmt->execute()) {
        $bookingStmt->close();

        throw new Exception('Unable to load reservation.');
    }

    $bookingResult = $bookingStmt->get_result();
    $booking = $bookingResult->fetch_assoc();

    $bookingStmt->close();

    if (!$booking) {
        throw new Exception('Reservation not found.');
    }

    if ($booking['booking_status'] !== 'confirmed') {
        throw new Exception(
            'Stay management is available only for confirmed reservations.'
        );
    }

    /* =====================================================
       CREATE WORKFLOW ROW IF MISSING

       The unique order_id constraint prevents duplicate rows.
    ===================================================== */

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
        )
        VALUES (
            ?,
            'not_requested',
            1,
            'not_requested',
            0,
            0,
            0,
            NOW(),
            NOW()
        )
        ON DUPLICATE KEY UPDATE
            order_id = VALUES(order_id)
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

    /* =====================================================
       LOCK WORKFLOW
    ===================================================== */

    $workflowStmt = $conn->prepare("
        SELECT *
        FROM booking_stay_workflows
        WHERE order_id = ?
        LIMIT 1
        FOR UPDATE
    ");

    if (!$workflowStmt) {
        throw new Exception('Unable to load stay workflow.');
    }

    $workflowStmt->bind_param("i", $orderId);

    if (!$workflowStmt->execute()) {
        $workflowStmt->close();

        throw new Exception('Unable to read stay workflow.');
    }

    $workflowResult = $workflowStmt->get_result();
    $workflow = $workflowResult->fetch_assoc();

    $workflowStmt->close();

    if (!$workflow) {
        throw new Exception('Stay workflow not found.');
    }

    $oldCheckinStatus = $workflow['checkin_status'];
    $oldCheckoutStatus = $workflow['checkout_status'];

    /* =====================================================
       ACTION 1: APPROVE CHECK-IN
    ===================================================== */

    if ($action === 'approve_checkin') {

        if ($oldCheckinStatus !== 'requested') {
            throw new Exception(
                'Only pending check-in requests can be approved.'
            );
        }

        if (!empty($workflow['actual_checkin_at'])) {
            throw new Exception(
                'This guest has already been checked in.'
            );
        }

        $stmt = $conn->prepare("
            UPDATE booking_stay_workflows
            SET
                checkin_status = 'checked_in',
                actual_checkin_at = NOW(),
                checkin_verified_by = ?,
                checkin_staff_notes = ?,
                updated_at = NOW()
            WHERE order_id = ?
        ");

        if (!$stmt) {
            throw new Exception('Unable to prepare check-in approval.');
        }

        $stmt->bind_param(
            "isi",
            $staffId,
            $notes,
            $orderId
        );

        if (!$stmt->execute()) {
            $stmt->close();

            throw new Exception('Check-in approval failed.');
        }

        $stmt->close();

        stayActionLog(
            $conn,
            $orderId,
            $staffId,
            $staffRole,
            'checkin_approved',
            $oldCheckinStatus,
            'checked_in',
            $notes !== ''
                ? $notes
                : 'Guest check-in verified by staff.'
        );
    }

    /* =====================================================
       ACTION 2: REJECT CHECK-IN
    ===================================================== */

    elseif ($action === 'reject_checkin') {

        if ($oldCheckinStatus !== 'requested') {
            throw new Exception(
                'Only pending check-in requests can be rejected.'
            );
        }

        if (!empty($workflow['actual_checkin_at'])) {
            throw new Exception(
                'An already completed check-in cannot be rejected.'
            );
        }

        $stmt = $conn->prepare("
            UPDATE booking_stay_workflows
            SET
                checkin_status = 'rejected',
                checkin_verified_by = ?,
                checkin_staff_notes = ?,
                updated_at = NOW()
            WHERE order_id = ?
        ");

        if (!$stmt) {
            throw new Exception('Unable to prepare check-in rejection.');
        }

        $stmt->bind_param(
            "isi",
            $staffId,
            $notes,
            $orderId
        );

        if (!$stmt->execute()) {
            $stmt->close();

            throw new Exception('Check-in rejection failed.');
        }

        $stmt->close();

        stayActionLog(
            $conn,
            $orderId,
            $staffId,
            $staffRole,
            'checkin_rejected',
            $oldCheckinStatus,
            'rejected',
            $notes
        );
    }

    /* =====================================================
       ACTION 3: VERIFY PAYMENT
    ===================================================== */

    elseif ($action === 'verify_payment') {

        if ($oldCheckinStatus !== 'checked_in') {
            throw new Exception(
                'Payment verification is available after guest check-in.'
            );
        }

        if (!empty($workflow['payment_verified'])) {
            throw new Exception(
                'Payment has already been verified.'
            );
        }

        $stmt = $conn->prepare("
            UPDATE booking_stay_workflows
            SET
                payment_verified = 1,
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
            $conn,
            $orderId,
            $staffId,
            $staffRole,
            'payment_verified',
            'unverified',
            'verified',
            $notes !== ''
                ? $notes
                : 'Payment verified by authorized staff.'
        );
    }

    /* =====================================================
       ACTION 4: HOUSEKEEPING ROOM CLEARANCE
    ===================================================== */

    elseif ($action === 'clear_room') {

        if ($oldCheckinStatus !== 'checked_in') {
            throw new Exception(
                'Room clearance can be recorded after guest check-in.'
            );
        }

        if (!empty($workflow['actual_checkout_at'])) {
            throw new Exception(
                'This reservation has already been checked out.'
            );
        }

        if (!empty($workflow['room_cleared'])) {
            throw new Exception(
                'Room clearance has already been recorded.'
            );
        }

        $stmt = $conn->prepare("
            UPDATE booking_stay_workflows
            SET
                room_cleared = 1,
                room_cleared_by = ?,
                room_cleared_at = NOW(),
                room_clearance_notes = ?,
                updated_at = NOW()
            WHERE order_id = ?
        ");

        if (!$stmt) {
            throw new Exception('Unable to prepare room clearance.');
        }

        $stmt->bind_param(
            "isi",
            $staffId,
            $notes,
            $orderId
        );

        if (!$stmt->execute()) {
            $stmt->close();

            throw new Exception('Room clearance update failed.');
        }

        $stmt->close();

        stayActionLog(
            $conn,
            $orderId,
            $staffId,
            $staffRole,
            'room_cleared',
            'not_cleared',
            'cleared',
            $notes !== ''
                ? $notes
                : 'Housekeeping confirmed room clearance.'
        );
    }

    /* =====================================================
       ACTION 5: REJECT CHECKOUT
    ===================================================== */

    elseif ($action === 'reject_checkout') {

        if ($oldCheckinStatus !== 'checked_in') {
            throw new Exception(
                'Checkout cannot be processed before check-in.'
            );
        }

        if ($oldCheckoutStatus !== 'requested') {
            throw new Exception(
                'Only pending checkout requests can be rejected.'
            );
        }

        if (!empty($workflow['actual_checkout_at'])) {
            throw new Exception(
                'This reservation has already been checked out.'
            );
        }

        $stmt = $conn->prepare("
            UPDATE booking_stay_workflows
            SET
                checkout_status = 'rejected',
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
            $conn,
            $orderId,
            $staffId,
            $staffRole,
            'checkout_rejected',
            $oldCheckoutStatus,
            'rejected',
            $notes
        );
    }

    /* =====================================================
       ACTION 6: COMPLETE CHECKOUT
    ===================================================== */

    elseif ($action === 'complete_checkout') {

        if ($oldCheckinStatus !== 'checked_in') {
            throw new Exception(
                'Guest must be checked in before checkout.'
            );
        }

        if ($oldCheckoutStatus !== 'requested') {
            throw new Exception(
                'Only pending checkout requests can be completed.'
            );
        }

        if (!empty($workflow['actual_checkout_at'])) {
            throw new Exception(
                'This reservation has already been checked out.'
            );
        }

        if (empty($workflow['payment_verified'])) {
            throw new Exception(
                'Payment must be verified before checkout completion.'
            );
        }

        if (empty($workflow['room_cleared'])) {
            throw new Exception(
                'Housekeeping must confirm room clearance first.'
            );
        }

        $stmt = $conn->prepare("
            UPDATE booking_stay_workflows
            SET
                checkout_status = 'completed',
                actual_checkout_at = NOW(),
                checkout_completed_by = ?,
                checkout_staff_notes = ?,
                updated_at = NOW()
            WHERE order_id = ?
        ");

        if (!$stmt) {
            throw new Exception('Unable to prepare checkout completion.');
        }

        $stmt->bind_param(
            "isi",
            $staffId,
            $notes,
            $orderId
        );

        if (!$stmt->execute()) {
            $stmt->close();

            throw new Exception('Checkout completion failed.');
        }

        $stmt->close();

        stayActionLog(
            $conn,
            $orderId,
            $staffId,
            $staffRole,
            'checkout_completed',
            $oldCheckoutStatus,
            'completed',
            $notes !== ''
                ? $notes
                : 'Checkout completed after payment and room clearance verification.'
        );
    }

    /* =====================================================
       ACTION 7: AUTHORIZED CHECKOUT OVERRIDE

       Admin and Manager only, according to RBAC.
       Mandatory reason and permanent audit record.
    ===================================================== */

    elseif ($action === 'override_checkout') {

        if ($oldCheckinStatus !== 'checked_in') {
            throw new Exception(
                'Guest must be checked in before checkout override.'
            );
        }

        if (!in_array(
            $oldCheckoutStatus,
            ['requested', 'rejected'],
            true
        )) {
            throw new Exception(
                'Checkout override is available only for pending or rejected checkout requests.'
            );
        }

        if (!empty($workflow['actual_checkout_at'])) {
            throw new Exception(
                'This reservation has already been checked out.'
            );
        }

        $combinedNotes = 'OVERRIDE REASON: ' . $overrideReason;

        if ($notes !== '') {
            $combinedNotes .= "\nSTAFF NOTES: " . $notes;
        }

        $stmt = $conn->prepare("
            UPDATE booking_stay_workflows
            SET
                checkout_status = 'completed',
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
            $conn,
            $orderId,
            $staffId,
            $staffRole,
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

    /* =====================================================
       REFRESH CSRF TOKEN
    ===================================================== */

    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    stayActionRedirect(
        $orderId,
        'success',
        $action
    );

} catch (Throwable $e) {

    /* =====================================================
       ROLLBACK
    ===================================================== */

    try {
        $conn->rollback();
    } catch (Throwable $rollbackError) {
        error_log(
            'HotelLux stay workflow rollback error: ' .
            $rollbackError->getMessage()
        );
    }

    error_log(
        'HotelLux stay workflow error: ' .
        $e->getMessage()
    );

    $safeMessage = $e->getMessage();

    stayActionRedirect(
        $orderId,
        'error',
        $safeMessage
    );
}

?>
