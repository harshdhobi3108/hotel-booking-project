
<?php include 'includes/header.php'; ?>

<main id="hl-contact-page">

    <!-- CONTACT HERO -->
    <section class="contact-hero">

        <div class="hero-overlay"></div>

        <div class="contact-hero-content">

            <span class="hero-eyebrow">WE'RE HERE FOR YOU</span>

            <h1>Let's Start a Conversation.</h1>

            <p>
                Whether you're planning your next stay or need assistance,
                our team is always happy to help.
            </p>

            <div class="hero-breadcrumb">
                <a href="/hotel-booking/">Home</a>
                <span>/</span>
                <span>Contact Us</span>
            </div>

        </div>

    </section>


    <!-- CONTACT INTRO -->
    <section class="contact-intro">

        <div class="intro-heading">

            <span class="section-eyebrow">GET IN TOUCH</span>

            <h2>We're Just a Message Away</h2>

            <p>
                Your experience matters to us. Reach out with your questions,
                requests or feedback, and we'll be glad to assist.
            </p>

        </div>

    </section>


    <!-- CONTACT CONTENT -->
    <section class="contact-section">

        <div class="contact-grid">

            <!-- CONTACT FORM -->
            <div class="contact-form-card">

                <div class="form-heading">

                    <div>
                        <span class="section-eyebrow">SEND AN ENQUIRY</span>
                        <h2>Send Us a Message</h2>
                        <p>Fill in the details below and let us know how we can help.</p>
                    </div>

                    <div class="form-heading-icon">
                        <svg viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="1.6"
                             stroke-linecap="round" stroke-linejoin="round"
                             aria-hidden="true">
                            <path d="M21 11.5a8.5 8.5 0 0 1-8.5 8.5
                            8.4 8.4 0 0 1-4-.99L3 21l1.99-5.5
                            A8.4 8.4 0 0 1 4 11.5
                            8.5 8.5 0 0 1 12.5 3h.5
                            a8.5 8.5 0 0 1 8 8.5Z"/>
                        </svg>
                    </div>

                </div>


                <form id="contactForm">

                    <div class="form-row">

                        <div class="input-group">

                            <label for="contactName">Full Name</label>

                            <input
                                type="text"
                                id="contactName"
                                name="name"
                                placeholder="Enter your full name"
                                autocomplete="name"
                                required
                            >

                        </div>


                        <div class="input-group">

                            <label for="contactEmail">Email Address</label>

                            <input
                                type="email"
                                id="contactEmail"
                                name="email"
                                placeholder="Enter your email address"
                                autocomplete="email"
                                required
                            >

                        </div>

                    </div>


                    <div class="input-group">

                        <label for="contactSubject">Subject</label>

                        <input
                            type="text"
                            id="contactSubject"
                            name="subject"
                            placeholder="What would you like to discuss?"
                            required
                        >

                    </div>


                    <div class="input-group">

                        <label for="contactMessage">Your Message</label>

                        <textarea
                            id="contactMessage"
                            name="message"
                            rows="6"
                            placeholder="Write your message here..."
                            required
                        ></textarea>

                    </div>


                    <button type="submit" class="send-btn" id="submitBtn">

                        <span>Send Message</span>

                        <svg viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="1.8"
                             stroke-linecap="round" stroke-linejoin="round"
                             aria-hidden="true">
                            <path d="M5 12h14"/>
                            <path d="m12 5 7 7-7 7"/>
                        </svg>

                    </button>


                    <p class="form-disclaimer">
                        By submitting this form, you agree to be contacted
                        regarding your enquiry.
                    </p>

                </form>

            </div>


            <!-- CONTACT INFORMATION -->
            <aside class="contact-sidebar">

                <div class="contact-info-card">

                    <span class="section-eyebrow">CONTACT INFORMATION</span>

                    <h2>We'd Love to Hear From You</h2>

                    <p class="info-intro">
                        Connect with our team for reservations, assistance
                        or general enquiries.
                    </p>


                    <!-- ADDRESS -->
                    <div class="info-item">

                        <div class="info-icon">

                            <svg viewBox="0 0 24 24" fill="none"
                                 stroke="currentColor" stroke-width="1.7"
                                 stroke-linecap="round" stroke-linejoin="round"
                                 aria-hidden="true">
                                <path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/>
                                <circle cx="12" cy="10" r="2.5"/>
                            </svg>

                        </div>

                        <div class="info-text">
                            <h3>Our Location</h3>
                            <p>Ahmedabad, Gujarat, India</p>
                        </div>

                    </div>


                    <!-- PHONE -->
                    <div class="info-item">

                        <div class="info-icon">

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

                        </div>

                        <div class="info-text">
                            <h3>Call Us</h3>
                            <a href="tel:+919876543210">+91 98765 43210</a>
                        </div>

                    </div>


                    <!-- EMAIL -->
                    <div class="info-item">

                        <div class="info-icon">

                            <svg viewBox="0 0 24 24" fill="none"
                                 stroke="currentColor" stroke-width="1.7"
                                 stroke-linecap="round" stroke-linejoin="round"
                                 aria-hidden="true">
                                <rect x="3" y="5" width="18" height="14" rx="2"/>
                                <path d="m3 7 9 6 9-6"/>
                            </svg>

                        </div>

                        <div class="info-text">
                            <h3>Email Us</h3>
                            <a href="mailto:support@hotellux.com">
                                support@hotellux.com
                            </a>
                        </div>

                    </div>


                    <div class="info-divider"></div>


                    <div class="support-note">

                        <div class="support-dot"></div>

                        <div>
                            <strong>We're happy to help</strong>
                            <p>Send us your enquiry and our team will get back to you.</p>
                        </div>

                    </div>

                </div>


                <!-- SMALL CTA -->
                <div class="contact-cta">

                    <span>PLANNING YOUR NEXT STAY?</span>

                    <h3>Find Your Perfect Room</h3>

                    <p>
                        Explore our accommodation options and discover
                        a comfortable stay at HotelLux.
                    </p>

                    <a href="/hotel-booking/rooms.php">
                        Explore Our Rooms
                        <span>→</span>
                    </a>

                </div>

            </aside>

        </div>

    </section>


    <!-- LOCATION MAP -->
    <section class="contact-map-section">

        <div class="map-heading">

            <div>
                <span class="section-eyebrow">FIND US</span>
                <h2>Our Location</h2>
                <p>Visit HotelLux in Ahmedabad, Gujarat.</p>
            </div>

            <a
                href="https://www.google.com/maps/search/?api=1&query=Ahmedabad%2C+Gujarat%2C+India"
                target="_blank"
                rel="noopener noreferrer"
                class="map-link"
            >
                Open in Google Maps
                <span>↗</span>
            </a>

        </div>

        <div class="map-wrapper">

            <iframe
                src="https://www.google.com/maps?q=Ahmedabad%2C%20Gujarat%2C%20India&output=embed"
                title="Map showing Ahmedabad, Gujarat"
                loading="lazy"
                referrerpolicy="no-referrer-when-downgrade"
                allowfullscreen
            ></iframe>

        </div>

    </section>

