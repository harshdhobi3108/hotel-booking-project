
<?php

/* =========================================================
   HOTEL LUX - PREMIUM ADMIN SIDEBAR
========================================================= */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$currentPage = basename($_SERVER['PHP_SELF']);
$currentPath = str_replace('\\', '/', $_SERVER['PHP_SELF']);

$adminRole = $_SESSION['admin_role'] ?? 'admin';

/* =========================================================
   ROLE-BASED SIDEBAR PERMISSIONS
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
        'contact_messages',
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
        'contact_messages',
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
        'maintenance',
        'contact_messages'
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

$adminInitial = strtoupper(
    substr(trim($adminName), 0, 1)
);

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
                <span class="brand-subtitle">HOTEL MANAGEMENT SYSTEM</span>
            </div>

        </a>

    </div>


    <!-- NAVIGATION CONTENT -->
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

                    <?php if (
                        $currentPage === 'dashboard.php' &&
                        strpos($currentPath, '/admin/') !== false
                    ): ?>
                        <span class="active-indicator"></span>
                    <?php endif; ?>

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


                    <!-- MAINTENANCE HISTORY -->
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


                    <!-- GUEST SERVICE REQUESTS -->
                    <a
                        href="/hotel-booking/admin/modules/guest-services/index.php"
                        class="nav-link <?= (
                            strpos($currentPath, '/admin/modules/guest-services/') !== false
                        ) ? 'active' : '' ?>"
                    >

                        <span class="nav-icon">
                            <i class="fa-solid fa-bell-concierge"></i>
                        </span>

                        <span class="nav-label">Guest Service Requests</span>

                    </a>

                <?php endif; ?>

            </nav>

        <?php endif; ?>


        <!-- CUSTOMER SUPPORT -->
        <?php if (sidebarCanAccess('contact_messages')): ?>

            <div class="nav-section-label">CUSTOMER SUPPORT</div>

            <nav class="nav-menu">

                <a
                    href="/hotel-booking/admin/modules/contact-messages/index.php"
                    class="nav-link <?= (
                        strpos($currentPath, '/admin/modules/contact-messages/') !== false
                    ) ? 'active' : '' ?>"
                >

                    <span class="nav-icon">
                        <i class="fa-solid fa-envelope-open-text"></i>
                    </span>

                    <span class="nav-label">Contact Messages</span>

                    <?php if (
                        strpos($currentPath, '/admin/modules/contact-messages/') !== false
                    ): ?>
                        <span class="active-indicator"></span>
                    <?php endif; ?>

                </a>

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

            <div class="nav-section-label">FINANCE & REPORTING</div>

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
                <?= htmlspecialchars($adminInitial, ENT_QUOTES, 'UTF-8') ?>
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
                        ID: <?= htmlspecialchars($staffId, ENT_QUOTES, 'UTF-8') ?>
                    </span>

                <?php endif; ?>

            </div>

            <span class="profile-status" title="Signed in"></span>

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

            <span class="nav-label">Sign Out</span>

        </a>

    </div>

</aside>


<style>

/* =========================================================
   HOTEL LUX - PREMIUM SIDEBAR DESIGN
========================================================= */

.sidebar,
.sidebar * {
    box-sizing: border-box;
}

.sidebar {
    --sidebar-bg: #111827;
    --sidebar-border: rgba(255,255,255,.075);
    --sidebar-muted: #8995aa;
    --sidebar-text: #d5dbea;
    --sidebar-accent: #a99af8;
    --sidebar-accent-bg: rgba(139,117,235,.15);

    width: 260px;
    height: 100vh;

    position: fixed;
    top: 0;
    left: 0;

    display: flex;
    flex-direction: column;

    padding: 0 14px;

    background:
        radial-gradient(
            circle at 10% 0%,
            rgba(111,88,206,.12),
            transparent 30%
        ),
        var(--sidebar-bg);

    color: #fff;

    border-right: 1px solid var(--sidebar-border);

    z-index: 1000;

    overflow-y: auto;
    overflow-x: hidden;

    transition: transform .3s ease;
}


/* BRAND */

.sidebar-brand {
    padding: 24px 9px 23px;

    margin-bottom: 22px;

    border-bottom: 1px solid var(--sidebar-border);
}

.brand-link {
    display: flex;
    align-items: center;
    gap: 12px;

    text-decoration: none;
    color: #fff;
}

