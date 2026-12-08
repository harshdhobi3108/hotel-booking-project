<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HOTEL LUX - PREMIUM CUSTOMER DIGITAL MENU
|--------------------------------------------------------------------------
| Theme: Luxury Plum / Warm Ivory / Champagne Gold
| Desktop: Premium restaurant menu cards
| Mobile: Refined compact ordering cards
| Food type: Standard packaging-style veg/non-veg indicator
| Cart: Compact + Add button overlaid at image bottom-centre
| File: restaurant/menu.php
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

function customerMenuEscape($value): string
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function customerMenuImageUrl(?string $image): string
{
    $image = trim((string)$image);

    if ($image === '') {
        return '';
    }

    $image = str_replace('\\', '/', $image);

    if (
        str_contains($image, '..') ||
        str_starts_with($image, '/') ||
        preg_match('/^[a-z]+:/i', $image)
    ) {
        return '';
    }

    $filename = basename($image);

    if ($filename === '' || $filename === '.' || $filename === '..') {
        return '';
    }

    return rtrim(RESTAURANT_BASE_URL, '/') .
        '/assets/images/menu/' .
        rawurlencode($filename);
}

function customerMenuPrice($price): string
{
    return '₹' . number_format((float)$price, 2);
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

$tokenFormatValid = (
    strlen($token) === 64 &&
    preg_match('/\A[a-fA-F0-9]{64}\z/', $token) === 1
);

if ($token === '') {

    http_response_code(400);

    $pageError = 'QR token is missing. Please scan the QR code provided on your restaurant table.';

    error_log('HotelLux Restaurant: QR token missing.');

} elseif (!$tokenFormatValid) {

    http_response_code(400);

    $pageError = 'Invalid QR code. Please scan the restaurant table QR code again.';

    error_log('HotelLux Restaurant: Invalid QR token format.');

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

        error_log(
            'HotelLux Restaurant: Table query preparation failed: ' .
            $conn->error
        );

        http_response_code(500);

        $pageError = 'Unable to verify your restaurant table. Please try again.';

    } else {

        $stmt->bind_param('s', $token);

        if (!$stmt->execute()) {

            error_log(
                'HotelLux Restaurant: Table query execution failed: ' .
                $stmt->error
            );

            http_response_code(500);

            $pageError = 'Unable to verify your restaurant table. Please try again.';

        } else {

            $result = $stmt->get_result();
            $table = $result ? $result->fetch_assoc() : null;

            if (!$table) {

                http_response_code(404);

                $pageError = 'This QR code is not registered with our restaurant. Please ask restaurant staff for a valid QR code.';

            } elseif (strtolower((string)$table['status']) !== 'active') {

                http_response_code(403);

                $pageError = 'This restaurant table is currently inactive. Please contact restaurant staff.';

                $table = null;
            }
        }

        $stmt->close();
    }
}

/*
|--------------------------------------------------------------------------
| CUSTOMER TABLE SESSION ISOLATION
|--------------------------------------------------------------------------
*/

if ($pageError === '' && is_array($table)) {

    $previousTableToken = (string)(
        $_SESSION['restaurant_customer_table_token'] ?? ''
    );

    $previousTableId = (int)(
        $_SESSION['restaurant_customer_table_id'] ?? 0
    );

    $currentTableId = (int)$table['id'];

    $sameTableSession = (
        $previousTableToken !== '' &&
        hash_equals($previousTableToken, $token) &&
        $previousTableId === $currentTableId
    );

    if (!$sameTableSession) {

        unset(
            $_SESSION['restaurant_customer_order_id'],
            $_SESSION['restaurant_customer_order_ids']
        );

        $_SESSION['restaurant_customer_table_token'] = $token;
        $_SESSION['restaurant_customer_table_id'] = $currentTableId;

        $_SESSION['restaurant_customer_table_number'] =
            (string)$table['table_number'];
    }
}

/*
|--------------------------------------------------------------------------
| LOAD CATEGORIES AND MENU ITEMS
|--------------------------------------------------------------------------
*/

$categories = [];
$menuItems = [];

if ($pageError === '') {

    $categoryQuery = "
        SELECT
            id,
            category_name,
            description,
            image,
            sort_order
        FROM restaurant_categories
        WHERE status = 'active'
        ORDER BY sort_order ASC, category_name ASC
    ";

    $categoryResult = $conn->query($categoryQuery);

    if ($categoryResult) {

        while ($row = $categoryResult->fetch_assoc()) {
            $categories[] = $row;
        }

    } else {

        error_log(
            'HotelLux Restaurant: Category query failed: ' .
            $conn->error
        );
    }

    $itemQuery = "
        SELECT
            mi.id AS item_id,
            mi.category_id,
            mi.item_name,
            mi.description,
            mi.price,
            mi.image,
            mi.food_type,
            mi.preparation_time,
            mi.is_featured,
            rc.category_name
        FROM restaurant_menu_items mi
        INNER JOIN restaurant_categories rc
            ON rc.id = mi.category_id
        WHERE
            mi.is_available = 1
            AND rc.status = 'active'
        ORDER BY
            mi.is_featured DESC,
            rc.sort_order ASC,
            mi.item_name ASC
    ";

    $itemResult = $conn->query($itemQuery);

    if ($itemResult) {

        while ($row = $itemResult->fetch_assoc()) {
            $menuItems[] = $row;
        }

    } else {

        error_log(
            'HotelLux Restaurant: Menu item query failed: ' .
            $conn->error
        );
    }
}

