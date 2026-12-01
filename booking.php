
<?php
require_once("includes/config.php");

// Secure session start
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Authentication
if (empty($_SESSION['user_email'])) {
    header("Location: /hotel-booking/auth/login.php");
    exit();
}

// Validate room ID
$room_id = filter_input(INPUT_GET, 'room_id', FILTER_VALIDATE_INT);

if (!$room_id || $room_id < 1) {
    header("Location: rooms.php");
    exit();
}

// Fetch room
$stmt = $conn->prepare("SELECT * FROM rooms WHERE id = ? LIMIT 1");

if (!$stmt) {
    die("Unable to load room details. Please try again.");
}

$stmt->bind_param("i", $room_id);
$stmt->execute();

$result = $stmt->get_result();
$room = $result->fetch_assoc();
$stmt->close();

if (!$room) {
    header("Location: rooms.php");
    exit();
}

// Safe output helper
function bookingEscape($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

// Room image path
$image = trim($room['image'] ?? '');

if ($image === '') {
    $roomImage = "/hotel-booking/assets/images/room-placeholder.jpg";
} elseif (preg_match('/^https?:\/\//i', $image)) {
    $roomImage = $image;
} elseif (strpos($image, 'uploads/') === 0) {
    $roomImage = "/hotel-booking/" . ltrim($image, '/');
} else {
    $roomImage = "/hotel-booking/" . ltrim($image, '/');
}

// Success message
$showSuccess = false;

if (isset($_GET['success'])) {
    $email = $_SESSION['user_email'];

    $successStmt = $conn->prepare("
        SELECT id
        FROM orders
        WHERE email = ?
        ORDER BY id DESC
        LIMIT 1
    ");

    if ($successStmt) {
        $successStmt->bind_param("s", $email);
        $successStmt->execute();

        $successResult = $successStmt->get_result();
        $showSuccess = ($successResult->num_rows > 0);

        $successStmt->close();
    }
}

$roomPrice = (float)$room['price'];

include("includes/header.php");
?>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">

<style>
@import url('https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@500;600;700&display=swap');

#hl-booking {
    --booking-navy: #151b2c;
    --booking-purple: #7651a8;
    --booking-purple-dark: #62418f;
    --booking-muted: #777f8e;
    --booking-border: #e9e9ef;
    --booking-bg: #f7f7fa;

    font-family: 'DM Sans', sans-serif;
    color: #242838;
    background: var(--booking-bg);
    min-height: 80vh;
    padding: 42px 20px 75px;
}

#hl-booking * {
    box-sizing: border-box;
}

#hl-booking .booking-shell {
    max-width: 1180px;
    margin: 0 auto;
}

/* Page heading */

#hl-booking .page-heading {
    margin-bottom: 30px;
}

#hl-booking .eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    color: var(--booking-purple);
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 2px;
    text-transform: uppercase;
    margin-bottom: 10px;
}

#hl-booking .eyebrow::before {
    content: "";
    width: 23px;
    height: 1px;
    background: var(--booking-purple);
}

#hl-booking .page-heading h1 {
    font-family: 'Playfair Display', serif;
    color: var(--booking-navy);
    font-size: clamp(30px, 4vw, 42px);
    font-weight: 600;
    margin: 0 0 9px;
}

#hl-booking .page-heading p {
    color: var(--booking-muted);
    font-size: 14px;
    margin: 0;
    line-height: 1.7;
}

/* Success message */

#hl-booking .success-message {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 17px 20px;
    background: #edf8f1;
    border: 1px solid #ccebd6;
    border-radius: 12px;
    color: #236b42;
    margin-bottom: 25px;
}

#hl-booking .success-icon {
    width: 35px;
    height: 35px;
    flex-shrink: 0;
    display: grid;
    place-items: center;
    border-radius: 50%;
    background: #d7f0df;
    font-size: 17px;
}

#hl-booking .success-message strong {
    display: block;
    font-size: 14px;
    margin-bottom: 3px;
}

#hl-booking .success-message span {
    display: block;
    font-size: 12px;
    color: #4f8062;
}

/* Main layout */

#hl-booking .booking-layout {
    display: grid;
    grid-template-columns: minmax(0, 1.08fr) minmax(360px, .92fr);
    gap: 27px;
    align-items: start;
}

/* Room card */

#hl-booking .room-card {
    background: #fff;
    border: 1px solid var(--booking-border);
    border-radius: 17px;
    overflow: hidden;
    box-shadow: 0 8px 28px rgba(25, 28, 45, .035);
}

