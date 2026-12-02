
<?php
require __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/includes/config.php';

use Razorpay\Api\Api;

header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', '0');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function createOrderResponse($data, $code = 200)
{
    http_response_code($code);
    echo json_encode($data);
    exit;
}

try {
    /* ================= SESSION ================= */

    $user_id = (int)($_SESSION['user_id'] ?? $_SESSION['id'] ?? 0);
    $name = trim($_SESSION['user_name'] ?? $_SESSION['name'] ?? $_SESSION['user'] ?? '');
    $email = trim($_SESSION['user_email'] ?? $_SESSION['email'] ?? '');

    if ($user_id <= 0 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        createOrderResponse([
            'error' => 'Your session has expired. Please log in again.'
        ], 401);
    }

    /* ================= INPUT ================= */

    $data = json_decode(file_get_contents('php://input'), true);

    if (!is_array($data)) {
        createOrderResponse(['error' => 'Invalid request.'], 400);
    }

    $room_id = (int)($data['room_id'] ?? 0);
    $check_in = trim($data['check_in'] ?? '');
    $check_out = trim($data['check_out'] ?? '');
    $time = trim($data['time'] ?? '');

    if ($room_id <= 0 || $check_in === '' || $check_out === '' || $time === '') {
        createOrderResponse(['error' => 'Please provide all booking details.'], 400);
    }

    /* ================= STRICT DATE VALIDATION ================= */

    $timezone = new DateTimeZone('Asia/Kolkata');

    $inDate = DateTimeImmutable::createFromFormat('!Y-m-d', $check_in, $timezone);
    $outDate = DateTimeImmutable::createFromFormat('!Y-m-d', $check_out, $timezone);

    $dateErrors = DateTimeImmutable::getLastErrors();

    if (
        !$inDate ||
        !$outDate ||
        $inDate->format('Y-m-d') !== $check_in ||
        $outDate->format('Y-m-d') !== $check_out ||
        ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
    ) {
        createOrderResponse(['error' => 'Invalid booking dates.'], 400);
    }

    $today = new DateTimeImmutable('today', $timezone);

    if ($inDate < $today || $outDate <= $inDate) {
        createOrderResponse([
            'error' => 'Please select valid future check-in and check-out dates.'
        ], 400);
    }

    if (strlen($time) > 50) {
        createOrderResponse(['error' => 'Invalid booking time.'], 400);
    }

    /* ================= RAZORPAY CONFIGURATION ================= */

    if (
        empty($razorpay['key_id']) ||
        empty($razorpay['secret'])
    ) {
        throw new Exception('Payment gateway configuration is missing.');
    }

    $api = new Api($razorpay['key_id'], $razorpay['secret']);

    /* ================= DATABASE TRANSACTION ================= */

    $conn->begin_transaction();

    /*
       Lock the room row so simultaneous booking requests
       for the same room are serialized.
    */

    $roomStmt = $conn->prepare("
        SELECT id, name, price
        FROM rooms
        WHERE id = ?
        FOR UPDATE
    ");

    if (!$roomStmt) {
        throw new Exception('Unable to check room details.');
    }

    $roomStmt->bind_param('i', $room_id);
    $roomStmt->execute();

    $room = $roomStmt->get_result()->fetch_assoc();

    if (!$room) {
        throw new Exception('Room not found.');
    }

    /* ================= PRICE CALCULATION ================= */

    $nights = (int)$inDate->diff($outDate)->days;

    if ($nights <= 0) {
        throw new Exception('Invalid booking duration.');
    }

    $roomPrice = (float)$room['price'];

    if ($roomPrice <= 0) {
        throw new Exception('Invalid room price.');
    }

    $totalAmount = round($roomPrice * $nights, 2);
    $amountPaise = (int)round($totalAmount * 100);

    if ($amountPaise <= 0) {
        throw new Exception('Invalid booking amount.');
    }

    /* ================= FINAL AVAILABILITY CHECK ================= */

    /*
       Confirmed bookings always block the dates.

       Pending bookings block dates for 15 minutes.
       Old abandoned pending bookings automatically expire.
    */

    $availability = $conn->prepare("
        SELECT id
        FROM orders
        WHERE room_id = ?
          AND id <> 0
          AND booking_date < ?
          AND check_out > ?
          AND (
              LOWER(booking_status) = 'confirmed'
              OR (
                  LOWER(booking_status) = 'pending'
                  AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
              )
          )
        LIMIT 1
    ");

    if (!$availability) {
        throw new Exception('Unable to verify room availability.');
    }

    $availability->bind_param('iss', $room_id, $check_out, $check_in);
    $availability->execute();

    if ($availability->get_result()->num_rows > 0) {
        throw new Exception('This room is already reserved for the selected dates. Please choose different dates.');
    }

    /* ================= CREATE RAZORPAY ORDER ================= */

    $receipt = 'HLX_' . time() . '_' . $user_id . '_' . bin2hex(random_bytes(3));

    $razorOrder = $api->order->create([
        'receipt' => $receipt,
        'amount' => $amountPaise,
        'currency' => 'INR'
    ]);

    $razorpayOrderId = $razorOrder['id'];

    if (empty($razorpayOrderId)) {
        throw new Exception('Unable to create payment order.');
    }

    /* ================= INSERT PENDING BOOKING ================= */

    $insert = $conn->prepare("
        INSERT INTO orders (
            user_id,
            user_name,
            email,
            room_id,
            booking_date,
            check_out,
            booking_time,
            amount,
            payment_method,
            razorpay_order_id,
            booking_status
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'razorpay', ?, 'pending')
    ");

    if (!$insert) {
        throw new Exception('Unable to prepare booking.');
    }

    $insert->bind_param(
        'ississsds',
        $user_id,
        $name,
        $email,
        $room_id,
        $check_in,
        $check_out,
        $time,
        $totalAmount,
        $razorpayOrderId
    );

    if (!$insert->execute()) {
        throw new Exception('Unable to save booking.');
    }

    $bookingId = (int)$insert->insert_id;

    /* ================= COMMIT ================= */

    $conn->commit();

    /* ================= SAVE SESSION ================= */

    $_SESSION['booking'] = [
        'order_id' => $bookingId,
        'razorpay_order_id' => $razorpayOrderId,
        'user_id' => $user_id,
        'room_id' => $room_id,
        'check_in' => $check_in,
        'check_out' => $check_out,
        'time' => $time,
        'amount' => $totalAmount,
        'email' => $email,
        'name' => $name
    ];

    /* ================= RESPONSE ================= */

    createOrderResponse([
        'success' => true,
        'order_id' => $razorpayOrderId,
        'amount' => $amountPaise,
        'key' => $razorpay['key_id']
    ]);

} catch (Throwable $e) {

    if (isset($conn) && $conn->connect_errno === 0) {
        try {
            $conn->rollback();
        } catch (Throwable $ignored) {
        }
    }

    error_log('HotelLux create_order.php: ' . $e->getMessage());

    createOrderResponse([
        'error' => $e instanceof Exception
            ? $e->getMessage()
            : 'Unable to create booking. Please try again.'
    ], 400);
}
?>
