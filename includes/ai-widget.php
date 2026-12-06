<?php

declare(strict_types=1);

/**
 * =========================================================
 * HOTEL LUX — PREMIUM RESPONSIVE AI CONCIERGE
 * =========================================================
 *
 * Guest / Customer / Staff AI widget
 *
 * Features:
 * - Responsive floating chat window
 * - Premium purple + navy branding
 * - Safe Markdown response rendering
 * - Automatic Guest / Customer / Staff mode detection
 * - CSRF protection
 * - Conversation history and restoration
 * - Separate conversation storage per account and mode
 * - New conversations
 * - Unique request IDs
 * - Duplicate submission protection
 * - Safe retry using the same request ID
 */

/*
 * Start the session if it has not already been started.
 * The widget uses the existing HotelLux authentication session.
 */
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    session_start();
}

/*
 * Determine the widget mode from the server-side session.
 *
 * Staff takes priority because staff sessions use admin_id.
 * Customer sessions use user_id.
 * Visitors without either session are guests.
 *
 * The API must independently validate the session and permissions.
 * This PHP detection is for selecting the correct frontend endpoint.
 */
$aiWidgetMode = 'guest';
$aiWidgetOwner = 'guest';

if (
    !empty($_SESSION['admin_id']) &&
    !empty($_SESSION['admin_role'])
) {
    $aiWidgetMode = 'staff';
    $aiWidgetOwner = 'staff_' . (int) $_SESSION['admin_id'];
} elseif (!empty($_SESSION['user_id'])) {
    $aiWidgetMode = 'customer';
    $aiWidgetOwner = 'customer_' . (int) $_SESSION['user_id'];
} else {
    /*
     * Isolate guest conversation storage by PHP session.
     * The raw session ID is not exposed to JavaScript.
     */
    $guestSessionFingerprint = session_status() === PHP_SESSION_ACTIVE
        ? substr(hash('sha256', session_id()), 0, 16)
        : 'guest';

    $aiWidgetOwner = 'guest_' . $guestSessionFingerprint;
}

$aiWidgetApiUrl = '/hotel-booking/ai/api/chat.php?mode=' . rawurlencode($aiWidgetMode);
$aiWidgetHistoryUrl = '/hotel-booking/ai/api/history.php';

$aiWidgetStorageKey = 'hotellux_' . $aiWidgetOwner . '_active_conversation';

$aiWidgetAssistanceLabel = match ($aiWidgetMode) {
    'customer' => 'Customer assistance',
    'staff' => 'Staff assistance',
    default => 'Guest assistance',
};

?>

<div
    id="hotellux-concierge"
    data-ai-mode="<?= htmlspecialchars($aiWidgetMode, ENT_QUOTES, 'UTF-8') ?>"
>

    <button
        type="button"
        class="hl-concierge-launcher"
        id="hlConciergeLauncher"
        aria-label="Open HotelLux AI Concierge"
        aria-expanded="false"
        aria-controls="hlConciergePanel"
    >
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M12 3L14.4 9.6L21 12L14.4 14.4L12 21L9.6 14.4L3 12L9.6 9.6L12 3Z" fill="currentColor"/>
            <path d="M19 2L19.9 4.1L22 5L19.9 5.9L19 8L18.1 5.9L16 5L18.1 4.1L19 2Z" fill="currentColor"/>
        </svg>

        <span class="hl-launcher-tooltip">
            <strong>HotelLux AI</strong>
            <small>Your personal concierge</small>
        </span>
    </button>

    <section
        class="hl-concierge-panel"
        id="hlConciergePanel"
        aria-label="HotelLux AI Concierge"
        aria-hidden="true"
    >

        <header class="hl-concierge-header">

            <div class="hl-header-brand">

                <div class="hl-brand-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none">
                        <path d="M12 2L14.5 9.5L22 12L14.5 14.5L12 22L9.5 14.5L2 12L9.5 9.5L12 2Z" fill="currentColor"/>
                    </svg>
                </div>

                <div class="hl-brand-details">
                    <strong>HotelLux</strong>
                    <span>AI CONCIERGE</span>
                </div>

            </div>

            <div class="hl-header-actions">

                <button
                    type="button"
                    class="hl-header-button"
                    id="hlHistoryButton"
                    aria-label="Conversation history"
                    title="Conversation history"
                    aria-expanded="false"
                >
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M3 12A9 9 0 1 0 6 5.5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>
                        <path d="M3 4V9H8" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M12 7V12L15.5 14" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </button>

                <button
                    type="button"
                    class="hl-header-button"
                    id="hlNewConversation"
                    aria-label="Start new conversation"
                    title="New conversation"
                >
                    <svg viewBox="0 0 24 24" fill="none">
                        <path d="M12 5V19M5 12H19" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>
                    </svg>
                </button>

                <button
                    type="button"
                    class="hl-header-button"
                    id="hlCloseConcierge"
                    aria-label="Close concierge"
                    title="Close"
                >
                    <svg viewBox="0 0 24 24" fill="none">
                        <path d="M6 6L18 18M18 6L6 18" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>
                    </svg>
                </button>

            </div>

        </header>

        <div class="hl-chat-intro">

            <div>
                <span class="hl-intro-eyebrow">YOUR HOTEL ASSISTANT</span>
                <h2>How may I help you?</h2>
                <p>Ask me anything about your HotelLux stay.</p>
            </div>

            <div class="hl-intro-mark" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none">
                    <path d="M12 2L14.5 9.5L22 12L14.5 14.5L12 22L9.5 14.5L2 12L9.5 9.5L12 2Z" fill="currentColor"/>
                </svg>
            </div>

        </div>

        <div class="hl-concierge-body" id="hlConciergeBody">

            <div class="hl-welcome-content" id="hlWelcomeContent">

                <div class="hl-welcome-label">SUGGESTED TOPICS</div>

                <div class="hl-suggestions">

                    <button type="button" class="hl-suggestion" data-message="What room types are available?">
                        <span class="hl-suggestion-icon">
                            <svg viewBox="0 0 24 24" fill="none">
                                <path d="M3 20V11L12 4L21 11V20H3Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/>
                                <path d="M8 20V14H16V20" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/>
                            </svg>
                        </span>
                        <span>Explore rooms and pricing</span>
                        <span class="hl-suggestion-arrow">›</span>
                    </button>

                    <button type="button" class="hl-suggestion" data-message="What amenities and facilities does HotelLux offer?">
                        <span class="hl-suggestion-icon">
                            <svg viewBox="0 0 24 24" fill="none">
                                <path d="M4 20V9L12 4L20 9V20" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/>
                                <path d="M8 20V14H16V20M9 10H15" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>
                            </svg>
                        </span>
                        <span>Hotel amenities and facilities</span>
                        <span class="hl-suggestion-arrow">›</span>
                    </button>

                    <button type="button" class="hl-suggestion" data-message="How can I make a room reservation?">
                        <span class="hl-suggestion-icon">
                            <svg viewBox="0 0 24 24" fill="none">
                                <rect x="3.5" y="5" width="17" height="16" rx="2" stroke="currentColor" stroke-width="1.6"/>
                                <path d="M8 3V7M16 3V7M3.5 10H20.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>
                            </svg>
                        </span>
                        <span>Reservation assistance</span>
                        <span class="hl-suggestion-arrow">›</span>
                    </button>

                    <button type="button" class="hl-suggestion" data-message="What are the hotel check-in and check-out details?">
                        <span class="hl-suggestion-icon">
                            <svg viewBox="0 0 24 24" fill="none">
                                <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.6"/>
                                <path d="M12 7V12L15 14" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>
                            </svg>
                        </span>
                        <span>Check-in and check-out</span>
                        <span class="hl-suggestion-arrow">›</span>
                    </button>

                </div>

                <p class="hl-welcome-footnote">
                    You can also type your question below.
                </p>

            </div>

            <div
                class="hl-chat-messages"
                id="hlChatMessages"
                aria-live="polite"
                aria-relevant="additions"
            ></div>

            <div
                class="hl-history-panel"
                id="hlHistoryPanel"
                hidden
                aria-label="Previous conversations"
            >

                <div class="hl-history-header">

                    <div>
                        <h3>Conversation history</h3>
                        <p>Your previous conversations</p>
                    </div>

                    <button
                        type="button"
                        class="hl-history-close"
                        id="hlHistoryClose"
                        aria-label="Close history"
                        title="Close history"
                    >
                        <svg viewBox="0 0 24 24" fill="none">
                            <path d="M6 6L18 18M18 6L6 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                        </svg>
                    </button>

                </div>

                <div class="hl-history-list" id="hlHistoryList">
                    <div class="hl-history-loading">
                        Loading conversations...
                    </div>
                </div>

                <div class="hl-history-footer">
                    <button type="button" id="hlHistoryNewChat">
                        <span>+</span>
                        Start a new conversation
                    </button>
                </div>

            </div>

        </div>

        <div class="hl-typing-area" id="hlTypingArea" hidden>

            <div class="hl-typing-avatar" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none">
                    <path d="M12 2L14.5 9.5L22 12L14.5 14.5L12 22L9.5 14.5L2 12L9.5 9.5L12 2Z" fill="currentColor"/>
                </svg>
            </div>

            <span class="hl-typing-text">HotelLux AI is typing</span>

            <div class="hl-typing-dots" aria-hidden="true">
                <span></span><span></span><span></span>
            </div>

        </div>

        <div class="hl-error-message" id="hlErrorMessage" role="alert" hidden></div>

        <footer class="hl-concierge-composer">

            <form id="hlConciergeForm" autocomplete="off">

                <div class="hl-composer-box">

                    <textarea
                        id="hlConciergeInput"
                        rows="1"
                        maxlength="4000"
                        placeholder="Type your message..."
                        aria-label="Write your message"
                    ></textarea>

                    <button
                        type="submit"
                        class="hl-send-button"
                        id="hlSendButton"
                        aria-label="Send message"
                    >
                        <svg viewBox="0 0 24 24" fill="none">
                            <path d="M21 3L10.8 13.2" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                            <path d="M21 3L14.5 21L10.8 13.2L3 9.5L21 3Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </button>

                </div>

            </form>

            <div class="hl-composer-footer">
                <span>Powered by <strong>HotelLux AI</strong></span>
                <span><?= htmlspecialchars($aiWidgetAssistanceLabel, ENT_QUOTES, 'UTF-8') ?></span>
            </div>

        </footer>

    </section>

