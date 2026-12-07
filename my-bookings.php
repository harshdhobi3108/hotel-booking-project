<?php
require_once("includes/config.php");

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header("Location: auth/login.php");
    exit();
}

date_default_timezone_set('Asia/Kolkata');

$user_id = (int) $_SESSION['user_id'];

/* =========================================
   HELPERS
========================================= */

if (!function_exists('hl_e')) {
    function hl_e($value) {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

/*
 * Redirect to the exact current page.
 * This avoids 404 errors caused by hardcoded relative paths.
 */
function hl_stay_redirect($type, $message) {

    $allowedTypes = ['stay_success', 'stay_error'];

    if (!in_array($type, $allowedTypes, true)) {
        $type = 'stay_error';
        $message = 'Invalid request response.';
    }

    $currentPage = $_SERVER['SCRIPT_NAME'] ?? '';

    if (empty($currentPage)) {
        $currentPage = '/my-booking.php';
    }

    $redirectUrl = $currentPage . '?' . http_build_query([
        $type => $message
    ]);

    header('Location: ' . $redirectUrl, true, 303);
    exit();
}

if (empty($_SESSION['stay_csrf_token'])) {
    $_SESSION['stay_csrf_token'] = bin2hex(random_bytes(32));
}

$stayCsrfToken = $_SESSION['stay_csrf_token'];

/* =========================================
   ONLINE CHECK-IN / CHECK-OUT REQUESTS
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['stay_action'])) {

    $action = trim((string)$_POST['stay_action']);
    $postedToken = (string)($_POST['stay_csrf_token'] ?? '');

    if (
        empty($postedToken) ||
        !hash_equals($_SESSION['stay_csrf_token'], $postedToken)
    ) {
        hl_stay_redirect('stay_error', 'Your session expired. Please refresh and try again.');
    }

    $orderId = filter_var(
        $_POST['order_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    if (!$orderId || $orderId < 1) {
        hl_stay_redirect('stay_error', 'Invalid reservation selected.');
    }

    if (!in_array($action, ['checkin', 'checkout'], true)) {
        hl_stay_redirect('stay_error', 'Invalid stay request.');
    }

    $expectedArrival = '';
    $guestCount = 1;
    $specialRequests = '';
    $checkoutNotes = '';

    if ($action === 'checkin') {

        $expectedArrival = trim(
            (string)($_POST['expected_arrival_time'] ?? '')
        );

        $guestCount = filter_var(
            $_POST['guest_count'] ?? 1,
            FILTER_VALIDATE_INT
        );

        $specialRequests = trim(
            (string)($_POST['checkin_special_requests'] ?? '')
        );

        if (
            !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $expectedArrival)
        ) {
            hl_stay_redirect('stay_error', 'Please select a valid expected arrival time.');
        }

        if ($guestCount === false || $guestCount < 1 || $guestCount > 20) {
            hl_stay_redirect('stay_error', 'Guest count must be between 1 and 20.');
        }

        if (mb_strlen($specialRequests) > 2000) {
            hl_stay_redirect('stay_error', 'Special requests cannot exceed 2000 characters.');
        }
    }

    if ($action === 'checkout') {

        $checkoutNotes = trim(
            (string)($_POST['checkout_request_notes'] ?? '')
        );

        if (mb_strlen($checkoutNotes) > 2000) {
            hl_stay_redirect('stay_error', 'Checkout notes cannot exceed 2000 characters.');
        }
    }

    try {

        $conn->begin_transaction();

        /* ---------------------------------
           LOCK AND VERIFY CUSTOMER BOOKING
        --------------------------------- */

        $bookingStmt = $conn->prepare("
            SELECT id, booking_status
            FROM orders
            WHERE id = ?
              AND user_id = ?
            LIMIT 1
            FOR UPDATE
        ");

        if (!$bookingStmt) {
            throw new Exception('Unable to verify reservation.');
        }

        $bookingStmt->bind_param("ii", $orderId, $user_id);
        $bookingStmt->execute();

        $bookingResult = $bookingStmt->get_result();
        $customerBooking = $bookingResult->fetch_assoc();

        $bookingStmt->close();

        if (!$customerBooking) {
            throw new Exception('Reservation not found.');
        }

        if (strtolower(trim($customerBooking['booking_status'] ?? '')) !== 'confirmed') {
            throw new Exception('Only confirmed reservations can use online check-in and checkout.');
        }

        /* ---------------------------------
           CREATE WORKFLOW ROW IF MISSING
        --------------------------------- */

        $createWorkflow = $conn->prepare("
            INSERT IGNORE INTO booking_stay_workflows
                (order_id, checkin_status, checkout_status)
            VALUES
                (?, 'not_requested', 'not_requested')
        ");

        if (!$createWorkflow) {
            throw new Exception('Unable to initialize stay workflow.');
        }

        $createWorkflow->bind_param("i", $orderId);
        $createWorkflow->execute();
        $createWorkflow->close();

        /* ---------------------------------
           LOCK WORKFLOW
        --------------------------------- */

        $workflowStmt = $conn->prepare("
            SELECT
                checkin_status,
                checkout_status,
                actual_checkin_at,
                actual_checkout_at
            FROM booking_stay_workflows
            WHERE order_id = ?
            LIMIT 1
            FOR UPDATE
        ");

        if (!$workflowStmt) {
            throw new Exception('Unable to load stay workflow.');
        }

        $workflowStmt->bind_param("i", $orderId);
        $workflowStmt->execute();

        $workflowResult = $workflowStmt->get_result();
        $workflow = $workflowResult->fetch_assoc();

        $workflowStmt->close();

        if (!$workflow) {
            throw new Exception('Stay workflow could not be found.');
        }

        $oldStatus = '';
        $newStatus = '';
        $logAction = '';
        $logDescription = '';

        /* =================================
           CUSTOMER CHECK-IN REQUEST
        ================================= */

        if ($action === 'checkin') {

            $oldStatus = strtolower(
                trim($workflow['checkin_status'] ?? 'not_requested')
            );

            $actualCheckin = $workflow['actual_checkin_at'] ?? null;

            if (!in_array($oldStatus, ['not_requested', 'rejected'], true)) {
                throw new Exception('A check-in request is already being processed or completed.');
            }

            if (!empty($actualCheckin)) {
                throw new Exception('You have already checked in.');
            }

            $newStatus = 'requested';

            $updateStmt = $conn->prepare("
                UPDATE booking_stay_workflows
                SET
                    checkin_status = 'requested',
                    expected_arrival_time = ?,
                    guest_count = ?,
                    checkin_special_requests = ?,
                    checkin_requested_at = NOW()
                WHERE order_id = ?
            ");

            if (!$updateStmt) {
                throw new Exception('Unable to submit check-in request.');
            }

            $updateStmt->bind_param(
                "sisi",
                $expectedArrival,
                $guestCount,
                $specialRequests,
                $orderId
            );

            $updateStmt->execute();
            $updateStmt->close();

            $logAction = 'checkin_requested';

            $logDescription = 'Customer submitted an online check-in request.';
        }

        /* =================================
           CUSTOMER CHECK-OUT REQUEST
        ================================= */

        if ($action === 'checkout') {

            $checkinStatus = strtolower(
                trim($workflow['checkin_status'] ?? 'not_requested')
            );

            $oldStatus = strtolower(
                trim($workflow['checkout_status'] ?? 'not_requested')
            );

            if (
                $checkinStatus !== 'checked_in' ||
                empty($workflow['actual_checkin_at'])
            ) {
                throw new Exception('Checkout can only be requested after staff confirms your check-in.');
            }

            if (!in_array($oldStatus, ['not_requested', 'rejected'], true)) {
                throw new Exception('A checkout request is already being processed or completed.');
            }

            if (!empty($workflow['actual_checkout_at'])) {
                throw new Exception('This reservation has already been checked out.');
            }

            $newStatus = 'requested';

            $updateStmt = $conn->prepare("
                UPDATE booking_stay_workflows
                SET
                    checkout_status = 'requested',
                    checkout_request_notes = ?,
                    checkout_requested_at = NOW()
                WHERE order_id = ?
            ");

            if (!$updateStmt) {
                throw new Exception('Unable to submit checkout request.');
            }

            $updateStmt->bind_param(
                "si",
                $checkoutNotes,
                $orderId
            );

            $updateStmt->execute();
            $updateStmt->close();

            $logAction = 'checkout_requested';

            $logDescription = 'Customer submitted an online checkout request.';
        }

        /* ---------------------------------
           SAVE AUDIT LOG
        --------------------------------- */

        $actorType = 'customer';
        $actorRole = 'customer';

        $logStmt = $conn->prepare("
            INSERT INTO booking_stay_logs (
                order_id,
                actor_type,
                actor_user_id,
                actor_staff_id,
                actor_role,
                action,
                old_status,
                new_status,
                description
            ) VALUES (?, ?, ?, NULL, ?, ?, ?, ?, ?)
        ");

        if (!$logStmt) {
            throw new Exception('Unable to save stay activity.');
        }

        $logStmt->bind_param(
            "isisssss",
            $orderId,
            $actorType,
            $user_id,
            $actorRole,
            $logAction,
            $oldStatus,
            $newStatus,
            $logDescription
        );

        $logStmt->execute();
        $logStmt->close();

        $conn->commit();

        if ($action === 'checkin') {
            hl_stay_redirect(
                'stay_success',
                'Your online check-in request has been submitted successfully. Please wait for staff verification.'
            );
        }

        hl_stay_redirect(
            'stay_success',
            'Your online checkout request has been submitted successfully. Please wait for staff verification.'
        );

    } catch (Throwable $e) {

        try {
            $conn->rollback();
        } catch (Throwable $rollbackError) {
            // Transaction may already be closed.
        }

        error_log('HotelLux stay workflow error: ' . $e->getMessage());

        $safeMessage = $e->getMessage();

        $allowedMessages = [
            'Invalid reservation selected.',
            'Reservation not found.',
            'Only confirmed reservations can use online check-in and checkout.',
            'Unable to verify reservation.',
            'Unable to initialize stay workflow.',
            'Unable to load stay workflow.',
            'Stay workflow could not be found.',
            'A check-in request is already being processed or completed.',
            'You have already checked in.',
            'Unable to submit check-in request.',
            'Checkout can only be requested after staff confirms your check-in.',
            'A checkout request is already being processed or completed.',
            'This reservation has already been checked out.',
            'Unable to submit checkout request.',
            'Unable to save stay activity.'
        ];

        if (
            !in_array($safeMessage, $allowedMessages, true) &&
            strpos($safeMessage, 'Guest count') !== 0 &&
            strpos($safeMessage, 'Special requests') !== 0 &&
            strpos($safeMessage, 'Checkout notes') !== 0 &&
            strpos($safeMessage, 'Please select') !== 0
        ) {
            $safeMessage = 'Unable to process your request. Please try again.';
        }

        hl_stay_redirect('stay_error', $safeMessage);
    }
}

/* =========================================
   FETCH USER BOOKINGS
========================================= */

$query = "
SELECT
    o.*,
    r.name,
    r.location,
    r.price,
    r.image,

    CASE
        WHEN LOWER(TRIM(COALESCE(o.booking_status, 'pending'))) = 'pending'
             AND o.created_at < DATE_SUB(NOW(), INTERVAL 15 MINUTE)
        THEN 1
        ELSE 0
    END AS pending_expired,

    COALESCE(w.checkin_status, 'not_requested') AS stay_checkin_status,
    w.expected_arrival_time AS stay_expected_arrival_time,
    COALESCE(w.guest_count, 1) AS stay_guest_count,
    w.checkin_special_requests AS stay_checkin_special_requests,
    w.checkin_requested_at AS stay_checkin_requested_at,
    w.actual_checkin_at AS stay_actual_checkin_at,
    w.checkin_staff_notes AS stay_checkin_staff_notes,

    COALESCE(w.checkout_status, 'not_requested') AS stay_checkout_status,
    w.checkout_request_notes AS stay_checkout_request_notes,
    w.checkout_requested_at AS stay_checkout_requested_at,
    w.actual_checkout_at AS stay_actual_checkout_at,
    w.checkout_staff_notes AS stay_checkout_staff_notes,

    COALESCE(w.payment_verified, 0) AS stay_payment_verified,
    COALESCE(w.room_cleared, 0) AS stay_room_cleared

FROM orders o

JOIN rooms r
    ON o.room_id = r.id

LEFT JOIN booking_stay_workflows w
    ON w.order_id = o.id

WHERE o.user_id = ?

ORDER BY o.id DESC
";

$stmt = $conn->prepare($query);

if (!$stmt) {
    die("Unable to load bookings. Please try again later.");
}

$stmt->bind_param("i", $user_id);
$stmt->execute();

$result = $stmt->get_result();
$bookings = [];

while ($booking = $result->fetch_assoc()) {
    $bookings[] = $booking;
}

$stmt->close();

/* =========================================
   BOOKING SUMMARY
========================================= */

$totalBookings = count($bookings);
$confirmedBookings = 0;
$cancelledBookings = 0;
$pendingBookings = 0;
$expiredBookings = 0;

foreach ($bookings as $booking) {

    $originalStatus = strtolower(
        trim($booking['booking_status'] ?? 'pending')
    );

    $isExpired = (
        $originalStatus === 'pending' &&
        (int) ($booking['pending_expired'] ?? 0) === 1
    );

    if ($isExpired) {
        $expiredBookings++;
    } elseif ($originalStatus === 'confirmed') {
        $confirmedBookings++;
    } elseif ($originalStatus === 'cancelled') {
        $cancelledBookings++;
    } elseif ($originalStatus === 'pending') {
        $pendingBookings++;
    }
}

include("includes/header.php");
?>

<link rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@500;600;700&display=swap"
rel="stylesheet">

<style>

/* =========================================
   HOTEL LUX - MY RESERVATIONS PREMIUM UI
========================================= */

#hl-bookings {
    --ink: #222337;
    --muted: #85899a;
    --purple: #7656a8;
    --purple-dark: #5d408c;
    --purple-light: #f4f0f9;
    --border: #ebe9ef;
    --surface: #ffffff;
    --background: #f7f6f9;

    min-height: 80vh;
    padding: 0 0 85px;
    background: var(--background);
    color: var(--ink);
    font-family: 'DM Sans', sans-serif;
}

#hl-bookings *,
#hl-bookings *::before,
#hl-bookings *::after {
    box-sizing: border-box;
}

#hl-bookings a {
    text-decoration: none;
}

#hl-bookings button,
#hl-bookings input,
#hl-bookings textarea {
    font-family: inherit;
}

#hl-bookings .container {
    width: min(1280px, calc(100% - 56px));
    margin: auto;
    padding-top: 55px;
}

/* HEADER */

#hl-bookings .page-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 25px;
    margin-bottom: 35px;
}

