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
.maintenance-page {
    --maintenance-ink: #20243a;
    --maintenance-muted: #777d91;
    --maintenance-line: #e9eaf1;
    --maintenance-purple: #5b4aa5;
    --maintenance-purple-dark: #443681;
    padding: 26px;
    color: var(--maintenance-ink);
}

.maintenance-page * {
    box-sizing: border-box;
}

.maintenance-hero {
    position: relative;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 24px;
    padding: 28px 30px;
    margin-bottom: 27px;
    overflow: hidden;
    border: 1px solid #e6e1f4;
    border-radius: 18px;
    background:
        radial-gradient(circle at 90% 10%, rgba(255,255,255,.65), transparent 27%),
        linear-gradient(120deg, #f5f2ff 0%, #fbfaff 58%, #f0edfc 100%);
}

.maintenance-hero::after {
    content: "";
    position: absolute;
    width: 210px;
    height: 210px;
    right: 13%;
    bottom: -145px;
    border: 1px solid rgba(91,74,165,.12);
    border-radius: 50%;
    pointer-events: none;
}

.maintenance-hero-content {
    position: relative;
    z-index: 1;
}

.maintenance-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 11px;
    color: var(--maintenance-purple);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.25px;
    text-transform: uppercase;
}

.maintenance-eyebrow::before {
    content: "";
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #8c7bd0;
    box-shadow: 0 0 0 4px rgba(140,123,208,.13);
}

.maintenance-hero h1 {
    margin: 0 0 9px;
    color: #25223f;
    font-size: clamp(23px, 2.3vw, 30px);
    font-weight: 800;
    letter-spacing: -.7px;
    line-height: 1.2;
}

.maintenance-hero p {
    max-width: 650px;
    margin: 0;
    color: #77758f;
    font-size: 13px;
    line-height: 1.7;
}

.maintenance-actions {
    position: relative;
    z-index: 1;
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}

.maintenance-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    min-height: 42px;
    padding: 11px 16px;
    border: 1px solid transparent;
    border-radius: 10px;
    font-size: 12px;
    font-weight: 750;
    line-height: 1.2;
    text-decoration: none;
    white-space: nowrap;
    transition: background .18s ease, border-color .18s ease, transform .18s ease, box-shadow .18s ease;
}

.maintenance-btn-primary {
    color: #fff;
    background: var(--maintenance-purple);
    box-shadow: 0 5px 13px rgba(91,74,165,.18);
}

.maintenance-btn-primary:hover {
    color: #fff;
    background: var(--maintenance-purple-dark);
    box-shadow: 0 7px 17px rgba(91,74,165,.23);
    transform: translateY(-1px);
}

.maintenance-btn-secondary {
    color: #554691;
    background: rgba(255,255,255,.82);
    border-color: #ded9ef;
}

.maintenance-btn-secondary:hover {
    color: #403477;
    background: #fff;
    border-color: #c9c0e7;
}

.maintenance-section-heading {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 15px;
    margin: 0 0 15px;
}

.maintenance-section-heading h2 {
    margin: 0;
    color: #30334a;
    font-size: 15px;
    font-weight: 800;
    letter-spacing: -.2px;
}

.maintenance-section-heading p {
    margin: 5px 0 0;
    color: #9296a6;
    font-size: 11px;
}

.maintenance-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 27px;
}

.maintenance-stat {
    position: relative;
    min-width: 0;
    padding: 19px 20px 18px;
    overflow: hidden;
    border: 1px solid var(--maintenance-line);
    border-radius: 14px;
    background: #fff;
    box-shadow: 0 4px 15px rgba(32,36,58,.025);
    transition: transform .18s ease, box-shadow .18s ease;
}

.maintenance-stat:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 22px rgba(32,36,58,.055);
}

.maintenance-stat-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 17px;
}

.maintenance-stat-label {
    color: #777d91;
    font-size: 11px;
    font-weight: 700;
}

.maintenance-stat-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 36px;
    width: 36px;
    height: 36px;
    border-radius: 11px;
    font-size: 13px;
    font-weight: 800;
}

