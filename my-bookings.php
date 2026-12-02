
<?php
require_once("includes/config.php");

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header("Location: auth/login.php");
    exit();
}

$user_id = (int) $_SESSION['user_id'];

/*
|--------------------------------------------------------------------------
| TIMEZONE
|--------------------------------------------------------------------------
| Keep PHP date formatting consistent with the HotelLux database timezone.
*/
date_default_timezone_set('Asia/Kolkata');

/*
|--------------------------------------------------------------------------
| FETCH BOOKINGS
|--------------------------------------------------------------------------
| Pending bookings older than 15 minutes are marked expired for display.
| This does NOT update the actual booking_status in the database.
*/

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
    END AS pending_expired
FROM orders o
JOIN rooms r ON o.room_id = r.id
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

/*
|--------------------------------------------------------------------------
| BOOKING SUMMARY
|--------------------------------------------------------------------------
*/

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

<style>
@import url('https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@500;600;700&display=swap');

#hl-bookings {
    --navy: #17243a;
    --purple: #7054a3;
    --purple-dark: #5c438c;
    --muted: #778195;
    --border: #e9ebf1;
    font-family: 'DM Sans', sans-serif;
    color: #263247;
    background: #f7f8fb;
    min-height: 75vh;
    padding-bottom: 85px;
}

#hl-bookings * {
    box-sizing: border-box;
}

#hl-bookings .booking-container {
    width: min(1220px, calc(100% - 40px));
    margin: 0 auto;
    padding-top: 55px;
}

/* PAGE HEADER */

#hl-bookings .page-header {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 25px;
    margin-bottom: 30px;
}

#hl-bookings .eyebrow {
    display: block;
    color: var(--purple);
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 2px;
    text-transform: uppercase;
    margin-bottom: 10px;
}

#hl-bookings .page-title {
    font-family: 'Playfair Display', serif;
    color: var(--navy);
    font-size: clamp(34px, 4vw, 43px);
    line-height: 1.15;
    font-weight: 600;
    margin: 0 0 10px;
}

#hl-bookings .page-description {
    color: var(--muted);
    font-size: 14px;
    line-height: 1.7;
    margin: 0;
}

#hl-bookings .browse-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    padding: 13px 19px;
    border-radius: 8px;
    background: var(--navy);
    color: #fff;
    font-size: 13px;
    font-weight: 700;
    text-decoration: none;
    white-space: nowrap;
    transition: .25s ease;
}

#hl-bookings .browse-btn:hover {
    background: var(--purple);
    transform: translateY(-2px);
}

/* SUMMARY */

#hl-bookings .summary-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 25px;
}

#hl-bookings .summary-card {
    display: flex;
    align-items: center;
    gap: 13px;
    min-width: 0;
    padding: 21px 17px;
    background: #fff;
    border: 1px solid var(--border);
    border-radius: 12px;
}

#hl-bookings .summary-icon {
    width: 45px;
    height: 45px;
    flex: 0 0 45px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 11px;
    font-size: 17px;
}

#hl-bookings .icon-purple {
    background: #f1edf8;
    color: var(--purple);
}

#hl-bookings .icon-green {
    background: #eaf6ef;
    color: #278451;
}

#hl-bookings .icon-red {
    background: #fff0ef;
    color: #d75c57;
}

#hl-bookings .icon-amber {
    background: #fff5df;
    color: #a66c16;
}

#hl-bookings .summary-label {
    display: block;
    color: var(--muted);
    font-size: 11px;
    font-weight: 600;
    margin-bottom: 5px;
}

#hl-bookings .summary-value {
    display: block;
    color: var(--navy);
    font-size: 24px;
    font-weight: 800;
    line-height: 1.2;
}

/* PAYMENT NOTICE */

#hl-bookings .payment-notice {
    display: flex;
    align-items: flex-start;
    gap: 13px;
    padding: 16px 19px;
    margin-bottom: 36px;
    border: 1px solid #f0e5c8;
    border-radius: 9px;
    background: #fffaf0;
}