#hl-booking .room-image-wrap {
    position: relative;
    height: 340px;
    overflow: hidden;
    background: #e9e8ee;
}

#hl-booking .room-image-wrap img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
    transition: transform .6s ease;
}

#hl-booking .room-card:hover .room-image-wrap img {
    transform: scale(1.035);
}

#hl-booking .image-label {
    position: absolute;
    left: 18px;
    top: 18px;
    padding: 8px 12px;
    border-radius: 6px;
    background: rgba(21, 27, 44, .86);
    color: #fff;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 1.2px;
    text-transform: uppercase;
}

#hl-booking .room-content {
    padding: 26px;
}

#hl-booking .room-location {
    color: var(--booking-muted);
    font-size: 12px;
    margin-bottom: 10px;
    display: flex;
    align-items: center;
    gap: 7px;
}

#hl-booking .room-content h2 {
    font-family: 'Playfair Display', serif;
    color: var(--booking-navy);
    font-size: 29px;
    font-weight: 600;
    margin: 0 0 12px;
}

#hl-booking .room-description {
    font-size: 13px;
    line-height: 1.8;
    color: #777d8a;
    margin: 0;
}

#hl-booking .room-divider {
    border: 0;
    border-top: 1px solid var(--booking-border);
    margin: 22px 0;
}

#hl-booking .room-features-heading {
    color: var(--booking-navy);
    font-size: 12px;
    font-weight: 800;
    letter-spacing: .5px;
    margin-bottom: 13px;
}

#hl-booking .room-features {
    display: flex;
    flex-wrap: wrap;
    gap: 9px;
}

#hl-booking .feature-item {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 9px 12px;
    border: 1px solid #eeeeF3;
    border-radius: 7px;
    color: #606777;
    font-size: 11px;
    font-weight: 600;
    background: #fcfcfd;
}

#hl-booking .feature-item span {
    color: var(--booking-purple);
    font-size: 13px;
}

#hl-booking .room-price {
    display: flex;
    align-items: end;
    justify-content: space-between;
    gap: 15px;
    margin-top: 25px;
    padding-top: 21px;
    border-top: 1px solid var(--booking-border);
}

#hl-booking .price-label {
    color: var(--booking-muted);
    font-size: 11px;
    margin-bottom: 5px;
}

#hl-booking .price-value {
    color: var(--booking-navy);
    font-size: 29px;
    font-weight: 800;
    letter-spacing: -.8px;
}

#hl-booking .price-value small {
    color: var(--booking-muted);
    font-size: 12px;
    font-weight: 500;
    letter-spacing: 0;
}

/* Booking form card */

#hl-booking .booking-card {
    background: #fff;
    border: 1px solid var(--booking-border);
    border-radius: 17px;
    padding: 29px;
    box-shadow: 0 8px 28px rgba(25, 28, 45, .045);
    position: sticky;
    top: 95px;
}

#hl-booking .form-heading {
    margin-bottom: 25px;
}

#hl-booking .form-heading h2 {
    font-family: 'Playfair Display', serif;
    font-size: 27px;
    font-weight: 600;
    color: var(--booking-navy);
    margin: 0 0 7px;
}

#hl-booking .form-heading p {
    color: var(--booking-muted);
    font-size: 12px;
    line-height: 1.6;
    margin: 0;
}

#hl-booking .form-section-label {
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 23px 0 15px;
    color: var(--booking-navy);
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 1px;
    text-transform: uppercase;
}

#hl-booking .form-section-label span {
    width: 23px;
    height: 23px;
    border-radius: 50%;
    display: grid;
    place-items: center;
    background: #f0eafa;
    color: var(--booking-purple);
    font-size: 11px;
}

#hl-booking .input-group {
    margin-bottom: 17px;
    min-width: 0;
}

#hl-booking .input-group label {
    display: block;
    margin-bottom: 8px;
    color: #555d6d;
    font-size: 11px;
    font-weight: 700;
}

#hl-booking .input-group input,
#hl-booking .input-group select {
    display: block;
    width: 100%;
    height: 48px;
    padding: 0 13px;
    border: 1px solid #e4e5eb;
    border-radius: 8px;
    outline: none;
    background: #fff;
    color: #303647;
    font-family: 'DM Sans', sans-serif;
    font-size: 13px;
    transition: border-color .2s, box-shadow .2s;
}

