
<?php

require __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/invoice.php';

use Razorpay\Api\Api;
use Razorpay\Api\Errors\SignatureVerificationError;

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

error_reporting(E_ALL);
ini_set('display_errors', '0');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* =========================================
   JSON RESPONSE
========================================= */

function verifyResponse($data, $code = 200)
{
    http_response_code($code);
    echo json_encode($data);
    exit;
}

$transactionStarted = false;
$committed = false;

try {

    /* =========================================
       SESSION VALIDATION
    ========================================= */

    $user_id = (int)(
        $_SESSION['user_id']
        ?? $_SESSION['id']
        ?? 0
    );

    if ($user_id <= 0) {
        verifyResponse([
            'status' => 'error',
            'message' => 'Unauthorized. Please log in again.'
        ], 401);
    }

    /* =========================================
       INPUT VALIDATION
    ========================================= */

    $data = json_decode(
        file_get_contents('php://input'),
        true
    );

    if (!is_array($data)) {
        verifyResponse([
            'status' => 'error',
            'message' => 'Invalid payment verification request.'
        ], 400);
    }

    $razorpayOrderId = trim(
        $data['razorpay_order_id'] ?? ''
    );

    $razorpayPaymentId = trim(
        $data['razorpay_payment_id'] ?? ''
    );

    $razorpaySignature = trim(
        $data['razorpay_signature'] ?? ''
    );

    if (
        $razorpayOrderId === '' ||
        $razorpayPaymentId === '' ||
        $razorpaySignature === ''
    ) {
        verifyResponse([
            'status' => 'error',
            'message' => 'Incomplete payment verification details.'
        ], 400);
    }

    /* =========================================
       RAZORPAY CONFIGURATION
    ========================================= */

    if (
        empty($razorpay['key_id']) ||
        empty($razorpay['secret'])
    ) {
        throw new Exception(
            'Payment gateway configuration is missing.'
        );
    }

    $api = new Api(
        $razorpay['key_id'],
        $razorpay['secret']
    );

    /* =========================================
       VERIFY RAZORPAY SIGNATURE
    ========================================= */

    $api->utility->verifyPaymentSignature([
        'razorpay_order_id' => $razorpayOrderId,
        'razorpay_payment_id' => $razorpayPaymentId,
        'razorpay_signature' => $razorpaySignature
    ]);

    /* =========================================
       FETCH PAYMENT FROM RAZORPAY
    ========================================= */

    $payment = $api->payment->fetch(
        $razorpayPaymentId
    );

    if ($payment->status !== 'captured') {
        throw new Exception(
            'Payment has not been captured. Booking is not confirmed.'
        );
    }

    if (
        $payment->order_id !== $razorpayOrderId ||
        strtoupper($payment->currency) !== 'INR'
    ) {
        throw new Exception(
            'Payment details do not match the booking.'
        );
    }

    /* =========================================
       CHECK EXISTING PAYMENT
       IDEMPOTENCY PROTECTION
    ========================================= */

    $existingPayment = $conn->prepare("
        SELECT
            p.id,
            p.order_id,
            p.user_id,
            p.payment_status,
            o.booking_status
        FROM payments p
        JOIN orders o ON o.id = p.order_id
        WHERE p.razorpay_payment_id = ?
        LIMIT 1
    ");

    if (!$existingPayment) {
        throw new Exception(
            'Unable to verify existing payment.'
        );
    }

    $existingPayment->bind_param(
        's',
        $razorpayPaymentId
    );

    $existingPayment->execute();

    $existing = $existingPayment
        ->get_result()
        ->fetch_assoc();

    $existingPayment->close();

    if ($existing) {

        if (
            (int)$existing['user_id'] !== $user_id ||
            strtolower($existing['payment_status']) !== 'paid'
        ) {
            throw new Exception(
                'This payment is already associated with another transaction.'
            );
        }

        if (
            strtolower($existing['booking_status']) === 'confirmed'
        ) {
            verifyResponse([
                'success' => true,
                'status' => 'success',
                'message' => 'Booking has already been confirmed.'
            ]);
        }

        if (
            strtolower($existing['booking_status']) === 'refund_required'
        ) {
            verifyResponse([
                'success' => true,
                'status' => 'refund_required',
                'message' => 'Payment was received, but the room could not be reserved. Refund processing is required.'
            ]);
        }

        throw new Exception(
            'This payment has already been recorded. Please contact HotelLux for assistance.'
        );
    }

    /* =========================================
       DATABASE TRANSACTION
    ========================================= */

    $conn->begin_transaction();
    $transactionStarted = true;

    /* =========================================
       FETCH EXACT BOOKING
    ========================================= */

    $bookingStmt = $conn->prepare("
        SELECT
            id,
            user_id,
            user_name,
            email,
            room_id,
            booking_date,
            check_out,
            booking_time,
            amount,
            booking_status,
            razorpay_order_id
        FROM orders
        WHERE razorpay_order_id = ?
          AND user_id = ?
        LIMIT 1
        FOR UPDATE
    ");

    if (!$bookingStmt) {
        throw new Exception(
            'Unable to verify booking record.'
        );
    }

    $bookingStmt->bind_param(
        'si',
        $razorpayOrderId,
        $user_id
    );

    $bookingStmt->execute();

    $booking = $bookingStmt
        ->get_result()
        ->fetch_assoc();

    $bookingStmt->close();

    if (!$booking) {
        throw new Exception(
            'No matching booking was found for this payment.'
        );
    }

    $orderId = (int)$booking['id'];
    $roomId = (int)$booking['room_id'];
    $amount = (float)$booking['amount'];

    $expectedPaise = (int)round(
        $amount * 100
    );

    /* =========================================
       PAYMENT AMOUNT VALIDATION
    ========================================= */

    if ((int)$payment->amount !== $expectedPaise) {
        throw new Exception(
            'Payment amount does not match the booking amount.'
        );
    }

    if (
        strtolower($booking['booking_status']) !== 'pending'
    ) {
        throw new Exception(
            'This booking is no longer pending payment.'
        );
    }

    /* =========================================
       LOCK ROOM
    ========================================= */

    $roomLock = $conn->prepare("
        SELECT id
        FROM rooms
        WHERE id = ?
        FOR UPDATE
    ");

    if (!$roomLock) {
        throw new Exception(
            'Unable to lock the selected room.'
        );
    }

    $roomLock->bind_param(
        'i',
        $roomId
    );

    $roomLock->execute();

    $roomExists = $roomLock
        ->get_result()
        ->fetch_assoc();

    $roomLock->close();

    if (!$roomExists) {
        throw new Exception(
            'The booked room no longer exists.'
        );
    }

    /* =========================================
       FINAL BOOKING AVAILABILITY CHECK

       Exclude this booking itself.

       Other confirmed bookings and active
       15-minute pending holds block the dates.

       Check-in: inclusive
       Check-out: exclusive
    ========================================= */

    $conflictStmt = $conn->prepare("
        SELECT id
        FROM orders
        WHERE room_id = ?
          AND id <> ?
          AND booking_date < ?
          AND check_out > ?
          AND (
              LOWER(TRIM(booking_status)) = 'confirmed'

              OR (
                  LOWER(TRIM(booking_status)) = 'pending'
                  AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
              )
          )
        LIMIT 1
    ");

    if (!$conflictStmt) {
        throw new Exception(
            'Unable to perform final booking availability check.'
        );
    }

    $conflictStmt->bind_param(
        'iiss',
        $roomId,
        $orderId,
        $booking['check_out'],
        $booking['booking_date']
    );

    $conflictStmt->execute();

    $conflict = $conflictStmt
        ->get_result()
        ->fetch_assoc();

    $conflictStmt->close();

    /* =========================================
       FINAL MAINTENANCE AVAILABILITY CHECK

       Includes:
       - Room-specific maintenance
       - Property-wide maintenance

       Excludes:
       - Completed maintenance
       - Cancelled maintenance
       - Requests without scheduled start

       Check-out date is exclusive.
    ========================================= */

    $maintenanceStmt = $conn->prepare("
        SELECT
            id,
            request_code,
            title
        FROM maintenance_requests
        WHERE
            (room_id = ? OR room_id IS NULL)

            AND LOWER(TRIM(status)) NOT IN (
                'completed',
                'cancelled'
            )

            AND scheduled_start IS NOT NULL

            AND DATE(scheduled_start) < ?

            AND (
                scheduled_end IS NULL
                OR DATE(scheduled_end) >= ?
            )

        LIMIT 1
        FOR UPDATE
    ");

    if (!$maintenanceStmt) {
        throw new Exception(
            'Unable to perform final maintenance availability check.'
        );
    }

    $maintenanceStmt->bind_param(
        'iss',
        $roomId,
        $booking['check_out'],
        $booking['booking_date']
    );

    $maintenanceStmt->execute();

    $maintenanceConflict = $maintenanceStmt
        ->get_result()
        ->fetch_assoc();

    $maintenanceStmt->close();

    /* =========================================
       RECORD CAPTURED PAYMENT

       Even if the room becomes unavailable,
       the captured payment must be recorded.
    ========================================= */

    $paymentInsert = $conn->prepare("
        INSERT INTO payments (
            order_id,
            user_id,
            amount,
            payment_method,
            razorpay_payment_id,
            payment_status
        )
        VALUES (
            ?, ?, ?, 'razorpay', ?, 'paid'
        )
    ");

    if (!$paymentInsert) {
        throw new Exception(
            'Unable to prepare payment record.'
        );
    }

    $paymentInsert->bind_param(
        'iids',
        $orderId,
        $user_id,
        $amount,
        $razorpayPaymentId
    );

    if (!$paymentInsert->execute()) {
        throw new Exception(
            'Unable to save payment record.'
        );
    }

    $paymentInsert->close();

    /* =========================================
       HANDLE BOOKING CONFLICT OR MAINTENANCE

       Payment is captured, but booking cannot
       be confirmed. Mark for refund handling.
    ========================================= */

    if ($conflict || $maintenanceConflict) {

        $refundStatus = $conn->prepare("
            UPDATE orders
            SET booking_status = 'refund_required',
                payment_method = 'razorpay'
            WHERE id = ?
              AND user_id = ?
              AND booking_status = 'pending'
        ");

        if (!$refundStatus) {
            throw new Exception(
                'Unable to update refund status.'
            );
        }

        $refundStatus->bind_param(
            'ii',
            $orderId,
            $user_id
        );

        if (
            !$refundStatus->execute() ||
            $refundStatus->affected_rows !== 1
        ) {
            throw new Exception(
                'Unable to mark booking for refund.'
            );
        }

        $refundStatus->close();

        /* Commit payment and refund-required status. */

        $conn->commit();
        $committed = true;

        unset($_SESSION['booking']);

        verifyResponse([
            'success' => true,
            'status' => 'refund_required',
            'message' => 'Payment was received, but the room became unavailable. Please contact HotelLux for refund assistance.'
        ]);
    }

    /* =========================================
       CONFIRM BOOKING
    ========================================= */

    $confirm = $conn->prepare("
        UPDATE orders
        SET booking_status = 'confirmed',
            payment_method = 'razorpay'
        WHERE id = ?
          AND user_id = ?
          AND razorpay_order_id = ?
          AND booking_status = 'pending'
    ");

    if (!$confirm) {
        throw new Exception(
            'Unable to prepare booking confirmation.'
        );
    }

    $confirm->bind_param(
        'iis',
        $orderId,
        $user_id,
        $razorpayOrderId
    );

    if (
        !$confirm->execute() ||
        $confirm->affected_rows !== 1
    ) {
        throw new Exception(
            'Unable to confirm booking.'
        );
    }

    $confirm->close();

    /*
       Do not update rooms.status to booked.
       Availability is calculated from date-overlapping bookings.
    */

    /* =========================================
       FETCH CONFIRMED BOOKING DETAILS
    ========================================= */

    $detailsStmt = $conn->prepare("
        SELECT
            o.*,
            r.name AS room_name
        FROM orders o
        JOIN rooms r ON r.id = o.room_id
        WHERE o.id = ?
        LIMIT 1
    ");

    if (!$detailsStmt) {
        throw new Exception(
            'Unable to retrieve confirmed booking details.'
        );
    }

    $detailsStmt->bind_param(
        'i',
        $orderId
    );

    $detailsStmt->execute();

    $order = $detailsStmt
        ->get_result()
        ->fetch_assoc();

    $detailsStmt->close();

    if (!$order) {
        throw new Exception(
            'Unable to retrieve confirmed booking details.'
        );
    }

    /* =========================================
       COMMIT DATABASE
    ========================================= */

    $conn->commit();
    $committed = true;

    unset($_SESSION['booking']);

    /* =========================================
       GENERATE INVOICE
    ========================================= */

    $invoicePath = null;

    try {

        $invoicePath = generateInvoice(
            $conn,
            $orderId,
            false
        );

    } catch (Throwable $invoiceError) {

        error_log(
            'HotelLux invoice error: '
            . $invoiceError->getMessage()
        );
    }

    /* =========================================
       SEND CONFIRMATION EMAIL
    ========================================= */

    try {

        $safeName = htmlspecialchars(
            $order['user_name'] ?? 'Guest',
            ENT_QUOTES,
            'UTF-8'
        );

        $safeRoom = htmlspecialchars(
            $order['room_name'] ?? 'Room',
            ENT_QUOTES,
            'UTF-8'
        );

        $safeBookingId = (int)$order['id'];

        $safeCheckIn = htmlspecialchars(
            $order['booking_date'],
            ENT_QUOTES,
            'UTF-8'
        );

        $safeCheckOut = htmlspecialchars(
            $order['check_out'],
            ENT_QUOTES,
            'UTF-8'
        );

        $subject = 'Booking Confirmed - HotelLux';

        $body = '
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Booking Confirmed</title>
</head>
<body style="margin:0;padding:0;background:#f4f5f7;font-family:Arial,Helvetica,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="padding:30px 15px;background:#f4f5f7;">
<tr><td align="center">
<table width="680" cellpadding="0" cellspacing="0" style="max-width:680px;background:#ffffff;border-radius:18px;overflow:hidden;">
<tr>
<td style="padding:38px 30px;background:linear-gradient(135deg,#17243a,#7653a3);text-align:center;color:#ffffff;">
<h1 style="margin:0;font-size:36px;">HotelLux</h1>
<p style="margin:12px 0 0;font-size:16px;">Your Booking is Confirmed</p>
</td>
</tr>
<tr>
<td style="padding:35px 30px;color:#222;">
<p style="font-size:22px;margin:0 0 20px;font-weight:700;">Hello ' . $safeName . '</p>
<p style="font-size:15px;line-height:1.8;color:#555;">
Thank you for choosing HotelLux. We are delighted to confirm your reservation. Your invoice is attached to this email.
</p>
<table width="100%" cellpadding="14" cellspacing="0" style="border-collapse:collapse;border:1px solid #eeeeee;">
<tr style="background:#fafafa;"><td><strong>Booking ID</strong></td><td>#' . $safeBookingId . '</td></tr>
<tr><td><strong>Room</strong></td><td>' . $safeRoom . '</td></tr>
<tr style="background:#fafafa;"><td><strong>Check-in</strong></td><td>' . $safeCheckIn . '</td></tr>
<tr><td><strong>Check-out</strong></td><td>' . $safeCheckOut . '</td></tr>
<tr style="background:#fafafa;"><td><strong>Amount Paid</strong></td><td style="font-weight:700;color:#16a34a;">₹' . number_format($amount, 2) . '</td></tr>
</table>
<p style="margin:28px 0 0;font-size:14px;color:#666;line-height:1.7;">
We look forward to welcoming you and making your stay memorable.
</p>
</td>
</tr>
<tr>
<td style="background:#fafafa;padding:22px;text-align:center;color:#888;font-size:13px;">
© 2026 HotelLux. All Rights Reserved.
</td>
</tr>
</table>
</td></tr>
</table>
</body>
</html>';

        if (!empty($order['email'])) {

            sendHotelMail(
                $order['email'],
                $subject,
                $body,
                $invoicePath
            );
        }

    } catch (Throwable $mailError) {

        error_log(
            'HotelLux confirmation email error: '
            . $mailError->getMessage()
        );
    }

    /* =========================================
       SUCCESS RESPONSE
    ========================================= */

    verifyResponse([
        'success' => true,
        'status' => 'success',
        'message' => 'Booking confirmed successfully.'
    ]);

} catch (SignatureVerificationError $e) {

    if ($transactionStarted && !$committed) {
        $conn->rollback();
    }

    error_log(
        'HotelLux Razorpay signature error: '
        . $e->getMessage()
    );

    verifyResponse([
        'status' => 'error',
        'message' => 'Payment signature verification failed.'
    ], 400);

} catch (Throwable $e) {

    if ($transactionStarted && !$committed) {
        $conn->rollback();
    }

    error_log(
        'HotelLux verify_payment.php: '
        . $e->getMessage()
    );

    verifyResponse([
        'status' => 'error',
        'message' => $e instanceof Exception
            ? $e->getMessage()
            : 'Payment verification failed. Please contact HotelLux if money was deducted.'
    ], 400);
}

?>
