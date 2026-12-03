<?php
require_once("includes/config.php");

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ==========================================
// SORT VALIDATION
// ==========================================

$sort = $_GET['sort'] ?? '';

$allowedSorts = [
    'price_low'  => 'r.price ASC',
    'price_high' => 'r.price DESC',
    'rating'     => 'r.rating DESC'
];

$orderBy = $allowedSorts[$sort] ?? 'r.id DESC';

// ==========================================
// FETCH ROOMS + OCCUPANCY + MAINTENANCE
// Checkout date is exclusive.
// ==========================================

$query = "
    SELECT
        r.*,

        /* Current room occupancy */
        EXISTS (
            SELECT 1
            FROM orders o
            WHERE o.room_id = r.id
              AND o.booking_status = 'confirmed'
              AND CURDATE() >= o.booking_date
              AND CURDATE() < o.check_out
        ) AS is_booked,

        /* Current maintenance status */
        EXISTS (
            SELECT 1
            FROM maintenance_requests mr
            WHERE mr.room_id = r.id
              AND mr.status NOT IN ('completed', 'cancelled')
              AND mr.scheduled_start IS NOT NULL
              AND mr.scheduled_start <= NOW()
              AND (
                    mr.scheduled_end IS NULL
                    OR mr.scheduled_end >= NOW()
              )
        ) AS has_current_maintenance,

        /* Current maintenance title */
        (
            SELECT mr.title
            FROM maintenance_requests mr
            WHERE mr.room_id = r.id
              AND mr.status NOT IN ('completed', 'cancelled')
              AND mr.scheduled_start IS NOT NULL
              AND mr.scheduled_start <= NOW()
              AND (
                    mr.scheduled_end IS NULL
                    OR mr.scheduled_end >= NOW()
              )
            ORDER BY mr.scheduled_start DESC
            LIMIT 1
        ) AS current_maintenance_title,

        /* Current maintenance start */
        (
            SELECT mr.scheduled_start
            FROM maintenance_requests mr
            WHERE mr.room_id = r.id
              AND mr.status NOT IN ('completed', 'cancelled')
              AND mr.scheduled_start IS NOT NULL
              AND mr.scheduled_start <= NOW()
              AND (
                    mr.scheduled_end IS NULL
                    OR mr.scheduled_end >= NOW()
              )
            ORDER BY mr.scheduled_start DESC
            LIMIT 1
        ) AS current_maintenance_start,

        /* Current maintenance end */
        (
            SELECT mr.scheduled_end
            FROM maintenance_requests mr
            WHERE mr.room_id = r.id
              AND mr.status NOT IN ('completed', 'cancelled')
              AND mr.scheduled_start IS NOT NULL
              AND mr.scheduled_start <= NOW()
              AND (
                    mr.scheduled_end IS NULL
                    OR mr.scheduled_end >= NOW()
              )
            ORDER BY mr.scheduled_start DESC
            LIMIT 1
        ) AS current_maintenance_end,

        /* Next scheduled maintenance */
        (
            SELECT mr.title
            FROM maintenance_requests mr
            WHERE mr.room_id = r.id
              AND mr.status NOT IN ('completed', 'cancelled')
              AND mr.scheduled_start IS NOT NULL
              AND mr.scheduled_start > NOW()
            ORDER BY mr.scheduled_start ASC
            LIMIT 1
        ) AS next_maintenance_title,

        (
            SELECT mr.scheduled_start
            FROM maintenance_requests mr
            WHERE mr.room_id = r.id
              AND mr.status NOT IN ('completed', 'cancelled')
              AND mr.scheduled_start IS NOT NULL
              AND mr.scheduled_start > NOW()
            ORDER BY mr.scheduled_start ASC
            LIMIT 1
        ) AS next_maintenance_start,

        (
            SELECT mr.scheduled_end
            FROM maintenance_requests mr
            WHERE mr.room_id = r.id
              AND mr.status NOT IN ('completed', 'cancelled')
              AND mr.scheduled_start IS NOT NULL
              AND mr.scheduled_start > NOW()
            ORDER BY mr.scheduled_start ASC
            LIMIT 1
        ) AS next_maintenance_end

    FROM rooms r
    ORDER BY $orderBy
";

$result = $conn->query($query);

$queryFailed = !$result;

if ($queryFailed) {
    error_log("Rooms query failed: " . $conn->error);
}

$totalRooms = $result ? $result->num_rows : 0;


