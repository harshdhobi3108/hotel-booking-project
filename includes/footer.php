<footer class="hotel-footer">

    <div class="footer-main">
        <div class="footer-container">

            <!-- BRAND -->
            <div class="footer-brand">

                <a href="/hotel-booking/index.php" class="footer-logo">
                    <span class="logo-mark">H</span>
                    <span>Hotel<span class="logo-accent">Lux</span></span>
                </a>

                <p class="footer-description">
                    Discover a more refined way to stay. Experience thoughtful
                    hospitality, exceptional comfort and memorable moments
                    at HotelLux, Ahmedabad.
                </p>

                <div class="footer-location">
                    <span class="location-icon">
                        <svg viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="1.7"
                             stroke-linecap="round" stroke-linejoin="round"
                             aria-hidden="true">
                            <path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/>
                            <circle cx="12" cy="10" r="2.5"/>
                        </svg>
                    </span>

                    <span>Ahmedabad, Gujarat, India</span>
                </div>

                <div class="footer-brand-line"></div>

                <span class="footer-brand-caption">
                    A BETTER WAY TO EXPERIENCE HOSPITALITY
                </span>

            </div>


            <!-- EXPLORE -->
            <div class="footer-column">

                <h3>Explore</h3>

                <ul>
                    <li>
                        <a href="/hotel-booking/index.php">Home</a>
                    </li>

                    <li>
                        <a href="/hotel-booking/rooms.php">Our Rooms</a>
                    </li>

                    <li>
                        <a href="/hotel-booking/about.php">About Us</a>
                    </li>

                    <li>
                        <a href="/hotel-booking/contact.php">Contact Us</a>
                    </li>
                </ul>

            </div>


            <!-- GUEST SUPPORT -->
            <div class="footer-column">

                <h3>Guest Support</h3>

                <ul>
                    <li>
                        <a href="/hotel-booking/guest-services.php"
                           class="footer-highlight-link">
                            Guest Service Center
                        </a>
                    </li>

                    <li>
                        <a href="/hotel-booking/faq.php">
                            Frequently Asked Questions
                        </a>
                    </li>

                    <li>
                        <a href="/hotel-booking/privacy.php">
                            Privacy Policy
                        </a>
                    </li>

                    <li>
                        <a href="/hotel-booking/terms.php">
                            Terms & Conditions
                        </a>
                    </li>
                </ul>

            </div>


            <!-- CONTACT -->
            <div class="footer-column footer-contact">

                <h3>Get in Touch</h3>

                <a href="tel:+919876543210" class="contact-item">

                    <span class="contact-icon">
                        <svg viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="1.7"
                             stroke-linecap="round" stroke-linejoin="round"
                             aria-hidden="true">
                            <path d="M22 16.92v3a2 2 0 0 1-2.18 2
                            19.79 19.79 0 0 1-8.63-3.07
                            19.5 19.5 0 0 1-6-6
                            19.79 19.79 0 0 1-3.07-8.67
                            A2 2 0 0 1 4.11 2h3
                            a2 2 0 0 1 2 1.72
                            c.12.96.35 1.9.69 2.8
                            a2 2 0 0 1-.45 2.11L8.08 9.91
                            a16 16 0 0 0 6 6l1.27-1.27
                            a2 2 0 0 1 2.11-.45
                            c.9.34 1.84.57 2.8.69
                            A2 2 0 0 1 22 16.92Z"/>
                        </svg>
                    </span>

                    <span>+91 98765 43210</span>

                </a>


                <a href="mailto:support@hotellux.com" class="contact-item">

                    <span class="contact-icon">
                        <svg viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="1.7"
                             stroke-linecap="round" stroke-linejoin="round"
                             aria-hidden="true">
                            <rect x="3" y="5" width="18" height="14" rx="2"/>
                            <path d="m3 7 9 6 9-6"/>
                        </svg>
                    </span>

                    <span>support@hotellux.com</span>

                </a>


                <p class="contact-note">
                    We're here to help make your stay exceptional.
                </p>

            </div>

        </div>
    </div>


    <!-- FOOTER BOTTOM -->
    <div class="footer-bottom">

        <div class="footer-bottom-container">

            <p>
                © <?php echo date('Y'); ?> HotelLux.
                All rights reserved.
            </p>

            <p class="footer-tagline">
                <span class="tagline-dot"></span>
                Crafted for memorable stays.
            </p>

        </div>

    </div>

</footer>


<style>

/* =========================================
   HOTEL LUX — PREMIUM GLOBAL FOOTER
========================================= */

.hotel-footer {
    --footer-bg: #111c30;
    --footer-surface: #18263d;
    --footer-purple: #a783d1;
    --footer-purple-light: #d1b8f0;
    --footer-text: #aab6c8;

    width: 100%;
    position: relative;
    overflow: hidden;
    background: var(--footer-bg);
    color: #ffffff;
    font-family: 'DM Sans', Arial, sans-serif;
}

