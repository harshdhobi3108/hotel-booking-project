<?php

require_once(__DIR__ . "/config.php");

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* =========================================
   CUSTOMER SESSION
========================================= */

$isLoggedIn = !empty($_SESSION['user_email']);

$userName  = $_SESSION['user_name'] ?? 'Guest';
$userEmail = $_SESSION['user_email'] ?? '';
$userId    = (int)($_SESSION['user_id'] ?? 0);

$avatar = $_SESSION['user_picture'] ?? '';

if (empty($avatar)) {
    $avatar = 'https://ui-avatars.com/api/?name='
        . urlencode($userName)
        . '&background=17243a&color=ffffff&bold=true';
}

$escape = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};

$currentPage = basename($_SERVER['PHP_SELF'] ?? '');

/* =========================================
   UNREAD CUSTOMER MESSAGES
========================================= */

$unreadMessageCount = 0;

if (
    $isLoggedIn &&
    $userId > 0 &&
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
        $unreadStmt->bind_param('i', $userId);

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

/* =========================================
   NAVIGATION
========================================= */

$navItems = [
    [
        'label' => 'Home',
        'url' => '/hotel-booking/',
        'page' => 'index.php'
    ],
    [
        'label' => 'Rooms',
        'url' => '/hotel-booking/rooms.php',
        'page' => 'rooms.php'
    ],
    [
        'label' => 'About Us',
        'url' => '/hotel-booking/about.php',
        'page' => 'about.php'
    ],
    [
        'label' => 'Contact',
        'url' => '/hotel-booking/contact.php',
        'page' => 'contact.php'
    ]
];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>HotelLux | Luxury Hotel Experience</title>

    <meta name="description"
          content="Experience refined hospitality, elegant rooms and exceptional comfort at HotelLux, Ahmedabad.">

    <meta name="theme-color" content="#17243a">

    <link rel="preconnect" href="https://fonts.googleapis.com">

    <link rel="preconnect"
          href="https://fonts.gstatic.com"
          crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@500;600;700&display=swap"
          rel="stylesheet">

    <link rel="stylesheet"
          href="/hotel-booking/assets/css/style.css">

    <style>

/* =========================================
   HOTEL LUX HEADER DESIGN
========================================= */

:root {
    --hl-navy: #17243a;
    --hl-navy-light: #243550;
    --hl-purple: #7653a6;
    --hl-purple-dark: #62428e;
    --hl-purple-soft: #f5f1fa;
    --hl-text: #273449;
    --hl-muted: #8490a1;
    --hl-border: #e9edf2;
    --hl-white: #ffffff;
    --hl-red: #b84a55;
    --hl-shadow: 0 18px 55px rgba(19, 31, 50, .16);
}

/* =========================================
   NAVBAR
========================================= */

.hl-navbar,
.hl-navbar * {
    box-sizing: border-box;
}

.hl-navbar {
    position: sticky;
    top: 0;
    z-index: 9999;
    width: 100%;
    background: rgba(255, 255, 255, .98);
    border-bottom: 1px solid rgba(23, 36, 58, .08);
    box-shadow: 0 4px 22px rgba(23, 36, 58, .04);
    backdrop-filter: blur(16px);
    -webkit-backdrop-filter: blur(16px);
}

.hl-nav-container {
    width: 100%;
    max-width: 1420px;
    min-height: 82px;
    margin: 0 auto;
    padding: 0 38px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 28px;
}

/* =========================================
   BRAND
========================================= */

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
    letter-spacing: -.5px;
}

.hl-brand-name span {
    color: var(--hl-purple);
}

/* =========================================
   MAIN NAVIGATION
========================================= */

.hl-nav-menu {
    display: flex;
    align-items: center;
    justify-content: center;
    flex: 1;
    min-width: 0;
}

.hl-nav-links {
    display: flex;
    align-items: center;
    gap: 34px;
    margin: 0;
    padding: 0;
    list-style: none;
}

