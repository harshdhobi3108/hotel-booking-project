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

/*
|--------------------------------------------------------------------------
| HOTEL EXPERIENCE SLIDESHOW
|--------------------------------------------------------------------------
| Replace these image paths with your own hotel photographs.
*/

$experienceImages = [
    [
        'src' => '/hotel-booking/assets/images/hotel.jpg',
        'alt' => 'HotelLux hotel interior'
    ],
    [
        'src' => '/hotel-booking/assets/images/experience-2.jpg',
        'alt' => 'Elegant hotel accommodation'
    ],
    [
        'src' => '/hotel-booking/assets/images/experience-3.jpg',
        'alt' => 'Comfortable hotel room'
    ],
    [
        'src' => '/hotel-booking/assets/images/experience-4.jpg',
        'alt' => 'Hotel hospitality experience'
    ],
    [
        'src' => '/hotel-booking/assets/images/experience-5.jpg',
        'alt' => 'HotelLux guest experience'
    ],
    [
        'src' => '/hotel-booking/assets/images/experience-6.jpg',
        'alt' => 'Hotel interior and ambience'
    ]
];

?>

<style>
/* =========================================================
   HOTEL LUX HOMEPAGE
   All styles are scoped to prevent header/navbar conflicts.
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

.home-page .home-container {
    width: min(1200px, calc(100% - 64px));
    margin: 0 auto;
}

.home-page .home-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 11px;
    color: var(--hl-purple);
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 2.5px;
    text-transform: uppercase;
}

.home-page .home-eyebrow::before {
    content: "";
    width: 27px;
    height: 1px;
    background: currentColor;
}

.home-page .home-section-title {
    margin: 17px 0 13px;
    color: var(--hl-ink);
    font-family: 'Playfair Display', Georgia, serif;
    font-size: clamp(34px, 4vw, 49px);
    font-weight: 500;
    line-height: 1.17;
    letter-spacing: -1.1px;
}

.home-page .home-section-description {
    color: var(--hl-text);
    font-size: 13px;
    line-height: 1.95;
}

/* =========================================================
   HERO
========================================================= */

.home-page .hl-hero {
    position: relative;
    min-height: 690px;
    height: 82vh;
    max-height: 830px;
    display: flex;
    align-items: center;
    overflow: hidden;
    background: #17243a;
}

.home-page .hl-hero-image {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
    object-position: center 53%;
}

