<?php

declare(strict_types=1);

/* =========================================================
   HOTEL LUX - CENTRAL AUTHENTICATION & RBAC
========================================================= */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* =========================================================
   PREVENT PROTECTED PAGE CACHING
========================================================= */

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");

/* =========================================================
   DATABASE
========================================================= */

require_once __DIR__ . "/db.php";

/* =========================================================
   ALLOWED ROLES
========================================================= */

$allowedRoles = [

    // Hotel roles
    'admin',
    'manager',
    'receptionist',
    'housekeeping',
    'accountant',

    // Restaurant roles
    'restaurant_manager',
    'restaurant_supervisor',
    'cashier',
    'waiter',
    'chef'

];

/* =========================================================
   ROLE LABELS
========================================================= */

$roleLabels = [

    // Hotel roles
    'admin'                  => 'Administrator',
    'manager'                => 'Hotel Manager',
    'receptionist'           => 'Receptionist',
    'housekeeping'           => 'Housekeeping Staff',
    'accountant'             => 'Accountant',

    // Restaurant roles
    'restaurant_manager'    => 'Restaurant Manager',
    'restaurant_supervisor' => 'Restaurant Supervisor',
    'cashier'               => 'Cashier',
    'waiter'                => 'Waiter',
    'chef'                  => 'Chef'

];

/* =========================================================
   CENTRAL ROLE PERMISSIONS
========================================================= */

$hotelLuxPermissions = [

    /* =====================================================
       ADMIN - FULL HOTEL + RESTAURANT ACCESS
    ====================================================== */

    'admin' => [

        'ai_assist',

        'dashboard',
        'rooms',
        'availability',
        'bookings',
        'calendar',
        'customers',

        'maintenance',
        'maintenance_create',
        'maintenance_manage',
        'maintenance_update',

        'contact_messages',

        'expenses',
        'expenses_manage',
        'expenses_delete',
        'expense_reports',

        'revenue',
        'staff',

        // Hotel stay workflow
        'checkin_manage',
        'checkout_manage',
        'checkout_override',
        'checkout_clearance',
        'checkout_payment_verify',

        // Restaurant management
        'restaurant',
        'restaurant_dashboard',
        'restaurant_tables',
        'restaurant_menu',
        'restaurant_orders',
        'restaurant_kitchen',
        'restaurant_payments',
        'restaurant_reports',
        'restaurant_feedback'

    ],

    /* =====================================================
       HOTEL MANAGER - HOTEL + RESTAURANT OPERATIONS
    ====================================================== */

    'manager' => [

        'ai_assist',

        'dashboard',
        'rooms',
        'availability',
        'bookings',
        'calendar',
        'customers',

        'maintenance',
        'maintenance_create',
        'maintenance_manage',
        'maintenance_update',

        'contact_messages',

        'expenses',
        'expenses_manage',
        'expenses_delete',
        'expense_reports',

        'revenue',

        // Hotel stay workflow
        'checkin_manage',
        'checkout_manage',
        'checkout_override',
        'checkout_clearance',
        'checkout_payment_verify',

        // Restaurant management
        'restaurant',
        'restaurant_dashboard',
        'restaurant_tables',
        'restaurant_menu',
        'restaurant_orders',
        'restaurant_kitchen',
        'restaurant_payments',
        'restaurant_reports',
        'restaurant_feedback'

    ],

    /* =====================================================
       RECEPTIONIST - FRONT DESK + LIMITED RESTAURANT
    ====================================================== */

    'receptionist' => [

        'ai_assist',

        'dashboard',
        'availability',
        'bookings',
        'calendar',
        'customers',

        'maintenance',
        'maintenance_create',

        'contact_messages',

        'checkin_manage',
        'checkout_manage',

        // Limited restaurant access
        'restaurant',
        'restaurant_orders',
        'restaurant_payments'

    ],

    /* =====================================================
       HOUSEKEEPING - ROOM OPERATIONS ONLY
    ====================================================== */

    'housekeeping' => [

        'ai_assist',

        'dashboard',
        'availability',

        'maintenance',
        'maintenance_update',

        'checkout_clearance'

    ],

    /* =====================================================
       ACCOUNTANT - FINANCIAL OPERATIONS
    ====================================================== */

    'accountant' => [

        'ai_assist',

        'dashboard',

        'expenses',
        'expenses_manage',
        'expense_reports',

        'revenue',

        'checkout_payment_verify',

        // Restaurant financial access
        'restaurant',
        'restaurant_payments',
        'restaurant_reports'

    ],

    /* =====================================================
       RESTAURANT MANAGER
       Full restaurant operational management
    ====================================================== */

    'restaurant_manager' => [

        'restaurant',

        'restaurant_dashboard',
        'restaurant_tables',
        'restaurant_menu',
        'restaurant_orders',
        'restaurant_kitchen',
        'restaurant_payments',
        'restaurant_reports',
        'restaurant_feedback'

    ],

    /* =====================================================
       RESTAURANT SUPERVISOR
       Floor and operational supervision
       No payment management or financial reports
    ====================================================== */

    'restaurant_supervisor' => [

        'restaurant',

        'restaurant_dashboard',
        'restaurant_tables',
        'restaurant_orders',
        'restaurant_kitchen',
        'restaurant_feedback',

    ],

    /* =====================================================
       CASHIER
       Billing and payment operations
    ====================================================== */

    'cashier' => [

        'restaurant',

        'restaurant_dashboard',
        'restaurant_tables',
        'restaurant_orders',
        'restaurant_payments'

    ],

    /* =====================================================
       WAITER
       Table service and order operations
    ====================================================== */

    'waiter' => [

        'restaurant',

        'restaurant_tables',
        'restaurant_orders'

    ],

    /* =====================================================
       CHEF
       Kitchen and food order operations
    ====================================================== */

    'chef' => [

        'restaurant',

        'restaurant_orders',
        'restaurant_kitchen'

    ]

];

