
<?php
date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/db.php';

hotelLuxRequirePermission('maintenance');

$adminId = (int)($_SESSION['admin_id'] ?? 0);
$isManager = hotelLuxCanAccess('maintenance_manage');
$isHousekeeping = !$isManager;

/* =========================================
   HELPERS
========================================= */

function maintenanceEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function maintenanceStatusLabel($status): string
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

function maintenancePriorityLabel($priority): string
{
    return ucfirst((string)($priority ?? 'medium'));
}

/* =========================================
   DASHBOARD STATISTICS
========================================= */

$stats = [
    'total'       => 0,
    'open'        => 0,
    'in_progress' => 0,
    'completed'   => 0,
    'overdue'     => 0,
    'unassigned'  => 0,
    'urgent'      => 0
];

$condition = $isHousekeeping ? 'WHERE assigned_to = ?' : '';

$sql = "
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status IN ('open', 'assigned')), 0) AS open_count,
        COALESCE(SUM(status = 'in_progress'), 0) AS in_progress_count,
        COALESCE(SUM(status = 'completed'), 0) AS completed_count,
        COALESCE(SUM(
            due_at IS NOT NULL
            AND due_at < NOW()
            AND status NOT IN ('completed', 'cancelled')
        ), 0) AS overdue_count,
        COALESCE(SUM(
            assigned_to IS NULL
            AND status NOT IN ('completed', 'cancelled')
        ), 0) AS unassigned_count,
        COALESCE(SUM(
            priority = 'urgent'
            AND status NOT IN ('completed', 'cancelled')
        ), 0) AS urgent_count
    FROM maintenance_requests
    $condition
";

$stmt = $conn->prepare($sql);

if ($stmt) {
    if ($isHousekeeping) {
        $stmt->bind_param('i', $adminId);
    }

    $stmt->execute();
    $result = $stmt->get_result();

    if ($row = $result->fetch_assoc()) {
        $stats = [
            'total'       => (int)$row['total'],
            'open'        => (int)$row['open_count'],
            'in_progress' => (int)$row['in_progress_count'],
            'completed'   => (int)$row['completed_count'],
            'overdue'     => (int)$row['overdue_count'],
            'unassigned'  => (int)$row['unassigned_count'],
            'urgent'      => (int)$row['urgent_count']
        ];
    }

    $stmt->close();
}

/* =========================================
   RECENT MAINTENANCE REQUESTS
========================================= */

$recentRequests = [];

$recentCondition = $isHousekeeping ? 'WHERE m.assigned_to = ?' : '';

$recentSql = "
    SELECT
        m.id,
        m.request_code,
        m.title,
        m.category,
        m.priority,
        m.status,
        m.due_at,
        m.created_at,
        r.name AS room_name,
        a.name AS assigned_name
    FROM maintenance_requests m
    LEFT JOIN rooms r ON r.id = m.room_id
    LEFT JOIN admins a ON a.id = m.assigned_to
    $recentCondition
    ORDER BY
        CASE
            WHEN m.status = 'open' THEN 1
            WHEN m.status = 'assigned' THEN 2
            WHEN m.status = 'in_progress' THEN 3
            WHEN m.status = 'on_hold' THEN 4
            ELSE 5
        END,
        CASE m.priority
            WHEN 'urgent' THEN 1
            WHEN 'high' THEN 2
            WHEN 'medium' THEN 3
            ELSE 4
        END,
        m.created_at DESC
    LIMIT 8
";

$stmt = $conn->prepare($recentSql);

if ($stmt) {
    if ($isHousekeeping) {
        $stmt->bind_param('i', $adminId);
    }

    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $recentRequests[] = $row;
    }

    $stmt->close();
}

/* =========================================
   PAGE
========================================= */

$pageTitle = 'Maintenance Management';

include __DIR__ . '/../../includes/header.php';
?>

<style>
/* =====================================================
   HOTEL LUX - MAINTENANCE DASHBOARD
   PREMIUM UI REDESIGN
   Backend and existing functionality preserved
===================================================== */

