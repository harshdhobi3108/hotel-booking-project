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
    if (!is_scalar($value) && $value !== null) {
        $value = '—';
    }

    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function maintenanceHistoryDate($value): string
{
    if (empty($value) || $value === '0000-00-00 00:00:00') {
        return '—';
    }

    try {
        return (new DateTime((string)$value))->format('d M Y, h:i A');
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

    return in_array($status, $allowed, true)
        ? 'mh-status-' . $status
        : 'mh-status-default';
}

function maintenanceHistoryRoleLabel($role): string
{
    if (empty($role)) {
        return 'Unavailable';
    }

    return ucwords(str_replace(['_', '-'], ' ', (string)$role));
}

function maintenanceHistoryActionLabel($action): string
{
    if (empty($action)) {
        return 'Activity';
    }

    $labels = [
        'Created'        => 'Request Created',
        'Updated'        => 'Request Updated',
        'Status Updated' => 'Status Updated',
        'Assigned'       => 'Staff Assigned',
        'Deleted'        => 'Request Deleted'
    ];

    return $labels[$action] ?? (string)$action;
}

function maintenanceHistoryFormatValue($value): string
{
    if ($value === null || $value === '') {
        return '—';
    }

    if (is_bool($value)) {
        return $value ? 'Yes' : 'No';
    }

    if (is_array($value) || is_object($value)) {
        return '—';
    }

    return (string)$value;
}

function maintenanceHistoryFormatNotes($notes): array
{
    $notes = trim((string)($notes ?? ''));

    if ($notes === '') {
        return ['message' => '', 'changes' => []];
    }

    $decoded = json_decode($notes, true);

    if (
        !is_array($decoded) ||
        (int)($decoded['version'] ?? 0) !== 1
    ) {
        return ['message' => $notes, 'changes' => []];
    }

    $message = trim((string)($decoded['message'] ?? ''));
    $changes = [];

    if (!empty($decoded['changes']) && is_array($decoded['changes'])) {
        foreach ($decoded['changes'] as $change) {
            if (!is_array($change)) {
                continue;
            }

            $label = trim((string)($change['label'] ?? ''));

            if ($label === '') {
                continue;
            }

            $changes[] = [
                'label' => $label,
                'old'   => maintenanceHistoryFormatValue($change['old'] ?? null),
                'new'   => maintenanceHistoryFormatValue($change['new'] ?? null)
            ];
        }
    }

    return [
        'message' => $message,
        'changes' => $changes
    ];
}

/* =========================================
   FILTER INPUTS
========================================= */

$search = trim((string)($_GET['search'] ?? ''));

$search = function_exists('mb_substr')
    ? mb_substr($search, 0, 150)
    : substr($search, 0, 150);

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

$dateValidator = function ($value): bool {
    if ($value === '') {
        return true;
    }

    $date = DateTime::createFromFormat('!Y-m-d', $value);

    return $date !== false && $date->format('Y-m-d') === $value;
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

    if (!$actionResult) {
        error_log('Maintenance History Actions Error: ' . $conn->error);
        die('Unable to load history filters.');
    }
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

while ($actionRow = $actionResult->fetch_assoc()) {
    $actionOptions[] = (string)$actionRow['action'];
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
} else {
    $actionFilter = '';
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

$summaryResult = $summaryStmt->get_result();
$summary = $summaryResult
    ? $summaryResult->fetch_assoc()
    : [];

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

$countResult = $countStmt->get_result();
$totalRecords = (int)($countResult->fetch_assoc()['total'] ?? 0);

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
    --mh-primary: #5b4bdb;
    --mh-primary-dark: #4535b7;
    --mh-ink: #25243a;
    --mh-muted: #85849a;
    --mh-border: #ecebf2;
    --mh-surface: #ffffff;

    max-width: 1580px;
    margin: 0 auto;
    padding: 28px;
    color: var(--mh-ink);
    font-family: inherit;
}

.mh-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 20px;
    margin-bottom: 27px;
}

.mh-heading {
    min-width: 0;
}

.mh-eyebrow {
    display: flex;
    align-items: center;
    gap: 8px;
    color: var(--mh-primary);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.5px;
    text-transform: uppercase;
    margin-bottom: 9px;
}

.mh-eyebrow::before {
    content: "";
    width: 21px;
    height: 2px;
    background: var(--mh-primary);
    border-radius: 4px;
}

.mh-heading h1 {
    margin: 0;
    color: var(--mh-ink);
    font-size: 28px;
    line-height: 1.25;
    font-weight: 800;
    letter-spacing: -.8px;
}

.mh-heading p {
    margin: 8px 0 0;
    color: var(--mh-muted);
    font-size: 12px;
    line-height: 1.6;
}

.mh-header-actions {
    display: flex;
    align-items: center;
    gap: 9px;
    flex-wrap: wrap;
}

.mh-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 39px;
    padding: 0 15px;
    border-radius: 8px;
    border: 1px solid #e8e7ef;
    background: #fff;
    color: #55546a;
    text-decoration: none;
    font-size: 11px;
    font-weight: 750;
    cursor: pointer;
    transition: .2s ease;
}

.mh-btn:hover {
    border-color: #d3cdf7;
    color: var(--mh-primary);
    transform: translateY(-1px);
}

.mh-btn-primary {
    color: #fff;
    background: var(--mh-primary);
    border-color: var(--mh-primary);
    box-shadow: 0 4px 10px rgba(91,75,219,.15);
}

.mh-btn-primary:hover {
    color: #fff;
    background: var(--mh-primary-dark);
    border-color: var(--mh-primary-dark);
}

.mh-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 23px;
}

.mh-stat {
    position: relative;
    min-width: 0;
    overflow: hidden;
    background: var(--mh-surface);
    border: 1px solid var(--mh-border);
    border-radius: 12px;
    padding: 19px 20px;
    box-shadow: 0 3px 12px rgba(28,25,65,.025);
    transition: .2s ease;
}

.mh-stat:hover {
    border-color: #dcd7f8;
    box-shadow: 0 7px 20px rgba(28,25,65,.055);
    transform: translateY(-2px);
}