/* =========================================================
   PERMISSION CHECK
========================================================= */

if (!function_exists('hotelLuxCanAccess')) {

    function hotelLuxCanAccess($permission): bool
    {
        global $hotelLuxPermissions;

        $role = $_SESSION['admin_role'] ?? '';

        if (!is_string($permission) || $permission === '') {
            return false;
        }

        return in_array(
            $permission,
            $hotelLuxPermissions[$role] ?? [],
            true
        );
    }

}

/* =========================================================
   REQUIRE PERMISSION - SERVER SIDE PROTECTION
========================================================= */

if (!function_exists('hotelLuxRequirePermission')) {

    function hotelLuxRequirePermission($permission): void
    {

        if (!hotelLuxCanAccess($permission)) {

            http_response_code(403);

            $roleLabel = htmlspecialchars(
                $_SESSION['admin_role_label'] ?? 'Staff',
                ENT_QUOTES,
                'UTF-8'
            );

            echo '<!DOCTYPE html>
            <html lang="en">

            <head>

                <meta charset="UTF-8">

                <meta name="viewport" content="width=device-width, initial-scale=1">

                <title>Access Denied | HotelLux</title>

                <style>

                    * {
                        box-sizing: border-box;
                    }

                    body {
                        margin: 0;
                        min-height: 100vh;
                        display: flex;
                        align-items: center;
                        justify-content: center;
                        padding: 20px;
                        background: #f5f5fa;
                        font-family: Arial, sans-serif;
                        color: #20243a;
                    }

                    .denied {
                        max-width: 440px;
                        width: 100%;
                        background: #fff;
                        padding: 40px 30px;
                        border: 1px solid #e9eaf0;
                        border-radius: 14px;
                        text-align: center;
                    }

                    .denied-icon {
                        width: 58px;
                        height: 58px;
                        margin: 0 auto 20px;
                        display: flex;
                        align-items: center;
                        justify-content: center;
                        border-radius: 50%;
                        background: #fff0f0;
                        color: #c34f58;
                        font-size: 25px;
                    }

                    h1 {
                        font-size: 23px;
                        margin: 0 0 12px;
                    }

                    p {
                        font-size: 14px;
                        color: #777f91;
                        line-height: 1.7;
                    }

                    a {
                        display: inline-block;
                        margin-top: 15px;
                        padding: 12px 20px;
                        border-radius: 8px;
                        background: #51439a;
                        color: #fff;
                        text-decoration: none;
                        font-size: 13px;
                        font-weight: 700;
                    }

                    a:hover {
                        background: #40347f;
                    }

                </style>

            </head>

            <body>

                <div class="denied">

                    <div class="denied-icon">
                        &#128274;
                    </div>

                    <h1>Access Denied</h1>

                    <p>
                        Your role (' . $roleLabel . ')
                        does not have permission to access this module.
                    </p>

                    <a href="/hotel-booking/admin/dashboard.php">
                        Return to Dashboard
                    </a>

                </div>

            </body>

            </html>';

            exit();

        }

    }

}

