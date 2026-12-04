
<?php

/* =========================================================
   HOTEL LUX - PROFESSIONAL ADMIN SIDEBAR
========================================================= */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$currentPage = basename($_SERVER['PHP_SELF']);
$currentPath = str_replace('\\', '/', $_SERVER['PHP_SELF']);

$adminRole = $_SESSION['admin_role'] ?? 'admin';

/* =========================================================
   ROLE-BASED SIDEBAR PERMISSIONS

   Menu visibility only.
   Actual page access must be protected by auth_check.php.
========================================================= */

$sidebarPermissions = [

    'admin' => [
        'dashboard',
        'rooms',
        'availability',
        'bookings',
        'calendar',
        'customers',
        'maintenance',
        'expenses',
        'expense_reports',
        'revenue',
        'staff'
    ],

    'manager' => [
        'dashboard',
        'rooms',
        'availability',
        'bookings',
        'calendar',
        'customers',
        'maintenance',
        'expenses',
        'expense_reports',
        'revenue'
    ],

    'receptionist' => [
        'dashboard',
        'availability',
        'bookings',
        'calendar',
        'customers',

        // Maintenance reporting only
        'maintenance'
    ],

    'housekeeping' => [
        'dashboard',
        'availability',
        'maintenance'
    ],

    'accountant' => [
        'dashboard',
        'expenses',
        'expense_reports',
        'revenue'
    ]

];

$allowedMenuItems = $sidebarPermissions[$adminRole] ?? [];

/* =========================================================
   HELPER FUNCTIONS
========================================================= */

if (!function_exists('sidebarCanAccess')) {

    function sidebarCanAccess($permission)
    {
        global $allowedMenuItems;

        return in_array($permission, $allowedMenuItems, true);
    }

}

if (!function_exists('sidebarIsActive')) {

    function sidebarIsActive($path, $currentPath)
    {
        return strpos($currentPath, $path) === 0;
    }

}

/* =========================================================
   STAFF INFORMATION
========================================================= */

$adminName = $_SESSION['admin_name'] ?? 'Administrator';

$adminRoleLabel = $_SESSION['admin_role_label']
    ?? ucfirst($adminRole);

$staffId = $_SESSION['admin_staff_id'] ?? '';

?>

