
<?php include 'includes/header.php'; ?>

<style>
@import url('https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap');

#hl-terms {
    --navy: #17243a;
    --purple: #7054a3;
    --muted: #687386;
    --border: #e8eaf0;
    font-family: 'DM Sans', sans-serif;
    color: #263247;
    background: #f7f8fb;
    padding-bottom: 90px;
}

#hl-terms * {
    box-sizing: border-box;
}

#hl-terms .terms-hero {
    min-height: 300px;
    display: flex;
    align-items: center;
    position: relative;
    overflow: hidden;
    background:
        linear-gradient(90deg, rgba(13, 24, 42, .91), rgba(25, 32, 51, .62)),
        url('/hotel-booking/assets/images/hotel.jpg') center/cover no-repeat;
}

#hl-terms .hero-inner {
    width: min(1160px, calc(100% - 40px));
    margin: auto;
    padding: 65px 0;
    position: relative;
    z-index: 1;
}

#hl-terms .eyebrow {
    display: inline-block;
    color: #d4c3f1;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 2.5px;
    text-transform: uppercase;
    margin-bottom: 15px;
}

#hl-terms .terms-hero h1 {
    font-family: 'Playfair Display', serif;
    color: #fff;
    font-size: clamp(36px, 5vw, 54px);
    line-height: 1.15;
    margin: 0 0 15px;
    font-weight: 600;
}

#hl-terms .terms-hero p {
    color: rgba(255,255,255,.78);
    max-width: 560px;
    font-size: 15px;
    line-height: 1.8;
    margin: 0;
}

#hl-terms .terms-layout {
    width: min(1160px, calc(100% - 40px));
    margin: 55px auto 0;
    display: grid;
    grid-template-columns: 265px minmax(0, 1fr);
    gap: 28px;
    align-items: start;
}

#hl-terms .terms-sidebar {
    position: sticky;
    top: 105px;
    background: #fff;
    border: 1px solid var(--border);
    border-radius: 13px;
    padding: 25px 18px;
}

#hl-terms .sidebar-heading {
    color: var(--navy);
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 1.2px;
    text-transform: uppercase;
    padding: 0 10px 15px;
    border-bottom: 1px solid var(--border);
    margin-bottom: 12px;
}

#hl-terms .terms-nav {
    display: flex;
    flex-direction: column;
    gap: 4px;
}

#hl-terms .terms-nav a {
    display: block;
    padding: 11px 10px;
    color: #687386;
    font-size: 13px;
    font-weight: 500;
    text-decoration: none;
    border-radius: 7px;
    transition: .2s ease;
}

#hl-terms .terms-nav a:hover,
#hl-terms .terms-nav a.active {
    color: var(--purple);
    background: #f3effa;
}

#hl-terms .terms-nav a.active {
    font-weight: 700;
}

#hl-terms .terms-document {
    background: #fff;
    border: 1px solid var(--border);
    border-radius: 15px;
    padding: 42px 46px;
    box-shadow: 0 8px 30px rgba(24, 36, 58, .035);
}

#hl-terms .document-intro {
    padding-bottom: 27px;
    border-bottom: 1px solid var(--border);
    margin-bottom: 8px;
}

#hl-terms .document-intro h2 {
    font-family: 'Playfair Display', serif;
    color: var(--navy);
    font-size: 27px;
    margin: 0 0 12px;
}

#hl-terms .document-intro p {
    color: var(--muted);
    font-size: 14px;
    line-height: 1.9;
    margin: 0;
}

#hl-terms .terms-section {
    padding: 27px 0;
    border-bottom: 1px solid var(--border);
    scroll-margin-top: 110px;
}

#hl-terms .terms-section:last-child {
    border-bottom: none;
    padding-bottom: 5px;
}

#hl-terms .section-heading {
    display: flex;
    align-items: center;
    gap: 13px;
    margin-bottom: 12px;
}

#hl-terms .section-number {
    width: 34px;
    height: 34px;
    flex: 0 0 34px;
    display: flex;
    justify-content: center;
    align-items: center;
    border-radius: 9px;
    background: #f1edf8;
    color: var(--purple);
    font-size: 12px;
    font-weight: 700;
}

#hl-terms .terms-section h3 {
    color: var(--navy);
    font-size: 17px;
    font-weight: 700;
    margin: 0;
}

#hl-terms .terms-section p {
    color: #687386;
    font-size: 13.5px;
    line-height: 1.9;
    margin: 0 0 10px 47px;
}

#hl-terms .terms-section p:last-child {
    margin-bottom: 0;
}

