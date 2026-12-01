
<?php include 'includes/header.php'; ?>

<style>
@import url('https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@500;600;700&display=swap');

#hl-faq {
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

#hl-faq * {
    box-sizing: border-box;
}

/* HERO */
#hl-faq .faq-hero {
    position: relative;
    overflow: hidden;
    padding: 85px 20px 80px;
    text-align: center;
    color: #fff;
    background:
        linear-gradient(110deg, rgba(22,20,43,.96), rgba(54,44,83,.91)),
        url('/hotel-booking/assets/images/hotel.jpg') center/cover no-repeat;
}

#hl-faq .faq-hero::before {
    content: "";
    position: absolute;
    width: 340px;
    height: 340px;
    border: 1px solid rgba(255,255,255,.1);
    border-radius: 50%;
    top: -230px;
    right: 12%;
    box-shadow: 0 0 0 35px rgba(255,255,255,.025),
                0 0 0 70px rgba(255,255,255,.02);
}

#hl-faq .hero-content {
    position: relative;
    z-index: 1;
    max-width: 720px;
    margin: 0 auto;
}

#hl-faq .eyebrow {
    color: #c9bee7;
    text-transform: uppercase;
    font-size: 11px;
    letter-spacing: 3px;
    font-weight: 800;
    margin-bottom: 17px;
}

#hl-faq .faq-hero h1 {
    font-family: 'Playfair Display', serif;
    font-size: clamp(34px, 5vw, 52px);
    line-height: 1.15;
    font-weight: 600;
    margin: 0 0 17px;
    color: #fff;
}

#hl-faq .faq-hero p {
    color: rgba(255,255,255,.76);
    font-size: 14px;
    line-height: 1.8;
    max-width: 570px;
    margin: 0 auto;
}

/* MAIN */
#hl-faq .faq-container {
    max-width: 1120px;
    margin: -30px auto 0;
    padding: 0 20px;
    position: relative;
    z-index: 2;
}

#hl-faq .faq-layout {
    display: grid;
    grid-template-columns: 290px minmax(0, 1fr);
    gap: 25px;
    align-items: start;
}

/* SIDE CARD */
#hl-faq .faq-sidebar {
    background: #fff;
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 26px 23px;
    box-shadow: 0 8px 30px rgba(28,24,52,.045);
}

#hl-faq .sidebar-icon {
    width: 48px;
    height: 48px;
    display: grid;
    place-items: center;
    background: var(--purple-light);
    color: var(--purple);
    border-radius: 12px;
    font-size: 21px;
    margin-bottom: 19px;
}

#hl-faq .faq-sidebar h3 {
    font-family: 'Playfair Display', serif;
    color: var(--navy);
    font-size: 21px;
    margin: 0 0 10px;
}

#hl-faq .faq-sidebar p {
    font-size: 12px;
    color: var(--muted);
    line-height: 1.8;
    margin: 0 0 20px;
}

#hl-faq .support-link {
    display: flex;
    align-items: center;
    justify-content: center;
    text-decoration: none;
    background: var(--navy);
    color: #fff;
    padding: 12px 15px;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 700;
    transition: .2s ease;
}

#hl-faq .support-link:hover {
    background: var(--purple);
}

/* FAQ CONTENT */
#hl-faq .faq-main {
    min-width: 0;
}

#hl-faq .faq-section-heading {
    margin: 0 0 17px;
}

#hl-faq .faq-section-heading h2 {
    font-family: 'Playfair Display', serif;
    color: var(--navy);
    font-size: 26px;
    font-weight: 600;
    margin: 0 0 7px;
}

#hl-faq .faq-section-heading p {
    color: var(--muted);
    font-size: 12px;
    margin: 0;
}

/* SEARCH */
#hl-faq .faq-search {
    position: relative;
    margin-bottom: 19px;
}

#hl-faq .faq-search input {
    width: 100%;
    height: 49px;
    border: 1px solid var(--border);
    border-radius: 9px;
    padding: 0 15px 0 43px;
    background: #fff;
    outline: none;
    color: var(--text);
    font-family: inherit;
    font-size: 12px;
    transition: .2s ease;
}

#hl-faq .faq-search input:focus {
    border-color: #988bb8;
    box-shadow: 0 0 0 3px rgba(101,84,143,.09);
}

#hl-faq .search-icon {
    position: absolute;
    left: 15px;
    top: 50%;
    transform: translateY(-50%);
    color: var(--muted);
    font-size: 16px;
}