/* =========================================================
   SECURE SESSION TERMINATION
========================================================= */

if (!function_exists('hotelLuxDestroyAdminSession')) {

    function hotelLuxDestroyAdminSession(): void
    {

        $_SESSION = [];

        if (ini_get("session.use_cookies")) {

            $params = session_get_cookie_params();

            setcookie(
                session_name(),
                '',
                [
                    'expires' => time() - 42000,
                    'path' => $params['path'],
                    'domain' => $params['domain'],
                    'secure' => $params['secure'],
                    'httponly' => $params['httponly'],
                    'samesite' => $params['samesite'] ?? 'Lax'
                ]
            );

        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }

    }

}

/* =========================================================
   AUTHENTICATION CHECK
========================================================= */

if (
    empty($_SESSION['admin_email']) ||
    empty($_SESSION['admin_id'])
) {

    header("Location: /hotel-booking/admin/login.php");
    exit();

}

/* =========================================================
   VERIFY STAFF ACCOUNT FROM DATABASE
========================================================= */

$stmt = $conn->prepare("
    SELECT
        id,
        staff_id,
        name,
        email,
        role,
        status

    FROM admins

    WHERE id = ?

    LIMIT 1
");

if (!$stmt) {

    http_response_code(500);

    exit("Authentication verification failed. Please try again later.");

}

$adminId = (int)$_SESSION['admin_id'];

$stmt->bind_param("i", $adminId);

if (!$stmt->execute()) {

    $stmt->close();

    http_response_code(500);

    exit("Authentication verification failed. Please try again later.");

}

$result = $stmt->get_result();

$staff = $result ? $result->fetch_assoc() : null;

$stmt->close();

/* =========================================================
   REJECT DELETED OR INACTIVE STAFF
========================================================= */

if (
    !$staff ||
    strtolower(trim((string)$staff['status'])) !== 'active'
) {

    hotelLuxDestroyAdminSession();

    header("Location: /hotel-booking/admin/login.php?error=inactive");

    exit();

}

/* =========================================================
   VALIDATE ROLE
========================================================= */

$staffRole = trim((string)($staff['role'] ?? ''));

if (
    $staffRole === '' ||
    !in_array($staffRole, $allowedRoles, true)
) {

    hotelLuxDestroyAdminSession();

    header("Location: /hotel-booking/admin/login.php?error=invalid_role");

    exit();

}

/* =========================================================
   REFRESH SESSION FROM DATABASE
========================================================= */

$_SESSION['admin_id'] = (int)$staff['id'];

$_SESSION['admin_staff_id'] = $staff['staff_id'] ?? '';

$_SESSION['admin_name'] = $staff['name'] ?? 'Administrator';

$_SESSION['admin_email'] = $staff['email'];

$_SESSION['admin_role'] = $staffRole;

$_SESSION['admin_role_label'] = $roleLabels[$staffRole];

/* =========================================================
   AUTHENTICATION COMPLETE
========================================================= */

?>
