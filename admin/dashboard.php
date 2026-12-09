<?php
/* =========================================================
   HOTEL LUX - ROLE-BASED HOTEL & RESTAURANT DASHBOARD
   Hotel Operations | Restaurant Operations | RBAC
========================================================= */

date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/includes/auth_check.php';

/* =========================================================
   STAFF INFORMATION & ROLE ACCESS
========================================================= */

$adminId   = (int)($_SESSION['admin_id'] ?? 0);
$adminName = $_SESSION['admin_name'] ?? 'Staff';
$adminRole = $_SESSION['admin_role'] ?? 'admin';

$restaurantRoles = [
    'restaurant_manager',
    'restaurant_supervisor',
    'cashier',
    'waiter',
    'chef'
];

$isRestaurantStaff = in_array($adminRole, $restaurantRoles, true);

/*
 * Restaurant roles use the existing restaurant permission.
 * Waiter and Chef do not currently have restaurant_dashboard
 * in the permission list, but both have the base restaurant
 * permission.
 */
if ($isRestaurantStaff) {
    if (!hotelLuxCanAccess('restaurant')) {
        http_response_code(403);
        exit('You do not have permission to access this dashboard.');
    }
} else {
    hotelLuxRequirePermission('dashboard');
}

require_once __DIR__ . '/includes/db.php';

$roleLabels = [
    'admin'                  => 'Administrator',
    'manager'                => 'Hotel Manager',
    'receptionist'           => 'Receptionist',
    'housekeeping'           => 'Housekeeping Staff',
    'accountant'             => 'Accountant',
    'restaurant_manager'     => 'Restaurant Manager',
    'restaurant_supervisor'  => 'Restaurant Supervisor',
    'cashier'                => 'Cashier',
    'waiter'                 => 'Waiter',
    'chef'                   => 'Chef'
];

$adminRoleLabel = $roleLabels[$adminRole] ?? 'Staff';

$isAdmin        = $adminRole === 'admin';
$isManager      = $adminRole === 'manager';
$isReceptionist = $adminRole === 'receptionist';
$isHousekeeping = $adminRole === 'housekeeping';
$isAccountant   = $adminRole === 'accountant';

$isRestaurantManager    = $adminRole === 'restaurant_manager';
$isRestaurantSupervisor = $adminRole === 'restaurant_supervisor';
$isCashier               = $adminRole === 'cashier';
$isWaiter                = $adminRole === 'waiter';
$isChef                  = $adminRole === 'chef';

$isManagement = $isAdmin || $isManager;

/* =========================================================
   HOTEL PERMISSIONS
========================================================= */

$canViewRooms        = !$isRestaurantStaff && hotelLuxCanAccess('rooms');
$canViewAvailability = !$isRestaurantStaff && hotelLuxCanAccess('availability');
$canViewBookings     = !$isRestaurantStaff && hotelLuxCanAccess('bookings');
$canViewCustomers    = !$isRestaurantStaff && hotelLuxCanAccess('customers');
$canViewRevenue      = !$isRestaurantStaff && hotelLuxCanAccess('revenue');
$canViewCalendar     = !$isRestaurantStaff && hotelLuxCanAccess('calendar');
$canViewStaff        = !$isRestaurantStaff && hotelLuxCanAccess('staff');

$canManageMaintenance = !$isRestaurantStaff && hotelLuxCanAccess('maintenance_manage');
$canUpdateMaintenance = !$isRestaurantStaff && hotelLuxCanAccess('maintenance_update');

$canReportMaintenance = !$isRestaurantStaff && (
    hotelLuxCanAccess('maintenance_create') ||
    hotelLuxCanAccess('maintenance_report')
);

$canViewMaintenance =
    $canManageMaintenance ||
    $canUpdateMaintenance ||
    $canReportMaintenance;

/* =========================================================
   RESTAURANT PERMISSIONS
========================================================= */

$canViewRestaurant = $isRestaurantStaff &&
    hotelLuxCanAccess('restaurant');

$canViewRestaurantTables = $isRestaurantStaff &&
    hotelLuxCanAccess('restaurant_tables');

$canViewRestaurantOrders = $isRestaurantStaff &&
    hotelLuxCanAccess('restaurant_orders');

$canViewRestaurantKitchen = $isRestaurantStaff &&
    hotelLuxCanAccess('restaurant_kitchen');

$canViewRestaurantPayments = $isRestaurantStaff &&
    hotelLuxCanAccess('restaurant_payments');

$canViewRestaurantReports = $isRestaurantStaff &&
    hotelLuxCanAccess('restaurant_reports');

$canViewRestaurantFinance =
    $canViewRestaurantPayments ||
    $canViewRestaurantReports;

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
            'expired',
            'accepted',
            'preparing',
            'ready',
            'served',
            'paid',
            'unpaid',
            'partially_paid',
            'refunded'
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

$today         = $now->format('Y-m-d');
$monthStart    = $now->format('Y-m-01');
$chartStart    = $now->modify('-6 days')->format('Y-m-d');
$formattedDate = $now->format('l, d F Y');

/* =========================================================
   DEFAULT HOTEL METRICS
========================================================= */

$totalCustomers = 0;

$totalRooms = 0;
$availableRooms = 0;
$availabilityPercentage = 0;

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
   RESTAURANT DEFAULT METRICS
========================================================= */

$restaurantTotalOrders = 0;
$restaurantTodayOrders = 0;

$restaurantPendingOrders = 0;
$restaurantAcceptedOrders = 0;
$restaurantPreparingOrders = 0;
$restaurantReadyOrders = 0;
$restaurantServedOrders = 0;
$restaurantCompletedOrders = 0;
$restaurantCancelledOrders = 0;

$restaurantTotalTables = 0;
$restaurantActiveTables = 0;
$restaurantInactiveTables = 0;
$restaurantSeatingCapacity = 0;

$restaurantPaidAmount = 0;
$restaurantPendingAmount = 0;
$restaurantRefundedAmount = 0;
$restaurantFailedAmount = 0;
$restaurantPaymentCount = 0;

$restaurantRecentOrders = [];

/* =========================================================
   HOTEL DASHBOARD DATA
   IMPORTANT:
   Restaurant staff never execute hotel dashboard queries.
========================================================= */

$maintenanceScope = '';

