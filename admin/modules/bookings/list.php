
<?php
date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/db.php';

/* =========================================
   CSRF TOKEN
========================================= */
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* =========================================
   FLASH MESSAGES
========================================= */
$successMessage = $_SESSION['success'] ?? '';
$errorMessage   = $_SESSION['error'] ?? '';

unset($_SESSION['success'], $_SESSION['error']);

/* =========================================
   SEARCH & FILTER
========================================= */
$search = trim($_GET['search'] ?? '');
$filter = strtolower(trim($_GET['status'] ?? 'all'));

$allowedFilters = ['all', 'active', 'pending', 'cancelled'];

if (!in_array($filter, $allowedFilters, true)) {
    $filter = 'all';
}

/* =========================================
   BOOKING STATISTICS
   Active pending holds = created within 15 minutes.
   Expired pending records are excluded from the
   Pending count but remain in All Reservations.
========================================= */
$stats = [
    'total'         => 0,
    'active'        => 0,
    'pending'       => 0,
    'pending_total' => 0,
    'cancelled'     => 0
];

$statsQuery = "
    SELECT
        COUNT(*) AS total,

        COALESCE(SUM(
            CASE
                WHEN LOWER(TRIM(COALESCE(booking_status, ''))) = 'confirmed'
                THEN 1 ELSE 0
            END
        ), 0) AS active,

        COALESCE(SUM(
            CASE
                WHEN LOWER(TRIM(COALESCE(booking_status, ''))) = 'pending'
                 AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
                THEN 1 ELSE 0
            END
        ), 0) AS pending,

        COALESCE(SUM(
            CASE
                WHEN LOWER(TRIM(COALESCE(booking_status, ''))) = 'pending'
                 AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
                THEN 1 ELSE 0
            END
        ), 0) AS pending_total,

        COALESCE(SUM(
            CASE
                WHEN LOWER(TRIM(COALESCE(booking_status, ''))) = 'cancelled'
                THEN 1 ELSE 0
            END
        ), 0) AS cancelled

    FROM orders
";

$statsResult = $conn->query($statsQuery);

if ($statsResult) {
    $statsRow = $statsResult->fetch_assoc();

    foreach ($stats as $key => $value) {
        $stats[$key] = (int)($statsRow[$key] ?? 0);
    }
} else {
    error_log('Booking statistics query failed: ' . $conn->error);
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
        r.name AS room_name

    FROM orders o

    LEFT JOIN rooms r
        ON o.room_id = r.id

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

    // Only show pending holds created within 15 minutes.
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
    error_log('Booking query preparation failed: ' . $conn->error);
    die('Unable to load reservations. Please try again later.');
}

/* BIND PARAMETERS */
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

/* EXECUTE QUERY */
if (!$stmt->execute()) {
    error_log('Booking query execution failed: ' . $stmt->error);
    $stmt->close();
    die('Unable to load reservations. Please try again later.');
}

$result = $stmt->get_result();

$bookings = [];

while ($bookingRow = $result->fetch_assoc()) {
    $bookings[] = $bookingRow;
}

$stmt->close();

