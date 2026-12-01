
<?php include 'includes/header.php'; ?>

<style>
@import url('https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@500;600;700&display=swap');

#hl-privacy {
    --navy: #19172f;
    --purple: #65548f;
    --purple-light: #f0edf7;
    --text: #29283a;
    --muted: #77768a;
    --border: #eae8f0;
    font-family: 'DM Sans', sans-serif;
    color: var(--text);
    background: #f8f8fa;
    padding-bottom: 75px;
}

#hl-privacy * {
    box-sizing: border-box;
}

/* HERO */
#hl-privacy .privacy-hero {
    position: relative;
    overflow: hidden;
    padding: 76px 20px 80px;
    text-align: center;
    color: #fff;
    background:
        linear-gradient(110deg, rgba(22,20,43,.96), rgba(54,44,83,.91)),
        url('/hotel-booking/assets/images/hotel.jpg') center/cover no-repeat;
}

#hl-privacy .privacy-hero::before {
    content: "";
    position: absolute;
    width: 330px;
    height: 330px;
    border: 1px solid rgba(255,255,255,.1);
    border-radius: 50%;
    top: -230px;
    right: 12%;
    box-shadow: 0 0 0 35px rgba(255,255,255,.025),
                0 0 0 70px rgba(255,255,255,.02);
    pointer-events: none;
}

#hl-privacy .hero-content {
    position: relative;
    z-index: 1;
    max-width: 750px;
    margin: 0 auto;
}

#hl-privacy .eyebrow {
    color: #c9bee7;
    text-transform: uppercase;
    font-size: 11px;
    letter-spacing: 3px;
    font-weight: 800;
    margin-bottom: 16px;
}

#hl-privacy .privacy-hero h1 {
    font-family: 'Playfair Display', serif;
    font-size: clamp(35px, 5vw, 51px);
    line-height: 1.15;
    font-weight: 600;
    margin: 0 0 15px;
    color: #fff;
}

#hl-privacy .privacy-hero p {
    color: rgba(255,255,255,.76);
    font-size: 13px;
    line-height: 1.8;
    max-width: 590px;
    margin: 0 auto;
}

/* PAGE CONTAINER */
#hl-privacy .privacy-container {
    max-width: 1120px;
    padding: 0 20px;
    margin: -28px auto 0;
    position: relative;
    z-index: 2;
}

#hl-privacy .privacy-layout {
    display: grid;
    grid-template-columns: 260px minmax(0, 1fr);
    gap: 24px;
    align-items: start;
}

/* SIDEBAR */
#hl-privacy .privacy-sidebar {
    background: #fff;
    border: 1px solid var(--border);
    border-radius: 13px;
    padding: 22px 18px;
    box-shadow: 0 7px 25px rgba(28,24,52,.04);
    position: sticky;
    top: 25px;
}

#hl-privacy .sidebar-title {
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 1.5px;
    color: var(--muted);
    font-weight: 800;
    margin: 0 0 15px;
    padding: 0 8px;
}

#hl-privacy .privacy-nav {
    display: grid;
    gap: 5px;
}

#hl-privacy .privacy-nav a {
    display: block;
    padding: 10px 11px;
    border-radius: 7px;
    text-decoration: none;
    color: #666579;
    font-size: 11px;
    font-weight: 600;
    transition: .2s ease;
}

#hl-privacy .privacy-nav a:hover,
#hl-privacy .privacy-nav a.active {
    background: var(--purple-light);
    color: var(--purple);
}

#hl-privacy .sidebar-divider {
    height: 1px;
    background: var(--border);
    margin: 18px 0;
}

#hl-privacy .privacy-sidebar-note {
    background: #f8f7fb;
    border-radius: 9px;
    padding: 14px;
}

#hl-privacy .privacy-sidebar-note strong {
    display: block;
    color: var(--navy);
    font-size: 11px;
    margin-bottom: 7px;
}

#hl-privacy .privacy-sidebar-note p {
    color: var(--muted);
    font-size: 10px;
    line-height: 1.7;
    margin: 0 0 10px;
}

#hl-privacy .privacy-sidebar-note a {
    color: var(--purple);
    text-decoration: none;
    font-size: 10px;
    font-weight: 800;
}

