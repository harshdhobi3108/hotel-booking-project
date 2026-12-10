<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HOTEL LUX - CUSTOMER FEEDBACK COMPONENT
|--------------------------------------------------------------------------
| Include after $order, $orderId, $tableToken, $sessionTableId,
| and $currentStatus are available in track-order.php.
|--------------------------------------------------------------------------
*/

if (!isset($conn, $orderId, $tableToken, $sessionTableId, $currentStatus)) {
    return;
}

$feedbackEligible = in_array(
    strtolower((string)$currentStatus),
    ['served', 'completed'],
    true
);

$feedbackMessage = '';
$feedbackMessageType = 'error';

if (empty($_SESSION['restaurant_feedback_csrf'])) {
    $_SESSION['restaurant_feedback_csrf'] = bin2hex(random_bytes(32));
}

$feedbackCsrf = $_SESSION['restaurant_feedback_csrf'];

/*
|--------------------------------------------------------------------------
| Verify the order again using the existing QR session.
|--------------------------------------------------------------------------
*/
$verifiedFeedbackOrder = null;

if ($feedbackEligible && function_exists('getCustomerOrder')) {
    $verifiedFeedbackOrder = getCustomerOrder(
        $conn,
        (int)$orderId,
        (string)$tableToken,
        (int)$sessionTableId
    );
}