.brand-icon {
    width: 43px;
    height: 43px;
    min-width: 43px;

    display: flex;
    align-items: center;
    justify-content: center;

    background: linear-gradient(145deg, #8069df, #5742b4);

    color: #fff;

    border: 1px solid rgba(255,255,255,.15);
    border-radius: 13px;

    font-size: 17px;

    box-shadow: 0 7px 20px rgba(91,69,181,.3);
}

.brand-text {
    display: flex;
    flex-direction: column;
    gap: 5px;
}

.brand-name {
    font-size: 20px;
    font-weight: 800;
    letter-spacing: -.65px;
    line-height: 1;

    color: #fff;
}

.brand-subtitle {
    font-size: 8px;
    font-weight: 750;
    letter-spacing: 1.25px;

    color: #8e9ab0;
}


/* MAIN CONTENT */

.sidebar-content {
    flex: 1;
    padding-bottom: 18px;
}


/* SECTION LABELS */

.nav-section-label {
    padding: 0 11px;

    margin: 23px 0 10px;

    color: #78869d;

    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1.35px;
}

.nav-section-label:first-child {
    margin-top: 0;
}


/* NAVIGATION */

.nav-menu {
    display: flex;
    flex-direction: column;
    gap: 4px;
}


/* NAV LINKS */

.nav-link {
    position: relative;

    display: flex;
    align-items: center;
    gap: 12px;

    width: 100%;
    min-height: 44px;

    padding: 10px 12px;

    color: #a8b3c5;

    text-decoration: none;

    border: 1px solid transparent;
    border-radius: 9px;

    font-size: 12px;
    font-weight: 550;

    transition:
        background .2s ease,
        color .2s ease,
        border-color .2s ease,
        transform .2s ease;
}

.nav-icon {
    width: 21px;
    min-width: 21px;

    display: flex;
    align-items: center;
    justify-content: center;

    color: #8390a7;

    font-size: 14px;

    transition: color .2s ease;
}

.nav-label {
    flex: 1;

    line-height: 1.45;
}


/* HOVER */

.nav-link:hover {
    background: rgba(255,255,255,.055);

    border-color: rgba(255,255,255,.045);

    color: #fff;

    transform: translateX(2px);
}

.nav-link:hover .nav-icon {
    color: #c2b5ff;
}


/* ACTIVE NAVIGATION */

.nav-link.active {
    background: linear-gradient(
        100deg,
        rgba(126,101,220,.23),
        rgba(126,101,220,.09)
    );

    border-color: rgba(169,154,248,.14);

    color: #fff;

    font-weight: 700;

    box-shadow: inset 0 0 18px rgba(124,102,213,.035);
}

.nav-link.active::before {
    content: '';

    position: absolute;

    left: -1px;
    top: 9px;
    bottom: 9px;

    width: 3px;

    background: #a99af8;

    border-radius: 0 5px 5px 0;
}

.nav-link.active .nav-icon {
    color: #b7a9ff;
}

.active-indicator {
    width: 6px;
    height: 6px;

    border-radius: 50%;

    background: #b5a6ff;

    box-shadow: 0 0 9px rgba(181,166,255,.55);
}


/* FOOTER */

.sidebar-footer {
    padding: 15px 0 17px;

    margin-top: auto;

    border-top: 1px solid var(--sidebar-border);
}


/* STAFF PROFILE */

.sidebar-staff-info {
    position: relative;

    display: flex;
    align-items: center;
    gap: 10px;

    padding: 12px 10px;

    margin-bottom: 17px;

    background: rgba(255,255,255,.035);

    border: 1px solid rgba(255,255,255,.065);

    border-radius: 11px;
}

.staff-avatar {
    width: 36px;
    height: 36px;
    min-width: 36px;

    display: flex;
    align-items: center;
    justify-content: center;

    background: linear-gradient(145deg, #7863d0, #4c3a9f);

    color: #fff;

    border-radius: 10px;

    font-size: 14px;
    font-weight: 800;

    box-shadow: 0 4px 12px rgba(83,63,166,.2);
}

.staff-details {
    display: flex;
    flex-direction: column;
    gap: 4px;

    min-width: 0;
    flex: 1;
}

.staff-name {
    color: #f2f4fa;

    font-size: 11px;
    font-weight: 750;

    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.staff-role {
    color: #b3a5fa;

    font-size: 10px;
    font-weight: 650;
}

.staff-id {
    color: #77849a;

    font-size: 9px;
    letter-spacing: .45px;
}

.profile-status {
    position: absolute;

    right: 10px;
    top: 12px;

    width: 7px;
    height: 7px;

    background: #35c58b;

    border: 1px solid #182335;

    border-radius: 50%;
}


/* SYSTEM STATUS */

.sidebar-footer-info {
    display: flex;
    align-items: center;
    gap: 8px;

    padding: 0 11px;

    margin-bottom: 13px;

    color: #8d9ab0;

    font-size: 10px;
    font-weight: 600;
}

.footer-status-dot {
    width: 7px;
    height: 7px;
    min-width: 7px;

    border-radius: 50%;

    background: #39c58d;

    box-shadow: 0 0 9px rgba(57,197,141,.4);
}

.footer-version {
    margin-left: auto;

    color: #69778e;

    font-size: 9px;
    font-weight: 600;
}


/* LOGOUT */

.logout-link {
    display: flex;
    align-items: center;
    gap: 12px;

    min-height: 43px;

    padding: 10px 12px;

    color: #d99198;

    text-decoration: none;

    border: 1px solid transparent;
    border-radius: 9px;

    font-size: 12px;
    font-weight: 650;

    transition: all .2s ease;
}

.logout-link .nav-icon {
    color: #d99198;
}

.logout-link:hover {
    background: rgba(220,80,90,.11);

    border-color: rgba(220,80,90,.1);

    color: #ffadb3;
}

.logout-link:hover .nav-icon {
    color: #ffadb3;
}


/* SCROLLBAR */

.sidebar {
    scrollbar-width: thin;
    scrollbar-color: rgba(255,255,255,.16) transparent;
}

.sidebar::-webkit-scrollbar {
    width: 4px;
}

.sidebar::-webkit-scrollbar-track {
    background: transparent;
}

.sidebar::-webkit-scrollbar-thumb {
    background: rgba(255,255,255,.13);
    border-radius: 10px;
}

.sidebar::-webkit-scrollbar-thumb:hover {
    background: rgba(255,255,255,.25);
}


/* MOBILE */

@media (max-width: 768px) {

    .sidebar {
        width: 260px;

        transform: translateX(-100%);

        box-shadow: 12px 0 35px rgba(0,0,0,.25);
    }

    .sidebar.active {
        transform: translateX(0);
    }

}


/* REDUCED MOTION */

@media (prefers-reduced-motion: reduce) {

    .sidebar,
    .sidebar *,
    .sidebar *::before,
    .sidebar *::after {
        transition: none !important;
        animation: none !important;
    }

}

</style>
