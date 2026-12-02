
<?php
$pageTitle = "Contact Us | HotelLux";

require_once __DIR__ . "/includes/config.php";

/* =========================================
   CONTACT FORM SECURITY
========================================= */

if (empty($_SESSION['contact_csrf'])) {
    $_SESSION['contact_csrf'] = bin2hex(random_bytes(32));
}

$contactCsrfToken = $_SESSION['contact_csrf'];

require_once __DIR__ . "/includes/header.php";
?>

<style>

/* =========================================
   HOTEL LUX - CONTACT PAGE
========================================= */

:root {
    --contact-navy: #17243a;
    --contact-purple: #7653a6;
    --contact-text: #536075;
    --contact-muted: #8993a3;
    --contact-border: #e9edf2;
    --contact-bg: #faf9f7;
}

.contact-page {
    color: var(--contact-navy);
    font-family: 'DM Sans', sans-serif;
    overflow: hidden;
}

.contact-page * {
    box-sizing: border-box;
}

.contact-container {
    width: min(1180px, calc(100% - 48px));
    margin: auto;
}

.contact-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    color: var(--contact-purple);
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 2.5px;
    text-transform: uppercase;
}

.contact-eyebrow::before {
    content: "";
    width: 27px;
    height: 1px;
    background: var(--contact-purple);
}

.contact-heading {
    margin: 18px 0;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: clamp(34px, 4.5vw, 53px);
    font-weight: 600;
    line-height: 1.18;
    letter-spacing: -1.3px;
}

.contact-heading span {
    color: var(--contact-purple);
}

.contact-description {
    max-width: 590px;
    color: var(--contact-text);
    font-size: 14px;
    line-height: 1.95;
}


/* =========================================
   PREMIUM CONTACT HERO
   SAME IMAGE STYLE AS ABOUT PAGE
========================================= */

