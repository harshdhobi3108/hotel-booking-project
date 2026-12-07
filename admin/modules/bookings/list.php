<?php

date_default_timezone_set('Asia/Kolkata');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/db.php';

/* =========================================
   CSRF TOKEN
========================================= */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* =========================================
   HELPER FUNCTIONS
========================================= */

function e($value): string
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function formatBookingDate($date): string
{
    if (empty($date)) {
        return '—';
    }

    $timestamp = strtotime($date);

    return $timestamp
        ? date('d M Y', $timestamp)
        : '—';
}

function formatBookingMoney($amount): string
{
    return '₹' . number_format((float)$amount, 2);
}

function bookingStatusClass($status): string
{
    $status = strtolower(trim((string)($status ?? '')));

    if ($status === 'confirmed') {
        return 'confirmed';
    }

    if ($status === 'cancelled') {
        return 'cancelled';
    }

    if ($status === 'pending') {
        return 'pending';
    }

    return 'unknown';
}

/* =========================================
   STAY WORKFLOW HELPERS
========================================= */

function stayStatusLabel($status): string
{
    $status = strtolower(trim((string)($status ?? 'not_requested')));

    $labels = [
        'not_requested' => 'Not Requested',
        'requested'     => 'Requested',
        'approved'      => 'Approved',
        'checked_in'    => 'Checked In',
        'rejected'      => 'Rejected',
        'completed'     => 'Completed'
    ];

    return $labels[$status] ?? ucwords(str_replace('_', ' ', $status));
}

function stayStatusClass($status): string
{
    $status = strtolower(trim((string)($status ?? 'not_requested')));

    $classes = [
        'not_requested' => 'stay-neutral',
        'requested'     => 'stay-requested',
        'approved'      => 'stay-approved',
        'checked_in'    => 'stay-completed',
        'rejected'      => 'stay-rejected',
        'completed'     => 'stay-completed'
    ];

    return $classes[$status] ?? 'stay-neutral';
}

function stayStatusIcon($status): string
{
    $status = strtolower(trim((string)($status ?? 'not_requested')));

    $icons = [
        'not_requested' => 'fa-minus-circle',
        'requested'     => 'fa-clock',
        'approved'      => 'fa-circle-check',
        'checked_in'    => 'fa-door-open',
        'rejected'      => 'fa-circle-xmark',
        'completed'     => 'fa-check-double'
    ];

    return $icons[$status] ?? 'fa-circle-info';
}

/* =========================================
   FLASH MESSAGES
========================================= */

$successMessage = $_SESSION['success'] ?? '';
$errorMessage = $_SESSION['error'] ?? '';

unset($_SESSION['success'], $_SESSION['error']);

/* =========================================
   SEARCH & FILTER
========================================= */

$search = trim($_GET['search'] ?? '');
$filter = strtolower(trim($_GET['status'] ?? 'all'));

$allowedFilters = [
    'all',
    'active',
    'pending',
    'cancelled'
];

if (!in_array($filter, $allowedFilters, true)) {
    $filter = 'all';
}

/* =========================================
   BOOKING STATISTICS
========================================= */

$stats = [
    'total' => 0,
    'active' => 0,
    'pending' => 0,
    'cancelled' => 0,
    'checkin_requests' => 0,
    'checkout_requests' => 0
];

$statsQuery = "
    SELECT
        COUNT(*) AS total,

        COALESCE(SUM(
            CASE
                WHEN LOWER(TRIM(COALESCE(o.booking_status, ''))) = 'confirmed'
                THEN 1 ELSE 0
            END
        ), 0) AS active,

        COALESCE(SUM(
            CASE
                WHEN LOWER(TRIM(COALESCE(o.booking_status, ''))) = 'pending'
                 AND o.created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
                THEN 1 ELSE 0
            END
        ), 0) AS pending,

        COALESCE(SUM(
            CASE
                WHEN LOWER(TRIM(COALESCE(o.booking_status, ''))) = 'cancelled'
                THEN 1 ELSE 0
            END
        ), 0) AS cancelled,

        COALESCE(SUM(
            CASE
                WHEN LOWER(TRIM(COALESCE(w.checkin_status, 'not_requested'))) = 'requested'
                 AND LOWER(TRIM(COALESCE(o.booking_status, ''))) = 'confirmed'
                THEN 1 ELSE 0
            END
        ), 0) AS checkin_requests,

        COALESCE(SUM(
            CASE
                WHEN LOWER(TRIM(COALESCE(w.checkout_status, 'not_requested'))) = 'requested'
                 AND LOWER(TRIM(COALESCE(o.booking_status, ''))) = 'confirmed'
                THEN 1 ELSE 0
            END
        ), 0) AS checkout_requests

    FROM orders o

    LEFT JOIN booking_stay_workflows w
        ON w.order_id = o.id
