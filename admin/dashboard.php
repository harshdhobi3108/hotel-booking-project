
<?php
/* =========================================================
   HOTEL LUX - PROFESSIONAL ROLE-BASED DASHBOARD
   Timezone, Authentication & Database
========================================================= */

date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/includes/auth_check.php';

hotelLuxRequirePermission('dashboard');

require_once __DIR__ . '/includes/db.php';

/* =========================================================
   STAFF INFORMATION
========================================================= */

$adminId = (int)($_SESSION['admin_id'] ?? 0);
$adminName = $_SESSION['admin_name'] ?? 'Staff';
$adminRole = $_SESSION['admin_role'] ?? 'admin';

$roleLabels = [
    'admin'        => 'Administrator',
    'manager'      => 'Hotel Manager',
    'receptionist' => 'Receptionist',
    'housekeeping' => 'Housekeeping Staff',
    'accountant'   => 'Accountant'
];

$adminRoleLabel = $roleLabels[$adminRole] ?? 'Staff';

$isAdmin = $adminRole === 'admin';
$isManager = $adminRole === 'manager';
$isReceptionist = $adminRole === 'receptionist';
$isHousekeeping = $adminRole === 'housekeeping';
$isAccountant = $adminRole === 'accountant';

$isManagement = $isAdmin || $isManager;

/* =========================================================
   PERMISSIONS
========================================================= */

$canViewRooms = hotelLuxCanAccess('rooms');
$canViewAvailability = hotelLuxCanAccess('availability');
$canViewBookings = hotelLuxCanAccess('bookings');
$canViewCustomers = hotelLuxCanAccess('customers');
$canViewRevenue = hotelLuxCanAccess('revenue');
$canViewCalendar = hotelLuxCanAccess('calendar');
$canViewStaff = hotelLuxCanAccess('staff');

$canManageMaintenance = hotelLuxCanAccess('maintenance_manage');
$canUpdateMaintenance = hotelLuxCanAccess('maintenance_update');

/*
   Different permission maps may use different names for
   the receptionist's maintenance reporting permission.

   Only an explicitly granted permission enables reporting.
*/

$canReportMaintenance =
    hotelLuxCanAccess('maintenance_create') ||
    hotelLuxCanAccess('maintenance_report');

$canViewMaintenance =
    $canManageMaintenance ||
    $canUpdateMaintenance ||
    $canReportMaintenance;

/* =========================================================
   HELPER FUNCTIONS
========================================================= */

if (!function_exists('dashValue')) {
    function dashValue($conn, $sql, $field = 'total')
    {
        $result = $conn->query($sql);

        if (!$result) {
            error_log('HotelLux dashboard SQL error: ' . $conn->error);
            return 0;
        }

        $row = $result->fetch_assoc();

        return $row[$field] ?? 0;
    }
}

if (!function_exists('dashRows')) {
    function dashRows($conn, $sql)
    {
        $rows = [];

        $result = $conn->query($sql);

        if (!$result) {
            error_log('HotelLux dashboard SQL error: ' . $conn->error);
            return $rows;
        }

        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }

        return $rows;
    }
}

if (!function_exists('money')) {
    function money($value)
    {
        return '₹' . number_format((float)$value, 2);
    }
}

