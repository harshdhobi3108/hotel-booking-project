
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
   CURRENT STAFF ROLE
========================================= */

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
        $roleResult = $roleStmt->get_result();
        $roleRow = $roleResult->fetch_assoc();

        $currentRole = strtolower(trim((string)($roleRow['role'] ?? '')));
    }

    $roleStmt->close();
}

$isHousekeeping = ($currentRole === 'housekeeping');

/* =========================================
   CSRF TOKEN
========================================= */

if (empty($_SESSION['maintenance_csrf_token'])) {
    $_SESSION['maintenance_csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['maintenance_csrf_token'];

/* =========================================
   HELPERS
========================================= */

function maintenanceViewEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function maintenanceViewDate($value, $format = 'd M Y, h:i A'): string
{
    if (empty($value) || $value === '0000-00-00 00:00:00') {
        return 'Not specified';
    }

    try {
        return (new DateTime($value))->format($format);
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

function maintenanceViewPriorityLabel($priority): string
{
    $labels = [
        'low'    => 'Low',
        'medium' => 'Medium',
        'high'   => 'High',
        'urgent' => 'Urgent'
    ];

    return $labels[$priority] ?? ucfirst((string)$priority);
}

/* =========================================
   REQUEST ID
========================================= */

$requestId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$requestId || $requestId < 1) {
    header('Location: index.php');
    exit;
}

/* =========================================
   FETCH MAINTENANCE REQUEST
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

$stmt = $conn->prepare($sql);

if (!$stmt) {
    error_log('Maintenance View Query Error: ' . $conn->error);
    die('Unable to load maintenance request.');
}

if ($isManager) {
    $stmt->bind_param('i', $requestId);
} else {
    $stmt->bind_param('ii', $requestId, $adminId);
}

if (!$stmt->execute()) {
    error_log('Maintenance View Execution Error: ' . $stmt->error);
    $stmt->close();
    die('Unable to load maintenance request.');
}

$result = $stmt->get_result();
$request = $result->fetch_assoc();
$stmt->close();

if (!$request) {
    header('Location: index.php?error=request_not_found');
    exit;
}

/* =========================================
   FETCH REQUEST HISTORY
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
    error_log('Maintenance History Query Error: ' . $conn->error);
    die('Unable to load maintenance history.');
}

$historyStmt->bind_param('i', $requestId);

if (!$historyStmt->execute()) {
    error_log('Maintenance History Execution Error: ' . $historyStmt->error);
    $historyStmt->close();
    die('Unable to load maintenance history.');
}

$historyResult = $historyStmt->get_result();
$history = [];

while ($row = $historyResult->fetch_assoc()) {
    $history[] = $row;
}

$historyStmt->close();

/* =========================================
   REQUEST INFORMATION
========================================= */

$status = $request['status'] ?? 'open';
$priority = $request['priority'] ?? 'medium';

$statusClass = 'status-' . $status;
$priorityClass = 'priority-' . $priority;

$isCompleted = in_array($status, ['completed', 'cancelled'], true);

$isOverdue = (
    !$isCompleted &&
    !empty($request['due_at']) &&
    strtotime($request['due_at']) < time()
);

$roomLabel = !empty($request['room_name'])
    ? $request['room_name']
    : (!empty($request['room_id'])
        ? 'Room #' . $request['room_id']
        : 'Property-wide');

$estimatedCost = (float)($request['estimated_cost'] ?? 0);
$actualCost = (float)($request['actual_cost'] ?? 0);

/* =========================================
   UPDATE PERMISSIONS
========================================= */

$canUpdateStatus = $isManager || (
    (int)($request['assigned_to'] ?? 0) === $adminId
);

/*
 * Housekeeping cannot update completed or cancelled
 * requests. Managers can still manage/reopen them.
 */

$canSubmitStatus = $canUpdateStatus && (
    $isManager || !$isCompleted
);

/*
 * Financial information is restricted to
 * Admin and Manager.
 */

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

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.maintenance-view {
    padding: 24px;
    color: #20243a;
    max-width: 1500px;
    margin: 0 auto;
}

.mv-topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    margin-bottom: 24px;
    flex-wrap: wrap;
}

.mv-heading h1 {
    font-size: 26px;
    font-weight: 750;
    margin: 0 0 6px;
    color: #20243a;
}

.mv-heading p {
    color: #85899a;
    margin: 0;
    font-size: 13px;
}

.mv-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.mv-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 10px 16px;
    border-radius: 9px;
    text-decoration: none;
    font-size: 13px;
    font-weight: 650;
    transition: .2s ease;
    border: 1px solid #e5e5ef;
    cursor: pointer;
}

.mv-btn:hover {
    transform: translateY(-1px);
}

.mv-btn-back {
    background: #fff;
    color: #4d5065;
}

.mv-btn-edit {
    background: #5b4bdb;
    border-color: #5b4bdb;
    color: #fff;
}

.mv-btn-edit:hover {
    background: #4939c6;
    color: #fff;
}

.mv-hero {
    background: linear-gradient(120deg, #252342, #40356e);
    border-radius: 17px;
    padding: 25px 28px;
    color: #fff;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    flex-wrap: wrap;
    margin-bottom: 22px;
    box-shadow: 0 10px 28px rgba(38, 34, 82, .12);
}

.mv-hero-label {
    color: #c9c5e8;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 1.1px;
    margin-bottom: 8px;
}

.mv-hero h2 {
    font-size: 22px;
    font-weight: 750;
    margin: 0 0 8px;
    color: #fff;
}

.mv-hero-code {
    color: #d6d2ef;
    font-size: 13px;
}

.mv-hero-badges {
    display: flex;
    gap: 9px;
    flex-wrap: wrap;
    align-items: center;
}

.mv-badge {
    display: inline-flex;
    align-items: center;
    padding: 7px 12px;
    border-radius: 30px;
    font-size: 11px;
    font-weight: 750;
    white-space: nowrap;
}

.mv-hero .mv-badge {
    background: rgba(255,255,255,.13);
    color: #fff;
    border: 1px solid rgba(255,255,255,.12);
}

.mv-hero .priority-urgent {
    background: #d94c5c;
}

.mv-overdue {
    background: #fff0f0;
    color: #c73535;
    border: 1px solid #ffd3d3;
}

.mv-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.7fr) minmax(280px, .9fr);
    gap: 20px;
    align-items: start;
}

