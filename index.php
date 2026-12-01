
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/includes/config.php";
require_once __DIR__ . "/includes/header.php";

/*
|--------------------------------------------------------------------------
| FEATURED ROOMS
|--------------------------------------------------------------------------
| A room is occupied today when a confirmed reservation covers today's
| date. Checkout date is exclusive.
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

if (!function_exists('homeEscape')) {
    function homeEscape($value) {
        return htmlspecialchars(
            (string)($value ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

/*
|--------------------------------------------------------------------------
| ROOM IMAGE PATH
|--------------------------------------------------------------------------
| Supports external URLs, root-relative paths and project-relative paths.
*/

if (!function_exists('homeRoomImage')) {
    function homeRoomImage($image) {

        $image = trim((string)($image ?? ''));

        if ($image === '') {
            return '/hotel-booking/assets/images/hotel.jpg';
        }

        if (preg_match('~^https?://~i', $image)) {
            return $image;
        }

        if (strpos($image, '/hotel-booking/') === 0) {
            return $image;
        }

        if (strpos($image, '/') === 0) {
            return '/hotel-booking' . $image;
        }

        return '/hotel-booking/' . ltrim($image, '/');
    }
}

?>

<style>
/* =========================================================
   HOTEL LUX — PREMIUM HOMEPAGE
========================================================= */

.home-page {
    --hl-ink: #19263a;
    --hl-ink-soft: #344157;
    --hl-purple: #7960a8;
    --hl-purple-dark: #624888;
    --hl-purple-light: #f3eff8;
    --hl-gold: #b89b68;
    --hl-text: #536071;
    --hl-muted: #9299a5;
    --hl-border: #e9e7e4;
    --hl-cream: #f8f7f4;
    --hl-white: #ffffff;

    color: var(--hl-ink);
    background: #fff;
    font-family: 'DM Sans', 'Segoe UI', sans-serif;
    overflow: hidden;
}

.home-page *,
.home-page *::before,
.home-page *::after {
    box-sizing: border-box;
}

.home-page a {
    text-decoration: none;
}

.home-page img {
    max-width: 100%;
}

.home-container {
    width: min(1200px, calc(100% - 64px));
    margin: 0 auto;
}

.home-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 11px;
    color: var(--hl-purple);
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 2.5px;
    text-transform: uppercase;
}

.home-eyebrow::before {
    content: "";
    width: 27px;
    height: 1px;
    background: currentColor;
}

.home-section-title {
    margin: 17px 0 13px;
    color: var(--hl-ink);
    font-family: 'Playfair Display', Georgia, serif;
    font-size: clamp(34px, 4vw, 49px);
    font-weight: 500;
    line-height: 1.17;
    letter-spacing: -1.1px;
}

.home-section-description {
    color: var(--hl-text);
    font-size: 13px;
    line-height: 1.95;
}

/* =========================================================
   HERO
========================================================= */

.hl-hero {
    position: relative;
    min-height: 690px;
    height: 82vh;
    max-height: 830px;
    display: flex;
    align-items: center;
    overflow: hidden;
    background: #17243a;
}

.hl-hero-image {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
    object-position: center 53%;
    animation: hlHeroReveal 1.2s ease both;
}

.hl-hero::after {
    position: absolute;
    inset: 0;
    content: "";
    background:
        linear-gradient(
            90deg,
            rgba(14, 23, 37, .91) 0%,
            rgba(14, 23, 37, .76) 40%,
            rgba(14, 23, 37, .38) 72%,
            rgba(14, 23, 37, .18) 100%
        ),
        linear-gradient(
            0deg,
            rgba(14, 23, 37, .40),
            transparent 55%
        );
}

.hl-hero-content {
    position: relative;
    z-index: 2;
    width: min(1200px, calc(100% - 64px));
    margin: 0 auto;
    padding: 100px 0;
}

.hl-hero-copy {
    max-width: 690px;
    animation: hlContentReveal .9s .1s ease both;
}

.hl-hero .home-eyebrow {
    color: #d8c8ed;
}

