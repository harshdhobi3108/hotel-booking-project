<?php
session_start();

if (isset($_SESSION['user_email'])) {
    header("Location: ../index.php");
    exit();
}

$error = "";

if (isset($_GET['error'])) {
    $error = "Something went wrong. Please check your details and try again.";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Create Account | HotelLux</title>
    <meta name="description" content="Create your HotelLux account and discover a better hotel booking experience.">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">

    <style>
        :root {
            --navy: #111827;
            --navy-light: #1e293b;
            --purple: #7651c9;
            --purple-dark: #6040ae;
            --text: #202334;
            --muted: #85899a;
            --border: #e8e8ef;
            --background: #f7f7fa;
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

        .auth-layout {
            min-height: 100vh;
            display: grid;
            grid-template-columns: 1fr 1fr;
        }

        /* LEFT IMAGE PANEL */

        .visual-panel {
            position: relative;
            min-height: 100vh;
            background:
                linear-gradient(
                    180deg,
                    rgba(10, 16, 30, 0.18) 0%,
                    rgba(10, 16, 30, 0.45) 45%,
                    rgba(10, 16, 30, 0.90) 100%
                ),
                url('/hotel-booking/assets/images/hotel.jpg') center/cover no-repeat;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: 48px 55px;
            color: #fff;
        }

        .brand {
            display: inline-flex;
            align-items: center;
            gap: 12px;
            color: #fff;
            text-decoration: none;
        }

        .brand-mark {
            width: 42px;
            height: 42px;
            border: 1px solid rgba(255,255,255,.65);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Playfair Display', serif;
            font-size: 24px;
        }

        .brand-name {
            font-family: 'Playfair Display', serif;
            font-size: 25px;
            letter-spacing: .3px;
        }

        .visual-content {
            max-width: 490px;
            padding-bottom: 35px;
        }

        .eyebrow {
            display: inline-block;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 2.5px;
            text-transform: uppercase;
            color: #d9c8ff;
            margin-bottom: 22px;
        }

        .visual-content h1 {
            font-family: 'Playfair Display', serif;
            font-size: clamp(38px, 4.2vw, 59px);
            font-weight: 500;
            line-height: 1.15;
            margin-bottom: 22px;
        }

        .visual-content p {
            max-width: 410px;
            color: rgba(255,255,255,.78);
            font-size: 15px;
            line-height: 1.9;
        }

        .visual-footer {
            font-size: 12px;
            color: rgba(255,255,255,.65);
            letter-spacing: .3px;
        }

        /* RIGHT FORM PANEL */

        .form-panel {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 45px 35px;
            background: #fff;
        }

        .form-container {
            width: 100%;
            max-width: 430px;
            animation: appear .55s ease both;
        }

        @keyframes appear {
            from {
                opacity: 0;
                transform: translateY(15px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .mobile-brand {
            display: none;
        }

        .form-heading {
            margin-bottom: 30px;
        }

        .form-heading .eyebrow {
            color: var(--purple);
            margin-bottom: 12px;
        }

        .form-heading h2 {
            font-family: 'Playfair Display', serif;
            font-size: 38px;
            font-weight: 600;
            color: var(--navy);
            margin-bottom: 10px;
        }

        .form-heading p {
            color: var(--muted);
            font-size: 14px;
            line-height: 1.7;
        }

        .error-message {
            padding: 13px 15px;
            border: 1px solid #f3caca;
            background: #fff5f5;
            color: #bd3838;
            border-radius: 9px;
            font-size: 13px;
            margin-bottom: 20px;
            line-height: 1.5;
        }

        .form-group {
            margin-bottom: 17px;
        }

        .form-group label {
            display: block;
            color: #343849;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .input-wrap {
            position: relative;
        }

        .form-group input {
            width: 100%;
            height: 51px;
            padding: 0 15px;
            border: 1px solid var(--border);
            border-radius: 9px;
            background: #fff;
            color: var(--text);
            font-family: 'DM Sans', sans-serif;
            font-size: 14px;
            outline: none;
            transition: border-color .2s, box-shadow .2s;
        }

        .form-group input::placeholder {
            color: #b0b2bd;
        }

        .form-group input:focus {
            border-color: var(--purple);
            box-shadow: 0 0 0 3px rgba(118,81,201,.10);
        }

        .password-input {
            padding-right: 65px !important;
        }

        .toggle-password {
            position: absolute;
            right: 13px;
            top: 50%;
            transform: translateY(-50%);
            border: none;
            background: transparent;
            color: var(--purple);
            font-family: inherit;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
        }

        .password-hint {
            margin-top: 7px;
            font-size: 11px;
            color: var(--muted);
        }

        .submit-btn {
            width: 100%;
            height: 52px;
            margin-top: 8px;
            border: none;
            border-radius: 9px;
            background: var(--purple);
            color: #fff;
            font-family: 'DM Sans', sans-serif;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            transition: background .2s, transform .2s, box-shadow .2s;
        }

        .submit-btn:hover {
            background: var(--purple-dark);
            transform: translateY(-1px);
            box-shadow: 0 8px 20px rgba(96,64,174,.2);
        }

        .divider {
            display: flex;
            align-items: center;
            gap: 14px;
            margin: 24px 0;
            color: #a0a2ad;
            font-size: 11px;
            font-weight: 600;
            letter-spacing: 1px;
        }

        .divider::before,
        .divider::after {
            content: "";
            flex: 1;
            height: 1px;
            background: var(--border);
        }

        .google-btn {
            height: 51px;
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 11px;
            border: 1px solid var(--border);
            border-radius: 9px;
            text-decoration: none;
            color: #343849;
            font-size: 13px;
            font-weight: 600;
            transition: background .2s, border-color .2s;
        }

        .google-btn:hover {
            background: #faf9fd;
            border-color: #cfc3e9;
        }

        .google-btn img {
            width: 19px;
            height: 19px;
            object-fit: contain;
        }

        .login-link {
            text-align: center;
            margin-top: 26px;
            font-size: 13px;
            color: var(--muted);
        }

        .login-link a {
            color: var(--purple);
            text-decoration: none;
            font-weight: 700;
        }

        .login-link a:hover {
            text-decoration: underline;
        }

        .form-legal {
            margin-top: 24px;
            text-align: center;
            color: #a0a2ad;
            font-size: 11px;
            line-height: 1.7;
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
                padding: 35px 25px;
            }

            .visual-content h1 {
                font-size: 42px;
            }
        }

        @media (max-width: 650px) {
            .auth-layout {
                display: block;
                min-height: 100vh;
            }

            .visual-panel {
                display: none;
            }

            .form-panel {
                min-height: 100vh;
                padding: 35px 23px;
                align-items: flex-start;
            }

            .form-container {
                max-width: 430px;
                margin: 0 auto;
            }

            .mobile-brand {
                display: flex;
                align-items: center;
                gap: 10px;
                margin-bottom: 42px;
                color: var(--navy);
                text-decoration: none;
            }

            .mobile-brand .brand-mark {
                border-color: #ded6ed;
                color: var(--purple);
            }

            .mobile-brand .brand-name {
                color: var(--navy);
            }

            .form-heading h2 {
                font-size: 34px;
            }
        }

        @media (max-width: 380px) {
            .form-panel {
                padding: 28px 17px;
            }

            .form-heading h2 {
                font-size: 30px;
            }

            .mobile-brand {
                margin-bottom: 32px;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: .01ms !important;
                transition-duration: .01ms !important;
            }
        }
    </style>
</head>

<body>

<div class="auth-layout">

    <!-- LEFT VISUAL SECTION -->
    <section class="visual-panel">

        <a href="../index.php" class="brand">
            <span class="brand-mark">H</span>
            <span class="brand-name">HotelLux</span>
        </a>

        <div class="visual-content">
            <span class="eyebrow">A better way to stay</span>

            <h1>Your next memorable stay starts here.</h1>

            <p>
                Create your HotelLux account and discover thoughtfully
                selected spaces, effortless reservations and a more
                comfortable way to travel.
            </p>
        </div>

        <div class="visual-footer">
            © <?php echo date("Y"); ?> HotelLux. All rights reserved.
        </div>

    </section>


    <!-- RIGHT REGISTRATION SECTION -->
    <main class="form-panel">

        <div class="form-container">

            <a href="../index.php" class="mobile-brand">
                <span class="brand-mark">H</span>
                <span class="brand-name">HotelLux</span>
            </a>

            <div class="form-heading">
                <span class="eyebrow">JOIN HOTEL LUX</span>

                <h2>Create your account</h2>

                <p>
                    Enter your details below to get started with
                    your HotelLux experience.
                </p>
            </div>

            <?php if ($error): ?>
                <div class="error-message" role="alert">
                    <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>


            <form action="/hotel-booking/auth/register_process.php" method="POST">

                <div class="form-group">
                    <label for="name">Full name</label>

                    <input
                        type="text"
                        id="name"
                        name="name"
                        placeholder="Enter your full name"
                        autocomplete="name"
                        maxlength="150"
                        required
                    >
                </div>


                <div class="form-group">
                    <label for="email">Email address</label>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        placeholder="you@example.com"
                        autocomplete="email"
                        required
                    >
                </div>


                <div class="form-group">
                    <label for="password">Password</label>

                    <div class="input-wrap">
                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="password-input"
                            placeholder="Enter your password"
                            autocomplete="new-password"
                            required
                        >

                        <button
                            type="button"
                            class="toggle-password"
                            data-target="password"
                            aria-label="Show password"
                        >Show</button>
                    </div>

                    <p class="password-hint">
                        Use a strong password that you don't use elsewhere.
                    </p>
                </div>


                <div class="form-group">
                    <label for="confirm_password">Confirm password</label>

                    <div class="input-wrap">
                        <input
                            type="password"
                            id="confirm_password"
                            name="confirm_password"
                            class="password-input"
                            placeholder="Re-enter your password"
                            autocomplete="new-password"
                            required
                        >

                        <button
                            type="button"
                            class="toggle-password"
                            data-target="confirm_password"
                            aria-label="Show confirm password"
                        >Show</button>
                    </div>
                </div>


                <button type="submit" class="submit-btn">
                    Create Account
                </button>

            </form>


            <div class="divider">
                <span>OR CONTINUE WITH</span>
            </div>


            <a href="google_auth.php" class="google-btn">
                <img
                    src="https://cdn-icons-png.flaticon.com/512/281/281764.png"
                    alt=""
                >
                Continue with Google
            </a>


            <div class="login-link">
                Already have an account?
                <a href="login.php">Sign in</a>
            </div>


            <div class="form-legal">
                By creating an account, you agree to use HotelLux
                responsibly and provide accurate account information.
            </div>

        </div>

    </main>

</div>


<script>
document.querySelectorAll('.toggle-password').forEach(function(button) {
    button.addEventListener('click', function() {
        const input = document.getElementById(this.dataset.target);

        if (!input) return;

        const isPassword = input.type === 'password';

        input.type = isPassword ? 'text' : 'password';
        this.textContent = isPassword ? 'Hide' : 'Show';
        this.setAttribute(
            'aria-label',
            isPassword ? 'Hide password' : 'Show password'
        );
    });
});
</script>

</body>
</html>