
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

date_default_timezone_set('Asia/Kolkata');

/* FETCH BOOKINGS */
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

/* BOOKING SUMMARY */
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
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">

<style>
#hl-bookings {
    --hl-ink: #202438;
    --hl-muted: #85899a;
    --hl-purple: #7656a8;
    --hl-purple-dark: #5d408c;
    --hl-purple-soft: #f3eff8;
    --hl-border: #eceaf0;
    --hl-surface: #ffffff;
    --hl-bg: #f8f7fa;

    min-height: 80vh;
    padding: 0 0 90px;
    background: var(--hl-bg);
    color: var(--hl-ink);
    font-family: 'DM Sans', sans-serif;
}

#hl-bookings *,
#hl-bookings *::before,
#hl-bookings *::after {
    box-sizing: border-box;
}

#hl-bookings .booking-container {
    width: min(1280px, calc(100% - 56px));
    margin: 0 auto;
    padding-top: 58px;
}

/* PAGE HEADER */

#hl-bookings .page-header {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 30px;
    margin-bottom: 35px;
}

#hl-bookings .intro-content {
    max-width: 650px;
}

#hl-bookings .eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    margin-bottom: 15px;
    color: var(--hl-purple);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 2.3px;
    text-transform: uppercase;
}

#hl-bookings .eyebrow::before {
    content: "";
    width: 24px;
    height: 1px;
    background: var(--hl-purple);
}

#hl-bookings .page-title {
    margin: 0 0 12px;
    color: var(--hl-ink);
    font-family: 'Playfair Display', serif;
    font-size: clamp(37px, 4vw, 52px);
    font-weight: 600;
    letter-spacing: -1.3px;
    line-height: 1.12;
}

#hl-bookings .page-description {
    max-width: 510px;
    margin: 0;
    color: var(--hl-muted);
    font-size: 13px;
    line-height: 1.9;
}

#hl-bookings .browse-btn {
    min-height: 48px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 11px;
    padding: 0 22px;
    border: 1px solid var(--hl-ink);
    border-radius: 5px;
    background: var(--hl-ink);
    color: #fff;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: .35px;
    text-decoration: none;
    white-space: nowrap;
    transition: .25s ease;
}

#hl-bookings .browse-btn:hover {
    border-color: var(--hl-purple);
    background: var(--hl-purple);
    color: #fff;
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(91, 62, 137, .15);
}

/* OVERVIEW */

#hl-bookings .overview-panel {
    display: grid;
    grid-template-columns: 1.25fr repeat(4, 1fr);
    margin-bottom: 27px;
    overflow: hidden;
    border: 1px solid var(--hl-border);
    border-radius: 9px;
    background: #fff;
    box-shadow: 0 5px 25px rgba(31, 29, 48, .025);
}

#hl-bookings .overview-intro,
#hl-bookings .overview-item {
    min-width: 0;
    min-height: 112px;
    display: flex;
    align-items: center;
    padding: 20px;
}

#hl-bookings .overview-intro {
    gap: 13px;
    background: #252438;
    color: #fff;
}

#hl-bookings .overview-main-icon {
    width: 42px;
    height: 42px;
    flex: 0 0 42px;
    display: grid;
    place-items: center;
    border: 1px solid rgba(255,255,255,.15);
    border-radius: 50%;
    color: #d7c5f0;
    font-size: 16px;
}

#hl-bookings .overview-intro small {
    display: block;
    margin-bottom: 5px;
    color: #b9b4c9;
    font-size: 9px;
    font-weight: 700;
    letter-spacing: 1.4px;
    text-transform: uppercase;
}

#hl-bookings .overview-intro strong {
    display: block;
    color: #fff;
    font-size: 27px;
    font-weight: 700;
    line-height: 1;
}

#hl-bookings .overview-item {
    position: relative;
    gap: 12px;
    border-right: 1px solid var(--hl-border);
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
    background: #f5f2f9;
    color: var(--hl-purple);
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
    color: var(--hl-muted);
    font-size: 10px;
    font-weight: 600;
    line-height: 1.4;
}

#hl-bookings .overview-item strong {
    display: block;
    color: var(--hl-ink);
    font-size: 23px;
    font-weight: 800;
    line-height: 1;
}