if (!function_exists('dashEscape')) {
    function dashEscape($value)
    {
        return htmlspecialchars(
            (string)($value ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

if (!function_exists('dashDate')) {
    function dashDate($value, $format = 'd M Y')
    {
        if (empty($value)) {
            return '—';
        }

        $timestamp = strtotime($value);

        return $timestamp ? date($format, $timestamp) : '—';
    }
}

if (!function_exists('dashStatusClass')) {
    function dashStatusClass($status)
    {
        $status = strtolower(trim((string)$status));

        $allowed = [
            'open',
            'assigned',
            'in_progress',
            'on_hold',
            'completed',
            'cancelled',
            'confirmed',
            'pending',
            'expired'
        ];

        return in_array($status, $allowed, true)
            ? $status
            : 'other';
    }
}

/* =========================================================
   DATE & GREETING
========================================================= */

$now = new DateTimeImmutable(
    'now',
    new DateTimeZone('Asia/Kolkata')
);

$hour = (int)$now->format('G');

if ($hour < 12) {
    $greeting = 'Good morning';
} elseif ($hour < 17) {
    $greeting = 'Good afternoon';
} else {
    $greeting = 'Good evening';
}

$today = $now->format('Y-m-d');
$monthStart = $now->format('Y-m-01');
$chartStart = $now->modify('-6 days')->format('Y-m-d');

$formattedDate = $now->format('l, d F Y');

/* =========================================================
   DEFAULT METRICS
========================================================= */

$totalCustomers = 0;

$totalRooms = 0;
$availableRooms = 0;

$totalOrders = 0;
$confirmedOrders = 0;
$pendingOrders = 0;
$cancelledOrders = 0;
$expiredOrders = 0;

$totalRevenue = 0;
$todayRevenue = 0;
$monthRevenue = 0;
$totalPayments = 0;

$totalMaintenance = 0;
$openMaintenance = 0;
$assignedMaintenance = 0;
$inProgressMaintenance = 0;
$onHoldMaintenance = 0;
$completedMaintenance = 0;
$overdueMaintenance = 0;
$urgentMaintenance = 0;

$myReportedMaintenance = 0;
$myAssignedMaintenance = 0;
$myOpenMaintenance = 0;
$myInProgressMaintenance = 0;
$myCompletedMaintenance = 0;

$maintenanceEstimatedCost = 0;
$maintenanceActualCost = 0;

$recentBookings = [];
$recentMaintenance = [];

$chartLabels = [];
$chartValues = [];

/* =========================================================
   CUSTOMER METRICS
========================================================= */

if ($canViewCustomers) {

    $totalCustomers = (int)dashValue(
        $conn,
        "SELECT COUNT(*) AS total FROM users"
    );
}

/* =========================================================
   ROOM METRICS
========================================================= */

/*
   Housekeeping needs a basic room overview even when
   it does not have permission to manage rooms.

   This query exposes only aggregate room counts.
*/

$shouldLoadRoomOverview =
    $canViewRooms ||
    $canViewAvailability ||
    $isHousekeeping ||
    $isManagement;

if ($shouldLoadRoomOverview) {

    $totalRooms = (int)dashValue(
        $conn,
        "SELECT COUNT(*) AS total FROM rooms"
    );

    $availableRooms = (int)dashValue(
        $conn,
        "
        SELECT COUNT(*) AS total

        FROM rooms r

        WHERE LOWER(TRIM(COALESCE(r.status, ''))) IN (
            'available',
            'booked'
        )

        AND NOT EXISTS (

            SELECT 1

            FROM orders o

            WHERE o.room_id = r.id

              AND o.booking_date <= '$today'
              AND o.check_out > '$today'

              AND (
                  LOWER(TRIM(COALESCE(o.booking_status, ''))) = 'confirmed'

                  OR (

                      LOWER(TRIM(COALESCE(o.booking_status, ''))) = 'pending'

                      AND o.created_at >= DATE_SUB(
                          NOW(),
                          INTERVAL 15 MINUTE
                      )
                  )
              )
        )
        "
    );
}

$availabilityPercentage = $totalRooms > 0
    ? round(($availableRooms / $totalRooms) * 100)
    : 0;

/* =========================================================
   BOOKING METRICS
========================================================= */

if ($canViewBookings) {

    $totalOrders = (int)dashValue(
        $conn,
        "SELECT COUNT(*) AS total FROM orders"
    );

    $confirmedOrders = (int)dashValue(
        $conn,
        "
        SELECT COUNT(*) AS total
        FROM orders
        WHERE LOWER(TRIM(COALESCE(booking_status, ''))) = 'confirmed'
        "
    );

    $pendingOrders = (int)dashValue(
        $conn,
        "
        SELECT COUNT(*) AS total
        FROM orders
        WHERE LOWER(TRIM(COALESCE(booking_status, ''))) = 'pending'
          AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
        "
    );

    $cancelledOrders = (int)dashValue(
        $conn,
        "
        SELECT COUNT(*) AS total
        FROM orders
        WHERE LOWER(TRIM(COALESCE(booking_status, ''))) = 'cancelled'
        "
    );

    $expiredOrders = (int)dashValue(
        $conn,
        "
        SELECT COUNT(*) AS total
        FROM orders
        WHERE
            LOWER(TRIM(COALESCE(booking_status, ''))) = 'expired'

            OR (
                LOWER(TRIM(COALESCE(booking_status, ''))) = 'pending'
                AND created_at < DATE_SUB(NOW(), INTERVAL 15 MINUTE)
            )
        "
    );
}

/* =========================================================
   REVENUE METRICS
========================================================= */

if ($canViewRevenue) {

    $totalRevenue = (float)dashValue(
        $conn,
        "
        SELECT COALESCE(SUM(amount), 0) AS total
        FROM payments
        WHERE LOWER(TRIM(payment_status)) = 'paid'
        "
    );

    $todayRevenue = (float)dashValue(
        $conn,
        "
        SELECT COALESCE(SUM(amount), 0) AS total
        FROM payments
        WHERE LOWER(TRIM(payment_status)) = 'paid'
          AND DATE(created_at) = '$today'
        "
    );

    $monthRevenue = (float)dashValue(
        $conn,
        "
        SELECT COALESCE(SUM(amount), 0) AS total
        FROM payments
        WHERE LOWER(TRIM(payment_status)) = 'paid'
          AND DATE(created_at) >= '$monthStart'
        "
    );

    $totalPayments = (int)dashValue(
        $conn,
        "
        SELECT COUNT(*) AS total
        FROM payments
        WHERE LOWER(TRIM(payment_status)) = 'paid'
        "
    );

    $chartSql = "
        SELECT
            DATE(created_at) AS payment_date,
            COALESCE(SUM(amount), 0) AS daily_total

        FROM payments

        WHERE LOWER(TRIM(payment_status)) = 'paid'
          AND DATE(created_at) >= '$chartStart'
          AND DATE(created_at) <= '$today'

        GROUP BY DATE(created_at)

        ORDER BY payment_date ASC
    ";

    $revenueByDate = [];

    $chartResult = $conn->query($chartSql);

    if ($chartResult) {

        while ($row = $chartResult->fetch_assoc()) {
            $revenueByDate[$row['payment_date']] =
                (float)$row['daily_total'];
        }

    } else {

        error_log('HotelLux revenue chart error: ' . $conn->error);
    }

    for ($i = 6; $i >= 0; $i--) {

        $dateObject = $now->modify("-$i days");
        $date = $dateObject->format('Y-m-d');

        $chartLabels[] = $dateObject->format('d M');
        $chartValues[] = $revenueByDate[$date] ?? 0;
    }
}

/* =========================================================
   MAINTENANCE METRICS
========================================================= */

/*
   Access rules:

   ADMIN / MANAGER:
   All maintenance requests.

   HOUSEKEEPING:
   Only requests assigned to the logged-in staff member.

   RECEPTIONIST:
   Only requests reported by the logged-in staff member.

   ACCOUNTANT:
   No maintenance information.
*/

$maintenanceScope = '';

if ($isManagement && $canManageMaintenance) {

    $maintenanceScope = 'all';

} elseif ($isHousekeeping && $canUpdateMaintenance) {

    $maintenanceScope = 'assigned';

} elseif ($isReceptionist && $canReportMaintenance) {

    $maintenanceScope = 'reported';
}

if ($maintenanceScope !== '' && $adminId > 0) {

    if ($maintenanceScope === 'all') {

        $totalMaintenance = (int)dashValue(
            $conn,
            "SELECT COUNT(*) AS total FROM maintenance_requests"
        );

        $openMaintenance = (int)dashValue(
            $conn,
            "
            SELECT COUNT(*) AS total
            FROM maintenance_requests
            WHERE status = 'open'
            "
        );

        $assignedMaintenance = (int)dashValue(
            $conn,
            "
            SELECT COUNT(*) AS total
            FROM maintenance_requests
            WHERE status = 'assigned'
            "
        );

        $inProgressMaintenance = (int)dashValue(
            $conn,
            "
            SELECT COUNT(*) AS total
            FROM maintenance_requests
            WHERE status = 'in_progress'
            "
        );

        $onHoldMaintenance = (int)dashValue(
            $conn,
            "
            SELECT COUNT(*) AS total
            FROM maintenance_requests
            WHERE status = 'on_hold'
            "
        );

        $completedMaintenance = (int)dashValue(
            $conn,
            "
            SELECT COUNT(*) AS total
            FROM maintenance_requests
            WHERE status = 'completed'
            "
        );

        $overdueMaintenance = (int)dashValue(
            $conn,
            "
            SELECT COUNT(*) AS total
            FROM maintenance_requests
            WHERE due_at IS NOT NULL
              AND due_at < NOW()
              AND status IN ('open', 'assigned', 'in_progress', 'on_hold')
            "
        );

        $urgentMaintenance = (int)dashValue(
            $conn,
            "
            SELECT COUNT(*) AS total
            FROM maintenance_requests
            WHERE priority = 'urgent'
              AND status NOT IN ('completed', 'cancelled')
            "
        );

        $maintenanceEstimatedCost = (float)dashValue(
            $conn,
            "
            SELECT COALESCE(SUM(estimated_cost), 0) AS total
            FROM maintenance_requests
            WHERE status NOT IN ('cancelled')
            "
        );

        $maintenanceActualCost = (float)dashValue(
            $conn,
            "
            SELECT COALESCE(SUM(actual_cost), 0) AS total
            FROM maintenance_requests
            WHERE status = 'completed'
            "
        );

    } elseif ($maintenanceScope === 'assigned') {

        $totalMaintenance = (int)dashValue(
            $conn,
            "
            SELECT COUNT(*) AS total
            FROM maintenance_requests
            WHERE assigned_to = $adminId
            "
        );

        $myAssignedMaintenance = $totalMaintenance;

        $myOpenMaintenance = (int)dashValue(
            $conn,
            "
            SELECT COUNT(*) AS total
            FROM maintenance_requests
            WHERE assigned_to = $adminId
              AND status IN ('open', 'assigned')
            "
        );

        $myInProgressMaintenance = (int)dashValue(
            $conn,
            "
            SELECT COUNT(*) AS total
            FROM maintenance_requests
            WHERE assigned_to = $adminId
              AND status = 'in_progress'
            "
        );

        $myCompletedMaintenance = (int)dashValue(
            $conn,
            "
            SELECT COUNT(*) AS total
            FROM maintenance_requests
            WHERE assigned_to = $adminId
              AND status = 'completed'
            "
        );

        $overdueMaintenance = (int)dashValue(
            $conn,
            "
            SELECT COUNT(*) AS total
            FROM maintenance_requests
            WHERE assigned_to = $adminId
              AND due_at IS NOT NULL
              AND due_at < NOW()
              AND status IN ('open', 'assigned', 'in_progress', 'on_hold')
            "
        );

    } elseif ($maintenanceScope === 'reported') {

        $totalMaintenance = (int)dashValue(
            $conn,
            "
            SELECT COUNT(*) AS total
            FROM maintenance_requests
            WHERE reported_by = $adminId
            "
        );

        $myReportedMaintenance = $totalMaintenance;

        $myOpenMaintenance = (int)dashValue(
            $conn,
            "
            SELECT COUNT(*) AS total
            FROM maintenance_requests
            WHERE reported_by = $adminId
              AND status IN ('open', 'assigned')
            "
        );

        $myInProgressMaintenance = (int)dashValue(
            $conn,
            "
            SELECT COUNT(*) AS total
            FROM maintenance_requests
            WHERE reported_by = $adminId
              AND status = 'in_progress'
            "
        );

        $myCompletedMaintenance = (int)dashValue(
            $conn,
            "
            SELECT COUNT(*) AS total
            FROM maintenance_requests
            WHERE reported_by = $adminId
              AND status = 'completed'
            "
        );

    }

    /* Recent maintenance - strictly filtered by role */

    $maintenanceWhere = '';

    if ($maintenanceScope === 'assigned') {

        $maintenanceWhere = "WHERE m.assigned_to = $adminId";

    } elseif ($maintenanceScope === 'reported') {

        $maintenanceWhere = "WHERE m.reported_by = $adminId";
    }

    $recentMaintenance = dashRows(
        $conn,
        "
        SELECT
            m.id,
            m.request_code,
            m.scope,
            m.room_id,
            m.title,
            m.priority,
            m.status,
            m.due_at,
            m.reported_at,
            m.scheduled_start,
            r.name AS room_name

        FROM maintenance_requests m

        LEFT JOIN rooms r
            ON m.room_id = r.id

        $maintenanceWhere

        ORDER BY
            CASE
                WHEN m.status IN ('completed', 'cancelled') THEN 1
                ELSE 0
            END ASC,
            CASE
                WHEN m.priority = 'urgent' THEN 1
                WHEN m.priority = 'high' THEN 2
                WHEN m.priority = 'medium' THEN 3
                ELSE 4
            END ASC,
            m.reported_at DESC

        LIMIT 6
        "
    );
}

/* =========================================================
   RECENT BOOKINGS
========================================================= */

if ($canViewBookings) {

    $recentBookings = dashRows(
        $conn,
        "
        SELECT
            o.id,
            o.user_name,
            o.email,
            o.room_id,
            o.booking_date,
            o.check_out,
            o.amount,
            o.booking_status,
            r.name AS room_name

        FROM orders o

        LEFT JOIN rooms r
            ON o.room_id = r.id

        ORDER BY o.created_at DESC

        LIMIT 6
        "
    );
}

/* =========================================================
   RESERVATION PERCENTAGES
========================================================= */

$confirmedPercentage = $totalOrders > 0
    ? round(($confirmedOrders / $totalOrders) * 100)
    : 0;

$pendingPercentage = $totalOrders > 0
    ? round(($pendingOrders / $totalOrders) * 100)
    : 0;

$cancelledPercentage = $totalOrders > 0
    ? round(($cancelledOrders / $totalOrders) * 100)
    : 0;

$expiredPercentage = $totalOrders > 0
    ? round(($expiredOrders / $totalOrders) * 100)
    : 0;

/* =========================================================
   DASHBOARD ALERTS
========================================================= */

$dashboardAlerts = [];

if ($isManagement && $canManageMaintenance) {

    if ($urgentMaintenance > 0) {
        $dashboardAlerts[] = [
            'type' => 'danger',
            'icon' => 'fa-exclamation-triangle',
            'title' => 'Urgent maintenance requests',
            'message' => $urgentMaintenance . ' urgent request(s) require attention.'
        ];
    }

    if ($overdueMaintenance > 0) {
        $dashboardAlerts[] = [
            'type' => 'warning',
            'icon' => 'fa-clock',
            'title' => 'Overdue maintenance',
            'message' => $overdueMaintenance . ' active maintenance request(s) are past their due date.'
        ];
    }

    if ($openMaintenance > 0) {
        $dashboardAlerts[] = [
            'type' => 'info',
            'icon' => 'fa-tools',
            'title' => 'Unassigned maintenance',
            'message' => $openMaintenance . ' request(s) are waiting to be assigned.'
        ];
    }
}

if ($isHousekeeping && $canUpdateMaintenance && $overdueMaintenance > 0) {

    $dashboardAlerts[] = [
        'type' => 'warning',
        'icon' => 'fa-clock',
        'title' => 'Overdue assigned tasks',
        'message' => $overdueMaintenance . ' of your assigned task(s) are overdue.'
    ];
}

/* =========================================================
   MODULE LINKS
========================================================= */

$maintenanceIndexUrl = '/hotel-booking/admin/modules/maintenance/index.php';
$maintenanceCreateUrl = '/hotel-booking/admin/modules/maintenance/add.php';

require_once __DIR__ . '/includes/header.php';
?>

<style>
.dashboard-page {
    width: 100%;
    color: #202536;
}

.dashboard-welcome {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    margin-bottom: 26px;
    padding: 28px 30px;
    background: linear-gradient(115deg, #171b35, #29234c);
    border-radius: 16px;
    color: #fff;
    box-shadow: 0 8px 25px rgba(24,27,53,.12);
}

.dashboard-welcome h1 {
    margin: 0 0 8px;
    font-size: 25px;
    font-weight: 700;
    letter-spacing: -.5px;
}

.dashboard-welcome p {
    margin: 0;
    color: rgba(255,255,255,.72);
    font-size: 13px;
}

.dashboard-welcome-meta {
    text-align: right;
    flex-shrink: 0;
}

.dashboard-welcome-meta strong {
    display: block;
    font-size: 14px;
    margin-bottom: 5px;
}

.dashboard-welcome-meta span {
    color: rgba(255,255,255,.65);
    font-size: 12px;
}

.dashboard-section {
    margin-bottom: 28px;
}

.dashboard-section-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 16px;
}

.dashboard-section-header h2 {
    margin: 0;
    font-size: 17px;
    font-weight: 700;
    color: #202536;
}

.dashboard-section-header p {
    margin: 5px 0 0;
    font-size: 12px;
    color: #8790a1;
}

.dashboard-kpi-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
}

.dashboard-kpi {
    background: #fff;
    border: 1px solid #e9ebf1;
    border-radius: 13px;
    padding: 20px;
    min-width: 0;
    box-shadow: 0 3px 12px rgba(20,25,45,.035);
    transition: transform .2s ease, box-shadow .2s ease;
}

.dashboard-kpi:hover {
    transform: translateY(-3px);
    box-shadow: 0 9px 22px rgba(20,25,45,.07);
}

.dashboard-kpi-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 17px;
}

.dashboard-kpi-label {
    color: #7c8495;
    font-size: 12px;
    font-weight: 600;
}

.dashboard-kpi-icon {
    width: 38px;
    height: 38px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 10px;
    font-size: 15px;
    background: #f0edff;
    color: #6955bc;
    flex-shrink: 0;
}

.dashboard-kpi-icon.green {
    background: #e9f7ef;
    color: #26945e;
}

.dashboard-kpi-icon.orange {
    background: #fff4e4;
    color: #bd811d;
}

.dashboard-kpi-icon.red {
    background: #ffeded;
    color: #ca5555;
}

.dashboard-kpi-icon.blue {
    background: #eaf3ff;
    color: #3975bc;
}

.dashboard-kpi-value {
    color: #202536;
    font-size: 25px;
    font-weight: 750;
    line-height: 1.2;
    letter-spacing: -.5px;
    overflow-wrap: anywhere;
}

.dashboard-kpi-note {
    margin-top: 8px;
    color: #9aa1ae;
    font-size: 11px;
}

.dashboard-content-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.65fr) minmax(260px, 1fr);
    gap: 18px;
}