.hl-hero h1 {
    max-width: 720px;
    margin: 27px 0 22px;
    color: #fff;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: clamp(48px, 6.5vw, 79px);
    font-weight: 500;
    line-height: 1.09;
    letter-spacing: -2px;
}

.hl-hero h1 span {
    display: block;
    color: #d8c8ed;
    font-style: italic;
    font-weight: 500;
}

.hl-hero-description {
    max-width: 510px;
    margin: 0;
    color: rgba(255,255,255,.78);
    font-size: 14px;
    line-height: 2;
}

.hl-hero-actions {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 13px;
    margin-top: 35px;
}

.hl-btn {
    min-height: 50px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 11px;
    padding: 0 25px;
    border: 1px solid transparent;
    border-radius: 3px;
    font-family: 'DM Sans', sans-serif;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: .5px;
    transition: background .25s ease, color .25s ease,
                border-color .25s ease, transform .25s ease;
}

.hl-btn-primary {
    background: var(--hl-purple);
    border-color: var(--hl-purple);
    color: #fff;
}

.hl-btn-primary:hover {
    background: var(--hl-purple-dark);
    border-color: var(--hl-purple-dark);
    color: #fff;
    transform: translateY(-2px);
}

.hl-btn-outline {
    background: rgba(255,255,255,.04);
    border-color: rgba(255,255,255,.55);
    color: #fff;
}

.hl-btn-outline:hover {
    background: #fff;
    border-color: #fff;
    color: var(--hl-ink);
}

.hl-hero-bottom {
    position: absolute;
    right: 5%;
    bottom: 37px;
    z-index: 2;
    display: flex;
    align-items: center;
    gap: 13px;
    color: rgba(255,255,255,.75);
    font-size: 9px;
    font-weight: 600;
    letter-spacing: 2px;
    text-transform: uppercase;
}

.hl-hero-bottom::before {
    content: "";
    width: 36px;
    height: 1px;
    background: var(--hl-gold);
}

@keyframes hlHeroReveal {
    from { transform: scale(1.035); opacity: .7; }
    to { transform: scale(1); opacity: 1; }
}

@keyframes hlContentReveal {
    from { transform: translateY(20px); opacity: 0; }
    to { transform: translateY(0); opacity: 1; }
}

/* =========================================================
   BRAND HIGHLIGHTS
========================================================= */

.hl-highlights {
    background: #fff;
    border-bottom: 1px solid var(--hl-border);
}

.hl-highlights-inner {
    width: min(1160px, calc(100% - 64px));
    margin: 0 auto;
    display: grid;
    grid-template-columns: repeat(3, 1fr);
}

.hl-highlight {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 15px;
    padding: 29px 18px;
}

.hl-highlight + .hl-highlight {
    border-left: 1px solid var(--hl-border);
}

.hl-highlight-icon {
    width: 43px;
    height: 43px;
    display: grid;
    place-items: center;
    flex-shrink: 0;
    border: 1px solid #e7dfef;
    border-radius: 50%;
    color: var(--hl-purple);
    font-size: 15px;
}

.hl-highlight strong {
    display: block;
    margin-bottom: 5px;
    color: var(--hl-ink);
    font-size: 12px;
    font-weight: 700;
}

.hl-highlight span {
    display: block;
    color: var(--hl-muted);
    font-size: 10px;
}

/* =========================================================
   FEATURED ROOMS
========================================================= */

.hl-rooms-section {
    padding: 105px 0 110px;
    background: var(--hl-cream);
}

.hl-section-header {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 25px;
    margin-bottom: 39px;
}

.hl-section-header-content {
    max-width: 620px;
}

.hl-section-header .home-section-description {
    max-width: 510px;
    margin: 0;
}

.hl-view-all {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    flex-shrink: 0;
    padding-bottom: 7px;
    color: var(--hl-purple);
    font-size: 11px;
    font-weight: 700;
    transition: gap .2s ease, color .2s ease;
}

.hl-view-all:hover {
    gap: 15px;
    color: var(--hl-purple-dark);
}

.hl-room-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 25px;
}

.hl-room-card {
    min-width: 0;
    overflow: hidden;
    background: #fff;
    border: 1px solid var(--hl-border);
    transition: transform .3s ease, box-shadow .3s ease;
}