/* =========================================
   HELPER FUNCTIONS
========================================= */
function e($value) {
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function formatBookingDate($date) {
    if (empty($date)) {
        return '—';
    }

    $timestamp = strtotime($date);

    return $timestamp
        ? date('d M Y', $timestamp)
        : '—';
}

function formatBookingMoney($amount) {
    return '₹' . number_format((float)$amount, 2);
}

function bookingStatusClass($status) {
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
   FILTER LABELS
========================================= */
$filterLabels = [
    'all'       => 'All Reservations',
    'active'    => 'Confirmed',
    'pending'   => 'Pending',
    'cancelled' => 'Cancelled'
];

?>

<?php require_once __DIR__ . '/../../includes/header.php'; ?>

<style>
/* =========================================
   RESERVATION MANAGEMENT
========================================= */

.booking-page {
    width: 100%;
    padding: 28px;
    color: #202b3c;
    font-family: inherit;
    box-sizing: border-box;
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
    margin-bottom: 25px;
}

.booking-heading h1 {
    margin: 0;
    color: #172235;
    font-size: 26px;
    font-weight: 750;
    letter-spacing: -0.7px;
}

.booking-heading p {
    margin: 8px 0 0;
    color: #8791a2;
    font-size: 13px;
    line-height: 1.6;
}

.header-meta {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 9px 13px;
    background: #ffffff;
    border: 1px solid #e8ebf1;
    border-radius: 9px;
    color: #647087;
    font-size: 11px;
    font-weight: 650;
    white-space: nowrap;
}

.header-meta i {
    color: #7162c5;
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
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 25px;
}

.stat-card {
    position: relative;
    min-width: 0;
    padding: 19px 20px;
    background: #ffffff;
    border: 1px solid #e8ebf1;
    border-radius: 12px;
    transition: border-color 0.2s, transform 0.2s;
}

.stat-card:hover {
    border-color: #d6d0f1;
    transform: translateY(-2px);
}

.stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-bottom: 17px;
}

.stat-label {
    color: #8791a2;
    font-size: 11px;
    font-weight: 650;
}

.stat-icon {
    width: 35px;
    height: 35px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 9px;
    font-size: 14px;
}

.stat-icon.purple {
    color: #6d5bc0;
    background: #f0edff;
}

.stat-icon.green {
    color: #21865c;
    background: #eaf7ef;
}

.stat-icon.orange {
    color: #bd7c24;
    background: #fff5e5;
}

.stat-icon.red {
    color: #c34c4c;
    background: #fff0f0;
}

.stat-number {
    color: #19263a;
    font-size: 28px;
    font-weight: 750;
    line-height: 1.2;
    letter-spacing: -0.8px;
}

.stat-description {
    margin-top: 7px;
    color: #9aa3b1;
    font-size: 10px;
}

/* MAIN PANEL */

.booking-panel {
    overflow: hidden;
    background: #ffffff;
    border: 1px solid #e8ebf1;
    border-radius: 12px;
}

.panel-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    padding: 21px 23px;
    border-bottom: 1px solid #edf0f4;
}

.panel-heading h2 {
    margin: 0;
    color: #1d293b;
    font-size: 16px;
    font-weight: 750;
}

.panel-heading p {
    margin: 6px 0 0;
    color: #929baa;
    font-size: 11px;
    line-height: 1.5;
}

.record-count {
    padding: 7px 11px;
    border-radius: 7px;
    background: #f5f4fb;
    color: #6b5bb5;
    font-size: 10px;
    font-weight: 700;
    white-space: nowrap;
}

/* FILTER AND SEARCH */

.filter-area {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    padding: 16px 22px;
    border-bottom: 1px solid #edf0f4;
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
    padding: 9px 12px;
    color: #687488;
    background: #ffffff;
    border: 1px solid #e9edf2;
    border-radius: 7px;
    text-decoration: none;
    font-size: 11px;
    font-weight: 650;
    transition: all 0.2s;
}

.filter-tab:hover {
    color: #6656b7;
    border-color: #d8d1f3;
    background: #faf9ff;
}

.filter-tab.active {
    color: #ffffff;
    background: #6556b8;
    border-color: #6556b8;
}

.filter-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 19px;
    height: 19px;
    padding: 0 5px;
    border-radius: 5px;
    background: #f0f1f5;
    color: #6d7889;
    font-size: 9px;
    font-weight: 750;
}

.filter-tab.active .filter-count {
    color: #ffffff;
    background: rgba(255,255,255,0.19);
}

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
    color: #929bab;
    font-size: 12px;
    transform: translateY(-50%);
    pointer-events: none;
}

.search-form input {
    width: 100%;
    height: 38px;
    padding: 0 12px 0 34px;
    color: #283448;
    background: #ffffff;
    border: 1px solid #e5e9ef;
    border-radius: 7px;
    outline: none;
    font-family: inherit;
    font-size: 11px;
    transition: border-color 0.2s, box-shadow 0.2s;
}

.search-form input::placeholder {
    color: #a0a8b5;
}

.search-form input:focus {
    border-color: #8274cd;
    box-shadow: 0 0 0 3px rgba(101,86,184,0.09);
}

