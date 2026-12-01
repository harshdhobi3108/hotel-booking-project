
<?php
$pageTitle = "About Us | HotelLux";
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

/* GENERAL */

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
   HERO
========================================= */

.about-hero {
    position: relative;
    min-height: 530px;
    display: flex;
    align-items: center;
    background:
        linear-gradient(
            90deg,
            rgba(15, 27, 45, .91) 0%,
            rgba(15, 27, 45, .73) 48%,
            rgba(15, 27, 45, .20) 100%
        ),
        url('/hotel-booking/assets/images/hotel.jpg')
        center 52% / cover no-repeat;
}

.about-hero-content {
    position: relative;
    z-index: 1;
    width: min(1180px, calc(100% - 48px));
    margin: auto;
    padding: 95px 0;
}

.about-hero .about-eyebrow {
    color: #d6c2ef;
}

.about-hero .about-eyebrow::before {
    background: #d6c2ef;
}

.about-hero h1 {
    max-width: 690px;
    margin: 23px 0;
    color: #fff;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: clamp(42px, 6vw, 72px);
    font-weight: 500;
    line-height: 1.12;
    letter-spacing: -1.5px;
}

.about-hero h1 span {
    color: #d6c2ef;
    font-style: italic;
}

.about-hero p {
    max-width: 520px;
    color: rgba(255,255,255,.78);
    font-size: 15px;
    line-height: 1.9;
}

.about-hero-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 13px;
    margin-top: 34px;
}

.about-btn {
    min-height: 49px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0 24px;
    border: 1px solid transparent;
    border-radius: 5px;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: .4px;
    text-decoration: none;
    transition: .25s ease;
}

.about-btn-primary {
    background: var(--about-purple);
    color: #fff;
}

.about-btn-primary:hover {
    background: #65438f;
    color: #fff;
    transform: translateY(-2px);
}

.about-btn-outline {
    border-color: rgba(255,255,255,.55);
    color: #fff;
}

.about-btn-outline:hover {
    background: #fff;
    color: var(--about-navy);
}

/* =========================================
   INTRODUCTION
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
    min-height: 440px;
}

.about-main-photo {
    position: absolute;
    inset: 0 45px 35px 0;
    overflow: hidden;
    border-radius: 3px;
    background:
        linear-gradient(145deg, #d9d2c8, #a9a29a);
}

.about-main-photo img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.about-photo-caption {
    position: absolute;
    right: 0;
    bottom: 0;
    width: 190px;
    padding: 23px;
    background: var(--about-navy);
    color: #fff;
}

.about-photo-caption strong {
    display: block;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 25px;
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

.about-experience-visual {
    position: relative;
    min-height: 440px;
    overflow: hidden;
    background:
        linear-gradient(145deg, #e1d9ce, #a69b8c);
}

.about-experience-visual img {
    position: absolute;
    width: 100%;
    height: 100%;
    object-fit: cover;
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
    .about-intro-grid,
    .about-experience-grid {
        gap: 45px;
    }

    .about-values-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .about-intro-visual,
    .about-experience-visual {
        min-height: 370px;
    }
}

@media (max-width: 650px) {
    .about-container {
        width: calc(100% - 36px);
    }

    .about-hero {
        min-height: 500px;
        background-position: 58% center;
    }

    .about-hero-content {
        width: calc(100% - 40px);
        padding: 75px 0;
    }

    .about-hero h1 {
        font-size: 43px;
    }

    .about-hero p {
        font-size: 13px;
    }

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

    .about-intro-visual,
    .about-experience-visual {
        min-height: 340px;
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

@media (prefers-reduced-motion: reduce) {
    .about-page * {
        transition-duration: .01ms !important;
    }
}
</style>

<main class="about-page">

    <!-- HERO -->
    <section class="about-hero">

        <div class="about-hero-content">

            <span class="about-eyebrow">
                Discover HotelLux
            </span>

            <h1>
                A Stay Beyond
                <span>Expectations.</span>
            </h1>

            <p>
                Welcome to HotelLux, where thoughtful hospitality,
                refined comfort and attention to detail come together
                to create a more memorable stay.
            </p>

            <div class="about-hero-actions">

                <a href="/hotel-booking/rooms.php"
                   class="about-btn about-btn-primary">
                    Explore Our Rooms
                </a>

                <a href="/hotel-booking/contact.php"
                   class="about-btn about-btn-outline">
                    Get In Touch
                </a>

            </div>

        </div>

    </section>


    <!-- OUR STORY -->
    <section class="about-intro">

        <div class="about-container">

            <div class="about-intro-grid">

                <div class="about-intro-visual">

                    <div class="about-main-photo">
                        <img
                            src="/hotel-booking/assets/images/hotel.jpg"
                            alt="HotelLux hospitality and interior"
                            loading="lazy"
                            onerror="this.style.display='none';"
                        >
                    </div>

                    <div class="about-photo-caption">
                        <strong>HotelLux</strong>
                        <span>Thoughtful hospitality, every stay</span>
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


                <div class="about-experience-visual">

                    <img
                        src="/hotel-booking/assets/images/hotel.jpg"
                        alt="HotelLux interior"
                        loading="lazy"
                        onerror="this.style.display='none';"
                    >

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

<?php require_once __DIR__ . "/includes/footer.php"; ?>