";

$statsResult = $conn->query($statsQuery);

if ($statsResult) {

    $statsRow = $statsResult->fetch_assoc();

    foreach ($stats as $key => $value) {
        $stats[$key] = (int)($statsRow[$key] ?? 0);
    }

} else {

    error_log(
        'Booking statistics query failed: ' . $conn->error
    );
}

/* =========================================
   BOOKING QUERY
========================================= */

$sql = "
    SELECT
        o.id,
        o.user_id,
        o.user_name,
        o.email,
        o.room_id,
        o.booking_date,
        o.check_out,
        o.booking_time,
        o.amount,
        o.payment_method,
        o.booking_status,
        o.cancelled_at,
        o.created_at,

        r.name AS room_name,

        COALESCE(
            w.checkin_status,
            'not_requested'
        ) AS checkin_status,

        COALESCE(
            w.checkout_status,
            'not_requested'
        ) AS checkout_status,

        w.expected_arrival_time,
        w.guest_count,
        w.checkin_requested_at,
        w.actual_checkin_at,
        w.checkout_requested_at,
        w.actual_checkout_at,

        COALESCE(w.payment_verified, 0) AS payment_verified,
        COALESCE(w.room_cleared, 0) AS room_cleared,
        COALESCE(w.checkout_override, 0) AS checkout_override

    FROM orders o

    LEFT JOIN rooms r
        ON o.room_id = r.id

    LEFT JOIN booking_stay_workflows w
        ON w.order_id = o.id

    WHERE 1 = 1
";

$params = [];
$types = '';

/* =========================================
   STATUS FILTER
========================================= */

if ($filter === 'active') {

    $sql .= "
        AND LOWER(TRIM(COALESCE(o.booking_status, ''))) = ?
    ";

    $params[] = 'confirmed';
    $types .= 's';

} elseif ($filter === 'pending') {

    $sql .= "
        AND LOWER(TRIM(COALESCE(o.booking_status, ''))) = ?
        AND o.created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
    ";

    $params[] = 'pending';
    $types .= 's';

} elseif ($filter === 'cancelled') {

    $sql .= "
        AND LOWER(TRIM(COALESCE(o.booking_status, ''))) = ?
    ";

    $params[] = 'cancelled';
    $types .= 's';
}

/* =========================================
   SEARCH
========================================= */

if ($search !== '') {

    $sql .= "
        AND (
            CAST(o.id AS CHAR) LIKE ?
            OR o.user_name LIKE ?
            OR o.email LIKE ?
            OR r.name LIKE ?
        )
    ";

    $searchTerm = '%' . $search . '%';

    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;

    $types .= 'ssss';
}

/* =========================================
   SORTING
========================================= */

$sql .= "
    ORDER BY o.created_at DESC, o.id DESC
";

/* =========================================
   PREPARE QUERY
========================================= */

$stmt = $conn->prepare($sql);

if (!$stmt) {

    error_log(
        'Booking query preparation failed: ' . $conn->error
    );

    http_response_code(500);
    die('Unable to load reservations. Please try again later.');
}

/* BIND PARAMETERS */

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

/* EXECUTE QUERY */

if (!$stmt->execute()) {

    error_log(
        'Booking query execution failed: ' . $stmt->error
    );

    $stmt->close();

    http_response_code(500);
    die('Unable to load reservations. Please try again later.');
}

$result = $stmt->get_result();

$bookings = [];