#hl-bookings .eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    margin-bottom: 15px;
    color: var(--purple);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 2px;
    text-transform: uppercase;
}

#hl-bookings .eyebrow::before {
    content: "";
    width: 25px;
    height: 1px;
    background: var(--purple);
}

#hl-bookings .page-title {
    margin: 0 0 12px;
    font-family: 'Playfair Display', serif;
    font-size: clamp(36px, 4vw, 51px);
    font-weight: 600;
    line-height: 1.12;
    letter-spacing: -1px;
}

#hl-bookings .page-description {
    max-width: 520px;
    margin: 0;
    color: var(--muted);
    font-size: 13px;
    line-height: 1.9;
}

#hl-bookings .browse-btn {
    min-height: 47px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    padding: 0 21px;
    border: 1px solid var(--ink);
    border-radius: 5px;
    background: var(--ink);
    color: #fff;
    font-size: 11px;
    font-weight: 800;
    transition: .25s ease;
    white-space: nowrap;
}

#hl-bookings .browse-btn:hover {
    border-color: var(--purple);
    background: var(--purple);
    color: #fff;
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(91,62,137,.15);
}

/* SUMMARY */

#hl-bookings .overview {
    display: grid;
    grid-template-columns: 1.25fr repeat(4, 1fr);
    overflow: hidden;
    margin-bottom: 25px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: #fff;
    box-shadow: 0 5px 24px rgba(31,29,48,.025);
}

#hl-bookings .overview-main,
#hl-bookings .overview-item {
    min-width: 0;
    min-height: 110px;
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 18px;
}

#hl-bookings .overview-main {
    background: #252438;
    color: #fff;
}

#hl-bookings .main-icon {
    width: 43px;
    height: 43px;
    flex: 0 0 43px;
    display: grid;
    place-items: center;
    border: 1px solid rgba(255,255,255,.15);
    border-radius: 50%;
    color: #d7c5f0;
}

#hl-bookings .overview-main small {
    display: block;
    margin-bottom: 5px;
    color: #b9b4c9;
    font-size: 9px;
    font-weight: 700;
    letter-spacing: 1px;
    text-transform: uppercase;
}

#hl-bookings .overview-main strong {
    font-size: 27px;
    line-height: 1;
}

#hl-bookings .overview-item {
    border-right: 1px solid var(--border);
}

#hl-bookings .overview-item:last-child {
    border-right: 0;
}

#hl-bookings .overview-icon {
    width: 36px;
    height: 36px;
    flex: 0 0 36px;
    display: grid;
    place-items: center;
    border-radius: 50%;
    background: #f4f0f9;
    color: var(--purple);
    font-size: 13px;
}

#hl-bookings .overview-item.confirmed .overview-icon {
    background: #edf7f0;
    color: #39845a;
}

#hl-bookings .overview-item.pending .overview-icon {
    background: #fff6e8;
    color: #b27c29;
}

#hl-bookings .overview-item.cancelled .overview-icon {
    background: #fff0ef;
    color: #c15c58;
}

#hl-bookings .overview-item span {
    display: block;
    margin-bottom: 5px;
    color: var(--muted);
    font-size: 10px;
    font-weight: 600;
}

#hl-bookings .overview-item strong {
    display: block;
    font-size: 23px;
    font-weight: 800;
}

/* PAYMENT NOTICE */

#hl-bookings .notice {
    display: flex;
    align-items: flex-start;
    gap: 13px;
    margin-bottom: 38px;
    padding: 16px 19px;
    border: 1px solid #eee5d4;
    border-left: 3px solid #bd9657;
    border-radius: 5px;
    background: #fffdf8;
}

