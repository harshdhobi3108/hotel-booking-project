
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once("includes/config.php");
include("includes/header.php");

/*
|--------------------------------------------------------------------------
| FETCH FEATURED ROOMS
|--------------------------------------------------------------------------
| A room is marked occupied today when a confirmed reservation covers
| today's date. Check-out date is exclusive.
*/

$result = $conn->query("
    SELECT
        r.id,
        r.name,
        r.price,
        r.image,
        r.rating,
        r.location,
        EXISTS (
            SELECT 1
            FROM orders o
            WHERE o.room_id = r.id
              AND o.booking_status = 'confirmed'
              AND CURDATE() >= o.booking_date
              AND CURDATE() < o.check_out
        ) AS is_booked_today
    FROM rooms r
    ORDER BY r.id DESC
    LIMIT 8
");

function homeEscape($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

?>

<style>
/* =====================================================
   HOTEL LUX HOMEPAGE
===================================================== */

.home-page {
    --home-navy: #17212f;
    --home-dark: #111827;
    --home-purple: #7665d8;
    --home-purple-dark: #5f4ec2;
    --home-text: #202938;
    --home-muted: #7c8492;
    --home-border: #e9e9ed;
    --home-background: #f8f8fa;

    font-family: 'Inter', 'Segoe UI', sans-serif;
    color: var(--home-text);
    background: #fff;
}

.home-page * {
    box-sizing: border-box;
}

.home-page a {
    text-decoration: none;
}

/* =====================================================
   HERO SECTION
===================================================== */

.home-hero {
    min-height: 690px;
    height: 86vh;
    max-height: 850px;
    position: relative;
    display: flex;
    align-items: center;
    overflow: hidden;

    background:
        linear-gradient(
            90deg,
            rgba(12, 18, 29, .83) 0%,
            rgba(12, 18, 29, .62) 48%,
            rgba(12, 18, 29, .17) 100%
        ),
        url('/hotel-booking/assets/images/hotel.jpg')
        center center / cover no-repeat;
}

.hero-inner {
    width: min(1240px, 100%);
    margin: 0 auto;
    padding: 70px 35px;
    position: relative;
    z-index: 2;
}

.hero-content {
    max-width: 650px;
    color: #fff;
}

.hero-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    color: #e0dafa;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 2.5px;
    text-transform: uppercase;
    margin-bottom: 25px;
}

.hero-eyebrow::before {
    content: "";
    width: 28px;
    height: 1px;
    background: #b9aef7;
}

.hero-title {
    font-family: Georgia, 'Times New Roman', serif;
    font-size: clamp(43px, 5.5vw, 72px);
    font-weight: 500;
    line-height: 1.12;
    letter-spacing: -1.7px;
    margin-bottom: 23px;
    color: #fff;
}

.hero-title span {
    color: #d6ccff;
    font-style: italic;
}

.hero-description {
    max-width: 510px;
    color: rgba(255,255,255,.83);
    font-size: 15px;
    line-height: 1.9;
    margin-bottom: 32px;
}

.hero-buttons {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 13px;
}

.hero-btn {
    min-height: 49px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    padding: 0 23px;
    border-radius: 5px;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: .3px;
    transition: .25s ease;
}

.hero-btn-primary {
    background: var(--home-purple);
    color: #fff;
    border: 1px solid var(--home-purple);
}

.hero-btn-primary:hover {
    background: var(--home-purple-dark);
    border-color: var(--home-purple-dark);
    color: #fff;
    transform: translateY(-2px);
}

.hero-btn-secondary {
    border: 1px solid rgba(255,255,255,.65);
    color: #fff;
    background: rgba(255,255,255,.04);
}

.hero-btn-secondary:hover {
    background: #fff;
    color: var(--home-dark);
}

.hero-bottom-note {
    position: absolute;
    right: 45px;
    bottom: 35px;
    z-index: 2;
    color: rgba(255,255,255,.75);
    font-size: 11px;
    letter-spacing: 1.5px;
    text-transform: uppercase;
}

/* =====================================================
   TRUST STRIP
===================================================== */

.home-trust {
    background: #fff;
    border-bottom: 1px solid var(--home-border);
}

.trust-inner {
    width: min(1180px, 100%);
    margin: auto;
    padding: 27px 30px;
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 25px;
}

.trust-item {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 13px;
}

.trust-icon {
    width: 39px;
    height: 39px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
    background: #f1efff;
    color: var(--home-purple);
    font-size: 15px;
}

.trust-text strong {
    display: block;
    color: var(--home-dark);
    font-size: 12px;
    font-weight: 700;
    margin-bottom: 4px;
}

.trust-text span {
    display: block;
    color: var(--home-muted);
    font-size: 11px;
}

/* =====================================================
   COMMON SECTION
===================================================== */

.home-container {
    width: min(1200px, 100%);
    margin: auto;
    padding-left: 30px;
    padding-right: 30px;
}

.home-section {
    padding: 90px 0 100px;
    background: var(--home-background);
}

.section-heading {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 20px;
    margin-bottom: 37px;
}

.section-eyebrow {
    display: block;
    color: var(--home-purple);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 2px;
    text-transform: uppercase;
    margin-bottom: 12px;
}

.section-title {
    color: var(--home-dark);
    font-family: Georgia, 'Times New Roman', serif;
    font-size: clamp(30px, 4vw, 42px);
    font-weight: 500;
    letter-spacing: -.7px;
    margin-bottom: 10px;
}

.section-description {
    color: var(--home-muted);
    font-size: 13px;
    line-height: 1.8;
}

.view-all-link {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    color: var(--home-purple);
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
    transition: .2s ease;
}

.view-all-link:hover {
    color: var(--home-purple-dark);
    gap: 13px;
}

/* =====================================================
   ROOM GRID
===================================================== */

.home-rooms {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 25px;
}

.home-room-card {
    background: #fff;
    border: 1px solid #ededf0;
    border-radius: 9px;
    overflow: hidden;
    transition: transform .25s ease, box-shadow .25s ease;
}

.home-room-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 15px 35px rgba(20, 25, 40, .09);
}

