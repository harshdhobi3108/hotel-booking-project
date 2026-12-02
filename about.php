
<?php
$pageTitle = "About Us | HotelLux";

require_once __DIR__ . "/includes/config.php";

/* =========================================
   GUEST RATINGS & WRITTEN REVIEWS
========================================= */

$guestRatings = [];
$totalRatings = 0;
$averageRating = 0;

try {

    $summaryQuery = "
        SELECT
            COUNT(*) AS total_ratings,
            AVG(rating) AS average_rating
        FROM orders
        WHERE rating BETWEEN 1 AND 5
        AND LOWER(COALESCE(booking_status, '')) <> 'cancelled'
    ";

    $summaryResult = $conn->query($summaryQuery);

    if ($summaryResult) {
        $summary = $summaryResult->fetch_assoc();

        $totalRatings = (int) ($summary['total_ratings'] ?? 0);
        $averageRating = round((float) ($summary['average_rating'] ?? 0), 1);
    }

    $ratingsQuery = "
        SELECT
            o.user_name,
            o.rating,
            o.review,
            o.review_date,
            o.created_at,
            r.name AS room_name
        FROM orders o
        LEFT JOIN rooms r ON o.room_id = r.id
        WHERE o.rating BETWEEN 1 AND 5
        AND o.review IS NOT NULL
        AND TRIM(o.review) <> ''
        AND LOWER(COALESCE(o.booking_status, '')) <> 'cancelled'
        ORDER BY
            COALESCE(o.review_date, o.created_at) DESC,
            o.id DESC
        LIMIT 12
    ";

    $ratingsResult = $conn->query($ratingsQuery);

    if ($ratingsResult) {
        while ($row = $ratingsResult->fetch_assoc()) {
            $guestRatings[] = $row;
        }
    }

} catch (Throwable $e) {
    error_log("HotelLux About Reviews Error: " . $e->getMessage());
}


/* =========================================
   GUEST NAME FORMATTING
========================================= */

function formatGuestDisplayName($name) {

    $name = trim((string) $name);

    if ($name === '') {
        return "HotelLux Guest";
    }

    $parts = preg_split('/\s+/', $name);
    $firstName = $parts[0];

    if (count($parts) > 1) {
        $lastInitial = strtoupper(substr($parts[count($parts) - 1], 0, 1));
        return $firstName . " " . $lastInitial . ".";
    }

    return $firstName;
}

require_once __DIR__ . "/includes/header.php";
?>

<style>

/* =========================================
   HOTEL LUX - ABOUT PAGE
========================================= */

:root {
    --about-navy: #17243a;
    --about-purple: #7653a6;
    --about-text: #536075;
    --about-muted: #8993a3;
    --about-border: #e9edf2;
    --about-bg: #faf9f7;
}

.about-page {
    color: var(--about-navy);
    font-family: 'DM Sans', sans-serif;
    overflow: hidden;
}

.about-page * {
    box-sizing: border-box;
}

.about-container {
    width: min(1180px, calc(100% - 48px));
    margin: auto;
}

.about-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    color: var(--about-purple);
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 2.5px;
    text-transform: uppercase;
}

.about-eyebrow::before {
    content: "";
    width: 27px;
    height: 1px;
    background: var(--about-purple);
}

.about-heading {
    margin: 18px 0;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: clamp(34px, 4.5vw, 53px);
    font-weight: 600;
    line-height: 1.18;
    letter-spacing: -1.3px;
}

.about-heading span {
    color: var(--about-purple);
}

.about-description {
    max-width: 590px;
    color: var(--about-text);
    font-size: 14px;
    line-height: 1.95;
}


/* =========================================
   PREMIUM DISCOVER HOTEL LUX HERO
========================================= */

.about-hero {
    position: relative;
    min-height: 650px;
    display: flex;
    align-items: center;
    isolation: isolate;
    overflow: hidden;

    background-image:
        linear-gradient(
            90deg,
            rgba(12, 23, 40, .94) 0%,
            rgba(12, 23, 40, .84) 32%,
            rgba(12, 23, 40, .55) 62%,
            rgba(12, 23, 40, .20) 100%
        ),
        linear-gradient(
            0deg,
            rgba(12, 23, 40, .38),
            transparent 45%
        ),
        url('/hotel-booking/assets/images/hotel.jpg');

    background-position: center;
    background-size: cover;
    background-repeat: no-repeat;
}