#hl-bookings .notice-icon {
    width: 31px;
    height: 31px;
    flex: 0 0 31px;
    display: grid;
    place-items: center;
    border-radius: 50%;
    background: #f8f0e2;
    color: #a77a38;
}

#hl-bookings .notice strong {
    display: block;
    margin-bottom: 5px;
    color: #6f532b;
    font-size: 11px;
}

#hl-bookings .notice p {
    margin: 0;
    color: #887b68;
    font-size: 11px;
    line-height: 1.8;
}

/* SECTION HEADING */

#hl-bookings .section-heading {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 15px;
    margin-bottom: 20px;
}

#hl-bookings .section-heading h2 {
    margin: 0;
    font-family: 'Playfair Display', serif;
    font-size: 29px;
    font-weight: 600;
}

#hl-bookings .section-subtitle {
    margin-top: 6px;
    color: var(--muted);
    font-size: 11px;
}

#hl-bookings .booking-count {
    padding: 8px 12px;
    border: 1px solid var(--border);
    border-radius: 4px;
    background: #fff;
    color: #666a7b;
    font-size: 10px;
    font-weight: 800;
    white-space: nowrap;
}

/* SEARCH AND FILTER */

#hl-bookings .toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    margin-bottom: 22px;
}

#hl-bookings .search-box {
    position: relative;
    width: min(340px, 100%);
}

#hl-bookings .search-box i {
    position: absolute;
    top: 50%;
    left: 14px;
    color: #999aaa;
    font-size: 12px;
    transform: translateY(-50%);
}

#hl-bookings .search-box input {
    width: 100%;
    height: 43px;
    padding: 0 14px 0 38px;
    border: 1px solid var(--border);
    border-radius: 5px;
    outline: none;
    background: #fff;
    color: var(--ink);
    font-size: 11px;
    transition: .2s ease;
}

#hl-bookings .search-box input:focus {
    border-color: var(--purple);
    box-shadow: 0 0 0 3px rgba(118,86,168,.07);
}

#hl-bookings .filter-list {
    display: flex;
    flex-wrap: wrap;
    gap: 7px;
}

#hl-bookings .filter-btn {
    min-height: 37px;
    padding: 0 13px;
    border: 1px solid var(--border);
    border-radius: 4px;
    background: #fff;
    color: #74788a;
    font-size: 10px;
    font-weight: 700;
    cursor: pointer;
    transition: .2s ease;
}

#hl-bookings .filter-btn:hover,
#hl-bookings .filter-btn.active {
    border-color: var(--purple);
    background: var(--purple);
    color: #fff;
}

/* BOOKING GRID */

#hl-bookings .booking-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0,1fr));
    gap: 24px;
}

#hl-bookings .booking-card {
    min-width: 0;
    overflow: hidden;
    border: 1px solid #eae8ee;
    border-radius: 8px;
    background: #fff;
    box-shadow: 0 5px 25px rgba(31,29,48,.035);
    transition: transform .25s ease, box-shadow .25s ease;
}

#hl-bookings .booking-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 14px 35px rgba(31,29,48,.075);
}

/* ROOM IMAGE */

#hl-bookings .booking-image {
    height: 245px;
    position: relative;
    overflow: hidden;
    background: #e8e5eb;
}

#hl-bookings .booking-image img {
    width: 100%;
    height: 100%;
    display: block;
    object-fit: cover;
    transition: transform .6s ease;
}

#hl-bookings .booking-card:hover .booking-image img {
    transform: scale(1.04);
}

#hl-bookings .image-overlay {
    position: absolute;
    inset: 0;
    background: linear-gradient(
        180deg,
        rgba(15,15,25,.22),
        transparent 35%,
        rgba(15,15,25,.52)
    );
    pointer-events: none;
}

#hl-bookings .status-badge {
    position: absolute;
    top: 16px;
    right: 16px;
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 9px 12px;
    border: 1px solid rgba(255,255,255,.4);
    border-radius: 4px;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: .5px;
    text-transform: uppercase;
    box-shadow: 0 3px 12px rgba(0,0,0,.08);
}

#hl-bookings .status-confirmed {
    background: #eaf6ee;
    color: #28764a;
}

#hl-bookings .status-cancelled {
    background: #fff0ef;
    color: #b94f4a;
}

#hl-bookings .status-pending {
    background: #fff5e4;
    color: #986a24;
}

#hl-bookings .status-expired {
    background: #edf0f4;
    color: #657083;
}

#hl-bookings .booking-id {
    position: absolute;
    bottom: 16px;
    left: 19px;
    color: #fff;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1px;
    text-shadow: 0 2px 7px rgba(0,0,0,.5);
}

/* BOOKING BODY */

#hl-bookings .booking-body {
    padding: 23px 24px 24px;
}

#hl-bookings .room-name {
    margin: 0 0 8px;
    font-family: 'Playfair Display', serif;
    font-size: 26px;
    font-weight: 600;
    line-height: 1.25;
    overflow-wrap: anywhere;
}

#hl-bookings .room-location {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 20px;
    color: var(--muted);
    font-size: 11px;
    overflow-wrap: anywhere;
}

#hl-bookings .room-location i {
    color: var(--purple);
}

/* STAY INFORMATION */

#hl-bookings .amenities {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    padding-bottom: 19px;
    border-bottom: 1px solid var(--border);
    margin-bottom: 19px;
}

#hl-bookings .amenity {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 7px 10px;
    border: 1px solid #eeecf1;
    border-radius: 3px;
    background: #fbfafc;
    color: #697083;
    font-size: 10px;
    font-weight: 600;
}

#hl-bookings .amenity i {
    color: var(--purple);
}

#hl-bookings .details-heading {
    margin-bottom: 12px;
    font-size: 11px;
    font-weight: 800;
}

#hl-bookings .details-grid {
    display: grid;
    grid-template-columns: repeat(2,minmax(0,1fr));
    gap: 9px;
    margin-bottom: 19px;
}

#hl-bookings .detail-item {
    min-width: 0;
    padding: 13px;
    border: 1px solid #efedf2;
    border-radius: 4px;
    background: #faf9fb;
}

#hl-bookings .detail-label {
    display: block;
    margin-bottom: 7px;
    color: #999aaa;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: .7px;
    text-transform: uppercase;
}

#hl-bookings .detail-value {
    display: block;
    color: var(--ink);
    font-size: 12px;
    font-weight: 700;
    overflow-wrap: anywhere;
}

/* PRICE */

#hl-bookings .price-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 17px 0;
    border-top: 1px solid var(--border);
    border-bottom: 1px solid var(--border);
    margin-bottom: 18px;
}

#hl-bookings .price-label {
    display: block;
    margin-bottom: 5px;
    color: var(--muted);
    font-size: 10px;
    font-weight: 600;
}

#hl-bookings .price-amount {
    color: var(--purple);
    font-size: 25px;
    font-weight: 800;
    letter-spacing: -.5px;
}

#hl-bookings .price-note {
    color: #999aaa;
    font-size: 10px;
    line-height: 1.6;
    text-align: right;
}

/* ACTION BUTTONS */

#hl-bookings .actions {
    display: flex;
    flex-wrap: wrap;
    gap: 9px;
}

#hl-bookings .action-btn {
    min-height: 43px;
    flex: 1;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 10px 13px;
    border: 1px solid transparent;
    border-radius: 4px;
    font-size: 10px;
    font-weight: 800;
    cursor: pointer;
    transition: .2s ease;
}

#hl-bookings .invoice-btn {
    background: var(--ink);
    color: #fff;
}

#hl-bookings .invoice-btn:hover {
    background: var(--purple);
    color: #fff;
}

#hl-bookings .cancel-btn {
    border-color: #ead9d8;
    background: #fff;
    color: #b94f4a;
}

#hl-bookings .cancel-btn:hover {
    border-color: #d9a5a2;
    background: #fff5f4;
}

/* =========================================
   ONLINE STAY WORKFLOW
========================================= */

#hl-bookings .stay-workflow {
    margin-top: 22px;
    padding: 19px;
    border: 1px solid #e9e3f0;
    border-radius: 6px;
    background: #fcfbfe;
}

#hl-bookings .stay-heading {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 7px;
    font-size: 13px;
    font-weight: 800;
}

#hl-bookings .stay-heading i {
    color: var(--purple);
}

#hl-bookings .stay-description {
    margin: 0 0 16px;
    color: var(--muted);
    font-size: 10px;
    line-height: 1.8;
}

#hl-bookings .stay-section {
    padding: 15px 0;
    border-top: 1px solid #ebe7f0;
}

#hl-bookings .stay-section:first-of-type {
    border-top: 0;
}

#hl-bookings .stay-section-title {
    margin-bottom: 11px;
    font-size: 11px;
    font-weight: 800;
}

#hl-bookings .stay-status {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 8px 11px;
    border-radius: 4px;
    font-size: 10px;
    font-weight: 800;
}

#hl-bookings .stay-status.not-requested {
    background: #f0eff3;
    color: #707183;
}

#hl-bookings .stay-status.requested {
    background: #fff5e5;
    color: #986a24;
}

#hl-bookings .stay-status.completed {
    background: #eaf6ee;
    color: #28764a;
}