// ==========================================
// HELPERS
// ==========================================

if (!function_exists('roomEscape')) {
    function roomEscape($value) {
        return htmlspecialchars(
            (string)$value,
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

if (!function_exists('getRoomImage')) {
    function getRoomImage($imageName) {

        $imageName = trim((string)$imageName);

        if ($imageName !== '') {

            // Prevent directory traversal.
            $imageName = basename($imageName);

            $uploadPath = __DIR__ . "/uploads/rooms/" . $imageName;
            $assetPath  = __DIR__ . "/assets/images/" . $imageName;

            if (is_file($uploadPath)) {
                return "/hotel-booking/uploads/rooms/" . rawurlencode($imageName);
            }

            if (is_file($assetPath)) {
                return "/hotel-booking/assets/images/" . rawurlencode($imageName);
            }
        }

        return "/hotel-booking/assets/images/default.jpg";
    }
}

if (!function_exists('roomFormatDate')) {
    function roomFormatDate($date) {

        if (empty($date)) {
            return '';
        }

        $timestamp = strtotime($date);

        if ($timestamp === false) {
            return '';
        }

        return date('d M Y, h:i A', $timestamp);
    }
}

include("includes/header.php");
?>

<style>
/* =========================================
   HOTEL LUX — PREMIUM ROOMS COLLECTION
========================================= */

.rooms-page {
    --navy: #17243a;
    --navy-light: #243650;
    --purple: #7653a6;
    --purple-soft: #f3eef8;
    --text: #29364a;
    --muted: #8993a2;
    --border: #e8eaf0;
    --surface: #ffffff;
    --background: #f7f7f9;

    min-height: 80vh;
    padding: 65px 0 90px;
    background: var(--background);
    font-family: 'DM Sans', 'Segoe UI', sans-serif;
}

.rooms-page *,
.rooms-page *::before,
.rooms-page *::after {
    box-sizing: border-box;
}

.rooms-container {
    width: 100%;
    max-width: 1320px;
    margin: 0 auto;
    padding: 0 35px;
}

/* =========================================
   PAGE INTRODUCTION
========================================= */

.rooms-heading {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 25px;
    margin-bottom: 35px;
}

.rooms-heading-content {
    max-width: 680px;
}

.rooms-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 15px;
    color: var(--purple);
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 2.2px;
    text-transform: uppercase;
}

.rooms-eyebrow::before {
    content: "";
    width: 27px;
    height: 1px;
    background: var(--purple);
}

.rooms-heading h1 {
    margin: 0 0 13px;
    color: var(--navy);
    font-family: 'Playfair Display', Georgia, serif;
    font-size: clamp(36px, 4vw, 49px);
    font-weight: 600;
    line-height: 1.2;
    letter-spacing: -0.7px;
}

.rooms-heading p {
    max-width: 590px;
    margin: 0;
    color: #7d8796;
    font-size: 14px;
    line-height: 1.9;
}

/* =========================================
   TOOLBAR
========================================= */

.rooms-toolbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    margin-bottom: 26px;
    padding: 16px 20px;
    border: 1px solid var(--border);
    border-radius: 10px;
    background: var(--surface);
}

.rooms-count {
    color: var(--muted);
    font-size: 12px;
}

.rooms-count strong {
    color: var(--navy);
    font-size: 15px;
    font-weight: 700;
}

.rooms-sort {
    display: flex;
    align-items: center;
    gap: 12px;
}

.rooms-sort label {
    color: #737e8e;
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}

.rooms-sort select {
    min-width: 195px;
    height: 42px;
    padding: 0 36px 0 13px;
    border: 1px solid var(--border);
    border-radius: 7px;
    outline: none;
    background: #fff;
    color: var(--text);
    font-family: inherit;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
    transition: border-color .2s, box-shadow .2s;
}

.rooms-sort select:hover,
.rooms-sort select:focus {
    border-color: var(--purple);
    box-shadow: 0 0 0 3px rgba(118, 83, 166, .09);
}

.rooms-sort form {
    margin: 0;
}

/* =========================================
   ROOM GRID
========================================= */

.rooms-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 25px;
}

/* =========================================
   ROOM CARD
========================================= */

.room-card {
    min-width: 0;
    overflow: hidden;
    border: 1px solid #e9ebf0;
    border-radius: 12px;
    background: #fff;
    box-shadow: 0 5px 20px rgba(23, 36, 58, .035);
    transition: transform .28s ease, box-shadow .28s ease;
}