#hl-bookings .payment-notice-icon {
    color: #a66c16;
    font-size: 17px;
    margin-top: 2px;
}

#hl-bookings .payment-notice strong {
    display: block;
    color: #795316;
    font-size: 12px;
    margin-bottom: 4px;
}

#hl-bookings .payment-notice p {
    color: #88744f;
    font-size: 11px;
    line-height: 1.6;
    margin: 0;
}

/* SECTION TITLE */

#hl-bookings .section-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    margin-bottom: 20px;
}

#hl-bookings .section-heading h2 {
    color: var(--navy);
    font-size: 20px;
    font-weight: 800;
    margin: 0;
}

#hl-bookings .booking-count {
    color: var(--muted);
    font-size: 12px;
    font-weight: 600;
}

/* BOOKING GRID */

#hl-bookings .booking-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 24px;
}

/* BOOKING CARD */

#hl-bookings .booking-card {
    min-width: 0;
    overflow: hidden;
    background: #fff;
    border: 1px solid var(--border);
    border-radius: 13px;
    box-shadow: 0 5px 20px rgba(23, 36, 58, .035);
    transition: transform .25s ease, box-shadow .25s ease;
}

#hl-bookings .booking-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 13px 30px rgba(23, 36, 58, .08);
}

#hl-bookings .booking-image {
    height: 225px;
    position: relative;
    overflow: hidden;
    background: #e9eaf0;
}

#hl-bookings .booking-image img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
    transition: transform .5s ease;
}

#hl-bookings .booking-card:hover .booking-image img {
    transform: scale(1.045);
}

#hl-bookings .image-overlay {
    position: absolute;
    inset: 0;
    background: linear-gradient(
        180deg,
        rgba(0,0,0,.17),
        transparent 42%,
        rgba(0,0,0,.13)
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
    padding: 8px 12px;
    border-radius: 6px;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: .3px;
    text-transform: uppercase;
    box-shadow: 0 3px 10px rgba(0,0,0,.08);
}

#hl-bookings .status-badge i {
    font-size: 7px;
}

#hl-bookings .status-confirmed {
    background: #e8f6ed;
    color: #237b49;
}

#hl-bookings .status-cancelled {
    background: #fff0ef;
    color: #c44c48;
}

#hl-bookings .status-pending {
    background: #fff5df;
    color: #a66c16;
}

#hl-bookings .status-expired {
    background: #edf0f4;
    color: #687386;
}

#hl-bookings .booking-id {
    position: absolute;
    bottom: 15px;
    left: 17px;
    color: #fff;
    font-size: 12px;
    font-weight: 700;
    text-shadow: 0 2px 6px rgba(0,0,0,.5);
}

/* CARD BODY */

#hl-bookings .booking-body {
    padding: 22px;
}

#hl-bookings .room-name {
    color: var(--navy);
    font-family: 'Playfair Display', serif;
    font-size: 25px;
    font-weight: 600;
    line-height: 1.25;
    margin: 0 0 9px;
}

#hl-bookings .room-location {
    color: var(--muted);
    font-size: 12px;
    display: flex;
    align-items: center;
    gap: 7px;
    margin-bottom: 19px;
}

#hl-bookings .room-location i {
    color: var(--purple);
}

/* AMENITIES */

#hl-bookings .amenities {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 20px;
}

#hl-bookings .amenity {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 7px 10px;
    border: 1px solid #ececf1;
    border-radius: 6px;
    background: #fafafd;
    color: #5e6879;
    font-size: 11px;
    font-weight: 600;
}

#hl-bookings .amenity i {
    color: var(--purple);
}

/* BOOKING DETAILS */

#hl-bookings .details-heading {
    color: var(--navy);
    font-size: 12px;
    font-weight: 800;
    margin-bottom: 11px;
}

#hl-bookings .details-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
    margin-bottom: 20px;
}

