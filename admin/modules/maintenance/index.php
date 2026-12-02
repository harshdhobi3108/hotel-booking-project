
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
        COALESCE(SUM(assigned_to IS NULL
            AND status NOT IN ('completed', 'cancelled')), 0) AS unassigned_count,
        COALESCE(SUM(priority = 'urgent'
            AND status NOT IN ('completed', 'cancelled')), 0) AS urgent_count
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
    $condition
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
    padding: 24px;
    color: #20243a;
}

.maintenance-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    margin-bottom: 26px;
}

.maintenance-heading h1 {
    font-size: 25px;
    font-weight: 750;
    margin: 0 0 6px;
    color: #20243a;
}

.maintenance-heading p {
    margin: 0;
    color: #777b8d;
    font-size: 14px;
}

.maintenance-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.maintenance-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 11px 17px;
    border-radius: 9px;
    text-decoration: none;
    font-size: 13px;
    font-weight: 650;
    transition: .2s ease;
}

.maintenance-btn-primary {
    background: #51439a;
    color: #fff;
}

.maintenance-btn-primary:hover {
    background: #403477;
    color: #fff;
    transform: translateY(-1px);
}

.maintenance-btn-secondary {
    background: #fff;
    color: #51439a;
    border: 1px solid #e3e0ef;
}

.maintenance-btn-secondary:hover {
    background: #f5f3fc;
    color: #403477;
}

.maintenance-overview {
    margin-bottom: 22px;
}

.maintenance-section-title {
    font-size: 15px;
    font-weight: 750;
    margin: 0 0 15px;
    color: #30344b;
}

.maintenance-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
}

.maintenance-stat {
    background: #fff;
    border: 1px solid #e9e8f0;
    border-radius: 13px;
    padding: 19px;
    min-height: 125px;
    box-shadow: 0 3px 12px rgba(32, 36, 58, .035);
}

.maintenance-stat-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 15px;
}

.maintenance-stat-label {
    color: #777b8d;
    font-size: 12px;
    font-weight: 650;
}

.maintenance-stat-icon {
    width: 35px;
    height: 35px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 10px;
    font-size: 15px;
    font-weight: 750;
}

