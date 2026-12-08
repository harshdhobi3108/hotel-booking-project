<?php
/**
 * HotelLux — Premium Compact Customer Footer
 *
 * Optional variable:
 * $customerFooterText
 */

$customerFooterText = $customerFooterText ?? 'Thank you for dining with us.';

$escapeFooter = static function ($value): string {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
};
?>

<style>
.hl-customer-footer,
.hl-customer-footer * {
    box-sizing: border-box;
}

.hl-customer-footer {
    --footer-plum: #211629;
    --footer-plum-light: #30213b;
    --footer-gold: #c6a36e;
    --footer-cream: #f7f0e5;

    position: relative;
    overflow: hidden;
    isolation: isolate;

    padding: 0 20px calc(88px + env(safe-area-inset-bottom));

    background: var(--footer-plum);
    color: var(--footer-cream);

    font-family: inherit;
}

/* =========================================
   SUBTLE DECORATIVE BACKGROUND
========================================= */

.hl-customer-footer::before {
    content: "";

    position: absolute;
    z-index: -1;

    width: 280px;
    height: 280px;

    top: -205px;
    left: 50%;

    transform: translateX(-50%);

    border: 1px solid rgba(198, 163, 110, .11);
    border-radius: 50%;

    box-shadow:
        0 0 0 20px rgba(198, 163, 110, .025),
        0 0 0 40px rgba(198, 163, 110, .018);
}

.hl-customer-footer::after {
    content: "";

    position: absolute;
    z-index: -1;

    right: -130px;
    bottom: -150px;

    width: 240px;
    height: 240px;

    border: 1px solid rgba(198, 163, 110, .06);
    border-radius: 50%;

    pointer-events: none;
}

/* =========================================
   TOP GOLD LINE
========================================= */

.hl-footer-top-line {
    width: 100%;
    height: 2px;

    background: linear-gradient(
        90deg,
        transparent,
        rgba(198, 163, 110, .65),
        #e2c99e,
        rgba(198, 163, 110, .65),
        transparent
    );
}

/* =========================================
   FOOTER INNER
========================================= */

.hl-footer-inner {
    position: relative;

    width: min(100%, 650px);

    margin: 0 auto;
    padding-top: 27px;

    text-align: center;
}

/* =========================================
   BRAND EMBLEM
========================================= */

.hl-footer-emblem {
    display: flex;
    align-items: center;
    justify-content: center;

    width: 43px;
    height: 43px;

    margin: 0 auto 9px;

    border: 1px solid rgba(198, 163, 110, .65);
    border-radius: 13px;

    background: linear-gradient(
        145deg,
        rgba(255,255,255,.07),
        rgba(255,255,255,.015)
    );

    box-shadow:
        0 5px 17px rgba(0,0,0,.15),
        inset 0 0 12px rgba(198,163,110,.04);

    color: var(--footer-gold);

    font-family: Georgia, "Times New Roman", serif;
    font-size: 27px;
    font-weight: 400;
    line-height: 1;
}

/* =========================================
   BRAND NAME
========================================= */

.hl-footer-brand {
    margin: 0;

    color: #fffaf2;

    font-family: Georgia, "Times New Roman", serif;
    font-size: 23px;
    font-weight: 500;

    letter-spacing: .045em;
    line-height: 1.2;
}

.hl-footer-subtitle {
    margin: 5px 0 0;

    color: var(--footer-gold);

    font-size: 8px;
    font-weight: 600;

    letter-spacing: .21em;
    text-transform: uppercase;
}

/* =========================================
   SMALL DECORATIVE SEPARATOR
========================================= */

.hl-footer-ornament {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 9px;

    margin: 15px auto 12px;
}

.hl-footer-ornament span:not(.hl-footer-diamond) {
    width: 27px;
    height: 1px;

    background: linear-gradient(
        90deg,
        transparent,
        rgba(198, 163, 110, .7)
    );
}

.hl-footer-ornament span:last-child {
    transform: rotate(180deg);
}

.hl-footer-diamond {
    width: 6px;
    height: 6px;

    transform: rotate(45deg);

    border: 1px solid var(--footer-gold);
    background: rgba(198, 163, 110, .18);
}

/* =========================================
   FOOTER MESSAGE
========================================= */

.hl-footer-message {
    max-width: 400px;

    margin: 0 auto;

    color: rgba(255, 250, 242, .76);

    font-family: Georgia, "Times New Roman", serif;
    font-size: 14px;
    font-style: italic;
    font-weight: 400;

    line-height: 1.6;
}

/* =========================================
   BRAND PROMISE
========================================= */

.hl-footer-promise {
    display: flex;
    justify-content: center;
    flex-wrap: wrap;
    gap: 8px;

    margin: 15px 0 0;
}

.hl-footer-promise span {
    display: inline-flex;
    align-items: center;
    gap: 7px;

    padding: 6px 10px;

    border: 1px solid rgba(198, 163, 110, .16);
    border-radius: 30px;

    background: rgba(255,255,255,.025);
    color: rgba(255,250,242,.67);

    font-size: 9px;
    font-weight: 500;
    letter-spacing: .02em;
}

.hl-footer-promise span::before {
    content: "";

    width: 5px;
    height: 5px;
    flex: 0 0 5px;

    border-radius: 50%;
    background: var(--footer-gold);
}