</div>


<style>

#hotellux-concierge {
    --hl-purple: #7652c8;
    --hl-purple-dark: #593ba8;
    --hl-purple-light: #f3effb;
    --hl-navy: #17233e;
    --hl-text: #26334b;
    --hl-muted: #8590a3;
    --hl-border: #e9eaf0;
    --hl-surface: #ffffff;
    --hl-background: #f8f9fc;

    position: relative;
    z-index: 99990;
    font-family: Inter, "Segoe UI", Arial, sans-serif;
    color: var(--hl-text);
}

#hotellux-concierge *,
#hotellux-concierge *::before,
#hotellux-concierge *::after {
    box-sizing: border-box;
}

#hotellux-concierge [hidden] {
    display: none !important;
}

/* LAUNCHER */

#hotellux-concierge .hl-concierge-launcher {
    position: fixed;
    right: 26px;
    bottom: 26px;
    width: 60px;
    height: 60px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #fff;
    background: linear-gradient(145deg, #8060d2, #593ba8);
    border: 1px solid rgba(255,255,255,.2);
    border-radius: 50%;
    box-shadow: 0 8px 25px rgba(69,48,130,.3);
    cursor: pointer;
    transition: transform .2s ease, box-shadow .2s ease;
}

#hotellux-concierge .hl-concierge-launcher:hover {
    transform: translateY(-3px);
    box-shadow: 0 12px 30px rgba(69,48,130,.38);
}

#hotellux-concierge .hl-concierge-launcher > svg {
    width: 27px;
    height: 27px;
}

#hotellux-concierge .hl-launcher-tooltip {
    position: absolute;
    right: 72px;
    display: flex;
    flex-direction: column;
    gap: 3px;
    padding: 10px 13px;
    min-width: 150px;
    color: #fff;
    background: var(--hl-navy);
    border: 1px solid rgba(255,255,255,.1);
    border-radius: 7px;
    box-shadow: 0 7px 22px rgba(17,27,53,.2);
    white-space: nowrap;
    opacity: 0;
    visibility: hidden;
    transform: translateX(5px);
    transition: .2s ease;
    pointer-events: none;
}

#hotellux-concierge .hl-launcher-tooltip strong {
    font-size: 11px;
    letter-spacing: .6px;
}

#hotellux-concierge .hl-launcher-tooltip small {
    color: #c4b6e9;
    font-size: 9px;
}

#hotellux-concierge .hl-concierge-launcher:hover .hl-launcher-tooltip,
#hotellux-concierge .hl-concierge-launcher:focus-visible .hl-launcher-tooltip {
    opacity: 1;
    visibility: visible;
    transform: translateX(0);
}

/* CHAT PANEL */

#hotellux-concierge .hl-concierge-panel {
    position: fixed;
    right: 26px;
    bottom: 100px;
    width: 390px;
    height: min(650px, calc(100dvh - 125px));
    min-height: 420px;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    background: var(--hl-surface);
    border: 1px solid rgba(118,82,200,.15);
    border-radius: 12px;
    box-shadow: 0 18px 60px rgba(17,27,53,.19);
    opacity: 0;
    visibility: hidden;
    pointer-events: none;
    transform: translateY(12px) scale(.99);
    transform-origin: bottom right;
    transition: opacity .2s ease, transform .2s ease, visibility .2s ease;
}

#hotellux-concierge .hl-concierge-panel.hl-open {
    opacity: 1;
    visibility: visible;
    pointer-events: auto;
    transform: translateY(0) scale(1);
}

/* HEADER */

#hotellux-concierge .hl-concierge-header {
    flex: 0 0 auto;
    min-height: 65px;
    padding: 13px 17px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    color: #fff;
    background: var(--hl-navy);
}

#hotellux-concierge .hl-header-brand {
    display: flex;
    align-items: center;
    gap: 10px;
}

#hotellux-concierge .hl-brand-icon {
    width: 35px;
    height: 35px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #d5c7f5;
    background: rgba(133,103,207,.16);
    border: 1px solid rgba(185,163,230,.3);
    border-radius: 8px;
}

#hotellux-concierge .hl-brand-icon svg {
    width: 19px;
    height: 19px;
}

#hotellux-concierge .hl-brand-details {
    display: flex;
    flex-direction: column;
    gap: 3px;
}

#hotellux-concierge .hl-brand-details strong {
    color: #fff;
    font-family: Georgia, "Times New Roman", serif;
    font-size: 16px;
    font-weight: 600;
    letter-spacing: .7px;
}

#hotellux-concierge .hl-brand-details span {
    color: #bba9e8;
    font-size: 8px;
    font-weight: 700;
    letter-spacing: 1.3px;
}

#hotellux-concierge .hl-header-actions {
    display: flex;
    gap: 6px;
}

#hotellux-concierge .hl-header-button {
    width: 34px;
    height: 34px;
    padding: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: rgba(255,255,255,.8);
    background: rgba(255,255,255,.06);
    border: 1px solid rgba(255,255,255,.12);
    border-radius: 7px;
    cursor: pointer;
    transition: .2s ease;
}

#hotellux-concierge .hl-header-button:hover,
#hotellux-concierge .hl-header-button[aria-expanded="true"] {
    color: #fff;
    background: rgba(133,103,207,.25);
    border-color: rgba(185,163,230,.4);
}

#hotellux-concierge .hl-header-button svg {
    width: 100%;
    height: 100%;
}

/* INTRODUCTION */

#hotellux-concierge .hl-chat-intro {
    flex: 0 0 auto;
    padding: 19px 20px 17px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    background: #fff;
    border-bottom: 1px solid var(--hl-border);
}

#hotellux-concierge .hl-intro-eyebrow {
    color: var(--hl-purple);
    font-size: 8px;
    font-weight: 800;
    letter-spacing: 1.3px;
}

#hotellux-concierge .hl-chat-intro h2 {
    margin: 6px 0 4px;
    color: var(--hl-navy);
    font-family: Georgia, "Times New Roman", serif;
    font-size: 21px;
    font-weight: 500;
    line-height: 1.3;
}

#hotellux-concierge .hl-chat-intro p {
    margin: 0;
    color: var(--hl-muted);
    font-size: 10.5px;
    line-height: 1.5;
}

#hotellux-concierge .hl-intro-mark {
    width: 39px;
    height: 39px;
    flex: 0 0 39px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #8060c8;
    background: var(--hl-purple-light);
    border-radius: 10px;
}

#hotellux-concierge .hl-intro-mark svg {
    width: 19px;
    height: 19px;
}

/* CONVERSATION BODY */

#hotellux-concierge .hl-concierge-body {
    position: relative;
    flex: 1 1 auto;
    min-height: 0;
    overflow-y: auto;
    overscroll-behavior: contain;
    background: var(--hl-background);
    scrollbar-width: thin;
    scrollbar-color: #d8d2e6 transparent;
}

#hotellux-concierge .hl-concierge-body::-webkit-scrollbar {
    width: 5px;
}

#hotellux-concierge .hl-concierge-body::-webkit-scrollbar-thumb {
    background: #d8d2e6;
    border-radius: 10px;
}

