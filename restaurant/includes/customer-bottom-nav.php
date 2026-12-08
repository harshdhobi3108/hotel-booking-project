<?php
/**
 * HotelLux — Premium Customer Floating Navigation
 *
 * Required variables:
 * $tableToken         — current QR table token
 * $activeCustomerNav — menu | order | track
 */

if (!isset($activeCustomerNav)) {
    $activeCustomerNav = '';
}

$menuUrl = defined('RESTAURANT_BASE_URL')
    ? RESTAURANT_BASE_URL . '/menu.php?token=' . rawurlencode((string)($tableToken ?? ''))
    : '/restaurant/menu.php';

$orderUrl = (defined('RESTAURANT_BASE_URL')
    ? RESTAURANT_BASE_URL
    : '/restaurant') . '/order-confirmation.php';

$trackUrl = (defined('RESTAURANT_BASE_URL')
    ? RESTAURANT_BASE_URL
    : '/restaurant') . '/track-order.php';
?>

<style>
:root {
    --hl-nav-plum: #30213b;
    --hl-nav-plum-dark: #24172f;
    --hl-nav-plum-light: #493653;
    --hl-nav-gold: #c5a16b;
    --hl-nav-gold-light: #f1d5a7;
    --hl-nav-cream: #f7f3ec;
}

/* Navigation positioning */
.hl-floating-nav-wrap {
    position: fixed;
    z-index: 9999;
    left: 0;
    right: 0;
    bottom: 0;

    display: flex;
    justify-content: center;
    align-items: center;

    padding:
        12px 18px
        calc(14px + env(safe-area-inset-bottom));

    pointer-events: none;
}

/* Main navigation surface */
.hl-floating-nav {
    position: relative;
    isolation: isolate;

    pointer-events: auto;

    width: 100%;
    max-width: 430px;
    min-height: 76px;

    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    align-items: center;
    gap: 5px;

    padding: 9px;

    border: 1px solid rgba(255, 255, 255, .13);
    border-radius: 25px;

    background:
        linear-gradient(
            145deg,
            rgba(73, 54, 83, .98) 0%,
            rgba(48, 33, 59, .98) 48%,
            rgba(36, 23, 47, .99) 100%
        );

    box-shadow:
        0 18px 45px rgba(36, 23, 47, .25),
        0 6px 16px rgba(36, 23, 47, .16),
        inset 0 1px 0 rgba(255, 255, 255, .12);

    -webkit-backdrop-filter: blur(22px);
    backdrop-filter: blur(22px);
}

/* Subtle top highlight */
.hl-floating-nav::before {
    content: "";
    position: absolute;
    top: 0;
    left: 12%;
    right: 12%;
    height: 1px;

    background: linear-gradient(
        90deg,
        transparent,
        rgba(241, 213, 167, .55),
        transparent
    );

    pointer-events: none;
}

/* Individual navigation items */
.hl-nav-item {
    position: relative;
    isolation: isolate;

    min-width: 0;
    min-height: 58px;

    display: flex;
    flex-direction: column;
    justify-content: center;
    align-items: center;
    gap: 5px;

    padding: 7px 4px;

    color: rgba(255, 255, 255, .66);
    text-decoration: none;

    border: 1px solid transparent;
    border-radius: 18px;

    -webkit-tap-highlight-color: transparent;

    transition:
        color .22s ease,
        background .22s ease,
        border-color .22s ease,
        transform .22s ease,
        box-shadow .22s ease;
}

/* Icon styling */
.hl-nav-item svg {
    width: 22px;
    height: 22px;

    stroke: currentColor;
    stroke-width: 1.65;
    fill: none;
    stroke-linecap: round;
    stroke-linejoin: round;

    transition:
        transform .22s ease,
        filter .22s ease;
}

/* Navigation labels */
.hl-nav-item span {
    font-family: inherit;
    font-size: 10px;
    line-height: 1;
    font-weight: 650;
    letter-spacing: .035em;
    white-space: nowrap;

    transition: color .22s ease;
}

/* Active tab */
.hl-nav-item.is-active {
    color: var(--hl-nav-gold-light);

    background:
        linear-gradient(
            145deg,
            rgba(255, 255, 255, .12),
            rgba(255, 255, 255, .055)
        );

    border-color: rgba(197, 161, 107, .23);

    box-shadow:
        inset 0 1px 0 rgba(255, 255, 255, .10),
        0 3px 12px rgba(15, 9, 20, .12);
}