.hl-nav-links li {
    margin: 0;
    padding: 0;
}

.hl-nav-links a {
    position: relative;
    display: inline-flex;
    align-items: center;
    min-height: 82px;
    color: #596579;
    font-family: 'DM Sans', sans-serif;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    transition: color .2s ease;
}

.hl-nav-links a::after {
    content: "";
    position: absolute;
    left: 0;
    right: 0;
    bottom: 20px;
    height: 2px;
    border-radius: 4px;
    background: var(--hl-purple);
    transform: scaleX(0);
    transition: transform .2s ease;
}

.hl-nav-links a:hover,
.hl-nav-links a.active {
    color: var(--hl-purple);
}

.hl-nav-links a:hover::after,
.hl-nav-links a.active::after {
    transform: scaleX(1);
}

/* =========================================
   HEADER ACTIONS
========================================= */

.hl-nav-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 12px;
    flex-shrink: 0;
}

.hl-login-btn {
    min-height: 43px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0 22px;
    border-radius: 8px;
    background: var(--hl-navy);
    color: #fff;
    font-size: 12px;
    font-weight: 700;
    text-decoration: none;
    transition: background .2s ease, transform .2s ease;
}

.hl-login-btn:hover {
    background: var(--hl-purple);
    color: #fff;
    transform: translateY(-1px);
}

/* =========================================
   PROFILE TRIGGER
========================================= */

.hl-profile {
    position: relative;
}

.hl-profile-trigger {
    min-height: 50px;
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 5px 11px 5px 5px;
    border: 1px solid transparent;
    border-radius: 12px;
    background: #fff;
    cursor: pointer;
    transition: background .2s ease, border-color .2s ease;
    font-family: 'DM Sans', sans-serif;
}

.hl-profile-trigger:hover,
.hl-profile.open .hl-profile-trigger {
    border-color: #e8e0f0;
    background: #faf8fc;
}

.hl-trigger-avatar-wrap {
    position: relative;
    flex-shrink: 0;
}

.hl-profile-avatar {
    width: 39px;
    height: 39px;
    display: block;
    border: 2px solid #eee8f5;
    border-radius: 50%;
    object-fit: cover;
}

.hl-trigger-status {
    position: absolute;
    right: 0;
    bottom: 0;
    width: 10px;
    height: 10px;
    border: 2px solid #fff;
    border-radius: 50%;
    background: #35a879;
}

.hl-trigger-info {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 3px;
    min-width: 0;
}

.hl-trigger-label {
    color: #a0a8b4;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1px;
}

