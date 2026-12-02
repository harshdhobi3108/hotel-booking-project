
<?php

date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/db.php';

hotelLuxRequirePermission('maintenance');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$adminId = (int)($_SESSION['admin_id'] ?? 0);
$isManager = hotelLuxCanAccess('maintenance_manage');

/* =========================================
   HELPERS
========================================= */

function maintenanceHistoryEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function maintenanceHistoryDate($value): string
{
    if (empty($value) || $value === '0000-00-00 00:00:00') {
        return '—';
    }

    try {
        return (new DateTime($value))->format('d M Y, h:i A');
    } catch (Throwable $e) {
        return '—';
    }
}

function maintenanceHistoryStatusLabel($status): string
{
    if (empty($status)) {
        return '—';
    }

    $labels = [
        'open'        => 'Open',
        'assigned'    => 'Assigned',
        'in_progress' => 'In Progress',
        'on_hold'     => 'On Hold',
        'completed'   => 'Completed',
        'cancelled'   => 'Cancelled'
    ];

    return $labels[$status] ?? ucfirst(str_replace('_', ' ', (string)$status));
}

function maintenanceHistoryStatusClass($status): string
{
    $allowed = [
        'open',
        'assigned',
        'in_progress',
        'on_hold',
        'completed',
        'cancelled'
    ];

    return in_array($status, $allowed, true) ? 'mh-status-' . $status : 'mh-status-default';
}

/* =========================================
   FILTER INPUTS
========================================= */

$search = trim((string)($_GET['search'] ?? ''));
$actionFilter = trim((string)($_GET['action'] ?? ''));
$oldStatusFilter = trim((string)($_GET['old_status'] ?? ''));
$newStatusFilter = trim((string)($_GET['new_status'] ?? ''));
$dateFrom = trim((string)($_GET['date_from'] ?? ''));
$dateTo = trim((string)($_GET['date_to'] ?? ''));

$validStatuses = [
    'open',
    'assigned',
    'in_progress',
    'on_hold',
    'completed',
    'cancelled'
];

if (!in_array($oldStatusFilter, $validStatuses, true)) {
    $oldStatusFilter = '';
}

if (!in_array($newStatusFilter, $validStatuses, true)) {
    $newStatusFilter = '';
}

/* Validate dates strictly in YYYY-MM-DD format */

$dateValidator = function ($value): bool {
    if ($value === '') {
        return true;
    }

    $date = DateTime::createFromFormat('!Y-m-d', $value);

    return $date && $date->format('Y-m-d') === $value;
};

if (!$dateValidator($dateFrom)) {
    $dateFrom = '';
}

if (!$dateValidator($dateTo)) {
    $dateTo = '';
}

if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
    $dateTo = '';
}

/* =========================================
   PAGINATION
========================================= */

$perPage = 20;
$page = max(1, (int)($_GET['page'] ?? 1));

/* =========================================
   ACTION FILTER OPTIONS
========================================= */

$actionOptions = [];