if (!$isRestaurantStaff) {

    /* CUSTOMER METRICS */

    if ($canViewCustomers) {
        $totalCustomers = (int)dashValue(
            $conn,
            "SELECT COUNT(*) AS total FROM users"
        );
    }

    /* ROOM METRICS */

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
                          AND o.created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
                      )
                  )
            )
            "
        );
    }

    $availabilityPercentage = $totalRooms > 0
        ? round(($availableRooms / $totalRooms) * 100)
        : 0;

    /* BOOKING METRICS */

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
            WHERE LOWER(TRIM(COALESCE(booking_status, ''))) = 'expired'

               OR (
                   LOWER(TRIM(COALESCE(booking_status, ''))) = 'pending'
                   AND created_at < DATE_SUB(NOW(), INTERVAL 15 MINUTE)
               )
            "
        );
    }

    /* HOTEL REVENUE */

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

    /* MAINTENANCE ACCESS SCOPE */

    if ($isManagement && $canManageMaintenance) {
        $maintenanceScope = 'all';
    } elseif ($isHousekeeping && $canUpdateMaintenance) {
        $maintenanceScope = 'assigned';
    } elseif ($isReceptionist && $canReportMaintenance) {
        $maintenanceScope = 'reported';
    }

    /* MAINTENANCE METRICS */

    if ($maintenanceScope !== '' && $adminId > 0) {

        if ($maintenanceScope === 'all') {

            $totalMaintenance = (int)dashValue(
                $conn,
                "SELECT COUNT(*) AS total FROM maintenance_requests"
            );

            $openMaintenance = (int)dashValue(
                $conn,
                "SELECT COUNT(*) AS total FROM maintenance_requests WHERE status = 'open'"
            );

            $assignedMaintenance = (int)dashValue(
                $conn,
                "SELECT COUNT(*) AS total FROM maintenance_requests WHERE status = 'assigned'"
            );

            $inProgressMaintenance = (int)dashValue(
                $conn,
                "SELECT COUNT(*) AS total FROM maintenance_requests WHERE status = 'in_progress'"
            );

            $onHoldMaintenance = (int)dashValue(
                $conn,
                "SELECT COUNT(*) AS total FROM maintenance_requests WHERE status = 'on_hold'"
            );

            $completedMaintenance = (int)dashValue(
                $conn,
                "SELECT COUNT(*) AS total FROM maintenance_requests WHERE status = 'completed'"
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
                WHERE status != 'cancelled'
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

            LEFT JOIN rooms r ON m.room_id = r.id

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

    /* RECENT BOOKINGS */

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

            LEFT JOIN rooms r ON o.room_id = r.id

            ORDER BY o.created_at DESC
            LIMIT 6
            "
        );
    }
}

/* =========================================================
   RESTAURANT DASHBOARD DATA
========================================================= */

if ($isRestaurantStaff) {

    /* ORDER METRICS */

    if ($canViewRestaurantOrders) {

        $restaurantTotalOrders = (int)dashValue(
            $conn,
            "SELECT COUNT(*) AS total FROM restaurant_orders"
        );

        $restaurantTodayOrders = (int)dashValue(
            $conn,
            "
            SELECT COUNT(*) AS total
            FROM restaurant_orders
            WHERE DATE(created_at) = '$today'
            "
        );

        $restaurantPendingOrders = (int)dashValue(
            $conn,
            "
            SELECT COUNT(*) AS total
            FROM restaurant_orders
            WHERE order_status = 'pending'
            "
        );

        $restaurantAcceptedOrders = (int)dashValue(
            $conn,
            "
            SELECT COUNT(*) AS total
            FROM restaurant_orders
            WHERE order_status = 'accepted'
            "
        );

        $restaurantPreparingOrders = (int)dashValue(
            $conn,
            "
            SELECT COUNT(*) AS total
            FROM restaurant_orders
            WHERE order_status = 'preparing'
            "
        );

        $restaurantReadyOrders = (int)dashValue(
            $conn,
            "
            SELECT COUNT(*) AS total
            FROM restaurant_orders
            WHERE order_status = 'ready'
            "
        );

        $restaurantServedOrders = (int)dashValue(
            $conn,
            "
            SELECT COUNT(*) AS total
            FROM restaurant_orders
            WHERE order_status = 'served'
            "
        );

        $restaurantCompletedOrders = (int)dashValue(
            $conn,
            "
            SELECT COUNT(*) AS total
            FROM restaurant_orders
            WHERE order_status = 'completed'
            "
        );

        $restaurantCancelledOrders = (int)dashValue(
            $conn,
            "
            SELECT COUNT(*) AS total
            FROM restaurant_orders
            WHERE order_status = 'cancelled'
            "
        );

        /*
         * Do not fetch total_amount, payment_mode or payment_status
         * for roles that do not have restaurant payment permission.
         */
        $restaurantRecentOrders = dashRows(
            $conn,
            "
            SELECT
                o.id,
                o.order_number,
                o.customer_name,
                o.customer_type,
                o.table_id,
                o.order_status,
                o.created_at,
                t.table_number,
                t.table_name

            FROM restaurant_orders o

            LEFT JOIN restaurant_tables t
                ON t.id = o.table_id

            ORDER BY o.created_at DESC
            LIMIT 6
            "
        );
    }

    /* TABLE METRICS */

    if ($canViewRestaurantTables) {

        $restaurantTotalTables = (int)dashValue(
            $conn,
            "SELECT COUNT(*) AS total FROM restaurant_tables"
        );

        $restaurantActiveTables = (int)dashValue(
            $conn,
            "
            SELECT COUNT(*) AS total
            FROM restaurant_tables
            WHERE status = 'active'
            "
        );

        $restaurantInactiveTables = (int)dashValue(
            $conn,
            "
            SELECT COUNT(*) AS total
            FROM restaurant_tables
            WHERE status = 'inactive'
            "
        );

        $restaurantSeatingCapacity = (int)dashValue(
            $conn,
            "
            SELECT COALESCE(SUM(capacity), 0) AS total
            FROM restaurant_tables
            WHERE status = 'active'
            "
        );
    }

    /* RESTAURANT PAYMENT METRICS */

    if ($canViewRestaurantFinance) {

        $restaurantPaidAmount = (float)dashValue(
            $conn,
            "
            SELECT COALESCE(SUM(amount), 0) AS total
            FROM restaurant_payments
            WHERE payment_status = 'paid'
            "
        );

        $restaurantPendingAmount = (float)dashValue(
            $conn,
            "
            SELECT COALESCE(SUM(amount), 0) AS total
            FROM restaurant_payments
            WHERE payment_status = 'pending'
            "
        );

        $restaurantRefundedAmount = (float)dashValue(
            $conn,
            "
            SELECT COALESCE(SUM(amount), 0) AS total
            FROM restaurant_payments
            WHERE payment_status = 'refunded'
            "
        );

        $restaurantFailedAmount = (float)dashValue(
            $conn,
            "
            SELECT COALESCE(SUM(amount), 0) AS total
            FROM restaurant_payments
            WHERE payment_status = 'failed'
            "
        );

        $restaurantPaymentCount = (int)dashValue(
            $conn,
            "
            SELECT COUNT(*) AS total
            FROM restaurant_payments
            WHERE payment_status = 'paid'
            "
        );
    }
}