.search-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    height: 38px;
    padding: 0 14px;
    color: #ffffff;
    background: #6556b8;
    border: 1px solid #6556b8;
    border-radius: 7px;
    cursor: pointer;
    font-family: inherit;
    font-size: 11px;
    font-weight: 700;
    transition: background 0.2s;
}

.search-btn:hover {
    background: #5546a5;
}

/* TABLE */

.table-wrapper {
    width: 100%;
    overflow-x: auto;
}

.booking-table {
    width: 100%;
    min-width: 1080px;
    border-collapse: collapse;
}

.booking-table thead th {
    padding: 14px 17px;
    color: #8490a1;
    background: #f8f9fb;
    border-bottom: 1px solid #e9edf2;
    text-align: left;
    text-transform: uppercase;
    letter-spacing: 0.55px;
    font-size: 9px;
    font-weight: 750;
    white-space: nowrap;
}

.booking-table tbody td {
    padding: 16px 17px;
    color: #4d596c;
    border-bottom: 1px solid #f0f2f5;
    vertical-align: middle;
    font-size: 11px;
}

.booking-table tbody tr {
    transition: background 0.15s;
}

.booking-table tbody tr:hover {
    background: #fafaff;
}

.booking-table tbody tr:last-child td {
    border-bottom: none;
}

/* BOOKING ID */

.booking-id {
    display: inline-flex;
    align-items: center;
    padding: 6px 8px;
    color: #6556b8;
    background: #f3f0ff;
    border-radius: 6px;
    font-size: 10px;
    font-weight: 750;
    white-space: nowrap;
}

/* GUEST */

.guest-info {
    min-width: 155px;
}

.guest-name {
    margin-bottom: 5px;
    color: #263247;
    font-size: 11px;
    font-weight: 750;
}

.guest-email {
    color: #929cab;
    font-size: 10px;
    overflow-wrap: anywhere;
}

/* ROOM */

.room-name {
    margin-bottom: 5px;
    color: #354258;
    font-size: 11px;
    font-weight: 700;
}

.room-id {
    color: #98a1ae;
    font-size: 10px;
}

/* DATES */

.date-info {
    display: flex;
    flex-direction: column;
    gap: 5px;
    white-space: nowrap;
}

.date-line {
    display: flex;
    align-items: center;
    gap: 7px;
    color: #647187;
    font-size: 10px;
}

.date-line strong {
    width: 24px;
    color: #929baa;
    font-size: 9px;
    font-weight: 700;
}

/* AMOUNT */

.amount-text {
    color: #25334a;
    font-size: 11px;
    font-weight: 750;
    white-space: nowrap;
}

/* STATUS */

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
    color: #208052;
    background: #eaf7ef;
}

.status-badge.pending {
    color: #a87519;
    background: #fff5e2;
}

.status-badge.cancelled {
    color: #c24c4c;
    background: #fff0f0;
}

.status-badge.unknown {
    color: #697587;
    background: #eef0f4;
}

/* ACTIONS */

.action-buttons {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 6px;
    min-width: 235px;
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
    transition: all 0.2s;
}

.action-btn:hover {
    transform: translateY(-1px);
}

.view-btn {
    color: #6556b8;
    background: #f2efff;
    border-color: #e9e4ff;
}

.view-btn:hover {
    background: #e9e4ff;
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
    color: #bd4848;
    background: #fff1f1;
    border-color: #f8e0e0;
}

.cancel-btn:hover {
    background: #ffe4e4;
}

.cancel-form {
    display: inline-flex;
    margin: 0;
}

/* TABLE FOOTER */

.results-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    padding: 14px 21px;
    background: #ffffff;
    border-top: 1px solid #edf0f4;
    color: #8993a2;
    font-size: 10px;
}

/* EMPTY STATE */

.empty-state {
    padding: 65px 20px;
    text-align: center;
}

.empty-icon {
    width: 54px;
    height: 54px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 16px;
    color: #8172c9;
    background: #f2efff;
    border-radius: 14px;
    font-size: 20px;
}

.empty-state h3 {
    margin: 0 0 7px;
    color: #283448;
    font-size: 15px;
    font-weight: 750;
}

