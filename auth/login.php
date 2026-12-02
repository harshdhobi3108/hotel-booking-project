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
        :root {
            --lux-navy: #17243a;
            --lux-navy-deep: #101b2d;
            --lux-purple: #7653a6;
            --lux-purple-dark: #62428e;
            --lux-text: #263449;
            --lux-muted: #788496;
            --lux-border: #e7eaf0;
            --lux-background: #f5f6f8;
            --lux-white: #ffffff;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        html {
            min-height: 100%;
            scroll-behavior: smooth;
        }

        body {
            min-height: 100vh;
            font-family: 'DM Sans', sans-serif;
            color: var(--lux-text);
            background: var(--lux-background);
        }

        a {
            color: inherit;
            text-decoration: none;
        }

        button,
        input {
            font: inherit;
        }

        button,
        a {
            -webkit-tap-highlight-color: transparent;
        }

        /* =====================================
           PAGE LAYOUT
        ===================================== */

        .auth-layout {
            min-height: 100vh;
            display: grid;
            grid-template-columns: minmax(0, 1.05fr) minmax(420px, .95fr);
            background: var(--lux-white);
        }

        /* =====================================
           LEFT IMAGE PANEL
        ===================================== */

        .visual-panel {
            position: relative;
            min-height: 100vh;
            display: flex;
            align-items: flex-end;
            padding: clamp(35px, 5.5vw, 82px);
            overflow: hidden;
            isolation: isolate;

            background:
                linear-gradient(
                    180deg,
                    rgba(13, 23, 39, .08) 0%,
                    rgba(13, 23, 39, .22) 36%,
                    rgba(13, 23, 39, .88) 100%
                ),
                linear-gradient(
                    90deg,
                    rgba(13, 23, 39, .25),
                    transparent 75%
                ),
                url('/hotel-booking/assets/images/hotel.jpg')
                center / cover no-repeat,
                var(--lux-navy);
        }

        .visual-panel::after {
            position: absolute;
            inset: 24px;
            z-index: -1;
            border: 1px solid rgba(255, 255, 255, .18);
            content: "";
            pointer-events: none;
        }

        .visual-content {
            position: relative;
            z-index: 1;
            width: 100%;
            max-width: 560px;
            color: #fff;
            animation: fadeUp .7s ease both;
        }

        .visual-tag {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 27px;
            padding: 10px 14px;
            border: 1px solid rgba(255, 255, 255, .25);
            border-radius: 3px;
            background: rgba(255, 255, 255, .09);
            color: rgba(255, 255, 255, .92);
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 1.8px;
            text-transform: uppercase;
            backdrop-filter: blur(10px);
        }

        .visual-tag span {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: #d8c4f0;
        }

        .visual-content h1 {
            max-width: 620px;
            margin-bottom: 22px;
            font-family: 'Playfair Display', Georgia, serif;
            font-size: clamp(42px, 5.1vw, 72px);
            font-weight: 500;
            line-height: 1.1;
            letter-spacing: -1.3px;
        }

        .visual-content h1 span {
            color: #d8c4f0;
            font-style: italic;
        }

        .visual-content p {
            max-width: 440px;
            color: rgba(255, 255, 255, .78);
            font-size: 14px;
            line-height: 1.9;
        }

        .visual-footer {
            display: flex;
            align-items: center;
            gap: 13px;
            margin-top: 42px;
            color: rgba(255, 255, 255, .78);
            font-size: 10px;
            font-weight: 600;
            letter-spacing: 1.2px;
            text-transform: uppercase;
        }

        .visual-footer-line {
            width: 38px;
            height: 1px;
            background: rgba(255, 255, 255, .7);
        }

        /* =====================================
           RIGHT FORM PANEL
        ===================================== */

        .form-panel {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 55px clamp(28px, 5vw, 76px);
            background: #fff;
        }

        .auth-content {
            width: 100%;
            max-width: 410px;
            animation: fadeUp .65s ease both;
        }

        /* =====================================
           BRAND
        ===================================== */

        .brand {
            display: inline-flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 48px;
        }

        .brand-mark {
            width: 44px;
            height: 44px;
            display: grid;
            place-items: center;
            border: 1px solid rgba(118, 83, 166, .25);
            background: var(--lux-navy);
            color: #fff;
            font-family: 'Playfair Display', Georgia, serif;
            font-size: 24px;
            font-weight: 600;
        }

        .brand-name {
            color: var(--lux-navy);
            font-family: 'Playfair Display', Georgia, serif;
            font-size: 27px;
            font-weight: 600;
            letter-spacing: -.6px;
        }

        .brand-name span {
            color: var(--lux-purple);
        }

        /* =====================================
           INTRODUCTION
        ===================================== */

        .welcome-text {
            margin-bottom: 29px;
        }

        .eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            margin-bottom: 13px;
            color: var(--lux-purple);
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 2px;
            text-transform: uppercase;
        }

        .eyebrow::before {
            width: 22px;
            height: 1px;
            background: var(--lux-purple);
            content: "";
        }

        .welcome-text h2 {
            margin-bottom: 11px;
            color: var(--lux-navy);
            font-family: 'Playfair Display', Georgia, serif;
            font-size: clamp(30px, 3vw, 37px);
            font-weight: 600;
            line-height: 1.25;
            letter-spacing: -.5px;
        }

        .welcome-text p {
            color: var(--lux-muted);
            font-size: 13px;
            line-height: 1.85;
        }

        /* =====================================
           ALERTS
        ===================================== */

        .alert {
            display: flex;
            align-items: flex-start;
            gap: 11px;
            margin-bottom: 20px;
            padding: 13px 15px;
            border-radius: 4px;
            font-size: 12px;
            line-height: 1.65;
        }

        .alert-icon {
            flex-shrink: 0;
            font-size: 14px;
            font-weight: 700;
        }

        .alert-success {
            border: 1px solid #d5eadc;
            background: #f3faf5;
            color: #28734d;
        }

        .alert-error {
            border: 1px solid #f0d8da;
            background: #fff5f5;
            color: #ad3e47;
        }

        /* =====================================
           FORM FIELDS
        ===================================== */

        .login-form {
            width: 100%;
        }

        .form-group {
            margin-bottom: 19px;
        }

        .form-group label {
            display: block;
            margin-bottom: 9px;
            color: #354257;
            font-size: 12px;
            font-weight: 700;
        }

        .input-wrapper {
            position: relative;
        }

        .input-wrapper input {
            width: 100%;
            height: 52px;
            padding: 0 15px;
            border: 1px solid var(--lux-border);
            border-radius: 4px;
            outline: none;
            background: #fff;
            color: var(--lux-text);
            font-family: inherit;
            font-size: 13px;
            transition: border-color .2s ease, box-shadow .2s ease;
        }

        .input-wrapper input::placeholder {
            color: #a1aab7;
        }

        .input-wrapper input:hover {
            border-color: #cbd1dc;
        }

        .input-wrapper input:focus {
            border-color: var(--lux-purple);
            box-shadow: 0 0 0 3px rgba(118, 83, 166, .09);
        }

        .password-input {
            padding-right: 75px !important;
        }

        .password-toggle {
            position: absolute;
            top: 50%;
            right: 13px;
            transform: translateY(-50%);
            padding: 5px;
            border: 0;
            background: transparent;
            color: var(--lux-purple);
            font-size: 11px;
            font-weight: 700;
            cursor: pointer;
        }

        .password-toggle:hover {
            color: var(--lux-purple-dark);
        }

        /* =====================================
           SIGN IN BUTTON
        ===================================== */

        .login-btn {
            width: 100%;
            min-height: 52px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 11px;
            margin-top: 5px;
            border: 1px solid var(--lux-navy);
            border-radius: 4px;
            background: var(--lux-navy);
            color: #fff;
            font-family: inherit;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: .4px;
            cursor: pointer;
            transition: background .2s ease, border-color .2s ease, transform .2s ease;
        }

        .login-btn:hover {
            transform: translateY(-1px);
            border-color: var(--lux-purple);
            background: var(--lux-purple);
        }

        .login-btn svg {
            width: 16px;
            height: 16px;
            transition: transform .2s ease;
        }

        .login-btn:hover svg {
            transform: translateX(3px);
        }

        /* =====================================
           GOOGLE SIGN IN
        ===================================== */

        .divider {
            display: flex;
            align-items: center;
            gap: 14px;
            margin: 25px 0;
            color: #9aa3b0;
            font-size: 9px;
            font-weight: 700;
            letter-spacing: 1.5px;
        }

        .divider::before,
        .divider::after {
            flex: 1;
            height: 1px;
            background: var(--lux-border);
            content: "";
        }

        .google-btn {
            width: 100%;
            min-height: 51px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 11px;
            border: 1px solid var(--lux-border);
            border-radius: 4px;
            background: #fff;
            color: #39465a;
            font-size: 12px;
            font-weight: 700;
            transition: background .2s ease, border-color .2s ease;
        }

        .google-btn:hover {
            border-color: #cbd1dc;
            background: #f9fafc;
        }

        .google-btn img {
            width: 18px;
            height: 18px;
            object-fit: contain;
        }

        /* =====================================
           FOOTER LINKS
        ===================================== */

        .bottom-links {
            margin-top: 27px;
            text-align: center;
        }

        .bottom-links p {
            margin-bottom: 12px;
            color: #8993a2;
            font-size: 12px;
        }

        .bottom-links a {
            color: var(--lux-purple);
            font-weight: 700;
            transition: color .2s ease;
        }

        .bottom-links a:hover {
            color: var(--lux-purple-dark);
            text-decoration: underline;
        }

        .back-home {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            margin-top: 15px;
            color: #8b95a3 !important;
            font-size: 11px;
            font-weight: 500 !important;
        }

        .back-home:hover {
            color: var(--lux-navy) !important;
            text-decoration: none !important;
        }

        .copyright {
            margin-top: 31px;
            color: #a0a8b5;
            text-align: center;
            font-size: 10px;
        }

        .login-btn:focus-visible,
        .google-btn:focus-visible,
        .password-toggle:focus-visible,
        .bottom-links a:focus-visible,
        .brand:focus-visible {
            outline: 3px solid rgba(118, 83, 166, .3);
            outline-offset: 3px;
        }

        /* =====================================
           ANIMATION
        ===================================== */

        @keyframes fadeUp {
            from {
                opacity: 0;
                transform: translateY(12px);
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
                grid-template-columns: minmax(0, .9fr) minmax(400px, 1.1fr);
            }

            .visual-panel {
                padding: 42px;
            }

            .visual-content h1 {
                font-size: clamp(42px, 5vw, 54px);
            }

            .form-panel {
                padding: 45px 32px;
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
                margin-bottom: 39px;
            }

            .welcome-text h2 {
                font-size: 33px;
            }

            .copyright {
                margin-top: 29px;
            }
        }

        @media (max-width: 380px) {
            .form-panel {
                padding: 30px 19px;
            }

            .welcome-text h2 {
                font-size: 29px;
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

    <!-- LEFT VISUAL PANEL -->
    <section class="visual-panel" aria-label="HotelLux introduction">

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


    <!-- RIGHT LOGIN PANEL -->
    <main class="form-panel">

        <div class="auth-content">

            <!-- BRAND -->
            <a href="../index.php" class="brand" aria-label="HotelLux homepage">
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
                    <label for="email">Email Address</label>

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
                    <label for="password">Password</label>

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
                © <?php echo date('Y'); ?> HotelLux. All rights reserved.
            </div>

        </div>

    </main>

</div>


<script>
    // SHOW / HIDE PASSWORD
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


    // AUTO-HIDE SUCCESS MESSAGE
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