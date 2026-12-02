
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

/*
 * Safely bind dynamic parameters by reference.
 * This avoids issues with mysqli_stmt::bind_param()
 * when using dynamically generated parameter arrays.
 */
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

/*
 * Assigned filter:
 * 0 = Unassigned
 * Positive integer = Specific staff member
 */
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

/*
 * Housekeeping and other non-manager maintenance users
 * can only see their own assigned requests.
 */
if (!$isManager) {
    $where[] = 'mr.assigned_to = ?';
    $params[] = $adminId;
    $types .= 'i';
}

/* SEARCH */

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

/* STATUS */

if ($statusFilter !== '') {

    $where[] = 'mr.status = ?';

    $params[] = $statusFilter;
    $types .= 's';
}

/* PRIORITY */

if ($priorityFilter !== '') {

    $where[] = 'mr.priority = ?';

    $params[] = $priorityFilter;
    $types .= 's';
}

/* ASSIGNED STAFF */

if ($isManager && $assignedFilter !== '') {

    if ($assignedFilter === '0') {

        $where[] = 'mr.assigned_to IS NULL';

    } else {

        $where[] = 'mr.assigned_to = ?';

        $params[] = (int)$assignedFilter;
        $types .= 'i';
    }
}

/* OVERDUE */

if ($overdueFilter === 'yes') {

    $where[] = "
        mr.due_at < NOW()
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
   FETCH SUMMARY COUNTS
========================================================= */

$summarySql = "
    SELECT
        COUNT(*) AS total_requests,

        SUM(
            CASE
                WHEN mr.status IN ('open', 'assigned')
                THEN 1 ELSE 0
            END
        ) AS pending_requests,

        SUM(
            CASE
                WHEN mr.status = 'in_progress'
                THEN 1 ELSE 0
            END
        ) AS in_progress_requests,

        SUM(
            CASE
                WHEN mr.status = 'completed'
                THEN 1 ELSE 0
            END
        ) AS completed_requests,

        SUM(
            CASE
                WHEN mr.due_at < NOW()
                AND mr.status NOT IN ('completed', 'cancelled')
                THEN 1 ELSE 0
            END
        ) AS overdue_requests

    FROM maintenance_requests mr
";

if (!$isManager) {
    $summarySql .= ' WHERE mr.assigned_to = ?';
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
   LOAD ADMIN HEADER
========================================================= */

require_once __DIR__ . '/../../includes/header.php';

?>

<style>

/* =========================================================
   MAINTENANCE LIST - MAIN LAYOUT
========================================================= */

.maintenance-list {
    padding: 24px;
    max-width: 1600px;
    margin: auto;
    color: #25263d;
}

.ml-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
    margin-bottom: 24px;
}

.ml-heading h1 {
    font-size: 26px;
    font-weight: 800;
    margin: 0 0 6px;
    color: #25263d;
}

.ml-heading p {
    font-size: 13px;
    color: #85899a;
    margin: 0;
}

.ml-header-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.ml-btn {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    gap: 7px;
    padding: 10px 15px;
    border-radius: 9px;
    text-decoration: none;
    font-size: 12px;
    font-weight: 700;
    border: 1px solid #e7e7f0;
    background: #fff;
    color: #55586c;
    cursor: pointer;
    transition: .2s ease;
}

.ml-btn:hover {
    transform: translateY(-1px);
}

.ml-btn-primary {
    background: #5b4bdb;
    color: #fff;
    border-color: #5b4bdb;
}

.ml-btn-primary:hover {
    background: #4939c6;
    color: #fff;
}

/* =========================================================
   SUMMARY CARDS
========================================================= */

.ml-stats {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 22px;
}

.ml-stat {
    background: #fff;
    border: 1px solid #ececf3;
    border-radius: 13px;
    padding: 18px;
    box-shadow: 0 4px 14px rgba(25,25,60,.035);
}

.ml-stat-label {
    color: #8c90a1;
    font-size: 11px;
    font-weight: 650;
    margin-bottom: 10px;
}

.ml-stat-value {
    color: #292b43;
    font-size: 25px;
    font-weight: 800;
}

.ml-stat-note {
    color: #a0a2b0;
    font-size: 10px;
    margin-top: 5px;
}

.ml-stat.overdue .ml-stat-value {
    color: #c84242;
}

.ml-stat.completed .ml-stat-value {
    color: #268457;
}

/* =========================================================
   PANELS
========================================================= */

.ml-panel {
    background: #fff;
    border: 1px solid #ececf3;
    border-radius: 14px;
    padding: 20px;
    box-shadow: 0 4px 15px rgba(25,25,60,.035);
    margin-bottom: 20px;
}

.ml-panel-heading {
    margin-bottom: 17px;
}

.ml-panel-heading h3 {
    font-size: 15px;
    font-weight: 750;
    margin: 0 0 5px;
    color: #292b43;
}

.ml-panel-heading p {
    margin: 0;
    color: #9699a8;
    font-size: 11px;
}

/* =========================================================
   FILTERS
========================================================= */

.ml-filters {
    display: grid;
    grid-template-columns: minmax(200px, 2fr) repeat(4, minmax(130px, 1fr));
    gap: 11px;
    align-items: end;
}

.ml-field label {
    display: block;
    font-size: 11px;
    color: #73778a;
    font-weight: 700;
    margin-bottom: 7px;
}

.ml-field input,
.ml-field select {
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

.ml-field input:focus,
.ml-field select:focus {
    border-color: #7566df;
    box-shadow: 0 0 0 3px rgba(91,75,219,.08);
}

.ml-filter-actions {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    margin-top: 15px;
}

/* =========================================================
   TABLE
========================================================= */

.ml-table-wrap {
    width: 100%;
    overflow-x: auto;
}

.ml-table {
    width: 100%;
    min-width: 1050px;
    border-collapse: collapse;
}

.ml-table th {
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

.ml-table td {
    padding: 15px 12px;
    border-bottom: 1px solid #f0f0f5;
    vertical-align: middle;
    font-size: 12px;
}

.ml-table tr:last-child td {
    border-bottom: none;
}

.ml-table tbody tr:hover {
    background: #fbfbfe;
}

.ml-request-code {
    color: #5b4bdb;
    font-weight: 800;
    font-size: 11px;
    margin-bottom: 5px;
}

.ml-request-title {
    color: #303248;
    font-weight: 750;
    font-size: 12px;
    max-width: 220px;
    overflow-wrap: anywhere;
}

.ml-subtext {
    color: #9699a8;
    font-size: 10px;
    margin-top: 5px;
}

/* =========================================================
   STATUS AND PRIORITY BADGES
========================================================= */

.ml-badge {
    display: inline-flex;
    align-items: center;
    padding: 6px 9px;
    border-radius: 7px;
    font-size: 10px;
    font-weight: 800;
    white-space: nowrap;
}

.ml-status-open {
    background: #edf2ff;
    color: #4666bd;
}

.ml-status-assigned {
    background: #f0edff;
    color: #6850bf;
}

.ml-status-in_progress {
    background: #e7f4ff;
    color: #1975b5;
}

.ml-status-on_hold {
    background: #fff4df;
    color: #a46c0b;
}

.ml-status-completed {
    background: #e5f7ed;
    color: #258452;
}

.ml-status-cancelled {
    background: #f1f1f4;
    color: #777987;
}

.ml-priority-low {
    background: #edf7f0;
    color: #42865c;
}

.ml-priority-medium {
    background: #edf2ff;
    color: #4c65ae;
}

.ml-priority-high {
    background: #fff0e4;
    color: #c26b22;
}

.ml-priority-urgent {
    background: #ffe8e8;
    color: #c63838;
}

/* =========================================================
   TABLE DETAILS
========================================================= */

.ml-overdue {
    display: inline-block;
    color: #c43e3e;
    font-size: 10px;
    font-weight: 800;
    margin-top: 6px;
}

.ml-assignee {
    color: #3d4056;
    font-weight: 650;
}

.ml-cost {
    color: #303349;
    font-weight: 750;
    white-space: nowrap;
}

/* =========================================================
   ACTION BUTTONS
========================================================= */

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
    border-radius: 7px;
    border: 1px solid #e7e7f0;
    background: #fff;
    color: #55586c;
    font-size: 10px;
    font-weight: 750;
    text-decoration: none;
    white-space: nowrap;
}

.ml-action:hover {
    border-color: #c9c2fa;
    color: #5b4bdb;
}

.ml-action-edit {
    color: #5b4bdb;
    background: #f5f3ff;
    border-color: #e6e1ff;
}

/* =========================================================
   EMPTY STATE
========================================================= */

.ml-empty {
    text-align: center;
    padding: 55px 20px;
}

.ml-empty h3 {
    color: #34364d;
    font-size: 15px;
    margin: 0 0 7px;
}

.ml-empty p {
    color: #9699a8;
    font-size: 12px;
    margin: 0 0 17px;
}

/* =========================================================
   PAGINATION
========================================================= */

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
    font-size: 11px;
}

.ml-page-links {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
}

.ml-page {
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

.ml-page.active {
    color: #fff;
    background: #5b4bdb;
    border-color: #5b4bdb;
}

.ml-page.disabled {
    opacity: .4;
    pointer-events: none;
}

/* =========================================================
   RESPONSIVE
========================================================= */

@media(max-width: 1150px) {

    .ml-stats {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .ml-filters {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

}

@media(max-width: 700px) {

    .maintenance-list {
        padding: 14px;
    }

    .ml-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .ml-filters {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .ml-search-field {
        grid-column: 1 / -1;
    }

    .ml-heading h1 {
        font-size: 22px;
    }

    .ml-panel {
        padding: 15px;
    }

}

@media(max-width: 420px) {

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
        font-size: 21px;
    }

}

</style>


<div class="maintenance-list">

    <!-- PAGE HEADER -->

    <div class="ml-header">

        <div class="ml-heading">

            <h1>Maintenance Requests</h1>

            <p>
                Monitor, search and manage maintenance activities across HotelLux.
            </p>

        </div>

        <div class="ml-header-actions">

            <a href="index.php" class="ml-btn">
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

    </div>


    <!-- SUMMARY CARDS -->

    <div class="ml-stats">

        <div class="ml-stat">

            <div class="ml-stat-label">Total Requests</div>

            <div class="ml-stat-value">
                <?= (int)($summary['total_requests'] ?? 0) ?>
            </div>

            <div class="ml-stat-note">
                All visible requests
            </div>

        </div>


        <div class="ml-stat">

            <div class="ml-stat-label">Pending</div>

            <div class="ml-stat-value">
                <?= (int)($summary['pending_requests'] ?? 0) ?>
            </div>

            <div class="ml-stat-note">
                Open and assigned
            </div>

        </div>


        <div class="ml-stat">

            <div class="ml-stat-label">In Progress</div>

            <div class="ml-stat-value">
                <?= (int)($summary['in_progress_requests'] ?? 0) ?>
            </div>

            <div class="ml-stat-note">
                Currently being handled
            </div>

        </div>


        <div class="ml-stat completed">

            <div class="ml-stat-label">Completed</div>

            <div class="ml-stat-value">
                <?= (int)($summary['completed_requests'] ?? 0) ?>
            </div>

            <div class="ml-stat-note">
                Successfully resolved
            </div>

        </div>


        <div class="ml-stat overdue">

            <div class="ml-stat-label">Overdue</div>

            <div class="ml-stat-value">
                <?= (int)($summary['overdue_requests'] ?? 0) ?>
            </div>

            <div class="ml-stat-note">
                Past the due date
            </div>

        </div>

    </div>


    <!-- SEARCH AND FILTERS -->

    <section class="ml-panel">

        <div class="ml-panel-heading">

            <h3>Search & Filters</h3>

            <p>
                Find requests using keywords, status, priority, staff assignment and due dates.
            </p>

        </div>


        <form method="GET" action="list.php">

            <div class="ml-filters">

                <div class="ml-field ml-search-field">

                    <label>Search Requests</label>

                    <input
                        type="text"
                        name="search"
                        value="<?= maintenanceListEscape($search) ?>"
                        placeholder="Request ID, title, room, category or staff..."
                    >

                </div>


                <div class="ml-field">

                    <label>Status</label>

                    <select name="status">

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

                    <label>Priority</label>

                    <select name="priority">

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

                        <label>Assigned Staff</label>

                        <select name="assigned_to">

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

                    <label>Due Date</label>

                    <select name="overdue">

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

                <a href="list.php" class="ml-btn">

                    <i class="fa-solid fa-rotate-left"></i>
                    Reset Filters

                </a>

            </div>

        </form>

    </section>


    <!-- MAINTENANCE REQUEST TABLE -->

    <section class="ml-panel">

        <div class="ml-panel-heading">

            <h3>Maintenance Records</h3>

            <p>
                Showing <?= count($requests) ?>
                of <?= $totalRecords ?> matching requests.
            </p>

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

                            $itemStatus = $item['status'] ?? 'open';
                            $itemPriority = $item['priority'] ?? 'medium';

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

                                <!-- REQUEST -->

                                <td>

                                    <div class="ml-request-code">

                                        <?= maintenanceListEscape($item['request_code']) ?>

                                    </div>

                                    <div class="ml-request-title">

                                        <?= maintenanceListEscape($item['title']) ?>

                                    </div>

                                    <div class="ml-subtext">

                                        <?= maintenanceListEscape($item['category']) ?>

                                        ·

                                        <?= maintenanceListEscape(
                                            maintenanceListDate($item['reported_at'])
                                        ) ?>

                                    </div>

                                </td>


                                <!-- LOCATION -->

                                <td>

                                    <div class="ml-assignee">

                                        <?= maintenanceListEscape($location) ?>

                                    </div>

                                </td>


                                <!-- PRIORITY -->

                                <td>

                                    <span class="ml-badge ml-priority-<?= maintenanceListEscape($itemPriority) ?>">

                                        <?= maintenanceListEscape(
                                            maintenanceListPriorityLabel($itemPriority)
                                        ) ?>

                                    </span>

                                </td>


                                <!-- STATUS -->

                                <td>

                                    <span class="ml-badge ml-status-<?= maintenanceListEscape($itemStatus) ?>">

                                        <?= maintenanceListEscape(
                                            maintenanceListStatusLabel($itemStatus)
                                        ) ?>

                                    </span>

                                    <?php if ($itemOverdue): ?>

                                        <div class="ml-overdue">
                                            OVERDUE
                                        </div>

                                    <?php endif; ?>

                                </td>


                                <!-- ASSIGNED STAFF -->

                                <td>

                                    <div class="ml-assignee">

                                        <?= maintenanceListEscape(
                                            $item['assignee_name'] ?? 'Unassigned'
                                        ) ?>

                                    </div>

                                </td>


                                <!-- DUE DATE -->

                                <td>

                                    <?= maintenanceListEscape(
                                        maintenanceListDate($item['due_at'])
                                    ) ?>

                                </td>


                                <!-- ESTIMATED COST -->

                                <td>

                                    <span class="ml-cost">

                                        <?= maintenanceListMoney($item['estimated_cost']) ?>

                                    </span>

                                </td>


                                <!-- ACTUAL COST -->

                                <td>

                                    <span class="ml-cost">

                                        <?= maintenanceListMoney($item['actual_cost']) ?>

                                    </span>

                                </td>


                                <!-- ACTIONS -->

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

                    ·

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
                            ‹
                        </a>


                        <?php

                        $startPage = max(1, $page - 2);
                        $endPage = min($totalPages, $page + 2);

                        ?>


                        <?php for ($p = $startPage; $p <= $endPage; $p++): ?>

                            <a
                                href="<?= maintenanceListEscape($paginationBase . 'page=' . $p) ?>"
                                class="ml-page <?= $page === $p ? 'active' : '' ?>"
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
                            ›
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

                <h3>No maintenance requests found</h3>

                <p>
                    No records match your current search or filter settings.
                    Try resetting the filters.
                </p>

                <a href="list.php" class="ml-btn">
                    Clear Filters
                </a>

                <?php if ($isManager): ?>

                    <a href="add.php" class="ml-btn ml-btn-primary">
                        Create Request
                    </a>

                <?php endif; ?>

            </div>


        <?php endif; ?>

    </section>

</div>


<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