</main>


<style>
/* =========================================
   HOTEL LUX - CONTACT PAGE
========================================= */

#hl-contact-page {
    --contact-navy: #17243a;
    --contact-purple: #7653a6;
    --contact-text: #29364b;
    --contact-muted: #8792a3;
    --contact-border: #e8ebf0;
    --contact-bg: #f7f8fb;

    font-family: 'DM Sans', sans-serif;
    color: var(--contact-text);
    background: #fff;
}

#hl-contact-page *,
#hl-contact-page *::before,
#hl-contact-page *::after {
    box-sizing: border-box;
}

#hl-contact-page a {
    text-decoration: none;
}

/* HERO */

#hl-contact-page .contact-hero {
    position: relative;
    min-height: 350px;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    padding: 65px 25px;
    text-align: center;
    color: #fff;
    background:
        linear-gradient(
            90deg,
            rgba(15, 27, 44, 0.86),
            rgba(15, 27, 44, 0.62)
        ),
        url('/hotel-booking/assets/images/hotel.jpg') center 55% / cover no-repeat,
        #17243a;
}

#hl-contact-page .contact-hero-content {
    position: relative;
    z-index: 2;
    max-width: 760px;
}

#hl-contact-page .hero-eyebrow,
#hl-contact-page .section-eyebrow {
    display: inline-block;
    color: var(--contact-purple);
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 2px;
    text-transform: uppercase;
}