.stat-purple { background: #f0edfc; color: #6553b0; }
.stat-blue { background: #eaf2ff; color: #3776c5; }
.stat-orange { background: #fff2e5; color: #d78335; }
.stat-green { background: #e9f7ef; color: #329a61; }
.stat-red { background: #fff0f0; color: #d44e55; }

.maintenance-stat-value {
    font-size: 27px;
    font-weight: 800;
    color: #252940;
    line-height: 1;
}

.maintenance-stat-note {
    color: #9295a4;
    font-size: 11px;
    margin-top: 9px;
}

.maintenance-panel {
    background: #fff;
    border: 1px solid #e9e8f0;
    border-radius: 13px;
    box-shadow: 0 3px 12px rgba(32, 36, 58, .035);
    overflow: hidden;
}

.maintenance-panel-header {
    padding: 19px 21px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
    border-bottom: 1px solid #eeedf3;
}

.maintenance-panel-header h2 {
    font-size: 15px;
    font-weight: 750;
    margin: 0;
    color: #30344b;
}

.maintenance-panel-header a {
    color: #6252aa;
    text-decoration: none;
    font-size: 12px;
    font-weight: 700;
}

.maintenance-table-wrap {
    overflow-x: auto;
}

.maintenance-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 760px;
}

.maintenance-table th {
    padding: 13px 17px;
    background: #faf9fc;
    color: #85899a;
    text-align: left;
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: .55px;
    font-weight: 750;
    white-space: nowrap;
}

.maintenance-table td {
    padding: 15px 17px;
    border-top: 1px solid #f0eff4;
    font-size: 12px;
    color: #50546a;
    vertical-align: middle;
}

.maintenance-table tbody tr:hover {
    background: #fcfbff;
}

.maintenance-request-code {
    display: block;
    color: #6553aa;
    font-weight: 750;
    font-size: 11px;
    margin-bottom: 5px;
}

.maintenance-request-title {
    display: block;
    color: #30344b;
    font-weight: 700;
    font-size: 12px;
}

.maintenance-muted {
    color: #9699a7;
    font-size: 11px;
}

.maintenance-badge {
    display: inline-flex;
    align-items: center;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 750;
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
    color: #5e4da5;
    font-weight: 750;
    text-decoration: none;
    white-space: nowrap;
}

.maintenance-view-link:hover {
    text-decoration: underline;
}

.maintenance-empty {
    padding: 48px 20px;
    text-align: center;
}

.maintenance-empty h3 {
    color: #30344b;
    font-size: 15px;
    margin: 12px 0 6px;
}

.maintenance-empty p {
    color: #8a8d9b;
    font-size: 12px;
    margin: 0 0 17px;
}

.maintenance-empty-icon {
    width: 48px;
    height: 48px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 14px;
    background: #f1effb;
    color: #6553aa;
    font-size: 20px;
    font-weight: 800;
}

@media(max-width: 1100px) {
    .maintenance-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media(max-width: 600px) {
    .maintenance-page {
        padding: 15px;
    }

    .maintenance-heading h1 {
        font-size: 21px;
    }

    .maintenance-stats {
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }

    .maintenance-stat {
        padding: 14px;
        min-height: 112px;
    }

    .maintenance-stat-value {
        font-size: 23px;
    }

    .maintenance-actions {
        width: 100%;
    }

    .maintenance-btn {
        flex: 1;
    }
}
</style>

<div class="maintenance-page">

    <div class="maintenance-heading">
        <div>
            <h1>Maintenance Management</h1>
            <p>
                <?= $isHousekeeping
                    ? 'Manage and track your assigned maintenance work.'
                    : 'Monitor maintenance operations, assignments and property repairs.' ?>
            </p>
        </div>

        <div class="maintenance-actions">
            <?php if ($isManager): ?>
                <a href="add.php" class="maintenance-btn maintenance-btn-primary">
                    + Create Request
                </a>
            <?php endif; ?>

            <a href="list.php" class="maintenance-btn maintenance-btn-secondary">
                View All Requests
            </a>
        </div>
    </div>

    <div class="maintenance-overview">
        <h2 class="maintenance-section-title">Maintenance Overview</h2>

        <div class="maintenance-stats">

            <div class="maintenance-stat">
                <div class="maintenance-stat-top">
                    <span class="maintenance-stat-label">
                        <?= $isHousekeeping ? 'My Requests' : 'Total Requests' ?>
                    </span>
                    <span class="maintenance-stat-icon stat-purple">T</span>
                </div>
                <div class="maintenance-stat-value">
                    <?= number_format($stats['total']) ?>
                </div>
                <div class="maintenance-stat-note">Recorded maintenance requests</div>
            </div>

            <div class="maintenance-stat">
                <div class="maintenance-stat-top">
                    <span class="maintenance-stat-label">Open Requests</span>
                    <span class="maintenance-stat-icon stat-orange">O</span>
                </div>
                <div class="maintenance-stat-value">
                    <?= number_format($stats['open']) ?>
                </div>
                <div class="maintenance-stat-note">Open and awaiting work</div>
            </div>

            <div class="maintenance-stat">
                <div class="maintenance-stat-top">
                    <span class="maintenance-stat-label">In Progress</span>
                    <span class="maintenance-stat-icon stat-blue">P</span>
                </div>
                <div class="maintenance-stat-value">
                    <?= number_format($stats['in_progress']) ?>
                </div>
                <div class="maintenance-stat-note">Currently being worked on</div>
            </div>

            <div class="maintenance-stat">
                <div class="maintenance-stat-top">
                    <span class="maintenance-stat-label">Completed</span>
                    <span class="maintenance-stat-icon stat-green">C</span>
                </div>
                <div class="maintenance-stat-value">
                    <?= number_format($stats['completed']) ?>
                </div>
                <div class="maintenance-stat-note">Successfully completed</div>
            </div>

            <div class="maintenance-stat">
                <div class="maintenance-stat-top">
                    <span class="maintenance-stat-label">Overdue</span>
                    <span class="maintenance-stat-icon stat-red">!</span>
                </div>
                <div class="maintenance-stat-value">
                    <?= number_format($stats['overdue']) ?>
                </div>
                <div class="maintenance-stat-note">Past their due date</div>
            </div>

            <?php if ($isManager): ?>
                <div class="maintenance-stat">
                    <div class="maintenance-stat-top">
                        <span class="maintenance-stat-label">Unassigned</span>
                        <span class="maintenance-stat-icon stat-orange">U</span>
                    </div>
                    <div class="maintenance-stat-value">
                        <?= number_format($stats['unassigned']) ?>
                    </div>
                    <div class="maintenance-stat-note">Awaiting staff assignment</div>
                </div>
            <?php endif; ?>

            <div class="maintenance-stat">
                <div class="maintenance-stat-top">
                    <span class="maintenance-stat-label">Urgent Requests</span>
                    <span class="maintenance-stat-icon stat-red">!</span>
                </div>
                <div class="maintenance-stat-value">
                    <?= number_format($stats['urgent']) ?>
                </div>
                <div class="maintenance-stat-note">Urgent unresolved issues</div>
            </div>

        </div>
    </div>

    <div class="maintenance-panel">

        <div class="maintenance-panel-header">
            <h2><?= $isHousekeeping ? 'My Recent Assignments' : 'Recent Maintenance Requests' ?></h2>

            <a href="list.php">View all requests &rarr;</a>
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
                                <span class="maintenance-badge <?= $priorityClass ?>">
                                    <?= maintenancePriorityLabel($request['priority']) ?>
                                </span>
                            </td>

                            <td>
                                <span class="maintenance-badge <?= $statusClass ?>">
                                    <?= maintenanceStatusLabel($request['status']) ?>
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
                                <span style="<?= $isOverdue ? 'color:#cb4149;font-weight:750;' : '' ?>">
                                    <?= maintenanceEscape($dueDate) ?>
                                </span>
                                <?php if ($isOverdue): ?>
                                    <div class="maintenance-muted" style="color:#cb4149;">Overdue</div>
                                <?php endif; ?>
                            </td>

                            <td>
                                <a class="maintenance-view-link"
                                   href="view.php?id=<?= (int)$request['id'] ?>">
                                    View Details &rarr;
                                </a>
                            </td>
                        </tr>

                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php else: ?>

            <div class="maintenance-empty">
                <div class="maintenance-empty-icon">M</div>
                <h3>No maintenance requests yet</h3>
                <p>
                    <?= $isHousekeeping
                        ? 'There are currently no maintenance requests assigned to you.'
                        : 'Create your first maintenance request to start tracking hotel repairs.' ?>
                </p>

                <?php if ($isManager): ?>
                    <a href="add.php" class="maintenance-btn maintenance-btn-primary">
                        + Create First Request
                    </a>
                <?php endif; ?>
            </div>

        <?php endif; ?>

    </div>

</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
