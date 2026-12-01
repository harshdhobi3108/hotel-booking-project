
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
// FETCH ROOMS + CURRENT OCCUPANCY
// Checkout date is exclusive.
// ==========================================

$query = "
    SELECT
        r.*,
        EXISTS (
            SELECT 1
            FROM orders o
            WHERE o.room_id = r.id
              AND o.booking_status = 'confirmed'
              AND CURDATE() >= o.booking_date
              AND CURDATE() < o.check_out
        ) AS is_booked
    FROM rooms r
    ORDER BY $orderBy
";

$result = $conn->query($query);

if (!$result) {
    error_log("Rooms query failed: " . $conn->error);
}

$totalRooms = $result ? $result->num_rows : 0;

include("includes/header.php");


// ==========================================
// IMAGE PATH HELPER
// ==========================================

function getRoomImage($imageName) {

    $imageName = basename(trim((string)$imageName));

    if ($imageName !== '') {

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

function roomEscape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

?>

<style>
/* =========================================
   HOTEL LUX - ROOMS PAGE
========================================= */

.rooms-page {
    --rooms-navy: #17243a;
    --rooms-purple: #7653a6;
    --rooms-purple-light: #f4effa;
    --rooms-text: #263247;
    --rooms-muted: #8994a4;
    --rooms-border: #e8ebf0;

    background: #f7f8fa;
    min-height: 80vh;
    padding: 65px 0 85px;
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
   PAGE HEADING
========================================= */

.rooms-heading {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 25px;
    flex-wrap: wrap;
    margin-bottom: 38px;
}

.rooms-heading-content {
    max-width: 650px;
}

.rooms-eyebrow {
    display: inline-block;
    margin-bottom: 13px;
    color: var(--rooms-purple);
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 2px;
    text-transform: uppercase;
}

.rooms-heading h1 {
    margin: 0 0 12px;
    color: var(--rooms-navy);
    font-family: 'Playfair Display', Georgia, serif;
    font-size: clamp(34px, 4vw, 47px);
    font-weight: 600;
    line-height: 1.2;
}

.rooms-heading p {
    margin: 0;
    color: var(--rooms-muted);
    font-size: 14px;
    line-height: 1.8;
}

/* =========================================
   ROOM COUNT + SORT
========================================= */

.rooms-toolbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    margin-bottom: 27px;
    padding: 17px 20px;
    border: 1px solid var(--rooms-border);
    border-radius: 11px;
    background: #fff;
}

.rooms-count {
    color: var(--rooms-muted);
    font-size: 12px;
}

.rooms-count strong {
    color: var(--rooms-navy);
    font-size: 14px;
}

.rooms-sort {
    display: flex;
    align-items: center;
    gap: 12px;
}

.rooms-sort label {
    color: #687487;
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}

.rooms-sort select {
    min-width: 190px;
    height: 42px;
    padding: 0 35px 0 13px;
    border: 1px solid var(--rooms-border);
    border-radius: 8px;
    outline: none;
    background: #fff;
    color: var(--rooms-text);
    font-family: inherit;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
    transition: border-color 0.2s, box-shadow 0.2s;
}

.rooms-sort select:hover,
.rooms-sort select:focus {
    border-color: var(--rooms-purple);
    box-shadow: 0 0 0 3px rgba(118, 83, 166, 0.08);
}

/* =========================================
   ROOM GRID
========================================= */

.rooms-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 27px;
}

/* =========================================
   ROOM CARD
========================================= */

.room-card {
    min-width: 0;
    overflow: hidden;
    border: 1px solid #edf0f4;
    border-radius: 13px;
    background: #fff;
    box-shadow: 0 5px 18px rgba(23, 36, 58, 0.045);
    transition: transform 0.25s ease, box-shadow 0.25s ease;
}

.room-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 16px 35px rgba(23, 36, 58, 0.10);
}

/* IMAGE */

.room-image-wrap {
    position: relative;
    height: 235px;
    overflow: hidden;
    background: #e9ebef;
}

.room-image {
    width: 100%;
    height: 100%;
    display: block;
    object-fit: cover;
    transition: transform 0.5s ease;
}

.room-card:hover .room-image {
    transform: scale(1.045);
}

/* IMAGE LABELS */

.room-image-label {
    position: absolute;
    top: 15px;
    left: 15px;
    padding: 7px 11px;
    border: 1px solid rgba(255,255,255,0.3);
    border-radius: 5px;
    background: rgba(23, 36, 58, 0.83);
    color: #fff;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.7px;
    text-transform: uppercase;
    backdrop-filter: blur(8px);
}