/* ACCORDION */
#hl-faq .faq-item {
    background: #fff;
    border: 1px solid var(--border);
    border-radius: 10px;
    margin-bottom: 11px;
    overflow: hidden;
    transition: border-color .2s ease, box-shadow .2s ease;
}

#hl-faq .faq-item:hover {
    border-color: #d7d0e5;
}

#hl-faq .faq-item.active {
    border-color: #c9bfdf;
    box-shadow: 0 5px 20px rgba(37,29,66,.045);
}

#hl-faq .faq-question {
    width: 100%;
    min-height: 65px;
    padding: 17px 19px;
    border: 0;
    background: transparent;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    cursor: pointer;
    text-align: left;
    color: var(--navy);
    font-family: inherit;
    font-size: 13px;
    font-weight: 700;
}

#hl-faq .faq-question:focus-visible {
    outline: 2px solid var(--purple);
    outline-offset: -3px;
}

#hl-faq .question-left {
    display: flex;
    align-items: center;
    gap: 13px;
}

#hl-faq .question-number {
    width: 29px;
    height: 29px;
    border-radius: 8px;
    display: grid;
    place-items: center;
    background: #f3f1f8;
    color: var(--purple);
    font-size: 10px;
    font-weight: 800;
    flex-shrink: 0;
}

#hl-faq .faq-toggle {
    width: 27px;
    height: 27px;
    border-radius: 50%;
    border: 1px solid var(--border);
    display: grid;
    place-items: center;
    color: var(--purple);
    font-size: 17px;
    flex-shrink: 0;
    transition: .25s ease;
}

#hl-faq .faq-item.active .faq-toggle {
    background: var(--purple);
    color: #fff;
    border-color: var(--purple);
    transform: rotate(45deg);
}

#hl-faq .faq-answer {
    display: grid;
    grid-template-rows: 0fr;
    transition: grid-template-rows .3s ease;
}

#hl-faq .faq-answer-inner {
    overflow: hidden;
    min-height: 0;
}

#hl-faq .faq-item.active .faq-answer {
    grid-template-rows: 1fr;
}

#hl-faq .faq-answer p {
    padding: 0 20px 19px 61px;
    margin: 0;
    color: var(--muted);
    font-size: 12px;
    line-height: 1.85;
}

/* NO RESULTS */
#hl-faq .no-results {
    display: none;
    padding: 30px 20px;
    text-align: center;
    background: #fff;
    border: 1px solid var(--border);
    border-radius: 10px;
    color: var(--muted);
    font-size: 13px;
}

/* BOTTOM SUPPORT */
#hl-faq .faq-bottom {
    max-width: 1120px;
    margin: 35px auto 0;
    padding: 0 20px;
}

#hl-faq .bottom-card {
    padding: 25px 30px;
    border: 1px solid var(--border);
    border-radius: 13px;
    background: #fff;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
}

#hl-faq .bottom-card h3 {
    color: var(--navy);
    font-family: 'Playfair Display', serif;
    font-size: 22px;
    margin: 0 0 6px;
}

#hl-faq .bottom-card p {
    color: var(--muted);
    font-size: 12px;
    margin: 0;
}

#hl-faq .bottom-card a {
    flex-shrink: 0;
    text-decoration: none;
    color: #fff;
    background: var(--purple);
    padding: 12px 19px;
    border-radius: 8px;
    font-size: 11px;
    font-weight: 700;
    transition: .2s ease;
}

#hl-faq .bottom-card a:hover {
    background: var(--navy);
}

/* RESPONSIVE */
@media(max-width: 850px) {
    #hl-faq .faq-layout {
        grid-template-columns: 1fr;
    }

    #hl-faq .faq-sidebar {
        display: flex;
        align-items: center;
        gap: 17px;
    }

    #hl-faq .sidebar-icon {
        margin: 0;
        flex-shrink: 0;
    }

    #hl-faq .faq-sidebar h3 {
        font-size: 18px;
    }

    #hl-faq .faq-sidebar p {
        margin: 0;
    }

    #hl-faq .support-link {
        margin-left: auto;
        flex-shrink: 0;
    }
}

