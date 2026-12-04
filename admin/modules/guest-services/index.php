
<?php
date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/../../includes/auth_check.php';

// Reuse HotelLux's existing staff authentication and maintenance permissions.
hotelLuxRequirePermission('maintenance');

$adminId = (int)($_SESSION['admin_id'] ?? 0);
$role = (string)($_SESSION['admin_role'] ?? '');

$isHousekeeping = ($role === 'housekeeping');
$canManage = hotelLuxCanAccess('maintenance_manage');
$canUpdate = $canManage || hotelLuxCanAccess('maintenance_update');

$esc = static function ($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
};

$statusLabels = [
    'pending' => 'Pending',
    'in_progress' => 'In Progress',
    'completed' => 'Completed',
    'cancelled' => 'Cancelled'
];

$typeLabels = [
    'housekeeping' => 'Housekeeping assistance',
    'fresh_towels' => 'Fresh towels',
    'drinking_water' => 'Drinking water',
    'room_amenities' => 'Room amenities',
    'maintenance' => 'Room maintenance',
    'room_cleaning' => 'Room cleaning',
    'reception' => 'Reception assistance',
    'other' => 'Other request'
];

if (empty($_SESSION['guest_service_admin_csrf'])) {
    $_SESSION['guest_service_admin_csrf'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['guest_service_admin_csrf'];

$flash = '';
$error = '';


// ================================================
// LOAD ASSIGNABLE OPERATIONAL STAFF
// ================================================

$staffList = [];

if ($canManage) {
    $staffResult = $conn->query("
        SELECT id, name, role
        FROM admins
        WHERE status = 'active'
        AND role IN ('admin','manager','receptionist','housekeeping')
        ORDER BY FIELD(role,'housekeeping','receptionist','manager','admin'), name
    ");

    if ($staffResult) {
        while ($staff = $staffResult->fetch_assoc()) {
            $staffList[] = $staff;
        }
    }
}


// ================================================
// HANDLE REQUEST ACTIONS
// ================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = (string)($_POST['csrf_token'] ?? '');
    $requestId = filter_var($_POST['request_id'] ?? null, FILTER_VALIDATE_INT);
    $action = (string)($_POST['action'] ?? '');

    if (!hash_equals($csrf, $token)) {

        $error = 'Session verification failed. Refresh the page and try again.';

    } elseif (!$requestId || $requestId <= 0) {

        $error = 'Invalid service request.';

    } else {

        $find = $conn->prepare("
            SELECT id, status, assigned_to
            FROM guest_service_requests
            WHERE id = ?
            LIMIT 1
        ");

        if (!$find) {

            $error = 'Unable to load this request.';

        } else {

            $find->bind_param('i', $requestId);
            $find->execute();

            $current = $find->get_result()->fetch_assoc();

            $find->close();

            if (!$current) {

                $error = 'This request could not be found.';

            } elseif (
                $isHousekeeping &&
                (int)($current['assigned_to'] ?? 0) !== $adminId
            ) {

                http_response_code(403);
                $error = 'You can only update requests assigned to you.';

            } elseif (!$canUpdate) {

                http_response_code(403);
                $error = 'Your staff role does not have permission to update requests.';

            } elseif ($action === 'update') {

                $newStatus = (string)($_POST['status'] ?? $current['status']);

                $staffNote = trim((string)($_POST['staff_note'] ?? ''));

                $resolution = trim((string)($_POST['resolution_message'] ?? ''));

                $allowedStatuses = [
                    'pending',
                    'in_progress',
                    'completed',
                    'cancelled'
                ];

                if (!in_array($newStatus, $allowedStatuses, true)) {

                    $error = 'Select a valid request status.';

                } elseif (
                    mb_strlen($staffNote) > 2000 ||
                    mb_strlen($resolution) > 500
                ) {

                    $error = 'The update note is too long.';

                } elseif ($newStatus === 'completed' && $resolution === '') {

                    $error = 'Add a short customer-facing resolution message before completing the request.';

                } else {

                    $conn->begin_transaction();

                    try {

                        $completedAt = ($newStatus === 'completed')
                            ? date('Y-m-d H:i:s')
                            : null;

                        $update = $conn->prepare("
                            UPDATE guest_service_requests
                            SET
                                status = ?,
                                staff_note = ?,
                                resolution_message = ?,
                                completed_at = ?
                            WHERE id = ?
                        ");

                        if (!$update) {
                            throw new RuntimeException('Unable to prepare request update.');
                        }

                        $update->bind_param(
                            'ssssi',
                            $newStatus,
                            $staffNote,
                            $resolution,
                            $completedAt,
                            $requestId
                        );

                        if (!$update->execute()) {
                            throw new RuntimeException('Unable to save request update.');
                        }

                        $update->close();

                        $historyNote = ($staffNote !== '')
                            ? $staffNote
                            : (($resolution !== '')
                                ? $resolution
                                : 'Request status updated');

                        $history = $conn->prepare("
                            INSERT INTO guest_service_history
                            (
                                request_id,
                                performed_by,
                                action_type,
                                old_status,
                                new_status,
                                note
                            )
                            VALUES (?, ?, 'status_updated', ?, ?, ?)
                        ");

                        if (!$history) {
                            throw new RuntimeException('Unable to prepare request history.');
                        }

                        $oldStatus = (string)$current['status'];

                        $history->bind_param(
                            'iisss',
                            $requestId,
                            $adminId,
                            $oldStatus,
                            $newStatus,
                            $historyNote
                        );

                        if (!$history->execute()) {
                            throw new RuntimeException('Unable to record request history.');
                        }

                        $history->close();

                        $conn->commit();

                        $flash = 'Request ' . (string)$requestId . ' has been updated.';

                    } catch (Throwable $exception) {

                        $conn->rollback();

                        error_log(
                            'HotelLux Guest Service update: ' .
                            $exception->getMessage()
                        );

                        $error = 'The update could not be saved. Please try again.';
                    }
                }
            }
        }
    }


    // ================================================
    // ASSIGN REQUEST
    // ================================================

    if ($action === 'assign' && !$error) {

        if (!$canManage) {

            http_response_code(403);

            $error = 'Only authorised managers can assign service requests.';

        } else {

            $assignee = filter_var(
                $_POST['assigned_to'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$assignee || $assignee <= 0) {

                $error = 'Select an active team member.';

            } else {

                $verify = $conn->prepare("
                    SELECT id
                    FROM admins
                    WHERE id = ?
                    AND status = 'active'
                    AND role IN ('admin','manager','receptionist','housekeeping')
                    LIMIT 1
                ");

                if (!$verify) {

                    $error = 'Unable to verify the selected staff member.';

                } else {

                    $verify->bind_param('i', $assignee);
                    $verify->execute();

                    $validStaff = $verify->get_result()->fetch_assoc();

                    $verify->close();

                    if (!$validStaff) {

                        $error = 'The selected staff member is unavailable.';

                    } else {

                        $assign = $conn->prepare("
                            UPDATE guest_service_requests
                            SET assigned_to = ?
                            WHERE id = ?
                        ");

                        if (!$assign) {

                            $error = 'Unable to assign this request.';

                        } else {

                            $assign->bind_param('ii', $assignee, $requestId);

                            if ($assign->execute()) {

                                $assign->close();

                                $history = $conn->prepare("
                                    INSERT INTO guest_service_history
                                    (
                                        request_id,
                                        performed_by,
                                        action_type,
                                        note
                                    )
                                    VALUES (?, ?, 'assigned', ?)
                                ");

                                if ($history) {

                                    $note = 'Request assigned to staff ID ' . $assignee;

                                    $history->bind_param(
                                        'iis',
                                        $requestId,
                                        $adminId,
                                        $note
                                    );

                                    $history->execute();
                                    $history->close();
                                }

                                $flash = 'Request assigned successfully.';

                            } else {

                                $assign->close();

                                $error = 'Unable to assign this request.';
                            }
                        }
                    }
                }
            }
        }

    } elseif (
        !$error &&
        !in_array($action, ['assign', 'update'], true)
    ) {

        // UPDATE is a valid action too. Do not show a false error after saving.
        $error = 'Invalid request action.';
    }
}


// ================================================
// REQUEST FILTERS
// ================================================

$filter = (string)($_GET['status'] ?? 'all');

$validFilters = [
    'all',
    'pending',
    'in_progress',
    'completed',
    'cancelled'
];

if (!in_array($filter, $validFilters, true)) {
    $filter = 'all';
}

$where = [];
$params = [];
$types = '';

if ($isHousekeeping) {
    $where[] = 'g.assigned_to = ?';
    $params[] = $adminId;
    $types .= 'i';
}

if ($filter !== 'all') {
    $where[] = 'g.status = ?';
    $params[] = $filter;
    $types .= 's';
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';


// ================================================
// FETCH GUEST SERVICE REQUESTS
// ================================================

$sql = "
    SELECT
        g.*,
        u.name AS guest_name,
        u.email AS guest_email,
        r.name AS room_name,
        o.booking_date,
        o.check_out,
        a.name AS assigned_name

    FROM guest_service_requests g

    INNER JOIN users u
        ON u.id = g.user_id

    INNER JOIN rooms r
        ON r.id = g.room_id

    INNER JOIN orders o
        ON o.id = g.order_id

    LEFT JOIN admins a
        ON a.id = g.assigned_to

    $whereSql

    ORDER BY
        FIELD(g.status,'pending','in_progress','completed','cancelled'),
        FIELD(g.priority,'high','normal'),
        g.created_at DESC

    LIMIT 100
";

$stmt = $conn->prepare($sql);

$requests = [];

if ($stmt) {

    if ($types !== '') {

        $bindValues = [$types];

        foreach ($params as $key => &$value) {
            $bindValues[] = &$value;
        }

        call_user_func_array(
            [$stmt, 'bind_param'],
            $bindValues
        );

        unset($value);
    }

    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $requests[] = $row;
    }

    $stmt->close();
}


// ================================================
// DASHBOARD STATISTICS
// ================================================

$statsWhere = $isHousekeeping
    ? 'WHERE assigned_to = ' . $adminId
    : '';

$stats = [
    'total' => 0,
    'pending' => 0,
    'in_progress' => 0,
    'completed' => 0
];

$statsResult = $conn->query("
    SELECT
        COUNT(*) AS total,
        SUM(status = 'pending') AS pending,
        SUM(status = 'in_progress') AS in_progress,
        SUM(status = 'completed') AS completed

    FROM guest_service_requests

    $statsWhere
");

if ($statsResult && $row = $statsResult->fetch_assoc()) {

    foreach ($stats as $key => $value) {
        $stats[$key] = (int)($row[$key] ?? 0);
    }
}


// ================================================
// FILTER COUNTS
// ================================================

$filterCounts = [
    'all' => $stats['total'],
    'pending' => $stats['pending'],
    'in_progress' => $stats['in_progress'],
    'completed' => $stats['completed'],
    'cancelled' => 0
];

$cancelledWhere = $isHousekeeping
    ? 'WHERE assigned_to = ' . $adminId . " AND status = 'cancelled'"
    : "WHERE status = 'cancelled'";

$cancelledResult = $conn->query("
    SELECT COUNT(*) AS total
    FROM guest_service_requests
    $cancelledWhere
");

if ($cancelledResult && $row = $cancelledResult->fetch_assoc()) {
    $filterCounts['cancelled'] = (int)$row['total'];
}

$pageTitle = 'Guest Service Requests';

include __DIR__ . '/../../includes/header.php';
?>

<style>

/* =====================================================
   HOTEL LUX — PREMIUM GUEST SERVICE OPERATIONS
===================================================== */

.gsr-page {
    --gsr-ink: #20243a;
    --gsr-muted: #858ba0;
    --gsr-purple: #7053a4;
    --gsr-purple-dark: #554080;
    --gsr-purple-light: #f3effa;
    --gsr-border: #e9eaf1;
    --gsr-bg: #f6f7fb;
    --gsr-white: #ffffff;

    min-height: 100vh;
    padding: 28px;

    background: var(--gsr-bg);
    color: var(--gsr-ink);

    font-family: inherit;
}

.gsr-page *,
.gsr-page *::before,
.gsr-page *::after {
    box-sizing: border-box;
}

.gsr-container {
    width: 100%;
    max-width: 1550px;
    margin: 0 auto;
}


/* =====================================================
   PAGE HEADER
===================================================== */

.gsr-hero {
    position: relative;
    overflow: hidden;

    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 25px;

    padding: 32px 35px;
    margin-bottom: 24px;

    border: 1px solid #e7e0f2;
    border-radius: 17px;

    background:
        radial-gradient(
            circle at 90% 10%,
            rgba(151, 118, 195, 0.16),
            transparent 32%
        ),
        linear-gradient(
            115deg,
            #f1edf9,
            #fbfaff 70%
        );
}

.gsr-hero-content {
    position: relative;
    z-index: 1;
}

.gsr-kicker {
    display: flex;
    align-items: center;
    gap: 9px;

    color: var(--gsr-purple);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.5px;
    text-transform: uppercase;
}

.gsr-kicker-dot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #9272bd;
}

.gsr-hero h1 {
    margin: 11px 0 7px;

    color: #28243d;
    font-size: 27px;
    font-weight: 800;
    letter-spacing: -0.8px;
    line-height: 1.3;
}

.gsr-hero p {
    max-width: 650px;
    margin: 0;

    color: #818398;
    font-size: 12px;
    line-height: 1.8;
}

.gsr-hero-side {
    position: relative;
    z-index: 1;

    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 9px;

    flex-shrink: 0;
}

.gsr-hero-role {
    display: inline-flex;
    align-items: center;
    gap: 8px;

    padding: 10px 14px;

    border: 1px solid rgba(112, 83, 164, 0.17);
    border-radius: 9px;

    background: rgba(255,255,255,0.65);

    color: #604b88;
    font-size: 10px;
    font-weight: 800;
}

.gsr-hero-date {
    color: #9290a3;
    font-size: 10px;
}


/* =====================================================
   ALERTS
===================================================== */

.gsr-alert {
    display: flex;
    align-items: center;
    gap: 11px;

    padding: 14px 17px;
    margin-bottom: 19px;

    border-radius: 10px;

    font-size: 12px;
    font-weight: 600;
    line-height: 1.6;
}

.gsr-alert-icon {
    width: 28px;
    height: 28px;
    flex-shrink: 0;

    display: flex;
    align-items: center;
    justify-content: center;

    border-radius: 50%;
    font-size: 13px;
    font-weight: 800;
}

.gsr-alert.ok {
    border: 1px solid #d6eadc;
    background: #f0f8f2;
    color: #34764d;
}

.gsr-alert.ok .gsr-alert-icon {
    background: #dcefe1;
    color: #287445;
}

.gsr-alert.bad {
    border: 1px solid #f0d9d9;
    background: #fff5f5;
    color: #a7464e;
}

.gsr-alert.bad .gsr-alert-icon {
    background: #f8e1e2;
    color: #a7464e;
}


/* =====================================================
   KPI CARDS
===================================================== */

.gsr-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 17px;

    margin-bottom: 25px;
}

.gsr-stat {
    position: relative;
    overflow: hidden;

    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 14px;

    min-width: 0;
    padding: 21px;

    border: 1px solid var(--gsr-border);
    border-radius: 13px;

    background: #ffffff;

    box-shadow: 0 3px 12px rgba(30, 36, 65, 0.025);

    transition:
        transform .25s ease,
        box-shadow .25s ease,
        border-color .25s ease;
}

.gsr-stat:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 25px rgba(30, 36, 65, 0.06);
    border-color: #ddd6eb;
}

.gsr-stat-info {
    min-width: 0;
}

.gsr-stat-label {
    display: block;

    color: #858ba0;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: .2px;
}

.gsr-stat strong {
    display: block;
    margin-top: 9px;

    color: #262b42;
    font-size: 29px;
    font-weight: 800;
    line-height: 1;
    letter-spacing: -1px;
}

.gsr-stat-caption {
    display: block;
    margin-top: 9px;

    color: #a0a4b3;
    font-size: 9px;
}

.gsr-stat-icon {
    width: 46px;
    height: 46px;
    flex-shrink: 0;

    display: flex;
    align-items: center;
    justify-content: center;

    border-radius: 12px;
}

.gsr-stat-icon svg {
    width: 21px;
    height: 21px;
}

.gsr-stat.total .gsr-stat-icon {
    color: #7053a4;
    background: #f1ecf9;
}

.gsr-stat.pending .gsr-stat-icon {
    color: #b17b2f;
    background: #fff5e7;
}

.gsr-stat.progress .gsr-stat-icon {
    color: #4978b8;
    background: #edf4ff;
}

.gsr-stat.completed .gsr-stat-icon {
    color: #3a8a61;
    background: #edf7f0;
}


/* =====================================================
   MAIN QUEUE CARD
===================================================== */

.gsr-card {
    overflow: hidden;

    border: 1px solid var(--gsr-border);
    border-radius: 14px;

    background: #ffffff;

    box-shadow: 0 4px 18px rgba(30, 36, 65, 0.025);
}

.gsr-card-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;

    padding: 23px 25px;

    border-bottom: 1px solid #eff0f4;
}

.gsr-card-title {
    min-width: 0;
}

.gsr-card-title h2 {
    margin: 0;

    color: #292d44;
    font-size: 15px;
    font-weight: 800;
    letter-spacing: -.2px;
}

.gsr-card-title p {
    margin: 6px 0 0;

    color: #9296a7;
    font-size: 10px;
    line-height: 1.6;
}


/* =====================================================
   FILTER NAVIGATION
===================================================== */

.gsr-filters {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
}

.gsr-filters a {
    display: inline-flex;
    align-items: center;
    gap: 7px;

    padding: 9px 11px;

    border: 1px solid transparent;
    border-radius: 7px;

    background: #f7f7fa;

    color: #777e91;
    text-decoration: none;

    font-size: 10px;
    font-weight: 700;

    white-space: nowrap;

    transition: all .2s ease;
}

.gsr-filters a:hover {
    background: #f1edf8;
    color: #604b8c;
}

.gsr-filters a.active {
    border-color: #e4dbee;
    background: #f1ecf8;
    color: #634b92;
}

.gsr-filter-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;

    min-width: 19px;
    height: 19px;
    padding: 0 5px;

    border-radius: 5px;
    background: rgba(0,0,0,.045);

    font-size: 9px;
    font-weight: 800;
}

.gsr-filters a.active .gsr-filter-count {
    background: #e2d8f0;
    color: #5b4387;
}


/* =====================================================
   REQUEST LIST
===================================================== */

.gsr-list {
    display: flex;
    flex-direction: column;
}

.gsr-item {
    padding: 24px 25px;

    border-bottom: 1px solid #eff0f4;

    transition: background .2s ease;
}

.gsr-item:last-child {
    border-bottom: 0;
}

.gsr-item:hover {
    background: #fdfdff;
}

.gsr-item-top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 18px;
}

.gsr-item-main {
    min-width: 0;
}

.gsr-code-row {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 9px;
}

.gsr-code {
    color: #7356a5;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: .8px;
}

.gsr-priority {
    display: inline-flex;
    align-items: center;
    gap: 5px;

    padding: 4px 7px;

    border-radius: 5px;

    background: #fff2e9;
    color: #b46c37;

    font-size: 8px;
    font-weight: 800;
    letter-spacing: .4px;
    text-transform: uppercase;
}

.gsr-priority.normal {
    background: #f1f2f6;
    color: #7d8494;
}

.gsr-priority-dot {
    width: 5px;
    height: 5px;
    border-radius: 50%;
    background: currentColor;
}

.gsr-item h3 {
    margin: 9px 0 7px;

    color: #282d43;
    font-size: 15px;
    font-weight: 800;
    letter-spacing: -.2px;
    line-height: 1.45;

    overflow-wrap: anywhere;
}

.gsr-desc {
    max-width: 900px;
    margin: 0;

    color: #7f8799;
    font-size: 11px;
    line-height: 1.85;

    overflow-wrap: anywhere;
}

.gsr-status {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;

    flex-shrink: 0;

    padding: 8px 11px;

    border-radius: 7px;

    font-size: 9px;
    font-weight: 800;
    white-space: nowrap;
    letter-spacing: .2px;
}

.gsr-status::before {
    content: "";
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: currentColor;
}

.gsr-status.pending {
    background: #fff5e7;
    color: #a8752d;
}

.gsr-status.in_progress {
    background: #edf4ff;
    color: #4c78b3;
}

.gsr-status.completed {
    background: #edf7f0;
    color: #368052;
}

.gsr-status.cancelled {
    background: #fff0f0;
    color: #ad5258;
}


/* =====================================================
   REQUEST INFORMATION
===================================================== */

.gsr-meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px 20px;

    margin-top: 17px;
    padding: 13px 15px;

    border: 1px solid #eff0f4;
    border-radius: 9px;

    background: #fafafd;
}

.gsr-meta-item {
    display: flex;
    align-items: center;
    gap: 7px;

    min-width: 0;

    color: #82899b;
    font-size: 10px;
    line-height: 1.5;
}

.gsr-meta-item svg {
    width: 14px;
    height: 14px;
    flex-shrink: 0;
    color: #a08abf;
}

.gsr-meta-item span {
    overflow-wrap: anywhere;
}

.gsr-meta-item strong {
    color: #535b70;
    font-weight: 700;
}

.gsr-assigned-value {
    color: #644b94 !important;
}


/* =====================================================
   ACTION AREA
===================================================== */

.gsr-action-area {
    display: grid;
    grid-template-columns: minmax(0, 1.35fr) minmax(260px, .8fr);
    gap: 13px;

    margin-top: 16px;
}

.gsr-action-panel {
    min-width: 0;
    padding: 17px;

    border: 1px solid #ececf3;
    border-radius: 10px;

    background: #fbfbfd;
}

.gsr-action-heading {
    display: flex;
    align-items: center;
    gap: 9px;

    margin-bottom: 15px;
}

.gsr-action-heading-icon {
    width: 29px;
    height: 29px;
    flex-shrink: 0;

    display: flex;
    align-items: center;
    justify-content: center;

    border-radius: 7px;

    background: #f0ebf8;
    color: #7354a4;
}

.gsr-action-heading-icon svg {
    width: 15px;
    height: 15px;
}

.gsr-action-heading h4 {
    margin: 0;

    color: #41465c;
    font-size: 11px;
    font-weight: 800;
}

.gsr-action-heading p {
    margin: 3px 0 0;

    color: #969bad;
    font-size: 9px;
    line-height: 1.5;
}


/* =====================================================
   FORM FIELDS
===================================================== */

.gsr-form-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 10px;
    align-items: end;
}

.gsr-field {
    min-width: 0;
}

.gsr-field label {
    display: block;
    margin-bottom: 7px;

    color: #71798d;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: .15px;
}

.gsr-field input,
.gsr-field select {
    display: block;

    width: 100%;
    height: 39px;
    padding: 0 11px;

    border: 1px solid #e1e4ec;
    border-radius: 7px;

    outline: none;
    background: #ffffff;

    color: #424a5f;
    font-family: inherit;
    font-size: 10px;
    font-weight: 500;

    transition:
        border-color .2s ease,
        box-shadow .2s ease;
}

.gsr-field input::placeholder {
    color: #b0b4c1;
}

.gsr-field input:focus,
.gsr-field select:focus {
    border-color: #9c82c2;
    box-shadow: 0 0 0 3px rgba(112,83,164,.09);
}

.gsr-field select {
    cursor: pointer;
}


/* =====================================================
   ACTION BUTTONS
===================================================== */

.gsr-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;

    min-height: 39px;
    padding: 0 15px;

    border: 0;
    border-radius: 7px;

    cursor: pointer;

    font-family: inherit;
    font-size: 10px;
    font-weight: 800;

    white-space: nowrap;

    transition:
        transform .2s ease,
        background .2s ease,
        box-shadow .2s ease;
}

.gsr-button:hover {
    transform: translateY(-1px);
}

.gsr-button-primary {
    background: #293951;
    color: #ffffff;

    box-shadow: 0 3px 8px rgba(38,54,79,.12);
}

.gsr-button-primary:hover {
    background: #7053a4;
    box-shadow: 0 5px 12px rgba(112,83,164,.18);
}

.gsr-button-assign {
    width: 100%;
    margin-top: 12px;

    border: 1px solid #dfd6ee;
    background: #f1edf8;
    color: #624a91;
}

.gsr-button-assign:hover {
    border-color: #c9b9df;
    background: #e9e0f4;
}


/* =====================================================
   ASSIGNMENT PANEL
===================================================== */

.gsr-assign-panel {
    display: flex;
    flex-direction: column;
}

.gsr-assign-panel .gsr-field {
    margin-top: auto;
}

.gsr-assign-panel .gsr-field select {
    height: 40px;
}


/* =====================================================
   CUSTOMER RESOLUTION
===================================================== */

.gsr-resolution {
    display: flex;
    align-items: flex-start;
    gap: 11px;

    margin-top: 14px;
    padding: 13px 15px;

    border: 1px solid #dcece1;
    border-radius: 9px;

    background: #f3faf5;
}

.gsr-resolution-icon {
    width: 27px;
    height: 27px;
    flex-shrink: 0;

    display: flex;
    align-items: center;
    justify-content: center;

    border-radius: 7px;
    background: #e0f0e4;
    color: #388454;
}

.gsr-resolution-icon svg {
    width: 15px;
    height: 15px;
}

.gsr-resolution-content {
    min-width: 0;
}

.gsr-resolution-content strong {
    display: block;
    margin-bottom: 4px;

    color: #36764d;
    font-size: 10px;
    font-weight: 800;
}

.gsr-resolution-content p {
    margin: 0;

    color: #63836e;
    font-size: 10px;
    line-height: 1.7;

    overflow-wrap: anywhere;
}


/* =====================================================
   INTERNAL STAFF NOTE — STAFF ONLY
===================================================== */

.gsr-internal-note {
    display: flex;
    align-items: flex-start;
    gap: 11px;

    margin-top: 14px;
    padding: 13px 15px;

    border: 1px solid #e5dcef;
    border-radius: 9px;

    background: #f7f4fb;
}

.gsr-internal-note-icon {
    width: 27px;
    height: 27px;
    flex-shrink: 0;

    display: flex;
    align-items: center;
    justify-content: center;

    border-radius: 7px;
    background: #e9e1f3;
    color: #7053a4;
}

.gsr-internal-note-icon svg {
    width: 15px;
    height: 15px;
}

.gsr-internal-note-content {
    min-width: 0;
}

.gsr-internal-note-content strong {
    display: block;
    margin-bottom: 4px;

    color: #7053a4;
    font-size: 10px;
    font-weight: 800;
}

.gsr-internal-note-content p {
    margin: 0;

    color: #68617a;
    font-size: 10px;
    line-height: 1.7;

    overflow-wrap: anywhere;
}


/* =====================================================
   COMPLETED / READ ONLY
===================================================== */

.gsr-readonly {
    display: inline-flex;
    align-items: center;
    gap: 8px;

    margin-top: 15px;

    color: #9298a7;
    font-size: 10px;
    font-weight: 600;
}

.gsr-readonly svg {
    width: 15px;
    height: 15px;
}


/* =====================================================
   EMPTY STATE
===================================================== */

.gsr-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;

    padding: 65px 20px;
    text-align: center;
}

.gsr-empty-icon {
    width: 58px;
    height: 58px;

    display: flex;
    align-items: center;
    justify-content: center;

    margin-bottom: 17px;

    border: 1px solid #e9e2f2;
    border-radius: 16px;

    background: #f5f1fa;
    color: #8065ad;
}

.gsr-empty-icon svg {
    width: 25px;
    height: 25px;
}

.gsr-empty h3 {
    margin: 0 0 7px;

    color: #3a4055;
    font-size: 14px;
    font-weight: 800;
}

.gsr-empty p {
    max-width: 340px;
    margin: 0;

    color: #9298a8;
    font-size: 11px;
    line-height: 1.8;
}


/* =====================================================
   RESPONSIVE — TABLET
===================================================== */

@media (max-width: 1150px) {

    .gsr-page {
        padding: 22px;
    }

    .gsr-stats {
        gap: 12px;
    }

    .gsr-stat {
        padding: 17px;
    }

    .gsr-card-head {
        align-items: flex-start;
        flex-direction: column;
    }

    .gsr-action-area {
        grid-template-columns: 1fr;
    }

    .gsr-assign-panel {
        display: block;
    }

    .gsr-assign-panel .gsr-field {
        margin-top: 0;
    }

}


/* =====================================================
   RESPONSIVE — MOBILE / SMALL TABLET
===================================================== */

@media (max-width: 700px) {

    .gsr-page {
        padding: 15px;
    }

    .gsr-hero {
        padding: 23px 20px;
        align-items: flex-start;
        flex-direction: column;
        gap: 17px;
    }

    .gsr-hero h1 {
        font-size: 23px;
    }

    .gsr-hero-side {
        align-items: flex-start;
    }

    .gsr-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }

    .gsr-stat {
        padding: 15px;
    }

    .gsr-stat strong {
        font-size: 25px;
    }

    .gsr-stat-icon {
        width: 39px;
        height: 39px;
    }

    .gsr-card-head {
        padding: 19px;
    }

    .gsr-filters {
        width: 100%;
        overflow-x: auto;
        flex-wrap: nowrap;
        padding-bottom: 4px;
    }

    .gsr-filters a {
        flex-shrink: 0;
    }

    .gsr-item {
        padding: 19px;
    }

    .gsr-item-top {
        gap: 10px;
    }

    .gsr-item h3 {
        font-size: 14px;
    }

    .gsr-meta {
        gap: 11px 15px;
        padding: 12px;
    }

    .gsr-action-area {
        gap: 11px;
    }

    .gsr-form-grid {
        grid-template-columns: 1fr;
        gap: 12px;
    }

    .gsr-button-primary {
        width: 100%;
    }

}