.room-rating {
    position: absolute;
    top: 15px;
    right: 15px;
    display: flex;
    align-items: center;
    gap: 5px;
    padding: 7px 10px;
    border-radius: 5px;
    background: rgba(255,255,255,0.95);
    color: var(--rooms-text);
    font-size: 11px;
    font-weight: 700;
}

.room-rating span {
    color: #e5a63c;
    font-size: 13px;
}

/* BOOKED OVERLAY */

.room-booked-overlay {
    position: absolute;
    inset: 0;
    z-index: 2;
    display: flex;
    align-items: center;
    justify-content: center;
    background: rgba(18, 29, 46, 0.66);
    color: #fff;
    font-size: 17px;
    font-weight: 700;
    letter-spacing: 2px;
    backdrop-filter: blur(2px);
}

/* =========================================
   ROOM DETAILS
========================================= */

.room-details {
    padding: 21px;
}

.room-title-row {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    margin-bottom: 10px;
}

.room-name {
    margin: 0;
    color: var(--rooms-navy);
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 21px;
    font-weight: 600;
    line-height: 1.35;
}

.room-location {
    display: flex;
    align-items: center;
    gap: 7px;
    margin-bottom: 15px;
    color: var(--rooms-muted);
    font-size: 11px;
}

.room-location svg {
    width: 14px;
    height: 14px;
    flex-shrink: 0;
    color: var(--rooms-purple);
}

.room-divider {
    height: 1px;
    margin: 17px 0;
    background: var(--rooms-border);
}

/* AMENITIES */

.room-amenities {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
}

.room-amenity {
    padding: 6px 9px;
    border-radius: 5px;
    background: #f5f6f9;
    color: #687487;
    font-size: 10px;
    font-weight: 600;
}

/* =========================================
   PRICE + BUTTON
========================================= */

.room-bottom {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-top: 19px;
}

.room-price-label {
    display: block;
    margin-bottom: 4px;
    color: var(--rooms-muted);
    font-size: 10px;
}

.room-price {
    color: var(--rooms-navy);
    font-size: 21px;
    font-weight: 700;
}

.room-price small {
    color: var(--rooms-muted);
    font-size: 10px;
    font-weight: 400;
}

.room-book-btn {
    min-height: 41px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 0 16px;
    border: 1px solid var(--rooms-navy);
    border-radius: 7px;
    background: var(--rooms-navy);
    color: #fff;
    font-size: 11px;
    font-weight: 600;
    text-decoration: none;
    white-space: nowrap;
    transition: background 0.2s, border-color 0.2s;
}

.room-book-btn:hover {
    border-color: var(--rooms-purple);
    background: var(--rooms-purple);
    color: #fff;
}

.room-book-btn svg {
    width: 14px;
    height: 14px;
}

.room-book-btn.booked {
    border-color: #e3e6eb;
    background: #f0f1f4;
    color: #8992a0;
    cursor: not-allowed;
}

.room-book-btn.booked:hover {
    border-color: #e3e6eb;
    background: #f0f1f4;
    color: #8992a0;
}

/* =========================================
   EMPTY STATE
========================================= */

.rooms-empty {
    grid-column: 1 / -1;
    padding: 75px 20px;
    border: 1px solid var(--rooms-border);
    border-radius: 13px;
    background: #fff;
    text-align: center;
}

.rooms-empty-icon {
    width: 55px;
    height: 55px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 18px;
    border-radius: 50%;
    background: var(--rooms-purple-light);
    color: var(--rooms-purple);
    font-size: 23px;
}

.rooms-empty h3 {
    margin: 0 0 9px;
    color: var(--rooms-navy);
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 24px;
}

.rooms-empty p {
    margin: 0;
    color: var(--rooms-muted);
    font-size: 13px;
    line-height: 1.7;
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
        padding: 40px 0 55px;
    }

    .rooms-container {
        padding: 0 17px;
    }

    .rooms-heading {
        align-items: flex-start;
        margin-bottom: 27px;
    }

    .rooms-heading h1 {
        font-size: 34px;
    }

    .rooms-heading p {
        font-size: 12px;
    }

    .rooms-toolbar {
        align-items: flex-start;
        flex-direction: column;
        gap: 13px;
        padding: 15px;
        margin-bottom: 20px;
    }

    .rooms-sort {
        width: 100%;
        justify-content: space-between;
    }

    .rooms-sort select {
        flex: 1;
        min-width: 0;
    }

    .rooms-grid {
        grid-template-columns: 1fr;
        gap: 19px;
    }

    .room-image-wrap {
        height: 225px;
    }

    .room-details {
        padding: 18px;
    }
}

