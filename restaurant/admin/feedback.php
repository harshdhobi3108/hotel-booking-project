<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| HOTEL LUX - RESTAURANT CUSTOMER FEEDBACK
|--------------------------------------------------------------------------
| File: restaurant/admin/feedback.php
|
| Features:
| - Existing HotelLux admin header, sidebar and footer
| - Restaurant feedback dashboard
| - Customer ratings and written reviews
| - Pending / Published / Hidden moderation
| - Admin replies
| - Status and rating filters
| - Responsive custom dropdowns
| - Mobile viewport-safe dropdown positioning
| - Pagination
| - CSRF protection
| - Prepared statements
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../../admin/includes/auth_check.php';

if (!function_exists('hotelLuxRequirePermission')) {
    http_response_code(403);
    exit('Access denied.');
}

hotelLuxRequirePermission('restaurant_feedback');

if (!defined('HOTELLUX_RESTAURANT_ACCESS')) {
    define('HOTELLUX_RESTAURANT_ACCESS', true);
}

require_once __DIR__ . '/../config/restaurant_config.php';
require_once __DIR__ . '/../includes/functions.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    http_response_code(500);
    exit('Database connection unavailable.');
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

/* =========================================================
   HELPERS
========================================================= */

function rfEscape($value): string
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function rfLength(string $value): int
{
    return function_exists('mb_strlen')
        ? mb_strlen($value, 'UTF-8')
        : strlen($value);
}

function rfBind(
    mysqli_stmt $stmt,
    string $types,
    array &$params
): void {
    if ($types === '' || !$params) {
        return;
    }

    $references = [];

    foreach ($params as $key => &$value) {
        $references[$key] = &$value;
    }

    array_unshift($references, $types);

    call_user_func_array(
        [$stmt, 'bind_param'],
        $references
    );
}

function rfRedirect(array $params = []): void
{
    $url = '/hotel-booking/restaurant/admin/feedback.php';

    if ($params) {
        $url .= '?' . http_build_query($params);
    }

    header('Location: ' . $url, true, 303);
    exit;
}

/* =========================================================
   CSRF
========================================================= */

if (empty($_SESSION['restaurant_feedback_admin_csrf'])) {
    $_SESSION['restaurant_feedback_admin_csrf'] =
        bin2hex(random_bytes(32));
}

$csrfToken = (string)$_SESSION['restaurant_feedback_admin_csrf'];

$adminId = (int)($_SESSION['admin_id'] ?? 0);

/* =========================================================
   FLASH MESSAGES
========================================================= */

$successMessage = '';
$errorMessage = '';

if (isset($_SESSION['restaurant_feedback_flash'])) {

    $flash = $_SESSION['restaurant_feedback_flash'];

    $successMessage = (string)($flash['success'] ?? '');
    $errorMessage = (string)($flash['error'] ?? '');

    unset($_SESSION['restaurant_feedback_flash']);
}

