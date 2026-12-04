
<?php
$pageTitle = "Contact Us | HotelLux";

require_once __DIR__ . "/includes/config.php";

/* =========================================
   CUSTOMER AUTHENTICATION
========================================= */

$customerLoggedIn = !empty($_SESSION['user_id']);
$customerId = $customerLoggedIn ? (int) $_SESSION['user_id'] : 0;

$customerName = '';
$customerEmail = '';

if ($customerLoggedIn) {
    $stmt = $conn->prepare("
        SELECT name, email
        FROM users
        WHERE id = ?
        LIMIT 1
    ");

    if ($stmt) {
        $stmt->bind_param("i", $customerId);
        $stmt->execute();

        $result = $stmt->get_result();
        $customer = $result->fetch_assoc();

        if ($customer) {
            $customerName = trim((string) ($customer['name'] ?? ''));
            $customerEmail = trim((string) ($customer['email'] ?? ''));
        } else {
            $customerLoggedIn = false;
        }

        $stmt->close();
    } else {
        error_log("HotelLux Contact: Unable to prepare customer lookup.");
        $customerLoggedIn = false;
    }
}

/* =========================================
   CONTACT FORM SECURITY
========================================= */

if (empty($_SESSION['contact_csrf'])) {
    $_SESSION['contact_csrf'] = bin2hex(random_bytes(32));
}

$contactCsrfToken = $_SESSION['contact_csrf'];

require_once __DIR__ . "/includes/header.php";

$escape = static function ($value): string {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
};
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

.contact-field input:read-only {
    background: #f7f6fa;
    color: #68617a;
    cursor: default;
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

/* Honeypot */

.contact-honeypot {
    position: absolute !important;
    left: -9999px !important;
    width: 1px !important;
    height: 1px !important;
    overflow: hidden !important;
}

/* =========================================
   LOGIN REQUIRED PANEL
========================================= */

.contact-login-required {
    padding: 35px 28px;
    border: 1px solid #e9e2f2;
    background: #faf8fc;
    text-align: center;
}

.contact-login-icon {
    width: 58px;
    height: 58px;
    display: grid;
    place-items: center;
    margin: 0 auto 20px;
    border-radius: 50%;
    background: #eee7f6;
    color: var(--contact-purple);
    font-size: 25px;
}

.contact-login-required h4 {
    margin: 0 0 12px;
    color: var(--contact-navy);
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 25px;
}

.contact-login-required p {
    max-width: 430px;
    margin: 0 auto 22px;
    color: var(--contact-text);
    font-size: 13px;
    line-height: 1.8;
}

/* =========================================
   PREMIUM MESSAGE SUCCESS CONFIRMATION
========================================= */

.contact-success-panel {
    padding: 55px 35px;
    text-align: center;
    background: #fff;
    border: 1px solid #e9e4f0;
    animation: contactSuccessFade .5s ease both;
}

.contact-success-icon {
    width: 76px;
    height: 76px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 25px;
    border-radius: 50%;
    background: #f0eaf7;
    color: #7653a6;
    font-size: 32px;
    animation: contactSuccessPop .5s ease both;
}

.contact-success-panel .success-eyebrow {
    display: block;
    margin-bottom: 13px;
    color: #7653a6;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 2.5px;
    text-transform: uppercase;
}

.contact-success-panel h3 {
    margin: 0 0 15px;
    color: #17243a;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: clamp(27px, 4vw, 36px);
    font-weight: 600;
    line-height: 1.3;
}

.contact-success-panel > p {
    max-width: 450px;
    margin: 0 auto;
    color: #687386;
    font-size: 13px;
    line-height: 1.9;
}

.contact-success-reference {
    margin: 28px 0;
    padding: 17px;
    background: #faf9fc;
    border: 1px solid #eee9f3;
}

.contact-success-reference span {
    display: block;
    margin-bottom: 7px;
    color: #8993a3;
    font-size: 9px;
    font-weight: 700;
    letter-spacing: 1.5px;
    text-transform: uppercase;
}

.contact-success-reference strong {
    color: #17243a;
    font-size: 13px;
    font-weight: 600;
}

.contact-success-note {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    margin: 25px 0;
    padding: 16px;
    background: #f7f5fa;
    text-align: left;
}

.contact-success-note span {
    color: #7653a6;
    font-size: 17px;
}

.contact-success-note p {
    margin: 0;
    color: #536075;
    font-size: 11px;
    line-height: 1.8;
}

.contact-success-actions {
    display: flex;
    justify-content: center;
    margin-top: 28px;
}

.contact-success-actions .contact-btn {
    min-width: 210px;
}

.contact-success-redirect {
    margin-top: 19px !important;
    color: #8993a3 !important;
    font-size: 10px !important;
}

@keyframes contactSuccessFade {
    from {
        opacity: 0;
        transform: translateY(12px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

@keyframes contactSuccessPop {
    0% {
        opacity: 0;
        transform: scale(.75);
    }
    70% {
        transform: scale(1.08);
    }
    100% {
        opacity: 1;
        transform: scale(1);
    }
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

    .contact-success-panel {
        padding: 42px 22px;
    }

    .contact-success-note {
        padding: 13px;
    }

    .contact-success-actions .contact-btn {
        width: 100%;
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

    <!-- PREMIUM CONTACT HERO -->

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


    <!-- CONTACT INTRODUCTION -->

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


    <!-- CONTACT FORM + INFORMATION -->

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
                            <?php if ($customerLoggedIn): ?>
                                Your account details are automatically
                                connected to this enquiry.
                            <?php else: ?>
                                Please sign in to send a message to our team.
                            <?php endif; ?>
                        </p>

                    </div>


                    <?php if (!$customerLoggedIn): ?>

                        <!-- LOGIN REQUIRED -->

                        <div class="contact-login-required">

                            <div class="contact-login-icon">
                                <span>♙</span>
                            </div>

                            <h4>Login Required</h4>

                            <p>
                                To send an enquiry to HotelLux, please
                                sign in to your customer account first.
                                Your name and email will then be added
                                automatically to your message.
                            </p>

                            <a href="/hotel-booking/auth/login.php"
                               class="contact-btn contact-btn-primary">
                                Login To Continue
                                <span>→</span>
                            </a>

                        </div>

                    <?php else: ?>

                        <!-- AUTHENTICATED CUSTOMER FORM -->

                        <form
                            action="send_contact.php"
                            method="POST"
                            class="contact-form"
                            id="contactForm"
                        >

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= $escape($contactCsrfToken) ?>"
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


                            <!-- CUSTOMER ACCOUNT DETAILS -->

                            <div class="contact-form-row">

                                <div class="contact-field">

                                    <label for="contactName">
                                        Your Name
                                    </label>

                                    <input
                                        type="text"
                                        id="contactName"
                                        value="<?= $escape($customerName) ?>"
                                        readonly
                                        aria-readonly="true"
                                    >

                                </div>


                                <div class="contact-field">

                                    <label for="contactEmail">
                                        Email Address
                                    </label>

                                    <input
                                        type="email"
                                        id="contactEmail"
                                        value="<?= $escape($customerEmail) ?>"
                                        readonly
                                        aria-readonly="true"
                                    >

                                </div>

                            </div>


                            <!-- SUBJECT -->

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


                            <!-- MESSAGE -->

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
                                    Your account information will be used
                                    only to identify your enquiry and
                                    respond to your message.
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

                    <?php endif; ?>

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
                                    <p>Ahmedabad, Gujarat, India</p>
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


    <!-- LOCATION MAP -->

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
   HOTEL LUX - PREMIUM CONTACT CONFIRMATION
========================================= */

document.addEventListener("DOMContentLoaded", function () {

    const form = document.getElementById("contactForm");
    const submitButton = document.getElementById("submitBtn");

    if (!form || !submitButton) {
        return;
    }

    const formCard = form.closest(".contact-form-card");
    const formHeader = formCard.querySelector(".contact-form-header");

    if (!formCard || !formHeader) {
        return;
    }

    /* =====================================
       ERROR MESSAGE
    ===================================== */

    const responseBox = document.createElement("div");

    responseBox.id = "contactResponse";
    responseBox.style.display = "none";
    responseBox.style.padding = "13px 16px";
    responseBox.style.marginBottom = "18px";
    responseBox.style.fontSize = "13px";
    responseBox.style.lineHeight = "1.6";
    responseBox.style.borderRadius = "3px";

    form.prepend(responseBox);

    function showError(message) {

        responseBox.style.display = "block";
        responseBox.textContent = message;

        responseBox.style.background = "#fff1f0";
        responseBox.style.color = "#a83232";
        responseBox.style.border = "1px solid #f1cccc";

        responseBox.scrollIntoView({
            behavior: "smooth",
            block: "center"
        });
    }

    /* =====================================
       SUCCESS CONFIRMATION PANEL
    ===================================== */

    function showSuccess(messageId) {

        formHeader.style.display = "none";
        form.style.display = "none";

        const successPanel = document.createElement("div");

        successPanel.className = "contact-success-panel";

        const numericMessageId = Number(messageId);

        const referenceText =
            Number.isSafeInteger(numericMessageId) &&
            numericMessageId > 0
                ? "#" + numericMessageId
                : "Successfully Submitted";

        successPanel.innerHTML = `
            <div class="contact-success-icon">
                <i class="fa-solid fa-check"></i>
            </div>

            <span class="success-eyebrow">
                HotelLux Customer Support
            </span>

            <h3>Your Message Has Been Received</h3>

            <p>
                Thank you for getting in touch with HotelLux.
                Your enquiry has been successfully submitted
                and is now with our support team.
            </p>

            <div class="contact-success-reference">
                <span>Message Reference</span>
                <strong></strong>
            </div>

            <div class="contact-success-note">
                <span>
                    <i class="fa-regular fa-envelope"></i>
                </span>

                <p>
                    Our team will review your enquiry and respond
                    through your HotelLux customer account.
                    You can follow the conversation from your
                    personal messages inbox.
                </p>
            </div>

            <div class="contact-success-actions">
                <a
                    href="/hotel-booking/my-messages.php"
                    class="contact-btn contact-btn-primary"
                >
                    View My Messages
                    <i class="fa-solid fa-arrow-right"></i>
                </a>
            </div>

            <p class="contact-success-redirect">
                You will be redirected to your messages automatically.
            </p>
        `;

        // Safely insert the server-generated message reference.
        const referenceElement = successPanel.querySelector(
            ".contact-success-reference strong"
        );

        referenceElement.textContent = referenceText;

        formCard.appendChild(successPanel);

        successPanel.scrollIntoView({
            behavior: "smooth",
            block: "center"
        });

        // Redirect after the confirmation has been displayed.
        setTimeout(function () {

            window.location.assign(
                "/hotel-booking/my-messages.php"
            );

        }, 3000);
    }

    /* =====================================
       AJAX FORM SUBMISSION
    ===================================== */

    form.addEventListener("submit", async function (event) {

        event.preventDefault();

        if (!form.checkValidity()) {
            form.reportValidity();
            return;
        }

        submitButton.disabled = true;

        submitButton.innerHTML =
            '<i class="fa-solid fa-spinner fa-spin"></i> Submitting Enquiry...';

        responseBox.style.display = "none";

        try {

            const response = await fetch(form.action, {
                method: "POST",
                body: new FormData(form),
                headers: {
                    "Accept": "application/json",
                    "X-Requested-With": "XMLHttpRequest"
                },
                credentials: "same-origin"
            });

            let result;

            try {
                result = await response.json();
            } catch (jsonError) {
                throw new Error(
                    "We could not process the server response. Please try again."
                );
            }

            if (!response.ok || !result.success) {

                if (response.status === 401) {

                    window.location.assign(
                        "/hotel-booking/auth/login.php"
                    );

                    return;
                }

                throw new Error(
                    result.message ||
                    "Unable to submit your enquiry. Please try again."
                );
            }

            // Display the premium confirmation panel.
            showSuccess(result.message_id);

        } catch (error) {

            showError(
                error.message ||
                "Something went wrong. Please try again."
            );

            submitButton.disabled = false;

            submitButton.innerHTML =
                'Send Message <span>→</span>';
        }

    });

});

</script>


<?php require_once __DIR__ . "/includes/footer.php"; ?>
