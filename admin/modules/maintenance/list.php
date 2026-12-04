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

/* =========================================================
   HELPER FUNCTIONS
========================================================= */

function maintenanceListEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function maintenanceListMoney($value): string
{
    return '₹' . number_format((float)$value, 2);
}

function maintenanceListDate($value): string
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

function maintenanceListStatusLabel($status): string
{
    $labels = [
        'open' => 'Open',
        'assigned' => 'Assigned',
        'in_progress' => 'In Progress',
        'on_hold' => 'On Hold',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled'
    ];

    return $labels[$status] ?? ucfirst(str_replace('_', ' ', (string)$status));
}

function maintenanceListPriorityLabel($priority): string
{
    $labels = [
        'low' => 'Low',
        'medium' => 'Medium',
        'high' => 'High',
        'urgent' => 'Urgent'
    ];

    return $labels[$priority] ?? ucfirst((string)$priority);
}

function maintenanceListBindParams(mysqli_stmt $stmt, string $types, array &$params): bool
{
    if ($types === '' || empty($params)) {
        return true;
    }

    if (strlen($types) !== count($params)) {
        throw new RuntimeException('Invalid SQL parameter configuration.');
    }

    $bindArguments = [$types];

    foreach ($params as $key => &$value) {
        $bindArguments[] = &$value;
    }

    unset($value);

    return call_user_func_array([$stmt, 'bind_param'], $bindArguments);
}

/* =========================================================
   FILTER INPUTS
========================================================= */

$search = trim((string)($_GET['search'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));
$priorityFilter = trim((string)($_GET['priority'] ?? ''));
$assignedFilter = trim((string)($_GET['assigned_to'] ?? ''));
$overdueFilter = trim((string)($_GET['overdue'] ?? ''));

$validStatuses = [
    'open',
    'assigned',
    'in_progress',
    'on_hold',
    'completed',
    'cancelled'
];

$validPriorities = [
    'low',
    'medium',
    'high',
    'urgent'
];

if (!in_array($statusFilter, $validStatuses, true)) {
    $statusFilter = '';
}

if (!in_array($priorityFilter, $validPriorities, true)) {
    $priorityFilter = '';
}

if (
    $assignedFilter !== '' &&
    $assignedFilter !== '0' &&
    (!ctype_digit($assignedFilter) || (int)$assignedFilter < 1)
) {
    $assignedFilter = '';
}

if (!in_array($overdueFilter, ['yes', 'no'], true)) {
    $overdueFilter = '';
}

if (!$isManager) {
    $assignedFilter = '';
}

/* =========================================================
   PAGINATION
========================================================= */

$perPage = 15;
$page = max(1, (int)($_GET['page'] ?? 1));

/* =========================================================
   STAFF FILTER OPTIONS
========================================================= */

$staffList = [];

if ($isManager) {
    $staffResult = $conn->query("
        SELECT id, name, role
        FROM admins
        WHERE status = 'active'
        ORDER BY name ASC
    ");

    if ($staffResult) {
        while ($staff = $staffResult->fetch_assoc()) {
            $staffList[] = $staff;
        }
    }
}

/* =========================================================
   BUILD QUERY CONDITIONS
========================================================= */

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
        OR mr.category LIKE ?
        OR mr.description LIKE ?
        OR r.name LIKE ?
        OR reporter.name LIKE ?
        OR assignee.name LIKE ?
    )";

    $searchTerm = '%' . $search . '%';

    for ($i = 0; $i < 7; $i++) {
        $params[] = $searchTerm;
        $types .= 's';
    }
}

if ($statusFilter !== '') {
    $where[] = 'mr.status = ?';
    $params[] = $statusFilter;
    $types .= 's';
}

if ($priorityFilter !== '') {
    $where[] = 'mr.priority = ?';
    $params[] = $priorityFilter;
    $types .= 's';
}

if ($isManager && $assignedFilter !== '') {
    if ($assignedFilter === '0') {
        $where[] = 'mr.assigned_to IS NULL';
    } else {
        $where[] = 'mr.assigned_to = ?';
        $params[] = (int)$assignedFilter;
        $types .= 'i';
    }
}