.room-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 17px 38px rgba(23, 36, 58, .095);
}

/* IMAGE */

.room-image-wrap {
    position: relative;
    height: 245px;
    overflow: hidden;
    background: #e9ebef;
}

.room-image-wrap::after {
    position: absolute;
    inset: 45% 0 0;
    z-index: 1;
    background: linear-gradient(
        to bottom,
        transparent,
        rgba(14, 23, 38, .22)
    );
    content: "";
    pointer-events: none;
}

.room-image {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform .65s cubic-bezier(.2, .7, .3, 1);
}

.room-card:hover .room-image {
    transform: scale(1.055);
}

/* IMAGE LABEL */

.room-image-label {
    position: absolute;
    top: 16px;
    left: 16px;
    z-index: 2;
    padding: 8px 11px;
    border: 1px solid rgba(255,255,255,.2);
    border-radius: 4px;
    background: rgba(23, 36, 58, .84);
    color: #fff;
    font-size: 9px;
    font-weight: 700;
    letter-spacing: 1px;
    text-transform: uppercase;
    backdrop-filter: blur(8px);
}

/* RATING */

.room-rating {
    position: absolute;
    top: 16px;
    right: 16px;
    z-index: 2;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 10px;
    border-radius: 5px;
    background: rgba(255,255,255,.96);
    color: var(--navy);
    font-size: 11px;
    font-weight: 700;
}

.room-rating span {
    color: #dba34b;
    font-size: 13px;
}

/* OCCUPANCY */

.room-occupancy {
    position: absolute;
    bottom: 15px;
    left: 15px;
    z-index: 2;
    padding: 7px 10px;
    border: 1px solid rgba(255,255,255,.2);
    border-radius: 4px;
    background: rgba(23,36,58,.87);
    color: #fff;
    font-size: 9px;
    font-weight: 700;
    letter-spacing: .8px;
    text-transform: uppercase;
    backdrop-filter: blur(6px);
}

/* =========================================
   ROOM INFORMATION
========================================= */

.room-details {
    padding: 22px;
}

.room-name {
    margin: 0 0 10px;
    color: var(--navy);
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 22px;
    font-weight: 600;
    line-height: 1.35;
}

.room-location {
    display: flex;
    align-items: center;
    gap: 7px;
    min-height: 20px;
    color: var(--muted);
    font-size: 11px;
}

.room-location svg {
    width: 14px;
    height: 14px;
    flex-shrink: 0;
    color: var(--purple);
}

.room-description {
    margin: 14px 0 0;
    color: #8a93a1;
    font-size: 11px;
    line-height: 1.7;
}

.room-divider {
    height: 1px;
    margin: 19px 0;
    background: var(--border);
}

/* =========================================
   MAINTENANCE NOTICES
========================================= */

.room-maintenance-notice {
    display: flex;
    align-items: flex-start;
    gap: 11px;
    margin-top: 16px;
    padding: 13px;
    border: 1px solid;
    border-radius: 7px;
}

.room-maintenance-notice.current {
    border-color: #f0d2d2;
    background: #fff7f7;
}

.room-maintenance-notice.upcoming {
    border-color: #eadfca;
    background: #fffaf1;
}

.room-maintenance-icon {
    width: 30px;
    height: 30px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    border-radius: 6px;
    font-size: 14px;
    font-weight: 700;
}

.room-maintenance-notice.current .room-maintenance-icon {
    background: #fbe6e6;
    color: #a43b3b;
}

.room-maintenance-notice.upcoming .room-maintenance-icon {
    background: #f8ecd5;
    color: #94671f;
}

.room-maintenance-content {
    min-width: 0;
}

.room-maintenance-title {
    display: block;
    margin-bottom: 4px;
    font-size: 11px;
    font-weight: 700;
}

.room-maintenance-notice.current .room-maintenance-title {
    color: #963939;
}

.room-maintenance-notice.upcoming .room-maintenance-title {
    color: #875d1b;
}

.room-maintenance-description {
    margin: 0;
    color: #747d89;
    font-size: 10px;
    line-height: 1.65;
    overflow-wrap: anywhere;
}

.room-maintenance-date {
    display: block;
    margin-top: 5px;
    color: #737d8a;
    font-size: 10px;
    line-height: 1.6;
}

/* =========================================
   PRICE + BOOKING ACTION
========================================= */

