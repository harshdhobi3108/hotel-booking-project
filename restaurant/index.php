<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HOTEL LUX RESTAURANT - MOBILE FIRST WELCOME PAGE
|--------------------------------------------------------------------------
| Customer journey:
| Scan QR -> Welcome Page -> Explore Menu
|--------------------------------------------------------------------------
*/

define('HOTELLUX_RESTAURANT_ACCESS', true);

require_once __DIR__ . '/config/restaurant_config.php';
require_once __DIR__ . '/includes/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/*
|--------------------------------------------------------------------------
| HELPERS
|--------------------------------------------------------------------------
*/

function welcomeEscape($value): string
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

/*
|--------------------------------------------------------------------------
| QR TOKEN VALIDATION
|--------------------------------------------------------------------------
*/

$pageError = '';
$table = null;

$rawToken = $_GET['token'] ?? '';
$token = is_string($rawToken) ? trim($rawToken) : '';

if (!preg_match('/\A[a-fA-F0-9]{64}\z/', $token)) {

    http_response_code(400);

    $pageError = 'Invalid QR code. Please scan the QR code placed on your restaurant table again.';

    error_log('HotelLux Welcome: Invalid QR token format. Length: ' . strlen($token));

} else {

    $stmt = $conn->prepare("
        SELECT
            id,
            table_number,
            table_name,
            capacity,
            status
        FROM restaurant_tables
        WHERE qr_token = ?
        LIMIT 1
    ");

    if (!$stmt) {

        http_response_code(500);

        $pageError = 'Unable to verify your table. Please contact restaurant staff.';

        error_log('HotelLux Welcome: Query preparation failed: ' . $conn->error);

    } else {

        $stmt->bind_param('s', $token);

        if (!$stmt->execute()) {

            http_response_code(500);

            $pageError = 'Unable to verify your table. Please try again.';

            error_log('HotelLux Welcome: Query execution failed: ' . $stmt->error);

        } else {

            $result = $stmt->get_result();

            $table = $result ? $result->fetch_assoc() : null;

            if (!$table) {

                http_response_code(404);

                $pageError = 'This QR code is not registered with our restaurant. Please contact our staff.';

            } elseif (strtolower((string)$table['status']) !== 'active') {

                http_response_code(403);

                $pageError = 'This table is currently inactive. Please contact restaurant staff.';

                $table = null;

            }
        }

        $stmt->close();
    }
}

/*
|--------------------------------------------------------------------------
| PAGE DATA
|--------------------------------------------------------------------------
*/

$restaurantName = defined('RESTAURANT_NAME')
    ? RESTAURANT_NAME
    : 'HotelLux Restaurant';

$baseUrl = rtrim(RESTAURANT_BASE_URL, '/');

$menuUrl = $baseUrl .
    '/menu.php?token=' .
    rawurlencode($token);

$tableDisplayName = '';

if ($table) {
    $tableDisplayName = !empty($table['table_name'])
        ? $table['table_name']
        : $table['table_number'];
}

?>
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0, viewport-fit=cover"
    >

    <meta name="theme-color" content="#171222">

    <meta name="robots" content="noindex, nofollow">

    <title>
        <?= welcomeEscape($restaurantName) ?> | Welcome
    </title>

    <meta
        name="description"
        content="Welcome to HotelLux Restaurant. Discover an exceptional dining experience."
    >

    <link rel="preconnect" href="https://fonts.googleapis.com">

    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@400;500;600;700&display=swap"
        rel="stylesheet"
    >

    <style>

        /* =========================================================
           GLOBAL
        ========================================================= */

        :root {
            --purple: #171222;
            --purple-light: #292039;
            --gold: #d4b477;
            --gold-light: #f0dfbd;
            --white: #ffffff;
            --muted: rgba(255,255,255,.75);
            --border: rgba(255,255,255,.15);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        html {
            min-height: 100%;
            background: var(--purple);
            scroll-behavior: smooth;
        }

        body {
            min-height: 100vh;
            min-height: 100dvh;
            background: var(--purple);
            color: var(--white);
            font-family: 'DM Sans', sans-serif;
            -webkit-font-smoothing: antialiased;
            overflow-x: hidden;
        }

        a {
            -webkit-tap-highlight-color: transparent;
        }

        /* =========================================================
           MAIN PAGE
        ========================================================= */

        .welcome-page {
            min-height: 100vh;
            min-height: 100dvh;
            display: flex;
            flex-direction: column;
            position: relative;
            isolation: isolate;
            overflow: hidden;
            background: var(--purple);
        }

        /* =========================================================
           BACKGROUND IMAGE
        ========================================================= */

        .hero-background {
            position: absolute;
            inset: 0;
            z-index: -3;

            background-image:
                url('https://images.unsplash.com/photo-1414235077428-338989a2e8c0?auto=format&fit=crop&w=2200&q=85');

            background-size: cover;
            background-position: center;
            transform: scale(1.02);
        }

        .hero-overlay {
            position: absolute;
            inset: 0;
            z-index: -2;

            background:
                linear-gradient(
                    90deg,
                    rgba(20,15,30,.94) 0%,
                    rgba(23,18,34,.78) 48%,
                    rgba(23,18,34,.52) 100%
                ),
                linear-gradient(
                    0deg,
                    rgba(20,15,30,.95) 0%,
                    rgba(20,15,30,.12) 65%,
                    rgba(20,15,30,.48) 100%
                );
        }

        .hero-decoration {
            position: absolute;
            z-index: -1;
            width: 440px;
            height: 440px;
            border: 1px solid rgba(212,180,119,.12);
            border-radius: 50%;
            right: -250px;
            top: 20%;
            pointer-events: none;
        }

        .hero-decoration::before {
            content: "";
            position: absolute;
            inset: 35px;
            border: 1px solid rgba(212,180,119,.1);
            border-radius: 50%;
        }

        /* =========================================================
           HEADER
        ========================================================= */

        .welcome-header {
            width: 100%;
            min-height: 76px;
            padding: 17px 6%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            border-bottom: 1px solid var(--border);
        }

        .brand {
            display: flex;
            flex-direction: column;
            gap: 3px;
        }

        .brand-name {
            font-family: 'Playfair Display', serif;
            font-size: 27px;
            font-weight: 600;
            letter-spacing: .5px;
            color: white;
        }

        .brand-subtitle {
            font-size: 9px;
            letter-spacing: 2.7px;
            color: var(--gold);
            text-transform: uppercase;
        }

        .header-label {
            color: rgba(255,255,255,.68);
            font-size: 9px;
            letter-spacing: 1.7px;
            text-transform: uppercase;
            text-align: right;
        }

        /* =========================================================
           HERO CONTENT
        ========================================================= */

        .hero-content {
            width: 100%;
            max-width: 1250px;
            margin: auto;
            padding: 80px 7% 90px;
            animation: revealContent .9s ease both;
        }

        .welcome-eyebrow {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 23px;
            color: var(--gold);
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 3.5px;
            text-transform: uppercase;
        }

        .welcome-eyebrow::before {
            content: "";
            width: 34px;
            height: 1px;
            background: var(--gold);
        }

        .hero-content h1 {
            max-width: 780px;
            font-family: 'Playfair Display', serif;
            font-size: clamp(45px, 7vw, 82px);
            font-weight: 500;
            line-height: 1.13;
            letter-spacing: -.7px;
        }

        .hero-content h1 span {
            display: block;
            color: var(--gold-light);
            font-style: italic;
        }

        .hero-description {
            max-width: 460px;
            margin-top: 23px;
            color: var(--muted);
            font-size: 15px;
            line-height: 1.85;
        }

        /* =========================================================
           TABLE BADGE
        ========================================================= */

        .table-badge {
            display: inline-flex;
            align-items: center;
            gap: 13px;
            margin-top: 28px;
            padding: 12px 17px;
            border: 1px solid rgba(212,180,119,.42);
            background: rgba(23,18,34,.48);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border-radius: 5px;
        }

        .table-icon {
            width: 34px;
            height: 34px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1px solid rgba(212,180,119,.65);
            border-radius: 50%;
            color: var(--gold);
            font-family: 'Playfair Display', serif;
            font-size: 17px;
        }

        .table-info {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .table-info small {
            color: rgba(255,255,255,.62);
            font-size: 9px;
            letter-spacing: 1.8px;
            text-transform: uppercase;
        }

        .table-info strong {
            color: white;
            font-size: 13px;
            font-weight: 700;
        }

        /* =========================================================
           EXPLORE MENU BUTTON
        ========================================================= */

        .hero-actions {
            margin-top: 32px;
            width: 100%;
        }

        .explore-button {
            width: auto;
            min-width: 245px;
            min-height: 55px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 18px;
            padding: 15px 23px;
            background: var(--gold);
            border: 1px solid var(--gold);
            border-radius: 3px;
            color: var(--purple);
            text-decoration: none;
            text-align: center;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            transition: background .2s, transform .2s;
            touch-action: manipulation;
        }

        .explore-button:hover {
            background: var(--gold-light);
            transform: translateY(-2px);
        }

        .explore-button:focus-visible {
            outline: 3px solid white;
            outline-offset: 4px;
        }

        .button-arrow {
            font-size: 21px;
            font-weight: 400;
            transition: transform .2s;
        }

        .explore-button:hover .button-arrow {
            transform: translateX(4px);
        }

        .cta-note {
            margin-top: 13px;
            color: rgba(255,255,255,.6);
            font-size: 11px;
            line-height: 1.6;
        }

        /* =========================================================
           FOOTER
        ========================================================= */

        .welcome-footer {
            min-height: 66px;
            padding: 19px 6%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            border-top: 1px solid var(--border);
            color: rgba(255,255,255,.57);
            font-size: 10px;
            letter-spacing: .6px;
        }

        .footer-brand {
            color: var(--gold-light);
            letter-spacing: 1.8px;
            text-transform: uppercase;
        }

        /* =========================================================
           ERROR PAGE
        ========================================================= */

        .error-screen {
            min-height: 100vh;
            min-height: 100dvh;
            padding: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            background:
                radial-gradient(
                    circle at top right,
                    #382a4b,
                    var(--purple) 65%
                );
        }

        .error-card {
            width: 100%;
            max-width: 430px;
            padding: 36px 25px;
            border: 1px solid rgba(212,180,119,.32);
            background: rgba(255,255,255,.035);
            text-align: center;
        }

        .error-brand {
            font-family: 'Playfair Display', serif;
            font-size: 29px;
            color: var(--gold-light);
        }

        .error-card h2 {
            margin-top: 25px;
            font-family: 'Playfair Display', serif;
            font-size: 25px;
            font-weight: 500;
        }

        .error-card p {
            margin-top: 13px;
            color: var(--muted);
            font-size: 13px;
            line-height: 1.8;
        }

        /* =========================================================
           MOBILE FIRST - PRIMARY DESIGN
        ========================================================= */

        @media (max-width: 700px) {

            .welcome-page {
                min-height: 100vh;
                min-height: 100dvh;
            }

            .hero-background {
                background-position: 58% center;
            }

            .hero-overlay {
                background:
                    linear-gradient(
                        180deg,
                        rgba(19,14,29,.67) 0%,
                        rgba(19,14,29,.76) 35%,
                        rgba(19,14,29,.94) 100%
                    );
            }

            .hero-decoration {
                width: 300px;
                height: 300px;
                right: -210px;
                top: 28%;
            }

            /* Compact mobile header */

            .welcome-header {
                min-height: 70px;
                padding: 15px 21px;
            }

            .brand-name {
                font-size: 23px;
            }

            .brand-subtitle {
                font-size: 8px;
                letter-spacing: 2px;
            }

            .header-label {
                font-size: 8px;
                letter-spacing: 1px;
                max-width: 105px;
                line-height: 1.6;
            }

            /* Main mobile hero */

            .hero-content {
                width: 100%;
                margin: auto 0;
                padding: 65px 23px 68px;
            }

            .welcome-eyebrow {
                margin-bottom: 19px;
                font-size: 9px;
                letter-spacing: 2.5px;
                gap: 9px;
            }

            .welcome-eyebrow::before {
                width: 25px;
            }

            .hero-content h1 {
                max-width: 500px;
                font-size: clamp(43px, 12vw, 62px);
                line-height: 1.13;
                letter-spacing: -.5px;
            }

            .hero-description {
                max-width: 380px;
                margin-top: 19px;
                font-size: 13px;
                line-height: 1.85;
            }

            /* Table badge */

            .table-badge {
                margin-top: 25px;
                padding: 11px 14px;
                gap: 11px;
            }

            .table-icon {
                width: 32px;
                height: 32px;
                font-size: 15px;
            }

            .table-info small {
                font-size: 8px;
            }

            .table-info strong {
                font-size: 12px;
            }

            /* Large touch target */

            .hero-actions {
                margin-top: 27px;
            }

            .explore-button {
                width: 100%;
                min-height: 58px;
                padding: 17px 18px;
                font-size: 11px;
                gap: 13px;
            }

            .cta-note {
                font-size: 10px;
                margin-top: 12px;
            }

            /* Simple footer */

            .welcome-footer {
                min-height: auto;
                padding: 17px 22px;
                flex-direction: column;
                justify-content: center;
                text-align: center;
                gap: 7px;
                font-size: 9px;
            }
        }

        /* =========================================================
           SMALL PHONES
        ========================================================= */

        @media (max-width: 380px) {

            .welcome-header {
                padding-left: 17px;
                padding-right: 17px;
            }

            .brand-name {
                font-size: 21px;
            }

            .hero-content {
                padding: 48px 19px 55px;
            }

            .hero-content h1 {
                font-size: 43px;
            }

            .hero-description {
                font-size: 12px;
            }

            .explore-button {
                min-height: 56px;
                font-size: 10px;
            }
        }

        /* =========================================================
           VERY SHORT SCREENS
        ========================================================= */

        @media (max-height: 650px) and (max-width: 700px) {

            .hero-content {
                padding-top: 35px;
                padding-bottom: 35px;
            }

            .hero-content h1 {
                font-size: 42px;
            }

            .hero-description {
                margin-top: 12px;
            }

            .table-badge {
                margin-top: 17px;
            }

            .hero-actions {
                margin-top: 19px;
            }
        }

        /* =========================================================
           ACCESSIBILITY
        ========================================================= */

        @media (prefers-reduced-motion: reduce) {

            *,
            *::before,
            *::after {
                scroll-behavior: auto !important;
                animation-duration: .01ms !important;
                transition-duration: .01ms !important;
            }
        }

    </style>

</head>

<body>

<?php if ($pageError !== ''): ?>

    <main class="error-screen">

        <div class="error-card">

            <div class="error-brand">
                HotelLux
            </div>

            <h2>
                Unable to Open Your Table
            </h2>

            <p>
                <?= welcomeEscape($pageError) ?>
            </p>

            <p>
                Please contact our restaurant staff for assistance.
            </p>

        </div>

    </main>

<?php else: ?>

    <main class="welcome-page">

        <div class="hero-background"></div>

        <div class="hero-overlay"></div>

        <div class="hero-decoration"></div>

        <header class="welcome-header">

            <div class="brand">

                <div class="brand-name">
                    HotelLux
                </div>

                <div class="brand-subtitle">
                    Restaurant & Dining
                </div>

            </div>

            <div class="header-label">
                A Refined Dining Experience
            </div>

        </header>

        <section class="hero-content">

            <div class="welcome-eyebrow">
                Welcome to HotelLux
            </div>

            <h1>
                Taste the Art
                <span>of Fine Dining.</span>
            </h1>

            <p class="hero-description">
                Discover thoughtfully prepared dishes, delightful flavours
                and an exceptional dining experience. Your table is ready.
            </p>

            <div class="table-badge">

                <div class="table-icon">
                    T
                </div>

                <div class="table-info">

                    <small>
                        Your Dining Table
                    </small>

                    <strong>
                        <?= welcomeEscape($tableDisplayName) ?>
                    </strong>

                </div>

            </div>

            <div class="hero-actions">

                <a
                    href="<?= welcomeEscape($menuUrl) ?>"
                    class="explore-button"
                >

                    <span>
                        Explore Our Menu
                    </span>

                    <span class="button-arrow" aria-hidden="true">
                        →
                    </span>

                </a>

                <p class="cta-note">
                    Discover our menu and choose your favourites.
                </p>

            </div>

        </section>

        <footer class="welcome-footer">

            <div class="footer-brand">
                HotelLux Restaurant
            </div>

            <div>
                Crafted for memorable moments.
            </div>

            <div>
                © <?= date('Y') ?> HotelLux
            </div>

        </footer>

    </main>

<?php endif; ?>

</body>
</html>
