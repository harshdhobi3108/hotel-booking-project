<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/../../includes/auth_check.php';

hotelLuxRequirePermission('maintenance');

$adminId = (int)($_SESSION['admin_id'] ?? 0);
$adminRole = strtolower(trim((string)($_SESSION['admin_role'] ?? '')));

$allowedRoles = ['admin', 'manager', 'receptionist'];

if ($adminId <= 0 || !in_array($adminRole, $allowedRoles, true)) {
    http_response_code(403);
    exit('You do not have permission to access customer messages.');
}

require_once __DIR__ . '/../../../includes/config.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    http_response_code(500);
    exit('Database connection unavailable.');
}

/* =========================================================
   HELPERS
========================================================= */

function contactEscape(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function contactDate(?string $date): string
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

function contactShortDate(?string $date): string
{
    if (!$date) {
        return '—';
    }

    try {
        return (new DateTime($date))->format('d M, h:i A');
    } catch (Throwable $e) {
        return '—';
    }
}

function contactStatus(string $status): array
{
    $statuses = [
        'new' => ['New', 'new'],
        'in_progress' => ['In Progress', 'progress'],
        'replied' => ['Replied', 'replied'],
        'closed' => ['Closed', 'closed']
    ];

    return $statuses[$status] ?? ['New', 'new'];
}

function contactInitial(string $name): string
{
    $name = trim($name);

    if ($name === '') {
        return 'C';
    }

    if (function_exists('mb_substr')) {
        return strtoupper(mb_substr($name, 0, 1, 'UTF-8'));
    }

    return strtoupper(substr($name, 0, 1));
}

function contactExcerpt(string $text, int $length = 85): string
{
    $text = trim(preg_replace('/\s+/', ' ', $text) ?? '');

    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        if (mb_strlen($text, 'UTF-8') > $length) {
            return mb_substr($text, 0, $length, 'UTF-8') . '...';
        }

        return $text;
    }

    return strlen($text) > $length
        ? substr($text, 0, $length) . '...'
        : $text;
}

function contactBindParams(
    mysqli_stmt $stmt,
    string $types,
    array &$params
): void {
    if ($types === '' || empty($params)) {
        return;
    }

    $references = [];

    foreach ($params as $key => &$value) {
        $references[$key] = &$value;
    }

    $stmt->bind_param($types, ...$references);
}

function contactRedirect(
    string $filter = 'all',
    string $search = '',
    int $page = 1,
    int $messageId = 0
): void {
    $allowed = ['all', 'new', 'in_progress', 'replied', 'closed'];

    if (!in_array($filter, $allowed, true)) {
        $filter = 'all';
    }

    $params = ['status' => $filter];

    if ($search !== '') {
        $params['q'] = $search;
    }

    if ($page > 1) {
        $params['page'] = $page;
    }

    if ($messageId > 0) {
        $params['message'] = $messageId;
    }

    header('Location: index.php?' . http_build_query($params));
    exit;
}

/* =========================================================
   CSRF
========================================================= */