/* PAYMENT NOTICE */

#hl-bookings .payment-notice {
    display: flex;
    align-items: flex-start;
    gap: 14px;
    margin-bottom: 43px;
    padding: 17px 20px;
    border: 1px solid #eee5d4;
    border-left: 3px solid #bd9657;
    border-radius: 5px;
    background: #fffdf8;
}

#hl-bookings .payment-notice-icon {
    width: 30px;
    height: 30px;
    flex: 0 0 30px;
    display: grid;
    place-items: center;
    border-radius: 50%;
    background: #f8f0e2;
    color: #a77a38;
    font-size: 13px;
}

#hl-bookings .payment-notice strong {
    display: block;
    margin-bottom: 5px;
    color: #6f532b;
    font-size: 11px;
    font-weight: 800;
}

#hl-bookings .payment-notice p {
    margin: 0;
    color: #887b68;
    font-size: 11px;
    line-height: 1.75;
}

/* SECTION HEADER */

#hl-bookings .section-heading {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 20px;
}

#hl-bookings .section-heading h2 {
    margin: 0;
    color: var(--hl-ink);
    font-family: 'Playfair Display', serif;
    font-size: 29px;
    font-weight: 600;
}

#hl-bookings .section-subtitle {
    margin-top: 6px;
    color: var(--hl-muted);
    font-size: 11px;
}

#hl-bookings .booking-count {
    padding: 8px 12px;
    border: 1px solid var(--hl-border);
    border-radius: 4px;
    background: #fff;
    color: #666a7b;
    font-size: 10px;
    font-weight: 700;
}

/* BOOKING GRID */

#hl-bookings .booking-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 25px;
}

/* BOOKING CARD */

#hl-bookings .booking-card {
    min-width: 0;
    overflow: hidden;
    border: 1px solid #eae8ee;
    border-radius: 8px;
    background: var(--hl-surface);
    box-shadow: 0 5px 25px rgba(31, 29, 48, .035);
    transition: transform .25s ease, box-shadow .25s ease;
}

#hl-bookings .booking-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 14px 35px rgba(31, 29, 48, .075);
}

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
    transition: transform .65s ease;
}

#hl-bookings .booking-card:hover .booking-image img {
    transform: scale(1.045);
}

#hl-bookings .image-overlay {
    position: absolute;
    inset: 0;
    background: linear-gradient(
        180deg,
        rgba(15, 15, 25, .25) 0%,
        transparent 35%,
        rgba(15, 15, 25, .48) 100%
    );
    pointer-events: none;
}

#hl-bookings .status-badge {
    position: absolute;
    top: 17px;
    right: 17px;
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 9px 12px;
    border: 1px solid rgba(255,255,255,.45);
    border-radius: 3px;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: .65px;
    text-transform: uppercase;
    box-shadow: 0 3px 12px rgba(0,0,0,.08);
}

#hl-bookings .status-badge i {
    font-size: 8px;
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
    bottom: 17px;
    left: 20px;
    color: #fff;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.2px;
    text-shadow: 0 2px 7px rgba(0,0,0,.5);
}

/* CARD BODY */

#hl-bookings .booking-body {
    padding: 23px 24px 24px;
}

#hl-bookings .room-name {
    margin: 0 0 8px;
    color: var(--hl-ink);
    font-family: 'Playfair Display', serif;
    font-size: 27px;
    font-weight: 600;
    line-height: 1.25;
}

#hl-bookings .room-location {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 20px;
    color: var(--hl-muted);
    font-size: 11px;
}

#hl-bookings .room-location i {
    color: var(--hl-purple);
    font-size: 11px;
}

/* AMENITIES */

#hl-bookings .amenities {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    padding-bottom: 20px;
    border-bottom: 1px solid var(--hl-border);
    margin-bottom: 20px;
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
    color: var(--hl-purple);
    font-size: 10px;
}

/* RESERVATION DETAILS */

#hl-bookings .details-heading {
    margin-bottom: 12px;
    color: var(--hl-ink);
    font-size: 11px;
    font-weight: 800;
    letter-spacing: .2px;
}

#hl-bookings .details-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 9px;
    margin-bottom: 19px;
}