.room-image-wrap {
    height: 225px;
    position: relative;
    overflow: hidden;
    background: #e9e9ee;
}

.room-image {
    width: 100%;
    height: 100%;
    display: block;
    object-fit: cover;
    transition: transform .55s ease;
}

.home-room-card:hover .room-image {
    transform: scale(1.045);
}

.room-tag {
    position: absolute;
    top: 15px;
    left: 15px;
    padding: 7px 11px;
    border-radius: 3px;
    background: rgba(255,255,255,.96);
    color: var(--home-dark);
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1px;
    text-transform: uppercase;
}

.room-occupied {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    background: rgba(15, 23, 42, .53);
    color: #fff;
    font-size: 13px;
    font-weight: 800;
    letter-spacing: 2px;
    text-transform: uppercase;
}

.room-card-content {
    padding: 20px;
}

.room-title-row {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 11px;
}

.room-name {
    color: var(--home-dark);
    font-family: Georgia, 'Times New Roman', serif;
    font-size: 21px;
    font-weight: 600;
    line-height: 1.35;
}

.room-rating {
    flex-shrink: 0;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 6px 8px;
    background: #fff8e9;
    color: #b47b18;
    border-radius: 4px;
    font-size: 11px;
    font-weight: 700;
}

.room-rating i {
    font-size: 10px;
}

.room-location {
    display: flex;
    align-items: center;
    gap: 7px;
    color: var(--home-muted);
    font-size: 11px;
    margin-bottom: 17px;
}

.room-location i {
    color: var(--home-purple);
}

.room-amenities {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    padding-bottom: 17px;
    border-bottom: 1px solid #eeeeF1;
}

.amenity {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    color: #737b89;
    font-size: 10px;
}

.amenity i {
    color: #8b7de0;
    font-size: 11px;
}

.room-card-bottom {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding-top: 17px;
}

.room-price-label {
    color: #969daa;
    font-size: 10px;
    margin-bottom: 5px;
}

.room-price {
    color: var(--home-dark);
    font-size: 21px;
    font-weight: 800;
    letter-spacing: -.5px;
}

.room-price small {
    color: var(--home-muted);
    font-size: 10px;
    font-weight: 500;
    letter-spacing: 0;
}

.room-book-btn {
    min-height: 39px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 0 14px;
    border-radius: 4px;
    background: var(--home-purple);
    color: #fff;
    font-size: 10px;
    font-weight: 700;
    transition: .2s ease;
    white-space: nowrap;
}

.room-book-btn:hover {
    background: var(--home-purple-dark);
    color: #fff;
}

.room-book-btn.disabled {
    background: #eceef2;
    color: #858c98;
    cursor: not-allowed;
    pointer-events: none;
}

/* =====================================================
   EMPTY STATE
===================================================== */

.empty-rooms {
    grid-column: 1 / -1;
    padding: 65px 20px;
    background: #fff;
    border: 1px dashed #dfe1e8;
    border-radius: 10px;
    text-align: center;
}