/* Subtle background decoration */

.hotel-footer::before {
    content: "";
    position: absolute;
    width: 420px;
    height: 420px;
    top: -280px;
    right: 5%;
    border-radius: 50%;
    background: rgba(135, 91, 184, 0.10);
    filter: blur(2px);
    pointer-events: none;
}

.hotel-footer::after {
    content: "";
    position: absolute;
    width: 320px;
    height: 320px;
    bottom: -230px;
    left: -120px;
    border-radius: 50%;
    background: rgba(135, 91, 184, 0.07);
    pointer-events: none;
}


/* =========================================
   MAIN FOOTER
========================================= */

.footer-main {
    position: relative;
    z-index: 1;
    padding: 82px 6% 72px;
}

.footer-container {
    width: 100%;
    max-width: 1280px;
    margin: 0 auto;

    display: grid;
    grid-template-columns: 1.55fr 0.8fr 1.2fr 1.15fr;
    gap: 55px;
}


/* =========================================
   BRAND
========================================= */

.footer-brand {
    min-width: 0;
}

.footer-logo {
    display: inline-flex;
    align-items: center;
    gap: 13px;

    color: #ffffff;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 30px;
    font-weight: 600;
    letter-spacing: -0.5px;

    text-decoration: none;
    margin-bottom: 25px;

    transition: opacity 0.25s ease;
}

.footer-logo:hover {
    opacity: 0.85;
}

.logo-mark {
    width: 47px;
    height: 47px;

    display: flex;
    align-items: center;
    justify-content: center;

    border-radius: 12px;

    background: linear-gradient(
        145deg,
        #9871c3,
        #69458f
    );

    color: #ffffff;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 27px;

    box-shadow: 0 7px 20px rgba(112, 76, 153, 0.28);
}

.logo-accent {
    color: var(--footer-purple-light);
}

.footer-description {
    max-width: 350px;

    color: var(--footer-text);
    font-size: 13px;
    line-height: 1.95;

    margin: 0 0 25px;
}

.footer-location {
    display: flex;
    align-items: center;
    gap: 11px;

    color: #d0d8e4;
    font-size: 12px;
    font-weight: 500;
}

.location-icon {
    width: 19px;
    height: 19px;

    display: inline-flex;
    flex-shrink: 0;

    color: var(--footer-purple-light);
}

.location-icon svg {
    width: 100%;
    height: 100%;
}

.footer-brand-line {
    width: 55px;
    height: 2px;

    margin-top: 27px;

    background: linear-gradient(
        to right,
        var(--footer-purple),
        transparent
    );
}

.footer-brand-caption {
    display: block;
    margin-top: 13px;

    color: #75849a;
    font-size: 9px;
    font-weight: 600;
    letter-spacing: 1.5px;
    line-height: 1.7;
}


/* =========================================
   FOOTER COLUMNS
========================================= */

.footer-column {
    min-width: 0;
}

.footer-column h3 {
    position: relative;

    color: #ffffff;
    font-size: 14px;
    font-weight: 600;
    letter-spacing: 0.2px;

    margin: 5px 0 30px;
    padding-bottom: 16px;
}

.footer-column h3::after {
    content: "";

    position: absolute;
    left: 0;
    bottom: 0;

    width: 34px;
    height: 2px;

    border-radius: 5px;
    background: var(--footer-purple);
}

.footer-column ul {
    list-style: none;
    padding: 0;
    margin: 0;
}

.footer-column ul li {
    margin-bottom: 17px;
}

.footer-column ul li a {
    display: inline-flex;
    align-items: center;
    gap: 8px;

    color: var(--footer-text);
    font-size: 12px;
    font-weight: 400;
    line-height: 1.7;

    text-decoration: none;

    transition:
        color 0.25s ease,
        transform 0.25s ease;
}

.footer-column ul li a:hover {
    color: var(--footer-purple-light);
    transform: translateX(5px);
}


/* Guest Service Center link */

.footer-column ul li a.footer-highlight-link {
    color: #d3b9f1;
    font-weight: 600;
}

.footer-column ul li a.footer-highlight-link:hover {
    color: #ffffff;
}

.support-link-icon {
    width: 17px;
    height: 17px;

    display: inline-flex;
    flex-shrink: 0;

    color: var(--footer-purple-light);
}

.support-link-icon svg {
    width: 100%;
    height: 100%;
}


/* =========================================
   CONTACT SECTION
========================================= */

.contact-item {
    display: flex;
    align-items: center;
    gap: 13px;

    margin-bottom: 19px;

    color: var(--footer-text);
    font-size: 12px;
    line-height: 1.6;

    text-decoration: none;
    overflow-wrap: anywhere;

    transition: color 0.25s ease;
}