@media(max-width: 600px) {
    #hl-faq .faq-hero {
        padding: 65px 18px 65px;
    }

    #hl-faq .faq-hero h1 {
        font-size: 35px;
    }

    #hl-faq .faq-hero p {
        font-size: 12px;
    }

    #hl-faq .faq-container {
        padding: 0 13px;
    }

    #hl-faq .faq-sidebar {
        align-items: flex-start;
        flex-wrap: wrap;
        padding: 20px;
    }

    #hl-faq .faq-sidebar > div:nth-child(2) {
        flex: 1;
        min-width: 180px;
    }

    #hl-faq .support-link {
        width: 100%;
        margin: 0;
    }

    #hl-faq .faq-question {
        padding: 14px;
        font-size: 12px;
    }

    #hl-faq .question-left {
        gap: 9px;
    }

    #hl-faq .faq-answer p {
        padding: 0 15px 16px 52px;
        font-size: 11px;
    }

    #hl-faq .bottom-card {
        padding: 22px 18px;
        align-items: flex-start;
        flex-direction: column;
    }

    #hl-faq .bottom-card a {
        width: 100%;
        text-align: center;
    }
}

@media(prefers-reduced-motion: reduce) {
    #hl-faq *,
    #hl-faq *::before,
    #hl-faq *::after {
        transition-duration: .01ms !important;
        animation-duration: .01ms !important;
    }
}
</style>

<div id="hl-faq">

    <!-- HERO -->
    <section class="faq-hero">
        <div class="hero-content">
            <div class="eyebrow">HotelLux Guest Assistance</div>
            <h1>Frequently Asked Questions</h1>
            <p>
                Everything you need to know about reservations, payments,
                cancellations and your stay with HotelLux.
            </p>
        </div>
    </section>

    <main class="faq-container">

        <div class="faq-layout">

            <!-- SUPPORT SIDEBAR -->
            <aside class="faq-sidebar">

                <div class="sidebar-icon">?</div>

                <div>
                    <h3>Need Assistance?</h3>
                    <p>
                        Couldn't find the answer you were looking for?
                        Our team is here to help with your questions.
                    </p>
                </div>

                <a href="/hotel-booking/contact.php" class="support-link">
                    Contact Support →
                </a>

            </aside>

            <!-- FAQ CONTENT -->
            <section class="faq-main">

                <div class="faq-section-heading">
                    <h2>How can we help?</h2>
                    <p>Browse our frequently asked questions below.</p>
                </div>

                <div class="faq-search">
                    <span class="search-icon">⌕</span>
                    <input
                        type="search"
                        id="faqSearch"
                        placeholder="Search your question..."
                        aria-label="Search frequently asked questions"
                    >
                </div>

                <div id="faqList">

                    <article class="faq-item">
                        <button class="faq-question" type="button" aria-expanded="false">
                            <span class="question-left">
                                <span class="question-number">01</span>
                                How can I book a room at HotelLux?
                            </span>
                            <span class="faq-toggle">+</span>
                        </button>
                        <div class="faq-answer">
                            <div class="faq-answer-inner">
                                <p>
                                    Browse the available rooms on our Rooms page, select your preferred room
                                    and booking dates, then follow the booking process. Sign in to your account
                                    if required and complete the confirmation steps shown on the website.
                                </p>
                            </div>
                        </div>
                    </article>

                    <article class="faq-item">
                        <button class="faq-question" type="button" aria-expanded="false">
                            <span class="question-left">
                                <span class="question-number">02</span>
                                Do I need an account to make a reservation?
                            </span>
                            <span class="faq-toggle">+</span>
                        </button>
                        <div class="faq-answer">
                            <div class="faq-answer-inner">
                                <p>
                                    You need to sign in to your HotelLux account to access the booking
                                    features. You can log in using the available sign-in options on our website.
                                </p>
                            </div>
                        </div>
                    </article>

                    <article class="faq-item">
                        <button class="faq-question" type="button" aria-expanded="false">
                            <span class="question-left">
                                <span class="question-number">03</span>
                                How can I view my reservation details?
                            </span>
                            <span class="faq-toggle">+</span>
                        </button>
                        <div class="faq-answer">
                            <div class="faq-answer-inner">
                                <p>
                                    Sign in to your account and visit the Profile or My Bookings section.
                                    You can view your reservation details and access the available booking
                                    management options there.
                                </p>
                            </div>
                        </div>
                    </article>

                    <article class="faq-item">
                        <button class="faq-question" type="button" aria-expanded="false">
                            <span class="question-left">
                                <span class="question-number">04</span>
                                Can I cancel my reservation?
                            </span>
                            <span class="faq-toggle">+</span>
                        </button>
                        <div class="faq-answer">
                            <div class="faq-answer-inner">
                                <p>
                                    Yes. If your reservation is eligible for cancellation, open your booking
                                    details or Profile page and use the Cancel option. Review the cancellation
                                    terms before confirming your request.
                                </p>
                            </div>
                        </div>
                    </article>

                    <article class="faq-item">
                        <button class="faq-question" type="button" aria-expanded="false">
                            <span class="question-left">
                                <span class="question-number">05</span>
                                Is a refund available after cancellation?
                            </span>
                            <span class="faq-toggle">+</span>
                        </button>
                        <div class="faq-answer">
                            <div class="faq-answer-inner">
                                <p>
                                    Refund eligibility and the amount depend on the applicable cancellation
                                    policy and the time remaining before check-in. Review the cancellation
                                    information displayed for your reservation before proceeding.
                                </p>
                            </div>
                        </div>
                    </article>

                    <article class="faq-item">
                        <button class="faq-question" type="button" aria-expanded="false">
                            <span class="question-left">
                                <span class="question-number">06</span>
                                How can I download my booking invoice?
                            </span>
                            <span class="faq-toggle">+</span>
                        </button>
                        <div class="faq-answer">
                            <div class="faq-answer-inner">
                                <p>
                                    Visit your Profile or My Bookings section, locate the relevant reservation
                                    and select the Invoice option. Your invoice will open in a separate page
                                    where you can view or print it.
                                </p>
                            </div>
                        </div>
                    </article>

                    <article class="faq-item">
                        <button class="faq-question" type="button" aria-expanded="false">
                            <span class="question-left">
                                <span class="question-number">07</span>
                                Which payment methods are available?
                            </span>
                            <span class="faq-toggle">+</span>
                        </button>
                        <div class="faq-answer">
                            <div class="faq-answer-inner">
                                <p>
                                    Available payment methods are displayed during the booking process.
                                    Select one of the payment options presented at checkout to continue.
                                </p>
                            </div>
                        </div>
                    </article>

                    <article class="faq-item">
                        <button class="faq-question" type="button" aria-expanded="false">
                            <span class="question-left">
                                <span class="question-number">08</span>
                                How can I update my profile information?
                            </span>
                            <span class="faq-toggle">+</span>
                        </button>
                        <div class="faq-answer">
                            <div class="faq-answer-inner">
                                <p>
                                    Sign in to your HotelLux account and open your Profile page.
                                    Select Edit Profile to update the personal information and profile
                                    photo supported by your account.
                                </p>
                            </div>
                        </div>
                    </article>

                </div>

                <div class="no-results" id="faqNoResults">
                    No matching questions found. Try another search term.
                </div>

            </section>

        </div>

    </main>

    <!-- BOTTOM SUPPORT -->
    <section class="faq-bottom">
        <div class="bottom-card">
            <div>
                <h3>Still have questions?</h3>
                <p>Get in touch with our team for further assistance.</p>
            </div>

            <a href="/hotel-booking/contact.php">Talk to Our Team →</a>
        </div>
    </section>

