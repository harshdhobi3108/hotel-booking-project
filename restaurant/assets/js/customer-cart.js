(() => {
    'use strict';

    /*
    |--------------------------------------------------------------------------
    | HOTEL LUX - CUSTOMER RESTAURANT CART
    |--------------------------------------------------------------------------
    | Design: Deep Plum / Warm Ivory / Champagne Gold
    | Desktop: Right-side cart drawer
    | Mobile: Bottom-sheet cart drawer
    | Storage: Separate cart for each restaurant table QR token
    |--------------------------------------------------------------------------
    */

    const CONFIG = {
        currency: 'INR',
        storagePrefix: 'hotellux_restaurant_cart_',
        menuSelector: '.menu-item',
        addButtonClass: 'hl-add-cart',
        maxQuantity: 20,
        checkoutPath: null
    };

    const params = new URLSearchParams(window.location.search);
    const tableToken = params.get('token');

    if (!tableToken || !/^[a-f0-9]{64}$/i.test(tableToken)) {
        console.warn('HotelLux Cart: Invalid table token.');
        return;
    }

    const STORAGE_KEY = CONFIG.storagePrefix + tableToken;

    let cart = loadCart();
    let previouslyFocusedElement = null;

    /*
    |--------------------------------------------------------------------------
    | HELPERS
    |--------------------------------------------------------------------------
    */

    function money(value) {
        return '₹' + Number(value).toLocaleString('en-IN', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function escapeHTML(value) {
        return String(value ?? '').replace(/[&<>"']/g, char => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        })[char]);
    }

    function loadCart() {
        try {
            const saved = JSON.parse(
                localStorage.getItem(STORAGE_KEY) || '[]'
            );

            if (!Array.isArray(saved)) {
                return [];
            }

            return saved
                .filter(item =>
                    Number.isInteger(Number(item.id)) &&
                    Number(item.id) > 0 &&
                    Number.isInteger(Number(item.quantity)) &&
                    Number(item.quantity) > 0 &&
                    Number.isFinite(Number(item.price)) &&
                    Number(item.price) >= 0
                )
                .map(item => ({
                    id: Number(item.id),
                    name: String(item.name || '').slice(0, 200),
                    price: Number(item.price),
                    quantity: Math.min(
                        Number(item.quantity),
                        CONFIG.maxQuantity
                    )
                }));
        } catch (error) {
            console.error('HotelLux Cart: Loading failed.', error);
            return [];
        }
    }

    function saveCart() {
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(cart));
            return true;
        } catch (error) {
            console.error('HotelLux Cart: Saving failed.', error);

            alert(
                'Unable to save your cart. Please check your browser storage.'
            );

            return false;
        }
    }

    function getTotalQuantity() {
        return cart.reduce((sum, item) => sum + item.quantity, 0);
    }

    function getSubtotal() {
        return cart.reduce(
            (sum, item) => sum + item.price * item.quantity,
            0
        );
    }

    function getItem(id) {
        return cart.find(item => item.id === Number(id));
    }

    function getCheckoutUrl() {
        const url = new URL(window.location.href);

        if (CONFIG.checkoutPath) {
            url.pathname = CONFIG.checkoutPath;
        } else {
            const currentPath = window.location.pathname;
            const restaurantIndex = currentPath.indexOf('/restaurant/');

            if (restaurantIndex !== -1) {
                url.pathname =
                    currentPath.substring(0, restaurantIndex) +
                    '/restaurant/checkout.php';
            } else {
                url.pathname = currentPath.replace(
                    /[^/]*$/,
                    'checkout.php'
                );
            }
        }

        url.search = '';
        url.searchParams.set('token', tableToken);

        return url.toString();
    }

    /*
    |--------------------------------------------------------------------------
    | AUTOMATIC CART CLEAR AFTER SUCCESSFUL ORDER
    |--------------------------------------------------------------------------
    */

    function clearCartAfterSuccessfulOrder() {
        try {
            // Clear only the current QR token's cart.
            localStorage.removeItem(STORAGE_KEY);

            // Clear the in-memory cart.
            cart = [];

            // Refresh the cart interface.
            renderCart();

            console.log(
                'HotelLux Cart: Cleared after successful order.'
            );

            return true;
        } catch (error) {
            console.error(
                'HotelLux Cart: Automatic clearing failed.',
                error
            );

            return false;
        }
    }

    /*
     * Listen for a one-time success event.
     * This event must be dispatched only by a verified order confirmation.
     */
    window.addEventListener(
        'hotellux:order-success',
        function () {
            clearCartAfterSuccessfulOrder();
        }
    );

    /*
     * Also support a direct storage-clearing event from the confirmation
     * page. The token must match the current page's QR token.
     */
    window.addEventListener(
        'hotellux:clear-cart',
        function (event) {
            const confirmedToken = event.detail?.token;

            if (
                typeof confirmedToken === 'string' &&
                confirmedToken.toLowerCase() === tableToken.toLowerCase()
            ) {
                clearCartAfterSuccessfulOrder();
            }
        }
    );

    /*
    |--------------------------------------------------------------------------
    | CART OPERATIONS
    |--------------------------------------------------------------------------
    */

    function addItem(id, name, price) {
        id = Number(id);
        price = Number(price);

        if (
            !Number.isInteger(id) ||
            id <= 0 ||
            !Number.isFinite(price) ||
            price < 0
        ) {
            alert('Invalid menu item.');
            return;
        }

        let item = getItem(id);

        if (item) {
            if (item.quantity >= CONFIG.maxQuantity) {
                alert('Maximum quantity reached for this item.');
                return;
            }

            item.quantity++;
        } else {
            cart.push({
                id,
                name: String(name).slice(0, 200),
                price,
                quantity: 1
            });
        }

        if (!saveCart()) {
            cart = loadCart();
            renderCart();
            return;
        }

        renderCart();
        openCart();
    }

    function changeQuantity(id, amount) {
        const item = getItem(id);

        if (!item) return;

        const newQuantity = item.quantity + amount;

        if (newQuantity <= 0) {
            removeItem(id);
            return;
        }

        if (newQuantity > CONFIG.maxQuantity) {
            return;
        }

        item.quantity = newQuantity;

        if (!saveCart()) {
            cart = loadCart();
        }

        renderCart();
    }

    function removeItem(id) {
        cart = cart.filter(item => item.id !== Number(id));

        if (!saveCart()) {
            cart = loadCart();
        }

        renderCart();
    }

    function clearCart() {
        if (!cart.length) return;

        const confirmed = confirm(
            'Are you sure you want to remove all items from your cart?'
        );

        if (!confirmed) return;

        cart = [];

        if (!saveCart()) {
            cart = loadCart();
        }

        renderCart();
    }

    /*
    |--------------------------------------------------------------------------
    | DESIGN STYLES
    |--------------------------------------------------------------------------
    */

    function injectStyles() {
        if (document.getElementById('hl-cart-styles')) return;

        const style = document.createElement('style');
        style.id = 'hl-cart-styles';

        style.textContent = `
            :root {
                --hl-plum: #30213b;
                --hl-plum-dark: #24172f;
                --hl-plum-light: #493653;
                --hl-gold: #b8945b;
                --hl-gold-soft: #e7d6b9;
                --hl-cream: #f7f3ec;
                --hl-surface: #fffefa;
                --hl-text: #302b32;
                --hl-muted: #827b78;
                --hl-border: #eae3d9;
            }

            .hl-add-cart {
                display: flex !important;
                align-items: center;
                justify-content: center;
                width: 100%;
                min-height: 45px;
                margin-top: 12px !important;
                padding: 11px 14px !important;
                border: 1px solid var(--hl-plum) !important;
                border-radius: 7px !important;
                background: var(--hl-plum) !important;
                color: #fff !important;
                font-size: 11px !important;
                font-weight: 800 !important;
                letter-spacing: .5px;
                cursor: pointer;
                transition: background .2s ease, transform .2s ease;
                touch-action: manipulation;
            }

            .hl-add-cart:hover {
                background: var(--hl-plum-light) !important;
                border-color: var(--hl-plum-light) !important;
            }

            .hl-add-cart:active {
                transform: scale(.985);
            }

            .hl-add-cart:focus-visible {
                outline: 2px solid var(--hl-gold);
                outline-offset: 3px;
            }

            .hl-cart-floating {
                position: fixed;
                right: 25px;
                bottom: calc(105px + env(safe-area-inset-bottom));
                z-index: 9998;
                display: none;
                align-items: center;
                justify-content: center;
                gap: 14px;
                min-height: 58px;
                padding: 10px 21px;
                border: 1px solid rgba(231, 214, 185, .45);
                border-radius: 50px;
                background: var(--hl-plum-dark);
                color: #fff;
                font-size: 12px;
                font-weight: 800;
                letter-spacing: .3px;
                cursor: pointer;
                box-shadow: 0 9px 30px rgba(36, 23, 47, .27);
                transition: transform .2s ease, background .2s ease;
            }

            .hl-cart-floating:hover {
                background: var(--hl-plum-light);
                transform: translateY(-2px);
            }

            .hl-cart-floating:active {
                transform: scale(.97);
            }

            .hl-cart-floating:focus-visible {
                outline: 2px solid var(--hl-gold);
                outline-offset: 4px;
            }

            .hl-cart-floating-label {
                display: flex;
                flex-direction: column;
                align-items: flex-start;
                gap: 2px;
            }

            .hl-cart-floating-label small {
                color: var(--hl-gold-soft);
                font-size: 9px;
                font-weight: 600;
                letter-spacing: 1px;
                text-transform: uppercase;
            }

            .hl-cart-floating-label strong {
                color: #fff;
                font-size: 12px;
            }

            .hl-cart-count {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                min-width: 30px;
                height: 30px;
                padding: 0 8px;
                border-radius: 50px;
                background: var(--hl-gold-soft);
                color: var(--hl-plum-dark);
                font-size: 12px;
                font-weight: 800;
            }

            .hl-cart-overlay {
                position: fixed;
                inset: 0;
                z-index: 9999;
                background: rgba(18, 12, 23, .58);
                opacity: 0;
                visibility: hidden;
                transition: opacity .28s ease, visibility .28s ease;
                backdrop-filter: blur(3px);
                -webkit-backdrop-filter: blur(3px);
            }

            .hl-cart-overlay.active {
                opacity: 1;
                visibility: visible;
            }

            .hl-cart-drawer {
                position: fixed;
                top: 0;
                right: 0;
                z-index: 10000;
                display: flex;
                flex-direction: column;
                width: min(455px, 100%);
                height: 100%;
                height: 100dvh;
                overflow: hidden;
                background: var(--hl-surface);
                transform: translateX(105%);
                transition: transform .32s cubic-bezier(.22, .75, .25, 1);
                box-shadow: -12px 0 45px rgba(0, 0, 0, .15);
            }

            .hl-cart-drawer.active {
                transform: translateX(0);
            }

            .hl-cart-header {
                position: relative;
                flex-shrink: 0;
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 15px;
                padding: 24px 25px;
                background: var(--hl-plum-dark);
                color: #fff;
            }

            .hl-cart-header-copy {
                min-width: 0;
            }

            .hl-cart-eyebrow {
                display: block;
                margin-bottom: 5px;
                color: var(--hl-gold-soft);
                font-size: 9px;
                font-weight: 800;
                letter-spacing: 2px;
                text-transform: uppercase;
            }

            .hl-cart-header h2 {
                margin: 0;
                color: #fff;
                font-family: 'Playfair Display', Georgia, serif;
                font-size: 27px;
                font-weight: 600;
                line-height: 1.2;
            }

            .hl-cart-header-description {
                margin-top: 6px;
                color: rgba(255,255,255,.62);
                font-size: 10px;
                line-height: 1.5;
            }

            .hl-cart-close {
                display: flex;
                align-items: center;
                justify-content: center;
                width: 40px;
                height: 40px;
                flex-shrink: 0;
                border: 1px solid rgba(255,255,255,.2);
                border-radius: 50%;
                background: rgba(255,255,255,.07);
                color: #fff;
                font-size: 23px;
                line-height: 1;
                cursor: pointer;
                transition: background .2s ease;
            }

            .hl-cart-close:hover {
                background: rgba(255,255,255,.17);
            }

            .hl-cart-body {
                flex: 1;
                min-height: 0;
                padding: 10px 24px 20px;
                overflow-y: auto;
                overscroll-behavior: contain;
                background: var(--hl-surface);
            }

            .hl-cart-body::-webkit-scrollbar {
                width: 5px;
            }

            .hl-cart-body::-webkit-scrollbar-thumb {
                border-radius: 10px;
                background: #d8cfc3;
            }

            .hl-cart-section-heading {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 10px;
                padding: 13px 0;
                border-bottom: 1px solid var(--hl-border);
            }

            .hl-cart-section-heading strong {
                color: var(--hl-plum);
                font-size: 11px;
                font-weight: 800;
                letter-spacing: 1px;
                text-transform: uppercase;
            }

            .hl-cart-clear {
                padding: 6px 0;
                border: 0;
                background: transparent;
                color: #a64d4d;
                font-size: 10px;
                font-weight: 700;
                cursor: pointer;
            }

            .hl-cart-clear:hover {
                text-decoration: underline;
            }

            .hl-cart-empty {
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                min-height: 350px;
                padding: 35px 15px;
                text-align: center;
            }

            .hl-cart-empty-icon {
                display: flex;
                align-items: center;
                justify-content: center;
                width: 76px;
                height: 76px;
                margin-bottom: 21px;
                border: 1px solid #e9decd;
                border-radius: 50%;
                background: #f5eee3;
                color: #967344;
            }

            .hl-cart-empty-icon svg {
                width: 31px;
                height: 31px;
            }

            .hl-cart-empty strong {
                display: block;
                color: var(--hl-plum);
                font-family: 'Playfair Display', Georgia, serif;
                font-size: 25px;
                font-weight: 600;
            }

            .hl-cart-empty p {
                max-width: 240px;
                margin: 10px 0 0;
                color: var(--hl-muted);
                font-size: 11px;
                line-height: 1.8;
            }

            .hl-cart-item {
                display: flex;
                align-items: flex-start;
                justify-content: space-between;
                gap: 12px;
                padding: 19px 0;
                border-bottom: 1px solid #eee8df;
            }

            .hl-cart-item-info {
                flex: 1;
                min-width: 0;
            }

            .hl-cart-item-name {
                color: var(--hl-plum);
                font-family: 'Playfair Display', Georgia, serif;
                font-size: 17px;
                font-weight: 600;
                line-height: 1.35;
                overflow-wrap: anywhere;
            }

            .hl-cart-item-price {
                margin-top: 5px;
                color: var(--hl-muted);
                font-size: 11px;
            }

            .hl-cart-item-actions {
                display: flex;
                align-items: center;
                flex-wrap: wrap;
                gap: 9px;
                margin-top: 13px;
            }

            .hl-qty-control {
                display: inline-flex;
                align-items: center;
                height: 35px;
                border: 1px solid #e5ddd2;
                border-radius: 7px;
                background: #fff;
                overflow: hidden;
            }

            .hl-qty-btn {
                display: flex;
                align-items: center;
                justify-content: center;
                width: 35px;
                height: 35px;
                border: 0;
                background: transparent;
                color: var(--hl-plum);
                font-size: 18px;
                font-weight: 600;
                cursor: pointer;
                transition: background .15s ease;
            }

            .hl-qty-btn:hover {
                background: #f3ede4;
            }

            .hl-qty-btn:disabled {
                opacity: .35;
                cursor: not-allowed;
            }

            .hl-qty-number {
                min-width: 24px;
                color: var(--hl-plum);
                font-size: 12px;
                font-weight: 800;
                text-align: center;
            }

            .hl-cart-remove {
                padding: 8px 4px;
                border: 0;
                background: transparent;
                color: #a64d4d;
                font-size: 10px;
                font-weight: 700;
                cursor: pointer;
            }

            .hl-cart-remove:hover {
                text-decoration: underline;
            }

            .hl-cart-line-total {
                flex-shrink: 0;
                padding-top: 3px;
                color: var(--hl-plum);
                font-size: 13px;
                font-weight: 800;
                white-space: nowrap;
            }

            .hl-cart-footer {
                flex-shrink: 0;
                padding: 20px 24px calc(20px + env(safe-area-inset-bottom));
                border-top: 1px solid var(--hl-border);
                background: #fffefa;
                box-shadow: 0 -7px 22px rgba(47, 34, 44, .035);
            }

            .hl-cart-summary-title {
                margin-bottom: 13px;
                color: #967344;
                font-size: 9px;
                font-weight: 800;
                letter-spacing: 1.7px;
                text-transform: uppercase;
            }

            .hl-cart-subtotal {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 10px;
                color: var(--hl-plum);
                font-size: 15px;
                font-weight: 800;
            }

            .hl-cart-subtotal strong {
                font-size: 20px;
                letter-spacing: -.4px;
            }

            .hl-cart-note {
                margin: 8px 0 16px;
                color: var(--hl-muted);
                font-size: 10px;
                line-height: 1.6;
            }

            .hl-cart-checkout {
                display: flex;
                align-items: center;
                justify-content: center;
                gap: 10px;
                width: 100%;
                min-height: 53px;
                padding: 14px 18px;
                border: 1px solid var(--hl-plum);
                border-radius: 8px;
                background: var(--hl-plum);
                color: #fff;
                font-size: 11px;
                font-weight: 800;
                letter-spacing: .8px;
                text-transform: uppercase;
                cursor: pointer;
                transition: background .2s ease, transform .2s ease;
            }

            .hl-cart-checkout:hover:not(:disabled) {
                background: var(--hl-plum-light);
            }

            .hl-cart-checkout:active:not(:disabled) {
                transform: scale(.99);
            }

            .hl-cart-checkout:disabled {
                opacity: .45;
                cursor: not-allowed;
            }

            .hl-cart-checkout svg {
                width: 16px;
                height: 16px;
            }

            .hl-cart-security {
                display: flex;
                align-items: center;
                justify-content: center;
                gap: 6px;
                margin-top: 12px;
                color: #93897e;
                font-size: 9px;
            }

            .hl-cart-security svg {
                width: 12px;
                height: 12px;
                color: var(--hl-gold);
            }

            body.hl-cart-open {
                overflow: hidden !important;
                touch-action: none;
            }

            @media (max-width: 600px) {
                .hl-cart-floating {
                    right: 15px;
                    bottom: calc(100px + env(safe-area-inset-bottom));
                    min-height: 55px;
                    padding: 9px 17px;
                }

                .hl-cart-drawer {
                    top: auto;
                    right: 0;
                    bottom: 0;
                    width: 100%;
                    height: min(88dvh, 760px);
                    max-height: calc(100dvh - env(safe-area-inset-top) - 12px);
                    border-radius: 19px 19px 0 0;
                    transform: translateY(105%);
                }

                .hl-cart-drawer.active {
                    transform: translateY(0);
                }

                .hl-cart-header {
                    padding: 20px 19px 18px;
                }

                .hl-cart-header::before {
                    content: "";
                    position: absolute;
                    top: 8px;
                    left: 50%;
                    width: 39px;
                    height: 4px;
                    border-radius: 10px;
                    background: rgba(255,255,255,.34);
                    transform: translateX(-50%);
                }

                .hl-cart-header h2 {
                    font-size: 25px;
                }

                .hl-cart-body {
                    padding: 7px 18px 15px;
                }

                .hl-cart-item {
                    padding: 17px 0;
                }

                .hl-cart-item-name {
                    font-size: 16px;
                }

                .hl-cart-footer {
                    padding: 16px 18px calc(15px + env(safe-area-inset-bottom));
                }

                .hl-cart-subtotal strong {
                    font-size: 19px;
                }

                .hl-cart-checkout {
                    min-height: 52px;
                }

                .hl-cart-empty {
                    min-height: 260px;
                }
            }

            @media (max-width: 360px) {
                .hl-cart-floating {
                    right: 12px;
                    bottom: calc(100px + env(safe-area-inset-bottom));
                    min-height: 51px;
                    padding: 8px 13px;
                }

                .hl-cart-header {
                    padding-left: 16px;
                    padding-right: 16px;
                }

                .hl-cart-body {
                    padding-left: 15px;
                    padding-right: 15px;
                }

                .hl-cart-footer {
                    padding-left: 15px;
                    padding-right: 15px;
                }

                .hl-cart-item-name {
                    font-size: 15px;
                }

                .hl-cart-line-total {
                    font-size: 12px;
                }
            }

            @media (prefers-reduced-motion: reduce) {
                .hl-cart-overlay,
                .hl-cart-drawer,
                .hl-cart-floating,
                .hl-add-cart {
                    transition: none !important;
                }
            }
        `;

        document.head.appendChild(style);
    }

    /*
    |--------------------------------------------------------------------------
    | CREATE CART INTERFACE
    |--------------------------------------------------------------------------
    */

    function createCartUI() {
        if (document.getElementById('hl-cart-drawer')) {
            return;
        }

        const overlay = document.createElement('div');
        overlay.className = 'hl-cart-overlay';
        overlay.id = 'hl-cart-overlay';
        overlay.setAttribute('aria-hidden', 'true');

        const drawer = document.createElement('aside');
        drawer.className = 'hl-cart-drawer';
        drawer.id = 'hl-cart-drawer';
        drawer.setAttribute('aria-label', 'Your restaurant cart');
        drawer.setAttribute('aria-modal', 'true');
        drawer.setAttribute('role', 'dialog');
        drawer.setAttribute('aria-hidden', 'true');
        drawer.setAttribute('tabindex', '-1');

        drawer.innerHTML = `
            <div class="hl-cart-header">
                <div class="hl-cart-header-copy">
                    <span class="hl-cart-eyebrow">HotelLux Restaurant</span>
                    <h2>Your Cart</h2>
                    <div class="hl-cart-header-description">
                        Review your selected dishes before checkout.
                    </div>
                </div>

                <button
                    type="button"
                    class="hl-cart-close"
                    id="hl-cart-close"
                    aria-label="Close cart"
                >&times;</button>
            </div>

            <div class="hl-cart-body" id="hl-cart-body"></div>

            <div class="hl-cart-footer">
                <div class="hl-cart-summary-title">Order Summary</div>

                <div class="hl-cart-subtotal">
                    <span>Subtotal</span>
                    <strong id="hl-cart-subtotal">₹0.00</strong>
                </div>

                <p class="hl-cart-note">
                    Taxes and final charges will be calculated at checkout.
                </p>

                <button
                    type="button"
                    class="hl-cart-checkout"
                    id="hl-cart-checkout"
                    disabled
                >
                    <span>Proceed to Checkout</span>
                    <svg
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8"
                        aria-hidden="true"
                    >
                        <path d="M5 12h14"></path>
                        <path d="m13 6 6 6-6 6"></path>
                    </svg>
                </button>

                <div class="hl-cart-security">
                    <svg
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8"
                        aria-hidden="true"
                    >
                        <rect x="4" y="10" width="16" height="11" rx="2"></rect>
                        <path d="M8 10V7a4 4 0 0 1 8 0v3"></path>
                    </svg>
                    Secure restaurant checkout
                </div>
            </div>
        `;

        const floating = document.createElement('button');
        floating.type = 'button';
        floating.className = 'hl-cart-floating';
        floating.id = 'hl-cart-floating';
        floating.setAttribute('aria-label', 'View your cart');

        floating.innerHTML = `
            <span class="hl-cart-floating-label">
                <small>Restaurant Order</small>
                <strong>View Cart</strong>
            </span>
            <span class="hl-cart-count" id="hl-cart-count">0</span>
        `;

        document.body.append(overlay, drawer, floating);

        floating.addEventListener('click', openCart);
        overlay.addEventListener('click', closeCart);

        document.getElementById('hl-cart-close')
            .addEventListener('click', closeCart);

        document.getElementById('hl-cart-checkout')
            .addEventListener('click', requestCheckout);

        document.addEventListener('keydown', handleKeyboard);
    }

    /*
    |--------------------------------------------------------------------------
    | OPEN / CLOSE CART
    |--------------------------------------------------------------------------
    */

    function openCart() {
        const overlay = document.getElementById('hl-cart-overlay');
        const drawer = document.getElementById('hl-cart-drawer');
        const closeButton = document.getElementById('hl-cart-close');

        if (!overlay || !drawer) return;

        if (!drawer.classList.contains('active')) {
            previouslyFocusedElement = document.activeElement;
        }

        overlay.classList.add('active');
        drawer.classList.add('active');

        overlay.setAttribute('aria-hidden', 'false');
        drawer.setAttribute('aria-hidden', 'false');

        document.body.classList.add('hl-cart-open');

        window.setTimeout(() => closeButton?.focus(), 100);
    }

    function closeCart() {
        const overlay = document.getElementById('hl-cart-overlay');
        const drawer = document.getElementById('hl-cart-drawer');

        if (!overlay || !drawer) return;

        overlay.classList.remove('active');
        drawer.classList.remove('active');

        overlay.setAttribute('aria-hidden', 'true');
        drawer.setAttribute('aria-hidden', 'true');

        document.body.classList.remove('hl-cart-open');

        if (
            previouslyFocusedElement &&
            typeof previouslyFocusedElement.focus === 'function'
        ) {
            previouslyFocusedElement.focus();
        }
    }

    function handleKeyboard(event) {
        const drawer = document.getElementById('hl-cart-drawer');

        if (!drawer || !drawer.classList.contains('active')) {
            return;
        }

        if (event.key === 'Escape') {
            closeCart();
            return;
        }

        if (event.key !== 'Tab') return;

        const focusable = drawer.querySelectorAll(
            'button:not(:disabled), [href], input:not(:disabled), [tabindex]:not([tabindex="-1"])'
        );

        if (!focusable.length) return;

        const first = focusable[0];
        const last = focusable[focusable.length - 1];

        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (
            !event.shiftKey &&
            document.activeElement === last
        ) {
            event.preventDefault();
            first.focus();
        }
    }

    /*
    |--------------------------------------------------------------------------
    | RENDER CART
    |--------------------------------------------------------------------------
    */

    function renderCart() {
        const body = document.getElementById('hl-cart-body');
        const floating = document.getElementById('hl-cart-floating');
        const count = document.getElementById('hl-cart-count');
        const subtotal = document.getElementById('hl-cart-subtotal');
        const checkout = document.getElementById('hl-cart-checkout');

        if (!body || !floating || !count || !subtotal || !checkout) {
            return;
        }

        const totalQuantity = getTotalQuantity();
        const totalAmount = getSubtotal();

        floating.style.display = totalQuantity > 0 ? 'flex' : 'none';
        count.textContent = totalQuantity;
        subtotal.textContent = money(totalAmount);
        checkout.disabled = cart.length === 0;

        if (!cart.length) {
            body.innerHTML = `
                <div class="hl-cart-empty">
                    <div class="hl-cart-empty-icon">
                        <svg
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.6"
                            aria-hidden="true"
                        >
                            <path d="M3 3h2l2.1 11.2a2 2 0 0 0 2 1.6h8.7a2 2 0 0 0 2-1.6L21 8H6"></path>
                            <circle cx="10" cy="20" r="1"></circle>
                            <circle cx="18" cy="20" r="1"></circle>
                        </svg>
                    </div>

                    <strong>Your Cart is Empty</strong>
                    <p>
                        Discover something delicious from our menu
                        and add your favourite dishes here.
                    </p>
                </div>
            `;

            return;
        }

        const itemsHTML = cart.map(item => {
            const lineTotal = item.price * item.quantity;

            return `
                <div class="hl-cart-item">
                    <div class="hl-cart-item-info">
                        <div class="hl-cart-item-name">
                            ${escapeHTML(item.name)}
                        </div>

                        <div class="hl-cart-item-price">
                            ${money(item.price)} per item
                        </div>

                        <div class="hl-cart-item-actions">
                            <div class="hl-qty-control">
                                <button
                                    type="button"
                                    class="hl-qty-btn"
                                    data-action="decrease"
                                    data-id="${item.id}"
                                    aria-label="Decrease ${escapeHTML(item.name)} quantity"
                                >−</button>

                                <span class="hl-qty-number">
                                    ${item.quantity}
                                </span>

                                <button
                                    type="button"
                                    class="hl-qty-btn"
                                    data-action="increase"
                                    data-id="${item.id}"
                                    aria-label="Increase ${escapeHTML(item.name)} quantity"
                                    ${item.quantity >= CONFIG.maxQuantity ? 'disabled' : ''}
                                >+</button>
                            </div>

                            <button
                                type="button"
                                class="hl-cart-remove"
                                data-action="remove"
                                data-id="${item.id}"
                                aria-label="Remove ${escapeHTML(item.name)}"
                            >Remove</button>
                        </div>
                    </div>

                    <div class="hl-cart-line-total">
                        ${money(lineTotal)}
                    </div>
                </div>
            `;
        }).join('');

        body.innerHTML = `
            <div class="hl-cart-section-heading">
                <strong>Selected Items (${totalQuantity})</strong>
                <button
                    type="button"
                    class="hl-cart-clear"
                    id="hl-cart-clear"
                >Clear Cart</button>
            </div>

            ${itemsHTML}
        `;

        document.getElementById('hl-cart-clear')
            ?.addEventListener('click', clearCart);
    }

    /*
    |--------------------------------------------------------------------------
    | ADD BUTTONS TO MENU CARDS
    |--------------------------------------------------------------------------
    */

    function setupMenuButtons() {
        document.querySelectorAll(CONFIG.menuSelector).forEach(card => {
            if (card.dataset.cartReady === '1') {
                return;
            }

            const id = card.dataset.itemId;
            const name = card.dataset.itemName;
            const price = card.dataset.itemPrice;

            if (!id || !name || price === undefined) {
                console.warn(
                    'HotelLux Cart: Menu item data missing.',
                    card
                );
                return;
            }

            const button = document.createElement('button');
            button.type = 'button';
            button.className = CONFIG.addButtonClass;
            button.textContent = 'Add to Cart';

            button.addEventListener('click', () => {
                addItem(id, name, price);
            });

            const actionContainer = card.querySelector(
                '.menu-item-actions, .menu-card-actions, [data-menu-actions]'
            );

            if (actionContainer) {
                actionContainer.appendChild(button);
            } else {
                card.appendChild(button);
            }

            card.dataset.cartReady = '1';
        });
    }

    /*
    |--------------------------------------------------------------------------
    | CHECKOUT EVENT
    |--------------------------------------------------------------------------
    */

    function requestCheckout() {
        if (!cart.length) return;

        document.dispatchEvent(
            new CustomEvent('hotellux:checkout-request', {
                detail: {
                    tableToken,
                    items: cart.map(item => ({
                        id: item.id,
                        quantity: item.quantity
                    }))
                }
            })
        );

        window.location.href = getCheckoutUrl();
    }

    /*
    |--------------------------------------------------------------------------
    | CART ITEM ACTIONS
    |--------------------------------------------------------------------------
    */

    document.addEventListener('click', event => {
        const button = event.target.closest('[data-action]');

        if (!button) return;

        const id = Number(button.dataset.id);
        const action = button.dataset.action;

        if (!Number.isInteger(id) || id <= 0) {
            return;
        }

        if (action === 'increase') {
            changeQuantity(id, 1);
        } else if (action === 'decrease') {
            changeQuantity(id, -1);
        } else if (action === 'remove') {
            removeItem(id);
        }
    });

    /*
    |--------------------------------------------------------------------------
    | INITIALIZATION
    |--------------------------------------------------------------------------
    */

    function init() {
        injectStyles();
        createCartUI();
        setupMenuButtons();
        renderCart();

        console.log('HotelLux Cart: Initialized successfully.');
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();