while ($bookingRow = $result->fetch_assoc()) {
    $bookings[] = $bookingRow;
}

$stmt->close();

/* =========================================
   FILTER LABELS
========================================= */

$filterLabels = [
    'all' => 'All Reservations',
    'active' => 'Confirmed',
    'pending' => 'Pending',
    'cancelled' => 'Cancelled'
];

$filterCounts = [
    'all' => $stats['total'],
    'active' => $stats['active'],
    'pending' => $stats['pending'],
    'cancelled' => $stats['cancelled']
];

?>

<?php require_once __DIR__ . '/../../includes/header.php'; ?>

<style>

/* =========================================
   HOTEL LUX - RESERVATION MANAGEMENT
========================================= */

.booking-page {
    width: 100%;
    max-width: 1700px;
    margin: 0 auto;
    padding: 28px;
    color: #25263a;
    font-family: inherit;
}

.booking-page *,
.booking-page *::before,
.booking-page *::after {
    box-sizing: border-box;
}

/* PAGE HEADER */

.booking-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 20px;
    flex-wrap: wrap;
    margin-bottom: 25px;
}

.booking-heading {
    min-width: 250px;
}

.booking-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    margin-bottom: 9px;
    color: #7164aa;
    font-size: 10px;
    font-weight: 750;
    text-transform: uppercase;
    letter-spacing: 1.2px;
}

.booking-heading h1 {
    margin: 0;
    color: #25263a;
    font-size: 27px;
    font-weight: 750;
    letter-spacing: -0.7px;
}

.booking-heading p {
    margin: 8px 0 0;
    color: #85869a;
    font-size: 13px;
    line-height: 1.6;
}

.header-meta {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 13px;
    background: #ffffff;
    border: 1px solid #e9e8f0;
    border-radius: 9px;
    color: #647087;
    font-size: 11px;
    font-weight: 650;
    white-space: nowrap;
}

.header-meta i {
    color: #7164aa;
}

/* ALERTS */

.booking-alert {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 14px 16px;
    margin-bottom: 19px;
    border-radius: 9px;
    font-size: 12px;
    font-weight: 600;
}

.booking-alert i {
    font-size: 15px;
}

.booking-alert.success {
    color: #18764d;
    background: #edf8f2;
    border: 1px solid #d3ecde;
}

.booking-alert.error {
    color: #b83c3c;
    background: #fff1f1;
    border: 1px solid #f5d9d9;
}

/* STATISTICS */

.stats-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 24px;
}

.stat-card {
    position: relative;
    min-width: 0;
    padding: 19px;
    background: #ffffff;
    border: 1px solid #eae9f0;
    border-radius: 11px;
    box-shadow: 0 3px 12px rgba(35, 30, 70, .025);
    transition: .2s ease;
}

.stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 7px 18px rgba(35, 30, 70, .06);
}

.stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-bottom: 16px;
}

.stat-label {
    color: #77788d;
    font-size: 10px;
    font-weight: 750;
    text-transform: uppercase;
    letter-spacing: .45px;
}

.stat-icon {
    width: 34px;
    height: 34px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    border-radius: 9px;
    font-size: 14px;
}

.stat-icon.purple {
    color: #6254a5;
    background: #f0edfa;
}

.stat-icon.green {
    color: #16865b;
    background: #e6f5ed;
}

.stat-icon.orange {
    color: #bd7416;
    background: #fff3df;
}

.stat-icon.red {
    color: #b54747;
    background: #fdeaea;
}

.stat-icon.blue {
    color: #31669d;
    background: #edf4fc;
}

.stat-icon.teal {
    color: #16817c;
    background: #e7f6f4;
}

.stat-number {
    color: #292a40;
    font-size: 28px;
    font-weight: 750;
    line-height: 1;
    letter-spacing: -1px;
}

.stat-description {
    margin-top: 9px;
    color: #9696a7;
    font-size: 10px;
    line-height: 1.5;
}

/* PANEL */

.booking-panel {
    overflow: hidden;
    background: #ffffff;
    border: 1px solid #e9e8f0;
    border-radius: 12px;
    box-shadow: 0 3px 14px rgba(35, 30, 70, .035);
}

