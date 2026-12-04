<?php
require_once(__DIR__ . "/config.php");

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isLoggedIn = isset($_SESSION['user_email']);

/* =========================================
   UNREAD CUSTOMER REPLIES
========================================= */

$unreadMessageCount = 0;

if (
    $isLoggedIn &&
    !empty($_SESSION['user_id']) &&
    isset($conn) &&
    $conn instanceof mysqli
) {
    $unreadStmt = $conn->prepare("
        SELECT COUNT(*) AS unread_count
        FROM contact_replies cr
        INNER JOIN contact_messages cm
            ON cm.id = cr.contact_message_id
        WHERE cm.customer_id = ?
          AND cr.read_at IS NULL
    ");

    if ($unreadStmt) {
        $headerUserId = (int)$_SESSION['user_id'];
        $unreadStmt->bind_param('i', $headerUserId);

        if ($unreadStmt->execute()) {
            $unreadResult = $unreadStmt->get_result();
            $unreadRow = $unreadResult->fetch_assoc();

            $unreadMessageCount = (int)($unreadRow['unread_count'] ?? 0);
        }

        $unreadStmt->close();
    }
}

$unreadBadgeLabel = $unreadMessageCount > 99
    ? '99+'
    : (string)$unreadMessageCount;

$userName = $_SESSION['user_name'] ?? 'Guest';
$userEmail = $_SESSION['user_email'] ?? '';

$avatar = $_SESSION['user_picture'] ?? '';

if (empty($avatar)) {
    $avatar = 'https://ui-avatars.com/api/?name=' . urlencode($userName)
            . '&background=263750&color=ffffff&bold=true';
}

$escape = function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};

$currentPage = basename($_SERVER['PHP_SELF'] ?? '');

/* =========================================
   MAIN NAVIGATION
========================================= */

