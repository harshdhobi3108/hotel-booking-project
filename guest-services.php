
<?php
require_once __DIR__ . '/includes/config.php';

date_default_timezone_set('Asia/Kolkata');

if (empty($_SESSION['user_id'])) {
    header('Location: /hotel-booking/auth/login.php?redirect=guest-services.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];

$escape = static function ($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
};

/* =========================================
   HOTEL LUX - DIRECT CONTACT CONFIGURATION

   Replace the empty values with official
   hotel contact details.

   WhatsApp format: country code + number
   Example: 919876543210 (no + sign)
========================================= */

$hotelContacts = [
    'reception_phone' => '+91 98765 43210',
    'whatsapp'        => '919876543210',
    'support_email'   => 'support@hotellux.com',
    'emergency_phone' => '+91 98765 43211'
];

/* =========================================
   GUEST CONTACT INFORMATION
========================================= */

$guestContactName = '';

$userStmt = $conn->prepare("
    SELECT name
    FROM users
    WHERE id = ?
    LIMIT 1
");

if ($userStmt) {
    $userStmt->bind_param('i', $userId);
    $userStmt->execute();

    $userRow = $userStmt->get_result()->fetch_assoc();

    $guestContactName = trim((string)($userRow['name'] ?? ''));

    $userStmt->close();
}

$whatsappNumber = preg_replace(
    '/[^0-9]/',
    '',
    $hotelContacts['whatsapp']
);

$receptionNumber = trim($hotelContacts['reception_phone']);
$emergencyNumber = trim($hotelContacts['emergency_phone']);
$supportEmail = trim($hotelContacts['support_email']);

$whatsappMessage = rawurlencode(
    "Hello HotelLux Team,\n\n" .
    "I am " . ($guestContactName ?: 'a HotelLux guest') .
    " and I need assistance during my stay.\n\n" .
    "Please assist me.\n\nThank you."
);

/* =========================================
   SERVICE TYPES
========================================= */

$serviceTypes = [
    'housekeeping'   => 'Housekeeping assistance',
    'fresh_towels'   => 'Fresh towels',
    'drinking_water' => 'Drinking water',
    'room_amenities' => 'Room amenities',
    'maintenance'    => 'Room maintenance',
    'room_cleaning'  => 'Room cleaning',
    'reception'      => 'Reception assistance',
    'other'          => 'Other request'
];

/* =========================================
   CSRF PROTECTION
========================================= */

if (empty($_SESSION['guest_service_csrf'])) {
    $_SESSION['guest_service_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['guest_service_csrf'];
$errors = [];

/* =========================================
   ACTIVE BOOKINGS
========================================= */

$activeBookings = [];

$bookingStmt = $conn->prepare("
    SELECT
        o.id,
        o.booking_date,
        o.check_out,
        o.booking_status,
        r.name AS room_name
    FROM orders o
    INNER JOIN rooms r ON r.id = o.room_id
    WHERE o.user_id = ?
      AND LOWER(TRIM(o.booking_status)) = 'confirmed'
      AND o.booking_date <= CURDATE()
      AND o.check_out >= CURDATE()
    ORDER BY o.check_out ASC
");

if (!$bookingStmt) {
    error_log('Guest Service booking query: ' . $conn->error);
    http_response_code(500);
    exit('Unable to load your stay details right now. Please try again later.');
}

$bookingStmt->bind_param('i', $userId);
$bookingStmt->execute();

$bookingResult = $bookingStmt->get_result();

while ($row = $bookingResult->fetch_assoc()) {
    $activeBookings[] = $row;
}

$bookingStmt->close();

$selectedOrderId = isset($_POST['order_id'])
    ? (int) $_POST['order_id']
    : (int) ($activeBookings[0]['id'] ?? 0);

$selectedBooking = null;

foreach ($activeBookings as $booking) {
    if ((int) $booking['id'] === $selectedOrderId) {
        $selectedBooking = $booking;
        break;
    }
}

/* =========================================
   CREATE SERVICE REQUEST
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $serviceType = (string) ($_POST['service_type'] ?? '');
    $title = trim((string) ($_POST['title'] ?? ''));
    $description = trim((string) ($_POST['description'] ?? ''));
    $submittedToken = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($csrfToken, $submittedToken)) {
        $errors[] = 'Your session verification expired. Refresh the page and try again.';
    }

    if (!$selectedBooking) {
        $errors[] = 'Select a valid active reservation before submitting a request.';
    }

    if (!isset($serviceTypes[$serviceType])) {
        $errors[] = 'Please select a valid service category.';
    }

    if ($title === '' || mb_strlen($title) > 150) {
        $errors[] = 'Enter a request title (maximum 150 characters).';
    }

    if ($description === '' || mb_strlen($description) < 5 || mb_strlen($description) > 2000) {
        $errors[] = 'Describe what you need (5–2,000 characters).';
    }

    // Basic abuse protection: maximum 5 requests in 10 minutes.
    if (!$errors) {

        $limitStmt = $conn->prepare("
            SELECT COUNT(*) AS total
            FROM guest_service_requests
            WHERE user_id = ?
              AND created_at >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)
        ");

        if ($limitStmt) {

            $limitStmt->bind_param('i', $userId);
            $limitStmt->execute();

            $count = (int) (
                $limitStmt->get_result()->fetch_assoc()['total'] ?? 0
            );

            $limitStmt->close();

            if ($count >= 5) {
                $errors[] = 'You have submitted several requests recently. Please wait a few minutes before submitting another.';
            }
        }
    }

    if (!$errors) {

        $roomId = 0;

        $roomStmt = $conn->prepare("
            SELECT room_id
            FROM orders
            WHERE id = ?
              AND user_id = ?
              AND LOWER(TRIM(booking_status)) = 'confirmed'
              AND booking_date <= CURDATE()
              AND check_out >= CURDATE()
            LIMIT 1
        ");

        if (!$roomStmt) {

            $errors[] = 'Unable to verify your reservation. Please try again.';

        } else {

            $roomStmt->bind_param('ii', $selectedOrderId, $userId);
            $roomStmt->execute();

            $roomRow = $roomStmt->get_result()->fetch_assoc();

            $roomStmt->close();

            if (!$roomRow) {
                $errors[] = 'Your reservation is no longer eligible for service requests.';
            } else {
                $roomId = (int) $roomRow['room_id'];
            }
        }

        if (!$errors) {

            $requestCode = 'GSR-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

            $insert = $conn->prepare("
                INSERT INTO guest_service_requests
                (
                    request_code,
                    order_id,
                    user_id,
                    room_id,
                    service_type,
                    title,
                    description
                )
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");

            if (!$insert) {

                error_log('Guest Service insert prepare: ' . $conn->error);

                $errors[] = 'We could not submit your request. Please try again.';

            } else {

                $insert->bind_param(
                    'siiisss',
                    $requestCode,
                    $selectedOrderId,
                    $userId,
                    $roomId,
                    $serviceType,
                    $title,
                    $description
                );

                if ($insert->execute()) {

                    $requestId = (int) $insert->insert_id;

                    $insert->close();

                    $history = $conn->prepare("
                        INSERT INTO guest_service_history
                        (
                            request_id,
                            action_type,
                            new_status,
                            note
                        )
                        VALUES (?, 'created', 'pending', 'Guest submitted a service request')
                    ");

                    if ($history) {
                        $history->bind_param('i', $requestId);
                        $history->execute();
                        $history->close();
                    }

                    header('Location: /hotel-booking/guest-services.php?submitted=1');
                    exit;

                } else {

                    error_log('Guest Service insert execute: ' . $insert->error);

                    $insert->close();

                    $errors[] = 'We could not submit your request. Please try again.';
                }
            }
        }
    }
}

/* =========================================
   CUSTOMER REQUEST HISTORY
========================================= */

$requests = [];

$requestStmt = $conn->prepare("
    SELECT
        g.*,
        r.name AS room_name,
        o.booking_date,
        o.check_out
    FROM guest_service_requests g
    INNER JOIN rooms r ON r.id = g.room_id
    INNER JOIN orders o ON o.id = g.order_id
    WHERE g.user_id = ?
    ORDER BY g.created_at DESC
    LIMIT 30
");

if ($requestStmt) {

    $requestStmt->bind_param('i', $userId);
    $requestStmt->execute();

    $result = $requestStmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $requests[] = $row;
    }

    $requestStmt->close();
}

/* =========================================
   REQUEST STATISTICS
========================================= */

$statusLabels = [
    'pending'     => 'Received',
    'in_progress' => 'In progress',
    'completed'   => 'Completed',
    'cancelled'   => 'Cancelled'
];

$statusCounts = [
    'total'       => 0,
    'pending'     => 0,
    'in_progress' => 0,
    'completed'   => 0,
    'cancelled'   => 0
];

$countStmt = $conn->prepare("
    SELECT
        COUNT(*) AS total,
        SUM(status = 'pending') AS pending,
        SUM(status = 'in_progress') AS in_progress,
        SUM(status = 'completed') AS completed,
        SUM(status = 'cancelled') AS cancelled
    FROM guest_service_requests
    WHERE user_id = ?
");

if ($countStmt) {

    $countStmt->bind_param('i', $userId);
    $countStmt->execute();

    $countRow = $countStmt->get_result()->fetch_assoc() ?: [];

    foreach ($statusCounts as $key => $value) {
        $statusCounts[$key] = (int) ($countRow[$key] ?? 0);
    }

    $countStmt->close();
}

include __DIR__ . '/includes/header.php';
?>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

<style>
/* =========================================
   HOTELLUX GUEST SERVICE CENTER
========================================= */

#hl-guest-services {
    --gs-primary: #7653a6;
    --gs-primary-dark: #60418e;
    --gs-primary-light: #f3eef9;
    --gs-ink: #20283b;
    --gs-heading: #253149;
    --gs-muted: #7d8798;
    --gs-border: #e9eaf0;
    --gs-background: #f6f7fa;
    --gs-white: #ffffff;
    --gs-green: #278052;
    --gs-amber: #a56d1d;
    --gs-blue: #4773b6;
    --gs-red: #b94d55;

    background: var(--gs-background);
    color: var(--gs-ink);
    font-family: 'DM Sans', sans-serif;
    min-height: 75vh;
    padding: 38px 0 85px;
    overflow: hidden;
}

#hl-guest-services * {
    box-sizing: border-box;
}

#hl-guest-services a {
    text-decoration: none;
}

#hl-guest-services .gs-wrap {
    width: min(1240px, calc(100% - 48px));
    margin: 0 auto;
}

/* =========================================
   HERO
========================================= */

#hl-guest-services .gs-hero {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 35px;
    min-height: 255px;
    padding: 43px 48px;
    overflow: hidden;
    border-radius: 20px;

    background:
        radial-gradient(circle at 85% 15%, rgba(160, 123, 207, .24), transparent 35%),
        linear-gradient(115deg, #202b43 0%, #29344e 58%, #493762 100%);

    box-shadow: 0 15px 40px rgba(31, 39, 61, .12);
    margin-bottom: 25px;
}

#hl-guest-services .gs-hero::before {
    content: "";
    position: absolute;
    width: 330px;
    height: 330px;
    right: 6%;
    top: -220px;
    border: 1px solid rgba(255,255,255,.12);
    border-radius: 50%;
    box-shadow:
        0 0 0 40px rgba(255,255,255,.035),
        0 0 0 85px rgba(255,255,255,.025);
}

#hl-guest-services .gs-hero::after {
    content: "";
    position: absolute;
    width: 230px;
    height: 230px;
    right: 24%;
    bottom: -190px;
    border: 1px solid rgba(255,255,255,.08);
    border-radius: 50%;
}

#hl-guest-services .gs-hero-copy {
    position: relative;
    z-index: 2;
    max-width: 690px;
}