.contact-item:hover {
    color: var(--footer-purple-light);
}

.contact-icon {
    width: 37px;
    height: 37px;
    flex-shrink: 0;

    display: flex;
    align-items: center;
    justify-content: center;

    border: 1px solid rgba(255,255,255,0.12);
    border-radius: 10px;

    background: rgba(255,255,255,0.035);
    color: var(--footer-purple-light);

    transition:
        background 0.25s ease,
        border-color 0.25s ease,
        transform 0.25s ease;
}

.contact-item:hover .contact-icon {
    background: rgba(167, 131, 209, 0.15);
    border-color: rgba(167, 131, 209, 0.45);
    transform: translateY(-2px);
}

.contact-icon svg {
    width: 17px;
    height: 17px;
}

.contact-note {
    max-width: 230px;

    margin-top: 25px;

    color: #8290a5;
    font-size: 11px;
    line-height: 1.8;
}


/* =========================================
   FOOTER BOTTOM
========================================= */

.footer-bottom {
    position: relative;
    z-index: 1;

    border-top: 1px solid rgba(255,255,255,0.09);
    background: rgba(8, 16, 29, 0.22);

    padding: 22px 6%;
}

.footer-bottom-container {
    max-width: 1280px;
    margin: 0 auto;

    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
}

.footer-bottom p {
    color: #8997aa;
    font-size: 11px;
    line-height: 1.7;
    margin: 0;
}

.footer-tagline {
    display: flex;
    align-items: center;
    gap: 9px;

    letter-spacing: 0.3px;
}

.tagline-dot {
    width: 6px;
    height: 6px;
    flex-shrink: 0;

    border-radius: 50%;
    background: var(--footer-purple);
    box-shadow: 0 0 9px rgba(167, 131, 209, 0.5);
}


/* =========================================
   LARGE TABLET
========================================= */

@media (max-width: 1100px) {

    .footer-container {
        grid-template-columns: 1.3fr 0.8fr 1.1fr;
        gap: 48px 40px;
    }

    .footer-brand {
        grid-column: 1 / -1;
    }

    .footer-description {
        max-width: 500px;
    }

}


/* =========================================
   TABLET
========================================= */

@media (max-width: 768px) {

    .footer-main {
        padding: 65px 5% 55px;
    }

    .footer-container {
        grid-template-columns: 1fr 1fr;
        gap: 42px 35px;
    }

    .footer-brand {
        grid-column: 1 / -1;
    }

    .footer-description {
        max-width: 480px;
    }

}


/* =========================================
   MOBILE
========================================= */

@media (max-width: 560px) {

    .footer-main {
        padding: 50px 24px 42px;
    }

    .footer-container {
        grid-template-columns: 1fr 1fr;
        gap: 38px 20px;
    }

    .footer-brand {
        grid-column: 1 / -1;
    }

    .footer-logo {
        font-size: 27px;
        margin-bottom: 20px;
    }

    .logo-mark {
        width: 43px;
        height: 43px;
        font-size: 24px;
    }

    .footer-description {
        max-width: 100%;
        font-size: 12px;
        line-height: 1.85;
    }

    .footer-column h3 {
        font-size: 13px;
        margin-bottom: 23px;
    }

    .footer-column ul li {
        margin-bottom: 14px;
    }

    .footer-column ul li a {
        font-size: 11px;
    }

    .contact-item {
        align-items: flex-start;
        gap: 9px;
        font-size: 11px;
    }

    .contact-icon {
        width: 32px;
        height: 32px;
    }

    .contact-note {
        font-size: 10px;
    }

    .footer-bottom {
        padding: 20px 24px;
    }

    .footer-bottom-container {
        flex-direction: column;
        align-items: flex-start;
        gap: 8px;
    }

    .footer-bottom p {
        font-size: 10px;
    }

}


/* =========================================
   SMALL MOBILE
========================================= */

@media (max-width: 350px) {

    .footer-main {
        padding-left: 20px;
        padding-right: 20px;
    }

    .footer-container {
        grid-template-columns: 1fr;
        gap: 32px;
    }

    .footer-brand {
        grid-column: auto;
    }

    .footer-column h3 {
        margin-bottom: 19px;
    }

}


/* =========================================
   ACCESSIBILITY
========================================= */

@media (prefers-reduced-motion: reduce) {

    .hotel-footer *,
    .hotel-footer *::before,
    .hotel-footer *::after {
        transition: none !important;
        animation: none !important;
    }

}

</style>


<!-- =====================================
     GLOBAL JS LOAD ORDER
===================================== -->

<!-- Razorpay -->
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>

<!-- Flatpickr -->
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

<!-- SweetAlert2 -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<!-- Main JS -->
<script src="/hotel-booking/assets/js/script.js"></script>

</body>
</html>