#hl-contact-page .hero-eyebrow {
    color: #d5c0ef;
    margin-bottom: 17px;
}

#hl-contact-page .contact-hero h1 {
    font-family: 'Playfair Display', Georgia, serif;
    font-size: clamp(38px, 5vw, 58px);
    font-weight: 500;
    line-height: 1.15;
    margin: 0 0 17px;
}

#hl-contact-page .contact-hero p {
    max-width: 580px;
    margin: 0 auto;
    color: rgba(255,255,255,.8);
    font-size: 14px;
    line-height: 1.8;
}

#hl-contact-page .hero-breadcrumb {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 12px;
    margin-top: 25px;
    color: rgba(255,255,255,.7);
    font-size: 11px;
}

#hl-contact-page .hero-breadcrumb a {
    color: #fff;
}

/* INTRO */

#hl-contact-page .contact-intro {
    padding: 75px 24px 38px;
    text-align: center;
}

#hl-contact-page .intro-heading {
    max-width: 670px;
    margin: 0 auto;
}

#hl-contact-page .intro-heading h2,
#hl-contact-page .map-heading h2 {
    margin: 12px 0;
    color: var(--contact-navy);
    font-family: 'Playfair Display', Georgia, serif;
    font-size: clamp(28px, 3vw, 38px);
    font-weight: 600;
}

#hl-contact-page .intro-heading p {
    color: var(--contact-muted);
    font-size: 13px;
    line-height: 1.9;
}

/* MAIN CONTENT */

#hl-contact-page .contact-section {
    padding: 25px 24px 85px;
}

#hl-contact-page .contact-grid {
    width: 100%;
    max-width: 1160px;
    margin: 0 auto;
    display: grid;
    grid-template-columns: 1.45fr 0.85fr;
    align-items: start;
    gap: 28px;
}

/* FORM CARD */

#hl-contact-page .contact-form-card {
    padding: 38px;
    border: 1px solid var(--contact-border);
    border-radius: 13px;
    background: #fff;
    box-shadow: 0 12px 38px rgba(23,36,58,.045);
}

#hl-contact-page .form-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 32px;
}

#hl-contact-page .form-heading h2 {
    margin: 10px 0 8px;
    color: var(--contact-navy);
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 29px;
    font-weight: 600;
}

#hl-contact-page .form-heading p {
    color: var(--contact-muted);
    font-size: 12px;
    line-height: 1.7;
}

#hl-contact-page .form-heading-icon {
    width: 51px;
    height: 51px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    background: #f4effa;
    color: var(--contact-purple);
}

#hl-contact-page .form-heading-icon svg {
    width: 24px;
    height: 24px;
}

/* INPUTS */

#hl-contact-page .form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 18px;
}

#hl-contact-page .input-group {
    margin-bottom: 21px;
}

#hl-contact-page .input-group label {
    display: block;
    margin-bottom: 9px;
    color: #455166;
    font-size: 12px;
    font-weight: 600;
}

#hl-contact-page .input-group input,
#hl-contact-page .input-group textarea {
    width: 100%;
    min-height: 49px;
    padding: 13px 14px;
    border: 1px solid var(--contact-border);
    border-radius: 8px;
    outline: none;
    background: #fff;
    color: var(--contact-text);
    font-family: 'DM Sans', sans-serif;
    font-size: 12px;
    transition: border-color .2s, box-shadow .2s;
}

#hl-contact-page .input-group textarea {
    min-height: 145px;
    resize: vertical;
    line-height: 1.7;
}