/* MAIN DOCUMENT */
#hl-privacy .privacy-content {
    min-width: 0;
    background: #fff;
    border: 1px solid var(--border);
    border-radius: 13px;
    padding: 34px 38px;
    box-shadow: 0 7px 25px rgba(28,24,52,.035);
}

#hl-privacy .document-intro {
    padding-bottom: 25px;
    border-bottom: 1px solid var(--border);
    margin-bottom: 25px;
}

#hl-privacy .document-label {
    display: inline-block;
    color: var(--purple);
    background: var(--purple-light);
    padding: 6px 10px;
    border-radius: 5px;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1px;
    text-transform: uppercase;
    margin-bottom: 13px;
}

#hl-privacy .document-intro h2 {
    font-family: 'Playfair Display', serif;
    color: var(--navy);
    font-size: 26px;
    font-weight: 600;
    margin: 0 0 10px;
}

#hl-privacy .document-intro p {
    color: var(--muted);
    font-size: 12px;
    line-height: 1.9;
    margin: 0;
}

/* POLICY SECTIONS */
#hl-privacy .policy-section {
    scroll-margin-top: 30px;
    padding: 0 0 23px;
    margin-bottom: 23px;
    border-bottom: 1px solid #efedf3;
}

#hl-privacy .policy-section:last-child {
    border-bottom: 0;
    padding-bottom: 0;
    margin-bottom: 0;
}

#hl-privacy .section-heading {
    display: flex;
    align-items: flex-start;
    gap: 13px;
    margin-bottom: 12px;
}

#hl-privacy .section-number {
    width: 32px;
    height: 32px;
    flex-shrink: 0;
    display: grid;
    place-items: center;
    background: var(--purple-light);
    color: var(--purple);
    border-radius: 8px;
    font-size: 10px;
    font-weight: 800;
}

#hl-privacy .section-heading h3 {
    color: var(--navy);
    font-size: 15px;
    font-weight: 800;
    margin: 5px 0 0;
}

#hl-privacy .policy-section > p {
    color: #696879;
    font-size: 12px;
    line-height: 1.95;
    margin: 0 0 10px;
}

#hl-privacy .policy-section ul {
    margin: 10px 0 0;
    padding-left: 19px;
}

#hl-privacy .policy-section li {
    color: #696879;
    font-size: 12px;
    line-height: 1.9;
    padding-left: 3px;
    margin-bottom: 5px;
}

#hl-privacy .policy-section li::marker {
    color: var(--purple);
}

/* BOTTOM CONTACT */
#hl-privacy .privacy-bottom {
    max-width: 1120px;
    margin: 25px auto 0;
    padding: 0 20px;
}

#hl-privacy .bottom-card {
    background: linear-gradient(110deg, #1b1932, #393052);
    border-radius: 13px;
    padding: 27px 30px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
}

#hl-privacy .bottom-card h3 {
    color: #fff;
    font-family: 'Playfair Display', serif;
    font-size: 22px;
    font-weight: 600;
    margin: 0 0 7px;
}

#hl-privacy .bottom-card p {
    color: rgba(255,255,255,.72);
    font-size: 11px;
    line-height: 1.7;
    margin: 0;
}

#hl-privacy .bottom-card a {
    flex-shrink: 0;
    background: #fff;
    color: var(--navy);
    text-decoration: none;
    border-radius: 7px;
    padding: 12px 18px;
    font-size: 11px;
    font-weight: 800;
    transition: .2s ease;
}

#hl-privacy .bottom-card a:hover {
    background: #eae5f5;
}

/* RESPONSIVE */
@media(max-width: 850px) {
    #hl-privacy .privacy-layout {
        grid-template-columns: 1fr;
    }

    #hl-privacy .privacy-sidebar {
        position: static;
    }

    #hl-privacy .privacy-nav {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    #hl-privacy .privacy-sidebar-note {
        margin-top: 15px;
    }
}

@media(max-width: 600px) {
    #hl-privacy .privacy-hero {
        padding: 62px 18px 65px;
    }

    #hl-privacy .privacy-hero h1 {
        font-size: 35px;
    }

    #hl-privacy .privacy-hero p {
        font-size: 12px;
    }

    #hl-privacy .privacy-container,
    #hl-privacy .privacy-bottom {
        padding-left: 13px;
        padding-right: 13px;
    }

    #hl-privacy .privacy-content {
        padding: 23px 18px;
    }

    #hl-privacy .document-intro h2 {
        font-size: 23px;
    }

    #hl-privacy .privacy-nav {
        grid-template-columns: 1fr;
    }

    #hl-privacy .bottom-card {
        align-items: flex-start;
        flex-direction: column;
        padding: 23px 19px;
    }

    #hl-privacy .bottom-card a {
        width: 100%;
        text-align: center;
    }
}
</style>