.room-bottom {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
}

.room-price-label {
    display: block;
    margin-bottom: 5px;
    color: var(--muted);
    font-size: 10px;
}

.room-price {
    color: var(--navy);
    font-size: 21px;
    font-weight: 700;
    letter-spacing: -.4px;
}

.room-price small {
    color: var(--muted);
    font-size: 10px;
    font-weight: 400;
    letter-spacing: 0;
}

.room-book-btn {
    min-height: 42px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    padding: 0 15px;
    border: 1px solid var(--navy);
    border-radius: 6px;
    background: var(--navy);
    color: #fff;
    font-size: 11px;
    font-weight: 600;
    text-decoration: none;
    white-space: nowrap;
    transition: background .2s, border-color .2s, transform .2s;
}

.room-book-btn:hover {
    transform: translateY(-1px);
    border-color: var(--purple);
    background: var(--purple);
    color: #fff;
}

.room-book-btn svg {
    width: 14px;
    height: 14px;
    transition: transform .2s;
}

.room-book-btn:hover svg {
    transform: translateX(3px);
}

/* =========================================
   EMPTY AND ERROR STATES
========================================= */

.rooms-empty {
    grid-column: 1 / -1;
    padding: 75px 20px;
    border: 1px solid var(--border);
    border-radius: 12px;
    background: #fff;
    text-align: center;
}

.rooms-empty-icon {
    width: 58px;
    height: 58px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 18px;
    border-radius: 50%;
    background: var(--purple-soft);
    color: var(--purple);
    font-size: 25px;
}

.rooms-empty h3 {
    margin: 0 0 10px;
    color: var(--navy);
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 25px;
    font-weight: 600;
}

.rooms-empty p {
    max-width: 420px;
    margin: 0 auto;
    color: var(--muted);
    font-size: 13px;
    line-height: 1.8;
}

.rooms-reset {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    margin-top: 20px;
    padding: 11px 18px;
    border-radius: 6px;
    background: var(--navy);
    color: #fff;
    font-size: 11px;
    font-weight: 600;
    text-decoration: none;
    transition: background .2s;
}

.rooms-reset:hover {
    background: var(--purple);
    color: #fff;
}

/* =========================================
   RESPONSIVE
========================================= */

@media (max-width: 1050px) {
    .rooms-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .rooms-container {
        padding: 0 25px;
    }
}

@media (max-width: 650px) {
    .rooms-page {
        padding: 42px 0 60px;
    }

    .rooms-container {
        padding: 0 17px;
    }

    .rooms-heading {
        margin-bottom: 27px;
    }

    .rooms-heading h1 {
        font-size: 35px;
    }

    .rooms-heading p {
        font-size: 12px;
    }

    .rooms-toolbar {
        align-items: flex-start;
        flex-direction: column;
        gap: 13px;
        padding: 15px;
    }

    .rooms-sort {
        width: 100%;
        justify-content: space-between;
    }

    .rooms-sort select {
        min-width: 0;
        width: 100%;
    }

    .rooms-sort form {
        flex: 1;
    }

    .rooms-grid {
        grid-template-columns: 1fr;
        gap: 19px;
    }

    .room-image-wrap {
        height: 235px;
    }

    .room-details {
        padding: 19px;
    }
}