.panel-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    padding: 21px 22px;
    border-bottom: 1px solid #eeedf3;
}

.panel-heading h2 {
    margin: 0;
    color: #2b2b42;
    font-size: 16px;
    font-weight: 750;
}

.panel-heading p {
    margin: 5px 0 0;
    color: #9292a3;
    font-size: 11px;
    line-height: 1.5;
}

.record-count {
    padding: 8px 11px;
    color: #6254a5;
    background: #f3f0fa;
    border: 1px solid #e9e4f4;
    border-radius: 7px;
    font-size: 10px;
    font-weight: 750;
    white-space: nowrap;
}

/* FILTERS */

.filter-area {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 14px;
    padding: 16px 21px;
    border-bottom: 1px solid #eeedf3;
}

.filter-tabs {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 7px;
}

.filter-tab {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 9px 11px;
    color: #77788d;
    background: #fff;
    border: 1px solid #e9e8f0;
    border-radius: 7px;
    text-decoration: none;
    font-size: 10px;
    font-weight: 700;
    transition: .2s ease;
}

.filter-tab:hover {
    color: #6254a5;
    border-color: #d9d2ef;
    background: #faf9fd;
}

.filter-tab.active {
    color: #fff;
    background: #6254a5;
    border-color: #6254a5;
}

.filter-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 20px;
    height: 19px;
    padding: 0 5px;
    border-radius: 5px;
    color: #6e6e84;
    background: #f0eff4;
    font-size: 9px;
    font-weight: 750;
}

.filter-tab.active .filter-count {
    color: #fff;
    background: rgba(255,255,255,.19);
}

/* SEARCH */

.search-form {
    display: flex;
    align-items: center;
    gap: 8px;
    width: 100%;
    max-width: 365px;
}

.search-input-wrap {
    position: relative;
    flex: 1;
    min-width: 0;
}

.search-input-wrap i {
    position: absolute;
    top: 50%;
    left: 12px;
    color: #9292a3;
    font-size: 12px;
    transform: translateY(-50%);
    pointer-events: none;
}

.search-form input {
    width: 100%;
    height: 38px;
    padding: 0 12px 0 34px;
    color: #35354a;
    background: #fff;
    border: 1px solid #e6e5ed;
    border-radius: 7px;
    outline: none;
    font-family: inherit;
    font-size: 11px;
    transition: .2s ease;
}

.search-form input:focus {
    border-color: #8b80bd;
    box-shadow: 0 0 0 3px rgba(119,105,181,.08);
}

.search-form input::placeholder {
    color: #a0a0b0;
}

.search-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    height: 38px;
    padding: 0 14px;
    color: #fff;
    background: #6254a5;
    border: 1px solid #6254a5;
    border-radius: 7px;
    cursor: pointer;
    font-family: inherit;
    font-size: 11px;
    font-weight: 700;
    transition: .2s ease;
}

.search-btn:hover {
    background: #51448f;
}

/* TABLE */

.table-wrapper {
    width: 100%;
    overflow-x: auto;
}

.booking-table {
    width: 100%;
    min-width: 1280px;
    border-collapse: collapse;
}

.booking-table thead th {
    padding: 14px 16px;
    color: #85869a;
    background: #f8f8fb;
    border-bottom: 1px solid #eae9f0;
    text-align: left;
    text-transform: uppercase;
    letter-spacing: .55px;
    font-size: 9px;
    font-weight: 750;
    white-space: nowrap;
}

.booking-table tbody td {
    padding: 15px 16px;
    color: #55556b;
    border-bottom: 1px solid #f0eff4;
    vertical-align: middle;
    font-size: 11px;
}

.booking-table tbody tr {
    transition: background .15s ease;
}

.booking-table tbody tr:hover {
    background: #faf9fd;
}

.booking-table tbody tr:last-child td {
    border-bottom: none;
}

/* BOOKING ID */

.booking-id {
    display: inline-flex;
    align-items: center;
    padding: 6px 8px;
    color: #6254a5;
    background: #f2effa;
    border: 1px solid #e9e4f4;
    border-radius: 6px;
    font-size: 10px;
    font-weight: 750;
    white-space: nowrap;
}

