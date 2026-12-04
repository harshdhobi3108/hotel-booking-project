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
        'Created' => 'Request Created',
        'Updated' => 'Request Updated',
        'Status Updated' => 'Status Updated',
        'Assigned' => 'Staff Assigned',
        'Deleted' => 'Request Deleted'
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
                'old' => maintenanceHistoryFormatValue($change['old'] ?? null),
                'new' => maintenanceHistoryFormatValue($change['new'] ?? null)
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
/* =========================================
   HOTEL LUX - PREMIUM MAINTENANCE HISTORY
========================================= */

.maintenance-history {
    --mh-primary: #5b4bdb;
    --mh-primary-dark: #4535b7;
    --mh-ink: #25243a;
    --mh-muted: #85849a;
    --mh-border: #ecebf2;
    --mh-surface: #ffffff;
    --mh-background: #f8f8fc;

    max-width: 1580px;
    margin: 0 auto;
    padding: 28px;
    color: var(--mh-ink);
    font-family: inherit;
}

/* HEADER */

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

/* SUMMARY */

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

/* PANELS */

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

/* FILTERS */

.mh-filters {
    display: grid;
    grid-template-columns: minmax(190px, 2fr) repeat(3, minmax(130px, 1fr));
    gap: 14px;
}

.mh-field {
    min-width: 0;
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

/* REQUEST */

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

/* STAFF */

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

/* ACTION */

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

/* STATUS */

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

/* ACTIVITY DETAILS */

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

/* VIEW BUTTON */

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

/* EMPTY STATE */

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

/* PAGINATION */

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

    .mh-stat-label {
        font-size: 9px;
    }

    .mh-stat-note {
        font-size: 9px;
    }

    .mh-pagination {
        align-items: flex-start;
        flex-direction: column;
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

                <div class="mh-stat-label">
                    Total Activities
                </div>

                <div class="mh-stat-icon">≡</div>

            </div>

            <div class="mh-stat-value">
                <?= number_format((int)($summary['total_activities'] ?? 0)) ?>
            </div>

            <div class="mh-stat-note">
                Recorded audit events
            </div>

        </div>

        <div class="mh-stat">

            <div class="mh-stat-top">

                <div class="mh-stat-label">
                    Affected Requests
                </div>

                <div class="mh-stat-icon">▤</div>

            </div>

            <div class="mh-stat-value">
                <?= number_format((int)($summary['affected_requests'] ?? 0)) ?>
            </div>

            <div class="mh-stat-note">
                Unique maintenance requests
            </div>

        </div>

        <div class="mh-stat">

            <div class="mh-stat-top">

                <div class="mh-stat-label">
                    Staff Involved
                </div>

                <div class="mh-stat-icon">♙</div>

            </div>

            <div class="mh-stat-value">
                <?= number_format((int)($summary['active_staff'] ?? 0)) ?>
            </div>

            <div class="mh-stat-note">
                Staff with recorded activities
            </div>

        </div>

        <div class="mh-stat completed">

            <div class="mh-stat-top">

                <div class="mh-stat-label">
                    Completion Activities
                </div>

                <div class="mh-stat-icon">✓</div>

            </div>

            <div class="mh-stat-value">
                <?= number_format((int)($summary['completion_activities'] ?? 0)) ?>
            </div>

            <div class="mh-stat-note">
                Activities marking requests completed
            </div>

        </div>

    </div>

    <!-- FILTER PANEL -->
    <section class="mh-panel">

        <div class="mh-panel-heading">

            <div>
                <h3>Activity Filters</h3>
                <p>
                    Refine the activity records using the available search criteria.
                </p>
            </div>

        </div>

        <form method="GET" action="history.php">

            <div class="mh-filters">

                <div class="mh-field">

                    <label for="mh-search">
                        Search Activity
                    </label>

                    <input
                        type="text"
                        id="mh-search"
                        name="search"
                        value="<?= maintenanceHistoryEscape($search) ?>"
                        placeholder="Request, staff or notes..."
                        maxlength="150"
                    >

                </div>

                <div class="mh-field">

                    <label for="mh-action">
                        Activity Type
                    </label>

                    <select name="action" id="mh-action">

                        <option value="">
                            All Actions
                        </option>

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

                </div>

                <div class="mh-field">

                    <label for="mh-old-status">
                        Previous Status
                    </label>

                    <select name="old_status" id="mh-old-status">

                        <option value="">
                            All Previous Statuses
                        </option>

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

                </div>

                <div class="mh-field">

                    <label for="mh-new-status">
                        New Status
                    </label>

                    <select name="new_status" id="mh-new-status">

                        <option value="">
                            All New Statuses
                        </option>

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

                </div>

                <div class="mh-field">

                    <label for="mh-date-from">
                        From Date
                    </label>

                    <input
                        type="date"
                        id="mh-date-from"
                        name="date_from"
                        value="<?= maintenanceHistoryEscape($dateFrom) ?>"
                    >

                </div>

                <div class="mh-field">

                    <label for="mh-date-to">
                        To Date
                    </label>

                    <input
                        type="date"
                        id="mh-date-to"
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

    <!-- ACTIVITY RECORDS -->
    <section class="mh-panel">

        <div class="mh-panel-heading">

            <div>
                <h3>Activity Records</h3>

                <p>
                    Detailed audit trail of maintenance request operations.
                </p>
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

                            <!-- DATE -->
                            <td>

                                <div class="mh-time">
                                    <?= maintenanceHistoryEscape(
                                        maintenanceHistoryDate($activity['created_at'])
                                    ) ?>
                                </div>

                            </td>

                            <!-- REQUEST -->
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

                            <!-- STAFF -->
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

                            <!-- ACTION -->
                            <td>

                                <span class="mh-action-label">
                                    <?= maintenanceHistoryEscape(
                                        maintenanceHistoryActionLabel(
                                            $activity['action'] ?? ''
                                        )
                                    ) ?>
                                </span>

                            </td>

                            <!-- STATUS -->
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

                            <!-- ACTIVITY DETAILS -->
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

                                                        <span class="mh-change-arrow">
                                                            →
                                                        </span>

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

                            <!-- VIEW REQUEST -->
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
                            href="<?= maintenanceHistoryEscape(
                                $paginationBase . 'page=1'
                            ) ?>"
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

            <!-- EMPTY STATE -->
            <div class="mh-empty">

                <div class="mh-empty-icon">
                    ⌕
                </div>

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

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>