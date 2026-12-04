<?php
declare(strict_types=1);

$pageTitle = 'My Messages | HotelLux';

require_once __DIR__ . '/includes/config.php';

/* =========================================
   CUSTOMER AUTHENTICATION
========================================= */

$userId = (int)($_SESSION['user_id'] ?? 0);

if ($userId <= 0) {
    header('Location: /hotel-booking/auth/login.php');
    exit;
}

/* =========================================
   DATABASE CONNECTION
========================================= */

if (!isset($conn) || !($conn instanceof mysqli)) {
    http_response_code(500);
    exit('Unable to connect to the database.');
}

/* =========================================
   MARK CUSTOMER REPLIES AS READ
========================================= */

$readStmt = $conn->prepare("
    UPDATE contact_replies cr
    INNER JOIN contact_messages cm
        ON cm.id = cr.contact_message_id
    SET cr.read_at = NOW()
    WHERE cm.customer_id = ?
      AND cr.read_at IS NULL
");

if (!$readStmt) {
    error_log('HotelLux mark replies as read error: ' . $conn->error);
    http_response_code(500);
    exit('Unable to update your message status.');
}

$readStmt->bind_param('i', $userId);

if (!$readStmt->execute()) {
    error_log('HotelLux mark replies execution error: ' . $readStmt->error);
    $readStmt->close();

    http_response_code(500);
    exit('Unable to update your message status.');
}

$readStmt->close();

/* =========================================
   FETCH CUSTOMER MESSAGES
========================================= */

$messages = [];

$messageStmt = $conn->prepare("
    SELECT
        id,
        subject,
        message,
        status,
        created_at,
        updated_at
    FROM contact_messages
    WHERE customer_id = ?
    ORDER BY created_at DESC
");

if (!$messageStmt) {
    error_log('HotelLux My Messages query error: ' . $conn->error);
    http_response_code(500);
    exit('Unable to load your messages right now.');
}

$messageStmt->bind_param('i', $userId);

if (!$messageStmt->execute()) {
    error_log('HotelLux My Messages execution error: ' . $messageStmt->error);
    $messageStmt->close();

    http_response_code(500);
    exit('Unable to load your messages right now.');
}

$result = $messageStmt->get_result();

while ($row = $result->fetch_assoc()) {
    $messages[] = $row;
}

$messageStmt->close();

/* =========================================
   FETCH REPLIES
========================================= */

$repliesByMessage = [];

if (!empty($messages)) {

    $replyStmt = $conn->prepare("
        SELECT
            contact_message_id,
            admin_name,
            reply_message,
            created_at,
            read_at
        FROM contact_replies
        WHERE contact_message_id = ?
        ORDER BY created_at ASC, id ASC
    ");

    if (!$replyStmt) {
        error_log('HotelLux My Messages reply query error: ' . $conn->error);
        http_response_code(500);
        exit('Unable to load your conversation history.');
    }

    foreach ($messages as $messageRow) {

        $messageId = (int)$messageRow['id'];

        $replyStmt->bind_param('i', $messageId);

        if (!$replyStmt->execute()) {
            error_log('HotelLux My Messages reply execution error: ' . $replyStmt->error);
            $replyStmt->close();

            http_response_code(500);
            exit('Unable to load your conversation history.');
        }

        $replyResult = $replyStmt->get_result();

        while ($reply = $replyResult->fetch_assoc()) {
            $repliesByMessage[$messageId][] = $reply;
        }
    }

    $replyStmt->close();
}

/* =========================================
   PAGE STATISTICS
========================================= */

$totalMessages = count($messages);
$repliedMessages = 0;
$pendingMessages = 0;
$totalReplies = 0;

foreach ($messages as $messageRow) {

    if (in_array($messageRow['status'], ['replied', 'closed'], true)) {
        $repliedMessages++;
    } else {
        $pendingMessages++;
    }

    $messageId = (int)$messageRow['id'];
    $totalReplies += count($repliesByMessage[$messageId] ?? []);
}

/* =========================================
   STATUS HELPERS
========================================= */

function hotelLuxMessageStatus(string $status): array
{
    switch ($status) {

        case 'new':
            return ['New', 'new'];

        case 'in_progress':
            return ['In Progress', 'progress'];

        case 'replied':
            return ['Replied', 'replied'];

        case 'closed':
            return ['Closed', 'closed'];

        default:
            return ['Pending', 'new'];
    }
}

function hotelLuxFormatDate(?string $date): string
{
    if (!$date) {
        return '—';
    }

    try {
        return (new DateTime($date))->format('d M Y, h:i A');
    } catch (Throwable $e) {
        return '—';
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<style>
/* =========================================
   HOTEL LUX - PREMIUM CUSTOMER MESSAGE CENTER
========================================= */

.message-page {
    min-height: 80vh;
    padding: 54px 0 85px;
    background: #f7f7fb;
}

.message-container {
    width: min(1120px, calc(100% - 40px));
    margin: 0 auto;
}

/* PAGE HEADING */

.message-heading {
    margin-bottom: 32px;
}

.message-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    margin-bottom: 13px;
    color: #7955b5;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 2px;
    text-transform: uppercase;
}

.message-eyebrow::before {
    content: "";
    width: 23px;
    height: 2px;
    border-radius: 4px;
    background: #7955b5;
}

.message-heading h1 {
    margin: 0 0 11px;
    color: #1e2435;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: clamp(32px, 4vw, 43px);
    font-weight: 600;
    letter-spacing: -.8px;
}

.message-heading p {
    max-width: 610px;
    margin: 0;
    color: #7d8292;
    font-size: 14px;
    line-height: 1.8;
}

/* STATISTICS */

.message-stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 17px;
    margin-bottom: 37px;
}

.message-stat {
    position: relative;
    overflow: hidden;
    min-height: 125px;
    padding: 23px 24px;
    border: 1px solid #eceaf2;
    border-radius: 13px;
    background: #fff;
    box-shadow: 0 4px 18px rgba(31, 26, 54, .025);
    transition: transform .2s ease, box-shadow .2s ease;
}

.message-stat:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 26px rgba(31, 26, 54, .06);
}

.stat-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 15px;
}

.stat-label {
    color: #818597;
    font-size: 12px;
    font-weight: 600;
}

.stat-icon {
    width: 34px;
    height: 34px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 9px;
    background: #f2eef9;
    color: #7955b5;
}

.stat-icon svg {
    width: 17px;
    height: 17px;
}

.message-stat strong {
    display: block;
    color: #25283b;
    font-size: 29px;
    font-weight: 800;
    line-height: 1;
    letter-spacing: -.7px;
}

/* TOOLBAR */

.message-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 19px;
}