<aside class="sidebar">

    <!-- BRAND -->
    <div class="sidebar-brand">

        <a href="/hotel-booking/admin/dashboard.php" class="brand-link">

            <div class="brand-icon">
                <i class="fa-solid fa-hotel"></i>
            </div>

            <div class="brand-text">
                <span class="brand-name">HotelLux</span>
                <span class="brand-subtitle">HOTEL MANAGEMENT</span>
            </div>

        </a>

    </div>


    <!-- NAVIGATION -->
    <div class="sidebar-content">

        <!-- OVERVIEW -->
        <?php if (sidebarCanAccess('dashboard')): ?>

            <div class="nav-section-label">OVERVIEW</div>

            <nav class="nav-menu">

                <a
                    href="/hotel-booking/admin/dashboard.php"
                    class="nav-link <?= (
                        $currentPage === 'dashboard.php' &&
                        strpos($currentPath, '/admin/') !== false
                    ) ? 'active' : '' ?>"
                >

                    <span class="nav-icon">
                        <i class="fa-solid fa-house"></i>
                    </span>

                    <span class="nav-label">Dashboard</span>

                </a>

            </nav>

        <?php endif; ?>


        <!-- HOTEL OPERATIONS -->
        <?php

        $showOperations =
            sidebarCanAccess('rooms') ||
            sidebarCanAccess('availability') ||
            sidebarCanAccess('bookings') ||
            sidebarCanAccess('calendar') ||
            sidebarCanAccess('customers') ||
            sidebarCanAccess('maintenance');

        ?>

        <?php if ($showOperations): ?>

            <div class="nav-section-label">HOTEL OPERATIONS</div>

            <nav class="nav-menu">

                <!-- ROOMS -->
                <?php if (sidebarCanAccess('rooms')): ?>

                    <a
                        href="/hotel-booking/admin/modules/rooms/list.php"
                        class="nav-link <?= (
                            strpos($currentPath, '/admin/modules/rooms/') !== false &&
                            strpos($currentPath, 'availability.php') === false
                        ) ? 'active' : '' ?>"
                    >

                        <span class="nav-icon">
                            <i class="fa-solid fa-bed"></i>
                        </span>

                        <span class="nav-label">Rooms</span>

                    </a>

                <?php endif; ?>


                <!-- ROOM AVAILABILITY -->
                <?php if (sidebarCanAccess('availability')): ?>

                    <a
                        href="/hotel-booking/admin/modules/rooms/availability.php"
                        class="nav-link <?= (
                            strpos($currentPath, '/admin/modules/rooms/availability.php') !== false
                        ) ? 'active' : '' ?>"
                    >

                        <span class="nav-icon">
                            <i class="fa-solid fa-calendar-check"></i>
                        </span>

                        <span class="nav-label">Room Availability</span>

                    </a>

                <?php endif; ?>


                <!-- BOOKINGS -->
                <?php if (sidebarCanAccess('bookings')): ?>

                    <a
                        href="/hotel-booking/admin/modules/bookings/list.php"
                        class="nav-link <?= (
                            strpos($currentPath, '/admin/modules/bookings/') !== false &&
                            strpos($currentPath, 'calendar.php') === false
                        ) ? 'active' : '' ?>"
                    >

                        <span class="nav-icon">
                            <i class="fa-solid fa-book-open"></i>
                        </span>

                        <span class="nav-label">Bookings</span>

                    </a>

                <?php endif; ?>


                <!-- RESERVATION CALENDAR -->
                <?php if (sidebarCanAccess('calendar')): ?>

                    <a
                        href="/hotel-booking/admin/modules/bookings/calendar.php"
                        class="nav-link <?= (
                            strpos($currentPath, '/admin/modules/bookings/calendar.php') !== false
                        ) ? 'active' : '' ?>"
                    >

                        <span class="nav-icon">
                            <i class="fa-solid fa-calendar-days"></i>
                        </span>

                        <span class="nav-label">Reservation Calendar</span>

                    </a>

                <?php endif; ?>


                <!-- CUSTOMERS -->
                <?php if (sidebarCanAccess('customers')): ?>

                    <a
                        href="/hotel-booking/admin/modules/users/list.php"
                        class="nav-link <?= (
                            strpos($currentPath, '/admin/modules/users/') !== false
                        ) ? 'active' : '' ?>"
                    >

                        <span class="nav-icon">
                            <i class="fa-solid fa-users"></i>
                        </span>

                        <span class="nav-label">Customers</span>

                    </a>

                <?php endif; ?>


                <!-- MAINTENANCE -->
                <?php if (sidebarCanAccess('maintenance')): ?>

                    <?php
                    $maintenanceUrl = (
                        $adminRole === 'receptionist'
                    )
                        ? '/hotel-booking/admin/modules/maintenance/add.php'
                        : '/hotel-booking/admin/modules/maintenance/index.php';

                    $maintenanceLabel = (
                        $adminRole === 'receptionist'
                    )
                        ? 'Report Maintenance'
                        : 'Maintenance Management';
                    ?>

                    <a
                        href="<?= htmlspecialchars($maintenanceUrl, ENT_QUOTES, 'UTF-8') ?>"
                        class="nav-link <?= (
                            strpos($currentPath, '/admin/modules/maintenance/') !== false &&
                            $currentPage !== 'history.php'
                        ) ? 'active' : '' ?>"
                    >

                        <span class="nav-icon">
                            <i class="fa-solid fa-screwdriver-wrench"></i>
                        </span>

                        <span class="nav-label">
                            <?= htmlspecialchars($maintenanceLabel, ENT_QUOTES, 'UTF-8') ?>
                        </span>

                    </a>


                    <!-- MAINTENANCE HISTORY: ADMIN / MANAGER / HOUSEKEEPING -->
                    <?php if (
                        in_array($adminRole, ['admin', 'manager', 'housekeeping'], true)
                    ): ?>

                        <a
                            href="/hotel-booking/admin/modules/maintenance/history.php"
                            class="nav-link <?= (
                                $currentPage === 'history.php' &&
                                strpos($currentPath, '/admin/modules/maintenance/') !== false
                            ) ? 'active' : '' ?>"
                        >

                            <span class="nav-icon">
                                <i class="fa-solid fa-clock-rotate-left"></i>
                            </span>

                            <span class="nav-label">Maintenance History</span>

                        </a>

                    <?php endif; ?>

                <?php endif; ?>

            </nav>

        <?php endif; ?>


        <!-- FINANCE -->
        <?php

        $showFinance =
            sidebarCanAccess('expenses') ||
            sidebarCanAccess('expense_reports') ||
            sidebarCanAccess('revenue');

        ?>

        <?php if ($showFinance): ?>

            <div class="nav-section-label">FINANCE</div>

            <nav class="nav-menu">

                <!-- EXPENSE MANAGEMENT -->
                <?php if (sidebarCanAccess('expenses')): ?>

                    <a
                        href="/hotel-booking/admin/modules/expenses/index.php"
                        class="nav-link <?= (
                            strpos($currentPath, '/admin/modules/expenses/') !== false &&
                            !in_array($currentPage, ['reports.php', 'export.php'], true)
                        ) ? 'active' : '' ?>"
                    >

                        <span class="nav-icon">
                            <i class="fa-solid fa-receipt"></i>
                        </span>

                        <span class="nav-label">Expense Management</span>

                    </a>

                <?php endif; ?>


                <!-- EXPENSE REPORTS -->
                <?php if (sidebarCanAccess('expense_reports')): ?>

                    <a
                        href="/hotel-booking/admin/modules/expenses/reports.php"
                        class="nav-link <?= (
                            strpos($currentPath, '/admin/modules/expenses/reports.php') !== false ||
                            strpos($currentPath, '/admin/modules/expenses/export.php') !== false
                        ) ? 'active' : '' ?>"
                    >

                        <span class="nav-icon">
                            <i class="fa-solid fa-chart-pie"></i>
                        </span>

                        <span class="nav-label">Expense Reports</span>

                    </a>

                <?php endif; ?>


                <!-- REVENUE REPORTS -->
                <?php if (sidebarCanAccess('revenue')): ?>

                    <a
                        href="/hotel-booking/admin/modules/reports/revenue.php"
                        class="nav-link <?= (
                            strpos($currentPath, '/admin/modules/reports/') !== false
                        ) ? 'active' : '' ?>"
                    >

                        <span class="nav-icon">
                            <i class="fa-solid fa-chart-line"></i>
                        </span>

                        <span class="nav-label">Revenue Reports</span>

                    </a>

                <?php endif; ?>

            </nav>

        <?php endif; ?>


        <!-- ADMINISTRATION -->
        <?php if (sidebarCanAccess('staff')): ?>

            <div class="nav-section-label">ADMINISTRATION</div>

            <nav class="nav-menu">

                <!-- STAFF MANAGEMENT -->
                <a
                    href="/hotel-booking/admin/modules/staff/list.php"
                    class="nav-link <?= (
                        strpos($currentPath, '/admin/modules/staff/') !== false
                    ) ? 'active' : '' ?>"
                >

                    <span class="nav-icon">
                        <i class="fa-solid fa-user-shield"></i>
                    </span>

                    <span class="nav-label">Staff Management</span>

                </a>

            </nav>

        <?php endif; ?>

    </div>


    <!-- SIDEBAR FOOTER -->
    <div class="sidebar-footer">

        <!-- STAFF PROFILE -->
        <div class="sidebar-staff-info">

            <div class="staff-avatar">
                <i class="fa-solid fa-user"></i>
            </div>

            <div class="staff-details">

                <span class="staff-name">
                    <?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?>
                </span>

                <span class="staff-role">
                    <?= htmlspecialchars($adminRoleLabel, ENT_QUOTES, 'UTF-8') ?>
                </span>

                <?php if (!empty($staffId)): ?>

                    <span class="staff-id">
                        <?= htmlspecialchars($staffId, ENT_QUOTES, 'UTF-8') ?>
                    </span>

                <?php endif; ?>

            </div>

        </div>


        <!-- SYSTEM STATUS -->
        <div class="sidebar-footer-info">

            <div class="footer-status-dot"></div>

            <span>System Online</span>

            <span class="footer-version">v1.1</span>

        </div>


        <!-- LOGOUT -->
        <a
            href="/hotel-booking/admin/logout.php"
            class="logout-link"
            onclick="return confirm('Are you sure you want to logout?')"
        >

            <span class="nav-icon">
                <i class="fa-solid fa-arrow-right-from-bracket"></i>
            </span>

            <span class="nav-label">Logout</span>

        </a>

    </div>