.empty-state p {
    margin: 0;
    color: #929baa;
    font-size: 11px;
    line-height: 1.6;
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
        padding: 15px;
    }

    .booking-header {
        flex-direction: column;
        gap: 12px;
    }

    .booking-heading h1 {
        font-size: 22px;
    }

    .stats-grid {
        gap: 10px;
    }

    .stat-card {
        padding: 14px;
    }

    .stat-top {
        align-items: flex-start;
        flex-direction: column-reverse;
        gap: 9px;
        margin-bottom: 12px;
    }

    .stat-number {
        font-size: 23px;
    }

    .stat-description {
        font-size: 9px;
    }

    .panel-header {
        padding: 17px;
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
        padding: 13px 15px;
    }
}

@media (max-width: 380px) {
    .stats-grid {
        grid-template-columns: 1fr;
    }

    .stat-top {
        flex-direction: row;
        align-items: center;
    }

    .search-btn {
        padding: 0 10px;
    }
}
</style>

<div class="booking-page">

    <!-- PAGE HEADER -->
    <div class="booking-header">

        <div class="booking-heading">
            <h1>Reservation Management</h1>
            <p>Monitor reservations, review guest details and manage booking operations.</p>
        </div>

        <div class="header-meta">
            <i class="fa-regular fa-calendar-check"></i>
            Reservation Overview
        </div>

    </div>

    <!-- NOTIFICATIONS -->
    <?php if ($successMessage !== ''): ?>
        <div class="booking-alert success">
            <i class="fa-solid fa-circle-check"></i>
            <span><?php echo e($successMessage); ?></span>
        </div>
    <?php endif; ?>

    <?php if ($errorMessage !== ''): ?>
        <div class="booking-alert error">
            <i class="fa-solid fa-circle-exclamation"></i>
            <span><?php echo e($errorMessage); ?></span>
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
                Pending reservations created within 15 minutes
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

    </div>

    <!-- RESERVATION PANEL -->
    <section class="booking-panel">

        <div class="panel-header">

            <div class="panel-heading">
                <h2>All Reservations</h2>
                <p>Access booking records and manage individual reservations.</p>
            </div>

            <div class="record-count">
                <?php echo number_format(count($bookings)); ?> Records
            </div>

        </div>

        <!-- FILTERS AND SEARCH -->
        <div class="filter-area">

            <div class="filter-tabs">

                <?php
                $filterCounts = [
                    'all'       => $stats['total'],
                    'active'    => $stats['active'],
                    'pending'   => $stats['pending_total'],
                    'cancelled' => $stats['cancelled']
                ];
                ?>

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
                        type="text"
                        name="search"
                        placeholder="Search ID, guest, email or room..."
                        value="<?php echo e($search); ?>"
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
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($bookings as $row): ?>

                            <?php
                            $status = strtolower(
                                trim($row['booking_status'] ?? 'pending')
                            );
                            ?>

                            <tr>

                                <td>
                                    <span class="booking-id">
                                        #HL-<?php echo (int)$row['id']; ?>
                                    </span>
                                </td>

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

                                <td>
                                    <div class="room-name">
                                        <?php echo e($row['room_name'] ?: 'Room unavailable'); ?>
                                    </div>

                                    <div class="room-id">
                                        Room ID: <?php echo (int)$row['room_id']; ?>
                                    </div>
                                </td>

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

                                <td>
                                    <span class="amount-text">
                                        <?php echo e(formatBookingMoney($row['amount'])); ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="status-badge <?php echo e(bookingStatusClass($status)); ?>">
                                        <?php echo e($status); ?>
                                    </span>
                                </td>

                                <td>

                                    <div class="action-buttons">

                                        <a
                                            href="view.php?id=<?php echo (int)$row['id']; ?>"
                                            class="action-btn view-btn"
                                            title="View reservation details"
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

            <div class="results-footer">
                <span>
                    Displaying <?php echo number_format(count($bookings)); ?> reservation(s)
                </span>

                <span>
                    Sorted by latest booking
                </span>
            </div>

        <?php else: ?>

            <div class="empty-state">

                <div class="empty-icon">
                    <i class="fa-solid fa-calendar-xmark"></i>
                </div>

                <h3>No reservations found</h3>

                <p>
                    <?php if ($search !== ''): ?>
                        No reservations match "<?php echo e($search); ?>".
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