/* =========================================
   COPYRIGHT
========================================= */

.hl-footer-bottom {
    margin-top: 20px;
    padding-top: 12px;

    border-top: 1px solid rgba(255,255,255,.085);
}

.hl-footer-copyright {
    margin: 0;

    color: rgba(255,255,255,.43);

    font-size: 9px;
    font-weight: 400;

    letter-spacing: .045em;
    line-height: 1.7;
}

.hl-footer-copyright strong {
    color: rgba(198, 163, 110, .9);
    font-weight: 600;
}

.hl-footer-made {
    margin: 3px 0 0;

    color: rgba(255,255,255,.29);

    font-size: 8px;
    letter-spacing: .075em;
    text-transform: uppercase;
}

/* =========================================
   TABLET
========================================= */

@media (max-width: 768px) {

    .hl-customer-footer {
        padding-bottom: calc(82px + env(safe-area-inset-bottom));
    }

    .hl-footer-inner {
        padding-top: 23px;
    }

}

/* =========================================
   MOBILE - COMPACT FOOTER
========================================= */

@media (max-width: 480px) {

    .hl-customer-footer {
        padding-right: 15px;
        padding-left: 15px;

        padding-bottom: calc(78px + env(safe-area-inset-bottom));
    }

    .hl-footer-inner {
        width: 100%;
        padding-top: 19px;
    }

    .hl-footer-emblem {
        width: 35px;
        height: 35px;

        margin-bottom: 7px;

        border-radius: 10px;

        font-size: 22px;
    }

    .hl-footer-brand {
        font-size: 20px;
        letter-spacing: .04em;
    }

    .hl-footer-subtitle {
        margin-top: 3px;

        font-size: 7px;
        letter-spacing: .18em;
    }

    .hl-footer-ornament {
        gap: 7px;
        margin: 11px auto 9px;
    }

    .hl-footer-ornament span:not(.hl-footer-diamond) {
        width: 21px;
    }

    .hl-footer-diamond {
        width: 5px;
        height: 5px;
    }

    .hl-footer-message {
        max-width: 300px;

        font-size: 12px;
        line-height: 1.55;
    }

    /*
     * Promise badges hidden on mobile
     * to reduce unnecessary footer height.
     */

    .hl-footer-promise {
        display: none;
    }

    .hl-footer-bottom {
        margin-top: 13px;
        padding-top: 9px;
    }

    .hl-footer-copyright {
        font-size: 8px;
        letter-spacing: .025em;
    }

    .hl-footer-made {
        margin-top: 2px;
        font-size: 7px;
        letter-spacing: .055em;
    }

}

/* =========================================
   EXTRA SMALL MOBILE
========================================= */

@media (max-width: 360px) {

    .hl-customer-footer {
        padding-right: 12px;
        padding-left: 12px;
    }

    .hl-footer-inner {
        padding-top: 16px;
    }

    .hl-footer-emblem {
        width: 32px;
        height: 32px;
        font-size: 20px;
    }

    .hl-footer-brand {
        font-size: 19px;
    }

    .hl-footer-message {
        font-size: 11px;
    }

    .hl-footer-bottom {
        margin-top: 11px;
        padding-top: 8px;
    }

}

/* =========================================
   HOVER EFFECTS
========================================= */

@media (hover: hover) and (prefers-reduced-motion: no-preference) {

    .hl-footer-emblem {
        transition:
            transform .3s ease,
            border-color .3s ease;
    }

    .hl-footer-emblem:hover {
        transform: translateY(-2px);
        border-color: var(--footer-gold);
    }

}

/* =========================================
   ACCESSIBILITY
========================================= */

@media (prefers-reduced-motion: reduce) {

    .hl-customer-footer *,
    .hl-customer-footer *::before,
    .hl-customer-footer *::after {
        transition-duration: .01ms !important;
        animation-duration: .01ms !important;
    }

}
</style>

<footer class="hl-customer-footer">

    <div class="hl-footer-top-line"></div>

    <div class="hl-footer-inner">

        <!-- BRAND EMBLEM -->

        <div class="hl-footer-emblem" aria-hidden="true">
            H
        </div>

        <!-- BRAND NAME -->

        <h2 class="hl-footer-brand">
            HotelLux
        </h2>

        <p class="hl-footer-subtitle">
            Restaurant &amp; Dining
        </p>

        <!-- SEPARATOR -->

        <div class="hl-footer-ornament" aria-hidden="true">
            <span></span>
            <span class="hl-footer-diamond"></span>
            <span></span>
        </div>

        <!-- FOOTER MESSAGE -->

        <p class="hl-footer-message">
            <?= $escapeFooter($customerFooterText) ?>
        </p>

        <!-- BRAND PROMISE -->

        <div class="hl-footer-promise">

            <span>
                Thoughtful Hospitality
            </span>

            <span>
                Memorable Dining
            </span>

        </div>

        <!-- COPYRIGHT -->

        <div class="hl-footer-bottom">

            <p class="hl-footer-copyright">
                &copy; <?= date('Y') ?>
                <strong>HotelLux</strong>.
                All rights reserved.
            </p>

            <p class="hl-footer-made">
                An experience worth remembering
            </p>

        </div>

    </div>

</footer>