</aside>


<style>

/* =========================================================
   HOTEL LUX - PROFESSIONAL ADMIN SIDEBAR
========================================================= */

.sidebar,
.sidebar * {
    box-sizing: border-box;
}

.sidebar {
    width: 250px;
    height: 100vh;

    position: fixed;
    top: 0;
    left: 0;

    display: flex;
    flex-direction: column;

    background: #101827;
    color: #ffffff;

    padding: 0 13px;

    border-right: 1px solid rgba(255,255,255,0.06);

    z-index: 1000;

    overflow-y: auto;
    overflow-x: hidden;

    transition: transform .3s ease;
}


/* BRAND */

.sidebar-brand {
    padding: 25px 10px 23px;

    border-bottom: 1px solid rgba(255,255,255,0.07);

    margin-bottom: 24px;
}

.brand-link {
    display: flex;
    align-items: center;
    gap: 12px;

    text-decoration: none;
    color: #ffffff;
}

.brand-icon {
    width: 40px;
    height: 40px;

    display: flex;
    align-items: center;
    justify-content: center;

    background: #6957c8;
    color: #ffffff;

    border-radius: 11px;

    font-size: 17px;

    box-shadow: 0 5px 15px rgba(105,87,200,0.25);
}

.brand-text {
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.brand-name {
    font-size: 19px;
    font-weight: 750;
    letter-spacing: -.5px;
    color: #ffffff;
}

.brand-subtitle {
    font-size: 8px;
    font-weight: 700;
    letter-spacing: 1.5px;
    color: #8994a8;
}


/* CONTENT */

.sidebar-content {
    flex: 1;
    padding-bottom: 15px;
}


/* SECTION LABELS */

.nav-section-label {
    padding: 0 12px;
    margin: 22px 0 11px;

    color: #66738a;

    font-size: 9px;
    font-weight: 750;
    letter-spacing: 1.3px;
}

.nav-section-label:first-child {
    margin-top: 0;
}


/* NAVIGATION */

.nav-menu {
    display: flex;
    flex-direction: column;
    gap: 5px;
}


/* LINKS */

.nav-link {
    position: relative;

    display: flex;
    align-items: center;
    gap: 13px;

    width: 100%;
    min-height: 44px;

    padding: 11px 13px;

    color: #a4afc1;
    text-decoration: none;

    border-radius: 8px;

    font-size: 12px;
    font-weight: 550;

    transition:
        background .2s ease,
        color .2s ease,
        transform .2s ease;
}

.nav-icon {
    width: 20px;
    min-width: 20px;

    display: flex;
    align-items: center;
    justify-content: center;

    font-size: 14px;
    color: #8491a7;

    transition: color .2s ease;
}

.nav-label {
    line-height: 1.4;
}


/* HOVER */

.nav-link:hover {
    background: rgba(255,255,255,0.055);
    color: #ffffff;
}

.nav-link:hover .nav-icon {
    color: #c0b5ff;
}


/* ACTIVE */

.nav-link.active {
    background: rgba(112, 92, 214, 0.17);
    color: #ffffff;

    font-weight: 650;
}

.nav-link.active::before {
    content: '';

    position: absolute;
    left: 0;
    top: 9px;
    bottom: 9px;

    width: 3px;

    background: #9b8af5;
    border-radius: 0 5px 5px 0;
}

.nav-link.active .nav-icon {
    color: #b4a6ff;
}


/* STAFF INFORMATION */

.sidebar-staff-info {
    display: flex;
    align-items: center;
    gap: 10px;

    padding: 12px 9px;

    margin-bottom: 15px;

    background: rgba(255,255,255,0.035);

    border: 1px solid rgba(255,255,255,0.055);

    border-radius: 10px;
}

.staff-avatar {
    width: 34px;
    height: 34px;
    min-width: 34px;

    display: flex;
    align-items: center;
    justify-content: center;

    background: rgba(111,91,210,0.2);

    color: #b8aaff;

    border-radius: 9px;

    font-size: 13px;
}

.staff-details {
    display: flex;
    flex-direction: column;
    gap: 3px;

    min-width: 0;
}

.staff-name {
    color: #f0f2f8;

    font-size: 11px;
    font-weight: 700;

    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.staff-role {
    color: #a99af5;

    font-size: 10px;
    font-weight: 600;
}

.staff-id {
    color: #6f7c92;

    font-size: 9px;
    letter-spacing: .5px;
}


/* FOOTER */

.sidebar-footer {
    padding: 15px 0 18px;
    margin-top: auto;

    border-top: 1px solid rgba(255,255,255,0.07);
}

.sidebar-footer-info {
    display: flex;
    align-items: center;
    gap: 8px;

    padding: 0 12px;
    margin-bottom: 12px;

    color: #8491a7;

    font-size: 10px;
    font-weight: 600;
}

.footer-status-dot {
    width: 7px;
    height: 7px;

    border-radius: 50%;

    background: #35bd83;

    box-shadow: 0 0 8px rgba(53,189,131,0.35);
}

.footer-version {
    margin-left: auto;

    color: #647187;

    font-size: 9px;
}


/* LOGOUT */

.logout-link {
    display: flex;
    align-items: center;
    gap: 13px;

    padding: 11px 13px;

    color: #e18b91;
    text-decoration: none;

    border-radius: 8px;

    font-size: 12px;
    font-weight: 600;

    transition: .2s ease;
}

.logout-link .nav-icon {
    color: #df858c;
}

.logout-link:hover {
    background: rgba(220, 80, 90, 0.12);
    color: #ffadb2;
}

.logout-link:hover .nav-icon {
    color: #ffadb2;
}


/* SCROLLBAR */

.sidebar::-webkit-scrollbar {
    width: 4px;
}

.sidebar::-webkit-scrollbar-track {
    background: transparent;
}

.sidebar::-webkit-scrollbar-thumb {
    background: rgba(255,255,255,0.12);
    border-radius: 10px;
}

.sidebar::-webkit-scrollbar-thumb:hover {
    background: rgba(255,255,255,0.22);
}


/* MOBILE */

@media (max-width: 768px) {

    .sidebar {
        width: 250px;

        transform: translateX(-100%);

        box-shadow: 10px 0 30px rgba(0,0,0,0.18);
    }

    .sidebar.active {
        transform: translateX(0);
    }

}

</style>