/*
|--------------------------------------------------------------------------
| PAGE CONFIGURATION
|--------------------------------------------------------------------------
*/

$restaurantName = defined('RESTAURANT_NAME')
    ? RESTAURANT_NAME
    : 'HotelLux Restaurant';

$baseUrl = rtrim(RESTAURANT_BASE_URL, '/');

$tableName = '';

if ($table) {
    $tableName = !empty($table['table_name'])
        ? $table['table_name']
        : $table['table_number'];
}

$totalMenuItems = count($menuItems);

?>
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0, viewport-fit=cover"
    >

    <meta name="theme-color" content="#251a2d">
    <meta name="robots" content="noindex, nofollow">

    <title>
        <?= customerMenuEscape($restaurantName) ?> | Digital Menu
    </title>

    <meta
        name="description"
        content="Explore the HotelLux restaurant menu and order directly from your table."
    >

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@500;600;700&display=swap"
        rel="stylesheet"
    >

    <style>

        /*
        |--------------------------------------------------------------------------
        | DESIGN TOKENS
        |--------------------------------------------------------------------------
        */

        :root {
            --plum: #2b2032;
            --plum-dark: #211728;
            --plum-light: #493750;

            --gold: #b38a53;
            --gold-light: #d5b98b;

            --cream: #f8f5ef;
            --paper: #fffefa;

            --ink: #302b31;
            --muted: #817a76;

            --line: #e9e1d7;

            --green: #26764f;
            --red: #b54848;
            --egg: #a7792e;

            --page-width: 1240px;
            --radius-card: 13px;
        }

        *,
        *::before,
        *::after {
            box-sizing: border-box;
        }

        html {
            scroll-behavior: smooth;
            scroll-padding-top: 110px;
            -webkit-text-size-adjust: 100%;
        }

        body {
            margin: 0;
            min-height: 100vh;
            overflow-x: hidden;

            background:
                radial-gradient(
                    ellipse at 50% 0%,
                    rgba(211, 190, 159, .12),
                    transparent 42%
                ),
                var(--cream);

            color: var(--ink);
            font-family: 'DM Sans', sans-serif;
            -webkit-font-smoothing: antialiased;
        }

        button,
        input {
            font: inherit;
        }

        button {
            -webkit-tap-highlight-color: transparent;
        }

        img {
            display: block;
            max-width: 100%;
        }

        .page-container {
            width: min(calc(100% - 56px), var(--page-width));
            margin-inline: auto;
        }

        /*
        |--------------------------------------------------------------------------
        | EDITORIAL HERO
        |--------------------------------------------------------------------------
        */

        .menu-hero {
            position: relative;
            padding: 43px 0 29px;
        }

        .hero-topline {
            display: flex;
            align-items: center;
            gap: 11px;

            color: var(--gold);
            font-size: 9px;
            font-weight: 800;
            letter-spacing: 2.2px;
            text-transform: uppercase;
        }

        .hero-topline::before {
            width: 30px;
            height: 1px;
            background: var(--gold);
            content: "";
        }

        .hero-title {
            margin: 15px 0 0;

            color: var(--plum);
            font-family: 'Playfair Display', serif;
            font-size: clamp(42px, 5.4vw, 68px);
            font-weight: 600;
            letter-spacing: -1.7px;
            line-height: 1.02;
        }

        .hero-title span {
            color: var(--gold);
            font-style: italic;
            font-weight: 500;
        }

        .hero-description {
            max-width: 560px;
            margin: 17px 0 0;

            color: var(--muted);
            font-size: 13px;
            line-height: 1.85;
        }

        .hero-meta {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 13px;
            margin-top: 19px;
        }

        .hero-meta-item {
            display: inline-flex;
            align-items: center;
            gap: 8px;

            color: #756d67;
            font-size: 10px;
            font-weight: 700;
        }

        .hero-meta-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: var(--gold);
            box-shadow: 0 0 0 4px rgba(179, 138, 83, .12);
        }

        .hero-meta-divider {
            width: 1px;
            height: 13px;
            background: #d9cfc2;
        }

        /*
        |--------------------------------------------------------------------------
        | SEARCH
        |--------------------------------------------------------------------------
        */

        .search-wrapper {
            position: relative;
        }

        .search-icon {
            position: absolute;
            top: 50%;
            left: 17px;

            width: 18px;
            height: 18px;

            transform: translateY(-50%);
            color: #8d837a;
            pointer-events: none;
        }

        .search-input {
            display: block;
            width: 100%;
            height: 54px;
            padding: 0 48px;

            border: 1px solid #e5dbce;
            border-radius: 10px;
            outline: none;

            background: rgba(255, 254, 250, .92);
            color: var(--ink);
            font-size: 12px;

            box-shadow: 0 4px 18px rgba(43, 32, 50, .025);

            transition: border-color .2s, box-shadow .2s, background .2s;
        }

        .search-input::placeholder {
            color: #a39a91;
        }

        .search-input:focus {
            border-color: var(--gold);
            background: #fffefa;
            box-shadow: 0 0 0 4px rgba(179, 138, 83, .12);
        }

        .search-clear {
            position: absolute;
            top: 50%;
            right: 11px;

            display: none;
            align-items: center;
            justify-content: center;

            width: 31px;
            height: 31px;

            transform: translateY(-50%);
            border: 0;
            border-radius: 50%;

            background: #f0eae1;
            color: #746b63;

            font-size: 20px;
            cursor: pointer;
        }

        .search-clear.visible {
            display: flex;
        }

        /*
        |--------------------------------------------------------------------------
        | CATEGORY NAVIGATION
        |--------------------------------------------------------------------------
        */

        .category-area {
            position: sticky;
            top: 0;
            z-index: 30;

            margin: 16px -28px 0;
            padding: 12px 28px;

            border-top: 1px solid rgba(179, 138, 83, .12);
            border-bottom: 1px solid rgba(179, 138, 83, .16);

            background: rgba(248, 245, 239, .94);

            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
        }

        .category-navigation {
            display: flex;
            align-items: center;
            gap: 9px;

            overflow-x: auto;
            overflow-y: hidden;

            scrollbar-width: none;
            -webkit-overflow-scrolling: touch;
        }

        .category-navigation::-webkit-scrollbar {
            display: none;
        }

        .category-button {
            flex: 0 0 auto;
            min-height: 39px;
            padding: 9px 16px;

            border: 1px solid #e2d7c8;
            border-radius: 30px;

            background: rgba(255, 254, 250, .88);
            color: #756c64;

            font-size: 10px;
            font-weight: 700;
            white-space: nowrap;
            cursor: pointer;

            transition: background .2s, border-color .2s, color .2s, transform .2s;
        }

        .category-button:hover {
            border-color: var(--gold);
            color: var(--plum);
        }

        .category-button:active {
            transform: scale(.97);
        }

        .category-button.active {
            border-color: var(--plum);
            background: var(--plum);
            color: #fff;
        }

        .category-button:focus-visible {
            outline: 2px solid var(--gold);
            outline-offset: 3px;
        }

        /*
        |--------------------------------------------------------------------------
        | MENU SECTION
        |--------------------------------------------------------------------------
        */

        .menu-section {
            padding: 34px 0 52px;
        }

        .menu-section-heading {
            display: flex;
            align-items: end;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 22px;
        }

        .section-kicker {
            display: block;
            margin-bottom: 7px;

            color: var(--gold);
            font-size: 9px;
            font-weight: 800;
            letter-spacing: 1.9px;
            text-transform: uppercase;
        }

        .menu-section-heading h2 {
            margin: 0;

            color: var(--plum);
            font-family: 'Playfair Display', serif;
            font-size: 32px;
            font-weight: 600;
            letter-spacing: -.4px;
            line-height: 1.15;
        }

        .section-note {
            padding-bottom: 4px;
            color: #92877c;
            font-size: 10px;
        }

        /*
        |--------------------------------------------------------------------------
        | MENU GRID
        |--------------------------------------------------------------------------
        */

        .menu-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 22px;
        }

        .menu-item {
            display: grid;
            grid-template-columns: minmax(0, 1fr);
            grid-template-rows: 225px 1fr;

            min-width: 0;
            overflow: hidden;

            border: 1px solid #e8dece;
            border-radius: var(--radius-card);

            background: var(--paper);

            box-shadow: 0 5px 20px rgba(43, 32, 50, .045);

            transition:
                border-color .25s ease,
                box-shadow .25s ease,
                transform .25s ease;
        }

        .menu-item:hover {
            transform: translateY(-3px);
            border-color: rgba(179, 138, 83, .55);
            box-shadow: 0 12px 28px rgba(43, 32, 50, .09);
        }

        .menu-image-wrapper {
            grid-column: 1;
            grid-row: 1;

            position: relative;
            height: 225px;
            overflow: hidden;
            background: #eee6da;
        }

        .menu-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform .5s ease;
        }

        .menu-item:hover .menu-image {
            transform: scale(1.045);
        }

        .image-placeholder {
            display: flex;
            align-items: center;
            justify-content: center;

            width: 100%;
            height: 100%;
            padding: 18px;

            background: linear-gradient(135deg, #eee6da, #ded2c2);
            color: #978a7a;

            font-size: 10px;
            font-weight: 700;
            letter-spacing: 1px;
            text-align: center;
            text-transform: uppercase;
        }

        .image-shade {
            position: absolute;
            inset: 35% 0 0;

            background: linear-gradient(
                to bottom,
                transparent,
                rgba(28, 19, 33, .22)
            );

            pointer-events: none;
        }

        .featured-label {
            position: absolute;
            top: 13px;
            left: 13px;

            display: inline-flex;
            align-items: center;
            gap: 6px;

            padding: 8px 11px;

            border: 1px solid rgba(234, 220, 197, .3);
            border-radius: 30px;

            background: rgba(36, 23, 47, .91);
            color: #f2dfbd;

            font-size: 8px;
            font-weight: 800;
            letter-spacing: .6px;
            text-transform: uppercase;

            backdrop-filter: blur(8px);
        }

        .featured-label svg {
            width: 12px;
            height: 12px;
        }

        /*
        |--------------------------------------------------------------------------
        | MENU CONTENT
        |--------------------------------------------------------------------------
        */

        .menu-content {
            display: contents;
        }

        .menu-details {
            grid-column: 1;
            grid-row: 2;

            display: flex;
            flex-direction: column;

            min-width: 0;
            padding: 17px 18px 16px;
        }

        /*
        |--------------------------------------------------------------------------
        | DISH NAME + PACKAGING-STYLE FOOD INDICATOR
        |--------------------------------------------------------------------------
        */

        .menu-title-row {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 9px;

            width: 100%;
            min-width: 0;
            margin-bottom: 7px;
        }

        .menu-item h3 {
            flex: 1;
            min-width: 0;

            margin: 0;

            color: var(--plum);
            font-family: 'Playfair Display', serif;
            font-size: 21px;
            font-weight: 600;
            line-height: 1.25;

            overflow-wrap: anywhere;
        }

        /*
         * Standard food packaging symbol:
         * Green outlined square + green filled circle = Veg
         * Red outlined square + red filled circle = Non-veg
         * Amber outlined square + amber filled circle = Egg
         *
         * No VEG / NON-VEG text is displayed.
         */

        .food-type-label {
            display: inline-flex;
            align-items: center;
            justify-content: center;

            flex: 0 0 auto;

            width: 18px;
            height: 18px;
            min-width: 18px;
            min-height: 18px;

            margin-top: 2px;
            padding: 2px;

            border: 1.5px solid var(--green);
            border-radius: 3px;

            background: #fffefa;

            line-height: 1;
        }

        .food-type-dot {
            display: block;

            width: 8px;
            height: 8px;
            flex: 0 0 8px;

            border-radius: 50%;
            background: var(--green);
        }

        .food-type-label.non_veg {
            border-color: var(--red);
        }

        .food-type-label.non_veg .food-type-dot {
            background: var(--red);
        }

        .food-type-label.egg {
            border-color: var(--egg);
        }

        .food-type-label.egg .food-type-dot {
            background: var(--egg);
        }

        .menu-description {
            display: -webkit-box;

            min-height: 36px;
            margin: 0;

            overflow: hidden;

            color: #817971;
            font-size: 11px;
            line-height: 1.7;

            overflow-wrap: anywhere;

            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
        }

        .menu-category-label {
            display: inline-flex;
            align-items: center;
            gap: 7px;

            margin-top: 11px;

            color: #a18d72;
            font-size: 8px;
            font-weight: 800;
            letter-spacing: .9px;
            text-transform: uppercase;
        }

        .menu-category-label::before {
            width: 14px;
            height: 1px;
            background: var(--gold);
            content: "";
        }

        .menu-meta {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;

            width: 100%;
            margin-top: auto;
            padding-top: 14px;

            border-top: 1px solid #eee7dd;
        }

        .menu-price {
            color: var(--plum);
            font-size: 20px;
            font-weight: 800;
            letter-spacing: -.4px;
            white-space: nowrap;
        }

        .preparation-time {
            display: inline-flex;
            align-items: center;
            gap: 5px;

            padding: 6px 9px;

            border-radius: 20px;
            background: #f6f1e9;
            color: #82776c;

            font-size: 9px;
            font-weight: 700;
            white-space: nowrap;
        }

        .preparation-time svg {
            width: 12px;
            height: 12px;
            color: var(--gold);
        }

        /*
        |--------------------------------------------------------------------------
        | COMPACT + ADD BUTTON - IMAGE BOTTOM CENTRE
        |--------------------------------------------------------------------------
        | Cart JS injects .hl-add-cart into .menu-content.
        | Button is overlaid on the image, not below the image.
        |--------------------------------------------------------------------------
        */

        .menu-item > .hl-add-cart {
            grid-column: 1;
            grid-row: 1;

            justify-self: center;
            align-self: end;
            z-index: 5;

            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 5px;

            width: auto;
            min-width: 0;
            max-width: calc(100% - 20px);
            min-height: 29px;

            margin: 0 0 5px;
            padding: 4px 10px;

            border: 1px solid rgba(213, 185, 139, .85);
            border-radius: 30px;

            background: rgba(43, 32, 50, .96);
            color: #fffefa;

            font-family: 'DM Sans', sans-serif;
            font-size: 8px;
            font-weight: 700;
            letter-spacing: .35px;

            white-space: nowrap;
            cursor: pointer;

            box-shadow: 0 3px 10px rgba(28, 19, 33, .22);

            transition:
                background .2s ease,
                border-color .2s ease,
                box-shadow .2s ease,
                transform .2s ease;
        }

        .menu-item > .hl-add-cart::before {
            content: "+";

            display: inline-flex;
            align-items: center;
            justify-content: center;

            width: 16px;
            height: 16px;
            flex: 0 0 16px;

            border-radius: 50%;

            background: #e9d6b6;
            color: var(--plum);

            font-size: 13px;
            font-weight: 500;
            line-height: 1;
        }

        .menu-item > .hl-add-cart:hover {
            border-color: #f1d9b2;
            background: var(--plum-light);
            box-shadow: 0 4px 12px rgba(28, 19, 33, .27);
            transform: translateY(-1px);
        }

        .menu-item > .hl-add-cart:hover::before {
            background: #fffefa;
        }

        .menu-item > .hl-add-cart:active {
            transform: scale(.96);
            box-shadow: none;
        }

        .menu-item > .hl-add-cart:focus-visible {
            outline: 2px solid var(--gold);
            outline-offset: 3px;
        }

        /*
        |--------------------------------------------------------------------------
        | EMPTY STATES
        |--------------------------------------------------------------------------
        */

        .empty-menu {
            padding: 64px 24px;

            border: 1px solid var(--line);
            border-radius: 16px;

            background: var(--paper);
            text-align: center;
        }

        .empty-menu-icon {
            display: grid;
            width: 58px;
            height: 58px;
            place-items: center;

            margin: 0 auto 18px;

            border-radius: 50%;
            background: #f1e9dc;
            color: var(--gold);
        }

        .empty-menu-icon svg {
            width: 24px;
            height: 24px;
        }

        .empty-menu h3 {
            margin: 0;

            color: var(--plum);
            font-family: 'Playfair Display', serif;
            font-size: 27px;
            font-weight: 600;
        }

        .empty-menu p {
            max-width: 380px;
            margin: 11px auto 0;

            color: var(--muted);
            font-size: 12px;
            line-height: 1.8;
        }

        .no-search-results {
            display: none;
            padding: 38px 18px;

            color: var(--muted);
            font-size: 12px;
            text-align: center;
        }

        /*
        |--------------------------------------------------------------------------
        | ERROR PAGE
        |--------------------------------------------------------------------------
        */

        .error-page {
            display: flex;
            align-items: center;
            justify-content: center;

            min-height: 100vh;
            min-height: 100dvh;
            padding: 24px;

            background: var(--cream);
        }

        .error-card {
            width: 100%;
            max-width: 440px;
            padding: 40px 28px;

            border: 1px solid var(--line);
            border-radius: 17px;

            background: var(--paper);
            text-align: center;

            box-shadow: 0 8px 26px rgba(43, 32, 50, .055);
        }

        .error-brand {
            color: var(--plum);
            font-family: 'Playfair Display', serif;
            font-size: 31px;
        }

        .error-card h1 {
            margin: 22px 0 10px;

            color: var(--plum);
            font-family: 'Playfair Display', serif;
            font-size: 25px;
            font-weight: 600;
        }

        .error-card p {
            margin: 8px 0;

            color: var(--muted);
            font-size: 12px;
            line-height: 1.8;
        }

        /*
        |--------------------------------------------------------------------------
        | TABLET
        |--------------------------------------------------------------------------
        */

        @media (max-width: 1000px) and (min-width: 651px) {

            .page-container {
                width: min(calc(100% - 40px), var(--page-width));
            }

            .menu-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 18px;
            }

            .menu-item {
                grid-template-rows: 215px 1fr;
            }

            .menu-image-wrapper {
                height: 215px;
            }
        }

        /*
        |--------------------------------------------------------------------------
        | MOBILE
        |--------------------------------------------------------------------------
        */

        @media (max-width: 650px) {

            html {
                scroll-padding-top: 105px;
            }

            .page-container {
                width: calc(100% - 30px);
            }

            .menu-hero {
                padding: 24px 0 19px;
            }

            .hero-topline {
                font-size: 8px;
                letter-spacing: 1.7px;
            }

            .hero-topline::before {
                width: 22px;
            }

            .hero-title {
                margin-top: 11px;
                font-size: clamp(35px, 9vw, 45px);
                letter-spacing: -.8px;
                line-height: 1.03;
            }

            .hero-description {
                margin-top: 11px;
                font-size: 11px;
                line-height: 1.7;
            }

            .hero-meta {
                gap: 10px;
                margin-top: 14px;
            }

            .hero-meta-item {
                font-size: 9px;
            }

            .hero-meta-divider {
                height: 11px;
            }

            .search-input {
                height: 47px;
                padding-left: 42px;
                font-size: 11px;
            }

            .search-icon {
                left: 14px;
                width: 16px;
                height: 16px;
            }

            .category-area {
                margin: 12px -15px 0;
                padding: 9px 15px;
            }

            .category-navigation {
                gap: 7px;
            }

            .category-button {
                min-height: 35px;
                padding: 8px 13px;
                font-size: 9px;
            }

            .menu-section {
                padding: 24px 0 34px;
            }

            .menu-section-heading {
                margin-bottom: 15px;
            }

            .menu-section-heading h2 {
                font-size: 27px;
            }

            .section-kicker {
                margin-bottom: 5px;
                font-size: 8px;
                letter-spacing: 1.5px;
            }

            .section-note {
                font-size: 9px;
            }

            .menu-grid {
                grid-template-columns: 1fr;
                gap: 13px;
            }

            /*
             * Mobile card:
             * Image on left.
             * Details on right.
             * Add button overlaid at bottom-centre of image.
             */

            .menu-item {
                grid-template-columns: 116px minmax(0, 1fr);
                grid-template-rows: minmax(145px, auto);

                align-items: stretch;

                min-height: 145px;

                border: 1px solid #e8dece;
                border-radius: 11px;

                background: var(--paper);
                box-shadow: 0 3px 13px rgba(43, 32, 50, .045);
            }

            .menu-item:hover {
                transform: none;
                box-shadow: 0 3px 13px rgba(43, 32, 50, .045);
            }

            .menu-image-wrapper {
                grid-column: 1;
                grid-row: 1;

                position: relative;
                height: 100%;
                min-height: 145px;
                overflow: hidden;
            }

            .menu-image {
                position: absolute;
                inset: 0;

                width: 100%;
                height: 100%;
                object-fit: cover;
            }

            .menu-item:hover .menu-image {
                transform: none;
            }

            .image-shade {
                inset: 0;

                background: linear-gradient(
                    to bottom,
                    rgba(28, 19, 33, .01) 35%,
                    rgba(28, 19, 33, .27) 100%
                );
            }

            .featured-label {
                top: 7px;
                left: 7px;

                gap: 4px;
                padding: 5px 7px;

                font-size: 6px;
                letter-spacing: 0;
            }

            .featured-label svg {
                width: 9px;
                height: 9px;
            }

            .menu-details {
                grid-column: 2;
                grid-row: 1;

                display: flex;
                flex-direction: column;

                min-width: 0;
                padding: 12px 12px 10px;
            }

            .menu-title-row {
                gap: 5px;
                margin-bottom: 6px;
            }

            .menu-item h3 {
                font-size: 16px;
                line-height: 1.25;
            }

            /*
             * Compact packaging symbol on mobile.
             */

            .food-type-label {
                width: 16px;
                height: 16px;
                min-width: 16px;
                min-height: 16px;

                margin-top: 1px;
                padding: 2px;

                border-radius: 3px;
            }

            .food-type-dot {
                width: 7px;
                height: 7px;
                flex-basis: 7px;
            }

            .menu-description {
                min-height: 0;
                margin: 0;
                font-size: 9px;
                line-height: 1.55;
            }

            .menu-category-label {
                gap: 5px;
                margin-top: 7px;
                font-size: 7px;
                letter-spacing: .55px;
            }

            .menu-category-label::before {
                width: 10px;
            }

            .menu-meta {
                gap: 5px;
                width: 100%;
                margin-top: auto;
                padding-top: 9px;
                border-top: 0;
            }

            .menu-price {
                font-size: 17px;
            }

            .preparation-time {
                gap: 4px;
                padding: 5px 7px;
                font-size: 8px;
            }

            .preparation-time svg {
                width: 10px;
                height: 10px;
            }

            /*
             * Smaller + Add button on mobile.
             */

            .menu-item > .hl-add-cart {
                grid-column: 1;
                grid-row: 1;

                justify-self: center;
                align-self: end;
                z-index: 5;

                max-width: calc(100% - 12px);
                min-height: 27px;

                margin: 0 0 5px;
                padding: 3px 8px;

                gap: 4px;
                font-size: 7px;
                letter-spacing: .15px;
            }

            .menu-item > .hl-add-cart::before {
                width: 15px;
                height: 15px;
                flex-basis: 15px;
                font-size: 12px;
            }

            .empty-menu {
                padding: 45px 18px;
            }

            .empty-menu h3 {
                font-size: 24px;
            }
        }

        /*
        |--------------------------------------------------------------------------
        | SMALL MOBILE
        |--------------------------------------------------------------------------
        */

        @media (max-width: 390px) {

            .page-container {
                width: calc(100% - 24px);
            }

            .category-area {
                margin-right: -12px;
                margin-left: -12px;
                padding-right: 12px;
                padding-left: 12px;
            }

            .menu-item {
                grid-template-columns: 102px minmax(0, 1fr);
                grid-template-rows: minmax(140px, auto);
            }

            .menu-details {
                padding: 10px 9px 8px;
            }

            .menu-title-row {
                gap: 4px;
            }

            .menu-item h3 {
                font-size: 14px;
            }

            .food-type-label {
                width: 15px;
                height: 15px;
                min-width: 15px;
                min-height: 15px;

                padding: 2px;
            }

            .food-type-dot {
                width: 6px;
                height: 6px;
                flex-basis: 6px;
            }

            .menu-description {
                font-size: 8px;
            }

            .menu-price {
                font-size: 16px;
            }

            .menu-item > .hl-add-cart {
                min-height: 25px;
                margin-bottom: 5px;
                padding: 3px 7px;
                font-size: 7px;
            }

            .menu-item > .hl-add-cart::before {
                width: 14px;
                height: 14px;
                flex-basis: 14px;
                font-size: 11px;
            }
        }

        /*
        |--------------------------------------------------------------------------
        | ACCESSIBILITY
        |--------------------------------------------------------------------------
        */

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

    <!-- ERROR STATE -->

    <main class="error-page">

        <div class="error-card">

            <div class="error-brand">
                HotelLux
            </div>

            <h1>Unable to Open Your Menu</h1>

            <p>
                <?= customerMenuEscape($pageError) ?>
            </p>

            <p>
                Please contact our restaurant staff for assistance.
            </p>

        </div>

    </main>

