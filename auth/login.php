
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
$error = isset($_GET['error']) ? "Invalid email or password!" : "";
$success = isset($_GET['success']) ? "Registration successful! Please log in to continue." : "";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Sign In | HotelLux</title>

    <meta name="description" content="Sign in to your HotelLux account to manage your hotel reservations and enjoy a seamless stay experience.">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">

    <style>
        :root {
            --navy: #17243a;
            --navy-light: #263750;
            --purple: #7653a6;
            --purple-dark: #604087;
            --text: #263247;
            --muted: #8490a2;
            --border: #e6e9ef;
            --background: #f5f6f9;
            --white: #ffffff;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            font-family: 'DM Sans', sans-serif;
            background: var(--background);
            color: var(--text);
        }

        a {
            text-decoration: none;
        }

        .auth-layout {
            min-height: 100vh;
            display: grid;
            grid-template-columns: 1.05fr 0.95fr;
        }

        /* LEFT VISUAL PANEL */

        .visual-panel {
            position: relative;
            min-height: 100vh;
            overflow: hidden;
            display: flex;
            align-items: flex-end;
            padding: 65px;
            color: white;
            background:
                linear-gradient(
                    180deg,
                    rgba(14, 25, 42, 0.12) 0%,
                    rgba(14, 25, 42, 0.35) 40%,
                    rgba(14, 25, 42, 0.88) 100%
                ),
                url('/hotel-booking/assets/images/hotel.jpg') center/cover no-repeat,
                var(--navy);
        }

        .visual-content {
            position: relative;
            z-index: 2;
            max-width: 520px;
        }

        .visual-tag {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            padding: 9px 14px;
            border: 1px solid rgba(255,255,255,0.3);
            border-radius: 30px;
            background: rgba(255,255,255,0.12);
            backdrop-filter: blur(10px);
            font-size: 11px;
            font-weight: 600;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            margin-bottom: 25px;
        }

        .visual-tag span {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: #d8c0ff;
        }

        .visual-content h1 {
            font-family: 'Playfair Display', serif;
            font-size: clamp(38px, 4.5vw, 62px);
            font-weight: 500;
            line-height: 1.13;
            margin-bottom: 20px;
        }

        .visual-content p {
            max-width: 420px;
            color: rgba(255,255,255,0.78);
            font-size: 15px;
            line-height: 1.8;
        }

        .visual-footer {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-top: 45px;
            color: rgba(255,255,255,0.8);
            font-size: 12px;
        }

        .visual-footer-line {
            width: 35px;
            height: 1px;
            background: rgba(255,255,255,0.65);
        }

        /* RIGHT LOGIN PANEL */

        .form-panel {
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 55px 35px;
            background: #fff;
        }

        .auth-content {
            width: 100%;
            max-width: 410px;
        }

        .brand {
            display: inline-flex;
            align-items: center;
            gap: 11px;
            margin-bottom: 55px;
        }

        .brand-mark {
            width: 42px;
            height: 42px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 11px;
            background: var(--navy);
            color: white;
            font-family: 'Playfair Display', serif;
            font-size: 23px;
        }

        .brand-name {
            font-family: 'Playfair Display', serif;
            font-size: 25px;
            font-weight: 600;
            color: var(--navy);
        }

        .brand-name span {
            color: var(--purple);
        }

        .welcome-text {
            margin-bottom: 34px;
        }

        .welcome-text .eyebrow {
            color: var(--purple);
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 2px;
            text-transform: uppercase;
            margin-bottom: 12px;
        }

        .welcome-text h2 {
            font-family: 'Playfair Display', serif;
            font-size: 38px;
            font-weight: 600;
            color: var(--navy);
            margin-bottom: 10px;
        }

        .welcome-text p {
            color: var(--muted);
            font-size: 14px;
            line-height: 1.7;
        }

        /* ALERTS */

        .alert {
            padding: 13px 15px;
            border-radius: 9px;
            margin-bottom: 22px;
            font-size: 13px;
            line-height: 1.5;
        }

        .alert-success {
            color: #24764d;
            background: #effaf4;
            border: 1px solid #ccebd8;
        }

        .alert-error {
            color: #b33b42;
            background: #fff3f3;
            border: 1px solid #f3d3d5;
        }

        /* FORM */

        .form-group {
            margin-bottom: 21px;
        }

        .form-group label {
            display: block;
            margin-bottom: 9px;
            color: #39465a;
            font-size: 13px;
            font-weight: 600;
        }

        .input-wrapper {
            position: relative;
        }

        .input-wrapper input {
            width: 100%;
            height: 52px;
            padding: 0 15px;
            border: 1px solid var(--border);
            border-radius: 9px;
            outline: none;
            background: #fff;
            color: var(--text);
            font-family: inherit;
            font-size: 14px;
            transition: border-color 0.2s, box-shadow 0.2s;
        }

        .input-wrapper input::placeholder {
            color: #a4adba;
        }

        .input-wrapper input:focus {
            border-color: var(--purple);
            box-shadow: 0 0 0 3px rgba(118, 83, 166, 0.10);
        }

        .password-input {
            padding-right: 75px !important;
        }

        .password-toggle {
            position: absolute;
            top: 50%;
            right: 14px;
            transform: translateY(-50%);
            border: none;
            background: transparent;
            color: var(--purple);
            font-family: inherit;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
        }

        /* LOGIN BUTTON */

        .login-btn {
            width: 100%;
            height: 52px;
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 10px;
            border: none;
            border-radius: 9px;
            background: var(--navy);
            color: #fff;
            font-family: inherit;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.2s, transform 0.2s, box-shadow 0.2s;
        }

        .login-btn:hover {
            background: var(--navy-light);
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(23, 36, 58, 0.16);
        }

        .login-btn svg {
            width: 17px;
            height: 17px;
        }

        /* DIVIDER */

        .divider {
            display: flex;
            align-items: center;
            gap: 15px;
            margin: 27px 0;
            color: #a2aab7;
            font-size: 11px;
            font-weight: 600;
            letter-spacing: 1px;
        }

        .divider::before,
        .divider::after {
            content: "";
            height: 1px;
            flex: 1;
            background: var(--border);
        }

        /* GOOGLE BUTTON */

        .google-btn {
            width: 100%;
            min-height: 51px;
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 12px;
            border: 1px solid var(--border);
            border-radius: 9px;
            background: white;
            color: #354154;
            font-size: 13px;
            font-weight: 600;
            transition: background 0.2s, border-color 0.2s;
        }

        .google-btn:hover {
            background: #f8f9fb;
            border-color: #cbd1dc;
        }

        .google-btn img {
            width: 19px;
            height: 19px;
            object-fit: contain;
        }

        /* BOTTOM LINKS */

        .bottom-links {
            margin-top: 30px;
            text-align: center;
        }

        .bottom-links p {
            color: #8490a2;
            font-size: 13px;
            margin-bottom: 13px;
        }

        .bottom-links a {
            color: var(--purple);
            font-weight: 600;
        }

        .bottom-links a:hover {
            color: var(--purple-dark);
            text-decoration: underline;
        }

        .back-home {
            display: inline-block;
            margin-top: 30px;
            color: #8490a2;
            font-size: 12px;
            transition: color 0.2s;
        }

        .back-home:hover {
            color: var(--navy);
        }

        .copyright {
            margin-top: 42px;
            color: #a0a8b5;
            text-align: center;
            font-size: 11px;
        }

        /* RESPONSIVE */

        @media (max-width: 900px) {
            .auth-layout {
                grid-template-columns: 0.85fr 1.15fr;
            }

            .visual-panel {
                padding: 35px;
            }

            .form-panel {
                padding: 45px 28px;
            }

            .visual-content h1 {
                font-size: 42px;
            }
        }

        @media (max-width: 680px) {
            .auth-layout {
                display: block;
            }

            .visual-panel {
                display: none;
            }

            .form-panel {
                min-height: 100vh;
                padding: 35px 24px;
            }

            .auth-content {
                max-width: 430px;
            }

            .brand {
                margin-bottom: 42px;
            }

            .welcome-text h2 {
                font-size: 34px;
            }

            .copyright {
                margin-top: 35px;
            }
        }

        @media (max-width: 380px) {
            .form-panel {
                padding: 28px 18px;
            }

            .welcome-text h2 {
                font-size: 30px;
            }

            .brand-name {
                font-size: 23px;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            *,
            *::before,
            *::after {
                scroll-behavior: auto !important;
                transition-duration: 0.01ms !important;
            }
        }
    </style>
</head>

<body>

<div class="auth-layout">

    <!-- LEFT IMAGE PANEL -->
    <section class="visual-panel">

        <div class="visual-content">

            <div class="visual-tag">
                <span></span>
                A refined hotel experience
            </div>

            <h1>Stay somewhere<br>extraordinary.</h1>

            <p>
                Discover exceptional comfort, thoughtful hospitality
                and memorable stays. Your next experience begins with HotelLux.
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
            <a href="../index.php" class="brand">
                <div class="brand-mark">H</div>

                <div class="brand-name">
                    Hotel<span>Lux</span>
                </div>
            </a>


            <!-- HEADING -->
            <div class="welcome-text">

                <div class="eyebrow">Welcome Back</div>

                <h2>Sign in to your account</h2>

                <p>
                    Enter your details to access your account
                    and manage your reservations.
                </p>

            </div>


            <!-- SUCCESS MESSAGE -->
            <?php if ($success): ?>
                <div class="alert alert-success" id="successMsg" role="status">
                    <?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>


            <!-- ERROR MESSAGE -->
            <?php if ($error): ?>
                <div class="alert alert-error" role="alert">
                    <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>


            <!-- LOGIN FORM -->
            <form action="/hotel-booking/auth/login_process.php" method="POST">

                <div class="form-group">

                    <label for="email">Email Address</label>

                    <div class="input-wrapper">
                        <input
                            type="email"
                            id="email"
                            name="email"
                            placeholder="Enter your email address"
                            autocomplete="email"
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
                        >
                            Show
                        </button>

                    </div>

                </div>


                <button type="submit" class="login-btn">

                    Sign In

                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                         stroke-width="2" stroke-linecap="round"
                         stroke-linejoin="round" aria-hidden="true">
                        <path d="M5 12h14"></path>
                        <path d="m12 5 7 7-7 7"></path>
                    </svg>

                </button>

            </form>


            <!-- DIVIDER -->
            <div class="divider">OR CONTINUE WITH</div>


            <!-- GOOGLE LOGIN -->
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

                <p>
                    <a href="#">Forgot your password?</a>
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
    // Show / hide password
    const passwordInput = document.getElementById('password');
    const togglePassword = document.getElementById('togglePassword');

    togglePassword.addEventListener('click', function () {

        const isPassword = passwordInput.type === 'password';

        passwordInput.type = isPassword ? 'text' : 'password';

        this.textContent = isPassword ? 'Hide' : 'Show';

        this.setAttribute(
            'aria-label',
            isPassword ? 'Hide password' : 'Show password'
        );

    });


    // Automatically hide success message
    setTimeout(function () {

        const message = document.getElementById('successMsg');

        if (message) {
            message.style.transition = 'opacity 0.4s ease';
            message.style.opacity = '0';

            setTimeout(function () {
                message.remove();
            }, 400);
        }

    }, 3500);
</script>

</body>
</html>
