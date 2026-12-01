
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once("../../includes/auth_check.php");
require_once("../../includes/db.php");

// Only POST requests are accepted
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: list.php");
    exit;
}

// Validate booking ID
$order_id = filter_var(
    $_POST['order_id'] ?? null,
    FILTER_VALIDATE_INT
);

if (!$order_id || $order_id <= 0) {
    header("Location: list.php?error=invalid_booking");
    exit;
}

// Validate CSRF token
$submittedToken = $_POST['csrf_token'] ?? '';
$sessionToken = $_SESSION['booking_csrf_token'] ?? '';

if (
    empty($submittedToken) ||
    empty($sessionToken) ||
    !hash_equals($sessionToken, $submittedToken)
) {
    header("Location: list.php?error=security");
    exit;
}

// Update only confirmed bookings
$stmt = $conn->prepare("
    UPDATE orders
    SET booking_status = 'cancelled',
        cancelled_at = NOW()
    WHERE id = ?
      AND booking_status = 'confirmed'
");

if (!$stmt) {
    error_log("HotelLux cancellation prepare error: " . $conn->error);
    header("Location: list.php?error=cancel_failed");
    exit;
}

$stmt->bind_param("i", $order_id);

if (!$stmt->execute()) {
    error_log("HotelLux cancellation execution error: " . $stmt->error);
    $stmt->close();

    header("Location: list.php?error=cancel_failed");
    exit;
}

$updated = $stmt->affected_rows;
$stmt->close();

// Only report success if a booking was actually cancelled
if ($updated === 1) {
    $_SESSION['booking_csrf_token'] = bin2hex(random_bytes(32));

    header("Location: list.php?success=cancelled");
    exit;
}

header("Location: list.php?error=not_cancellable");
exit;