#hl-contact-page .input-group input::placeholder,
#hl-contact-page .input-group textarea::placeholder {
    color: #a5adba;
}

#hl-contact-page .input-group input:focus,
#hl-contact-page .input-group textarea:focus {
    border-color: var(--contact-purple);
    box-shadow: 0 0 0 3px rgba(118,83,166,.09);
}

#hl-contact-page .send-btn {
    width: 100%;
    min-height: 51px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 12px;
    border: none;
    border-radius: 8px;
    background: var(--contact-navy);
    color: #fff;
    font-family: 'DM Sans', sans-serif;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: background .2s, transform .2s, box-shadow .2s;
}

#hl-contact-page .send-btn:hover {
    background: var(--contact-purple);
    transform: translateY(-2px);
    box-shadow: 0 8px 18px rgba(118,83,166,.2);
}

#hl-contact-page .send-btn svg {
    width: 17px;
    height: 17px;
}

#hl-contact-page .form-disclaimer {
    margin-top: 15px;
    color: #9aa3b1;
    font-size: 10px;
    line-height: 1.7;
    text-align: center;
}

/* CONTACT SIDEBAR */

#hl-contact-page .contact-sidebar {
    display: flex;
    flex-direction: column;
    gap: 20px;
}

#hl-contact-page .contact-info-card {
    padding: 33px 28px;
    border: 1px solid var(--contact-border);
    border-radius: 13px;
    background: #fff;
    box-shadow: 0 12px 38px rgba(23,36,58,.045);
}

#hl-contact-page .contact-info-card h2 {
    margin: 12px 0 11px;
    color: var(--contact-navy);
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 25px;
    line-height: 1.35;
}

#hl-contact-page .info-intro {
    margin-bottom: 28px;
    color: var(--contact-muted);
    font-size: 12px;
    line-height: 1.8;
}

#hl-contact-page .info-item {
    display: flex;
    align-items: flex-start;
    gap: 14px;
    margin-bottom: 24px;
}

#hl-contact-page .info-icon {
    width: 39px;
    height: 39px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border: 1px solid #e9e1f3;
    border-radius: 9px;
    background: #f7f3fb;
    color: var(--contact-purple);
}

#hl-contact-page .info-icon svg {
    width: 18px;
    height: 18px;
}

#hl-contact-page .info-text h3 {
    margin: 1px 0 6px;
    color: var(--contact-navy);
    font-size: 12px;
    font-weight: 700;
}

#hl-contact-page .info-text p,
#hl-contact-page .info-text a {
    color: var(--contact-muted);
    font-size: 11px;
    line-height: 1.7;
    overflow-wrap: anywhere;
}

#hl-contact-page .info-text a:hover {
    color: var(--contact-purple);
}

#hl-contact-page .info-divider {
    height: 1px;
    margin: 5px 0 20px;
    background: var(--contact-border);
}

#hl-contact-page .support-note {
    display: flex;
    align-items: flex-start;
    gap: 11px;
}

#hl-contact-page .support-dot {
    width: 8px;
    height: 8px;
    flex-shrink: 0;
    margin-top: 5px;
    border-radius: 50%;
    background: #55a77b;
    box-shadow: 0 0 0 4px #eaf6ef;
}

#hl-contact-page .support-note strong {
    color: var(--contact-navy);
    font-size: 11px;
}

#hl-contact-page .support-note p {
    margin-top: 5px;
    color: var(--contact-muted);
    font-size: 10px;
    line-height: 1.7;
}

/* CTA */

#hl-contact-page .contact-cta {
    padding: 28px;
    border-radius: 12px;
    background: var(--contact-navy);
    color: #fff;
}

#hl-contact-page .contact-cta > span {
    color: #c9b1e6;
    font-size: 9px;
    font-weight: 700;
    letter-spacing: 1.6px;
}

#hl-contact-page .contact-cta h3 {
    margin: 12px 0 9px;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 23px;
    font-weight: 500;
}