.maintenance-page {
    --m-primary: #6251a5;
    --m-primary-dark: #4c3c8c;
    --m-primary-soft: #f1effa;
    --m-ink: #25263b;
    --m-muted: #85879a;
    --m-border: #e9e9f0;
    --m-surface: #ffffff;
    --m-bg: #f8f8fb;

    padding: 27px;
    min-height: 100vh;
    color: var(--m-ink);
    background: var(--m-bg);
}

.maintenance-page *,
.maintenance-page *::before,
.maintenance-page *::after {
    box-sizing: border-box;
}

/* =====================================================
   PAGE HERO
===================================================== */

.m-hero {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 25px;
    padding: 30px 32px;
    margin-bottom: 28px;
    overflow: hidden;
    border: 1px solid #e8e3f5;
    border-radius: 17px;
    background: linear-gradient(115deg, #f3f0fc 0%, #fbfaff 55%, #f0edfa 100%);
}

.m-hero::before,
.m-hero::after {
    content: "";
    position: absolute;
    pointer-events: none;
    border: 1px solid rgba(98,81,165,.10);
    border-radius: 50%;
}

.m-hero::before {
    width: 250px;
    height: 250px;
    right: 10%;
    top: -175px;
}

.m-hero::after {
    width: 170px;
    height: 170px;
    right: 18%;
    bottom: -130px;
}

.m-hero-content {
    position: relative;
    z-index: 1;
    min-width: 0;
}

.m-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    margin-bottom: 12px;
    color: var(--m-primary);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.35px;
    text-transform: uppercase;
}

.m-eyebrow-dot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #8170c2;
    box-shadow: 0 0 0 4px rgba(129,112,194,.13);
}

.m-hero h1 {
    margin: 0;
    color: #282540;
    font-size: clamp(24px, 2.3vw, 31px);
    font-weight: 800;
    letter-spacing: -.85px;
    line-height: 1.25;
}

.m-hero-description {
    max-width: 620px;
    margin: 10px 0 0;
    color: #77758e;
    font-size: 12px;
    line-height: 1.75;
}

.m-hero-actions {
    position: relative;
    z-index: 2;
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    flex-shrink: 0;
}

.m-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    min-height: 42px;
    padding: 11px 16px;
    border: 1px solid transparent;
    border-radius: 9px;
    font-family: inherit;
    font-size: 11px;
    font-weight: 750;
    text-decoration: none;
    white-space: nowrap;
    transition: all .2s ease;
}

.m-btn-primary {
    color: #fff;
    background: var(--m-primary);
    box-shadow: 0 5px 14px rgba(98,81,165,.17);
}

.m-btn-primary:hover {
    color: #fff;
    background: var(--m-primary-dark);
    box-shadow: 0 7px 18px rgba(98,81,165,.22);
    transform: translateY(-1px);
}

.m-btn-secondary {
    color: #574895;
    background: #fff;
    border-color: #ded9ec;
}

.m-btn-secondary:hover {
    color: var(--m-primary-dark);
    border-color: #bdb2df;
    background: #faf9fe;
}

/* =====================================================
   SECTION HEADING
===================================================== */

.m-section-heading {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 15px;
    margin-bottom: 15px;
}

.m-section-heading h2 {
    margin: 0;
    color: #303146;
    font-size: 15px;
    font-weight: 800;
    letter-spacing: -.25px;
}

.m-section-heading p {
    margin: 5px 0 0;
    color: #9294a5;
    font-size: 11px;
}

/* =====================================================
   STATISTICS CARDS
===================================================== */

.m-stats-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 27px;
}

.m-stat-card {
    position: relative;
    min-width: 0;
    padding: 19px 20px;
    overflow: hidden;
    border: 1px solid var(--m-border);
    border-radius: 13px;
    background: var(--m-surface);
    box-shadow: 0 3px 13px rgba(34,34,62,.025);
    transition: transform .2s ease, box-shadow .2s ease;
}

.m-stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 21px rgba(34,34,62,.06);
}

.m-stat-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 17px;
}

.m-stat-label {
    color: #777b90;
    font-size: 11px;
    font-weight: 700;
}

.m-stat-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 37px;
    height: 37px;
    flex: 0 0 37px;
    border-radius: 10px;
    font-size: 16px;
    font-weight: 800;
}