.hl-room-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 16px 40px rgba(25,38,58,.09);
}

.hl-room-image-wrap {
    position: relative;
    height: 245px;
    overflow: hidden;
    background: #e8e5e0;
}

.hl-room-image {
    width: 100%;
    height: 100%;
    display: block;
    object-fit: cover;
    transition: transform .65s ease;
}

.hl-room-card:hover .hl-room-image {
    transform: scale(1.055);
}

.hl-room-tag {
    position: absolute;
    top: 16px;
    left: 16px;
    padding: 8px 11px;
    background: rgba(255,255,255,.96);
    color: var(--hl-ink);
    font-size: 9px;
    font-weight: 700;
    letter-spacing: 1.2px;
    text-transform: uppercase;
}

.hl-room-rating {
    position: absolute;
    right: 15px;
    top: 15px;
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 8px 10px;
    background: rgba(255,255,255,.96);
    color: #9c7436;
    font-size: 10px;
    font-weight: 700;
}

.hl-room-rating i {
    font-size: 9px;
}

.hl-room-occupied {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    background: rgba(17,27,43,.65);
    color: #fff;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 2px;
    text-transform: uppercase;
}

.hl-room-body {
    padding: 23px 22px 20px;
}

.hl-room-name {
    margin: 0 0 9px;
    color: var(--hl-ink);
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 23px;
    font-weight: 600;
    line-height: 1.35;
}

.hl-room-location {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 20px;
    color: var(--hl-muted);
    font-size: 10px;
}

.hl-room-location i {
    color: var(--hl-purple);
}

.hl-room-divider {
    height: 1px;
    background: var(--hl-border);
}

.hl-room-bottom {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 12px;
    padding-top: 19px;
}

.hl-room-price-label {
    display: block;
    margin-bottom: 5px;
    color: var(--hl-muted);
    font-size: 9px;
    letter-spacing: .6px;
    text-transform: uppercase;
}

.hl-room-price {
    color: var(--hl-ink);
    font-size: 22px;
    font-weight: 700;
    letter-spacing: -.7px;
}

.hl-room-price small {
    color: var(--hl-muted);
    font-size: 10px;
    font-weight: 400;
    letter-spacing: 0;
}

.hl-room-book {
    min-height: 40px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    padding: 0 14px;
    background: var(--hl-ink);
    color: #fff;
    font-size: 10px;
    font-weight: 700;
    transition: background .2s ease;
    white-space: nowrap;
}

.hl-room-book:hover {
    background: var(--hl-purple);
    color: #fff;
}

.hl-room-book.disabled {
    background: #ececf0;
    color: #858b96;
    pointer-events: none;
}

/* =========================================================
   EMPTY STATE
========================================================= */

.hl-empty {
    grid-column: 1 / -1;
    padding: 70px 25px;
    background: #fff;
    border: 1px dashed #dedbe3;
    text-align: center;
}

.hl-empty-icon {
    width: 58px;
    height: 58px;
    display: grid;
    place-items: center;
    margin: 0 auto 19px;
    border-radius: 50%;
    background: var(--hl-purple-light);
    color: var(--hl-purple);
    font-size: 20px;
}

.hl-empty h3 {
    margin: 0 0 9px;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 24px;
    font-weight: 600;
}

.hl-empty p {
    margin: 0;
    color: var(--hl-muted);
    font-size: 12px;
    line-height: 1.8;
}

/* =========================================================
   HOTEL EXPERIENCE
========================================================= */

.hl-experience {
    padding: 110px 0;
    background: #fff;
}

.hl-experience-grid {
    display: grid;
    grid-template-columns: 1.05fr .95fr;
    align-items: center;
    gap: 85px;
}

.hl-experience-visual {
    position: relative;
    min-height: 470px;
    background: #e9e5df;
    overflow: hidden;
}

.hl-experience-visual img {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform .6s ease;
}

.hl-experience-visual:hover img {
    transform: scale(1.035);
}

.hl-experience-copy {
    max-width: 510px;
}

.hl-experience-copy .home-section-title {
    margin-bottom: 17px;
}