#hl-bookings .detail-item {
    min-width: 0;
    padding: 13px 14px;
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
    letter-spacing: .8px;
    text-transform: uppercase;
}

#hl-bookings .detail-value {
    display: block;
    overflow-wrap: anywhere;
    color: var(--hl-ink);
    font-size: 12px;
    font-weight: 700;
}

/* PRICE */

#hl-bookings .price-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 17px 0;
    border-top: 1px solid var(--hl-border);
    border-bottom: 1px solid var(--hl-border);
    margin-bottom: 18px;
}

#hl-bookings .price-label {
    display: block;
    margin-bottom: 5px;
    color: var(--hl-muted);
    font-size: 10px;
    font-weight: 600;
}

#hl-bookings .price-amount {
    color: var(--hl-purple);
    font-size: 26px;
    font-weight: 800;
    letter-spacing: -.5px;
}

#hl-bookings .price-note {
    color: #999aaa;
    font-size: 10px;
    line-height: 1.6;
    text-align: right;
}

/* ACTIONS */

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
    gap: 9px;
    padding: 10px 13px;
    border: 1px solid transparent;
    border-radius: 4px;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: .2px;
    text-align: center;
    text-decoration: none;
    cursor: pointer;
    transition: .2s ease;
}

#hl-bookings .invoice-btn {
    background: var(--hl-ink);
    color: #fff;
}

#hl-bookings .invoice-btn:hover {
    background: var(--hl-purple);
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

/* REVIEW FORM */

#hl-bookings .review-form {
    margin-top: 20px;
    padding: 20px;
    border: 1px solid #eae4f0;
    border-radius: 5px;
    background: #fcfaff;
}

#hl-bookings .review-heading {
    margin-bottom: 6px;
    color: var(--hl-ink);
    font-family: 'Playfair Display', serif;
    font-size: 19px;
    font-weight: 600;
}

#hl-bookings .review-description {
    margin-bottom: 13px;
    color: var(--hl-muted);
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
    display: inline-block;
    color: #d9d7df;
    font-size: 27px;
    line-height: 1;
    cursor: pointer;
    transition: transform .15s ease, color .15s ease;
}

#hl-bookings .star-rating span:hover {
    transform: scale(1.12);
}

#hl-bookings .star-rating span.selected {
    color: #dca83e;
}

#hl-bookings .star-rating span:focus-visible {
    outline: 2px solid var(--hl-purple);
    outline-offset: 4px;
    border-radius: 3px;
}

#hl-bookings .review-textarea {
    display: block;
    width: 100%;
    min-height: 105px;
    padding: 13px;
    border: 1px solid #e7e3eb;
    border-radius: 4px;
    outline: none;
    background: #fff;
    color: var(--hl-ink);
    font-family: 'DM Sans', sans-serif;
    font-size: 11px;
    line-height: 1.7;
    resize: vertical;
    transition: .2s ease;
}

#hl-bookings .review-textarea:focus {
    border-color: var(--hl-purple);
    box-shadow: 0 0 0 3px rgba(118,86,168,.08);
}

#hl-bookings .review-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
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
    background: var(--hl-purple);
    color: #fff;
    font-family: 'DM Sans', sans-serif;
    font-size: 10px;
    font-weight: 800;
    cursor: pointer;
    transition: .2s ease;
}

#hl-bookings .submit-review-btn:hover {
    background: var(--hl-purple-dark);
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
    border: 1px solid var(--hl-border);
    border-radius: 4px;
    background: #faf9fb;
}

#hl-bookings .saved-review-title {
    margin-bottom: 9px;
    color: var(--hl-ink);
    font-size: 11px;
    font-weight: 800;
}

#hl-bookings .saved-review-title i {
    margin-right: 5px;
    color: var(--hl-purple);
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
    border-top: 1px solid var(--hl-border);
    margin-top: 12px;
    color: #999aaa;
    font-size: 9px;
}

/* EMPTY STATE */

#hl-bookings .empty-state {
    padding: 85px 25px;
    border: 1px solid var(--hl-border);
    border-radius: 7px;
    background: #fff;
    text-align: center;
    box-shadow: 0 5px 25px rgba(31, 29, 48, .025);
}