/* =====================================================
   RESPONSIVE — VERY SMALL MOBILE
===================================================== */

@media (max-width: 390px) {

    .gsr-page {
        padding: 11px;
    }

    .gsr-stats {
        gap: 8px;
    }

    .gsr-stat {
        padding: 12px;
    }

    .gsr-stat-label {
        font-size: 9px;
    }

    .gsr-stat strong {
        font-size: 23px;
    }

    .gsr-stat-icon {
        width: 33px;
        height: 33px;
    }

    .gsr-stat-icon svg {
        width: 17px;
        height: 17px;
    }

    .gsr-item-top {
        flex-direction: column;
    }

    .gsr-status {
        align-self: flex-start;
    }

    .gsr-meta {
        display: grid;
        grid-template-columns: 1fr;
    }

    .gsr-action-panel {
        padding: 13px;
    }

}


/* =====================================================
   ACCESSIBILITY
===================================================== */

@media (prefers-reduced-motion: reduce) {

    .gsr-page *,
    .gsr-page *::before,
    .gsr-page *::after {
        scroll-behavior: auto !important;
        transition: none !important;
        animation: none !important;
    }

}

</style>


<!-- =====================================================
     PAGE CONTENT
===================================================== -->

<div class="gsr-page">

    <div class="gsr-container">


        <!-- PAGE HEADER -->

        <section class="gsr-hero">

            <div class="gsr-hero-content">

                <div class="gsr-kicker">
                    <span class="gsr-kicker-dot"></span>
                    Hotel Operations / Guest Experience
                </div>

                <h1>Guest Service Requests</h1>

                <p>
                    Manage guest assistance requests, coordinate your
                    operational team and deliver an exceptional guest experience.
                </p>

            </div>


            <div class="gsr-hero-side">

                <div class="gsr-hero-role">
                    <span class="gsr-kicker-dot"></span>

                    <?= $esc(ucwords(str_replace('_', ' ', $role))) ?>
                    Workspace
                </div>

                <div class="gsr-hero-date">
                    <?= $esc(date('l, d F Y')) ?>
                </div>

            </div>

        </section>


        <!-- ALERTS -->

        <?php if ($flash): ?>

            <div class="gsr-alert ok" role="status">

                <span class="gsr-alert-icon">✓</span>

                <span><?= $esc($flash) ?></span>

            </div>

        <?php endif; ?>


        <?php if ($error): ?>

            <div class="gsr-alert bad" role="alert">

                <span class="gsr-alert-icon">!</span>

                <span><?= $esc($error) ?></span>

            </div>

        <?php endif; ?>


        <!-- STATISTICS -->

        <section class="gsr-stats">


            <!-- TOTAL -->

            <div class="gsr-stat total">

                <div class="gsr-stat-info">

                    <span class="gsr-stat-label">
                        Total Requests
                    </span>

                    <strong><?= number_format($stats['total']) ?></strong>

                    <span class="gsr-stat-caption">
                        All service requests
                    </span>

                </div>

                <div class="gsr-stat-icon">

                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="1.8"
                         stroke-linecap="round" stroke-linejoin="round">

                        <path d="M8 6h13M8 12h13M8 18h13"/>
                        <path d="M3 6h.01M3 12h.01M3 18h.01"/>

                    </svg>

                </div>

            </div>


            <!-- PENDING -->

            <div class="gsr-stat pending">

                <div class="gsr-stat-info">

                    <span class="gsr-stat-label">
                        Pending Requests
                    </span>

                    <strong><?= number_format($stats['pending']) ?></strong>

                    <span class="gsr-stat-caption">
                        Awaiting attention
                    </span>

                </div>

                <div class="gsr-stat-icon">

                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="1.8"
                         stroke-linecap="round" stroke-linejoin="round">

                        <circle cx="12" cy="12" r="9"/>
                        <path d="M12 7v5l3 2"/>

                    </svg>

                </div>

            </div>


            <!-- IN PROGRESS -->

            <div class="gsr-stat progress">

                <div class="gsr-stat-info">

                    <span class="gsr-stat-label">
                        In Progress
                    </span>

                    <strong><?= number_format($stats['in_progress']) ?></strong>

                    <span class="gsr-stat-caption">
                        Currently being handled
                    </span>

                </div>

                <div class="gsr-stat-icon">

                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="1.8"
                         stroke-linecap="round" stroke-linejoin="round">

                        <path d="M12 3v3M12 18v3M3 12h3M18 12h3"/>
                        <circle cx="12" cy="12" r="7"/>
                        <path d="m10 12 1.5 1.5L14.5 10"/>

                    </svg>

                </div>

            </div>


            <!-- COMPLETED -->

            <div class="gsr-stat completed">

                <div class="gsr-stat-info">

                    <span class="gsr-stat-label">
                        Completed
                    </span>

                    <strong><?= number_format($stats['completed']) ?></strong>

                    <span class="gsr-stat-caption">
                        Successfully resolved
                    </span>

                </div>

                <div class="gsr-stat-icon">

                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="1.8"
                         stroke-linecap="round" stroke-linejoin="round">

                        <circle cx="12" cy="12" r="9"/>
                        <path d="m8 12 2.5 2.5L16 9"/>

                    </svg>

                </div>

            </div>

        </section>


        <!-- REQUEST QUEUE -->

        <section class="gsr-card">


            <!-- QUEUE HEADER -->

            <div class="gsr-card-head">

                <div class="gsr-card-title">

                    <h2>Service Request Queue</h2>

                    <p>
                        <?= $isHousekeeping
                            ? 'Requests assigned to your account'
                            : 'Review and manage guest requests across the property'
                        ?>
                    </p>

                </div>


                <!-- FILTERS -->

                <nav class="gsr-filters" aria-label="Filter requests">

                    <?php

                    $filterLabels = [
                        'all' => 'All',
                        'pending' => 'Pending',
                        'in_progress' => 'In Progress',
                        'completed' => 'Completed',
                        'cancelled' => 'Cancelled'
                    ];

                    foreach ($filterLabels as $key => $label):

                    ?>

                        <a
                            class="<?= $filter === $key ? 'active' : '' ?>"
                            href="?status=<?= $esc($key) ?>"
                            <?= $filter === $key ? 'aria-current="page"' : '' ?>
                        >

                            <?= $esc($label) ?>

                            <span class="gsr-filter-count">
                                <?= number_format($filterCounts[$key]) ?>
                            </span>

                        </a>

                    <?php endforeach; ?>

                </nav>

            </div>


            <!-- REQUEST LIST -->

            <div class="gsr-list">


                <?php if (!$requests): ?>

                    <div class="gsr-empty">

                        <div class="gsr-empty-icon">

                            <svg viewBox="0 0 24 24" fill="none"
                                 stroke="currentColor" stroke-width="1.7"
                                 stroke-linecap="round" stroke-linejoin="round">

                                <rect x="4" y="3" width="16" height="18" rx="2"/>
                                <path d="M8 8h8M8 12h8M8 16h4"/>

                            </svg>

                        </div>

                        <h3>No Service Requests Found</h3>

                        <p>
                            There are currently no requests matching this filter.
                            New guest requests will appear here automatically.
                        </p>

                    </div>

                <?php endif; ?>


                <?php foreach ($requests as $request): ?>

                    <?php

                    $requestId = (int)$request['id'];

                    $requestStatus = (string)$request['status'];

                    $requestPriority = (string)($request['priority'] ?? 'normal');

                    $isClosed = in_array(
                        $requestStatus,
                        ['completed', 'cancelled'],
                        true
                    );

                    $createdAt = !empty($request['created_at'])
                        ? strtotime($request['created_at'])
                        : false;

                    ?>


                    <article class="gsr-item">


                        <!-- REQUEST HEADER -->

                        <div class="gsr-item-top">

                            <div class="gsr-item-main">

                                <div class="gsr-code-row">

                                    <span class="gsr-code">
                                        <?= $esc($request['request_code']) ?>
                                    </span>

                                    <span class="gsr-priority <?= $requestPriority === 'high' ? '' : 'normal' ?>">

                                        <span class="gsr-priority-dot"></span>

                                        <?= $esc(ucfirst($requestPriority)) ?> Priority

                                    </span>

                                </div>


                                <h3><?= $esc($request['title']) ?></h3>


                                <p class="gsr-desc">
                                    <?= nl2br($esc($request['description'])) ?>
                                </p>

                            </div>


                            <span class="gsr-status <?= $esc($requestStatus) ?>">

                                <?= $esc(
                                    $statusLabels[$requestStatus] ?? $requestStatus
                                ) ?>

                            </span>

                        </div>


                        <!-- REQUEST DETAILS -->

                        <div class="gsr-meta">


                            <!-- GUEST -->

                            <div class="gsr-meta-item">

                                <svg viewBox="0 0 24 24" fill="none"
                                     stroke="currentColor" stroke-width="1.8"
                                     stroke-linecap="round" stroke-linejoin="round">

                                    <circle cx="12" cy="8" r="4"/>
                                    <path d="M5 21v-2a7 7 0 0 1 14 0v2"/>

                                </svg>

                                <span>
                                    <strong>Guest:</strong>
                                    <?= $esc($request['guest_name']) ?>
                                </span>

                            </div>


                            <!-- EMAIL -->

                            <div class="gsr-meta-item">

                                <svg viewBox="0 0 24 24" fill="none"
                                     stroke="currentColor" stroke-width="1.8"
                                     stroke-linecap="round" stroke-linejoin="round">

                                    <rect x="3" y="5" width="18" height="14" rx="2"/>
                                    <path d="m3 7 9 6 9-6"/>

                                </svg>

                                <span>
                                    <?= $esc($request['guest_email']) ?>
                                </span>

                            </div>


                            <!-- ROOM -->

                            <div class="gsr-meta-item">

                                <svg viewBox="0 0 24 24" fill="none"
                                     stroke="currentColor" stroke-width="1.8"
                                     stroke-linecap="round" stroke-linejoin="round">

                                    <path d="M3 21V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v16"/>
                                    <path d="M3 14h18M7 14v-3h4v3M15 14v-3h4v3"/>

                                </svg>

                                <span>
                                    <strong>Room:</strong>
                                    <?= $esc($request['room_name']) ?>
                                </span>

                            </div>


                            <!-- SERVICE TYPE -->

                            <div class="gsr-meta-item">

                                <svg viewBox="0 0 24 24" fill="none"
                                     stroke="currentColor" stroke-width="1.8"
                                     stroke-linecap="round" stroke-linejoin="round">

                                    <path d="M12 3v18M3 12h18"/>
                                    <circle cx="12" cy="12" r="8"/>

                                </svg>

                                <span>
                                    <?= $esc(
                                        $typeLabels[$request['service_type']]
                                        ?? 'Guest request'
                                    ) ?>
                                </span>

                            </div>


                            <!-- CREATED DATE -->

                            <div class="gsr-meta-item">

                                <svg viewBox="0 0 24 24" fill="none"
                                     stroke="currentColor" stroke-width="1.8"
                                     stroke-linecap="round" stroke-linejoin="round">

                                    <rect x="3" y="5" width="18" height="16" rx="2"/>
                                    <path d="M16 3v4M8 3v4M3 11h18"/>

                                </svg>

                                <span>
                                    <?= $createdAt
                                        ? $esc(date('d M Y, h:i A', $createdAt))
                                        : 'Date unavailable'
                                    ?>
                                </span>

                            </div>


                            <!-- ASSIGNED STAFF -->

                            <div class="gsr-meta-item">

                                <svg viewBox="0 0 24 24" fill="none"
                                     stroke="currentColor" stroke-width="1.8"
                                     stroke-linecap="round" stroke-linejoin="round">

                                    <circle cx="12" cy="8" r="4"/>
                                    <path d="M5 21v-2a7 7 0 0 1 14 0v2"/>

                                </svg>

                                <span>
                                    <strong>Assigned:</strong>

                                    <strong class="gsr-assigned-value">
                                        <?= $esc(
                                            $request['assigned_name']
                                            ?: 'Unassigned'
                                        ) ?>
                                    </strong>
                                </span>

                            </div>

                        </div>


                        <!-- INTERNAL STAFF NOTE — VISIBLE TO AUTHORISED STAFF ONLY -->

                        <?php if (!empty($request['staff_note'])): ?>

                            <div class="gsr-internal-note">

                                <span class="gsr-internal-note-icon">

                                    <svg viewBox="0 0 24 24" fill="none"
                                         stroke="currentColor" stroke-width="2"
                                         stroke-linecap="round" stroke-linejoin="round">

                                        <path d="M12 20h9"/>
                                        <path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L9 17l-4 1 1-4Z"/>

                                    </svg>

                                </span>

                                <div class="gsr-internal-note-content">

                                    <strong>
                                        Internal Staff Note — Staff Only
                                    </strong>

                                    <p>
                                        <?= nl2br($esc($request['staff_note'])) ?>
                                    </p>

                                </div>

                            </div>

                        <?php endif; ?>


                        <!-- ACTION PANELS -->

                        <?php if (
                            !$isClosed &&
                            ($canUpdate || $canManage)
                        ): ?>

                            <div class="gsr-action-area">


                                <!-- UPDATE REQUEST -->

                                <?php if ($canUpdate): ?>

                                    <div class="gsr-action-panel">

                                        <div class="gsr-action-heading">

                                            <span class="gsr-action-heading-icon">

                                                <svg viewBox="0 0 24 24" fill="none"
                                                     stroke="currentColor" stroke-width="1.8"
                                                     stroke-linecap="round"
                                                     stroke-linejoin="round">

                                                    <path d="M12 20h9"/>
                                                    <path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L9 17l-4 1 1-4Z"/>

                                                </svg>

                                            </span>

                                            <div>

                                                <h4>Update Request</h4>

                                                <p>
                                                    Change status and record service progress
                                                </p>

                                            </div>

                                        </div>


                                        <form method="post">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= $esc($csrf) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="request_id"
                                                value="<?= $requestId ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="update"
                                            >


                                            <div class="gsr-form-grid">


                                                <!-- STATUS -->

                                                <div class="gsr-field">

                                                    <label for="gsr-status-<?= $requestId ?>">
                                                        Request Status
                                                    </label>

                                                    <select
                                                        id="gsr-status-<?= $requestId ?>"
                                                        name="status"
                                                        required
                                                    >

                                                        <?php foreach ($statusLabels as $key => $label): ?>

                                                            <option
                                                                value="<?= $esc($key) ?>"
                                                                <?= $requestStatus === $key ? 'selected' : '' ?>
                                                            >
                                                                <?= $esc($label) ?>
                                                            </option>

                                                        <?php endforeach; ?>

                                                    </select>

                                                </div>


                                                <!-- INTERNAL NOTE -->

                                                <div class="gsr-field">

                                                    <label for="gsr-note-<?= $requestId ?>">
                                                        Internal Staff Note
                                                    </label>

                                                    <input
                                                        id="gsr-note-<?= $requestId ?>"
                                                        name="staff_note"
                                                        type="text"
                                                        maxlength="2000"
                                                        value="<?= $esc($request['staff_note'] ?? '') ?>"
                                                        placeholder="Internal note (optional)"
                                                    >

                                                </div>


                                                <!-- CUSTOMER RESOLUTION -->

                                                <div class="gsr-field">

                                                    <label for="gsr-resolution-<?= $requestId ?>">
                                                        Customer Resolution
                                                    </label>

                                                    <input
                                                        id="gsr-resolution-<?= $requestId ?>"
                                                        name="resolution_message"
                                                        type="text"
                                                        maxlength="500"
                                                        value="<?= $esc($request['resolution_message']) ?>"
                                                        placeholder="e.g. Fresh towels delivered"
                                                    >

                                                </div>


                                                <button
                                                    type="submit"
                                                    class="gsr-button gsr-button-primary"
                                                >

                                                    Save Update

                                                    <svg width="14" height="14"
                                                         viewBox="0 0 24 24" fill="none"
                                                         stroke="currentColor" stroke-width="2"
                                                         stroke-linecap="round"
                                                         stroke-linejoin="round">

                                                        <path d="M5 12h14M12 5l7 7-7 7"/>

                                                    </svg>

                                                </button>

                                            </div>

                                        </form>

                                    </div>

                                <?php endif; ?>


                                <!-- ASSIGN STAFF -->

                                <?php if ($canManage): ?>

                                    <div class="gsr-action-panel gsr-assign-panel">

                                        <div class="gsr-action-heading">

                                            <span class="gsr-action-heading-icon">

                                                <svg viewBox="0 0 24 24" fill="none"
                                                     stroke="currentColor" stroke-width="1.8"
                                                     stroke-linecap="round"
                                                     stroke-linejoin="round">

                                                    <circle cx="9" cy="8" r="4"/>
                                                    <path d="M3 21v-2a6 6 0 0 1 12 0v2"/>
                                                    <path d="M16 11h5M18.5 8.5v5"/>

                                                </svg>

                                            </span>

                                            <div>

                                                <h4>Team Assignment</h4>

                                                <p>
                                                    Allocate this request to an operational team member
                                                </p>

                                            </div>

                                        </div>


                                        <form method="post">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= $esc($csrf) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="request_id"
                                                value="<?= $requestId ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="assign"
                                            >


                                            <div class="gsr-field">

                                                <label for="gsr-assignee-<?= $requestId ?>">
                                                    Assign To
                                                </label>

                                                <select
                                                    id="gsr-assignee-<?= $requestId ?>"
                                                    name="assigned_to"
                                                    required
                                                >

                                                    <option value="">
                                                        Select team member
                                                    </option>

                                                    <?php foreach ($staffList as $member): ?>

                                                        <option
                                                            value="<?= (int)$member['id'] ?>"
                                                            <?= (int)$request['assigned_to'] === (int)$member['id'] ? 'selected' : '' ?>
                                                        >

                                                            <?= $esc($member['name']) ?>
                                                            ·
                                                            <?= $esc(ucfirst($member['role'])) ?>

                                                        </option>

                                                    <?php endforeach; ?>

                                                </select>

                                            </div>


                                            <button
                                                type="submit"
                                                class="gsr-button gsr-button-assign"
                                            >

                                                Assign Request

                                                <svg width="14" height="14"
                                                     viewBox="0 0 24 24" fill="none"
                                                     stroke="currentColor" stroke-width="1.8"
                                                     stroke-linecap="round"
                                                     stroke-linejoin="round">

                                                    <path d="M5 12h14M12 5l7 7-7 7"/>

                                                </svg>

                                            </button>

                                        </form>

                                    </div>

                                <?php endif; ?>


                            </div>

                        <?php endif; ?>


                        <!-- COMPLETED CUSTOMER RESOLUTION -->

                        <?php if (
                            !empty($request['resolution_message']) &&
                            $requestStatus === 'completed'
                        ): ?>

                            <div class="gsr-resolution">

                                <span class="gsr-resolution-icon">

                                    <svg viewBox="0 0 24 24" fill="none"
                                         stroke="currentColor" stroke-width="2"
                                         stroke-linecap="round" stroke-linejoin="round">

                                        <path d="m5 12 4 4L19 6"/>

                                    </svg>

                                </span>

                                <div class="gsr-resolution-content">

                                    <strong>
                                        Customer-facing Resolution
                                    </strong>

                                    <p>
                                        <?= $esc($request['resolution_message']) ?>
                                    </p>

                                </div>

                            </div>

                        <?php endif; ?>


                        <!-- CLOSED REQUEST NOTICE -->

                        <?php if ($isClosed): ?>

                            <div class="gsr-readonly">

                                <svg viewBox="0 0 24 24" fill="none"
                                     stroke="currentColor" stroke-width="1.8"
                                     stroke-linecap="round" stroke-linejoin="round">

                                    <rect x="4" y="10" width="16" height="11" rx="2"/>
                                    <path d="M8 10V7a4 4 0 0 1 8 0v3"/>

                                </svg>

                                This request is closed and can no longer be modified.

                            </div>

                        <?php endif; ?>


                    </article>

                <?php endforeach; ?>


            </div>

        </section>

    </div>

</div>


<?php include __DIR__ . '/../../includes/footer.php'; ?>
