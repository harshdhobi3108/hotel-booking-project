
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/db.php';

/* -------------------------------------------------
   HELPERS
------------------------------------------------- */

if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('money')) {
    function money($amount) {
        return '₹' . number_format((float)$amount, 2);
    }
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

if (strtolower(trim((string)$booking['booking_status'])) !== 'confirmed') {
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

/* -------------------------------------------------
   LOAD ADMIN HEADER
------------------------------------------------- */

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
/* =========================================
   HOTEL LUX - EDIT RESERVATION
   Scoped styles preserve the admin layout
========================================= */

.edit-reservation-page {
    --er-navy: #172235;
    --er-purple: #6556b8;
    --er-purple-dark: #5546a5;
    --er-text: #202938;
    --er-muted: #7b8495;
    --er-border: #e7eaf0;
    --er-white: #ffffff;
    --er-success: #16834a;
    --er-success-bg: #edf9f1;
    --er-danger: #c33c3c;
    --er-danger-bg: #fff1f1;

    width: 100%;
    max-width: 1250px;
    margin: 0 auto;
    padding: 25px 28px 40px;
    color: var(--er-text);
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
    box-sizing: border-box;
    -webkit-font-smoothing: antialiased;
}

.edit-reservation-page *,
.edit-reservation-page *::before,
.edit-reservation-page *::after {
    box-sizing: border-box;
}

.edit-reservation-page button,
.edit-reservation-page input,
.edit-reservation-page select {
    font: inherit;
}

/* PAGE HEADER */

.edit-reservation-page .page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    flex-wrap: wrap;
    margin: 0 0 25px;
    padding: 0 0 21px;
    border-bottom: 1px solid var(--er-border);
}

.edit-reservation-page .page-title {
    margin: 0 0 7px;
    color: var(--er-navy);
    font-size: 27px;
    font-weight: 800;
    letter-spacing: -.8px;
    line-height: 1.3;
}

.edit-reservation-page .page-description {
    margin: 0;
    color: var(--er-muted);
    font-size: 12px;
    line-height: 1.6;
}

.edit-reservation-page .back-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    min-height: 40px;
    padding: 0 15px;
    border: 1px solid var(--er-border);
    border-radius: 8px;
    background: var(--er-white);
    color: #374151;
    text-decoration: none;
    font-size: 11px;
    font-weight: 650;
    transition: .2s ease;
    white-space: nowrap;
}

.edit-reservation-page .back-button:hover {
    border-color: #c9c2f4;
    color: var(--er-purple);
    background: #faf9ff;
    transform: translateY(-1px);
}

/* MAIN CARD */

.edit-reservation-page .booking-card {
    background: var(--er-white);
    border: 1px solid var(--er-border);
    border-radius: 13px;
    overflow: hidden;
    box-shadow: 0 3px 16px rgba(17, 24, 39, .035);
}

.edit-reservation-page .card-header {
    padding: 22px 26px;
    border-bottom: 1px solid var(--er-border);
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
}

.edit-reservation-page .card-heading {
    display: flex;
    align-items: center;
    gap: 13px;
    min-width: 0;
}

.edit-reservation-page .heading-icon {
    width: 43px;
    height: 43px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 10px;
    background: #f0eeff;
    color: var(--er-purple);
    font-size: 16px;
}

.edit-reservation-page .card-heading h2 {
    margin: 0 0 5px;
    font-size: 15px;
    font-weight: 750;
    color: var(--er-navy);
}

.edit-reservation-page .booking-reference {
    color: var(--er-muted);
    font-size: 11px;
}

.edit-reservation-page .status-badge {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 7px 11px;
    border-radius: 30px;
    background: var(--er-success-bg);
    color: var(--er-success);
    font-size: 10px;
    font-weight: 750;
    text-transform: capitalize;
    white-space: nowrap;
}

.edit-reservation-page .status-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: currentColor;
}

.edit-reservation-page .card-content {
    padding: 27px;
}

/* ALERTS */

