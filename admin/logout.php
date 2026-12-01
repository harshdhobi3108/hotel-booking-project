
<?php
session_start();

// Clear all session variables
$_SESSION = [];

// Remove session cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// Destroy session
session_unset();
session_destroy();

// Prevent browser from caching protected pages
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");
?>

<!DOCTYPE html>
<html lang="en">
<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Logging Out | HotelLux</title>

    <meta http-equiv="refresh" content="3;url=/hotel-booking/admin/login.php">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <style>

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --navy: #111827;
            --purple: #7565e8;
            --purple-light: #a99dfb;
            --muted: #9ba6b8;
        }

        body {
            min-height: 100vh;
            padding: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'DM Sans', sans-serif;
            background:
                radial-gradient(circle at 15% 15%, rgba(117,101,232,.15), transparent 35%),
                linear-gradient(145deg, #111827, #172033 60%, #252447);
            color: #fff;
        }

        .logout-wrapper {
            width: 100%;
            max-width: 440px;
            text-align: center;
        }

        /* LOGO */

        .brand {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 11px;
            margin-bottom: 35px;
        }

        .brand-icon {
            width: 43px;
            height: 43px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--purple);
            border-radius: 12px;
            font-size: 19px;
            box-shadow: 0 7px 20px rgba(117,101,232,.3);
        }

        .brand-name {
            font-size: 23px;
            font-weight: 800;
            letter-spacing: -.8px;
        }

        .brand-name span {
            color: var(--purple-light);
        }

        /* LOGOUT CARD */

        .logout-card {
            background: rgba(255,255,255,.055);
            border: 1px solid rgba(255,255,255,.10);
            border-radius: 20px;
            padding: 46px 38px;
            backdrop-filter: blur(15px);
            box-shadow: 0 25px 65px rgba(0,0,0,.25);
        }

        .success-icon {
            width: 76px;
            height: 76px;
            margin: 0 auto 27px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            background: rgba(117,101,232,.15);
            border: 1px solid rgba(169,157,251,.25);
            color: #b8adff;
            font-size: 29px;
            animation: appear .6s ease;
        }

        .eyebrow {
            color: var(--purple-light);
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 2px;
            text-transform: uppercase;
            margin-bottom: 13px;
        }

        h1 {
            font-size: 25px;
            font-weight: 800;
            letter-spacing: -.6px;
            margin-bottom: 12px;
        }

        .description {
            color: #aeb8c9;
            font-size: 13px;
            line-height: 1.8;
            max-width: 290px;
            margin: 0 auto;
        }

        /* LOADER */

        .loader-area {
            margin: 30px auto 24px;
        }

        .loader {
            width: 38px;
            height: 38px;
            margin: 0 auto 12px;
            border: 3px solid rgba(255,255,255,.12);
            border-top-color: var(--purple-light);
            border-radius: 50%;
            animation: spin .8s linear infinite;
        }

        .redirect-text {
            color: #929db0;
            font-size: 11px;
        }

        /* BUTTON */

        .login-button {
            width: 100%;
            min-height: 49px;
            margin-top: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            background: var(--purple);
            color: #fff;
            text-decoration: none;
            border-radius: 9px;
            font-size: 13px;
            font-weight: 700;
            transition: .25s ease;
        }

        .login-button:hover {
            background: #6554d9;
            transform: translateY(-2px);
            box-shadow: 0 9px 22px rgba(117,101,232,.25);
        }

        /* SECURITY NOTE */

        .security-note {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
            color: #8290a5;
            font-size: 11px;
            margin-top: 25px;
        }

        .security-note i {
            color: #6bc49a;
        }

        .footer {
            margin-top: 27px;
            color: #68768b;
            font-size: 10px;
        }

        @keyframes spin {
            to {
                transform: rotate(360deg);
            }
        }

        @keyframes appear {
            from {
                opacity: 0;
                transform: scale(.75);
            }
            to {
                opacity: 1;
                transform: scale(1);
            }
        }

        /* RESPONSIVE */

        @media (max-width: 480px) {

            body {
                padding: 16px;
            }

            .brand {
                margin-bottom: 27px;
            }

            .logout-card {
                padding: 38px 23px;
                border-radius: 16px;
            }

            h1 {
                font-size: 22px;
            }

            .success-icon {
                width: 68px;
                height: 68px;
                font-size: 25px;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: .01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: .01ms !important;
            }
        }

    </style>

</head>

<body>

<div class="logout-wrapper">

    <!-- BRAND -->

    <div class="brand">

        <div class="brand-icon">
            <i class="fa-solid fa-hotel"></i>
        </div>

        <div class="brand-name">
            Hotel<span>Lux</span>
        </div>

    </div>


    <!-- LOGOUT CARD -->

    <div class="logout-card">

        <div class="success-icon">
            <i class="fa-solid fa-check"></i>
        </div>

        <div class="eyebrow">
            Secure Session Ended
        </div>

        <h1>You have logged out</h1>

        <p class="description">
            Your HotelLux administrator session has been securely closed.
            Thank you for managing your hotel with us.
        </p>


        <div class="loader-area">

            <div class="loader"></div>

            <div class="redirect-text">
                Redirecting you to the login page...
            </div>

        </div>


        <a href="/hotel-booking/admin/login.php" class="login-button">
            <i class="fa-solid fa-arrow-right-to-bracket"></i>
            Return to Login
        </a>


        <div class="security-note">
            <i class="fa-solid fa-shield-halved"></i>
            Your administrator session has been cleared
        </div>

    </div>


    <div class="footer">
        &copy; <?php echo date('Y'); ?> HotelLux. All rights reserved.
    </div>

</div>

</body>
</html>