/* =========================================================
   POST HANDLING
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = (string)($_POST['csrf_token'] ?? '');

    $feedbackId = filter_var(
        $_POST['feedback_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    $action = (string)($_POST['action'] ?? '');

    $returnStatus = (string)($_POST['return_status'] ?? '');
    $returnRating = (string)($_POST['return_rating'] ?? '');
    $returnPage = max(1, (int)($_POST['return_page'] ?? 1));

    $redirectParams = [];

    if (in_array(
        $returnStatus,
        ['pending', 'published', 'hidden'],
        true
    )) {
        $redirectParams['status'] = $returnStatus;
    }

    if (in_array($returnRating, ['1', '2', '3', '4', '5'], true)) {
        $redirectParams['rating'] = $returnRating;
    }

    if ($returnPage > 1) {
        $redirectParams['page'] = $returnPage;
    }

    if (
        $submittedToken === '' ||
        !hash_equals($csrfToken, $submittedToken)
    ) {
        $_SESSION['restaurant_feedback_flash'] = [
            'error' => 'Security validation failed. Please try again.'
        ];

        rfRedirect($redirectParams);
    }

    if (!$feedbackId || $feedbackId < 1) {
        $_SESSION['restaurant_feedback_flash'] = [
            'error' => 'Invalid feedback record.'
        ];

        rfRedirect($redirectParams);
    }

    /*
    |--------------------------------------------------------------------------
    | MODERATION
    |--------------------------------------------------------------------------
    */

    if ($action === 'moderate') {

        $newStatus = (string)($_POST['status'] ?? '');

        if (!in_array(
            $newStatus,
            ['pending', 'published', 'hidden'],
            true
        )) {
            $_SESSION['restaurant_feedback_flash'] = [
                'error' => 'Invalid feedback status.'
            ];

            rfRedirect($redirectParams);
        }

        $stmt = $conn->prepare("
            UPDATE restaurant_feedback
            SET status = ?
            WHERE id = ?
            LIMIT 1
        ");

        if (!$stmt) {
            error_log('Feedback moderation prepare error: ' . $conn->error);

            $_SESSION['restaurant_feedback_flash'] = [
                'error' => 'Unable to update feedback status.'
            ];

            rfRedirect($redirectParams);
        }

        $stmt->bind_param('si', $newStatus, $feedbackId);

        $executed = $stmt->execute();

        $stmt->close();

        $_SESSION['restaurant_feedback_flash'] = $executed
            ? ['success' => 'Feedback status updated successfully.']
            : ['error' => 'Unable to update feedback status.'];

        rfRedirect($redirectParams);
    }

    /*
    |--------------------------------------------------------------------------
    | ADMIN REPLY
    |--------------------------------------------------------------------------
    */

    if ($action === 'reply') {

        $reply = trim((string)($_POST['admin_reply'] ?? ''));

        if ($reply === '' || rfLength($reply) > 2000) {

            $_SESSION['restaurant_feedback_flash'] = [
                'error' => 'Reply is required and must not exceed 2000 characters.'
            ];

            rfRedirect($redirectParams);
        }

        $stmt = $conn->prepare("
            UPDATE restaurant_feedback
            SET
                admin_reply = ?,
                replied_by_admin_id = ?,
                replied_at = NOW()
            WHERE id = ?
            LIMIT 1
        ");

        if (!$stmt) {
            error_log('Feedback reply prepare error: ' . $conn->error);

            $_SESSION['restaurant_feedback_flash'] = [
                'error' => 'Unable to save your reply.'
            ];

            rfRedirect($redirectParams);
        }

        $stmt->bind_param(
            'sii',
            $reply,
            $adminId,
            $feedbackId
        );

        $executed = $stmt->execute();

        $stmt->close();

        $_SESSION['restaurant_feedback_flash'] = $executed
            ? ['success' => 'Your reply has been saved successfully.']
            : ['error' => 'Unable to save your reply.'];

        rfRedirect($redirectParams);
    }

    $_SESSION['restaurant_feedback_flash'] = [
        'error' => 'Invalid request action.'
    ];

    rfRedirect($redirectParams);
}

/* =========================================================
   FILTERS
========================================================= */

$statusFilter = (string)($_GET['status'] ?? '');
$ratingFilter = (string)($_GET['rating'] ?? '');

if (!in_array(
    $statusFilter,
    ['pending', 'published', 'hidden'],
    true
)) {
    $statusFilter = '';
}

if (!in_array($ratingFilter, ['1', '2', '3', '4', '5'], true)) {
    $ratingFilter = '';
}

$page = max(1, (int)($_GET['page'] ?? 1));

$perPage = 10;

/* =========================================================
   METRICS
========================================================= */

$metricsResult = $conn->query("
    SELECT
        COUNT(*) AS total_feedback,

        COALESCE(SUM(status = 'pending'), 0) AS pending_feedback,

        COALESCE(SUM(status = 'published'), 0) AS published_feedback,

        COALESCE(SUM(status = 'hidden'), 0) AS hidden_feedback,

        COALESCE(ROUND(AVG(overall_rating), 1), 0) AS average_rating

    FROM restaurant_feedback
");

if (!$metricsResult) {
    error_log('Feedback metrics query error: ' . $conn->error);

    $metrics = [
        'total_feedback' => 0,
        'pending_feedback' => 0,
        'published_feedback' => 0,
        'hidden_feedback' => 0,
        'average_rating' => 0
    ];
} else {
    $metrics = $metricsResult->fetch_assoc() ?: [];
    $metricsResult->free();
}

/* =========================================================
   BUILD FILTER QUERY
========================================================= */

$where = [];
$params = [];
$types = '';

if ($statusFilter !== '') {
    $where[] = 'f.status = ?';
    $params[] = $statusFilter;
    $types .= 's';
}

if ($ratingFilter !== '') {
    $where[] = 'f.overall_rating = ?';
    $params[] = (int)$ratingFilter;
    $types .= 'i';
}

$whereSql = $where
    ? ' WHERE ' . implode(' AND ', $where)
    : '';

/* =========================================================
   COUNT RECORDS
========================================================= */

$countSql = "
    SELECT COUNT(*) AS total

    FROM restaurant_feedback f

    INNER JOIN restaurant_orders o
        ON o.id = f.restaurant_order_id

    $whereSql
";

$countStmt = $conn->prepare($countSql);

if (!$countStmt) {
    error_log('Feedback count prepare error: ' . $conn->error);
    http_response_code(500);
    exit('Unable to load feedback records.');
}

$countParams = $params;

rfBind($countStmt, $types, $countParams);

$countStmt->execute();

$countResult = $countStmt->get_result();

$totalRecords = (int)(
    $countResult->fetch_assoc()['total'] ?? 0
);

$countStmt->close();

$totalPages = max(1, (int)ceil($totalRecords / $perPage));

if ($page > $totalPages) {
    $page = $totalPages;
}

$offset = ($page - 1) * $perPage;

/* =========================================================
   FETCH FEEDBACK
========================================================= */

$listSql = "
    SELECT
        f.id,
        f.restaurant_order_id,
        f.overall_rating,
        f.food_rating,
        f.service_rating,
        f.ambience_rating,
        f.review_message,
        f.status,
        f.admin_reply,
        f.replied_by_admin_id,
        f.replied_at,
        f.created_at,
        f.updated_at,

        o.id AS order_id,
        o.order_number,
        o.order_status,
        o.total_amount,

        t.table_number

    FROM restaurant_feedback f

    INNER JOIN restaurant_orders o
        ON o.id = f.restaurant_order_id

    LEFT JOIN restaurant_tables t
        ON t.id = o.table_id

    $whereSql

    ORDER BY f.created_at DESC, f.id DESC

    LIMIT ? OFFSET ?
";

$listStmt = $conn->prepare($listSql);

if (!$listStmt) {
    error_log('Feedback list prepare error: ' . $conn->error);
    http_response_code(500);
    exit('Unable to load feedback records.');
}

$listParams = $params;
$listTypes = $types . 'ii';

$listParams[] = $perPage;
$listParams[] = $offset;

rfBind($listStmt, $listTypes, $listParams);

if (!$listStmt->execute()) {
    error_log('Feedback list execute error: ' . $listStmt->error);

    $listStmt->close();

    http_response_code(500);
    exit('Unable to load feedback records.');
}

$feedbackRows = $listStmt->get_result();

/* =========================================================
   SHARED ADMIN HEADER / SIDEBAR
========================================================= */

require_once __DIR__ . '/../../admin/includes/header.php';

?>

<style>
/* =========================================================
   HOTEL LUX RESTAURANT FEEDBACK
   Existing Plum / Purple Theme
========================================================= */

:root {
    --rf-primary: #6957c8;
    --rf-primary-dark: #5141ad;
    --rf-ink: #25243a;
    --rf-muted: #85849a;
    --rf-border: #eae9f1;
    --rf-bg: #f7f7fb;
    --rf-white: #fff;
    --rf-green: #16865b;
    --rf-orange: #c68128;
    --rf-red: #d34d5c;
}

.rf-page {
    padding: 24px;
    background: var(--rf-bg);
    min-height: calc(100vh - 100px);
    color: var(--rf-ink);
}

.rf-container {
    max-width: 1600px;
    margin: auto;
}

.rf-heading {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 23px;
}

.rf-eyebrow {
    color: var(--rf-primary);
    text-transform: uppercase;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 2px;
    margin-bottom: 8px;
}

.rf-heading h1 {
    font-family: Georgia, "Times New Roman", serif;
    font-size: 30px;
    font-weight: 600;
    margin: 0;
}

.rf-heading p {
    color: var(--rf-muted);
    font-size: 13px;
    margin: 8px 0 0;
}

.rf-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 18px;
}

.rf-stat {
    position: relative;
    overflow: hidden;
    background: white;
    border: 1px solid var(--rf-border);
    border-radius: 12px;
    padding: 18px;
}

.rf-stat::after {
    content: "";
    position: absolute;
    width: 90px;
    height: 90px;
    right: -30px;
    bottom: -43px;
    border-radius: 50%;
    background: var(--rf-tint, #f0edff);
}

.rf-stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.rf-stat-label {
    font-size: 10px;
    font-weight: 800;
    color: var(--rf-muted);
    text-transform: uppercase;
    letter-spacing: .6px;
}

.rf-stat-icon {
    width: 34px;
    height: 34px;
    display: grid;
    place-items: center;
    border-radius: 9px;
    color: var(--rf-stat-color, var(--rf-primary));
    background: var(--rf-tint, #f0edff);
    font-size: 15px;
}

.rf-stat-value {
    font-size: 24px;
    font-weight: 800;
    margin-top: 13px;
    letter-spacing: -.6px;
    overflow-wrap: anywhere;
}

.rf-stat-note {
    font-size: 10px;
    color: var(--rf-muted);
    margin-top: 5px;
}

.rf-alert {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 13px 15px;
    border-radius: 9px;
    margin-bottom: 16px;
    font-size: 12px;
    font-weight: 700;
}

.rf-alert.success {
    background: #e9f7f0;
    color: var(--rf-green);
    border: 1px solid #d4eddf;
}

.rf-alert.error {
    background: #fff0f1;
    color: var(--rf-red);
    border: 1px solid #f4d9dc;
}

.rf-panel {
    background: white;
    border: 1px solid var(--rf-border);
    border-radius: 12px;
    overflow: hidden;
    margin-bottom: 18px;
}

.rf-panel-head {
    padding: 17px 19px;
    border-bottom: 1px solid var(--rf-border);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
}

.rf-panel-head h2 {
    font-size: 13px;
    font-weight: 800;
    margin: 0;
}

.rf-panel-head p {
    color: var(--rf-muted);
    font-size: 10px;
    margin: 4px 0 0;
}

.rf-filter {
    display: flex;
    align-items: center;
    gap: 9px;
    flex-wrap: wrap;
}

.rf-control {
    min-width: 145px;
    height: 39px;
    padding: 0 11px;
    border: 1px solid #e4e2ec;
    border-radius: 7px;
    outline: none;
    background: white;
    font-size: 11px;
    color: var(--rf-ink);
}

.rf-control:focus,
.rf-textarea:focus {
    border-color: var(--rf-primary);
    box-shadow: 0 0 0 3px rgba(105, 87, 200, .10);
}

.rf-btn {
    min-height: 38px;
    padding: 10px 15px;
    border: 0;
    border-radius: 8px;
    background: var(--rf-primary);
    color: white;
    font-size: 11px;
    font-weight: 800;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    text-decoration: none;
    transition: .2s ease;
}

.rf-btn:hover {
    color: white;
    background: var(--rf-primary-dark);
    transform: translateY(-1px);
}

.rf-btn.secondary {
    color: var(--rf-primary);
    background: white;
    border: 1px solid #ded9f5;
}

.rf-btn.secondary:hover {
    background: #f5f2ff;
    color: var(--rf-primary-dark);
}

.rf-list {
    padding: 17px;
    display: grid;
    gap: 13px;
}

.rf-card {
    padding: 18px;
    border: 1px solid var(--rf-border);
    border-radius: 11px;
    background: white;
    transition: .2s ease;
}

.rf-card:hover {
    border-color: #d9d3f0;
    box-shadow: 0 6px 20px rgba(50, 42, 100, .045);
}

.rf-card-top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 15px;
    margin-bottom: 14px;
}

.rf-order-title {
    font-size: 13px;
    font-weight: 800;
    color: var(--rf-primary);
    margin-bottom: 6px;
    overflow-wrap: anywhere;
}

.rf-meta {
    color: var(--rf-muted);
    font-size: 10px;
    line-height: 1.8;
}

.rf-rating {
    color: #c58b31;
    font-size: 15px;
    font-weight: 800;
    white-space: nowrap;
    margin-bottom: 7px;
}

.rf-rating-stars {
    letter-spacing: 1px;
}

.rf-badge {
    display: inline-flex;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 9px;
    font-weight: 800;
    text-transform: capitalize;
    white-space: nowrap;
}

.rf-badge.pending {
    background: #fff5e7;
    color: #b77920;
}

.rf-badge.published {
    background: #e9f7f0;
    color: #16865b;
}

.rf-badge.hidden {
    background: #f0eff5;
    color: #77758e;
}

.rf-rating-details {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 13px;
}

.rf-rating-detail {
    padding: 7px 10px;
    border: 1px solid #eae9f1;
    border-radius: 7px;
    background: #faf9fd;
    color: #77758e;
    font-size: 10px;
}

.rf-review {
    padding: 13px 14px;
    border-left: 3px solid var(--rf-primary);
    border-radius: 0 8px 8px 0;
    background: #f7f6fc;
    color: #514f67;
    font-size: 12px;
    line-height: 1.8;
    overflow-wrap: anywhere;
    margin-bottom: 13px;
}

.rf-review-empty {
    color: #9290a1;
    font-style: italic;
}

.rf-reply {
    padding: 13px 14px;
    border: 1px solid #e6e2f3;
    border-radius: 8px;
    background: #faf9fd;
    margin-bottom: 13px;
}

.rf-reply-label {
    color: var(--rf-primary);
    font-size: 9px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .7px;
    margin-bottom: 7px;
}

.rf-reply-text {
    color: #514f67;
    font-size: 12px;
    line-height: 1.8;
    overflow-wrap: anywhere;
}

.rf-form-section {
    padding-top: 13px;
    margin-top: 13px;
    border-top: 1px solid #f0eff5;
}

.rf-form-label {
    display: block;
    margin-bottom: 8px;
    color: var(--rf-ink);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: .5px;
    text-transform: uppercase;
}

.rf-form-row {
    display: flex;
    align-items: center;
    gap: 9px;
    flex-wrap: wrap;
}

.rf-form-row .rf-control {
    min-width: 150px;
}

.rf-textarea {
    display: block;
    width: 100%;
    min-height: 85px;
    padding: 11px 12px;
    border: 1px solid #e4e2ec;
    border-radius: 8px;
    outline: none;
    color: var(--rf-ink);
    background: white;
    font-family: inherit;
    font-size: 12px;
    line-height: 1.6;
    resize: vertical;
}

.rf-reply-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-top: 9px;
}

.rf-character-count {
    color: var(--rf-muted);
    font-size: 10px;
}

.rf-empty {
    padding: 45px 15px;
    text-align: center;
    color: var(--rf-muted);
    font-size: 11px;
}

.rf-empty strong {
    display: block;
    color: var(--rf-ink);
    font-family: Georgia, "Times New Roman", serif;
    font-size: 19px;
    margin-bottom: 7px;
}

.rf-pagination {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 7px;
    flex-wrap: wrap;
    padding: 16px;
    border-top: 1px solid var(--rf-border);
}

.rf-pagination a,
.rf-pagination span {
    display: inline-flex;
    min-width: 34px;
    height: 34px;
    padding: 0 10px;
    justify-content: center;
    align-items: center;
    border: 1px solid var(--rf-border);
    border-radius: 7px;
    color: var(--rf-primary);
    background: white;
    text-decoration: none;
    font-size: 11px;
}

.rf-pagination a:hover,
.rf-pagination a.active {
    color: white;
    background: var(--rf-primary);
    border-color: var(--rf-primary);
}

.rf-pagination .disabled {
    opacity: .4;
}

/* =========================================================
   RESPONSIVE CUSTOM DROPDOWN
   Viewport-safe dropdown positioning
========================================================= */

.rf-custom-select {
    position: relative;
    display: inline-flex;
    min-width: 145px;
    width: auto;
    max-width: 100%;
}

.rf-custom-select > select {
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

.rf-custom-select-trigger {
    width: 100%;
    min-width: 0;
    height: 39px;
    padding: 0 34px 0 12px;
    border: 1px solid #e4e2ec;
    border-radius: 7px;
    background: #fff;
    color: var(--rf-ink);
    font-family: inherit;
    font-size: 11px;
    font-weight: 600;
    text-align: left;
    cursor: pointer;
    position: relative;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.rf-custom-select-trigger:hover,
.rf-custom-select-trigger[aria-expanded="true"] {
    border-color: var(--rf-primary);
}

.rf-custom-select-trigger:focus-visible {
    outline: none;
    border-color: var(--rf-primary);
    box-shadow: 0 0 0 3px rgba(105, 87, 200, .12);
}

.rf-custom-select-trigger::after {
    content: "";
    position: absolute;
    right: 13px;
    top: 50%;
    width: 7px;
    height: 7px;
    border-right: 1.7px solid #77758e;
    border-bottom: 1.7px solid #77758e;
    transform: translateY(-70%) rotate(45deg);
    transition: transform .18s ease;
}

.rf-custom-select-trigger[aria-expanded="true"]::after {
    transform: translateY(-20%) rotate(225deg);
}

.rf-dropdown-menu {
    position: fixed;
    z-index: 999999;
    display: none;
    min-width: 130px;
    max-width: calc(100vw - 24px);
    padding: 5px;
    background: #fff;
    border: 1px solid #e7e4f1;
    border-radius: 9px;
    box-shadow: 0 12px 35px rgba(34, 29, 70, .16);
    overflow-y: auto;
    overscroll-behavior: contain;
    -webkit-overflow-scrolling: touch;
}

.rf-dropdown-menu.rf-dropdown-open {
    display: block;
    animation: rfDropdownIn .14s ease-out;
}

@keyframes rfDropdownIn {
    from {
        opacity: 0;
        transform: translateY(4px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.rf-dropdown-option {
    width: 100%;
    min-height: 37px;
    padding: 9px 11px;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: #514f67;
    font-family: inherit;
    font-size: 11px;
    font-weight: 600;
    text-align: left;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

.rf-dropdown-option:hover,
.rf-dropdown-option:focus-visible {
    outline: none;
    background: #f5f2ff;
    color: var(--rf-primary);
}

.rf-dropdown-option.is-selected {
    background: #f0edff;
    color: var(--rf-primary);
    font-weight: 800;
}

.rf-dropdown-option.is-selected::after {
    content: "✓";
    font-size: 12px;
    color: var(--rf-primary);
}

/* =========================================================
   TABLET
========================================================= */

@media (max-width: 1100px) {
    .rf-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

/* =========================================================
   MOBILE
========================================================= */

@media (max-width: 700px) {

    .rf-page {
        padding: 14px;
    }

    .rf-heading h1 {
        font-size: 25px;
    }

    .rf-panel-head {
        align-items: flex-start;
        flex-direction: column;
    }

    .rf-filter {
        width: 100%;
    }

    .rf-filter .rf-custom-select {
        flex: 1 1 130px;
        min-width: 0;
        width: 100%;
    }

    .rf-filter .rf-btn {
        width: 100%;
    }

    .rf-list {
        padding: 11px;
    }

    .rf-card {
        padding: 14px;
    }

    .rf-card-top {
        flex-direction: column;
    }

    .rf-form-row {
        align-items: stretch;
    }

    .rf-form-row .rf-custom-select {
        flex: 1 1 100%;
        width: 100%;
        min-width: 0;
    }

    .rf-form-row .rf-btn {
        width: 100%;
    }

    .rf-custom-select-trigger {
        height: 42px;
    }

    .rf-dropdown-menu {
        border-radius: 10px;
        padding: 6px;
    }

    .rf-dropdown-option {
        min-height: 42px;
        font-size: 12px;
    }

    .rf-reply-footer {
        align-items: stretch;
        flex-direction: column;
    }

    .rf-reply-footer .rf-btn {
        width: 100%;
    }
}

/* =========================================================
   SMALL MOBILE
========================================================= */

@media (max-width: 420px) {

    .rf-stats {
        gap: 9px;
    }

    .rf-stat {
        padding: 13px;
    }

    .rf-stat-value {
        font-size: 20px;
    }

    .rf-stat-label {
        font-size: 9px;
    }
}
</style>

<div class="rf-page">

    <div class="rf-container">

        <!-- PAGE HEADING -->

        <div class="rf-heading">

            <div>
                <div class="rf-eyebrow">
                    HotelLux / Restaurant Management
                </div>

                <h1>Customer Feedback</h1>

                <p>
                    Review customer experiences, manage ratings and respond to guest feedback.
                </p>
            </div>

        </div>

        <!-- ALERTS -->

        <?php if ($successMessage !== ''): ?>

            <div class="rf-alert success">
                ✓ <?= rfEscape($successMessage) ?>
            </div>

        <?php endif; ?>

        <?php if ($errorMessage !== ''): ?>

            <div class="rf-alert error">
                ! <?= rfEscape($errorMessage) ?>
            </div>

        <?php endif; ?>

        <!-- METRICS -->

        <div class="rf-stats">

            <div class="rf-stat"
                 style="--rf-stat-color:#6957c8;--rf-tint:#f0edff;">

                <div class="rf-stat-top">
                    <div class="rf-stat-label">Total Reviews</div>
                    <div class="rf-stat-icon">▤</div>
                </div>

                <div class="rf-stat-value">
                    <?= (int)($metrics['total_feedback'] ?? 0) ?>
                </div>

                <div class="rf-stat-note">
                    All customer submissions
                </div>

            </div>

            <div class="rf-stat"
                 style="--rf-stat-color:#c68128;--rf-tint:#fff5e7;">

                <div class="rf-stat-top">
                    <div class="rf-stat-label">Pending Reviews</div>
                    <div class="rf-stat-icon">◷</div>
                </div>

                <div class="rf-stat-value">
                    <?= (int)($metrics['pending_feedback'] ?? 0) ?>
                </div>

                <div class="rf-stat-note">
                    Awaiting moderation
                </div>

            </div>

            <div class="rf-stat"
                 style="--rf-stat-color:#16865b;--rf-tint:#e9f7f0;">

                <div class="rf-stat-top">
                    <div class="rf-stat-label">Published Reviews</div>
                    <div class="rf-stat-icon">✓</div>
                </div>

                <div class="rf-stat-value">
                    <?= (int)($metrics['published_feedback'] ?? 0) ?>
                </div>

                <div class="rf-stat-note">
                    Visible to customers
                </div>

            </div>

            <div class="rf-stat"
                 style="--rf-stat-color:#c68128;--rf-tint:#fff5e7;">

                <div class="rf-stat-top">
                    <div class="rf-stat-label">Average Rating</div>
                    <div class="rf-stat-icon">★</div>
                </div>

                <div class="rf-stat-value">
                    <?= number_format((float)($metrics['average_rating'] ?? 0), 1) ?>
                    <span style="font-size:13px;color:#85849a;">/ 5</span>
                </div>

                <div class="rf-stat-note">
                    Across all submitted reviews
                </div>

            </div>

        </div>

        <!-- FEEDBACK PANEL -->

        <section class="rf-panel">

            <div class="rf-panel-head">

                <div>
                    <h2>Review Management</h2>

                    <p>
                        <?= number_format($totalRecords) ?>
                        matching review<?= $totalRecords === 1 ? '' : 's' ?>
                    </p>
                </div>

                <!-- FILTERS -->

                <form method="GET"
                      action="/hotel-booking/restaurant/admin/feedback.php"
                      class="rf-filter">

                    <select name="status"
                            class="rf-control rf-mobile-dropdown"
                            aria-label="Filter by status">

                        <option value="">All Statuses</option>

                        <option value="pending"
                            <?= $statusFilter === 'pending' ? 'selected' : '' ?>>
                            Pending
                        </option>

                        <option value="published"
                            <?= $statusFilter === 'published' ? 'selected' : '' ?>>
                            Published
                        </option>

                        <option value="hidden"
                            <?= $statusFilter === 'hidden' ? 'selected' : '' ?>>
                            Hidden
                        </option>

                    </select>

                    <select name="rating"
                            class="rf-control rf-mobile-dropdown"
                            aria-label="Filter by rating">

                        <option value="">All Ratings</option>

                        <?php for ($r = 5; $r >= 1; $r--): ?>

                            <option value="<?= $r ?>"
                                <?= $ratingFilter === (string)$r ? 'selected' : '' ?>>
                                <?= $r ?> Stars
                            </option>

                        <?php endfor; ?>

                    </select>

                    <button type="submit" class="rf-btn">
                        Apply Filters
                    </button>

                </form>

            </div>

            <!-- FEEDBACK RECORDS -->

            <div class="rf-list">

                <?php if ($feedbackRows->num_rows === 0): ?>

                    <div class="rf-empty">

                        <strong>No Feedback Found</strong>

                        No customer reviews match the selected filters.

                    </div>

                <?php else: ?>

                    <?php while ($row = $feedbackRows->fetch_assoc()): ?>

                        <?php

                        $reviewStatus = (string)$row['status'];

                        if (!in_array(
                            $reviewStatus,
                            ['pending', 'published', 'hidden'],
                            true
                        )) {
                            $reviewStatus = 'pending';
                        }

                        $orderNumber = $row['order_number']
                            ?: ('Order #' . $row['order_id']);

                        $overallRating = (int)$row['overall_rating'];

                        ?>

                        <article class="rf-card">

                            <!-- CARD HEADER -->

                            <div class="rf-card-top">

                                <div>

                                    <div class="rf-order-title">

                                        <?= rfEscape($orderNumber) ?>

                                        <?php if ($row['table_number'] !== null): ?>

                                            · Table <?= rfEscape($row['table_number']) ?>

                                        <?php endif; ?>

                                    </div>

                                    <div class="rf-meta">

                                        Order ID: <?= (int)$row['order_id'] ?>

                                        · Amount:
                                        ₹<?= number_format((float)$row['total_amount'], 2) ?>

                                    </div>

                                    <div class="rf-meta">

                                        Submitted:
                                        <?= rfEscape(date(
                                            'd M Y, h:i A',
                                            strtotime((string)$row['created_at'])
                                        )) ?>

                                    </div>

                                </div>

                                <div>

                                    <div class="rf-rating">

                                        <span class="rf-rating-stars">★</span>

                                        <?= $overallRating ?> / 5

                                    </div>

                                    <span class="rf-badge <?= rfEscape($reviewStatus) ?>">
                                        <?= rfEscape($reviewStatus) ?>
                                    </span>

                                </div>

                            </div>

                            <!-- RATING BREAKDOWN -->

                            <div class="rf-rating-details">

                                <span class="rf-rating-detail">
                                    Food:
                                    <?= $row['food_rating'] === null
                                        ? '—'
                                        : (int)$row['food_rating'] . '/5' ?>
                                </span>

                                <span class="rf-rating-detail">
                                    Service:
                                    <?= $row['service_rating'] === null
                                        ? '—'
                                        : (int)$row['service_rating'] . '/5' ?>
                                </span>

                                <span class="rf-rating-detail">
                                    Ambience:
                                    <?= $row['ambience_rating'] === null
                                        ? '—'
                                        : (int)$row['ambience_rating'] . '/5' ?>
                                </span>

                                <span class="rf-rating-detail">
                                    Order:
                                    <?= rfEscape(ucfirst(str_replace(
                                        '_',
                                        ' ',
                                        (string)$row['order_status']
                                    ))) ?>
                                </span>

                            </div>

                            <!-- CUSTOMER REVIEW -->

                            <div class="rf-review">

                                <?php if (trim((string)$row['review_message']) !== ''): ?>

                                    <?= nl2br(rfEscape($row['review_message'])) ?>

                                <?php else: ?>

                                    <span class="rf-review-empty">
                                        No written review provided.
                                    </span>

                                <?php endif; ?>

                            </div>

                            <!-- EXISTING ADMIN REPLY -->

                            <?php if (trim((string)($row['admin_reply'] ?? '')) !== ''): ?>

                                <div class="rf-reply">

                                    <div class="rf-reply-label">
                                        Previous Admin Reply
                                    </div>

                                    <div class="rf-reply-text">
                                        <?= nl2br(rfEscape($row['admin_reply'])) ?>
                                    </div>

                                    <?php if (!empty($row['replied_at'])): ?>

                                        <div class="rf-meta" style="margin-top:7px;">
                                            Replied:
                                            <?= rfEscape(date(
                                                'd M Y, h:i A',
                                                strtotime((string)$row['replied_at'])
                                            )) ?>
                                        </div>

                                    <?php endif; ?>

                                </div>

                            <?php endif; ?>

                            <!-- MODERATION -->

                            <form method="POST" class="rf-form-section">

                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?= rfEscape($csrfToken) ?>">

                                <input type="hidden"
                                       name="feedback_id"
                                       value="<?= (int)$row['id'] ?>">

                                <input type="hidden"
                                       name="action"
                                       value="moderate">

                                <input type="hidden"
                                       name="return_status"
                                       value="<?= rfEscape($statusFilter) ?>">

                                <input type="hidden"
                                       name="return_rating"
                                       value="<?= rfEscape($ratingFilter) ?>">

                                <input type="hidden"
                                       name="return_page"
                                       value="<?= (int)$page ?>">

                                <label class="rf-form-label">
                                    Review Moderation
                                </label>

                                <div class="rf-form-row">

                                    <select name="status"
                                            class="rf-control rf-mobile-dropdown"
                                            aria-label="Review status">

                                        <option value="pending"
                                            <?= $reviewStatus === 'pending' ? 'selected' : '' ?>>
                                            Pending
                                        </option>

                                        <option value="published"
                                            <?= $reviewStatus === 'published' ? 'selected' : '' ?>>
                                            Published
                                        </option>

                                        <option value="hidden"
                                            <?= $reviewStatus === 'hidden' ? 'selected' : '' ?>>
                                            Hidden
                                        </option>

                                    </select>

                                    <button type="submit" class="rf-btn">
                                        Save Status
                                    </button>

                                </div>

                            </form>

                            <!-- ADMIN REPLY -->

                            <form method="POST" class="rf-form-section">

                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?= rfEscape($csrfToken) ?>">

                                <input type="hidden"
                                       name="feedback_id"
                                       value="<?= (int)$row['id'] ?>">

                                <input type="hidden"
                                       name="action"
                                       value="reply">

                                <input type="hidden"
                                       name="return_status"
                                       value="<?= rfEscape($statusFilter) ?>">

                                <input type="hidden"
                                       name="return_rating"
                                       value="<?= rfEscape($ratingFilter) ?>">

                                <input type="hidden"
                                       name="return_page"
                                       value="<?= (int)$page ?>">

                                <label class="rf-form-label"
                                       for="reply-<?= (int)$row['id'] ?>">
                                    Reply to Customer
                                </label>

                                <textarea
                                    id="reply-<?= (int)$row['id'] ?>"
                                    name="admin_reply"
                                    class="rf-textarea"
                                    maxlength="2000"
                                    required
                                    placeholder="Write a professional response to this customer..."
                                ><?= rfEscape($row['admin_reply'] ?? '') ?></textarea>

                                <div class="rf-reply-footer">

                                    <span class="rf-character-count">
                                        Maximum 2000 characters
                                    </span>

                                    <button type="submit" class="rf-btn">
                                        Save Reply
                                    </button>

                                </div>

                            </form>

                        </article>

                    <?php endwhile; ?>

                <?php endif; ?>

            </div>

            <!-- PAGINATION -->

            <?php if ($totalPages > 1): ?>

                <nav class="rf-pagination"
                     aria-label="Feedback pagination">

                    <?php

                    $paginationParams = [];

                    if ($statusFilter !== '') {
                        $paginationParams['status'] = $statusFilter;
                    }

                    if ($ratingFilter !== '') {
                        $paginationParams['rating'] = $ratingFilter;
                    }

                    $startPage = max(1, $page - 2);
                    $endPage = min($totalPages, $page + 2);

                    ?>

                    <?php if ($page > 1): ?>

                        <a href="?<?= rfEscape(http_build_query(
                            array_merge(
                                $paginationParams,
                                ['page' => $page - 1]
                            )
                        )) ?>">
                            Previous
                        </a>

                    <?php else: ?>

                        <span class="disabled">Previous</span>

                    <?php endif; ?>

                    <?php if ($startPage > 1): ?>

                        <a href="?<?= rfEscape(http_build_query(
                            array_merge($paginationParams, ['page' => 1])
                        )) ?>">
                            1
                        </a>

                        <?php if ($startPage > 2): ?>
                            <span class="disabled">...</span>
                        <?php endif; ?>

                    <?php endif; ?>

                    <?php for ($p = $startPage; $p <= $endPage; $p++): ?>

                        <a
                            class="<?= $p === $page ? 'active' : '' ?>"
                            href="?<?= rfEscape(http_build_query(
                                array_merge(
                                    $paginationParams,
                                    ['page' => $p]
                                )
                            )) ?>"
                            <?= $p === $page ? 'aria-current="page"' : '' ?>
                        >
                            <?= $p ?>
                        </a>

                    <?php endfor; ?>

                    <?php if ($endPage < $totalPages): ?>

                        <?php if ($endPage < $totalPages - 1): ?>
                            <span class="disabled">...</span>
                        <?php endif; ?>

                        <a href="?<?= rfEscape(http_build_query(
                            array_merge(
                                $paginationParams,
                                ['page' => $totalPages]
                            )
                        )) ?>">
                            <?= $totalPages ?>
                        </a>

                    <?php endif; ?>

                    <?php if ($page < $totalPages): ?>

                        <a href="?<?= rfEscape(http_build_query(
                            array_merge(
                                $paginationParams,
                                ['page' => $page + 1]
                            )
                        )) ?>">
                            Next
                        </a>

                    <?php else: ?>

                        <span class="disabled">Next</span>

                    <?php endif; ?>

                </nav>

            <?php endif; ?>

        </section>

    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    'use strict';

    /* =====================================================
       REPLY CHARACTER COUNTERS
    ===================================================== */

    document.querySelectorAll('.rf-textarea').forEach(function (textarea) {

        const footer = textarea.parentElement.querySelector(
            '.rf-reply-footer'
        );

        if (!footer) return;

        const counter = footer.querySelector('.rf-character-count');

        function updateCounter() {

            if (counter) {
                counter.textContent =
                    textarea.value.length + ' / 2000 characters';
            }

        }

        textarea.addEventListener('input', updateCounter);

        updateCounter();

    });


    /* =====================================================
       CUSTOM DROPDOWN CONTROLLER
    ===================================================== */

    let activeDropdown = null;

    let dropdownCounter = 0;


    /* =====================================================
       CLOSE DROPDOWN
    ===================================================== */

    function closeDropdown(returnFocus = false) {

        if (!activeDropdown) return;

        const dropdown = activeDropdown;

        dropdown.menu.classList.remove('rf-dropdown-open');

        dropdown.trigger.setAttribute(
            'aria-expanded',
            'false'
        );

        activeDropdown = null;

        if (returnFocus) {
            dropdown.trigger.focus();
        }

    }


    /* =====================================================
       POSITION DROPDOWN INSIDE VIEWPORT
    ===================================================== */

    function positionDropdown(dropdown) {

        const trigger = dropdown.trigger;
        const menu = dropdown.menu;

        if (!trigger.isConnected || !menu.isConnected) {
            closeDropdown();
            return;
        }

        const rect = trigger.getBoundingClientRect();

        const viewportWidth = document.documentElement.clientWidth;
        const viewportHeight = window.innerHeight;

        const margin = 12;
        const gap = 5;

        const availableWidth = Math.max(
            120,
            viewportWidth - (margin * 2)
        );

        const menuWidth = Math.min(
            Math.max(rect.width, 145),
            availableWidth
        );

        /* Horizontal positioning */

        let left = rect.left;

        if (left + menuWidth > viewportWidth - margin) {
            left = viewportWidth - menuWidth - margin;
        }

        left = Math.max(margin, left);

        menu.style.width = menuWidth + 'px';
        menu.style.left = left + 'px';
        menu.style.right = 'auto';

        /* Vertical positioning */

        const spaceBelow =
            viewportHeight - rect.bottom - margin - gap;

        const spaceAbove =
            rect.top - margin - gap;

        const naturalHeight = menu.scrollHeight;

        let top;
        let maxHeight;

        if (
            spaceBelow >= Math.min(naturalHeight, 160) ||
            spaceBelow >= spaceAbove
        ) {

            maxHeight = Math.max(
                90,
                Math.min(300, spaceBelow)
            );

            menu.style.maxHeight = maxHeight + 'px';

            top = rect.bottom + gap;

        } else {

            maxHeight = Math.max(
                90,
                Math.min(300, spaceAbove)
            );

            menu.style.maxHeight = maxHeight + 'px';

            top = rect.top - Math.min(
                naturalHeight,
                maxHeight
            ) - gap;

        }

        top = Math.max(
            margin,
            Math.min(
                top,
                viewportHeight - margin - 50
            )
        );

        menu.style.top = top + 'px';

    }


    /* =====================================================
       UPDATE SELECTED OPTION
    ===================================================== */

    function updateSelectedOption(dropdown) {

        const selectedIndex = dropdown.select.selectedIndex;

        dropdown.menu.querySelectorAll(
            '.rf-dropdown-option'
        ).forEach(function (button, index) {

            const selected = index === selectedIndex;

            button.classList.toggle(
                'is-selected',
                selected
            );

            button.setAttribute(
                'aria-selected',
                selected ? 'true' : 'false'
            );

        });

    }


    /* =====================================================
       SELECT OPTION
    ===================================================== */

    function selectOption(dropdown, optionIndex) {

        const select = dropdown.select;

        const options = Array.from(select.options);

        if (
            optionIndex < 0 ||
            optionIndex >= options.length ||
            options[optionIndex].disabled
        ) {
            return;
        }

        select.selectedIndex = optionIndex;

        select.dispatchEvent(
            new Event('change', {
                bubbles: true
            })
        );

        dropdown.trigger.textContent =
            options[optionIndex].textContent.trim();

        updateSelectedOption(dropdown);

        closeDropdown(true);

    }


    /* =====================================================
       OPEN DROPDOWN
    ===================================================== */

    function openDropdown(dropdown) {

        if (activeDropdown === dropdown) {
            closeDropdown();
            return;
        }

        closeDropdown();

        activeDropdown = dropdown;

        dropdown.menu.classList.add('rf-dropdown-open');

        dropdown.trigger.setAttribute(
            'aria-expanded',
            'true'
        );

        positionDropdown(dropdown);

        const selected = dropdown.menu.querySelector(
            '.rf-dropdown-option.is-selected'
        );

        if (selected) {
            selected.scrollIntoView({
                block: 'nearest'
            });
        }

    }


    /* =====================================================
       CREATE CUSTOM DROPDOWN
    ===================================================== */

    function createDropdown(select) {

        if (select.dataset.rfEnhanced === 'true') {
            return;
        }

        select.dataset.rfEnhanced = 'true';

        const wrapper = document.createElement('div');

        wrapper.className = 'rf-custom-select';

        select.parentNode.insertBefore(wrapper, select);

        wrapper.appendChild(select);


        /* Trigger */

        const trigger = document.createElement('button');

        trigger.type = 'button';

        trigger.className = 'rf-custom-select-trigger';

        trigger.setAttribute(
            'aria-haspopup',
            'listbox'
        );

        trigger.setAttribute(
            'aria-expanded',
            'false'
        );

        trigger.textContent =
            select.options[select.selectedIndex]?.textContent.trim() || '';

        wrapper.appendChild(trigger);


        /* Dropdown menu */

        const menu = document.createElement('div');

        menu.className = 'rf-dropdown-menu';

        menu.setAttribute('role', 'listbox');

        menu.setAttribute(
            'aria-label',
            select.getAttribute('aria-label') || 'Select an option'
        );

        dropdownCounter++;

        menu.id = 'rf-dropdown-' + dropdownCounter;

        trigger.setAttribute(
            'aria-controls',
            menu.id
        );


        const dropdown = {
            wrapper: wrapper,
            select: select,
            trigger: trigger,
            menu: menu
        };


        /* Build options */

        Array.from(select.options).forEach(function (option, index) {

            const item = document.createElement('button');

            item.type = 'button';

            item.className = 'rf-dropdown-option';

            item.setAttribute('role', 'option');

            item.textContent = option.textContent.trim();

            item.disabled = option.disabled;

            item.setAttribute(
                'aria-selected',
                index === select.selectedIndex ? 'true' : 'false'
            );

            item.addEventListener('click', function () {

                selectOption(dropdown, index);

            });

            menu.appendChild(item);

        });


        /*
         * Append menu directly to body.
         * This prevents parent overflow clipping.
         */

        document.body.appendChild(menu);


        /* Trigger click */

        trigger.addEventListener('click', function (event) {

            event.preventDefault();

            openDropdown(dropdown);

        });


        /* Trigger keyboard support */

        trigger.addEventListener('keydown', function (event) {

            const enabledOptions = Array.from(
                menu.querySelectorAll(
                    '.rf-dropdown-option:not(:disabled)'
                )
            );

            let currentIndex = enabledOptions.findIndex(function (item) {
                return item.classList.contains('is-selected');
            });

            if (event.key === 'ArrowDown') {

                event.preventDefault();

                if (activeDropdown !== dropdown) {
                    openDropdown(dropdown);
                }

                currentIndex = Math.min(
                    currentIndex + 1,
                    enabledOptions.length - 1
                );

                enabledOptions[currentIndex]?.focus();

            } else if (event.key === 'ArrowUp') {

                event.preventDefault();

                if (activeDropdown !== dropdown) {
                    openDropdown(dropdown);
                }

                currentIndex = Math.max(
                    currentIndex - 1,
                    0
                );

                enabledOptions[currentIndex]?.focus();

            } else if (
                event.key === 'Enter' ||
                event.key === ' '
            ) {

                event.preventDefault();

                if (activeDropdown !== dropdown) {
                    openDropdown(dropdown);
                }

            } else if (event.key === 'Escape') {

                event.preventDefault();

                closeDropdown();

            }

        });


        /* Menu keyboard navigation */

        menu.addEventListener('keydown', function (event) {

            const options = Array.from(
                menu.querySelectorAll(
                    '.rf-dropdown-option:not(:disabled)'
                )
            );

            const currentIndex = options.indexOf(
                document.activeElement
            );

            if (event.key === 'ArrowDown') {

                event.preventDefault();

                options[
                    Math.min(currentIndex + 1, options.length - 1)
                ]?.focus();

            } else if (event.key === 'ArrowUp') {

                event.preventDefault();

                options[
                    Math.max(currentIndex - 1, 0)
                ]?.focus();

            } else if (event.key === 'Home') {

                event.preventDefault();

                options[0]?.focus();

            } else if (event.key === 'End') {

                event.preventDefault();

                options[options.length - 1]?.focus();

            } else if (event.key === 'Escape') {

                event.preventDefault();

                closeDropdown(true);

            }

        });


        /* Native select change synchronization */

        select.addEventListener('change', function () {

            trigger.textContent =
                select.options[select.selectedIndex]?.textContent.trim() || '';

            updateSelectedOption(dropdown);

        });


        updateSelectedOption(dropdown);

    }


    /* =====================================================
       INITIALIZE ALL CUSTOM DROPDOWNS
    ===================================================== */

    document.querySelectorAll(
        'select.rf-mobile-dropdown'
    ).forEach(createDropdown);


    /* =====================================================
       CLOSE ON OUTSIDE CLICK
    ===================================================== */

    document.addEventListener('click', function (event) {

        if (!activeDropdown) return;

        if (
            activeDropdown.wrapper.contains(event.target) ||
            activeDropdown.menu.contains(event.target)
        ) {
            return;
        }

        closeDropdown();

    });


    /* =====================================================
       REPOSITION ON RESIZE
    ===================================================== */

    window.addEventListener('resize', function () {

        if (activeDropdown) {
            positionDropdown(activeDropdown);
        }

    });


    /* =====================================================
       REPOSITION ON SCROLL
    ===================================================== */

    window.addEventListener('scroll', function () {

        if (activeDropdown) {
            positionDropdown(activeDropdown);
        }

    }, true);


    /* =====================================================
       ESCAPE KEY
    ===================================================== */

    document.addEventListener('keydown', function (event) {

        if (event.key === 'Escape' && activeDropdown) {
            closeDropdown();
        }

    });

});
</script>

<?php

$listStmt->close();

/* =========================================================
   SHARED ADMIN FOOTER
========================================================= */

require_once __DIR__ . '/../../admin/includes/footer.php';

?>