.empty-icon {
    width: 55px;
    height: 55px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 17px;
    border-radius: 50%;
    background: #f1efff;
    color: var(--home-purple);
    font-size: 20px;
}

.empty-rooms h3 {
    color: var(--home-dark);
    font-size: 17px;
    margin-bottom: 8px;
}

.empty-rooms p {
    color: var(--home-muted);
    font-size: 12px;
}

/* =====================================================
   EXPERIENCE SECTION
===================================================== */

.experience-section {
    padding: 85px 0;
    background: #fff;
}

.experience-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    align-items: center;
    gap: 65px;
}

.experience-image {
    position: relative;
    min-height: 390px;
    border-radius: 8px;
    overflow: hidden;
    background: #e8e8ed;
}

.experience-image img {
    width: 100%;
    height: 100%;
    min-height: 390px;
    position: absolute;
    inset: 0;
    object-fit: cover;
}

.experience-content .section-title {
    margin-bottom: 17px;
}

.experience-description {
    color: var(--home-muted);
    font-size: 13px;
    line-height: 1.9;
    margin-bottom: 24px;
}

.experience-points {
    display: grid;
    gap: 17px;
    margin-bottom: 28px;
}

.experience-point {
    display: flex;
    align-items: flex-start;
    gap: 12px;
}

.experience-point i {
    color: var(--home-purple);
    font-size: 14px;
    margin-top: 3px;
}

.experience-point strong {
    display: block;
    color: var(--home-dark);
    font-size: 12px;
    margin-bottom: 5px;
}

.experience-point span {
    display: block;
    color: var(--home-muted);
    font-size: 11px;
    line-height: 1.6;
}

.experience-link {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    min-height: 45px;
    padding: 0 19px;
    border-radius: 4px;
    background: var(--home-dark);
    color: #fff;
    font-size: 11px;
    font-weight: 700;
    transition: .2s ease;
}

.experience-link:hover {
    background: var(--home-purple);
    color: #fff;
}

/* =====================================================
   CALL TO ACTION
===================================================== */

.home-cta {
    padding: 70px 25px;
    background: var(--home-dark);
    text-align: center;
}

.home-cta-inner {
    max-width: 680px;
    margin: auto;
}

.home-cta .section-eyebrow {
    color: #c7bfff;
}

.home-cta h2 {
    color: #fff;
    font-family: Georgia, 'Times New Roman', serif;
    font-size: clamp(29px, 4vw, 40px);
    font-weight: 500;
    line-height: 1.25;
    margin-bottom: 14px;
}

.home-cta p {
    color: rgba(255,255,255,.68);
    font-size: 12px;
    line-height: 1.8;
    margin-bottom: 24px;
}

.home-cta .hero-btn {
    min-height: 45px;
}

/* =====================================================
   RESPONSIVE DESIGN
===================================================== */