/* Subtle cinematic lighting */

.about-hero::before {
    content: "";
    position: absolute;
    inset: 0;
    z-index: -1;
    pointer-events: none;

    background:
        radial-gradient(
            ellipse at 78% 35%,
            rgba(192, 165, 224, .14),
            transparent 45%
        );

}

/* Fine bottom border */

.about-hero::after {
    content: "";
    position: absolute;
    right: 0;
    bottom: 0;
    left: 0;
    height: 1px;
    background: rgba(255,255,255,.18);
}

.about-hero-content {
    position: relative;
    z-index: 2;
    width: min(1180px, calc(100% - 48px));
    margin: auto;
    padding: 105px 0 115px;
}

.about-hero-copy {
    max-width: 740px;
}

/* Premium eyebrow */

.about-hero-kicker {
    display: inline-flex;
    align-items: center;
    gap: 13px;
    margin-bottom: 27px;
    color: #dfcbed;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 3.2px;
    text-transform: uppercase;
}

.about-hero-kicker::before {
    content: "";
    width: 38px;
    height: 1px;
    background: #c5a9e1;
}

.about-hero-kicker::after {
    content: "";
    width: 5px;
    height: 5px;
    margin-left: -5px;
    border-radius: 50%;
    background: #c5a9e1;
}

/* Hero heading */

.about-hero h1 {
    max-width: 760px;
    margin: 0;
    color: #fff;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: clamp(48px, 6.5vw, 82px);
    font-weight: 500;
    line-height: 1.12;
    letter-spacing: -2px;
}

.about-hero h1 span {
    display: block;
    margin-top: 5px;
    color: #d9c4ef;
    font-style: italic;
    font-weight: 400;
}

/* Decorative separator */

.about-hero-divider {
    width: 66px;
    height: 2px;
    margin: 30px 0 23px;
    background: #b99bd7;
}

.about-hero-description {
    max-width: 515px;
    margin: 0;
    color: rgba(255,255,255,.79);
    font-size: 14px;
    font-weight: 400;
    line-height: 2;
    letter-spacing: .15px;
}

/* Hero buttons */

.about-hero-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 14px;
    margin-top: 35px;
}

.about-btn {
    min-height: 51px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 13px;
    padding: 0 26px;
    border: 1px solid transparent;
    border-radius: 3px;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: .8px;
    text-decoration: none;
    transition: background .25s ease, color .25s ease,
                border-color .25s ease, transform .25s ease;
}

.about-btn-primary {
    background: var(--about-purple);
    border-color: var(--about-purple);
    color: #fff;
}

.about-btn-primary:hover {
    background: #624184;
    border-color: #624184;
    color: #fff;
    transform: translateY(-2px);
}

.about-btn-arrow {
    font-size: 16px;
    font-weight: 400;
    transition: transform .25s ease;
}

.about-btn-primary:hover .about-btn-arrow {
    transform: translateX(4px);
}

.about-btn-outline {
    border-color: rgba(255,255,255,.45);
    background: rgba(255,255,255,.035);
    color: #fff;
    backdrop-filter: blur(5px);
}

.about-btn-outline:hover {
    border-color: #fff;
    background: #fff;
    color: var(--about-navy);
}

/* Hero bottom detail */

.about-hero-bottom {
    position: absolute;
    right: 0;
    bottom: 30px;
    left: 0;
    z-index: 2;
    width: min(1180px, calc(100% - 48px));
    margin: auto;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
}

.about-hero-bottom-label {
    color: rgba(255,255,255,.64);
    font-size: 9px;
    font-weight: 600;
    letter-spacing: 2.2px;
    text-transform: uppercase;
}

.about-hero-bottom-line {
    width: 80px;
    height: 1px;
    background: rgba(255,255,255,.38);
}


/* =========================================
   INTRODUCTION / OUR STORY
========================================= */

.about-intro {
    padding: 105px 0;
    background: #fff;
}

.about-intro-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    align-items: center;
    gap: 85px;
}

.about-intro-visual {
    position: relative;
    min-height: 490px;
    width: 100%;
}

.about-main-photo {
    position: absolute;
    inset: 0 45px 35px 0;
    overflow: hidden;
    border-radius: 5px;
    background: #f3f1ed;
    border: 1px solid #e9e5df;
    box-shadow: 0 15px 40px rgba(23,36,58,.09);
}

