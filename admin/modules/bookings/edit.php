
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/db.php';

/* -------------------------------------------------
   HELPERS
------------------------------------------------- */

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function money($amount) {
    return '₹' . number_format((float)$amount, 2);
}

/* -------------------------------------------------
   VALIDATE BOOKING ID
------------------------------------------------- */

if (
    !isset($_GET['id']) ||
    filter_var($_GET['id'], FILTER_VALIDATE_INT) === false ||
    (int)$_GET['id'] <= 0
) {
    header("Location: list.php");
    exit;
}

$booking_id = (int)$_GET['id'];

/* -------------------------------------------------
   FETCH BOOKING
------------------------------------------------- */

$sql = "
    SELECT
        o.id,
        o.user_name,
        o.email,
        o.room_id,
        o.booking_date,
        o.check_out,
        o.amount,
        o.payment_method,
        o.booking_status,
        r.name AS room_name
    FROM orders o
    LEFT JOIN rooms r ON o.room_id = r.id
    WHERE o.id = ?
    LIMIT 1
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    error_log("Booking edit prepare failed: " . $conn->error);
    header("Location: list.php?error=load_failed");
    exit;
}

$stmt->bind_param("i", $booking_id);
$stmt->execute();

$result = $stmt->get_result();
$booking = $result->fetch_assoc();

$stmt->close();

if (!$booking) {
    header("Location: list.php?error=booking_not_found");
    exit;
}

/* Only confirmed reservations can be edited */

if ($booking['booking_status'] !== 'confirmed') {
    header("Location: list.php?error=booking_not_editable");
    exit;
}

/* -------------------------------------------------
   FETCH ROOMS
------------------------------------------------- */

$rooms = [];