@media (max-width: 360px) {
    .room-bottom {
        align-items: flex-start;
        flex-direction: column;
    }

    .room-book-btn {
        width: 100%;
    }

    .room-image-wrap {
        height: 195px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .rooms-page *,
    .rooms-page *::before,
    .rooms-page *::after {
        transition-duration: 0.01ms !important;
    }
}
</style>


<!-- =========================================
     ROOMS PAGE CONTENT
========================================= -->

<main class="rooms-page">

    <div class="rooms-container">


        <!-- PAGE HEADING -->
        <section class="rooms-heading">

            <div class="rooms-heading-content">

                <span class="rooms-eyebrow">
                    Discover Your Stay
                </span>

                <h1>Our Rooms & Suites</h1>

                <p>
                    Thoughtfully designed spaces, exceptional comfort
                    and refined hospitality for a memorable stay in Ahmedabad.
                </p>

            </div>

        </section>


        <!-- TOOLBAR -->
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

                        <option value="" <?php echo $sort === '' ? 'selected' : ''; ?>>
                            Recommended
                        </option>

                        <option value="price_low" <?php echo $sort === 'price_low' ? 'selected' : ''; ?>>
                            Price: Low to High
                        </option>

                        <option value="price_high" <?php echo $sort === 'price_high' ? 'selected' : ''; ?>>
                            Price: High to Low
                        </option>

                        <option value="rating" <?php echo $sort === 'rating' ? 'selected' : ''; ?>>
                            Highest Rated
                        </option>

                    </select>

                </form>

            </div>

        </div>


        <!-- ROOM GRID -->
        <section class="rooms-grid" aria-label="Available hotel rooms">

            <?php if ($result && $totalRooms > 0): ?>

                <?php while ($room = $result->fetch_assoc()): ?>

                    <?php

                    $roomId = (int)$room['id'];

                    $roomName = roomEscape($room['name']);

                    $roomImage = getRoomImage($room['image'] ?? '');

                    $roomPrice = number_format((float)$room['price'], 2);

                    $roomRating = is_numeric($room['rating'])
                        ? number_format((float)$room['rating'], 1)
                        : 'N/A';

                    $isBooked = (bool)$room['is_booked'];

                    ?>

                    <article class="room-card">

                        <!-- IMAGE -->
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
                                <span>★</span>
                                <?php echo roomEscape($roomRating); ?>
                            </div>


                            <?php if ($isBooked): ?>

                                <div class="room-booked-overlay">
                                    CURRENTLY OCCUPIED
                                </div>

                            <?php endif; ?>

                        </div>


                        <!-- ROOM DETAILS -->
                        <div class="room-details">

                            <div class="room-title-row">

                                <h2 class="room-name">
                                    <?php echo $roomName; ?>
                                </h2>

                            </div>


                            <div class="room-location">

                                <svg viewBox="0 0 24 24" fill="none"
                                     stroke="currentColor" stroke-width="1.8"
                                     stroke-linecap="round" stroke-linejoin="round"
                                     aria-hidden="true">
                                    <path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/>
                                    <circle cx="12" cy="10" r="2.5"/>
                                </svg>

                                <?php
                                echo !empty($room['location'])
                                    ? roomEscape($room['location'])
                                    : 'Ahmedabad, India';
                                ?>

                            </div>


                            <div class="room-amenities">

                                <span class="room-amenity">WiFi</span>
                                <span class="room-amenity">Air Conditioning</span>
                                <span class="room-amenity">Comfort Stay</span>

                            </div>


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


                                <?php if ($isBooked): ?>

                                    <span class="room-book-btn booked">
                                        Currently Occupied
                                    </span>

                                <?php elseif (isset($_SESSION['user_email'])): ?>

                                    <a
                                        href="/hotel-booking/booking.php?room_id=<?php echo $roomId; ?>"
                                        class="room-book-btn"
                                    >

                                        Book This Room

                                        <svg viewBox="0 0 24 24" fill="none"
                                             stroke="currentColor" stroke-width="2"
                                             stroke-linecap="round" stroke-linejoin="round"
                                             aria-hidden="true">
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

                                        <svg viewBox="0 0 24 24" fill="none"
                                             stroke="currentColor" stroke-width="2"
                                             stroke-linecap="round" stroke-linejoin="round"
                                             aria-hidden="true">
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

                    <h3>No Rooms Found</h3>

                    <p>
                        There are currently no rooms to display.
                        Please check again later.
                    </p>

                </div>

            <?php endif; ?>

        </section>

    </div>

</main>


<?php include("includes/footer.php"); ?>