<?php else: ?>

    <?php

    $customerPageTitle = 'Explore Our Menu';

    $customerPageSubtitle =
        'Thoughtfully prepared dishes, carefully selected ingredients and flavours worth remembering.';

    $tableNumber = $tableName;

    require_once __DIR__ . '/includes/customer-header.php';

    ?>

    <main class="page-container">

        <!-- HERO -->

        <section class="menu-hero">

            <div class="hero-topline">
                A dining experience
            </div>

            <h1 class="hero-title">
                Discover something<br>
                <span>delicious.</span>
            </h1>

            <p class="hero-description">
                Thoughtfully prepared dishes, carefully selected ingredients
                and flavours worth remembering. Explore our menu and let
                our kitchen make your visit special.
            </p>

            <div class="hero-meta">

                <span class="hero-meta-item">
                    <span class="hero-meta-dot"></span>
                    <?= $totalMenuItems ?> dishes available
                </span>

                <span class="hero-meta-divider"></span>

                <span class="hero-meta-item">
                    Prepared fresh for you
                </span>

            </div>

        </section>

        <?php if (!empty($menuItems)): ?>

            <!-- SEARCH -->

            <div class="menu-toolbar">

                <div class="search-wrapper">

                    <svg
                        class="search-icon"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        aria-hidden="true"
                    >
                        <circle cx="11" cy="11" r="7"></circle>
                        <path d="m16 16 4 4"></path>
                    </svg>

                    <input
                        type="search"
                        id="menuSearch"
                        class="search-input"
                        placeholder="Search dishes, ingredients or favourites..."
                        autocomplete="off"
                        aria-label="Search menu items"
                    >

                    <button
                        type="button"
                        class="search-clear"
                        id="searchClear"
                        aria-label="Clear search"
                    >
                        &times;
                    </button>

                </div>

            </div>

            <!-- CATEGORY NAVIGATION -->

            <div class="category-area">

                <nav
                    class="category-navigation"
                    id="categoryNavigation"
                    aria-label="Menu categories"
                >

                    <button
                        type="button"
                        class="category-button active"
                        data-category="all"
                        aria-pressed="true"
                    >
                        All Items
                    </button>

                    <?php foreach ($categories as $category): ?>

                        <button
                            type="button"
                            class="category-button"
                            data-category="<?= (int)$category['id'] ?>"
                            aria-pressed="false"
                        >
                            <?= customerMenuEscape($category['category_name']) ?>
                        </button>

                    <?php endforeach; ?>

                </nav>

            </div>

            <!-- MENU SECTION -->

            <section class="menu-section">

                <div class="menu-section-heading">

                    <div>

                        <span class="section-kicker">
                            From our kitchen
                        </span>

                        <h2>Our Selection</h2>

                    </div>

                    <span class="section-note">
                        Freshly prepared
                    </span>

                </div>

                <div class="menu-grid" id="menuGrid">

                    <?php foreach ($menuItems as $item): ?>

                        <?php

                        $imageUrl = customerMenuImageUrl(
                            $item['image'] ?? ''
                        );

                        $foodType = strtolower(
                            trim((string)$item['food_type'])
                        );

                        if (!in_array(
                            $foodType,
                            ['veg', 'non_veg', 'egg'],
                            true
                        )) {
                            $foodType = 'veg';
                        }

                        $foodLabel = [
                            'veg' => 'Vegetarian',
                            'non_veg' => 'Non-vegetarian',
                            'egg' => 'Contains egg'
                        ][$foodType];

                        $searchText = strtolower(
                            $item['item_name'] . ' ' .
                            ($item['description'] ?? '') . ' ' .
                            $item['category_name']
                        );

                        ?>

                        <article
                            class="menu-item"
                            data-category-id="<?= (int)$item['category_id'] ?>"
                            data-search="<?= customerMenuEscape($searchText) ?>"
                            data-item-id="<?= (int)$item['item_id'] ?>"
                            data-item-name="<?= customerMenuEscape($item['item_name']) ?>"
                            data-item-price="<?= customerMenuEscape((string)$item['price']) ?>"
                        >

                            <!-- FOOD IMAGE -->

                            <div class="menu-image-wrapper">

                                <?php if ($imageUrl !== ''): ?>

                                    <img
                                        class="menu-image"
                                        src="<?= customerMenuEscape($imageUrl) ?>"
                                        alt="<?= customerMenuEscape($item['item_name']) ?>"
                                        loading="lazy"
                                        decoding="async"
                                        onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                                    >

                                    <div
                                        class="image-placeholder"
                                        style="display:none;"
                                    >
                                        Image unavailable
                                    </div>

                                <?php else: ?>

                                    <div class="image-placeholder">
                                        Image unavailable
                                    </div>

                                <?php endif; ?>

                                <div class="image-shade"></div>

                                <?php if ((int)$item['is_featured'] === 1): ?>

                                    <span class="featured-label">

                                        <svg
                                            viewBox="0 0 24 24"
                                            fill="currentColor"
                                            aria-hidden="true"
                                        >
                                            <path d="m12 2 2.4 6.5L21 11l-6.6 2.5L12 20l-2.4-6.5L3 11l6.6-2.5L12 2Z"/>
                                        </svg>

                                        Chef's Special

                                    </span>

                                <?php endif; ?>

                            </div>

                            <!-- MENU CONTENT -->

                            <div class="menu-content">

                                <div class="menu-details">

                                    <!-- DISH NAME + FOOD PACKAGING SYMBOL -->

                                    <div class="menu-title-row">

                                        <h3>
                                            <?= customerMenuEscape($item['item_name']) ?>
                                        </h3>

                                        <span
                                            class="food-type-label <?= customerMenuEscape($foodType) ?>"
                                            title="<?= customerMenuEscape($foodLabel) ?>"
                                            aria-label="<?= customerMenuEscape($foodLabel) ?>"
                                            role="img"
                                        >
                                            <span class="food-type-dot"></span>
                                        </span>

                                    </div>

                                    <p class="menu-description">
                                        <?= customerMenuEscape(
                                            $item['description'] ?: 'Freshly prepared by our kitchen.'
                                        ) ?>
                                    </p>

                                    <div class="menu-category-label">
                                        <?= customerMenuEscape($item['category_name']) ?>
                                    </div>

                                    <div class="menu-meta">

                                        <span class="menu-price">
                                            <?= customerMenuPrice($item['price']) ?>
                                        </span>

                                        <?php if (!empty($item['preparation_time'])): ?>

                                            <span class="preparation-time">

                                                <svg
                                                    viewBox="0 0 24 24"
                                                    fill="none"
                                                    stroke="currentColor"
                                                    stroke-width="1.8"
                                                    aria-hidden="true"
                                                >
                                                    <circle cx="12" cy="12" r="9"></circle>
                                                    <path d="M12 7v5l3 2"></path>
                                                </svg>

                                                <?= (int)$item['preparation_time'] ?> min

                                            </span>

                                        <?php endif; ?>

                                    </div>

                                </div>

                                <!--
                                    Existing customer-cart.js injects the
                                    Add to Cart control into this container.

                                    Keep .menu-content and .menu-item intact.
                                -->

                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>

                <!-- SEARCH EMPTY STATE -->

                <div
                    class="no-search-results"
                    id="noSearchResults"
                    role="status"
                >
                    No dishes found. Try another search or category.
                </div>

            </section>

        <?php else: ?>

            <!-- EMPTY MENU -->

            <div class="empty-menu">

                <div class="empty-menu-icon">

                    <svg
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.7"
                        aria-hidden="true"
                    >
                        <path d="M4 3v7a3 3 0 0 0 6 0V3"/>
                        <path d="M7 3v18"/>
                        <path d="M17 3v18"/>
                        <path d="M17 3c3 2 3 7 0 9"/>
                    </svg>

                </div>

                <h3>Menu Coming Soon</h3>

                <p>
                    Our restaurant menu is currently being updated.
                    Please check again shortly.
                </p>

            </div>

        <?php endif; ?>

    </main>

    <!-- CUSTOMER FOOTER -->

    <?php

    $customerFooterText =
        'Experience the art of exceptional dining. Thank you for dining with us.';

    require_once __DIR__ . '/includes/customer-footer.php';

    ?>

    <!-- CATEGORY FILTER AND SEARCH -->

    <script>

        document.addEventListener('DOMContentLoaded', function () {

            const searchInput = document.getElementById('menuSearch');

            const searchClear = document.getElementById('searchClear');

            const categoryButtons = document.querySelectorAll(
                '.category-button'
            );

            const menuCards = document.querySelectorAll('.menu-item');

            const noResults = document.getElementById('noSearchResults');

            let selectedCategory = 'all';

            function filterMenu() {

                const searchTerm = searchInput
                    ? searchInput.value.trim().toLowerCase()
                    : '';

                let visibleCount = 0;

                menuCards.forEach(function (card) {

                    const category = card.dataset.categoryId || '';

                    const searchText = (
                        card.dataset.search || ''
                    ).toLowerCase();

                    const matchesCategory =
                        selectedCategory === 'all' ||
                        category === selectedCategory;

                    const matchesSearch =
                        searchText.includes(searchTerm);

                    const visible =
                        matchesCategory && matchesSearch;

                    card.style.display = visible ? '' : 'none';

                    if (visible) {
                        visibleCount++;
                    }

                });

                if (noResults) {
                    noResults.style.display =
                        visibleCount === 0 ? 'block' : 'none';
                }

                if (searchClear && searchInput) {
                    searchClear.classList.toggle(
                        'visible',
                        searchInput.value.length > 0
                    );
                }

            }

            categoryButtons.forEach(function (button) {

                button.addEventListener('click', function () {

                    categoryButtons.forEach(function (btn) {

                        btn.classList.remove('active');

                        btn.setAttribute('aria-pressed', 'false');

                    });

                    this.classList.add('active');

                    this.setAttribute('aria-pressed', 'true');

                    selectedCategory =
                        this.dataset.category || 'all';

                    filterMenu();

                });

            });

            if (searchInput) {
                searchInput.addEventListener('input', filterMenu);
            }

            if (searchClear && searchInput) {

                searchClear.addEventListener('click', function () {

                    searchInput.value = '';

                    filterMenu();

                    searchInput.focus();

                });

            }

        });

    </script>

    <!-- EXISTING CUSTOMER CART -->

    <script src="<?= customerMenuEscape($baseUrl) ?>/assets/js/customer-cart.js"></script>

<?php endif; ?>

<?php

$activeCustomerNav = 'menu';

require_once __DIR__ . '/includes/customer-bottom-nav.php';

?>

</body>
</html>