#hl-guest-services .gs-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    margin-bottom: 17px;
    color: #d3bee9;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 2.1px;
    text-transform: uppercase;
}

#hl-guest-services .gs-eyebrow::before {
    content: "";
    width: 24px;
    height: 2px;
    background: #b79ad8;
    border-radius: 10px;
}

#hl-guest-services .gs-hero h1 {
    margin: 0 0 13px;
    color: #fff;
    font-family: 'Playfair Display', serif;
    font-size: clamp(34px, 4vw, 47px);
    font-weight: 600;
    line-height: 1.12;
    letter-spacing: -.7px;
}

#hl-guest-services .gs-hero p {
    max-width: 590px;
    margin: 0;
    color: rgba(255,255,255,.72);
    font-size: 13px;
    line-height: 1.9;
}

#hl-guest-services .gs-hero-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 12px;
    margin-top: 24px;
}

#hl-guest-services .gs-hero-link {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    padding: 11px 17px;
    border: 1px solid rgba(255,255,255,.2);
    border-radius: 8px;
    color: #fff;
    background: rgba(255,255,255,.09);
    font-size: 11px;
    font-weight: 700;
    transition: .2s ease;
}

#hl-guest-services .gs-hero-link:hover {
    background: rgba(255,255,255,.17);
    border-color: rgba(255,255,255,.35);
    color: #fff;
    transform: translateY(-2px);
}