/* GUEST */

.guest-info {
    min-width: 150px;
}

.guest-name {
    margin-bottom: 5px;
    color: #303047;
    font-size: 11px;
    font-weight: 750;
}

.guest-email {
    color: #9292a3;
    font-size: 10px;
    overflow-wrap: anywhere;
}

/* ROOM */

.room-name {
    margin-bottom: 5px;
    color: #3e3e55;
    font-size: 11px;
    font-weight: 700;
}

.room-id {
    color: #9999a9;
    font-size: 10px;
}

/* DATE */

.date-info {
    display: flex;
    flex-direction: column;
    gap: 6px;
    white-space: nowrap;
}

.date-line {
    display: flex;
    align-items: center;
    gap: 8px;
    color: #626277;
    font-size: 10px;
}

.date-line strong {
    width: 25px;
    color: #9292a3;
    font-size: 9px;
    font-weight: 750;
}

/* AMOUNT */

.amount-text {
    color: #303047;
    font-size: 11px;
    font-weight: 750;
    white-space: nowrap;
}

/* RESERVATION STATUS */

.status-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 7px 9px;
    border-radius: 6px;
    font-size: 9px;
    font-weight: 750;
    text-transform: capitalize;
    white-space: nowrap;
}

.status-badge::before {
    content: "";
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: currentColor;
}

.status-badge.confirmed {
    color: #13764e;
    background: #e6f5ed;
}

.status-badge.pending {
    color: #a87519;
    background: #fff5e2;
}

.status-badge.cancelled {
    color: #a33d3d;
    background: #fdeaea;
}

.status-badge.unknown {
    color: #697587;
    background: #eef0f4;
}

/* STAY PROGRESS */

.stay-progress {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 8px;
    min-width: 145px;
}

.stay-line {
    display: flex;
    align-items: center;
    gap: 7px;
}

.stay-line-label {
    width: 36px;
    color: #85869a;
    font-size: 9px;
    font-weight: 750;
    text-transform: uppercase;
}

.stay-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 6px 8px;
    border-radius: 6px;
    font-size: 9px;
    font-weight: 750;
    white-space: nowrap;
}

.stay-badge i {
    font-size: 9px;
}

.stay-neutral {
    color: #707589;
    background: #f0f1f5;
}

.stay-requested {
    color: #a66b13;
    background: #fff4df;
}

.stay-approved {
    color: #31669d;
    background: #edf4fc;
}

.stay-completed {
    color: #168057;
    background: #e7f5ed;
}

.stay-rejected {
    color: #ae4444;
    background: #fdeeee;
}

/* ACTIONS */

.action-buttons {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 6px;
    min-width: 220px;
}

.action-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-height: 31px;
    padding: 7px 9px;
    border: 1px solid transparent;
    border-radius: 6px;
    text-decoration: none;
    cursor: pointer;
    font-family: inherit;
    font-size: 9px;
    font-weight: 700;
    white-space: nowrap;
    transition: .2s ease;
}

.action-btn:hover {
    transform: translateY(-1px);
}

.view-btn {
    color: #6254a5;
    background: #f2effa;
    border-color: #e9e4f4;
}

.view-btn:hover {
    background: #e9e4f4;
}

.manage-btn {
    color: #31669d;
    background: #edf4fc;
    border-color: #e0ebf8;
}

.manage-btn:hover {
    background: #e0ebf8;
}

.cancel-btn {
    color: #a33d3d;
    background: #fff1f1;
    border-color: #f6dfdf;
}

.cancel-btn:hover {
    background: #ffe4e4;
}

.cancel-form {
    display: inline-flex;
    margin: 0;
}

/* RESULTS FOOTER */

.results-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    padding: 13px 21px;
    color: #9999a9;
    background: #fcfcfe;
    border-top: 1px solid #eeedf3;
    font-size: 10px;
}

.results-footer strong {
    color: #55556b;
}

/* EMPTY STATE */

.empty-state {
    padding: 65px 20px;
    text-align: center;
}