#hl-bookings .stay-status.rejected {
    background: #fff0ef;
    color: #b94f4a;
}

#hl-bookings .stay-meta {
    margin-top: 10px;
    color: #777b8b;
    font-size: 10px;
    line-height: 1.8;
}

#hl-bookings .stay-meta strong {
    color: var(--ink);
}

#hl-bookings .stay-note {
    margin-top: 11px;
    padding: 11px 12px;
    border-left: 3px solid #b9a3d5;
    border-radius: 3px;
    background: #f5f1fa;
    color: #686176;
    font-size: 10px;
    line-height: 1.8;
    overflow-wrap: anywhere;
}

#hl-bookings .stay-progress {
    display: grid;
    grid-template-columns: repeat(2,minmax(0,1fr));
    gap: 9px;
    margin-top: 13px;
}

#hl-bookings .stay-progress-item {
    padding: 11px;
    border: 1px solid #ebe8ef;
    border-radius: 4px;
    background: #fff;
}

#hl-bookings .stay-progress-item span {
    display: block;
    margin-bottom: 6px;
    color: #999aaa;
    font-size: 9px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .5px;
}

#hl-bookings .stay-progress-item strong {
    display: block;
    color: #626879;
    font-size: 10px;
}

#hl-bookings .stay-form {
    margin-top: 14px;
    padding: 15px;
    border: 1px solid #ebe6f1;
    border-radius: 5px;
    background: #fff;
}

#hl-bookings .stay-form-title {
    margin-bottom: 12px;
    font-size: 11px;
    font-weight: 800;
}

#hl-bookings .stay-form-grid {
    display: grid;
    grid-template-columns: repeat(2,minmax(0,1fr));
    gap: 12px;
}

#hl-bookings .stay-field {
    min-width: 0;
    margin-bottom: 12px;
}

#hl-bookings .stay-field.full {
    grid-column: 1 / -1;
}

#hl-bookings .stay-field label {
    display: block;
    margin-bottom: 7px;
    color: #626879;
    font-size: 10px;
    font-weight: 800;
}

#hl-bookings .stay-input {
    width: 100%;
    min-height: 42px;
    display: block;
    padding: 10px 11px;
    border: 1px solid #e6e2eb;
    border-radius: 4px;
    outline: none;
    background: #fff;
    color: var(--ink);
    font-size: 11px;
}

#hl-bookings .stay-input:focus {
    border-color: var(--purple);
    box-shadow: 0 0 0 3px rgba(118,86,168,.08);
}

#hl-bookings .stay-textarea {
    min-height: 85px;
    resize: vertical;
    line-height: 1.7;
}

#hl-bookings .stay-submit {
    width: 100%;
    min-height: 42px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 10px 14px;
    border: 0;
    border-radius: 4px;
    background: var(--purple);
    color: #fff;
    font-size: 10px;
    font-weight: 800;
    cursor: pointer;
    transition: .2s ease;
}

#hl-bookings .stay-submit:hover {
    background: var(--purple-dark);
}

#hl-bookings .stay-submit:focus-visible {
    outline: 3px solid rgba(118,86,168,.25);
    outline-offset: 2px;
}

#hl-bookings .stay-completed-message {
    margin-top: 10px;
    color: #39845a;
    font-size: 10px;
    line-height: 1.7;
}

/* REVIEW FORM */

#hl-bookings .review-form {
    margin-top: 20px;
    padding: 19px;
    border: 1px solid #eae4f0;
    border-radius: 5px;
    background: #fcfaff;
}

#hl-bookings .review-heading {
    margin-bottom: 6px;
    font-family: 'Playfair Display', serif;
    font-size: 19px;
    font-weight: 600;
}

#hl-bookings .review-description {
    margin-bottom: 13px;
    color: var(--muted);
    font-size: 10px;
    line-height: 1.7;
}

#hl-bookings .star-rating {
    display: flex;
    align-items: center;
    gap: 7px;
    margin: 12px 0 16px;
}

#hl-bookings .star-rating span {
    color: #d9d7df;
    font-size: 27px;
    line-height: 1;
    cursor: pointer;
    transition: .15s ease;
}

#hl-bookings .star-rating span.selected {
    color: #dca83e;
}

#hl-bookings .star-rating span:hover {
    transform: scale(1.12);
}

#hl-bookings .star-rating span:focus-visible {
    outline: 2px solid var(--purple);
    outline-offset: 4px;
}

#hl-bookings .review-textarea {
    width: 100%;
    min-height: 105px;
    display: block;
    padding: 13px;
    border: 1px solid #e7e3eb;
    border-radius: 4px;
    outline: none;
    background: #fff;
    color: var(--ink);
    font-size: 11px;
    line-height: 1.7;
    resize: vertical;
}

#hl-bookings .review-textarea:focus {
    border-color: var(--purple);
    box-shadow: 0 0 0 3px rgba(118,86,168,.08);
}

#hl-bookings .review-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-top: 12px;
}

#hl-bookings .review-counter {
    color: #999aaa;
    font-size: 10px;
}

#hl-bookings .submit-review-btn {
    min-height: 39px;
    padding: 0 16px;
    border: 0;
    border-radius: 4px;
    background: var(--purple);
    color: #fff;
    font-size: 10px;
    font-weight: 800;
    cursor: pointer;
    transition: .2s ease;
}

#hl-bookings .submit-review-btn:hover {
    background: var(--purple-dark);
}

#hl-bookings .submit-review-btn:disabled {
    opacity: .45;
    cursor: not-allowed;
}

/* SAVED REVIEW */

#hl-bookings .rating-result {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-top: 17px;
    color: #6f7483;
    font-size: 11px;
    font-weight: 700;
}

#hl-bookings .rating-result i {
    color: #dca83e;
}

#hl-bookings .saved-review {
    margin-top: 13px;
    padding: 17px;
    border: 1px solid var(--border);
    border-radius: 4px;
    background: #faf9fb;
}

#hl-bookings .saved-review-title {
    margin-bottom: 9px;
    font-size: 11px;
    font-weight: 800;
}

#hl-bookings .saved-review-title i {
    margin-right: 5px;
    color: var(--purple);
}

#hl-bookings .saved-review-stars {
    margin-bottom: 9px;
    color: #dca83e;
    font-size: 15px;
    letter-spacing: 2px;
}

#hl-bookings .saved-review-text {
    color: #626879;
    font-size: 11px;
    line-height: 1.8;
    overflow-wrap: anywhere;
}

#hl-bookings .saved-review-date {
    padding-top: 10px;
    border-top: 1px solid var(--border);
    margin-top: 12px;
    color: #999aaa;
    font-size: 9px;
}

/* EMPTY STATE */

#hl-bookings .empty-state {
    padding: 75px 25px;
    border: 1px solid var(--border);
    border-radius: 7px;
    background: #fff;
    text-align: center;
    box-shadow: 0 5px 25px rgba(31,29,48,.025);
}

#hl-bookings .empty-icon {
    width: 75px;
    height: 75px;
    display: grid;
    place-items: center;
    margin: 0 auto 22px;
    border: 1px solid #e9e0f1;
    border-radius: 50%;
    background: var(--purple-light);
    color: var(--purple);
    font-size: 24px;
}

#hl-bookings .empty-state h2 {
    margin: 0 0 10px;
    font-family: 'Playfair Display', serif;
    font-size: 31px;
    font-weight: 600;
}

#hl-bookings .empty-state p {
    max-width: 410px;
    margin: 0 auto 24px;
    color: var(--muted);
    font-size: 12px;
    line-height: 1.8;
}

#hl-bookings .empty-state .browse-btn {
    display: inline-flex;
}

/* NO SEARCH RESULTS */

#hl-bookings .no-results {
    display: none;
    padding: 45px 20px;
    border: 1px solid var(--border);
    border-radius: 6px;
    background: #fff;
    text-align: center;
}

#hl-bookings .no-results i {
    margin-bottom: 13px;
    color: var(--purple);
    font-size: 26px;
}

#hl-bookings .no-results h3 {
    margin: 0 0 7px;
    font-family: 'Playfair Display', serif;
    font-size: 22px;
}

#hl-bookings .no-results p {
    margin: 0;
    color: var(--muted);
    font-size: 11px;
}

#hl-bookings .booking-card.hidden {
    display: none;
}

/* RESPONSIVE */

@media (max-width: 1100px) {
    #hl-bookings .overview {
        grid-template-columns: repeat(4,minmax(0,1fr));
    }

    #hl-bookings .overview-main {
        grid-column: 1 / -1;
        min-height: 85px;
    }

    #hl-bookings .overview-item {
        min-height: 95px;
    }
}

@media (max-width: 900px) {
    #hl-bookings .booking-grid {
        grid-template-columns: 1fr;
    }

    #hl-bookings .booking-image {
        height: 290px;
    }
}