/* WELCOME */

#hotellux-concierge .hl-welcome-content {
    padding: 20px 18px;
}

#hotellux-concierge .hl-welcome-label {
    margin-bottom: 11px;
    color: #7e899d;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1px;
}

#hotellux-concierge .hl-suggestions {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

#hotellux-concierge .hl-suggestion {
    width: 100%;
    min-height: 51px;
    padding: 9px 11px;
    display: flex;
    align-items: center;
    gap: 11px;
    color: #354159;
    text-align: left;
    font-family: inherit;
    font-size: 10.5px;
    font-weight: 600;
    background: #fff;
    border: 1px solid #e8e9f0;
    border-radius: 8px;
    cursor: pointer;
    transition: border-color .18s ease, background .18s ease, transform .18s ease;
}

#hotellux-concierge .hl-suggestion:hover {
    background: #fcfbff;
    border-color: #c9b9e8;
    transform: translateY(-1px);
}

#hotellux-concierge .hl-suggestion-icon {
    width: 31px;
    height: 31px;
    flex: 0 0 31px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--hl-purple);
    background: var(--hl-purple-light);
    border-radius: 7px;
}

#hotellux-concierge .hl-suggestion-icon svg {
    width: 17px;
    height: 17px;
}

#hotellux-concierge .hl-suggestion-arrow {
    margin-left: auto;
    color: #9a87c4;
    font-size: 20px;
    font-weight: 400;
    transition: transform .18s ease;
}

#hotellux-concierge .hl-suggestion:hover .hl-suggestion-arrow {
    transform: translateX(3px);
}

#hotellux-concierge .hl-welcome-footnote {
    margin: 16px 0 0;
    color: #98a0af;
    font-size: 9px;
    text-align: center;
}

/* MESSAGES */

#hotellux-concierge .hl-chat-messages {
    display: flex;
    flex-direction: column;
    gap: 14px;
    padding: 17px 15px;
}

#hotellux-concierge .hl-message {
    max-width: 88%;
    display: flex;
    flex-direction: column;
    gap: 5px;
    animation: hlMessageIn .18s ease;
}

#hotellux-concierge .hl-message.hl-user {
    align-self: flex-end;
}

#hotellux-concierge .hl-message.hl-assistant {
    align-self: flex-start;
}

#hotellux-concierge .hl-message-label {
    padding: 0 3px;
    color: #8992a4;
    font-size: 8px;
    font-weight: 800;
    letter-spacing: .8px;
}

#hotellux-concierge .hl-message-bubble {
    padding: 10px 13px;
    font-size: 11.5px;
    line-height: 1.75;
    overflow-wrap: anywhere;
    white-space: normal;
    border-radius: 10px;
}

#hotellux-concierge .hl-user .hl-message-bubble {
    color: #fff;
    background: linear-gradient(135deg, #7652c8, #593ba8);
    border-bottom-right-radius: 3px;
    white-space: pre-wrap;
}

#hotellux-concierge .hl-assistant .hl-message-bubble {
    color: #354159;
    background: #fff;
    border: 1px solid #e8e9f0;
    border-bottom-left-radius: 3px;
}

@keyframes hlMessageIn {
    from { opacity: 0; transform: translateY(4px); }
    to { opacity: 1; transform: translateY(0); }
}

/* MARKDOWN */

#hotellux-concierge .hl-markdown-content {
    display: flex;
    flex-direction: column;
    gap: 9px;
    min-width: 0;
}

#hotellux-concierge .hl-markdown-content p {
    margin: 0;
    line-height: 1.75;
}

#hotellux-concierge .hl-markdown-content strong {
    color: #25314a;
    font-weight: 750;
}

#hotellux-concierge .hl-markdown-content em {
    font-style: italic;
}

#hotellux-concierge .hl-markdown-content h1,
#hotellux-concierge .hl-markdown-content h2,
#hotellux-concierge .hl-markdown-content h3,
#hotellux-concierge .hl-markdown-content h4 {
    margin: 5px 0 1px;
    color: #202d47;
    font-weight: 750;
    line-height: 1.4;
}

#hotellux-concierge .hl-markdown-content h1 { font-size: 16px; }
#hotellux-concierge .hl-markdown-content h2 { font-size: 14px; }
#hotellux-concierge .hl-markdown-content h3,
#hotellux-concierge .hl-markdown-content h4 { font-size: 12px; }

#hotellux-concierge .hl-markdown-content ul,
#hotellux-concierge .hl-markdown-content ol {
    margin: 0;
    padding-left: 21px;
    display: flex;
    flex-direction: column;
    gap: 5px;
}

#hotellux-concierge .hl-markdown-content li {
    padding-left: 2px;
    line-height: 1.65;
}

#hotellux-concierge .hl-markdown-content li::marker {
    color: #8060c8;
}

#hotellux-concierge .hl-markdown-content a {
    color: #6846b1;
    font-weight: 650;
    text-decoration: underline;
    text-decoration-color: rgba(104,70,177,.35);
    text-underline-offset: 3px;
    overflow-wrap: anywhere;
}

#hotellux-concierge .hl-markdown-content a:hover {
    color: #4d328f;
}

#hotellux-concierge .hl-markdown-content code {
    padding: 2px 5px;
    color: #6745a9;
    background: #f2eef9;
    border: 1px solid #e8e0f4;
    border-radius: 4px;
    font-family: Consolas, monospace;
    font-size: .92em;
}

#hotellux-concierge .hl-markdown-content blockquote {
    margin: 0;
    padding: 8px 11px;
    color: #626d82;
    background: #f7f5fb;
    border-left: 3px solid #8060c8;
    border-radius: 0 6px 6px 0;
}

#hotellux-concierge .hl-markdown-table-wrap {
    width: 100%;
    max-width: 100%;
    overflow-x: auto;
    border: 1px solid #e7e5ed;
    border-radius: 7px;
    background: #fff;
    scrollbar-width: thin;
}

#hotellux-concierge .hl-markdown-table {
    width: 100%;
    min-width: 260px;
    border-collapse: collapse;
    font-size: 10px;
    line-height: 1.5;
}

#hotellux-concierge .hl-markdown-table th {
    padding: 9px 10px;
    color: #fff;
    background: #293451;
    text-align: left;
    font-weight: 700;
    white-space: nowrap;
}

#hotellux-concierge .hl-markdown-table td {
    padding: 8px 10px;
    color: #445069;
    border-top: 1px solid #ececf1;
    vertical-align: top;
}

#hotellux-concierge .hl-markdown-table tr:nth-child(even) td {
    background: #faf9fc;
}

#hotellux-concierge .hl-markdown-table th,
#hotellux-concierge .hl-markdown-table td {
    overflow-wrap: anywhere;
}

#hotellux-concierge .hl-markdown-content hr {
    width: 100%;
    border: 0;
    border-top: 1px solid #e8e8ef;
    margin: 2px 0;
}

#hotellux-concierge .hl-markdown-content .hl-code-block {
    display: block;
    max-width: 100%;
    padding: 10px;
    overflow-x: auto;
    color: #e9e5f5;
    background: #202b43;
    border-radius: 7px;
    font-family: Consolas, monospace;
    font-size: 10px;
    line-height: 1.6;
    white-space: pre;
}

#hotellux-concierge .hl-markdown-content .hl-code-block code {
    padding: 0;
    color: inherit;
    background: transparent;
    border: 0;
    border-radius: 0;
}

/* HISTORY */

#hotellux-concierge .hl-history-panel {
    position: absolute;
    inset: 0;
    z-index: 5;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    background: #f8f9fc;
}

#hotellux-concierge .hl-history-header {
    flex: 0 0 auto;
    padding: 16px 17px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    background: #fff;
    border-bottom: 1px solid #e9eaf0;
}

#hotellux-concierge .hl-history-header h3 {
    margin: 0 0 4px;
    color: #17233e;
    font-size: 14px;
    font-weight: 750;
}

#hotellux-concierge .hl-history-header p {
    margin: 0;
    color: #8992a4;
    font-size: 10px;
}

#hotellux-concierge .hl-history-close {
    width: 30px;
    height: 30px;
    flex: 0 0 30px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #667188;
    background: #f4f2f9;
    border: 1px solid #e9e4f2;
    border-radius: 7px;
    cursor: pointer;
}

#hotellux-concierge .hl-history-close:hover {
    color: #593ba8;
    background: #eee8fa;
}

#hotellux-concierge .hl-history-close svg {
    width: 15px;
    height: 15px;
}

#hotellux-concierge .hl-history-list {
    flex: 1 1 auto;
    min-height: 0;
    padding: 12px;
    overflow-y: auto;
    overscroll-behavior: contain;
}

