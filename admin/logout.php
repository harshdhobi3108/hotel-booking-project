
<?php

/* =========================================================
   HOTEL LUX - SECURE STAFF LOGOUT
========================================================= */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* Clear all session variables */
$_SESSION = [];

/* Remove session cookie */
if (ini_get('session.use_cookies')) {

    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

/* Destroy session */
session_unset();
session_destroy();

/* Prevent browser caching of protected pages */
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
header('Expires: 0');

$loginUrl = '/hotel-booking/admin/login.php';

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="robots" content="noindex, nofollow">

    <title>Secure Logout | HotelLux</title>

    <meta name="theme-color" content="#111827">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet"
    >

    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"
    >

    <style>

    /* =====================================================
       GLOBAL
    ===================================================== */

    * {
        margin: 0;
        padding: 0;
        box-sizing: border-box;
    }

    :root {
        --navy: #111827;
        --navy-light: #182338;

        --purple: #7764df;
        --purple-light: #b5a8ff;
        --purple-soft: rgba(119,100,223,.14);

        --white: #ffffff;
        --muted: #a0aec0;
        --border: rgba(255,255,255,.09);

        --success: #48c995;
    }

    html {
        min-height: 100%;
    }

    body {
        min-height: 100vh;
        padding: 24px;

        display: flex;
        align-items: center;
        justify-content: center;

        font-family: 'DM Sans', sans-serif;

        color: var(--white);

        background:
            radial-gradient(
                ellipse at 15% 10%,
                rgba(119,100,223,.20),
                transparent 36%
            ),
            radial-gradient(
                ellipse at 85% 90%,
                rgba(77,92,161,.13),
                transparent 36%
            ),
            linear-gradient(
                145deg,
                #101827 0%,
                #172238 55%,
                #20203c 100%
            );

        overflow-x: hidden;
    }


    /* =====================================================
       BACKGROUND DECORATION
    ===================================================== */

    .background-decoration {
        position: fixed;
        inset: 0;

        overflow: hidden;

        pointer-events: none;
        z-index: 0;
    }

    .decoration-circle {
        position: absolute;

        width: 420px;
        height: 420px;

        border: 1px solid rgba(255,255,255,.035);

        border-radius: 50%;
    }

    .decoration-circle.one {
        top: -230px;
        left: -160px;
    }

    .decoration-circle.two {
        right: -230px;
        bottom: -250px;

        width: 560px;
        height: 560px;
    }

    .decoration-circle.three {
        right: -130px;
        bottom: -150px;

        width: 360px;
        height: 360px;
    }


    /* =====================================================
       MAIN WRAPPER
    ===================================================== */

    .logout-wrapper {
        position: relative;
        z-index: 1;

        width: 100%;
        max-width: 465px;

        text-align: center;

        animation: wrapperEnter .65s ease both;
    }


    /* =====================================================
       BRAND
    ===================================================== */

    .brand {
        display: flex;
        align-items: center;
        justify-content: center;

        gap: 12px;

        margin-bottom: 35px;
    }

    .brand-icon {
        width: 46px;
        height: 46px;

        display: flex;
        align-items: center;
        justify-content: center;

        background: linear-gradient(
            145deg,
            #8a77ed,
            #5b48b8
        );

        color: #fff;

        border: 1px solid rgba(255,255,255,.15);
        border-radius: 13px;

        font-size: 19px;

        box-shadow:
            0 8px 24px rgba(101,79,197,.30),
            inset 0 1px 0 rgba(255,255,255,.18);
    }

    .brand-text {
        text-align: left;
    }

    .brand-name {
        font-size: 24px;
        font-weight: 800;

        letter-spacing: -.9px;

        line-height: 1.1;
    }

    .brand-name span {
        color: var(--purple-light);
    }

    .brand-subtitle {
        display: block;

        margin-top: 5px;

        color: #8996ad;

        font-size: 8px;
        font-weight: 800;

        letter-spacing: 1.7px;
    }


    /* =====================================================
       LOGOUT CARD
    ===================================================== */

    .logout-card {
        position: relative;

        padding: 45px 39px 37px;

        background: linear-gradient(
            145deg,
            rgba(255,255,255,.075),
            rgba(255,255,255,.035)
        );

        border: 1px solid var(--border);

        border-radius: 22px;

        backdrop-filter: blur(22px);
        -webkit-backdrop-filter: blur(22px);

        box-shadow:
            0 28px 80px rgba(0,0,0,.30),
            inset 0 1px 0 rgba(255,255,255,.06);

        overflow: hidden;
    }

    .logout-card::before {
        content: '';

        position: absolute;

        top: 0;
        left: 15%;

        width: 70%;
        height: 1px;

        background: linear-gradient(
            90deg,
            transparent,
            rgba(181,168,255,.65),
            transparent
        );
    }


    /* =====================================================
       SUCCESS ICON
    ===================================================== */

    .success-icon-wrapper {
        position: relative;

        width: 88px;
        height: 88px;

        display: flex;
        align-items: center;
        justify-content: center;

        margin: 0 auto 27px;
    }

    .success-icon-ring {
        position: absolute;

        inset: 0;

        border: 1px solid rgba(181,168,255,.24);

        border-radius: 50%;

        animation: ringPulse 2.5s ease-in-out infinite;
    }

    .success-icon {
        width: 68px;
        height: 68px;

        display: flex;
        align-items: center;
        justify-content: center;

        background: linear-gradient(
            145deg,
            rgba(119,100,223,.27),
            rgba(119,100,223,.10)
        );

        border: 1px solid rgba(181,168,255,.28);

        border-radius: 50%;

        color: #c1b5ff;

        font-size: 26px;

        box-shadow: 0 8px 25px rgba(119,100,223,.12);

        animation: iconEnter .65s ease both;
    }


    /* =====================================================
       TEXT
    ===================================================== */

    .eyebrow {
        display: inline-flex;
        align-items: center;
        justify-content: center;

        gap: 7px;

        margin-bottom: 15px;

        color: var(--purple-light);

        font-size: 10px;
        font-weight: 800;

        letter-spacing: 1.8px;
        text-transform: uppercase;
    }

    .eyebrow i {
        font-size: 11px;
    }

    h1 {
        margin-bottom: 13px;

        color: #fff;

        font-size: 28px;
        font-weight: 800;

        letter-spacing: -.9px;
        line-height: 1.25;
    }

    .description {
        max-width: 315px;

        margin: 0 auto;

        color: #aab5c8;

        font-size: 13px;
        font-weight: 400;

        line-height: 1.85;
    }


    /* =====================================================
       SESSION SECURITY INFORMATION
    ===================================================== */

    .security-panel {
        display: flex;
        align-items: center;

        gap: 12px;

        padding: 13px 15px;

        margin-top: 27px;

        background: rgba(72,201,149,.055);

        border: 1px solid rgba(72,201,149,.13);

        border-radius: 11px;

        text-align: left;
    }

    .security-icon {
        width: 34px;
        height: 34px;
        min-width: 34px;

        display: flex;
        align-items: center;
        justify-content: center;

        background: rgba(72,201,149,.12);

        border-radius: 9px;

        color: var(--success);

        font-size: 14px;
    }

    .security-text {
        display: flex;
        flex-direction: column;
        gap: 4px;
    }

    .security-title {
        color: #dceee7;

        font-size: 11px;
        font-weight: 750;
    }

    .security-description {
        color: #8da99d;

        font-size: 10px;
        line-height: 1.5;
    }


    /* =====================================================
       REDIRECT AREA
    ===================================================== */

    .redirect-area {
        margin-top: 29px;
    }

    .redirect-heading {
        display: flex;
        align-items: center;
        justify-content: center;

        gap: 7px;

        margin-bottom: 14px;

        color: #a8b4c7;

        font-size: 11px;
        font-weight: 600;
    }

    .redirect-heading i {
        color: var(--purple-light);
        font-size: 11px;
    }

    .progress-track {
        width: 100%;
        height: 4px;

        background: rgba(255,255,255,.09);

        border-radius: 20px;

        overflow: hidden;
    }

    .progress-bar {
        width: 100%;
        height: 100%;

        background: linear-gradient(
            90deg,
            #6955d0,
            #b5a8ff
        );

        border-radius: 20px;

        transform-origin: left;
        transform: scaleX(1);

        transition: transform 1s linear;
    }

    .countdown {
        margin-top: 11px;

        color: #8290a7;

        font-size: 10px;
        font-weight: 600;
    }

    .countdown strong {
        color: #c1b5ff;

        font-size: 12px;
        font-weight: 800;
    }


    /* =====================================================
       LOGIN BUTTON
    ===================================================== */

    .login-button {
        width: 100%;
        min-height: 49px;

        display: flex;
        align-items: center;
        justify-content: center;

        gap: 10px;

        margin-top: 24px;

        background: linear-gradient(
            110deg,
            #7865df,
            #6652ce
        );

        color: #fff;

        border: 1px solid rgba(255,255,255,.12);
        border-radius: 10px;

        text-decoration: none;

        font-size: 12px;
        font-weight: 750;

        letter-spacing: .15px;

        box-shadow: 0 8px 22px rgba(102,82,206,.22);

        transition: all .25s ease;
    }

    .login-button:hover {
        background: linear-gradient(
            110deg,
            #8977ee,
            #7561dc
        );

        transform: translateY(-2px);

        box-shadow: 0 12px 28px rgba(102,82,206,.32);
    }

    .login-button i {
        font-size: 13px;
    }

    .login-button:focus-visible {
        outline: 2px solid #c3b7ff;
        outline-offset: 4px;
    }


    /* =====================================================
       FOOTER
    ===================================================== */

    .footer {
        display: flex;
        flex-direction: column;
        align-items: center;

        gap: 8px;

        margin-top: 27px;

        color: #75839a;

        font-size: 10px;
    }

    .footer-divider {
        width: 30px;
        height: 1px;

        background: rgba(255,255,255,.15);
    }

    .footer-brand {
        color: #a1acc0;
        font-weight: 700;
    }


    /* =====================================================
       ANIMATIONS
    ===================================================== */

    @keyframes wrapperEnter {

        from {
            opacity: 0;
            transform: translateY(16px);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }

    }

    @keyframes iconEnter {

        from {
            opacity: 0;
            transform: scale(.75);
        }

        to {
            opacity: 1;
            transform: scale(1);
        }

    }

    @keyframes ringPulse {

        0%, 100% {
            transform: scale(1);
            opacity: .7;
        }

        50% {
            transform: scale(1.09);
            opacity: .25;
        }

    }


    /* =====================================================
       RESPONSIVE
    ===================================================== */

    @media (max-width: 480px) {

        body {
            padding: 16px;
        }

        .logout-wrapper {
            max-width: 100%;
        }

        .brand {
            margin-bottom: 27px;
        }

        .logout-card {
            padding: 36px 22px 28px;
            border-radius: 17px;
        }

        .brand-name {
            font-size: 22px;
        }

        h1 {
            font-size: 24px;
        }

        .description {
            font-size: 12px;
        }

        .success-icon-wrapper {
            width: 78px;
            height: 78px;
        }

        .success-icon {
            width: 61px;
            height: 61px;
            font-size: 23px;
        }

    }


    /* =====================================================
       REDUCED MOTION
    ===================================================== */

    @media (prefers-reduced-motion: reduce) {

        *,
        *::before,
        *::after {
            animation: none !important;
            transition: none !important;
        }

    }

    </style>

</head>

<body>

<!-- BACKGROUND DECORATION -->

<div class="background-decoration" aria-hidden="true">
    <div class="decoration-circle one"></div>
    <div class="decoration-circle two"></div>
    <div class="decoration-circle three"></div>
</div>


<!-- MAIN CONTENT -->

<main class="logout-wrapper">

    <!-- BRAND -->

    <div class="brand">

        <div class="brand-icon">
            <i class="fa-solid fa-hotel"></i>
        </div>

        <div class="brand-text">

            <div class="brand-name">
                Hotel<span>Lux</span>
            </div>

            <span class="brand-subtitle">
                HOTEL MANAGEMENT SYSTEM
            </span>

        </div>

    </div>


    <!-- LOGOUT CARD -->

    <section class="logout-card">

        <!-- SUCCESS ICON -->

        <div class="success-icon-wrapper">

            <div class="success-icon-ring"></div>

            <div class="success-icon">
                <i class="fa-solid fa-check"></i>
            </div>

        </div>


        <!-- MESSAGE -->

        <div class="eyebrow">
            <i class="fa-solid fa-shield-halved"></i>
            Secure Session Ended
        </div>

        <h1>You have logged out</h1>

        <p class="description">
            Your HotelLux administrator session has been successfully
            closed. Thank you for being part of our hotel operations.
        </p>


        <!-- SECURITY CONFIRMATION -->

        <div class="security-panel">

            <div class="security-icon">
                <i class="fa-solid fa-lock"></i>
            </div>

            <div class="security-text">

                <span class="security-title">
                    Account Session Secured
                </span>

                <span class="security-description">
                    Your login session and authentication cookie have been cleared.
                </span>

            </div>

        </div>


        <!-- REDIRECT -->

        <div class="redirect-area">

            <div class="redirect-heading">
                <i class="fa-solid fa-arrow-right"></i>
                Returning to administrator login
            </div>

            <div class="progress-track">
                <div class="progress-bar" id="progressBar"></div>
            </div>

            <div class="countdown" aria-live="polite">
                Redirecting in <strong id="countdown">3</strong> seconds
            </div>

        </div>


        <!-- MANUAL LOGIN -->

        <a href="<?= htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8') ?>"
           class="login-button">

            <i class="fa-solid fa-arrow-right-to-bracket"></i>

            Return to Login

        </a>

    </section>


    <!-- FOOTER -->

    <footer class="footer">

        <div class="footer-divider"></div>

        <span>
            &copy; <?= date('Y') ?>
            <span class="footer-brand">HotelLux</span>.
            All rights reserved.
        </span>

        <span>
            Secure Hotel Administration
        </span>

    </footer>

</main>


<script>

/* =========================================================
   AUTOMATIC LOGIN REDIRECT
========================================================= */

(function () {

    const loginUrl = <?= json_encode(
        $loginUrl,
        JSON_HEX_TAG |
        JSON_HEX_APOS |
        JSON_HEX_AMP |
        JSON_HEX_QUOT
    ) ?>;

    const countdownElement = document.getElementById('countdown');
    const progressBar = document.getElementById('progressBar');

    const totalSeconds = 3;

    let remainingSeconds = totalSeconds;

    const countdownInterval = setInterval(function () {

        remainingSeconds--;

        countdownElement.textContent = Math.max(remainingSeconds, 0);

        const progress = Math.max(
            remainingSeconds / totalSeconds,
            0
        );

        progressBar.style.transform = 'scaleX(' + progress + ')';

        if (remainingSeconds <= 0) {

            clearInterval(countdownInterval);

            window.location.replace(loginUrl);

        }

    }, 1000);

})();

</script>

</body>
</html>