#hl-bookings .detail-item {
    background: #f8f9fb;
    border: 1px solid #eff0f4;
    border-radius: 8px;
    padding: 13px 14px;
    min-width: 0;
}

#hl-bookings .detail-label {
    display: block;
    color: #8992a1;
    font-size: 10px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .8px;
    margin-bottom: 7px;
}

#hl-bookings .detail-value {
    display: block;
    color: var(--navy);
    font-size: 13px;
    font-weight: 700;
    overflow-wrap: anywhere;
}

/* PRICE */

#hl-bookings .price-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    padding: 16px 0;
    border-top: 1px solid var(--border);
    border-bottom: 1px solid var(--border);
    margin-bottom: 18px;
}

#hl-bookings .price-label {
    color: var(--muted);
    font-size: 12px;
    font-weight: 600;
    display: block;
    margin-bottom: 5px;
}

#hl-bookings .price-amount {
    color: var(--purple);
    font-size: 25px;
    font-weight: 800;
}

#hl-bookings .price-note {
    color: #929aaa;
    font-size: 11px;
    text-align: right;
}

/* ACTION BUTTONS */

#hl-bookings .actions {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}

#hl-bookings .action-btn {
    flex: 1;
    min-width: 120px;
    display: inline-flex;
    justify-content: center;
    align-items: center;
    gap: 8px;
    padding: 12px 13px;
    border-radius: 7px;
    text-align: center;
    font-size: 12px;
    font-weight: 800;
    text-decoration: none;
    cursor: pointer;
    border: 1px solid transparent;
    transition: .2s ease;
}

#hl-bookings .invoice-btn {
    background: var(--navy);
    color: #fff;
}

#hl-bookings .invoice-btn:hover {
    background: var(--purple);
}

#hl-bookings .cancel-btn {
    background: #fff;
    color: #c44c48;
    border-color: #f0d7d5;
}

#hl-bookings .cancel-btn:hover {
    background: #fff0ef;
    border-color: #eab8b5;
}

/* STAR RATING */

#hl-bookings .star-rating {
    display: flex;
    align-items: center;
    gap: 7px;
    margin: 12px 0;
}

#hl-bookings .star-rating span {
    display: inline-block;
    color: #d6d8df;
    font-size: 29px;
    line-height: 1;
    cursor: pointer;
    transition: transform .15s ease, color .15s ease;
}

#hl-bookings .star-rating span:hover {
    transform: scale(1.12);
}

#hl-bookings .star-rating span.selected {
    color: #e9ad35;
}

#hl-bookings .star-rating span:focus-visible {
    outline: 2px solid var(--purple);
    outline-offset: 4px;
    border-radius: 3px;
}

/* REVIEW FORM */

#hl-bookings .review-form {
    margin-top: 18px;
    padding: 19px;
    border: 1px solid #e9e3f1;
    border-radius: 10px;
    background: #fcfbfe;
}

#hl-bookings .review-heading {
    color: var(--navy);
    font-size: 14px;
    font-weight: 800;
    margin-bottom: 6px;
}

#hl-bookings .review-description {
    color: var(--muted);
    font-size: 11px;
    line-height: 1.6;
    margin-bottom: 13px;
}

#hl-bookings .review-textarea {
    display: block;
    width: 100%;
    min-height: 105px;
    resize: vertical;
    padding: 13px;
    border: 1px solid #e5e3eb;
    border-radius: 7px;
    outline: none;
    background: #fff;
    color: var(--navy);
    font-family: 'DM Sans', sans-serif;
    font-size: 12px;
    line-height: 1.6;
    transition: border-color .2s ease, box-shadow .2s ease;
}

#hl-bookings .review-textarea:focus {
    border-color: var(--purple);
    box-shadow: 0 0 0 3px rgba(112,84,163,.09);
}

#hl-bookings .review-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-top: 12px;
}

#hl-bookings .review-counter {
    color: #929aaa;
    font-size: 10px;
}