@media (max-width: 380px) {
    .room-bottom {
        align-items: flex-start;
        flex-direction: column;
    }

    .room-book-btn {
        width: 100%;
    }

    .room-image-wrap {
        height: 205px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .rooms-page *,
    .rooms-page *::before,
    .rooms-page *::after {
        transition-duration: .01ms !important;
        animation-duration: .01ms !important;
    }
}
</style>


<!-- =========================================
     ROOMS PAGE
========================================= -->

<main class="rooms-page">

    <div class="rooms-container">

        <!-- INTRODUCTION -->

        <section class="rooms-heading">

            <div class="rooms-heading-content">

                <span class="rooms-eyebrow">
                    The HotelLux Collection
                </span>

                <h1>Rooms & Suites</h1>

                <p>
                    Discover thoughtfully designed spaces where comfort
                    meets refined hospitality. Find the right room for
                    your next stay in Ahmedabad.
                </p>

            </div>

        </section>


        <!-- ROOM TOOLBAR -->

        <div class="rooms-toolbar">

            <div class="rooms-count">

                Showing
                <strong><?php echo (int)$totalRooms; ?></strong>
                <?php echo $totalRooms === 1 ? 'room' : 'rooms'; ?>

            </div>

            <div class="rooms-sort">

                <label for="roomSort">Sort by</label>

                <form method="GET" id="roomSortForm">

                    <select
                        name="sort"
                        id="roomSort"
                        onchange="this.form.submit()"
                        aria-label="Sort rooms"
                    >

                        <option value=""
                            <?php echo $sort === '' ? 'selected' : ''; ?>>
                            Recommended
                        </option>

                        <option value="price_low"
                            <?php echo $sort === 'price_low' ? 'selected' : ''; ?>>
                            Price: Low to High
                        </option>

                        <option value="price_high"
                            <?php echo $sort === 'price_high' ? 'selected' : ''; ?>>
                            Price: High to Low
                        </option>

                        <option value="rating"
                            <?php echo $sort === 'rating' ? 'selected' : ''; ?>>
                            Highest Rated
                        </option>

                    </select>

                </form>

            </div>

        </div>


        <!-- ROOM COLLECTION -->

        <section class="rooms-grid" aria-label="Hotel rooms">

            <?php if ($queryFailed): ?>

                <div class="rooms-empty">

                    <div class="rooms-empty-icon">!</div>

                    <h3>Unable to Load Rooms</h3>

                    <p>
                        We are temporarily unable to display our rooms.
                        Please try again in a moment.
                    </p>

                    <a href="rooms.php" class="rooms-reset">
                        Try Again
                    </a>

                </div>

            <?php elseif ($totalRooms > 0): ?>

                <?php while ($room = $result->fetch_assoc()): ?>

                    <?php

                    $roomId = (int)$room['id'];

                    $roomName = roomEscape($room['name'] ?? 'Hotel Room');

                    $roomImage = getRoomImage($room['image'] ?? '');

                    $roomPrice = number_format(
                        (float)($room['price'] ?? 0),
                        2
                    );

                    $ratingValue = $room['rating'] ?? null;

                    $roomRating = is_numeric($ratingValue)
                        ? number_format((float)$ratingValue, 1)
                        : 'N/A';

                    $isBooked = !empty($room['is_booked']);

                    $hasCurrentMaintenance = !empty(
                        $room['has_current_maintenance']
                    );

                    $currentMaintenanceTitle = trim(
                        (string)($room['current_maintenance_title'] ?? '')
                    );

                    $currentMaintenanceStart = $room['current_maintenance_start'] ?? null;

                    $currentMaintenanceEnd = $room['current_maintenance_end'] ?? null;

                    $nextMaintenanceTitle = trim(
                        (string)($room['next_maintenance_title'] ?? '')
                    );

                    $nextMaintenanceStart = $room['next_maintenance_start'] ?? null;

                    $nextMaintenanceEnd = $room['next_maintenance_end'] ?? null;

                    $hasUpcomingMaintenance = !empty($nextMaintenanceStart);

                    $roomLocation = !empty($room['location'])
                        ? roomEscape($room['location'])
                        : 'Ahmedabad, India';

                    ?>

                    <article class="room-card">

                        <!-- ROOM IMAGE -->

                        <div class="room-image-wrap">

                            <img
                                src="<?php echo roomEscape($roomImage); ?>"
                                alt="<?php echo $roomName; ?>"
                                class="room-image"
                                loading="lazy"
                                onerror="this.onerror=null;this.src='/hotel-booking/assets/images/default.jpg';"
                            >

                            <div class="room-image-label">
                                HotelLux Collection
                            </div>

                            <div class="room-rating">
                                <span aria-hidden="true">★</span>
                                <?php echo roomEscape($roomRating); ?>
                            </div>

                            <?php if ($isBooked): ?>

                                <div class="room-occupancy">
                                    Occupied Today
                                </div>

                            <?php endif; ?>

                        </div>


                        <!-- ROOM DETAILS -->

                        <div class="room-details">

                            <h2 class="room-name">
                                <?php echo $roomName; ?>
                            </h2>

                            <div class="room-location">

                                <svg
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="1.8"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    aria-hidden="true"
                                >
                                    <path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/>
                                    <circle cx="12" cy="10" r="2.5"/>
                                </svg>

                                <?php echo $roomLocation; ?>

                            </div>

                            <p class="room-description">
                                A thoughtfully presented space designed
                                for a comfortable and relaxing stay.
                            </p>


                            <!-- CURRENT MAINTENANCE NOTICE -->

                            <?php if ($hasCurrentMaintenance): ?>

                                <div class="room-maintenance-notice current">

                                    <div class="room-maintenance-icon">
                                        !
                                    </div>

                                    <div class="room-maintenance-content">

                                        <strong class="room-maintenance-title">
                                            Maintenance in Progress
                                        </strong>

                                        <p class="room-maintenance-description">

                                            <?php
                                            echo $currentMaintenanceTitle !== ''
                                                ? roomEscape($currentMaintenanceTitle)
                                                : 'This room is currently undergoing maintenance.';
                                            ?>

                                        </p>

                                        <?php if (!empty($currentMaintenanceEnd)): ?>

                                            <span class="room-maintenance-date">
                                                Expected completion:
                                                <?php
                                                echo roomEscape(
                                                    roomFormatDate($currentMaintenanceEnd)
                                                );
                                                ?>
                                            </span>

                                        <?php else: ?>

                                            <span class="room-maintenance-date">
                                                Completion date has not been specified.
                                            </span>

                                        <?php endif; ?>

                                    </div>

                                </div>

                            <!-- UPCOMING MAINTENANCE NOTICE -->

                            <?php elseif ($hasUpcomingMaintenance): ?>

                                <div class="room-maintenance-notice upcoming">

                                    <div class="room-maintenance-icon">
                                        i
                                    </div>

                                    <div class="room-maintenance-content">

                                        <strong class="room-maintenance-title">
                                            Scheduled Maintenance
                                        </strong>

                                        <p class="room-maintenance-description">

                                            <?php
                                            echo $nextMaintenanceTitle !== ''
                                                ? roomEscape($nextMaintenanceTitle)
                                                : 'Maintenance is scheduled for this room.';
                                            ?>

                                        </p>

                                        <span class="room-maintenance-date">

                                            From:
                                            <?php
                                            echo roomEscape(
                                                roomFormatDate($nextMaintenanceStart)
                                            );
                                            ?>

                                            <?php if (!empty($nextMaintenanceEnd)): ?>

                                                <br>

                                                Until:
                                                <?php
                                                echo roomEscape(
                                                    roomFormatDate($nextMaintenanceEnd)
                                                );
                                                ?>

                                            <?php else: ?>

                                                <br>
                                                End date not specified.

                                            <?php endif; ?>

                                        </span>

                                    </div>

                                </div>

                            <?php endif; ?>


                            <div class="room-divider"></div>


                            <!-- PRICE AND BOOKING -->

                            <div class="room-bottom">

                                <div class="room-price-wrapper">

                                    <span class="room-price-label">
                                        Starting from
                                    </span>

                                    <div class="room-price">
                                        ₹<?php echo $roomPrice; ?>
                                        <small>/ night</small>
                                    </div>

                                </div>


                                <?php if (isset($_SESSION['user_email'])): ?>

                                    <a
                                        href="/hotel-booking/booking.php?room_id=<?php echo $roomId; ?>"
                                        class="room-book-btn"
                                    >

                                        <?php
                                        echo $isBooked
                                            ? 'Check Dates'
                                            : 'Book This Room';
                                        ?>

                                        <svg
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="2"
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            aria-hidden="true"
                                        >
                                            <path d="M5 12h14"/>
                                            <path d="m12 5 7 7-7 7"/>
                                        </svg>

                                    </a>

                                <?php else: ?>

                                    <a
                                        href="/hotel-booking/auth/login.php"
                                        class="room-book-btn"
                                    >

                                        Login to Book

                                        <svg
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="2"
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            aria-hidden="true"
                                        >
                                            <path d="M5 12h14"/>
                                            <path d="m12 5 7 7-7 7"/>
                                        </svg>

                                    </a>

                                <?php endif; ?>

                            </div>

                        </div>

                    </article>

                <?php endwhile; ?>

            <?php else: ?>

                <div class="rooms-empty">

                    <div class="rooms-empty-icon">⌂</div>

                    <h3>No Rooms Available</h3>

                    <p>
                        There are currently no rooms listed in our
                        collection. Please check back later.
                    </p>

                    <?php if ($sort !== ''): ?>

                        <a href="rooms.php" class="rooms-reset">
                            View All Rooms
                        </a>

                    <?php endif; ?>

                </div>

            <?php endif; ?>

        </section>

    </div>

</main>


<?php

if ($result) {
    $result->free();
}

include("includes/footer.php");

?>