/* =========================================================
   HOTEL RESERVATION PERCENTAGES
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

if (!$isRestaurantStaff) {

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
                'message' => $overdueMaintenance . ' active request(s) are past their due date.'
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

    if (
        $isHousekeeping &&
        $canUpdateMaintenance &&
        $overdueMaintenance > 0
    ) {
        $dashboardAlerts[] = [
            'type' => 'warning',
            'icon' => 'fa-clock',
            'title' => 'Overdue assigned tasks',
            'message' => $overdueMaintenance . ' of your assigned task(s) are overdue.'
        ];
    }
}

/* =========================================================
   MODULE LINKS
========================================================= */

$maintenanceIndexUrl = '/hotel-booking/admin/modules/maintenance/index.php';
$maintenanceCreateUrl = '/hotel-booking/admin/modules/maintenance/add.php';

$restaurantTablesUrl = '/hotel-booking/restaurant/admin/tables.php';
$restaurantOrdersUrl = '/hotel-booking/restaurant/admin/orders.php';
$restaurantMenuUrl = '/hotel-booking/restaurant/admin/menu.php';
$restaurantKitchenUrl = '/hotel-booking/restaurant/kitchen/index.php';
$restaurantPaymentsUrl = '/hotel-booking/restaurant/admin/payments.php';
$restaurantReportsUrl = '/hotel-booking/restaurant/admin/reports.php';

require_once __DIR__ . '/includes/header.php';
?>

<style>
/* =========================================================
   HOTEL LUX - PREMIUM DASHBOARD UI
========================================================= */

.dashboard-page {
    --dash-primary: #7563c7;
    --dash-primary-dark: #55449f;
    --dash-text: #202536;
    --dash-muted: #8790a1;
    --dash-border: #e9ebf1;
    --dash-surface: #ffffff;

    width: 100%;
    color: var(--dash-text);
    padding-bottom: 25px;
}

.dashboard-page * {
    box-sizing: border-box;
}

.dashboard-welcome {
    position: relative;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 24px;
    overflow: hidden;
    margin-bottom: 28px;
    padding: 32px;
    border: 1px solid rgba(255,255,255,.08);
    border-radius: 18px;
    color: #fff;
    background:
        radial-gradient(circle at 85% 10%, rgba(151,129,231,.28), transparent 32%),
        linear-gradient(115deg, #171b35 0%, #29234c 58%, #393064 100%);
    box-shadow: 0 10px 30px rgba(24,27,53,.13);
}

.dashboard-welcome::after {
    content: "";
    position: absolute;
    right: -65px;
    bottom: -150px;
    width: 300px;
    height: 300px;
    border: 1px solid rgba(255,255,255,.09);
    border-radius: 50%;
    pointer-events: none;
}

.dashboard-welcome-content,
.dashboard-welcome-meta {
    position: relative;
    z-index: 1;
}

.dashboard-welcome h1 {
    margin: 0 0 9px;
    color: #fff;
    font-size: 27px;
    font-weight: 750;
    letter-spacing: -.7px;
}

.dashboard-welcome p {
    max-width: 570px;
    margin: 0;
    color: rgba(255,255,255,.72);
    font-size: 13px;
    line-height: 1.7;
}

.dashboard-welcome-meta {
    flex-shrink: 0;
    padding: 13px 17px;
    border: 1px solid rgba(255,255,255,.13);
    border-radius: 12px;
    background: rgba(255,255,255,.07);
    text-align: right;
    backdrop-filter: blur(8px);
}

.dashboard-welcome-meta strong {
    display: block;
    margin-bottom: 5px;
    color: #fff;
    font-size: 13px;
    font-weight: 700;
}

.dashboard-welcome-meta span {
    color: rgba(255,255,255,.65);
    font-size: 11px;
}

.dashboard-section {
    margin-bottom: 30px;
}

.dashboard-section-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 16px;
}

.dashboard-section-header h2 {
    margin: 0;
    color: #252b3d;
    font-size: 17px;
    font-weight: 750;
    letter-spacing: -.25px;
}

.dashboard-section-header p {
    margin: 5px 0 0;
    color: #9299a8;
    font-size: 11px;
    line-height: 1.5;
}

.dashboard-kpi-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 15px;
}

.dashboard-kpi {
    position: relative;
    min-width: 0;
    padding: 21px;
    overflow: hidden;
    border: 1px solid var(--dash-border);
    border-radius: 14px;
    background: var(--dash-surface);
    box-shadow: 0 3px 13px rgba(20,25,45,.035);
    transition: transform .22s ease, box-shadow .22s ease, border-color .22s ease;
}

.dashboard-kpi:hover {
    transform: translateY(-3px);
    border-color: #d9d2f2;
    box-shadow: 0 10px 25px rgba(35,30,75,.075);
}

.dashboard-kpi-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 18px;
}

.dashboard-kpi-label {
    color: #7c8495;
    font-size: 11px;
    font-weight: 650;
    line-height: 1.5;
}

.dashboard-kpi-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 39px;
    height: 39px;
    flex-shrink: 0;
    border-radius: 11px;
    background: #f0edff;
    color: #6955bc;
    font-size: 15px;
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
    font-size: 26px;
    font-weight: 780;
    line-height: 1.2;
    letter-spacing: -.7px;
    overflow-wrap: anywhere;
}

.dashboard-kpi-note {
    margin-top: 8px;
    color: #9aa1ae;
    font-size: 10px;
    line-height: 1.5;
}

.dashboard-content-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.65fr) minmax(260px, 1fr);
    gap: 17px;
}

.dashboard-panel {
    min-width: 0;
    padding: 22px;
    border: 1px solid var(--dash-border);
    border-radius: 15px;
    background: #fff;
    box-shadow: 0 3px 13px rgba(20,25,45,.035);
}

.dashboard-panel h3 {
    margin: 0;
    color: #252b3d;
    font-size: 14px;
    font-weight: 750;
}

.dashboard-panel-subtitle {
    margin: 6px 0 20px;
    color: #9299a8;
    font-size: 10px;
    line-height: 1.5;
}

.dashboard-status-row {
    margin-bottom: 19px;
}

.dashboard-status-row:last-child {
    margin-bottom: 0;
}

.dashboard-status-info {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 9px;
    font-size: 11px;
}

.dashboard-status-info span:first-child {
    color: #737c8e;
}

.dashboard-status-info strong {
    color: #30384a;
    font-weight: 700;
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
    transition: width .4s ease;
}

.dashboard-quick-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
}

.dashboard-quick-link {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
    padding: 15px;
    border: 1px solid var(--dash-border);
    border-radius: 12px;
    background: #fff;
    color: #30384a;
    text-decoration: none;
    transition: .2s ease;
}

.dashboard-quick-link:hover {
    transform: translateY(-2px);
    border-color: #c9c0ee;
    background: #faf9ff;
    color: #6955bc;
}

