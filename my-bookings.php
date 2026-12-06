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

/* =========================================
   HEADER
========================================= */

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

/* =========================================
   SUMMARY
========================================= */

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

/* =========================================
   PAYMENT NOTICE
========================================= */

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

/* =========================================
   SECTION HEADING
========================================= */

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

/* =========================================
   SEARCH AND FILTER
========================================= */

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

/* =========================================
   BOOKING GRID
========================================= */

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

/* =========================================
   ROOM IMAGE
========================================= */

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

/* =========================================
   BOOKING BODY
========================================= */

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

/* =========================================
   STAY INFORMATION
========================================= */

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

/* =========================================
   PRICE
========================================= */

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

/* =========================================
   ACTION BUTTONS
========================================= */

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
   REVIEW FORM
========================================= */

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

/* =========================================
   SAVED REVIEW
========================================= */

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

/* =========================================
   EMPTY STATE
========================================= */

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

/* =========================================
   NO SEARCH RESULTS
========================================= */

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

/* =========================================
   RESPONSIVE
========================================= */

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

                <button type="button"
                        class="filter-btn active"
                        data-filter="all">
                    All
                </button>

                <button type="button"
                        class="filter-btn"
                        data-filter="confirmed">
                    Confirmed
                </button>

                <button type="button"
                        class="filter-btn"
                        data-filter="pending">
                    Pending
                </button>

                <button type="button"
                        class="filter-btn"
                        data-filter="cancelled">
                    Cancelled
                </button>

                <button type="button"
                        class="filter-btn"
                        data-filter="expired">
                    Expired
                </button>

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

            $rating = (int) ($row['rating'] ?? 0);
            $rating = max(0, min(5, $rating));

            $review = trim($row['review'] ?? '');
            $reviewDate = $row['review_date'] ?? '';

            $hasReview = ($review !== '' && $rating > 0);

            $searchText = strtolower(
                $roomName . ' ' . $location . ' ' . $bookingId
            );

        ?>


        <article
            class="booking-card"
            data-status="<?php echo htmlspecialchars($status, ENT_QUOTES, 'UTF-8'); ?>"
            data-search="<?php echo htmlspecialchars($searchText, ENT_QUOTES, 'UTF-8'); ?>"
        >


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

                    HOTEL LUX &nbsp; / &nbsp;
                    BOOKING #<?php echo $bookingId; ?>

                </div>

            </div>


            <!-- BOOKING BODY -->

            <div class="booking-body">


                <h3 class="room-name">

                    <?php
                    echo htmlspecialchars(
                        $roomName,
                        ENT_QUOTES,
                        'UTF-8'
                    );
                    ?>

                </h3>


                <div class="room-location">

                    <i class="fa-solid fa-location-dot"></i>

                    <?php
                    echo htmlspecialchars(
                        $location,
                        ENT_QUOTES,
                        'UTF-8'
                    );
                    ?>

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

                        <span class="detail-label">
                            Check-in
                        </span>

                        <span class="detail-value">

                            <?php
                            echo $bookingDate
                                ? date('d M Y', strtotime($bookingDate))
                                : '—';
                            ?>

                        </span>

                    </div>


                    <div class="detail-item">

                        <span class="detail-label">
                            Check-out
                        </span>

                        <span class="detail-value">

                            <?php
                            echo $checkOut
                                ? date('d M Y', strtotime($checkOut))
                                : '—';
                            ?>

                        </span>

                    </div>


                    <div class="detail-item">

                        <span class="detail-label">
                            Booking Time
                        </span>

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

                        <span class="detail-label">
                            Booking ID
                        </span>

                        <span class="detail-value">
                            #<?php echo $bookingId; ?>
                        </span>

                    </div>


                </div>


                <!-- PRICE -->

                <div class="price-row">

                    <div>

                        <span class="price-label">
                            Total Booking Amount
                        </span>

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


                <!-- SAVED REVIEW -->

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


                    <!-- REVIEW FORM -->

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
