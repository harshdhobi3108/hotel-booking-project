<?php

declare(strict_types=1);

/**
 * =========================================================
 * HOTEL LUX — ADMIN FOOTER
 * =========================================================
 *
 * Includes:
 * - Admin footer
 * - AI Concierge integration
 * - Staff authentication check
 * - AI Assist RBAC permission check
 *
 */

$currentYear = date('Y');

/**
 * =========================================================
 * AI CONCIERGE ACCESS
 * =========================================================
 */

$showStaffAIConcierge = false;

if (
    session_status() === PHP_SESSION_ACTIVE &&
    !empty($_SESSION['admin_id']) &&
    !empty($_SESSION['admin_role']) &&
    function_exists('hotelLuxCanAccess')
) {
    try {
        $showStaffAIConcierge = hotelLuxCanAccess('ai_assist') === true;
    } catch (Throwable $exception) {
        error_log(
            '[HotelLux Admin Footer] AI permission check failed: ' .
            $exception->getMessage()
        );

        $showStaffAIConcierge = false;
    }
}

?>

</div><!-- END CONTENT -->

<footer class="hotelux-footer">

    <div class="hotelux-footer-left">

        <span>&copy; <?= htmlspecialchars((string) $currentYear, ENT_QUOTES, 'UTF-8') ?></span>

        <span class="footer-brand">
            Hotel<span>Lux</span>
        </span>

        <span>All rights reserved.</span>

    </div>

    <div class="hotelux-footer-right">

        <span class="footer-status">
            <i class="fa-solid fa-circle-check"></i>
            Admin Panel
        </span>

        <span class="footer-version">HotelLux Management</span>

    </div>

</footer>

</main><!-- END MAIN -->


<?php

/**
 * =========================================================
 * STAFF AI CONCIERGE
 * =========================================================
 *
 * Reuses the existing shared AI widget.
 *
 * Widget automatically detects:
 * - Staff session
 * - Staff ID
 * - Staff role
 *
 * The API independently verifies authentication
 * and permissions.
 *
 */

if ($showStaffAIConcierge) {

    $aiWidgetPath = dirname(__DIR__, 2) . '/includes/ai-widget.php';

    if (is_file($aiWidgetPath)) {
        require_once $aiWidgetPath;
    } else {
        error_log(
            '[HotelLux Admin Footer] AI widget file not found.'
        );
    }
}

?>

<style>

/* ================= ADMIN FOOTER ================= */

.hotelux-footer {
    width: 100%;
    min-height: 65px;
    padding: 16px 28px;
    background: #fff;
    border-top: 1px solid #e9eaf0;

    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    flex-wrap: wrap;

    font-family: 'DM Sans', 'Segoe UI', sans-serif;
}

.hotelux-footer-left {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 7px;
    color: #9299a9;
    font-size: 11px;
}

.footer-brand {
    color: #20243a;
    font-weight: 800;
}

.footer-brand span {
    color: #7565e8;
}

.hotelux-footer-right {
    display: flex;
    align-items: center;
    gap: 15px;
}

.footer-status {
    display: flex;
    align-items: center;
    gap: 6px;
    color: #16845d;
    font-size: 10px;
    font-weight: 700;
}

.footer-status i {
    font-size: 9px;
}

.footer-version {
    color: #9a9eae;
    font-size: 10px;
    padding-left: 14px;
    border-left: 1px solid #e9eaf0;
}

/* ================= MOBILE ================= */

@media (max-width: 600px) {

    .hotelux-footer {
        padding: 17px 12px;
        flex-direction: column;
        justify-content: center;
        text-align: center;
        gap: 10px;
    }

    .hotelux-footer-left,
    .hotelux-footer-right {
        justify-content: center;
    }

    .footer-version {
        padding-left: 10px;
    }

}

</style>

</body>
</html>