.mh-stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
}

.mh-stat-label {
    color: #85849a;
    font-size: 10px;
    font-weight: 750;
    letter-spacing: .65px;
    text-transform: uppercase;
}

.mh-stat-icon {
    width: 34px;
    height: 34px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 9px;
    background: #f1efff;
    color: var(--mh-primary);
    font-size: 15px;
}

.mh-stat-value {
    margin-top: 13px;
    color: var(--mh-ink);
    font-size: 29px;
    line-height: 1.15;
    font-weight: 800;
    letter-spacing: -.8px;
}

.mh-stat-note {
    margin-top: 7px;
    color: #a09eaf;
    font-size: 10px;
}

.mh-stat.completed .mh-stat-icon {
    background: #eaf7ef;
    color: #28865a;
}

.mh-stat.completed .mh-stat-value {
    color: #28865a;
}

.mh-panel {
    background: var(--mh-surface);
    border: 1px solid var(--mh-border);
    border-radius: 12px;
    padding: 22px;
    margin-bottom: 20px;
    box-shadow: 0 3px 12px rgba(28,25,65,.025);
}

.mh-panel-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 19px;
}

.mh-panel-heading h3 {
    margin: 0;
    color: var(--mh-ink);
    font-size: 14px;
    font-weight: 800;
    letter-spacing: -.2px;
}

.mh-panel-heading p {
    margin: 5px 0 0;
    color: var(--mh-muted);
    font-size: 11px;
    line-height: 1.5;
}

.mh-result-count {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 7px 10px;
    border-radius: 6px;
    background: #f4f2ff;
    color: #6658bd;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: .7px;
}

/* FILTER GRID */

.mh-filters {
    display: grid;
    grid-template-columns: minmax(190px, 2fr) repeat(3, minmax(130px, 1fr));
    gap: 14px;
}

.mh-field {
    min-width: 0;
    position: relative;
}

.mh-field label {
    display: block;
    margin-bottom: 7px;
    color: #66657a;
    font-size: 10px;
    font-weight: 750;
}

.mh-field input,
.mh-field select {
    width: 100%;
    height: 40px;
    padding: 0 11px;
    border: 1px solid #e8e7ef;
    border-radius: 7px;
    outline: none;
    background: #fff;
    color: #38374c;
    font-family: inherit;
    font-size: 11px;
    box-sizing: border-box;
    transition: .2s ease;
}

.mh-field input::placeholder {
    color: #b0aebb;
}

.mh-field input:focus,
.mh-field select:focus {
    border-color: #9388e8;
    box-shadow: 0 0 0 3px rgba(91,75,219,.07);
}

/* =========================================
   CUSTOM DROPDOWN
========================================= */

.mh-custom-select {
    position: relative;
    width: 100%;
}