.home-page .hl-hero::after {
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

.home-page .hl-hero-content {
    position: relative;
    z-index: 2;
    width: min(1200px, calc(100% - 64px));
    margin: 0 auto;
    padding: 100px 0;
}

.home-page .hl-hero-copy {
    max-width: 690px;
    animation: hlContentReveal .9s ease both;
}

.home-page .hl-hero .home-eyebrow {
    color: #d8c8ed;
}

.home-page .hl-hero h1 {
    max-width: 720px;
    margin: 27px 0 22px;
    color: #fff;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: clamp(48px, 6.5vw, 79px);
    font-weight: 500;
    line-height: 1.09;
    letter-spacing: -2px;
}

.home-page .hl-hero h1 span {
    display: block;
    color: #d8c8ed;
    font-style: italic;
}

.home-page .hl-hero-description {
    max-width: 510px;
    margin: 0;
    color: rgba(255,255,255,.78);
    font-size: 14px;
    line-height: 2;
}

.home-page .hl-hero-actions {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 13px;
    margin-top: 35px;
}

.home-page .hl-btn {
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

.home-page .hl-btn-primary {
    background: var(--hl-purple);
    border-color: var(--hl-purple);
    color: #fff;
}

.home-page .hl-btn-primary:hover {
    background: var(--hl-purple-dark);
    border-color: var(--hl-purple-dark);
    color: #fff;
    transform: translateY(-2px);
}

.home-page .hl-btn-outline {
    background: rgba(255,255,255,.04);
    border-color: rgba(255,255,255,.55);
    color: #fff;
}

.home-page .hl-btn-outline:hover {
    background: #fff;
    border-color: #fff;
    color: var(--hl-ink);
}

.home-page .hl-hero-bottom {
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

.home-page .hl-hero-bottom::before {
    content: "";
    width: 36px;
    height: 1px;
    background: var(--hl-gold);
}

@keyframes hlContentReveal {
    from { transform: translateY(20px); opacity: 0; }
    to { transform: translateY(0); opacity: 1; }
}

/* =========================================================
   BRAND HIGHLIGHTS
========================================================= */

.home-page .hl-highlights {
    background: #fff;
    border-bottom: 1px solid var(--hl-border);
}

.home-page .hl-highlights-inner {
    width: min(1160px, calc(100% - 64px));
    margin: 0 auto;
    display: grid;
    grid-template-columns: repeat(3, 1fr);
}

.home-page .hl-highlight {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 15px;
    padding: 29px 18px;
}

.home-page .hl-highlight + .hl-highlight {
    border-left: 1px solid var(--hl-border);
}

.home-page .hl-highlight-icon {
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

.home-page .hl-highlight strong {
    display: block;
    margin-bottom: 5px;
    color: var(--hl-ink);
    font-size: 12px;
    font-weight: 700;
}

.home-page .hl-highlight span {
    display: block;
    color: var(--hl-muted);
    font-size: 10px;
}

/* =========================================================
   FEATURED ROOMS
========================================================= */

.home-page .hl-rooms-section {
    padding: 105px 0 110px;
    background: var(--hl-cream);
}

.home-page .hl-section-header {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 25px;
    margin-bottom: 39px;
}

.home-page .hl-section-header-content {
    max-width: 620px;
}

.home-page .hl-section-header .home-section-description {
    max-width: 510px;
    margin: 0;
}

.home-page .hl-view-all {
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

.home-page .hl-view-all:hover {
    gap: 15px;
    color: var(--hl-purple-dark);
}

.home-page .hl-room-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 25px;
}

.home-page .hl-room-card {
    min-width: 0;
    overflow: hidden;
    background: #fff;
    border: 1px solid var(--hl-border);
    transition: transform .3s ease, box-shadow .3s ease;
}

.home-page .hl-room-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 16px 40px rgba(25,38,58,.09);
}

.home-page .hl-room-image-wrap {
    position: relative;
    height: 245px;
    overflow: hidden;
    background: #e8e5e0;
}

.home-page .hl-room-image {
    width: 100%;
    height: 100%;
    display: block;
    object-fit: cover;
    transition: transform .65s ease;
}

.home-page .hl-room-card:hover .hl-room-image {
    transform: scale(1.055);
}

.home-page .hl-room-tag {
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

.home-page .hl-room-rating {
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

.home-page .hl-room-rating i {
    font-size: 9px;
}

.home-page .hl-room-occupied {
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

.home-page .hl-room-body {
    padding: 23px 22px 20px;
}

.home-page .hl-room-name {
    margin: 0 0 9px;
    color: var(--hl-ink);
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 23px;
    font-weight: 600;
    line-height: 1.35;
}

.home-page .hl-room-location {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 20px;
    color: var(--hl-muted);
    font-size: 10px;
}

.home-page .hl-room-location i {
    color: var(--hl-purple);
}

.home-page .hl-room-divider {
    height: 1px;
    background: var(--hl-border);
}

.home-page .hl-room-bottom {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 12px;
    padding-top: 19px;
}

.home-page .hl-room-price-label {
    display: block;
    margin-bottom: 5px;
    color: var(--hl-muted);
    font-size: 9px;
    letter-spacing: .6px;
    text-transform: uppercase;
}

.home-page .hl-room-price {
    color: var(--hl-ink);
    font-size: 22px;
    font-weight: 700;
    letter-spacing: -.7px;
}

.home-page .hl-room-price small {
    color: var(--hl-muted);
    font-size: 10px;
    font-weight: 400;
    letter-spacing: 0;
}

.home-page .hl-room-book {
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

.home-page .hl-room-book:hover {
    background: var(--hl-purple);
    color: #fff;
}

.home-page .hl-room-book.disabled {
    background: #ececf0;
    color: #858b96;
    pointer-events: none;
}

/* =========================================================
   EMPTY STATE
========================================================= */

.home-page .hl-empty {
    grid-column: 1 / -1;
    padding: 70px 25px;
    background: #fff;
    border: 1px dashed #dedbe3;
    text-align: center;
}

.home-page .hl-empty-icon {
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

.home-page .hl-empty h3 {
    margin: 0 0 9px;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 24px;
    font-weight: 600;
}

.home-page .hl-empty p {
    margin: 0;
    color: var(--hl-muted);
    font-size: 12px;
    line-height: 1.8;
}

/* =========================================================
   HOTEL EXPERIENCE — PREMIUM SLIDESHOW
========================================================= */

.home-page .hl-experience {
    padding: 105px 0;
    background: #fff;
}

.home-page .hl-experience-grid {
    display: grid;
    grid-template-columns: 1.05fr .95fr;
    align-items: center;
    gap: 75px;
}

/* Slideshow frame */

.home-page .hl-experience-slider {
    position: relative;
    width: 100%;
    height: 510px;
    overflow: hidden;
    background: #e9e5df;
    isolation: isolate;
}

.home-page .hl-experience-slides {
    position: absolute;
    inset: 0;
}

.home-page .hl-experience-slide {
    position: absolute;
    inset: 0;
    opacity: 0;
    visibility: hidden;
    transform: translateX(35px) scale(1.025);
    transition:
        opacity 1s ease,
        transform 1.1s cubic-bezier(.22,.61,.36,1),
        visibility 1s ease;
}

.home-page .hl-experience-slide.active {
    opacity: 1;
    visibility: visible;
    transform: translateX(0) scale(1);
    z-index: 1;
}

.home-page .hl-experience-slide img {
    width: 100%;
    height: 100%;
    display: block;
    object-fit: cover;
    object-position: center;
}

/* Image overlay */

.home-page .hl-experience-slider::after {
    position: absolute;
    inset: 0;
    z-index: 2;
    content: "";
    pointer-events: none;
    background: linear-gradient(
        0deg,
        rgba(15, 24, 38, .55) 0%,
        rgba(15, 24, 38, .10) 35%,
        transparent 65%
    );
}

/* Slide caption */

.home-page .hl-slider-caption {
    position: absolute;
    left: 29px;
    right: 29px;
    bottom: 30px;
    z-index: 3;
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 15px;
    pointer-events: none;
}

.home-page .hl-slider-caption-text {
    color: #fff;
}

.home-page .hl-slider-caption-text span {
    display: block;
    margin-bottom: 8px;
    color: #e3d5f1;
    font-size: 9px;
    font-weight: 700;
    letter-spacing: 2px;
    text-transform: uppercase;
}

.home-page .hl-slider-caption-text strong {
    display: block;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 25px;
    font-weight: 500;
    line-height: 1.2;
}

/* Slide counter */

.home-page .hl-slider-counter {
    flex-shrink: 0;
    color: rgba(255,255,255,.9);
    font-size: 11px;
    font-weight: 600;
    letter-spacing: 2px;
}

.home-page .hl-slider-counter span {
    color: rgba(255,255,255,.55);
}

/* Progress indicators */

.home-page .hl-slider-indicators {
    position: absolute;
    left: 29px;
    bottom: 17px;
    z-index: 4;
    display: flex;
    gap: 7px;
}

.home-page .hl-slider-indicator {
    width: 23px;
    height: 3px;
    padding: 0;
    border: 0;
    background: rgba(255,255,255,.45);
    cursor: pointer;
    transition: width .3s ease, background .3s ease;
}

.home-page .hl-slider-indicator.active {
    width: 38px;
    background: #fff;
}

/* Text content */

.home-page .hl-experience-copy {
    max-width: 510px;
}

.home-page .hl-experience-copy .home-section-title {
    margin-bottom: 17px;
}

.home-page .hl-experience-copy > p {
    margin: 0 0 29px;
    color: var(--hl-text);
    font-size: 13px;
    line-height: 2;
}

.home-page .hl-experience-list {
    display: grid;
    gap: 20px;
    margin-bottom: 30px;
}

.home-page .hl-experience-item {
    display: flex;
    align-items: flex-start;
    gap: 14px;
}

.home-page .hl-experience-item-icon {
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

.home-page .hl-experience-item strong {
    display: block;
    margin: 1px 0 6px;
    color: var(--hl-ink);
    font-size: 12px;
    font-weight: 700;
}

.home-page .hl-experience-item span {
    display: block;
    color: var(--hl-muted);
    font-size: 11px;
    line-height: 1.8;
}

.home-page .hl-dark-link {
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

.home-page .hl-dark-link:hover {
    background: var(--hl-purple);
    color: #fff;
}

/* =========================================================
   ABOUT STRIP
========================================================= */

.home-page .hl-story {
    padding: 95px 0;
    background: var(--hl-cream);
    text-align: center;
}

.home-page .hl-story-content {
    max-width: 760px;
    margin: 0 auto;
}

.home-page .hl-story h2 {
    margin: 20px 0;
    color: var(--hl-ink);
    font-family: 'Playfair Display', Georgia, serif;
    font-size: clamp(32px, 4.5vw, 49px);
    font-weight: 500;
    line-height: 1.25;
}

.home-page .hl-story h2 span {
    color: var(--hl-purple);
    font-style: italic;
}

.home-page .hl-story p {
    max-width: 640px;
    margin: 0 auto;
    color: var(--hl-text);
    font-size: 13px;
    line-height: 2;
}

.home-page .hl-story-link {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    margin-top: 27px;
    color: var(--hl-purple);
    font-size: 11px;
    font-weight: 700;
}

.home-page .hl-story-link:hover {
    color: var(--hl-purple-dark);
}

/* =========================================================
   FINAL CTA
========================================================= */

.home-page .hl-cta {
    position: relative;
    padding: 90px 24px;
    overflow: hidden;
    background: var(--hl-ink);
    text-align: center;
}

.home-page .hl-cta::before,
.home-page .hl-cta::after {
    position: absolute;
    width: 340px;
    height: 340px;
    border: 1px solid rgba(255,255,255,.07);
    border-radius: 50%;
    content: "";
}

.home-page .hl-cta::before {
    top: -230px;
    left: -130px;
}

.home-page .hl-cta::after {
    right: -150px;
    bottom: -250px;
}

.home-page .hl-cta-inner {
    position: relative;
    z-index: 1;
    max-width: 700px;
    margin: auto;
}

.home-page .hl-cta .home-eyebrow {
    color: #d5c4eb;
}

.home-page .hl-cta h2 {
    margin: 21px 0 14px;
    color: #fff;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: clamp(34px, 4.5vw, 51px);
    font-weight: 500;
    line-height: 1.2;
}

.home-page .hl-cta p {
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

    .home-page .hl-room-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .home-page .hl-experience-grid {
        gap: 40px;
    }

    .home-page .hl-experience-slider {
        height: 460px;
    }

    .home-page .hl-hero {
        min-height: 640px;
    }
}

@media (max-width: 700px) {

    .home-page .home-container,
    .home-page .hl-hero-content,
    .home-page .hl-highlights-inner {
        width: calc(100% - 38px);
    }

    .home-page .hl-hero {
        min-height: 600px;
        height: auto;
        max-height: none;
    }

    .home-page .hl-hero-image {
        object-position: 60% center;
    }

    .home-page .hl-hero::after {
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

    .home-page .hl-hero-content {
        padding: 85px 0;
    }

    .home-page .hl-hero h1 {
        font-size: clamp(45px, 11vw, 60px);
        letter-spacing: -1.5px;
    }

    .home-page .hl-hero-description {
        font-size: 13px;
    }

    .home-page .hl-hero-bottom {
        display: none;
    }

    .home-page .hl-highlights-inner {
        grid-template-columns: 1fr;
        padding: 12px 0;
    }

    .home-page .hl-highlight {
        justify-content: flex-start;
        padding: 16px 5px;
    }

    .home-page .hl-highlight + .hl-highlight {
        border-left: 0;
        border-top: 1px solid var(--hl-border);
    }

    .home-page .hl-rooms-section,
    .home-page .hl-experience {
        padding: 72px 0;
    }

    .home-page .hl-section-header {
        align-items: flex-start;
        flex-direction: column;
        gap: 17px;
        margin-bottom: 28px;
    }

    .home-page .home-section-title {
        font-size: 36px;
    }

    .home-page .hl-room-grid {
        grid-template-columns: 1fr;
        gap: 20px;
    }

    .home-page .hl-room-image-wrap {
        height: 245px;
    }

    .home-page .hl-room-body {
        padding: 20px;
    }

    .home-page .hl-experience-grid {
        grid-template-columns: 1fr;
        gap: 35px;
    }

    .home-page .hl-experience-slider {
        height: 360px;
    }

    .home-page .hl-slider-caption {
        left: 20px;
        right: 20px;
        bottom: 29px;
    }

    .home-page .hl-slider-caption-text strong {
        font-size: 21px;
    }

    .home-page .hl-slider-indicators {
        left: 20px;
        bottom: 15px;
    }

    .home-page .hl-story {
        padding: 75px 20px;
    }

    .home-page .hl-cta {
        padding: 75px 20px;
    }
}

@media (max-width: 390px) {

    .home-page .hl-hero-actions {
        align-items: stretch;
        flex-direction: column;
    }

    .home-page .hl-btn {
        width: 100%;
    }

    .home-page .hl-room-body {
        padding: 17px;
    }

    .home-page .hl-room-name {
        font-size: 21px;
    }

    .home-page .hl-room-price {
        font-size: 19px;
    }

    .home-page .hl-room-book {
        padding: 0 10px;
        font-size: 9px;
    }

    .home-page .hl-experience-slider {
        height: 300px;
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

    <!-- HERO -->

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


    <!-- BRAND HIGHLIGHTS -->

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


    <!-- FEATURED ROOMS -->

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


    <!-- HOTEL EXPERIENCE WITH SLIDESHOW -->

    <section class="hl-experience">

        <div class="home-container">

            <div class="hl-experience-grid">

                <!-- IMAGE SLIDESHOW -->

                <div class="hl-experience-slider" id="hlExperienceSlider">

                    <div class="hl-experience-slides">

                        <?php foreach ($experienceImages as $index => $image): ?>

                            <div class="hl-experience-slide <?= $index === 0 ? 'active' : '' ?>">

                                <img
                                    src="<?= homeEscape($image['src']) ?>"
                                    alt="<?= homeEscape($image['alt']) ?>"
                                    loading="<?= $index === 0 ? 'eager' : 'lazy' ?>"
                                    onerror="this.style.display='none';"
                                >

                            </div>

                        <?php endforeach; ?>

                    </div>

                    <div class="hl-slider-caption">

                        <div class="hl-slider-caption-text">
                            <span>Experience HotelLux</span>
                            <strong>Comfort in Every Detail</strong>
                        </div>

                        <div class="hl-slider-counter">
                            <span id="hlSlideCurrent">01</span>
                            <span>/</span>
                            <span><?= str_pad(count($experienceImages), 2, '0', STR_PAD_LEFT) ?></span>
                        </div>

                    </div>

                    <div class="hl-slider-indicators">

                        <?php foreach ($experienceImages as $index => $image): ?>

                            <button
                                type="button"
                                class="hl-slider-indicator <?= $index === 0 ? 'active' : '' ?>"
                                data-slide="<?= $index ?>"
                                aria-label="Show slide <?= $index + 1 ?>"
                            ></button>

                        <?php endforeach; ?>

                    </div>

                </div>


                <!-- EXPERIENCE CONTENT -->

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


    <!-- BRAND STORY -->

    <section class="hl-story">

        <div class="home-container">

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

        </div>

    </section>


    <!-- FINAL CALL TO ACTION -->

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


<script>
/* =========================================================
   HOTEL LUX EXPERIENCE SLIDESHOW
   Automatic transition every 5 seconds.
========================================================= */

(function () {

    const slider = document.getElementById('hlExperienceSlider');

    if (!slider) {
        return;
    }

    const slides = Array.from(
        slider.querySelectorAll('.hl-experience-slide')
    );

    const indicators = Array.from(
        slider.querySelectorAll('.hl-slider-indicator')
    );

    const counter = document.getElementById('hlSlideCurrent');

    if (slides.length <= 1) {
        return;
    }

    let currentIndex = 0;
    let slideTimer = null;

    function showSlide(index) {

        currentIndex = index;

        slides.forEach((slide, i) => {
            slide.classList.toggle('active', i === index);
        });

        indicators.forEach((indicator, i) => {
            indicator.classList.toggle('active', i === index);
        });

        if (counter) {
            counter.textContent = String(index + 1).padStart(2, '0');
        }
    }

    function nextSlide() {

        const nextIndex = (currentIndex + 1) % slides.length;

        showSlide(nextIndex);
    }

    function startSlideshow() {

        stopSlideshow();

        slideTimer = setInterval(nextSlide, 5000);
    }

    function stopSlideshow() {

        if (slideTimer !== null) {
            clearInterval(slideTimer);
            slideTimer = null;
        }
    }

    indicators.forEach((indicator) => {

        indicator.addEventListener('click', function () {

            const index = Number(this.dataset.slide);

            if (Number.isInteger(index) && index >= 0 && index < slides.length) {
                showSlide(index);
                startSlideshow();
            }

        });

    });

    slider.addEventListener('mouseenter', stopSlideshow);
    slider.addEventListener('mouseleave', startSlideshow);

    document.addEventListener('visibilitychange', function () {

        if (document.hidden) {
            stopSlideshow();
        } else {
            startSlideshow();
        }

    });

    showSlide(0);
    startSlideshow();

})();
</script>


<script src="/hotel-booking/assets/js/script.js"></script>

<?php require_once __DIR__ . "/includes/footer.php"; ?>