#hl-contact-page .contact-cta p {
    color: #b9c4d2;
    font-size: 11px;
    line-height: 1.8;
}

#hl-contact-page .contact-cta a {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    margin-top: 19px;
    color: #dfc9f8;
    font-size: 11px;
    font-weight: 700;
}

#hl-contact-page .contact-cta a:hover {
    color: #fff;
}

/* MAP */

#hl-contact-page .contact-map-section {
    padding: 65px 24px 85px;
    background: var(--contact-bg);
}

#hl-contact-page .map-heading {
    max-width: 1160px;
    margin: 0 auto 25px;
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 20px;
}

#hl-contact-page .map-heading h2 {
    margin: 9px 0 6px;
    font-size: 31px;
}

#hl-contact-page .map-heading p {
    color: var(--contact-muted);
    font-size: 12px;
}

#hl-contact-page .map-link {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    padding: 12px 16px;
    border: 1px solid var(--contact-border);
    border-radius: 7px;
    background: #fff;
    color: var(--contact-navy);
    font-size: 11px;
    font-weight: 600;
    white-space: nowrap;
    transition: color .2s, border-color .2s;
}

#hl-contact-page .map-link:hover {
    color: var(--contact-purple);
    border-color: #cbb9df;
}

#hl-contact-page .map-wrapper {
    max-width: 1160px;
    height: 360px;
    margin: 0 auto;
    overflow: hidden;
    border: 1px solid var(--contact-border);
    border-radius: 12px;
    background: #e9edf2;
    box-shadow: 0 10px 30px rgba(23,36,58,.05);
}

#hl-contact-page .map-wrapper iframe {
    display: block;
    width: 100%;
    height: 100%;
    border: 0;
}

/* RESPONSIVE */

@media (max-width: 900px) {

    #hl-contact-page .contact-grid {
        grid-template-columns: 1fr;
        max-width: 700px;
    }

    #hl-contact-page .contact-sidebar {
        display: grid;
        grid-template-columns: 1fr 1fr;
        align-items: stretch;
    }

    #hl-contact-page .contact-cta {
        display: flex;
        flex-direction: column;
        justify-content: center;
    }

}

@media (max-width: 600px) {

    #hl-contact-page .contact-hero {
        min-height: 300px;
        padding: 50px 22px;
    }

    #hl-contact-page .contact-hero h1 {
        font-size: 37px;
    }

    #hl-contact-page .contact-hero p {
        font-size: 12px;
    }

    #hl-contact-page .contact-intro {
        padding: 55px 22px 25px;
    }

    #hl-contact-page .intro-heading h2 {
        font-size: 29px;
    }

    #hl-contact-page .contact-section {
        padding: 20px 16px 55px;
    }

    #hl-contact-page .contact-form-card {
        padding: 25px 19px;
    }

    #hl-contact-page .form-heading h2 {
        font-size: 24px;
    }

    #hl-contact-page .form-heading-icon {
        width: 43px;
        height: 43px;
    }

    #hl-contact-page .form-row {
        grid-template-columns: 1fr;
        gap: 0;
    }

    #hl-contact-page .contact-sidebar {
        display: flex;
    }

    #hl-contact-page .contact-info-card {
        padding: 27px 22px;
    }

    #hl-contact-page .contact-map-section {
        padding: 50px 16px 60px;
    }

    #hl-contact-page .map-heading {
        align-items: flex-start;
        flex-direction: column;
    }

    #hl-contact-page .map-heading h2 {
        font-size: 28px;
    }

    #hl-contact-page .map-wrapper {
        height: 280px;
    }

}

@media (max-width: 360px) {

    #hl-contact-page .contact-form-card {
        padding: 22px 15px;
    }

    #hl-contact-page .form-heading {
        gap: 10px;
    }

    #hl-contact-page .form-heading h2 {
        font-size: 21px;
    }

}
</style>


<!-- SWEET ALERT -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<!-- EXISTING CONTACT JAVASCRIPT -->
<script src="assets/js/contact.js"></script>


<?php include 'includes/footer.php'; ?>