@media (max-width: 650px) {
    #hl-bookings {
        padding-bottom: 55px;
    }

    #hl-bookings .container {
        width: calc(100% - 28px);
        padding-top: 34px;
    }

    #hl-bookings .page-header {
        align-items: stretch;
        flex-direction: column;
        gap: 19px;
        margin-bottom: 25px;
    }

    #hl-bookings .page-title {
        font-size: 37px;
    }

    #hl-bookings .browse-btn {
        width: 100%;
    }

    #hl-bookings .overview {
        grid-template-columns: repeat(2,minmax(0,1fr));
    }

    #hl-bookings .overview-main {
        grid-column: 1 / -1;
        min-height: 80px;
    }

    #hl-bookings .overview-item {
        min-height: 88px;
        padding: 12px;
        border-bottom: 1px solid var(--border);
    }

    #hl-bookings .overview-item:nth-child(3) {
        border-right: 0;
    }

    #hl-bookings .overview-item:nth-child(4),
    #hl-bookings .overview-item:nth-child(5) {
        border-bottom: 0;
    }

    #hl-bookings .overview-icon {
        width: 31px;
        height: 31px;
        flex-basis: 31px;
        font-size: 11px;
    }

    #hl-bookings .overview-item strong {
        font-size: 20px;
    }

    #hl-bookings .overview-item span {
        font-size: 9px;
    }

    #hl-bookings .notice {
        margin-bottom: 28px;
        padding: 13px;
    }

    #hl-bookings .section-heading {
        align-items: flex-start;
    }

    #hl-bookings .section-heading h2 {
        font-size: 25px;
    }

    #hl-bookings .toolbar {
        align-items: stretch;
        flex-direction: column;
    }

    #hl-bookings .search-box {
        width: 100%;
    }

    #hl-bookings .filter-list {
        display: grid;
        grid-template-columns: repeat(3,minmax(0,1fr));
    }

    #hl-bookings .filter-btn {
        padding: 0 6px;
        font-size: 9px;
    }

    #hl-bookings .booking-grid {
        gap: 17px;
    }

    #hl-bookings .booking-image {
        height: 215px;
    }

    #hl-bookings .booking-body {
        padding: 19px 16px;
    }

    #hl-bookings .room-name {
        font-size: 24px;
    }

    #hl-bookings .details-grid {
        gap: 8px;
    }

    #hl-bookings .detail-item {
        padding: 11px;
    }

    #hl-bookings .price-amount {
        font-size: 23px;
    }

    #hl-bookings .actions {
        flex-direction: column;
    }

    #hl-bookings .action-btn {
        width: 100%;
        min-height: 44px;
    }

    #hl-bookings .review-form {
        padding: 15px;
    }

    #hl-bookings .review-footer {
        align-items: stretch;
        flex-direction: column;
    }

    #hl-bookings .submit-review-btn {
        width: 100%;
    }

    #hl-bookings .empty-state {
        padding: 50px 17px;
    }

    #hl-bookings .stay-workflow {
        padding: 14px;
    }

    #hl-bookings .stay-form {
        padding: 12px;
    }

    #hl-bookings .stay-form-grid {
        grid-template-columns: 1fr;
    }

    #hl-bookings .stay-field.full {
        grid-column: auto;
    }
}

@media (max-width: 360px) {
    #hl-bookings .overview-item {
        gap: 7px;
        padding: 9px;
    }

    #hl-bookings .overview-icon {
        width: 27px;
        height: 27px;
        flex-basis: 27px;
    }

    #hl-bookings .overview-item strong {
        font-size: 18px;
    }

    #hl-bookings .booking-body {
        padding: 16px 12px;
    }

    #hl-bookings .price-note {
        font-size: 9px;
    }

    #hl-bookings .stay-progress {
        grid-template-columns: 1fr;
    }
}

@media (prefers-reduced-motion: reduce) {
    #hl-bookings *,
    #hl-bookings *::before,
    #hl-bookings *::after {
        animation-duration: .01ms !important;
        transition-duration: .01ms !important;
    }
}

</style>


<div id="hl-bookings">