.stat-purple { background: #f0edfc; color: #6553b0; }
.stat-blue { background: #eaf2ff; color: #3776c5; }
.stat-orange { background: #fff2e5; color: #c77b31; }
.stat-green { background: #e9f7ef; color: #329a61; }
.stat-red { background: #fff0f0; color: #d44e55; }

.maintenance-stat-value {
    color: #252940;
    font-size: 29px;
    font-weight: 850;
    letter-spacing: -.8px;
    line-height: 1;
    font-variant-numeric: tabular-nums;
}

.maintenance-stat-note {
    margin-top: 9px;
    color: #969aaa;
    font-size: 10px;
    line-height: 1.45;
}

.maintenance-panel {
    overflow: hidden;
    border: 1px solid var(--maintenance-line);
    border-radius: 15px;
    background: #fff;
    box-shadow: 0 4px 15px rgba(32,36,58,.025);
}

.maintenance-panel-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 13px;
    padding: 20px 22px;
    border-bottom: 1px solid #eeeff4;
}

.maintenance-panel-heading {
    display: flex;
    align-items: center;
    gap: 11px;
}

.maintenance-panel-heading-mark {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 34px;
    height: 34px;
    border-radius: 10px;
    color: #6553aa;
    background: #f1effb;
    font-size: 13px;
    font-weight: 800;
}

.maintenance-panel-header h2 {
    margin: 0;
    color: #30344b;
    font-size: 14px;
    font-weight: 800;
}

.maintenance-panel-header p {
    margin: 4px 0 0;
    color: #9296a6;
    font-size: 10px;
}

.maintenance-panel-header a {
    color: #6252aa;
    font-size: 11px;
    font-weight: 750;
    text-decoration: none;
}

.maintenance-panel-header a:hover {
    color: #403477;
    text-decoration: underline;
}

.maintenance-table-wrap {
    overflow-x: auto;
}

.maintenance-table {
    width: 100%;
    min-width: 790px;
    border-collapse: separate;
    border-spacing: 0;
}

.maintenance-table th {
    padding: 13px 17px;
    background: #fafafd;
    color: #858a9c;
    text-align: left;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: .7px;
    text-transform: uppercase;
    white-space: nowrap;
}

.maintenance-table td {
    padding: 15px 17px;
    border-top: 1px solid #f0f1f5;
    color: #555a70;
    font-size: 11px;
    vertical-align: middle;
}

.maintenance-table tbody tr {
    transition: background .15s ease;
}

.maintenance-table tbody tr:hover {
    background: #fcfbff;
}

.maintenance-request-code {
    display: block;
    margin-bottom: 5px;
    color: #6553aa;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: .15px;
}

.maintenance-request-title {
    display: block;
    max-width: 260px;
    margin-bottom: 4px;
    color: #30344b;
    font-size: 12px;
    font-weight: 750;
    line-height: 1.45;
}

.maintenance-muted {
    color: #969aaa;
    font-size: 10px;
}

.maintenance-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 9px;
    font-weight: 800;
    white-space: nowrap;
}

.status-open { background: #fff3e6; color: #c47a2d; }
.status-assigned { background: #eaf2ff; color: #3975c1; }
.status-in_progress { background: #eeeaff; color: #6552ae; }
.status-on_hold { background: #fff4d9; color: #a47b1d; }
.status-completed { background: #e8f7ee; color: #328b59; }
.status-cancelled { background: #f0f0f2; color: #777b86; }

.priority-low { background: #edf5ef; color: #52815d; }
.priority-medium { background: #edf2fb; color: #5273a9; }
.priority-high { background: #fff1e5; color: #c87937; }
.priority-urgent { background: #ffebeb; color: #cb4149; }

.maintenance-view-link {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    color: #5e4da5;
    font-size: 10px;
    font-weight: 800;
    text-decoration: none;
    white-space: nowrap;
}

.maintenance-view-link:hover {
    color: #403477;
    text-decoration: underline;
}

.maintenance-empty {
    padding: 54px 20px;
    text-align: center;
}

.maintenance-empty-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 52px;
    height: 52px;
    border: 1px solid #e8e3f7;
    border-radius: 15px;
    background: #f4f1fc;
    color: #6553aa;
    font-size: 18px;
    font-weight: 850;
}

.maintenance-empty h3 {
    margin: 15px 0 7px;
    color: #30344b;
    font-size: 15px;
    font-weight: 800;
}

.maintenance-empty p {
    max-width: 430px;
    margin: 0 auto 19px;
    color: #8a8e9f;
    font-size: 11px;
    line-height: 1.7;
}

@media (max-width: 1100px) {
    .maintenance-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .maintenance-hero {
        align-items: flex-start;
        flex-direction: column;
    }
}

@media (max-width: 600px) {
    .maintenance-page {
        padding: 15px;
    }

    .maintenance-hero {
        padding: 22px 20px;
        border-radius: 15px;
    }

    .maintenance-hero h1 {
        font-size: 23px;
    }

    .maintenance-actions {
        width: 100%;
    }

    .maintenance-btn {
        flex: 1;
    }

    .maintenance-stats {
        gap: 10px;
    }

    .maintenance-stat {
        padding: 14px;
    }

    .maintenance-stat-top {
        align-items: flex-start;
        margin-bottom: 14px;
    }

    .maintenance-stat-label {
        font-size: 10px;
    }

    .maintenance-stat-icon {
        flex-basis: 31px;
        width: 31px;
        height: 31px;
        border-radius: 9px;
    }

    .maintenance-stat-value {
        font-size: 24px;
    }

    .maintenance-stat-note {
        font-size: 9px;
    }

    .maintenance-panel-header {
        padding: 16px;
    }

    .maintenance-section-heading {
        align-items: flex-start;
        flex-direction: column;
    }
}
</style>

<div class="maintenance-page">

    <section class="maintenance-hero">
        <div class="maintenance-hero-content">
            <div class="maintenance-eyebrow">HotelLux Operations</div>

            <h1>Maintenance Management</h1>

            <p>
                <?= $isHousekeeping
                    ? 'Review your assigned work, monitor priorities, and keep maintenance tasks moving.'
                    : 'Oversee maintenance operations, track property repairs, and coordinate staff assignments.' ?>
            </p>
        </div>

        <div class="maintenance-actions">
            <?php if ($isManager): ?>
                <a href="add.php" class="maintenance-btn maintenance-btn-primary">
                    <span aria-hidden="true">+</span>
                    Create Request
                </a>
            <?php endif; ?>

            <a href="list.php" class="maintenance-btn maintenance-btn-secondary">
                View All Requests
                <span aria-hidden="true">→</span>
            </a>
        </div>
    </section>

    <section class="maintenance-overview">
        <div class="maintenance-section-heading">
            <div>
                <h2>Maintenance Overview</h2>
                <p>Current request status at a glance</p>
            </div>
        </div>

        <div class="maintenance-stats">

            <div class="maintenance-stat">
                <div class="maintenance-stat-top">
                    <span class="maintenance-stat-label">
                        <?= $isHousekeeping ? 'My Requests' : 'Total Requests' ?>
                    </span>
                    <span class="maintenance-stat-icon stat-purple" aria-hidden="true">T</span>
                </div>
                <div class="maintenance-stat-value"><?= number_format($stats['total']) ?></div>
                <div class="maintenance-stat-note">Recorded maintenance requests</div>
            </div>

            <div class="maintenance-stat">
                <div class="maintenance-stat-top">
                    <span class="maintenance-stat-label">Open Requests</span>
                    <span class="maintenance-stat-icon stat-orange" aria-hidden="true">O</span>
                </div>
                <div class="maintenance-stat-value"><?= number_format($stats['open']) ?></div>
                <div class="maintenance-stat-note">Open or awaiting work</div>
            </div>

            <div class="maintenance-stat">
                <div class="maintenance-stat-top">
                    <span class="maintenance-stat-label">In Progress</span>
                    <span class="maintenance-stat-icon stat-blue" aria-hidden="true">P</span>
                </div>
                <div class="maintenance-stat-value"><?= number_format($stats['in_progress']) ?></div>
                <div class="maintenance-stat-note">Currently being worked on</div>
            </div>

            <div class="maintenance-stat">
                <div class="maintenance-stat-top">
                    <span class="maintenance-stat-label">Completed</span>
                    <span class="maintenance-stat-icon stat-green" aria-hidden="true">C</span>
                </div>
                <div class="maintenance-stat-value"><?= number_format($stats['completed']) ?></div>
                <div class="maintenance-stat-note">Successfully completed</div>
            </div>

            <div class="maintenance-stat">
                <div class="maintenance-stat-top">
                    <span class="maintenance-stat-label">Overdue</span>
                    <span class="maintenance-stat-icon stat-red" aria-hidden="true">!</span>
                </div>
                <div class="maintenance-stat-value"><?= number_format($stats['overdue']) ?></div>
                <div class="maintenance-stat-note">Past their due date</div>
            </div>

            <?php if ($isManager): ?>
                <div class="maintenance-stat">
                    <div class="maintenance-stat-top">
                        <span class="maintenance-stat-label">Unassigned</span>
                        <span class="maintenance-stat-icon stat-orange" aria-hidden="true">U</span>
                    </div>
                    <div class="maintenance-stat-value"><?= number_format($stats['unassigned']) ?></div>
                    <div class="maintenance-stat-note">Awaiting staff assignment</div>
                </div>
            <?php endif; ?>

            <div class="maintenance-stat">
                <div class="maintenance-stat-top">
                    <span class="maintenance-stat-label">Urgent Requests</span>
                    <span class="maintenance-stat-icon stat-red" aria-hidden="true">!</span>
                </div>
                <div class="maintenance-stat-value"><?= number_format($stats['urgent']) ?></div>
                <div class="maintenance-stat-note">Urgent unresolved issues</div>
            </div>

        </div>
    </section>

    <section class="maintenance-panel">

        <div class="maintenance-panel-header">
            <div class="maintenance-panel-heading">
                <span class="maintenance-panel-heading-mark" aria-hidden="true">M</span>
                <div>
                    <h2><?= $isHousekeeping ? 'My Recent Assignments' : 'Recent Maintenance Requests' ?></h2>
                    <p>Requests prioritized by status, urgency, and creation date</p>
                </div>
            </div>

            <a href="list.php">View all requests <span aria-hidden="true">→</span></a>
        </div>

        <?php if (!empty($recentRequests)): ?>

            <div class="maintenance-table-wrap">
                <table class="maintenance-table">
                    <thead>
                        <tr>
                            <th>Request</th>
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
                            $statusClass = 'status-' . $request['status'];
                            $priorityClass = 'priority-' . $request['priority'];

                            $dueDate = !empty($request['due_at'])
                                ? date('d M Y', strtotime($request['due_at']))
                                : 'Not scheduled';

                            $isOverdue = !empty($request['due_at'])
                                && strtotime($request['due_at']) < time()
                                && !in_array($request['status'], ['completed', 'cancelled'], true);
                        ?>

                        <tr>
                            <td>
                                <span class="maintenance-request-code">
                                    <?= maintenanceEscape($request['request_code']) ?>
                                </span>
                                <span class="maintenance-request-title">
                                    <?= maintenanceEscape($request['title']) ?>
                                </span>
                                <span class="maintenance-muted">
                                    <?= maintenanceEscape($request['category']) ?>
                                </span>
                            </td>

                            <td>
                                <?= !empty($request['room_name'])
                                    ? maintenanceEscape($request['room_name'])
                                    : 'Property-wide' ?>
                            </td>

                            <td>
                                <span class="maintenance-badge <?= maintenanceEscape($priorityClass) ?>">
                                    <?= maintenanceEscape(maintenancePriorityLabel($request['priority'])) ?>
                                </span>
                            </td>

                            <td>
                                <span class="maintenance-badge <?= maintenanceEscape($statusClass) ?>">
                                    <?= maintenanceEscape(maintenanceStatusLabel($request['status'])) ?>
                                </span>
                            </td>

                            <?php if ($isManager): ?>
                                <td>
                                    <?= !empty($request['assigned_name'])
                                        ? maintenanceEscape($request['assigned_name'])
                                        : '<span class="maintenance-muted">Unassigned</span>' ?>
                                </td>
                            <?php endif; ?>

                            <td>
                                <span style="<?= $isOverdue ? 'color:#cb4149;font-weight:800;' : '' ?>">
                                    <?= maintenanceEscape($dueDate) ?>
                                </span>

                                <?php if ($isOverdue): ?>
                                    <div class="maintenance-muted" style="color:#cb4149;">Overdue</div>
                                <?php endif; ?>
                            </td>

                            <td>
                                <a
                                    class="maintenance-view-link"
                                    href="view.php?id=<?= (int)$request['id'] ?>"
                                >
                                    View Details <span aria-hidden="true">→</span>
                                </a>
                            </td>
                        </tr>

                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php else: ?>

            <div class="maintenance-empty">
                <div class="maintenance-empty-icon" aria-hidden="true">M</div>

                <h3>No maintenance requests yet</h3>

                <p>
                    <?= $isHousekeeping
                        ? 'There are currently no maintenance requests assigned to you.'
                        : 'Create your first maintenance request to start tracking hotel repairs.' ?>
                </p>

                <?php if ($isManager): ?>
                    <a href="add.php" class="maintenance-btn maintenance-btn-primary">
                        <span aria-hidden="true">+</span>
                        Create First Request
                    </a>
                <?php endif; ?>
            </div>

        <?php endif; ?>

    </section>

</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>