if ($overdueFilter === 'yes') {
    $where[] = "
        mr.due_at IS NOT NULL
        AND mr.due_at < NOW()
        AND mr.status NOT IN ('completed', 'cancelled')
    ";
} elseif ($overdueFilter === 'no') {
    $where[] = "(
        mr.due_at IS NULL
        OR mr.due_at >= NOW()
        OR mr.status IN ('completed', 'cancelled')
    )";
}

$whereSql = !empty($where)
    ? 'WHERE ' . implode(' AND ', $where)
    : '';

/* =========================================================
   SUMMARY COUNTS
========================================================= */

$summarySql = "
    SELECT
        COUNT(*) AS total_requests,

        COALESCE(SUM(
            status IN ('open', 'assigned')
        ), 0) AS pending_requests,

        COALESCE(SUM(
            status = 'in_progress'
        ), 0) AS in_progress_requests,

        COALESCE(SUM(
            status = 'completed'
        ), 0) AS completed_requests,

        COALESCE(SUM(
            due_at IS NOT NULL
            AND due_at < NOW()
            AND status NOT IN ('completed', 'cancelled')
        ), 0) AS overdue_requests

    FROM maintenance_requests
";

if (!$isManager) {
    $summarySql .= ' WHERE assigned_to = ?';
}

$summaryStmt = $conn->prepare($summarySql);

if (!$summaryStmt) {
    error_log('Maintenance List Summary Error: ' . $conn->error);
    die('Unable to load maintenance summary.');
}

if (!$isManager) {
    $summaryParams = [$adminId];
    maintenanceListBindParams($summaryStmt, 'i', $summaryParams);
}

$summaryStmt->execute();

$summary = $summaryStmt->get_result()->fetch_assoc() ?? [];

$summaryStmt->close();

/* =========================================================
   TOTAL FILTERED RECORDS
========================================================= */

$countSql = "
    SELECT COUNT(*) AS total
    FROM maintenance_requests mr

    LEFT JOIN rooms r
        ON r.id = mr.room_id

    LEFT JOIN admins reporter
        ON reporter.id = mr.reported_by

    LEFT JOIN admins assignee
        ON assignee.id = mr.assigned_to

    $whereSql
";

$countStmt = $conn->prepare($countSql);

if (!$countStmt) {
    error_log('Maintenance List Count Error: ' . $conn->error);
    die('Unable to count maintenance requests.');
}

if (!empty($params)) {
    maintenanceListBindParams($countStmt, $types, $params);
}

$countStmt->execute();

$totalRecords = (int)(
    $countStmt->get_result()->fetch_assoc()['total'] ?? 0
);

$countStmt->close();

/* =========================================================
   PAGINATION CALCULATION
========================================================= */

$totalPages = max(1, (int)ceil($totalRecords / $perPage));

$page = min($page, $totalPages);

$offset = ($page - 1) * $perPage;

/* =========================================================
   FETCH MAINTENANCE REQUESTS
========================================================= */

$listSql = "
    SELECT
        mr.*,
        r.name AS room_name,
        reporter.name AS reporter_name,
        assignee.name AS assignee_name

    FROM maintenance_requests mr

    LEFT JOIN rooms r
        ON r.id = mr.room_id

    LEFT JOIN admins reporter
        ON reporter.id = mr.reported_by

    LEFT JOIN admins assignee
        ON assignee.id = mr.assigned_to

    $whereSql

    ORDER BY
        CASE
            WHEN mr.status NOT IN ('completed', 'cancelled')
            AND mr.due_at IS NOT NULL
            AND mr.due_at < NOW()
            THEN 0

            WHEN mr.priority = 'urgent'
            AND mr.status NOT IN ('completed', 'cancelled')
            THEN 1

            WHEN mr.priority = 'high'
            AND mr.status NOT IN ('completed', 'cancelled')
            THEN 2

            ELSE 3
        END,

        mr.created_at DESC

    LIMIT ? OFFSET ?
";

$listParams = $params;
$listTypes = $types . 'ii';

$listParams[] = $perPage;
$listParams[] = $offset;

$listStmt = $conn->prepare($listSql);

if (!$listStmt) {
    error_log('Maintenance List Query Error: ' . $conn->error);
    die('Unable to load maintenance requests.');
}

maintenanceListBindParams($listStmt, $listTypes, $listParams);