#hotellux-concierge .hl-history-loading,
#hotellux-concierge .hl-history-empty,
#hotellux-concierge .hl-history-error {
    padding: 28px 14px;
    color: #8992a4;
    font-size: 11px;
    line-height: 1.7;
    text-align: center;
}

#hotellux-concierge .hl-history-empty strong {
    display: block;
    margin-bottom: 5px;
    color: #354159;
    font-size: 12px;
}

#hotellux-concierge .hl-history-error {
    color: #9b4c5b;
}

#hotellux-concierge .hl-history-item {
    width: 100%;
    margin-bottom: 8px;
    padding: 12px;
    display: flex;
    align-items: flex-start;
    gap: 10px;
    text-align: left;
    font-family: inherit;
    background: #fff;
    border: 1px solid #e8e9f0;
    border-radius: 9px;
    cursor: pointer;
    transition: border-color .18s ease, background .18s ease, transform .18s ease;
}

#hotellux-concierge .hl-history-item:hover {
    background: #fcfbff;
    border-color: #c9b9e8;
    transform: translateY(-1px);
}

#hotellux-concierge .hl-history-item:disabled {
    opacity: .55;
    cursor: wait;
    transform: none;
}

#hotellux-concierge .hl-history-item-icon {
    width: 31px;
    height: 31px;
    flex: 0 0 31px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #7652c8;
    background: #f3effb;
    border-radius: 7px;
}

#hotellux-concierge .hl-history-item-icon svg {
    width: 16px;
    height: 16px;
}

#hotellux-concierge .hl-history-item-content {
    flex: 1 1 auto;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 5px;
}

#hotellux-concierge .hl-history-item-title {
    display: block;
    color: #303c54;
    font-size: 10.5px;
    font-weight: 700;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

#hotellux-concierge .hl-history-item-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 5px 9px;
    color: #929bad;
    font-size: 9px;
}

#hotellux-concierge .hl-history-item-arrow {
    margin-left: auto;
    color: #a394c4;
    font-size: 18px;
    line-height: 1;
}

#hotellux-concierge .hl-history-footer {
    flex: 0 0 auto;
    padding: 11px 13px;
    background: #fff;
    border-top: 1px solid #e9eaf0;
}

#hotellux-concierge .hl-history-footer button {
    width: 100%;
    min-height: 39px;
    padding: 8px 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    color: #fff;
    background: linear-gradient(135deg, #7652c8, #593ba8);
    border: 0;
    border-radius: 7px;
    font-family: inherit;
    font-size: 10px;
    font-weight: 700;
    cursor: pointer;
    transition: opacity .18s ease;
}

#hotellux-concierge .hl-history-footer button:hover {
    opacity: .92;
}

#hotellux-concierge .hl-history-footer button span {
    font-size: 17px;
    font-weight: 400;
}

/* TYPING */

#hotellux-concierge .hl-typing-area {
    flex: 0 0 auto;
    padding: 0 17px 12px;
    display: flex;
    align-items: center;
    gap: 8px;
    background: var(--hl-background);
}

#hotellux-concierge .hl-typing-avatar {
    width: 25px;
    height: 25px;
    flex: 0 0 25px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #fff;
    background: var(--hl-purple);
    border-radius: 7px;
}

#hotellux-concierge .hl-typing-avatar svg {
    width: 14px;
    height: 14px;
}

#hotellux-concierge .hl-typing-text {
    color: #858fa1;
    font-size: 9px;
}

#hotellux-concierge .hl-typing-dots {
    display: flex;
    align-items: center;
    gap: 3px;
}

#hotellux-concierge .hl-typing-dots span {
    width: 4px;
    height: 4px;
    background: var(--hl-purple);
    border-radius: 50%;
    animation: hlTyping 1s infinite ease-in-out;
}

#hotellux-concierge .hl-typing-dots span:nth-child(2) {
    animation-delay: .15s;
}

#hotellux-concierge .hl-typing-dots span:nth-child(3) {
    animation-delay: .3s;
}

@keyframes hlTyping {
    0%, 60%, 100% { opacity: .4; transform: translateY(0); }
    30% { opacity: 1; transform: translateY(-3px); }
}

/* ERROR */

#hotellux-concierge .hl-error-message {
    flex: 0 0 auto;
    margin: 0 13px 9px;
    padding: 9px 11px;
    color: #8c3d4d;
    background: #fff4f5;
    border: 1px solid #f0d6dc;
    border-radius: 7px;
    font-size: 10px;
    line-height: 1.5;
}

/* COMPOSER */

#hotellux-concierge .hl-concierge-composer {
    flex: 0 0 auto;
    padding: 12px 14px 10px;
    background: #fff;
    border-top: 1px solid var(--hl-border);
}

#hotellux-concierge .hl-composer-box {
    min-height: 46px;
    padding: 5px 6px 5px 12px;
    display: flex;
    align-items: center;
    gap: 8px;
    background: #f9f9fc;
    border: 1px solid #e5e6ed;
    border-radius: 8px;
    transition: border-color .18s ease, box-shadow .18s ease;
}

#hotellux-concierge .hl-composer-box:focus-within {
    background: #fff;
    border-color: #a18bd2;
    box-shadow: 0 0 0 3px rgba(118,82,200,.08);
}

#hotellux-concierge .hl-composer-box textarea {
    width: 100%;
    min-width: 0;
    max-height: 100px;
    padding: 8px 0;
    resize: none;
    outline: none;
    border: 0;
    color: #26334b;
    background: transparent;
    font-family: inherit;
    font-size: 11px;
    line-height: 1.5;
}

#hotellux-concierge .hl-composer-box textarea::placeholder {
    color: #9aa2b0;
}

#hotellux-concierge .hl-send-button {
    width: 34px;
    height: 34px;
    flex: 0 0 34px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #fff;
    background: var(--hl-purple);
    border: 0;
    border-radius: 7px;
    cursor: pointer;
    transition: background .18s ease, transform .18s ease;
}

#hotellux-concierge .hl-send-button:hover {
    background: var(--hl-purple-dark);
    transform: translateY(-1px);
}

#hotellux-concierge .hl-send-button:disabled {
    opacity: .5;
    cursor: not-allowed;
    transform: none;
}

#hotellux-concierge .hl-composer-footer {
    margin-top: 8px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    color: #a0a6b3;
    font-size: 8px;
}

#hotellux-concierge .hl-composer-footer strong {
    color: #8060c5;
    font-weight: 700;
}

/* ACCESSIBILITY */

#hotellux-concierge button:focus-visible,
#hotellux-concierge textarea:focus-visible {
    outline: 2px solid #9678d2;
    outline-offset: 2px;
}

/* TABLET */

@media (max-width: 768px) {

    #hotellux-concierge .hl-concierge-launcher {
        right: 18px;
        bottom: 18px;
        width: 58px;
        height: 58px;
    }

    #hotellux-concierge .hl-concierge-panel {
        right: 18px;
        bottom: 88px;
        width: min(390px, calc(100vw - 36px));
        height: min(620px, calc(100dvh - 115px));
        min-height: 380px;
        max-height: calc(100dvh - 105px);
        border-radius: 12px;
    }

}

/* MOBILE */

@media (max-width: 480px) {

    #hotellux-concierge .hl-concierge-launcher {
        right: 16px;
        bottom: 16px;
        width: 54px;
        height: 54px;
    }

    #hotellux-concierge .hl-concierge-launcher > svg {
        width: 24px;
        height: 24px;
    }

    #hotellux-concierge .hl-launcher-tooltip {
        display: none;
    }

    #hotellux-concierge .hl-concierge-panel {
        position: fixed;
        top: auto;
        left: auto;
        right: 12px;
        bottom: 82px;
        width: calc(100vw - 24px);
        height: min(570px, calc(100dvh - 105px));
        min-height: 350px;
        max-height: calc(100dvh - 95px);
        border: 1px solid rgba(118,82,200,.18);
        border-radius: 12px;
        transform: translateY(10px) scale(.99);
        transform-origin: bottom right;
    }

    #hotellux-concierge .hl-concierge-panel.hl-open {
        transform: translateY(0) scale(1);
    }

    #hotellux-concierge .hl-concierge-header {
        min-height: 58px;
        padding: 10px 13px;
    }

    #hotellux-concierge .hl-chat-intro {
        padding: 13px 14px;
    }

    #hotellux-concierge .hl-chat-intro h2 {
        font-size: 18px;
    }

    #hotellux-concierge .hl-chat-intro p {
        font-size: 10px;
    }

    #hotellux-concierge .hl-welcome-content {
        padding: 14px 12px;
    }

    #hotellux-concierge .hl-suggestion {
        min-height: 46px;
        padding: 8px 9px;
    }

    #hotellux-concierge .hl-concierge-composer {
        padding: 9px 10px;
    }

    #hotellux-concierge .hl-chat-messages {
        padding: 12px 10px;
    }

    #hotellux-concierge .hl-message {
        max-width: 92%;
    }

    #hotellux-concierge .hl-markdown-table {
        font-size: 9px;
    }

    #hotellux-concierge .hl-markdown-table th,
    #hotellux-concierge .hl-markdown-table td {
        padding: 7px 8px;
    }

    #hotellux-concierge .hl-history-header {
        padding: 13px;
    }

    #hotellux-concierge .hl-history-list {
        padding: 9px;
    }

}