.toolbar-title h2 {
    margin: 0 0 5px;
    color: #282b3c;
    font-size: 19px;
    font-weight: 800;
    letter-spacing: -.3px;
}

.toolbar-title p {
    margin: 0;
    color: #9295a3;
    font-size: 12px;
}

.new-message-btn {
    min-height: 43px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    padding: 0 17px;
    border: 1px solid #6846a5;
    border-radius: 8px;
    background: #6846a5;
    color: #fff !important;
    font-size: 12px;
    font-weight: 700;
    text-decoration: none !important;
    transition: background .2s ease, transform .2s ease;
}

.new-message-btn:hover {
    background: #513584;
    border-color: #513584;
    color: #fff !important;
    transform: translateY(-2px);
}

.new-message-btn svg {
    width: 16px;
    height: 16px;
}

/* MESSAGE CARDS */

.message-card {
    overflow: hidden;
    margin-bottom: 17px;
    border: 1px solid #eae8f0;
    border-radius: 13px;
    background: #fff;
    box-shadow: 0 4px 17px rgba(31, 26, 54, .025);
    transition: box-shadow .2s ease, border-color .2s ease;
}

.message-card:hover {
    border-color: #ded5ed;
    box-shadow: 0 9px 26px rgba(31, 26, 54, .055);
}

.message-card-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 20px;
    padding: 21px 24px;
    border-bottom: 1px solid #f0eef4;
}