$listStmt->execute();

$listResult = $listStmt->get_result();

$requests = [];

while ($row = $listResult->fetch_assoc()) {
    $requests[] = $row;
}

$listStmt->close();

/* =========================================================
   PAGINATION URL
========================================================= */

$queryParams = $_GET;

unset($queryParams['page']);

$paginationBase = 'list.php';

if (!empty($queryParams)) {
    $paginationBase .= '?' . http_build_query($queryParams) . '&';
} else {
    $paginationBase .= '?';
}

/* =========================================================
   LOAD HEADER
========================================================= */

$pageTitle = 'Maintenance Requests';

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.maintenance-list {
    --ml-ink: #24263e;
    --ml-muted: #85899b;
    --ml-line: #e9eaf1;
    --ml-purple: #5b4aa5;
    --ml-purple-dark: #443681;
    padding: 26px;
    max-width: 1650px;
    margin: auto;
    color: var(--ml-ink);
}

.maintenance-list * {
    box-sizing: border-box;
}

/* HEADER */

.ml-hero {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 22px;
    padding: 27px 29px;
    margin-bottom: 23px;
    overflow: hidden;
    border: 1px solid #e6e1f4;
    border-radius: 17px;
    background:
        radial-gradient(circle at 90% 5%, rgba(255,255,255,.75), transparent 28%),
        linear-gradient(120deg, #f5f2ff, #fbfaff 60%, #f0edfc);
}

.ml-hero-content {
    position: relative;
    z-index: 1;
}

.ml-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 10px;
    color: var(--ml-purple);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.2px;
    text-transform: uppercase;
}

.ml-eyebrow::before {
    content: "";
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #8c7bd0;
    box-shadow: 0 0 0 4px rgba(140,123,208,.13);
}

.ml-heading h1 {
    margin: 0 0 8px;
    color: #25223f;
    font-size: clamp(23px, 2.2vw, 29px);
    font-weight: 850;
    letter-spacing: -.6px;
}

.ml-heading p {
    margin: 0;
    color: #77758f;
    font-size: 12px;
    line-height: 1.7;
}

.ml-header-actions {
    position: relative;
    z-index: 1;
    display: flex;
    gap: 9px;
    flex-wrap: wrap;
}

.ml-btn {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    gap: 8px;
    min-height: 41px;
    padding: 10px 15px;
    border-radius: 9px;
    text-decoration: none;
    font-size: 11px;
    font-weight: 750;
    border: 1px solid #e2e0ec;
    background: #fff;
    color: #55586c;
    cursor: pointer;
    transition: .2s ease;
}

.ml-btn:hover {
    transform: translateY(-1px);
}

.ml-btn-primary {
    background: var(--ml-purple);
    color: #fff;
    border-color: var(--ml-purple);
    box-shadow: 0 5px 13px rgba(91,74,165,.16);
}

.ml-btn-primary:hover {
    background: var(--ml-purple-dark);
    border-color: var(--ml-purple-dark);
    color: #fff;
}

.ml-btn-secondary:hover,
.ml-btn:hover:not(.ml-btn-primary) {
    background: #f6f4fc;
    border-color: #d9d3ef;
    color: var(--ml-purple-dark);
}

/* SUMMARY */

.ml-section-heading {
    margin-bottom: 14px;
}

.ml-section-heading h2 {
    margin: 0;
    color: #30334a;
    font-size: 15px;
    font-weight: 800;
}

.ml-section-heading p {
    margin: 5px 0 0;
    color: #9296a6;
    font-size: 10px;
}

.ml-stats {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 23px;
}

.ml-stat {
    min-width: 0;
    padding: 18px 19px;
    border: 1px solid var(--ml-line);
    border-radius: 13px;
    background: #fff;
    box-shadow: 0 4px 15px rgba(32,36,58,.025);
    transition: transform .18s ease, box-shadow .18s ease;
}

.ml-stat:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 22px rgba(32,36,58,.055);
}

.ml-stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-bottom: 15px;
}

.ml-stat-label {
    color: #85899a;
    font-size: 10px;
    font-weight: 750;
}

.ml-stat-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 34px;
    width: 34px;
    height: 34px;
    border-radius: 10px;
    font-size: 12px;
    font-weight: 850;
}