.dashboard-quick-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 37px;
    height: 37px;
    flex-shrink: 0;
    border-radius: 10px;
    background: #f0edff;
    color: #6955bc;
    font-size: 14px;
}

.dashboard-quick-link strong {
    display: block;
    color: inherit;
    font-size: 11px;
    font-weight: 700;
    line-height: 1.4;
}

.dashboard-quick-link small {
    display: block;
    margin-top: 4px;
    color: #9299a8;
    font-size: 9px;
    line-height: 1.4;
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
    border: 1px solid #e9ebf1;
    border-radius: 12px;
    background: #fff;
}

.dashboard-alert-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 37px;
    height: 37px;
    flex-shrink: 0;
    border-radius: 10px;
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
    margin-bottom: 5px;
    color: #30384a;
    font-size: 11px;
    font-weight: 750;
}

.dashboard-alert p {
    margin: 0;
    color: #858d9c;
    font-size: 10px;
    line-height: 1.6;
}

.dashboard-table-wrap {
    width: 100%;
    overflow-x: auto;
    border-radius: 14px;
}

.dashboard-table {
    width: 100%;
    min-width: 650px;
    border-collapse: collapse;
}

.dashboard-table th {
    padding: 14px 13px;
    background: #f8f8fb;
    color: #858d9c;
    font-size: 9px;
    font-weight: 750;
    text-align: left;
    text-transform: uppercase;
    letter-spacing: .55px;
    white-space: nowrap;
}

.dashboard-table td {
    padding: 14px 13px;
    border-bottom: 1px solid #f0f1f5;
    color: #4e5668;
    font-size: 11px;
    white-space: nowrap;
    vertical-align: middle;
}

.dashboard-table tbody tr:hover {
    background: #fbfaff;
}

.dashboard-table tr:last-child td {
    border-bottom: none;
}

.dashboard-guest-name {
    color: #252c3d;
    font-weight: 700;
}

.dashboard-guest-email {
    margin-top: 4px;
    color: #9aa1ae;
    font-size: 9px;
}

.dashboard-status {
    display: inline-flex;
    align-items: center;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 9px;
    font-weight: 750;
    text-transform: capitalize;
    white-space: nowrap;
}

.dashboard-status.confirmed,
.dashboard-status.completed,
.dashboard-status.paid,
.dashboard-status.served {
    background: #e8f7ef;
    color: #218653;
}

.dashboard-status.pending,
.dashboard-status.assigned,
.dashboard-status.on_hold,
.dashboard-status.accepted {
    background: #fff5df;
    color: #a87313;
}

.dashboard-status.cancelled,
.dashboard-status.refunded {
    background: #ffeded;
    color: #c34d4d;
}

.dashboard-status.expired,
.dashboard-status.unpaid {
    background: #eef0f5;
    color: #697386;
}

.dashboard-status.open,
.dashboard-status.ready {
    background: #eaf3ff;
    color: #3975bc;
}

.dashboard-status.in_progress,
.dashboard-status.preparing,
.dashboard-status.partially_paid {
    background: #f0edff;
    color: #6955bc;
}

.dashboard-status.other {
    background: #eef0f5;
    color: #697386;
}

.dashboard-priority {
    font-size: 10px;
    font-weight: 750;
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
    display: inline-flex;
    align-items: center;
    gap: 7px;
    color: #6955bc;
    font-size: 10px;
    font-weight: 750;
    text-decoration: none;
    white-space: nowrap;
}

.dashboard-view-link:hover {
    color: #49378e;
    text-decoration: underline;
}

.dashboard-empty {
    padding: 38px 15px;
    color: #9299a8;
    font-size: 11px;
    text-align: center;
}

.dashboard-empty i {
    display: block;
    margin-bottom: 11px;
    color: #b6bac5;
    font-size: 26px;
}

.dashboard-summary-note {
    color: #9299a8;
    font-size: 10px;
    line-height: 1.7;
}

.dashboard-chart-wrap {
    position: relative;
    width: 100%;
    height: 265px;
}

@media (max-width: 1150px) {
    .dashboard-kpi-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .dashboard-quick-grid {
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
        padding: 23px;
    }

    .dashboard-welcome h1 {
        font-size: 22px;
    }

    .dashboard-welcome-meta {
        width: 100%;
        text-align: left;
    }

    .dashboard-kpi-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }

    .dashboard-kpi {
        padding: 15px;
    }

    .dashboard-kpi-value {
        font-size: 21px;
    }

    .dashboard-kpi-label {
        font-size: 10px;
    }

    .dashboard-kpi-icon {
        width: 34px;
        height: 34px;
        font-size: 13px;
    }

    .dashboard-panel {
        padding: 16px;
    }

    .dashboard-quick-grid {
        grid-template-columns: 1fr;
    }

    .dashboard-section-header {
        align-items: flex-start;
    }

    .dashboard-section-header h2 {
        font-size: 15px;
    }
}

@media (max-width: 380px) {
    .dashboard-kpi-grid {
        grid-template-columns: 1fr;
    }

    .dashboard-welcome {
        padding: 19px;
    }
}
</style>