#hl-booking .input-group input:focus,
#hl-booking .input-group select:focus {
    border-color: var(--booking-purple);
    box-shadow: 0 0 0 3px rgba(118, 81, 168, .09);
}

#hl-booking .input-group input[readonly] {
    background: #f8f8fa;
    color: #737989;
    cursor: default;
}

#hl-booking .input-group select {
    cursor: pointer;
}

#hl-booking .input-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 13px;
}

#hl-booking .field-hint {
    color: #9297a3;
    font-size: 10px;
    margin-top: 6px;
    line-height: 1.5;
}

/* Price note */

#hl-booking .booking-note {
    display: flex;
    gap: 10px;
    align-items: flex-start;
    padding: 13px;
    margin-top: 8px;
    background: #f8f6fb;
    border: 1px solid #eee8f5;
    border-radius: 9px;
    color: #6f6480;
    font-size: 11px;
    line-height: 1.6;
}

#hl-booking .booking-note strong {
    color: var(--booking-purple-dark);
}

/* Submit button */

#hl-booking .pay-btn {
    width: 100%;
    min-height: 52px;
    margin-top: 21px;
    padding: 13px 18px;
    border: 0;
    border-radius: 9px;
    background: var(--booking-navy);
    color: #fff;
    font-family: 'DM Sans', sans-serif;
    font-size: 13px;
    font-weight: 700;
    letter-spacing: .2px;
    cursor: pointer;
    transition: background .25s, transform .25s, box-shadow .25s;
}

#hl-booking .pay-btn:hover {
    background: var(--booking-purple-dark);
    transform: translateY(-2px);
    box-shadow: 0 9px 22px rgba(98, 65, 143, .19);
}

#hl-booking .pay-btn:active {
    transform: translateY(0);
}

#hl-booking .secure-note {
    text-align: center;
    color: #9297a3;
    font-size: 10px;
    margin: 13px 0 0;
}

/* Flatpickr */

.flatpickr-calendar {
    font-family: 'DM Sans', sans-serif !important;
    border-radius: 12px !important;
    box-shadow: 0 12px 35px rgba(0,0,0,.13) !important;
}

.flatpickr-day.selected,
.flatpickr-day.startRange,
.flatpickr-day.endRange {
    background: #7651a8 !important;
    border-color: #7651a8 !important;
}

.flatpickr-day.today {
    border-color: #7651a8 !important;
}

/* Responsive */

@media (max-width: 900px) {
    #hl-booking .booking-layout {
        grid-template-columns: 1fr;
    }

    #hl-booking .booking-card {
        position: static;
    }

    #hl-booking .room-image-wrap {
        height: 360px;
    }
}

@media (max-width: 600px) {
    #hl-booking {
        padding: 28px 13px 48px;
    }

    #hl-booking .page-heading {
        margin-bottom: 22px;
    }

    #hl-booking .page-heading h1 {
        font-size: 32px;
    }

    #hl-booking .booking-layout {
        gap: 17px;
    }

    #hl-booking .room-image-wrap {
        height: 235px;
    }

    #hl-booking .room-content {
        padding: 20px;
    }

    #hl-booking .room-content h2 {
        font-size: 25px;
    }

    #hl-booking .room-price {
        align-items: flex-start;
        flex-direction: column;
    }

    #hl-booking .booking-card {
        padding: 21px 17px;
    }

    #hl-booking .form-heading h2 {
        font-size: 25px;
    }

    #hl-booking .input-row {
        grid-template-columns: 1fr;
        gap: 0;
    }
}

@media (max-width: 360px) {
    #hl-booking .room-features {
        gap: 6px;
    }

    #hl-booking .feature-item {
        padding: 8px;
        font-size: 10px;
    }
}
</style>