.hl-experience-copy > p {
    margin: 0 0 29px;
    color: var(--hl-text);
    font-size: 13px;
    line-height: 2;
}

.hl-experience-list {
    display: grid;
    gap: 20px;
    margin-bottom: 30px;
}

.hl-experience-item {
    display: flex;
    align-items: flex-start;
    gap: 14px;
}

.hl-experience-item-icon {
    width: 34px;
    height: 34px;
    display: grid;
    place-items: center;
    flex-shrink: 0;
    border: 1px solid #e7dfef;
    border-radius: 50%;
    color: var(--hl-purple);
    font-size: 12px;
}

.hl-experience-item strong {
    display: block;
    margin: 1px 0 6px;
    color: var(--hl-ink);
    font-size: 12px;
    font-weight: 700;
}

.hl-experience-item span {
    display: block;
    color: var(--hl-muted);
    font-size: 11px;
    line-height: 1.8;
}

.hl-dark-link {
    min-height: 46px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 11px;
    padding: 0 19px;
    background: var(--hl-ink);
    color: #fff;
    font-size: 10px;
    font-weight: 700;
    transition: background .2s ease;
}

.hl-dark-link:hover {
    background: var(--hl-purple);
    color: #fff;
}

/* =========================================================
   ABOUT STRIP
========================================================= */

.hl-story {
    padding: 95px 0;
    background: var(--hl-cream);
    text-align: center;
}

.hl-story-content {
    max-width: 760px;
    margin: 0 auto;
}

.hl-story h2 {
    margin: 20px 0;
    color: var(--hl-ink);
    font-family: 'Playfair Display', Georgia, serif;
    font-size: clamp(32px, 4.5vw, 49px);
    font-weight: 500;
    line-height: 1.25;
}

.hl-story h2 span {
    color: var(--hl-purple);
    font-style: italic;
}

.hl-story p {
    max-width: 640px;
    margin: 0 auto;
    color: var(--hl-text);
    font-size: 13px;
    line-height: 2;
}

.hl-story-link {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    margin-top: 27px;
    color: var(--hl-purple);
    font-size: 11px;
    font-weight: 700;
}

.hl-story-link:hover {
    color: var(--hl-purple-dark);
}

/* =========================================================
   FINAL CTA
========================================================= */

.hl-cta {
    position: relative;
    padding: 90px 24px;
    overflow: hidden;
    background: var(--hl-ink);
    text-align: center;
}

.hl-cta::before,
.hl-cta::after {
    position: absolute;
    width: 340px;
    height: 340px;
    border: 1px solid rgba(255,255,255,.07);
    border-radius: 50%;
    content: "";
}

.hl-cta::before {
    top: -230px;
    left: -130px;
}

.hl-cta::after {
    right: -150px;
    bottom: -250px;
}

.hl-cta-inner {
    position: relative;
    z-index: 1;
    max-width: 700px;
    margin: auto;
}

.hl-cta .home-eyebrow {
    color: #d5c4eb;
}

.hl-cta h2 {
    margin: 21px 0 14px;
    color: #fff;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: clamp(34px, 4.5vw, 51px);
    font-weight: 500;
    line-height: 1.2;
}

.hl-cta p {
    max-width: 540px;
    margin: 0 auto 27px;
    color: rgba(255,255,255,.69);
    font-size: 12px;
    line-height: 1.95;
}

/* =========================================================
   RESPONSIVE
========================================================= */

@media (max-width: 1000px) {
    .hl-room-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .hl-experience-grid {
        gap: 45px;
    }

    .hl-hero {
        min-height: 640px;
    }
}