#hl-guest-services .gs-hero-mark {
    position: relative;
    z-index: 2;
    display: grid;
    place-items: center;
    width: 90px;
    height: 90px;
    flex: 0 0 90px;
    border: 1px solid rgba(255,255,255,.2);
    border-radius: 24px;
    background: rgba(255,255,255,.1);
    color: #e6d7f5;
    backdrop-filter: blur(12px);
}

#hl-guest-services .gs-hero-mark i {
    font-size: 37px;
}

/* =========================================
   STATISTICS
========================================= */

#hl-guest-services .gs-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 28px;
}

#hl-guest-services .gs-stat {
    position: relative;
    display: flex;
    align-items: center;
    gap: 14px;
    min-width: 0;
    padding: 19px 20px;
    background: #fff;
    border: 1px solid var(--gs-border);
    border-radius: 13px;
    box-shadow: 0 4px 16px rgba(32,40,59,.025);
    transition: transform .22s ease, box-shadow .22s ease;
}

#hl-guest-services .gs-stat:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 24px rgba(32,40,59,.07);
}

#hl-guest-services .gs-stat-icon {
    display: grid;
    place-items: center;
    width: 43px;
    height: 43px;
    flex: 0 0 43px;
    border-radius: 12px;
    font-size: 16px;
}

#hl-guest-services .gs-stat-icon.total {
    background: #f0ebf7;
    color: var(--gs-primary);
}

#hl-guest-services .gs-stat-icon.pending {
    background: #fff5e6;
    color: var(--gs-amber);
}

#hl-guest-services .gs-stat-icon.progress {
    background: #edf3ff;
    color: var(--gs-blue);
}

#hl-guest-services .gs-stat-icon.completed {
    background: #eaf6ef;
    color: var(--gs-green);
}

#hl-guest-services .gs-stat-info {
    min-width: 0;
}

#hl-guest-services .gs-stat-info span {
    display: block;
    color: var(--gs-muted);
    font-size: 10px;
    font-weight: 600;
}

#hl-guest-services .gs-stat-info strong {
    display: block;
    margin-top: 5px;
    color: var(--gs-heading);
    font-size: 25px;
    font-weight: 800;
    line-height: 1;
}

/* =========================================
   MAIN CONTENT GRID
========================================= */

#hl-guest-services .gs-layout {
    display: grid;
    grid-template-columns: minmax(0, 1.02fr) minmax(0, .98fr);
    gap: 22px;
    align-items: start;
}

#hl-guest-services .gs-panel {
    min-width: 0;
    background: #fff;
    border: 1px solid var(--gs-border);
    border-radius: 15px;
    box-shadow: 0 5px 22px rgba(32,40,59,.035);
    overflow: hidden;
}

#hl-guest-services .gs-panel-head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 15px;
    padding: 23px 25px 19px;
    border-bottom: 1px solid #eff0f4;
}

#hl-guest-services .gs-panel-title {
    display: flex;
    align-items: flex-start;
    gap: 12px;
}

#hl-guest-services .gs-panel-title-icon {
    display: grid;
    place-items: center;
    width: 37px;
    height: 37px;
    flex: 0 0 37px;
    border-radius: 10px;
    background: #f3eef9;
    color: var(--gs-primary);
    font-size: 14px;
}

#hl-guest-services .gs-panel-head h2 {
    margin: 0;
    color: var(--gs-heading);
    font-size: 15px;
    font-weight: 800;
    letter-spacing: -.2px;
}

#hl-guest-services .gs-panel-head p {
    margin: 5px 0 0;
    color: var(--gs-muted);
    font-size: 10px;
    line-height: 1.7;
}

#hl-guest-services .gs-panel-body {
    padding: 24px 25px;
}

/* =========================================
   ALERTS
========================================= */

#hl-guest-services .gs-alert {
    display: flex;
    align-items: flex-start;
    gap: 11px;
    padding: 14px 16px;
    border-radius: 10px;
    margin-bottom: 18px;
    font-size: 12px;
    line-height: 1.7;
}

#hl-guest-services .gs-alert > i {
    margin-top: 2px;
    font-size: 15px;
}

#hl-guest-services .gs-alert.success {
    background: #edf7f0;
    border: 1px solid #d8ecdf;
    color: #286b45;
}

#hl-guest-services .gs-alert.error {
    background: #fff1f1;
    border: 1px solid #f2d9da;
    color: #a43e47;
}

#hl-guest-services .gs-errors {
    margin: 0;
    padding-left: 17px;
}

/* =========================================
   BOOKING INFORMATION
========================================= */

#hl-guest-services .gs-booking-summary {
    position: relative;
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 15px;
    border: 1px solid #e9e1f2;
    border-radius: 11px;
    background: linear-gradient(110deg, #faf7fd, #fff);
    margin-bottom: 23px;
}

#hl-guest-services .gs-booking-icon {
    display: grid;
    place-items: center;
    width: 43px;
    height: 43px;
    flex: 0 0 43px;
    border-radius: 11px;
    background: #eee6f7;
    color: var(--gs-primary);
    font-size: 17px;
}

#hl-guest-services .gs-booking-content {
    min-width: 0;
}

#hl-guest-services .gs-booking-content strong {
    display: block;
    color: #30384b;
    font-size: 12px;
    font-weight: 800;
}

#hl-guest-services .gs-booking-content span {
    display: block;
    margin-top: 5px;
    color: #818a99;
    font-size: 10px;
    line-height: 1.6;
}

#hl-guest-services .gs-booking-tag {
    margin-left: auto;
    padding: 6px 9px;
    border-radius: 20px;
    background: #edf7f0;
    color: #28784d;
    font-size: 9px;
    font-weight: 800;
    white-space: nowrap;
}

/* =========================================
   FORM
========================================= */

#hl-guest-services .gs-form-heading {
    display: flex;
    align-items: center;
    gap: 9px;
    margin-bottom: 17px;
    color: #394459;
    font-size: 11px;
    font-weight: 800;
}

#hl-guest-services .gs-form-heading::before {
    content: "";
    width: 3px;
    height: 15px;
    background: var(--gs-primary);
    border-radius: 5px;
}

#hl-guest-services .gs-field {
    margin-bottom: 19px;
}

#hl-guest-services .gs-field label {
    display: flex;
    align-items: center;
    gap: 4px;
    margin-bottom: 8px;
    color: #394459;
    font-size: 11px;
    font-weight: 750;
}