#hl-terms .terms-section ul {
    margin: 10px 0 0 47px;
    padding-left: 18px;
    color: #687386;
    font-size: 13.5px;
    line-height: 1.9;
}

#hl-terms .terms-section li {
    padding-left: 4px;
    margin-bottom: 5px;
}

#hl-terms .terms-contact {
    margin-top: 30px;
    background: #f7f5fb;
    border: 1px solid #e9e2f3;
    border-radius: 12px;
    padding: 25px;
}

#hl-terms .terms-contact h3 {
    color: var(--navy);
    font-size: 17px;
    margin: 0 0 8px;
}

#hl-terms .terms-contact p {
    color: var(--muted);
    font-size: 13px;
    line-height: 1.8;
    margin: 0 0 14px;
}

#hl-terms .terms-contact a {
    color: var(--purple);
    font-weight: 700;
    font-size: 13px;
    text-decoration: none;
}

#hl-terms .terms-contact a:hover {
    text-decoration: underline;
}

@media(max-width: 850px) {
    #hl-terms .terms-layout {
        grid-template-columns: 1fr;
        margin-top: 30px;
    }

    #hl-terms .terms-sidebar {
        position: static;
    }

    #hl-terms .terms-nav {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    #hl-terms .terms-document {
        padding: 32px 28px;
    }
}

@media(max-width: 560px) {
    #hl-terms {
        padding-bottom: 55px;
    }

    #hl-terms .terms-hero {
        min-height: 250px;
    }

    #hl-terms .hero-inner {
        padding: 48px 0;
    }

    #hl-terms .terms-layout {
        width: calc(100% - 28px);
        gap: 16px;
    }

    #hl-terms .terms-sidebar {
        padding: 19px 13px;
    }

    #hl-terms .terms-nav {
        grid-template-columns: 1fr;
    }

    #hl-terms .terms-document {
        padding: 25px 19px;
    }

    #hl-terms .document-intro h2 {
        font-size: 23px;
    }

    #hl-terms .terms-section {
        padding: 23px 0;
    }

    #hl-terms .terms-section h3 {
        font-size: 15px;
    }

    #hl-terms .terms-section p,
    #hl-terms .terms-section ul {
        margin-left: 0;
        font-size: 13px;
    }

    #hl-terms .terms-contact {
        padding: 20px;
    }
}
</style>