.edit-reservation-page .alert {
    display: flex;
    align-items: flex-start;
    gap: 11px;
    padding: 13px 15px;
    border-radius: 8px;
    margin-bottom: 21px;
    font-size: 12px;
    line-height: 1.6;
}

.edit-reservation-page .alert i {
    margin-top: 2px;
}

.edit-reservation-page .alert-success {
    color: var(--er-success);
    background: var(--er-success-bg);
    border: 1px solid #d4efdc;
}

.edit-reservation-page .alert-error {
    color: var(--er-danger);
    background: var(--er-danger-bg);
    border: 1px solid #f4dada;
}

/* SECTION HEADINGS */

.edit-reservation-page .section-heading {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 16px;
}

.edit-reservation-page .section-heading i {
    color: var(--er-purple);
    font-size: 13px;
}

.edit-reservation-page .section-heading h3 {
    margin: 0;
    font-size: 13px;
    font-weight: 750;
    color: var(--er-navy);
}

.edit-reservation-page .section-heading span {
    color: var(--er-muted);
    font-size: 10px;
    margin-left: auto;
}

/* GUEST SUMMARY */

.edit-reservation-page .guest-info {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    border: 1px solid var(--er-border);
    border-radius: 10px;
    overflow: hidden;
    margin-bottom: 29px;
}

.edit-reservation-page .info-item {
    padding: 16px 18px;
    min-width: 0;
    background: #fff;
}

.edit-reservation-page .info-item:nth-child(odd) {
    border-right: 1px solid var(--er-border);
}

.edit-reservation-page .info-item:nth-child(-n+2) {
    border-bottom: 1px solid var(--er-border);
}

.edit-reservation-page .info-label {
    color: var(--er-muted);
    font-size: 10px;
    font-weight: 550;
    margin-bottom: 8px;
}

.edit-reservation-page .info-value {
    color: var(--er-text);
    font-size: 12px;
    font-weight: 650;
    overflow-wrap: anywhere;
}

.edit-reservation-page .amount-value {
    color: var(--er-success);
    font-weight: 750;
}

/* FORM */

.edit-reservation-page .form-section {
    margin-top: 4px;
}

.edit-reservation-page .form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 21px;
}

.edit-reservation-page .form-group {
    display: flex;
    flex-direction: column;
    gap: 9px;
    min-width: 0;
}

.edit-reservation-page .form-group.full-width {
    grid-column: 1 / -1;
}

.edit-reservation-page .form-group label {
    color: #374151;
    font-size: 11px;
    font-weight: 700;
}

.edit-reservation-page .required {
    color: #dc5555;
    margin-left: 2px;
}

.edit-reservation-page .input-wrapper {
    position: relative;
}

.edit-reservation-page .input-wrapper > i {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: #9299a8;
    font-size: 12px;
    pointer-events: none;
}

.edit-reservation-page .form-control {
    width: 100%;
    height: 46px;
    padding: 0 14px;
    border: 1px solid #dfe3eb;
    border-radius: 8px;
    background: #fff;
    color: #273244;
    font-size: 12px;
    outline: none;
    transition: border-color .2s, box-shadow .2s;
}

.edit-reservation-page .input-wrapper .form-control {
    padding-left: 39px;
}

.edit-reservation-page .form-control:focus {
    border-color: var(--er-purple);
    box-shadow: 0 0 0 3px rgba(113, 97, 216, .10);
}

.edit-reservation-page .form-control:disabled {
    background: #f7f8fa;
    color: #9aa1ad;
    cursor: not-allowed;
}

.edit-reservation-page select.form-control {
    cursor: pointer;
}

.edit-reservation-page .help-text {
    color: #9299a8;
    font-size: 10px;
    line-height: 1.5;
}

/* NOTICE */

.edit-reservation-page .notice {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 15px 16px;
    margin-top: 26px;
    background: #f8f7ff;
    border: 1px solid #e7e3fb;
    border-radius: 9px;
    color: #5b548b;
    font-size: 11px;
    line-height: 1.7;
}

