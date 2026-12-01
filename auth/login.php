<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Redirect already logged-in users
if (isset($_SESSION['user_email'])) {
    header("Location: ../index.php");
    exit();
}

// Flash messages
$error = isset($_GET['error'])
    ? "Invalid email or password. Please try again."
    : "";

$success = isset($_GET['success'])
    ? "Your registration was successful. Please sign in to continue."
    : "";

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Sign In | HotelLux</title>

    <meta name="description"
          content="Sign in to HotelLux to manage your reservations and enjoy a refined hotel experience.">

    <meta name="theme-color" content="#17243a">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@400;500;600;700&display=swap"
          rel="stylesheet">

    <style>

        /* =====================================
           HOTEL LUX - PREMIUM AUTHENTICATION
        ===================================== */

        :root {
            --navy: #17243a;
            --navy-light: #263750;
            --purple: #7653a6;
            --purple-dark: #604087;

            --text: #29364a;
            --muted: #8993a2;

            --border: #e8eaf0;
            --background: #f7f7f9;
            --white: #ffffff;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            min-height: 100vh;
            font-family: 'DM Sans', sans-serif;
            color: var(--text);
            background: var(--background);
        }

        a {
            color: inherit;
            text-decoration: none;
        }

        button,
        input {
            font: inherit;
        }

        /* =====================================
           MAIN LAYOUT
        ===================================== */

        .auth-layout {
            min-height: 100vh;
            display: grid;
            grid-template-columns: 1.08fr .92fr;
        }

        /* =====================================
           LEFT VISUAL PANEL
        ===================================== */

        .visual-panel {
            position: relative;
            min-height: 100vh;
            display: flex;
            align-items: flex-end;
            padding: 65px 70px;
            overflow: hidden;

            background:
                linear-gradient(
                    180deg,
                    rgba(13, 23, 39, .08) 0%,
                    rgba(13, 23, 39, .28) 42%,
                    rgba(13, 23, 39, .91) 100%
                ),
                url('/hotel-booking/assets/images/hotel.jpg')
                center / cover no-repeat,
                var(--navy);
        }

        .visual-panel::before {
            content: "";
            position: absolute;
            inset: 0;
            background: linear-gradient(
                90deg,
                rgba(15, 25, 42, .15),
                transparent
            );
            pointer-events: none;
        }

        .visual-content {
            position: relative;
            z-index: 2;
            max-width: 540px;
            color: #fff;
            animation: fadeUp .8s ease both;
        }

        .visual-tag {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 28px;
            padding: 10px 15px;

            border: 1px solid rgba(255,255,255,.25);
            border-radius: 30px;

            background: rgba(255,255,255,.10);
            backdrop-filter: blur(12px);

            color: rgba(255,255,255,.94);
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 1.5px;
            text-transform: uppercase;
        }

        .visual-tag span {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #d7c2fa;
            box-shadow: 0 0 12px rgba(215,194,250,.7);
        }

        .visual-content h1 {
            margin-bottom: 21px;

            font-family: 'Playfair Display', serif;
            font-size: clamp(42px, 5vw, 68px);
            font-weight: 500;
            line-height: 1.12;
            letter-spacing: -.7px;
        }

        .visual-content h1 span {
            color: #d8c4f0;
            font-style: italic;
        }

        .visual-content p {
            max-width: 420px;
            color: rgba(255,255,255,.77);
            font-size: 14px;
            line-height: 1.95;
        }

        .visual-footer {
            display: flex;
            align-items: center;
            gap: 13px;
            margin-top: 48px;

            color: rgba(255,255,255,.8);
            font-size: 11px;
            font-weight: 500;
            letter-spacing: .5px;
        }

        .visual-footer-line {
            width: 38px;
            height: 1px;
            background: rgba(255,255,255,.7);
        }

        /* =====================================
           RIGHT FORM PANEL
        ===================================== */

        .form-panel {
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;

            padding: 55px 45px;
            background: #fff;
        }

        .auth-content {
            width: 100%;
            max-width: 405px;
            animation: fadeUp .7s ease both;
        }

        /* =====================================
           BRAND
        ===================================== */

        .brand {
            display: inline-flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 53px;
        }

        .brand-mark {
            width: 45px;
            height: 45px;
            display: flex;
            align-items: center;
            justify-content: center;

            border-radius: 11px;
            background: var(--navy);
            color: #fff;

            font-family: 'Playfair Display', serif;
            font-size: 25px;
            font-weight: 600;

            box-shadow: 0 5px 14px rgba(23,36,58,.13);
        }

        .brand-name {
            color: var(--navy);
            font-family: 'Playfair Display', serif;
            font-size: 27px;
            font-weight: 600;
            letter-spacing: -.5px;
        }

        .brand-name span {
            color: var(--purple);
        }

        /* =====================================
           INTRODUCTION
        ===================================== */

        .welcome-text {
            margin-bottom: 31px;
        }

        .welcome-text .eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 9px;

            margin-bottom: 13px;
            color: var(--purple);

            font-size: 10px;
            font-weight: 700;
            letter-spacing: 2px;
            text-transform: uppercase;
        }

        .welcome-text .eyebrow::before {
            content: "";
            width: 22px;
            height: 1px;
            background: var(--purple);
        }

        .welcome-text h2 {
            margin-bottom: 11px;
            color: var(--navy);

            font-family: 'Playfair Display', serif;
            font-size: 36px;
            font-weight: 600;
            line-height: 1.25;
        }

        .welcome-text p {
            color: var(--muted);
            font-size: 13px;
            line-height: 1.8;
        }

        /* =====================================
           ALERTS
        ===================================== */

        .alert {
            display: flex;
            align-items: flex-start;
            gap: 11px;

            padding: 14px 15px;
            margin-bottom: 22px;

            border-radius: 8px;
            font-size: 12px;
            line-height: 1.6;
        }

        .alert-icon {
            flex-shrink: 0;
            font-size: 15px;
            font-weight: 700;
        }

        .alert-success {
            color: #26744e;
            background: #f0faf4;
            border: 1px solid #d1ebda;
        }

        .alert-error {
            color: #b13c45;
            background: #fff4f4;
            border: 1px solid #f2d9db;
        }

        /* =====================================
           FORM
        ===================================== */

        .login-form {
            width: 100%;
        }

        .form-group {
            margin-bottom: 21px;
        }

        .form-group label {
            display: block;
            margin-bottom: 9px;

            color: #39465a;
            font-size: 12px;
            font-weight: 700;
        }

        .input-wrapper {
            position: relative;
        }

        .input-wrapper input {
            width: 100%;
            height: 53px;

            padding: 0 15px;

            border: 1px solid var(--border);
            border-radius: 8px;
            outline: none;

            background: #fff;
            color: var(--text);

            font-family: inherit;
            font-size: 13px;

            transition: border-color .2s, box-shadow .2s, background .2s;
        }

        .input-wrapper input::placeholder {
            color: #a6afbb;
        }

        .input-wrapper input:hover {
            border-color: #cbd0dc;
        }

        .input-wrapper input:focus {
            border-color: var(--purple);
            background: #fff;

            box-shadow: 0 0 0 4px rgba(118,83,166,.09);
        }

        .password-input {
            padding-right: 76px !important;
        }

        .password-toggle {
            position: absolute;
            top: 50%;
            right: 14px;
            transform: translateY(-50%);

            padding: 5px;
            border: none;
            background: transparent;

            color: var(--purple);
            font-size: 11px;
            font-weight: 700;

            cursor: pointer;
        }

        .password-toggle:hover {
            color: var(--purple-dark);
        }

        /* =====================================
           SIGN IN BUTTON
        ===================================== */

        .login-btn {
            width: 100%;
            min-height: 53px;

            display: flex;
            align-items: center;
            justify-content: center;
            gap: 11px;

            margin-top: 5px;
            border: 1px solid var(--navy);
            border-radius: 8px;

            background: var(--navy);
            color: #fff;

            font-family: inherit;
            font-size: 13px;
            font-weight: 700;

            cursor: pointer;

            transition: background .2s, transform .2s, box-shadow .2s;
        }

        .login-btn:hover {
            transform: translateY(-2px);
            border-color: var(--purple);
            background: var(--purple);

            box-shadow: 0 8px 20px rgba(23,36,58,.13);
        }

        .login-btn svg {
            width: 17px;
            height: 17px;
            transition: transform .2s;
        }

        .login-btn:hover svg {
            transform: translateX(3px);
        }

        .login-btn:focus-visible,
        .google-btn:focus-visible,
        .password-toggle:focus-visible,
        .bottom-links a:focus-visible {
            outline: 3px solid rgba(118,83,166,.3);
            outline-offset: 3px;
        }

        /* =====================================
           DIVIDER
        ===================================== */

        .divider {
            display: flex;
            align-items: center;
            gap: 15px;

            margin: 27px 0;

            color: #a0a8b5;
            font-size: 9px;
            font-weight: 700;
            letter-spacing: 1.6px;
        }

        .divider::before,
        .divider::after {
            content: "";
            height: 1px;
            flex: 1;
            background: var(--border);
        }

        /* =====================================
           GOOGLE LOGIN
        ===================================== */

        .google-btn {
            width: 100%;
            min-height: 52px;

            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;

            border: 1px solid var(--border);
            border-radius: 8px;

            background: #fff;
            color: #39465a;

            font-size: 12px;
            font-weight: 700;

            transition: background .2s, border-color .2s, transform .2s;
        }

        .google-btn:hover {
            transform: translateY(-1px);
            border-color: #cbd0dc;
            background: #f9fafc;
        }

        .google-btn img {
            width: 19px;
            height: 19px;
            object-fit: contain;
        }

        /* =====================================
           FOOTER LINKS
        ===================================== */

        .bottom-links {
            margin-top: 29px;
            text-align: center;
        }

        .bottom-links p {
            margin-bottom: 12px;
            color: #8993a2;
            font-size: 12px;
        }

        .bottom-links a {
            color: var(--purple);
            font-weight: 700;
            transition: color .2s;
        }

        .bottom-links a:hover {
            color: var(--purple-dark);
            text-decoration: underline;
        }

        .back-home {
            display: inline-flex;
            align-items: center;
            gap: 7px;

            margin-top: 17px;

            color: #8b95a3 !important;
            font-size: 11px;
            font-weight: 500 !important;
        }

        .back-home:hover {
            color: var(--navy) !important;
            text-decoration: none !important;
        }

        .copyright {
            margin-top: 37px;
            color: #a0a8b5;
            text-align: center;
            font-size: 10px;
        }

        /* =====================================
           ANIMATION
        ===================================== */

        @keyframes fadeUp {
            from {
                opacity: 0;
                transform: translateY(15px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* =====================================
           RESPONSIVE
        ===================================== */

        @media (max-width: 1050px) {

            .auth-layout {
                grid-template-columns: .9fr 1.1fr;
            }

            .visual-panel {
                padding: 40px;
            }

            .form-panel {
                padding: 45px 30px;
            }

            .visual-content h1 {
                font-size: 47px;
            }

        }

        @media (max-width: 760px) {

            .auth-layout {
                grid-template-columns: 1fr;
            }

            .visual-panel {
                display: none;
            }

            .form-panel {
                min-height: 100vh;
                padding: 38px 25px;
            }

            .auth-content {
                max-width: 430px;
            }

            .brand {
                margin-bottom: 43px;
            }

            .welcome-text h2 {
                font-size: 34px;
            }

            .copyright {
                margin-top: 32px;
            }

        }

        @media (max-width: 380px) {

            .form-panel {
                padding: 30px 19px;
            }

            .welcome-text h2 {
                font-size: 30px;
            }

            .brand-name {
                font-size: 24px;
            }

        }

        @media (prefers-reduced-motion: reduce) {

            *,
            *::before,
            *::after {
                animation-duration: .01ms !important;
                transition-duration: .01ms !important;
                scroll-behavior: auto !important;
            }

        }

    </style>

</head>

<body>

<div class="auth-layout">

    <!-- =================================
         LEFT VISUAL PANEL
    ================================== -->

    <section class="visual-panel">

        <div class="visual-content">

            <div class="visual-tag">
                <span></span>
                The HotelLux Experience
            </div>

            <h1>
                Stay somewhere<br>
                <span>extraordinary.</span>
            </h1>

            <p>
                Discover exceptional comfort, thoughtful hospitality
                and memorable stays. Your next experience begins
                with HotelLux.
            </p>

            <div class="visual-footer">

                <span class="visual-footer-line"></span>

                Comfort. Elegance. Hospitality.

            </div>

        </div>

    </section>


    <!-- =================================
         RIGHT LOGIN PANEL
    ================================== -->

    <main class="form-panel">

        <div class="auth-content">


            <!-- BRAND -->

            <a href="../index.php" class="brand">

                <div class="brand-mark">H</div>

                <div class="brand-name">
                    Hotel<span>Lux</span>
                </div>

            </a>


            <!-- INTRODUCTION -->

            <div class="welcome-text">

                <div class="eyebrow">
                    Welcome Back
                </div>

                <h2>Sign in to your account</h2>

                <p>
                    Access your account to manage your reservations
                    and continue your HotelLux experience.
                </p>

            </div>


            <!-- SUCCESS MESSAGE -->

            <?php if ($success): ?>

                <div class="alert alert-success" id="successMsg" role="status">

                    <span class="alert-icon">✓</span>

                    <span>
                        <?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?>
                    </span>

                </div>

            <?php endif; ?>


            <!-- ERROR MESSAGE -->

            <?php if ($error): ?>

                <div class="alert alert-error" role="alert">

                    <span class="alert-icon">!</span>

                    <span>
                        <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
                    </span>

                </div>

            <?php endif; ?>


            <!-- LOGIN FORM -->

            <form
                action="/hotel-booking/auth/login_process.php"
                method="POST"
                class="login-form"
            >

                <div class="form-group">

                    <label for="email">
                        Email Address
                    </label>

                    <div class="input-wrapper">

                        <input
                            type="email"
                            id="email"
                            name="email"
                            placeholder="Enter your email address"
                            autocomplete="email"
                            maxlength="150"
                            required
                        >

                    </div>

                </div>


                <div class="form-group">

                    <label for="password">
                        Password
                    </label>

                    <div class="input-wrapper">

                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="password-input"
                            placeholder="Enter your password"
                            autocomplete="current-password"
                            required
                        >

                        <button
                            type="button"
                            class="password-toggle"
                            id="togglePassword"
                            aria-label="Show password"
                            aria-controls="password"
                            aria-pressed="false"
                        >
                            Show
                        </button>

                    </div>

                </div>


                <button type="submit" class="login-btn">

                    Sign In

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

                </button>

            </form>


            <!-- DIVIDER -->

            <div class="divider">
                OR CONTINUE WITH
            </div>


            <!-- GOOGLE AUTHENTICATION -->

            <a href="google_auth.php" class="google-btn">

                <img
                    src="https://cdn-icons-png.flaticon.com/512/281/281764.png"
                    alt=""
                >

                Continue with Google

            </a>


            <!-- ACCOUNT LINKS -->

            <div class="bottom-links">

                <p>
                    Don't have an account?
                    <a href="register.php">Create an account</a>
                </p>

                <a href="../index.php" class="back-home">
                    ← Back to HotelLux homepage
                </a>

            </div>


            <!-- COPYRIGHT -->

            <div class="copyright">

                © <?php echo date('Y'); ?> HotelLux.
                All rights reserved.

            </div>

        </div>

    </main>

</div>


<script>

    // =====================================
    // SHOW / HIDE PASSWORD
    // =====================================

    const passwordInput = document.getElementById('password');
    const togglePassword = document.getElementById('togglePassword');

    togglePassword.addEventListener('click', function () {

        const isHidden = passwordInput.type === 'password';

        passwordInput.type = isHidden ? 'text' : 'password';

        this.textContent = isHidden ? 'Hide' : 'Show';

        this.setAttribute(
            'aria-label',
            isHidden ? 'Hide password' : 'Show password'
        );

        this.setAttribute(
            'aria-pressed',
            isHidden ? 'true' : 'false'
        );

    });


    // =====================================
    // AUTO-HIDE SUCCESS MESSAGE
    // =====================================

    setTimeout(function () {

        const message = document.getElementById('successMsg');

        if (message) {

            message.style.transition = 'opacity .4s ease';
            message.style.opacity = '0';

            setTimeout(function () {
                message.remove();
            }, 400);

        }

    }, 4000);

</script>

</body>
</html>