.empty-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 54px;
    height: 54px;
    margin: 0 auto 15px;
    color: #7164aa;
    background: #f2eff9;
    border-radius: 14px;
    font-size: 21px;
}

.empty-state h3 {
    margin: 0 0 7px;
    color: #34344b;
    font-size: 16px;
    font-weight: 750;
}

.empty-state p {
    max-width: 430px;
    margin: 0 auto;
    color: #9292a3;
    font-size: 12px;
    line-height: 1.7;
}

/* RESPONSIVE */

@media (max-width: 1200px) {
    .booking-page {
        padding: 22px;
    }

    .stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 850px) {
    .filter-area {
        align-items: stretch;
        flex-direction: column;
    }

    .search-form {
        max-width: none;
    }
}

@media (max-width: 600px) {
    .booking-page {
        padding: 14px;
    }

    .booking-heading h1 {
        font-size: 23px;
    }

    .booking-header {
        flex-direction: column;
    }

    .stats-grid {
        gap: 10px;
    }

    .stat-card {
        padding: 14px;
    }

    .stat-number {
        font-size: 25px;
    }

    .stat-label {
        font-size: 9px;
    }

    .panel-header {
        padding: 16px;
    }

    .filter-area {
        padding: 14px;
    }

    .filter-tabs {
        gap: 6px;
    }

    .filter-tab {
        padding: 8px 9px;
        font-size: 10px;
    }

    .results-footer {
        padding: 12px 15px;
    }
}

@media (max-width: 380px) {
    .stats-grid {
        grid-template-columns: 1fr;
    }

    .stat-top {
        margin-bottom: 12px;
    }
}

</style>