$navItems = [
    ['label' => 'Home', 'url' => '/hotel-booking/', 'page' => 'index.php'],
    ['label' => 'Rooms', 'url' => '/hotel-booking/rooms.php', 'page' => 'rooms.php'],
    ['label' => 'About Us', 'url' => '/hotel-booking/about.php', 'page' => 'about.php'],
    ['label' => 'Contact', 'url' => '/hotel-booking/contact.php', 'page' => 'contact.php'],
];
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>HotelLux | Luxury Hotel Experience</title>

    <meta name="description" content="Experience refined hospitality, elegant rooms and exceptional comfort at HotelLux, Ahmedabad.">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="/hotel-booking/assets/css/style.css">

    <style>
        :root {
            --hl-navy: #17243a;
            --hl-navy-light: #263750;
            --hl-purple: #7653a6;
            --hl-purple-light: #f4effa;
            --hl-text: #263247;
            --hl-muted: #8792a3;
            --hl-border: #e9edf2;
            --hl-white: #ffffff;
        }

        /* NAVBAR */

        .hl-navbar {
            position: sticky;
            top: 0;
            z-index: 9999;
            width: 100%;
            background: rgba(255, 255, 255, 0.97);
            border-bottom: 1px solid rgba(23, 36, 58, 0.07);
            box-shadow: 0 5px 22px rgba(23, 36, 58, 0.045);
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
        }

        .hl-nav-container {
            width: 100%;
            max-width: 1380px;
            height: 82px;
            margin: 0 auto;
            padding: 0 38px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 30px;
        }

        /* BRAND */

        .hl-brand {
            display: inline-flex;
            align-items: center;
            gap: 11px;
            flex-shrink: 0;
            color: var(--hl-navy);
            text-decoration: none;
        }

        .hl-brand-mark {
            width: 42px;
            height: 42px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            background: var(--hl-navy);
            color: #fff;
            font-family: 'Playfair Display', Georgia, serif;
            font-size: 25px;
            font-weight: 600;
        }

        .hl-brand-name {
            font-family: 'Playfair Display', Georgia, serif;
            font-size: 27px;
            font-weight: 600;
            letter-spacing: -0.5px;
        }

        .hl-brand-name span {
            color: var(--hl-purple);
        }

        /* DESKTOP NAVIGATION */

        .hl-nav-menu {
            display: flex;
            align-items: center;
            justify-content: center;
            flex: 1;
        }

        .hl-nav-links {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 37px;
            list-style: none;
            padding: 0;
            margin: 0;
        }

        .hl-nav-links li {
            margin: 0;
            padding: 0;
        }

        .hl-nav-links a {
            position: relative;
            display: inline-flex;
            align-items: center;
            height: 82px;
            color: #586477;
            font-family: 'DM Sans', sans-serif;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            transition: color 0.2s ease;
        }

        .hl-nav-links a::after {
            content: "";
            position: absolute;
            left: 0;
            right: 0;
            bottom: 22px;
            height: 2px;
            border-radius: 5px;
            background: var(--hl-purple);
            transform: scaleX(0);
            transform-origin: center;
            transition: transform 0.2s ease;
        }

        .hl-nav-links a:hover,
        .hl-nav-links a.active {
            color: var(--hl-purple);
        }

        .hl-nav-links a:hover::after,
        .hl-nav-links a.active::after {
            transform: scaleX(1);
        }

        /* RIGHT ACTIONS */

        .hl-nav-actions {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 16px;
            flex-shrink: 0;
        }

        .hl-login-btn {
            min-height: 43px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
            padding: 0 21px;
            border-radius: 8px;
            background: var(--hl-navy);
            color: #fff;
            font-family: 'DM Sans', sans-serif;
            font-size: 12px;
            font-weight: 600;
            text-decoration: none;
            transition: background 0.2s ease, transform 0.2s ease;
        }

        .hl-login-btn:hover {
            background: var(--hl-purple);
            color: #fff;
            transform: translateY(-1px);
        }

        /* PROFILE DROPDOWN */

        .hl-profile {
            position: relative;
        }

        .hl-profile-trigger {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 5px 10px 5px 5px;
            border: 1px solid var(--hl-border);
            border-radius: 30px;
            background: #fff;
            cursor: pointer;
            transition: border-color 0.2s, box-shadow 0.2s;
        }

        .hl-profile-trigger:hover,
        .hl-profile.open .hl-profile-trigger {
            border-color: #cbb9df;
            box-shadow: 0 3px 12px rgba(23, 36, 58, 0.07);
        }

        .hl-profile-avatar {
            width: 36px;
            height: 36px;
            display: block;
            border-radius: 50%;
            object-fit: cover;
            background: #e9e5ef;
        }

        .hl-profile-name {
            max-width: 115px;
            overflow: hidden;
            color: var(--hl-text);
            font-family: 'DM Sans', sans-serif;
            font-size: 12px;
            font-weight: 600;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .hl-profile-arrow {
            width: 14px;
            height: 14px;
            color: var(--hl-muted);
            transition: transform 0.2s ease;
        }

        .hl-profile.open .hl-profile-arrow {
            transform: rotate(180deg);
        }

        .hl-dropdown {
            position: absolute;
            top: calc(100% + 13px);
            right: 0;
            width: 275px;
            padding: 13px;
            border: 1px solid var(--hl-border);
            border-radius: 13px;
            background: #fff;
            box-shadow: 0 18px 45px rgba(23, 36, 58, 0.14);
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
            transform: translateY(8px);
            transition: opacity 0.2s ease, transform 0.2s ease, visibility 0.2s;
        }

        .hl-profile.open .hl-dropdown {
            opacity: 1;
            visibility: visible;
            pointer-events: auto;
            transform: translateY(0);
        }

        .hl-dropdown-user {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 9px 8px 14px;
        }

        .hl-dropdown-avatar {
            width: 43px;
            height: 43px;
            flex-shrink: 0;
            border-radius: 50%;
            object-fit: cover;
        }

        .hl-dropdown-user-info {
            min-width: 0;
        }

        .hl-dropdown-user-info strong {
            display: block;
            overflow: hidden;
            color: var(--hl-navy);
            font-size: 13px;
            font-weight: 700;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .hl-dropdown-user-info span {
            display: block;
            overflow: hidden;
            margin-top: 4px;
            color: var(--hl-muted);
            font-size: 11px;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .hl-dropdown-divider {
            height: 1px;
            margin: 3px 0 9px;
            background: var(--hl-border);
        }

        .hl-dropdown-link {
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 11px 10px;
            border-radius: 8px;
            color: #526075;
            font-size: 12px;
            font-weight: 600;
            text-decoration: none;
            transition: background 0.2s, color 0.2s;
        }

        .hl-dropdown-link:hover,
        .hl-dropdown-link.active {
            background: var(--hl-purple-light);
            color: var(--hl-purple);
        }

        .hl-dropdown-link.logout {
            color: #bd4c55;
        }

        .hl-dropdown-link.logout:hover {
            background: #fff1f1;
            color: #a52f39;
        }

        .hl-dropdown-link svg {
            width: 16px;
            height: 16px;
            flex-shrink: 0;
        }

        /* UNREAD MESSAGE BADGE */

        .hl-unread-badge {
            min-width: 19px;
            height: 19px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0 5px;
            margin-left: auto;
            border-radius: 20px;
            background: #7653a6;
            color: #fff;
            font-size: 10px;
            font-weight: 800;
            line-height: 1;
            flex-shrink: 0;
        }

        .hl-mobile-message-link {
            display: flex !important;
            align-items: center;
            gap: 10px;
        }

        /* MOBILE MENU BUTTON */

        .hl-menu-toggle {
            width: 42px;
            height: 42px;
            display: none;
            align-items: center;
            justify-content: center;
            flex-direction: column;
            gap: 5px;
            border: 1px solid var(--hl-border);
            border-radius: 9px;
            background: #fff;
            cursor: pointer;
        }

        .hl-menu-toggle span {
            width: 18px;
            height: 2px;
            display: block;
            border-radius: 3px;
            background: var(--hl-navy);
            transition: transform 0.2s ease, opacity 0.2s ease;
        }

        .hl-menu-toggle.active span:nth-child(1) {
            transform: translateY(7px) rotate(45deg);
        }

        .hl-menu-toggle.active span:nth-child(2) {
            opacity: 0;
        }

        .hl-menu-toggle.active span:nth-child(3) {
            transform: translateY(-7px) rotate(-45deg);
        }

        /* MOBILE OVERLAY */

        .hl-nav-overlay {
            position: fixed;
            inset: 0;
            z-index: 9996;
            background: rgba(12, 22, 37, 0.45);
            backdrop-filter: blur(3px);
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
            transition: opacity 0.25s ease, visibility 0.25s ease;
        }

        .hl-nav-overlay.active {
            opacity: 1;
            visibility: visible;
            pointer-events: auto;
        }

        .hl-mobile-auth {
            display: none;
        }

        /* RESPONSIVE NAVIGATION */

        @media (max-width: 1050px) {
            .hl-nav-container {
                padding: 0 24px;
                gap: 20px;
            }

            .hl-nav-links {
                gap: 23px;
            }

            .hl-brand-name {
                font-size: 24px;
            }
        }

        @media (max-width: 768px) {

            .hl-nav-container {
                height: 72px;
                padding: 0 19px;
                gap: 12px;
            }

            .hl-brand-mark {
                width: 39px;
                height: 39px;
                font-size: 23px;
            }

            .hl-brand-name {
                font-size: 24px;
            }

            .hl-nav-actions {
                margin-left: auto;
            }

            .hl-profile {
                display: none;
            }

            .hl-menu-toggle {
                display: flex;
                flex-shrink: 0;
            }

            .hl-nav-menu {
                position: fixed;
                top: 82px;
                left: 50%;
                z-index: 9999;
                width: calc(100% - 30px);
                max-width: 430px;
                display: block;
                padding: 13px;
                border: 1px solid var(--hl-border);
                border-radius: 14px;
                background: #fff;
                box-shadow: 0 20px 50px rgba(23, 36, 58, 0.16);
                opacity: 0;
                visibility: hidden;
                pointer-events: none;
                transform: translate(-50%, -10px);
                transition: opacity 0.25s ease, transform 0.25s ease, visibility 0.25s;
            }

            .hl-nav-menu.active {
                opacity: 1;
                visibility: visible;
                pointer-events: auto;
                transform: translate(-50%, 0);
            }

            .hl-nav-links {
                display: flex;
                flex-direction: column;
                align-items: stretch;
                gap: 0;
            }

            .hl-nav-links li {
                width: 100%;
            }

            .hl-nav-links a {
                width: 100%;
                height: auto;
                display: flex;
                padding: 15px 13px;
                border-bottom: 1px solid #f0f2f5;
                border-radius: 7px;
                font-size: 13px;
            }

            .hl-nav-links a::after {
                display: none;
            }

            .hl-nav-links a.active {
                background: var(--hl-purple-light);
                color: var(--hl-purple);
            }

            .hl-mobile-auth {
                display: block;
                margin-top: 12px;
                padding: 13px 7px 4px;
                border-top: 1px solid var(--hl-border);
            }

            .hl-mobile-user {
                display: flex;
                align-items: center;
                gap: 10px;
                padding: 7px 7px 12px;
            }

            .hl-mobile-user img {
                width: 38px;
                height: 38px;
                border-radius: 50%;
                object-fit: cover;
            }

            .hl-mobile-user strong {
                display: block;
                color: var(--hl-navy);
                font-size: 12px;
            }

            .hl-mobile-user span {
                display: block;
                margin-top: 3px;
                color: var(--hl-muted);
                font-size: 11px;
            }

            .hl-mobile-auth a {
                display: block;
                padding: 12px;
                border-radius: 7px;
                color: #526075;
                font-size: 12px;
                font-weight: 600;
                text-decoration: none;
            }

            .hl-mobile-auth a:hover,
            .hl-mobile-auth a.active {
                background: var(--hl-purple-light);
                color: var(--hl-purple);
            }

            .hl-mobile-auth .hl-mobile-login {
                background: var(--hl-navy);
                color: #fff;
                text-align: center;
            }

            .hl-mobile-auth .hl-mobile-logout {
                color: #bd4c55;
            }

            body.hl-menu-open {
                overflow: hidden;
            }
        }

        @media (max-width: 380px) {
            .hl-nav-container {
                padding: 0 13px;
            }

            .hl-brand {
                gap: 8px;
            }

            .hl-brand-name {
                font-size: 22px;
            }

            .hl-brand-mark {
                width: 36px;
                height: 36px;
                font-size: 21px;
            }

            .hl-menu-toggle {
                width: 39px;
                height: 39px;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .hl-navbar *,
            .hl-nav-overlay {
                transition-duration: 0.01ms !important;
            }
        }
    </style>

</head>

<body>

<div class="hl-nav-overlay" id="hlNavOverlay"></div>

<header class="hl-navbar">

    <div class="hl-nav-container">

        <!-- BRAND -->
        <a href="/hotel-booking/" class="hl-brand" aria-label="HotelLux homepage">

            <span class="hl-brand-mark">H</span>

            <span class="hl-brand-name">
                Hotel<span>Lux</span>
            </span>

        </a>

        <!-- MAIN NAVIGATION -->
        <nav class="hl-nav-menu" id="hlNavMenu" aria-label="Main navigation">

            <ul class="hl-nav-links">

                <?php foreach ($navItems as $item): ?>

                    <li>
                        <a
                            href="<?php echo $escape($item['url']); ?>"
                            class="<?php echo ($currentPage === $item['page']) ? 'active' : ''; ?>"
                            <?php echo ($currentPage === $item['page']) ? 'aria-current="page"' : ''; ?>
                        >
                            <?php echo $escape($item['label']); ?>
                        </a>
                    </li>

                <?php endforeach; ?>

            </ul>

            <!-- MOBILE ACCOUNT LINKS -->
            <div class="hl-mobile-auth">

                <?php if ($isLoggedIn): ?>

                    <div class="hl-mobile-user">

                        <img
                            src="<?php echo $escape($avatar); ?>"
                            alt="Profile picture"
                        >

                        <div>
                            <strong><?php echo $escape($userName); ?></strong>
                            <span><?php echo $escape($userEmail); ?></span>
                        </div>

                    </div>

                    <!-- MY PROFILE -->
                    <a
                        href="/hotel-booking/profile.php"
                        class="<?php echo ($currentPage === 'profile.php') ? 'active' : ''; ?>"
                    >
                        My Profile
                    </a>

                    <!-- MY BOOKINGS -->
                    <a
                        href="/hotel-booking/my-bookings.php"
                        class="<?php echo ($currentPage === 'my-bookings.php') ? 'active' : ''; ?>"
                    >
                        My Bookings
                    </a>

                    <!-- MY MESSAGES -->
                    <a
                        href="/hotel-booking/my-messages.php"
                        class="hl-mobile-message-link <?php echo ($currentPage === 'my-messages.php') ? 'active' : ''; ?>"
                    >
                        <span>My Messages</span>

                        <?php if ($unreadMessageCount > 0): ?>
                            <span class="hl-unread-badge">
                                <?php echo $escape($unreadBadgeLabel); ?>
                            </span>
                        <?php endif; ?>
                    </a>

                    <!-- GUEST SERVICES -->
                    <a
                        href="/hotel-booking/guest-services.php"
                        class="<?php echo ($currentPage === 'guest-services.php') ? 'active' : ''; ?>"
                    >
                        Guest Services
                    </a>

                    <!-- LOGOUT -->
                    <a
                        href="/hotel-booking/auth/logout.php"
                        class="hl-mobile-logout"
                    >
                        Logout
                    </a>

                <?php else: ?>

                    <a
                        href="/hotel-booking/auth/login.php"
                        class="hl-mobile-login"
                    >
                        Login to Your Account
                    </a>

                <?php endif; ?>

            </div>

        </nav>

        <!-- DESKTOP ACCOUNT ACTION -->
        <div class="hl-nav-actions">

            <?php if ($isLoggedIn): ?>

                <div class="hl-profile" id="hlProfile">

                    <button
                        type="button"
                        class="hl-profile-trigger"
                        id="hlProfileTrigger"
                        aria-expanded="false"
                        aria-controls="hlProfileDropdown"
                        aria-label="Open account menu"
                    >

                        <img
                            src="<?php echo $escape($avatar); ?>"
                            class="hl-profile-avatar"
                            alt=""
                        >

                        <span class="hl-profile-name">
                            <?php echo $escape($userName); ?>
                        </span>

                        <svg class="hl-profile-arrow" viewBox="0 0 24 24"
                             fill="none" stroke="currentColor"
                             stroke-width="2" stroke-linecap="round"
                             stroke-linejoin="round" aria-hidden="true">
                            <path d="m6 9 6 6 6-6"/>
                        </svg>

                    </button>

                    <!-- PROFILE DROPDOWN -->
                    <div class="hl-dropdown" id="hlProfileDropdown">

                        <div class="hl-dropdown-user">

                            <img
                                src="<?php echo $escape($avatar); ?>"
                                class="hl-dropdown-avatar"
                                alt=""
                            >

                            <div class="hl-dropdown-user-info">

                                <strong>
                                    <?php echo $escape($userName); ?>
                                </strong>

                                <span>
                                    <?php echo $escape($userEmail); ?>
                                </span>

                            </div>

                        </div>

                        <div class="hl-dropdown-divider"></div>

                        <!-- MY PROFILE -->
                        <a
                            href="/hotel-booking/profile.php"
                            class="hl-dropdown-link <?php echo ($currentPage === 'profile.php') ? 'active' : ''; ?>"
                        >

                            <svg viewBox="0 0 24 24" fill="none"
                                 stroke="currentColor" stroke-width="1.8"
                                 stroke-linecap="round" stroke-linejoin="round"
                                 aria-hidden="true">
                                <circle cx="12" cy="8" r="4"/>
                                <path d="M5 21v-2a7 7 0 0 1 14 0v2"/>
                            </svg>

                            My Profile

                        </a>

                        <!-- MY BOOKINGS -->
                        <a
                            href="/hotel-booking/my-bookings.php"
                            class="hl-dropdown-link <?php echo ($currentPage === 'my-bookings.php') ? 'active' : ''; ?>"
                        >

                            <svg viewBox="0 0 24 24" fill="none"
                                 stroke="currentColor" stroke-width="1.8"
                                 stroke-linecap="round" stroke-linejoin="round"
                                 aria-hidden="true">
                                <rect x="3" y="4" width="18" height="17" rx="2"/>
                                <path d="M16 2v4M8 2v4M3 10h18"/>
                                <path d="m9 15 2 2 4-4"/>
                            </svg>

                            My Bookings

                        </a>

                        <!-- MY MESSAGES -->
                        <a
                            href="/hotel-booking/my-messages.php"
                            class="hl-dropdown-link <?php echo ($currentPage === 'my-messages.php') ? 'active' : ''; ?>"
                        >

                            <svg viewBox="0 0 24 24" fill="none"
                                 stroke="currentColor" stroke-width="1.8"
                                 stroke-linecap="round" stroke-linejoin="round"
                                 aria-hidden="true">
                                <path d="M4 5h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2Z"/>
                                <path d="m22 7-10 7L2 7"/>
                            </svg>

                            <span>My Messages</span>

                            <?php if ($unreadMessageCount > 0): ?>
                                <span class="hl-unread-badge">
                                    <?php echo $escape($unreadBadgeLabel); ?>
                                </span>
                            <?php endif; ?>

                        </a>

                        <!-- GUEST SERVICES -->
                        <a
                            href="/hotel-booking/guest-services.php"
                            class="hl-dropdown-link <?php echo ($currentPage === 'guest-services.php') ? 'active' : ''; ?>"
                        >

                            <svg viewBox="0 0 24 24" fill="none"
                                 stroke="currentColor" stroke-width="1.8"
                                 stroke-linecap="round" stroke-linejoin="round"
                                 aria-hidden="true">
                                <path d="M3 21h18"/>
                                <path d="M5 21V7l8-4v18"/>
                                <path d="M19 21V11l-6-4"/>
                                <path d="M9 9v.01M9 13v.01M9 17v.01"/>
                                <path d="M16 13v.01M16 17v.01"/>
                            </svg>

                            Guest Services

                        </a>

                        <div class="hl-dropdown-divider"></div>

                        <!-- LOGOUT -->
                        <a
                            href="/hotel-booking/auth/logout.php"
                            class="hl-dropdown-link logout"
                        >

                            <svg viewBox="0 0 24 24" fill="none"
                                 stroke="currentColor" stroke-width="1.8"
                                 stroke-linecap="round" stroke-linejoin="round"
                                 aria-hidden="true">
                                <path d="M10 17l5-5-5-5"/>
                                <path d="M15 12H3"/>
                                <path d="M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"/>
                            </svg>

                            Logout

                        </a>

                    </div>

                </div>

            <?php else: ?>

                <a
                    href="/hotel-booking/auth/login.php"
                    class="hl-login-btn"
                >
                    Sign In
                </a>

            <?php endif; ?>

        </div>

        <!-- MOBILE MENU BUTTON -->
        <button
            type="button"
            class="hl-menu-toggle"
            id="hlMenuToggle"
            aria-label="Open navigation menu"
            aria-expanded="false"
            aria-controls="hlNavMenu"
        >
            <span></span>
            <span></span>
            <span></span>
        </button>

    </div>

</header>

<!-- NAVIGATION JAVASCRIPT -->

<script>
document.addEventListener("DOMContentLoaded", function () {

    const menuToggle = document.getElementById("hlMenuToggle");
    const navMenu = document.getElementById("hlNavMenu");
    const overlay = document.getElementById("hlNavOverlay");

    const profile = document.getElementById("hlProfile");
    const profileTrigger = document.getElementById("hlProfileTrigger");

    function closeMobileMenu() {

        if (!navMenu || !overlay || !menuToggle) return;

        navMenu.classList.remove("active");
        overlay.classList.remove("active");
        menuToggle.classList.remove("active");

        document.body.classList.remove("hl-menu-open");

        menuToggle.setAttribute("aria-expanded", "false");
        menuToggle.setAttribute("aria-label", "Open navigation menu");
    }

    function openMobileMenu() {

        if (!navMenu || !overlay || !menuToggle) return;

        navMenu.classList.add("active");
        overlay.classList.add("active");
        menuToggle.classList.add("active");

        document.body.classList.add("hl-menu-open");

        menuToggle.setAttribute("aria-expanded", "true");
        menuToggle.setAttribute("aria-label", "Close navigation menu");
    }

    function closeProfile() {

        if (!profile || !profileTrigger) return;

        profile.classList.remove("open");
        profileTrigger.setAttribute("aria-expanded", "false");
    }

    // MOBILE MENU

    if (menuToggle && navMenu && overlay) {

        menuToggle.addEventListener("click", function () {

            if (navMenu.classList.contains("active")) {
                closeMobileMenu();
            } else {
                openMobileMenu();
                closeProfile();
            }

        });

        overlay.addEventListener("click", closeMobileMenu);

        navMenu.querySelectorAll("a").forEach(function (link) {
            link.addEventListener("click", closeMobileMenu);
        });

    }

    // DESKTOP PROFILE DROPDOWN

    if (profile && profileTrigger) {

        profileTrigger.addEventListener("click", function (event) {

            event.stopPropagation();

            const isOpen = profile.classList.toggle("open");

            profileTrigger.setAttribute(
                "aria-expanded",
                isOpen ? "true" : "false"
            );

        });

        document.addEventListener("click", function (event) {

            if (!profile.contains(event.target)) {
                closeProfile();
            }

        });

    }

    // CLOSE MENUS WITH ESCAPE

    document.addEventListener("keydown", function (event) {

        if (event.key === "Escape") {
            closeMobileMenu();
            closeProfile();
        }

    });

    // RESET MOBILE MENU WHEN RETURNING TO DESKTOP

    window.addEventListener("resize", function () {

        if (window.innerWidth > 768) {
            closeMobileMenu();
        }

    });

});
</script>