.about-main-photo img {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    display: block;
    object-fit: contain;
    object-position: center center;
    padding: 8px;
    background: #f3f1ed;
}

.about-photo-caption {
    position: absolute;
    right: 0;
    bottom: 0;
    width: 200px;
    padding: 25px;
    background: var(--about-navy);
    color: #fff;
    box-shadow: 0 12px 28px rgba(23,36,58,.16);
}

.about-photo-caption strong {
    display: block;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 27px;
    font-weight: 500;
}

.about-photo-caption span {
    display: block;
    margin-top: 7px;
    color: #c3cad5;
    font-size: 10px;
    line-height: 1.6;
    letter-spacing: 1px;
    text-transform: uppercase;
}

.about-intro-content .about-description {
    margin: 20px 0;
}

.about-signature {
    display: flex;
    align-items: center;
    gap: 13px;
    margin-top: 29px;
}

.about-signature-mark {
    width: 42px;
    height: 42px;
    display: grid;
    place-items: center;
    border: 1px solid #d8cbe7;
    border-radius: 50%;
    color: var(--about-purple);
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 23px;
}

.about-signature strong {
    display: block;
    font-size: 12px;
}

.about-signature span {
    display: block;
    margin-top: 4px;
    color: var(--about-muted);
    font-size: 11px;
}


/* =========================================
   VALUES
========================================= */

.about-values {
    padding: 100px 0;
    background: var(--about-bg);
}

.about-section-header {
    max-width: 660px;
    margin: 0 auto 53px;
    text-align: center;
}

.about-section-header .about-eyebrow {
    justify-content: center;
}

.about-section-header .about-description {
    margin: 0 auto;
}

.about-values-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
}

.about-value-card {
    min-height: 245px;
    padding: 35px 30px;
    border: 1px solid var(--about-border);
    background: #fff;
    transition: transform .25s ease, box-shadow .25s ease;
}

.about-value-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 15px 35px rgba(23,36,58,.07);
}

.about-value-number {
    color: #b7a2d0;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 32px;
}

.about-value-card h3 {
    margin: 22px 0 12px;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 23px;
    font-weight: 600;
}

.about-value-card p {
    margin: 0;
    color: var(--about-text);
    font-size: 13px;
    line-height: 1.85;
}


/* =========================================
   EXPERIENCE SECTION
========================================= */

.about-experience {
    padding: 105px 0;
    background: #fff;
}

.about-experience-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    align-items: center;
    gap: 80px;
}

.about-experience-content .about-description {
    margin-bottom: 30px;
}

.about-feature-list {
    display: grid;
    gap: 19px;
}

.about-feature {
    display: flex;
    align-items: flex-start;
    gap: 15px;
}

.about-feature-icon {
    width: 37px;
    height: 37px;
    flex-shrink: 0;
    display: grid;
    place-items: center;
    border: 1px solid #e8dff1;
    border-radius: 50%;
    color: var(--about-purple);
    font-size: 16px;
}

.about-feature h4 {
    margin: 1px 0 5px;
    font-size: 13px;
    font-weight: 700;
}

.about-feature p {
    margin: 0;
    color: var(--about-muted);
    font-size: 12px;
    line-height: 1.7;
}


/* =========================================
   GUEST RATINGS CAROUSEL
========================================= */

.about-ratings-panel {
    position: relative;
    min-height: 440px;
    display: flex;
    flex-direction: column;
    justify-content: center;
    padding: 38px;
    overflow: hidden;
    background: #f7f5f9;
    border: 1px solid #eee8f4;
}

.about-ratings-panel::before {
    content: "";
    position: absolute;
    top: -110px;
    right: -100px;
    width: 250px;
    height: 250px;
    border: 1px solid rgba(118,83,166,.12);
    border-radius: 50%;
}

.about-ratings-panel::after {
    content: "";
    position: absolute;
    bottom: -150px;
    left: -100px;
    width: 270px;
    height: 270px;
    border: 1px solid rgba(118,83,166,.10);
    border-radius: 50%;
}

.about-ratings-content {
    position: relative;
    z-index: 1;
}

.about-ratings-top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 15px;
    margin-bottom: 27px;
}

.about-ratings-label {
    color: var(--about-purple);
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 2px;
    text-transform: uppercase;
}

.about-ratings-summary {
    text-align: right;
}