@media (max-width: 700px) {

    .home-container,
    .hl-hero-content,
    .hl-highlights-inner {
        width: calc(100% - 38px);
    }

    .hl-hero {
        min-height: 600px;
        height: auto;
        max-height: none;
    }

    .hl-hero-image {
        object-position: 60% center;
    }

    .hl-hero::after {
        background:
            linear-gradient(
                90deg,
                rgba(14,23,37,.88),
                rgba(14,23,37,.58)
            ),
            linear-gradient(
                0deg,
                rgba(14,23,37,.38),
                transparent
            );
    }

    .hl-hero-content {
        padding: 85px 0;
    }

    .hl-hero h1 {
        font-size: clamp(45px, 11vw, 60px);
        letter-spacing: -1.5px;
    }

    .hl-hero-description {
        font-size: 13px;
    }

    .hl-hero-bottom {
        display: none;
    }

    .hl-highlights-inner {
        grid-template-columns: 1fr;
        padding: 12px 0;
    }

    .hl-highlight {
        justify-content: flex-start;
        padding: 16px 5px;
    }

    .hl-highlight + .hl-highlight {
        border-left: 0;
        border-top: 1px solid var(--hl-border);
    }

    .hl-rooms-section,
    .hl-experience {
        padding: 72px 0;
    }

    .hl-section-header {
        align-items: flex-start;
        flex-direction: column;
        gap: 17px;
        margin-bottom: 28px;
    }

    .home-section-title {
        font-size: 36px;
    }

    .hl-room-grid {
        grid-template-columns: 1fr;
        gap: 20px;
    }

    .hl-room-image-wrap {
        height: 245px;
    }

    .hl-room-body {
        padding: 20px;
    }

    .hl-experience-grid {
        grid-template-columns: 1fr;
        gap: 36px;
    }

    .hl-experience-visual {
        min-height: 310px;
    }

    .hl-story {
        padding: 75px 20px;
    }

    .hl-cta {
        padding: 75px 20px;
    }
}