/* Gold active indicator */
.hl-nav-item.is-active::before {
    content: "";
    position: absolute;

    top: -1px;
    left: 50%;
    transform: translateX(-50%);

    width: 25px;
    height: 3px;

    border-radius: 0 0 5px 5px;

    background: linear-gradient(
        90deg,
        var(--hl-nav-gold),
        var(--hl-nav-gold-light),
        var(--hl-nav-gold)
    );

    box-shadow: 0 0 10px rgba(197, 161, 107, .45);
}

/* Active icon */
.hl-nav-item.is-active svg {
    transform: translateY(-1px);
    filter: drop-shadow(0 2px 5px rgba(197, 161, 107, .25));
}

/* Touch feedback */
.hl-nav-item:active {
    transform: scale(.96);
    background: rgba(255, 255, 255, .12);
}

/* Keyboard accessibility */
.hl-nav-item:focus-visible {
    outline: 2px solid var(--hl-nav-gold-light);
    outline-offset: 3px;
}

/* Desktop */
@media (min-width: 768px) {
    .hl-floating-nav-wrap {
        padding-bottom: 20px;
    }

    .hl-floating-nav {
        max-width: 390px;
    }

    .hl-nav-item:hover:not(.is-active) {
        color: #fff;
        background: rgba(255, 255, 255, .075);
        border-color: rgba(255, 255, 255, .08);
    }

    .hl-nav-item.is-active:hover {
        background: rgba(255, 255, 255, .15);
    }
}

/* Small mobile screens */
@media (max-width: 360px) {
    .hl-floating-nav-wrap {
        padding-left: 12px;
        padding-right: 12px;
    }

    .hl-floating-nav {
        min-height: 70px;
        padding: 7px;
        border-radius: 22px;
    }

    .hl-nav-item {
        min-height: 55px;
        gap: 4px;
        border-radius: 15px;
    }

    .hl-nav-item svg {
        width: 20px;
        height: 20px;
    }

    .hl-nav-item span {
        font-size: 9px;
    }
}

/* Reduced motion accessibility */
@media (prefers-reduced-motion: reduce) {
    .hl-nav-item,
    .hl-nav-item svg,
    .hl-nav-item span {
        transition: none;
    }
}
</style>

<nav class="hl-floating-nav-wrap" aria-label="Restaurant navigation">
    <div class="hl-floating-nav">

        <!-- Menu -->
        <a
            href="<?= htmlspecialchars($menuUrl, ENT_QUOTES, 'UTF-8') ?>"
            class="hl-nav-item <?= $activeCustomerNav === 'menu' ? 'is-active' : '' ?>"
            <?= $activeCustomerNav === 'menu' ? 'aria-current="page"' : '' ?>
            aria-label="Browse menu"
        >
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M4 4v6a3 3 0 0 0 6 0V4"/>
                <path d="M7 4v17"/>
                <path d="M17 4v17"/>
                <path d="M17 4c2.5 2.2 3 5.2 3 8h-3"/>
            </svg>
            <span>Menu</span>
        </a>

        <!-- Your Order -->
        <a
            href="<?= htmlspecialchars($orderUrl, ENT_QUOTES, 'UTF-8') ?>"
            class="hl-nav-item <?= $activeCustomerNav === 'order' ? 'is-active' : '' ?>"
            <?= $activeCustomerNav === 'order' ? 'aria-current="page"' : '' ?>
            aria-label="Your order"
        >
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M5 7h14l1 13H4L5 7Z"/>
                <path d="M9 9V6a3 3 0 0 1 6 0v3"/>
                <path d="M9 13h6"/>
            </svg>
            <span>Your Order</span>
        </a>

        <!-- Track Order -->
        <a
            href="<?= htmlspecialchars($trackUrl, ENT_QUOTES, 'UTF-8') ?>"
            class="hl-nav-item <?= $activeCustomerNav === 'track' ? 'is-active' : '' ?>"
            <?= $activeCustomerNav === 'track' ? 'aria-current="page"' : '' ?>
            aria-label="Track your order"
        >
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <circle cx="12" cy="12" r="8.5"/>
                <path d="M12 7v5l3.5 2"/>
                <path d="M8.5 2.8 6.8 4.2"/>
                <path d="m15.5 2.8 1.7 1.4"/>
            </svg>
            <span>Track Order</span>
        </a>

    </div>
</nav>