#hl-bookings .submit-review-btn {
    border: 0;
    border-radius: 6px;
    padding: 11px 16px;
    background: var(--navy);
    color: #fff;
    font-family: 'DM Sans', sans-serif;
    font-size: 11px;
    font-weight: 800;
    cursor: pointer;
    transition: .2s ease;
}

#hl-bookings .submit-review-btn:hover {
    background: var(--purple);
}

#hl-bookings .submit-review-btn:disabled {
    opacity: .5;
    cursor: not-allowed;
}

/* SAVED REVIEW */

#hl-bookings .rating-result {
    margin-top: 18px;
    display: flex;
    align-items: center;
    gap: 8px;
    color: #697386;
    font-size: 12px;
    font-weight: 600;
}

#hl-bookings .rating-result i {
    color: #e9ad35;
    font-size: 14px;
}

#hl-bookings .saved-review {
    margin-top: 14px;
    padding: 17px;
    background: #f8f9fb;
    border: 1px solid var(--border);
    border-radius: 9px;
}

#hl-bookings .saved-review-title {
    color: var(--navy);
    font-size: 12px;
    font-weight: 800;
    margin-bottom: 9px;
}

#hl-bookings .saved-review-stars {
    color: #dba53c;
    font-size: 16px;
    letter-spacing: 2px;
    margin-bottom: 10px;
}

#hl-bookings .saved-review-text {
    color: #5e6879;
    font-size: 12px;
    line-height: 1.75;
    overflow-wrap: anywhere;
}

#hl-bookings .saved-review-date {
    color: #929aaa;
    font-size: 10px;
    margin-top: 12px;
    padding-top: 10px;
    border-top: 1px solid #e9ebf1;
}

/* EMPTY STATE */

#hl-bookings .empty-state {
    background: #fff;
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 75px 25px;
    text-align: center;
}

#hl-bookings .empty-icon {
    width: 76px;
    height: 76px;
    margin: 0 auto 22px;
    display: flex;
    justify-content: center;
    align-items: center;
    border-radius: 50%;
    background: #f1edf8;
    color: var(--purple);
    font-size: 27px;
}

#hl-bookings .empty-state h2 {
    color: var(--navy);
    font-family: 'Playfair Display', serif;
    font-size: 29px;
    margin: 0 0 10px;
}

#hl-bookings .empty-state p {
    color: var(--muted);
    font-size: 13px;
    line-height: 1.7;
    margin: 0 auto 23px;
    max-width: 390px;
}

/* RESPONSIVE */

@media(max-width: 1050px) {
    #hl-bookings .summary-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media(max-width: 900px) {
    #hl-bookings .booking-grid {
        grid-template-columns: 1fr;
    }
}

@media(max-width: 600px) {
    #hl-bookings {
        padding-bottom: 55px;
    }

    #hl-bookings .booking-container {
        width: calc(100% - 28px);
        padding-top: 35px;
    }

    #hl-bookings .page-header {
        align-items: flex-start;
        flex-direction: column;
        gap: 17px;
        margin-bottom: 24px;
    }

    #hl-bookings .page-title {
        font-size: 34px;
    }

    #hl-bookings .browse-btn {
        width: 100%;
    }

    #hl-bookings .summary-grid {
        grid-template-columns: 1fr;
        gap: 10px;
        margin-bottom: 20px;
    }

    #hl-bookings .summary-card {
        padding: 16px;
    }

    #hl-bookings .summary-value {
        font-size: 22px;
    }

    #hl-bookings .payment-notice {
        margin-bottom: 28px;
    }

    #hl-bookings .section-heading h2 {
        font-size: 18px;
    }

    #hl-bookings .booking-grid {
        gap: 17px;
    }

    #hl-bookings .booking-image {
        height: 205px;
    }

    #hl-bookings .booking-body {
        padding: 18px;
    }

    #hl-bookings .room-name {
        font-size: 23px;
    }

    #hl-bookings .details-grid {
        gap: 8px;
    }

    #hl-bookings .detail-item {
        padding: 12px 10px;
    }

    #hl-bookings .price-amount {
        font-size: 22px;
    }

    #hl-bookings .actions {
        flex-direction: column;
    }

    #hl-bookings .action-btn {
        width: 100%;
        min-width: 100%;
        padding: 13px;
    }

    #hl-bookings .empty-state {
        padding: 55px 20px;
    }

    #hl-bookings .review-form {
        padding: 15px;
    }

    #hl-bookings .review-footer {
        align-items: flex-start;
        flex-direction: column;
    }

    #hl-bookings .submit-review-btn {
        width: 100%;
    }
}
</style>