.message-subject {
    margin: 0 0 9px;
    color: #292b3d;
    font-size: 15px;
    font-weight: 800;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

.message-meta {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 7px;
    color: #9396a4;
    font-size: 11px;
}

.meta-dot {
    color: #c3bfcd;
}

/* STATUS BADGES */

.message-status {
    flex-shrink: 0;
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 7px 11px;
    border-radius: 30px;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: .2px;
}

.message-status::before {
    content: "";
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: currentColor;
}

.status-new {
    background: #fff5e7;
    color: #a76d20;
}

.status-progress {
    background: #edf2ff;
    color: #4968b3;
}

.status-replied {
    background: #eaf7f0;
    color: #34845d;
}

.status-closed {
    background: #f0eef3;
    color: #797385;
}

/* CONVERSATION BODY */

.message-card-body {
    padding: 23px 24px 25px;
}

.conversation-label {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 11px;
    color: #8c8999;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.2px;
    text-transform: uppercase;
}

.conversation-label::before {
    content: "";
    width: 17px;
    height: 2px;
    border-radius: 3px;
    background: #b3a0d2;
}

.customer-message {
    padding: 16px 18px;
    border: 1px solid #eeebf4;
    border-radius: 9px;
    background: #faf9fc;
    color: #535568;
    font-size: 13px;
    line-height: 1.85;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

/* SUPPORT REPLIES */

.conversation-reply {
    position: relative;
    margin-top: 21px;
    padding: 17px 19px;
    border: 1px solid #e9e2f3;
    border-left: 3px solid #7955b5;
    border-radius: 9px;
    background: #fcfbfe;
}

.reply-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 9px;
    margin-bottom: 11px;
}

.reply-author {
    display: flex;
    align-items: center;
    gap: 9px;
    color: #67449e;
    font-size: 12px;
    font-weight: 800;
}

.reply-avatar {
    width: 27px;
    height: 27px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
    background: #eee7f8;
    color: #6948a0;
    font-size: 10px;
    font-weight: 800;
}

.reply-heading > span {
    color: #9692a1;
    font-size: 10px;
}

.reply-content {
    color: #525365;
    font-size: 13px;
    line-height: 1.85;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

/* WAITING MESSAGE */

.waiting-note {
    display: flex;
    align-items: flex-start;
    gap: 11px;
    margin-top: 19px;
    padding: 14px 16px;
    border: 1px solid #f1e8d7;
    border-radius: 9px;
    background: #fffaf2;
    color: #8c7043;
    font-size: 12px;
    line-height: 1.7;
}

.waiting-note svg {
    width: 17px;
    height: 17px;
    flex-shrink: 0;
    margin-top: 1px;
}

/* EMPTY STATE */

.empty-messages {
    padding: 65px 22px;
    border: 1px dashed #dcd5e8;
    border-radius: 13px;
    background: #fff;
    text-align: center;
}

.empty-icon {
    width: 64px;
    height: 64px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 19px;
    border-radius: 17px;
    background: #f2eef9;
    color: #7451ad;
}

.empty-icon svg {
    width: 27px;
    height: 27px;
}

.empty-messages h3 {
    margin: 0 0 9px;
    color: #292b3d;
    font-size: 19px;
    font-weight: 800;
}

.empty-messages p {
    max-width: 420px;
    margin: 0 auto 22px;
    color: #898b99;
    font-size: 12px;
    line-height: 1.8;
}

/* FOOTER NOTE */

.message-footer-note {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    margin-top: 28px;
    color: #9996a4;
    font-size: 11px;
    text-align: center;
}

.message-footer-note svg {
    width: 14px;
    height: 14px;
    color: #8d78ae;
}

/* RESPONSIVE */

@media (max-width: 700px) {

    .message-page {
        padding: 36px 0 60px;
    }

    .message-container {
        width: calc(100% - 30px);
    }

    .message-heading {
        margin-bottom: 25px;
    }

    .message-stats {
        grid-template-columns: 1fr;
        gap: 10px;
        margin-bottom: 30px;
    }

    .message-stat {
        min-height: auto;
        padding: 17px 19px;
    }

    .stat-top {
        margin-bottom: 11px;
    }

    .message-stat strong {
        font-size: 25px;
    }

    .message-toolbar {
        align-items: flex-start;
        flex-direction: column;
        gap: 14px;
    }

    .message-card-header {
        flex-direction: column;
        gap: 13px;
        padding: 18px;
    }

    .message-card-body {
        padding: 18px;
    }

    .conversation-reply {
        padding: 15px;
    }
}

@media (max-width: 380px) {

    .message-heading h1 {
        font-size: 30px;
    }

    .new-message-btn {
        width: 100%;
    }

    .reply-heading {
        align-items: flex-start;
        flex-direction: column;
    }
}
</style>

<main class="message-page">

    <div class="message-container">

        <!-- PAGE HEADING -->

        <header class="message-heading">

            <span class="message-eyebrow">
                Customer Support
            </span>

            <h1>My Messages</h1>

            <p>
                Your personal support centre. Review your enquiries,
                follow conversation updates and stay connected with
                the HotelLux team.
            </p>

        </header>


        <!-- STATISTICS -->

        <section class="message-stats" aria-label="Message statistics">

            <div class="message-stat">

                <div class="stat-top">

                    <span class="stat-label">Total Messages</span>

                    <span class="stat-icon">
                        <svg viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="1.8"
                             stroke-linecap="round" stroke-linejoin="round">
                            <path d="M4 5h16v14H4z"/>
                            <path d="m4 7 8 6 8-6"/>
                        </svg>
                    </span>

                </div>

                <strong><?= $totalMessages ?></strong>

            </div>


            <div class="message-stat">

                <div class="stat-top">

                    <span class="stat-label">Replied / Closed</span>

                    <span class="stat-icon">
                        <svg viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="1.8"
                             stroke-linecap="round" stroke-linejoin="round">
                            <path d="m5 12 4 4L19 6"/>
                        </svg>
                    </span>

                </div>

                <strong><?= $repliedMessages ?></strong>

            </div>


            <div class="message-stat">

                <div class="stat-top">

                    <span class="stat-label">Awaiting Response</span>

                    <span class="stat-icon">
                        <svg viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="1.8"
                             stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="9"/>
                            <path d="M12 7v5l3 2"/>
                        </svg>
                    </span>

                </div>

                <strong><?= $pendingMessages ?></strong>

            </div>

        </section>


        <!-- CONVERSATION TOOLBAR -->

        <div class="message-toolbar">

            <div class="toolbar-title">

                <h2>Your Conversations</h2>

                <p>
                    <?= $totalMessages ?> conversation<?= $totalMessages === 1 ? '' : 's' ?> in your account
                </p>

            </div>

            <a href="/hotel-booking/contact.php" class="new-message-btn">

                <svg viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="2"
                     stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 5v14M5 12h14"/>
                </svg>

                New Message

            </a>

        </div>


        <!-- MESSAGE LIST -->

        <?php if (empty($messages)): ?>

            <div class="empty-messages">

                <div class="empty-icon">

                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="1.6"
                         stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3" y="5" width="18" height="14" rx="2"/>
                        <path d="m3 7 9 6 9-6"/>
                    </svg>

                </div>

                <h3>No Messages Yet</h3>

                <p>
                    You haven't contacted our support team yet.
                    If you need assistance with your stay or reservation,
                    send us a message and we'll respond through your account.
                </p>

                <a href="/hotel-booking/contact.php" class="new-message-btn">
                    Contact HotelLux
                </a>

            </div>

        <?php else: ?>

            <?php foreach ($messages as $messageRow): ?>

                <?php

                    $messageId = (int)$messageRow['id'];

                    [$statusLabel, $statusClass] =
                        hotelLuxMessageStatus((string)$messageRow['status']);

                    $replies = $repliesByMessage[$messageId] ?? [];

                ?>

                <article class="message-card">

                    <!-- MESSAGE HEADER -->

                    <div class="message-card-header">

                        <div>

                            <h3 class="message-subject">

                                <?= htmlspecialchars(
                                    (string)$messageRow['subject'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>

                            </h3>

                            <div class="message-meta">

                                <span>Message #<?= $messageId ?></span>

                                <span class="meta-dot">•</span>

                                <span>
                                    Submitted
                                    <?= htmlspecialchars(
                                        hotelLuxFormatDate($messageRow['created_at']),
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>
                                </span>

                            </div>

                        </div>


                        <span class="message-status status-<?= htmlspecialchars(
                            $statusClass,
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>">

                            <?= htmlspecialchars(
                                $statusLabel,
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>

                        </span>

                    </div>


                    <!-- CONVERSATION BODY -->

                    <div class="message-card-body">

                        <div class="conversation-label">
                            Your Message
                        </div>

                        <div class="customer-message"><?= htmlspecialchars(
                            (string)$messageRow['message'],
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?></div>


                        <?php if (!empty($replies)): ?>

                            <?php foreach ($replies as $reply): ?>

                                <div class="conversation-reply">

                                    <div class="reply-heading">

                                        <div class="reply-author">

                                            <span class="reply-avatar">H</span>

                                            <span>
                                                HotelLux Support
                                                <?php if (!empty($reply['admin_name'])): ?>
                                                    — <?= htmlspecialchars(
                                                        (string)$reply['admin_name'],
                                                        ENT_QUOTES,
                                                        'UTF-8'
                                                    ) ?>
                                                <?php endif; ?>
                                            </span>

                                        </div>

                                        <span>
                                            <?= htmlspecialchars(
                                                hotelLuxFormatDate($reply['created_at']),
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>
                                        </span>

                                    </div>

                                    <div class="reply-content"><?= htmlspecialchars(
                                        (string)$reply['reply_message'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?></div>

                                </div>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <div class="waiting-note">

                                <svg viewBox="0 0 24 24" fill="none"
                                     stroke="currentColor" stroke-width="1.8"
                                     stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="12" r="9"/>
                                    <path d="M12 7v5l3 2"/>
                                </svg>

                                <span>
                                    Your enquiry has been received successfully.
                                    Our support team will review it and respond
                                    here through your HotelLux account.
                                </span>

                            </div>

                        <?php endif; ?>

                    </div>

                </article>

            <?php endforeach; ?>

        <?php endif; ?>


        <!-- FOOTER NOTE -->

        <div class="message-footer-note">

            <svg viewBox="0 0 24 24" fill="none"
                 stroke="currentColor" stroke-width="1.8"
                 stroke-linecap="round" stroke-linejoin="round">
                <rect x="4" y="10" width="16" height="11" rx="2"/>
                <path d="M8 10V7a4 4 0 1 1 8 0v3"/>
            </svg>

            Your conversations are private and accessible only through your account.

        </div>

    </div>

</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