if (empty($_SESSION['contact_admin_csrf'])) {
    $_SESSION['contact_admin_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['contact_admin_csrf'];

$adminName = trim((string)($_SESSION['admin_name'] ?? ''));

if ($adminName === '') {
    $adminName = 'HotelLux Support Team';
}

/* =========================================================
   FILTERS AND SEARCH
========================================================= */

$allowedFilters = ['all', 'new', 'in_progress', 'replied', 'closed'];

$filter = (string)($_GET['status'] ?? 'all');

if (!in_array($filter, $allowedFilters, true)) {
    $filter = 'all';
}

$search = trim((string)($_GET['q'] ?? ''));

if (function_exists('mb_substr')) {
    $search = mb_substr($search, 0, 100, 'UTF-8');
} else {
    $search = substr($search, 0, 100);
}

$page = max(1, (int)($_GET['page'] ?? 1));

$perPage = 12;

/* =========================================================
   HANDLE ADMIN ACTIONS
========================================================= */

$errorMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? '';

    $postFilter = (string)($_POST['current_filter'] ?? 'all');
    $postSearch = trim((string)($_POST['current_search'] ?? ''));
    $postPage = max(1, (int)($_POST['current_page'] ?? 1));

    if (!in_array($postFilter, $allowedFilters, true)) {
        $postFilter = 'all';
    }

    if (
        !is_string($submittedToken) ||
        !hash_equals($csrfToken, $submittedToken)
    ) {

        $errorMessage = 'Your session expired. Refresh the page and try again.';

    } else {

        $action = (string)($_POST['action'] ?? '');
        $messageId = (int)($_POST['message_id'] ?? 0);

        if ($messageId <= 0) {

            $errorMessage = 'Invalid customer message.';

        } else {

            $checkStmt = $conn->prepare("
                SELECT id
                FROM contact_messages
                WHERE id = ?
                LIMIT 1
            ");

            if (!$checkStmt) {

                error_log('Contact message check error: ' . $conn->error);
                $errorMessage = 'Unable to process this request.';

            } else {

                $checkStmt->bind_param('i', $messageId);
                $checkStmt->execute();

                $messageExists = $checkStmt->get_result()->fetch_assoc();

                $checkStmt->close();

                if (!$messageExists) {

                    $errorMessage = 'The selected message could not be found.';

                } elseif ($action === 'reply') {

                    $replyMessage = trim(
                        (string)($_POST['reply_message'] ?? '')
                    );

                    $replyLength = function_exists('mb_strlen')
                        ? mb_strlen($replyMessage, 'UTF-8')
                        : strlen($replyMessage);

                    if (
                        $replyLength < 2 ||
                        $replyLength > 3000
                    ) {

                        $errorMessage = 'Reply must contain between 2 and 3000 characters.';

                    } else {

                        $transactionStarted = false;

                        try {

                            $conn->begin_transaction();
                            $transactionStarted = true;

                            $replyStmt = $conn->prepare("
                                INSERT INTO contact_replies (
                                    contact_message_id,
                                    admin_id,
                                    admin_name,
                                    reply_message
                                )
                                VALUES (?, ?, ?, ?)
                            ");

                            if (!$replyStmt) {
                                throw new RuntimeException(
                                    'Reply preparation failed: ' . $conn->error
                                );
                            }

                            $replyStmt->bind_param(
                                'iiss',
                                $messageId,
                                $adminId,
                                $adminName,
                                $replyMessage
                            );

                            if (!$replyStmt->execute()) {
                                throw new RuntimeException(
                                    'Reply insertion failed: ' . $replyStmt->error
                                );
                            }

                            $replyStmt->close();

                            $updateStmt = $conn->prepare("
                                UPDATE contact_messages
                                SET status = 'replied'
                                WHERE id = ?
                            ");

                            if (!$updateStmt) {
                                throw new RuntimeException(
                                    'Status preparation failed: ' . $conn->error
                                );
                            }

                            $updateStmt->bind_param('i', $messageId);

                            if (!$updateStmt->execute()) {
                                throw new RuntimeException(
                                    'Status update failed: ' . $updateStmt->error
                                );
                            }

                            $updateStmt->close();

                            $conn->commit();
                            $transactionStarted = false;

                            $_SESSION['contact_admin_csrf'] =
                                bin2hex(random_bytes(32));

                            $_SESSION['contact_admin_flash'] = [
                                'type' => 'success',
                                'message' => 'Your reply has been sent successfully.'
                            ];

                            contactRedirect(
                                $postFilter,
                                $postSearch,
                                $postPage,
                                $messageId
                            );

                        } catch (Throwable $e) {

                            if ($transactionStarted) {
                                $conn->rollback();
                            }

                            error_log(
                                'HotelLux contact reply error: ' . $e->getMessage()
                            );

                            $errorMessage = 'Unable to send your reply. Please try again.';
                        }
                    }

                } elseif ($action === 'update_status') {

                    $newStatus = (string)($_POST['new_status'] ?? '');

                    $allowedStatuses = [
                        'new',
                        'in_progress',
                        'replied',
                        'closed'
                    ];

                    if (!in_array($newStatus, $allowedStatuses, true)) {

                        $errorMessage = 'Invalid message status.';

                    } else {

                        $statusStmt = $conn->prepare("
                            UPDATE contact_messages
                            SET status = ?
                            WHERE id = ?
                        ");

                        if (!$statusStmt) {

                            error_log('Contact status error: ' . $conn->error);
                            $errorMessage = 'Unable to update message status.';

                        } else {

                            $statusStmt->bind_param(
                                'si',
                                $newStatus,
                                $messageId
                            );

                            if ($statusStmt->execute()) {

                                $statusStmt->close();

                                $_SESSION['contact_admin_csrf'] =
                                    bin2hex(random_bytes(32));

                                $_SESSION['contact_admin_flash'] = [
                                    'type' => 'success',
                                    'message' => 'Message status updated successfully.'
                                ];

                                contactRedirect(
                                    $postFilter,
                                    $postSearch,
                                    $postPage,
                                    $messageId
                                );

                            } else {

                                error_log(
                                    'Contact status update error: ' . $statusStmt->error
                                );

                                $statusStmt->close();

                                $errorMessage = 'Unable to update message status.';
                            }
                        }
                    }

                } else {

                    $errorMessage = 'Invalid action.';

                }
            }
        }
    }
}

/* =========================================================
   FLASH MESSAGE
========================================================= */

$successMessage = '';

if (!empty($_SESSION['contact_admin_flash'])) {

    $flash = $_SESSION['contact_admin_flash'];

    $successMessage = (string)($flash['message'] ?? '');

    unset($_SESSION['contact_admin_flash']);
}

/* =========================================================
   STATISTICS
========================================================= */

$stats = [
    'total' => 0,
    'new' => 0,
    'in_progress' => 0,
    'replied' => 0,
    'closed' => 0
];

$statsResult = $conn->query("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status = 'new'), 0) AS new_count,
        COALESCE(SUM(status = 'in_progress'), 0) AS progress_count,
        COALESCE(SUM(status = 'replied'), 0) AS replied_count,
        COALESCE(SUM(status = 'closed'), 0) AS closed_count
    FROM contact_messages
");

if ($statsResult) {

    $row = $statsResult->fetch_assoc();

    $stats['total'] = (int)($row['total'] ?? 0);
    $stats['new'] = (int)($row['new_count'] ?? 0);
    $stats['in_progress'] = (int)($row['progress_count'] ?? 0);
    $stats['replied'] = (int)($row['replied_count'] ?? 0);
    $stats['closed'] = (int)($row['closed_count'] ?? 0);
}

/* =========================================================
   BUILD SEARCH CONDITIONS
========================================================= */

$whereParts = [];
$queryParams = [];
$queryTypes = '';

if ($filter !== 'all') {

    $whereParts[] = 'status = ?';
    $queryParams[] = $filter;
    $queryTypes .= 's';
}

if ($search !== '') {

    $whereParts[] = "(
        customer_name LIKE ?
        OR customer_email LIKE ?
        OR subject LIKE ?
        OR message LIKE ?
    )";

    $searchLike = '%' . $search . '%';

    for ($i = 0; $i < 4; $i++) {
        $queryParams[] = $searchLike;
        $queryTypes .= 's';
    }
}

$whereSql = !empty($whereParts)
    ? 'WHERE ' . implode(' AND ', $whereParts)
    : '';

/* =========================================================
   TOTAL FILTERED MESSAGE COUNT
========================================================= */

$totalFiltered = 0;

$countStmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM contact_messages
    $whereSql
");

if ($countStmt) {

    $countParams = $queryParams;

    contactBindParams($countStmt, $queryTypes, $countParams);

    $countStmt->execute();

    $countResult = $countStmt->get_result()->fetch_assoc();

    $totalFiltered = (int)($countResult['total'] ?? 0);

    $countStmt->close();
}

/* =========================================================
   PAGINATION
========================================================= */

$totalPages = max(1, (int)ceil($totalFiltered / $perPage));

$page = min($page, $totalPages);

$offset = ($page - 1) * $perPage;

/* =========================================================
   FETCH MESSAGE LIST
========================================================= */

$messages = [];

$messageStmt = $conn->prepare("
    SELECT
        id,
        customer_id,
        customer_name,
        customer_email,
        subject,
        message,
        status,
        created_at,
        updated_at
    FROM contact_messages
    $whereSql
    ORDER BY
        CASE status
            WHEN 'new' THEN 1
            WHEN 'in_progress' THEN 2
            WHEN 'replied' THEN 3
            WHEN 'closed' THEN 4
            ELSE 5
        END,
        created_at DESC
    LIMIT ? OFFSET ?
");

if ($messageStmt) {

    $fetchParams = $queryParams;
    $fetchTypes = $queryTypes . 'ii';

    $fetchParams[] = $perPage;
    $fetchParams[] = $offset;

    contactBindParams($messageStmt, $fetchTypes, $fetchParams);

    $messageStmt->execute();

    $result = $messageStmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $messages[] = $row;
    }

    $messageStmt->close();
}

/* =========================================================
   SELECTED MESSAGE
========================================================= */

$requestedMessageId = (int)($_GET['message'] ?? 0);

$selectedMessage = null;

if (!empty($messages)) {

    foreach ($messages as $messageRow) {

        if ((int)$messageRow['id'] === $requestedMessageId) {
            $selectedMessage = $messageRow;
            break;
        }
    }

    if ($selectedMessage === null) {
        $selectedMessage = $messages[0];
    }
}

/* =========================================================
   FETCH SELECTED MESSAGE REPLIES
========================================================= */

$selectedReplies = [];

if ($selectedMessage !== null) {

    $selectedId = (int)$selectedMessage['id'];

    $replyStmt = $conn->prepare("
        SELECT
            id,
            admin_name,
            reply_message,
            created_at
        FROM contact_replies
        WHERE contact_message_id = ?
        ORDER BY created_at ASC, id ASC
    ");

    if ($replyStmt) {

        $replyStmt->bind_param('i', $selectedId);
        $replyStmt->execute();

        $replyResult = $replyStmt->get_result();

        while ($reply = $replyResult->fetch_assoc()) {
            $selectedReplies[] = $reply;
        }

        $replyStmt->close();
    }
}

$csrfToken = $_SESSION['contact_admin_csrf'];

$filterLabels = [
    'all' => 'All',
    'new' => 'New',
    'in_progress' => 'In Progress',
    'replied' => 'Replied',
    'closed' => 'Closed'
];

function contactMessageUrl(
    string $filter,
    string $search,
    int $page,
    int $messageId = 0
): string {
    $params = ['status' => $filter];

    if ($search !== '') {
        $params['q'] = $search;
    }

    if ($page > 1) {
        $params['page'] = $page;
    }

    if ($messageId > 0) {
        $params['message'] = $messageId;
    }

    return 'index.php?' . http_build_query($params);
}

/* =========================================================
   SHARED HOTELUX ADMIN HEADER
========================================================= */

require_once __DIR__ . '/../../includes/header.php';

?>

<style>
/* =========================================================
   HOTELUX PREMIUM SUPPORT INBOX
========================================================= */

.contact-page {
    --support-purple: #725bc0;
    --support-purple-dark: #5d48a5;
    --support-ink: #252940;
    --support-muted: #8990a2;
    --support-border: #e9eaf0;
    --support-surface: #ffffff;

    width: 100%;
    max-width: 1600px;
    margin: 0 auto;
    color: var(--support-ink);
    font-family: 'DM Sans', 'Segoe UI', sans-serif;
}

.contact-page * {
    box-sizing: border-box;
}

.contact-page button,
.contact-page input,
.contact-page textarea,
.contact-page select {
    font: inherit;
}

/* Page heading */

.contact-page .page-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 21px;
}

.contact-page .page-heading h1 {
    margin: 0 0 5px;
    color: #24283e;
    font-size: 24px;
    font-weight: 800;
    letter-spacing: -.65px;
}

.contact-page .page-heading p {
    margin: 0;
    color: #8990a2;
    font-size: 11px;
    line-height: 1.7;
}

.contact-page .support-label {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 9px 12px;
    border: 1px solid #e9e5f2;
    border-radius: 7px;
    background: #fff;
    color: #6c56b0;
    font-size: 10px;
    font-weight: 800;
    white-space: nowrap;
}

.contact-page .support-label i {
    font-size: 12px;
}

/* Alerts */

.contact-page .alert {
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 11px 14px;
    margin-bottom: 14px;
    border: 1px solid;
    border-radius: 7px;
    font-size: 11px;
    font-weight: 650;
}

.contact-page .alert.success {
    color: #23784e;
    background: #eff9f3;
    border-color: #d8eee0;
}

.contact-page .alert.error {
    color: #a04444;
    background: #fff3f2;
    border-color: #f3dedd;
}

/* Compact overview */

.contact-page .overview {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 10px;
    margin-bottom: 18px;
}

.contact-page .overview-item {
    display: flex;
    align-items: center;
    gap: 11px;
    min-width: 0;
    padding: 12px 14px;
    border: 1px solid var(--support-border);
    border-radius: 8px;
    background: #fff;
}

.contact-page .overview-icon {
    width: 32px;
    height: 32px;
    display: grid;
    place-items: center;
    flex-shrink: 0;
    border-radius: 8px;
    font-size: 12px;
}

.contact-page .overview-icon.total {
    color: #7058bb;
    background: #f0ecfa;
}

.contact-page .overview-icon.new {
    color: #a16b20;
    background: #fff5e6;
}

.contact-page .overview-icon.progress {
    color: #4d70b8;
    background: #edf3ff;
}

.contact-page .overview-icon.replied {
    color: #278153;
    background: #eaf7ef;
}

.contact-page .overview-icon.closed {
    color: #777688;
    background: #f0eff4;
}

.contact-page .overview-copy {
    min-width: 0;
}

.contact-page .overview-copy strong {
    display: block;
    color: #292d43;
    font-size: 18px;
    font-weight: 800;
    line-height: 1.1;
}

.contact-page .overview-copy span {
    display: block;
    margin-top: 4px;
    color: #9095a5;
    font-size: 9px;
    font-weight: 650;
    white-space: nowrap;
}

/* Inbox shell */

.contact-page .inbox-shell {
    display: grid;
    grid-template-columns: minmax(290px, 350px) minmax(0, 1fr);
    min-height: 660px;
    overflow: hidden;
    border: 1px solid #e6e7ee;
    border-radius: 10px;
    background: #fff;
    box-shadow: 0 3px 14px rgba(35, 37, 64, .035);
}

/* Left inbox panel */

.contact-page .inbox-sidebar {
    display: flex;
    flex-direction: column;
    min-width: 0;
    border-right: 1px solid #e9eaf0;
    background: #fff;
}

.contact-page .inbox-sidebar-header {
    padding: 17px 16px 13px;
    border-bottom: 1px solid #eeeff3;
}

.contact-page .inbox-sidebar-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 13px;
}

.contact-page .inbox-sidebar-heading h2 {
    margin: 0;
    color: #2b2f44;
    font-size: 13px;
    font-weight: 800;
}

.contact-page .inbox-sidebar-heading span {
    color: #969aaa;
    font-size: 9px;
    font-weight: 650;
}

/* Search */

.contact-page .search-box {
    position: relative;
}

.contact-page .search-box > i {
    position: absolute;
    top: 50%;
    left: 11px;
    transform: translateY(-50%);
    color: #9a9eae;
    font-size: 11px;
    pointer-events: none;
}

.contact-page .search-box input {
    width: 100%;
    height: 36px;
    padding: 0 34px 0 32px;
    border: 1px solid #e5e6ed;
    border-radius: 6px;
    outline: none;
    background: #fafafd;
    color: #363a50;
    font-size: 10px;
    transition: border-color .18s ease, box-shadow .18s ease;
}

.contact-page .search-box input:focus {
    border-color: #9483cf;
    box-shadow: 0 0 0 3px rgba(114, 91, 192, .08);
    background: #fff;
}

.contact-page .search-box input::placeholder {
    color: #a6a9b5;
}

.contact-page .search-submit {
    position: absolute;
    top: 4px;
    right: 4px;
    width: 28px;
    height: 28px;
    display: grid;
    place-items: center;
    border: 0;
    border-radius: 5px;
    background: transparent;
    color: #85899a;
    cursor: pointer;
}

.contact-page .search-submit:hover {
    background: #f0ecfa;
    color: #7058bb;
}

/* Filter tabs */

.contact-page .filter-tabs {
    display: flex;
    gap: 5px;
    padding: 11px 13px;
    overflow-x: auto;
    border-bottom: 1px solid #eeeff3;
    scrollbar-width: thin;
}

.contact-page .filter-tab {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    min-height: 27px;
    padding: 5px 8px;
    border: 1px solid transparent;
    border-radius: 5px;
    color: #818698;
    font-size: 9px;
    font-weight: 750;
    text-decoration: none;
    white-space: nowrap;
    transition: all .16s ease;
}

.contact-page .filter-tab:hover {
    background: #f6f4fb;
    color: #6851b1;
}

.contact-page .filter-tab.active {
    border-color: #e8e2f5;
    background: #f1edfa;
    color: #6953b1;
}

.contact-page .filter-tab .tab-count {
    font-size: 9px;
    opacity: .75;
}

/* Message list */

.contact-page .inbox-list {
    flex: 1;
    min-height: 0;
}

.contact-page .inbox-message {
    position: relative;
    display: block;
    padding: 14px 14px 13px;
    border-bottom: 1px solid #f0f0f4;
    color: inherit;
    text-decoration: none;
    transition: background .15s ease;
}

.contact-page .inbox-message:hover {
    background: #faf9fd;
}

.contact-page .inbox-message.active {
    background: #f6f3fc;
}

.contact-page .inbox-message.active::before {
    position: absolute;
    top: 0;
    bottom: 0;
    left: 0;
    width: 3px;
    background: #725bc0;
    content: '';
}

.contact-page .inbox-message-top {
    display: flex;
    align-items: flex-start;
    gap: 10px;
}

.contact-page .customer-avatar {
    width: 34px;
    height: 34px;
    display: grid;
    place-items: center;
    flex-shrink: 0;
    border: 1px solid #e9e4f4;
    border-radius: 9px;
    background: #f2eff9;
    color: #6e58b5;
    font-size: 11px;
    font-weight: 800;
}

.contact-page .inbox-message.active .customer-avatar {
    border-color: #ded5f1;
    background: #eae4f7;
}

.contact-page .inbox-message-main {
    flex: 1;
    min-width: 0;
}

.contact-page .inbox-message-line {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 7px;
    margin-bottom: 5px;
}

.contact-page .customer-name {
    overflow: hidden;
    color: #363a4e;
    font-size: 10px;
    font-weight: 800;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.contact-page .message-date {
    flex-shrink: 0;
    color: #a0a3b0;
    font-size: 8px;
}

.contact-page .inbox-subject {
    display: block;
    overflow: hidden;
    margin-bottom: 5px;
    color: #51576b;
    font-size: 10px;
    font-weight: 750;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.contact-page .inbox-preview {
    display: block;
    overflow: hidden;
    color: #969aaa;
    font-size: 9px;
    line-height: 1.6;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.contact-page .inbox-message-bottom {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-top: 9px;
    padding-left: 44px;
}

.contact-page .mini-status {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 8px;
    font-weight: 800;
}

.contact-page .mini-status::before {
    width: 5px;
    height: 5px;
    border-radius: 50%;
    background: currentColor;
    content: '';
}

.contact-page .mini-status.new {
    color: #ad7627;
}

.contact-page .mini-status.progress {
    color: #5579bd;
}

.contact-page .mini-status.replied {
    color: #2c8a5c;
}

.contact-page .mini-status.closed {
    color: #858495;
}

.contact-page .unread-indicator {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #d59b3f;
}

/* List pagination */

.contact-page .list-pagination {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding: 12px 13px;
    border-top: 1px solid #eeeff3;
    background: #fdfdff;
}

.contact-page .pagination-info {
    color: #969aaa;
    font-size: 9px;
}

.contact-page .pagination-actions {
    display: flex;
    align-items: center;
    gap: 5px;
}

.contact-page .page-link {
    width: 27px;
    height: 27px;
    display: grid;
    place-items: center;
    border: 1px solid #e7e8ee;
    border-radius: 5px;
    background: #fff;
    color: #6f7487;
    font-size: 9px;
    text-decoration: none;
}

.contact-page .page-link:hover {
    border-color: #d4c9eb;
    color: #7058bb;
}

.contact-page .page-link.disabled {
    opacity: .4;
    pointer-events: none;
}

/* Empty list */

.contact-page .list-empty {
    padding: 40px 17px;
    text-align: center;
}

.contact-page .list-empty i {
    margin-bottom: 11px;
    color: #b6abcF;
    font-size: 22px;
}

.contact-page .list-empty strong {
    display: block;
    margin-bottom: 5px;
    color: #555a6d;
    font-size: 10px;
}

.contact-page .list-empty span {
    color: #999eac;
    font-size: 9px;
    line-height: 1.6;
}

/* Right conversation panel */

.contact-page .conversation-panel {
    display: flex;
    flex-direction: column;
    min-width: 0;
    background: #fff;
}

.contact-page .conversation-topbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    min-height: 67px;
    padding: 13px 19px;
    border-bottom: 1px solid #e9eaf0;
}

.contact-page .conversation-topbar h2 {
    margin: 0 0 4px;
    color: #292d43;
    font-size: 12px;
    font-weight: 800;
}

.contact-page .conversation-topbar p {
    margin: 0;
    color: #969aaa;
    font-size: 9px;
}

.contact-page .conversation-id {
    flex-shrink: 0;
    padding: 6px 9px;
    border: 1px solid #e8e4f2;
    border-radius: 5px;
    background: #f8f6fc;
    color: #7058bb;
    font-size: 9px;
    font-weight: 800;
}

/* Selected customer */

.contact-page .customer-detail {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    padding: 16px 19px;
    border-bottom: 1px solid #f0f0f4;
    background: #fdfdff;
}

.contact-page .customer-detail-main {
    display: flex;
    align-items: center;
    gap: 11px;
    min-width: 0;
}

.contact-page .customer-detail .customer-avatar {
    width: 40px;
    height: 40px;
    font-size: 13px;
}

.contact-page .customer-detail-copy {
    min-width: 0;
}

.contact-page .customer-detail-copy strong {
    display: block;
    overflow: hidden;
    margin-bottom: 4px;
    color: #33374c;
    font-size: 11px;
    font-weight: 800;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.contact-page .customer-detail-copy span {
    display: block;
    overflow: hidden;
    color: #9095a5;
    font-size: 9px;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.contact-page .customer-detail-side {
    flex-shrink: 0;
    text-align: right;
}

.contact-page .customer-detail-side span {
    display: block;
    margin-bottom: 4px;
    color: #a0a3b0;
    font-size: 8px;
}

.contact-page .customer-detail-side strong {
    color: #62677a;
    font-size: 9px;
    font-weight: 750;
}

/* Conversation body */

.contact-page .conversation-content {
    flex: 1;
    min-height: 0;
    padding: 19px;
}

.contact-page .subject-heading {
    margin-bottom: 17px;
}

.contact-page .subject-heading small {
    display: block;
    margin-bottom: 6px;
    color: #9a9eac;
    font-size: 8px;
    font-weight: 800;
    letter-spacing: .8px;
    text-transform: uppercase;
}

.contact-page .subject-heading h3 {
    margin: 0;
    color: #2e3247;
    font-size: 15px;
    font-weight: 800;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

.contact-page .conversation-timeline {
    display: flex;
    flex-direction: column;
    gap: 13px;
}

.contact-page .conversation-entry {
    display: flex;
    align-items: flex-start;
    gap: 10px;
}

.contact-page .entry-avatar {
    width: 29px;
    height: 29px;
    display: grid;
    place-items: center;
    flex-shrink: 0;
    border-radius: 8px;
    background: #f0ecfa;
    color: #6e57b5;
    font-size: 9px;
    font-weight: 800;
}

.contact-page .conversation-entry.staff .entry-avatar {
    background: #eaf5ee;
    color: #31835a;
}

.contact-page .entry-content {
    flex: 1;
    min-width: 0;
}

.contact-page .entry-meta {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 7px;
    margin-bottom: 7px;
}

.contact-page .entry-meta strong {
    color: #4a4f63;
    font-size: 9px;
    font-weight: 800;
}

.contact-page .entry-meta span {
    color: #a0a4b1;
    font-size: 8px;
}

.contact-page .entry-bubble {
    padding: 12px 14px;
    border: 1px solid #e9e9f0;
    border-radius: 0 8px 8px 8px;
    background: #fafafd;
    color: #555b6e;
    font-size: 10px;
    line-height: 1.8;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

.contact-page .conversation-entry.staff .entry-bubble {
    border-color: #e3eee7;
    background: #f6faf7;
}

/* Reply area */

.contact-page .reply-area {
    padding: 15px 19px 18px;
    border-top: 1px solid #e9eaf0;
    background: #fdfdff;
}

.contact-page .reply-area-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 10px;
}

.contact-page .reply-area-heading strong {
    display: flex;
    align-items: center;
    gap: 7px;
    color: #383c50;
    font-size: 10px;
    font-weight: 800;
}

.contact-page .reply-area-heading strong i {
    color: #755dbd;
}

.contact-page .reply-area-heading span {
    color: #a0a4b1;
    font-size: 8px;
}

.contact-page .reply-area textarea {
    width: 100%;
    min-height: 82px;
    padding: 11px 12px;
    border: 1px solid #e1e2e9;
    border-radius: 7px;
    outline: none;
    background: #fff;
    color: #383d51;
    font-size: 10px;
    line-height: 1.7;
    resize: vertical;
    transition: border-color .18s ease, box-shadow .18s ease;
}

.contact-page .reply-area textarea:focus {
    border-color: #9180ce;
    box-shadow: 0 0 0 3px rgba(114, 91, 192, .08);
}

.contact-page .reply-area textarea::placeholder {
    color: #a6a9b5;
}

.contact-page .reply-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-top: 9px;
}

.contact-page .reply-counter {
    color: #a0a4b1;
    font-size: 8px;
}

.contact-page .reply-counter.limit {
    color: #b36c36;
    font-weight: 800;
}

.contact-page .send-reply {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 34px;
    padding: 8px 14px;
    border: 0;
    border-radius: 6px;
    background: #7058bb;
    color: #fff;
    font-size: 9px;
    font-weight: 800;
    cursor: pointer;
    transition: background .18s ease;
}

.contact-page .send-reply:hover {
    background: #594398;
}

.contact-page .send-reply:disabled {
    opacity: .6;
    cursor: not-allowed;
}

/* =========================================================
   CUSTOM RESPONSIVE STATUS DROPDOWN
========================================================= */

.contact-page .status-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-top: 13px;
    padding-top: 12px;
    border-top: 1px solid #eeeff3;
}

.contact-page .status-toolbar > label {
    color: #858a9b;
    font-size: 9px;
    font-weight: 700;
    flex-shrink: 0;
}

.contact-page .status-controls {
    display: flex;
    align-items: center;
    gap: 8px;
    min-width: 0;
}

/* Hide native select visually but keep form submission */

.contact-page .status-native-select {
    position: absolute !important;
    width: 1px !important;
    height: 1px !important;
    padding: 0 !important;
    margin: -1px !important;
    overflow: hidden !important;
    clip: rect(0, 0, 0, 0) !important;
    white-space: nowrap !important;
    border: 0 !important;
}

/* Dropdown wrapper */

.contact-page .status-dropdown {
    position: relative;
    width: 170px;
    min-width: 0;
}

.contact-page .status-dropdown-trigger {
    width: 100%;
    min-height: 36px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 0 11px;
    border: 1px solid #e1e2e9;
    border-radius: 6px;
    outline: none;
    background: #fff;
    color: #555a6e;
    font-size: 10px;
    font-weight: 650;
    text-align: left;
    cursor: pointer;
    transition: border-color .18s ease, box-shadow .18s ease, background .18s ease;
}

.contact-page .status-dropdown-trigger:hover {
    border-color: #cfc5e9;
}

.contact-page .status-dropdown-trigger:focus-visible {
    border-color: #9180ce;
    box-shadow: 0 0 0 3px rgba(114, 91, 192, .10);
}

.contact-page .status-dropdown-trigger[aria-expanded="true"] {
    border-color: #8e7bc9;
    box-shadow: 0 0 0 3px rgba(114, 91, 192, .08);
}

.contact-page .status-dropdown-trigger .status-trigger-content {
    display: flex;
    align-items: center;
    gap: 8px;
    min-width: 0;
}

.contact-page .status-dropdown-trigger .status-trigger-label {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.contact-page .status-dropdown-trigger .status-chevron {
    flex-shrink: 0;
    color: #9296a6;
    font-size: 10px;
    transition: transform .2s ease;
}

.contact-page .status-dropdown-trigger[aria-expanded="true"] .status-chevron {
    transform: rotate(180deg);
}

/* Status dot */

.contact-page .status-dot {
    width: 7px;
    height: 7px;
    display: inline-block;
    flex-shrink: 0;
    border-radius: 50%;
    background: #999;
}

.contact-page .status-dot.new {
    background: #d59b3f;
}

.contact-page .status-dot.progress {
    background: #6285c4;
}

.contact-page .status-dot.replied {
    background: #36a16d;
}

.contact-page .status-dot.closed {
    background: #9292a2;
}

/* Dropdown menu - fixed positioning avoids parent overflow clipping */

.contact-page .status-dropdown-menu {
    position: fixed;
    z-index: 999999;
    display: none;
    width: 190px;
    max-width: calc(100vw - 20px);
    max-height: min(260px, calc(100vh - 24px));
    padding: 5px;
    overflow-x: hidden;
    overflow-y: auto;
    border: 1px solid #e7e3f0;
    border-radius: 8px;
    background: #fff;
    box-shadow: 0 12px 32px rgba(38, 34, 65, .16);
    overscroll-behavior: contain;
    scrollbar-width: thin;
    scrollbar-color: #d7d0e8 transparent;
}

.contact-page .status-dropdown-menu.is-open {
    display: block;
    animation: statusDropdownIn .14s ease-out;
}

@keyframes statusDropdownIn {
    from {
        opacity: 0;
        transform: translateY(-4px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.contact-page .status-dropdown-option {
    width: 100%;
    min-height: 37px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 8px 10px;
    border: 0;
    border-radius: 5px;
    background: transparent;
    color: #555a6e;
    font-size: 10px;
    font-weight: 650;
    text-align: left;
    cursor: pointer;
    transition: background .15s ease, color .15s ease;
}

.contact-page .status-dropdown-option:hover,
.contact-page .status-dropdown-option:focus-visible {
    outline: none;
    background: #f5f2fb;
    color: #654eae;
}

.contact-page .status-dropdown-option[aria-selected="true"] {
    background: #f0ecf9;
    color: #654eae;
    font-weight: 800;
}

.contact-page .status-option-main {
    display: flex;
    align-items: center;
    gap: 9px;
    min-width: 0;
}

.contact-page .status-option-check {
    flex-shrink: 0;
    color: #7058bb;
    font-size: 10px;
}

.contact-page .status-option-check.is-hidden {
    visibility: hidden;
}

/* Update button */

.contact-page .status-controls .status-update-button {
    min-height: 36px;
    padding: 0 12px;
    border: 1px solid #e1e2e9;
    border-radius: 6px;
    background: #fff;
    color: #555a6e;
    font-size: 9px;
    font-weight: 750;
    white-space: nowrap;
    cursor: pointer;
    transition: all .18s ease;
}

.contact-page .status-controls .status-update-button:hover {
    border-color: #cfc5e9;
    background: #f8f6fc;
    color: #7058bb;
}

.contact-page .status-controls .status-update-button:disabled {
    opacity: .6;
    cursor: not-allowed;
}

/* Empty selected state */

.contact-page .conversation-empty {
    flex: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 35px;
    text-align: center;
}

.contact-page .conversation-empty-icon {
    width: 55px;
    height: 55px;
    display: grid;
    place-items: center;
    margin-bottom: 15px;
    border-radius: 15px;
    background: #f1edfa;
    color: #735dbb;
    font-size: 20px;
}

.contact-page .conversation-empty h3 {
    margin: 0 0 7px;
    color: #34384c;
    font-size: 13px;
    font-weight: 800;
}

.contact-page .conversation-empty p {
    max-width: 290px;
    margin: 0;
    color: #999eac;
    font-size: 10px;
    line-height: 1.7;
}

/* =========================================================
   RESPONSIVE
========================================================= */

@media (max-width: 1100px) {
    .contact-page .overview {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .contact-page .inbox-shell {
        grid-template-columns: minmax(250px, 310px) minmax(0, 1fr);
    }
}

@media (max-width: 850px) {
    .contact-page .inbox-shell {
        grid-template-columns: minmax(220px, 270px) minmax(0, 1fr);
    }

    .contact-page .customer-detail {
        align-items: flex-start;
        flex-direction: column;
    }

    .contact-page .customer-detail-side {
        text-align: left;
    }

    .contact-page .status-toolbar {
        align-items: flex-start;
        flex-direction: column;
    }

    .contact-page .status-controls {
        width: 100%;
    }

    .contact-page .status-dropdown {
        flex: 1;
        width: auto;
    }
}

@media (max-width: 680px) {
    .contact-page .page-heading {
        align-items: flex-start;
        flex-direction: column;
    }

    .contact-page .overview {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .contact-page .inbox-shell {
        grid-template-columns: 1fr;
    }

    .contact-page .inbox-sidebar {
        border-right: 0;
        border-bottom: 1px solid #e9eaf0;
    }

    .contact-page .inbox-list {
        max-height: 350px;
        overflow-y: auto;
    }

    .contact-page .conversation-panel {
        min-height: 540px;
    }

    .contact-page .conversation-topbar,
    .contact-page .customer-detail,
    .contact-page .conversation-content,
    .contact-page .reply-area {
        padding-right: 14px;
        padding-left: 14px;
    }

    .contact-page .status-dropdown-menu {
        max-height: min(240px, calc(100vh - 20px));
    }
}

@media (max-width: 420px) {
    .contact-page .overview-item {
        padding: 10px;
        gap: 8px;
    }

    .contact-page .overview-icon {
        width: 28px;
        height: 28px;
    }

    .contact-page .overview-copy strong {
        font-size: 16px;
    }

    .contact-page .overview-copy span {
        font-size: 8px;
    }

    .contact-page .status-controls {
        align-items: stretch;
        flex-wrap: wrap;
    }

    .contact-page .status-dropdown {
        flex: 1 1 100%;
        width: 100%;
    }

    .contact-page .status-dropdown-trigger {
        min-height: 42px;
        font-size: 11px;
    }

    .contact-page .status-controls .status-update-button {
        width: 100%;
        min-height: 40px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .contact-page .status-dropdown-menu.is-open {
        animation: none;
    }

    .contact-page *,
    .contact-page *::before,
    .contact-page *::after {
        scroll-behavior: auto !important;
        transition-duration: .01ms !important;
    }
}
</style>

<div class="contact-page">

    <!-- PAGE HEADING -->
    <header class="page-heading">

        <div>
            <h1>Customer Support</h1>
            <p>Manage customer conversations and provide assistance through HotelLux accounts.</p>
        </div>

        <div class="support-label">
            <i class="fa-solid fa-headset"></i>
            Support Desk
        </div>

    </header>


    <!-- ALERTS -->
    <?php if ($successMessage !== ''): ?>
        <div class="alert success" role="status">
            <i class="fa-solid fa-circle-check"></i>
            <?= contactEscape($successMessage) ?>
        </div>
    <?php endif; ?>

    <?php if ($errorMessage !== ''): ?>
        <div class="alert error" role="alert">
            <i class="fa-solid fa-circle-exclamation"></i>
            <?= contactEscape($errorMessage) ?>
        </div>
    <?php endif; ?>


    <!-- COMPACT OVERVIEW -->
    <section class="overview">

        <div class="overview-item">
            <div class="overview-icon total">
                <i class="fa-regular fa-envelope"></i>
            </div>
            <div class="overview-copy">
                <strong><?= number_format($stats['total']) ?></strong>
                <span>Total Messages</span>
            </div>
        </div>

        <div class="overview-item">
            <div class="overview-icon new">
                <i class="fa-solid fa-inbox"></i>
            </div>
            <div class="overview-copy">
                <strong><?= number_format($stats['new']) ?></strong>
                <span>New</span>
            </div>
        </div>

        <div class="overview-item">
            <div class="overview-icon progress">
                <i class="fa-regular fa-clock"></i>
            </div>
            <div class="overview-copy">
                <strong><?= number_format($stats['in_progress']) ?></strong>
                <span>In Progress</span>
            </div>
        </div>

        <div class="overview-item">
            <div class="overview-icon replied">
                <i class="fa-solid fa-reply"></i>
            </div>
            <div class="overview-copy">
                <strong><?= number_format($stats['replied']) ?></strong>
                <span>Replied</span>
            </div>
        </div>

        <div class="overview-item">
            <div class="overview-icon closed">
                <i class="fa-solid fa-check-double"></i>
            </div>
            <div class="overview-copy">
                <strong><?= number_format($stats['closed']) ?></strong>
                <span>Closed</span>
            </div>
        </div>

    </section>


    <!-- INBOX WORKSPACE -->
    <section class="inbox-shell">

        <!-- LEFT: MESSAGE INBOX -->
        <aside class="inbox-sidebar">

            <div class="inbox-sidebar-header">

                <div class="inbox-sidebar-heading">
                    <h2>Inbox</h2>
                    <span><?= number_format($totalFiltered) ?> conversations</span>
                </div>

                <form method="GET" action="index.php">

                    <input
                        type="hidden"
                        name="status"
                        value="<?= contactEscape($filter) ?>"
                    >

                    <div class="search-box">

                        <i class="fa-solid fa-magnifying-glass"></i>

                        <input
                            type="search"
                            name="q"
                            value="<?= contactEscape($search) ?>"
                            placeholder="Search name, email or subject..."
                            aria-label="Search customer messages"
                        >

                        <button
                            type="submit"
                            class="search-submit"
                            aria-label="Search"
                        >
                            <i class="fa-solid fa-arrow-right"></i>
                        </button>

                    </div>

                </form>

            </div>


            <!-- FILTERS -->
            <nav class="filter-tabs" aria-label="Message status filters">

                <?php foreach ($filterLabels as $key => $label): ?>

                    <a
                        href="<?= contactEscape(contactMessageUrl($key, $search, 1)) ?>"
                        class="filter-tab <?= $filter === $key ? 'active' : '' ?>"
                    >
                        <?= contactEscape($label) ?>

                        <span class="tab-count">
                            <?php if ($key === 'all'): ?>
                                <?= number_format($stats['total']) ?>
                            <?php else: ?>
                                <?= number_format($stats[$key]) ?>
                            <?php endif; ?>
                        </span>
                    </a>

                <?php endforeach; ?>

            </nav>


            <!-- MESSAGE ROWS -->
            <div class="inbox-list">

                <?php if (empty($messages)): ?>

                    <div class="list-empty">
                        <i class="fa-regular fa-folder-open"></i>
                        <strong>No messages found</strong>
                        <span>Try another filter or search term.</span>
                    </div>

                <?php else: ?>

                    <?php foreach ($messages as $messageRow): ?>

                        <?php

                        $rowId = (int)$messageRow['id'];

                        [$rowStatusLabel, $rowStatusClass] = contactStatus(
                            (string)$messageRow['status']
                        );

                        $isSelected = $selectedMessage !== null
                            && $rowId === (int)$selectedMessage['id'];

                        ?>

                        <a
                            href="<?= contactEscape(
                                contactMessageUrl($filter, $search, $page, $rowId)
                            ) ?>"
                            class="inbox-message <?= $isSelected ? 'active' : '' ?>"
                            <?= $isSelected ? 'aria-current="true"' : '' ?>
                        >

                            <div class="inbox-message-top">

                                <div class="customer-avatar">
                                    <?= contactEscape(contactInitial((string)$messageRow['customer_name'])) ?>
                                </div>

                                <div class="inbox-message-main">

                                    <div class="inbox-message-line">

                                        <span class="customer-name">
                                            <?= contactEscape($messageRow['customer_name']) ?>
                                        </span>

                                        <span class="message-date">
                                            <?= contactEscape(contactShortDate($messageRow['created_at'])) ?>
                                        </span>

                                    </div>

                                    <span class="inbox-subject">
                                        <?= contactEscape($messageRow['subject']) ?>
                                    </span>

                                    <span class="inbox-preview">
                                        <?= contactEscape(contactExcerpt((string)$messageRow['message'])) ?>
                                    </span>

                                </div>

                            </div>

                            <div class="inbox-message-bottom">

                                <span class="mini-status <?= contactEscape($rowStatusClass) ?>">
                                    <?= contactEscape($rowStatusLabel) ?>
                                </span>

                                <?php if ($messageRow['status'] === 'new'): ?>
                                    <span class="unread-indicator" title="New message"></span>
                                <?php endif; ?>

                            </div>

                        </a>

                    <?php endforeach; ?>

                <?php endif; ?>

            </div>


            <!-- PAGINATION -->
            <div class="list-pagination">

                <span class="pagination-info">
                    <?php if ($totalFiltered > 0): ?>
                        <?= $offset + 1 ?>–<?= min($offset + $perPage, $totalFiltered) ?>
                        of <?= number_format($totalFiltered) ?>
                    <?php else: ?>
                        0 results
                    <?php endif; ?>
                </span>

                <div class="pagination-actions">

                    <a
                        href="<?= contactEscape(
                            contactMessageUrl($filter, $search, max(1, $page - 1))
                        ) ?>"
                        class="page-link <?= $page <= 1 ? 'disabled' : '' ?>"
                        aria-label="Previous page"
                    >
                        <i class="fa-solid fa-chevron-left"></i>
                    </a>

                    <a
                        href="<?= contactEscape(
                            contactMessageUrl($filter, $search, min($totalPages, $page + 1))
                        ) ?>"
                        class="page-link <?= $page >= $totalPages ? 'disabled' : '' ?>"
                        aria-label="Next page"
                    >
                        <i class="fa-solid fa-chevron-right"></i>
                    </a>

                </div>

            </div>

        </aside>


        <!-- RIGHT: SELECTED CONVERSATION -->
        <main class="conversation-panel">

            <?php if ($selectedMessage === null): ?>

                <div class="conversation-empty">

                    <div class="conversation-empty-icon">
                        <i class="fa-regular fa-comments"></i>
                    </div>

                    <h3>Your support inbox</h3>

                    <p>
                        Select a customer conversation from the inbox
                        to view its details and send a response.
                    </p>

                </div>

            <?php else: ?>

                <?php

                $selectedId = (int)$selectedMessage['id'];

                [$selectedStatusLabel, $selectedStatusClass] = contactStatus(
                    (string)$selectedMessage['status']
                );

                ?>

                <!-- CONVERSATION HEADER -->
                <div class="conversation-topbar">

                    <div>
                        <h2>Conversation</h2>
                        <p>Customer support correspondence</p>
                    </div>

                    <span class="conversation-id">
                        #<?= $selectedId ?>
                    </span>

                </div>


                <!-- CUSTOMER DETAILS -->
                <div class="customer-detail">

                    <div class="customer-detail-main">

                        <div class="customer-avatar">
                            <?= contactEscape(contactInitial((string)$selectedMessage['customer_name'])) ?>
                        </div>

                        <div class="customer-detail-copy">

                            <strong>
                                <?= contactEscape($selectedMessage['customer_name']) ?>
                            </strong>

                            <span>
                                <?= contactEscape($selectedMessage['customer_email']) ?>
                            </span>

                        </div>

                    </div>

                    <div class="customer-detail-side">

                        <span>Customer ID</span>

                        <strong>
                            #<?= (int)$selectedMessage['customer_id'] ?>
                        </strong>

                    </div>

                </div>


                <!-- CONVERSATION CONTENT -->
                <div class="conversation-content">

                    <div class="subject-heading">

                        <small>Message Subject</small>

                        <h3>
                            <?= contactEscape($selectedMessage['subject']) ?>
                        </h3>

                    </div>


                    <div class="conversation-timeline">

                        <!-- ORIGINAL CUSTOMER MESSAGE -->
                        <article class="conversation-entry">

                            <div class="entry-avatar">
                                <?= contactEscape(contactInitial((string)$selectedMessage['customer_name'])) ?>
                            </div>

                            <div class="entry-content">

                                <div class="entry-meta">

                                    <strong>
                                        <?= contactEscape($selectedMessage['customer_name']) ?>
                                    </strong>

                                    <span>Customer</span>

                                    <span>
                                        <?= contactEscape(contactDate($selectedMessage['created_at'])) ?>
                                    </span>

                                </div>

                                <div class="entry-bubble"><?= contactEscape($selectedMessage['message']) ?></div>

                            </div>

                        </article>


                        <!-- ADMIN REPLIES -->
                        <?php foreach ($selectedReplies as $reply): ?>

                            <article class="conversation-entry staff">

                                <div class="entry-avatar">
                                    <?= contactEscape(contactInitial((string)$reply['admin_name'])) ?>
                                </div>

                                <div class="entry-content">

                                    <div class="entry-meta">

                                        <strong>
                                            <?= contactEscape($reply['admin_name']) ?>
                                        </strong>

                                        <span>HotelLux Team</span>

                                        <span>
                                            <?= contactEscape(contactDate($reply['created_at'])) ?>
                                        </span>

                                    </div>

                                    <div class="entry-bubble"><?= contactEscape($reply['reply_message']) ?></div>

                                </div>

                            </article>

                        <?php endforeach; ?>

                    </div>

                </div>


                <!-- REPLY PANEL -->
                <div class="reply-area">

                    <div class="reply-area-heading">

                        <strong>
                            <i class="fa-solid fa-reply"></i>
                            Reply to customer
                        </strong>

                        <span>Visible in customer's HotelLux account</span>

                    </div>

                    <form
                        method="POST"
                        action="<?= contactEscape(
                            contactMessageUrl($filter, $search, $page, $selectedId)
                        ) ?>"
                        class="reply-form"
                    >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= contactEscape($csrfToken) ?>"
                        >

                        <input type="hidden" name="action" value="reply">

                        <input
                            type="hidden"
                            name="message_id"
                            value="<?= $selectedId ?>"
                        >

                        <input
                            type="hidden"
                            name="current_filter"
                            value="<?= contactEscape($filter) ?>"
                        >

                        <input
                            type="hidden"
                            name="current_search"
                            value="<?= contactEscape($search) ?>"
                        >

                        <input
                            type="hidden"
                            name="current_page"
                            value="<?= $page ?>"
                        >

                        <textarea
                            name="reply_message"
                            minlength="2"
                            maxlength="3000"
                            placeholder="Write your response to the customer..."
                            required
                        ></textarea>

                        <div class="reply-toolbar">

                            <span class="reply-counter">
                                <span class="current-count">0</span> / 3000 characters
                            </span>

                            <button type="submit" class="send-reply">
                                <i class="fa-solid fa-paper-plane"></i>
                                Send Reply
                            </button>

                        </div>

                    </form>


                    <!-- STATUS MANAGEMENT -->
                    <div class="status-toolbar">

                        <label for="selected-status-trigger">
                            Conversation status
                        </label>

                        <form
                            method="POST"
                            action="<?= contactEscape(
                                contactMessageUrl($filter, $search, $page, $selectedId)
                            ) ?>"
                            class="status-controls"
                            id="statusUpdateForm"
                        >

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= contactEscape($csrfToken) ?>"
                            >

                            <input type="hidden" name="action" value="update_status">

                            <input
                                type="hidden"
                                name="message_id"
                                value="<?= $selectedId ?>"
                            >

                            <input
                                type="hidden"
                                name="current_filter"
                                value="<?= contactEscape($filter) ?>"
                            >

                            <input
                                type="hidden"
                                name="current_search"
                                value="<?= contactEscape($search) ?>"
                            >

                            <input
                                type="hidden"
                                name="current_page"
                                value="<?= $page ?>"
                            >

                            <!-- Native select retained for form submission -->
                            <select
                                name="new_status"
                                id="selected-status"
                                class="status-native-select"
                                tabindex="-1"
                                aria-hidden="true"
                                required
                            >

                                <option value="new" <?= $selectedMessage['status'] === 'new' ? 'selected' : '' ?>>
                                    New
                                </option>

                                <option value="in_progress" <?= $selectedMessage['status'] === 'in_progress' ? 'selected' : '' ?>>
                                    In Progress
                                </option>

                                <option value="replied" <?= $selectedMessage['status'] === 'replied' ? 'selected' : '' ?>>
                                    Replied
                                </option>

                                <option value="closed" <?= $selectedMessage['status'] === 'closed' ? 'selected' : '' ?>>
                                    Closed
                                </option>

                            </select>

                            <!-- Custom dropdown -->
                            <div class="status-dropdown" id="statusDropdown">

                                <button
                                    type="button"
                                    class="status-dropdown-trigger"
                                    id="selected-status-trigger"
                                    aria-haspopup="listbox"
                                    aria-expanded="false"
                                    aria-controls="statusDropdownMenu"
                                >

                                    <span class="status-trigger-content">

                                        <span
                                            class="status-dot <?= contactEscape($selectedStatusClass) ?>"
                                            id="statusTriggerDot"
                                        ></span>

                                        <span
                                            class="status-trigger-label"
                                            id="statusTriggerLabel"
                                        >
                                            <?= contactEscape($selectedStatusLabel) ?>
                                        </span>

                                    </span>

                                    <i class="fa-solid fa-chevron-down status-chevron"></i>

                                </button>

                                <div
                                    class="status-dropdown-menu"
                                    id="statusDropdownMenu"
                                    role="listbox"
                                    aria-label="Select conversation status"
                                    aria-hidden="true"
                                >

                                    <?php

                                    $statusOptions = [
                                        'new' => ['New', 'new'],
                                        'in_progress' => ['In Progress', 'progress'],
                                        'replied' => ['Replied', 'replied'],
                                        'closed' => ['Closed', 'closed']
                                    ];

                                    foreach ($statusOptions as $statusValue => $statusData):

                                        $isCurrentStatus =
                                            $selectedMessage['status'] === $statusValue;

                                    ?>

                                        <button
                                            type="button"
                                            class="status-dropdown-option"
                                            role="option"
                                            data-value="<?= contactEscape($statusValue) ?>"
                                            aria-selected="<?= $isCurrentStatus ? 'true' : 'false' ?>"
                                        >

                                            <span class="status-option-main">

                                                <span class="status-dot <?= contactEscape($statusData[1]) ?>"></span>

                                                <span>
                                                    <?= contactEscape($statusData[0]) ?>
                                                </span>

                                            </span>

                                            <i class="fa-solid fa-check status-option-check <?= $isCurrentStatus ? '' : 'is-hidden' ?>"></i>

                                        </button>

                                    <?php endforeach; ?>

                                </div>

                            </div>

                            <button
                                type="submit"
                                class="status-update-button"
                                id="statusUpdateButton"
                            >
                                Update Status
                            </button>

                        </form>

                    </div>

                </div>

            <?php endif; ?>

        </main>

    </section>

</div>


<script>
/* =========================================================
   REPLY CHARACTER COUNTER
========================================================= */

document.querySelectorAll('.contact-page .reply-form textarea').forEach(function (textarea) {

    const form = textarea.closest('.reply-form');
    const counter = form.querySelector('.current-count');
    const counterContainer = form.querySelector('.reply-counter');

    function updateCounter() {

        const length = textarea.value.length;

        counter.textContent = length;

        if (length >= 2800) {
            counterContainer.classList.add('limit');
        } else {
            counterContainer.classList.remove('limit');
        }
    }

    textarea.addEventListener('input', updateCounter);

    updateCounter();
});


/* =========================================================
   PREVENT DOUBLE REPLY SUBMISSION
========================================================= */

document.querySelectorAll('.contact-page .reply-form').forEach(function (form) {

    form.addEventListener('submit', function (event) {

        const textarea = form.querySelector('textarea');
        const button = form.querySelector('button[type="submit"]');

        const reply = textarea.value.trim();

        if (reply.length < 2 || reply.length > 3000) {
            event.preventDefault();
            textarea.focus();
            return;
        }

        button.disabled = true;

        button.innerHTML =
            '<i class="fa-solid fa-spinner fa-spin"></i> Sending...';
    });

});


/* =========================================================
   CUSTOM STATUS DROPDOWN
   Responsive fixed-position dropdown
========================================================= */

(function () {

    const dropdown = document.getElementById('statusDropdown');
    const trigger = document.getElementById('selected-status-trigger');
    const menu = document.getElementById('statusDropdownMenu');
    const nativeSelect = document.getElementById('selected-status');

    const triggerLabel = document.getElementById('statusTriggerLabel');
    const triggerDot = document.getElementById('statusTriggerDot');

    const statusForm = document.getElementById('statusUpdateForm');
    const updateButton = document.getElementById('statusUpdateButton');

    if (
        !dropdown ||
        !trigger ||
        !menu ||
        !nativeSelect ||
        !triggerLabel ||
        !triggerDot
    ) {
        return;
    }

    const statusDetails = {
        new: {
            label: 'New',
            className: 'new'
        },
        in_progress: {
            label: 'In Progress',
            className: 'progress'
        },
        replied: {
            label: 'Replied',
            className: 'replied'
        },
        closed: {
            label: 'Closed',
            className: 'closed'
        }
    };

    let isOpen = false;
    let activeIndex = 0;

    function getOptions() {
        return Array.from(menu.querySelectorAll('.status-dropdown-option'));
    }

    function getSelectedIndex() {
        const options = getOptions();

        return options.findIndex(function (option) {
            return option.dataset.value === nativeSelect.value;
        });
    }

    function syncDropdown() {

        const selectedValue = nativeSelect.value;
        const details = statusDetails[selectedValue];

        if (!details) {
            return;
        }

        triggerLabel.textContent = details.label;

        triggerDot.className = 'status-dot ' + details.className;

        getOptions().forEach(function (option) {

            const isSelected = option.dataset.value === selectedValue;

            option.setAttribute(
                'aria-selected',
                isSelected ? 'true' : 'false'
            );

            const check = option.querySelector('.status-option-check');

            if (check) {
                check.classList.toggle('is-hidden', !isSelected);
            }
        });

    }

    function positionMenu() {

        if (!isOpen) {
            return;
        }

        const triggerRect = trigger.getBoundingClientRect();

        const viewportWidth = window.innerWidth;
        const viewportHeight = window.innerHeight;

        const menuWidth = Math.min(
            Math.max(triggerRect.width, 190),
            viewportWidth - 20
        );

        menu.style.width = menuWidth + 'px';

        // Temporarily show menu to measure its height.
        menu.style.visibility = 'hidden';
        menu.style.display = 'block';

        const menuHeight = Math.min(
            menu.scrollHeight,
            viewportHeight - 24
        );

        const spaceBelow = viewportHeight - triggerRect.bottom;
        const spaceAbove = triggerRect.top;

        let top;

        if (
            spaceBelow >= menuHeight + 8 ||
            spaceBelow >= spaceAbove
        ) {
            top = triggerRect.bottom + 6;
        } else {
            top = triggerRect.top - menuHeight - 6;
        }

        // Keep dropdown inside viewport.
        top = Math.max(
            10,
            Math.min(top, viewportHeight - menuHeight - 10)
        );

        let left = triggerRect.left;

        if (left + menuWidth > viewportWidth - 10) {
            left = viewportWidth - menuWidth - 10;
        }

        left = Math.max(10, left);

        menu.style.top = top + 'px';
        menu.style.left = left + 'px';

        menu.style.maxHeight = Math.min(
            260,
            viewportHeight - 24
        ) + 'px';

        menu.style.visibility = '';
        menu.style.display = '';

    }

    function openDropdown(focusSelected) {

        if (isOpen) {
            return;
        }

        isOpen = true;

        activeIndex = Math.max(0, getSelectedIndex());

        menu.classList.add('is-open');

        menu.setAttribute('aria-hidden', 'false');

        trigger.setAttribute('aria-expanded', 'true');

        requestAnimationFrame(function () {

            positionMenu();

            if (focusSelected) {
                const options = getOptions();

                if (options[activeIndex]) {
                    options[activeIndex].focus();
                }
            }

        });

    }

    function closeDropdown(returnFocus) {

        if (!isOpen) {
            return;
        }

        isOpen = false;

        menu.classList.remove('is-open');

        menu.setAttribute('aria-hidden', 'true');

        trigger.setAttribute('aria-expanded', 'false');

        menu.style.display = '';
        menu.style.visibility = '';
        menu.style.top = '';
        menu.style.left = '';
        menu.style.width = '';
        menu.style.maxHeight = '';

        if (returnFocus) {
            trigger.focus();
        }

    }

    function selectOption(value) {

        const details = statusDetails[value];

        if (!details) {
            return;
        }

        nativeSelect.value = value;

        nativeSelect.dispatchEvent(
            new Event('change', { bubbles: true })
        );

        syncDropdown();

        closeDropdown(true);

    }

    function focusOption(index) {

        const options = getOptions();

        if (!options.length) {
            return;
        }

        activeIndex = Math.max(
            0,
            Math.min(index, options.length - 1)
        );

        options[activeIndex].focus();

    }

    /* Trigger click */

    trigger.addEventListener('click', function (event) {

        event.preventDefault();
        event.stopPropagation();

        if (isOpen) {
            closeDropdown(false);
        } else {
            openDropdown(false);
        }

    });

    /* Option click */

    getOptions().forEach(function (option, index) {

        option.addEventListener('click', function (event) {

            event.preventDefault();

            selectOption(option.dataset.value);

        });

        option.addEventListener('focus', function () {
            activeIndex = index;
        });

    });

    /* Keyboard navigation */

    trigger.addEventListener('keydown', function (event) {

        if (
            event.key === 'ArrowDown' ||
            event.key === 'ArrowUp' ||
            event.key === 'Enter' ||
            event.key === ' '
        ) {

            event.preventDefault();

            openDropdown(true);
        }

    });

    menu.addEventListener('keydown', function (event) {

        const options = getOptions();

        if (event.key === 'ArrowDown') {

            event.preventDefault();

            focusOption(activeIndex + 1);

        } else if (event.key === 'ArrowUp') {

            event.preventDefault();

            focusOption(activeIndex - 1);

        } else if (event.key === 'Home') {

            event.preventDefault();

            focusOption(0);

        } else if (event.key === 'End') {

            event.preventDefault();

            focusOption(options.length - 1);

        } else if (event.key === 'Enter' || event.key === ' ') {

            event.preventDefault();

            if (options[activeIndex]) {
                selectOption(options[activeIndex].dataset.value);
            }

        } else if (event.key === 'Escape') {

            event.preventDefault();

            closeDropdown(true);

        } else if (event.key === 'Tab') {

            closeDropdown(false);

        }

    });

    /* Outside click */

    document.addEventListener('pointerdown', function (event) {

        if (!isOpen) {
            return;
        }

        if (
            dropdown.contains(event.target) ||
            menu.contains(event.target)
        ) {
            return;
        }

        closeDropdown(false);

    });

    /* Escape from anywhere */

    document.addEventListener('keydown', function (event) {

        if (event.key === 'Escape' && isOpen) {
            closeDropdown(true);
        }

    });

    /* Reposition on viewport changes */

    window.addEventListener('resize', function () {

        if (isOpen) {
            positionMenu();
        }

    }, { passive: true });

    window.addEventListener('scroll', function () {

        if (isOpen) {
            positionMenu();
        }

    }, true);

    /* Keep selected value synchronized */

    nativeSelect.addEventListener('change', syncDropdown);

    /* Initial state */

    syncDropdown();

    /* Status update button */

    if (statusForm && updateButton) {

        statusForm.addEventListener('submit', function () {

            closeDropdown(false);

            updateButton.disabled = true;

            updateButton.innerHTML =
                '<i class="fa-solid fa-spinner fa-spin"></i> Updating...';

        });

    }

})();

</script>

<?php
require_once __DIR__ . '/../../includes/footer.php';
?>