.dashboard-panel {
    background: #fff;
    border: 1px solid #e9ebf1;
    border-radius: 14px;
    padding: 22px;
    min-width: 0;
    box-shadow: 0 3px 12px rgba(20,25,45,.035);
}

.dashboard-panel h3 {
    margin: 0;
    color: #202536;
    font-size: 15px;
    font-weight: 700;
}

.dashboard-panel-subtitle {
    margin: 6px 0 20px;
    color: #9299a8;
    font-size: 11px;
}

.dashboard-chart-wrap {
    position: relative;
    width: 100%;
    height: 260px;
}

.dashboard-status-row {
    margin-bottom: 19px;
}

.dashboard-status-info {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 8px;
    font-size: 12px;
}

.dashboard-status-info span:first-child {
    color: #737c8e;
}

.dashboard-status-info strong {
    color: #30384a;
}

.dashboard-progress {
    height: 7px;
    overflow: hidden;
    border-radius: 20px;
    background: #f0f1f5;
}

.dashboard-progress-fill {
    height: 100%;
    border-radius: 20px;
}

.dashboard-quick-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
}

.dashboard-quick-link {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 15px;
    min-width: 0;
    text-decoration: none;
    color: #30384a;
    border: 1px solid #e9ebf1;
    border-radius: 11px;
    transition: .2s ease;
    background: #fff;
}

.dashboard-quick-link:hover {
    border-color: #c9c0ee;
    background: #faf9ff;
    color: #6955bc;
    transform: translateY(-2px);
}

.dashboard-quick-icon {
    width: 35px;
    height: 35px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    border-radius: 9px;
    color: #6955bc;
    background: #f0edff;
}

.dashboard-quick-link strong {
    display: block;
    font-size: 12px;
    font-weight: 650;
}

.dashboard-quick-link small {
    display: block;
    margin-top: 4px;
    color: #9299a8;
    font-size: 10px;
}

.dashboard-alert-list {
    display: grid;
    gap: 11px;
}

.dashboard-alert {
    display: flex;
    align-items: flex-start;
    gap: 13px;
    padding: 15px;
    border-radius: 11px;
    border: 1px solid #e9ebf1;
    background: #fff;
}

.dashboard-alert-icon {
    width: 35px;
    height: 35px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 9px;
    background: #f0edff;
    color: #6955bc;
}

.dashboard-alert.warning .dashboard-alert-icon {
    background: #fff4e4;
    color: #bd811d;
}

.dashboard-alert.danger .dashboard-alert-icon {
    background: #ffeded;
    color: #ca5555;
}