<div id="hl-terms">

    <section class="terms-hero">
        <div class="hero-inner">
            <span class="eyebrow">HOTELLUX · LEGAL INFORMATION</span>
            <h1>Terms & Conditions</h1>
            <p>
                Please review the terms that govern your use of HotelLux
                and the services available through our website.
            </p>
        </div>
    </section>

    <div class="terms-layout">

        <aside class="terms-sidebar">
            <div class="sidebar-heading">On this page</div>

            <nav class="terms-nav">
                <a href="#acceptance" class="active">Acceptance of Terms</a>
                <a href="#booking">Booking Terms</a>
                <a href="#payment">Payments & Pricing</a>
                <a href="#cancellation">Cancellation Policy</a>
                <a href="#responsibilities">User Responsibilities</a>
                <a href="#availability">Room Availability</a>
                <a href="#third-party">Third-Party Services</a>
                <a href="#liability">Limitation of Liability</a>
                <a href="#changes">Changes to Terms</a>
                <a href="#contact">Contact Information</a>
            </nav>
        </aside>

        <main class="terms-document">

            <div class="document-intro">
                <h2>Welcome to HotelLux</h2>
                <p>
                    These Terms & Conditions explain the general rules for
                    accessing and using the HotelLux website and its booking
                    services. By using this website, you agree to follow
                    these terms. Please read them carefully before making
                    a reservation.
                </p>
            </div>

            <section class="terms-section" id="acceptance">
                <div class="section-heading">
                    <span class="section-number">01</span>
                    <h3>Acceptance of Terms</h3>
                </div>
                <p>
                    By accessing or using the HotelLux website, you acknowledge
                    that you have read and understood these Terms & Conditions.
                    If you do not agree with these terms, please discontinue
                    using the website and its services.
                </p>
            </section>

            <section class="terms-section" id="booking">
                <div class="section-heading">
                    <span class="section-number">02</span>
                    <h3>Booking Terms</h3>
                </div>
                <p>
                    All room reservations are subject to availability and
                    successful completion of the booking process. Customers
                    must provide accurate information when making a reservation.
                </p>
                <p>
                    A booking should be treated as confirmed only when the
                    confirmation is displayed or communicated through the
                    HotelLux booking system.
                </p>
            </section>

            <section class="terms-section" id="payment">
                <div class="section-heading">
                    <span class="section-number">03</span>
                    <h3>Payments & Pricing</h3>
                </div>
                <p>
                    Room prices and booking amounts are displayed on the
                    website during the reservation process. The amount payable
                    is the amount shown in the booking details before payment
                    is completed.
                </p>
                <p>
                    Online payments may be processed through third-party
                    payment providers. Payment processing is subject to the
                    provider's applicable terms and conditions.
                </p>
            </section>

            <section class="terms-section" id="cancellation">
                <div class="section-heading">
                    <span class="section-number">04</span>
                    <h3>Cancellation Policy</h3>
                </div>
                <p>
                    Cancellation eligibility and applicable conditions depend
                    on the booking details and the cancellation rules displayed
                    during the reservation process.
                </p>
                <p>
                    Customers should review the cancellation conditions before
                    cancelling a reservation. A cancellation request does not
                    automatically mean that a payment refund has been processed.
                </p>
            </section>

            <section class="terms-section" id="responsibilities">
                <div class="section-heading">
                    <span class="section-number">05</span>
                    <h3>User Responsibilities</h3>
                </div>
                <p>When using HotelLux, users agree to:</p>
                <ul>
                    <li>Provide accurate and complete booking information.</li>
                    <li>Keep their account login credentials confidential.</li>
                    <li>Use the website only for lawful purposes.</li>
                    <li>Not attempt to disrupt, misuse, or gain unauthorized access to the website.</li>
                    <li>Review their booking details before submitting a reservation.</li>
                </ul>
            </section>

            <section class="terms-section" id="availability">
                <div class="section-heading">
                    <span class="section-number">06</span>
                    <h3>Room Availability</h3>
                </div>
                <p>
                    Room availability may change as reservations are made,
                    modified, or cancelled. Displayed availability is subject
                    to the booking information recorded by the system.
                </p>
                <p>
                    HotelLux reserves the right to correct inaccurate room
                    information or availability details where necessary.
                </p>
            </section>

            <section class="terms-section" id="third-party">
                <div class="section-heading">
                    <span class="section-number">07</span>
                    <h3>Third-Party Services</h3>
                </div>
                <p>
                    The website may rely on external services for features
                    such as payment processing, Google sign-in, maps, or
                    other integrations. These services may be governed by
                    their own terms and privacy policies.
                </p>
                <p>
                    HotelLux does not control the independent policies or
                    availability of third-party services.
                </p>
            </section>

            <section class="terms-section" id="liability">
                <div class="section-heading">
                    <span class="section-number">08</span>
                    <h3>Limitation of Liability</h3>
                </div>
                <p>
                    To the extent permitted by applicable law, HotelLux shall
                    not be responsible for losses arising from events beyond
                    its reasonable control, interruptions to third-party
                    services, or misuse of the website by users.
                </p>
                <p>
                    Nothing in these terms excludes liability where such
                    exclusion is not permitted by applicable law.
                </p>
            </section>

            <section class="terms-section" id="changes">
                <div class="section-heading">
                    <span class="section-number">09</span>
                    <h3>Changes to These Terms</h3>
                </div>
                <p>
                    HotelLux may update these Terms & Conditions when required
                    to reflect changes to the website, services, or applicable
                    requirements. Updated terms will be published on this page.
                </p>
                <p>
                    Continued use of the website after an update means that
                    you acknowledge the revised terms.
                </p>
            </section>

            <section class="terms-section" id="contact">
                <div class="section-heading">
                    <span class="section-number">10</span>
                    <h3>Contact Information</h3>
                </div>
                <p>
                    If you have questions about these Terms & Conditions,
                    please contact the HotelLux support team.
                </p>
            </section>

            <div class="terms-contact">
                <h3>Need assistance?</h3>
                <p>
                    Our support team can help with questions about website
                    usage, reservations, and these terms.
                </p>
                <a href="mailto:support@hotellux.com">
                    support@hotellux.com →
                </a>
            </div>

        </main>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const links = document.querySelectorAll('#hl-terms .terms-nav a');
    const sections = document.querySelectorAll('#hl-terms .terms-section');

    function setActive(id) {
        links.forEach(function (link) {
            link.classList.toggle(
                'active',
                link.getAttribute('href') === '#' + id
            );
        });
    }

    links.forEach(function (link) {
        link.addEventListener('click', function () {
            const id = this.getAttribute('href').substring(1);
            setActive(id);
        });
    });

    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    setActive(entry.target.id);
                }
            });
        }, {
            rootMargin: '-15% 0px -70% 0px'
        });

        sections.forEach(function (section) {
            observer.observe(section);
        });
    }
});
</script>

<?php include 'includes/footer.php'; ?>