.edit-reservation-page .notice-icon {
    color: var(--er-purple);
    font-size: 14px;
    margin-top: 2px;
    flex-shrink: 0;
}

.edit-reservation-page .notice strong {
    color: #3e376f;
}

/* FORM ACTIONS */

.edit-reservation-page .form-actions {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    gap: 11px;
    padding-top: 22px;
    margin-top: 25px;
    border-top: 1px solid var(--er-border);
}

.edit-reservation-page .btn {
    min-height: 42px;
    display: inline-flex;
    justify-content: center;
    align-items: center;
    gap: 9px;
    padding: 0 18px;
    border-radius: 8px;
    border: 1px solid transparent;
    text-decoration: none;
    font-size: 11px;
    font-weight: 700;
    cursor: pointer;
    transition: .2s ease;
}

.edit-reservation-page .btn-cancel {
    color: #4b5563;
    background: #fff;
    border-color: #dfe3eb;
}

.edit-reservation-page .btn-cancel:hover {
    background: #f7f8fa;
    border-color: #cbd1dc;
}

.edit-reservation-page .btn-save {
    color: #fff;
    background: var(--er-purple);
    border-color: var(--er-purple);
    box-shadow: 0 3px 8px rgba(113, 97, 216, .16);
}

.edit-reservation-page .btn-save:hover {
    background: var(--er-purple-dark);
    transform: translateY(-1px);
    box-shadow: 0 5px 12px rgba(113, 97, 216, .22);
}

.edit-reservation-page .btn-save:active {
    transform: translateY(0);
}

/* FOOTNOTE */

.edit-reservation-page .page-footnote {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 7px;
    color: #9aa1ad;
    font-size: 10px;
    margin-top: 17px;
}

.edit-reservation-page .page-footnote i {
    font-size: 10px;
}

/* RESPONSIVE */

@media (max-width: 850px) {
    .edit-reservation-page {
        padding: 20px;
    }
}

@media (max-width: 700px) {
    .edit-reservation-page {
        padding: 18px 15px 35px;
    }

    .edit-reservation-page .page-title {
        font-size: 23px;
    }

    .edit-reservation-page .page-header {
        align-items: flex-start;
    }

    .edit-reservation-page .card-header,
    .edit-reservation-page .card-content {
        padding: 20px;
    }

    .edit-reservation-page .form-grid {
        grid-template-columns: 1fr;
        gap: 18px;
    }

    .edit-reservation-page .form-group.full-width {
        grid-column: auto;
    }
}

@media (max-width: 480px) {
    .edit-reservation-page {
        padding: 15px 12px 30px;
    }

    .edit-reservation-page .guest-info {
        grid-template-columns: 1fr;
    }

    .edit-reservation-page .info-item:nth-child(odd) {
        border-right: none;
    }

    .edit-reservation-page .info-item:nth-child(-n+3) {
        border-bottom: 1px solid var(--er-border);
    }

    .edit-reservation-page .card-header {
        align-items: flex-start;
    }

    .edit-reservation-page .form-actions {
        flex-direction: column-reverse;
        align-items: stretch;
    }

    .edit-reservation-page .form-actions .btn {
        width: 100%;
    }

    .edit-reservation-page .back-button {
        width: 100%;
    }
}
</style>

<div class="edit-reservation-page">

    <!-- PAGE HEADER: BREADCRUMB REMOVED -->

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
                                            strtolower(trim((string)$room['status'])) !== 'available'
                                            && !$is_current_room;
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
                                Only rooms marked available are selectable.
                                Final date availability will be checked again when you save.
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
/* =========================================
   CLIENT-SIDE DATE VALIDATION
   Server-side save.php validation remains
   the final authority.
========================================= */

(function () {
    const checkIn = document.getElementById('check_in');
    const checkOut = document.getElementById('check_out');
    const form = document.getElementById('editReservationForm');

    if (!checkIn || !checkOut || !form) {
        return;
    }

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
})();
</script>