.about-ratings-average {
    display: block;
    color: var(--about-navy);
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 42px;
    line-height: 1;
}

.about-ratings-total {
    display: block;
    margin-top: 7px;
    color: var(--about-muted);
    font-size: 10px;
}

.about-ratings-divider {
    width: 100%;
    height: 1px;
    margin-bottom: 28px;
    background: #e8e1ee;
}

.about-rating-stars {
    display: flex;
    gap: 4px;
    margin-bottom: 19px;
    color: #bd9654;
    font-size: 19px;
    letter-spacing: 2px;
}

.about-rating-card {
    display: none;
    animation: ratingFade .4s ease;
}

.about-rating-card.active {
    display: block;
}

@keyframes ratingFade {
    from {
        opacity: 0;
        transform: translateY(8px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.about-rating-statement {
    min-height: 100px;
    margin: 0 0 26px;
    color: #445168;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 20px;
    line-height: 1.7;
    overflow-wrap: break-word;
}

.about-rating-guest {
    display: flex;
    align-items: center;
    gap: 13px;
}

.about-rating-avatar {
    width: 43px;
    height: 43px;
    flex-shrink: 0;
    display: grid;
    place-items: center;
    border-radius: 50%;
    background: var(--about-navy);
    color: #fff;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 18px;
}

.about-rating-guest-info {
    flex: 1;
    min-width: 0;
}

.about-rating-guest-info strong {
    display: block;
    color: var(--about-navy);
    font-size: 12px;
    font-weight: 700;
}

.about-rating-guest-info span {
    display: block;
    margin-top: 5px;
    color: var(--about-muted);
    font-size: 10px;
}

.about-rating-date {
    display: block;
    margin-top: 5px;
    color: var(--about-muted);
    font-size: 10px;
}

.about-rating-guest-score {
    color: #bd9654;
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
}

.about-rating-controls {
    position: relative;
    z-index: 2;
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-top: 31px;
}

.about-rating-counter {
    color: var(--about-muted);
    font-size: 11px;
}

.about-rating-buttons {
    display: flex;
    gap: 9px;
}

.about-rating-button {
    width: 36px;
    height: 36px;
    display: grid;
    place-items: center;
    border: 1px solid #ded5e8;
    border-radius: 50%;
    background: #fff;
    color: var(--about-navy);
    cursor: pointer;
    font-size: 17px;
    transition: .2s ease;
}

.about-rating-button:hover {
    border-color: var(--about-purple);
    background: var(--about-purple);
    color: #fff;
}

.about-rating-empty {
    position: relative;
    z-index: 1;
    text-align: center;
}

.about-rating-empty-mark {
    width: 57px;
    height: 57px;
    display: grid;
    place-items: center;
    margin: 0 auto 19px;
    border: 1px solid #ded3e9;
    border-radius: 50%;
    color: var(--about-purple);
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 26px;
}

.about-rating-empty h3 {
    margin: 0 0 11px;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 25px;
    font-weight: 600;
}

.about-rating-empty p {
    max-width: 280px;
    margin: 0 auto;
    color: var(--about-muted);
    font-size: 12px;
    line-height: 1.8;
}


/* =========================================
   BRAND PROMISE
========================================= */

.about-promise {
    position: relative;
    padding: 95px 24px;
    overflow: hidden;
    background: var(--about-navy);
    text-align: center;
}

.about-promise::before,
.about-promise::after {
    position: absolute;
    width: 300px;
    height: 300px;
    border: 1px solid rgba(255,255,255,.07);
    border-radius: 50%;
    content: "";
}

.about-promise::before {
    top: -170px;
    left: -100px;
}

.about-promise::after {
    right: -100px;
    bottom: -190px;
}

.about-promise-content {
    position: relative;
    z-index: 1;
    max-width: 720px;
    margin: auto;
}

.about-promise .about-eyebrow {
    color: #d6c2ef;
}

.about-promise .about-eyebrow::before {
    background: #d6c2ef;
}

.about-promise h2 {
    margin: 22px 0;
    color: #fff;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: clamp(33px, 4.5vw, 50px);
    font-weight: 500;
    line-height: 1.25;
}

.about-promise h2 span {
    color: #d6c2ef;
    font-style: italic;
}

.about-promise p {
    color: #c1c9d5;
    font-size: 14px;
    line-height: 1.9;
}


/* =========================================
   CTA
========================================= */

.about-cta {
    padding: 85px 0;
    background: var(--about-bg);
}

.about-cta-inner {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 30px;
    padding: 43px 48px;
    border: 1px solid var(--about-border);
    background: #fff;
}

.about-cta h2 {
    margin: 0 0 10px;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 31px;
    font-weight: 600;
}

.about-cta p {
    margin: 0;
    color: var(--about-text);
    font-size: 13px;
    line-height: 1.8;
}


/* =========================================
   RESPONSIVE
========================================= */

@media (max-width: 900px) {

    .about-hero {
        min-height: 590px;
    }

    .about-hero h1 {
        font-size: clamp(48px, 7vw, 68px);
    }

    .about-intro-grid,
    .about-experience-grid {
        gap: 45px;
    }

    .about-values-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .about-intro-visual,
    .about-ratings-panel {
        min-height: 390px;
    }

    .about-ratings-panel {
        padding: 28px;
    }
}

@media (max-width: 650px) {

    .about-container {
        width: calc(100% - 36px);
    }

    /* Hero mobile */

    .about-hero {
        min-height: 570px;
        background-position: 58% center;
    }

    .about-hero-content {
        width: calc(100% - 40px);
        padding: 80px 0 95px;
    }

    .about-hero-kicker {
        margin-bottom: 23px;
        font-size: 9px;
        letter-spacing: 2.5px;
    }

    .about-hero h1 {
        font-size: clamp(43px, 11vw, 55px);
        line-height: 1.15;
        letter-spacing: -1.2px;
    }

    .about-hero-divider {
        margin: 24px 0 19px;
    }

    .about-hero-description {
        max-width: 440px;
        font-size: 13px;
        line-height: 1.85;
    }

    .about-hero-actions {
        gap: 11px;
        margin-top: 27px;
    }

    .about-btn {
        min-height: 47px;
        padding: 0 18px;
        font-size: 10px;
    }

    .about-hero-bottom {
        width: calc(100% - 40px);
        bottom: 20px;
    }

    .about-hero-bottom-label {
        font-size: 8px;
        letter-spacing: 1.5px;
    }

    .about-hero-bottom-line {
        width: 45px;
    }

    /* Remaining sections */

    .about-intro,
    .about-values,
    .about-experience {
        padding: 72px 0;
    }

    .about-intro-grid,
    .about-experience-grid {
        grid-template-columns: 1fr;
        gap: 42px;
    }

    .about-intro-visual {
        min-height: 360px;
    }

    .about-main-photo {
        inset: 0 30px 30px 0;
    }

    .about-photo-caption {
        width: 175px;
        padding: 20px;
    }

    .about-ratings-panel {
        min-height: 390px;
        padding: 27px 23px;
    }

    .about-rating-statement {
        min-height: 90px;
        font-size: 19px;
    }

    .about-rating-guest {
        gap: 10px;
    }

    .about-rating-guest-score {
        font-size: 11px;
    }

    .about-values-grid {
        grid-template-columns: 1fr;
        gap: 14px;
    }

    .about-value-card {
        min-height: auto;
        padding: 28px;
    }

    .about-section-header {
        margin-bottom: 35px;
    }

    .about-promise {
        padding: 75px 22px;
    }

    .about-cta {
        padding: 60px 0;
    }

    .about-cta-inner {
        align-items: flex-start;
        flex-direction: column;
        padding: 30px 24px;
    }

    .about-cta h2 {
        font-size: 27px;
    }
}

@media (max-width: 380px) {

    .about-hero h1 {
        font-size: 41px;
    }

    .about-hero-actions {
        align-items: stretch;
        flex-direction: column;
    }

    .about-hero-actions .about-btn {
        width: 100%;
    }
}

@media (prefers-reduced-motion: reduce) {

    .about-page *,
    .about-page *::before,
    .about-page *::after {
        transition-duration: .01ms !important;
        animation-duration: .01ms !important;
    }
}

</style>


<main class="about-page">

    <!-- PREMIUM DISCOVER HOTEL LUX HERO -->

    <section class="about-hero">

        <div class="about-hero-content">

            <div class="about-hero-copy">

                <span class="about-hero-kicker">
                    Discover HotelLux
                </span>

                <h1>
                    A Stay Beyond
                    <span>Expectations.</span>
                </h1>

                <div class="about-hero-divider"></div>

                <p class="about-hero-description">
                    Welcome to HotelLux, where thoughtful hospitality,
                    refined comfort and attention to detail come together
                    to create a more memorable stay.
                </p>

                <div class="about-hero-actions">

                    <a href="/hotel-booking/rooms.php"
                       class="about-btn about-btn-primary">

                        Explore Our Rooms

                        <span class="about-btn-arrow">→</span>

                    </a>

                    <a href="/hotel-booking/contact.php"
                       class="about-btn about-btn-outline">

                        Get In Touch

                    </a>

                </div>

            </div>

        </div>

        <div class="about-hero-bottom">

            <span class="about-hero-bottom-label">
                Comfort · Care · Hospitality
            </span>

            <span class="about-hero-bottom-line"></span>

        </div>

    </section>


    <!-- OUR STORY -->

    <section class="about-intro">

        <div class="about-container">

            <div class="about-intro-grid">

                <div class="about-intro-visual">

                    <div class="about-main-photo">

                        <img
                            src="/hotel-booking/assets/images/ourhotel_story.jpg"
                            alt="HotelLux hospitality and interior"
                            loading="lazy"
                            onerror="this.style.display='none';"
                        >

                    </div>

                    <div class="about-photo-caption">

                        <strong>HotelLux</strong>

                        <span>
                            Thoughtful hospitality, every stay
                        </span>

                    </div>

                </div>


                <div class="about-intro-content">

                    <span class="about-eyebrow">
                        Our Story
                    </span>

                    <h2 class="about-heading">
                        More Than A Stay.
                        <span>A Feeling.</span>
                    </h2>

                    <p class="about-description">
                        At HotelLux, we believe that a great hotel
                        experience is about more than just a beautiful
                        room. It is about feeling welcomed, comfortable
                        and cared for throughout your stay.
                    </p>

                    <p class="about-description">
                        Our approach brings together thoughtfully
                        presented spaces, a convenient booking experience
                        and a commitment to making every guest's visit
                        feel special.
                    </p>

                    <div class="about-signature">

                        <div class="about-signature-mark">H</div>

                        <div>
                            <strong>The HotelLux Experience</strong>
                            <span>Comfort · Care · Hospitality</span>
                        </div>

                    </div>

                </div>

            </div>

        </div>

    </section>


    <!-- OUR VALUES -->

    <section class="about-values">

        <div class="about-container">

            <div class="about-section-header">

                <span class="about-eyebrow">
                    What Defines Us
                </span>

                <h2 class="about-heading">
                    The Values Behind
                    <span>Every Stay</span>
                </h2>

                <p class="about-description">
                    The details matter. Our philosophy is built around
                    the things that make a stay comfortable, welcoming
                    and worth remembering.
                </p>

            </div>


            <div class="about-values-grid">

                <article class="about-value-card">

                    <span class="about-value-number">01</span>

                    <h3>Thoughtful Comfort</h3>

                    <p>
                        We believe a comfortable stay starts with
                        attention to the details that make guests
                        feel at ease.
                    </p>

                </article>


                <article class="about-value-card">

                    <span class="about-value-number">02</span>

                    <h3>Warm Hospitality</h3>

                    <p>
                        Every guest deserves a welcoming experience
                        built on care, respect and a personal touch.
                    </p>

                </article>


                <article class="about-value-card">

                    <span class="about-value-number">03</span>

                    <h3>Attention to Detail</h3>

                    <p>
                        From discovering a room to completing a
                        reservation, we value a smooth and thoughtful
                        guest journey.
                    </p>

                </article>

            </div>

        </div>

    </section>


    <!-- GUEST EXPERIENCE -->

    <section class="about-experience">

        <div class="about-container">

            <div class="about-experience-grid">

                <div class="about-experience-content">

                    <span class="about-eyebrow">
                        The Guest Experience
                    </span>

                    <h2 class="about-heading">
                        Designed Around
                        <span>Your Comfort.</span>
                    </h2>

                    <p class="about-description">
                        We want every part of your HotelLux journey
                        to feel straightforward and comfortable,
                        from exploring available rooms to managing
                        your reservation.
                    </p>


                    <div class="about-feature-list">

                        <div class="about-feature">

                            <div class="about-feature-icon">01</div>

                            <div>
                                <h4>Find Your Ideal Room</h4>

                                <p>
                                    Explore room options and choose
                                    the stay that suits your needs.
                                </p>
                            </div>

                        </div>


                        <div class="about-feature">

                            <div class="about-feature-icon">02</div>

                            <div>
                                <h4>Convenient Reservations</h4>

                                <p>
                                    A simple booking process designed
                                    to make planning your stay easier.
                                </p>
                            </div>

                        </div>


                        <div class="about-feature">

                            <div class="about-feature-icon">03</div>

                            <div>
                                <h4>Manage Your Stay</h4>

                                <p>
                                    Access your booking information
                                    and reservation details through
                                    your account.
                                </p>
                            </div>

                        </div>

                    </div>

                </div>


                <!-- ACTUAL GUEST REVIEWS -->

                <div class="about-ratings-panel">

                    <?php if (!empty($guestRatings)): ?>

                        <div class="about-ratings-content">

                            <div class="about-ratings-top">

                                <div>

                                    <span class="about-ratings-label">
                                        Guest Feedback
                                    </span>

                                    <h3 style="
                                        margin: 10px 0 0;
                                        font-family: 'Playfair Display', Georgia, serif;
                                        font-size: 25px;
                                        font-weight: 600;
                                    ">
                                        Rated by our guests
                                    </h3>

                                </div>


                                <div class="about-ratings-summary">

                                    <span class="about-ratings-average">
                                        <?= number_format($averageRating, 1) ?>
                                    </span>

                                    <span class="about-ratings-total">
                                        Out of 5 · <?= $totalRatings ?>
                                        <?= $totalRatings === 1 ? 'rating' : 'ratings' ?>
                                    </span>

                                </div>

                            </div>


                            <div class="about-ratings-divider"></div>


                            <div class="about-rating-carousel"
                                 id="aboutRatingCarousel">

                                <?php foreach ($guestRatings as $index => $guest): ?>

                                    <?php

                                        $guestName = formatGuestDisplayName(
                                            $guest['user_name']
                                        );

                                        $roomName = !empty($guest['room_name'])
                                            ? $guest['room_name']
                                            : 'HotelLux Room';

                                        $rating = (int) $guest['rating'];

                                        $guestInitial = strtoupper(
                                            substr($guestName, 0, 1)
                                        );

                                        $reviewText = trim(
                                            (string) $guest['review']
                                        );

                                        $reviewDate = !empty($guest['review_date'])
                                            ? $guest['review_date']
                                            : $guest['created_at'];

                                        $formattedDate = !empty($reviewDate)
                                            ? date('d M Y', strtotime($reviewDate))
                                            : '';

                                        $escapedReview = htmlspecialchars(
                                            $reviewText,
                                            ENT_QUOTES,
                                            'UTF-8'
                                        );

                                    ?>


                                    <article class="about-rating-card <?= $index === 0 ? 'active' : '' ?>">

                                        <div class="about-rating-stars"
                                             aria-label="<?= $rating ?> out of 5 stars">

                                            <?php for ($star = 1; $star <= 5; $star++): ?>

                                                <?= $star <= $rating ? '★' : '☆' ?>

                                            <?php endfor; ?>

                                        </div>


                                        <p class="about-rating-statement">
                                            “<?= nl2br($escapedReview) ?>”
                                        </p>


                                        <div class="about-rating-guest">

                                            <div class="about-rating-avatar">

                                                <?= htmlspecialchars(
                                                    $guestInitial,
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>

                                            </div>


                                            <div class="about-rating-guest-info">

                                                <strong>
                                                    <?= htmlspecialchars(
                                                        $guestName,
                                                        ENT_QUOTES,
                                                        'UTF-8'
                                                    ) ?>
                                                </strong>

                                                <span>
                                                    <?= htmlspecialchars(
                                                        $roomName,
                                                        ENT_QUOTES,
                                                        'UTF-8'
                                                    ) ?>
                                                </span>

                                                <?php if ($formattedDate): ?>

                                                    <span class="about-rating-date">
                                                        Reviewed on
                                                        <?= htmlspecialchars(
                                                            $formattedDate,
                                                            ENT_QUOTES,
                                                            'UTF-8'
                                                        ) ?>
                                                    </span>

                                                <?php endif; ?>

                                            </div>


                                            <div class="about-rating-guest-score">
                                                <?= $rating ?>/5
                                            </div>

                                        </div>

                                    </article>

                                <?php endforeach; ?>

                            </div>


                            <?php if (count($guestRatings) > 1): ?>

                                <div class="about-rating-controls">

                                    <span class="about-rating-counter"
                                          id="aboutRatingCounter">

                                        01 /
                                        <?= str_pad(
                                            count($guestRatings),
                                            2,
                                            '0',
                                            STR_PAD_LEFT
                                        ) ?>

                                    </span>


                                    <div class="about-rating-buttons">

                                        <button
                                            type="button"
                                            class="about-rating-button"
                                            id="aboutRatingPrev"
                                            aria-label="Previous guest review">

                                            &#8592;

                                        </button>


                                        <button
                                            type="button"
                                            class="about-rating-button"
                                            id="aboutRatingNext"
                                            aria-label="Next guest review">

                                            &#8594;

                                        </button>

                                    </div>

                                </div>

                            <?php endif; ?>

                        </div>


                    <?php else: ?>


                        <div class="about-rating-empty">

                            <div class="about-rating-empty-mark">
                                H
                            </div>

                            <span class="about-ratings-label">
                                Guest Feedback
                            </span>

                            <h3>
                                Your Experience Matters
                            </h3>

                            <p>
                                Written guest reviews will appear here
                                as visitors share their experience
                                with HotelLux.
                            </p>

                        </div>


                    <?php endif; ?>

                </div>

            </div>

        </div>

    </section>


    <!-- BRAND PROMISE -->

    <section class="about-promise">

        <div class="about-promise-content">

            <span class="about-eyebrow">
                Our Philosophy
            </span>

            <h2>
                Hospitality Is Not Just
                What We Do. It Is
                <span>How We Make You Feel.</span>
            </h2>

            <p>
                At HotelLux, we want every stay to leave you with
                something worth remembering: a sense of comfort,
                a warm welcome and an experience that feels right.
            </p>

        </div>

    </section>


    <!-- CALL TO ACTION -->

    <section class="about-cta">

        <div class="about-container">

            <div class="about-cta-inner">

                <div>

                    <h2>Your Next Stay Starts Here.</h2>

                    <p>
                        Discover our rooms and find the right space
                        for your next visit.
                    </p>

                </div>

                <a href="/hotel-booking/rooms.php"
                   class="about-btn about-btn-primary">

                    Explore Available Rooms →

                </a>

            </div>

        </div>

    </section>

</main>


<script>

/* =========================================
   GUEST REVIEWS CAROUSEL
========================================= */

document.addEventListener("DOMContentLoaded", function () {

    const carousel = document.getElementById("aboutRatingCarousel");

    if (!carousel) return;

    const cards = carousel.querySelectorAll(".about-rating-card");

    if (cards.length <= 1) return;

    const prevButton = document.getElementById("aboutRatingPrev");
    const nextButton = document.getElementById("aboutRatingNext");
    const counter = document.getElementById("aboutRatingCounter");

    const panel = document.querySelector(".about-ratings-panel");

    let currentIndex = 0;
    let autoSlide = null;

    function showRating(index) {

        cards[currentIndex].classList.remove("active");

        currentIndex = (index + cards.length) % cards.length;

        cards[currentIndex].classList.add("active");

        if (counter) {

            counter.textContent =
                String(currentIndex + 1).padStart(2, "0") +
                " / " +
                String(cards.length).padStart(2, "0");

        }
    }


    function stopAutoSlide() {

        if (autoSlide) {
            clearInterval(autoSlide);
            autoSlide = null;
        }

    }


    function startAutoSlide() {

        stopAutoSlide();

        if (
            !window.matchMedia("(prefers-reduced-motion: reduce)").matches
        ) {

            autoSlide = setInterval(function () {

                showRating(currentIndex + 1);

            }, 5000);

        }

    }


    if (prevButton) {

        prevButton.addEventListener("click", function () {

            showRating(currentIndex - 1);

            startAutoSlide();

        });

    }


    if (nextButton) {

        nextButton.addEventListener("click", function () {

            showRating(currentIndex + 1);

            startAutoSlide();

        });

    }


    if (panel) {

        panel.addEventListener("mouseenter", stopAutoSlide);

        panel.addEventListener("mouseleave", startAutoSlide);

        panel.addEventListener("focusin", stopAutoSlide);

        panel.addEventListener("focusout", startAutoSlide);

    }


    startAutoSlide();

});

</script>


<?php require_once __DIR__ . "/includes/footer.php"; ?>