<div class="booking-page">

    <!-- PAGE HEADER -->

    <div class="booking-header">

        <div class="booking-heading">

            <div class="booking-eyebrow">
                <i class="fa-solid fa-hotel"></i>
                Hotel Operations
            </div>

            <h1>Reservation Management</h1>

            <p>
                Manage guest reservations, monitor booking activity and coordinate guest arrivals and departures.
            </p>

        </div>

        <div class="header-meta">
            <i class="fa-regular fa-calendar-check"></i>
            Reservation Overview
        </div>

    </div>

    <!-- FLASH MESSAGES -->

    <?php if ($successMessage !== ''): ?>

        <div class="booking-alert success">
            <i class="fa-solid fa-circle-check"></i>

            <span>
                <?php echo e($successMessage); ?>
            </span>
        </div>

    <?php endif; ?>

    <?php if ($errorMessage !== ''): ?>

        <div class="booking-alert error">
            <i class="fa-solid fa-circle-exclamation"></i>

            <span>
                <?php echo e($errorMessage); ?>
            </span>
        </div>

    <?php endif; ?>

    <!-- STATISTICS -->

    <div class="stats-grid">

        <div class="stat-card">

            <div class="stat-top">
                <span class="stat-label">Total Reservations</span>

                <div class="stat-icon purple">
                    <i class="fa-solid fa-calendar-days"></i>
                </div>
            </div>

            <div class="stat-number">
                <?php echo number_format($stats['total']); ?>
            </div>

            <div class="stat-description">
                All reservation records
            </div>

        </div>

        <div class="stat-card">

            <div class="stat-top">
                <span class="stat-label">Confirmed Reservations</span>

                <div class="stat-icon green">
                    <i class="fa-solid fa-circle-check"></i>
                </div>
            </div>

            <div class="stat-number">
                <?php echo number_format($stats['active']); ?>
            </div>

            <div class="stat-description">
                Successfully confirmed bookings
            </div>

        </div>

        <div class="stat-card">

            <div class="stat-top">
                <span class="stat-label">Active Pending Holds</span>

                <div class="stat-icon orange">
                    <i class="fa-solid fa-clock"></i>
                </div>
            </div>

            <div class="stat-number">
                <?php echo number_format($stats['pending']); ?>
            </div>

            <div class="stat-description">
                Pending bookings within 15 minutes
            </div>

        </div>

        <div class="stat-card">

            <div class="stat-top">
                <span class="stat-label">Cancelled Reservations</span>

                <div class="stat-icon red">
                    <i class="fa-solid fa-ban"></i>
                </div>
            </div>

            <div class="stat-number">
                <?php echo number_format($stats['cancelled']); ?>
            </div>

            <div class="stat-description">
                Cancelled reservation records
            </div>

        </div>

        <div class="stat-card">

            <div class="stat-top">
                <span class="stat-label">Check-in Requests</span>

                <div class="stat-icon blue">
                    <i class="fa-solid fa-door-open"></i>
                </div>
            </div>

            <div class="stat-number">
                <?php echo number_format($stats['checkin_requests']); ?>
            </div>

            <div class="stat-description">
                Guests waiting for arrival verification
            </div>

        </div>

        <div class="stat-card">

            <div class="stat-top">
                <span class="stat-label">Checkout Requests</span>

                <div class="stat-icon teal">
                    <i class="fa-solid fa-right-from-bracket"></i>
                </div>
            </div>

            <div class="stat-number">
                <?php echo number_format($stats['checkout_requests']); ?>
            </div>

            <div class="stat-description">
                Guest departures awaiting processing
            </div>

        </div>

    </div>

    <!-- RESERVATION PANEL -->

    <section class="booking-panel">

        <div class="panel-header">

            <div class="panel-heading">

                <h2>Reservation Records</h2>

                <p>
                    Review booking information, stay progress and individual reservation records.
                </p>

            </div>

            <div class="record-count">
                <?php echo number_format(count($bookings)); ?> Records
            </div>

        </div>

        <!-- FILTERS AND SEARCH -->

        <div class="filter-area">

            <div class="filter-tabs">

                <?php foreach ($filterLabels as $key => $label): ?>

                    <a
                        href="?status=<?php echo e($key); ?>&search=<?php echo urlencode($search); ?>"
                        class="filter-tab <?php echo $filter === $key ? 'active' : ''; ?>"
                    >

                        <?php echo e($label); ?>

                        <span class="filter-count">
                            <?php echo number_format($filterCounts[$key]); ?>
                        </span>

                    </a>

                <?php endforeach; ?>

            </div>

            <form method="GET" class="search-form">

                <input
                    type="hidden"
                    name="status"
                    value="<?php echo e($filter); ?>"
                >

                <div class="search-input-wrap">

                    <i class="fa-solid fa-magnifying-glass"></i>

                    <input
                        type="search"
                        name="search"
                        placeholder="Search booking, guest, email or room..."
                        value="<?php echo e($search); ?>"
                        autocomplete="off"
                    >

                </div>

                <button type="submit" class="search-btn">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    Search
                </button>

            </form>

        </div>

        <!-- RESERVATION TABLE -->

        <?php if (count($bookings) > 0): ?>

            <div class="table-wrapper">

                <table class="booking-table">

                    <thead>
                        <tr>
                            <th>Booking ID</th>
                            <th>Guest Information</th>
                            <th>Room Details</th>
                            <th>Stay Period</th>
                            <th>Amount</th>
                            <th>Reservation</th>
                            <th>Stay Progress</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($bookings as $row): ?>

                            <?php

                            $status = strtolower(
                                trim($row['booking_status'] ?? 'pending')
                            );

                            $checkinStatus = strtolower(
                                trim($row['checkin_status'] ?? 'not_requested')
                            );

                            $checkoutStatus = strtolower(
                                trim($row['checkout_status'] ?? 'not_requested')
                            );

                            ?>

                            <tr>

                                <!-- BOOKING ID -->

                                <td>
                                    <span class="booking-id">
                                        #HL-<?php echo (int)$row['id']; ?>
                                    </span>
                                </td>

                                <!-- GUEST -->

                                <td>

                                    <div class="guest-info">

                                        <div class="guest-name">
                                            <?php echo e($row['user_name'] ?: 'Guest'); ?>
                                        </div>

                                        <div class="guest-email">
                                            <?php echo e($row['email']); ?>
                                        </div>

                                    </div>

                                </td>

                                <!-- ROOM -->

                                <td>

                                    <div class="room-name">
                                        <?php echo e($row['room_name'] ?: 'Room unavailable'); ?>
                                    </div>

                                    <div class="room-id">
                                        Room ID: <?php echo (int)$row['room_id']; ?>
                                    </div>

                                </td>

                                <!-- STAY PERIOD -->

                                <td>

                                    <div class="date-info">

                                        <div class="date-line">
                                            <strong>IN</strong>

                                            <span>
                                                <?php echo e(formatBookingDate($row['booking_date'])); ?>
                                            </span>
                                        </div>

                                        <div class="date-line">
                                            <strong>OUT</strong>

                                            <span>
                                                <?php echo e(formatBookingDate($row['check_out'])); ?>
                                            </span>
                                        </div>

                                    </div>

                                </td>

                                <!-- AMOUNT -->

                                <td>
                                    <span class="amount-text">
                                        <?php echo e(formatBookingMoney($row['amount'])); ?>
                                    </span>
                                </td>

                                <!-- RESERVATION STATUS -->

                                <td>

                                    <span class="status-badge <?php echo e(bookingStatusClass($status)); ?>">
                                        <?php echo e($status); ?>
                                    </span>

                                </td>

                                <!-- STAY PROGRESS -->

                                <td>

                                    <div class="stay-progress">

                                        <div class="stay-line">

                                            <span class="stay-line-label">
                                                Check-in
                                            </span>

                                            <span class="stay-badge <?php echo e(stayStatusClass($checkinStatus)); ?>">

                                                <i class="fa-solid <?php echo e(stayStatusIcon($checkinStatus)); ?>"></i>

                                                <?php echo e(stayStatusLabel($checkinStatus)); ?>

                                            </span>

                                        </div>

                                        <div class="stay-line">

                                            <span class="stay-line-label">
                                                Checkout
                                            </span>

                                            <span class="stay-badge <?php echo e(stayStatusClass($checkoutStatus)); ?>">

                                                <i class="fa-solid <?php echo e(stayStatusIcon($checkoutStatus)); ?>"></i>

                                                <?php echo e(stayStatusLabel($checkoutStatus)); ?>

                                            </span>

                                        </div>

                                    </div>

                                </td>

                                <!-- ACTIONS -->

                                <td>

                                    <div class="action-buttons">

                                        <a
                                            href="view.php?id=<?php echo (int)$row['id']; ?>"
                                            class="action-btn view-btn"
                                            title="View reservation and stay details"
                                        >
                                            <i class="fa-regular fa-eye"></i>
                                            View
                                        </a>

                                        <?php if ($status === 'confirmed'): ?>

                                            <a
                                                href="edit.php?id=<?php echo (int)$row['id']; ?>"
                                                class="action-btn manage-btn"
                                                title="Manage reservation"
                                            >
                                                <i class="fa-solid fa-pen-to-square"></i>
                                                Manage
                                            </a>

                                            <form
                                                method="POST"
                                                action="update_status.php"
                                                class="cancel-form"
                                                onsubmit="return confirm('Are you sure you want to cancel this reservation?');"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="order_id"
                                                    value="<?php echo (int)$row['id']; ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?php echo e($_SESSION['csrf_token']); ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    class="action-btn cancel-btn"
                                                    title="Cancel reservation"
                                                >
                                                    <i class="fa-solid fa-xmark"></i>
                                                    Cancel
                                                </button>

                                            </form>

                                        <?php endif; ?>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

            <!-- RESULTS FOOTER -->

            <div class="results-footer">

                <span>
                    Displaying
                    <strong><?php echo number_format(count($bookings)); ?></strong>
                    reservation(s)
                </span>

                <span>
                    Sorted by latest booking
                </span>

            </div>

        <?php else: ?>

            <!-- EMPTY STATE -->

            <div class="empty-state">

                <div class="empty-icon">
                    <i class="fa-solid fa-calendar-xmark"></i>
                </div>

                <h3>No Reservations Found</h3>

                <p>

                    <?php if ($search !== ''): ?>

                        No reservations match
                        "<?php echo e($search); ?>".
                        Try another search term or change the selected filter.

                    <?php else: ?>

                        There are currently no reservations in this category.

                    <?php endif; ?>

                </p>

            </div>

        <?php endif; ?>

    </section>

</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