#hl-guest-services .gs-required {
    color: #c45b65;
}

#hl-guest-services .gs-field input,
#hl-guest-services .gs-field select,
#hl-guest-services .gs-field textarea {
    display: block;
    width: 100%;
    min-height: 46px;
    padding: 12px 13px;
    border: 1px solid #e1e5ec;
    border-radius: 8px;
    outline: none;
    background: #fff;
    color: #293449;
    font-family: 'DM Sans', sans-serif;
    font-size: 12px;
    font-weight: 500;
    transition: border-color .2s ease, box-shadow .2s ease, background .2s ease;
}

#hl-guest-services .gs-field input::placeholder,
#hl-guest-services .gs-field textarea::placeholder {
    color: #a4acb9;
    font-weight: 400;
}

#hl-guest-services .gs-field textarea {
    min-height: 120px;
    resize: vertical;
    line-height: 1.7;
}

#hl-guest-services .gs-field input:hover,
#hl-guest-services .gs-field select:hover,
#hl-guest-services .gs-field textarea:hover {
    border-color: #c8bdd8;
}

#hl-guest-services .gs-field input:focus,
#hl-guest-services .gs-field select:focus,
#hl-guest-services .gs-field textarea:focus {
    border-color: #9879bb;
    box-shadow: 0 0 0 3px rgba(118,83,166,.11);
    background: #fefeff;
}

#hl-guest-services .gs-hint {
    display: flex;
    align-items: flex-start;
    gap: 7px;
    margin-top: 8px;
    color: #929aaa;
    font-size: 10px;
    line-height: 1.6;
}

#hl-guest-services .gs-hint i {
    margin-top: 2px;
    color: #9b8aaf;
}

/* =========================================
   SUBMIT BUTTON
========================================= */

#hl-guest-services .gs-submit {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    width: 100%;
    min-height: 49px;
    padding: 13px 18px;
    border: 0;
    border-radius: 9px;
    background: linear-gradient(110deg, #303c56, #4c4269);
    color: #fff;
    font-family: 'DM Sans', sans-serif;
    font-size: 12px;
    font-weight: 800;
    cursor: pointer;
    box-shadow: 0 6px 16px rgba(48,60,86,.15);
    transition: transform .2s ease, box-shadow .2s ease, background .2s ease;
}

#hl-guest-services .gs-submit:hover {
    background: linear-gradient(110deg, #7653a6, #60418e);
    transform: translateY(-2px);
    box-shadow: 0 9px 20px rgba(118,83,166,.22);
}

#hl-guest-services .gs-submit:active {
    transform: translateY(0);
}

#hl-guest-services .gs-submit:disabled {
    opacity: .65;
    cursor: not-allowed;
    transform: none;
}

#hl-guest-services .gs-footnote {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    margin-top: 17px;
    color: #8d96a5;
    font-size: 10px;
    line-height: 1.7;
}

#hl-guest-services .gs-footnote i {
    margin-top: 2px;
    color: #a28bbd;
}

/* =========================================
   REQUEST ACTIVITY
========================================= */

#hl-guest-services .gs-activity-count {
    padding: 6px 10px;
    border-radius: 20px;
    background: #f3eef9;
    color: var(--gs-primary);
    font-size: 9px;
    font-weight: 800;
    white-space: nowrap;
}

#hl-guest-services .gs-request-list {
    display: grid;
    gap: 13px;
}

#hl-guest-services .gs-request {
    position: relative;
    padding: 17px 17px 16px;
    border: 1px solid #e9ebf0;
    border-radius: 11px;
    background: #fff;
    transition: border-color .2s ease, box-shadow .2s ease, transform .2s ease;
}

#hl-guest-services .gs-request:hover {
    border-color: #d7c9e7;
    box-shadow: 0 7px 20px rgba(32,40,59,.045);
    transform: translateY(-2px);
}

#hl-guest-services .gs-request-top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
}

#hl-guest-services .gs-request-code {
    display: flex;
    align-items: center;
    gap: 6px;
    color: var(--gs-primary);
    font-size: 9px;
    font-weight: 800;
    letter-spacing: .8px;
}

#hl-guest-services .gs-request-code i {
    font-size: 9px;
}

#hl-guest-services .gs-request h3 {
    margin: 7px 0 6px;
    color: #293449;
    font-size: 13px;
    font-weight: 800;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

#hl-guest-services .gs-request-desc {
    margin: 0;
    color: #7d8797;
    font-size: 11px;
    line-height: 1.7;
    overflow-wrap: anywhere;
}

/* =========================================
   STATUS
========================================= */

#hl-guest-services .gs-status {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 7px 10px;
    border-radius: 20px;
    font-size: 9px;
    font-weight: 800;
    white-space: nowrap;
}

#hl-guest-services .gs-status::before {
    content: "";
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: currentColor;
}

#hl-guest-services .gs-status.pending {
    color: #9a681d;
    background: #fff6e8;
}

#hl-guest-services .gs-status.in_progress {
    color: #456fb0;
    background: #edf4ff;
}

#hl-guest-services .gs-status.completed {
    color: #28784d;
    background: #edf7f0;
}

#hl-guest-services .gs-status.cancelled {
    color: #a14b51;
    background: #fff0f0;
}

/* =========================================
   REQUEST PROGRESS
========================================= */

#hl-guest-services .gs-progress {
    display: flex;
    align-items: center;
    gap: 6px;
    margin-top: 15px;
}

#hl-guest-services .gs-progress-step {
    height: 4px;
    flex: 1;
    border-radius: 10px;
    background: #edf0f4;
}

#hl-guest-services .gs-progress-step.active {
    background: #9a7cbd;
}

#hl-guest-services .gs-progress-step.done {
    background: #4c9a70;
}

/* =========================================
   REQUEST METADATA
========================================= */

#hl-guest-services .gs-request-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 9px 15px;
    margin-top: 13px;
    padding-top: 12px;
    border-top: 1px solid #f0f1f4;
    color: #8a93a2;
    font-size: 10px;
}

#hl-guest-services .gs-request-meta span {
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

#hl-guest-services .gs-request-meta i {
    color: #a18ab9;
    font-size: 10px;
}

/* =========================================
   RESOLUTION MESSAGE
========================================= */

#hl-guest-services .gs-resolution {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    margin-top: 13px;
    padding: 12px;
    border: 1px solid #dceee2;
    border-radius: 9px;
    background: #f1f8f3;
    color: #4c705b;
    font-size: 10px;
    line-height: 1.7;
}