$room_result = $conn->query("
    SELECT id, name, price, status
    FROM rooms
    ORDER BY name ASC
");

if ($room_result) {
    while ($room = $room_result->fetch_assoc()) {
        $rooms[] = $room;
    }
}

/* -------------------------------------------------
   CSRF TOKEN
------------------------------------------------- */

if (empty($_SESSION['booking_csrf_token'])) {
    $_SESSION['booking_csrf_token'] = bin2hex(random_bytes(32));
}

/* -------------------------------------------------
   ALERT MESSAGES
------------------------------------------------- */

$success_message = '';
$error_message = '';

$error_code = $_GET['error'] ?? '';

$error_messages = [
    'invalid_dates' => 'Please select valid check-in and check-out dates.',
    'room_unavailable' => 'The selected room is already booked for these dates.',
    'invalid_room' => 'Please select a valid room.',
    'save_failed' => 'Unable to update the reservation. Please try again.',
];

if (isset($error_messages[$error_code])) {
    $error_message = $error_messages[$error_code];
}

if (isset($_GET['success'])) {
    $success_message = 'Reservation updated successfully.';
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Reservation #<?= e($booking['id']) ?> | HotelLux Admin</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <style>
        :root {
            --navy: #111827;
            --navy-light: #1f2937;
            --purple: #7161d8;
            --purple-dark: #5c4cc4;
            --text: #202938;
            --muted: #7b8495;
            --border: #e7eaf0;
            --surface: #ffffff;
            --background: #f5f6fa;
            --success: #16834a;
            --success-bg: #edf9f1;
            --danger: #c33c3c;
            --danger-bg: #fff1f1;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: var(--background);
            color: var(--text);
            min-height: 100vh;
        }

        button,
        input,
        select {
            font: inherit;
        }

        .page-wrapper {
            width: min(1120px, 100%);
            margin: 0 auto;
            padding: 38px 28px 55px;
        }

        /* PAGE HEADER */

        .breadcrumb {
            display: flex;
            align-items: center;
            gap: 9px;
            color: var(--muted);
            font-size: 12px;
            margin-bottom: 18px;
        }

        .breadcrumb a {
            color: var(--muted);
            text-decoration: none;
        }

        .breadcrumb a:hover {
            color: var(--purple);
        }

        .breadcrumb i {
            font-size: 10px;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 20px;
            flex-wrap: wrap;
            margin-bottom: 27px;
        }

        .page-title {
            font-size: 27px;
            font-weight: 800;
            letter-spacing: -0.8px;
            color: var(--navy);
            margin-bottom: 8px;
        }

        .page-description {
            color: var(--muted);
            font-size: 13px;
            line-height: 1.6;
        }

        .back-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
            padding: 11px 16px;
            border: 1px solid var(--border);
            border-radius: 9px;
            background: var(--surface);
            color: #374151;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            transition: .2s ease;
        }

        .back-button:hover {
            border-color: #c9c2f4;
            color: var(--purple);
            background: #faf9ff;
            transform: translateY(-1px);
        }

        /* MAIN CARD */

        .booking-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 5px 22px rgba(17, 24, 39, .035);
        }

        .card-header {
            padding: 23px 27px;
            border-bottom: 1px solid var(--border);
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
        }

        .card-heading {
            display: flex;
            align-items: center;
            gap: 13px;
        }

        .heading-icon {
            width: 43px;
            height: 43px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 11px;
            background: #f0eeff;
            color: var(--purple);
            font-size: 17px;
        }

        .card-heading h2 {
            font-size: 16px;
            font-weight: 700;
            color: var(--navy);
            margin-bottom: 5px;
        }

        .booking-reference {
            font-size: 12px;
            color: var(--muted);
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 7px 12px;
            border-radius: 30px;
            background: var(--success-bg);
            color: var(--success);
            font-size: 11px;
            font-weight: 700;
            text-transform: capitalize;
        }

        .status-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: currentColor;
        }

        .card-content {
            padding: 28px;
        }

        /* ALERTS */

        .alert {
            display: flex;
            align-items: flex-start;
            gap: 11px;
            padding: 14px 16px;
            border-radius: 9px;
            margin-bottom: 22px;
            font-size: 13px;
            line-height: 1.6;
        }

        .alert i {
            margin-top: 2px;
        }

        .alert-success {
            color: var(--success);
            background: var(--success-bg);
            border: 1px solid #d4efdc;
        }

        .alert-error {
            color: var(--danger);
            background: var(--danger-bg);
            border: 1px solid #f4dada;
        }

        /* SECTION HEADINGS */

        .section-heading {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 17px;
        }

        .section-heading i {
            color: var(--purple);
            font-size: 14px;
        }

        .section-heading h3 {
            font-size: 14px;
            font-weight: 700;
            color: var(--navy);
        }

        .section-heading span {
            color: var(--muted);
            font-size: 11px;
            margin-left: auto;
        }

        /* GUEST SUMMARY */

        .guest-info {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            border: 1px solid var(--border);
            border-radius: 11px;
            overflow: hidden;
            margin-bottom: 30px;
        }

        .info-item {
            padding: 17px 19px;
            min-width: 0;
            background: #fff;
        }

        .info-item:nth-child(odd) {
            border-right: 1px solid var(--border);
        }

        .info-item:nth-child(-n+2) {
            border-bottom: 1px solid var(--border);
        }

        .info-label {
            color: var(--muted);
            font-size: 11px;
            font-weight: 500;
            margin-bottom: 8px;
        }

        .info-value {
            color: var(--text);
            font-size: 13px;
            font-weight: 650;
            overflow-wrap: anywhere;
        }

        .amount-value {
            color: var(--success);
            font-weight: 750;
        }

        /* FORM */

        .form-section {
            margin-top: 4px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 21px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 9px;
            min-width: 0;
        }

        .form-group.full-width {
            grid-column: 1 / -1;
        }

        .form-group label {
            color: #374151;
            font-size: 12px;
            font-weight: 650;
        }

        .required {
            color: #dc5555;
            margin-left: 2px;
        }

        .input-wrapper {
            position: relative;
        }

        .input-wrapper > i {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: #9299a8;
            font-size: 13px;
            pointer-events: none;
        }

        .form-control {
            width: 100%;
            height: 47px;
            padding: 0 14px;
            border: 1px solid #dfe3eb;
            border-radius: 8px;
            background: #fff;
            color: #273244;
            font-size: 13px;
            outline: none;
            transition: border-color .2s, box-shadow .2s;
        }

        .input-wrapper .form-control {
            padding-left: 39px;
        }

        .form-control:focus {
            border-color: var(--purple);
            box-shadow: 0 0 0 3px rgba(113, 97, 216, .10);
        }

        .form-control:disabled {
            background: #f7f8fa;
            color: #9aa1ad;
            cursor: not-allowed;
        }

        select.form-control {
            cursor: pointer;
        }

        .help-text {
            color: #9299a8;
            font-size: 11px;
            line-height: 1.5;
        }

        /* NOTICE */

        .notice {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 16px 17px;
            margin-top: 27px;
            background: #f8f7ff;
            border: 1px solid #e7e3fb;
            border-radius: 10px;
            color: #5b548b;
            font-size: 12px;
            line-height: 1.7;
        }

        .notice-icon {
            color: var(--purple);
            font-size: 15px;
            margin-top: 2px;
        }

        .notice strong {
            color: #3e376f;
        }

        /* FORM ACTIONS */

        .form-actions {
            display: flex;
            justify-content: flex-end;
            align-items: center;
            gap: 11px;
            padding-top: 23px;
            margin-top: 26px;
            border-top: 1px solid var(--border);
        }

        .btn {
            min-height: 43px;
            display: inline-flex;
            justify-content: center;
            align-items: center;
            gap: 9px;
            padding: 0 19px;
            border-radius: 8px;
            border: 1px solid transparent;
            text-decoration: none;
            font-size: 12px;
            font-weight: 650;
            cursor: pointer;
            transition: .2s ease;
        }

        .btn-cancel {
            color: #4b5563;
            background: #fff;
            border-color: #dfe3eb;
        }

        .btn-cancel:hover {
            background: #f7f8fa;
            border-color: #cbd1dc;
        }

        .btn-save {
            color: #fff;
            background: var(--purple);
            box-shadow: 0 3px 8px rgba(113, 97, 216, .16);
        }

        .btn-save:hover {
            background: var(--purple-dark);
            transform: translateY(-1px);
            box-shadow: 0 5px 12px rgba(113, 97, 216, .22);
        }

        .btn-save:active {
            transform: translateY(0);
        }

        /* FOOTNOTE */

        .page-footnote {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 7px;
            color: #9aa1ad;
            font-size: 11px;
            margin-top: 19px;
        }

        .page-footnote i {
            font-size: 10px;
        }

        /* RESPONSIVE */

        @media (max-width: 700px) {
            .page-wrapper {
                padding: 25px 16px 40px;
            }

            .page-title {
                font-size: 23px;
            }

            .page-header {
                align-items: flex-start;
            }

            .card-header,
            .card-content {
                padding: 20px;
            }

            .form-grid {
                grid-template-columns: 1fr;
                gap: 18px;
            }

            .form-group.full-width {
                grid-column: auto;
            }
        }

        @media (max-width: 480px) {
            .guest-info {
                grid-template-columns: 1fr;
            }

            .info-item:nth-child(odd) {
                border-right: none;
            }

            .info-item:nth-child(-n+3) {
                border-bottom: 1px solid var(--border);
            }

            .card-header {
                align-items: flex-start;
            }

            .form-actions {
                flex-direction: column-reverse;
                align-items: stretch;
            }

            .form-actions .btn {
                width: 100%;
            }

            .back-button {
                width: 100%;
            }
        }
    </style>
