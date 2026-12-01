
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
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                             stroke-width="1.7" stroke-linecap="round"
                             stroke-linejoin="round" aria-hidden="true">
                            <path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/>
                            <circle cx="12" cy="10" r="2.5"/>
                        </svg>
                    </span>
                    <span>Ahmedabad, Gujarat, India</span>
                </div>

            </div>


            <!-- QUICK LINKS -->
            <div class="footer-column">

                <h3>Explore</h3>

                <ul>
                    <li><a href="/hotel-booking/index.php">Home</a></li>
                    <li><a href="/hotel-booking/rooms.php">Our Rooms</a></li>
                    <li><a href="/hotel-booking/booking.php">Reservations</a></li>
                    <li><a href="/hotel-booking/contact.php">Contact Us</a></li>
                </ul>

            </div>


            <!-- SUPPORT -->
            <div class="footer-column">

                <h3>Guest Support</h3>

                <ul>
                    <li><a href="/hotel-booking/faq.php">Frequently Asked Questions</a></li>
                    <li><a href="/hotel-booking/privacy.php">Privacy Policy</a></li>
                    <li><a href="/hotel-booking/terms.php">Terms & Conditions</a></li>
                </ul>

            </div>


            <!-- CONTACT -->
            <div class="footer-column footer-contact">

                <h3>Get in Touch</h3>

                <a href="tel:+919876543210" class="contact-item">

                    <span class="contact-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                             stroke-width="1.7" stroke-linecap="round"
                             stroke-linejoin="round" aria-hidden="true">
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
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                             stroke-width="1.7" stroke-linecap="round"
                             stroke-linejoin="round" aria-hidden="true">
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
                Crafted for memorable stays.
            </p>

        </div>

    </div>

</footer>


<style>
    /* =====================================
       HOTEL LUX - PROFESSIONAL FOOTER
    ===================================== */

    .hotel-footer {
        width: 100%;
        background: #17243a;
        color: #fff;
        font-family: 'DM Sans', Arial, sans-serif;
    }

    .footer-main {
        padding: 75px 6% 65px;
    }

    .footer-container {
        max-width: 1250px;
        margin: 0 auto;
        display: grid;
        grid-template-columns: 1.5fr 0.85fr 1.15fr 1.2fr;
        gap: 55px;
    }

    /* BRAND */

    .footer-logo {
        display: inline-flex;
        align-items: center;
        gap: 12px;
        color: #fff;
        font-family: 'Playfair Display', Georgia, serif;
        font-size: 28px;
        font-weight: 600;
        text-decoration: none;
        margin-bottom: 22px;
    }

    .logo-mark {
        width: 43px;
        height: 43px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 10px;
        background: #7653a6;
        color: #fff;
        font-size: 25px;
    }

    .logo-accent {
        color: #c5a9e8;
    }

    .footer-description {
        max-width: 340px;
        color: #aeb9c9;
        font-size: 13px;
        line-height: 1.9;
        margin-bottom: 25px;
    }

    .footer-location {
        display: flex;
        align-items: center;
        gap: 10px;
        color: #d3dbe6;
        font-size: 12px;
    }

    .location-icon {
        width: 18px;
        height: 18px;
        display: inline-flex;
    }

    .location-icon svg {
        width: 100%;
        height: 100%;
    }

    /* COLUMNS */

    .footer-column h3 {
        position: relative;
        color: #fff;
        font-size: 14px;
        font-weight: 600;
        margin-bottom: 27px;
        padding-bottom: 13px;
    }

    .footer-column h3::after {
        content: "";
        position: absolute;
        left: 0;
        bottom: 0;
        width: 30px;
        height: 2px;
        background: #9b79c5;
    }

    .footer-column ul {
        list-style: none;
        padding: 0;
        margin: 0;
    }

    .footer-column ul li {
        margin-bottom: 15px;
    }

    .footer-column ul li a {
        color: #aeb9c9;
        font-size: 12px;
        text-decoration: none;
        transition: color 0.2s, padding-left 0.2s;
    }

    .footer-column ul li a:hover {
        color: #d6bafa;
        padding-left: 5px;
    }

    /* CONTACT */

    .contact-item {
        display: flex;
        align-items: center;
        gap: 12px;
        margin-bottom: 19px;
        color: #aeb9c9;
        font-size: 12px;
        text-decoration: none;
        transition: color 0.2s;
        overflow-wrap: anywhere;
    }

    .contact-item:hover {
        color: #d6bafa;
    }

    .contact-icon {
        width: 34px;
        height: 34px;
        flex-shrink: 0;
        display: flex;
        align-items: center;
        justify-content: center;
        border: 1px solid rgba(255,255,255,0.13);
        border-radius: 8px;
        color: #c5a9e8;
    }

    .contact-icon svg {
        width: 16px;
        height: 16px;
    }

    .contact-note {
        margin-top: 23px;
        color: #8795a9;
        font-size: 11px;
        line-height: 1.7;
    }

    /* BOTTOM BAR */

    .footer-bottom {
        border-top: 1px solid rgba(255,255,255,0.10);
        padding: 21px 6%;
    }

    .footer-bottom-container {
        max-width: 1250px;
        margin: 0 auto;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 15px;
    }

    .footer-bottom p {
        color: #8997aa;
        font-size: 11px;
        line-height: 1.6;
    }

    .footer-tagline {
        letter-spacing: 0.3px;
    }

    /* TABLET */

    @media (max-width: 950px) {
        .footer-container {
            grid-template-columns: 1.3fr 1fr;
            gap: 45px 55px;
        }

        .footer-main {
            padding: 60px 6%;
        }
    }

    /* MOBILE */

    @media (max-width: 560px) {
        .footer-main {
            padding: 48px 24px 35px;
        }

        .footer-container {
            grid-template-columns: 1fr 1fr;
            gap: 38px 22px;
        }

        .footer-brand {
            grid-column: 1 / -1;
        }

        .footer-description {
            max-width: 100%;
        }

        .footer-logo {
            font-size: 25px;
        }

        .footer-column h3 {
            font-size: 13px;
        }

        .footer-column ul li a,
        .contact-item {
            font-size: 11px;
        }

        .footer-bottom {
            padding: 20px 24px;
        }

        .footer-bottom-container {
            flex-direction: column;
            align-items: flex-start;
            gap: 7px;
        }
    }

    @media (max-width: 350px) {
        .footer-container {
            grid-template-columns: 1fr;
        }

        .footer-brand {
            grid-column: auto;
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