#hl-bookings .empty-icon {
    width: 75px;
    height: 75px;
    display: grid;
    place-items: center;
    margin: 0 auto 22px;
    border: 1px solid #e9e0f1;
    border-radius: 50%;
    background: var(--hl-purple-soft);
    color: var(--hl-purple);
    font-size: 24px;
}

#hl-bookings .empty-state h2 {
    margin: 0 0 10px;
    color: var(--hl-ink);
    font-family: 'Playfair Display', serif;
    font-size: 32px;
    font-weight: 600;
}

#hl-bookings .empty-state p {
    max-width: 400px;
    margin: 0 auto 24px;
    color: var(--hl-muted);
    font-size: 12px;
    line-height: 1.8;
}

#hl-bookings .empty-state .browse-btn {
    display: inline-flex;
}

/* RESPONSIVE */

@media (max-width: 1100px) {
    #hl-bookings .overview-panel {
        grid-template-columns: repeat(4, minmax(0, 1fr));
    }

    #hl-bookings .overview-intro {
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

    #hl-bookings .booking-container {
        width: calc(100% - 28px);
        padding-top: 35px;
    }

    #hl-bookings .page-header {
        align-items: stretch;
        flex-direction: column;
        gap: 20px;
        margin-bottom: 25px;
    }

    #hl-bookings .page-title {
        font-size: 38px;
    }

    #hl-bookings .browse-btn {
        width: 100%;
    }

    #hl-bookings .overview-panel {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    #hl-bookings .overview-intro {
        grid-column: 1 / -1;
        min-height: 80px;
    }

    #hl-bookings .overview-item {
        min-height: 88px;
        padding: 13px 12px;
        border-bottom: 1px solid var(--hl-border);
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

    #hl-bookings .payment-notice {
        margin-bottom: 30px;
        padding: 14px;
    }

    #hl-bookings .section-heading h2 {
        font-size: 25px;
    }

    #hl-bookings .booking-grid {
        gap: 17px;
    }

    #hl-bookings .booking-image {
        height: 215px;
    }

    #hl-bookings .booking-body {
        padding: 19px 17px;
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
        padding: 55px 18px;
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
    <div class="booking-container">

        <!-- PAGE HEADER -->
        <header class="page-header">
            <div class="intro-content">
                <span class="eyebrow">HOTELLUX · GUEST PORTAL</span>
                <h1 class="page-title">My Reservations</h1>
                <p class="page-description">
                    Manage your bookings, track reservation status, and review your stays.
                </p>
            </div>

            <a href="rooms.php" class="browse-btn">
                <i class="fa-solid fa-arrow-right"></i>
                Explore Our Rooms
            </a>
        </header>

        <!-- BOOKING OVERVIEW -->
        <section class="overview-panel">

            <div class="overview-intro">
                <div class="overview-main-icon">
                    <i class="fa-solid fa-calendar-check"></i>
                </div>
                <div>
                    <small>Reservation Overview</small>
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

        <!-- PAYMENT NOTICE -->
        <div class="payment-notice">
            <div class="payment-notice-icon">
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

        <!-- RESERVATIONS -->
        <section class="reservations-section">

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

                <div class="booking-grid">

                    <?php foreach ($bookings as $row):

                        $originalStatus = strtolower(
                            trim($row['booking_status'] ?? 'pending')
                        );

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

                            <!-- ROOM IMAGE -->
                            <div class="booking-image">

                                <img
                                    src="<?php echo htmlspecialchars($finalImage, ENT_QUOTES, 'UTF-8'); ?>"
                                    alt="<?php echo htmlspecialchars($roomName, ENT_QUOTES, 'UTF-8'); ?>"
                                    loading="lazy"
                                    onerror="this.onerror=null;this.src='uploads/rooms/Standard-Room.jpg';"
                                >

                                <div class="image-overlay"></div>

                                <div class="status-badge <?php echo $statusClass; ?>">
                                    <i class="fa-solid <?php echo $statusIcon; ?>"></i>
                                    <?php echo htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8'); ?>
                                </div>

                                <div class="booking-id">
                                    HOTEL LUX &nbsp; / &nbsp; BOOKING #<?php echo $bookingId; ?>
                                </div>

                            </div>

                            <!-- BOOKING INFORMATION -->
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

        /* STAR STATE */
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
                            confirmButtonColor: "#7656a8"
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