#hl-guest-services .gs-resolution-icon {
    display: grid;
    place-items: center;
    width: 25px;
    height: 25px;
    flex: 0 0 25px;
    border-radius: 7px;
    background: #e1f1e6;
    color: #368458;
}

#hl-guest-services .gs-resolution-content strong {
    display: block;
    margin-bottom: 3px;
    color: #32704b;
    font-size: 10px;
    font-weight: 800;
}

/* =========================================
   EMPTY STATES
========================================= */

#hl-guest-services .gs-empty {
    padding: 35px 22px;
    text-align: center;
    border: 1px dashed #dfe2e9;
    border-radius: 11px;
    background: #fcfcfd;
}

#hl-guest-services .gs-empty-icon {
    display: grid;
    place-items: center;
    width: 53px;
    height: 53px;
    margin: 0 auto 15px;
    border-radius: 16px;
    background: #f2edf8;
    color: var(--gs-primary);
    font-size: 20px;
}

#hl-guest-services .gs-empty strong {
    display: block;
    color: #30384b;
    font-size: 12px;
    font-weight: 800;
}

#hl-guest-services .gs-empty p {
    max-width: 300px;
    margin: 8px auto 0;
    color: #8b94a3;
    font-size: 10px;
    line-height: 1.8;
}

#hl-guest-services .gs-empty-link {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    margin-top: 16px;
    color: var(--gs-primary);
    font-size: 11px;
    font-weight: 800;
    transition: gap .2s ease;
}

#hl-guest-services .gs-empty-link:hover {
    gap: 11px;
    color: var(--gs-primary-dark);
}

/* =========================================
   PREMIUM DIRECT CONTACT CENTER
========================================= */

#hl-guest-services .gs-contact-section {
    margin-top: 25px;
}

#hl-guest-services .gs-contact-hero {
    position: relative;
    overflow: hidden;
    padding: 30px 32px;
    border-radius: 15px;

    background:
        radial-gradient(circle at 90% 10%, rgba(171, 139, 211, .20), transparent 35%),
        linear-gradient(115deg, #26334d, #44365d);

    color: #fff;
}

#hl-guest-services .gs-contact-hero::after {
    content: "";
    position: absolute;
    width: 180px;
    height: 180px;
    right: 35px;
    top: -110px;
    border: 1px solid rgba(255,255,255,.13);
    border-radius: 50%;
    box-shadow: 0 0 0 35px rgba(255,255,255,.035);
}

#hl-guest-services .gs-contact-eyebrow {
    color: #d8c3ed;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 2px;
    text-transform: uppercase;
}

#hl-guest-services .gs-contact-hero h2 {
    position: relative;
    z-index: 1;
    margin: 10px 0 8px;
    color: #fff;
    font-family: 'Playfair Display', serif;
    font-size: 27px;
    font-weight: 600;
}

#hl-guest-services .gs-contact-hero p {
    position: relative;
    z-index: 1;
    max-width: 620px;
    margin: 0;
    color: rgba(255,255,255,.72);
    font-size: 11px;
    line-height: 1.8;
}

#hl-guest-services .gs-contact-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
    margin-top: 17px;
}

#hl-guest-services .gs-contact-card {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    min-width: 0;
    min-height: 195px;
    padding: 20px;
    border: 1px solid #e9eaf0;
    border-radius: 13px;
    background: #fff;
    box-shadow: 0 5px 20px rgba(32,40,59,.035);
    transition: .22s ease;
}

#hl-guest-services .gs-contact-card:hover {
    transform: translateY(-4px);
    border-color: #d8c9e8;
    box-shadow: 0 12px 26px rgba(32,40,59,.07);
}

#hl-guest-services .gs-contact-icon {
    display: grid;
    place-items: center;
    width: 43px;
    height: 43px;
    margin-bottom: 15px;
    border-radius: 12px;
    background: #f2edf8;
    color: #7653a6;
    font-size: 17px;
}

#hl-guest-services .gs-contact-card h3 {
    margin: 0 0 7px;
    color: #293449;
    font-size: 13px;
    font-weight: 800;
}

#hl-guest-services .gs-contact-card p {
    flex: 1;
    margin: 0;
    color: #828c9c;
    font-size: 10px;
    line-height: 1.75;
}

#hl-guest-services .gs-contact-action {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin-top: 17px;
    padding: 9px 12px;
    border: 1px solid #e8e0f0;
    border-radius: 7px;
    background: #faf8fc;
    color: #705092;
    font-size: 10px;
    font-weight: 800;
    transition: .2s ease;
}

#hl-guest-services .gs-contact-action:hover {
    background: #7653a6;
    border-color: #7653a6;
    color: #fff;
}

#hl-guest-services .gs-contact-action.disabled {
    background: #f5f6f8;
    border-color: #eceef2;
    color: #a0a7b2;
    cursor: not-allowed;
}

#hl-guest-services .gs-contact-card.emergency .gs-contact-icon {
    background: #fff0f0;
    color: #b94d55;
}

#hl-guest-services .gs-contact-card.emergency .gs-contact-action {
    border-color: #f0d9da;
    background: #fff7f7;
    color: #a9444c;
}

#hl-guest-services .gs-contact-card.emergency .gs-contact-action:hover {
    background: #a9444c;
    color: #fff;
}

#hl-guest-services .gs-contact-note {
    display: flex;
    align-items: flex-start;
    gap: 11px;
    margin-top: 15px;
    padding: 14px 16px;
    border: 1px solid #e9e4f0;
    border-radius: 10px;
    background: #faf8fc;
    color: #7e8797;
    font-size: 10px;
    line-height: 1.8;
}

#hl-guest-services .gs-contact-note i {
    margin-top: 3px;
    color: #8a6aac;
}

/* =========================================
   RESPONSIVE
========================================= */