<div class="container">

    <!-- PAGE HEADER -->

    <header class="page-header">

        <div>

            <span class="eyebrow">HOTELLUX · GUEST PORTAL</span>

            <h1 class="page-title">My Reservations</h1>

            <p class="page-description">
                Your personal space to manage reservations,
                track booking status and share your stay experience.
            </p>

        </div>

        <a href="rooms.php" class="browse-btn">
            <i class="fa-solid fa-arrow-right"></i>
            Explore Our Rooms
        </a>

    </header>


    <!-- FLASH MESSAGES -->

    <?php if (!empty($_GET['stay_success'])): ?>

        <div class="notice" style="border-left-color:#39845a;background:#f6fcf7;border-color:#dceee1;">

            <div class="notice-icon" style="background:#eaf6ee;color:#39845a;">
                <i class="fa-solid fa-circle-check"></i>
            </div>

            <div>
                <strong style="color:#28764a;">Request submitted successfully</strong>
                <p style="color:#52745e;">
                    <?php echo hl_e($_GET['stay_success']); ?>
                    Your request is now awaiting hotel staff approval.
                </p>
            </div>

        </div>

    <?php endif; ?>


    <?php if (!empty($_GET['stay_error'])): ?>

        <div class="notice" style="border-left-color:#b94f4a;background:#fff8f7;border-color:#f0dddd;">

            <div class="notice-icon" style="background:#fff0ef;color:#b94f4a;">
                <i class="fa-solid fa-circle-exclamation"></i>
            </div>

            <div>
                <strong style="color:#a44843;">Request not completed</strong>
                <p style="color:#895d5a;">
                    <?php echo hl_e($_GET['stay_error']); ?>
                </p>
            </div>

        </div>

    <?php endif; ?>


    <!-- BOOKING SUMMARY -->

    <section class="overview">

        <div class="overview-main">

            <div class="main-icon">
                <i class="fa-solid fa-calendar-check"></i>
            </div>

            <div>
                <small>Total Reservations</small>
                <strong><?php echo $totalBookings; ?></strong>
            </div>

        </div>

        <div class="overview-item confirmed">

            <div class="overview-icon">
                <i class="fa-solid fa-check"></i>
            </div>

            <div>
                <span>Confirmed</span>
                <strong><?php echo $confirmedBookings; ?></strong>
            </div>

        </div>

        <div class="overview-item pending">

            <div class="overview-icon">
                <i class="fa-solid fa-clock"></i>
            </div>

            <div>
                <span>Pending</span>
                <strong><?php echo $pendingBookings; ?></strong>
            </div>

        </div>

        <div class="overview-item cancelled">

            <div class="overview-icon">
                <i class="fa-solid fa-ban"></i>
            </div>

            <div>
                <span>Cancelled</span>
                <strong><?php echo $cancelledBookings; ?></strong>
            </div>

        </div>

        <div class="overview-item">

            <div class="overview-icon">
                <i class="fa-solid fa-hourglass-end"></i>
            </div>

            <div>
                <span>Expired</span>
                <strong><?php echo $expiredBookings; ?></strong>
            </div>

        </div>

    </section>


    <!-- PAYMENT INFORMATION -->

    <div class="notice">

        <div class="notice-icon">
            <i class="fa-solid fa-circle-info"></i>
        </div>

        <div>

            <strong>Reservation and payment information</strong>

            <p>
                Pending reservations have a 15-minute payment window.
                If payment is not completed within that time, the booking
                will be displayed as Expired. Expired reservations remain
                visible in your booking history.
            </p>

        </div>

    </div>


    <!-- BOOKING HISTORY -->

    <section>

        <div class="section-heading">

            <div>

                <h2>Booking History</h2>

                <div class="section-subtitle">
                    All your HotelLux reservations in one place
                </div>

            </div>

            <span class="booking-count">
                <?php echo $totalBookings; ?>
                <?php echo $totalBookings === 1 ? 'RESERVATION' : 'RESERVATIONS'; ?>
            </span>

        </div>


        <?php if ($totalBookings > 0): ?>


        <!-- SEARCH AND FILTER -->

        <div class="toolbar">

            <div class="search-box">

                <i class="fa-solid fa-magnifying-glass"></i>

                <input
                    type="search"
                    id="bookingSearch"
                    placeholder="Search room or booking ID..."
                    aria-label="Search bookings"
                >

            </div>


            <div class="filter-list">

                <button type="button" class="filter-btn active" data-filter="all">All</button>
                <button type="button" class="filter-btn" data-filter="confirmed">Confirmed</button>
                <button type="button" class="filter-btn" data-filter="pending">Pending</button>
                <button type="button" class="filter-btn" data-filter="cancelled">Cancelled</button>
                <button type="button" class="filter-btn" data-filter="expired">Expired</button>

            </div>

        </div>


        <!-- BOOKING CARDS -->

        <div class="booking-grid" id="bookingGrid">


        <?php foreach ($bookings as $row):

            $originalStatus = strtolower(
                trim($row['booking_status'] ?? 'pending')
            );

            $isExpired = (
                $originalStatus === 'pending' &&
                (int) ($row['pending_expired'] ?? 0) === 1
            );

            $status = $isExpired ? 'expired' : $originalStatus;

            switch ($status) {

                case 'confirmed':
                    $statusClass = 'status-confirmed';
                    $statusIcon = 'fa-circle-check';
                    $statusLabel = 'Confirmed';
                    break;

                case 'cancelled':
                    $statusClass = 'status-cancelled';
                    $statusIcon = 'fa-circle-xmark';
                    $statusLabel = 'Cancelled';
                    break;

                case 'expired':
                    $statusClass = 'status-expired';
                    $statusIcon = 'fa-hourglass-end';
                    $statusLabel = 'Expired';
                    break;

                case 'pending':
                    $statusClass = 'status-pending';
                    $statusIcon = 'fa-clock';
                    $statusLabel = 'Payment Pending';
                    break;

                default:
                    $statusClass = 'status-expired';
                    $statusIcon = 'fa-circle-question';
                    $statusLabel = ucfirst($status);
                    break;
            }


            /* IMAGE PATH */

            $image = trim($row['image'] ?? '');

            if ($image !== '' && preg_match('/^https?:\/\//i', $image)) {
                $finalImage = $image;
            } elseif (strpos($image, 'uploads/') === 0) {
                $finalImage = $image;
            } elseif ($image !== '') {
                $finalImage = 'uploads/rooms/' . $image;
            } else {
                $finalImage = 'uploads/rooms/Standard-Room.jpg';
            }


            $roomName = $row['name'] ?? 'Hotel Room';
            $location = $row['location'] ?? 'Location not available';

            $bookingDate = $row['booking_date'] ?? '';
            $checkOut = $row['check_out'] ?? '';
            $bookingTime = $row['booking_time'] ?? '';

            $bookingId = (int) $row['id'];
            $amount = (float) ($row['amount'] ?? 0);

            /* EXISTING RATING DATA */

            $rating = (int) ($row['rating'] ?? 0);
            $rating = max(0, min(5, $rating));

            $review = trim($row['review'] ?? '');
            $reviewDate = $row['review_date'] ?? '';

            $hasReview = ($review !== '' && $rating > 0);

            $searchText = strtolower(
                $roomName . ' ' . $location . ' ' . $bookingId
            );

            /* STAY WORKFLOW DATA */

            $checkinStatus = strtolower(
                trim($row['stay_checkin_status'] ?? 'not_requested')
            );

            $checkoutStatus = strtolower(
                trim($row['stay_checkout_status'] ?? 'not_requested')
            );

            $expectedArrival = $row['stay_expected_arrival_time'] ?? '';
            $guestCount = (int)($row['stay_guest_count'] ?? 1);

            $checkinRequestedAt = $row['stay_checkin_requested_at'] ?? '';
            $actualCheckinAt = $row['stay_actual_checkin_at'] ?? '';
            $checkinStaffNotes = $row['stay_checkin_staff_notes'] ?? '';

            $checkoutRequestedAt = $row['stay_checkout_requested_at'] ?? '';
            $actualCheckoutAt = $row['stay_actual_checkout_at'] ?? '';
            $checkoutStaffNotes = $row['stay_checkout_staff_notes'] ?? '';

            $paymentVerified = (int)($row['stay_payment_verified'] ?? 0);
            $roomCleared = (int)($row['stay_room_cleared'] ?? 0);

        ?>


        <article
            class="booking-card"
            data-status="<?php echo hl_e($status); ?>"
            data-search="<?php echo hl_e($searchText); ?>"
        >


            <!-- ROOM IMAGE -->

            <div class="booking-image">

                <img
                    src="<?php echo hl_e($finalImage); ?>"
                    alt="<?php echo hl_e($roomName); ?>"
                    loading="lazy"
                    onerror="this.onerror=null;this.src='uploads/rooms/Standard-Room.jpg';"
                >

                <div class="image-overlay"></div>

                <div class="status-badge <?php echo hl_e($statusClass); ?>">

                    <i class="fa-solid <?php echo hl_e($statusIcon); ?>"></i>

                    <?php echo hl_e($statusLabel); ?>

                </div>

                <div class="booking-id">
                    HOTEL LUX &nbsp; / &nbsp;
                    BOOKING #<?php echo $bookingId; ?>
                </div>

            </div>


            <!-- BOOKING BODY -->

            <div class="booking-body">


                <h3 class="room-name">
                    <?php echo hl_e($roomName); ?>
                </h3>


                <div class="room-location">

                    <i class="fa-solid fa-location-dot"></i>

                    <?php echo hl_e($location); ?>

                </div>


                <!-- ROOM INFORMATION -->

                <div class="amenities">

                    <span class="amenity">
                        <i class="fa-solid fa-calendar-check"></i>
                        Reservation
                    </span>

                    <span class="amenity">
                        <i class="fa-solid fa-hotel"></i>
                        HotelLux Stay
                    </span>

                    <span class="amenity">
                        <i class="fa-solid fa-shield-halved"></i>
                        Guest Booking
                    </span>

                </div>


                <!-- RESERVATION DETAILS -->

                <div class="details-heading">
                    Reservation Details
                </div>


                <div class="details-grid">

                    <div class="detail-item">

                        <span class="detail-label">Check-in</span>

                        <span class="detail-value">
                            <?php
                            echo $bookingDate
                                ? date('d M Y', strtotime($bookingDate))
                                : '—';
                            ?>
                        </span>

                    </div>


                    <div class="detail-item">

                        <span class="detail-label">Check-out</span>

                        <span class="detail-value">
                            <?php
                            echo $checkOut
                                ? date('d M Y', strtotime($checkOut))
                                : '—';
                            ?>
                        </span>

                    </div>


                    <div class="detail-item">

                        <span class="detail-label">Booking Time</span>

                        <span class="detail-value">
                            <?php echo hl_e($bookingTime ?: '—'); ?>
                        </span>

                    </div>


                    <div class="detail-item">

                        <span class="detail-label">Booking ID</span>

                        <span class="detail-value">
                            #<?php echo $bookingId; ?>
                        </span>

                    </div>

                </div>


                <!-- PRICE -->

                <div class="price-row">

                    <div>

                        <span class="price-label">Total Booking Amount</span>

                        <span class="price-amount">
                            ₹<?php echo number_format($amount, 2); ?>
                        </span>

                    </div>

                    <div class="price-note">
                        Amount recorded<br>
                        for this reservation
                    </div>

                </div>


                <!-- ACTION BUTTONS -->

                <div class="actions">

                    <a
                        href="invoice.php?id=<?php echo $bookingId; ?>"
                        class="action-btn invoice-btn"
                    >
                        <i class="fa-solid fa-file-invoice"></i>
                        View Invoice
                    </a>


                    <?php if ($status === 'confirmed'): ?>

                        <button
                            type="button"
                            class="action-btn cancel-btn cancel-booking-btn"
                            data-id="<?php echo $bookingId; ?>"
                        >
                            <i class="fa-solid fa-xmark"></i>
                            Cancel Booking
                        </button>

                    <?php endif; ?>

                </div>


                <!-- ONLINE CHECK-IN / CHECK-OUT -->

                <?php if ($status === 'confirmed'): ?>

                    <section class="stay-workflow">

                        <div class="stay-heading">
                            <i class="fa-solid fa-concierge-bell"></i>
                            Online Stay Management
                        </div>

                        <p class="stay-description">
                            Submit your arrival and departure requests online.
                            Hotel staff will verify and update your stay status.
                        </p>


                        <!-- CHECK-IN SECTION -->

                        <div class="stay-section">

                            <div class="stay-section-title">
                                <i class="fa-solid fa-right-to-bracket"></i>
                                &nbsp; Online Check-in
                            </div>


                            <?php if ($checkinStatus === 'checked_in' || !empty($actualCheckinAt)): ?>

                                <span class="stay-status completed">
                                    <i class="fa-solid fa-circle-check"></i>
                                    Checked In
                                </span>

                                <div class="stay-meta">
                                    Actual check-in:
                                    <strong>
                                        <?php
                                        echo $actualCheckinAt
                                            ? date('d M Y, h:i A', strtotime($actualCheckinAt))
                                            : 'Confirmed by staff';
                                        ?>
                                    </strong>
                                </div>

                                <?php if (!empty($checkinStaffNotes)): ?>
                                    <div class="stay-note">
                                        <strong>Staff note:</strong>
                                        <?php echo nl2br(hl_e($checkinStaffNotes)); ?>
                                    </div>
                                <?php endif; ?>


                            <?php elseif ($checkinStatus === 'requested'): ?>

                                <span class="stay-status requested">
                                    <i class="fa-solid fa-clock"></i>
                                    Pending Staff Approval
                                </span>

                                <div class="stay-meta">

                                    Your check-in request has been submitted successfully.
                                    It is currently waiting for hotel staff verification.

                                    <?php if (!empty($checkinRequestedAt)): ?>
                                        <br>
                                        Requested:
                                        <strong>
                                            <?php echo date('d M Y, h:i A', strtotime($checkinRequestedAt)); ?>
                                        </strong>
                                    <?php endif; ?>

                                    <?php if (!empty($expectedArrival)): ?>
                                        <br>
                                        Expected arrival:
                                        <strong>
                                            <?php echo date('h:i A', strtotime($expectedArrival)); ?>
                                        </strong>
                                    <?php endif; ?>

                                    <br>
                                    Guests:
                                    <strong><?php echo $guestCount; ?></strong>

                                </div>


                            <?php else: ?>

                                <?php if ($checkinStatus === 'rejected'): ?>

                                    <span class="stay-status rejected">
                                        <i class="fa-solid fa-circle-exclamation"></i>
                                        Request Needs Attention
                                    </span>

                                    <?php if (!empty($checkinStaffNotes)): ?>
                                        <div class="stay-note">
                                            <strong>Staff feedback:</strong>
                                            <?php echo nl2br(hl_e($checkinStaffNotes)); ?>
                                        </div>
                                    <?php endif; ?>

                                <?php else: ?>

                                    <span class="stay-status not-requested">
                                        <i class="fa-regular fa-circle"></i>
                                        Not Requested
                                    </span>

                                <?php endif; ?>


                                <form method="POST" class="stay-form">

                                    <input type="hidden" name="stay_action" value="checkin">

                                    <input type="hidden" name="order_id" value="<?php echo $bookingId; ?>">

                                    <input
                                        type="hidden"
                                        name="stay_csrf_token"
                                        value="<?php echo hl_e($stayCsrfToken); ?>"
                                    >

                                    <div class="stay-form-title">
                                        Submit Check-in Details
                                    </div>

                                    <div class="stay-form-grid">

                                        <div class="stay-field">

                                            <label>Expected Arrival Time *</label>

                                            <input
                                                type="time"
                                                name="expected_arrival_time"
                                                class="stay-input"
                                                value="<?php echo hl_e($expectedArrival ? substr($expectedArrival, 0, 5) : '14:00'); ?>"
                                                required
                                            >

                                        </div>


                                        <div class="stay-field">

                                            <label>Number of Guests *</label>

                                            <input
                                                type="number"
                                                name="guest_count"
                                                class="stay-input"
                                                min="1"
                                                max="20"
                                                value="<?php echo max(1, min(20, $guestCount)); ?>"
                                                required
                                            >

                                        </div>


                                        <div class="stay-field full">

                                            <label>Special Requests (Optional)</label>

                                            <textarea
                                                name="checkin_special_requests"
                                                class="stay-input stay-textarea"
                                                maxlength="2000"
                                                placeholder="Any arrival instructions or special requirements..."
                                            ><?php echo hl_e($row['stay_checkin_special_requests'] ?? ''); ?></textarea>

                                        </div>

                                    </div>

                                    <button type="submit" class="stay-submit">
                                        <i class="fa-solid fa-paper-plane"></i>
                                        Submit Check-in Request
                                    </button>

                                </form>

                            <?php endif; ?>

                        </div>


                        <!-- CHECK-OUT SECTION -->

                        <div class="stay-section">

                            <div class="stay-section-title">
                                <i class="fa-solid fa-right-from-bracket"></i>
                                &nbsp; Online Check-out
                            </div>


                            <?php if ($checkoutStatus === 'completed' || $checkoutStatus === 'checked_out' || !empty($actualCheckoutAt)): ?>

                                <span class="stay-status completed">
                                    <i class="fa-solid fa-circle-check"></i>
                                    Checked Out
                                </span>

                                <div class="stay-meta">
                                    Actual checkout:
                                    <strong>
                                        <?php
                                        echo $actualCheckoutAt
                                            ? date('d M Y, h:i A', strtotime($actualCheckoutAt))
                                            : 'Completed by staff';
                                        ?>
                                    </strong>
                                </div>

                                <?php if (!empty($checkoutStaffNotes)): ?>
                                    <div class="stay-note">
                                        <strong>Staff note:</strong>
                                        <?php echo nl2br(hl_e($checkoutStaffNotes)); ?>
                                    </div>
                                <?php endif; ?>


                            <?php elseif ($checkoutStatus === 'requested'): ?>

                                <span class="stay-status requested">
                                    <i class="fa-solid fa-clock"></i>
                                    Pending Staff Approval
                                </span>

                                <div class="stay-meta">

                                    Your checkout request has been submitted successfully.
                                    It is currently waiting for hotel staff verification.

                                    <?php if (!empty($checkoutRequestedAt)): ?>
                                        <br>
                                        Requested:
                                        <strong>
                                            <?php echo date('d M Y, h:i A', strtotime($checkoutRequestedAt)); ?>
                                        </strong>
                                    <?php endif; ?>

                                </div>


                            <?php elseif ($checkinStatus === 'checked_in' || !empty($actualCheckinAt)): ?>

                                <?php if ($checkoutStatus === 'rejected'): ?>

                                    <span class="stay-status rejected">
                                        <i class="fa-solid fa-circle-exclamation"></i>
                                        Checkout Request Needs Attention
                                    </span>

                                    <?php if (!empty($checkoutStaffNotes)): ?>
                                        <div class="stay-note">
                                            <strong>Staff feedback:</strong>
                                            <?php echo nl2br(hl_e($checkoutStaffNotes)); ?>
                                        </div>
                                    <?php endif; ?>

                                <?php else: ?>

                                    <span class="stay-status not-requested">
                                        <i class="fa-regular fa-circle"></i>
                                        Ready for Checkout Request
                                    </span>

                                <?php endif; ?>


                                <form method="POST" class="stay-form">

                                    <input type="hidden" name="stay_action" value="checkout">

                                    <input type="hidden" name="order_id" value="<?php echo $bookingId; ?>">

                                    <input
                                        type="hidden"
                                        name="stay_csrf_token"
                                        value="<?php echo hl_e($stayCsrfToken); ?>"
                                    >

                                    <div class="stay-form-title">
                                        Request Online Check-out
                                    </div>

                                    <div class="stay-field">

                                        <label>Checkout Notes (Optional)</label>

                                        <textarea
                                            name="checkout_request_notes"
                                            class="stay-input stay-textarea"
                                            maxlength="2000"
                                            placeholder="Add any departure instructions or notes..."
                                        ><?php echo hl_e($row['stay_checkout_request_notes'] ?? ''); ?></textarea>

                                    </div>

                                    <button type="submit" class="stay-submit">
                                        <i class="fa-solid fa-paper-plane"></i>
                                        Submit Checkout Request
                                    </button>

                                </form>


                            <?php else: ?>

                                <span class="stay-status not-requested">
                                    <i class="fa-solid fa-lock"></i>
                                    Available After Check-in
                                </span>

                                <div class="stay-meta">
                                    Online checkout becomes available after hotel staff confirms your actual check-in.
                                </div>

                            <?php endif; ?>

                        </div>


                        <!-- PAYMENT AND ROOM CLEARANCE INFORMATION -->

                        <div class="stay-section">

                            <div class="stay-section-title">
                                Stay Completion Status
                            </div>

                            <div class="stay-progress">

                                <div class="stay-progress-item">

                                    <span>Payment Verification</span>

                                    <strong style="color:<?php echo $paymentVerified ? '#28764a' : '#986a24'; ?>;">

                                        <i class="fa-solid <?php echo $paymentVerified ? 'fa-circle-check' : 'fa-clock'; ?>"></i>

                                        <?php echo $paymentVerified ? 'Verified by Hotel' : 'Pending Verification'; ?>

                                    </strong>

                                </div>


                                <div class="stay-progress-item">

                                    <span>Room Clearance</span>

                                    <strong style="color:<?php echo $roomCleared ? '#28764a' : '#707183'; ?>;">

                                        <i class="fa-solid <?php echo $roomCleared ? 'fa-circle-check' : 'fa-hourglass-half'; ?>"></i>

                                        <?php echo $roomCleared ? 'Cleared by Housekeeping' : 'Awaiting Inspection'; ?>

                                    </strong>

                                </div>

                            </div>

                            <div class="stay-meta">
                                Payment verification and room clearance are handled by authorized hotel staff.
                            </div>

                        </div>

                    </section>

                <?php endif; ?>


                <!-- EXISTING SAVED REVIEW -->

                <?php if ($hasReview): ?>

                    <div class="rating-result">

                        <i class="fa-solid fa-star"></i>

                        Your Rating: <?php echo $rating; ?>/5

                    </div>


                    <div class="saved-review">

                        <div class="saved-review-title">
                            <i class="fa-solid fa-quote-left"></i>
                            Your Submitted Feedback
                        </div>


                        <div class="saved-review-stars">
                            <?php echo str_repeat('★', $rating); ?>
                            <?php echo str_repeat('☆', 5 - $rating); ?>
                        </div>


                        <div class="saved-review-text">
                            <?php
                            echo nl2br(
                                htmlspecialchars(
                                    $review,
                                    ENT_QUOTES,
                                    'UTF-8'
                                )
                            );
                            ?>
                        </div>


                        <?php if (!empty($reviewDate)): ?>

                            <div class="saved-review-date">
                                Submitted on
                                <?php echo date('d M Y', strtotime($reviewDate)); ?>
                            </div>

                        <?php endif; ?>

                    </div>


                <?php elseif ($status === 'confirmed'): ?>


                    <!-- EXISTING REVIEW FORM -->

                    <div class="review-form">

                        <div class="review-heading">

                            <?php
                            echo $rating > 0
                                ? 'Complete Your Guest Review'
                                : 'Share Your Experience';
                            ?>

                        </div>


                        <div class="review-description">

                            <?php if ($rating > 0): ?>

                                Your star rating is already saved.
                                Add your written feedback to complete your review.

                            <?php else: ?>

                                Tell us about your stay, room comfort
                                and overall experience at HotelLux.

                            <?php endif; ?>

                        </div>


                        <div
                            class="star-rating ajax-rating"
                            data-id="<?php echo $bookingId; ?>"
                            data-current-rating="<?php echo $rating; ?>"
                            role="group"
                            aria-label="Rate your stay"
                        >

                            <?php for ($i = 1; $i <= 5; $i++): ?>

                                <span
                                    data-value="<?php echo $i; ?>"
                                    class="<?php echo $i <= $rating ? 'selected' : ''; ?>"
                                    role="button"
                                    tabindex="0"
                                    aria-label="<?php echo $i; ?> stars"
                                    aria-pressed="<?php echo $i <= $rating ? 'true' : 'false'; ?>"
                                >★</span>

                            <?php endfor; ?>

                        </div>


                        <textarea
                            class="review-textarea"
                            maxlength="1000"
                            minlength="10"
                            placeholder="Write your experience here (minimum 10 characters)..."
                            aria-label="Write your guest feedback"
                        ></textarea>


                        <div class="review-footer">

                            <span class="review-counter">
                                <span class="character-count">0</span>/1000
                            </span>


                            <button
                                type="button"
                                class="submit-review-btn"
                                disabled
                            >
                                Submit Feedback
                                <i class="fa-solid fa-arrow-right"></i>
                            </button>

                        </div>

                    </div>


                <?php endif; ?>


            </div>

        </article>


        <?php endforeach; ?>


        </div>


        <!-- NO FILTER RESULTS -->

        <div class="no-results" id="noBookingResults">

            <i class="fa-solid fa-magnifying-glass"></i>

            <h3>No matching reservations</h3>

            <p>
                Try changing your search or selecting another booking status.
            </p>

        </div>


        <?php else: ?>


        <!-- EMPTY STATE -->

        <div class="empty-state">

            <div class="empty-icon">
                <i class="fa-solid fa-calendar-xmark"></i>
            </div>

            <h2>Your Next Stay Awaits</h2>

            <p>
                You haven't made a reservation with HotelLux yet.
                Discover our rooms and find the perfect space
                for your next stay.
            </p>

            <a href="rooms.php" class="browse-btn">
                <i class="fa-solid fa-bed"></i>
                Explore Available Rooms
            </a>

        </div>


        <?php endif; ?>


    </section>