</div>

<script>
(function () {
    const faqItems = document.querySelectorAll('#hl-faq .faq-item');
    const searchInput = document.getElementById('faqSearch');
    const noResults = document.getElementById('faqNoResults');

    // Accessible accordion: only one answer open at a time.
    faqItems.forEach(function (item) {
        const button = item.querySelector('.faq-question');

        button.addEventListener('click', function () {
            const isCurrentlyOpen = item.classList.contains('active');

            faqItems.forEach(function (otherItem) {
                otherItem.classList.remove('active');
                otherItem.querySelector('.faq-question').setAttribute('aria-expanded', 'false');
            });

            if (!isCurrentlyOpen) {
                item.classList.add('active');
                button.setAttribute('aria-expanded', 'true');
            }
        });
    });

    // FAQ search
    searchInput.addEventListener('input', function () {
        const searchTerm = this.value.trim().toLowerCase();
        let visibleCount = 0;

        faqItems.forEach(function (item) {
            const text = item.textContent.toLowerCase();
            const matches = text.includes(searchTerm);

            item.style.display = matches ? '' : 'none';

            if (!matches) {
                item.classList.remove('active');
                item.querySelector('.faq-question').setAttribute('aria-expanded', 'false');
            } else {
                visibleCount++;
            }
        });

        noResults.style.display = visibleCount === 0 ? 'block' : 'none';
    });
})();
</script>

<?php include 'includes/footer.php'; ?>