</head>

<body>

<div class="page-wrapper">

    <!-- BREADCRUMB -->

    <div class="breadcrumb">
        <a href="../../dashboard.php">Dashboard</a>
        <i class="fa-solid fa-chevron-right"></i>
        <a href="list.php">Bookings</a>
        <i class="fa-solid fa-chevron-right"></i>
        <span>Edit Reservation</span>
    </div>

    <!-- PAGE HEADER -->

    <div class="page-header">

        <div>
            <h1 class="page-title">Edit Reservation</h1>
            <p class="page-description">
                Update room allocation and stay dates for this reservation.
            </p>
        </div>

        <a href="list.php" class="back-button">
            <i class="fa-solid fa-arrow-left"></i>
            Back to Bookings
        </a>

    </div>

    <!-- RESERVATION CARD -->

    <div class="booking-card">

        <div class="card-header">

            <div class="card-heading">

                <div class="heading-icon">
                    <i class="fa-solid fa-calendar-check"></i>
                </div>

                <div>
                    <h2>Reservation Details</h2>
                    <div class="booking-reference">
                        Reservation #<?= e($booking['id']) ?>
                    </div>
                </div>

            </div>

            <span class="status-badge">
                <span class="status-dot"></span>
                <?= e($booking['booking_status']) ?>
            </span>

        </div>

        <div class="card-content">

            <!-- ALERTS -->

            <?php if ($success_message): ?>
                <div class="alert alert-success">
                    <i class="fa-solid fa-circle-check"></i>
                    <div><?= e($success_message) ?></div>
                </div>
            <?php endif; ?>

            <?php if ($error_message): ?>
                <div class="alert alert-error">
                    <i class="fa-solid fa-circle-exclamation"></i>
                    <div><?= e($error_message) ?></div>
                </div>
            <?php endif; ?>

            <!-- GUEST INFORMATION -->

            <div class="section-heading">
                <i class="fa-solid fa-user"></i>
                <h3>Guest Information</h3>
                <span>Read-only details</span>
            </div>

            <div class="guest-info">

                <div class="info-item">
                    <div class="info-label">Guest Name</div>
                    <div class="info-value">
                        <?= e($booking['user_name'] ?: 'Not available') ?>
                    </div>
                </div>

                <div class="info-item">
                    <div class="info-label">Email Address</div>
                    <div class="info-value">
                        <?= e($booking['email'] ?: 'Not available') ?>
                    </div>
                </div>

                <div class="info-item">
                    <div class="info-label">Current Room</div>
                    <div class="info-value">
                        <?= e($booking['room_name'] ?? 'Unknown room') ?>
                    </div>
                </div>

                <div class="info-item">
                    <div class="info-label">Current Booking Amount</div>
                    <div class="info-value amount-value">
                        <?= money($booking['amount']) ?>
                    </div>
                </div>

            </div>

            <!-- EDIT FORM -->

            <div class="form-section">

                <div class="section-heading">
                    <i class="fa-solid fa-pen-to-square"></i>
                    <h3>Update Reservation</h3>
                    <span>Editable fields</span>
                </div>

                <form action="save.php" method="POST" id="editReservationForm">

                    <input
                        type="hidden"
                        name="booking_id"
                        value="<?= e($booking['id']) ?>"
                    >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION['booking_csrf_token']) ?>"
                    >

                    <div class="form-grid">

                        <!-- ROOM -->

                        <div class="form-group full-width">

                            <label for="room_id">
                                Assign Room <span class="required">*</span>
                            </label>

                            <div class="input-wrapper">
                                <i class="fa-solid fa-bed"></i>

                                <select
                                    name="room_id"
                                    id="room_id"
                                    class="form-control"
                                    required
                                >

                                    <option value="">Select a room</option>

                                    <?php foreach ($rooms as $room): ?>

                                        <?php
                                        $is_current_room =
                                            (int)$room['id'] === (int)$booking['room_id'];

                                        $is_unavailable =
                                            $room['status'] !== 'available' && !$is_current_room;
                                        ?>

                                        <option
                                            value="<?= e($room['id']) ?>"
                                            <?= $is_current_room ? 'selected' : '' ?>
                                            <?= $is_unavailable ? 'disabled' : '' ?>
                                        >
                                            <?= e($room['name']) ?>
                                            — <?= money($room['price']) ?>
                                            <?= $is_unavailable ? ' (Currently unavailable)' : '' ?>
                                        </option>

                                    <?php endforeach; ?>

                                </select>
                            </div>

                            <span class="help-text">
                                Only rooms marked available are selectable. Final date availability
                                will be checked again when you save.
                            </span>

                        </div>

                        <!-- CHECK-IN -->

                        <div class="form-group">

                            <label for="check_in">
                                Check-in Date <span class="required">*</span>
                            </label>

                            <div class="input-wrapper">
                                <i class="fa-regular fa-calendar"></i>

                                <input
                                    type="date"
                                    name="check_in"
                                    id="check_in"
                                    class="form-control"
                                    value="<?= e($booking['booking_date']) ?>"
                                    required
                                >
                            </div>

                            <span class="help-text">
                                Guest arrival date.
                            </span>

                        </div>

                        <!-- CHECK-OUT -->

                        <div class="form-group">

                            <label for="check_out">
                                Check-out Date <span class="required">*</span>
                            </label>

                            <div class="input-wrapper">
                                <i class="fa-regular fa-calendar-check"></i>

                                <input
                                    type="date"
                                    name="check_out"
                                    id="check_out"
                                    class="form-control"
                                    value="<?= e($booking['check_out']) ?>"
                                    required
                                >
                            </div>

                            <span class="help-text">
                                Guest departure date.
                            </span>

                        </div>

                    </div>

                    <!-- IMPORTANT NOTICE -->

                    <div class="notice">

                        <div class="notice-icon">
                            <i class="fa-solid fa-circle-info"></i>
                        </div>

                        <div>
                            <strong>Important information</strong><br>

                            Updating the room or reservation dates will not automatically
                            recalculate the booking amount or process additional payments
                            or refunds. Existing payment records will remain unchanged.
                            Room availability is verified again before the changes are saved.
                        </div>

                    </div>

                    <!-- ACTIONS -->

                    <div class="form-actions">

                        <a href="list.php" class="btn btn-cancel">
                            Cancel
                        </a>

                        <button type="submit" class="btn btn-save">
                            <i class="fa-solid fa-floppy-disk"></i>
                            Save Changes
                        </button>

                    </div>

                </form>

            </div>

        </div>

    </div>

    <div class="page-footnote">
        <i class="fa-solid fa-shield-halved"></i>
        HotelLux Administration · Secure Reservation Management
    </div>

</div>

<script>
    // Basic client-side date validation.
    // Server-side validation in save.php remains authoritative.

    const checkIn = document.getElementById('check_in');
    const checkOut = document.getElementById('check_out');
    const form = document.getElementById('editReservationForm');

    function updateCheckoutMinimum() {
        if (checkIn.value) {
            checkOut.min = checkIn.value;
        } else {
            checkOut.removeAttribute('min');
        }
    }

    checkIn.addEventListener('change', updateCheckoutMinimum);

    form.addEventListener('submit', function (event) {
        if (
            !checkIn.value ||
            !checkOut.value ||
            checkOut.value <= checkIn.value
        ) {
            event.preventDefault();

            alert('Check-out date must be later than the check-in date.');

            checkOut.focus();
        }
    });

    updateCheckoutMinimum();
</script>

</body>
</html>