<div id="hl-bookings">

    <div class="booking-container">

        <!-- PAGE HEADER -->
        <div class="page-header">
            <div>
                <span class="eyebrow">YOUR HOTEL EXPERIENCE</span>

                <h1 class="page-title">My Bookings</h1>

                <p class="page-description">
                    Manage your reservations, review booking details
                    and access your invoices.
                </p>
            </div>

            <a href="rooms.php" class="browse-btn">
                <i class="fa-solid fa-plus"></i>
                Explore Rooms
            </a>
        </div>

        <!-- BOOKING SUMMARY -->
        <div class="summary-grid">

            <div class="summary-card">
                <div class="summary-icon icon-purple">
                    <i class="fa-solid fa-calendar-check"></i>
                </div>

                <div>
                    <span class="summary-label">Total Bookings</span>
                    <span class="summary-value">
                        <?php echo $totalBookings; ?>
                    </span>
                </div>
            </div>

            <div class="summary-card">
                <div class="summary-icon icon-green">
                    <i class="fa-solid fa-circle-check"></i>
                </div>

                <div>
                    <span class="summary-label">Confirmed Bookings</span>
                    <span class="summary-value">
                        <?php echo $confirmedBookings; ?>
                    </span>
                </div>
            </div>

            <div class="summary-card">
                <div class="summary-icon icon-amber">
                    <i class="fa-solid fa-clock"></i>
                </div>

                <div>
                    <span class="summary-label">Pending Payments</span>
                    <span class="summary-value">
                        <?php echo $pendingBookings; ?>
                    </span>
                </div>
            </div>

            <div class="summary-card">
                <div class="summary-icon icon-red">
                    <i class="fa-solid fa-ban"></i>
                </div>

                <div>
                    <span class="summary-label">Cancelled Bookings</span>
                    <span class="summary-value">
                        <?php echo $cancelledBookings; ?>
                    </span>
                </div>
            </div>

        </div>

        <!-- PAYMENT INFORMATION -->
        <div class="payment-notice">

            <div class="payment-notice-icon">
                <i class="fa-solid fa-circle-info"></i>
            </div>

            <div>
                <strong>Payment and reservation status</strong>

                <p>
                    Pending reservations have a 15-minute payment window.
                    If payment is not completed within that time, the booking
                    will be displayed as Expired. Expired reservations remain
                    visible in your booking history.
                </p>
            </div>

        </div>

        <!-- BOOKING LIST -->
        <div class="section-heading">

            <h2>Your Reservations</h2>

            <span class="booking-count">
                <?php echo $totalBookings; ?>
                <?php echo $totalBookings === 1 ? 'Reservation' : 'Reservations'; ?>
            </span>

        </div>

        <?php if ($totalBookings > 0): ?>

            <div class="booking-grid">

                <?php foreach ($bookings as $row):

                    $originalStatus = strtolower(
                        trim($row['booking_status'] ?? 'pending')
                    );

                    /*
                    |--------------------------------------------------------------------------
                    | DISPLAY STATUS
                    |--------------------------------------------------------------------------
                    | Only pending records older than 15 minutes become expired.
                    | Original database booking_status remains unchanged.
                    */

                    $isExpired = (
                        $originalStatus === 'pending' &&
                        (int) ($row['pending_expired'] ?? 0) === 1
                    );

                    if ($isExpired) {
                        $status = 'expired';
                    } else {
                        $status = $originalStatus;
                    }

                    if ($status === 'confirmed') {

                        $statusClass = 'status-confirmed';
                        $statusIcon = 'fa-circle-check';
                        $statusLabel = 'Confirmed';

                    } elseif ($status === 'cancelled') {

                        $statusClass = 'status-cancelled';
                        $statusIcon = 'fa-circle-xmark';
                        $statusLabel = 'Cancelled';

                    } elseif ($status === 'expired') {

                        $statusClass = 'status-expired';
                        $statusIcon = 'fa-hourglass-end';
                        $statusLabel = 'Expired';

                    } elseif ($status === 'pending') {

                        $statusClass = 'status-pending';
                        $statusIcon = 'fa-clock';
                        $statusLabel = 'Payment Pending';

                    } else {

                        $statusClass = 'status-expired';
                        $statusIcon = 'fa-circle-question';
                        $statusLabel = ucfirst($status);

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

                    $rating = (int) ($row['rating'] ?? 0);
                    $rating = max(0, min(5, $rating));

                    $review = trim($row['review'] ?? '');
                    $reviewDate = $row['review_date'] ?? '';

                    $hasReview = ($review !== '' && $rating > 0);

                ?>

                    <article class="booking-card">

                        <!-- IMAGE -->
                        <div class="booking-image">

                            <img
                                src="<?php echo htmlspecialchars($finalImage, ENT_QUOTES, 'UTF-8'); ?>"
                                alt="<?php echo htmlspecialchars($roomName, ENT_QUOTES, 'UTF-8'); ?>"
                                onerror="this.onerror=null;this.src='uploads/rooms/Standard-Room.jpg';"
                            >

                            <div class="image-overlay"></div>

                            <div class="status-badge <?php echo $statusClass; ?>">
                                <i class="fa-solid <?php echo $statusIcon; ?>"></i>

                                <?php echo htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8'); ?>
                            </div>

                            <div class="booking-id">
                                BOOKING #<?php echo $bookingId; ?>
                            </div>

                        </div>

                        <!-- CARD BODY -->
                        <div class="booking-body">

                            <h3 class="room-name">
                                <?php echo htmlspecialchars($roomName, ENT_QUOTES, 'UTF-8'); ?>
                            </h3>

                            <div class="room-location">
                                <i class="fa-solid fa-location-dot"></i>

                                <?php echo htmlspecialchars($location, ENT_QUOTES, 'UTF-8'); ?>
                            </div>

                            <!-- AMENITIES -->
                            <div class="amenities">

                                <span class="amenity">
                                    <i class="fa-solid fa-wifi"></i>
                                    WiFi
                                </span>

                                <span class="amenity">
                                    <i class="fa-solid fa-snowflake"></i>
                                    Air Conditioning
                                </span>

                                <span class="amenity">
                                    <i class="fa-solid fa-mug-hot"></i>
                                    Breakfast
                                </span>

                            </div>

                            <!-- DETAILS -->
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
                                        <?php
                                        echo htmlspecialchars(
                                            $bookingTime ?: '—',
                                            ENT_QUOTES,
                                            'UTF-8'
                                        );
                                        ?>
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
                                    <span class="price-label">Booking Amount</span>

                                    <span class="price-amount">
                                        ₹<?php echo number_format($amount, 2); ?>
                                    </span>
                                </div>

                                <div class="price-note">
                                    Amount recorded<br>for this reservation
                                </div>

                            </div>

                            <!-- ACTIONS -->
                            <div class="actions">

                                <a
                                    href="invoice.php?id=<?php echo $bookingId; ?>"
                                    class="action-btn invoice-btn"
                                >
                                    <i class="fa-solid fa-file-invoice"></i>
                                    View Invoice
                                </a>

                                <?php if ($status === 'confirmed'): ?>

                                    <a
                                        href="javascript:void(0)"
                                        class="action-btn cancel-btn cancel-booking-btn"
                                        data-id="<?php echo $bookingId; ?>"
                                    >
                                        <i class="fa-solid fa-xmark"></i>
                                        Cancel Booking
                                    </a>

                                <?php endif; ?>

                            </div>

                            <!-- GUEST REVIEW -->

                            <?php if ($hasReview): ?>

                                <!-- ALREADY SUBMITTED -->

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
                                            <?php
                                            echo date(
                                                'd M Y',
                                                strtotime($reviewDate)
                                            );
                                            ?>
                                        </div>

                                    <?php endif; ?>

                                </div>

                            <?php elseif ($status === 'confirmed'): ?>

                                <!-- REVIEW FORM - CONFIRMED BOOKINGS ONLY -->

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

                                    <!-- STAR SELECTION -->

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
                                            >★</span>

                                        <?php endfor; ?>

                                    </div>

                                    <!-- WRITTEN FEEDBACK -->

                                    <textarea
                                        class="review-textarea"
                                        maxlength="1000"
                                        minlength="10"
                                        placeholder="Write your experience here (minimum 10 characters)..."
                                        aria-label="Write your guest feedback"
                                    ></textarea>

                                    <!-- REVIEW FOOTER -->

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

        <?php else: ?>

            <!-- EMPTY STATE -->

            <div class="empty-state">

                <div class="empty-icon">
                    <i class="fa-solid fa-calendar-xmark"></i>
                </div>

                <h2>No Bookings Yet</h2>

                <p>
                    You haven't made a reservation with HotelLux yet.
                    Explore our rooms and find the perfect stay for your
                    next visit.
                </p>

                <a href="rooms.php" class="browse-btn">
                    <i class="fa-solid fa-bed"></i>
                    Explore Available Rooms
                </a>

            </div>

        <?php endif; ?>

    </div>
</div>

<script>
document.addEventListener("DOMContentLoaded", function () {

    /* TOAST */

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
            timer: 2500,
            timerProgressBar: true
        });
    }

    /* CANCEL BOOKING */

    document.querySelectorAll(".cancel-booking-btn").forEach(function (btn) {

        btn.addEventListener("click", function () {

            const bookingId = this.dataset.id;

            if (typeof Swal === "undefined") {

                if (confirm("Are you sure you want to cancel this booking?")) {

                    window.location.href =
                        "cancel_booking.php?id=" + encodeURIComponent(bookingId);

                }

                return;
            }

            Swal.fire({
                title: "Cancel Booking?",
                text: "Are you sure you want to cancel this reservation?",
                icon: "warning",
                showCancelButton: true,
                confirmButtonColor: "#c44c48",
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
                        didOpen: function () {
                            Swal.showLoading();
                        }
                    });

                    window.location.href =
                        "cancel_booking.php?id=" + encodeURIComponent(bookingId);

                }

            });

        });

    });

    /* GUEST RATING & WRITTEN REVIEW */

    document.querySelectorAll(".review-form").forEach(function (form) {

        const box = form.querySelector(".ajax-rating");

        if (!box) {
            return;
        }

        const stars = box.querySelectorAll("span");
        const textarea = form.querySelector(".review-textarea");
        const counter = form.querySelector(".character-count");
        const submitBtn = form.querySelector(".submit-review-btn");

        const orderId = box.dataset.id;

        let selectedRating = Number(box.dataset.currentRating || 0);
        let isSubmitting = false;

        /* INITIAL STAR STATE */

        function updateStars(rating) {

            stars.forEach(function (star) {

                star.classList.toggle(
                    "selected",
                    Number(star.dataset.value) <= rating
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

                if (event.key === "Enter" || event.key === " ") {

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

                showToast("Please select a star rating.", "warning");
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

                const data = await response.json();

                if (data.status === "success") {

                    if (typeof Swal !== "undefined") {

                        await Swal.fire({
                            icon: "success",
                            title: "Thank You!",
                            text: "Your guest feedback has been submitted successfully.",
                            confirmButtonColor: "#7054a3"
                        });

                    } else {

                        alert(data.message);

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