/* SMALL MOBILE */

@media (max-width: 360px) {

    #hotellux-concierge .hl-concierge-panel {
        right: 8px;
        bottom: 76px;
        width: calc(100vw - 16px);
        height: min(530px, calc(100dvh - 92px));
        min-height: 320px;
        max-height: calc(100dvh - 85px);
    }

    #hotellux-concierge .hl-brand-details strong {
        font-size: 14px;
    }

    #hotellux-concierge .hl-chat-intro h2 {
        font-size: 17px;
    }

    #hotellux-concierge .hl-suggestion {
        gap: 8px;
        font-size: 9.5px;
    }

    #hotellux-concierge .hl-header-actions {
        gap: 4px;
    }

    #hotellux-concierge .hl-header-button {
        width: 31px;
        height: 31px;
        padding: 7px;
    }

}

/* SHORT MOBILE */

@media (max-width: 480px) and (max-height: 550px) {

    #hotellux-concierge .hl-concierge-panel {
        height: calc(100dvh - 90px);
        min-height: 280px;
        max-height: calc(100dvh - 85px);
        bottom: 74px;
    }

    #hotellux-concierge .hl-chat-intro {
        padding-top: 9px;
        padding-bottom: 9px;
    }

    #hotellux-concierge .hl-welcome-content {
        padding-top: 10px;
        padding-bottom: 10px;
    }

    #hotellux-concierge .hl-concierge-composer {
        padding-top: 7px;
        padding-bottom: 7px;
    }

}

/* REDUCED MOTION */

@media (prefers-reduced-motion: reduce) {

    #hotellux-concierge *,
    #hotellux-concierge *::before,
    #hotellux-concierge *::after {
        animation-duration: .01ms !important;
        animation-iteration-count: 1 !important;
        transition-duration: .01ms !important;
    }

}

</style>