@media (max-width: 1000px) {
    #hl-guest-services .gs-layout {
        grid-template-columns: 1fr;
    }

    #hl-guest-services .gs-request-list {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    #hl-guest-services .gs-contact-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 700px) {
    #hl-guest-services {
        padding: 25px 0 55px;
    }

    #hl-guest-services .gs-wrap {
        width: calc(100% - 30px);
    }

    #hl-guest-services .gs-hero {
        min-height: auto;
        padding: 30px 25px;
        border-radius: 15px;
    }

    #hl-guest-services .gs-hero-mark {
        width: 65px;
        height: 65px;
        flex-basis: 65px;
        border-radius: 18px;
    }

    #hl-guest-services .gs-hero-mark i {
        font-size: 27px;
    }

    #hl-guest-services .gs-hero h1 {
        font-size: 35px;
    }

    #hl-guest-services .gs-hero p {
        font-size: 11px;
    }

    #hl-guest-services .gs-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }

    #hl-guest-services .gs-stat {
        padding: 15px;
        gap: 11px;
    }

    #hl-guest-services .gs-stat-icon {
        width: 37px;
        height: 37px;
        flex-basis: 37px;
        font-size: 14px;
    }

    #hl-guest-services .gs-stat-info strong {
        font-size: 22px;
    }

    #hl-guest-services .gs-panel-head {
        padding: 19px 17px 16px;
    }

    #hl-guest-services .gs-panel-body {
        padding: 19px 17px;
    }

    #hl-guest-services .gs-request-list {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 600px) {
    #hl-guest-services .gs-contact-hero {
        padding: 24px 21px;
    }

    #hl-guest-services .gs-contact-hero h2 {
        font-size: 23px;
    }

    #hl-guest-services .gs-contact-grid {
        grid-template-columns: 1fr;
    }

    #hl-guest-services .gs-contact-card {
        min-height: 165px;
    }
}

@media (max-width: 430px) {
    #hl-guest-services .gs-hero {
        padding: 26px 21px;
    }

    #hl-guest-services .gs-hero-mark {
        display: none;
    }

    #hl-guest-services .gs-hero h1 {
        font-size: 31px;
    }

    #hl-guest-services .gs-eyebrow {
        font-size: 9px;
        letter-spacing: 1.5px;
    }

    #hl-guest-services .gs-stat {
        padding: 13px 11px;
    }

    #hl-guest-services .gs-stat-info span {
        font-size: 9px;
    }

    #hl-guest-services .gs-stat-info strong {
        font-size: 21px;
    }

    #hl-guest-services .gs-booking-summary {
        flex-wrap: wrap;
    }

    #hl-guest-services .gs-booking-tag {
        margin-left: 56px;
    }

    #hl-guest-services .gs-request-top {
        flex-direction: column;
    }

    #hl-guest-services .gs-request-meta {
        gap: 9px 12px;
    }

    #hl-guest-services .gs-support {
        align-items: flex-start;
    }
}

/* =========================================
   ACCESSIBILITY
========================================= */

@media (prefers-reduced-motion: reduce) {
    #hl-guest-services *,
    #hl-guest-services *::before,
    #hl-guest-services *::after {
        scroll-behavior: auto !important;
        transition-duration: .01ms !important;
        animation-duration: .01ms !important;
    }
}
</style>

<main id="hl-guest-services">