</div>
</div>


<script>

document.addEventListener("DOMContentLoaded", function () {

    const page = document.getElementById("hl-bookings");

    if (!page) return;


    /* =====================================
       TOAST NOTIFICATION
    ===================================== */

    function showToast(message, icon = "success") {

        if (typeof Swal === "undefined") {
            alert(message);
            return;
        }

        Swal.fire({
            toast: true,
            position: "top-end",
            icon: icon,
            title: message,
            showConfirmButton: false,
            timer: 2800,
            timerProgressBar: true
        });

    }


    /* =====================================
       BOOKING SEARCH & FILTER
    ===================================== */

    const searchInput = page.querySelector("#bookingSearch");

    const filterButtons = page.querySelectorAll(".filter-btn");

    const bookingCards = page.querySelectorAll(".booking-card");

    const noResults = page.querySelector("#noBookingResults");

    let activeFilter = "all";


    function filterBookings() {

        if (!searchInput) return;

        const searchValue = searchInput.value
            .trim()
            .toLowerCase();

        let visibleCount = 0;

        bookingCards.forEach(function (card) {

            const status = card.dataset.status || "";

            const searchText = card.dataset.search || "";

            const matchesStatus = (
                activeFilter === "all" ||
                status === activeFilter
            );

            const matchesSearch = searchText.includes(searchValue);

            const shouldShow = matchesStatus && matchesSearch;

            card.classList.toggle("hidden", !shouldShow);

            if (shouldShow) {
                visibleCount++;
            }

        });


        if (noResults) {

            noResults.style.display =
                visibleCount === 0 ? "block" : "none";

        }

    }


    if (searchInput) {
        searchInput.addEventListener("input", filterBookings);
    }


    filterButtons.forEach(function (button) {

        button.addEventListener("click", function () {

            filterButtons.forEach(function (btn) {
                btn.classList.remove("active");
            });

            this.classList.add("active");

            activeFilter = this.dataset.filter || "all";

            filterBookings();

        });

    });


    /* =====================================
       CANCEL BOOKING
    ===================================== */

    page.querySelectorAll(".cancel-booking-btn").forEach(function (btn) {

        btn.addEventListener("click", function () {

            const bookingId = this.dataset.id;

            const cancelUrl =
                "cancel_booking.php?id=" +
                encodeURIComponent(bookingId);


            if (typeof Swal === "undefined") {

                if (confirm(
                    "Are you sure you want to cancel this booking?"
                )) {
                    window.location.href = cancelUrl;
                }

                return;

            }


            Swal.fire({

                title: "Cancel Booking?",

                text: "Are you sure you want to cancel this reservation?",

                icon: "warning",

                showCancelButton: true,

                confirmButtonColor: "#b94f4a",

                cancelButtonColor: "#687386",

                confirmButtonText: "Yes, Cancel Booking",

                cancelButtonText: "Keep Booking",

                reverseButtons: true

            }).then(function (result) {

                if (result.isConfirmed) {

                    Swal.fire({

                        title: "Processing...",

                        text: "Please wait while we process your request.",

                        allowOutsideClick: false,

                        allowEscapeKey: false,

                        didOpen: function () {
                            Swal.showLoading();
                        }

                    });

                    window.location.href = cancelUrl;

                }

            });

        });

    });


    /* =====================================
       GUEST RATING & WRITTEN REVIEW
       ORIGINAL AJAX FEATURE PRESERVED
    ===================================== */

    page.querySelectorAll(".review-form").forEach(function (form) {

        const box = form.querySelector(".ajax-rating");

        if (!box) return;


        const stars = box.querySelectorAll("span");

        const textarea = form.querySelector(".review-textarea");

        const counter = form.querySelector(".character-count");

        const submitBtn = form.querySelector(".submit-review-btn");

        const orderId = box.dataset.id;


        let selectedRating = Number(
            box.dataset.currentRating || 0
        );

        let isSubmitting = false;


        /* STAR DISPLAY */

        function updateStars(rating) {

            stars.forEach(function (star) {

                const selected =
                    Number(star.dataset.value) <= rating;

                star.classList.toggle("selected", selected);

                star.setAttribute(
                    "aria-pressed",
                    selected ? "true" : "false"
                );

            });

        }


        updateStars(selectedRating);


        /* STAR SELECTION */

        stars.forEach(function (star) {

            function selectStar() {

                if (isSubmitting || selectedRating > 0) {
                    return;
                }

                selectedRating = Number(star.dataset.value);

                updateStars(selectedRating);

                validateForm();

            }


            star.addEventListener("click", selectStar);


            star.addEventListener("keydown", function (event) {

                if (
                    event.key === "Enter" ||
                    event.key === " "
                ) {

                    event.preventDefault();

                    selectStar();

                }

            });

        });


        /* CHARACTER COUNTER & VALIDATION */

        function validateForm() {

            const length = textarea.value.trim().length;

            counter.textContent = textarea.value.length;

            submitBtn.disabled = !(
                selectedRating >= 1 &&
                length >= 10 &&
                length <= 1000 &&
                !isSubmitting
            );

        }


        textarea.addEventListener("input", validateForm);


        /* SUBMIT REVIEW */

        submitBtn.addEventListener("click", async function () {

            if (submitBtn.disabled || isSubmitting) {
                return;
            }


            const review = textarea.value.trim();


            if (selectedRating < 1) {

                showToast(
                    "Please select a star rating.",
                    "warning"
                );

                return;

            }


            if (review.length < 10 || review.length > 1000) {

                showToast(
                    "Feedback must be between 10 and 1000 characters.",
                    "warning"
                );

                return;

            }


            isSubmitting = true;

            submitBtn.disabled = true;

            submitBtn.innerHTML =
                '<i class="fa-solid fa-spinner fa-spin"></i> Submitting...';


            try {

                const response = await fetch("rate.php", {

                    method: "POST",

                    headers: {
                        "Content-Type": "application/json"
                    },

                    body: JSON.stringify({

                        order_id: orderId,

                        rating: selectedRating,

                        review: review

                    })

                });


                if (!response.ok) {
                    throw new Error("Request failed");
                }


                const data = await response.json();


                if (data.status === "success") {

                    if (typeof Swal !== "undefined") {

                        await Swal.fire({

                            icon: "success",

                            title: "Thank You!",

                            text: "Your guest feedback has been submitted successfully.",

                            confirmButtonColor: "#7656a8"

                        });

                    } else {

                        alert(
                            data.message ||
                            "Your feedback has been submitted."
                        );

                    }


                    window.location.reload();


                } else {

                    showToast(
                        data.message || "Unable to submit feedback.",
                        "error"
                    );

                    isSubmitting = false;

                    submitBtn.innerHTML =
                        'Submit Feedback <i class="fa-solid fa-arrow-right"></i>';

                    validateForm();

                }


            } catch (error) {

                isSubmitting = false;

                submitBtn.innerHTML =
                    'Submit Feedback <i class="fa-solid fa-arrow-right"></i>';

                validateForm();

                showToast(
                    "Unable to submit your feedback. Please try again.",
                    "error"
                );

            }

        });


        validateForm();

    });

});

</script>


<?php include("includes/footer.php"); ?>