<script>
(function () {

    'use strict';

    const root = document.getElementById('hotellux-concierge');

    if (!root || root.dataset.initialized === 'true') {
        return;
    }

    root.dataset.initialized = 'true';

    /*
     * These values are generated by PHP using the active session.
     * Do not determine authentication mode from browser input.
     */
    const AI_MODE = <?= json_encode(
        $aiWidgetMode,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
    ) ?>;

    const API_URL = <?= json_encode(
        $aiWidgetApiUrl,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
    ) ?>;

    const HISTORY_API_URL = <?= json_encode(
        $aiWidgetHistoryUrl,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
    ) ?>;

    /*
     * A different storage key is generated for each authenticated
     * account and mode. This prevents restoring another user's chat.
     */
    const CONVERSATION_STORAGE_KEY = <?= json_encode(
        $aiWidgetStorageKey,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
    ) ?>;

    const launcher = root.querySelector('#hlConciergeLauncher');
    const panel = root.querySelector('#hlConciergePanel');

    const closeButton = root.querySelector('#hlCloseConcierge');
    const newConversationButton = root.querySelector('#hlNewConversation');

    const historyButton = root.querySelector('#hlHistoryButton');
    const historyPanel = root.querySelector('#hlHistoryPanel');
    const historyCloseButton = root.querySelector('#hlHistoryClose');
    const historyList = root.querySelector('#hlHistoryList');
    const historyNewChatButton = root.querySelector('#hlHistoryNewChat');

    const form = root.querySelector('#hlConciergeForm');
    const input = root.querySelector('#hlConciergeInput');
    const sendButton = root.querySelector('#hlSendButton');

    const body = root.querySelector('#hlConciergeBody');
    const messagesContainer = root.querySelector('#hlChatMessages');
    const welcomeContent = root.querySelector('#hlWelcomeContent');

    const typingArea = root.querySelector('#hlTypingArea');
    const errorMessage = root.querySelector('#hlErrorMessage');

    let csrfToken = null;
    let conversationId = null;

    let initializationPromise = null;
    let historyRequestPromise = null;
    let continuityPromise = null;

    let continuityRestored = false;
    let isSending = false;
    let isLoadingHistory = false;
    let isOpen = false;

    /*
     * Retains an uncertain request so a retry of the same message
     * can reuse the same request_id.
     */
    let pendingRequest = null;


    /* =====================================================
       REQUEST ID GENERATION
    ===================================================== */

    function generateRequestId() {

        if (
            window.crypto &&
            typeof window.crypto.randomUUID === 'function'
        ) {
            return window.crypto.randomUUID();
        }

        if (
            window.crypto &&
            typeof window.crypto.getRandomValues === 'function'
        ) {

            const bytes = new Uint8Array(16);

            window.crypto.getRandomValues(bytes);

            bytes[6] = (bytes[6] & 0x0f) | 0x40;
            bytes[8] = (bytes[8] & 0x3f) | 0x80;

            const hex = Array.from(bytes, function (byte) {
                return byte.toString(16).padStart(2, '0');
            }).join('');

            return (
                hex.slice(0, 8) + '-' +
                hex.slice(8, 12) + '-' +
                hex.slice(12, 16) + '-' +
                hex.slice(16, 20) + '-' +
                hex.slice(20)
            );

        }

        throw new Error(
            'Secure request ID generation is unavailable in this browser.'
        );

    }


    /* =====================================================
       SAFE MARKDOWN INLINE RENDERER
    ===================================================== */

    function appendInlineMarkdown(container, text) {

        const source = String(text || '');

        const pattern =
            /\[([^\]]+)\]\((https?:\/\/[^\s)]+|mailto:[^\s)]+)\)|\*\*(.+?)\*\*|__(.+?)__|`([^`]+)`|\*([^*\n]+)\*|https?:\/\/[^\s<]+/g;

        let lastIndex = 0;
        let match;

        while ((match = pattern.exec(source)) !== null) {

            if (match.index > lastIndex) {
                container.appendChild(
                    document.createTextNode(source.slice(lastIndex, match.index))
                );
            }

            const token = match[0];

            if (match[1] !== undefined) {

                const linkText = match[1];
                const rawUrl = match[2];

                try {

                    const url = new URL(rawUrl);

                    if (
                        url.protocol === 'https:' ||
                        url.protocol === 'http:' ||
                        url.protocol === 'mailto:'
                    ) {

                        const anchor = document.createElement('a');

                        anchor.textContent = linkText;
                        anchor.href = url.href;

                        if (
                            url.protocol === 'http:' ||
                            url.protocol === 'https:'
                        ) {
                            anchor.target = '_blank';
                            anchor.rel = 'noopener noreferrer';
                        }

                        container.appendChild(anchor);

                    } else {

                        container.appendChild(
                            document.createTextNode(linkText)
                        );

                    }

                } catch (error) {

                    container.appendChild(
                        document.createTextNode(linkText)
                    );

                }

            }

            else if (
                match[3] !== undefined ||
                match[4] !== undefined
            ) {

                const strong = document.createElement('strong');

                appendInlineMarkdown(
                    strong,
                    match[3] !== undefined ? match[3] : match[4]
                );

                container.appendChild(strong);

            }

            else if (match[5] !== undefined) {

                const code = document.createElement('code');

                code.textContent = match[5];

                container.appendChild(code);

            }

            else if (match[6] !== undefined) {

                const italic = document.createElement('em');

                appendInlineMarkdown(italic, match[6]);

                container.appendChild(italic);

            }

            else {

                let rawUrl = token;
                let trailing = '';

                while (/[.,!?;:]$/.test(rawUrl)) {
                    trailing = rawUrl.slice(-1) + trailing;
                    rawUrl = rawUrl.slice(0, -1);
                }

                try {

                    const url = new URL(rawUrl);

                    if (
                        url.protocol === 'https:' ||
                        url.protocol === 'http:'
                    ) {

                        const anchor = document.createElement('a');

                        anchor.textContent = rawUrl;
                        anchor.href = url.href;
                        anchor.target = '_blank';
                        anchor.rel = 'noopener noreferrer';

                        container.appendChild(anchor);

                    } else {

                        container.appendChild(
                            document.createTextNode(rawUrl)
                        );

                    }

                } catch (error) {

                    container.appendChild(
                        document.createTextNode(rawUrl)
                    );

                }

                if (trailing) {
                    container.appendChild(
                        document.createTextNode(trailing)
                    );
                }

            }

            lastIndex = pattern.lastIndex;

        }

        if (lastIndex < source.length) {
            container.appendChild(
                document.createTextNode(source.slice(lastIndex))
            );
        }

    }


    /* =====================================================
       MARKDOWN TABLE HELPERS
    ===================================================== */

    function parseMarkdownTableRow(line) {

        let value = line.trim();

        if (value.startsWith('|')) {
            value = value.slice(1);
        }

        if (value.endsWith('|')) {
            value = value.slice(0, -1);
        }

        return value.split('|').map(function (cell) {
            return cell.trim().replace(/\\\|/g, '|');
        });

    }


    function isMarkdownTableSeparator(line) {

        return /^\s*\|?\s*:?-{3,}:?\s*(\|\s*:?-{3,}:?\s*)+\|?\s*$/.test(line);

    }


    function renderMarkdownTable(lines, startIndex) {

        const headers = parseMarkdownTableRow(lines[startIndex]);

        const table = document.createElement('table');
        table.className = 'hl-markdown-table';

        const thead = document.createElement('thead');
        const headerRow = document.createElement('tr');

        headers.forEach(function (header) {

            const th = document.createElement('th');

            appendInlineMarkdown(th, header);

            headerRow.appendChild(th);

        });

        thead.appendChild(headerRow);
        table.appendChild(thead);

        const tbody = document.createElement('tbody');

        let index = startIndex + 2;

        while (
            index < lines.length &&
            lines[index].includes('|') &&
            lines[index].trim() !== ''
        ) {

            const cells = parseMarkdownTableRow(lines[index]);
            const row = document.createElement('tr');

            headers.forEach(function (_, cellIndex) {

                const td = document.createElement('td');

                appendInlineMarkdown(td, cells[cellIndex] || '');

                row.appendChild(td);

            });

            tbody.appendChild(row);
            index++;

        }

        table.appendChild(tbody);

        const wrapper = document.createElement('div');
        wrapper.className = 'hl-markdown-table-wrap';
        wrapper.appendChild(table);

        return {
            element: wrapper,
            nextIndex: index
        };

    }


    /* =====================================================
       MARKDOWN BLOCK DETECTION
    ===================================================== */

    function isMarkdownBlockStart(lines, index) {

        const line = lines[index] || '';

        return (
            /^\s{0,3}#{1,4}\s/.test(line) ||
            /^\s*[-*_]{3,}\s*$/.test(line) ||
            /^\s*[-*+]\s+/.test(line) ||
            /^\s*\d+[.)]\s+/.test(line) ||
            /^\s*>\s?/.test(line) ||
            /^\s*```/.test(line) ||
            (
                index + 1 < lines.length &&
                line.includes('|') &&
                isMarkdownTableSeparator(lines[index + 1])
            )
        );

    }


    /* =====================================================
       COMPLETE MARKDOWN RENDERER
    ===================================================== */

    function renderMarkdown(message) {

        const container = document.createElement('div');
        container.className = 'hl-markdown-content';

        const lines = String(message || '')
            .replace(/\r\n?/g, '\n')
            .split('\n');

        let index = 0;

        while (index < lines.length) {

            const line = lines[index];

            if (!line.trim()) {
                index++;
                continue;
            }

            if (/^\s*```/.test(line)) {

                index++;

                const codeLines = [];

                while (
                    index < lines.length &&
                    !/^\s*```/.test(lines[index])
                ) {
                    codeLines.push(lines[index]);
                    index++;
                }

                if (index < lines.length) {
                    index++;
                }

                const pre = document.createElement('pre');
                const code = document.createElement('code');

                pre.className = 'hl-code-block';
                code.textContent = codeLines.join('\n');

                pre.appendChild(code);
                container.appendChild(pre);

                continue;

            }

            const headingMatch = line.match(
                /^\s{0,3}(#{1,4})\s+(.+)$/
            );

            if (headingMatch) {

                const level = headingMatch[1].length;
                const heading = document.createElement('h' + level);

                appendInlineMarkdown(heading, headingMatch[2]);

                container.appendChild(heading);
                index++;

                continue;

            }

            if (/^\s*[-*_]{3,}\s*$/.test(line)) {

                container.appendChild(document.createElement('hr'));
                index++;

                continue;

            }

            if (
                index + 1 < lines.length &&
                line.includes('|') &&
                isMarkdownTableSeparator(lines[index + 1])
            ) {

                const result = renderMarkdownTable(lines, index);

                container.appendChild(result.element);
                index = result.nextIndex;

                continue;

            }

            if (/^\s*[-*+]\s+/.test(line)) {

                const list = document.createElement('ul');

                while (
                    index < lines.length &&
                    /^\s*[-*+]\s+/.test(lines[index])
                ) {

                    const item = document.createElement('li');

                    appendInlineMarkdown(
                        item,
                        lines[index].replace(/^\s*[-*+]\s+/, '')
                    );

                    list.appendChild(item);
                    index++;

                }

                container.appendChild(list);

                continue;

            }

            if (/^\s*\d+[.)]\s+/.test(line)) {

                const list = document.createElement('ol');

                while (
                    index < lines.length &&
                    /^\s*\d+[.)]\s+/.test(lines[index])
                ) {

                    const item = document.createElement('li');

                    appendInlineMarkdown(
                        item,
                        lines[index].replace(/^\s*\d+[.)]\s+/, '')
                    );

                    list.appendChild(item);
                    index++;

                }

                container.appendChild(list);

                continue;

            }

            if (/^\s*>\s?/.test(line)) {

                const quote = document.createElement('blockquote');

                while (
                    index < lines.length &&
                    /^\s*>\s?/.test(lines[index])
                ) {

                    const paragraph = document.createElement('p');

                    appendInlineMarkdown(
                        paragraph,
                        lines[index].replace(/^\s*>\s?/, '')
                    );

                    quote.appendChild(paragraph);
                    index++;

                }

                container.appendChild(quote);

                continue;

            }

            const paragraphLines = [];

            while (
                index < lines.length &&
                lines[index].trim() !== '' &&
                !isMarkdownBlockStart(lines, index)
            ) {

                paragraphLines.push(lines[index]);
                index++;

            }

            if (paragraphLines.length === 0) {
                paragraphLines.push(lines[index]);
                index++;
            }

            const paragraph = document.createElement('p');

            appendInlineMarkdown(
                paragraph,
                paragraphLines.join(' ')
            );

            container.appendChild(paragraph);

        }

        return container;

    }


    /* =====================================================
       CONVERSATION CONTINUITY STORAGE
    ===================================================== */

    function saveActiveConversation(id) {

        const validId = Number(id);

        if (
            !Number.isSafeInteger(validId) ||
            validId <= 0
        ) {
            return;
        }

        try {

            sessionStorage.setItem(
                CONVERSATION_STORAGE_KEY,
                String(validId)
            );

        } catch (error) {

            console.warn(
                'Unable to save active conversation.'
            );

        }

    }


    function clearActiveConversation() {

        try {

            sessionStorage.removeItem(
                CONVERSATION_STORAGE_KEY
            );

        } catch (error) {

            console.warn(
                'Unable to clear active conversation.'
            );

        }

    }


    async function restoreSavedConversation() {

        let savedValue;

        try {

            savedValue = sessionStorage.getItem(
                CONVERSATION_STORAGE_KEY
            );

        } catch (error) {

            return;

        }

        if (
            !savedValue ||
            !/^[1-9]\d*$/.test(savedValue)
        ) {
            return;
        }

        const savedId = Number(savedValue);

        if (
            !Number.isSafeInteger(savedId) ||
            savedId <= 0
        ) {
            clearActiveConversation();
            return;
        }

        try {

            const url = HISTORY_API_URL +
                '?conversation_id=' +
                encodeURIComponent(String(savedId));

            const response = await fetch(url, {

                method: 'GET',

                credentials: 'same-origin',

                headers: {
                    'Accept': 'application/json'
                },

                cache: 'no-store'

            });

            const data = await response.json();

            if (
                !response.ok ||
                !data.success ||
                !Array.isArray(data.messages) ||
                Number(data.conversation_id) !== savedId
            ) {

                if (response.status === 403 || response.status === 404) {
                    clearActiveConversation();
                }

                return;

            }

            const validMessages = data.messages.filter(function (message) {

                return (
                    message &&
                    (
                        message.role === 'user' ||
                        message.role === 'assistant'
                    ) &&
                    typeof message.content === 'string'
                );

            });

            conversationId = savedId;

            messagesContainer.replaceChildren();

            welcomeContent.style.display =
                validMessages.length > 0 ? 'none' : '';

            validMessages.forEach(function (message) {

                createMessage(
                    message.content,
                    message.role
                );

            });

            scrollToBottom();

        } catch (error) {

            console.warn(
                'Unable to restore previous conversation.'
            );

        }

    }


    /* =====================================================
       OPEN / CLOSE
    ===================================================== */

    async function openConcierge() {

        isOpen = true;

        panel.classList.add('hl-open');
        panel.setAttribute('aria-hidden', 'false');
        launcher.setAttribute('aria-expanded', 'true');

        try {

            await initializeChat();

            if (!continuityRestored) {

                if (!continuityPromise) {

                    continuityPromise = restoreSavedConversation()
                        .finally(function () {

                            continuityRestored = true;
                            continuityPromise = null;

                        });

                }

                await continuityPromise;

            }

        } catch (error) {

            showError(
                error.message ||
                'Unable to initialize the concierge.'
            );

        }

        if (isOpen) {

            window.setTimeout(function () {
                input.focus();
            }, 180);

        }

    }


    function closeConcierge() {

        isOpen = false;

        panel.classList.remove('hl-open');
        panel.setAttribute('aria-hidden', 'true');
        launcher.setAttribute('aria-expanded', 'false');

        closeHistory();

        launcher.focus();

    }


    launcher.addEventListener('click', function () {

        if (isOpen) {
            closeConcierge();
        } else {
            openConcierge();
        }

    });

    closeButton.addEventListener('click', closeConcierge);


    /* =====================================================
       CSRF INITIALIZATION
    ===================================================== */

    async function initializeChat() {

        if (csrfToken) {
            return csrfToken;
        }

        if (initializationPromise) {
            return initializationPromise;
        }

        initializationPromise = (async function () {

            try {

                const response = await fetch(API_URL, {

                    method: 'GET',

                    credentials: 'same-origin',

                    headers: {
                        'Accept': 'application/json'
                    },

                    cache: 'no-store'

                });

                const data = await response.json();

                if (
                    !response.ok ||
                    !data.success ||
                    !data.csrf_token
                ) {

                    throw new Error(
                        data.message ||
                        'Unable to initialize the concierge.'
                    );

                }

                /*
                 * The API's detected mode should match the PHP mode
                 * used to generate this widget.
                 */
                if (
                    data.mode &&
                    data.mode !== AI_MODE
                ) {
                    throw new Error(
                        'Your AI session changed. Please refresh the page and try again.'
                    );
                }

                csrfToken = data.csrf_token;

                return csrfToken;

            } catch (error) {

                csrfToken = null;

                throw error;

            } finally {

                initializationPromise = null;

            }

        })();

        return initializationPromise;

    }


    /* =====================================================
       UI HELPERS
    ===================================================== */

    function showError(message) {

        errorMessage.textContent = message;
        errorMessage.hidden = false;

    }


    function hideError() {

        errorMessage.textContent = '';
        errorMessage.hidden = true;

    }


    function showTyping(show) {

        typingArea.hidden = !show;
        scrollToBottom();

    }


    function scrollToBottom() {

        body.scrollTop = body.scrollHeight;

    }


    function createMessage(message, type) {

        const wrapper = document.createElement('div');
        wrapper.className = 'hl-message hl-' + type;

        const label = document.createElement('div');
        label.className = 'hl-message-label';
        label.textContent = type === 'user' ? 'YOU' : 'HOTELLUX AI';

        const bubble = document.createElement('div');
        bubble.className = 'hl-message-bubble';

        if (type === 'assistant') {

            bubble.appendChild(
                renderMarkdown(message)
            );

        } else {

            bubble.textContent = message;

        }

        wrapper.appendChild(label);
        wrapper.appendChild(bubble);

        messagesContainer.appendChild(wrapper);

        scrollToBottom();

        return wrapper;

    }


    function showConversation() {

        welcomeContent.style.display = 'none';

    }


    function resetConversationUI() {

        messagesContainer.replaceChildren();

        welcomeContent.style.display = '';

        conversationId = null;

        /*
         * A new conversation is a new logical context.
         * Do not reuse a failed request from the old chat.
         */
        pendingRequest = null;

        clearActiveConversation();

        hideError();
        showTyping(false);

        input.value = '';
        input.style.height = 'auto';

        scrollToBottom();

    }


    /* =====================================================
       HISTORY HELPERS
    ===================================================== */

    function openHistory() {

        if (isSending || isLoadingHistory) {
            return;
        }

        historyPanel.hidden = false;

        historyButton.setAttribute('aria-expanded', 'true');

        loadConversationList();

    }


    function closeHistory() {

        historyPanel.hidden = true;

        historyButton.setAttribute('aria-expanded', 'false');

    }


    function setHistoryMessage(message, type) {

        historyList.replaceChildren();

        const element = document.createElement('div');

        element.className = type || 'hl-history-loading';
        element.textContent = message;

        historyList.appendChild(element);

    }


    function formatHistoryDate(value) {

        if (!value || typeof value !== 'string') {
            return '';
        }

        const match = value.match(
            /^(\d{4})-(\d{2})-(\d{2})\s+(\d{2}):(\d{2})/
        );

        if (!match) {
            return value;
        }

        return (
            match[3] + '/' +
            match[2] + '/' +
            match[1] + ' · ' +
            match[4] + ':' +
            match[5]
        );

    }


    function createHistoryItem(conversation) {

        const button = document.createElement('button');

        button.type = 'button';
        button.className = 'hl-history-item';

        const icon = document.createElement('span');
        icon.className = 'hl-history-item-icon';

        const iconSvg = document.createElementNS(
            'http://www.w3.org/2000/svg',
            'svg'
        );

        iconSvg.setAttribute('viewBox', '0 0 24 24');
        iconSvg.setAttribute('fill', 'none');
        iconSvg.setAttribute('aria-hidden', 'true');

        const iconPath1 = document.createElementNS(
            'http://www.w3.org/2000/svg',
            'path'
        );

        iconPath1.setAttribute('d', 'M5 4.5H19V19.5H5Z');
        iconPath1.setAttribute('stroke', 'currentColor');
        iconPath1.setAttribute('stroke-width', '1.6');
        iconPath1.setAttribute('stroke-linejoin', 'round');

        const iconPath2 = document.createElementNS(
            'http://www.w3.org/2000/svg',
            'path'
        );

        iconPath2.setAttribute('d', 'M8 9H16M8 12H16M8 15H13');
        iconPath2.setAttribute('stroke', 'currentColor');
        iconPath2.setAttribute('stroke-width', '1.6');
        iconPath2.setAttribute('stroke-linecap', 'round');

        iconSvg.appendChild(iconPath1);
        iconSvg.appendChild(iconPath2);
        icon.appendChild(iconSvg);

        const content = document.createElement('span');
        content.className = 'hl-history-item-content';

        const title = document.createElement('span');
        title.className = 'hl-history-item-title';

        title.textContent =
            String(conversation.title || 'New Conversation');

        const meta = document.createElement('span');
        meta.className = 'hl-history-item-meta';

        const date = document.createElement('span');

        date.textContent = formatHistoryDate(
            conversation.updated_at || conversation.created_at
        );

        const count = document.createElement('span');

        const messageCount = Number(conversation.message_count || 0);

        count.textContent =
            messageCount + (messageCount === 1 ? ' message' : ' messages');

        meta.appendChild(date);
        meta.appendChild(count);

        content.appendChild(title);
        content.appendChild(meta);

        const arrow = document.createElement('span');
        arrow.className = 'hl-history-item-arrow';
        arrow.textContent = '›';

        button.appendChild(icon);
        button.appendChild(content);
        button.appendChild(arrow);

        button.addEventListener('click', function () {

            const id = Number(conversation.id);

            if (
                !Number.isSafeInteger(id) ||
                id <= 0
            ) {

                showError('Invalid conversation selected.');

                return;

            }

            restoreConversation(id, button);

        });

        return button;

    }


    /* =====================================================
       LOAD CONVERSATION LIST
    ===================================================== */

    async function loadConversationList() {

        if (historyRequestPromise) {
            return historyRequestPromise;
        }

        setHistoryMessage('Loading conversations...');

        historyRequestPromise = (async function () {

            try {

                const response = await fetch(HISTORY_API_URL, {

                    method: 'GET',

                    credentials: 'same-origin',

                    headers: {
                        'Accept': 'application/json'
                    },

                    cache: 'no-store'

                });

                const data = await response.json();

                if (!response.ok || !data.success) {

                    throw new Error(
                        data.message ||
                        'Unable to load conversation history.'
                    );

                }

                /*
                 * Guard against an unexpected API/session mode.
                 * The history API must determine the owner from
                 * the authenticated PHP session.
                 */
                if (
                    data.mode &&
                    data.mode !== AI_MODE
                ) {
                    throw new Error(
                        'Your AI session changed. Please refresh the page.'
                    );
                }

                const conversations = Array.isArray(data.conversations)
                    ? data.conversations
                    : [];

                historyList.replaceChildren();

                if (conversations.length === 0) {

                    const empty = document.createElement('div');
                    empty.className = 'hl-history-empty';

                    const heading = document.createElement('strong');
                    heading.textContent = 'No conversations yet';

                    const description = document.createElement('span');

                    description.textContent =
                        'Your previous conversations will appear here after you chat with HotelLux AI.';

                    empty.appendChild(heading);
                    empty.appendChild(description);

                    historyList.appendChild(empty);

                    return;

                }

                conversations.forEach(function (conversation) {

                    historyList.appendChild(
                        createHistoryItem(conversation)
                    );

                });

            } catch (error) {

                setHistoryMessage(
                    error.message ||
                    'Unable to load conversation history.',
                    'hl-history-error'
                );

            } finally {

                historyRequestPromise = null;

            }

        })();

        return historyRequestPromise;

    }


    /* =====================================================
       RESTORE PREVIOUS CONVERSATION
    ===================================================== */

    async function restoreConversation(id, selectedButton) {

        if (isSending || isLoadingHistory) {
            return;
        }

        isLoadingHistory = true;

        if (selectedButton) {
            selectedButton.disabled = true;
        }

        setHistoryMessage('Restoring conversation...');

        hideError();

        try {

            const url = HISTORY_API_URL +
                '?conversation_id=' +
                encodeURIComponent(String(id));

            const response = await fetch(url, {

                method: 'GET',

                credentials: 'same-origin',

                headers: {
                    'Accept': 'application/json'
                },

                cache: 'no-store'

            });

            const data = await response.json();

            if (
                !response.ok ||
                !data.success ||
                !Array.isArray(data.messages)
            ) {

                throw new Error(
                    data.message ||
                    'Unable to restore this conversation.'
                );

            }

            if (
                data.mode &&
                data.mode !== AI_MODE
            ) {
                throw new Error(
                    'Your AI session changed. Please refresh the page.'
                );
            }

            const returnedId = Number(data.conversation_id);

            if (
                !Number.isSafeInteger(returnedId) ||
                returnedId !== id
            ) {

                throw new Error(
                    'Conversation verification failed.'
                );

            }

            const validMessages = data.messages.filter(function (message) {

                return (
                    message &&
                    (
                        message.role === 'user' ||
                        message.role === 'assistant'
                    ) &&
                    typeof message.content === 'string' &&
                    message.content.trim() !== ''
                );

            });

            conversationId = returnedId;

            saveActiveConversation(returnedId);

            /*
             * A restored conversation must not inherit a retry
             * from a different conversation.
             */
            pendingRequest = null;

            messagesContainer.replaceChildren();

            welcomeContent.style.display = 'none';

            validMessages.forEach(function (message) {

                createMessage(
                    message.content,
                    message.role
                );

            });

            if (validMessages.length === 0) {

                const empty = document.createElement('div');
                empty.className = 'hl-history-empty';

                empty.textContent =
                    'This conversation has no messages yet.';

                messagesContainer.appendChild(empty);

            }

            closeHistory();

            hideError();

            scrollToBottom();

            input.focus();

        } catch (error) {

            setHistoryMessage(
                error.message ||
                'Unable to restore this conversation.',
                'hl-history-error'
            );

        } finally {

            isLoadingHistory = false;

            if (selectedButton) {
                selectedButton.disabled = false;
            }

        }

    }


    /* =====================================================
       HISTORY BUTTON EVENTS
    ===================================================== */

    historyButton.addEventListener('click', function () {

        if (historyPanel.hidden) {
            openHistory();
        } else {
            closeHistory();
        }

    });


    historyCloseButton.addEventListener('click', closeHistory);


    historyNewChatButton.addEventListener('click', function () {

        if (isSending || isLoadingHistory) {
            return;
        }

        resetConversationUI();

        closeHistory();

        input.focus();

    });


    /* =====================================================
       SEND MESSAGE
    ===================================================== */

    async function sendMessage(message) {

        const cleanMessage = String(message || '').trim();

        if (
            !cleanMessage ||
            isSending ||
            isLoadingHistory
        ) {
            return;
        }

        if (cleanMessage.length > 4000) {

            showError(
                'Your message is too long. Please keep it under 4,000 characters.'
            );

            return;

        }

        closeHistory();

        isSending = true;

        sendButton.disabled = true;
        input.disabled = true;

        hideError();

        showConversation();

        /*
         * If the exact same message is retried after an uncertain
         * network result, reuse the original request ID.
         *
         * A different message gets a new request ID.
         */
        let request;

        if (
            pendingRequest &&
            pendingRequest.message === cleanMessage
        ) {

            request = pendingRequest;

        } else {

            request = {
                request_id: generateRequestId(),
                message: cleanMessage,
                displayed: false
            };

            pendingRequest = request;

        }

        /*
         * Do not create another user bubble when retrying
         * the same logical request.
         */
        if (!request.displayed) {

            createMessage(cleanMessage, 'user');

            request.displayed = true;

        }

        input.value = '';
        input.style.height = 'auto';

        showTyping(true);

        try {

            await initializeChat();

            const payload = {
                request_id: request.request_id,
                message: cleanMessage,
                conversation_id: conversationId
            };

            const response = await fetch(API_URL, {

                method: 'POST',

                credentials: 'same-origin',

                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },

                body: JSON.stringify(payload)

            });

            let data;

            try {

                data = await response.json();

            } catch (parseError) {

                throw new Error(
                    'The server returned an invalid response. You can retry your message.'
                );

            }

            if (!response.ok || !data.success) {

                if (response.status === 403) {
                    csrfToken = null;
                }

                throw new Error(
                    data.message ||
                    'The concierge could not process your request. You can retry your message.'
                );

            }

            if (
                data.mode &&
                data.mode !== AI_MODE
            ) {
                throw new Error(
                    'The server returned a different AI session mode. Please refresh the page.'
                );
            }

            if (data.conversation_id) {

                const returnedConversationId =
                    Number(data.conversation_id);

                if (
                    Number.isSafeInteger(returnedConversationId) &&
                    returnedConversationId > 0
                ) {

                    conversationId = returnedConversationId;

                    saveActiveConversation(conversationId);

                }

            }

            const assistantMessage = data.message || '';

            if (assistantMessage) {

                createMessage(
                    assistantMessage,
                    'assistant'
                );

            } else {

                createMessage(
                    'I am sorry, but I could not generate a response. Please try again.',
                    'assistant'
                );

            }

            /*
             * The request completed successfully.
             * A future message must receive a new request ID.
             */
            if (
                pendingRequest &&
                pendingRequest.request_id === request.request_id
            ) {
                pendingRequest = null;
            }

        } catch (error) {

            /*
             * Keep the request object so a retry of the same
             * message can reuse the same request_id.
             */
            input.value = cleanMessage;
            input.style.height = 'auto';

            showError(
                (error.message ||
                'Something went wrong. Please try again.') +
                ' Your message is available in the input box.'
            );

        } finally {

            showTyping(false);

            isSending = false;

            sendButton.disabled = false;
            input.disabled = false;

            if (isOpen) {
                input.focus();
            }

            scrollToBottom();

        }

    }


    /* =====================================================
       FORM SUBMISSION
    ===================================================== */

    form.addEventListener('submit', function (event) {

        event.preventDefault();

        sendMessage(input.value);

    });


    input.addEventListener('keydown', function (event) {

        if (
            event.key === 'Enter' &&
            !event.shiftKey
        ) {

            event.preventDefault();

            if (!isSending && !isLoadingHistory) {
                form.requestSubmit();
            }

        }

    });


    /* =====================================================
       TEXTAREA AUTO RESIZE
    ===================================================== */

    input.addEventListener('input', function () {

        input.style.height = 'auto';

        input.style.height =
            Math.min(input.scrollHeight, 100) + 'px';

    });


    /* =====================================================
       QUICK SUGGESTIONS
    ===================================================== */

    root.querySelectorAll('.hl-suggestion').forEach(function (button) {

        button.addEventListener('click', function () {

            const message = button.getAttribute('data-message');

            if (message) {
                sendMessage(message);
            }

        });

    });


    /* =====================================================
       NEW CONVERSATION
    ===================================================== */

    newConversationButton.addEventListener('click', function () {

        if (isSending || isLoadingHistory) {
            return;
        }

        resetConversationUI();

        closeHistory();

        input.focus();

    });


    /* =====================================================
       ESCAPE KEY
    ===================================================== */

    document.addEventListener('keydown', function (event) {

        if (!isOpen || event.key !== 'Escape') {
            return;
        }

        if (!historyPanel.hidden) {

            closeHistory();

            historyButton.focus();

            return;

        }

        closeConcierge();

    });

})();
</script>