.hl-profile-name {
    max-width: 125px;
    overflow: hidden;
    color: var(--hl-navy);
    font-size: 12px;
    font-weight: 700;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.hl-trigger-arrow {
    width: 15px;
    height: 15px;
    flex-shrink: 0;
    color: #8993a3;
    transition: transform .2s ease;
}

.hl-profile.open .hl-trigger-arrow {
    transform: rotate(180deg);
}

/* =========================================
   PROFILE DROPDOWN
========================================= */

.hl-dropdown {
    position: absolute;
    top: calc(100% + 12px);
    right: 0;
    width: 340px;
    max-width: calc(100vw - 24px);
    max-height: min(680px, calc(100vh - 105px));
    overflow-y: auto;
    padding: 12px;
    border: 1px solid var(--hl-border);
    border-radius: 16px;
    background: #fff;
    box-shadow: var(--hl-shadow);
    opacity: 0;
    visibility: hidden;
    pointer-events: none;
    transform: translateY(8px);
    transition: opacity .2s ease, transform .2s ease, visibility .2s ease;
    z-index: 10002;
}

.hl-profile.open .hl-dropdown {
    opacity: 1;
    visibility: visible;
    pointer-events: auto;
    transform: translateY(0);
}

/* =========================================
   PROFILE IDENTITY
========================================= */

.hl-identity {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 15px;
    border: 1px solid #eee9f4;
    border-radius: 12px;
    background: linear-gradient(135deg, #f8f5fc, #fff);
}

.hl-identity-avatar-wrap {
    position: relative;
    flex-shrink: 0;
}

.hl-identity-avatar {
    width: 54px;
    height: 54px;
    display: block;
    border: 3px solid #fff;
    border-radius: 50%;
    object-fit: cover;
    box-shadow: 0 3px 12px rgba(23, 36, 58, .1);
}

.hl-identity-dot {
    position: absolute;
    right: 0;
    bottom: 1px;
    width: 12px;
    height: 12px;
    border: 2px solid #fff;
    border-radius: 50%;
    background: #35a879;
}

.hl-identity-info {
    flex: 1;
    min-width: 0;
}

.hl-identity-name {
    display: block;
    overflow: hidden;
    color: var(--hl-navy);
    font-size: 14px;
    font-weight: 800;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.hl-identity-email {
    display: block;
    overflow: hidden;
    margin-top: 5px;
    color: var(--hl-muted);
    font-size: 11px;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.hl-account-state {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    margin-top: 8px;
    padding: 4px 8px;
    border-radius: 20px;
    background: #eaf7f0;
    color: #258358;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: .4px;
    text-transform: uppercase;
}

.hl-account-state svg {
    width: 11px;
    height: 11px;
}

/* =========================================
   BOOKING SHORTCUT
========================================= */

.hl-booking-shortcut {
    display: flex;
    align-items: center;
    gap: 11px;
    margin-top: 10px;
    padding: 12px;
    border: 1px solid #eee9f4;
    border-radius: 10px;
    background: #fff;
    text-decoration: none;
    transition: background .2s ease, border-color .2s ease;
}

.hl-booking-shortcut:hover {
    border-color: #d7c6e8;
    background: #faf8fc;
}

.hl-booking-icon {
    width: 37px;
    height: 37px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    border-radius: 9px;
    background: var(--hl-purple-soft);
    color: var(--hl-purple);
}

.hl-booking-icon svg {
    width: 18px;
    height: 18px;
}

.hl-booking-copy {
    flex: 1;
    min-width: 0;
}

.hl-booking-copy strong {
    display: block;
    color: var(--hl-navy);
    font-size: 11px;
    font-weight: 800;
}

.hl-booking-copy span {
    display: block;
    margin-top: 4px;
    color: var(--hl-muted);
    font-size: 10px;
}

.hl-booking-arrow {
    width: 15px;
    height: 15px;
    color: #a4aebb;
}

/* =========================================
   DROPDOWN LINKS
========================================= */

.hl-menu-section {
    padding: 13px 3px 3px;
}

.hl-menu-heading {
    padding: 0 9px 8px;
    color: #9ba5b2;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1.1px;
    text-transform: uppercase;
}

.hl-menu-link {
    display: flex;
    align-items: center;
    gap: 11px;
    min-height: 43px;
    margin-bottom: 3px;
    padding: 10px;
    border: 1px solid transparent;
    border-radius: 9px;
    color: #526075;
    font-size: 12px;
    font-weight: 700;
    text-decoration: none;
    transition: background .18s ease, color .18s ease;
}

.hl-menu-link:hover,
.hl-menu-link.active {
    background: var(--hl-purple-soft);
    color: var(--hl-purple);
}

.hl-menu-icon {
    width: 19px;
    height: 19px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.hl-menu-icon svg {
    width: 17px;
    height: 17px;
}

.hl-menu-text {
    flex: 1;
    min-width: 0;
}

.hl-menu-chevron {
    width: 14px;
    height: 14px;
    flex-shrink: 0;
    color: #b5bdc8;
}

.hl-message-badge {
    min-width: 20px;
    height: 20px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0 6px;
    border-radius: 20px;
    background: var(--hl-purple);
    color: #fff;
    font-size: 9px;
    font-weight: 800;
    flex-shrink: 0;
}

.hl-dropdown-divider {
    height: 1px;
    margin: 7px 5px;
    background: #edf0f4;
}

.hl-menu-link.logout {
    color: var(--hl-red);
}

.hl-menu-link.logout:hover {
    background: #fff2f2;
    color: #a52f39;
}

.hl-dropdown-footer {
    padding: 10px 5px 3px;
    text-align: center;
}

.hl-footer-brand {
    color: #a1a9b4;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 12px;
    font-weight: 600;
}

.hl-footer-caption {
    display: block;
    margin-top: 3px;
    color: #b0b7c1;
    font-size: 9px;
}

/* =========================================
   MOBILE MENU BUTTON
========================================= */

.hl-menu-toggle {
    width: 42px;
    height: 42px;
    display: none;
    align-items: center;
    justify-content: center;
    flex-direction: column;
    gap: 5px;
    border: 1px solid var(--hl-border);
    border-radius: 10px;
    background: #fff;
    cursor: pointer;
    flex-shrink: 0;
}

.hl-menu-toggle span {
    width: 18px;
    height: 2px;
    display: block;
    border-radius: 3px;
    background: var(--hl-navy);
    transition: transform .2s ease, opacity .2s ease;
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

/* =========================================
   MOBILE OVERLAY
========================================= */

.hl-nav-overlay {
    position: fixed;
    inset: 0;
    z-index: 9996;
    background: rgba(12, 22, 37, .45);
    opacity: 0;
    visibility: hidden;
    pointer-events: none;
    transition: opacity .2s ease, visibility .2s ease;
}

.hl-nav-overlay.active {
    opacity: 1;
    visibility: visible;
    pointer-events: auto;
}

body.hl-menu-open {
    overflow: hidden;
}

/* =========================================
   TABLET
========================================= */

@media (max-width: 1050px) {
    .hl-nav-container {
        padding: 0 22px;
        gap: 16px;
    }

    .hl-nav-links {
        gap: 20px;
    }

    .hl-brand-name {
        font-size: 24px;
    }

    .hl-profile-name {
        max-width: 95px;
    }
}

/* =========================================
   MOBILE
========================================= */

@media (max-width: 768px) {
    .hl-nav-container {
        min-height: 72px;
        padding: 0 16px;
        gap: 10px;
    }

    .hl-brand {
        gap: 8px;
    }

    .hl-brand-mark {
        width: 38px;
        height: 38px;
        font-size: 22px;
    }

    .hl-brand-name {
        font-size: 23px;
    }

    .hl-nav-actions {
        margin-left: auto;
        gap: 8px;
    }

    /* Compact profile button on mobile */
    .hl-profile-trigger {
        width: 43px;
        height: 43px;
        min-height: 43px;
        justify-content: center;
        padding: 3px;
        border: 1px solid var(--hl-border);
        border-radius: 50%;
    }

    .hl-trigger-info,
    .hl-trigger-arrow,
    .hl-trigger-status {
        display: none;
    }

    .hl-profile-avatar {
        width: 35px;
        height: 35px;
        border: 0;
    }

    /* Mobile dropdown: fixed to viewport */
    .hl-dropdown {
        position: fixed;
        top: 80px;
        right: 12px;
        left: auto;
        width: 350px;
        max-width: calc(100vw - 24px);
        max-height: calc(100dvh - 94px);
        overflow-y: auto;
        border-radius: 14px;
        transform: translateY(8px);
    }

    .hl-profile.open .hl-dropdown {
        transform: translateY(0);
    }

    .hl-menu-toggle {
        display: flex;
    }

    /* Mobile navigation panel */
    .hl-nav-menu {
        position: fixed;
        top: 80px;
        left: 50%;
        z-index: 9999;
        width: calc(100% - 24px);
        max-width: 440px;
        max-height: calc(100dvh - 96px);
        display: block;
        overflow-y: auto;
        padding: 12px;
        border: 1px solid var(--hl-border);
        border-radius: 14px;
        background: #fff;
        box-shadow: var(--hl-shadow);
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
        transform: translate(-50%, -8px);
        transition: opacity .2s ease, transform .2s ease, visibility .2s ease;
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
        gap: 2px;
    }

    .hl-nav-links li {
        width: 100%;
    }

    .hl-nav-links a {
        width: 100%;
        min-height: 47px;
        padding: 12px;
        border-radius: 8px;
        font-size: 13px;
    }

    .hl-nav-links a::after {
        display: none;
    }

    .hl-nav-links a.active {
        background: var(--hl-purple-soft);
        color: var(--hl-purple);
    }

    .hl-login-btn {
        min-height: 40px;
        padding: 0 14px;
    }
}

/* =========================================
   SMALL MOBILE
========================================= */

@media (max-width: 380px) {
    .hl-nav-container {
        padding: 0 11px;
        gap: 7px;
    }

    .hl-brand-mark {
        width: 35px;
        height: 35px;
        font-size: 20px;
    }

    .hl-brand-name {
        font-size: 21px;
    }

    .hl-profile-trigger {
        width: 40px;
        height: 40px;
    }

    .hl-profile-avatar {
        width: 33px;
        height: 33px;
    }

    .hl-menu-toggle {
        width: 40px;
        height: 40px;
    }

    .hl-dropdown {
        right: 10px;
        max-width: calc(100vw - 20px);
    }
}

/* =========================================
   ACCESSIBILITY
========================================= */

.hl-navbar a:focus-visible,
.hl-navbar button:focus-visible {
    outline: 3px solid rgba(118, 83, 166, .35);
    outline-offset: 3px;
}

@media (prefers-reduced-motion: reduce) {
    .hl-navbar *,
    .hl-nav-overlay {
        transition-duration: .01ms !important;
        animation-duration: .01ms !important;
    }
}

    </style>

</head>

<body>

<div class="hl-nav-overlay" id="hlNavOverlay"></div>

<header class="hl-navbar">

    <div class="hl-nav-container">

        <!-- BRAND -->

        <a href="/hotel-booking/"
           class="hl-brand"
           aria-label="HotelLux homepage">

            <span class="hl-brand-mark">H</span>

            <span class="hl-brand-name">
                Hotel<span>Lux</span>
            </span>

        </a>

        <!-- MAIN NAVIGATION -->

        <nav class="hl-nav-menu"
             id="hlNavMenu"
             aria-label="Main navigation">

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

        </nav>

        <!-- ACCOUNT ACTIONS -->

        <div class="hl-nav-actions">

            <?php if ($isLoggedIn): ?>

                <div class="hl-profile" id="hlProfile">

                    <!-- PROFILE BUTTON -->

                    <button
                        type="button"
                        class="hl-profile-trigger"
                        id="hlProfileTrigger"
                        aria-expanded="false"
                        aria-controls="hlProfileDropdown"
                        aria-haspopup="true"
                        aria-label="Open account menu"
                    >

                        <span class="hl-trigger-avatar-wrap">

                            <img
                                src="<?php echo $escape($avatar); ?>"
                                class="hl-profile-avatar"
                                alt=""
                            >

                            <span class="hl-trigger-status"></span>

                        </span>

                        <span class="hl-trigger-info">

                            <span class="hl-trigger-label">
                                MY ACCOUNT
                            </span>

                            <span class="hl-profile-name">
                                <?php echo $escape($userName); ?>
                            </span>

                        </span>

                        <svg
                            class="hl-trigger-arrow"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        >
                            <path d="m6 9 6 6 6-6"/>
                        </svg>

                    </button>

                    <!-- ACCOUNT DROPDOWN -->

                    <div
                        class="hl-dropdown"
                        id="hlProfileDropdown"
                    >

                        <!-- CUSTOMER DETAILS -->

                        <div class="hl-identity">

                            <div class="hl-identity-avatar-wrap">

                                <img
                                    src="<?php echo $escape($avatar); ?>"
                                    class="hl-identity-avatar"
                                    alt="Customer profile"
                                >

                                <span class="hl-identity-dot"></span>

                            </div>

                            <div class="hl-identity-info">

                                <strong class="hl-identity-name">
                                    <?php echo $escape($userName); ?>
                                </strong>

                                <span class="hl-identity-email">
                                    <?php echo $escape($userEmail); ?>
                                </span>

                                <span class="hl-account-state">

                                    <svg
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="2.5"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        aria-hidden="true"
                                    >
                                        <path d="m5 12 4 4L19 6"/>
                                    </svg>

                                    Account Active

                                </span>

                            </div>

                        </div>

                        <!-- BOOKING SHORTCUT -->

                        <a
                            href="/hotel-booking/my-bookings.php"
                            class="hl-booking-shortcut"
                        >

                            <span class="hl-booking-icon">

                                <svg
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="1.8"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    aria-hidden="true"
                                >
                                    <rect x="3" y="4" width="18" height="17" rx="2"/>
                                    <path d="M16 2v4M8 2v4M3 10h18"/>
                                    <path d="m9 15 2 2 4-4"/>
                                </svg>

                            </span>

                            <span class="hl-booking-copy">

                                <strong>Manage Your Bookings</strong>

                                <span>View and manage your reservations</span>

                            </span>

                            <svg
                                class="hl-booking-arrow"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.8"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                aria-hidden="true"
                            >
                                <path d="m9 18 6-6-6-6"/>
                            </svg>

                        </a>

                        <!-- PERSONAL ACCOUNT -->

                        <div class="hl-menu-section">

                            <div class="hl-menu-heading">
                                Personal Account
                            </div>

                            <a
                                href="/hotel-booking/profile.php"
                                class="hl-menu-link <?php echo ($currentPage === 'profile.php') ? 'active' : ''; ?>"
                            >

                                <span class="hl-menu-icon">
                                    <svg viewBox="0 0 24 24"
                                         fill="none"
                                         stroke="currentColor"
                                         stroke-width="1.8"
                                         stroke-linecap="round"
                                         stroke-linejoin="round"
                                         aria-hidden="true">
                                        <circle cx="12" cy="8" r="4"/>
                                        <path d="M5 21v-2a7 7 0 0 1 14 0v2"/>
                                    </svg>
                                </span>

                                <span class="hl-menu-text">My Profile</span>

                                <svg class="hl-menu-chevron"
                                     viewBox="0 0 24 24"
                                     fill="none"
                                     stroke="currentColor"
                                     stroke-width="2"
                                     aria-hidden="true">
                                    <path d="m9 18 6-6-6-6"/>
                                </svg>

                            </a>

                            <a
                                href="/hotel-booking/my-bookings.php"
                                class="hl-menu-link <?php echo ($currentPage === 'my-bookings.php') ? 'active' : ''; ?>"
                            >

                                <span class="hl-menu-icon">
                                    <svg viewBox="0 0 24 24"
                                         fill="none"
                                         stroke="currentColor"
                                         stroke-width="1.8"
                                         stroke-linecap="round"
                                         stroke-linejoin="round"
                                         aria-hidden="true">
                                        <rect x="3" y="4" width="18" height="17" rx="2"/>
                                        <path d="M16 2v4M8 2v4M3 10h18"/>
                                        <path d="m9 15 2 2 4-4"/>
                                    </svg>
                                </span>

                                <span class="hl-menu-text">My Bookings</span>

                                <svg class="hl-menu-chevron"
                                     viewBox="0 0 24 24"
                                     fill="none"
                                     stroke="currentColor"
                                     stroke-width="2"
                                     aria-hidden="true">
                                    <path d="m9 18 6-6-6-6"/>
                                </svg>

                            </a>

                        </div>

                        <div class="hl-dropdown-divider"></div>

                        <!-- GUEST EXPERIENCE -->

                        <div class="hl-menu-section">

                            <div class="hl-menu-heading">
                                Guest Experience
                            </div>

                            <a
                                href="/hotel-booking/my-messages.php"
                                class="hl-menu-link <?php echo ($currentPage === 'my-messages.php') ? 'active' : ''; ?>"
                            >

                                <span class="hl-menu-icon">
                                    <svg viewBox="0 0 24 24"
                                         fill="none"
                                         stroke="currentColor"
                                         stroke-width="1.8"
                                         stroke-linecap="round"
                                         stroke-linejoin="round"
                                         aria-hidden="true">
                                        <rect x="2" y="4" width="20" height="16" rx="3"/>
                                        <path d="m22 7-10 7L2 7"/>
                                    </svg>
                                </span>

                                <span class="hl-menu-text">My Messages</span>

                                <?php if ($unreadMessageCount > 0): ?>
                                    <span class="hl-message-badge">
                                        <?php echo $escape($unreadBadgeLabel); ?>
                                    </span>
                                <?php endif; ?>

                                <svg class="hl-menu-chevron"
                                     viewBox="0 0 24 24"
                                     fill="none"
                                     stroke="currentColor"
                                     stroke-width="2"
                                     aria-hidden="true">
                                    <path d="m9 18 6-6-6-6"/>
                                </svg>

                            </a>

                            <a
                                href="/hotel-booking/guest-services.php"
                                class="hl-menu-link <?php echo ($currentPage === 'guest-services.php') ? 'active' : ''; ?>"
                            >

                                <span class="hl-menu-icon">
                                    <svg viewBox="0 0 24 24"
                                         fill="none"
                                         stroke="currentColor"
                                         stroke-width="1.8"
                                         stroke-linecap="round"
                                         stroke-linejoin="round"
                                         aria-hidden="true">
                                        <path d="M3 21h18"/>
                                        <path d="M5 21V7l8-4v18"/>
                                        <path d="M19 21V11l-6-4"/>
                                        <path d="M9 9v.01M9 13v.01M9 17v.01"/>
                                        <path d="M16 13v.01M16 17v.01"/>
                                    </svg>
                                </span>

                                <span class="hl-menu-text">Guest Services</span>

                                <svg class="hl-menu-chevron"
                                     viewBox="0 0 24 24"
                                     fill="none"
                                     stroke="currentColor"
                                     stroke-width="2"
                                     aria-hidden="true">
                                    <path d="m9 18 6-6-6-6"/>
                                </svg>

                            </a>

                        </div>

                        <div class="hl-dropdown-divider"></div>

                        <!-- SIGN OUT -->

                        <div class="hl-menu-section" style="padding-top:3px;">

                            <a
                                href="/hotel-booking/auth/logout.php"
                                class="hl-menu-link logout"
                            >

                                <span class="hl-menu-icon">
                                    <svg viewBox="0 0 24 24"
                                         fill="none"
                                         stroke="currentColor"
                                         stroke-width="1.8"
                                         stroke-linecap="round"
                                         stroke-linejoin="round"
                                         aria-hidden="true">
                                        <path d="M10 17l5-5-5-5"/>
                                        <path d="M15 12H3"/>
                                        <path d="M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"/>
                                    </svg>
                                </span>

                                <span class="hl-menu-text">Sign Out</span>

                            </a>

                        </div>

                        <!-- FOOTER -->

                        <div class="hl-dropdown-footer">

                            <div class="hl-footer-brand">HotelLux</div>

                            <span class="hl-footer-caption">
                                Your comfort. Our commitment.
                            </span>

                        </div>

                    </div>

                </div>

            <?php else: ?>

                <a href="/hotel-booking/auth/login.php"
                   class="hl-login-btn">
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

<script>

document.addEventListener("DOMContentLoaded", function () {

    const menuToggle = document.getElementById("hlMenuToggle");
    const navMenu = document.getElementById("hlNavMenu");
    const overlay = document.getElementById("hlNavOverlay");

    const profile = document.getElementById("hlProfile");
    const profileTrigger = document.getElementById("hlProfileTrigger");
    const profileDropdown = document.getElementById("hlProfileDropdown");

    /* =========================================
       MOBILE NAVIGATION
    ========================================= */

    function openMobileMenu() {

        if (!menuToggle || !navMenu || !overlay) return;

        closeProfile();

        navMenu.classList.add("active");
        overlay.classList.add("active");
        menuToggle.classList.add("active");

        document.body.classList.add("hl-menu-open");

        menuToggle.setAttribute("aria-expanded", "true");
        menuToggle.setAttribute("aria-label", "Close navigation menu");
    }

    function closeMobileMenu() {

        if (!menuToggle || !navMenu || !overlay) return;

        navMenu.classList.remove("active");
        overlay.classList.remove("active");
        menuToggle.classList.remove("active");

        document.body.classList.remove("hl-menu-open");

        menuToggle.setAttribute("aria-expanded", "false");
        menuToggle.setAttribute("aria-label", "Open navigation menu");
    }

    /* =========================================
       PROFILE DROPDOWN
    ========================================= */

    function openProfile() {

        if (!profile || !profileTrigger) return;

        closeMobileMenu();

        profile.classList.add("open");
        profileTrigger.setAttribute("aria-expanded", "true");
    }

    function closeProfile() {

        if (!profile || !profileTrigger) return;

        profile.classList.remove("open");
        profileTrigger.setAttribute("aria-expanded", "false");
    }

    function toggleProfile() {

        if (!profile) return;

        if (profile.classList.contains("open")) {
            closeProfile();
        } else {
            openProfile();
        }
    }

    /* =========================================
       BUTTON EVENTS
    ========================================= */

    if (menuToggle) {
        menuToggle.addEventListener("click", function () {

            if (navMenu && navMenu.classList.contains("active")) {
                closeMobileMenu();
            } else {
                openMobileMenu();
            }

        });
    }

    if (profileTrigger) {
        profileTrigger.addEventListener("click", function (event) {
            event.stopPropagation();
            toggleProfile();
        });
    }

    if (profileDropdown) {
        profileDropdown.addEventListener("click", function (event) {
            event.stopPropagation();
        });
    }

    /* =========================================
       OVERLAY
    ========================================= */

    if (overlay) {
        overlay.addEventListener("click", function () {
            closeMobileMenu();
        });
    }

    /* =========================================
       NAVIGATION LINK CLICK
    ========================================= */

    if (navMenu) {
        navMenu.querySelectorAll("a").forEach(function (link) {
            link.addEventListener("click", function () {
                closeMobileMenu();
            });
        });
    }

    /* =========================================
       PROFILE LINK CLICK
    ========================================= */

    if (profileDropdown) {
        profileDropdown.querySelectorAll("a").forEach(function (link) {
            link.addEventListener("click", function () {
                closeProfile();
            });
        });
    }

    /* =========================================
       OUTSIDE CLICK
    ========================================= */

    document.addEventListener("click", function (event) {

        if (profile && !profile.contains(event.target)) {
            closeProfile();
        }

        if (
            navMenu &&
            menuToggle &&
            !navMenu.contains(event.target) &&
            !menuToggle.contains(event.target)
        ) {
            closeMobileMenu();
        }

    });

    /* =========================================
       ESCAPE KEY
    ========================================= */

    document.addEventListener("keydown", function (event) {

        if (event.key === "Escape") {
            closeProfile();
            closeMobileMenu();
        }

    });

    /* =========================================
       RESIZE RESET
    ========================================= */

    window.addEventListener("resize", function () {

        if (window.innerWidth > 768) {
            closeMobileMenu();
        }

        closeProfile();

    });

});

</script>

</body>
</html>