<main id="hl-booking">
    <div class="booking-shell">

        <div class="page-heading">
            <div class="eyebrow">HotelLux Reservations</div>
            <h1>Reserve Your Stay</h1>
            <p>Choose your dates, review your room and complete your reservation.</p>
        </div>

        <?php if ($showSuccess): ?>
            <div class="success-message">
                <div class="success-icon">✓</div>
                <div>
                    <strong>Booking confirmed successfully</strong>
                    <span>Your recent reservation has been recorded. Thank you for choosing HotelLux.</span>
                </div>
            </div>
        <?php endif; ?>

        <div class="booking-layout">

            <!-- ROOM INFORMATION -->
            <section class="room-card">

                <div class="room-image-wrap">
                    <img
                        src="<?php echo bookingEscape($roomImage); ?>"
                        alt="<?php echo bookingEscape($room['name']); ?>"
                        onerror="this.onerror=null;this.src='/hotel-booking/assets/images/room-placeholder.jpg';"
                    >
                    <div class="image-label">Selected Accommodation</div>
                </div>

                <div class="room-content">

                    <div class="room-location">
                        <span>⌖</span>
                        <?php echo bookingEscape($room['location'] ?: 'Ahmedabad, Gujarat'); ?>
                    </div>

                    <h2><?php echo bookingEscape($room['name']); ?></h2>

                    <p class="room-description">
                        Enjoy a comfortable and relaxing stay at HotelLux.
                        Review your selected accommodation and choose your preferred dates to continue.
                    </p>

                    <hr class="room-divider">

                    <div class="room-features-heading">ROOM HIGHLIGHTS</div>

                    <div class="room-features">
                        <div class="feature-item"><span>✓</span> Comfortable Stay</div>
                        <div class="feature-item"><span>✓</span> Premium Service</div>
                        <div class="feature-item"><span>✓</span> Hotel Support</div>
                    </div>

                    <div class="room-price">
                        <div>
                            <div class="price-label">Room rate</div>
                            <div class="price-value">
                                ₹<?php echo number_format($roomPrice, 2); ?>
                                <small>/ night</small>
                            </div>
                        </div>
                        <div class="price-label">Price shown per night</div>
                    </div>

                </div>
            </section>

            <!-- BOOKING FORM -->
            <section class="booking-card">

                <div class="form-heading">
                    <h2>Complete Your Booking</h2>
                    <p>Enter your stay details below to proceed with your reservation.</p>
                </div>

                <form id="bookingForm">

                    <input
                        type="hidden"
                        name="room_id"
                        value="<?php echo (int)$room['id']; ?>"
                    >

                    <input
                        type="hidden"
                        name="amount"
                        value="<?php echo bookingEscape($room['price']); ?>"
                    >

                    <!-- GUEST DETAILS -->
                    <div class="form-section-label">
                        <span>1</span>
                        Guest Information
                    </div>

                    <div class="input-group">
                        <label for="guest_name">FULL NAME</label>
                        <input
                            type="text"
                            id="guest_name"
                            value="<?php echo bookingEscape($_SESSION['user_name'] ?? ''); ?>"
                            readonly
                        >
                    </div>

                    <div class="input-group">
                        <label for="guest_email">EMAIL ADDRESS</label>
                        <input
                            type="email"
                            id="guest_email"
                            value="<?php echo bookingEscape($_SESSION['user_email']); ?>"
                            readonly
                        >
                    </div>

                    <!-- STAY DETAILS -->
                    <div class="form-section-label">
                        <span>2</span>
                        Your Stay
                    </div>

                    <div class="input-row">

                        <div class="input-group">
                            <label for="check_in">CHECK-IN DATE</label>
                            <input
                                type="text"
                                id="check_in"
                                name="check_in"
                                placeholder="Select check-in"
                                autocomplete="off"
                                required
                            >
                        </div>

                        <div class="input-group">
                            <label for="check_out">CHECK-OUT DATE</label>
                            <input
                                type="text"
                                id="check_out"
                                name="check_out"
                                placeholder="Select check-out"
                                autocomplete="off"
                                required
                            >
                        </div>

                    </div>

                    <div class="field-hint">
                        Select your arrival and departure dates to continue.
                    </div>

                    <div class="input-group" style="margin-top: 19px;">
                        <label for="booking_time">PREFERRED CHECK-IN TIME</label>
                        <select id="booking_time" name="time" required>
                            <option value="">Select preferred time</option>
                            <option value="10:00 AM">10:00 AM</option>
                            <option value="12:00 PM">12:00 PM</option>
                            <option value="2:00 PM">2:00 PM</option>
                            <option value="4:00 PM">4:00 PM</option>
                        </select>
                    </div>

                    <div class="booking-note">
                        <span>ⓘ</span>
                        <div>
                            <strong>Booking information</strong><br>
                            Your final booking amount is calculated by the booking system.
                            Please review your dates before proceeding to payment.
                        </div>
                    </div>

                    <button class="pay-btn" type="submit">
                        Proceed to Payment &nbsp; →
                    </button>

                    <p class="secure-note">
                        Secure payment processing powered by Razorpay.
                    </p>

                </form>

            </section>

        </div>
    </div>
</main>

<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="/hotel-booking/assets/js/script.js"></script>

<?php include 'includes/footer.php'; ?>