.mv-main,
.mv-side {
    display: flex;
    flex-direction: column;
    gap: 20px;
    min-width: 0;
}

.mv-card {
    background: #fff;
    border: 1px solid #ececf3;
    border-radius: 14px;
    padding: 22px;
    box-shadow: 0 4px 15px rgba(25, 25, 60, .035);
}

.mv-card-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 20px;
}

.mv-card-title {
    font-size: 15px;
    font-weight: 750;
    color: #272940;
    margin: 0;
}

.mv-card-subtitle {
    font-size: 11px;
    color: #9295a5;
    margin-top: 4px;
}

.mv-info-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px 24px;
}

.mv-info-item {
    min-width: 0;
}

.mv-info-label {
    color: #9295a5;
    font-size: 11px;
    font-weight: 650;
    text-transform: uppercase;
    letter-spacing: .5px;
    margin-bottom: 7px;
}

.mv-info-value {
    color: #303349;
    font-size: 13px;
    font-weight: 650;
    overflow-wrap: anywhere;
}

.mv-info-value.muted {
    color: #9295a5;
    font-weight: 500;
}

.mv-description {
    color: #666b7e;
    font-size: 13px;
    line-height: 1.8;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
    background: #f8f8fc;
    padding: 15px;
    border-radius: 9px;
    margin-top: 18px;
}

.mv-status {
    display: inline-flex;
    padding: 6px 10px;
    border-radius: 7px;
    font-size: 11px;
    font-weight: 750;
}

.status-open {
    background: #edf2ff;
    color: #4666bd;
}

.status-assigned {
    background: #f0edff;
    color: #6850bf;
}

.status-in_progress {
    background: #e7f4ff;
    color: #1975b5;
}

.status-on_hold {
    background: #fff4df;
    color: #a46c0b;
}

.status-completed {
    background: #e5f7ed;
    color: #258452;
}

.status-cancelled {
    background: #f1f1f4;
    color: #777987;
}

.priority-low {
    background: #edf7f0;
    color: #42865c;
}

.priority-medium {
    background: #edf2ff;
    color: #4c65ae;
}

.priority-high {
    background: #fff0e4;
    color: #c26b22;
}

.priority-urgent {
    background: #ffe8e8;
    color: #c63838;
}