<div class="gs-wrap">

    <!-- =====================================
         HERO
    ====================================== -->

    <section class="gs-hero">

        <div class="gs-hero-copy">

            <div class="gs-eyebrow">
                HOTEL LUXURY EXPERIENCE
            </div>

            <h1>Guest Service Center</h1>

            <p>
                Your comfort is our priority. Request personalized assistance,
                connect with our hotel team and stay informed throughout
                your experience at HotelLux.
            </p>

            <div class="gs-hero-actions">

                <a href="#gs-request-form" class="gs-hero-link">
                    <i class="fa-solid fa-plus"></i>
                    New service request
                </a>

                <a href="#gs-activity" class="gs-hero-link">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                    Track your requests
                </a>

                <a href="#gs-direct-contact" class="gs-hero-link">
                    <i class="fa-solid fa-headset"></i>
                    Contact HotelLux
                </a>

            </div>

        </div>

        <div class="gs-hero-mark" aria-hidden="true">
            <i class="fa-solid fa-concierge-bell"></i>
        </div>

    </section>

    <!-- =====================================
         ALERT MESSAGES
    ====================================== -->

    <?php if (isset($_GET['submitted'])): ?>

        <div class="gs-alert success" role="status">

            <i class="fa-solid fa-circle-check"></i>

            <div>
                <strong>Your request has been received.</strong>
                Our team has been notified. You can follow its progress
                in your request activity.
            </div>

        </div>

    <?php endif; ?>

    <?php if ($errors): ?>

        <div class="gs-alert error" role="alert">

            <i class="fa-solid fa-circle-exclamation"></i>

            <div>
                <strong>Please review the following:</strong>

                <ul class="gs-errors">
                    <?php foreach ($errors as $error): ?>
                        <li><?= $escape($error) ?></li>
                    <?php endforeach; ?>
                </ul>

            </div>

        </div>

    <?php endif; ?>

    <!-- =====================================
         STATISTICS
    ====================================== -->

    <section class="gs-stats" aria-label="Request overview">

        <div class="gs-stat">
            <div class="gs-stat-icon total">
                <i class="fa-solid fa-layer-group"></i>
            </div>
            <div class="gs-stat-info">
                <span>Total requests</span>
                <strong><?= $statusCounts['total'] ?></strong>
            </div>
        </div>

        <div class="gs-stat">
            <div class="gs-stat-icon pending">
                <i class="fa-regular fa-hourglass-half"></i>
            </div>
            <div class="gs-stat-info">
                <span>Awaiting action</span>
                <strong><?= $statusCounts['pending'] ?></strong>
            </div>
        </div>

        <div class="gs-stat">
            <div class="gs-stat-icon progress">
                <i class="fa-solid fa-arrows-rotate"></i>
            </div>
            <div class="gs-stat-info">
                <span>In progress</span>
                <strong><?= $statusCounts['in_progress'] ?></strong>
            </div>
        </div>

        <div class="gs-stat">
            <div class="gs-stat-icon completed">
                <i class="fa-solid fa-circle-check"></i>
            </div>
            <div class="gs-stat-info">
                <span>Completed</span>
                <strong><?= $statusCounts['completed'] ?></strong>
            </div>
        </div>

    </section>

    <!-- =====================================
         MAIN LAYOUT
    ====================================== -->

    <div class="gs-layout">

        <!-- =================================
             NEW REQUEST FORM
        ================================== -->

        <section class="gs-panel" id="gs-request-form">

            <div class="gs-panel-head">

                <div class="gs-panel-title">

                    <div class="gs-panel-title-icon">
                        <i class="fa-solid fa-clipboard-list"></i>
                    </div>

                    <div>
                        <h2>Make a service request</h2>
                        <p>
                            Let us know what you need. Our team is here to help.
                        </p>
                    </div>

                </div>

            </div>

            <div class="gs-panel-body">

                <?php if ($activeBookings): ?>

                    <div class="gs-booking-summary">

                        <div class="gs-booking-icon">
                            <i class="fa-solid fa-hotel"></i>
                        </div>

                        <div class="gs-booking-content">

                            <strong>
                                <?= $escape($selectedBooking['room_name'] ?? $activeBookings[0]['room_name']) ?>
                            </strong>

                            <span>
                                Active confirmed stay ·

                                <?= $escape(date(
                                    'd M',
                                    strtotime($selectedBooking['booking_date'] ?? $activeBookings[0]['booking_date'])
                                )) ?>

                                –

                                <?= $escape(date(
                                    'd M Y',
                                    strtotime($selectedBooking['check_out'] ?? $activeBookings[0]['check_out'])
                                )) ?>
                            </span>

                        </div>

                        <span class="gs-booking-tag">
                            <i class="fa-solid fa-circle-check"></i>
                            Active stay
                        </span>

                    </div>

                    <div class="gs-form-heading">
                        Request details
                    </div>

                    <form
                        method="post"
                        action="/hotel-booking/guest-services.php"
                        id="gsRequestForm"
                    >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= $escape($csrfToken) ?>"
                        >

                        <?php if (count($activeBookings) > 1): ?>

                            <div class="gs-field">

                                <label for="gs-order">
                                    Select reservation
                                    <span class="gs-required">*</span>
                                </label>

                                <select
                                    id="gs-order"
                                    name="order_id"
                                    required
                                >

                                    <?php foreach ($activeBookings as $booking): ?>

                                        <option
                                            value="<?= (int) $booking['id'] ?>"
                                            <?= (int) $booking['id'] === $selectedOrderId ? 'selected' : '' ?>
                                        >

                                            <?= $escape($booking['room_name']) ?>

                                            ·

                                            <?= $escape(date(
                                                'd M',
                                                strtotime($booking['booking_date'])
                                            )) ?>

                                            –

                                            <?= $escape(date(
                                                'd M Y',
                                                strtotime($booking['check_out'])
                                            )) ?>

                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                        <?php else: ?>

                            <input
                                type="hidden"
                                name="order_id"
                                value="<?= (int) $activeBookings[0]['id'] ?>"
                            >

                        <?php endif; ?>

                        <div class="gs-field">

                            <label for="gs-type">
                                Service category
                                <span class="gs-required">*</span>
                            </label>

                            <select
                                id="gs-type"
                                name="service_type"
                                required
                            >

                                <option value="">
                                    Choose the type of assistance
                                </option>

                                <?php foreach ($serviceTypes as $key => $label): ?>

                                    <option
                                        value="<?= $escape($key) ?>"
                                        <?= (($_POST['service_type'] ?? '') === $key) ? 'selected' : '' ?>
                                    >
                                        <?= $escape($label) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="gs-field">

                            <label for="gs-title">
                                Request title
                                <span class="gs-required">*</span>
                            </label>

                            <input
                                id="gs-title"
                                name="title"
                                type="text"
                                maxlength="150"
                                placeholder="e.g. Please send two extra pillows"
                                value="<?= $escape($_POST['title'] ?? '') ?>"
                                required
                            >

                        </div>

                        <div class="gs-field">

                            <label for="gs-description">
                                Additional details
                                <span class="gs-required">*</span>
                            </label>

                            <textarea
                                id="gs-description"
                                name="description"
                                maxlength="2000"
                                minlength="5"
                                placeholder="Please share any details that will help our team assist you..."
                                required
                            ><?= $escape($_POST['description'] ?? '') ?></textarea>

                            <span class="gs-hint">
                                <i class="fa-solid fa-shield-halved"></i>
                                Please avoid sharing payment details or other sensitive information.
                            </span>

                        </div>

                        <button class="gs-submit" type="submit">

                            <i class="fa-solid fa-paper-plane"></i>

                            Submit service request

                            <i class="fa-solid fa-arrow-right"></i>

                        </button>

                    </form>

                    <div class="gs-footnote">

                        <i class="fa-solid fa-circle-info"></i>

                        <span>
                            For urgent safety concerns, please contact the
                            hotel reception directly. Online requests are
                            monitored by our hotel team.
                        </span>

                    </div>

                <?php else: ?>

                    <div class="gs-empty">

                        <div class="gs-empty-icon">
                            <i class="fa-regular fa-calendar-xmark"></i>
                        </div>

                        <strong>
                            Service requests are available during your stay
                        </strong>

                        <p>
                            We couldn't find a confirmed reservation with an
                            active stay on your account. Once your confirmed
                            stay begins, you can request assistance here.
                        </p>

                        <a
                            href="/hotel-booking/my-bookings.php"
                            class="gs-empty-link"
                        >
                            View my reservations
                            <i class="fa-solid fa-arrow-right"></i>
                        </a>

                    </div>

                <?php endif; ?>

            </div>

        </section>

        <!-- =================================
             REQUEST ACTIVITY
        ================================== -->

        <section class="gs-panel" id="gs-activity">

            <div class="gs-panel-head">

                <div class="gs-panel-title">

                    <div class="gs-panel-title-icon">
                        <i class="fa-solid fa-list-check"></i>
                    </div>

                    <div>
                        <h2>Your request activity</h2>
                        <p>
                            Track the latest updates from our hotel team.
                        </p>
                    </div>

                </div>

                <span class="gs-activity-count">
                    <?= count($requests) ?> requests
                </span>

            </div>

            <div class="gs-panel-body">

                <?php if ($requests): ?>

                    <div class="gs-request-list">

                        <?php foreach ($requests as $request): ?>

                            <?php

                            $requestStatus = $request['status'];

                            ?>

                            <article class="gs-request">

                                <div class="gs-request-top">

                                    <div>

                                        <div class="gs-request-code">
                                            <i class="fa-solid fa-ticket"></i>
                                            <?= $escape($request['request_code']) ?>
                                        </div>

                                        <h3>
                                            <?= $escape($request['title']) ?>
                                        </h3>

                                    </div>

                                    <span class="gs-status <?= $escape($requestStatus) ?>">

                                        <?= $escape(
                                            $statusLabels[$requestStatus]
                                            ?? ucfirst($requestStatus)
                                        ) ?>

                                    </span>

                                </div>

                                <p class="gs-request-desc">
                                    <?= nl2br($escape($request['description'])) ?>
                                </p>

                                <?php if ($requestStatus !== 'cancelled'): ?>

                                    <div class="gs-progress" aria-label="Request progress">

                                        <span class="gs-progress-step active"></span>

                                        <span class="gs-progress-step <?= in_array($requestStatus, ['in_progress', 'completed'], true) ? 'active' : '' ?>"></span>

                                        <span class="gs-progress-step <?= $requestStatus === 'completed' ? 'done' : '' ?>"></span>

                                    </div>

                                <?php endif; ?>

                                <div class="gs-request-meta">

                                    <span>
                                        <i class="fa-solid fa-bed"></i>
                                        <?= $escape($request['room_name']) ?>
                                    </span>

                                    <span>
                                        <i class="fa-solid fa-tag"></i>
                                        <?= $escape(
                                            $serviceTypes[$request['service_type']]
                                            ?? 'Guest request'
                                        ) ?>
                                    </span>

                                    <span>
                                        <i class="fa-regular fa-clock"></i>
                                        <?= $escape(date(
                                            'd M Y, h:i A',
                                            strtotime($request['created_at'])
                                        )) ?>
                                    </span>

                                </div>

                                <?php if (
                                    $requestStatus === 'completed'
                                    && !empty($request['resolution_message'])
                                ): ?>

                                    <div class="gs-resolution">

                                        <div class="gs-resolution-icon">
                                            <i class="fa-solid fa-check"></i>
                                        </div>

                                        <div class="gs-resolution-content">

                                            <strong>
                                                HotelLux team update
                                            </strong>

                                            <?= $escape($request['resolution_message']) ?>

                                        </div>

                                    </div>

                                <?php endif; ?>

                            </article>

                        <?php endforeach; ?>

                    </div>

                <?php else: ?>

                    <div class="gs-empty">

                        <div class="gs-empty-icon">
                            <i class="fa-regular fa-clipboard"></i>
                        </div>

                        <strong>
                            No service requests yet
                        </strong>

                        <p>
                            Your submitted requests and their progress
                            will appear here. Whenever you need assistance,
                            our team is just a request away.
                        </p>

                    </div>

                <?php endif; ?>

            </div>

        </section>

    </div>

    <!-- =====================================
         PREMIUM DIRECT CONTACT CENTER
    ====================================== -->

    <section class="gs-contact-section" id="gs-direct-contact">

        <div class="gs-contact-hero">

            <div class="gs-contact-eyebrow">
                PERSONALIZED HOTEL ASSISTANCE
            </div>

            <h2>We're Just a Call Away.</h2>

            <p>
                Need immediate assistance? Connect directly with our
                HotelLux team through your preferred contact channel.
                We're committed to making every moment of your stay comfortable.
            </p>

        </div>

        <div class="gs-contact-grid">

            <!-- RECEPTION -->

            <article class="gs-contact-card">

                <div class="gs-contact-icon">
                    <i class="fa-solid fa-phone-volume"></i>
                </div>

                <h3>Call Reception</h3>

                <p>
                    Speak with our front desk team for reservations,
                    general enquiries and immediate hotel assistance.
                </p>

                <?php if ($receptionNumber !== ''): ?>

                    <a
                        href="tel:<?= $escape($receptionNumber) ?>"
                        class="gs-contact-action"
                    >
                        <i class="fa-solid fa-phone"></i>
                        Call Hotel
                    </a>

                <?php else: ?>

                    <span class="gs-contact-action disabled">
                        <i class="fa-solid fa-phone"></i>
                        Contact unavailable
                    </span>

                <?php endif; ?>

            </article>

            <!-- WHATSAPP -->

            <article class="gs-contact-card">

                <div class="gs-contact-icon">
                    <i class="fa-brands fa-whatsapp"></i>
                </div>

                <h3>WhatsApp Concierge</h3>

                <p>
                    Send a direct message to our hotel team for
                    assistance, enquiries and special requests.
                </p>

                <?php if ($whatsappNumber !== ''): ?>

                    <a
                        href="https://wa.me/<?= $escape($whatsappNumber) ?>?text=<?= $escape($whatsappMessage) ?>"
                        class="gs-contact-action"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        <i class="fa-brands fa-whatsapp"></i>
                        Chat on WhatsApp
                    </a>

                <?php else: ?>

                    <span class="gs-contact-action disabled">
                        <i class="fa-brands fa-whatsapp"></i>
                        Contact unavailable
                    </span>

                <?php endif; ?>

            </article>

            <!-- EMAIL -->

            <article class="gs-contact-card">

                <div class="gs-contact-icon">
                    <i class="fa-regular fa-envelope"></i>
                </div>

                <h3>Email Support</h3>

                <p>
                    For detailed enquiries, suggestions or non-urgent
                    matters, write to our support team.
                </p>

                <?php if (
                    $supportEmail !== ''
                    && filter_var($supportEmail, FILTER_VALIDATE_EMAIL)
                ): ?>

                    <a
                        href="mailto:<?= $escape($supportEmail) ?>?subject=HotelLux%20Guest%20Assistance"
                        class="gs-contact-action"
                    >
                        <i class="fa-regular fa-paper-plane"></i>
                        Send an Email
                    </a>

                <?php else: ?>

                    <span class="gs-contact-action disabled">
                        <i class="fa-regular fa-envelope"></i>
                        Contact unavailable
                    </span>

                <?php endif; ?>

            </article>

            <!-- EMERGENCY -->

            <article class="gs-contact-card emergency">

                <div class="gs-contact-icon">
                    <i class="fa-solid fa-shield-heart"></i>
                </div>

                <h3>Emergency Assistance</h3>

                <p>
                    For urgent safety or security concerns,
                    contact the designated hotel emergency team.
                </p>

                <?php if ($emergencyNumber !== ''): ?>

                    <a
                        href="tel:<?= $escape($emergencyNumber) ?>"
                        class="gs-contact-action"
                    >
                        <i class="fa-solid fa-phone"></i>
                        Emergency Contact
                    </a>

                <?php else: ?>

                    <span class="gs-contact-action disabled">
                        <i class="fa-solid fa-phone"></i>
                        Contact unavailable
                    </span>

                <?php endif; ?>

            </article>

        </div>

        <div class="gs-contact-note">

            <i class="fa-solid fa-circle-info"></i>

            <span>
                <strong>Guest assistance information:</strong>
                Contact options are available once official hotel details
                have been configured. For urgent emergencies, use the
                appropriate local emergency services where necessary.
                Online service requests are not monitored as an emergency channel.
            </span>

        </div>

    </section>

</div>

</main>

<script>
(function () {

    const form = document.getElementById('gsRequestForm');

    if (!form) {
        return;
    }

    form.addEventListener('submit', function () {

        const button = form.querySelector('button[type="submit"]');

        if (button) {

            button.disabled = true;

            button.innerHTML =
                '<i class="fa-solid fa-spinner fa-spin"></i> ' +
                'Submitting request...';

        }

    });

})();
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
