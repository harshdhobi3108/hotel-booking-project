
<?php

require_once __DIR__ . "/includes/config.php";

header("Content-Type: application/json; charset=UTF-8");
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");

error_reporting(E_ALL);
ini_set("display_errors", "0");

/* =========================================
   JSON RESPONSE
========================================= */

function sendResponse($available, $message = "")
{
    echo json_encode([
        "available" => $available,
        "message" => $message
    ]);
    exit;
}

try {

    /* =========================================
       READ JSON REQUEST
    ========================================= */

    $raw = file_get_contents("php://input");
    $data = json_decode($raw, true);

    if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
        sendResponse(false, "Invalid request format.");
    }

    $room_id = isset($data["room_id"])
        ? (int) $data["room_id"]
        : 0;

    $check_in = trim($data["check_in"] ?? "");
    $check_out = trim($data["check_out"] ?? "");

    /* =========================================
       REQUIRED FIELD VALIDATION
    ========================================= */

    if ($room_id <= 0 || $check_in === "" || $check_out === "") {
        sendResponse(false, "Please provide all required booking details.");
    }

    /* =========================================
       STRICT DATE VALIDATION
    ========================================= */

    $checkInDate = DateTime::createFromFormat("!Y-m-d", $check_in);
    $checkOutDate = DateTime::createFromFormat("!Y-m-d", $check_out);

    if (
        !$checkInDate ||
        !$checkOutDate ||
        $checkInDate->format("Y-m-d") !== $check_in ||
        $checkOutDate->format("Y-m-d") !== $check_out
    ) {
        sendResponse(false, "Invalid booking dates.");
    }

    if ($checkOutDate <= $checkInDate) {
        sendResponse(false, "Check-out date must be after check-in date.");
    }

    /* =========================================
       VERIFY ROOM EXISTS
    ========================================= */

    $roomStmt = $conn->prepare("
        SELECT id
        FROM rooms
        WHERE id = ?
        LIMIT 1
    ");

    if (!$roomStmt) {
        throw new Exception("Room query preparation failed.");
    }

    $roomStmt->bind_param("i", $room_id);
    $roomStmt->execute();

    $roomResult = $roomStmt->get_result();

    if ($roomResult->num_rows === 0) {
        $roomStmt->close();

        sendResponse(false, "Selected room does not exist.");
    }

    $roomStmt->close();

    /* =========================================
       CHECK CONFIRMED BOOKING OVERLAP

       Check-in: inclusive
       Check-out: exclusive
    ========================================= */

    $bookingStmt = $conn->prepare("
        SELECT id
        FROM orders
        WHERE room_id = ?
          AND LOWER(TRIM(booking_status)) = 'confirmed'
          AND booking_date < ?
          AND check_out > ?
        LIMIT 1
    ");

    if (!$bookingStmt) {
        throw new Exception("Booking availability query preparation failed.");
    }

    $bookingStmt->bind_param(
        "iss",
        $room_id,
        $check_out,
        $check_in
    );

    $bookingStmt->execute();

    $bookingResult = $bookingStmt->get_result();

    $hasBookingConflict = ($bookingResult->num_rows > 0);

    $bookingStmt->close();

    if ($hasBookingConflict) {
        sendResponse(
            false,
            "This room is already booked for the selected dates. Please choose different dates."
        );
    }

    /* =========================================
       CHECK MAINTENANCE OVERLAP

       Includes:
       - Room-specific maintenance
       - Property-wide maintenance (room_id IS NULL)

       Excludes:
       - Completed requests
       - Cancelled requests
       - Requests without a scheduled start

       Check-out date is exclusive.
    ========================================= */

    $maintenanceStmt = $conn->prepare("
        SELECT id, request_code, title
        FROM maintenance_requests
        WHERE
            (room_id = ? OR room_id IS NULL)

            AND status NOT IN ('completed', 'cancelled')

            AND scheduled_start IS NOT NULL

            AND DATE(scheduled_start) < ?

            AND (
                scheduled_end IS NULL
                OR DATE(scheduled_end) >= ?
            )

        LIMIT 1
    ");

    if (!$maintenanceStmt) {
        throw new Exception("Maintenance availability query preparation failed.");
    }

    $maintenanceStmt->bind_param(
        "iss",
        $room_id,
        $check_out,
        $check_in
    );

    $maintenanceStmt->execute();

    $maintenanceResult = $maintenanceStmt->get_result();

    $maintenanceConflict = $maintenanceResult->fetch_assoc();

    $maintenanceStmt->close();

    if ($maintenanceConflict) {

        sendResponse(
            false,
            "This room is unavailable due to scheduled maintenance during your selected stay. Please choose different dates."
        );
    }

    /* =========================================
       ROOM AVAILABLE
    ========================================= */

    sendResponse(
        true,
        "Room is available for the selected dates."
    );

} catch (Throwable $e) {

    error_log(
        "HotelLux availability error: " . $e->getMessage()
    );

    sendResponse(
        false,
        "Unable to check room availability right now. Please try again."
    );
}