<div class="dashboard-page">

    <!-- WELCOME -->

    <section class="dashboard-welcome">

        <div class="dashboard-welcome-content">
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

    <!-- =================================================
         RESTAURANT DASHBOARD
    ================================================== -->

    <?php if ($isRestaurantStaff): ?>

        <!-- RESTAURANT MANAGER / SUPERVISOR / CASHIER / WAITER / CHEF -->

        <?php if ($canViewRestaurantOrders): ?>

            <section class="dashboard-section">

                <div class="dashboard-section-header">
                    <div>
                        <h2>Restaurant Operations</h2>
                        <p>Restaurant order activity and service overview</p>
                    </div>

                    <a href="<?= dashEscape($restaurantOrdersUrl) ?>"
                       class="dashboard-view-link">
                        Open Orders
                        <i class="fas fa-arrow-right"></i>
                    </a>
                </div>

                <div class="dashboard-kpi-grid">

                    <div class="dashboard-kpi">
                        <div class="dashboard-kpi-top">
                            <span class="dashboard-kpi-label">Total Orders</span>
                            <span class="dashboard-kpi-icon">
                                <i class="fas fa-receipt"></i>
                            </span>
                        </div>
                        <div class="dashboard-kpi-value">
                            <?= number_format($restaurantTotalOrders) ?>
                        </div>
                        <div class="dashboard-kpi-note">
                            All restaurant orders
                        </div>
                    </div>

                    <div class="dashboard-kpi">
                        <div class="dashboard-kpi-top">
                            <span class="dashboard-kpi-label">Today's Orders</span>
                            <span class="dashboard-kpi-icon blue">
                                <i class="fas fa-calendar-day"></i>
                            </span>
                        </div>
                        <div class="dashboard-kpi-value">
                            <?= number_format($restaurantTodayOrders) ?>
                        </div>
                        <div class="dashboard-kpi-note">
                            Orders created today
                        </div>
                    </div>

                    <div class="dashboard-kpi">
                        <div class="dashboard-kpi-top">
                            <span class="dashboard-kpi-label">Pending Orders</span>
                            <span class="dashboard-kpi-icon orange">
                                <i class="fas fa-clock"></i>
                            </span>
                        </div>
                        <div class="dashboard-kpi-value">
                            <?= number_format($restaurantPendingOrders) ?>
                        </div>
                        <div class="dashboard-kpi-note">
                            Waiting for acceptance
                        </div>
                    </div>

                    <?php if ($canViewRestaurantKitchen): ?>

                        <div class="dashboard-kpi">
                            <div class="dashboard-kpi-top">
                                <span class="dashboard-kpi-label">Accepted Orders</span>
                                <span class="dashboard-kpi-icon blue">
                                    <i class="fas fa-clipboard-check"></i>
                                </span>
                            </div>
                            <div class="dashboard-kpi-value">
                                <?= number_format($restaurantAcceptedOrders) ?>
                            </div>
                            <div class="dashboard-kpi-note">
                                Accepted by the kitchen
                            </div>
                        </div>

                        <div class="dashboard-kpi">
                            <div class="dashboard-kpi-top">
                                <span class="dashboard-kpi-label">Preparing Orders</span>
                                <span class="dashboard-kpi-icon orange">
                                    <i class="fas fa-fire"></i>
                                </span>
                            </div>
                            <div class="dashboard-kpi-value">
                                <?= number_format($restaurantPreparingOrders) ?>
                            </div>
                            <div class="dashboard-kpi-note">
                                Currently being prepared
                            </div>
                        </div>

                        <div class="dashboard-kpi">
                            <div class="dashboard-kpi-top">
                                <span class="dashboard-kpi-label">Ready Orders</span>
                                <span class="dashboard-kpi-icon green">
                                    <i class="fas fa-check-circle"></i>
                                </span>
                            </div>
                            <div class="dashboard-kpi-value">
                                <?= number_format($restaurantReadyOrders) ?>
                            </div>
                            <div class="dashboard-kpi-note">
                                Ready for service
                            </div>
                        </div>

                    <?php endif; ?>

                    <?php if ($canViewRestaurantTables): ?>

                        <div class="dashboard-kpi">
                            <div class="dashboard-kpi-top">
                                <span class="dashboard-kpi-label">Served Orders</span>
                                <span class="dashboard-kpi-icon green">
                                    <i class="fas fa-concierge-bell"></i>
                                </span>
                            </div>
                            <div class="dashboard-kpi-value">
                                <?= number_format($restaurantServedOrders) ?>
                            </div>
                            <div class="dashboard-kpi-note">
                                Orders served to guests
                            </div>
                        </div>

                    <?php endif; ?>

                    <div class="dashboard-kpi">
                        <div class="dashboard-kpi-top">
                            <span class="dashboard-kpi-label">Completed Orders</span>
                            <span class="dashboard-kpi-icon green">
                                <i class="fas fa-check-double"></i>
                            </span>
                        </div>
                        <div class="dashboard-kpi-value">
                            <?= number_format($restaurantCompletedOrders) ?>
                        </div>
                        <div class="dashboard-kpi-note">
                            Completed restaurant orders
                        </div>
                    </div>

                </div>

            </section>

        <?php endif; ?>

        <!-- CHEF KITCHEN OVERVIEW -->

        <?php if ($canViewRestaurantKitchen): ?>

            <section class="dashboard-section">

                <div class="dashboard-section-header">
                    <div>
                        <h2>Kitchen Overview</h2>
                        <p>Live kitchen workload and order preparation status</p>
                    </div>

                    <a href="<?= dashEscape($restaurantKitchenUrl) ?>"
                       class="dashboard-view-link">
                        Open Kitchen Display
                        <i class="fas fa-arrow-right"></i>
                    </a>
                </div>

                <div class="dashboard-content-grid">

                    <div class="dashboard-panel">

                        <h3>Kitchen Workload</h3>
                        <p class="dashboard-panel-subtitle">
                            Current order preparation distribution
                        </p>

                        <?php
                        $kitchenActiveTotal =
                            $restaurantPendingOrders +
                            $restaurantAcceptedOrders +
                            $restaurantPreparingOrders +
                            $restaurantReadyOrders;

                        $kitchenStatuses = [
                            [
                                'label' => 'Pending',
                                'count' => $restaurantPendingOrders,
                                'color' => '#e3aa45'
                            ],
                            [
                                'label' => 'Accepted',
                                'count' => $restaurantAcceptedOrders,
                                'color' => '#3975bc'
                            ],
                            [
                                'label' => 'Preparing',
                                'count' => $restaurantPreparingOrders,
                                'color' => '#7563c7'
                            ],
                            [
                                'label' => 'Ready',
                                'count' => $restaurantReadyOrders,
                                'color' => '#36a875'
                            ]
                        ];
                        ?>

                        <?php foreach ($kitchenStatuses as $item): ?>

                            <?php
                            $percentage = $kitchenActiveTotal > 0
                                ? round(($item['count'] / $kitchenActiveTotal) * 100)
                                : 0;
                            ?>

                            <div class="dashboard-status-row">

                                <div class="dashboard-status-info">
                                    <span><?= dashEscape($item['label']) ?></span>
                                    <strong>
                                        <?= number_format($item['count']) ?>
                                        (<?= $percentage ?>%)
                                    </strong>
                                </div>

                                <div class="dashboard-progress">
                                    <div class="dashboard-progress-fill"
                                         style="width:<?= $percentage ?>%;background:<?= dashEscape($item['color']) ?>;">
                                    </div>
                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>

                    <div class="dashboard-panel">

                        <h3>Kitchen Activity</h3>
                        <p class="dashboard-panel-subtitle">
                            Operational summary
                        </p>

                        <div class="dashboard-status-row">
                            <div class="dashboard-status-info">
                                <span>Active Kitchen Orders</span>
                                <strong><?= number_format($kitchenActiveTotal) ?></strong>
                            </div>
                        </div>

                        <div class="dashboard-status-row">
                            <div class="dashboard-status-info">
                                <span>Ready for Service</span>
                                <strong><?= number_format($restaurantReadyOrders) ?></strong>
                            </div>
                        </div>

                        <div class="dashboard-status-row">
                            <div class="dashboard-status-info">
                                <span>Completed Orders</span>
                                <strong><?= number_format($restaurantCompletedOrders) ?></strong>
                            </div>
                        </div>

                        <a href="<?= dashEscape($restaurantKitchenUrl) ?>"
                           class="dashboard-view-link">
                            Manage Kitchen Orders
                            <i class="fas fa-arrow-right"></i>
                        </a>

                    </div>

                </div>

            </section>

        <?php endif; ?>

        <!-- RESTAURANT TABLE OVERVIEW -->

        <?php if ($canViewRestaurantTables): ?>

            <section class="dashboard-section">

                <div class="dashboard-section-header">
                    <div>
                        <h2>Restaurant Tables</h2>
                        <p>Table inventory and seating capacity</p>
                    </div>

                    <a href="<?= dashEscape($restaurantTablesUrl) ?>"
                       class="dashboard-view-link">
                        Manage Tables
                        <i class="fas fa-arrow-right"></i>
                    </a>
                </div>

                <div class="dashboard-kpi-grid">

                    <div class="dashboard-kpi">
                        <div class="dashboard-kpi-top">
                            <span class="dashboard-kpi-label">Total Tables</span>
                            <span class="dashboard-kpi-icon">
                                <i class="fas fa-chair"></i>
                            </span>
                        </div>
                        <div class="dashboard-kpi-value">
                            <?= number_format($restaurantTotalTables) ?>
                        </div>
                        <div class="dashboard-kpi-note">
                            Registered restaurant tables
                        </div>
                    </div>

                    <div class="dashboard-kpi">
                        <div class="dashboard-kpi-top">
                            <span class="dashboard-kpi-label">Active Tables</span>
                            <span class="dashboard-kpi-icon green">
                                <i class="fas fa-check-circle"></i>
                            </span>
                        </div>
                        <div class="dashboard-kpi-value">
                            <?= number_format($restaurantActiveTables) ?>
                        </div>
                        <div class="dashboard-kpi-note">
                            Tables available for restaurant operations
                        </div>
                    </div>

                    <div class="dashboard-kpi">
                        <div class="dashboard-kpi-top">
                            <span class="dashboard-kpi-label">Inactive Tables</span>
                            <span class="dashboard-kpi-icon orange">
                                <i class="fas fa-ban"></i>
                            </span>
                        </div>
                        <div class="dashboard-kpi-value">
                            <?= number_format($restaurantInactiveTables) ?>
                        </div>
                        <div class="dashboard-kpi-note">
                            Deactivated tables
                        </div>
                    </div>

                    <div class="dashboard-kpi">
                        <div class="dashboard-kpi-top">
                            <span class="dashboard-kpi-label">Seating Capacity</span>
                            <span class="dashboard-kpi-icon blue">
                                <i class="fas fa-users"></i>
                            </span>
                        </div>
                        <div class="dashboard-kpi-value">
                            <?= number_format($restaurantSeatingCapacity) ?>
                        </div>
                        <div class="dashboard-kpi-note">
                            Combined capacity of active tables
                        </div>
                    </div>

                </div>

            </section>

        <?php endif; ?>

        <!-- CASHIER / RESTAURANT MANAGER FINANCIAL OVERVIEW -->

        <?php if ($canViewRestaurantFinance): ?>

            <section class="dashboard-section">

                <div class="dashboard-section-header">
                    <div>
                        <h2>Restaurant Financial Overview</h2>
                        <p>Restaurant payment collection and transaction status</p>
                    </div>

                    <a href="<?= dashEscape($restaurantPaymentsUrl) ?>"
                       class="dashboard-view-link">
                        Open Payments
                        <i class="fas fa-arrow-right"></i>
                    </a>
                </div>

                <div class="dashboard-kpi-grid">

                    <div class="dashboard-kpi">
                        <div class="dashboard-kpi-top">
                            <span class="dashboard-kpi-label">Collected Payments</span>
                            <span class="dashboard-kpi-icon green">
                                <i class="fas fa-wallet"></i>
                            </span>
                        </div>
                        <div class="dashboard-kpi-value">
                            <?= money($restaurantPaidAmount) ?>
                        </div>
                        <div class="dashboard-kpi-note">
                            Successfully paid restaurant transactions
                        </div>
                    </div>

                    <div class="dashboard-kpi">
                        <div class="dashboard-kpi-top">
                            <span class="dashboard-kpi-label">Pending Payments</span>
                            <span class="dashboard-kpi-icon orange">
                                <i class="fas fa-clock"></i>
                            </span>
                        </div>
                        <div class="dashboard-kpi-value">
                            <?= money($restaurantPendingAmount) ?>
                        </div>
                        <div class="dashboard-kpi-note">
                            Transactions awaiting confirmation
                        </div>
                    </div>

                    <div class="dashboard-kpi">
                        <div class="dashboard-kpi-top">
                            <span class="dashboard-kpi-label">Refunded Amount</span>
                            <span class="dashboard-kpi-icon red">
                                <i class="fas fa-undo"></i>
                            </span>
                        </div>
                        <div class="dashboard-kpi-value">
                            <?= money($restaurantRefundedAmount) ?>
                        </div>
                        <div class="dashboard-kpi-note">
                            Transactions marked as refunded
                        </div>
                    </div>

                    <div class="dashboard-kpi">
                        <div class="dashboard-kpi-top">
                            <span class="dashboard-kpi-label">Failed Payments</span>
                            <span class="dashboard-kpi-icon red">
                                <i class="fas fa-times-circle"></i>
                            </span>
                        </div>
                        <div class="dashboard-kpi-value">
                            <?= money($restaurantFailedAmount) ?>
                        </div>
                        <div class="dashboard-kpi-note">
                            Transactions marked as failed
                        </div>
                    </div>

                    <div class="dashboard-kpi">
                        <div class="dashboard-kpi-top">
                            <span class="dashboard-kpi-label">Successful Transactions</span>
                            <span class="dashboard-kpi-icon blue">
                                <i class="fas fa-receipt"></i>
                            </span>
                        </div>
                        <div class="dashboard-kpi-value">
                            <?= number_format($restaurantPaymentCount) ?>
                        </div>
                        <div class="dashboard-kpi-note">
                            Payments marked as paid
                        </div>
                    </div>

                </div>

                <div class="dashboard-panel" style="margin-top:16px;">

                    <h3>Payment Collection Summary</h3>

                    <p class="dashboard-panel-subtitle">
                        Figures are based on restaurant_payments records.
                        Partial payments are counted as individual successful transactions.
                    </p>

                    <div class="dashboard-status-row">
                        <div class="dashboard-status-info">
                            <span>Paid</span>
                            <strong><?= money($restaurantPaidAmount) ?></strong>
                        </div>
                    </div>

                    <div class="dashboard-status-row">
                        <div class="dashboard-status-info">
                            <span>Pending</span>
                            <strong><?= money($restaurantPendingAmount) ?></strong>
                        </div>
                    </div>

                    <div class="dashboard-status-row">
                        <div class="dashboard-status-info">
                            <span>Refunded</span>
                            <strong><?= money($restaurantRefundedAmount) ?></strong>
                        </div>
                    </div>

                    <div class="dashboard-status-row">
                        <div class="dashboard-status-info">
                            <span>Failed</span>
                            <strong><?= money($restaurantFailedAmount) ?></strong>
                        </div>
                    </div>

                </div>

            </section>

        <?php endif; ?>

        <!-- RECENT RESTAURANT ORDERS -->

        <?php if ($canViewRestaurantOrders): ?>

            <section class="dashboard-section">

                <div class="dashboard-section-header">
                    <div>
                        <h2>Recent Restaurant Orders</h2>
                        <p>Latest six restaurant orders</p>
                    </div>

                    <a href="<?= dashEscape($restaurantOrdersUrl) ?>"
                       class="dashboard-view-link">
                        View All Orders
                        <i class="fas fa-arrow-right"></i>
                    </a>
                </div>

                <div class="dashboard-panel" style="padding:0;">

                    <?php if (!empty($restaurantRecentOrders)): ?>

                        <div class="dashboard-table-wrap">

                            <table class="dashboard-table">

                                <thead>
                                    <tr>
                                        <th>Order Number</th>
                                        <th>Customer</th>
                                        <th>Order Type</th>
                                        <th>Table</th>
                                        <th>Status</th>
                                        <th>Created</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>

                                <tbody>

                                    <?php foreach ($restaurantRecentOrders as $order): ?>

                                        <?php
                                        $orderStatus = strtolower(
                                            trim($order['order_status'] ?? '')
                                        );

                                        $tableLabel = '—';

                                        if (!empty($order['table_number'])) {
                                            $tableLabel = 'Table ' . $order['table_number'];
                                        } elseif (!empty($order['table_name'])) {
                                            $tableLabel = $order['table_name'];
                                        }

                                        $customerType = ucfirst(
                                            str_replace(
                                                '_',
                                                ' ',
                                                $order['customer_type'] ?? 'guest'
                                            )
                                        );
                                        ?>

                                        <tr>

                                            <td>
                                                <strong>
                                                    <?= dashEscape($order['order_number']) ?>
                                                </strong>
                                            </td>

                                            <td>
                                                <div class="dashboard-guest-name">
                                                    <?= dashEscape($order['customer_name'] ?: 'Guest') ?>
                                                </div>
                                            </td>

                                            <td>
                                                <?= dashEscape($customerType) ?>
                                            </td>

                                            <td>
                                                <?= dashEscape($tableLabel) ?>
                                            </td>

                                            <td>
                                                <span class="dashboard-status <?= dashEscape(dashStatusClass($orderStatus)) ?>">
                                                    <?= dashEscape(str_replace('_', ' ', $orderStatus)) ?>
                                                </span>
                                            </td>

                                            <td>
                                                <?= dashDate($order['created_at'], 'd M Y, h:i A') ?>
                                            </td>

                                            <td>
                                                <a class="dashboard-view-link"
                                                   href="<?= dashEscape($restaurantOrdersUrl) ?>">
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
                            <i class="fas fa-receipt"></i>
                            No restaurant orders found.
                        </div>

                    <?php endif; ?>

                </div>

            </section>

        <?php endif; ?>

        <!-- RESTAURANT QUICK ACCESS -->

        <section class="dashboard-section">

            <div class="dashboard-section-header">
                <div>
                    <h2>Restaurant Quick Access</h2>
                    <p>Navigate to the restaurant modules available to your role</p>
                </div>
            </div>

            <div class="dashboard-quick-grid">

                <?php if ($canViewRestaurantOrders): ?>

                    <a href="<?= dashEscape($restaurantOrdersUrl) ?>"
                       class="dashboard-quick-link">
                        <span class="dashboard-quick-icon">
                            <i class="fas fa-receipt"></i>
                        </span>
                        <span>
                            <strong>Restaurant Orders</strong>
                            <small>View and manage restaurant orders</small>
                        </span>
                    </a>

                <?php endif; ?>

                <?php if ($canViewRestaurantTables): ?>

                    <a href="<?= dashEscape($restaurantTablesUrl) ?>"
                       class="dashboard-quick-link">
                        <span class="dashboard-quick-icon">
                            <i class="fas fa-chair"></i>
                        </span>
                        <span>
                            <strong>Restaurant Tables</strong>
                            <small>Manage tables and QR codes</small>
                        </span>
                    </a>

                <?php endif; ?>

                <?php if ($canViewRestaurantKitchen): ?>

                    <a href="<?= dashEscape($restaurantKitchenUrl) ?>"
                       class="dashboard-quick-link">
                        <span class="dashboard-quick-icon">
                            <i class="fas fa-fire"></i>
                        </span>
                        <span>
                            <strong>Kitchen Display</strong>
                            <small>Manage kitchen order preparation</small>
                        </span>
                    </a>

                <?php endif; ?>

                <?php if ($canViewRestaurantPayments): ?>

                    <a href="<?= dashEscape($restaurantPaymentsUrl) ?>"
                       class="dashboard-quick-link">
                        <span class="dashboard-quick-icon">
                            <i class="fas fa-wallet"></i>
                        </span>
                        <span>
                            <strong>Restaurant Payments</strong>
                            <small>Collect and review payments</small>
                        </span>
                    </a>

                <?php endif; ?>

                <?php if ($canViewRestaurantReports): ?>

                    <a href="<?= dashEscape($restaurantReportsUrl) ?>"
                       class="dashboard-quick-link">
                        <span class="dashboard-quick-icon">
                            <i class="fas fa-chart-line"></i>
                        </span>
                        <span>
                            <strong>Restaurant Reports</strong>
                            <small>Review restaurant performance</small>
                        </span>
                    </a>

                <?php endif; ?>

                <?php if ($isRestaurantManager || $isRestaurantSupervisor): ?>

                    <a href="<?= dashEscape($restaurantMenuUrl) ?>"
                       class="dashboard-quick-link">
                        <span class="dashboard-quick-icon">
                            <i class="fas fa-utensils"></i>
                        </span>
                        <span>
                            <strong>Restaurant Menu</strong>
                            <small>Open restaurant menu management</small>
                        </span>
                    </a>

                <?php endif; ?>

            </div>

        </section>

    <?php endif; ?>

    <!-- =================================================
         HOTEL DASHBOARD
         Restaurant roles never render these sections.
    ================================================== -->

    <?php if (!$isRestaurantStaff): ?>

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
                                <?= (int)$availabilityPercentage ?>% of room inventory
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
                                <?= (int)$confirmedPercentage ?>% of total reservations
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

        <?php if ($isAccountant && $canViewRevenue): ?>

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

        <?php elseif ($isAccountant): ?>

            <section class="dashboard-section">
                <div class="dashboard-panel">
                    <h3>Revenue access is not enabled</h3>
                    <p class="dashboard-panel-subtitle">
                        Your staff account currently does not have permission to view financial information.
                        Contact an administrator if you believe this is incorrect.
                    </p>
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

                    <?php
                    $maintenanceCards = [
                        [
                            'label' => 'Total Requests',
                            'value' => $totalMaintenance,
                            'note' => 'All maintenance records',
                            'icon' => 'fa-clipboard-list',
                            'class' => ''
                        ],
                        [
                            'label' => 'Open Requests',
                            'value' => $openMaintenance,
                            'note' => 'Waiting for assignment',
                            'icon' => 'fa-inbox',
                            'class' => 'blue'
                        ],
                        [
                            'label' => 'Assigned Requests',
                            'value' => $assignedMaintenance,
                            'note' => 'Assigned to maintenance staff',
                            'icon' => 'fa-user-check',
                            'class' => ''
                        ],
                        [
                            'label' => 'In Progress',
                            'value' => $inProgressMaintenance,
                            'note' => 'Currently being worked on',
                            'icon' => 'fa-tools',
                            'class' => ''
                        ],
                        [
                            'label' => 'On Hold',
                            'value' => $onHoldMaintenance,
                            'note' => 'Temporarily paused requests',
                            'icon' => 'fa-pause-circle',
                            'class' => 'orange'
                        ],
                        [
                            'label' => 'Completed Requests',
                            'value' => $completedMaintenance,
                            'note' => 'Successfully completed requests',
                            'icon' => 'fa-check-circle',
                            'class' => 'green'
                        ],
                        [
                            'label' => 'Overdue Requests',
                            'value' => $overdueMaintenance,
                            'note' => 'Active requests past their due date',
                            'icon' => 'fa-clock',
                            'class' => 'red'
                        ],
                        [
                            'label' => 'Urgent Requests',
                            'value' => $urgentMaintenance,
                            'note' => 'Unresolved urgent-priority requests',
                            'icon' => 'fa-exclamation-triangle',
                            'class' => 'red'
                        ]
                    ];
                    ?>

                    <?php foreach ($maintenanceCards as $card): ?>

                        <div class="dashboard-kpi">

                            <div class="dashboard-kpi-top">
                                <span class="dashboard-kpi-label">
                                    <?= dashEscape($card['label']) ?>
                                </span>

                                <span class="dashboard-kpi-icon <?= dashEscape($card['class']) ?>">
                                    <i class="fas <?= dashEscape($card['icon']) ?>"></i>
                                </span>
                            </div>

                            <div class="dashboard-kpi-value">
                                <?= number_format((int)$card['value']) ?>
                            </div>

                            <div class="dashboard-kpi-note">
                                <?= dashEscape($card['note']) ?>
                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

            </section>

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

                    <?php
                    $reportedCards = [
                        [
                            'label' => 'My Reports',
                            'value' => $myReportedMaintenance,
                            'note' => 'Maintenance issues reported by you',
                            'icon' => 'fa-clipboard-list',
                            'class' => ''
                        ],
                        [
                            'label' => 'Awaiting Action',
                            'value' => $myOpenMaintenance,
                            'note' => 'Open or assigned reports',
                            'icon' => 'fa-clock',
                            'class' => 'orange'
                        ],
                        [
                            'label' => 'In Progress',
                            'value' => $myInProgressMaintenance,
                            'note' => 'Reports currently being handled',
                            'icon' => 'fa-tools',
                            'class' => ''
                        ],
                        [
                            'label' => 'Completed Reports',
                            'value' => $myCompletedMaintenance,
                            'note' => 'Successfully resolved reports',
                            'icon' => 'fa-check-circle',
                            'class' => 'green'
                        ]
                    ];
                    ?>

                    <?php foreach ($reportedCards as $card): ?>

                        <div class="dashboard-kpi">

                            <div class="dashboard-kpi-top">
                                <span class="dashboard-kpi-label">
                                    <?= dashEscape($card['label']) ?>
                                </span>

                                <span class="dashboard-kpi-icon <?= dashEscape($card['class']) ?>">
                                    <i class="fas <?= dashEscape($card['icon']) ?>"></i>
                                </span>
                            </div>

                            <div class="dashboard-kpi-value">
                                <?= number_format((int)$card['value']) ?>
                            </div>

                            <div class="dashboard-kpi-note">
                                <?= dashEscape($card['note']) ?>
                            </div>

                        </div>

                    <?php endforeach; ?>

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

                    <?php
                    $assignedCards = [
                        [
                            'label' => 'Assigned Tasks',
                            'value' => $myAssignedMaintenance,
                            'note' => 'All requests assigned to you',
                            'icon' => 'fa-clipboard-list',
                            'class' => ''
                        ],
                        [
                            'label' => 'Waiting / Assigned',
                            'value' => $myOpenMaintenance,
                            'note' => 'Tasks awaiting work',
                            'icon' => 'fa-hourglass-half',
                            'class' => 'orange'
                        ],
                        [
                            'label' => 'In Progress',
                            'value' => $myInProgressMaintenance,
                            'note' => 'Tasks currently being handled',
                            'icon' => 'fa-tools',
                            'class' => ''
                        ],
                        [
                            'label' => 'Completed Tasks',
                            'value' => $myCompletedMaintenance,
                            'note' => 'Your completed tasks',
                            'icon' => 'fa-check-circle',
                            'class' => 'green'
                        ]
                    ];
                    ?>

                    <?php foreach ($assignedCards as $card): ?>

                        <div class="dashboard-kpi">

                            <div class="dashboard-kpi-top">
                                <span class="dashboard-kpi-label">
                                    <?= dashEscape($card['label']) ?>
                                </span>

                                <span class="dashboard-kpi-icon <?= dashEscape($card['class']) ?>">
                                    <i class="fas <?= dashEscape($card['icon']) ?>"></i>
                                </span>
                            </div>

                            <div class="dashboard-kpi-value">
                                <?= number_format((int)$card['value']) ?>
                            </div>

                            <div class="dashboard-kpi-note">
                                <?= dashEscape($card['note']) ?>
                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

            </section>

        <?php endif; ?>

        <!-- HOTEL REVENUE ANALYTICS -->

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
                                    (<?= (int)$item['percentage'] ?>%)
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

        <!-- HOTEL QUICK ACCESS -->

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

                                        $location = ($maintenance['scope'] ?? '') === 'property'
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

    <?php endif; ?>

</div>

<!-- =====================================================
     HOTEL REVENUE CHART
===================================================== -->

<?php if (!$isRestaurantStaff && $canViewRevenue): ?>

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

            interaction: {
                intersect: false,
                mode: 'index'
            },

            plugins: {

                legend: {
                    display: false
                },

                tooltip: {

                    backgroundColor: '#202536',
                    padding: 12,
                    displayColors: false,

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

                    border: {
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

                    border: {
                        display: false,
                        dash: [4, 4]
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

<!-- =====================================================
     ADMIN FOOTER + STAFF AI CONCIERGE
===================================================== -->

<?php
require_once __DIR__ . '/includes/footer.php';
?>