@media (max-width: 390px) {
    .hl-hero-actions {
        align-items: stretch;
        flex-direction: column;
    }

    .hl-btn {
        width: 100%;
    }

    .hl-room-body {
        padding: 17px;
    }

    .hl-room-name {
        font-size: 21px;
    }

    .hl-room-price {
        font-size: 19px;
    }

    .hl-room-book {
        padding: 0 10px;
        font-size: 9px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .home-page *,
    .home-page *::before,
    .home-page *::after {
        animation-duration: .01ms !important;
        transition-duration: .01ms !important;
        scroll-behavior: auto !important;
    }
}
</style>


<main class="home-page">

    <!-- =====================================================
         HERO
    ====================================================== -->

    <section class="hl-hero">

        <img
            class="hl-hero-image"
            src="/hotel-booking/assets/images/hotel.jpg"
            alt=""
            fetchpriority="high"
            onerror="this.style.display='none';"
        >

        <div class="hl-hero-content">

            <div class="hl-hero-copy">

                <span class="home-eyebrow">
                    Welcome to HotelLux
                </span>

                <h1>
                    Discover a Stay
                    <span>Worth Remembering.</span>
                </h1>

                <p class="hl-hero-description">
                    Experience thoughtful hospitality, comfortable rooms
                    and a more refined way to stay in Ahmedabad.
                    Your next memorable stay begins at HotelLux.
                </p>

                <div class="hl-hero-actions">

                    <a href="/hotel-booking/rooms.php"
                       class="hl-btn hl-btn-primary">

                        Explore Our Rooms
                        <i class="fa-solid fa-arrow-right"></i>

                    </a>

                    <a href="/hotel-booking/about.php"
                       class="hl-btn hl-btn-outline">

                        Discover HotelLux
                        <i class="fa-solid fa-arrow-up-right-from-square"></i>

                    </a>

                </div>

            </div>

        </div>

        <div class="hl-hero-bottom">
            Comfort · Elegance · Hospitality
        </div>

    </section>


    <!-- =====================================================
         BRAND HIGHLIGHTS
    ====================================================== -->

    <section class="hl-highlights">

        <div class="hl-highlights-inner">

            <div class="hl-highlight">

                <div class="hl-highlight-icon">
                    <i class="fa-solid fa-bed"></i>
                </div>

                <div>
                    <strong>Thoughtful Comfort</strong>
                    <span>Rooms designed for your stay</span>
                </div>

            </div>


            <div class="hl-highlight">

                <div class="hl-highlight-icon">
                    <i class="fa-solid fa-shield-halved"></i>
                </div>

                <div>
                    <strong>Secure Reservations</strong>
                    <span>Convenient online booking</span>
                </div>

            </div>


            <div class="hl-highlight">

                <div class="hl-highlight-icon">
                    <i class="fa-solid fa-location-dot"></i>
                </div>

                <div>
                    <strong>Ahmedabad, Gujarat</strong>
                    <span>A convenient city destination</span>
                </div>

            </div>

        </div>

    </section>


    <!-- =====================================================
         FEATURED ROOMS
    ====================================================== -->

    <section class="hl-rooms-section" id="featured-rooms">

        <div class="home-container">

            <div class="hl-section-header">

                <div class="hl-section-header-content">

                    <span class="home-eyebrow">
                        Find Your Perfect Stay
                    </span>

                    <h2 class="home-section-title">
                        Rooms & Accommodations
                    </h2>

                    <p class="home-section-description">
                        Explore our available room options and find
                        the space that suits your next visit.
                    </p>

                </div>

                <a href="/hotel-booking/rooms.php" class="hl-view-all">
                    View All Rooms
                    <i class="fa-solid fa-arrow-right"></i>
                </a>

            </div>


            <div class="hl-room-grid">

                <?php if ($result && $result->num_rows > 0): ?>

                    <?php while ($room = $result->fetch_assoc()): ?>

                        <?php
                        $isBooked = (bool)$room['is_booked_today'];

                        $roomImage = homeRoomImage($room['image'] ?? '');

                        $roomName = $room['name'] ?? 'Hotel Room';

                        $roomLocation = !empty($room['location'])
                            ? $room['location']
                            : 'Ahmedabad, Gujarat';

                        $rating = (
                            isset($room['rating']) &&
                            is_numeric($room['rating'])
                        )
                            ? number_format((float)$room['rating'], 1)
                            : 'N/A';

                        $roomPrice = is_numeric($room['price'])
                            ? (float)$room['price']
                            : 0;
                        ?>

                        <article class="hl-room-card">

                            <div class="hl-room-image-wrap">

                                <img
                                    src="<?= homeEscape($roomImage) ?>"
                                    alt="<?= homeEscape($roomName) ?>"
                                    class="hl-room-image"
                                    loading="lazy"
                                    onerror="this.onerror=null;this.src='/hotel-booking/assets/images/hotel.jpg';"
                                >

                                <span class="hl-room-tag">
                                    HotelLux Collection
                                </span>

                                <?php if ($rating !== 'N/A'): ?>

                                    <span class="hl-room-rating">
                                        <i class="fa-solid fa-star"></i>
                                        <?= homeEscape($rating) ?>
                                    </span>

                                <?php endif; ?>

                                <?php if ($isBooked): ?>

                                    <div class="hl-room-occupied">
                                        Occupied Today
                                    </div>

                                <?php endif; ?>

                            </div>


                            <div class="hl-room-body">

                                <h3 class="hl-room-name">
                                    <?= homeEscape($roomName) ?>
                                </h3>

                                <div class="hl-room-location">

                                    <i class="fa-solid fa-location-dot"></i>

                                    <?= homeEscape($roomLocation) ?>

                                </div>

                                <div class="hl-room-divider"></div>

                                <div class="hl-room-bottom">

                                    <div>

                                        <span class="hl-room-price-label">
                                            Starting from
                                        </span>

                                        <div class="hl-room-price">

                                            ₹<?= number_format($roomPrice, 2) ?>

                                            <small>/ night</small>

                                        </div>

                                    </div>


                                    <?php if ($isBooked): ?>

                                        <span class="hl-room-book disabled">
                                            <i class="fa-solid fa-lock"></i>
                                            Occupied
                                        </span>

                                    <?php elseif (!empty($_SESSION['user_email'])): ?>

                                        <a
                                            href="/hotel-booking/booking.php?room_id=<?= (int)$room['id'] ?>"
                                            class="hl-room-book"
                                        >
                                            Book Now
                                            <i class="fa-solid fa-arrow-right"></i>
                                        </a>

                                    <?php else: ?>

                                        <a
                                            href="/hotel-booking/auth/login.php"
                                            class="hl-room-book"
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

                    <div class="hl-empty">

                        <div class="hl-empty-icon">
                            <i class="fa-solid fa-bed"></i>
                        </div>

                        <h3>Rooms Coming Soon</h3>

                        <p>
                            We are preparing our room collection.
                            Please visit us again soon.
                        </p>

                    </div>

                <?php endif; ?>

            </div>

        </div>

    </section>


    <!-- =====================================================
         HOTEL EXPERIENCE
    ====================================================== -->

    <section class="hl-experience">

        <div class="home-container">

            <div class="hl-experience-grid">

                <div class="hl-experience-visual">

                    <img
                        src="/hotel-booking/assets/images/hotel.jpg"
                        alt="HotelLux hotel interior"
                        loading="lazy"
                        onerror="this.style.display='none';"
                    >

                </div>


                <div class="hl-experience-copy">

                    <span class="home-eyebrow">
                        The HotelLux Experience
                    </span>

                    <h2 class="home-section-title">
                        A Better Stay
                        Begins With
                        <span style="color:var(--hl-purple);font-style:italic;">
                            Thoughtful Details.
                        </span>
                    </h2>

                    <p>
                        At HotelLux, we believe that a great stay is about
                        more than just a room. It is about comfort,
                        convenience and an experience that feels welcoming
                        from the very beginning.
                    </p>


                    <div class="hl-experience-list">

                        <div class="hl-experience-item">

                            <div class="hl-experience-item-icon">
                                <i class="fa-solid fa-heart"></i>
                            </div>

                            <div>
                                <strong>Thoughtful Comfort</strong>

                                <span>
                                    Discover room options designed
                                    with your comfort in mind.
                                </span>
                            </div>

                        </div>


                        <div class="hl-experience-item">

                            <div class="hl-experience-item-icon">
                                <i class="fa-solid fa-calendar-check"></i>
                            </div>

                            <div>
                                <strong>Convenient Reservations</strong>

                                <span>
                                    Explore rooms and complete your
                                    reservation through our online platform.
                                </span>
                            </div>

                        </div>


                        <div class="hl-experience-item">

                            <div class="hl-experience-item-icon">
                                <i class="fa-solid fa-user-check"></i>
                            </div>

                            <div>
                                <strong>Guest-Focused Experience</strong>

                                <span>
                                    Access your booking information
                                    and reservation details conveniently.
                                </span>
                            </div>

                        </div>

                    </div>


                    <a href="/hotel-booking/about.php" class="hl-dark-link">
                        Discover Our Story
                        <i class="fa-solid fa-arrow-right"></i>
                    </a>

                </div>

            </div>

        </div>

    </section>


    <!-- =====================================================
         BRAND STORY
    ====================================================== -->

    <section class="hl-story">

        <div class="hl-story-content">

            <span class="home-eyebrow">
                The HotelLux Philosophy
            </span>

            <h2>
                Hospitality Is About
                <span>How You Feel.</span>
            </h2>

            <p>
                A welcoming atmosphere, thoughtful details and a
                comfortable place to unwind — these are the elements
                that make a stay memorable. Discover the philosophy
                behind HotelLux and what makes our experience special.
            </p>

            <a href="/hotel-booking/about.php" class="hl-story-link">
                Learn More About Us
                <i class="fa-solid fa-arrow-right"></i>
            </a>

        </div>

    </section>


    <!-- =====================================================
         FINAL CALL TO ACTION
    ====================================================== -->

    <section class="hl-cta">

        <div class="hl-cta-inner">

            <span class="home-eyebrow">
                Your Next Stay Starts Here
            </span>

            <h2>
                Make Room for
                Something Special.
            </h2>

            <p>
                Discover our rooms, explore your options and
                plan your next visit to Ahmedabad with HotelLux.
            </p>

            <a href="/hotel-booking/rooms.php"
               class="hl-btn hl-btn-primary">

                Explore Available Rooms
                <i class="fa-solid fa-arrow-right"></i>

            </a>

        </div>

    </section>

</main>


<script src="/hotel-booking/assets/js/script.js"></script>

<?php require_once __DIR__ . "/includes/footer.php"; ?>