.dashboard-alert.info .dashboard-alert-icon {
    background: #eaf3ff;
    color: #3975bc;
}

.dashboard-alert strong {
    display: block;
    color: #30384a;
    font-size: 12px;
    margin-bottom: 5px;
}

.dashboard-alert p {
    margin: 0;
    color: #858d9c;
    font-size: 11px;
    line-height: 1.5;
}

.dashboard-table-wrap {
    width: 100%;
    overflow-x: auto;
}

.dashboard-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

.dashboard-table th {
    padding: 13px 12px;
    background: #f8f8fb;
    color: #858d9c;
    font-size: 10px;
    font-weight: 700;
    text-align: left;
    text-transform: uppercase;
    letter-spacing: .5px;
    white-space: nowrap;
}

.dashboard-table td {
    padding: 14px 12px;
    border-bottom: 1px solid #f0f1f5;
    color: #4e5668;
    font-size: 12px;
    white-space: nowrap;
}

.dashboard-table tr:last-child td {
    border-bottom: none;
}

.dashboard-guest-name {
    color: #252c3d;
    font-weight: 650;
}

.dashboard-guest-email {
    margin-top: 4px;
    color: #9aa1ae;
    font-size: 10px;
}

.dashboard-status {
    display: inline-flex;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 700;
    text-transform: capitalize;
}

.dashboard-status.confirmed,
.dashboard-status.completed {
    background: #e8f7ef;
    color: #218653;
}

.dashboard-status.pending,
.dashboard-status.assigned,
.dashboard-status.on_hold {
    background: #fff5df;
    color: #a87313;
}

.dashboard-status.cancelled {
    background: #ffeded;
    color: #c34d4d;
}

.dashboard-status.expired {
    background: #eef0f5;
    color: #697386;
}

.dashboard-status.open {
    background: #eaf3ff;
    color: #3975bc;
}

.dashboard-status.in_progress {
    background: #f0edff;
    color: #6955bc;
}

.dashboard-status.other {
    background: #eef0f5;
    color: #697386;
}

.dashboard-priority {
    font-size: 11px;
    font-weight: 700;
    text-transform: capitalize;
}

.dashboard-priority.urgent,
.dashboard-priority.high {
    color: #c34d4d;
}

.dashboard-priority.medium {
    color: #b07a1d;
}

.dashboard-priority.low {
    color: #26945e;
}

.dashboard-view-link {
    color: #6955bc;
    text-decoration: none;
    font-weight: 650;
    font-size: 12px;
}

.dashboard-view-link:hover {
    text-decoration: underline;
}

.dashboard-empty {
    padding: 35px 15px;
    text-align: center;
    color: #9299a8;
    font-size: 12px;
}

.dashboard-empty i {
    display: block;
    font-size: 25px;
    margin-bottom: 10px;
    color: #b6bac5;
}

.dashboard-summary-note {
    font-size: 11px;
    color: #9299a8;
    line-height: 1.6;
}

@media (max-width: 1100px) {
    .dashboard-kpi-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 850px) {
    .dashboard-content-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 600px) {
    .dashboard-welcome {
        align-items: flex-start;
        flex-direction: column;
        padding: 22px;
    }

    .dashboard-welcome h1 {
        font-size: 21px;
    }

    .dashboard-welcome-meta {
        text-align: left;
    }

    .dashboard-kpi-grid {
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }

    .dashboard-kpi {
        padding: 15px;
    }

    .dashboard-kpi-value {
        font-size: 20px;
    }

    .dashboard-panel {
        padding: 16px;
    }

    .dashboard-quick-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 380px) {
    .dashboard-kpi-grid {
        grid-template-columns: 1fr;
    }
}
</style>

