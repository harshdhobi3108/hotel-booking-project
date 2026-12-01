
<?php
session_start();

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/db.php';

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: list.php");
    exit;
}

function redirectError($message) {
    header("Location: edit.php?id=" . (int)($_POST['booking_id'] ?? 0) . "&error=" . urlencode($message));
    exit;
}

// CSRF validation
$submittedToken = $_POST['csrf_token'] ?? '';
$sessionToken = $_SESSION['booking_csrf_token'] ?? '';

if (
    !$submittedToken ||
    !$sessionToken ||
    !hash_equals($sessionToken, $submittedToken)
) {
    redirectError('save_failed');
}

// Validate booking ID
$booking_id = filter_var(
    $_POST['booking_id'] ?? null,
    FILTER_VALIDATE_INT
);

if (!$booking_id || $booking_id <= 0) {
    header("Location: list.php?error=save_failed");
    exit;
}

// Validate room ID
$room_id = filter_var(
    $_POST['room_id'] ?? null,
    FILTER_VALIDATE_INT
);

if (!$room_id || $room_id <= 0) {
    redirectError('invalid_room');
}

// Validate dates
$check_in = trim($_POST['check_in'] ?? '');
$check_out = trim($_POST['check_out'] ?? '');

function validDate($date) {
    $d = DateTime::createFromFormat('!Y-m-d', $date);

    return $d && $d->format('Y-m-d') === $date;
}

if (!validDate($check_in) || !validDate($check_out)) {
    redirectError('invalid_dates');
}

if ($check_out <= $check_in) {
    redirectError('invalid_dates');
}

// Begin transaction
$conn->begin_transaction();

try {

    // Lock the current booking
    $stmt = $conn->prepare("
        SELECT id, booking_status
        FROM orders
        WHERE id = ?
        FOR UPDATE
    ");

    if (!$stmt) {
        throw new Exception("Booking query failed");
    }

    $stmt->bind_param("i", $booking_id);
    $stmt->execute();

    $booking = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$booking || $booking['booking_status'] !== 'confirmed') {
        throw new Exception("Booking cannot be edited");
    }

    // Verify selected room exists
    $stmt = $conn->prepare("
        SELECT id
        FROM rooms
        WHERE id = ?
        LIMIT 1
    ");

    if (!$stmt) {
        throw new Exception("Room query failed");
    }

    $stmt->bind_param("i", $room_id);
    $stmt->execute();

    $room = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$room) {
        throw new Exception("Invalid room");
    }

    // Check overlapping confirmed reservations
    $stmt = $conn->prepare("
        SELECT id
        FROM orders
        WHERE room_id = ?
          AND booking_status = 'confirmed'
          AND id != ?
          AND booking_date < ?
          AND check_out > ?
        LIMIT 1
        FOR UPDATE
    ");

    if (!$stmt) {
        throw new Exception("Availability query failed");
    }

    $stmt->bind_param(
        "iiss",
        $room_id,
        $booking_id,
        $check_out,
        $check_in
    );

    $stmt->execute();
    $conflict = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($conflict) {
        $conn->rollback();
        redirectError('room_unavailable');
    }

    // Update reservation
    $stmt = $conn->prepare("
        UPDATE orders
        SET room_id = ?,
            booking_date = ?,
            check_out = ?
        WHERE id = ?
          AND booking_status = 'confirmed'
    ");

    if (!$stmt) {
        throw new Exception("Update query failed");
    }

    $stmt->bind_param(
        "issi",
        $room_id,
        $check_in,
        $check_out,
        $booking_id
    );

    $stmt->execute();

    if ($stmt->affected_rows < 0) {
        throw new Exception("Update failed");
    }

    $stmt->close();

    $conn->commit();

    // Generate a fresh CSRF token
    $_SESSION['booking_csrf_token'] = bin2hex(random_bytes(32));

    header("Location: edit.php?id=" . $booking_id . "&success=1");
    exit;

} catch (Throwable $e) {

    $conn->rollback();

    error_log("HotelLux reservation update error: " . $e->getMessage());

    redirectError('save_failed');
}