<div id="hl-privacy">

    <!-- HERO -->
    <section class="privacy-hero">
        <div class="hero-content">
            <div class="eyebrow">HotelLux · Your Trust Matters</div>
            <h1>Privacy Policy</h1>
            <p>
                Your privacy is important to us. Learn how information is
                collected, used and handled when you interact with HotelLux.
            </p>
        </div>
    </section>

    <main class="privacy-container">

        <div class="privacy-layout">

            <!-- SIDEBAR NAVIGATION -->
            <aside class="privacy-sidebar">

                <h3 class="sidebar-title">On This Page</h3>

                <nav class="privacy-nav">
                    <a href="#information" class="active">Information Collection</a>
                    <a href="#usage">How We Use Information</a>
                    <a href="#sharing">Information Sharing</a>
                    <a href="#payments">Payments</a>
                    <a href="#security">Data Security</a>
                    <a href="#retention">Data Retention</a>
                    <a href="#rights">Your Privacy Choices</a>
                    <a href="#cookies">Cookies & Technologies</a>
                    <a href="#changes">Policy Updates</a>
                    <a href="#contact">Contact Information</a>
                </nav>

                <div class="sidebar-divider"></div>

                <div class="privacy-sidebar-note">
                    <strong>Have a privacy question?</strong>
                    <p>Contact our team if you need clarification about this policy or your information.</p>
                    <a href="/hotel-booking/contact.php">Contact HotelLux →</a>
                </div>

            </aside>

            <!-- POLICY DOCUMENT -->
            <article class="privacy-content">

                <div class="document-intro">
                    <span class="document-label">Privacy & Data Protection</span>
                    <h2>Your Information, Handled Responsibly</h2>
                    <p>
                        This Privacy Policy explains how HotelLux handles
                        personal information in connection with its website,
                        account features and hotel reservation services.
                        Please read it carefully before using our services.
                    </p>
                </div>

                <section class="policy-section" id="information">
                    <div class="section-heading">
                        <span class="section-number">01</span>
                        <h3>Information We Collect</h3>
                    </div>

                    <p>
                        When you use HotelLux, we may collect information that
                        you provide directly or that is generated through your
                        use of the website.
                    </p>

                    <ul>
                        <li>Account information, such as your name and email address.</li>
                        <li>Reservation information, including room selection, booking dates and booking details.</li>
                        <li>Payment-related transaction information associated with your reservation.</li>
                        <li>Information you voluntarily provide when contacting our support team.</li>
                    </ul>
                </section>

                <section class="policy-section" id="usage">
                    <div class="section-heading">
                        <span class="section-number">02</span>
                        <h3>How We Use Your Information</h3>
                    </div>

                    <p>
                        Information collected through HotelLux may be used
                        for purposes related to providing and maintaining
                        the services you request.
                    </p>

                    <ul>
                        <li>Creating and managing your account.</li>
                        <li>Processing and managing hotel reservations.</li>
                        <li>Maintaining booking and transaction records.</li>
                        <li>Responding to enquiries and support requests.</li>
                        <li>Improving website functionality, reliability and user experience.</li>
                        <li>Protecting the website against misuse and unauthorized activity.</li>
                    </ul>
                </section>

                <section class="policy-section" id="sharing">
                    <div class="section-heading">
                        <span class="section-number">03</span>
                        <h3>Information Sharing</h3>
                    </div>

                    <p>
                        We do not sell your personal information. Information
                        may be shared when necessary to operate the services
                        you use, fulfil a booking, process a transaction,
                        comply with applicable law or protect legitimate
                        business and user interests.
                    </p>

                    <p>
                        Where third-party services are used, their handling
                        of information may also be governed by their own
                        privacy policies and terms.
                    </p>
                </section>

                <section class="policy-section" id="payments">
                    <div class="section-heading">
                        <span class="section-number">04</span>
                        <h3>Payments & Transactions</h3>
                    </div>

                    <p>
                        HotelLux may use third-party payment services to
                        process eligible transactions. Payment information
                        is handled according to the payment provider's
                        processes and applicable security requirements.
                    </p>

                    <p>
                        Transaction details relevant to reservations may
                        be maintained to support booking records, payment
                        verification, invoices and related customer support.
                    </p>
                </section>

                <section class="policy-section" id="security">
                    <div class="section-heading">
                        <span class="section-number">05</span>
                        <h3>Data Security</h3>
                    </div>

                    <p>
                        We take reasonable measures intended to protect
                        information handled through HotelLux against
                        unauthorized access, alteration, disclosure
                        or destruction.
                    </p>

                    <p>
                        However, no website, electronic transmission or
                        storage method can be guaranteed to be completely
                        secure. Users should also protect their account
                        credentials and avoid sharing passwords.
                    </p>
                </section>

                <section class="policy-section" id="retention">
                    <div class="section-heading">
                        <span class="section-number">06</span>
                        <h3>Data Retention</h3>
                    </div>

                    <p>
                        Information may be retained for as long as reasonably
                        necessary to provide services, maintain reservation
                        and transaction records, resolve disputes, enforce
                        applicable terms or meet legal and regulatory
                        requirements.
                    </p>
                </section>

                <section class="policy-section" id="rights">
                    <div class="section-heading">
                        <span class="section-number">07</span>
                        <h3>Your Privacy Choices</h3>
                    </div>

                    <p>
                        Depending on applicable law, you may have rights
                        relating to your personal information, including
                        requesting access, correction or deletion.
                    </p>

                    <p>
                        You can update certain account details through
                        your HotelLux profile. For other privacy-related
                        requests, please contact our team. Some information
                        may need to be retained where required by law or
                        for legitimate record-keeping purposes.
                    </p>
                </section>

                <section class="policy-section" id="cookies">
                    <div class="section-heading">
                        <span class="section-number">08</span>
                        <h3>Cookies & Similar Technologies</h3>
                    </div>

                    <p>
                        The website may use cookies or similar technologies
                        to support essential website functions, maintain
                        sessions, improve usability and understand website
                        performance.
                    </p>

                    <p>
                        You can manage cookies through your browser settings.
                        Disabling certain cookies may affect some website
                        functionality.
                    </p>
                </section>

                <section class="policy-section" id="changes">
                    <div class="section-heading">
                        <span class="section-number">09</span>
                        <h3>Changes to This Privacy Policy</h3>
                    </div>

                    <p>
                        This policy may be updated from time to time to
                        reflect changes in website features, business
                        practices or applicable requirements. Updated
                        content will be published on this page.
                    </p>
                </section>

                <section class="policy-section" id="contact">
                    <div class="section-heading">
                        <span class="section-number">10</span>
                        <h3>Contact Information</h3>
                    </div>

                    <p>
                        If you have questions, concerns or requests relating
                        to this Privacy Policy or your personal information,
                        please contact HotelLux through the contact page.
                    </p>

                    <p>
                        <strong>Email:</strong>
                        <a href="mailto:support@hotellux.com"
                           style="color:#65548f;text-decoration:none;font-weight:700;">
                            support@hotellux.com
                        </a>
                    </p>
                </section>

            </article>

        </div>

    </main>

    <!-- CONTACT CTA -->
    <section class="privacy-bottom">
        <div class="bottom-card">
            <div>
                <h3>Your Privacy Deserves Attention</h3>
                <p>For questions about your information or this policy, our team is available through the contact page.</p>
            </div>

            <a href="/hotel-booking/contact.php">Contact Us →</a>
        </div>
    </section>

</div>

<script>
(function () {
    const navLinks = document.querySelectorAll('#hl-privacy .privacy-nav a');
    const sections = document.querySelectorAll('#hl-privacy .policy-section');

    navLinks.forEach(function (link) {
        link.addEventListener('click', function () {
            navLinks.forEach(function (item) {
                item.classList.remove('active');
            });

            this.classList.add('active');
        });
    });

    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    const currentId = entry.target.id;

                    navLinks.forEach(function (link) {
                        link.classList.toggle(
                            'active',
                            link.getAttribute('href') === '#' + currentId
                        );
                    });
                }
            });
        }, {
            rootMargin: '-15% 0px -70% 0px'
        });

        sections.forEach(function (section) {
            observer.observe(section);
        });
    }
})();
</script>

<?php include 'includes/footer.php'; ?>
