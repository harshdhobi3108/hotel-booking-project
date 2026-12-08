<?php
/**
 * HotelLux — Shared Premium Customer Header
 *
 * Optional variable:
 * $tableNumber
 */

$tableNumber = $tableNumber ?? '';

$escapeHeader = static function ($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
?>

<style>
.hl-customer-header,
.hl-customer-header * {
    box-sizing: border-box;
}

.hl-customer-header {
    --hl-gold: #d8b77c;
    --hl-gold-light: #f1dfbd;

    position: sticky;
    top: 0;
    z-index: 1000;
    isolation: isolate;
    color: #fffaf2;
    background:
        radial-gradient(ellipse at 90% 0%, rgba(216, 183, 124, .12), transparent 42%),
        linear-gradient(120deg, #21152b 0%, #30203b 55%, #382544 100%);
    border-bottom: 1px solid rgba(216, 183, 124, .38);
    box-shadow: 0 8px 24px rgba(31, 19, 39, .13);
}

.hl-customer-header__inner {
    width: min(100% - 40px, 1160px);
    margin: 0 auto;
    padding: 16px 0;
}

.hl-customer-header__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
}

.hl-customer-header__brand {
    display: inline-flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
}

.hl-customer-header__brand-mark {
    display: grid;
    place-items: center;
    flex: 0 0 42px;
    width: 42px;
    height: 42px;
    border: 1px solid rgba(216, 183, 124, .68);
    border-radius: 13px;
    color: var(--hl-gold-light);
    background: linear-gradient(
        145deg,
        rgba(255, 255, 255, .09),
        rgba(255, 255, 255, .025)
    );
    font-family: Georgia, "Times New Roman", serif;
    font-size: 24px;
    font-weight: 500;
    line-height: 1;
}

.hl-customer-header__brand-copy {
    min-width: 0;
}

.hl-customer-header__brand-name {
    margin: 0;
    color: #fffaf2;
    font-family: Georgia, "Times New Roman", serif;
    font-size: 20px;
    font-weight: 600;
    letter-spacing: .015em;
    line-height: 1.2;
}

.hl-customer-header__brand-caption {
    display: block;
    margin-top: 4px;
    color: rgba(241, 223, 189, .7);
    font-size: 9px;
    font-weight: 700;
    letter-spacing: .18em;
    line-height: 1.3;
    text-transform: uppercase;
}

.hl-customer-header__table {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    flex: 0 0 auto;
    padding: 9px 12px;
    border: 1px solid rgba(216, 183, 124, .35);
    border-radius: 12px;
    color: var(--hl-gold-light);
    background: rgba(255, 255, 255, .055);
}

.hl-customer-header__table-icon {
    display: grid;
    place-items: center;
    width: 27px;
    height: 27px;
    border-radius: 8px;
    color: var(--hl-gold-light);
    background: rgba(216, 183, 124, .12);
}

.hl-customer-header__table-label {
    display: block;
    margin-bottom: 3px;
    color: rgba(241, 223, 189, .62);
    font-size: 9px;
    font-weight: 700;
    letter-spacing: .1em;
    line-height: 1;
    text-transform: uppercase;
}

.hl-customer-header__table-number {
    display: block;
    color: #fffaf2;
    font-size: 12px;
    font-weight: 600;
    line-height: 1.2;
    white-space: nowrap;
}

@media (max-width: 600px) {
    .hl-customer-header__inner {
        width: calc(100% - 32px);
        padding: 13px 0;
    }

    .hl-customer-header__brand {
        gap: 10px;
    }

    .hl-customer-header__brand-mark {
        flex-basis: 38px;
        width: 38px;
        height: 38px;
        border-radius: 11px;
        font-size: 22px;
    }

    .hl-customer-header__brand-name {
        font-size: 18px;
    }

    .hl-customer-header__table {
        gap: 7px;
        padding: 7px 9px;
        border-radius: 10px;
    }

    .hl-customer-header__table-icon {
        width: 23px;
        height: 23px;
        border-radius: 7px;
    }

    .hl-customer-header__table-label {
        font-size: 8px;
    }

    .hl-customer-header__table-number {
        font-size: 11px;
    }
}

@media (max-width: 360px) {
    .hl-customer-header__inner {
        width: calc(100% - 24px);
    }

    .hl-customer-header__brand-caption {
        letter-spacing: .12em;
    }

    .hl-customer-header__table {
        padding: 6px 7px;
    }
}
</style>

<header class="hl-customer-header">
    <div class="hl-customer-header__inner">
        <div class="hl-customer-header__top">

            <div class="hl-customer-header__brand">
                <div class="hl-customer-header__brand-mark" aria-hidden="true">H</div>

                <div class="hl-customer-header__brand-copy">
                    <p class="hl-customer-header__brand-name">HotelLux</p>
                    <span class="hl-customer-header__brand-caption">
                        Hospitality · Dining
                    </span>
                </div>
            </div>

            <?php if ($tableNumber !== ''): ?>
                <div class="hl-customer-header__table">
                    <span class="hl-customer-header__table-icon" aria-hidden="true">
                        <svg
                            viewBox="0 0 24 24"
                            width="17"
                            height="17"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.7"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <path d="M3 10h18M5 10v10M19 10v10M8 10V4h8v6M8 15h8"/>
                        </svg>
                    </span>

                    <span>
                        <span class="hl-customer-header__table-label">Your table</span>
                        <span class="hl-customer-header__table-number">
                            <?= $escapeHeader($tableNumber) ?>
                        </span>
                    </span>
                </div>
            <?php endif; ?>

        </div>
    </div>
</header>