.mv-staff {
    display: flex;
    align-items: center;
    gap: 12px;
}

.mv-avatar {
    width: 42px;
    height: 42px;
    flex: 0 0 42px;
    border-radius: 12px;
    background: #eeecff;
    color: #6253ca;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 15px;
    font-weight: 800;
}

.mv-staff-name {
    color: #303349;
    font-size: 13px;
    font-weight: 750;
    margin-bottom: 4px;
}

.mv-staff-role {
    color: #9295a5;
    font-size: 11px;
    text-transform: capitalize;
}

.mv-staff-email {
    color: #777b8e;
    font-size: 11px;
    margin-top: 4px;
    overflow-wrap: anywhere;
}

.mv-cost-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
}

.mv-cost-box {
    background: #f8f8fc;
    border: 1px solid #eeeef5;
    border-radius: 11px;
    padding: 15px;
}

.mv-cost-label {
    font-size: 11px;
    color: #8c90a1;
    margin-bottom: 8px;
}

.mv-cost-value {
    font-size: 19px;
    font-weight: 800;
    color: #303349;
}

.mv-cost-value.actual {
    color: #27845a;
}

.mv-timeline {
    position: relative;
    padding-left: 24px;
}

.mv-timeline:before {
    content: "";
    position: absolute;
    left: 6px;
    top: 7px;
    bottom: 8px;
    width: 2px;
    background: #e9e7f3;
}

.mv-timeline-item {
    position: relative;
    padding: 0 0 23px 10px;
}

.mv-timeline-item:last-child {
    padding-bottom: 0;
}

.mv-timeline-dot {
    position: absolute;
    left: -23px;
    top: 3px;
    width: 12px;
    height: 12px;
    border-radius: 50%;
    background: #6554d8;
    border: 3px solid #eeecff;
    box-sizing: content-box;
}

.mv-timeline-title {
    color: #303349;
    font-size: 12px;
    font-weight: 750;
    margin-bottom: 5px;
}

.mv-timeline-meta {
    color: #999cac;
    font-size: 10px;
    margin-bottom: 7px;
}