.m-purple { background: #f0edfb; color: #6653b0; }
.m-blue { background: #edf3ff; color: #4778c2; }
.m-orange { background: #fff3e8; color: #c37a37; }
.m-green { background: #eaf6ef; color: #32865b; }
.m-red { background: #fff0f0; color: #ca4b52; }

.m-stat-value {
    color: #282a40;
    font-size: 29px;
    font-weight: 850;
    letter-spacing: -.9px;
    line-height: 1.1;
    font-variant-numeric: tabular-nums;
}

.m-stat-note {
    margin-top: 8px;
    color: #9698a8;
    font-size: 10px;
    line-height: 1.5;
}

/* =====================================================
   RECENT REQUESTS PANEL
===================================================== */

.m-panel {
    overflow: hidden;
    border: 1px solid var(--m-border);
    border-radius: 14px;
    background: var(--m-surface);
    box-shadow: 0 3px 13px rgba(34,34,62,.025);
}

.m-panel-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 13px;
    padding: 20px 22px;
    border-bottom: 1px solid #ededf2;
}

.m-panel-heading {
    display: flex;
    align-items: center;
    gap: 12px;
}

.m-panel-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 36px;
    height: 36px;
    border-radius: 10px;
    color: var(--m-primary);
    background: var(--m-primary-soft);
    font-size: 15px;
    font-weight: 800;
}

.m-panel-heading h2 {
    margin: 0;
    color: #303247;
    font-size: 14px;
    font-weight: 800;
}

.m-panel-heading p {
    margin: 4px 0 0;
    color: #9294a5;
    font-size: 10px;
}

.m-panel-view-all {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    color: var(--m-primary);
    font-size: 11px;
    font-weight: 750;
    text-decoration: none;
}

.m-panel-view-all:hover {
    color: var(--m-primary-dark);
    text-decoration: underline;
}

/* =====================================================
   REQUEST TABLE
===================================================== */

.m-table-wrap {
    width: 100%;
    overflow-x: auto;
}

.m-table {
    width: 100%;
    min-width: 800px;
    border-collapse: collapse;
}

.m-table thead th {
    padding: 14px 17px;
    color: #85889b;
    background: #fafafd;
    border-bottom: 1px solid #ededf2;
    text-align: left;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: .7px;
    text-transform: uppercase;
    white-space: nowrap;
}

.m-table tbody td {
    padding: 15px 17px;
    color: #565a70;
    border-bottom: 1px solid #f0f0f5;
    text-align: left;
    font-size: 11px;
    vertical-align: middle;
}

.m-table tbody tr {
    transition: background .15s ease;
}

.m-table tbody tr:hover {
    background: #fcfbff;
}

.m-table tbody tr:last-child td {
    border-bottom: none;
}

.m-request-code {
    display: block;
    margin-bottom: 5px;
    color: var(--m-primary);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: .2px;
}

.m-request-title {
    display: block;
    max-width: 260px;
    margin-bottom: 5px;
    color: #303247;
    font-size: 12px;
    font-weight: 750;
    line-height: 1.45;
    white-space: normal;
}

.m-category {
    color: #9295a5;
    font-size: 10px;
}

.m-room {
    color: #4c5065;
    font-weight: 650;
}

.m-muted {
    color: #9698a8;
    font-size: 10px;
}

/* =====================================================
   STATUS AND PRIORITY BADGES
===================================================== */

.m-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 6px 9px;
    border-radius: 6px;
    font-size: 9px;
    font-weight: 800;
    white-space: nowrap;
}

.m-badge::before {
    content: "";
    width: 5px;
    height: 5px;
    border-radius: 50%;
    background: currentColor;
}

.m-status-open { color: #bd762c; background: #fff3e6; }
.m-status-assigned { color: #3d73b9; background: #eaf2ff; }
.m-status-in_progress { color: #6551aa; background: #efebfc; }
.m-status-on_hold { color: #9b791e; background: #fff6dc; }
.m-status-completed { color: #31835a; background: #e9f6ee; }
.m-status-cancelled { color: #777b88; background: #f0f0f3; }

.m-priority-low { color: #54805c; background: #edf5ee; }
.m-priority-medium { color: #5273a7; background: #edf2fb; }
.m-priority-high { color: #bd7838; background: #fff1e5; }
.m-priority-urgent { color: #c3464e; background: #ffeded; }

/* =====================================================
   DUE DATE
===================================================== */

.m-due-date {
    color: #575b70;
    font-size: 10px;
    font-weight: 650;
    white-space: nowrap;
}

.m-due-overdue {
    color: #c7464e;
    font-weight: 800;
}

.m-overdue-label {
    display: block;
    margin-top: 5px;
    color: #c7464e;
    font-size: 9px;
    font-weight: 750;
}

/* =====================================================
   ACTION LINK
===================================================== */

.m-view-link {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    color: var(--m-primary);
    font-size: 10px;
    font-weight: 800;
    text-decoration: none;
    white-space: nowrap;
    transition: color .2s ease;
}

.m-view-link:hover {
    color: var(--m-primary-dark);
    text-decoration: underline;
}

/* =====================================================
   EMPTY STATE
===================================================== */

.m-empty {
    padding: 55px 20px;
    text-align: center;
}

.m-empty-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 58px;
    height: 58px;
    margin: 0 auto;
    border: 1px solid #e7e1f5;
    border-radius: 16px;
    background: #f3f0fb;
    color: var(--m-primary);
    font-size: 21px;
    font-weight: 800;
}

.m-empty h3 {
    margin: 16px 0 7px;
    color: #303247;
    font-size: 15px;
    font-weight: 800;
}

.m-empty p {
    max-width: 420px;
    margin: 0 auto 18px;
    color: #898d9e;
    font-size: 11px;
    line-height: 1.7;
}

/* =====================================================
   RESPONSIVE
===================================================== */

@media (max-width: 1150px) {
    .m-stats-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .m-hero {
        align-items: flex-start;
        flex-direction: column;
    }
}

@media (max-width: 850px) {
    .m-stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 600px) {
    .maintenance-page {
        padding: 15px;
    }

    .m-hero {
        padding: 22px 19px;
        border-radius: 14px;
    }

    .m-hero h1 {
        font-size: 23px;
    }

    .m-hero-description {
        font-size: 11px;
    }

    .m-hero-actions {
        width: 100%;
    }

    .m-btn {
        flex: 1;
        padding: 10px 11px;
        font-size: 10px;
    }

    .m-stats-grid {
        gap: 10px;
    }

    .m-stat-card {
        padding: 14px;
    }

    .m-stat-top {
        margin-bottom: 13px;
    }

    .m-stat-label {
        font-size: 10px;
    }

    .m-stat-icon {
        width: 31px;
        height: 31px;
        flex-basis: 31px;
        border-radius: 9px;
        font-size: 13px;
    }

    .m-stat-value {
        font-size: 24px;
    }

    .m-stat-note {
        font-size: 9px;
    }

    .m-panel-header {
        padding: 16px;
    }

    .m-panel-heading {
        gap: 9px;
    }

    .m-panel-heading h2 {
        font-size: 12px;
    }

    .m-panel-heading p {
        font-size: 9px;
    }

    .m-panel-icon {
        width: 32px;
        height: 32px;
        flex-shrink: 0;
    }

    .m-section-heading {
        align-items: flex-start;
    }
}

@media (max-width: 360px) {
    .m-stats-grid {
        grid-template-columns: 1fr;
    }
}
</style>

<div class="maintenance-page">

    <!-- =================================================
         PAGE HERO
    ================================================== -->

    <section class="m-hero">

        <div class="m-hero-content">

            <div class="m-eyebrow">
                <span class="m-eyebrow-dot"></span>
                HotelLux Operations
            </div>

            <h1>Maintenance Management</h1>

            <p class="m-hero-description">
                <?= $isHousekeeping
                    ? 'Manage your assigned maintenance tasks, monitor work priorities, and keep property operations running smoothly.'
                    : 'Monitor property maintenance, coordinate staff assignments, and maintain operational standards across the hotel.' ?>
            </p>

        </div>

        <div class="m-hero-actions">

            <?php if ($isManager): ?>

                <a href="add.php" class="m-btn m-btn-primary">
                    <span aria-hidden="true">+</span>
                    Create Request
                </a>

            <?php endif; ?>

            <a href="list.php" class="m-btn m-btn-secondary">
                View All Requests
                <span aria-hidden="true">→</span>
            </a>

        </div>

    </section>

    <!-- =================================================
         MAINTENANCE OVERVIEW
    ================================================== -->

    <section>

        <div class="m-section-heading">
            <div>
                <h2>Maintenance Overview</h2>
                <p>A summary of current maintenance activity and task progress.</p>
            </div>
        </div>

        <div class="m-stats-grid">

            <!-- TOTAL REQUESTS -->
            <div class="m-stat-card">

                <div class="m-stat-top">
                    <span class="m-stat-label">
                        <?= $isHousekeeping ? 'My Requests' : 'Total Requests' ?>
                    </span>

                    <span class="m-stat-icon m-purple" aria-hidden="true">T</span>
                </div>

                <div class="m-stat-value">
                    <?= number_format($stats['total']) ?>
                </div>

                <div class="m-stat-note">
                    Total recorded maintenance requests
                </div>

            </div>

            <!-- OPEN REQUESTS -->
            <div class="m-stat-card">

                <div class="m-stat-top">
                    <span class="m-stat-label">Open Requests</span>
                    <span class="m-stat-icon m-orange" aria-hidden="true">O</span>
                </div>

                <div class="m-stat-value">
                    <?= number_format($stats['open']) ?>
                </div>

                <div class="m-stat-note">
                    Open or awaiting maintenance work
                </div>

            </div>

            <!-- IN PROGRESS -->
            <div class="m-stat-card">

                <div class="m-stat-top">
                    <span class="m-stat-label">In Progress</span>
                    <span class="m-stat-icon m-blue" aria-hidden="true">P</span>
                </div>

                <div class="m-stat-value">
                    <?= number_format($stats['in_progress']) ?>
                </div>

                <div class="m-stat-note">
                    Maintenance work currently underway
                </div>

            </div>

            <!-- COMPLETED -->
            <div class="m-stat-card">

                <div class="m-stat-top">
                    <span class="m-stat-label">Completed</span>
                    <span class="m-stat-icon m-green" aria-hidden="true">✓</span>
                </div>

                <div class="m-stat-value">
                    <?= number_format($stats['completed']) ?>
                </div>

                <div class="m-stat-note">
                    Successfully completed requests
                </div>

            </div>

            <!-- OVERDUE -->
            <div class="m-stat-card">

                <div class="m-stat-top">
                    <span class="m-stat-label">Overdue</span>
                    <span class="m-stat-icon m-red" aria-hidden="true">!</span>
                </div>

                <div class="m-stat-value">
                    <?= number_format($stats['overdue']) ?>
                </div>

                <div class="m-stat-note">
                    Requests past their due date
                </div>

            </div>

            <!-- UNASSIGNED - MANAGER ONLY -->
            <?php if ($isManager): ?>

                <div class="m-stat-card">

                    <div class="m-stat-top">
                        <span class="m-stat-label">Unassigned</span>
                        <span class="m-stat-icon m-orange" aria-hidden="true">U</span>
                    </div>

                    <div class="m-stat-value">
                        <?= number_format($stats['unassigned']) ?>
                    </div>

                    <div class="m-stat-note">
                        Awaiting staff assignment
                    </div>

                </div>

            <?php endif; ?>

            <!-- URGENT REQUESTS -->
            <div class="m-stat-card">

                <div class="m-stat-top">
                    <span class="m-stat-label">Urgent Requests</span>
                    <span class="m-stat-icon m-red" aria-hidden="true">!</span>
                </div>

                <div class="m-stat-value">
                    <?= number_format($stats['urgent']) ?>
                </div>

                <div class="m-stat-note">
                    Urgent unresolved maintenance issues
                </div>

            </div>

        </div>

    </section>

    <!-- =================================================
         RECENT MAINTENANCE REQUESTS
    ================================================== -->

    <section class="m-panel">

        <div class="m-panel-header">

            <div class="m-panel-heading">

                <div class="m-panel-icon" aria-hidden="true">M</div>

                <div>
                    <h2>
                        <?= $isHousekeeping
                            ? 'My Recent Assignments'
                            : 'Recent Maintenance Requests' ?>
                    </h2>

                    <p>
                        Prioritized by request status, urgency and creation date
                    </p>
                </div>

            </div>

            <a href="list.php" class="m-panel-view-all">
                View all requests
                <span aria-hidden="true">→</span>
            </a>

        </div>

        <?php if (!empty($recentRequests)): ?>

            <div class="m-table-wrap">

                <table class="m-table">

                    <thead>
                        <tr>
                            <th>Request Details</th>
                            <th>Room</th>
                            <th>Priority</th>
                            <th>Status</th>

                            <?php if ($isManager): ?>
                                <th>Assigned Staff</th>
                            <?php endif; ?>

                            <th>Due Date</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php foreach ($recentRequests as $request): ?>

                        <?php
                            $statusClass = 'm-status-' . $request['status'];
                            $priorityClass = 'm-priority-' . $request['priority'];

                            $dueDate = !empty($request['due_at'])
                                ? date('d M Y', strtotime($request['due_at']))
                                : 'Not scheduled';

                            $isOverdue = !empty($request['due_at'])
                                && strtotime($request['due_at']) < time()
                                && !in_array($request['status'], ['completed', 'cancelled'], true);
                        ?>

                        <tr>

                            <!-- REQUEST -->
                            <td>

                                <span class="m-request-code">
                                    <?= maintenanceEscape($request['request_code']) ?>
                                </span>

                                <span class="m-request-title">
                                    <?= maintenanceEscape($request['title']) ?>
                                </span>

                                <span class="m-category">
                                    <?= maintenanceEscape($request['category']) ?>
                                </span>

                            </td>

                            <!-- ROOM -->
                            <td>
                                <span class="m-room">
                                    <?= !empty($request['room_name'])
                                        ? maintenanceEscape($request['room_name'])
                                        : 'Property-wide' ?>
                                </span>
                            </td>

                            <!-- PRIORITY -->
                            <td>
                                <span class="m-badge <?= maintenanceEscape($priorityClass) ?>">
                                    <?= maintenanceEscape(maintenancePriorityLabel($request['priority'])) ?>
                                </span>
                            </td>

                            <!-- STATUS -->
                            <td>
                                <span class="m-badge <?= maintenanceEscape($statusClass) ?>">
                                    <?= maintenanceEscape(maintenanceStatusLabel($request['status'])) ?>
                                </span>
                            </td>

                            <!-- ASSIGNED STAFF -->
                            <?php if ($isManager): ?>

                                <td>
                                    <?php if (!empty($request['assigned_name'])): ?>

                                        <?= maintenanceEscape($request['assigned_name']) ?>

                                    <?php else: ?>

                                        <span class="m-muted">Unassigned</span>

                                    <?php endif; ?>
                                </td>

                            <?php endif; ?>

                            <!-- DUE DATE -->
                            <td>

                                <span class="m-due-date <?= $isOverdue ? 'm-due-overdue' : '' ?>">
                                    <?= maintenanceEscape($dueDate) ?>
                                </span>

                                <?php if ($isOverdue): ?>
                                    <span class="m-overdue-label">Overdue</span>
                                <?php endif; ?>

                            </td>

                            <!-- ACTION -->
                            <td>

                                <a
                                    class="m-view-link"
                                    href="view.php?id=<?= (int)$request['id'] ?>"
                                >
                                    View Details
                                    <span aria-hidden="true">→</span>
                                </a>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php else: ?>

            <div class="m-empty">

                <div class="m-empty-icon" aria-hidden="true">M</div>

                <h3>No Maintenance Requests Yet</h3>

                <p>
                    <?= $isHousekeeping
                        ? 'There are currently no maintenance requests assigned to you. New assignments will appear here.'
                        : 'There are no maintenance requests available yet. Create a request to start tracking hotel maintenance activities.' ?>
                </p>

                <?php if ($isManager): ?>

                    <a href="add.php" class="m-btn m-btn-primary">
                        <span aria-hidden="true">+</span>
                        Create First Request
                    </a>

                <?php endif; ?>

            </div>

        <?php endif; ?>

    </section>

</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