.contact-hero {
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

.contact-hero::before {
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

.contact-hero::after {
    content: "";
    position: absolute;
    right: 0;
    bottom: 0;
    left: 0;
    height: 1px;
    background: rgba(255,255,255,.18);
}

.contact-hero-content {
    position: relative;
    z-index: 2;
    width: min(1180px, calc(100% - 48px));
    margin: auto;
    padding: 105px 0 115px;
}

.contact-hero-copy {
    max-width: 740px;
}

.contact-hero-kicker {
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

.contact-hero-kicker::before {
    content: "";
    width: 38px;
    height: 1px;
    background: #c5a9e1;
}

.contact-hero-kicker::after {
    content: "";
    width: 5px;
    height: 5px;
    margin-left: -5px;
    border-radius: 50%;
    background: #c5a9e1;
}

.contact-hero h1 {
    max-width: 760px;
    margin: 0;
    color: #fff;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: clamp(48px, 6.5vw, 82px);
    font-weight: 500;
    line-height: 1.12;
    letter-spacing: -2px;
}

.contact-hero h1 span {
    display: block;
    margin-top: 5px;
    color: #d9c4ef;
    font-style: italic;
    font-weight: 400;
}

.contact-hero-divider {
    width: 66px;
    height: 2px;
    margin: 30px 0 23px;
    background: #b99bd7;
}

.contact-hero-description {
    max-width: 515px;
    margin: 0;
    color: rgba(255,255,255,.79);
    font-size: 14px;
    line-height: 2;
    letter-spacing: .15px;
}

.contact-hero-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 14px;
    margin-top: 35px;
}

.contact-btn {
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
    cursor: pointer;
    transition: background .25s ease, color .25s ease,
                border-color .25s ease, transform .25s ease;
}

.contact-btn-primary {
    background: var(--contact-purple);
    border-color: var(--contact-purple);
    color: #fff;
}

.contact-btn-primary:hover {
    background: #624184;
    border-color: #624184;
    color: #fff;
    transform: translateY(-2px);
}

.contact-btn-outline {
    border-color: rgba(255,255,255,.45);
    background: rgba(255,255,255,.035);
    color: #fff;
    backdrop-filter: blur(5px);
}

.contact-btn-outline:hover {
    border-color: #fff;
    background: #fff;
    color: var(--contact-navy);
}

.contact-hero-bottom {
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

.contact-hero-bottom-label {
    color: rgba(255,255,255,.64);
    font-size: 9px;
    font-weight: 600;
    letter-spacing: 2.2px;
    text-transform: uppercase;
}

.contact-hero-bottom-line {
    width: 80px;
    height: 1px;
    background: rgba(255,255,255,.38);
}


/* =========================================
   CONTACT INTRODUCTION
========================================= */

.contact-intro {
    padding: 95px 0 55px;
    background: #fff;
}

.contact-intro-content {
    max-width: 700px;
}

.contact-intro-content .contact-description {
    margin: 18px 0 0;
}


/* =========================================
   CONTACT MAIN SECTION
========================================= */

.contact-main {
    padding: 35px 0 105px;
    background: #fff;
}

.contact-grid {
    display: grid;
    grid-template-columns: 1.35fr .85fr;
    gap: 35px;
    align-items: stretch;
}

/* Contact form */

.contact-form-card {
    padding: 43px;
    border: 1px solid var(--contact-border);
    background: #fff;
    box-shadow: 0 15px 45px rgba(23,36,58,.045);
}

.contact-form-header {
    margin-bottom: 31px;
}

.contact-form-header h3 {
    margin: 13px 0 9px;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 30px;
    font-weight: 600;
}

.contact-form-header p {
    margin: 0;
    color: var(--contact-muted);
    font-size: 13px;
    line-height: 1.8;
}

.contact-form {
    display: grid;
    gap: 21px;
}

.contact-form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 18px;
}

.contact-field {
    display: flex;
    flex-direction: column;
    gap: 9px;
}

.contact-field label {
    color: var(--contact-navy);
    font-size: 11px;
    font-weight: 700;
    letter-spacing: .4px;
}

.contact-field input,
.contact-field textarea,
.contact-field select {
    width: 100%;
    min-height: 51px;
    padding: 13px 15px;
    outline: none;
    border: 1px solid #e3e7ed;
    border-radius: 2px;
    background: #fff;
    color: var(--contact-navy);
    font-family: 'DM Sans', sans-serif;
    font-size: 13px;
    transition: border-color .2s ease, box-shadow .2s ease;
}

.contact-field textarea {
    min-height: 145px;
    resize: vertical;
    line-height: 1.7;
}

.contact-field input::placeholder,
.contact-field textarea::placeholder {
    color: #a5adba;
}

.contact-field input:focus,
.contact-field textarea:focus,
.contact-field select:focus {
    border-color: var(--contact-purple);
    box-shadow: 0 0 0 3px rgba(118,83,166,.09);
}

.contact-form-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    margin-top: 4px;
}

.contact-privacy-note {
    max-width: 230px;
    color: var(--contact-muted);
    font-size: 10px;
    line-height: 1.7;
}

.contact-submit {
    min-width: 170px;
}

.contact-submit:disabled {
    opacity: .65;
    cursor: not-allowed;
}

/* Honeypot field */

.contact-honeypot {
    position: absolute !important;
    left: -9999px !important;
    width: 1px !important;
    height: 1px !important;
    overflow: hidden !important;
}


/* =========================================
   CONTACT INFORMATION PANEL
========================================= */

.contact-info-card {
    position: relative;
    padding: 43px 36px;
    overflow: hidden;
    background: var(--contact-navy);
    color: #fff;
}

.contact-info-card::before {
    content: "";
    position: absolute;
    top: -100px;
    right: -100px;
    width: 260px;
    height: 260px;
    border: 1px solid rgba(255,255,255,.09);
    border-radius: 50%;
}

.contact-info-card::after {
    content: "";
    position: absolute;
    bottom: -150px;
    left: -110px;
    width: 280px;
    height: 280px;
    border: 1px solid rgba(255,255,255,.07);
    border-radius: 50%;
}

.contact-info-content {
    position: relative;
    z-index: 1;
}

.contact-info-kicker {
    color: #d6c2ef;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 2.5px;
    text-transform: uppercase;
}

.contact-info-card h3 {
    margin: 15px 0 12px;
    color: #fff;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 31px;
    font-weight: 500;
    line-height: 1.3;
}

.contact-info-description {
    margin: 0;
    color: #c1c9d5;
    font-size: 12px;
    line-height: 1.9;
}

.contact-info-divider {
    height: 1px;
    margin: 30px 0;
    background: rgba(255,255,255,.15);
}

.contact-info-list {
    display: grid;
    gap: 27px;
}

.contact-info-item {
    display: flex;
    align-items: flex-start;
    gap: 15px;
}

.contact-info-icon {
    width: 39px;
    height: 39px;
    flex-shrink: 0;
    display: grid;
    place-items: center;
    border: 1px solid rgba(214,194,239,.35);
    border-radius: 50%;
    color: #d6c2ef;
    font-size: 15px;
}

.contact-info-item h4 {
    margin: 1px 0 7px;
    color: #fff;
    font-size: 12px;
    font-weight: 700;
}

.contact-info-item p,
.contact-info-item a {
    margin: 0;
    color: #c1c9d5;
    font-size: 12px;
    line-height: 1.8;
    text-decoration: none;
    overflow-wrap: anywhere;
}

.contact-info-item a:hover {
    color: #fff;
}

.contact-info-bottom {
    margin-top: 35px;
    padding-top: 24px;
    border-top: 1px solid rgba(255,255,255,.15);
}

.contact-info-bottom span {
    display: block;
    margin-bottom: 14px;
    color: #c1c9d5;
    font-size: 10px;
    letter-spacing: 1.2px;
    text-transform: uppercase;
}

.contact-social-link {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    color: #fff;
    font-size: 12px;
    font-weight: 600;
    text-decoration: none;
}


/* =========================================
   MAP SECTION
========================================= */

.contact-map-section {
    padding: 0 0 100px;
    background: #fff;
}

.contact-map-header {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 25px;
    margin-bottom: 27px;
}

.contact-map-header h2 {
    margin: 14px 0 0;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 35px;
    font-weight: 600;
}

.contact-map-header p {
    max-width: 330px;
    margin: 0;
    color: var(--contact-muted);
    font-size: 12px;
    line-height: 1.8;
}

.contact-map {
    width: 100%;
    height: 390px;
    overflow: hidden;
    border: 1px solid var(--contact-border);
    background: #f1f2f4;
}

.contact-map iframe {
    width: 100%;
    height: 100%;
    border: 0;
    display: block;
}


/* =========================================
   RESPONSIVE
========================================= */

@media (max-width: 900px) {

    .contact-hero {
        min-height: 590px;
    }

    .contact-hero h1 {
        font-size: clamp(48px, 7vw, 68px);
    }

    .contact-grid {
        grid-template-columns: 1fr;
    }

    .contact-info-card {
        min-height: 470px;
    }

    .contact-map-header {
        align-items: flex-start;
        flex-direction: column;
    }
}

@media (max-width: 650px) {

    .contact-container {
        width: calc(100% - 36px);
    }

    .contact-hero {
        min-height: 570px;
        background-position: 58% center;
    }

    .contact-hero-content {
        width: calc(100% - 40px);
        padding: 80px 0 95px;
    }

    .contact-hero-kicker {
        margin-bottom: 23px;
        font-size: 9px;
        letter-spacing: 2.5px;
    }

    .contact-hero h1 {
        font-size: clamp(43px, 11vw, 55px);
        line-height: 1.15;
        letter-spacing: -1.2px;
    }

    .contact-hero-divider {
        margin: 24px 0 19px;
    }

    .contact-hero-description {
        max-width: 440px;
        font-size: 13px;
        line-height: 1.85;
    }

    .contact-hero-actions {
        gap: 11px;
        margin-top: 27px;
    }

    .contact-btn {
        min-height: 47px;
        padding: 0 18px;
        font-size: 10px;
    }

    .contact-hero-bottom {
        width: calc(100% - 40px);
        bottom: 20px;
    }

    .contact-hero-bottom-label {
        font-size: 8px;
        letter-spacing: 1.5px;
    }

    .contact-hero-bottom-line {
        width: 45px;
    }

    .contact-intro {
        padding: 70px 0 35px;
    }

    .contact-main {
        padding: 25px 0 70px;
    }

    .contact-form-card {
        padding: 29px 22px;
    }

    .contact-form-header h3 {
        font-size: 27px;
    }

    .contact-form-row {
        grid-template-columns: 1fr;
        gap: 21px;
    }

    .contact-form-footer {
        align-items: stretch;
        flex-direction: column;
    }

    .contact-privacy-note {
        max-width: none;
    }

    .contact-submit {
        width: 100%;
    }

    .contact-info-card {
        padding: 33px 26px;
    }

    .contact-map-section {
        padding-bottom: 70px;
    }

    .contact-map-header h2 {
        font-size: 29px;
    }

    .contact-map {
        height: 300px;
    }
}

@media (max-width: 380px) {

    .contact-hero h1 {
        font-size: 41px;
    }

    .contact-hero-actions {
        align-items: stretch;
        flex-direction: column;
    }

    .contact-hero-actions .contact-btn {
        width: 100%;
    }
}

@media (prefers-reduced-motion: reduce) {

    .contact-page *,
    .contact-page *::before,
    .contact-page *::after {
        transition-duration: .01ms !important;
        animation-duration: .01ms !important;
    }
}

</style>


<main class="contact-page">

    <!-- =====================================
         PREMIUM CONTACT HERO
    ====================================== -->

    <section class="contact-hero">

        <div class="contact-hero-content">

            <div class="contact-hero-copy">

                <span class="contact-hero-kicker">
                    Get In Touch With HotelLux
                </span>

                <h1>
                    We're Here
                    <span>For You.</span>
                </h1>

                <div class="contact-hero-divider"></div>

                <p class="contact-hero-description">
                    Whether you're planning your next stay or need
                    assistance with an existing reservation, our team
                    is here to help make your HotelLux experience
                    smooth and comfortable.
                </p>

                <div class="contact-hero-actions">

                    <a href="#contactForm"
                       class="contact-btn contact-btn-primary">

                        Send Us A Message
                        <span>→</span>

                    </a>

                    <a href="#contactInformation"
                       class="contact-btn contact-btn-outline">

                        Contact Information

                    </a>

                </div>

            </div>

        </div>

        <div class="contact-hero-bottom">

            <span class="contact-hero-bottom-label">
                We're Just A Message Away
            </span>

            <span class="contact-hero-bottom-line"></span>

        </div>

    </section>


    <!-- =====================================
         CONTACT INTRODUCTION
    ====================================== -->

    <section class="contact-intro">

        <div class="contact-container">

            <div class="contact-intro-content">

                <span class="contact-eyebrow">
                    We'd Love To Hear From You
                </span>

                <h2 class="contact-heading">
                    Let's Start A
                    <span>Conversation.</span>
                </h2>

                <p class="contact-description">
                    Have a question, need help with a booking, or
                    simply want to know more about HotelLux?
                    Send us a message and our team will be happy
                    to assist you.
                </p>

            </div>

        </div>

    </section>


    <!-- =====================================
         CONTACT FORM + INFORMATION
    ====================================== -->

    <section class="contact-main">

        <div class="contact-container">

            <div class="contact-grid">

                <!-- CONTACT FORM -->

                <div class="contact-form-card">

                    <div class="contact-form-header">

                        <span class="contact-eyebrow">
                            Send A Message
                        </span>

                        <h3>How Can We Help?</h3>

                        <p>
                            Complete the form below and share
                            your enquiry with our team.
                        </p>

                    </div>


                    <form
                        action="send_contact.php"
                        method="POST"
                        class="contact-form"
                        id="contactForm"
                    >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= htmlspecialchars(
                                $contactCsrfToken,
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>"
                        >

                        <!-- Honeypot spam protection -->

                        <div class="contact-honeypot" aria-hidden="true">
                            <label for="contactWebsite">
                                Leave this field empty
                            </label>

                            <input
                                type="text"
                                name="website"
                                id="contactWebsite"
                                tabindex="-1"
                                autocomplete="off"
                            >
                        </div>


                        <div class="contact-form-row">

                            <div class="contact-field">

                                <label for="contactName">
                                    Your Name *
                                </label>

                                <input
                                    type="text"
                                    id="contactName"
                                    name="name"
                                    placeholder="Enter your full name"
                                    maxlength="100"
                                    autocomplete="name"
                                    required
                                >

                            </div>


                            <div class="contact-field">

                                <label for="contactEmail">
                                    Email Address *
                                </label>

                                <input
                                    type="email"
                                    id="contactEmail"
                                    name="email"
                                    placeholder="Enter your email address"
                                    maxlength="150"
                                    autocomplete="email"
                                    required
                                >

                            </div>

                        </div>


                        <div class="contact-field">

                            <label for="contactSubject">
                                Subject *
                            </label>

                            <input
                                type="text"
                                id="contactSubject"
                                name="subject"
                                placeholder="What would you like to discuss?"
                                maxlength="150"
                                required
                            >

                        </div>


                        <div class="contact-field">

                            <label for="contactMessage">
                                Your Message *
                            </label>

                            <textarea
                                id="contactMessage"
                                name="message"
                                placeholder="Write your message here..."
                                minlength="10"
                                maxlength="2000"
                                required
                            ></textarea>

                        </div>


                        <div class="contact-form-footer">

                            <p class="contact-privacy-note">
                                Your information will only be used
                                to respond to your enquiry.
                            </p>

                            <button
                                type="submit"
                                class="contact-btn contact-btn-primary contact-submit"
                                id="submitBtn"
                            >

                                Send Message
                                <span>→</span>

                            </button>

                        </div>

                    </form>

                </div>


                <!-- CONTACT INFORMATION -->

                <aside class="contact-info-card"
                       id="contactInformation">

                    <div class="contact-info-content">

                        <span class="contact-info-kicker">
                            Contact Information
                        </span>

                        <h3>
                            We're Just A
                            Message Away.
                        </h3>

                        <p class="contact-info-description">
                            Reach out to HotelLux through any of
                            the contact details below. We look
                            forward to hearing from you.
                        </p>


                        <div class="contact-info-divider"></div>


                        <div class="contact-info-list">

                            <!-- LOCATION -->

                            <div class="contact-info-item">

                                <div class="contact-info-icon">
                                    <span>⌖</span>
                                </div>

                                <div>

                                    <h4>Our Location</h4>

                                    <p>
                                        Ahmedabad, Gujarat, India
                                    </p>

                                </div>

                            </div>


                            <!-- PHONE -->

                            <div class="contact-info-item">

                                <div class="contact-info-icon">
                                    <span>☎</span>
                                </div>

                                <div>

                                    <h4>Call Us</h4>

                                    <a href="tel:+919876543210">
                                        +91 98765 43210
                                    </a>

                                </div>

                            </div>


                            <!-- EMAIL -->

                            <div class="contact-info-item">

                                <div class="contact-info-icon">
                                    <span>✉</span>
                                </div>

                                <div>

                                    <h4>Email Us</h4>

                                    <a href="mailto:support@hotellux.com">
                                        support@hotellux.com
                                    </a>

                                </div>

                            </div>


                            <!-- RESPONSE TIME -->

                            <div class="contact-info-item">

                                <div class="contact-info-icon">
                                    <span>◷</span>
                                </div>

                                <div>

                                    <h4>Response Time</h4>

                                    <p>
                                        We aim to respond to enquiries
                                        within 24 hours.
                                    </p>

                                </div>

                            </div>

                        </div>


                        <div class="contact-info-bottom">

                            <span>
                                Need Help With Your Stay?
                            </span>

                            <a href="/hotel-booking/rooms.php"
                               class="contact-social-link">

                                Explore Our Rooms
                                <span>→</span>

                            </a>

                        </div>

                    </div>

                </aside>

            </div>

        </div>

    </section>


    <!-- =====================================
         LOCATION MAP
    ====================================== -->

    <section class="contact-map-section">

        <div class="contact-container">

            <div class="contact-map-header">

                <div>

                    <span class="contact-eyebrow">
                        Find HotelLux
                    </span>

                    <h2>Our Location</h2>

                </div>

                <p>
                    Visit us in Ahmedabad, Gujarat.
                    We look forward to welcoming you.
                </p>

            </div>


            <div class="contact-map">

                <iframe
                    src="https://www.google.com/maps?q=Ahmedabad,Gujarat,India&output=embed"
                    title="HotelLux location in Ahmedabad"
                    loading="lazy"
                    referrerpolicy="no-referrer-when-downgrade"
                    allowfullscreen>
                </iframe>

            </div>

        </div>

    </section>

</main>


<script>

/* =========================================
   CONTACT FORM SUBMISSION UX
========================================= */

document.addEventListener("DOMContentLoaded", function () {

    const form = document.getElementById("contactForm");
    const submitButton = document.getElementById("submitBtn");

    if (!form || !submitButton) {
        return;
    }

    form.addEventListener("submit", function (event) {

        if (!form.checkValidity()) {
            return;
        }

        submitButton.disabled = true;
        submitButton.innerHTML = "Sending...";

    });

});

</script>


<?php require_once __DIR__ . "/includes/footer.php"; ?>