/*
|--------------------------------------------------------------------------
| Submit customer feedback.
|--------------------------------------------------------------------------
*/
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['submit_restaurant_feedback'])
) {
    if (!$feedbackEligible || !$verifiedFeedbackOrder) {
        $feedbackMessage = 'This order is not eligible for feedback.';
    } else {
        $submittedToken = (string)($_POST['feedback_csrf'] ?? '');

        if (!hash_equals($feedbackCsrf, $submittedToken)) {
            $feedbackMessage = 'Security validation failed. Refresh and try again.';
        } else {
            $overall = filter_var(
                $_POST['overall_rating'] ?? null,
                FILTER_VALIDATE_INT
            );

            $food = ($_POST['food_rating'] ?? '') === ''
                ? null
                : filter_var($_POST['food_rating'], FILTER_VALIDATE_INT);

            $service = ($_POST['service_rating'] ?? '') === ''
                ? null
                : filter_var($_POST['service_rating'], FILTER_VALIDATE_INT);

            $ambience = ($_POST['ambience_rating'] ?? '') === ''
                ? null
                : filter_var($_POST['ambience_rating'], FILTER_VALIDATE_INT);

            $review = trim((string)($_POST['review_message'] ?? ''));

            $validOptionalRating = static function ($rating): bool {
                return $rating === null ||
                    ($rating !== false && $rating >= 1 && $rating <= 5);
            };

            if ($overall === false || $overall < 1 || $overall > 5) {
                $feedbackMessage = 'Please select an overall rating.';
            } elseif (
                !$validOptionalRating($food) ||
                !$validOptionalRating($service) ||
                !$validOptionalRating($ambience)
            ) {
                $feedbackMessage = 'Please select valid ratings.';
            } elseif (mb_strlen($review) > 2000) {
                $feedbackMessage = 'Review must be under 2000 characters.';
            } else {
                $check = $conn->prepare(
                    "SELECT id
                     FROM restaurant_feedback
                     WHERE restaurant_order_id = ?
                     LIMIT 1"
                );

                $verifiedOrderId = (int)$orderId;
                $check->bind_param('i', $verifiedOrderId);
                $check->execute();

                $existing = $check->get_result()->fetch_assoc();
                $check->close();

                if ($existing) {
                    $feedbackMessage = 'Feedback has already been submitted for this order.';
                } else {
                    $insert = $conn->prepare(
                        "INSERT INTO restaurant_feedback
                        (
                            restaurant_order_id,
                            overall_rating,
                            food_rating,
                            service_rating,
                            ambience_rating,
                            review_message,
                            status
                        )
                        VALUES (?, ?, ?, ?, ?, ?, 'pending')"
                    );

                    $insert->bind_param(
                        'iiiiis',
                        $verifiedOrderId,
                        $overall,
                        $food,
                        $service,
                        $ambience,
                        $review
                    );

                    try {
                        if ($insert->execute()) {
                            $feedbackMessageType = 'success';
                            $feedbackMessage = 'Thank you! Your feedback has been submitted for review.';
                        } else {
                            $feedbackMessage = 'Unable to submit feedback. Please try again.';
                        }
                    } catch (mysqli_sql_exception $exception) {
                        if ((int)$exception->getCode() === 1062) {
                            $feedbackMessage = 'Feedback has already been submitted for this order.';
                        } else {
                            error_log(
                                'HotelLux feedback insert error: ' .
                                $exception->getMessage()
                            );

                            $feedbackMessage = 'Something went wrong. Please try again.';
                        }
                    }

                    $insert->close();
                }
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| Fetch feedback belonging to this verified order only.
|--------------------------------------------------------------------------
*/
$customerFeedback = null;

if ($verifiedFeedbackOrder) {
    $feedbackQuery = $conn->prepare(
        "SELECT
            overall_rating,
            food_rating,
            service_rating,
            ambience_rating,
            review_message,
            status,
            admin_reply,
            replied_at
         FROM restaurant_feedback
         WHERE restaurant_order_id = ?
         LIMIT 1"
    );

    $verifiedOrderId = (int)$orderId;
    $feedbackQuery->bind_param('i', $verifiedOrderId);
    $feedbackQuery->execute();

    $customerFeedback = $feedbackQuery->get_result()->fetch_assoc();
    $feedbackQuery->close();
}

$feedbackEscape = static function ($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};

$feedbackStatus = strtolower(
    (string)($customerFeedback['status'] ?? '')
);
?>

<style>
/* =========================================================
   HOTEL LUX - PREMIUM CUSTOMER FEEDBACK
========================================================= */

.hl-feedback,
.hl-feedback * {
    box-sizing: border-box;
}

.hl-feedback {
    --hl-primary: #6957c8;
    --hl-primary-dark: #51409f;
    --hl-primary-soft: #f2efff;
    --hl-ink: #29243b;
    --hl-muted: #777386;
    --hl-border: #e9e6f0;
    --hl-surface: #ffffff;

    position: relative;
    width: 100%;
    margin: 30px 0;
    padding: 0;
    overflow: visible;
    color: var(--hl-ink);
    background: var(--hl-surface);
    border: 1px solid var(--hl-border);
    border-radius: 20px;
    box-shadow: 0 12px 36px rgba(39, 29, 72, 0.065);
    font-family: inherit;
}

.hl-feedback-header {
    display: flex;
    align-items: flex-start;
    gap: 15px;
    padding: 25px 27px 22px;
    border-bottom: 1px solid #f0edf5;
}

.hl-feedback-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 48px;
    width: 48px;
    height: 48px;
    color: var(--hl-primary);
    background: var(--hl-primary-soft);
    border-radius: 15px;
}

.hl-feedback-icon svg {
    width: 23px;
    height: 23px;
}

.hl-feedback-heading {
    min-width: 0;
    flex: 1;
}

.hl-feedback-heading h3 {
    margin: 0 0 6px;
    color: var(--hl-ink);
    font-family: Georgia, "Times New Roman", serif;
    font-size: 23px;
    font-weight: 700;
    line-height: 1.3;
    letter-spacing: -0.35px;
}

.hl-feedback-subtitle {
    margin: 0;
    color: var(--hl-muted);
    font-size: 13px;
    line-height: 1.65;
}

.hl-feedback-body {
    padding: 25px 27px 27px;
}

.hl-feedback-alert {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    margin-bottom: 20px;
    padding: 13px 15px;
    border: 1px solid transparent;
    border-radius: 12px;
    font-size: 13px;
    line-height: 1.6;
}

.hl-feedback-alert.success {
    color: #176b45;
    background: #effaf4;
    border-color: #d5efdf;
}

.hl-feedback-alert.error {
    color: #a33333;
    background: #fff3f3;
    border-color: #f4dddd;
}

.hl-feedback-alert svg {
    flex: 0 0 17px;
    width: 17px;
    height: 17px;
    margin-top: 1px;
}

/* Form layout */

.hl-feedback-form {
    width: 100%;
}

.hl-feedback-form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 19px 20px;
}

.hl-feedback-field {
    position: relative;
    min-width: 0;
}

.hl-feedback-field.full {
    grid-column: 1 / -1;
}

.hl-feedback-label {
    display: block;
    margin: 0 0 9px;
    color: #393348;
    font-size: 13px;
    font-weight: 700;
    line-height: 1.4;
}

.hl-feedback-required {
    color: #c14d62;
}

.hl-feedback-field-hint {
    display: block;
    margin-top: 6px;
    color: #918b9e;
    font-size: 11px;
}

/* Custom dropdown trigger */

.hl-feedback-select-wrap {
    position: relative;
    width: 100%;
}

.hl-feedback-native-select {
    position: absolute !important;
    width: 1px !important;
    height: 1px !important;
    padding: 0 !important;
    margin: -1px !important;
    overflow: hidden !important;
    clip: rect(0, 0, 0, 0) !important;
    white-space: nowrap !important;
    border: 0 !important;
    opacity: 0 !important;
    pointer-events: none !important;
}

.hl-feedback-select-trigger {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    width: 100%;
    min-height: 49px;
    padding: 0 14px;
    color: #4a4559;
    background: #fff;
    border: 1px solid #e5e1ed;
    border-radius: 11px;
    outline: none;
    font-family: inherit;
    font-size: 13px;
    font-weight: 500;
    text-align: left;
    cursor: pointer;
    transition: border-color .18s ease, box-shadow .18s ease, background .18s ease;
}

.hl-feedback-select-trigger:hover {
    border-color: #c9c0e6;
    background: #fdfcff;
}

.hl-feedback-select-trigger:focus-visible,
.hl-feedback-select-trigger.is-open {
    border-color: var(--hl-primary);
    box-shadow: 0 0 0 3px rgba(105, 87, 200, .11);
}

.hl-feedback-select-trigger.is-invalid {
    border-color: #d65b68;
    box-shadow: 0 0 0 3px rgba(214, 91, 104, .08);
}

.hl-feedback-select-value {
    min-width: 0;
    overflow: hidden;
    color: #393348;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.hl-feedback-select-value.is-placeholder {
    color: #9a95a6;
    font-weight: 400;
}

.hl-feedback-select-chevron {
    display: flex;
    flex: 0 0 17px;
    align-items: center;
    justify-content: center;
    width: 17px;
    height: 17px;
    color: #777087;
    transition: transform .18s ease;
}

.hl-feedback-select-chevron svg {
    width: 16px;
    height: 16px;
}

.hl-feedback-select-trigger.is-open .hl-feedback-select-chevron {
    transform: rotate(180deg);
}

/* Dropdown menu is appended to document.body */

.hl-feedback-dropdown-menu {
    position: fixed;
    z-index: 999999;
    display: none;
    min-width: 120px;
    max-width: calc(100vw - 16px);
    padding: 6px;
    overflow-x: hidden;
    overflow-y: auto;
    overscroll-behavior: contain;
    background: #fff;
    border: 1px solid #e8e3f0;
    border-radius: 13px;
    box-shadow: 0 14px 38px rgba(32, 24, 55, .16);
    scrollbar-width: thin;
    scrollbar-color: #d5cfea transparent;
    -webkit-overflow-scrolling: touch;
}

.hl-feedback-dropdown-menu.is-visible {
    display: block;
    animation: hlFeedbackDropdownIn .14s ease-out;
}

@keyframes hlFeedbackDropdownIn {
    from {
        opacity: 0;
        transform: translateY(4px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.hl-feedback-dropdown-option {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    width: 100%;
    min-height: 41px;
    padding: 9px 11px;
    color: #4c465b;
    background: transparent;
    border: 0;
    border-radius: 8px;
    font-family: inherit;
    font-size: 13px;
    font-weight: 500;
    text-align: left;
    cursor: pointer;
    transition: background .15s ease, color .15s ease;
}

.hl-feedback-dropdown-option:hover,
.hl-feedback-dropdown-option:focus-visible {
    color: var(--hl-primary-dark);
    background: #f5f2ff;
    outline: none;
}

.hl-feedback-dropdown-option.is-selected {
    color: var(--hl-primary-dark);
    background: #f1edff;
    font-weight: 700;
}

.hl-feedback-dropdown-check {
    display: none;
    flex: 0 0 15px;
    width: 15px;
    height: 15px;
    color: var(--hl-primary);
}

.hl-feedback-dropdown-option.is-selected .hl-feedback-dropdown-check {
    display: block;
}

.hl-feedback-dropdown-check svg {
    width: 15px;
    height: 15px;
}

/* Review textarea */

.hl-feedback-textarea {
    display: block;
    width: 100%;
    min-height: 125px;
    padding: 14px 15px;
    color: #393348;
    background: #fff;
    border: 1px solid #e5e1ed;
    border-radius: 11px;
    outline: none;
    font-family: inherit;
    font-size: 13px;
    line-height: 1.7;
    resize: vertical;
    transition: border-color .18s ease, box-shadow .18s ease;
}

.hl-feedback-textarea::placeholder {
    color: #a09baa;
}

.hl-feedback-textarea:focus {
    border-color: var(--hl-primary);
    box-shadow: 0 0 0 3px rgba(105, 87, 200, .10);
}

.hl-feedback-character-count {
    display: flex;
    justify-content: flex-end;
    margin-top: 6px;
    color: #9892a3;
    font-size: 11px;
}

/* Submit button */

.hl-feedback-actions {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    margin-top: 23px;
    padding-top: 20px;
    border-top: 1px solid #f0edf5;
}

.hl-feedback-privacy {
    display: flex;
    align-items: center;
    gap: 7px;
    color: #898395;
    font-size: 11px;
    line-height: 1.5;
}

.hl-feedback-privacy svg {
    flex: 0 0 15px;
    width: 15px;
    height: 15px;
    color: #8272bd;
}

.hl-feedback-submit {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    min-height: 47px;
    padding: 0 22px;
    color: #fff;
    background: linear-gradient(135deg, #7562d2, #5946ad);
    border: 0;
    border-radius: 11px;
    box-shadow: 0 5px 13px rgba(91, 70, 173, .19);
    font-family: inherit;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
    transition: transform .18s ease, box-shadow .18s ease, background .18s ease;
}

.hl-feedback-submit:hover {
    background: linear-gradient(135deg, #6653c1, #493791);
    box-shadow: 0 7px 17px rgba(91, 70, 173, .25);
    transform: translateY(-1px);
}

.hl-feedback-submit:active {
    transform: translateY(0);
}

.hl-feedback-submit svg {
    width: 16px;
    height: 16px;
}

/* Submitted feedback */

.hl-feedback-submitted {
    padding: 20px;
    background: #fbfaff;
    border: 1px solid #eeeaf7;
    border-radius: 14px;
}

.hl-feedback-submitted-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 18px;
}

.hl-feedback-status {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 7px 11px;
    color: #6552b2;
    background: #f0edff;
    border: 1px solid #e4defd;
    border-radius: 30px;
    font-size: 11px;
    font-weight: 700;
    text-transform: capitalize;
}

.hl-feedback-status.pending {
    color: #916b23;
    background: #fff8e9;
    border-color: #f4e7c5;
}

.hl-feedback-status.published {
    color: #19734d;
    background: #edf9f2;
    border-color: #d8efdf;
}

.hl-feedback-status.hidden {
    color: #777184;
    background: #f1eff4;
    border-color: #e5e1e9;
}

.hl-feedback-status-dot {
    width: 6px;
    height: 6px;
    background: currentColor;
    border-radius: 50%;
}

.hl-feedback-submitted-rating {
    display: flex;
    align-items: center;
    gap: 12px;
}

.hl-feedback-submitted-rating strong {
    color: #302a42;
    font-size: 14px;
}

.hl-feedback-stars {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    color: #d49b38;
    font-size: 16px;
    letter-spacing: 1px;
}

.hl-feedback-review-text {
    margin: 0;
    color: #625c70;
    font-size: 13px;
    line-height: 1.8;
    overflow-wrap: anywhere;
}

.hl-feedback-pending-note {
    display: flex;
    align-items: flex-start;
    gap: 9px;
    margin-top: 17px;
    padding: 12px 13px;
    color: #79643b;
    background: #fff9ec;
    border: 1px solid #f2e8d1;
    border-radius: 10px;
    font-size: 12px;
    line-height: 1.65;
}

.hl-feedback-pending-note svg {
    flex: 0 0 16px;
    width: 16px;
    height: 16px;
    margin-top: 1px;
}

/* HotelLux response */

.hl-feedback-reply {
    margin-top: 20px;
    padding: 17px;
    background: #f5f2ff;
    border: 1px solid #e9e3fb;
    border-left: 3px solid var(--hl-primary);
    border-radius: 11px;
}

.hl-feedback-reply-heading {
    display: flex;
    align-items: center;
    gap: 9px;
    margin-bottom: 9px;
    color: #493b83;
    font-size: 13px;
    font-weight: 700;
}

.hl-feedback-reply-heading svg {
    width: 17px;
    height: 17px;
}

.hl-feedback-reply p {
    margin: 0;
    color: #5f5871;
    font-size: 13px;
    line-height: 1.75;
    overflow-wrap: anywhere;
}

.hl-feedback-reply-date {
    display: block;
    margin-top: 10px;
    color: #9189a5;
    font-size: 11px;
}

/* Responsive */

@media (max-width: 640px) {
    .hl-feedback {
        margin: 22px 0;
        border-radius: 16px;
    }

    .hl-feedback-header {
        gap: 12px;
        padding: 20px 18px 18px;
    }

    .hl-feedback-icon {
        flex-basis: 42px;
        width: 42px;
        height: 42px;
        border-radius: 13px;
    }

    .hl-feedback-icon svg {
        width: 21px;
        height: 21px;
    }

    .hl-feedback-heading h3 {
        font-size: 20px;
    }

    .hl-feedback-subtitle {
        font-size: 12px;
    }

    .hl-feedback-body {
        padding: 19px 18px 21px;
    }

    .hl-feedback-form-grid {
        grid-template-columns: minmax(0, 1fr);
        gap: 17px;
    }

    .hl-feedback-field.full {
        grid-column: auto;
    }

    .hl-feedback-select-trigger {
        min-height: 48px;
    }

    .hl-feedback-actions {
        align-items: stretch;
        flex-direction: column;
    }

    .hl-feedback-submit {
        width: 100%;
        min-height: 49px;
    }

    .hl-feedback-privacy {
        justify-content: center;
        text-align: center;
    }

    .hl-feedback-submitted {
        padding: 15px;
    }

    .hl-feedback-submitted-top {
        align-items: flex-start;
        flex-direction: column;
    }
}

@media (max-width: 360px) {
    .hl-feedback-header {
        padding-right: 14px;
        padding-left: 14px;
    }

    .hl-feedback-body {
        padding-right: 14px;
        padding-left: 14px;
    }

    .hl-feedback-heading h3 {
        font-size: 18px;
    }
}
</style>

<?php if ($feedbackEligible && $verifiedFeedbackOrder): ?>

<section class="hl-feedback" id="hotelLuxCustomerFeedback">

    <div class="hl-feedback-header">

        <div class="hl-feedback-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                 stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                <path d="M12 20.2s-7.5-4.5-7.5-10.1a4.2 4.2 0 0 1 7.5-2.6 4.2 4.2 0 0 1 7.5 2.6c0 5.6-7.5 10.1-7.5 10.1Z"/>
                <path d="m9.5 12 1.7 1.7 3.5-3.7"/>
            </svg>
        </div>

        <div class="hl-feedback-heading">
            <h3>Share Your Experience</h3>
            <p class="hl-feedback-subtitle">
                Your experience matters to us. Share your thoughts and help us make every visit better.
            </p>
        </div>

    </div>

    <div class="hl-feedback-body">

        <?php if ($feedbackMessage !== ''): ?>

            <div class="hl-feedback-alert <?= $feedbackMessageType === 'success' ? 'success' : 'error' ?>">

                <?php if ($feedbackMessageType === 'success'): ?>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                         stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="m5 12 4 4L19 6"/>
                    </svg>
                <?php else: ?>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                         stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="9"/>
                        <path d="M12 8v4m0 4h.01"/>
                    </svg>
                <?php endif; ?>

                <span><?= $feedbackEscape($feedbackMessage) ?></span>
            </div>

        <?php endif; ?>


        <?php if ($customerFeedback): ?>

            <div class="hl-feedback-submitted">

                <div class="hl-feedback-submitted-top">

                    <span class="hl-feedback-status <?= $feedbackEscape($feedbackStatus) ?>">
                        <span class="hl-feedback-status-dot"></span>
                        <?= $feedbackEscape($feedbackStatus) ?>
                    </span>

                    <div class="hl-feedback-submitted-rating">
                        <strong>Your rating</strong>

                        <span class="hl-feedback-stars" aria-label="<?= (int)$customerFeedback['overall_rating'] ?> out of 5 stars">
                            <?php for ($star = 1; $star <= 5; $star++): ?>
                                <span><?= $star <= (int)$customerFeedback['overall_rating'] ? '★' : '☆' ?></span>
                            <?php endfor; ?>
                        </span>
                    </div>

                </div>

                <?php if (!empty($customerFeedback['review_message'])): ?>
                    <p class="hl-feedback-review-text">
                        <?= nl2br($feedbackEscape($customerFeedback['review_message'])) ?>
                    </p>
                <?php endif; ?>


                <?php if ($feedbackStatus === 'pending'): ?>

                    <div class="hl-feedback-pending-note">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                             stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="9"/>
                            <path d="M12 7v5l3 2"/>
                        </svg>

                        <span>
                            Thank you for sharing your feedback. Your review has been received and is awaiting moderation.
                        </span>
                    </div>

                <?php elseif ($feedbackStatus === 'hidden'): ?>

                    <div class="hl-feedback-pending-note">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                             stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="9"/>
                            <path d="M8 8l8 8"/>
                        </svg>

                        <span>
                            Your feedback has been received but is not currently published.
                        </span>
                    </div>

                <?php endif; ?>


                <?php if (
                    $feedbackStatus === 'published' &&
                    !empty($customerFeedback['admin_reply'])
                ): ?>

                    <div class="hl-feedback-reply">

                        <div class="hl-feedback-reply-heading">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                 stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.4 8.4 0 0 1 3.8-.9h.5a8.5 8.5 0 0 1 8 8v.5Z"/>
                            </svg>

                            Response from HotelLux
                        </div>

                        <p>
                            <?= nl2br($feedbackEscape($customerFeedback['admin_reply'])) ?>
                        </p>

                        <?php if (!empty($customerFeedback['replied_at'])): ?>
                            <span class="hl-feedback-reply-date">
                                Replied on
                                <?= $feedbackEscape(date(
                                    'd M Y',
                                    strtotime((string)$customerFeedback['replied_at'])
                                )) ?>
                            </span>
                        <?php endif; ?>

                    </div>

                <?php endif; ?>

            </div>


        <?php else: ?>

            <form method="POST" class="hl-feedback-form" id="hlFeedbackForm">

                <input
                    type="hidden"
                    name="feedback_csrf"
                    value="<?= $feedbackEscape($feedbackCsrf) ?>"
                >

                <?php
                $ratingFields = [
                    'overall_rating' => [
                        'label' => 'Overall Experience',
                        'placeholder' => 'Select your overall rating',
                        'required' => true
                    ],
                    'food_rating' => [
                        'label' => 'Food Quality',
                        'placeholder' => 'Rate the food (optional)',
                        'required' => false
                    ],
                    'service_rating' => [
                        'label' => 'Service',
                        'placeholder' => 'Rate the service (optional)',
                        'required' => false
                    ],
                    'ambience_rating' => [
                        'label' => 'Ambience',
                        'placeholder' => 'Rate the ambience (optional)',
                        'required' => false
                    ]
                ];
                ?>

                <div class="hl-feedback-form-grid">

                    <?php foreach ($ratingFields as $field => $config): ?>

                        <div class="hl-feedback-field">

                            <label
                                class="hl-feedback-label"
                                for="<?= $feedbackEscape($field) ?>"
                            >
                                <?= $feedbackEscape($config['label']) ?>

                                <?php if ($config['required']): ?>
                                    <span class="hl-feedback-required">*</span>
                                <?php endif; ?>
                            </label>

                            <div class="hl-feedback-select-wrap">

                                <select
                                    id="<?= $feedbackEscape($field) ?>"
                                    name="<?= $feedbackEscape($field) ?>"
                                    class="hl-feedback-native-select"
                                    data-hl-feedback-select
                                    data-placeholder="<?= $feedbackEscape($config['placeholder']) ?>"
                                    <?= $config['required'] ? 'required' : '' ?>
                                >

                                    <option value="">
                                        <?= $feedbackEscape($config['placeholder']) ?>
                                    </option>

                                    <?php for ($rating = 5; $rating >= 1; $rating--): ?>
                                        <option value="<?= $rating ?>">
                                            <?= $rating ?> / 5
                                        </option>
                                    <?php endfor; ?>

                                </select>

                            </div>

                        </div>

                    <?php endforeach; ?>


                    <div class="hl-feedback-field full">

                        <label class="hl-feedback-label" for="review_message">
                            Your Review
                            <span style="font-weight:400;color:#9690a1;">(Optional)</span>
                        </label>

                        <textarea
                            id="review_message"
                            name="review_message"
                            class="hl-feedback-textarea"
                            maxlength="2000"
                            placeholder="Tell us what you enjoyed about your dining experience..."
                        ></textarea>

                        <div class="hl-feedback-character-count">
                            <span id="hlFeedbackCharCount">0</span>&nbsp;/ 2000 characters
                        </div>

                    </div>

                </div>


                <div class="hl-feedback-actions">

                    <div class="hl-feedback-privacy">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                             stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="4" y="10" width="16" height="11" rx="2"/>
                            <path d="M8 10V7a4 4 0 0 1 8 0v3"/>
                            <path d="M12 14v3"/>
                        </svg>

                        Your feedback is securely submitted.
                    </div>

                    <button
                        type="submit"
                        name="submit_restaurant_feedback"
                        value="1"
                        class="hl-feedback-submit"
                    >
                        Submit Feedback

                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                             stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M5 12h14"/>
                            <path d="m12 5 7 7-7 7"/>
                        </svg>
                    </button>

                </div>

            </form>

        <?php endif; ?>

    </div>

</section>

<?php endif; ?>


<script>
(function () {
    'use strict';

    /*
    |--------------------------------------------------------------------------
    | HOTEL LUX CUSTOM DROPDOWN
    |--------------------------------------------------------------------------
    | - Appends menus to document.body.
    | - Uses fixed viewport positioning.
    | - Opens upward when bottom space is insufficient.
    | - Clamps menu horizontally and vertically.
    | - Keeps native select values for normal form submission.
    |--------------------------------------------------------------------------
    */

    const root = document.getElementById('hotelLuxCustomerFeedback');

    if (!root || root.dataset.dropdownInitialized === '1') {
        return;
    }

    root.dataset.dropdownInitialized = '1';

    const dropdowns = [];
    let activeDropdown = null;

    const checkIcon = `
        <span class="hl-feedback-dropdown-check" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none"
                 stroke="currentColor" stroke-width="2.5"
                 stroke-linecap="round" stroke-linejoin="round">
                <path d="m5 12 4 4L19 6"/>
            </svg>
        </span>
    `;

    const chevronIcon = `
        <span class="hl-feedback-select-chevron" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none"
                 stroke="currentColor" stroke-width="2"
                 stroke-linecap="round" stroke-linejoin="round">
                <path d="m6 9 6 6 6-6"/>
            </svg>
        </span>
    `;

    function closeDropdown(dropdown) {
        if (!dropdown) return;

        dropdown.menu.classList.remove('is-visible');
        dropdown.trigger.classList.remove('is-open');
        dropdown.trigger.setAttribute('aria-expanded', 'false');

        if (activeDropdown === dropdown) {
            activeDropdown = null;
        }
    }

    function closeAllDropdowns(except) {
        dropdowns.forEach(function (dropdown) {
            if (dropdown !== except) {
                closeDropdown(dropdown);
            }
        });
    }

    function updateSelectedOption(dropdown) {
        const selectedValue = dropdown.select.value;
        const selectedOption = dropdown.select.options[
            dropdown.select.selectedIndex
        ];

        const selectedText = selectedOption
            ? selectedOption.textContent.trim()
            : '';

        const isPlaceholder = selectedValue === '';

        dropdown.valueElement.textContent = isPlaceholder
            ? dropdown.placeholder
            : selectedText;

        dropdown.valueElement.classList.toggle(
            'is-placeholder',
            isPlaceholder
        );

        dropdown.options.forEach(function (optionButton) {
            const isSelected =
                optionButton.dataset.value === selectedValue;

            optionButton.classList.toggle('is-selected', isSelected);
            optionButton.setAttribute(
                'aria-selected',
                isSelected ? 'true' : 'false'
            );
        });

        dropdown.trigger.classList.remove('is-invalid');
    }

    function positionDropdown(dropdown) {
        if (!dropdown || !dropdown.menu.classList.contains('is-visible')) {
            return;
        }

        const triggerRect = dropdown.trigger.getBoundingClientRect();
        const viewportWidth = document.documentElement.clientWidth;
        const viewportHeight = window.innerHeight;

        const edgePadding = 8;
        const gap = 6;

        const availableWidth = Math.max(100, viewportWidth - edgePadding * 2);

        const menuWidth = Math.min(
            Math.max(triggerRect.width, 150),
            availableWidth
        );

        let left = triggerRect.left;

        left = Math.max(
            edgePadding,
            Math.min(left, viewportWidth - menuWidth - edgePadding)
        );

        dropdown.menu.style.width = menuWidth + 'px';
        dropdown.menu.style.left = left + 'px';
        dropdown.menu.style.right = 'auto';
        dropdown.menu.style.maxWidth = availableWidth + 'px';

        const spaceBelow =
            viewportHeight - triggerRect.bottom - gap - edgePadding;

        const spaceAbove =
            triggerRect.top - gap - edgePadding;

        const estimatedHeight = Math.min(
            dropdown.menu.scrollHeight || 220,
            260
        );

        const openAbove =
            spaceBelow < Math.min(estimatedHeight, 170) &&
            spaceAbove > spaceBelow;

        let maxHeight;
        let top;

        if (openAbove) {
            maxHeight = Math.max(90, spaceAbove);
            dropdown.menu.style.maxHeight = maxHeight + 'px';

            const actualHeight = Math.min(
                dropdown.menu.scrollHeight,
                maxHeight
            );

            top = triggerRect.top - gap - actualHeight;
        } else {
            maxHeight = Math.max(90, spaceBelow);
            dropdown.menu.style.maxHeight = maxHeight + 'px';
            top = triggerRect.bottom + gap;
        }

        top = Math.max(
            edgePadding,
            Math.min(
                top,
                viewportHeight - edgePadding - Math.min(90, maxHeight)
            )
        );

        dropdown.menu.style.top = top + 'px';
    }

    function openDropdown(dropdown) {
        closeAllDropdowns(dropdown);

        activeDropdown = dropdown;

        dropdown.menu.classList.add('is-visible');
        dropdown.trigger.classList.add('is-open');
        dropdown.trigger.setAttribute('aria-expanded', 'true');

        positionDropdown(dropdown);

        const selectedButton = dropdown.options.find(function (button) {
            return button.dataset.value === dropdown.select.value;
        });

        if (selectedButton) {
            selectedButton.setAttribute('data-current-selected', 'true');
        }
    }

    function selectOption(dropdown, optionButton) {
        const value = optionButton.dataset.value;

        dropdown.select.value = value;

        dropdown.select.dispatchEvent(
            new Event('change', { bubbles: true })
        );

        updateSelectedOption(dropdown);
        closeDropdown(dropdown);
        dropdown.trigger.focus();
    }

    function createDropdown(select) {
        const wrapper = select.parentElement;

        if (!wrapper) return;

        const placeholder =
            select.dataset.placeholder || 'Select an option';

        const trigger = document.createElement('button');

        trigger.type = 'button';
        trigger.className = 'hl-feedback-select-trigger';
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');
        trigger.setAttribute(
            'aria-label',
            select.getAttribute('aria-label') ||
            select.id.replace(/_/g, ' ')
        );

        const valueElement = document.createElement('span');
        valueElement.className = 'hl-feedback-select-value';

        trigger.appendChild(valueElement);

        const chevronHolder = document.createElement('span');
        chevronHolder.innerHTML = chevronIcon;
        trigger.appendChild(chevronHolder.firstElementChild);

        const menu = document.createElement('div');
        menu.className = 'hl-feedback-dropdown-menu';
        menu.setAttribute('role', 'listbox');
        menu.setAttribute('aria-label', placeholder);

        const optionButtons = [];

        Array.from(select.options).forEach(function (option) {
            const optionButton = document.createElement('button');

            optionButton.type = 'button';
            optionButton.className = 'hl-feedback-dropdown-option';
            optionButton.setAttribute('role', 'option');
            optionButton.dataset.value = option.value;
            optionButton.disabled = option.disabled;

            const text = document.createElement('span');
            text.textContent = option.value === ''
                ? placeholder
                : option.textContent.trim();

            optionButton.appendChild(text);

            const checkHolder = document.createElement('span');
            checkHolder.innerHTML = checkIcon;
            optionButton.appendChild(checkHolder.firstElementChild);

            optionButton.addEventListener('click', function () {
                selectOption(dropdown, optionButton);
            });

            menu.appendChild(optionButton);
            optionButtons.push(optionButton);
        });

        const dropdown = {
            select: select,
            trigger: trigger,
            valueElement: valueElement,
            menu: menu,
            options: optionButtons,
            placeholder: placeholder
        };

        dropdowns.push(dropdown);

        wrapper.appendChild(trigger);
        document.body.appendChild(menu);

        select.classList.add('hl-feedback-native-select');

        updateSelectedOption(dropdown);

        trigger.addEventListener('click', function () {
            if (activeDropdown === dropdown) {
                closeDropdown(dropdown);
            } else {
                openDropdown(dropdown);
            }
        });

        trigger.addEventListener('keydown', function (event) {
            if (
                event.key === 'ArrowDown' ||
                event.key === 'Enter' ||
                event.key === ' '
            ) {
                event.preventDefault();

                if (activeDropdown !== dropdown) {
                    openDropdown(dropdown);
                }

                const firstEnabled = optionButtons.find(
                    button => !button.disabled
                );

                if (firstEnabled) {
                    firstEnabled.focus();
                }
            }

            if (event.key === 'Escape') {
                closeDropdown(dropdown);
            }
        });

        menu.addEventListener('keydown', function (event) {
            const enabledOptions = optionButtons.filter(
                button => !button.disabled
            );

            const currentIndex = enabledOptions.indexOf(
                document.activeElement
            );

            if (event.key === 'Escape') {
                event.preventDefault();
                closeDropdown(dropdown);
                trigger.focus();
                return;
            }

            if (event.key === 'ArrowDown') {
                event.preventDefault();

                const nextIndex = Math.min(
                    currentIndex + 1,
                    enabledOptions.length - 1
                );

                enabledOptions[nextIndex]?.focus();
            }

            if (event.key === 'ArrowUp') {
                event.preventDefault();

                const previousIndex = Math.max(currentIndex - 1, 0);
                enabledOptions[previousIndex]?.focus();
            }

            if (event.key === 'Home') {
                event.preventDefault();
                enabledOptions[0]?.focus();
            }

            if (event.key === 'End') {
                event.preventDefault();
                enabledOptions[enabledOptions.length - 1]?.focus();
            }

            if (event.key === 'Tab') {
                closeDropdown(dropdown);
            }
        });

        select.addEventListener('change', function () {
            updateSelectedOption(dropdown);
        });
    }

    root.querySelectorAll('[data-hl-feedback-select]').forEach(
        createDropdown
    );

    /*
    |--------------------------------------------------------------------------
    | Outside click handling
    |--------------------------------------------------------------------------
    */

    document.addEventListener('click', function (event) {
        if (!activeDropdown) return;

        const clickedTrigger =
            activeDropdown.trigger.contains(event.target);

        const clickedMenu =
            activeDropdown.menu.contains(event.target);

        if (!clickedTrigger && !clickedMenu) {
            closeDropdown(activeDropdown);
        }
    });

    /*
    |--------------------------------------------------------------------------
    | Keep menu inside viewport on scroll and resize.
    |--------------------------------------------------------------------------
    */

    window.addEventListener('resize', function () {
        if (activeDropdown) {
            positionDropdown(activeDropdown);
        }
    });

    window.addEventListener('scroll', function () {
        if (activeDropdown) {
            positionDropdown(activeDropdown);
        }
    }, true);

    /*
    |--------------------------------------------------------------------------
    | Customer review character counter
    |--------------------------------------------------------------------------
    */

    const reviewTextarea = root.querySelector('#review_message');
    const characterCount = root.querySelector('#hlFeedbackCharCount');

    if (reviewTextarea && characterCount) {
        const updateCharacterCount = function () {
            characterCount.textContent = reviewTextarea.value.length;
        };

        reviewTextarea.addEventListener('input', updateCharacterCount);
        updateCharacterCount();
    }

    /*
    |--------------------------------------------------------------------------
    | Client-side required rating validation
    |--------------------------------------------------------------------------
    | Native select stays as the submitted field. The custom trigger is
    | used for visible validation because the native select is visually
    | hidden after enhancement.
    |--------------------------------------------------------------------------
    */

    const feedbackForm = root.querySelector('#hlFeedbackForm');

    if (feedbackForm) {
        feedbackForm.addEventListener('submit', function (event) {
            const requiredSelect = root.querySelector(
                'select[name="overall_rating"]'
            );

            const requiredDropdown = requiredSelect
                ? dropdowns.find(item => item.select === requiredSelect)
                : null;

            if (requiredSelect && !requiredSelect.value) {
                event.preventDefault();

                if (requiredDropdown) {
                    requiredDropdown.trigger.classList.add('is-invalid');
                    requiredDropdown.trigger.focus();
                }

                return;
            }

            closeAllDropdowns();

            const submitButton = feedbackForm.querySelector(
                'button[type="submit"]'
            );

            if (submitButton) {
                submitButton.disabled = true;
                submitButton.style.opacity = '.75';
                submitButton.style.cursor = 'wait';
            }
        });
    }

})();
</script>