@media (max-width: 1000px) {
    .home-rooms {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .experience-grid {
        gap: 35px;
    }

    .home-hero {
        min-height: 620px;
    }
}

@media (max-width: 700px) {
    .home-hero {
        height: auto;
        min-height: 590px;
        max-height: none;
        background-position: 60% center;
    }

    .hero-inner {
        padding: 80px 23px;
    }

    .hero-title {
        font-size: clamp(40px, 10vw, 55px);
    }

    .hero-description {
        font-size: 13px;
        max-width: 440px;
    }

    .hero-bottom-note {
        display: none;
    }

    .trust-inner {
        grid-template-columns: 1fr;
        gap: 20px;
        padding: 25px 20px;
    }

    .trust-item {
        justify-content: flex-start;
        max-width: 280px;
        width: 100%;
        margin: auto;
    }

    .home-container {
        padding-left: 19px;
        padding-right: 19px;
    }

    .home-section {
        padding: 65px 0 70px;
    }

    .section-heading {
        align-items: flex-start;
        flex-direction: column;
        margin-bottom: 27px;
    }

    .section-title {
        font-size: 33px;
    }

    .home-rooms {
        grid-template-columns: 1fr;
        gap: 20px;
    }

    .room-image-wrap {
        height: 235px;
    }

    .experience-section {
        padding: 65px 0;
    }

    .experience-grid {
        grid-template-columns: 1fr;
        gap: 30px;
    }

    .experience-image,
    .experience-image img {
        min-height: 280px;
    }

    .home-cta {
        padding: 60px 20px;
    }
}

@media (max-width: 400px) {
    .hero-buttons {
        align-items: stretch;
        flex-direction: column;
    }

    .hero-btn {
        width: 100%;
    }

    .room-card-content {
        padding: 16px;
    }

    .room-name {
        font-size: 19px;
    }

    .room-price {
        font-size: 19px;
    }

    .room-book-btn {
        padding: 0 10px;
        font-size: 9px;
    }
}
</style>

<div class="home-page">

    <!-- =================================================
         HERO
    ================================================== -->

    <section class="home-hero">

        <div class="hero-inner">

            <div class="hero-content">

                <div class="hero-eyebrow">
                    Welcome to HotelLux
                </div>

                <h1 class="hero-title">
                    Your Stay,<br>
                    <span>Elevated.</span>
                </h1>

                <p class="hero-description">
                    Discover a more refined way to stay. Enjoy thoughtfully
                    designed rooms, exceptional comfort and warm hospitality
                    in the heart of Ahmedabad.
                </p>

                <div class="hero-buttons">

                    <a href="rooms.php" class="hero-btn hero-btn-primary">
                        Explore Our Rooms
                        <i class="fa-solid fa-arrow-right"></i>
                    </a>

                    <a href="rooms.php" class="hero-btn hero-btn-secondary">
                        <i class="fa-regular fa-calendar-check"></i>
                        Book Your Stay
                    </a>

                </div>

            </div>

        </div>

        <div class="hero-bottom-note">
            Comfort · Elegance · Hospitality
        </div>

    </section>

    <!-- =================================================
         TRUST STRIP
    ================================================== -->

    <section class="home-trust">

        <div class="trust-inner">

            <div class="trust-item">

                <div class="trust-icon">
                    <i class="fa-solid fa-bed"></i>
                </div>

                <div class="trust-text">
                    <strong>Comfortable Stays</strong>
                    <span>Rooms designed around you</span>
                </div>

            </div>

            <div class="trust-item">

                <div class="trust-icon">
                    <i class="fa-solid fa-shield-halved"></i>
                </div>

                <div class="trust-text">
                    <strong>Secure Reservations</strong>
                    <span>A smooth booking experience</span>
                </div>

            </div>

            <div class="trust-item">

                <div class="trust-icon">
                    <i class="fa-solid fa-location-dot"></i>
                </div>

                <div class="trust-text">
                    <strong>Ahmedabad Location</strong>
                    <span>Stay connected to the city</span>
                </div>

            </div>

        </div>

    </section>

    <!-- =================================================
         FEATURED ROOMS
    ================================================== -->

    <section class="home-section" id="featured-rooms">

        <div class="home-container">

            <div class="section-heading">

                <div>
                    <span class="section-eyebrow">Discover your stay</span>

                    <h2 class="section-title">
                        Our Featured Rooms
                    </h2>

                    <p class="section-description">
                        Carefully selected spaces for comfort, relaxation and memorable stays.
                    </p>
                </div>

                <a href="rooms.php" class="view-all-link">
                    View All Rooms
                    <i class="fa-solid fa-arrow-right"></i>
                </a>

            </div>

            <div class="home-rooms">

                <?php if ($result && $result->num_rows > 0): ?>

                    <?php while ($room = $result->fetch_assoc()): ?>

                        <?php
                        $isBooked = (bool)$room['is_booked_today'];

                        $roomImage = trim((string)($room['image'] ?? ''));

                        if ($roomImage === '') {
                            $roomImage = 'assets/images/hotel.jpg';
                        }

                        $roomImage = '/hotel-booking/' . ltrim($roomImage, '/');

                        $roomName = $room['name'] ?? 'Hotel Room';

                        $roomLocation = !empty($room['location'])
                            ? $room['location']
                            : 'Ahmedabad, Gujarat';

                        $rating = is_numeric($room['rating'])
                            ? number_format((float)$room['rating'], 1)
                            : 'N/A';
                        ?>

                        <article class="home-room-card">

                            <div class="room-image-wrap">

                                <img
                                    src="<?= homeEscape($roomImage) ?>"
                                    alt="<?= homeEscape($roomName) ?>"
                                    class="room-image"
                                    loading="lazy"
                                    onerror="this.onerror=null;this.src='/hotel-booking/assets/images/hotel.jpg';"
                                >

                                <div class="room-tag">
                                    Featured Room
                                </div>

                                <?php if ($isBooked): ?>
                                    <div class="room-occupied">
                                        Occupied Today
                                    </div>
                                <?php endif; ?>

                            </div>

                            <div class="room-card-content">

                                <div class="room-title-row">

                                    <h3 class="room-name">
                                        <?= homeEscape($roomName) ?>
                                    </h3>

                                    <div class="room-rating">
                                        <i class="fa-solid fa-star"></i>
                                        <?= homeEscape($rating) ?>
                                    </div>

                                </div>

                                <div class="room-location">
                                    <i class="fa-solid fa-location-dot"></i>
                                    <?= homeEscape($roomLocation) ?>
                                </div>

                                <div class="room-amenities">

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

                                <div class="room-card-bottom">

                                    <div>
                                        <div class="room-price-label">
                                            Starting from
                                        </div>

                                        <div class="room-price">
                                            <?= homeEscape('₹' . number_format((float)$room['price'], 2)) ?>
                                            <small>/ night</small>
                                        </div>
                                    </div>

                                    <?php if ($isBooked): ?>

                                        <span class="room-book-btn disabled">
                                            <i class="fa-solid fa-lock"></i>
                                            Occupied
                                        </span>

                                    <?php elseif (isset($_SESSION['user_email'])): ?>

                                        <a
                                            href="booking.php?room_id=<?= (int)$room['id'] ?>"
                                            class="room-book-btn"
                                        >
                                            Book Now
                                            <i class="fa-solid fa-arrow-right"></i>
                                        </a>

                                    <?php else: ?>

                                        <a
                                            href="/hotel-booking/auth/login.php"
                                            class="room-book-btn"
                                        >
                                            Book Now
                                            <i class="fa-solid fa-arrow-right"></i>
                                        </a>

                                    <?php endif; ?>

                                </div>

                            </div>

                        </article>

                    <?php endwhile; ?>

                <?php else: ?>

                    <div class="empty-rooms">

                        <div class="empty-icon">
                            <i class="fa-solid fa-bed"></i>
                        </div>

                        <h3>Rooms Coming Soon</h3>

                        <p>
                            We are preparing our rooms for you. Please check back soon.
                        </p>

                    </div>

                <?php endif; ?>

            </div>

        </div>

    </section>

    <!-- =================================================
         HOTEL EXPERIENCE
    ================================================== -->

    <section class="experience-section">

        <div class="home-container">

            <div class="experience-grid">

                <div class="experience-image">

                    <img
                        src="/hotel-booking/assets/images/hotel.jpg"
                        alt="HotelLux hospitality and hotel experience"
                        loading="lazy"
                    >

                </div>

                <div class="experience-content">

                    <span class="section-eyebrow">
                        The HotelLux Experience
                    </span>

                    <h2 class="section-title">
                        More Than Just<br>A Place to Stay.
                    </h2>

                    <p class="experience-description">
                        At HotelLux, every detail is designed to make your
                        stay comfortable and convenient. From easy reservations
                        to thoughtfully prepared rooms, we focus on making
                        every visit feel special.
                    </p>

                    <div class="experience-points">

                        <div class="experience-point">
                            <i class="fa-solid fa-circle-check"></i>

                            <div>
                                <strong>Thoughtful Comfort</strong>
                                <span>
                                    Relax in rooms designed for a comfortable stay.
                                </span>
                            </div>
                        </div>

                        <div class="experience-point">
                            <i class="fa-solid fa-circle-check"></i>

                            <div>
                                <strong>Easy Online Booking</strong>
                                <span>
                                    Explore rooms and manage your reservation conveniently.
                                </span>
                            </div>
                        </div>

                        <div class="experience-point">
                            <i class="fa-solid fa-circle-check"></i>

                            <div>
                                <strong>Guest-Focused Hospitality</strong>
                                <span>
                                    A welcoming experience from reservation to checkout.
                                </span>
                            </div>
                        </div>

                    </div>

                    <a href="rooms.php" class="experience-link">
                        Discover Our Rooms
                        <i class="fa-solid fa-arrow-right"></i>
                    </a>

                </div>

            </div>

        </div>

    </section>

    <!-- =================================================
         FINAL CALL TO ACTION
    ================================================== -->

    <section class="home-cta">

        <div class="home-cta-inner">

            <span class="section-eyebrow">
                Your next stay starts here
            </span>

            <h2>
                Make Your Next Stay<br>Something Special.
            </h2>

            <p>
                Explore our rooms and find the right space for your next visit to Ahmedabad.
                Your HotelLux experience is just a reservation away.
            </p>

            <a href="rooms.php" class="hero-btn hero-btn-primary">
                Explore Available Rooms
                <i class="fa-solid fa-arrow-right"></i>
            </a>

        </div>

    </section>

</div>

<script src="/hotel-booking/assets/js/script.js"></script>

<?php include 'includes/footer.php'; ?>