<div class="dashboard-page">

    <!-- WELCOME -->

    <section class="dashboard-welcome">

        <div>
            <h1>
                <?= dashEscape($greeting) ?>,
                <?= dashEscape($adminName) ?>
            </h1>

            <p>
                Welcome to HotelLux. Here is your
                <?= dashEscape(strtolower($adminRoleLabel)) ?>
                dashboard overview.
            </p>
        </div>

        <div class="dashboard-welcome-meta">
            <strong><?= dashEscape($formattedDate) ?></strong>
            <span><?= dashEscape($adminRoleLabel) ?></span>
        </div>

    </section>

    <!-- OPERATIONAL ALERTS -->

    <?php if (!empty($dashboardAlerts)): ?>

        <section class="dashboard-section">

            <div class="dashboard-section-header">
                <div>
                    <h2>Attention Required</h2>
                    <p>Operational issues that may require your attention</p>
                </div>
            </div>

            <div class="dashboard-alert-list">

                <?php foreach ($dashboardAlerts as $alert): ?>

                    <div class="dashboard-alert <?= dashEscape($alert['type']) ?>">

                        <div class="dashboard-alert-icon">
                            <i class="fas <?= dashEscape($alert['icon']) ?>"></i>
                        </div>

                        <div>
                            <strong><?= dashEscape($alert['title']) ?></strong>
                            <p><?= dashEscape($alert['message']) ?></p>
                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

        </section>

    <?php endif; ?>

    <!-- MANAGEMENT / RECEPTION OPERATIONS -->

    <?php if ($isManagement || $isReceptionist): ?>

        <section class="dashboard-section">

            <div class="dashboard-section-header">
                <div>
                    <h2>Hotel Operations</h2>
                    <p>Reservation and room performance overview</p>
                </div>
            </div>

            <div class="dashboard-kpi-grid">

                <?php if ($canViewCustomers): ?>

                    <div class="dashboard-kpi">
                        <div class="dashboard-kpi-top">
                            <span class="dashboard-kpi-label">Total Customers</span>
                            <span class="dashboard-kpi-icon">
                                <i class="fas fa-users"></i>
                            </span>
                        </div>

                        <div class="dashboard-kpi-value">
                            <?= number_format($totalCustomers) ?>
                        </div>

                        <div class="dashboard-kpi-note">
                            Registered customer accounts
                        </div>
                    </div>

                <?php endif; ?>

                <?php if ($canViewRooms || $canViewAvailability): ?>

                    <div class="dashboard-kpi">
                        <div class="dashboard-kpi-top">
                            <span class="dashboard-kpi-label">Room Inventory</span>
                            <span class="dashboard-kpi-icon">
                                <i class="fas fa-bed"></i>
                            </span>
                        </div>

                        <div class="dashboard-kpi-value">
                            <?= number_format($totalRooms) ?>
                        </div>

                        <div class="dashboard-kpi-note">
                            Total registered rooms
                        </div>
                    </div>

                    <div class="dashboard-kpi">
                        <div class="dashboard-kpi-top">
                            <span class="dashboard-kpi-label">Available Rooms Today</span>
                            <span class="dashboard-kpi-icon green">
                                <i class="fas fa-door-open"></i>
                            </span>
                        </div>

                        <div class="dashboard-kpi-value">
                            <?= number_format($availableRooms) ?>
                        </div>

                        <div class="dashboard-kpi-note">
                            <?= $availabilityPercentage ?>% of room inventory
                        </div>
                    </div>

                <?php endif; ?>

                <?php if ($canViewBookings): ?>

                    <div class="dashboard-kpi">
                        <div class="dashboard-kpi-top">
                            <span class="dashboard-kpi-label">Total Reservations</span>
                            <span class="dashboard-kpi-icon">
                                <i class="fas fa-calendar-check"></i>
                            </span>
                        </div>

                        <div class="dashboard-kpi-value">
                            <?= number_format($totalOrders) ?>
                        </div>

                        <div class="dashboard-kpi-note">
                            All recorded reservations
                        </div>
                    </div>

                    <div class="dashboard-kpi">
                        <div class="dashboard-kpi-top">
                            <span class="dashboard-kpi-label">Confirmed Reservations</span>
                            <span class="dashboard-kpi-icon green">
                                <i class="fas fa-check-circle"></i>
                            </span>
                        </div>

                        <div class="dashboard-kpi-value">
                            <?= number_format($confirmedOrders) ?>
                        </div>

                        <div class="dashboard-kpi-note">
                            <?= $confirmedPercentage ?>% of total reservations
                        </div>
                    </div>

                    <div class="dashboard-kpi">
                        <div class="dashboard-kpi-top">
                            <span class="dashboard-kpi-label">Active Pending Holds</span>
                            <span class="dashboard-kpi-icon orange">
                                <i class="fas fa-clock"></i>
                            </span>
                        </div>

                        <div class="dashboard-kpi-value">
                            <?= number_format($pendingOrders) ?>
                        </div>

                        <div class="dashboard-kpi-note">
                            Pending payment holds within 15 minutes
                        </div>
                    </div>

                    <div class="dashboard-kpi">
                        <div class="dashboard-kpi-top">
                            <span class="dashboard-kpi-label">Cancelled Reservations</span>
                            <span class="dashboard-kpi-icon red">
                                <i class="fas fa-ban"></i>
                            </span>
                        </div>

                        <div class="dashboard-kpi-value">
                            <?= number_format($cancelledOrders) ?>
                        </div>

                        <div class="dashboard-kpi-note">
                            Cancelled reservation records
                        </div>
                    </div>

                    <div class="dashboard-kpi">
                        <div class="dashboard-kpi-top">
                            <span class="dashboard-kpi-label">Expired Reservations</span>
                            <span class="dashboard-kpi-icon">
                                <i class="fas fa-hourglass-end"></i>
                            </span>
                        </div>

                        <div class="dashboard-kpi-value">
                            <?= number_format($expiredOrders) ?>
                        </div>

                        <div class="dashboard-kpi-note">
                            Expired reservations and abandoned holds
                        </div>
                    </div>

                <?php endif; ?>

            </div>

        </section>

    <?php endif; ?>

    <!-- HOUSEKEEPING OVERVIEW -->

    <?php if ($isHousekeeping): ?>

        <section class="dashboard-section">

            <div class="dashboard-section-header">
                <div>
                    <h2>Housekeeping Overview</h2>
                    <p>Your assigned work and room inventory summary</p>
                </div>
            </div>

            <div class="dashboard-kpi-grid">

                <div class="dashboard-kpi">
                    <div class="dashboard-kpi-top">
                        <span class="dashboard-kpi-label">Total Rooms</span>
                        <span class="dashboard-kpi-icon">
                            <i class="fas fa-bed"></i>
                        </span>
                    </div>

                    <div class="dashboard-kpi-value">
                        <?= number_format($totalRooms) ?>
                    </div>

                    <div class="dashboard-kpi-note">
                        Registered hotel room inventory
                    </div>
                </div>

                <div class="dashboard-kpi">
                    <div class="dashboard-kpi-top">
                        <span class="dashboard-kpi-label">Available Rooms Today</span>
                        <span class="dashboard-kpi-icon green">
                            <i class="fas fa-door-open"></i>
                        </span>
                    </div>

                    <div class="dashboard-kpi-value">
                        <?= number_format($availableRooms) ?>
                    </div>

                    <div class="dashboard-kpi-note">
                        Based on reservation dates
                    </div>
                </div>

                <?php if ($maintenanceScope === 'assigned'): ?>

                    <div class="dashboard-kpi">
                        <div class="dashboard-kpi-top">
                            <span class="dashboard-kpi-label">Assigned Tasks</span>
                            <span class="dashboard-kpi-icon">
                                <i class="fas fa-clipboard-list"></i>
                            </span>
                        </div>

                        <div class="dashboard-kpi-value">
                            <?= number_format($myAssignedMaintenance) ?>
                        </div>

                        <div class="dashboard-kpi-note">
                            Maintenance requests assigned to you
                        </div>
                    </div>

                    <div class="dashboard-kpi">
                        <div class="dashboard-kpi-top">
                            <span class="dashboard-kpi-label">Active Tasks</span>
                            <span class="dashboard-kpi-icon orange">
                                <i class="fas fa-tools"></i>
                            </span>
                        </div>

                        <div class="dashboard-kpi-value">
                            <?= number_format($myOpenMaintenance + $myInProgressMaintenance) ?>
                        </div>

                        <div class="dashboard-kpi-note">
                            Tasks waiting or currently in progress
                        </div>
                    </div>

                    <div class="dashboard-kpi">
                        <div class="dashboard-kpi-top">
                            <span class="dashboard-kpi-label">Completed Tasks</span>
                            <span class="dashboard-kpi-icon green">
                                <i class="fas fa-check-circle"></i>
                            </span>
                        </div>

                        <div class="dashboard-kpi-value">
                            <?= number_format($myCompletedMaintenance) ?>
                        </div>

                        <div class="dashboard-kpi-note">
                            Your completed maintenance requests
                        </div>
                    </div>

                <?php endif; ?>

            </div>

        </section>

    <?php endif; ?>

    <!-- ACCOUNTANT OVERVIEW -->

    <?php if ($isAccountant): ?>

        <section class="dashboard-section">

            <div class="dashboard-section-header">
                <div>
                    <h2>Financial Overview</h2>
                    <p>Payment collection and revenue performance</p>
                </div>
            </div>

            <div class="dashboard-kpi-grid">

                <div class="dashboard-kpi">
                    <div class="dashboard-kpi-top">
                        <span class="dashboard-kpi-label">Total Collected Revenue</span>
                        <span class="dashboard-kpi-icon">
                            <i class="fas fa-wallet"></i>
                        </span>
                    </div>

                    <div class="dashboard-kpi-value">
                        <?= money($totalRevenue) ?>
                    </div>

                    <div class="dashboard-kpi-note">
                        Successful paid transactions
                    </div>
                </div>

                <div class="dashboard-kpi">
                    <div class="dashboard-kpi-top">
                        <span class="dashboard-kpi-label">Today's Revenue</span>
                        <span class="dashboard-kpi-icon green">
                            <i class="fas fa-calendar-day"></i>
                        </span>
                    </div>

                    <div class="dashboard-kpi-value">
                        <?= money($todayRevenue) ?>
                    </div>

                    <div class="dashboard-kpi-note">
                        Payments received today
                    </div>
                </div>

                <div class="dashboard-kpi">
                    <div class="dashboard-kpi-top">
                        <span class="dashboard-kpi-label">Monthly Revenue</span>
                        <span class="dashboard-kpi-icon">
                            <i class="fas fa-chart-line"></i>
                        </span>
                    </div>

                    <div class="dashboard-kpi-value">
                        <?= money($monthRevenue) ?>
                    </div>

                    <div class="dashboard-kpi-note">
                        Payments received this month
                    </div>
                </div>

                <div class="dashboard-kpi">
                    <div class="dashboard-kpi-top">
                        <span class="dashboard-kpi-label">Successful Payments</span>
                        <span class="dashboard-kpi-icon blue">
                            <i class="fas fa-receipt"></i>
                        </span>
                    </div>

                    <div class="dashboard-kpi-value">
                        <?= number_format($totalPayments) ?>
                    </div>

                    <div class="dashboard-kpi-note">
                        Transactions marked as paid
                    </div>
                </div>

            </div>

        </section>

    <?php endif; ?>

    <!-- MAINTENANCE MANAGEMENT OVERVIEW -->

    <?php if ($maintenanceScope === 'all'): ?>

        <section class="dashboard-section">

            <div class="dashboard-section-header">

                <div>
                    <h2>Maintenance Operations</h2>
                    <p>Property maintenance workload and service performance</p>
                </div>

                <a href="<?= dashEscape($maintenanceIndexUrl) ?>"
                   class="dashboard-view-link">
                    Open Maintenance
                    <i class="fas fa-arrow-right"></i>
                </a>

            </div>

            <div class="dashboard-kpi-grid">

                <div class="dashboard-kpi">
                    <div class="dashboard-kpi-top">
                        <span class="dashboard-kpi-label">Total Requests</span>
                        <span class="dashboard-kpi-icon">
                            <i class="fas fa-clipboard-list"></i>
                        </span>
                    </div>

                    <div class="dashboard-kpi-value">
                        <?= number_format($totalMaintenance) ?>
                    </div>

                    <div class="dashboard-kpi-note">
                        All maintenance records
                    </div>
                </div>

                <div class="dashboard-kpi">
                    <div class="dashboard-kpi-top">
                        <span class="dashboard-kpi-label">Open Requests</span>
                        <span class="dashboard-kpi-icon blue">
                            <i class="fas fa-inbox"></i>
                        </span>
                    </div>

                    <div class="dashboard-kpi-value">
                        <?= number_format($openMaintenance) ?>
                    </div>

                    <div class="dashboard-kpi-note">
                        Waiting for assignment
                    </div>
                </div>

                <div class="dashboard-kpi">
                    <div class="dashboard-kpi-top">
                        <span class="dashboard-kpi-label">Assigned Requests</span>
                        <span class="dashboard-kpi-icon">
                            <i class="fas fa-user-check"></i>
                        </span>
                    </div>

                    <div class="dashboard-kpi-value">
                        <?= number_format($assignedMaintenance) ?>
                    </div>

                    <div class="dashboard-kpi-note">
                        Assigned to maintenance staff
                    </div>
                </div>

                <div class="dashboard-kpi">
                    <div class="dashboard-kpi-top">
                        <span class="dashboard-kpi-label">In Progress</span>
                        <span class="dashboard-kpi-icon">
                            <i class="fas fa-tools"></i>
                        </span>
                    </div>

                    <div class="dashboard-kpi-value">
                        <?= number_format($inProgressMaintenance) ?>
                    </div>

                    <div class="dashboard-kpi-note">
                        Currently being worked on
                    </div>
                </div>

                <div class="dashboard-kpi">
                    <div class="dashboard-kpi-top">
                        <span class="dashboard-kpi-label">On Hold</span>
                        <span class="dashboard-kpi-icon orange">
                            <i class="fas fa-pause-circle"></i>
                        </span>
                    </div>

                    <div class="dashboard-kpi-value">
                        <?= number_format($onHoldMaintenance) ?>
                    </div>

                    <div class="dashboard-kpi-note">
                        Temporarily paused requests
                    </div>
                </div>

                <div class="dashboard-kpi">
                    <div class="dashboard-kpi-top">
                        <span class="dashboard-kpi-label">Completed Requests</span>
                        <span class="dashboard-kpi-icon green">
                            <i class="fas fa-check-circle"></i>
                        </span>
                    </div>

                    <div class="dashboard-kpi-value">
                        <?= number_format($completedMaintenance) ?>
                    </div>

                    <div class="dashboard-kpi-note">
                        Successfully completed requests
                    </div>
                </div>

                <div class="dashboard-kpi">
                    <div class="dashboard-kpi-top">
                        <span class="dashboard-kpi-label">Overdue Requests</span>
                        <span class="dashboard-kpi-icon red">
                            <i class="fas fa-clock"></i>
                        </span>
                    </div>

                    <div class="dashboard-kpi-value">
                        <?= number_format($overdueMaintenance) ?>
                    </div>

                    <div class="dashboard-kpi-note">
                        Active requests past their due date
                    </div>
                </div>

                <div class="dashboard-kpi">
                    <div class="dashboard-kpi-top">
                        <span class="dashboard-kpi-label">Urgent Requests</span>
                        <span class="dashboard-kpi-icon red">
                            <i class="fas fa-exclamation-triangle"></i>
                        </span>
                    </div>

                    <div class="dashboard-kpi-value">
                        <?= number_format($urgentMaintenance) ?>
                    </div>

                    <div class="dashboard-kpi-note">
                        Unresolved urgent-priority requests
                    </div>
                </div>

            </div>

        </section>

        <!-- MAINTENANCE FINANCIAL SUMMARY -->

        <section class="dashboard-section">

            <div class="dashboard-content-grid">

                <div class="dashboard-panel">

                    <h3>Maintenance Cost Summary</h3>

                    <p class="dashboard-panel-subtitle">
                        Estimated and recorded maintenance expenditure
                    </p>

                    <div class="dashboard-status-row">
                        <div class="dashboard-status-info">
                            <span>Estimated Cost</span>
                            <strong><?= money($maintenanceEstimatedCost) ?></strong>
                        </div>
                    </div>

                    <div class="dashboard-status-row">
                        <div class="dashboard-status-info">
                            <span>Actual Cost of Completed Work</span>
                            <strong><?= money($maintenanceActualCost) ?></strong>
                        </div>
                    </div>

                    <p class="dashboard-summary-note">
                        Actual cost includes completed requests only.
                        These figures are maintenance records, not total hotel expenses.
                    </p>

                </div>

                <div class="dashboard-panel">

                    <h3>Maintenance Workload</h3>

                    <p class="dashboard-panel-subtitle">
                        Current distribution of maintenance requests
                    </p>

                    <?php
                    $maintenanceActive =
                        $openMaintenance +
                        $assignedMaintenance +
                        $inProgressMaintenance +
                        $onHoldMaintenance;
                    ?>

                    <div class="dashboard-status-row">
                        <div class="dashboard-status-info">
                            <span>Active Requests</span>
                            <strong><?= number_format($maintenanceActive) ?></strong>
                        </div>
                    </div>

                    <div class="dashboard-status-row">
                        <div class="dashboard-status-info">
                            <span>Completed Requests</span>
                            <strong><?= number_format($completedMaintenance) ?></strong>
                        </div>
                    </div>

                    <div class="dashboard-status-row">
                        <div class="dashboard-status-info">
                            <span>Unresolved Urgent</span>
                            <strong><?= number_format($urgentMaintenance) ?></strong>
                        </div>
                    </div>

                    <a href="<?= dashEscape($maintenanceIndexUrl) ?>"
                       class="dashboard-view-link">
                        Review Maintenance Requests
                        <i class="fas fa-arrow-right"></i>
                    </a>

                </div>

            </div>

        </section>

    <?php endif; ?>

    <!-- RECEPTIONIST MAINTENANCE SUMMARY -->

    <?php if ($maintenanceScope === 'reported'): ?>

        <section class="dashboard-section">

            <div class="dashboard-section-header">
                <div>
                    <h2>My Maintenance Reports</h2>
                    <p>Track the maintenance issues you have reported</p>
                </div>

                <a href="<?= dashEscape($maintenanceCreateUrl) ?>"
                   class="dashboard-view-link">
                    Report an Issue
                    <i class="fas fa-plus"></i>
                </a>
            </div>

            <div class="dashboard-kpi-grid">

                <div class="dashboard-kpi">
                    <div class="dashboard-kpi-top">
                        <span class="dashboard-kpi-label">My Reports</span>
                        <span class="dashboard-kpi-icon">
                            <i class="fas fa-clipboard-list"></i>
                        </span>
                    </div>

                    <div class="dashboard-kpi-value">
                        <?= number_format($myReportedMaintenance) ?>
                    </div>

                    <div class="dashboard-kpi-note">
                        Maintenance issues reported by you
                    </div>
                </div>

                <div class="dashboard-kpi">
                    <div class="dashboard-kpi-top">
                        <span class="dashboard-kpi-label">Awaiting Action</span>
                        <span class="dashboard-kpi-icon orange">
                            <i class="fas fa-clock"></i>
                        </span>
                    </div>

                    <div class="dashboard-kpi-value">
                        <?= number_format($myOpenMaintenance) ?>
                    </div>

                    <div class="dashboard-kpi-note">
                        Open or assigned reports
                    </div>
                </div>

                <div class="dashboard-kpi">
                    <div class="dashboard-kpi-top">
                        <span class="dashboard-kpi-label">In Progress</span>
                        <span class="dashboard-kpi-icon">
                            <i class="fas fa-tools"></i>
                        </span>
                    </div>

                    <div class="dashboard-kpi-value">
                        <?= number_format($myInProgressMaintenance) ?>
                    </div>

                    <div class="dashboard-kpi-note">
                        Reports currently being handled
                    </div>
                </div>

                <div class="dashboard-kpi">
                    <div class="dashboard-kpi-top">
                        <span class="dashboard-kpi-label">Completed Reports</span>
                        <span class="dashboard-kpi-icon green">
                            <i class="fas fa-check-circle"></i>
                        </span>
                    </div>

                    <div class="dashboard-kpi-value">
                        <?= number_format($myCompletedMaintenance) ?>
                    </div>

                    <div class="dashboard-kpi-note">
                        Successfully resolved reports
                    </div>
                </div>

            </div>

        </section>

    <?php endif; ?>

    <!-- HOUSEKEEPING MAINTENANCE SUMMARY -->

    <?php if ($maintenanceScope === 'assigned'): ?>

        <section class="dashboard-section">

            <div class="dashboard-section-header">
                <div>
                    <h2>My Assigned Maintenance Tasks</h2>
                    <p>Work assigned to your staff account</p>
                </div>

                <a href="<?= dashEscape($maintenanceIndexUrl) ?>"
                   class="dashboard-view-link">
                    View My Tasks
                    <i class="fas fa-arrow-right"></i>
                </a>
            </div>

            <div class="dashboard-kpi-grid">

                <div class="dashboard-kpi">
                    <div class="dashboard-kpi-top">
                        <span class="dashboard-kpi-label">Assigned Tasks</span>
                        <span class="dashboard-kpi-icon">
                            <i class="fas fa-clipboard-list"></i>
                        </span>
                    </div>

                    <div class="dashboard-kpi-value">
                        <?= number_format($myAssignedMaintenance) ?>
                    </div>

                    <div class="dashboard-kpi-note">
                        All requests assigned to you
                    </div>
                </div>

                <div class="dashboard-kpi">
                    <div class="dashboard-kpi-top">
                        <span class="dashboard-kpi-label">Waiting / Assigned</span>
                        <span class="dashboard-kpi-icon orange">
                            <i class="fas fa-hourglass-half"></i>
                        </span>
                    </div>

                    <div class="dashboard-kpi-value">
                        <?= number_format($myOpenMaintenance) ?>
                    </div>

                    <div class="dashboard-kpi-note">
                        Tasks awaiting work
                    </div>
                </div>

                <div class="dashboard-kpi">
                    <div class="dashboard-kpi-top">
                        <span class="dashboard-kpi-label">In Progress</span>
                        <span class="dashboard-kpi-icon">
                            <i class="fas fa-tools"></i>
                        </span>
                    </div>

                    <div class="dashboard-kpi-value">
                        <?= number_format($myInProgressMaintenance) ?>
                    </div>

                    <div class="dashboard-kpi-note">
                        Tasks currently being handled
                    </div>
                </div>

                <div class="dashboard-kpi">
                    <div class="dashboard-kpi-top">
                        <span class="dashboard-kpi-label">Completed Tasks</span>
                        <span class="dashboard-kpi-icon green">
                            <i class="fas fa-check-circle"></i>
                        </span>
                    </div>

                    <div class="dashboard-kpi-value">
                        <?= number_format($myCompletedMaintenance) ?>
                    </div>

                    <div class="dashboard-kpi-note">
                        Your completed tasks
                    </div>
                </div>

            </div>

        </section>

    <?php endif; ?>

    <!-- REVENUE ANALYTICS -->

    <?php if ($canViewRevenue): ?>

        <section class="dashboard-section">

            <div class="dashboard-section-header">
                <div>
                    <h2>Revenue Analytics</h2>
                    <p>Financial performance based on successful payments</p>
                </div>
            </div>

            <div class="dashboard-content-grid">

                <div class="dashboard-panel">

                    <h3>Revenue Performance</h3>

                    <p class="dashboard-panel-subtitle">
                        Daily collected revenue for the last seven days
                    </p>

                    <div class="dashboard-chart-wrap">
                        <canvas id="revenueChart"></canvas>
                    </div>

                </div>

                <div class="dashboard-panel">

                    <h3>Revenue Summary</h3>

                    <p class="dashboard-panel-subtitle">
                        Payment collection overview
                    </p>

                    <div class="dashboard-status-row">
                        <div class="dashboard-status-info">
                            <span>Lifetime Revenue</span>
                            <strong><?= money($totalRevenue) ?></strong>
                        </div>
                    </div>

                    <div class="dashboard-status-row">
                        <div class="dashboard-status-info">
                            <span>Today's Revenue</span>
                            <strong><?= money($todayRevenue) ?></strong>
                        </div>
                    </div>

                    <div class="dashboard-status-row">
                        <div class="dashboard-status-info">
                            <span>This Month</span>
                            <strong><?= money($monthRevenue) ?></strong>
                        </div>
                    </div>

                    <div class="dashboard-status-row">
                        <div class="dashboard-status-info">
                            <span>Successful Payments</span>
                            <strong><?= number_format($totalPayments) ?></strong>
                        </div>
                    </div>

                    <a href="/hotel-booking/admin/modules/revenue/index.php"
                       class="dashboard-view-link">
                        View Revenue Reports
                        <i class="fas fa-arrow-right"></i>
                    </a>

                </div>

            </div>

        </section>

    <?php endif; ?>

    <!-- RESERVATION STATUS -->

    <?php if ($canViewBookings): ?>

        <section class="dashboard-section">

            <div class="dashboard-section-header">
                <div>
                    <h2>Reservation Status</h2>
                    <p>Current reservation status distribution</p>
                </div>
            </div>

            <div class="dashboard-panel">

                <?php
                $reservationStatuses = [
                    [
                        'label' => 'Confirmed Reservations',
                        'count' => $confirmedOrders,
                        'percentage' => $confirmedPercentage,
                        'color' => '#36a875'
                    ],
                    [
                        'label' => 'Active Pending Holds',
                        'count' => $pendingOrders,
                        'percentage' => $pendingPercentage,
                        'color' => '#e3aa45'
                    ],
                    [
                        'label' => 'Cancelled Reservations',
                        'count' => $cancelledOrders,
                        'percentage' => $cancelledPercentage,
                        'color' => '#d96a6a'
                    ],
                    [
                        'label' => 'Expired Reservations',
                        'count' => $expiredOrders,
                        'percentage' => $expiredPercentage,
                        'color' => '#8992a3'
                    ]
                ];
                ?>

                <?php foreach ($reservationStatuses as $item): ?>

                    <div class="dashboard-status-row">

                        <div class="dashboard-status-info">
                            <span><?= dashEscape($item['label']) ?></span>

                            <strong>
                                <?= number_format($item['count']) ?>
                                (<?= $item['percentage'] ?>%)
                            </strong>
                        </div>

                        <div class="dashboard-progress">
                            <div class="dashboard-progress-fill"
                                 style="width:<?= (int)$item['percentage'] ?>%;background:<?= dashEscape($item['color']) ?>;">
                            </div>
                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

        </section>

    <?php endif; ?>

    <!-- QUICK ACCESS -->

    <section class="dashboard-section">

        <div class="dashboard-section-header">
            <div>
                <h2>Quick Access</h2>
                <p>Navigate to your permitted HotelLux modules</p>
            </div>
        </div>

        <div class="dashboard-quick-grid">

            <?php if ($canViewBookings): ?>

                <a href="/hotel-booking/admin/modules/bookings/list.php"
                   class="dashboard-quick-link">

                    <span class="dashboard-quick-icon">
                        <i class="fas fa-calendar-check"></i>
                    </span>

                    <span>
                        <strong>Reservations</strong>
                        <small>Manage guest reservations</small>
                    </span>

                </a>

            <?php endif; ?>

            <?php if ($canViewAvailability): ?>

                <a href="/hotel-booking/admin/modules/availability/index.php"
                   class="dashboard-quick-link">

                    <span class="dashboard-quick-icon">
                        <i class="fas fa-door-open"></i>
                    </span>

                    <span>
                        <strong>Room Availability</strong>
                        <small>Check room availability</small>
                    </span>

                </a>

            <?php endif; ?>

            <?php if ($canViewCalendar): ?>

                <a href="/hotel-booking/admin/modules/calendar/index.php"
                   class="dashboard-quick-link">

                    <span class="dashboard-quick-icon">
                        <i class="fas fa-calendar-alt"></i>
                    </span>

                    <span>
                        <strong>Reservation Calendar</strong>
                        <small>View reservation schedule</small>
                    </span>

                </a>

            <?php endif; ?>

            <?php if ($canViewCustomers): ?>

                <a href="/hotel-booking/admin/modules/customers/list.php"
                   class="dashboard-quick-link">

                    <span class="dashboard-quick-icon">
                        <i class="fas fa-users"></i>
                    </span>

                    <span>
                        <strong>Customers</strong>
                        <small>View customer records</small>
                    </span>

                </a>

            <?php endif; ?>

            <?php if ($canViewRooms): ?>

                <a href="/hotel-booking/admin/modules/rooms/list.php"
                   class="dashboard-quick-link">

                    <span class="dashboard-quick-icon">
                        <i class="fas fa-bed"></i>
                    </span>

                    <span>
                        <strong>Room Management</strong>
                        <small>Manage hotel rooms</small>
                    </span>

                </a>

            <?php endif; ?>

            <?php if ($canViewRevenue): ?>

                <a href="/hotel-booking/admin/modules/revenue/index.php"
                   class="dashboard-quick-link">

                    <span class="dashboard-quick-icon">
                        <i class="fas fa-chart-line"></i>
                    </span>

                    <span>
                        <strong>Revenue & Payments</strong>
                        <small>Review payment reports</small>
                    </span>

                </a>

            <?php endif; ?>

            <?php if ($canViewStaff): ?>

                <a href="/hotel-booking/admin/modules/staff/list.php"
                   class="dashboard-quick-link">

                    <span class="dashboard-quick-icon">
                        <i class="fas fa-user-shield"></i>
                    </span>

                    <span>
                        <strong>Staff Management</strong>
                        <small>Manage staff accounts</small>
                    </span>

                </a>

            <?php endif; ?>

            <?php if ($canManageMaintenance || $canUpdateMaintenance): ?>

                <a href="<?= dashEscape($maintenanceIndexUrl) ?>"
                   class="dashboard-quick-link">

                    <span class="dashboard-quick-icon">
                        <i class="fas fa-tools"></i>
                    </span>

                    <span>
                        <strong>Maintenance Tasks</strong>
                        <small>
                            <?= $canManageMaintenance
                                ? 'Manage property maintenance'
                                : 'View your assigned tasks' ?>
                        </small>
                    </span>

                </a>

            <?php endif; ?>

            <?php if ($isReceptionist && $canReportMaintenance): ?>

                <a href="<?= dashEscape($maintenanceCreateUrl) ?>"
                   class="dashboard-quick-link">

                    <span class="dashboard-quick-icon">
                        <i class="fas fa-plus-circle"></i>
                    </span>

                    <span>
                        <strong>Report Maintenance</strong>
                        <small>Submit a new maintenance issue</small>
                    </span>

                </a>

            <?php endif; ?>

        </div>

    </section>

    <!-- RECENT MAINTENANCE -->

    <?php if ($maintenanceScope !== ''): ?>

        <section class="dashboard-section">

            <div class="dashboard-section-header">

                <div>
                    <h2>
                        <?php if ($maintenanceScope === 'all'): ?>
                            Recent Maintenance Requests
                        <?php elseif ($maintenanceScope === 'assigned'): ?>
                            My Recent Tasks
                        <?php else: ?>
                            My Recent Reports
                        <?php endif; ?>
                    </h2>

                    <p>
                        Latest maintenance activity available to your account
                    </p>
                </div>

                <a href="<?= dashEscape($maintenanceIndexUrl) ?>"
                   class="dashboard-view-link">

                    View All
                    <i class="fas fa-arrow-right"></i>

                </a>

            </div>

            <div class="dashboard-panel" style="padding:0;">

                <?php if (!empty($recentMaintenance)): ?>

                    <div class="dashboard-table-wrap">

                        <table class="dashboard-table">

                            <thead>
                                <tr>
                                    <th>Request ID</th>
                                    <th>Issue</th>
                                    <th>Location</th>
                                    <th>Priority</th>
                                    <th>Status</th>
                                    <th>Reported</th>
                                    <th>Action</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach ($recentMaintenance as $maintenance): ?>

                                    <?php
                                    $maintenanceStatus = strtolower(
                                        trim($maintenance['status'] ?? '')
                                    );

                                    $maintenancePriority = strtolower(
                                        trim($maintenance['priority'] ?? 'medium')
                                    );

                                    $location = $maintenance['scope'] === 'property'
                                        ? 'Entire Property'
                                        : ($maintenance['room_name'] ?: 'Room unavailable');
                                    ?>

                                    <tr>

                                        <td>
                                            <strong>
                                                <?= dashEscape($maintenance['request_code']) ?>
                                            </strong>
                                        </td>

                                        <td>
                                            <div class="dashboard-guest-name">
                                                <?= dashEscape($maintenance['title']) ?>
                                            </div>
                                        </td>

                                        <td>
                                            <?= dashEscape($location) ?>
                                        </td>

                                        <td>
                                            <span class="dashboard-priority <?= dashEscape($maintenancePriority) ?>">
                                                <?= dashEscape(ucfirst($maintenancePriority)) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <span class="dashboard-status <?= dashEscape(dashStatusClass($maintenanceStatus)) ?>">
                                                <?= dashEscape(str_replace('_', ' ', $maintenanceStatus)) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <?= dashDate($maintenance['reported_at']) ?>
                                        </td>

                                        <td>
                                            <a href="<?= dashEscape($maintenanceIndexUrl) ?>"
                                               class="dashboard-view-link">
                                                View
                                            </a>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php else: ?>

                    <div class="dashboard-empty">
                        <i class="fas fa-tools"></i>
                        No maintenance requests found.
                    </div>

                <?php endif; ?>

            </div>

        </section>

    <?php endif; ?>

    <!-- RECENT RESERVATIONS -->

    <?php if ($canViewBookings): ?>

        <section class="dashboard-section">

            <div class="dashboard-section-header">

                <div>
                    <h2>Recent Reservations</h2>
                    <p>Latest six reservation records</p>
                </div>

                <a href="/hotel-booking/admin/modules/bookings/list.php"
                   class="dashboard-view-link">

                    View All
                    <i class="fas fa-arrow-right"></i>

                </a>

            </div>

            <div class="dashboard-panel" style="padding:0;">

                <?php if (!empty($recentBookings)): ?>

                    <div class="dashboard-table-wrap">

                        <table class="dashboard-table">

                            <thead>
                                <tr>
                                    <th>Guest</th>
                                    <th>Room</th>
                                    <th>Check-in</th>
                                    <th>Check-out</th>

                                    <?php if ($canViewRevenue): ?>
                                        <th>Amount</th>
                                    <?php endif; ?>

                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach ($recentBookings as $booking): ?>

                                    <?php
                                    $status = strtolower(
                                        trim($booking['booking_status'] ?? '')
                                    );
                                    ?>

                                    <tr>

                                        <td>
                                            <div class="dashboard-guest-name">
                                                <?= dashEscape($booking['user_name']) ?>
                                            </div>

                                            <div class="dashboard-guest-email">
                                                <?= dashEscape($booking['email']) ?>
                                            </div>
                                        </td>

                                        <td>
                                            <?= dashEscape(
                                                $booking['room_name'] ?? 'Room unavailable'
                                            ) ?>
                                        </td>

                                        <td>
                                            <?= dashDate($booking['booking_date']) ?>
                                        </td>

                                        <td>
                                            <?= dashDate($booking['check_out']) ?>
                                        </td>

                                        <?php if ($canViewRevenue): ?>

                                            <td>
                                                <strong>
                                                    <?= money($booking['amount']) ?>
                                                </strong>
                                            </td>

                                        <?php endif; ?>

                                        <td>
                                            <span class="dashboard-status <?= dashEscape(dashStatusClass($status)) ?>">
                                                <?= dashEscape($status ?: 'Unknown') ?>
                                            </span>
                                        </td>

                                        <td>
                                            <a class="dashboard-view-link"
                                               href="/hotel-booking/admin/modules/bookings/view.php?id=<?= (int)$booking['id'] ?>">
                                                View
                                            </a>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php else: ?>

                    <div class="dashboard-empty">
                        <i class="fas fa-calendar-times"></i>
                        No reservations found.
                    </div>

                <?php endif; ?>

            </div>

        </section>

    <?php endif; ?>