.mh-native-select {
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

.mh-select-trigger {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    width: 100%;
    min-height: 40px;
    padding: 0 12px;
    border: 1px solid #e8e7ef;
    border-radius: 7px;
    background: #fff;
    color: #38374c;
    font-family: inherit;
    font-size: 11px;
    font-weight: 600;
    text-align: left;
    cursor: pointer;
    transition: .2s ease;
}

.mh-select-trigger:hover {
    border-color: #bcb4ef;
}

.mh-custom-select.open .mh-select-trigger,
.mh-select-trigger:focus-visible {
    border-color: #9388e8;
    box-shadow: 0 0 0 3px rgba(91,75,219,.08);
    outline: none;
}

.mh-select-trigger-text {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.mh-select-arrow {
    flex: 0 0 auto;
    width: 8px;
    height: 8px;
    border-right: 1.8px solid #5b4bdb;
    border-bottom: 1.8px solid #5b4bdb;
    transform: rotate(45deg);
    margin-top: -4px;
    transition: transform .2s ease;
}

.mh-custom-select.open .mh-select-arrow {
    transform: rotate(225deg);
    margin-top: 4px;
}

.mh-select-menu {
    display: none;
    position: absolute;
    z-index: 10000;
    top: calc(100% + 7px);
    left: 0;
    width: 100%;
    max-height: 260px;
    overflow-y: auto;
    overscroll-behavior: contain;
    padding: 5px;
    border: 1px solid #e8e5f5;
    border-radius: 9px;
    background: #fff;
    box-shadow: 0 12px 30px rgba(32,25,75,.14);
}

.mh-custom-select.open .mh-select-menu {
    display: block;
}

.mh-select-option {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    width: 100%;
    min-height: 37px;
    padding: 8px 10px;
    border: none;
    border-radius: 6px;
    background: transparent;
    color: #55546a;
    font-family: inherit;
    font-size: 11px;
    font-weight: 600;
    text-align: left;
    cursor: pointer;
    transition: background .15s ease, color .15s ease;
}

.mh-select-option:hover,
.mh-select-option:focus-visible {
    background: #f4f2ff;
    color: #5b4bdb;
    outline: none;
}

.mh-select-option.selected {
    background: #f0edff;
    color: #5544cb;
    font-weight: 800;
}

.mh-select-option.selected::after {
    content: "✓";
    color: #5b4bdb;
    font-weight: 900;
}

.mh-select-option:disabled {
    opacity: .5;
    cursor: not-allowed;
}

/* =========================================
   CUSTOM CALENDAR
========================================= */

.mh-calendar-wrapper {
    position: relative;
    width: 100%;
}

.mh-calendar-input {
    position: relative;
    width: 100%;
}

.mh-calendar-input input {
    padding-right: 40px;
    cursor: pointer;
    background: #fff;
}

.mh-calendar-icon {
    position: absolute;
    top: 50%;
    right: 13px;
    transform: translateY(-50%);
    color: #5b4bdb;
    pointer-events: none;
    font-size: 15px;
}

.mh-calendar-popup {
    display: none;
    position: absolute;
    z-index: 9999;
    top: calc(100% + 8px);
    left: 0;
    width: 280px;
    max-width: calc(100vw - 40px);
    padding: 15px;
    border: 1px solid #e8e5f5;
    border-radius: 12px;
    background: #fff;
    box-shadow: 0 12px 35px rgba(32,25,75,.15);
}

.mh-calendar-popup.active {
    display: block;
}

.mh-calendar-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 14px;
}

.mh-calendar-month {
    color: #29283d;
    font-size: 13px;
    font-weight: 800;
}

.mh-calendar-nav {
    width: 29px;
    height: 29px;
    border: 1px solid #e9e6f4;
    border-radius: 7px;
    background: #fff;
    color: #5b4bdb;
    cursor: pointer;
    font-size: 17px;
}

.mh-calendar-nav:hover {
    background: #f3f0ff;
}

.mh-calendar-weekdays,
.mh-calendar-days {
    display: grid;
    grid-template-columns: repeat(7, 1fr);
    gap: 4px;
    text-align: center;
}

.mh-calendar-weekdays {
    margin-bottom: 7px;
}

.mh-calendar-weekdays span {
    color: #9997a9;
    font-size: 9px;
    font-weight: 800;
    padding: 5px 0;
}

.mh-calendar-day {
    display: flex;
    align-items: center;
    justify-content: center;
    height: 32px;
    border: none;
    border-radius: 7px;
    background: transparent;
    color: #45445a;
    font-size: 11px;
    cursor: pointer;
}

.mh-calendar-day:hover {
    background: #f0edff;
    color: #5b4bdb;
}

.mh-calendar-day.selected {
    background: #5b4bdb;
    color: #fff;
    font-weight: 800;
}

.mh-calendar-day.today {
    border: 1px solid #5b4bdb;
}

.mh-calendar-footer {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    margin-top: 12px;
    padding-top: 11px;
    border-top: 1px solid #efedf4;
}

.mh-calendar-footer button {
    border: none;
    background: transparent;
    color: #5b4bdb;
    font-size: 10px;
    font-weight: 750;
    cursor: pointer;
    padding: 5px;
}

.mh-calendar-footer button:hover {
    color: #4535b7;
}

/* FILTER ACTIONS */

.mh-filter-actions {
    display: flex;
    align-items: center;
    gap: 9px;
    margin-top: 17px;
    flex-wrap: wrap;
}

/* TABLE */

.mh-table-wrap {
    width: 100%;
    overflow-x: auto;
    border: 1px solid #efedf4;
    border-radius: 9px;
}

.mh-table {
    width: 100%;
    min-width: 1120px;
    border-collapse: separate;
    border-spacing: 0;
}

.mh-table th {
    padding: 13px 14px;
    background: #f8f7fb;
    border-bottom: 1px solid #ecebf2;
    color: #858397;
    text-align: left;
    font-size: 9px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .75px;
    white-space: nowrap;
}

.mh-table td {
    padding: 15px 14px;
    border-bottom: 1px solid #f0eff4;
    vertical-align: top;
    color: #4e4d62;
    font-size: 11px;
}

.mh-table tbody tr {
    transition: background .15s ease;
}

.mh-table tbody tr:hover {
    background: #fbfaff;
}

.mh-table tbody tr:last-child td {
    border-bottom: none;
}

.mh-request-code {
    margin-bottom: 5px;
    color: var(--mh-primary);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: .2px;
}

.mh-request-title {
    max-width: 210px;
    color: #333248;
    font-size: 11px;
    font-weight: 750;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

.mh-subtext {
    margin-top: 5px;
    color: #9997a9;
    font-size: 10px;
}

.mh-actor {
    color: #39384e;
    font-size: 11px;
    font-weight: 750;
}

.mh-role {
    margin-top: 5px;
    color: #9997a9;
    font-size: 9px;
    font-weight: 650;
}

.mh-action-label {
    display: inline-flex;
    align-items: center;
    padding: 6px 9px;
    border: 1px solid #e9e5ff;
    border-radius: 5px;
    background: #f5f3ff;
    color: #6857bd;
    font-size: 9px;
    font-weight: 800;
    white-space: nowrap;
}

.mh-status {
    display: inline-flex;
    align-items: center;
    padding: 5px 8px;
    border-radius: 5px;
    font-size: 9px;
    font-weight: 800;
    white-space: nowrap;
}

.mh-status-open {
    background: #edf2ff;
    color: #4666bd;
}

.mh-status-assigned {
    background: #f0edff;
    color: #6850bf;
}

.mh-status-in_progress {
    background: #e7f4ff;
    color: #1975b5;
}

.mh-status-on_hold {
    background: #fff4df;
    color: #a46c0b;
}

.mh-status-completed {
    background: #e5f7ed;
    color: #258452;
}

.mh-status-cancelled {
    background: #f1f1f4;
    color: #777987;
}

.mh-status-default {
    background: #f2f2f5;
    color: #777987;
}

.mh-transition {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
}

.mh-arrow {
    color: #aaa8b7;
    font-size: 10px;
    font-weight: 800;
}

.mh-no-transition {
    display: inline-flex;
    padding: 6px 8px;
    border: 1px solid #eeedf2;
    border-radius: 5px;
    background: #faf9fc;
    color: #9391a1;
    font-size: 9px;
    font-weight: 650;
    white-space: nowrap;
}

.mh-notes {
    max-width: 280px;
    color: #777589;
    font-size: 10px;
    line-height: 1.65;
    overflow-wrap: anywhere;
}

.mh-notes-message {
    margin-bottom: 7px;
    color: #55546a;
    font-size: 10px;
    line-height: 1.65;
}

.mh-change-list {
    display: flex;
    flex-direction: column;
    gap: 9px;
    margin-top: 8px;
}

.mh-change {
    padding: 5px 0 5px 10px;
    border-left: 2px solid #ded9fa;
}

.mh-change-label {
    display: block;
    margin-bottom: 4px;
    color: #858397;
    font-size: 9px;
    font-weight: 800;
}

.mh-change-values {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
    font-size: 10px;
    line-height: 1.5;
}

.mh-old-value {
    color: #a16f72;
    overflow-wrap: anywhere;
}

.mh-new-value {
    color: #258452;
    font-weight: 750;
    overflow-wrap: anywhere;
}

.mh-change-arrow {
    color: #aaa8b7;
}

.mh-time {
    color: #55546a;
    font-size: 10px;
    font-weight: 650;
    white-space: nowrap;
}

.mh-view {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 7px 10px;
    border: 1px solid #e5e1fa;
    border-radius: 6px;
    background: #f8f6ff;
    color: #5b4bdb;
    text-decoration: none;
    font-size: 9px;
    font-weight: 800;
    white-space: nowrap;
    transition: .2s ease;
}

.mh-view:hover {
    background: #eeeaff;
    border-color: #d5cff6;
    color: #4939c6;
}

.mh-empty {
    padding: 65px 20px;
    text-align: center;
}

.mh-empty-icon {
    width: 48px;
    height: 48px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 15px;
    border: 1px solid #e8e3ff;
    border-radius: 12px;
    background: #f5f3ff;
    color: var(--mh-primary);
    font-size: 20px;
}

.mh-empty h3 {
    margin: 0 0 7px;
    color: #353449;
    font-size: 15px;
    font-weight: 800;
}

.mh-empty p {
    max-width: 420px;
    margin: 0 auto 18px;
    color: #9290a2;
    font-size: 11px;
    line-height: 1.7;
}

.mh-pagination {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    margin-top: 17px;
    padding-top: 16px;
    border-top: 1px solid #efedf4;
}

.mh-pagination-info {
    color: #858397;
    font-size: 10px;
    font-weight: 650;
}

.mh-page-links {
    display: flex;
    gap: 5px;
    flex-wrap: wrap;
}

.mh-page {
    min-width: 32px;
    height: 32px;
    padding: 0 9px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border: 1px solid #e9e7ef;
    border-radius: 6px;
    background: #fff;
    color: #656378;
    text-decoration: none;
    font-size: 10px;
    font-weight: 750;
    transition: .2s ease;
}

.mh-page:hover {
    border-color: #cfc8f7;
    color: var(--mh-primary);
}

.mh-page.active {
    background: var(--mh-primary);
    border-color: var(--mh-primary);
    color: #fff;
    box-shadow: 0 3px 8px rgba(91,75,219,.16);
}

.mh-page.disabled {
    opacity: .35;
    pointer-events: none;
}

/* RESPONSIVE */

@media(max-width: 1100px) {
    .mh-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .mh-filters {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media(max-width: 650px) {
    .maintenance-history {
        padding: 15px;
    }

    .mh-heading h1 {
        font-size: 23px;
    }

    .mh-header-actions {
        width: 100%;
    }

    .mh-header-actions .mh-btn {
        flex: 1;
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
        padding: 14px;
    }

    .mh-stat-value {
        font-size: 24px;
    }

    .mh-stat-label,
    .mh-stat-note {
        font-size: 9px;
    }

    .mh-pagination {
        align-items: flex-start;
        flex-direction: column;
    }

    .mh-calendar-popup {
        width: 100%;
        max-width: 100%;
        box-sizing: border-box;
    }

    .mh-select-menu {
        max-height: 220px;
    }
}
</style>

<div class="maintenance-history">

    <!-- PAGE HEADER -->
    <header class="mh-header">

        <div class="mh-heading">

            <div class="mh-eyebrow">
                Maintenance Management
            </div>

            <h1>Maintenance History</h1>

            <p>
                A complete record of maintenance activities, staff actions
                and operational updates.
            </p>

        </div>

        <div class="mh-header-actions">

            <a href="index.php" class="mh-btn">
                <span>←</span>
                Dashboard
            </a>

            <a href="list.php" class="mh-btn mh-btn-primary">
                View Requests
                <span>→</span>
            </a>

        </div>

    </header>

    <!-- SUMMARY -->
    <div class="mh-stats">

        <div class="mh-stat">
            <div class="mh-stat-top">
                <div class="mh-stat-label">Total Activities</div>
                <div class="mh-stat-icon">≡</div>
            </div>

            <div class="mh-stat-value">
                <?= number_format((int)($summary['total_activities'] ?? 0)) ?>
            </div>

            <div class="mh-stat-note">Recorded audit events</div>
        </div>

        <div class="mh-stat">
            <div class="mh-stat-top">
                <div class="mh-stat-label">Affected Requests</div>
                <div class="mh-stat-icon">▤</div>
            </div>

            <div class="mh-stat-value">
                <?= number_format((int)($summary['affected_requests'] ?? 0)) ?>
            </div>

            <div class="mh-stat-note">Unique maintenance requests</div>
        </div>

        <div class="mh-stat">
            <div class="mh-stat-top">
                <div class="mh-stat-label">Staff Involved</div>
                <div class="mh-stat-icon">♙</div>
            </div>

            <div class="mh-stat-value">
                <?= number_format((int)($summary['active_staff'] ?? 0)) ?>
            </div>

            <div class="mh-stat-note">Staff with recorded activities</div>
        </div>

        <div class="mh-stat completed">
            <div class="mh-stat-top">
                <div class="mh-stat-label">Completion Activities</div>
                <div class="mh-stat-icon">✓</div>
            </div>

            <div class="mh-stat-value">
                <?= number_format((int)($summary['completion_activities'] ?? 0)) ?>
            </div>

            <div class="mh-stat-note">Activities marking requests completed</div>
        </div>

    </div>

    <!-- FILTER PANEL -->
    <section class="mh-panel">

        <div class="mh-panel-heading">
            <div>
                <h3>Activity Filters</h3>
                <p>Refine the activity records using the available search criteria.</p>
            </div>
        </div>

        <form method="GET" action="history.php">

            <div class="mh-filters">

                <div class="mh-field">
                    <label for="mh-search">Search Activity</label>

                    <input
                        type="text"
                        id="mh-search"
                        name="search"
                        value="<?= maintenanceHistoryEscape($search) ?>"
                        placeholder="Request, staff or notes..."
                        maxlength="150"
                    >
                </div>

                <!-- ACTIVITY TYPE CUSTOM DROPDOWN -->
                <div class="mh-field">

                    <label for="mh-action">Activity Type</label>

                    <div class="mh-custom-select" data-custom-select>

                        <select
                            name="action"
                            id="mh-action"
                            class="mh-native-select"
                            tabindex="-1"
                            aria-hidden="true"
                        >
                            <option value="">All Actions</option>

                            <?php foreach ($actionOptions as $option): ?>
                                <option
                                    value="<?= maintenanceHistoryEscape($option) ?>"
                                    <?= $actionFilter === $option ? 'selected' : '' ?>
                                >
                                    <?= maintenanceHistoryEscape(
                                        maintenanceHistoryActionLabel($option)
                                    ) ?>
                                </option>
                            <?php endforeach; ?>

                        </select>

                        <button
                            type="button"
                            class="mh-select-trigger"
                            aria-haspopup="listbox"
                            aria-expanded="false"
                        >
                            <span class="mh-select-trigger-text"></span>
                            <span class="mh-select-arrow"></span>
                        </button>

                        <div class="mh-select-menu" role="listbox"></div>

                    </div>

                </div>

                <!-- PREVIOUS STATUS CUSTOM DROPDOWN -->
                <div class="mh-field">

                    <label for="mh-old-status">Previous Status</label>

                    <div class="mh-custom-select" data-custom-select>

                        <select
                            name="old_status"
                            id="mh-old-status"
                            class="mh-native-select"
                            tabindex="-1"
                            aria-hidden="true"
                        >
                            <option value="">All Previous Statuses</option>

                            <?php foreach ($validStatuses as $value): ?>
                                <option
                                    value="<?= maintenanceHistoryEscape($value) ?>"
                                    <?= $oldStatusFilter === $value ? 'selected' : '' ?>
                                >
                                    <?= maintenanceHistoryEscape(
                                        maintenanceHistoryStatusLabel($value)
                                    ) ?>
                                </option>
                            <?php endforeach; ?>

                        </select>

                        <button
                            type="button"
                            class="mh-select-trigger"
                            aria-haspopup="listbox"
                            aria-expanded="false"
                        >
                            <span class="mh-select-trigger-text"></span>
                            <span class="mh-select-arrow"></span>
                        </button>

                        <div class="mh-select-menu" role="listbox"></div>

                    </div>

                </div>

                <!-- NEW STATUS CUSTOM DROPDOWN -->
                <div class="mh-field">

                    <label for="mh-new-status">New Status</label>

                    <div class="mh-custom-select" data-custom-select>

                        <select
                            name="new_status"
                            id="mh-new-status"
                            class="mh-native-select"
                            tabindex="-1"
                            aria-hidden="true"
                        >
                            <option value="">All New Statuses</option>

                            <?php foreach ($validStatuses as $value): ?>
                                <option
                                    value="<?= maintenanceHistoryEscape($value) ?>"
                                    <?= $newStatusFilter === $value ? 'selected' : '' ?>
                                >
                                    <?= maintenanceHistoryEscape(
                                        maintenanceHistoryStatusLabel($value)
                                    ) ?>
                                </option>
                            <?php endforeach; ?>

                        </select>

                        <button
                            type="button"
                            class="mh-select-trigger"
                            aria-haspopup="listbox"
                            aria-expanded="false"
                        >
                            <span class="mh-select-trigger-text"></span>
                            <span class="mh-select-arrow"></span>
                        </button>

                        <div class="mh-select-menu" role="listbox"></div>

                    </div>

                </div>

                <!-- FROM DATE -->
                <div class="mh-field">

                    <label for="mh-date-from-display">From Date</label>

                    <div class="mh-calendar-wrapper">

                        <div class="mh-calendar-input">

                            <input
                                type="text"
                                id="mh-date-from-display"
                                class="mh-date-display"
                                value="<?= $dateFrom !== '' ? maintenanceHistoryEscape(date('d M Y', strtotime($dateFrom))) : '' ?>"
                                placeholder="Select start date"
                                readonly
                                autocomplete="off"
                                aria-label="Select start date"
                            >

                            <input
                                type="hidden"
                                id="mh-date-from"
                                name="date_from"
                                value="<?= maintenanceHistoryEscape($dateFrom) ?>"
                            >

                            <span class="mh-calendar-icon">▦</span>

                        </div>

                        <div class="mh-calendar-popup" id="mh-calendar-from"></div>

                    </div>

                </div>

                <!-- TO DATE -->
                <div class="mh-field">

                    <label for="mh-date-to-display">To Date</label>

                    <div class="mh-calendar-wrapper">

                        <div class="mh-calendar-input">

                            <input
                                type="text"
                                id="mh-date-to-display"
                                class="mh-date-display"
                                value="<?= $dateTo !== '' ? maintenanceHistoryEscape(date('d M Y', strtotime($dateTo))) : '' ?>"
                                placeholder="Select end date"
                                readonly
                                autocomplete="off"
                                aria-label="Select end date"
                            >

                            <input
                                type="hidden"
                                id="mh-date-to"
                                name="date_to"
                                value="<?= maintenanceHistoryEscape($dateTo) ?>"
                            >

                            <span class="mh-calendar-icon">▦</span>

                        </div>

                        <div class="mh-calendar-popup" id="mh-calendar-to"></div>

                    </div>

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

    <!-- ACTIVITY RECORDS -->
    <section class="mh-panel">

        <div class="mh-panel-heading">

            <div>
                <h3>Activity Records</h3>
                <p>Detailed audit trail of maintenance request operations.</p>
            </div>

            <div class="mh-result-count">
                <?= number_format($totalRecords) ?> RECORDS
            </div>

        </div>

        <?php if (!empty($activities)): ?>

            <div class="mh-table-wrap">

                <table class="mh-table">

                    <thead>
                        <tr>
                            <th>Date & Time</th>
                            <th>Maintenance Request</th>
                            <th>Performed By</th>
                            <th>Activity</th>
                            <th>Status Change</th>
                            <th>Activity Details</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php foreach ($activities as $activity): ?>

                        <?php

                        $location = !empty($activity['room_name'])
                            ? $activity['room_name']
                            : (
                                !empty($activity['room_id'])
                                    ? 'Room #' . $activity['room_id']
                                    : 'Property-wide'
                            );

                        $notesData = maintenanceHistoryFormatNotes(
                            $activity['notes'] ?? ''
                        );

                        $oldStatus = (string)($activity['old_status'] ?? '');
                        $newStatus = (string)($activity['new_status'] ?? '');

                        $hasStatusChange = (
                            $oldStatus !== '' ||
                            $newStatus !== ''
                        );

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
                                    <?= maintenanceHistoryEscape(
                                        $activity['request_code'] ?? '—'
                                    ) ?>
                                </div>

                                <div class="mh-request-title">
                                    <?= maintenanceHistoryEscape(
                                        $activity['request_title'] ?? 'Untitled Request'
                                    ) ?>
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
                                        maintenanceHistoryRoleLabel(
                                            $activity['performed_by_role'] ?? ''
                                        )
                                    ) ?>
                                </div>
                            </td>

                            <td>
                                <span class="mh-action-label">
                                    <?= maintenanceHistoryEscape(
                                        maintenanceHistoryActionLabel(
                                            $activity['action'] ?? ''
                                        )
                                    ) ?>
                                </span>
                            </td>

                            <td>

                                <?php if ($hasStatusChange): ?>

                                    <div class="mh-transition">

                                        <span class="mh-status <?= maintenanceHistoryStatusClass($oldStatus) ?>">
                                            <?= maintenanceHistoryEscape(
                                                maintenanceHistoryStatusLabel($oldStatus)
                                            ) ?>
                                        </span>

                                        <span class="mh-arrow">→</span>

                                        <span class="mh-status <?= maintenanceHistoryStatusClass($newStatus) ?>">
                                            <?= maintenanceHistoryEscape(
                                                maintenanceHistoryStatusLabel($newStatus)
                                            ) ?>
                                        </span>

                                    </div>

                                <?php else: ?>

                                    <span class="mh-no-transition">
                                        No status change
                                    </span>

                                <?php endif; ?>

                            </td>

                            <td>

                                <div class="mh-notes">

                                    <?php if ($notesData['message'] !== ''): ?>

                                        <div class="mh-notes-message">
                                            <?= nl2br(
                                                maintenanceHistoryEscape(
                                                    $notesData['message']
                                                )
                                            ) ?>
                                        </div>

                                    <?php endif; ?>

                                    <?php if (!empty($notesData['changes'])): ?>

                                        <div class="mh-change-list">

                                            <?php foreach ($notesData['changes'] as $change): ?>

                                                <div class="mh-change">

                                                    <span class="mh-change-label">
                                                        <?= maintenanceHistoryEscape(
                                                            $change['label']
                                                        ) ?>
                                                    </span>

                                                    <div class="mh-change-values">

                                                        <span class="mh-old-value">
                                                            <?= maintenanceHistoryEscape(
                                                                $change['old']
                                                            ) ?>
                                                        </span>

                                                        <span class="mh-change-arrow">→</span>

                                                        <span class="mh-new-value">
                                                            <?= maintenanceHistoryEscape(
                                                                $change['new']
                                                            ) ?>
                                                        </span>

                                                    </div>

                                                </div>

                                            <?php endforeach; ?>

                                        </div>

                                    <?php elseif ($notesData['message'] === ''): ?>

                                        <span class="mh-subtext">
                                            No additional details
                                        </span>

                                    <?php endif; ?>

                                </div>

                            </td>

                            <td>
                                <a
                                    href="view.php?id=<?= (int)$activity['maintenance_request_id'] ?>"
                                    class="mh-view"
                                >
                                    View Request →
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
                    &nbsp;·&nbsp;
                    <?= number_format($totalRecords) ?> total activities
                </div>

                <?php if ($totalPages > 1): ?>

                    <div class="mh-page-links">

                        <a
                            href="<?= maintenanceHistoryEscape($paginationBase . 'page=1') ?>"
                            class="mh-page <?= $page <= 1 ? 'disabled' : '' ?>"
                        >
                            First
                        </a>

                        <a
                            href="<?= maintenanceHistoryEscape(
                                $paginationBase . 'page=' . max(1, $page - 1)
                            ) ?>"
                            class="mh-page <?= $page <= 1 ? 'disabled' : '' ?>"
                            aria-label="Previous page"
                        >
                            ‹
                        </a>

                        <?php

                        $startPage = max(1, $page - 2);
                        $endPage = min($totalPages, $page + 2);

                        ?>

                        <?php for ($p = $startPage; $p <= $endPage; $p++): ?>

                            <a
                                href="<?= maintenanceHistoryEscape(
                                    $paginationBase . 'page=' . $p
                                ) ?>"
                                class="mh-page <?= $page === $p ? 'active' : '' ?>"
                                <?= $page === $p ? 'aria-current="page"' : '' ?>
                            >
                                <?= $p ?>
                            </a>

                        <?php endfor; ?>

                        <a
                            href="<?= maintenanceHistoryEscape(
                                $paginationBase . 'page=' . min($totalPages, $page + 1)
                            ) ?>"
                            class="mh-page <?= $page >= $totalPages ? 'disabled' : '' ?>"
                            aria-label="Next page"
                        >
                            ›
                        </a>

                        <a
                            href="<?= maintenanceHistoryEscape(
                                $paginationBase . 'page=' . $totalPages
                            ) ?>"
                            class="mh-page <?= $page >= $totalPages ? 'disabled' : '' ?>"
                        >
                            Last
                        </a>

                    </div>

                <?php endif; ?>

            </div>

        <?php else: ?>

            <div class="mh-empty">

                <div class="mh-empty-icon">⌕</div>

                <h3>No activity records found</h3>

                <p>
                    There are no maintenance history entries matching
                    your current filters. Adjust your search criteria
                    or reset the filters to view available records.
                </p>

                <a href="history.php" class="mh-btn mh-btn-primary">
                    Clear Filters
                </a>

            </div>

        <?php endif; ?>

    </section>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    /* =========================================
       CUSTOM DROPDOWN SYSTEM
    ========================================= */

    const customSelects = document.querySelectorAll(
        '.maintenance-history [data-custom-select]'
    );

    function closeAllDropdowns(except = null) {

        customSelects.forEach(function (wrapper) {

            if (wrapper === except) {
                return;
            }

            wrapper.classList.remove('open');

            const trigger = wrapper.querySelector('.mh-select-trigger');

            if (trigger) {
                trigger.setAttribute('aria-expanded', 'false');
            }

        });

    }

    function initialiseCustomSelect(wrapper) {

        const nativeSelect = wrapper.querySelector('select');
        const trigger = wrapper.querySelector('.mh-select-trigger');
        const triggerText = wrapper.querySelector('.mh-select-trigger-text');
        const menu = wrapper.querySelector('.mh-select-menu');

        if (!nativeSelect || !trigger || !triggerText || !menu) {
            return;
        }

        function renderOptions() {

            menu.innerHTML = '';

            Array.from(nativeSelect.options).forEach(function (option, index) {

                const optionButton = document.createElement('button');

                optionButton.type = 'button';
                optionButton.className = 'mh-select-option';
                optionButton.setAttribute('role', 'option');
                optionButton.dataset.value = option.value;
                optionButton.textContent = option.textContent.trim();

                const isSelected = nativeSelect.selectedIndex === index;

                if (isSelected) {
                    optionButton.classList.add('selected');
                    optionButton.setAttribute('aria-selected', 'true');
                } else {
                    optionButton.setAttribute('aria-selected', 'false');
                }

                optionButton.addEventListener('click', function () {

                    nativeSelect.selectedIndex = index;

                    nativeSelect.dispatchEvent(
                        new Event('change', { bubbles: true })
                    );

                    updateSelectedOption();
                    closeAllDropdowns();

                    trigger.focus();

                });

                menu.appendChild(optionButton);

            });

        }

        function updateSelectedOption() {

            const selectedOption = nativeSelect.options[
                nativeSelect.selectedIndex
            ];

            triggerText.textContent = selectedOption
                ? selectedOption.textContent.trim()
                : '';

            menu.querySelectorAll('.mh-select-option').forEach(function (item) {

                const selected = item.dataset.value === nativeSelect.value;

                item.classList.toggle('selected', selected);
                item.setAttribute(
                    'aria-selected',
                    selected ? 'true' : 'false'
                );

            });

        }

        trigger.addEventListener('click', function () {

            const isOpen = wrapper.classList.contains('open');

            closeAllDropdowns();

            if (!isOpen) {

                wrapper.classList.add('open');
                trigger.setAttribute('aria-expanded', 'true');

                const selectedOption = menu.querySelector(
                    '.mh-select-option.selected'
                );

                if (selectedOption) {
                    selectedOption.scrollIntoView({
                        block: 'nearest'
                    });
                }

            }

        });

        trigger.addEventListener('keydown', function (event) {

            if (
                event.key === 'Enter' ||
                event.key === ' ' ||
                event.key === 'ArrowDown'
            ) {
                event.preventDefault();

                if (!wrapper.classList.contains('open')) {
                    trigger.click();
                }

                const firstOption = menu.querySelector(
                    '.mh-select-option'
                );

                if (firstOption) {
                    firstOption.focus();
                }
            }

        });

        menu.addEventListener('keydown', function (event) {

            const options = Array.from(
                menu.querySelectorAll('.mh-select-option')
            );

            const currentIndex = options.indexOf(document.activeElement);

            if (event.key === 'ArrowDown') {

                event.preventDefault();

                const next = options[
                    Math.min(currentIndex + 1, options.length - 1)
                ];

                if (next) {
                    next.focus();
                }

            } else if (event.key === 'ArrowUp') {

                event.preventDefault();

                const previous = options[
                    Math.max(currentIndex - 1, 0)
                ];

                if (previous) {
                    previous.focus();
                }

            } else if (event.key === 'Escape') {

                closeAllDropdowns();
                trigger.focus();

            } else if (event.key === 'Tab') {

                closeAllDropdowns();

            }

        });

        nativeSelect.addEventListener('change', function () {
            updateSelectedOption();
        });

        renderOptions();
        updateSelectedOption();

    }

    customSelects.forEach(initialiseCustomSelect);

    document.addEventListener('click', function (event) {

        if (!event.target.closest('[data-custom-select]')) {
            closeAllDropdowns();
        }

    });

    document.addEventListener('keydown', function (event) {

        if (event.key === 'Escape') {
            closeAllDropdowns();
        }

    });

    /* =========================================
       CUSTOM CALENDAR
    ========================================= */

    const monthNames = [
        'January', 'February', 'March', 'April',
        'May', 'June', 'July', 'August',
        'September', 'October', 'November', 'December'
    ];

    const weekdayNames = [
        'Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'
    ];

    function padNumber(number) {
        return String(number).padStart(2, '0');
    }

    function parseISODate(value) {

        if (!value || !/^\d{4}-\d{2}-\d{2}$/.test(value)) {
            return null;
        }

        const parts = value.split('-').map(Number);

        const date = new Date(
            parts[0],
            parts[1] - 1,
            parts[2]
        );

        if (
            date.getFullYear() !== parts[0] ||
            date.getMonth() !== parts[1] - 1 ||
            date.getDate() !== parts[2]
        ) {
            return null;
        }

        return date;
    }

    function formatISODate(date) {

        return (
            date.getFullYear() + '-' +
            padNumber(date.getMonth() + 1) + '-' +
            padNumber(date.getDate())
        );

    }

    function formatDisplayDate(date) {

        return (
            padNumber(date.getDate()) + ' ' +
            monthNames[date.getMonth()].substring(0, 3) + ' ' +
            date.getFullYear()
        );

    }

    function createCalendar(config) {

        const displayInput = document.getElementById(config.displayId);
        const hiddenInput = document.getElementById(config.hiddenId);
        const popup = document.getElementById(config.popupId);

        if (!displayInput || !hiddenInput || !popup) {
            return;
        }

        const today = new Date();

        let selectedDate = parseISODate(hiddenInput.value);

        let visibleMonth = selectedDate
            ? new Date(
                selectedDate.getFullYear(),
                selectedDate.getMonth(),
                1
            )
            : new Date(
                today.getFullYear(),
                today.getMonth(),
                1
            );

        function closeCalendar() {
            popup.classList.remove('active');
            displayInput.setAttribute('aria-expanded', 'false');
        }

        function renderCalendar() {

            const year = visibleMonth.getFullYear();
            const month = visibleMonth.getMonth();

            const firstDay = new Date(year, month, 1).getDay();
            const daysInMonth = new Date(year, month + 1, 0).getDate();

            let html = '';

            html += '<div class="mh-calendar-header">';
            html += '<button type="button" class="mh-calendar-nav" data-calendar-nav="prev" aria-label="Previous month">‹</button>';
            html += '<div class="mh-calendar-month">';
            html += monthNames[month] + ' ' + year;
            html += '</div>';
            html += '<button type="button" class="mh-calendar-nav" data-calendar-nav="next" aria-label="Next month">›</button>';
            html += '</div>';

            html += '<div class="mh-calendar-weekdays">';

            weekdayNames.forEach(function (day) {
                html += '<span>' + day + '</span>';
            });

            html += '</div>';

            html += '<div class="mh-calendar-days">';

            for (let i = 0; i < firstDay; i++) {
                html += '<span></span>';
            }

            for (let day = 1; day <= daysInMonth; day++) {

                const currentDate = new Date(year, month, day);
                const isoValue = formatISODate(currentDate);

                const isSelected = selectedDate &&
                    formatISODate(selectedDate) === isoValue;

                const isToday =
                    today.getFullYear() === year &&
                    today.getMonth() === month &&
                    today.getDate() === day;

                let classes = 'mh-calendar-day';

                if (isSelected) {
                    classes += ' selected';
                }

                if (isToday) {
                    classes += ' today';
                }

                html += `
                    <button
                        type="button"
                        class="${classes}"
                        data-calendar-date="${isoValue}"
                        aria-label="${day} ${monthNames[month]} ${year}"
                        ${isSelected ? 'aria-pressed="true"' : ''}
                    >${day}</button>
                `;

            }

            html += '</div>';

            html += '<div class="mh-calendar-footer">';
            html += '<button type="button" data-calendar-action="today">Today</button>';
            html += '<button type="button" data-calendar-action="clear">Clear date</button>';
            html += '</div>';

            popup.innerHTML = html;

        }

        function openCalendar() {

            closeAllDropdowns();

            document.querySelectorAll('.mh-calendar-popup.active').forEach(
                function (otherPopup) {
                    otherPopup.classList.remove('active');
                }
            );

            popup.classList.add('active');
            displayInput.setAttribute('aria-expanded', 'true');

            renderCalendar();

        }

        displayInput.addEventListener('click', function () {

            if (popup.classList.contains('active')) {
                closeCalendar();
            } else {
                openCalendar();
            }

        });

        displayInput.addEventListener('keydown', function (event) {

            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                openCalendar();
            }

            if (event.key === 'Escape') {
                closeCalendar();
            }

        });

        popup.addEventListener('click', function (event) {

            const navButton = event.target.closest('[data-calendar-nav]');

            if (navButton) {

                const direction = navButton.dataset.calendarNav;

                visibleMonth = new Date(
                    visibleMonth.getFullYear(),
                    visibleMonth.getMonth() + (
                        direction === 'next' ? 1 : -1
                    ),
                    1
                );

                renderCalendar();
                return;

            }

            const dateButton = event.target.closest('[data-calendar-date]');

            if (dateButton) {

                const selected = parseISODate(
                    dateButton.dataset.calendarDate
                );

                if (!selected) {
                    return;
                }

                selectedDate = selected;

                hiddenInput.value = formatISODate(selected);
                displayInput.value = formatDisplayDate(selected);

                hiddenInput.dispatchEvent(
                    new Event('change', { bubbles: true })
                );

                closeCalendar();
                return;

            }

            const actionButton = event.target.closest(
                '[data-calendar-action]'
            );

            if (actionButton) {

                const action = actionButton.dataset.calendarAction;

                if (action === 'today') {

                    selectedDate = new Date(
                        today.getFullYear(),
                        today.getMonth(),
                        today.getDate()
                    );

                    hiddenInput.value = formatISODate(selectedDate);
                    displayInput.value = formatDisplayDate(selectedDate);

                } else if (action === 'clear') {

                    selectedDate = null;
                    hiddenInput.value = '';
                    displayInput.value = '';

                }

                hiddenInput.dispatchEvent(
                    new Event('change', { bubbles: true })
                );

                closeCalendar();

            }

        });

        document.addEventListener('click', function (event) {

            if (
                !popup.contains(event.target) &&
                !displayInput.contains(event.target)
            ) {
                closeCalendar();
            }

        });

    }

    createCalendar({
        displayId: 'mh-date-from-display',
        hiddenId: 'mh-date-from',
        popupId: 'mh-calendar-from'
    });

    createCalendar({
        displayId: 'mh-date-to-display',
        hiddenId: 'mh-date-to',
        popupId: 'mh-calendar-to'
    });

    /* =========================================
       DATE RANGE VALIDATION
    ========================================= */

    const filterForm = document.querySelector(
        '.maintenance-history form[method="GET"]'
    );

    if (filterForm) {

        filterForm.addEventListener('submit', function (event) {

            const fromInput = document.getElementById('mh-date-from');
            const toInput = document.getElementById('mh-date-to');

            if (
                fromInput.value &&
                toInput.value &&
                fromInput.value > toInput.value
            ) {

                event.preventDefault();

                alert('To Date cannot be earlier than From Date.');

                document.getElementById('mh-date-to-display').focus();

            }

        });

    }

});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>