.mv-timeline-note {
    color: #707487;
    font-size: 12px;
    line-height: 1.6;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

.mv-empty {
    text-align: center;
    padding: 24px 10px;
    color: #999cac;
    font-size: 12px;
    background: #fafafd;
    border-radius: 9px;
}

.mv-alert {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    background: #fff5f4;
    border: 1px solid #ffdfdc;
    color: #b9473f;
    padding: 13px 15px;
    border-radius: 10px;
    font-size: 12px;
    line-height: 1.6;
    margin-bottom: 18px;
}

.mv-success {
    background: #edfaf2;
    border: 1px solid #ccebd8;
    color: #247447;
    padding: 13px 16px;
    border-radius: 10px;
    margin-bottom: 18px;
    font-size: 13px;
}

.mv-error {
    background: #fff2f1;
    border: 1px solid #ffd6d2;
    color: #b43b35;
    padding: 13px 16px;
    border-radius: 10px;
    margin-bottom: 18px;
    font-size: 13px;
}

.mv-resolution {
    background: #f0faf4;
    border: 1px solid #d9f0e1;
    border-radius: 10px;
    padding: 15px;
    color: #397b55;
    font-size: 12px;
    line-height: 1.7;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

.mv-divider {
    height: 1px;
    background: #eeeef4;
    margin: 18px 0;
}

/* STATUS UPDATE FORM */

.mv-form-group {
    margin-bottom: 16px;
}

.mv-form-group:last-child {
    margin-bottom: 0;
}

.mv-form-label {
    display: block;
    color: #55596d;
    font-size: 12px;
    font-weight: 700;
    margin-bottom: 7px;
}

.mv-form-label .required {
    color: #d34b4b;
}

.mv-form-control {
    display: block;
    width: 100%;
    box-sizing: border-box;
    padding: 11px 12px;
    border: 1px solid #e3e3ed;
    border-radius: 9px;
    background: #fff;
    color: #303349;
    font-size: 13px;
    font-family: inherit;
    outline: none;
    transition: border-color .2s, box-shadow .2s;
}

.mv-form-control:focus {
    border-color: #7162d8;
    box-shadow: 0 0 0 3px rgba(113, 98, 216, .10);
}

.mv-form-control:disabled {
    background: #f5f5f8;
    cursor: not-allowed;
}

.mv-form-control::placeholder {
    color: #a5a7b4;
}

textarea.mv-form-control {
    resize: vertical;
    min-height: 90px;
    line-height: 1.6;
}

.mv-form-hint {
    color: #9295a5;
    font-size: 10px;
    margin-top: 6px;
    line-height: 1.5;
}

.mv-form-submit {
    width: 100%;
    background: #5b4bdb;
    border: 1px solid #5b4bdb;
    color: #fff;
    padding: 12px 16px;
    border-radius: 9px;
    font-size: 13px;
    font-weight: 750;
    cursor: pointer;
    transition: .2s ease;
}

.mv-form-submit:hover {
    background: #4939c6;
    transform: translateY(-1px);
}

.mv-form-warning {
    background: #fff8e9;
    border: 1px solid #f5e4bd;
    color: #936b20;
    padding: 11px 13px;
    border-radius: 9px;
    font-size: 11px;
    line-height: 1.6;
    margin-bottom: 16px;
}

.mv-form-locked {
    background: #f8f8fc;
    border: 1px solid #eeeef5;
    color: #85899a;
    padding: 14px;
    border-radius: 9px;
    font-size: 12px;
    line-height: 1.6;
}

@media (max-width: 1000px) {
    .mv-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 600px) {
    .maintenance-view {
        padding: 14px;
    }

    .mv-hero {
        padding: 20px;
    }

    .mv-hero h2 {
        font-size: 18px;
    }

    .mv-card {
        padding: 17px;
    }

    .mv-info-grid {
        grid-template-columns: 1fr;
        gap: 16px;
    }

    .mv-cost-grid {
        grid-template-columns: 1fr;
    }

    .mv-heading h1 {
        font-size: 22px;
    }
}
</style>

<div class="maintenance-view">

    <!-- PAGE HEADER -->
    <div class="mv-topbar">
        <div class="mv-heading">
            <h1>Maintenance Details</h1>
            <p>Review the request, assignment, schedule, costs and activity history.</p>
        </div>

        <div class="mv-actions">
            <a href="index.php" class="mv-btn mv-btn-back">
                &larr; Back to Dashboard
            </a>

            <?php if ($isManager): ?>
                <a href="edit.php?id=<?= (int)$request['id'] ?>" class="mv-btn mv-btn-edit">
                    Edit Request
                </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- FLASH MESSAGES -->
    <?php if ($statusSuccess): ?>
        <div class="mv-success">
            Maintenance request updated successfully.
        </div>
    <?php endif; ?>

    <?php if ($statusError !== ''): ?>
        <div class="mv-error">
            <?= maintenanceViewEscape($statusError) ?>
        </div>
    <?php endif; ?>

    <!-- REQUEST HERO -->
    <div class="mv-hero">
        <div>
            <div class="mv-hero-label">Maintenance Request</div>

            <h2><?= maintenanceViewEscape($request['title']) ?></h2>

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
                <?= maintenanceViewEscape(maintenanceViewPriorityLabel($priority)) ?> Priority
            </span>

            <?php if ($isOverdue): ?>
                <span class="mv-badge mv-overdue">Overdue</span>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($isOverdue): ?>
        <div class="mv-alert">
            <strong>Overdue:</strong>
            This maintenance request has passed its due date and is not yet completed or cancelled.
        </div>
    <?php endif; ?>

    <div class="mv-grid">

        <!-- MAIN CONTENT -->
        <div class="mv-main">

            <!-- REQUEST INFORMATION -->
            <section class="mv-card">
                <div class="mv-card-header">
                    <div>
                        <h3 class="mv-card-title">Request Information</h3>
                        <div class="mv-card-subtitle">Core details about this maintenance request</div>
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
                            <?= maintenanceViewEscape($request['category']) ?>
                        </div>
                    </div>

                    <div class="mv-info-item">
                        <div class="mv-info-label">Location</div>
                        <div class="mv-info-value">
                            <?= maintenanceViewEscape($roomLabel) ?>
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
                            <?= maintenanceViewEscape(maintenanceViewDate($request['reported_at'])) ?>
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
                            <?= maintenanceViewEscape(maintenanceViewDate($request['created_at'])) ?>
                        </div>
                    </div>

                </div>

                <?php if (!empty($request['description'])): ?>
                    <div class="mv-divider"></div>

                    <div class="mv-info-label">Issue Description</div>
                    <div class="mv-description"><?= maintenanceViewEscape($request['description']) ?></div>
                <?php endif; ?>
            </section>

            <!-- SCHEDULE INFORMATION -->
            <section class="mv-card">
                <div class="mv-card-header">
                    <div>
                        <h3 class="mv-card-title">Schedule & Deadline</h3>
                        <div class="mv-card-subtitle">Planned maintenance timeline and due date</div>
                    </div>
                </div>

                <div class="mv-info-grid">

                    <div class="mv-info-item">
                        <div class="mv-info-label">Scheduled Start</div>
                        <div class="mv-info-value">
                            <?= maintenanceViewEscape(maintenanceViewDate($request['scheduled_start'])) ?>
                        </div>
                    </div>

                    <div class="mv-info-item">
                        <div class="mv-info-label">Scheduled End</div>
                        <div class="mv-info-value">
                            <?= maintenanceViewEscape(maintenanceViewDate($request['scheduled_end'])) ?>
                        </div>
                    </div>

                    <div class="mv-info-item">
                        <div class="mv-info-label">Due Date</div>
                        <div class="mv-info-value <?= $isOverdue ? 'muted' : '' ?>">
                            <?= maintenanceViewEscape(maintenanceViewDate($request['due_at'])) ?>

                            <?php if ($isOverdue): ?>
                                <span class="mv-status status-cancelled">Overdue</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="mv-info-item">
                        <div class="mv-info-label">Completed At</div>
                        <div class="mv-info-value">
                            <?= maintenanceViewEscape(maintenanceViewDate($request['completed_at'])) ?>
                        </div>
                    </div>

                </div>
            </section>

            <!-- COST INFORMATION: ADMIN / MANAGER ONLY -->
            <?php if ($canViewFinancials): ?>
                <section class="mv-card">
                    <div class="mv-card-header">
                        <div>
                            <h3 class="mv-card-title">Maintenance Cost</h3>
                            <div class="mv-card-subtitle">Estimated and actual repair expenses</div>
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
                            <div class="mv-card-subtitle">Final repair notes and outcome</div>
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

        <!-- SIDE CONTENT -->
        <div class="mv-side">

            <!-- STATUS UPDATE -->
            <section class="mv-card">
                <div class="mv-card-header">
                    <div>
                        <h3 class="mv-card-title">Update Maintenance Status</h3>
                        <div class="mv-card-subtitle">Record progress and repair completion</div>
                    </div>
                </div>

                <?php if (!$canUpdateStatus): ?>

                    <div class="mv-form-locked">
                        This request is not assigned to your account. You can view its details but cannot update its status.
                    </div>

                <?php elseif (!$canSubmitStatus): ?>

                    <div class="mv-form-locked">
                        This request is <?= maintenanceViewEscape(maintenanceViewStatusLabel($status)) ?>.
                        Housekeeping cannot make further updates to a closed request.
                        Please contact your Manager if any correction is required.
                    </div>

                <?php else: ?>

                    <?php if ($isManager && $isCompleted): ?>
                        <div class="mv-form-warning">
                            This request is currently <?= maintenanceViewEscape(maintenanceViewStatusLabel($status)) ?>.
                            Changing its status will update its completion state.
                        </div>
                    <?php endif; ?>

                    <?php if ($isHousekeeping): ?>
                        <div class="mv-form-warning">
                            You can update your assigned request to In Progress, On Hold or Completed.
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="update_status.php">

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
                            <label class="mv-form-label" for="maintenance_status">
                                New Status <span class="required">*</span>
                            </label>

                            <select
                                name="status"
                                id="maintenance_status"
                                class="mv-form-control"
                                required
                            >
                                <?php if ($isHousekeeping && !isset($housekeepingStatusOptions[$status])): ?>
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
                        </div>

                        <!-- ACTUAL COST: ADMIN / MANAGER ONLY -->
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
                                    Enter the final expense incurred for this maintenance work.
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="mv-form-group">
                            <label class="mv-form-label" for="resolution_notes">
                                Resolution / Repair Notes
                                <?php if ($status !== 'completed'): ?>
                                    <span class="required">*</span>
                                <?php endif; ?>
                            </label>

                            <textarea
                                name="resolution_notes"
                                id="resolution_notes"
                                class="mv-form-control"
                                rows="4"
                                placeholder="Describe the repair work performed and final outcome..."
                            ><?= maintenanceViewEscape($request['resolution_notes'] ?? '') ?></textarea>

                            <div class="mv-form-hint">
                                Required when marking the request as Completed.
                            </div>
                        </div>

                        <div class="mv-form-group">
                            <label class="mv-form-label" for="status_notes">
                                Status Update Notes
                            </label>

                            <textarea
                                name="status_notes"
                                id="status_notes"
                                class="mv-form-control"
                                rows="3"
                                placeholder="Add progress notes or reason for holding/cancelling..."
                            ></textarea>

                            <div class="mv-form-hint">
                                Required when changing the status to On Hold or Cancelled.
                            </div>
                        </div>

                        <button type="submit" class="mv-form-submit">
                            Save Status Update
                        </button>

                    </form>

                <?php endif; ?>
            </section>

            <!-- ASSIGNMENT -->
            <section class="mv-card">
                <div class="mv-card-header">
                    <div>
                        <h3 class="mv-card-title">Staff Assignment</h3>
                        <div class="mv-card-subtitle">Person responsible for this request</div>
                    </div>
                </div>

                <?php if (!empty($request['assigned_to'])): ?>
                    <div class="mv-staff">
                        <div class="mv-avatar">
                            <?= maintenanceViewEscape(strtoupper(substr($request['assignee_name'] ?? 'S', 0, 1))) ?>
                        </div>

                        <div>
                            <div class="mv-staff-name">
                                <?= maintenanceViewEscape($request['assignee_name'] ?? 'Staff member') ?>
                            </div>

                            <div class="mv-staff-role">
                                <?= maintenanceViewEscape($request['assignee_role'] ?? 'Staff') ?>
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
                        style="width:100%;box-sizing:border-box;"
                    >
                        Manage Assignment
                    </a>
                <?php endif; ?>
            </section>

            <!-- REPORTING INFORMATION -->
            <section class="mv-card">
                <div class="mv-card-header">
                    <div>
                        <h3 class="mv-card-title">Reported By</h3>
                        <div class="mv-card-subtitle">Staff member who created this request</div>
                    </div>
                </div>

                <div class="mv-staff">
                    <div class="mv-avatar">
                        <?= maintenanceViewEscape(strtoupper(substr($request['reporter_name'] ?? 'U', 0, 1))) ?>
                    </div>

                    <div>
                        <div class="mv-staff-name">
                            <?= maintenanceViewEscape($request['reporter_name'] ?? 'Unavailable') ?>
                        </div>

                        <div class="mv-staff-role">
                            <?= maintenanceViewEscape($request['reporter_role'] ?? 'Staff') ?>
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
                            <?= count($history) ?> recorded activities
                        </div>
                    </div>
                </div>

                <?php if (!empty($history)): ?>
                    <div class="mv-timeline">

                        <?php foreach ($history as $activity): ?>
                            <div class="mv-timeline-item">
                                <div class="mv-timeline-dot"></div>

                                <div class="mv-timeline-title">
                                    <?= maintenanceViewEscape($activity['action'] ?? 'Updated') ?>
                                </div>

                                <div class="mv-timeline-meta">
                                    <?= maintenanceViewEscape($activity['performed_by_name'] ?? 'System / Unknown') ?>
                                    &middot;
                                    <?= maintenanceViewEscape(maintenanceViewDate($activity['created_at'])) ?>
                                </div>

                                <?php if (!empty($activity['old_status']) || !empty($activity['new_status'])): ?>
                                    <div class="mv-timeline-note">
                                        <?php if (!empty($activity['old_status'])): ?>
                                            <?= maintenanceViewEscape(maintenanceViewStatusLabel($activity['old_status'])) ?>
                                        <?php else: ?>
                                            New request
                                        <?php endif; ?>

                                        &rarr;

                                        <?= maintenanceViewEscape(maintenanceViewStatusLabel($activity['new_status'] ?? 'open')) ?>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($activity['notes'])): ?>
                                    <div class="mv-timeline-note" style="margin-top:6px;">
                                        <?= maintenanceViewEscape($activity['notes']) ?>
                                    </div>
                                <?php endif; ?>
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

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
