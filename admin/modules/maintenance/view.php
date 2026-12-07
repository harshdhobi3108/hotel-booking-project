<?php
date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/db.php';

hotelLuxRequirePermission('maintenance');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$adminId = (int)($_SESSION['admin_id'] ?? 0);

if ($adminId <= 0) {
    header('Location: index.php?error=invalid_session');
    exit;
}

/* =========================================
   CURRENT STAFF ROLE & PERMISSIONS
========================================= */

$isManager = hotelLuxCanAccess('maintenance_manage');
$canUpdatePermission = hotelLuxCanAccess('maintenance_update');

$currentRole = '';

$roleStmt = $conn->prepare("
    SELECT role
    FROM admins
    WHERE id = ?
    LIMIT 1
");

if ($roleStmt) {
    $roleStmt->bind_param('i', $adminId);

    if ($roleStmt->execute()) {
        $roleRow = $roleStmt->get_result()->fetch_assoc();
        $currentRole = strtolower(trim((string)($roleRow['role'] ?? '')));
    } else {
        error_log('Maintenance View Role Lookup Error: ' . $roleStmt->error);
    }

    $roleStmt->close();
}

$isHousekeeping = ($currentRole === 'housekeeping');

/* =========================================
   CSRF
========================================= */

if (
    empty($_SESSION['maintenance_csrf_token']) ||
    !is_string($_SESSION['maintenance_csrf_token'])
) {
    $_SESSION['maintenance_csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['maintenance_csrf_token'];

/* =========================================
   HELPERS
========================================= */

function maintenanceViewEscape($value): string
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function maintenanceViewDate(
    $value,
    $format = 'd M Y, h:i A'
): string {
    if (
        empty($value) ||
        $value === '0000-00-00 00:00:00'
    ) {
        return 'Not specified';
    }

    try {
        return (new DateTime((string)$value))->format($format);
    } catch (Throwable $e) {
        return 'Not specified';
    }
}

function maintenanceViewMoney($value): string
{
    return '₹' . number_format((float)$value, 2);
}

function maintenanceViewStatusLabel($status): string
{
    $status = strtolower(trim((string)$status));

    $labels = [
        'open'        => 'Open',
        'assigned'    => 'Assigned',
        'in_progress' => 'In Progress',
        'on_hold'     => 'On Hold',
        'completed'   => 'Completed',
        'cancelled'   => 'Cancelled'
    ];

    return $labels[$status]
        ?? ucwords(str_replace('_', ' ', $status));
}

function maintenanceViewPriorityLabel($priority): string
{
    $priority = strtolower(trim((string)$priority));

    $labels = [
        'low'    => 'Low',
        'medium' => 'Medium',
        'high'   => 'High',
        'urgent' => 'Urgent'
    ];

    return $labels[$priority] ?? ucfirst($priority);
}

function maintenanceViewCategoryLabel($category): string
{
    $category = strtolower(trim((string)$category));

    $category = str_replace(
        [' ', '-'],
        '_',
        $category
    );

    $labels = [
        'plumbing'         => 'Plumbing',
        'electrical'       => 'Electrical',
        'air_conditioning' => 'Air Conditioning',
        'furniture'        => 'Furniture',
        'housekeeping'     => 'Housekeeping',
        'appliance'        => 'Appliance',
        'internet_network' => 'Internet & Network',
        'safety_security'  => 'Safety & Security',
        'civil_structural' => 'Civil & Structural',
        'other'            => 'Other',
        'structural'       => 'Structural',
        'cleaning'         => 'Cleaning'
    ];

    return $labels[$category]
        ?? ucwords(str_replace('_', ' ', $category));
}

function maintenanceViewDecodeHistory($notes): ?array
{
    if (!is_string($notes) || trim($notes) === '') {
        return null;
    }

    $decoded = json_decode($notes, true);

    if (
        !is_array($decoded) ||
        (int)($decoded['version'] ?? 0) !== 1 ||
        !isset($decoded['changes']) ||
        !is_array($decoded['changes'])
    ) {
        return null;
    }

    return $decoded;
}

function maintenanceViewHistoryValue($value): string
{
    if ($value === null || $value === '') {
        return '—';
    }

    if (is_array($value) || is_object($value)) {
        return '—';
    }

    return (string)$value;
}

function maintenanceViewResolveLegacyStaffIds(
    string $notes,
    array $staffMap
): string {
    return preg_replace_callback(
        '/\bstaff\s+ID\s+#?(\d+)\b/i',
        static function ($matches) use ($staffMap): string {
            $staffId = (int)$matches[1];

            return $staffMap[$staffId]
                ?? 'Staff member #' . $staffId;
        },
        $notes
    ) ?? $notes;
}

function maintenanceViewInitial($name): string
{
    $name = trim((string)$name);

    if ($name === '') {
        return 'S';
    }

    if (function_exists('mb_substr')) {
        return strtoupper(
            mb_substr($name, 0, 1, 'UTF-8')
        );
    }

    return strtoupper(substr($name, 0, 1));
}

function maintenanceViewRoleLabel($role): string
{
    if (empty($role)) {
        return 'Staff';
    }

    return ucwords(
        str_replace('_', ' ', (string)$role)
    );
}

function maintenanceViewStatusErrorMessage($error): string
{
    $messages = [
        'invalid_request'    => 'The maintenance request could not be identified.',
        'invalid_status'     => 'The selected status is not valid.',
        'invalid_csrf'       => 'Your session has expired. Refresh the page and try again.',
        'csrf_error'         => 'Your session has expired. Refresh the page and try again.',
        'permission_denied'  => 'You do not have permission to update this request.',
        'not_assigned'       => 'This request is not assigned to your account.',
        'missing_resolution' => 'Please provide resolution notes before completing this request.',
        'missing_notes'      => 'Please provide a reason for this status update.',
        'invalid_cost'       => 'Please enter a valid maintenance cost.',
        'update_failed'      => 'The status update could not be saved. Please try again.'
    ];

    return $messages[$error]
        ?? 'Unable to update the request. Please try again.';
}

/* =========================================
   REQUEST ID
========================================= */

$requestId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$requestId || $requestId < 1) {
    header('Location: index.php');
    exit;
}

/* =========================================
   FETCH REQUEST
========================================= */

$sql = "
    SELECT
        mr.*,
        r.name AS room_name,

        reporter.name AS reporter_name,
        reporter.email AS reporter_email,
        reporter.role AS reporter_role,

        assignee.name AS assignee_name,
        assignee.email AS assignee_email,
        assignee.role AS assignee_role

    FROM maintenance_requests mr

    LEFT JOIN rooms r
        ON r.id = mr.room_id

    LEFT JOIN admins reporter
        ON reporter.id = mr.reported_by

    LEFT JOIN admins assignee
        ON assignee.id = mr.assigned_to

    WHERE mr.id = ?
";

if (!$isManager) {
    $sql .= " AND mr.assigned_to = ?";
}

$sql .= " LIMIT 1";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    error_log(
        'Maintenance View Query Error: ' . $conn->error
    );

    http_response_code(500);
    exit('Unable to load maintenance request.');
}

if ($isManager) {
    $stmt->bind_param('i', $requestId);
} else {
    $stmt->bind_param('ii', $requestId, $adminId);
}

if (!$stmt->execute()) {
    error_log(
        'Maintenance View Execution Error: ' . $stmt->error
    );

    $stmt->close();

    http_response_code(500);
    exit('Unable to load maintenance request.');
}

$request = $stmt->get_result()->fetch_assoc();

$stmt->close();

if (!$request) {
    header('Location: index.php?error=request_not_found');
    exit;
}

/* =========================================
   FETCH ACTIVITY HISTORY
========================================= */

$historySql = "
    SELECT
        mh.*,
        a.name AS performed_by_name,
        a.role AS performed_by_role

    FROM maintenance_history mh

    LEFT JOIN admins a
        ON a.id = mh.performed_by

    WHERE mh.maintenance_request_id = ?

    ORDER BY mh.created_at DESC, mh.id DESC
";

$historyStmt = $conn->prepare($historySql);

if (!$historyStmt) {
    error_log(
        'Maintenance History Query Error: ' . $conn->error
    );

    http_response_code(500);
    exit('Unable to load maintenance history.');
}

$historyStmt->bind_param('i', $requestId);

if (!$historyStmt->execute()) {
    error_log(
        'Maintenance History Execution Error: ' .
        $historyStmt->error
    );

    $historyStmt->close();

    http_response_code(500);
    exit('Unable to load maintenance history.');
}

$historyResult = $historyStmt->get_result();

$history = [];

while ($row = $historyResult->fetch_assoc()) {
    $history[] = $row;
}

$historyStmt->close();

/* =========================================
   RESOLVE LEGACY STAFF IDS
========================================= */

$legacyStaffIds = [];

foreach ($history as $historyRow) {
    $historyNotes = (string)($historyRow['notes'] ?? '');

    if (
        $historyNotes !== '' &&
        preg_match_all(
            '/\bstaff\s+ID\s+#?(\d+)\b/i',
            $historyNotes,
            $matches
        )
    ) {
        foreach ($matches[1] as $matchedStaffId) {
            $matchedStaffId = (int)$matchedStaffId;

            if ($matchedStaffId > 0) {
                $legacyStaffIds[$matchedStaffId] = $matchedStaffId;
            }
        }
    }
}

$legacyStaffMap = [];

if (!empty($legacyStaffIds)) {
    $staffIdList = array_values($legacyStaffIds);

    $placeholders = implode(
        ',',
        array_fill(0, count($staffIdList), '?')
    );

    $staffTypes = str_repeat(
        'i',
        count($staffIdList)
    );

    $legacyStaffSql = "
        SELECT id, name, role
        FROM admins
        WHERE id IN ($placeholders)
    ";

    $legacyStaffStmt = $conn->prepare($legacyStaffSql);

    if ($legacyStaffStmt) {
        $legacyStaffStmt->bind_param(
            $staffTypes,
            ...$staffIdList
        );

        if ($legacyStaffStmt->execute()) {
            $legacyStaffResult = $legacyStaffStmt->get_result();

            while ($legacyStaffRow = $legacyStaffResult->fetch_assoc()) {
                $staffName = trim(
                    (string)($legacyStaffRow['name'] ?? '')
                );

                $staffRole = trim(
                    (string)($legacyStaffRow['role'] ?? '')
                );

                $staffLabel = $staffName !== ''
                    ? $staffName
                    : 'Staff member';

                if ($staffRole !== '') {
                    $staffLabel .= ' — ' .
                        maintenanceViewRoleLabel($staffRole);
                }

                $legacyStaffMap[
                    (int)$legacyStaffRow['id']
                ] = $staffLabel;
            }
        } else {
            error_log(
                'Legacy Maintenance Staff Lookup Error: ' .
                $legacyStaffStmt->error
            );
        }

        $legacyStaffStmt->close();
    } else {
        error_log(
            'Legacy Maintenance Staff Query Error: ' .
            $conn->error
        );
    }
}

/* =========================================
   REQUEST INFORMATION
========================================= */

$status = strtolower(
    trim((string)($request['status'] ?? 'open'))
);

$priority = strtolower(
    trim((string)($request['priority'] ?? 'medium'))
);

$statusClass = 'status-' . $status;
$priorityClass = 'priority-' . $priority;

$isCompleted = in_array(
    $status,
    ['completed', 'cancelled'],
    true
);

$dueTimestamp = !empty($request['due_at'])
    ? strtotime((string)$request['due_at'])
    : false;

$isOverdue = (
    !$isCompleted &&
    $dueTimestamp !== false &&
    $dueTimestamp < time()
);

$requestScope = strtolower(
    trim((string)($request['scope'] ?? ''))
);

$isPropertyWide = (
    $requestScope === 'property' ||
    empty($request['room_id'])
);

if ($isPropertyWide) {
    $roomLabel = 'Property-wide';
} elseif (!empty($request['room_name'])) {
    $roomLabel = (string)$request['room_name'];
} else {
    $roomLabel = 'Room #' . (int)$request['room_id'];
}

$estimatedCost = (float)(
    $request['estimated_cost'] ?? 0
);

$actualCost = (float)(
    $request['actual_cost'] ?? 0
);

$categoryLabel = maintenanceViewCategoryLabel(
    $request['category'] ?? 'other'
);

/* =========================================
   PERMISSIONS
========================================= */

$canUpdateStatus = (
    $canUpdatePermission &&
    (
        $isManager ||
        (int)($request['assigned_to'] ?? 0) === $adminId
    )
);

$canSubmitStatus = (
    $canUpdateStatus &&
    ($isManager || !$isCompleted)
);

$canViewFinancials = $isManager;
$canEditActualCost = $isManager;

/* =========================================
   STATUS OPTIONS
========================================= */

$managerStatusOptions = [
    'open'        => 'Open',
    'assigned'    => 'Assigned',
    'in_progress' => 'In Progress',
    'on_hold'     => 'On Hold',
    'completed'   => 'Completed',
    'cancelled'   => 'Cancelled'
];

$housekeepingStatusOptions = [
    'in_progress' => 'In Progress',
    'on_hold'     => 'On Hold',
    'completed'   => 'Completed'
];

$statusOptions = $isManager
    ? $managerStatusOptions
    : $housekeepingStatusOptions;

/* =========================================
   FLASH MESSAGES
========================================= */

$statusSuccess = isset($_GET['status_updated']);

$statusError = isset($_GET['status_error'])
    ? trim((string)$_GET['status_error'])
    : '';

$statusErrorMessage = $statusError !== ''
    ? maintenanceViewStatusErrorMessage($statusError)
    : '';

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.maintenance-view {
    --mv-primary:#6554d8;
    --mv-primary-dark:#5040c1;
    --mv-ink:#25263b;
    --mv-muted:#85899c;
    --mv-border:#eaeaf1;
    --mv-surface:#fff;

    max-width:1500px;
    margin:0 auto;
    padding:28px;
    color:var(--mv-ink);
    font-family:inherit;
}

.maintenance-view *,
.maintenance-view *::before,
.maintenance-view *::after {
    box-sizing:border-box;
}

.mv-topbar {
    display:flex;
    justify-content:space-between;
    align-items:center;
    flex-wrap:wrap;
    gap:18px;
    margin-bottom:25px;
}

.mv-heading h1 {
    color:var(--mv-ink);
    font-size:26px;
    font-weight:800;
    letter-spacing:-.7px;
    margin:0 0 6px;
}

.mv-heading p {
    color:var(--mv-muted);
    font-size:13px;
    margin:0;
    line-height:1.6;
}

.mv-actions {
    display:flex;
    align-items:center;
    flex-wrap:wrap;
    gap:10px;
}

.mv-btn {
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:8px;
    min-height:41px;
    padding:10px 16px;
    border-radius:9px;
    text-decoration:none!important;
    font-size:12px;
    font-weight:750;
    transition:.2s;
    cursor:pointer;
    border:1px solid var(--mv-border);
}

.mv-btn:hover {
    transform:translateY(-2px);
}

.mv-btn-back {
    color:#55596d!important;
    background:#fff;
}

.mv-btn-back:hover {
    border-color:#c9c5e9;
    color:var(--mv-primary)!important;
}

.mv-btn-edit {
    background:var(--mv-primary);
    border-color:var(--mv-primary);
    color:#fff!important;
}

.mv-btn-edit:hover {
    background:var(--mv-primary-dark);
    border-color:var(--mv-primary-dark);
}

.mv-hero {
    position:relative;
    overflow:hidden;
    isolation:isolate;
    display:flex;
    justify-content:space-between;
    align-items:center;
    flex-wrap:wrap;
    gap:22px;
    padding:30px;
    margin-bottom:23px;
    border-radius:17px;
    color:#fff;
    background:
        radial-gradient(circle at 88% 15%,rgba(151,132,255,.25),transparent 32%),
        linear-gradient(115deg,#25243f 0%,#39315f 58%,#50438a 100%);
    box-shadow:0 12px 30px rgba(37,35,75,.13);
}

.mv-hero::after {
    content:"";
    position:absolute;
    z-index:-1;
    width:210px;
    height:210px;
    border:1px solid rgba(255,255,255,.1);
    border-radius:50%;
    right:-65px;
    bottom:-125px;
    box-shadow:0 0 0 25px rgba(255,255,255,.025),0 0 0 50px rgba(255,255,255,.02);
}

.mv-hero-content {
    min-width:0;
}

.mv-hero-label {
    color:#c9c4ec;
    font-size:10px;
    font-weight:800;
    text-transform:uppercase;
    letter-spacing:1.6px;
    margin-bottom:10px;
}

.mv-hero h2 {
    color:#fff;
    font-size:23px;
    font-weight:800;
    letter-spacing:-.45px;
    margin:0 0 9px;
    overflow-wrap:anywhere;
}

.mv-hero-code {
    color:#d5d0ef;
    font-size:12px;
    line-height:1.7;
}

.mv-hero-badges {
    display:flex;
    align-items:center;
    flex-wrap:wrap;
    gap:8px;
}

.mv-badge {
    display:inline-flex;
    align-items:center;
    justify-content:center;
    padding:7px 11px;
    border-radius:30px;
    font-size:10px;
    line-height:1.3;
    font-weight:800;
    white-space:nowrap;
}

.mv-hero .mv-badge {
    color:#fff;
    background:rgba(255,255,255,.12);
    border:1px solid rgba(255,255,255,.15);
}

.mv-hero .priority-urgent {
    background:#d94d61;
    border-color:#e36b7c;
}

.mv-overdue {
    background:#fff0f0!important;
    color:#c73535!important;
    border:1px solid #ffd3d3!important;
}

.mv-grid {
    display:grid;
    grid-template-columns:minmax(0,1.65fr) minmax(300px,.95fr);
    gap:21px;
    align-items:start;
}

.mv-main,
.mv-side {
    display:flex;
    flex-direction:column;
    gap:20px;
    min-width:0;
}

.mv-card {
    min-width:0;
    padding:23px;
    background:var(--mv-surface);
    border:1px solid var(--mv-border);
    border-radius:14px;
    box-shadow:0 3px 13px rgba(27,27,61,.035);
    transition:box-shadow .2s,border-color .2s;
}

.mv-card:hover {
    border-color:#e0deef;
    box-shadow:0 6px 20px rgba(27,27,61,.055);
}

.mv-card-header {
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:12px;
    margin-bottom:21px;
}

.mv-card-title {
    color:var(--mv-ink);
    font-size:14px;
    font-weight:800;
    letter-spacing:-.2px;
    margin:0;
}

.mv-card-subtitle {
    color:#989bab;
    font-size:11px;
    margin-top:5px;
    line-height:1.5;
}

.mv-info-grid {
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:21px 25px;
}

.mv-info-item {
    min-width:0;
}

.mv-info-label {
    color:#9397a8;
    font-size:10px;
    font-weight:800;
    text-transform:uppercase;
    letter-spacing:.65px;
    margin-bottom:8px;
}

.mv-info-value {
    color:#34364d;
    font-size:12px;
    font-weight:700;
    line-height:1.6;
    overflow-wrap:anywhere;
}

.mv-info-value.muted {
    color:#9397a8;
    font-weight:500;
}

.mv-description {
    color:#686c80;
    font-size:12px;
    line-height:1.85;
    white-space:pre-wrap;
    overflow-wrap:anywhere;
    background:#f8f8fc;
    border:1px solid #f0eff6;
    padding:16px;
    border-radius:10px;
    margin-top:12px;
}

.mv-status {
    display:inline-flex;
    align-items:center;
    padding:6px 10px;
    border-radius:7px;
    font-size:10px;
    font-weight:800;
}

.status-open {background:#edf2ff;color:#4666bd;}
.status-assigned {background:#f0edff;color:#6850bf;}
.status-in_progress {background:#e7f4ff;color:#1975b5;}
.status-on_hold {background:#fff4df;color:#a46c0b;}
.status-completed {background:#e5f7ed;color:#258452;}
.status-cancelled {background:#f1f1f4;color:#777987;}

.priority-low {background:#edf7f0;color:#42865c;}
.priority-medium {background:#edf2ff;color:#4c65ae;}
.priority-high {background:#fff0e4;color:#c26b22;}
.priority-urgent {background:#ffe8e8;color:#c63838;}

.mv-staff {
    display:flex;
    align-items:center;
    gap:12px;
    min-width:0;
}

.mv-avatar {
    display:flex;
    align-items:center;
    justify-content:center;
    width:43px;
    height:43px;
    flex:0 0 43px;
    border-radius:12px;
    background:linear-gradient(135deg,#efedff,#e5e1ff);
    color:#6253ca;
    font-size:15px;
    font-weight:850;
    border:1px solid #e5e0ff;
}

.mv-staff-details {min-width:0;}
.mv-staff-name {color:#303349;font-size:12px;font-weight:800;margin-bottom:4px;overflow-wrap:anywhere;}
.mv-staff-role {color:#9295a5;font-size:10px;text-transform:capitalize;}
.mv-staff-email {color:#777b8e;font-size:10px;margin-top:5px;overflow-wrap:anywhere;}

.mv-cost-grid {
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:12px;
}

.mv-cost-box {
    background:#f8f8fc;
    border:1px solid #eeeef5;
    border-radius:11px;
    padding:16px;
}

.mv-cost-label {font-size:10px;font-weight:700;color:#8c90a1;margin-bottom:9px;}
.mv-cost-value {font-size:19px;font-weight:850;color:#303349;overflow-wrap:anywhere;}
.mv-cost-value.actual {color:#27845a;}

.mv-divider {
    height:1px;
    background:#eeeef4;
    margin:20px 0;
}

.mv-resolution {
    background:#f0faf4;
    border:1px solid #d9f0e1;
    border-radius:10px;
    padding:15px;
    color:#397b55;
    font-size:12px;
    line-height:1.8;
    white-space:pre-wrap;
    overflow-wrap:anywhere;
}

.mv-empty {
    background:#f8f8fc;
    border:1px dashed #dedee9;
    border-radius:10px;
    padding:17px;
    color:#85899a;
    font-size:11px;
    line-height:1.7;
}

.mv-timeline {
    position:relative;
    padding-left:25px;
}

.mv-timeline::before {
    content:"";
    position:absolute;
    left:7px;
    top:14px;
    bottom:14px;
    width:2px;
    background:linear-gradient(to bottom,#d8d3f5,#ecebf3);
}

.mv-timeline-item {
    position:relative;
    padding:0 0 18px 12px;
}

.mv-timeline-item:last-child {padding-bottom:0;}

.mv-timeline-dot {
    position:absolute;
    left:-24px;
    top:18px;
    width:10px;
    height:10px;
    border-radius:50%;
    background:#6554d8;
    border:3px solid #f0eeff;
    box-shadow:0 0 0 1px #dcd7fa;
    box-sizing:content-box;
    z-index:1;
}

.mv-activity-card {
    background:#fff;
    border:1px solid #e9e8f1;
    border-radius:12px;
    padding:15px;
    box-shadow:0 2px 7px rgba(31,29,68,.035);
    transition:border-color .18s,box-shadow .18s;
}

.mv-activity-card:hover {
    border-color:#d8d3f5;
    box-shadow:0 5px 14px rgba(44,38,100,.065);
}

.mv-activity-head {
    display:flex;
    justify-content:space-between;
    align-items:flex-start;
    gap:10px;
    margin-bottom:8px;
}

.mv-timeline-title {
    color:#292b40;
    font-size:12px;
    line-height:1.5;
    font-weight:800;
    margin:0;
    overflow-wrap:anywhere;
}

.mv-activity-type {
    flex:0 0 auto;
    color:#6253c7;
    background:#f1efff;
    border:1px solid #e7e3ff;
    border-radius:20px;
    padding:5px 9px;
    font-size:9px;
    line-height:1.2;
    font-weight:800;
    text-transform:uppercase;
    letter-spacing:.35px;
}

.mv-timeline-meta {
    display:flex;
    flex-wrap:wrap;
    align-items:center;
    gap:5px 8px;
    color:#85899a;
    font-size:10px;
    line-height:1.6;
    padding-bottom:10px;
    border-bottom:1px solid #f0eff5;
}

.mv-meta-person {color:#55596d;font-weight:700;}
.mv-meta-separator {color:#c2c3ce;}

.mv-timeline-note {
    color:#686d80;
    font-size:11px;
    line-height:1.7;
    white-space:pre-wrap;
    overflow-wrap:anywhere;
    margin-top:10px;
}

.mv-history-message {
    color:#6c7082;
    font-size:11px;
    line-height:1.7;
    margin-top:10px;
}

.mv-history-changes {
    display:flex;
    flex-direction:column;
    gap:9px;
    margin-top:11px;
}

.mv-history-change {
    background:#fafafe;
    border:1px solid #eeedf5;
    border-radius:9px;
    padding:11px;
}

.mv-history-change-label {
    color:#4b4e63;
    font-size:10px;
    font-weight:800;
    margin-bottom:9px;
}

.mv-history-change-values {
    display:grid;
    grid-template-columns:minmax(0,1fr) 22px minmax(0,1fr);
    gap:7px;
    align-items:center;
}

.mv-history-value {
    min-width:0;
    color:#62677a;
    font-size:10px;
    line-height:1.6;
    overflow-wrap:anywhere;
    white-space:pre-wrap;
}

.mv-history-value strong {
    display:block;
    color:#9a9dad;
    font-size:8px;
    font-weight:800;
    text-transform:uppercase;
    letter-spacing:.55px;
    margin-bottom:4px;
}

.mv-history-value-new {color:#287650;}
.mv-history-value-new strong {color:#45956b;}

.mv-history-arrow {
    display:flex;
    align-items:center;
    justify-content:center;
    width:22px;
    height:22px;
    border-radius:50%;
    background:#efedff;
    color:#6554d8;
    font-size:12px;
    font-weight:800;
}

.mv-history-empty {color:#9699a8;font-size:10px;margin-top:9px;}

.mv-success,
.mv-error {
    padding:13px 16px;
    border-radius:10px;
    margin-bottom:18px;
    font-size:12px;
}

.mv-success {background:#edfaf2;border:1px solid #ccebd8;color:#247447;}
.mv-error {background:#fff2f1;border:1px solid #ffd6d2;color:#b43b35;}

.mv-form-group {margin-bottom:17px;}
.mv-form-group:last-child {margin-bottom:0;}

.mv-form-label {
    display:block;
    color:#55596d;
    font-size:11px;
    font-weight:800;
    margin-bottom:8px;
}

.mv-form-label .required {color:#d34b4b;}

.mv-form-control {
    display:block;
    width:100%;
    min-height:42px;
    padding:11px 12px;
    border:1px solid #e3e3ed;
    border-radius:9px;
    background:#fff;
    color:#303349;
    font-size:12px;
    font-family:inherit;
    outline:none;
    transition:border-color .2s,box-shadow .2s;
}

.mv-form-control:focus {
    border-color:#7162d8;
    box-shadow:0 0 0 3px rgba(113,98,216,.1);
}

.mv-form-control:disabled {background:#f5f5f8;cursor:not-allowed;}
.mv-form-control::placeholder {color:#a5a7b4;}

textarea.mv-form-control {
    resize:vertical;
    min-height:88px;
    line-height:1.7;
}

.mv-form-hint {
    color:#9295a5;
    font-size:10px;
    margin-top:6px;
    line-height:1.6;
}

.mv-form-submit {
    width:100%;
    min-height:43px;
    background:var(--mv-primary);
    border:1px solid var(--mv-primary);
    color:#fff;
    padding:12px 16px;
    border-radius:9px;
    font-size:12px;
    font-weight:800;
    cursor:pointer;
    transition:.2s;
}

.mv-form-submit:hover {
    background:var(--mv-primary-dark);
    border-color:var(--mv-primary-dark);
    transform:translateY(-1px);
}

.mv-form-submit:disabled {opacity:.65;cursor:not-allowed;transform:none;}

.mv-form-warning {
    background:#fff8e9;
    border:1px solid #f5e4bd;
    color:#936b20;
    padding:11px 13px;
    border-radius:9px;
    font-size:10px;
    line-height:1.7;
    margin-bottom:16px;
}

.mv-form-locked {
    background:#f8f8fc;
    border:1px solid #eeeef5;
    color:#85899a;
    padding:15px;
    border-radius:9px;
    font-size:11px;
    line-height:1.8;
}

.mv-count {
    color:#8c8fa0;
    font-size:10px;
    font-weight:700;
    background:#f5f4fa;
    padding:5px 9px;
    border-radius:20px;
}

/* =========================================
   CUSTOM RESPONSIVE STATUS DROPDOWN
========================================= */

.mv-status-dropdown {
    position:relative;
    width:100%;
}

.mv-status-trigger {
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:12px;
    width:100%;
    min-height:48px;
    padding:12px 14px;
    border:1px solid #e3e3ed;
    border-radius:10px;
    background:#fff;
    color:#303349;
    font-family:inherit;
    font-size:13px;
    font-weight:650;
    text-align:left;
    cursor:pointer;
    outline:none;
    transition:border-color .2s,box-shadow .2s,background .2s;
    -webkit-tap-highlight-color:transparent;
}

.mv-status-trigger:hover {
    border-color:#c9c3ee;
    background:#fdfcff;
}

.mv-status-trigger:focus-visible,
.mv-status-trigger.is-open {
    border-color:#7162d8;
    box-shadow:0 0 0 3px rgba(113,98,216,.11);
}

.mv-status-trigger[aria-invalid="true"] {
    border-color:#d94d61;
    box-shadow:0 0 0 3px rgba(217,77,97,.09);
}

.mv-status-trigger-text {
    min-width:0;
    overflow:hidden;
    text-overflow:ellipsis;
    white-space:nowrap;
}

.mv-status-trigger-icon {
    display:flex;
    align-items:center;
    justify-content:center;
    flex:0 0 22px;
    width:22px;
    height:22px;
    border-radius:7px;
    background:#f1efff;
    color:#6554d8;
    font-size:12px;
    transition:transform .2s;
}

.mv-status-trigger.is-open .mv-status-trigger-icon {
    transform:rotate(180deg);
}

.mv-status-menu {
    position:fixed;
    z-index:99999;
    display:none;
    overflow-y:auto;
    overscroll-behavior:contain;
    padding:6px;
    background:#fff;
    border:1px solid #e8e6f1;
    border-radius:12px;
    box-shadow:0 14px 40px rgba(32,28,75,.17);
    max-height:260px;
    scrollbar-width:thin;
    scrollbar-color:#d7d2ed transparent;
    animation:mvDropdownIn .15s ease;
}

.mv-status-menu.is-visible {
    display:block;
}

@keyframes mvDropdownIn {
    from {
        opacity:0;
        transform:translateY(-4px);
    }
    to {
        opacity:1;
        transform:translateY(0);
    }
}

.mv-status-option {
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:12px;
    width:100%;
    min-height:43px;
    padding:11px 12px;
    border:0;
    border-radius:8px;
    background:transparent;
    color:#45475d;
    font-family:inherit;
    font-size:12px;
    font-weight:650;
    text-align:left;
    cursor:pointer;
    transition:background .15s,color .15s;
}

.mv-status-option:hover,
.mv-status-option:focus-visible {
    outline:none;
    background:#f5f3ff;
    color:#5d4dc7;
}

.mv-status-option.is-selected {
    background:#f0edff;
    color:#5c4bc5;
    font-weight:800;
}

.mv-status-option-check {
    color:#6554d8;
    font-size:14px;
    font-weight:900;
    opacity:0;
}

.mv-status-option.is-selected .mv-status-option-check {
    opacity:1;
}

/* Keep native select as the real form value source. */

.mv-native-select {
    position:absolute!important;
    width:1px!important;
    height:1px!important;
    padding:0!important;
    margin:-1px!important;
    overflow:hidden!important;
    clip:rect(0,0,0,0)!important;
    white-space:nowrap!important;
    border:0!important;
    opacity:0!important;
    pointer-events:none!important;
}

.mv-status-error {
    display:none;
    color:#c63838;
    font-size:10px;
    margin-top:7px;
    line-height:1.5;
}

.mv-status-error.is-visible {
    display:block;
}

@media(max-width:1050px) {
    .mv-grid {
        grid-template-columns:1fr;
    }
}

@media(max-width:600px) {
    .maintenance-view {padding:14px;}
    .mv-topbar {align-items:flex-start;}
    .mv-heading h1 {font-size:22px;}
    .mv-actions {width:100%;}
    .mv-actions .mv-btn {flex:1;}
    .mv-hero {padding:21px;}
    .mv-hero h2 {font-size:19px;}
    .mv-card {padding:17px;}
    .mv-info-grid {grid-template-columns:1fr;gap:17px;}
    .mv-cost-grid {grid-template-columns:1fr;}
    .mv-activity-head {flex-direction:column;align-items:flex-start;}

    .mv-status-trigger {
        min-height:50px;
        padding:13px 14px;
        font-size:13px;
    }

    .mv-status-menu {
        max-height:min(260px,45vh);
        border-radius:12px;
        padding:7px;
    }

    .mv-status-option {
        min-height:48px;
        padding:13px;
        font-size:13px;
    }
}

@media(max-width:420px) {
    .mv-history-change-values {
        grid-template-columns:minmax(0,1fr) 20px minmax(0,1fr);
        gap:5px;
    }

    .mv-history-arrow {width:20px;height:20px;}
    .mv-timeline {padding-left:19px;}
    .mv-timeline-dot {left:-18px;}
    .mv-hero-badges {gap:6px;}
}
</style>

<div class="maintenance-view">

    <!-- TOP BAR -->

    <div class="mv-topbar">

        <div class="mv-heading">
            <h1>Maintenance Details</h1>
            <p>Review request information, assignments, schedules and activity history.</p>
        </div>

        <div class="mv-actions">

            <a href="index.php" class="mv-btn mv-btn-back">
                &larr; Back to Dashboard
            </a>

            <?php if ($isManager): ?>
                <a
                    href="edit.php?id=<?= (int)$request['id'] ?>"
                    class="mv-btn mv-btn-edit"
                >
                    Edit Request
                </a>
            <?php endif; ?>

        </div>

    </div>

    <!-- FLASH MESSAGES -->

    <?php if ($statusSuccess): ?>
        <div class="mv-success" role="status">
            <strong>Success:</strong>
            Maintenance request updated successfully.
        </div>
    <?php endif; ?>

    <?php if ($statusErrorMessage !== ''): ?>
        <div class="mv-error" role="alert">
            <strong>Update failed:</strong>
            <?= maintenanceViewEscape($statusErrorMessage) ?>
        </div>
    <?php endif; ?>

    <!-- REQUEST HERO -->

    <div class="mv-hero">

        <div class="mv-hero-content">

            <div class="mv-hero-label">Maintenance Request</div>

            <h2>
                <?= maintenanceViewEscape($request['title']) ?>
            </h2>

            <div class="mv-hero-code">
                Request ID:
                <?= maintenanceViewEscape($request['request_code']) ?>
                &nbsp;&middot;&nbsp;
                <?= maintenanceViewEscape($roomLabel) ?>
            </div>

        </div>

        <div class="mv-hero-badges">

            <span class="mv-badge <?= maintenanceViewEscape($statusClass) ?>">
                <?= maintenanceViewEscape(maintenanceViewStatusLabel($status)) ?>
            </span>

            <span class="mv-badge <?= maintenanceViewEscape($priorityClass) ?>">
                <?= maintenanceViewEscape(maintenanceViewPriorityLabel($priority)) ?>
                Priority
            </span>

            <?php if ($isOverdue): ?>
                <span class="mv-badge mv-overdue">Overdue</span>
            <?php endif; ?>

        </div>

    </div>

    <?php if ($isOverdue): ?>
        <div class="mv-form-warning">
            <strong>Overdue:</strong>
            This maintenance request has passed its due date and is not yet completed or cancelled.
        </div>
    <?php endif; ?>

    <div class="mv-grid">

        <!-- LEFT COLUMN -->

        <div class="mv-main">

            <!-- REQUEST INFORMATION -->

            <section class="mv-card">

                <div class="mv-card-header">
                    <div>
                        <h3 class="mv-card-title">Request Information</h3>
                        <div class="mv-card-subtitle">
                            Core details about this maintenance request
                        </div>
                    </div>
                </div>

                <div class="mv-info-grid">

                    <div class="mv-info-item">
                        <div class="mv-info-label">Request Title</div>
                        <div class="mv-info-value">
                            <?= maintenanceViewEscape($request['title']) ?>
                        </div>
                    </div>

                    <div class="mv-info-item">
                        <div class="mv-info-label">Category</div>
                        <div class="mv-info-value">
                            <?= maintenanceViewEscape($categoryLabel) ?>
                        </div>
                    </div>

                    <div class="mv-info-item">
                        <div class="mv-info-label">Location</div>
                        <div class="mv-info-value">
                            <?= maintenanceViewEscape($roomLabel) ?>
                        </div>
                    </div>

                    <div class="mv-info-item">
                        <div class="mv-info-label">Request Scope</div>
                        <div class="mv-info-value">
                            <?= $isPropertyWide ? 'Property-wide' : 'Room-specific' ?>
                        </div>
                    </div>

                    <div class="mv-info-item">
                        <div class="mv-info-label">Current Status</div>
                        <div class="mv-info-value">
                            <span class="mv-status <?= maintenanceViewEscape($statusClass) ?>">
                                <?= maintenanceViewEscape(maintenanceViewStatusLabel($status)) ?>
                            </span>
                        </div>
                    </div>

                    <div class="mv-info-item">
                        <div class="mv-info-label">Priority</div>
                        <div class="mv-info-value">
                            <span class="mv-badge <?= maintenanceViewEscape($priorityClass) ?>">
                                <?= maintenanceViewEscape(maintenanceViewPriorityLabel($priority)) ?>
                            </span>
                        </div>
                    </div>

                    <div class="mv-info-item">
                        <div class="mv-info-label">Reported On</div>
                        <div class="mv-info-value">
                            <?= maintenanceViewEscape(maintenanceViewDate($request['reported_at'] ?? null)) ?>
                        </div>
                    </div>

                    <div class="mv-info-item">
                        <div class="mv-info-label">Reported By</div>
                        <div class="mv-info-value">
                            <?= maintenanceViewEscape($request['reporter_name'] ?? 'Unavailable') ?>
                        </div>
                    </div>

                    <div class="mv-info-item">
                        <div class="mv-info-label">Created At</div>
                        <div class="mv-info-value">
                            <?= maintenanceViewEscape(maintenanceViewDate($request['created_at'] ?? null)) ?>
                        </div>
                    </div>

                </div>

                <?php if (!empty($request['description'])): ?>

                    <div class="mv-divider"></div>

                    <div class="mv-info-label">Issue Description</div>

                    <div class="mv-description">
                        <?= maintenanceViewEscape($request['description']) ?>
                    </div>

                <?php endif; ?>

            </section>

            <!-- SCHEDULE -->

            <section class="mv-card">

                <div class="mv-card-header">
                    <div>
                        <h3 class="mv-card-title">Schedule & Deadline</h3>
                        <div class="mv-card-subtitle">
                            Planned maintenance timeline and due date
                        </div>
                    </div>
                </div>

                <div class="mv-info-grid">

                    <div class="mv-info-item">
                        <div class="mv-info-label">Scheduled Start</div>
                        <div class="mv-info-value">
                            <?= maintenanceViewEscape(maintenanceViewDate($request['scheduled_start'] ?? null)) ?>
                        </div>
                    </div>

                    <div class="mv-info-item">
                        <div class="mv-info-label">Scheduled End</div>
                        <div class="mv-info-value">
                            <?= maintenanceViewEscape(maintenanceViewDate($request['scheduled_end'] ?? null)) ?>
                        </div>
                    </div>

                    <div class="mv-info-item">
                        <div class="mv-info-label">Due Date</div>
                        <div class="mv-info-value">

                            <?= maintenanceViewEscape(maintenanceViewDate($request['due_at'] ?? null)) ?>

                            <?php if ($isOverdue): ?>
                                <span class="mv-status status-cancelled">Overdue</span>
                            <?php endif; ?>

                        </div>
                    </div>

                    <div class="mv-info-item">
                        <div class="mv-info-label">Completed At</div>
                        <div class="mv-info-value">
                            <?= maintenanceViewEscape(maintenanceViewDate($request['completed_at'] ?? null)) ?>
                        </div>
                    </div>

                </div>

            </section>

            <!-- FINANCIAL INFORMATION -->

            <?php if ($canViewFinancials): ?>

                <section class="mv-card">

                    <div class="mv-card-header">
                        <div>
                            <h3 class="mv-card-title">Maintenance Cost</h3>
                            <div class="mv-card-subtitle">
                                Estimated and actual repair expenses
                            </div>
                        </div>
                    </div>

                    <div class="mv-cost-grid">

                        <div class="mv-cost-box">
                            <div class="mv-cost-label">Estimated Cost</div>
                            <div class="mv-cost-value">
                                <?= maintenanceViewMoney($estimatedCost) ?>
                            </div>
                        </div>

                        <div class="mv-cost-box">
                            <div class="mv-cost-label">Actual Cost</div>
                            <div class="mv-cost-value actual">
                                <?= maintenanceViewMoney($actualCost) ?>
                            </div>
                        </div>

                    </div>

                    <?php if ($actualCost > 0 && $estimatedCost > 0): ?>

                        <div class="mv-divider"></div>

                        <div class="mv-info-grid">

                            <div class="mv-info-item">
                                <div class="mv-info-label">Cost Difference</div>
                                <div class="mv-info-value">
                                    <?= maintenanceViewMoney($actualCost - $estimatedCost) ?>
                                </div>
                            </div>

                            <div class="mv-info-item">
                                <div class="mv-info-label">Budget Position</div>
                                <div class="mv-info-value">

                                    <?php if ($actualCost > $estimatedCost): ?>
                                        Over estimated budget
                                    <?php elseif ($actualCost < $estimatedCost): ?>
                                        Under estimated budget
                                    <?php else: ?>
                                        Within estimated budget
                                    <?php endif; ?>

                                </div>
                            </div>

                        </div>

                    <?php endif; ?>

                </section>

            <?php endif; ?>

            <!-- RESOLUTION -->

            <?php if (!empty($request['resolution_notes']) || $status === 'completed'): ?>

                <section class="mv-card">

                    <div class="mv-card-header">
                        <div>
                            <h3 class="mv-card-title">Resolution & Completion</h3>
                            <div class="mv-card-subtitle">
                                Final repair notes and outcome
                            </div>
                        </div>
                    </div>

                    <?php if (!empty($request['resolution_notes'])): ?>

                        <div class="mv-resolution">
                            <?= maintenanceViewEscape($request['resolution_notes']) ?>
                        </div>

                    <?php else: ?>

                        <div class="mv-empty">
                            No resolution notes have been added.
                        </div>

                    <?php endif; ?>

                </section>

            <?php endif; ?>

        </div>

        <!-- RIGHT COLUMN -->

        <div class="mv-side">

            <!-- STATUS UPDATE -->

            <section class="mv-card">

                <div class="mv-card-header">
                    <div>
                        <h3 class="mv-card-title">Update Maintenance Status</h3>
                        <div class="mv-card-subtitle">
                            Record progress and repair completion
                        </div>
                    </div>
                </div>

                <?php if (!$canUpdateStatus): ?>

                    <div class="mv-form-locked">
                        You do not have permission to update this request,
                        or this request is not assigned to your account.
                        You can view its details but cannot update its status.
                    </div>

                <?php elseif (!$canSubmitStatus): ?>

                    <div class="mv-form-locked">
                        This request is
                        <?= maintenanceViewEscape(maintenanceViewStatusLabel($status)) ?>.

                        Housekeeping cannot make further updates to a closed
                        request. Please contact your Manager if any correction
                        is required.
                    </div>

                <?php else: ?>

                    <?php if ($isManager && $isCompleted): ?>

                        <div class="mv-form-warning">
                            This request is currently
                            <?= maintenanceViewEscape(maintenanceViewStatusLabel($status)) ?>.
                            Changing its status will update its completion state.
                        </div>

                    <?php endif; ?>

                    <?php if ($isHousekeeping): ?>

                        <div class="mv-form-warning">
                            You can update your assigned request to
                            In Progress, On Hold or Completed.
                        </div>

                    <?php endif; ?>

                    <form
                        method="POST"
                        action="update_status.php"
                        id="maintenanceStatusForm"
                        data-current-status="<?= maintenanceViewEscape($status) ?>"
                    >

                        <input
                            type="hidden"
                            name="id"
                            value="<?= (int)$request['id'] ?>"
                        >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= maintenanceViewEscape($csrfToken) ?>"
                        >

                        <div class="mv-form-group">

                            <label class="mv-form-label" for="maintenance_status_trigger">
                                New Status
                                <span class="required">*</span>
                            </label>

                            <!-- REAL SELECT: PRESERVED FOR PHP FORM SUBMISSION -->

                            <select
                                name="status"
                                id="maintenance_status"
                                class="mv-native-select"
                                tabindex="-1"
                                aria-hidden="true"
                            >

                                <?php if (
                                    !$isManager &&
                                    !isset($housekeepingStatusOptions[$status])
                                ): ?>

                                    <option value="" selected disabled>
                                        Select new status
                                    </option>

                                <?php endif; ?>

                                <?php foreach ($statusOptions as $value => $label): ?>

                                    <option
                                        value="<?= maintenanceViewEscape($value) ?>"
                                        <?= $status === $value ? 'selected' : '' ?>
                                    >
                                        <?= maintenanceViewEscape($label) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                            <!-- CUSTOM DROPDOWN TRIGGER -->

                            <div class="mv-status-dropdown" id="maintenanceStatusDropdown">

                                <button
                                    type="button"
                                    class="mv-status-trigger"
                                    id="maintenance_status_trigger"
                                    aria-haspopup="listbox"
                                    aria-expanded="false"
                                    aria-controls="maintenanceStatusMenu"
                                >

                                    <span
                                        class="mv-status-trigger-text"
                                        id="maintenanceStatusSelectedText"
                                    >
                                        <?php
                                        $selectedStatusLabel =
                                            $statusOptions[$status] ?? 'Select new status';
                                        ?>

                                        <?= maintenanceViewEscape($selectedStatusLabel) ?>
                                    </span>

                                    <span class="mv-status-trigger-icon" aria-hidden="true">
                                        &#9662;
                                    </span>

                                </button>

                                <div
                                    class="mv-status-menu"
                                    id="maintenanceStatusMenu"
                                    role="listbox"
                                    aria-label="Select maintenance status"
                                >

                                    <?php foreach ($statusOptions as $value => $label): ?>

                                        <button
                                            type="button"
                                            class="mv-status-option <?= $status === $value ? 'is-selected' : '' ?>"
                                            role="option"
                                            aria-selected="<?= $status === $value ? 'true' : 'false' ?>"
                                            data-value="<?= maintenanceViewEscape($value) ?>"
                                        >

                                            <span>
                                                <?= maintenanceViewEscape($label) ?>
                                            </span>

                                            <span
                                                class="mv-status-option-check"
                                                aria-hidden="true"
                                            >
                                                &#10003;
                                            </span>

                                        </button>

                                    <?php endforeach; ?>

                                </div>

                            </div>

                            <div
                                class="mv-status-error"
                                id="maintenanceStatusError"
                                role="alert"
                            >
                                Please select a maintenance status.
                            </div>

                        </div>

                        <!-- ACTUAL COST: MANAGER ONLY -->

                        <?php if ($canEditActualCost): ?>

                            <div class="mv-form-group">

                                <label class="mv-form-label" for="actual_cost">
                                    Actual Repair Cost (₹)
                                </label>

                                <input
                                    type="number"
                                    name="actual_cost"
                                    id="actual_cost"
                                    class="mv-form-control"
                                    min="0"
                                    max="99999999.99"
                                    step="0.01"
                                    value="<?= maintenanceViewEscape(number_format($actualCost, 2, '.', '')) ?>"
                                    placeholder="Enter actual repair cost"
                                >

                                <div class="mv-form-hint">
                                    Optional. Enter the final expense incurred
                                    for this maintenance work. Leave unchanged
                                    if you do not want to update the cost.
                                </div>

                            </div>

                        <?php endif; ?>

                        <!-- RESOLUTION NOTES -->

                        <div class="mv-form-group">

                            <label class="mv-form-label" for="resolution_notes">
                                Resolution / Repair Notes

                                <span
                                    class="required"
                                    id="resolutionRequiredMark"
                                    style="display:none;"
                                >
                                    *
                                </span>
                            </label>

                            <textarea
                                name="resolution_notes"
                                id="resolution_notes"
                                class="mv-form-control"
                                rows="4"
                                maxlength="10000"
                                placeholder="Describe the repair work performed and final outcome..."
                            ><?= maintenanceViewEscape($request['resolution_notes'] ?? '') ?></textarea>

                            <div class="mv-form-hint" id="resolutionHint">
                                Required when marking the request as Completed.
                            </div>

                        </div>

                        <!-- STATUS UPDATE NOTES -->

                        <div class="mv-form-group">

                            <label class="mv-form-label" for="status_notes">
                                Status Update Notes

                                <span
                                    class="required"
                                    id="statusNotesRequiredMark"
                                    style="display:none;"
                                >
                                    *
                                </span>
                            </label>

                            <textarea
                                name="status_notes"
                                id="status_notes"
                                class="mv-form-control"
                                rows="3"
                                maxlength="10000"
                                placeholder="Add progress notes or reason for holding/cancelling..."
                            ></textarea>

                            <div class="mv-form-hint" id="statusNotesHint">
                                Required when changing the status to On Hold or Cancelled.
                            </div>

                        </div>

                        <button
                            type="submit"
                            class="mv-form-submit"
                            id="maintenanceSubmitButton"
                        >
                            Save Status Update
                        </button>

                    </form>

                <?php endif; ?>

            </section>

            <!-- STAFF ASSIGNMENT -->

            <section class="mv-card">

                <div class="mv-card-header">
                    <div>
                        <h3 class="mv-card-title">Staff Assignment</h3>
                        <div class="mv-card-subtitle">
                            Person responsible for this request
                        </div>
                    </div>
                </div>

                <?php if (!empty($request['assigned_to'])): ?>

                    <div class="mv-staff">

                        <div class="mv-avatar">
                            <?= maintenanceViewEscape(
                                maintenanceViewInitial($request['assignee_name'] ?? 'S')
                            ) ?>
                        </div>

                        <div class="mv-staff-details">

                            <div class="mv-staff-name">
                                <?= maintenanceViewEscape($request['assignee_name'] ?? 'Staff member') ?>
                            </div>

                            <div class="mv-staff-role">
                                <?= maintenanceViewEscape(
                                    maintenanceViewRoleLabel($request['assignee_role'] ?? 'staff')
                                ) ?>
                            </div>

                            <?php if (!empty($request['assignee_email'])): ?>

                                <div class="mv-staff-email">
                                    <?= maintenanceViewEscape($request['assignee_email']) ?>
                                </div>

                            <?php endif; ?>

                        </div>

                    </div>

                <?php else: ?>

                    <div class="mv-empty">
                        No staff member has been assigned yet.
                    </div>

                <?php endif; ?>

                <?php if ($isManager): ?>

                    <div class="mv-divider"></div>

                    <a
                        href="edit.php?id=<?= (int)$request['id'] ?>"
                        class="mv-btn mv-btn-edit"
                        style="width:100%;"
                    >
                        Manage Assignment
                    </a>

                <?php endif; ?>

            </section>

            <!-- REPORTED BY -->

            <section class="mv-card">

                <div class="mv-card-header">
                    <div>
                        <h3 class="mv-card-title">Reported By</h3>
                        <div class="mv-card-subtitle">
                            Staff member who created this request
                        </div>
                    </div>
                </div>

                <div class="mv-staff">

                    <div class="mv-avatar">
                        <?= maintenanceViewEscape(
                            maintenanceViewInitial($request['reporter_name'] ?? 'U')
                        ) ?>
                    </div>

                    <div class="mv-staff-details">

                        <div class="mv-staff-name">
                            <?= maintenanceViewEscape($request['reporter_name'] ?? 'Unavailable') ?>
                        </div>

                        <div class="mv-staff-role">
                            <?= maintenanceViewEscape(
                                maintenanceViewRoleLabel($request['reporter_role'] ?? 'staff')
                            ) ?>
                        </div>

                        <?php if (!empty($request['reporter_email'])): ?>

                            <div class="mv-staff-email">
                                <?= maintenanceViewEscape($request['reporter_email']) ?>
                            </div>

                        <?php endif; ?>

                    </div>

                </div>

            </section>

            <!-- ACTIVITY TIMELINE -->

            <section class="mv-card">

                <div class="mv-card-header">

                    <div>
                        <h3 class="mv-card-title">Activity Timeline</h3>
                        <div class="mv-card-subtitle">
                            Complete history of this maintenance request
                        </div>
                    </div>

                    <span class="mv-count">
                        <?= count($history) ?> activities
                    </span>

                </div>

                <?php if (!empty($history)): ?>

                    <div class="mv-timeline">

                        <?php foreach ($history as $activity): ?>

                            <?php
                            $decodedHistory = maintenanceViewDecodeHistory(
                                $activity['notes'] ?? ''
                            );

                            $hasStructuredHistory = (
                                $decodedHistory !== null
                            );

                            $historyChanges = $hasStructuredHistory
                                ? $decodedHistory['changes']
                                : [];

                            $historyMessage = $hasStructuredHistory
                                ? (string)($decodedHistory['message'] ?? '')
                                : '';

                            $activityAction = trim(
                                (string)($activity['action'] ?? '')
                            );

                            if ($activityAction === '') {
                                $activityAction = 'Maintenance activity';
                            }

                            $activityType = trim(
                                (string)($activity['action_type'] ?? '')
                            );

                            if ($activityType === '') {
                                $activityType = 'activity';
                            }
                            ?>

                            <div class="mv-timeline-item">

                                <div class="mv-timeline-dot"></div>

                                <div class="mv-activity-card">

                                    <div class="mv-activity-head">

                                        <div class="mv-timeline-title">
                                            <?= maintenanceViewEscape($activityAction) ?>
                                        </div>

                                        <span class="mv-activity-type">
                                            <?= maintenanceViewEscape(
                                                ucwords(str_replace('_', ' ', $activityType))
                                            ) ?>
                                        </span>

                                    </div>

                                    <div class="mv-timeline-meta">

                                        <span class="mv-meta-person">
                                            <?= maintenanceViewEscape(
                                                $activity['performed_by_name'] ?? 'System / Unknown'
                                            ) ?>
                                        </span>

                                        <?php if (!empty($activity['performed_by_role'])): ?>

                                            <span>
                                                (
                                                <?= maintenanceViewEscape(
                                                    maintenanceViewRoleLabel($activity['performed_by_role'])
                                                ) ?>
                                                )
                                            </span>

                                        <?php endif; ?>

                                        <span class="mv-meta-separator">&bull;</span>

                                        <span>
                                            <?= maintenanceViewEscape(
                                                maintenanceViewDate($activity['created_at'] ?? null)
                                            ) ?>
                                        </span>

                                    </div>

                                    <?php if ($hasStructuredHistory): ?>

                                        <?php if ($historyMessage !== ''): ?>

                                            <div class="mv-history-message">
                                                <?= maintenanceViewEscape($historyMessage) ?>
                                            </div>

                                        <?php endif; ?>

                                        <?php if (!empty($historyChanges)): ?>

                                            <div class="mv-history-changes">

                                                <?php foreach ($historyChanges as $change): ?>

                                                    <?php
                                                    if (!is_array($change)) {
                                                        continue;
                                                    }

                                                    $changeLabel = (string)(
                                                        $change['label'] ?? 'Updated field'
                                                    );

                                                    $oldValue = maintenanceViewHistoryValue(
                                                        $change['old'] ?? null
                                                    );

                                                    $newValue = maintenanceViewHistoryValue(
                                                        $change['new'] ?? null
                                                    );
                                                    ?>

                                                    <div class="mv-history-change">

                                                        <div class="mv-history-change-label">
                                                            <?= maintenanceViewEscape($changeLabel) ?>
                                                        </div>

                                                        <div class="mv-history-change-values">

                                                            <div class="mv-history-value">
                                                                <strong>Previous</strong>
                                                                <?= nl2br(maintenanceViewEscape($oldValue)) ?>
                                                            </div>

                                                            <div class="mv-history-arrow">&rarr;</div>

                                                            <div class="mv-history-value mv-history-value-new">
                                                                <strong>Updated</strong>
                                                                <?= nl2br(maintenanceViewEscape($newValue)) ?>
                                                            </div>

                                                        </div>

                                                    </div>

                                                <?php endforeach; ?>

                                            </div>

                                        <?php else: ?>

                                            <div class="mv-history-empty">
                                                No individual field changes were recorded.
                                            </div>

                                        <?php endif; ?>

                                    <?php else: ?>

                                        <?php if (
                                            !empty($activity['old_status']) ||
                                            !empty($activity['new_status'])
                                        ): ?>

                                            <div class="mv-timeline-note">

                                                <?php if (!empty($activity['old_status'])): ?>

                                                    <?= maintenanceViewEscape(
                                                        maintenanceViewStatusLabel($activity['old_status'])
                                                    ) ?>

                                                <?php else: ?>

                                                    New request

                                                <?php endif; ?>

                                                &rarr;

                                                <?= maintenanceViewEscape(
                                                    maintenanceViewStatusLabel($activity['new_status'] ?? 'open')
                                                ) ?>

                                            </div>

                                        <?php endif; ?>

                                        <?php if (!empty($activity['notes'])): ?>

                                            <div class="mv-timeline-note">
                                                <?= nl2br(
                                                    maintenanceViewEscape(
                                                        maintenanceViewResolveLegacyStaffIds(
                                                            (string)$activity['notes'],
                                                            $legacyStaffMap
                                                        )
                                                    )
                                                ) ?>
                                            </div>

                                        <?php endif; ?>

                                    <?php endif; ?>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>

                <?php else: ?>

                    <div class="mv-empty">
                        No activity has been recorded for this request yet.
                    </div>

                <?php endif; ?>

            </section>

        </div>

    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const statusSelect = document.getElementById(
        'maintenance_status'
    );

    const statusTrigger = document.getElementById(
        'maintenance_status_trigger'
    );

    const statusMenu = document.getElementById(
        'maintenanceStatusMenu'
    );

    const statusDropdown = document.getElementById(
        'maintenanceStatusDropdown'
    );

    const selectedStatusText = document.getElementById(
        'maintenanceStatusSelectedText'
    );

    const statusError = document.getElementById(
        'maintenanceStatusError'
    );

    const resolutionNotes = document.getElementById(
        'resolution_notes'
    );

    const statusNotes = document.getElementById(
        'status_notes'
    );

    const resolutionRequiredMark = document.getElementById(
        'resolutionRequiredMark'
    );

    const statusNotesRequiredMark = document.getElementById(
        'statusNotesRequiredMark'
    );

    const resolutionHint = document.getElementById(
        'resolutionHint'
    );

    const statusNotesHint = document.getElementById(
        'statusNotesHint'
    );

    const statusForm = document.getElementById(
        'maintenanceStatusForm'
    );

    const submitButton = document.getElementById(
        'maintenanceSubmitButton'
    );

    if (!statusSelect || !statusForm) {
        return;
    }

    const currentStatus = (
        statusForm.dataset.currentStatus || ''
    ).trim();

    /* =====================================
       CUSTOM DROPDOWN
    ===================================== */

    const statusOptions = statusMenu
        ? Array.from(
            statusMenu.querySelectorAll('.mv-status-option')
        )
        : [];

    let activeOptionIndex = -1;

    function getSelectedOptionIndex() {
        return statusOptions.findIndex(function (option) {
            return option.dataset.value === statusSelect.value;
        });
    }

    function updateSelectedOption() {

        statusOptions.forEach(function (option) {

            const isSelected = (
                option.dataset.value === statusSelect.value
            );

            option.classList.toggle(
                'is-selected',
                isSelected
            );

            option.setAttribute(
                'aria-selected',
                isSelected ? 'true' : 'false'
            );

        });

        const selectedOption = statusOptions.find(function (option) {
            return option.dataset.value === statusSelect.value;
        });

        if (selectedOption && selectedStatusText) {
            selectedStatusText.textContent =
                selectedOption.textContent.trim();
        } else if (selectedStatusText) {
            selectedStatusText.textContent =
                'Select new status';
        }
    }

    function positionStatusMenu() {

        if (
            !statusTrigger ||
            !statusMenu ||
            !statusMenu.classList.contains('is-visible')
        ) {
            return;
        }

        const triggerRect = statusTrigger.getBoundingClientRect();

        const viewportWidth = window.innerWidth;
        const viewportHeight = window.innerHeight;

        const gap = 6;
        const sidePadding = 10;

        const availableBelow = (
            viewportHeight - triggerRect.bottom - gap - 10
        );

        const availableAbove = (
            triggerRect.top - gap - 10
        );

        const preferredHeight = Math.min(
            statusMenu.scrollHeight || 260,
            260
        );

        let menuHeight = preferredHeight;
        let placeAbove = false;

        if (
            availableBelow < Math.min(preferredHeight, 150) &&
            availableAbove > availableBelow
        ) {
            placeAbove = true;
            menuHeight = Math.min(
                preferredHeight,
                availableAbove
            );
        } else {
            menuHeight = Math.min(
                preferredHeight,
                availableBelow
            );
        }

        menuHeight = Math.max(0, menuHeight);

        let left = triggerRect.left;
        let width = triggerRect.width;

        width = Math.min(
            width,
            viewportWidth - (sidePadding * 2)
        );

        left = Math.max(
            sidePadding,
            Math.min(
                left,
                viewportWidth - width - sidePadding
            )
        );

        const top = placeAbove
            ? Math.max(
                sidePadding,
                triggerRect.top - gap - menuHeight
            )
            : triggerRect.bottom + gap;

        statusMenu.style.left = left + 'px';
        statusMenu.style.top = top + 'px';
        statusMenu.style.width = width + 'px';
        statusMenu.style.maxHeight = menuHeight + 'px';
    }

    function openStatusMenu() {

        if (
            !statusMenu ||
            !statusTrigger
        ) {
            return;
        }

        statusMenu.classList.add('is-visible');
        statusTrigger.classList.add('is-open');

        statusTrigger.setAttribute(
            'aria-expanded',
            'true'
        );

        activeOptionIndex = getSelectedOptionIndex();

        positionStatusMenu();

        if (activeOptionIndex >= 0) {
            statusOptions[activeOptionIndex].focus({
                preventScroll: true
            });
        } else if (statusOptions.length > 0) {
            activeOptionIndex = 0;

            statusOptions[0].focus({
                preventScroll: true
            });
        }
    }

    function closeStatusMenu(returnFocus) {

        if (
            !statusMenu ||
            !statusTrigger
        ) {
            return;
        }

        statusMenu.classList.remove('is-visible');
        statusTrigger.classList.remove('is-open');

        statusTrigger.setAttribute(
            'aria-expanded',
            'false'
        );

        if (returnFocus) {
            statusTrigger.focus({
                preventScroll: true
            });
        }
    }

    function selectStatus(value) {

        const matchingOption = statusOptions.find(function (option) {
            return option.dataset.value === value;
        });

        if (!matchingOption) {
            return;
        }

        statusSelect.value = value;

        statusSelect.dispatchEvent(
            new Event('change', {
                bubbles: true
            })
        );

        updateSelectedOption();

        if (statusTrigger) {
            statusTrigger.setAttribute(
                'aria-invalid',
                'false'
            );
        }

        if (statusError) {
            statusError.classList.remove('is-visible');
        }

        closeStatusMenu(true);
    }

    if (statusTrigger && statusMenu) {

        statusTrigger.addEventListener('click', function () {

            const isOpen = statusMenu.classList.contains(
                'is-visible'
            );

            if (isOpen) {
                closeStatusMenu(false);
            } else {
                openStatusMenu();
            }

        });

        statusOptions.forEach(function (option, index) {

            option.addEventListener('click', function () {
                selectStatus(option.dataset.value);
            });

            option.addEventListener('keydown', function (event) {

                if (event.key === 'ArrowDown') {

                    event.preventDefault();

                    activeOptionIndex = (
                        index + 1
                    ) % statusOptions.length;

                    statusOptions[activeOptionIndex].focus();
                }

                if (event.key === 'ArrowUp') {

                    event.preventDefault();

                    activeOptionIndex = (
                        index - 1 + statusOptions.length
                    ) % statusOptions.length;

                    statusOptions[activeOptionIndex].focus();
                }

                if (event.key === 'Home') {

                    event.preventDefault();

                    activeOptionIndex = 0;
                    statusOptions[0].focus();
                }

                if (event.key === 'End') {

                    event.preventDefault();

                    activeOptionIndex = statusOptions.length - 1;
                    statusOptions[activeOptionIndex].focus();
                }

                if (
                    event.key === 'Enter' ||
                    event.key === ' '
                ) {
                    event.preventDefault();
                    selectStatus(option.dataset.value);
                }

                if (event.key === 'Escape') {

                    event.preventDefault();
                    closeStatusMenu(true);
                }

            });

        });

        document.addEventListener('click', function (event) {

            if (
                !statusDropdown.contains(event.target) &&
                !statusMenu.contains(event.target)
            ) {
                closeStatusMenu(false);
            }

        });

        document.addEventListener('keydown', function (event) {

            if (
                event.key === 'Escape' &&
                statusMenu.classList.contains('is-visible')
            ) {
                closeStatusMenu(true);
            }

        });

        window.addEventListener(
            'resize',
            positionStatusMenu
        );

        window.addEventListener(
            'scroll',
            positionStatusMenu,
            true
        );

        statusSelect.addEventListener('change', function () {
            updateSelectedOption();
        });

        updateSelectedOption();
    }

    /* =====================================
       STATUS REQUIREMENTS
    ===================================== */

    function updateStatusRequirements() {

        const selectedStatus = statusSelect.value;

        const requiresResolution = (
            selectedStatus === 'completed'
        );

        const statusIsChanging = (
            selectedStatus !== currentStatus
        );

        const requiresStatusNotes = (
            statusIsChanging &&
            (
                selectedStatus === 'on_hold' ||
                selectedStatus === 'cancelled'
            )
        );

        if (resolutionNotes) {

            resolutionNotes.required = requiresResolution;

            if (resolutionRequiredMark) {
                resolutionRequiredMark.style.display =
                    requiresResolution ? 'inline' : 'none';
            }

            if (resolutionHint) {
                resolutionHint.textContent = requiresResolution
                    ? 'Resolution notes are required before completing this request.'
                    : 'Optional unless you are marking the request as Completed.';
            }
        }

        if (statusNotes) {

            statusNotes.required = requiresStatusNotes;

            if (statusNotesRequiredMark) {
                statusNotesRequiredMark.style.display =
                    requiresStatusNotes ? 'inline' : 'none';
            }

            if (statusNotesHint) {
                statusNotesHint.textContent = requiresStatusNotes
                    ? 'A reason is required when changing the status to this value.'
                    : 'Optional progress notes or update reason.';
            }
        }
    }

    statusSelect.addEventListener(
        'change',
        updateStatusRequirements
    );

    updateStatusRequirements();

    /* =====================================
       FORM VALIDATION
    ===================================== */

    statusForm.addEventListener('submit', function (event) {

        updateStatusRequirements();

        /*
         * The hidden native select is the real submitted
         * form field. Validate its value before submission.
         */

        if (!statusSelect.value) {

            event.preventDefault();

            if (statusTrigger) {
                statusTrigger.setAttribute(
                    'aria-invalid',
                    'true'
                );

                statusTrigger.focus();
            }

            if (statusError) {
                statusError.classList.add('is-visible');
            }

            return;
        }

        if (statusTrigger) {
            statusTrigger.setAttribute(
                'aria-invalid',
                'false'
            );
        }

        if (statusError) {
            statusError.classList.remove('is-visible');
        }

        if (!statusForm.checkValidity()) {

            event.preventDefault();
            statusForm.reportValidity();

            return;
        }

        closeStatusMenu(false);

        if (submitButton) {
            submitButton.disabled = true;
            submitButton.textContent = 'Saving Update...';
        }

    });

});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