.ml-purple { background: #f0edfc; color: #6553b0; }
.ml-blue { background: #eaf2ff; color: #3776c5; }
.ml-orange { background: #fff2e5; color: #c77b31; }
.ml-green { background: #e9f7ef; color: #329a61; }
.ml-red { background: #fff0f0; color: #d44e55; }

.ml-stat-value {
    color: #252940;
    font-size: 28px;
    font-weight: 850;
    letter-spacing: -.7px;
    line-height: 1;
    font-variant-numeric: tabular-nums;
}

.ml-stat-note {
    margin-top: 8px;
    color: #969aaa;
    font-size: 10px;
}

.ml-stat.overdue .ml-stat-value {
    color: #c84242;
}

.ml-stat.completed .ml-stat-value {
    color: #268457;
}

/* PANELS */

.ml-panel {
    padding: 21px;
    margin-bottom: 20px;
    border: 1px solid var(--ml-line);
    border-radius: 14px;
    background: #fff;
    box-shadow: 0 4px 15px rgba(32,36,58,.025);
}

.ml-panel-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 18px;
}

.ml-panel-heading h3 {
    margin: 0 0 5px;
    color: #30344b;
    font-size: 14px;
    font-weight: 800;
}

.ml-panel-heading p {
    margin: 0;
    color: #9296a6;
    font-size: 10px;
    line-height: 1.6;
}

/* FILTERS */

.ml-filters {
    display: grid;
    grid-template-columns: minmax(200px, 2fr) repeat(4, minmax(120px, 1fr));
    gap: 12px;
    align-items: end;
}

.ml-field label {
    display: block;
    margin-bottom: 7px;
    color: #73778a;
    font-size: 10px;
    font-weight: 750;
}

.ml-field input,
.ml-field select {
    width: 100%;
    height: 41px;
    padding: 0 11px;
    border: 1px solid #e4e5ee;
    border-radius: 8px;
    outline: none;
    background: #fff;
    color: #34364d;
    font-size: 11px;
    transition: border-color .18s ease, box-shadow .18s ease;
}

.ml-field input:focus,
.ml-field select:focus {
    border-color: #7566c5;
    box-shadow: 0 0 0 3px rgba(91,74,165,.09);
}

.ml-filter-actions {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    margin-top: 16px;
}

/* TABLE */

.ml-table-wrap {
    width: 100%;
    overflow-x: auto;
}

.ml-table {
    width: 100%;
    min-width: 1050px;
    border-collapse: separate;
    border-spacing: 0;
}

.ml-table th {
    padding: 13px 12px;
    border-bottom: 1px solid #ededf3;
    background: #fafafd;
    color: #85899a;
    text-align: left;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: .55px;
    text-transform: uppercase;
    white-space: nowrap;
}

.ml-table td {
    padding: 15px 12px;
    border-bottom: 1px solid #f0f0f5;
    color: #55596d;
    font-size: 11px;
    vertical-align: middle;
}

.ml-table tbody tr:last-child td {
    border-bottom: none;
}

.ml-table tbody tr:hover {
    background: #fcfbff;
}

.ml-request-code {
    margin-bottom: 5px;
    color: #6553aa;
    font-size: 10px;
    font-weight: 850;
    letter-spacing: .15px;
}

.ml-request-title {
    max-width: 230px;
    color: #303248;
    font-size: 11px;
    font-weight: 750;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

.ml-subtext {
    margin-top: 5px;
    color: #9699a8;
    font-size: 9px;
    line-height: 1.5;
}

.ml-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 9px;
    font-weight: 800;
    white-space: nowrap;
}

.ml-status-open { background: #fff3e6; color: #c47a2d; }
.ml-status-assigned { background: #eaf2ff; color: #3975c1; }
.ml-status-in_progress { background: #eeeaff; color: #6552ae; }
.ml-status-on_hold { background: #fff4d9; color: #a47b1d; }
.ml-status-completed { background: #e8f7ee; color: #328b59; }
.ml-status-cancelled { background: #f0f0f2; color: #777b86; }

.ml-priority-low { background: #edf5ef; color: #52815d; }
.ml-priority-medium { background: #edf2fb; color: #5273a9; }
.ml-priority-high { background: #fff1e5; color: #c87937; }
.ml-priority-urgent { background: #ffebeb; color: #cb4149; }

.ml-assignee {
    color: #3d4056;
    font-size: 10px;
    font-weight: 700;
}

.ml-cost {
    color: #303349;
    font-size: 10px;
    font-weight: 800;
    white-space: nowrap;
}

.ml-overdue {
    display: inline-block;
    margin-top: 5px;
    color: #c43e3e;
    font-size: 9px;
    font-weight: 850;
    letter-spacing: .3px;
}

.ml-actions {
    display: flex;
    align-items: center;
    gap: 6px;
}

.ml-action {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 7px 10px;
    border: 1px solid #e7e7f0;
    border-radius: 7px;
    background: #fff;
    color: #55586c;
    font-size: 9px;
    font-weight: 800;
    text-decoration: none;
    white-space: nowrap;
    transition: .18s ease;
}

.ml-action:hover {
    border-color: #c9c2e7;
    color: #5b4b9b;
}

.ml-action-edit {
    border-color: #e6e1f5;
    background: #f5f3fc;
    color: #5b4b9b;
}

/* EMPTY STATE */

.ml-empty {
    padding: 55px 20px;
    text-align: center;
}

.ml-empty-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 50px;
    height: 50px;
    margin-bottom: 14px;
    border: 1px solid #e8e3f7;
    border-radius: 14px;
    background: #f4f1fc;
    color: #6553aa;
    font-size: 18px;
}

.ml-empty h3 {
    margin: 0 0 7px;
    color: #34364d;
    font-size: 15px;
    font-weight: 800;
}

.ml-empty p {
    max-width: 430px;
    margin: 0 auto 18px;
    color: #9699a8;
    font-size: 11px;
    line-height: 1.7;
}

.ml-empty-actions {
    display: flex;
    justify-content: center;
    flex-wrap: wrap;
    gap: 8px;
}

/* PAGINATION */

.ml-pagination {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    margin-top: 18px;
    padding-top: 16px;
    border-top: 1px solid #eeeef4;
}

.ml-pagination-info {
    color: #85899a;
    font-size: 10px;
}

.ml-page-links {
    display: flex;
    gap: 5px;
    flex-wrap: wrap;
}

.ml-page {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 32px;
    height: 32px;
    padding: 0 9px;
    border: 1px solid #e8e8f0;
    border-radius: 7px;
    color: #55586c;
    background: #fff;
    font-size: 10px;
    font-weight: 750;
    text-decoration: none;
}

.ml-page:hover {
    border-color: #c9c2e7;
    color: #5b4b9b;
}

.ml-page.active {
    border-color: var(--ml-purple);
    background: var(--ml-purple);
    color: #fff;
}

.ml-page.disabled {
    opacity: .4;
    pointer-events: none;
}

/* RESPONSIVE */

@media(max-width: 1150px) {
    .ml-stats {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .ml-filters {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .ml-search-field {
        grid-column: 1 / -1;
    }
}

@media(max-width: 750px) {
    .ml-hero {
        align-items: flex-start;
        flex-direction: column;
    }

    .maintenance-list {
        padding: 15px;
    }

    .ml-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }

    .ml-filters {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .ml-search-field {
        grid-column: 1 / -1;
    }

    .ml-panel {
        padding: 15px;
    }
}

@media(max-width: 430px) {
    .ml-filters {
        grid-template-columns: 1fr;
    }

    .ml-stats {
        gap: 9px;
    }

    .ml-stat {
        padding: 13px;
    }

    .ml-stat-value {
        font-size: 23px;
    }

    .ml-header-actions {
        width: 100%;
    }

    .ml-header-actions .ml-btn {
        flex: 1;
    }

    .ml-pagination {
        align-items: flex-start;
        flex-direction: column;
    }
}
</style>

<div class="maintenance-list">

    <!-- PAGE HEADER -->

    <section class="ml-hero">

        <div class="ml-hero-content">

            <div class="ml-eyebrow">HotelLux Operations</div>

            <div class="ml-heading">
                <h1>Maintenance Requests</h1>

                <p>
                    Monitor, search and manage maintenance activities across HotelLux.
                </p>
            </div>

        </div>

        <div class="ml-header-actions">

            <a href="index.php" class="ml-btn ml-btn-secondary">
                <i class="fa-solid fa-arrow-left"></i>
                Dashboard
            </a>

            <?php if ($isManager): ?>

                <a href="add.php" class="ml-btn ml-btn-primary">
                    <i class="fa-solid fa-plus"></i>
                    New Request
                </a>

            <?php endif; ?>

        </div>

    </section>

    <!-- SUMMARY CARDS -->

    <div class="ml-section-heading">
        <h2>Request Overview</h2>
        <p>Summary of maintenance activity</p>
    </div>

    <div class="ml-stats">

        <div class="ml-stat">
            <div class="ml-stat-top">
                <span class="ml-stat-label">Total Requests</span>
                <span class="ml-stat-icon ml-purple">T</span>
            </div>
            <div class="ml-stat-value">
                <?= (int)($summary['total_requests'] ?? 0) ?>
            </div>
            <div class="ml-stat-note">All visible requests</div>
        </div>

        <div class="ml-stat">
            <div class="ml-stat-top">
                <span class="ml-stat-label">Pending</span>
                <span class="ml-stat-icon ml-orange">P</span>
            </div>
            <div class="ml-stat-value">
                <?= (int)($summary['pending_requests'] ?? 0) ?>
            </div>
            <div class="ml-stat-note">Open and assigned</div>
        </div>

        <div class="ml-stat">
            <div class="ml-stat-top">
                <span class="ml-stat-label">In Progress</span>
                <span class="ml-stat-icon ml-blue">W</span>
            </div>
            <div class="ml-stat-value">
                <?= (int)($summary['in_progress_requests'] ?? 0) ?>
            </div>
            <div class="ml-stat-note">Currently being handled</div>
        </div>

        <div class="ml-stat completed">
            <div class="ml-stat-top">
                <span class="ml-stat-label">Completed</span>
                <span class="ml-stat-icon ml-green">C</span>
            </div>
            <div class="ml-stat-value">
                <?= (int)($summary['completed_requests'] ?? 0) ?>
            </div>
            <div class="ml-stat-note">Successfully resolved</div>
        </div>

        <div class="ml-stat overdue">
            <div class="ml-stat-top">
                <span class="ml-stat-label">Overdue</span>
                <span class="ml-stat-icon ml-red">!</span>
            </div>
            <div class="ml-stat-value">
                <?= (int)($summary['overdue_requests'] ?? 0) ?>
            </div>
            <div class="ml-stat-note">Past the due date</div>
        </div>

    </div>

    <!-- SEARCH AND FILTERS -->

    <section class="ml-panel">

        <div class="ml-panel-heading">
            <div>
                <h3>Search & Filters</h3>
                <p>
                    Find requests by keyword, status, priority, staff assignment or due date.
                </p>
            </div>
        </div>

        <form method="GET" action="list.php">

            <div class="ml-filters">

                <div class="ml-field ml-search-field">
                    <label for="ml-search">Search Requests</label>
                    <input
                        type="search"
                        id="ml-search"
                        name="search"
                        value="<?= maintenanceListEscape($search) ?>"
                        placeholder="Request ID, title, room, category or staff..."
                    >
                </div>

                <div class="ml-field">
                    <label for="ml-status">Status</label>
                    <select name="status" id="ml-status">
                        <option value="">All Statuses</option>

                        <?php foreach ($validStatuses as $value): ?>
                            <option
                                value="<?= maintenanceListEscape($value) ?>"
                                <?= $statusFilter === $value ? 'selected' : '' ?>
                            >
                                <?= maintenanceListEscape(maintenanceListStatusLabel($value)) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="ml-field">
                    <label for="ml-priority">Priority</label>
                    <select name="priority" id="ml-priority">
                        <option value="">All Priorities</option>

                        <?php foreach ($validPriorities as $value): ?>
                            <option
                                value="<?= maintenanceListEscape($value) ?>"
                                <?= $priorityFilter === $value ? 'selected' : '' ?>
                            >
                                <?= maintenanceListEscape(maintenanceListPriorityLabel($value)) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <?php if ($isManager): ?>

                    <div class="ml-field">
                        <label for="ml-assigned">Assigned Staff</label>

                        <select name="assigned_to" id="ml-assigned">

                            <option value="">All Staff</option>

                            <option
                                value="0"
                                <?= $assignedFilter === '0' ? 'selected' : '' ?>
                            >
                                Unassigned
                            </option>

                            <?php foreach ($staffList as $staff): ?>

                                <option
                                    value="<?= (int)$staff['id'] ?>"
                                    <?= $assignedFilter === (string)$staff['id'] ? 'selected' : '' ?>
                                >
                                    <?= maintenanceListEscape($staff['name']) ?>
                                    (<?= maintenanceListEscape(ucfirst($staff['role'])) ?>)
                                </option>

                            <?php endforeach; ?>

                        </select>
                    </div>

                <?php endif; ?>

                <div class="ml-field">
                    <label for="ml-overdue">Due Date</label>

                    <select name="overdue" id="ml-overdue">
                        <option value="">All Requests</option>

                        <option
                            value="yes"
                            <?= $overdueFilter === 'yes' ? 'selected' : '' ?>
                        >
                            Overdue Only
                        </option>

                        <option
                            value="no"
                            <?= $overdueFilter === 'no' ? 'selected' : '' ?>
                        >
                            Not Overdue
                        </option>
                    </select>
                </div>

            </div>

            <div class="ml-filter-actions">

                <button type="submit" class="ml-btn ml-btn-primary">
                    <i class="fa-solid fa-filter"></i>
                    Apply Filters
                </button>

                <a href="list.php" class="ml-btn ml-btn-secondary">
                    <i class="fa-solid fa-rotate-left"></i>
                    Reset Filters
                </a>

            </div>

        </form>

    </section>

    <!-- MAINTENANCE REQUEST TABLE -->

    <section class="ml-panel">

        <div class="ml-panel-heading">
            <div>
                <h3>Maintenance Records</h3>
                <p>
                    Showing <?= count($requests) ?>
                    of <?= $totalRecords ?> matching requests.
                </p>
            </div>
        </div>

        <?php if (!empty($requests)): ?>

            <div class="ml-table-wrap">

                <table class="ml-table">

                    <thead>
                        <tr>
                            <th>Request</th>
                            <th>Location</th>
                            <th>Priority</th>
                            <th>Status</th>
                            <th>Assigned To</th>
                            <th>Due Date</th>
                            <th>Estimated Cost</th>
                            <th>Actual Cost</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($requests as $item): ?>

                            <?php
                            $itemStatus = in_array(
                                $item['status'] ?? '',
                                $validStatuses,
                                true
                            ) ? $item['status'] : 'open';

                            $itemPriority = in_array(
                                $item['priority'] ?? '',
                                $validPriorities,
                                true
                            ) ? $item['priority'] : 'medium';

                            $itemOverdue = (
                                !in_array(
                                    $itemStatus,
                                    ['completed', 'cancelled'],
                                    true
                                ) &&
                                !empty($item['due_at']) &&
                                strtotime($item['due_at']) < time()
                            );

                            $location = !empty($item['room_name'])
                                ? $item['room_name']
                                : (
                                    !empty($item['room_id'])
                                        ? 'Room #' . $item['room_id']
                                        : 'Property-wide'
                                );

                            ?>

                            <tr>

                                <td>
                                    <div class="ml-request-code">
                                        <?= maintenanceListEscape($item['request_code']) ?>
                                    </div>

                                    <div class="ml-request-title">
                                        <?= maintenanceListEscape($item['title']) ?>
                                    </div>

                                    <div class="ml-subtext">
                                        <?= maintenanceListEscape($item['category']) ?>
                                        &middot;
                                        <?= maintenanceListEscape(
                                            maintenanceListDate($item['reported_at'] ?? $item['created_at'] ?? null)
                                        ) ?>
                                    </div>
                                </td>

                                <td>
                                    <div class="ml-assignee">
                                        <?= maintenanceListEscape($location) ?>
                                    </div>
                                </td>

                                <td>
                                    <span class="ml-badge ml-priority-<?= maintenanceListEscape($itemPriority) ?>">
                                        <?= maintenanceListEscape(
                                            maintenanceListPriorityLabel($itemPriority)
                                        ) ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="ml-badge ml-status-<?= maintenanceListEscape($itemStatus) ?>">
                                        <?= maintenanceListEscape(
                                            maintenanceListStatusLabel($itemStatus)
                                        ) ?>
                                    </span>

                                    <?php if ($itemOverdue): ?>
                                        <div class="ml-overdue">OVERDUE</div>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <div class="ml-assignee">
                                        <?= !empty($item['assignee_name'])
                                            ? maintenanceListEscape($item['assignee_name'])
                                            : '<span class="ml-subtext">Unassigned</span>' ?>
                                    </div>
                                </td>

                                <td>
                                    <?= maintenanceListEscape(
                                        maintenanceListDate($item['due_at'] ?? null)
                                    ) ?>
                                </td>

                                <td>
                                    <span class="ml-cost">
                                        <?= maintenanceListMoney($item['estimated_cost'] ?? 0) ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="ml-cost">
                                        <?= maintenanceListMoney($item['actual_cost'] ?? 0) ?>
                                    </span>
                                </td>

                                <td>
                                    <div class="ml-actions">

                                        <a
                                            href="view.php?id=<?= (int)$item['id'] ?>"
                                            class="ml-action"
                                        >
                                            View
                                        </a>

                                        <?php if ($isManager): ?>
                                            <a
                                                href="edit.php?id=<?= (int)$item['id'] ?>"
                                                class="ml-action ml-action-edit"
                                            >
                                                Edit
                                            </a>
                                        <?php endif; ?>

                                    </div>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

            <!-- PAGINATION -->

            <div class="ml-pagination">

                <div class="ml-pagination-info">
                    Page <?= $page ?> of <?= $totalPages ?>
                    &middot;
                    <?= $totalRecords ?> total records
                </div>

                <?php if ($totalPages > 1): ?>

                    <div class="ml-page-links">

                        <a
                            href="<?= maintenanceListEscape($paginationBase . 'page=1') ?>"
                            class="ml-page <?= $page <= 1 ? 'disabled' : '' ?>"
                        >
                            First
                        </a>

                        <a
                            href="<?= maintenanceListEscape(
                                $paginationBase . 'page=' . max(1, $page - 1)
                            ) ?>"
                            class="ml-page <?= $page <= 1 ? 'disabled' : '' ?>"
                        >
                            &lsaquo;
                        </a>

                        <?php
                        $startPage = max(1, $page - 2);
                        $endPage = min($totalPages, $page + 2);
                        ?>

                        <?php for ($p = $startPage; $p <= $endPage; $p++): ?>

                            <a
                                href="<?= maintenanceListEscape($paginationBase . 'page=' . $p) ?>"
                                class="ml-page <?= $page === $p ? 'active' : '' ?>"
                                <?= $page === $p ? 'aria-current="page"' : '' ?>
                            >
                                <?= $p ?>
                            </a>

                        <?php endfor; ?>

                        <a
                            href="<?= maintenanceListEscape(
                                $paginationBase . 'page=' . min($totalPages, $page + 1)
                            ) ?>"
                            class="ml-page <?= $page >= $totalPages ? 'disabled' : '' ?>"
                        >
                            &rsaquo;
                        </a>

                        <a
                            href="<?= maintenanceListEscape(
                                $paginationBase . 'page=' . $totalPages
                            ) ?>"
                            class="ml-page <?= $page >= $totalPages ? 'disabled' : '' ?>"
                        >
                            Last
                        </a>

                    </div>

                <?php endif; ?>

            </div>

        <?php else: ?>

            <!-- EMPTY STATE -->

            <div class="ml-empty">

                <div class="ml-empty-icon">
                    <i class="fa-solid fa-screwdriver-wrench"></i>
                </div>

                <h3>No maintenance requests found</h3>

                <p>
                    No records match your current search or filter settings.
                    Try adjusting your filters or clearing them.
                </p>

                <div class="ml-empty-actions">

                    <a href="list.php" class="ml-btn ml-btn-secondary">
                        Clear Filters
                    </a>

                    <?php if ($isManager): ?>
                        <a href="add.php" class="ml-btn ml-btn-primary">
                            <i class="fa-solid fa-plus"></i>
                            Create Request
                        </a>
                    <?php endif; ?>

                </div>

            </div>

        <?php endif; ?>

    </section>

</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>