if ($isManager) {
    $actionResult = $conn->query("
        SELECT DISTINCT action
        FROM maintenance_history
        WHERE action IS NOT NULL
          AND action <> ''
        ORDER BY action ASC
    ");
} else {
    $actionStmt = $conn->prepare("
        SELECT DISTINCT mh.action
        FROM maintenance_history mh
        INNER JOIN maintenance_requests mr
            ON mr.id = mh.maintenance_request_id
        WHERE mr.assigned_to = ?
          AND mh.action IS NOT NULL
          AND mh.action <> ''
        ORDER BY mh.action ASC
    ");

    if (!$actionStmt) {
        error_log('Maintenance History Actions Error: ' . $conn->error);
        die('Unable to load history filters.');
    }

    $actionStmt->bind_param('i', $adminId);
    $actionStmt->execute();
    $actionResult = $actionStmt->get_result();
}

if ($actionResult) {
    while ($actionRow = $actionResult->fetch_assoc()) {
        $actionOptions[] = $actionRow['action'];
    }
}

if (isset($actionStmt) && $actionStmt instanceof mysqli_stmt) {
    $actionStmt->close();
}

/* =========================================
   BUILD FILTER CONDITIONS
========================================= */

$where = [];
$params = [];
$types = '';

if (!$isManager) {
    $where[] = 'mr.assigned_to = ?';
    $params[] = $adminId;
    $types .= 'i';
}

if ($search !== '') {
    $where[] = "(
        mr.request_code LIKE ?
        OR mr.title LIKE ?
        OR mh.action LIKE ?
        OR mh.notes LIKE ?
        OR performer.name LIKE ?
    )";

    $term = '%' . $search . '%';

    for ($i = 0; $i < 5; $i++) {
        $params[] = $term;
        $types .= 's';
    }
}

if ($actionFilter !== '' && in_array($actionFilter, $actionOptions, true)) {
    $where[] = 'mh.action = ?';
    $params[] = $actionFilter;
    $types .= 's';
}

if ($oldStatusFilter !== '') {
    $where[] = 'mh.old_status = ?';
    $params[] = $oldStatusFilter;
    $types .= 's';
}

if ($newStatusFilter !== '') {
    $where[] = 'mh.new_status = ?';
    $params[] = $newStatusFilter;
    $types .= 's';
}

if ($dateFrom !== '') {
    $where[] = 'mh.created_at >= ?';
    $params[] = $dateFrom . ' 00:00:00';
    $types .= 's';
}

if ($dateTo !== '') {
    $where[] = 'mh.created_at <= ?';
    $params[] = $dateTo . ' 23:59:59';
    $types .= 's';
}

$whereSql = !empty($where)
    ? 'WHERE ' . implode(' AND ', $where)
    : '';

/* =========================================
   SUMMARY COUNTS
========================================= */

$summarySql = "
    SELECT
        COUNT(*) AS total_activities,
        COUNT(DISTINCT mh.maintenance_request_id) AS affected_requests,
        COUNT(DISTINCT mh.performed_by) AS active_staff,
        SUM(
            CASE
                WHEN mh.new_status = 'completed' THEN 1
                ELSE 0
            END
        ) AS completion_activities
    FROM maintenance_history mh
    INNER JOIN maintenance_requests mr
        ON mr.id = mh.maintenance_request_id
";

if (!$isManager) {
    $summarySql .= ' WHERE mr.assigned_to = ?';
}

$summaryStmt = $conn->prepare($summarySql);

if (!$summaryStmt) {
    error_log('Maintenance History Summary Error: ' . $conn->error);
    die('Unable to load history summary.');
}

if (!$isManager) {
    $summaryStmt->bind_param('i', $adminId);
}

$summaryStmt->execute();
$summary = $summaryStmt->get_result()->fetch_assoc();
$summaryStmt->close();

/* =========================================
   TOTAL FILTERED ACTIVITIES
========================================= */

$countSql = "
    SELECT COUNT(*) AS total
    FROM maintenance_history mh
    INNER JOIN maintenance_requests mr
        ON mr.id = mh.maintenance_request_id
    LEFT JOIN admins performer
        ON performer.id = mh.performed_by
    $whereSql
";

$countStmt = $conn->prepare($countSql);

if (!$countStmt) {
    error_log('Maintenance History Count Error: ' . $conn->error);
    die('Unable to count maintenance activities.');
}

if (!empty($params)) {
    $countStmt->bind_param($types, ...$params);
}

$countStmt->execute();
$totalRecords = (int)($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
$countStmt->close();

$totalPages = max(1, (int)ceil($totalRecords / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

/* =========================================
   FETCH ACTIVITY RECORDS
========================================= */

$listSql = "
    SELECT
        mh.*,
        mr.request_code,
        mr.title AS request_title,
        mr.room_id,
        r.name AS room_name,
        performer.name AS performed_by_name,
        performer.role AS performed_by_role
    FROM maintenance_history mh
    INNER JOIN maintenance_requests mr
        ON mr.id = mh.maintenance_request_id
    LEFT JOIN rooms r
        ON r.id = mr.room_id
    LEFT JOIN admins performer
        ON performer.id = mh.performed_by
    $whereSql
    ORDER BY mh.created_at DESC, mh.id DESC
    LIMIT ? OFFSET ?
";

$listParams = $params;
$listTypes = $types . 'ii';

$listParams[] = $perPage;
$listParams[] = $offset;

$listStmt = $conn->prepare($listSql);

if (!$listStmt) {
    error_log('Maintenance History List Error: ' . $conn->error);
    die('Unable to load activity records.');
}

$listStmt->bind_param($listTypes, ...$listParams);
$listStmt->execute();

$listResult = $listStmt->get_result();
$activities = [];

while ($row = $listResult->fetch_assoc()) {
    $activities[] = $row;
}

$listStmt->close();

/* =========================================
   PAGINATION URL
========================================= */

$queryParams = $_GET;
unset($queryParams['page']);

$paginationBase = 'history.php';

if (!empty($queryParams)) {
    $paginationBase .= '?' . http_build_query($queryParams) . '&';
} else {
    $paginationBase .= '?';
}

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.maintenance-history {
    padding: 24px;
    max-width: 1600px;
    margin: auto;
    color: #25263d;
}

.mh-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
    margin-bottom: 24px;
}

.mh-heading h1 {
    font-size: 26px;
    font-weight: 800;
    margin: 0 0 6px;
    color: #25263d;
}

.mh-heading p {
    color: #85899a;
    font-size: 13px;
    margin: 0;
}

.mh-header-actions {
    display: flex;
    gap: 9px;
    flex-wrap: wrap;
}

.mh-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    padding: 10px 15px;
    border-radius: 9px;
    border: 1px solid #e7e7f0;
    background: #fff;
    color: #55586c;
    text-decoration: none;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    transition: .2s ease;
}

.mh-btn:hover {
    transform: translateY(-1px);
}

.mh-btn-primary {
    background: #5b4bdb;
    border-color: #5b4bdb;
    color: #fff;
}

.mh-btn-primary:hover {
    background: #4939c6;
    color: #fff;
}

.mh-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 22px;
}

.mh-stat {
    background: #fff;
    border: 1px solid #ececf3;
    border-radius: 13px;
    padding: 18px;
    box-shadow: 0 4px 14px rgba(25,25,60,.035);
}

.mh-stat-label {
    color: #8c90a1;
    font-size: 11px;
    font-weight: 650;
    margin-bottom: 9px;
}

.mh-stat-value {
    color: #292b43;
    font-size: 25px;
    font-weight: 800;
}

.mh-stat-note {
    color: #a0a2b0;
    font-size: 10px;
    margin-top: 5px;
}

.mh-stat.completed .mh-stat-value {
    color: #268457;
}

.mh-panel {
    background: #fff;
    border: 1px solid #ececf3;
    border-radius: 14px;
    padding: 20px;
    box-shadow: 0 4px 15px rgba(25,25,60,.035);
    margin-bottom: 20px;
}

.mh-panel-heading {
    margin-bottom: 17px;
}

.mh-panel-heading h3 {
    font-size: 15px;
    font-weight: 750;
    margin: 0 0 5px;
    color: #292b43;
}

.mh-panel-heading p {
    margin: 0;
    color: #9699a8;
    font-size: 11px;
}

.mh-filters {
    display: grid;
    grid-template-columns: minmax(190px, 2fr) repeat(3, minmax(130px, 1fr));
    gap: 12px;
}

.mh-field label {
    display: block;
    font-size: 11px;
    color: #73778a;
    font-weight: 700;
    margin-bottom: 7px;
}

.mh-field input,
.mh-field select {
    width: 100%;
    height: 41px;
    border: 1px solid #e4e5ee;
    border-radius: 8px;
    padding: 0 11px;
    background: #fff;
    color: #34364d;
    font-size: 12px;
    outline: none;
    box-sizing: border-box;
}

.mh-field input:focus,
.mh-field select:focus {
    border-color: #7566df;
    box-shadow: 0 0 0 3px rgba(91,75,219,.08);
}

.mh-filter-actions {
    display: flex;
    gap: 8px;
    margin-top: 15px;
    flex-wrap: wrap;
}

.mh-table-wrap {
    width: 100%;
    overflow-x: auto;
}

.mh-table {
    width: 100%;
    min-width: 1050px;
    border-collapse: collapse;
}

.mh-table th {
    text-align: left;
    padding: 13px 12px;
    background: #f8f8fc;
    color: #85899a;
    font-size: 10px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .45px;
    white-space: nowrap;
    border-bottom: 1px solid #ededf3;
}

.mh-table td {
    padding: 15px 12px;
    border-bottom: 1px solid #f0f0f5;
    vertical-align: top;
    font-size: 12px;
}

.mh-table tbody tr:last-child td {
    border-bottom: none;
}

.mh-table tbody tr:hover {
    background: #fbfbfe;
}

.mh-request-code {
    color: #5b4bdb;
    font-size: 11px;
    font-weight: 800;
    margin-bottom: 5px;
}

.mh-request-title {
    color: #303248;
    font-weight: 750;
    max-width: 210px;
    overflow-wrap: anywhere;
}

.mh-subtext {
    color: #9699a8;
    font-size: 10px;
    margin-top: 5px;
}

.mh-actor {
    color: #34364d;
    font-weight: 750;
}

.mh-role {
    color: #9699a8;
    font-size: 10px;
    margin-top: 4px;
    text-transform: capitalize;
}

.mh-action-label {
    display: inline-flex;
    padding: 6px 9px;
    border-radius: 7px;
    background: #f0edff;
    color: #6850bf;
    font-size: 10px;
    font-weight: 800;
    white-space: nowrap;
}

.mh-status {
    display: inline-flex;
    padding: 5px 8px;
    border-radius: 6px;
    font-size: 10px;
    font-weight: 750;
    white-space: nowrap;
}

.mh-status-open { background: #edf2ff; color: #4666bd; }
.mh-status-assigned { background: #f0edff; color: #6850bf; }
.mh-status-in_progress { background: #e7f4ff; color: #1975b5; }
.mh-status-on_hold { background: #fff4df; color: #a46c0b; }
.mh-status-completed { background: #e5f7ed; color: #258452; }
.mh-status-cancelled { background: #f1f1f4; color: #777987; }
.mh-status-default { background: #f2f2f5; color: #777987; }

.mh-transition {
    display: flex;
    align-items: center;
    gap: 7px;
    flex-wrap: wrap;
}

.mh-arrow {
    color: #a0a2b0;
    font-weight: 800;
}

.mh-notes {
    color: #707487;
    font-size: 11px;
    line-height: 1.6;
    max-width: 260px;
    overflow-wrap: anywhere;
    white-space: pre-wrap;
}

.mh-time {
    color: #45485d;
    font-size: 11px;
    white-space: nowrap;
}

.mh-view {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 7px 10px;
    border-radius: 7px;
    border: 1px solid #e6e1ff;
    background: #f5f3ff;
    color: #5b4bdb;
    font-size: 10px;
    font-weight: 750;
    text-decoration: none;
    white-space: nowrap;
}

.mh-view:hover {
    background: #ece8ff;
    color: #4939c6;
}

.mh-empty {
    text-align: center;
    padding: 55px 20px;
}

.mh-empty h3 {
    color: #34364d;
    font-size: 15px;
    margin: 0 0 7px;
}

.mh-empty p {
    color: #9699a8;
    font-size: 12px;
    margin: 0 0 17px;
}

.mh-pagination {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    margin-top: 18px;
    padding-top: 16px;
    border-top: 1px solid #eeeef4;
}

.mh-pagination-info {
    color: #85899a;
    font-size: 11px;
}

.mh-page-links {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
}

.mh-page {
    min-width: 33px;
    height: 33px;
    padding: 0 9px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 7px;
    border: 1px solid #e8e8f0;
    color: #55586c;
    text-decoration: none;
    font-size: 11px;
    font-weight: 700;
}

.mh-page.active {
    color: #fff;
    background: #5b4bdb;
    border-color: #5b4bdb;
}

.mh-page.disabled {
    opacity: .4;
    pointer-events: none;
}

@media(max-width: 1050px) {
    .mh-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .mh-filters {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media(max-width: 600px) {
    .maintenance-history {
        padding: 14px;
    }

    .mh-heading h1 {
        font-size: 22px;
    }

    .mh-panel {
        padding: 15px;
    }

    .mh-filters {
        grid-template-columns: 1fr;
    }

    .mh-stats {
        gap: 9px;
    }

    .mh-stat {
        padding: 13px;
    }

    .mh-stat-value {
        font-size: 21px;
    }
}
</style>

<div class="maintenance-history">

    <!-- PAGE HEADER -->
    <div class="mh-header">
        <div class="mh-heading">
            <h1>Maintenance History</h1>
            <p>Review the complete activity trail and status changes for maintenance requests.</p>
        </div>

        <div class="mh-header-actions">
            <a href="index.php" class="mh-btn">← Dashboard</a>
            <a href="list.php" class="mh-btn mh-btn-primary">View Requests</a>
        </div>
    </div>

    <!-- SUMMARY CARDS -->
    <div class="mh-stats">

        <div class="mh-stat">
            <div class="mh-stat-label">Total Activities</div>
            <div class="mh-stat-value">
                <?= (int)($summary['total_activities'] ?? 0) ?>
            </div>
            <div class="mh-stat-note">Recorded audit events</div>
        </div>

        <div class="mh-stat">
            <div class="mh-stat-label">Affected Requests</div>
            <div class="mh-stat-value">
                <?= (int)($summary['affected_requests'] ?? 0) ?>
            </div>
            <div class="mh-stat-note">Unique maintenance requests</div>
        </div>

        <div class="mh-stat">
            <div class="mh-stat-label">Staff Involved</div>
            <div class="mh-stat-value">
                <?= (int)($summary['active_staff'] ?? 0) ?>
            </div>
            <div class="mh-stat-note">Staff with recorded activities</div>
        </div>

        <div class="mh-stat completed">
            <div class="mh-stat-label">Completion Activities</div>
            <div class="mh-stat-value">
                <?= (int)($summary['completion_activities'] ?? 0) ?>
            </div>
            <div class="mh-stat-note">Requests marked completed</div>
        </div>

    </div>

    <!-- FILTERS -->
    <section class="mh-panel">

        <div class="mh-panel-heading">
            <h3>Search & Filter Activity</h3>
            <p>Find specific updates by request, staff member, action, status or date.</p>
        </div>

        <form method="GET" action="history.php">

            <div class="mh-filters">

                <div class="mh-field">
                    <label>Search Activity</label>
                    <input
                        type="text"
                        name="search"
                        value="<?= maintenanceHistoryEscape($search) ?>"
                        placeholder="Request ID, title, staff or notes..."
                    >
                </div>

                <div class="mh-field">
                    <label>Action</label>
                    <select name="action">
                        <option value="">All Actions</option>

                        <?php foreach ($actionOptions as $option): ?>
                            <option
                                value="<?= maintenanceHistoryEscape($option) ?>"
                                <?= $actionFilter === $option ? 'selected' : '' ?>
                            >
                                <?= maintenanceHistoryEscape($option) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="mh-field">
                    <label>Previous Status</label>
                    <select name="old_status">
                        <option value="">All Previous Statuses</option>

                        <?php foreach ($validStatuses as $value): ?>
                            <option
                                value="<?= maintenanceHistoryEscape($value) ?>"
                                <?= $oldStatusFilter === $value ? 'selected' : '' ?>
                            >
                                <?= maintenanceHistoryEscape(maintenanceHistoryStatusLabel($value)) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="mh-field">
                    <label>New Status</label>
                    <select name="new_status">
                        <option value="">All New Statuses</option>

                        <?php foreach ($validStatuses as $value): ?>
                            <option
                                value="<?= maintenanceHistoryEscape($value) ?>"
                                <?= $newStatusFilter === $value ? 'selected' : '' ?>
                            >
                                <?= maintenanceHistoryEscape(maintenanceHistoryStatusLabel($value)) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="mh-field">
                    <label>From Date</label>
                    <input
                        type="date"
                        name="date_from"
                        value="<?= maintenanceHistoryEscape($dateFrom) ?>"
                    >
                </div>

                <div class="mh-field">
                    <label>To Date</label>
                    <input
                        type="date"
                        name="date_to"
                        value="<?= maintenanceHistoryEscape($dateTo) ?>"
                    >
                </div>

            </div>

            <div class="mh-filter-actions">
                <button type="submit" class="mh-btn mh-btn-primary">
                    Apply Filters
                </button>

                <a href="history.php" class="mh-btn">
                    Reset Filters
                </a>
            </div>

        </form>
    </section>

    <!-- ACTIVITY TABLE -->
    <section class="mh-panel">

        <div class="mh-panel-heading">
            <h3>Activity Records</h3>
            <p>
                Showing <?= count($activities) ?> of <?= $totalRecords ?> matching activities.
            </p>
        </div>

        <?php if (!empty($activities)): ?>

            <div class="mh-table-wrap">

                <table class="mh-table">

                    <thead>
                        <tr>
                            <th>Date & Time</th>
                            <th>Maintenance Request</th>
                            <th>Performed By</th>
                            <th>Action</th>
                            <th>Status Change</th>
                            <th>Activity Notes</th>
                            <th>Details</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php foreach ($activities as $activity): ?>

                        <?php
                            $location = !empty($activity['room_name'])
                                ? $activity['room_name']
                                : (!empty($activity['room_id'])
                                    ? 'Room #' . $activity['room_id']
                                    : 'Property-wide');
                        ?>

                        <tr>

                            <td>
                                <div class="mh-time">
                                    <?= maintenanceHistoryEscape(
                                        maintenanceHistoryDate($activity['created_at'])
                                    ) ?>
                                </div>
                            </td>

                            <td>
                                <div class="mh-request-code">
                                    <?= maintenanceHistoryEscape($activity['request_code']) ?>
                                </div>

                                <div class="mh-request-title">
                                    <?= maintenanceHistoryEscape($activity['request_title']) ?>
                                </div>

                                <div class="mh-subtext">
                                    <?= maintenanceHistoryEscape($location) ?>
                                </div>
                            </td>

                            <td>
                                <div class="mh-actor">
                                    <?= maintenanceHistoryEscape(
                                        $activity['performed_by_name'] ?? 'System / Unknown'
                                    ) ?>
                                </div>

                                <div class="mh-role">
                                    <?= maintenanceHistoryEscape(
                                        $activity['performed_by_role'] ?? 'Unavailable'
                                    ) ?>
                                </div>
                            </td>

                            <td>
                                <span class="mh-action-label">
                                    <?= maintenanceHistoryEscape($activity['action']) ?>
                                </span>
                            </td>

                            <td>
                                <div class="mh-transition">

                                    <span class="mh-status <?= maintenanceHistoryStatusClass($activity['old_status']) ?>">
                                        <?= maintenanceHistoryEscape(
                                            maintenanceHistoryStatusLabel($activity['old_status'])
                                        ) ?>
                                    </span>

                                    <span class="mh-arrow">→</span>

                                    <span class="mh-status <?= maintenanceHistoryStatusClass($activity['new_status']) ?>">
                                        <?= maintenanceHistoryEscape(
                                            maintenanceHistoryStatusLabel($activity['new_status'])
                                        ) ?>
                                    </span>

                                </div>
                            </td>

                            <td>
                                <div class="mh-notes">
                                    <?php if (!empty($activity['notes'])): ?>
                                        <?= maintenanceHistoryEscape($activity['notes']) ?>
                                    <?php else: ?>
                                        <span class="mh-subtext">No notes recorded</span>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <td>
                                <a
                                    href="view.php?id=<?= (int)$activity['maintenance_request_id'] ?>"
                                    class="mh-view"
                                >
                                    View Request
                                </a>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

            <!-- PAGINATION -->
            <div class="mh-pagination">

                <div class="mh-pagination-info">
                    Page <?= $page ?> of <?= $totalPages ?>
                    ·
                    <?= $totalRecords ?> total activities
                </div>

                <?php if ($totalPages > 1): ?>

                    <div class="mh-page-links">

                        <a
                            href="<?= maintenanceHistoryEscape($paginationBase . 'page=1') ?>"
                            class="mh-page <?= $page <= 1 ? 'disabled' : '' ?>"
                        >First</a>

                        <a
                            href="<?= maintenanceHistoryEscape($paginationBase . 'page=' . max(1, $page - 1)) ?>"
                            class="mh-page <?= $page <= 1 ? 'disabled' : '' ?>"
                        >‹</a>

                        <?php
                            $startPage = max(1, $page - 2);
                            $endPage = min($totalPages, $page + 2);
                        ?>

                        <?php for ($p = $startPage; $p <= $endPage; $p++): ?>

                            <a
                                href="<?= maintenanceHistoryEscape($paginationBase . 'page=' . $p) ?>"
                                class="mh-page <?= $page === $p ? 'active' : '' ?>"
                            >
                                <?= $p ?>
                            </a>

                        <?php endfor; ?>

                        <a
                            href="<?= maintenanceHistoryEscape($paginationBase . 'page=' . min($totalPages, $page + 1)) ?>"
                            class="mh-page <?= $page >= $totalPages ? 'disabled' : '' ?>"
                        >›</a>

                        <a
                            href="<?= maintenanceHistoryEscape($paginationBase . 'page=' . $totalPages) ?>"
                            class="mh-page <?= $page >= $totalPages ? 'disabled' : '' ?>"
                        >Last</a>

                    </div>

                <?php endif; ?>

            </div>

        <?php else: ?>

            <div class="mh-empty">
                <h3>No activity records found</h3>
                <p>
                    No history entries match your current filters.
                    Try changing your search or resetting the filters.
                </p>

                <a href="history.php" class="mh-btn">Clear Filters</a>
            </div>

        <?php endif; ?>

    </section>

</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