</div>

<!-- =====================================================
     REVENUE CHART
===================================================== -->

<?php if ($canViewRevenue): ?>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const canvas = document.getElementById('revenueChart');

    if (!canvas || typeof Chart === 'undefined') {
        return;
    }

    const labels = <?= json_encode(
        $chartLabels,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
    ) ?>;

    const values = <?= json_encode(
        $chartValues,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
    ) ?>;

    new Chart(canvas, {

        type: 'line',

        data: {

            labels: labels,

            datasets: [{

                label: 'Collected Revenue',

                data: values,

                borderColor: '#7563c7',
                backgroundColor: 'rgba(117, 99, 199, 0.10)',

                borderWidth: 2.5,
                fill: true,
                tension: 0.38,

                pointRadius: 4,
                pointHoverRadius: 6,
                pointBackgroundColor: '#7563c7',
                pointBorderColor: '#ffffff',
                pointBorderWidth: 2

            }]

        },

        options: {

            responsive: true,
            maintainAspectRatio: false,

            plugins: {

                legend: {
                    display: false
                },

                tooltip: {

                    backgroundColor: '#202536',
                    padding: 12,

                    callbacks: {

                        label: function (context) {

                            return 'Revenue: ₹' +
                                Number(context.parsed.y).toLocaleString('en-IN', {
                                    minimumFractionDigits: 2,
                                    maximumFractionDigits: 2
                                });

                        }

                    }

                }

            },

            scales: {

                x: {

                    grid: {
                        display: false
                    },

                    ticks: {

                        color: '#9299a8',

                        font: {
                            size: 10
                        }

                    }

                },

                y: {

                    beginAtZero: true,

                    grid: {
                        color: '#f0f1f5'
                    },

                    ticks: {

                        color: '#9299a8',

                        font: {
                            size: 10
                        },

                        callback: function (value) {

                            return '₹' +
                                Number(value).toLocaleString('en-IN');

                        }

                    }

                }

            }

        }

    });

});
</script>

<?php endif; ?>
