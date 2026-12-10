<?php

/* =========================================================
   HOTEL LUX - PREMIUM ADMIN SIDEBAR
   CENTRAL RBAC + RESTAURANT STAFF INTEGRATION
========================================================= */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/auth_check.php';

$currentPage = basename($_SERVER['PHP_SELF']);
$currentPath = str_replace('\\', '/', $_SERVER['PHP_SELF']);

$adminRole = $_SESSION['admin_role'] ?? 'admin';
$adminName = $_SESSION['admin_name'] ?? 'Administrator';

$adminRoleLabel = $_SESSION['admin_role_label']
    ?? ucfirst($adminRole);

$staffId = $_SESSION['admin_staff_id'] ?? '';

$adminInitial = strtoupper(
    substr(trim($adminName), 0, 1)
);

/* =========================================================
   CENTRAL PERMISSION HELPER
========================================================= */

if (!function_exists('sidebarCanAccess')) {

    function sidebarCanAccess($permission)
    {
        return function_exists('hotelLuxCanAccess')
            && hotelLuxCanAccess($permission);
    }
}

/* =========================================================
   ACTIVE PAGE HELPER
========================================================= */

if (!function_exists('sidebarIsActive')) {

    function sidebarIsActive($path, $currentPath)
    {
        return strpos($currentPath, $path) !== false;
    }
}

/* =========================================================
   DASHBOARD VISIBILITY
========================================================= */

$canOpenHotelDashboard =
    sidebarCanAccess('dashboard');

$canOpenRestaurantDashboard =
    sidebarCanAccess('restaurant_dashboard');

$canOpenDashboard =
    $canOpenHotelDashboard ||
    $canOpenRestaurantDashboard;

$isRestaurantOnlyDashboard =
    !$canOpenHotelDashboard &&
    $canOpenRestaurantDashboard;

$dashboardActive = (
    $currentPage === 'dashboard.php' &&
    strpos($currentPath, '/admin/') !== false
);

/* =========================================================
   RESTAURANT SECTION VISIBILITY
========================================================= */

$showRestaurant =
    sidebarCanAccess('restaurant_dashboard') ||
    sidebarCanAccess('restaurant_tables') ||
    sidebarCanAccess('restaurant_menu') ||
    sidebarCanAccess('restaurant_orders') ||
    sidebarCanAccess('restaurant_kitchen') ||
    sidebarCanAccess('restaurant_payments') ||
    sidebarCanAccess('restaurant_reports') ||
    sidebarCanAccess('restaurant_feedback');

$restaurantActive = (
    strpos($currentPath, '/restaurant/') !== false
);

/* =========================================================
   HOTEL OPERATIONS VISIBILITY
========================================================= */

$showOperations =
    sidebarCanAccess('rooms') ||
    sidebarCanAccess('availability') ||
    sidebarCanAccess('bookings') ||
    sidebarCanAccess('calendar') ||
    sidebarCanAccess('customers') ||
    sidebarCanAccess('maintenance');

/* =========================================================
   FINANCE VISIBILITY
========================================================= */

$showFinance =
    sidebarCanAccess('expenses') ||
    sidebarCanAccess('expense_reports') ||
    sidebarCanAccess('revenue');

?>

<aside class="sidebar" id="hotelLuxSidebar">

    <!-- =====================================================
         BRAND
    ====================================================== -->

    <div class="sidebar-brand">

        <a href="/hotel-booking/admin/dashboard.php" class="brand-link">

            <div class="brand-icon">
                <i class="fa-solid fa-hotel"></i>
            </div>

            <div class="brand-text">

                <span class="brand-name">
                    HotelLux
                </span>

                <span class="brand-subtitle">
                    HOTEL MANAGEMENT SYSTEM
                </span>

            </div>

        </a>

    </div>


    <!-- =====================================================
         NAVIGATION
    ====================================================== -->

    <div class="sidebar-content">


        <!-- =================================================
             OVERVIEW / RESTAURANT DASHBOARD
        ================================================== -->

        <?php if ($canOpenDashboard): ?>

            <div class="nav-section-label">

                <?= $isRestaurantOnlyDashboard
                    ? 'RESTAURANT OVERVIEW'
                    : 'OVERVIEW'
                ?>

            </div>

            <nav class="nav-menu">

                <a
                    href="/hotel-booking/admin/dashboard.php"
                    class="nav-link <?= $dashboardActive ? 'active' : '' ?>"
                >

                    <span class="nav-icon">
                        <i class="fa-solid fa-house"></i>
                    </span>

                    <span class="nav-label">

                        <?= $isRestaurantOnlyDashboard
                            ? 'Restaurant Dashboard'
                            : 'Dashboard'
                        ?>

                    </span>

                    <?php if ($dashboardActive): ?>

                        <span class="active-indicator"></span>

                    <?php endif; ?>

                </a>

            </nav>

        <?php endif; ?>


        <!-- =================================================
             HOTEL OPERATIONS
        ================================================== -->

        <?php if ($showOperations): ?>

            <div class="nav-section-label">
                HOTEL OPERATIONS
            </div>

            <nav class="nav-menu">


                <!-- ROOMS -->

                <?php if (sidebarCanAccess('rooms')): ?>

                    <?php

                    $roomsActive = (
                        strpos($currentPath, '/admin/modules/rooms/') !== false &&
                        strpos($currentPath, 'availability.php') === false
                    );

                    ?>

                    <a
                        href="/hotel-booking/admin/modules/rooms/list.php"
                        class="nav-link <?= $roomsActive ? 'active' : '' ?>"
                    >

                        <span class="nav-icon">
                            <i class="fa-solid fa-bed"></i>
                        </span>

                        <span class="nav-label">
                            Rooms
                        </span>

                        <?php if ($roomsActive): ?>
                            <span class="active-indicator"></span>
                        <?php endif; ?>

                    </a>

                <?php endif; ?>


                <!-- ROOM AVAILABILITY -->

                <?php if (sidebarCanAccess('availability')): ?>

                    <?php

                    $availabilityActive = (
                        strpos($currentPath, '/admin/modules/rooms/availability.php') !== false
                    );

                    ?>

                    <a
                        href="/hotel-booking/admin/modules/rooms/availability.php"
                        class="nav-link <?= $availabilityActive ? 'active' : '' ?>"
                    >

                        <span class="nav-icon">
                            <i class="fa-solid fa-calendar-check"></i>
                        </span>

                        <span class="nav-label">
                            Room Availability
                        </span>

                        <?php if ($availabilityActive): ?>
                            <span class="active-indicator"></span>
                        <?php endif; ?>

                    </a>

                <?php endif; ?>


                <!-- BOOKINGS -->

                <?php if (sidebarCanAccess('bookings')): ?>

                    <?php

                    $bookingsActive = (
                        strpos($currentPath, '/admin/modules/bookings/') !== false &&
                        strpos($currentPath, 'calendar.php') === false
                    );

                    ?>

                    <a
                        href="/hotel-booking/admin/modules/bookings/list.php"
                        class="nav-link <?= $bookingsActive ? 'active' : '' ?>"
                    >

                        <span class="nav-icon">
                            <i class="fa-solid fa-book-open"></i>
                        </span>

                        <span class="nav-label">
                            Bookings
                        </span>

                        <?php if ($bookingsActive): ?>
                            <span class="active-indicator"></span>
                        <?php endif; ?>

                    </a>

                <?php endif; ?>


                <!-- RESERVATION CALENDAR -->

                <?php if (sidebarCanAccess('calendar')): ?>

                    <?php

                    $calendarActive = (
                        strpos($currentPath, '/admin/modules/bookings/calendar.php') !== false
                    );

                    ?>

                    <a
                        href="/hotel-booking/admin/modules/bookings/calendar.php"
                        class="nav-link <?= $calendarActive ? 'active' : '' ?>"
                    >

                        <span class="nav-icon">
                            <i class="fa-solid fa-calendar-days"></i>
                        </span>

                        <span class="nav-label">
                            Reservation Calendar
                        </span>

                        <?php if ($calendarActive): ?>
                            <span class="active-indicator"></span>
                        <?php endif; ?>

                    </a>

                <?php endif; ?>


                <!-- CUSTOMERS -->

                <?php if (sidebarCanAccess('customers')): ?>

                    <?php

                    $customersActive = (
                        strpos($currentPath, '/admin/modules/users/') !== false
                    );

                    ?>

                    <a
                        href="/hotel-booking/admin/modules/users/list.php"
                        class="nav-link <?= $customersActive ? 'active' : '' ?>"
                    >

                        <span class="nav-icon">
                            <i class="fa-solid fa-users"></i>
                        </span>

                        <span class="nav-label">
                            Customers
                        </span>

                        <?php if ($customersActive): ?>
                            <span class="active-indicator"></span>
                        <?php endif; ?>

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

                    $maintenanceActive = (
                        strpos($currentPath, '/admin/modules/maintenance/') !== false &&
                        $currentPage !== 'history.php'
                    );

                    ?>

                    <a
                        href="<?= htmlspecialchars($maintenanceUrl, ENT_QUOTES, 'UTF-8') ?>"
                        class="nav-link <?= $maintenanceActive ? 'active' : '' ?>"
                    >

                        <span class="nav-icon">
                            <i class="fa-solid fa-screwdriver-wrench"></i>
                        </span>

                        <span class="nav-label">
                            <?= htmlspecialchars($maintenanceLabel, ENT_QUOTES, 'UTF-8') ?>
                        </span>

                        <?php if ($maintenanceActive): ?>
                            <span class="active-indicator"></span>
                        <?php endif; ?>

                    </a>


                    <!-- MAINTENANCE HISTORY -->

                    <?php if (
                        in_array(
                            $adminRole,
                            ['admin', 'manager', 'housekeeping'],
                            true
                        )
                    ): ?>

                        <?php

                        $maintenanceHistoryActive = (
                            $currentPage === 'history.php' &&
                            strpos($currentPath, '/admin/modules/maintenance/') !== false
                        );

                        ?>

                        <a
                            href="/hotel-booking/admin/modules/maintenance/history.php"
                            class="nav-link <?= $maintenanceHistoryActive ? 'active' : '' ?>"
                        >

                            <span class="nav-icon">
                                <i class="fa-solid fa-clock-rotate-left"></i>
                            </span>

                            <span class="nav-label">
                                Maintenance History
                            </span>

                            <?php if ($maintenanceHistoryActive): ?>
                                <span class="active-indicator"></span>
                            <?php endif; ?>

                        </a>

                    <?php endif; ?>


                    <!-- GUEST SERVICE REQUESTS -->

                    <?php

                    $guestServicesActive = (
                        strpos($currentPath, '/admin/modules/guest-services/') !== false
                    );

                    ?>

                    <a
                        href="/hotel-booking/admin/modules/guest-services/index.php"
                        class="nav-link <?= $guestServicesActive ? 'active' : '' ?>"
                    >

                        <span class="nav-icon">
                            <i class="fa-solid fa-bell-concierge"></i>
                        </span>

                        <span class="nav-label">
                            Guest Service Requests
                        </span>

                        <?php if ($guestServicesActive): ?>
                            <span class="active-indicator"></span>
                        <?php endif; ?>

                    </a>

                <?php endif; ?>

            </nav>

        <?php endif; ?>


        <!-- =================================================
             RESTAURANT MANAGEMENT
        ================================================== -->

        <?php if ($showRestaurant): ?>

            <div class="nav-section-label">
                RESTAURANT MANAGEMENT
            </div>

            <nav class="nav-menu">


                <!-- TABLE AND QR MANAGEMENT -->

                <?php if (sidebarCanAccess('restaurant_tables')): ?>

                    <?php

                    $restaurantTablesActive = (
                        strpos($currentPath, '/restaurant/admin/tables.php') !== false
                    );

                    ?>

                    <a
                        href="/hotel-booking/restaurant/admin/tables.php"
                        class="nav-link <?= $restaurantTablesActive ? 'active' : '' ?>"
                    >

                        <span class="nav-icon">
                            <i class="fa-solid fa-qrcode"></i>
                        </span>

                        <span class="nav-label">
                            Tables & QR Management
                        </span>

                        <?php if ($restaurantTablesActive): ?>
                            <span class="active-indicator"></span>
                        <?php endif; ?>

                    </a>

                <?php endif; ?>


                <!-- RESTAURANT MENU -->

                <?php if (sidebarCanAccess('restaurant_menu')): ?>

                    <?php

                    $restaurantMenuActive = (
                        strpos($currentPath, '/restaurant/admin/menu.php') !== false
                    );

                    ?>

                    <a
                        href="/hotel-booking/restaurant/admin/menu.php"
                        class="nav-link <?= $restaurantMenuActive ? 'active' : '' ?>"
                    >

                        <span class="nav-icon">
                            <i class="fa-solid fa-utensils"></i>
                        </span>

                        <span class="nav-label">
                            Menu Management
                        </span>

                        <?php if ($restaurantMenuActive): ?>
                            <span class="active-indicator"></span>
                        <?php endif; ?>

                    </a>

                <?php endif; ?>


                <!-- RESTAURANT ORDERS -->

                <?php if (sidebarCanAccess('restaurant_orders')): ?>

                    <?php

                    $restaurantOrdersActive = (
                        strpos($currentPath, '/restaurant/admin/orders.php') !== false
                    );

                    ?>

                    <a
                        href="/hotel-booking/restaurant/admin/orders.php"
                        class="nav-link <?= $restaurantOrdersActive ? 'active' : '' ?>"
                    >

                        <span class="nav-icon">
                            <i class="fa-solid fa-clipboard-list"></i>
                        </span>

                        <span class="nav-label">
                            Restaurant Orders
                        </span>

                        <?php if ($restaurantOrdersActive): ?>
                            <span class="active-indicator"></span>
                        <?php endif; ?>

                    </a>

                <?php endif; ?>


                <!-- KITCHEN DISPLAY -->

                <?php if (sidebarCanAccess('restaurant_kitchen')): ?>

                    <?php

                    $restaurantKitchenActive = (
                        strpos($currentPath, '/restaurant/kitchen/') !== false
                    );

                    ?>

                    <a
                        href="/hotel-booking/restaurant/kitchen/index.php"
                        class="nav-link <?= $restaurantKitchenActive ? 'active' : '' ?>"
                    >

                        <span class="nav-icon">
                            <i class="fa-solid fa-fire-burner"></i>
                        </span>

                        <span class="nav-label">
                            Kitchen Display
                        </span>

                        <?php if ($restaurantKitchenActive): ?>
                            <span class="active-indicator"></span>
                        <?php endif; ?>

                    </a>

                <?php endif; ?>


                <!-- RESTAURANT PAYMENTS -->

                <?php if (sidebarCanAccess('restaurant_payments')): ?>

                    <?php

                    $restaurantPaymentsActive = (
                        strpos($currentPath, '/restaurant/admin/payments.php') !== false
                    );

                    ?>

                    <a
                        href="/hotel-booking/restaurant/admin/payments.php"
                        class="nav-link <?= $restaurantPaymentsActive ? 'active' : '' ?>"
                    >

                        <span class="nav-icon">
                            <i class="fa-solid fa-money-bill-transfer"></i>
                        </span>

                        <span class="nav-label">
                            Restaurant Payments
                        </span>

                        <?php if ($restaurantPaymentsActive): ?>
                            <span class="active-indicator"></span>
                        <?php endif; ?>

                    </a>

                <?php endif; ?>


                <!-- RESTAURANT REPORTS -->

                <?php if (sidebarCanAccess('restaurant_reports')): ?>

                    <?php

                    $restaurantReportsActive = (
                        strpos($currentPath, '/restaurant/admin/reports.php') !== false
                    );

                    ?>

                    <a
                        href="/hotel-booking/restaurant/admin/reports.php"
                        class="nav-link <?= $restaurantReportsActive ? 'active' : '' ?>"
                    >

                        <span class="nav-icon">
                            <i class="fa-solid fa-chart-column"></i>
                        </span>

                        <span class="nav-label">
                            Restaurant Reports
                        </span>

                        <?php if ($restaurantReportsActive): ?>
                            <span class="active-indicator"></span>
                        <?php endif; ?>

                    </a>

                <?php endif; ?>


                <!-- CUSTOMER FEEDBACK & RATINGS -->

                <?php if (sidebarCanAccess('restaurant_feedback')): ?>

                    <?php

                    $restaurantFeedbackActive = (
                        strpos($currentPath, '/restaurant/admin/feedback.php') !== false
                    );

                    ?>

                    <a
                        href="/hotel-booking/restaurant/admin/feedback.php"
                        class="nav-link <?= $restaurantFeedbackActive ? 'active' : '' ?>"
                    >

                        <span class="nav-icon">
                            <i class="fa-solid fa-star"></i>
                        </span>

                        <span class="nav-label">
                            Customer Feedback
                        </span>

                        <?php if ($restaurantFeedbackActive): ?>
                            <span class="active-indicator"></span>
                        <?php endif; ?>

                    </a>

                <?php endif; ?>

            </nav>

        <?php endif; ?>


        <!-- =================================================
             CUSTOMER SUPPORT
        ================================================== -->

        <?php if (sidebarCanAccess('contact_messages')): ?>

            <?php

            $contactMessagesActive = (
                strpos($currentPath, '/admin/modules/contact-messages/') !== false
            );

            ?>

            <div class="nav-section-label">
                CUSTOMER SUPPORT
            </div>

            <nav class="nav-menu">

                <a
                    href="/hotel-booking/admin/modules/contact-messages/index.php"
                    class="nav-link <?= $contactMessagesActive ? 'active' : '' ?>"
                >

                    <span class="nav-icon">
                        <i class="fa-solid fa-envelope-open-text"></i>
                    </span>

                    <span class="nav-label">
                        Contact Messages
                    </span>

                    <?php if ($contactMessagesActive): ?>
                        <span class="active-indicator"></span>
                    <?php endif; ?>

                </a>

            </nav>

        <?php endif; ?>


        <!-- =================================================
             FINANCE & REPORTING
        ================================================== -->

        <?php if ($showFinance): ?>

            <div class="nav-section-label">
                FINANCE & REPORTING
            </div>

            <nav class="nav-menu">


                <!-- EXPENSE MANAGEMENT -->

                <?php if (sidebarCanAccess('expenses')): ?>

                    <?php

                    $expensesActive = (
                        strpos($currentPath, '/admin/modules/expenses/') !== false &&
                        !in_array(
                            $currentPage,
                            ['reports.php', 'export.php'],
                            true
                        )
                    );

                    ?>

                    <a
                        href="/hotel-booking/admin/modules/expenses/index.php"
                        class="nav-link <?= $expensesActive ? 'active' : '' ?>"
                    >

                        <span class="nav-icon">
                            <i class="fa-solid fa-receipt"></i>
                        </span>

                        <span class="nav-label">
                            Expense Management
                        </span>

                        <?php if ($expensesActive): ?>
                            <span class="active-indicator"></span>
                        <?php endif; ?>

                    </a>

                <?php endif; ?>


                <!-- EXPENSE REPORTS -->

                <?php if (sidebarCanAccess('expense_reports')): ?>

                    <?php

                    $expenseReportsActive = (
                        strpos($currentPath, '/admin/modules/expenses/reports.php') !== false ||
                        strpos($currentPath, '/admin/modules/expenses/export.php') !== false
                    );

                    ?>

                    <a
                        href="/hotel-booking/admin/modules/expenses/reports.php"
                        class="nav-link <?= $expenseReportsActive ? 'active' : '' ?>"
                    >

                        <span class="nav-icon">
                            <i class="fa-solid fa-chart-pie"></i>
                        </span>

                        <span class="nav-label">
                            Expense Reports
                        </span>

                        <?php if ($expenseReportsActive): ?>
                            <span class="active-indicator"></span>
                        <?php endif; ?>

                    </a>

                <?php endif; ?>


                <!-- HOTEL REVENUE REPORTS -->

                <?php if (sidebarCanAccess('revenue')): ?>

                    <?php

                    $revenueActive = (
                        strpos($currentPath, '/admin/modules/reports/') !== false
                    );

                    ?>

                    <a
                        href="/hotel-booking/admin/modules/reports/revenue.php"
                        class="nav-link <?= $revenueActive ? 'active' : '' ?>"
                    >

                        <span class="nav-icon">
                            <i class="fa-solid fa-chart-line"></i>
                        </span>

                        <span class="nav-label">
                            Revenue Reports
                        </span>

                        <?php if ($revenueActive): ?>
                            <span class="active-indicator"></span>
                        <?php endif; ?>

                    </a>

                <?php endif; ?>

            </nav>

        <?php endif; ?>


        <!-- =================================================
             ADMINISTRATION
        ================================================== -->

        <?php if (sidebarCanAccess('staff')): ?>

            <?php

            $staffActive = (
                strpos($currentPath, '/admin/modules/staff/') !== false
            );

            ?>

            <div class="nav-section-label">
                ADMINISTRATION
            </div>

            <nav class="nav-menu">

                <a
                    href="/hotel-booking/admin/modules/staff/list.php"
                    class="nav-link <?= $staffActive ? 'active' : '' ?>"
                >

                    <span class="nav-icon">
                        <i class="fa-solid fa-user-shield"></i>
                    </span>

                    <span class="nav-label">
                        Staff Management
                    </span>

                    <?php if ($staffActive): ?>
                        <span class="active-indicator"></span>
                    <?php endif; ?>

                </a>

            </nav>

        <?php endif; ?>

    </div>


    <!-- =====================================================
         SIDEBAR FOOTER
    ====================================================== -->

    <div class="sidebar-footer">


        <!-- STAFF PROFILE -->

        <div class="sidebar-staff-info">

            <div class="staff-avatar">

                <?= htmlspecialchars(
                    $adminInitial,
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>

            </div>

            <div class="staff-details">

                <span class="staff-name">

                    <?= htmlspecialchars(
                        $adminName,
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>

                </span>

                <span class="staff-role">

                    <?= htmlspecialchars(
                        $adminRoleLabel,
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>

                </span>

                <?php if (!empty($staffId)): ?>

                    <span class="staff-id">

                        ID:
                        <?= htmlspecialchars(
                            $staffId,
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>

                    </span>

                <?php endif; ?>

            </div>

            <span
                class="profile-status"
                title="Signed in"
            ></span>

        </div>


        <!-- SYSTEM STATUS -->

        <div class="sidebar-footer-info">

            <div class="footer-status-dot"></div>

            <span>
                System Online
            </span>

            <span class="footer-version">
                v1.2
            </span>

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

            <span class="nav-label">
                Sign Out
            </span>

        </a>

    </div>

</aside>


<style>

/* =========================================================
   HOTEL LUX - PREMIUM SIDEBAR
========================================================= */

.sidebar,
.sidebar * {
    box-sizing: border-box;
}

.sidebar {

    --sidebar-border: rgba(255,255,255,.075);

    width: 260px;

    height: 100vh;
    height: 100dvh;

    min-height: 0;

    position: fixed;
    top: 0;
    left: 0;

    display: flex;
    flex-direction: column;

    padding: 0 13px;

    background:
        radial-gradient(
            ellipse at 0% 0%,
            rgba(120,94,218,.17),
            transparent 42%
        ),
        linear-gradient(
            180deg,
            #121a2c 0%,
            #101525 55%,
            #0e1421 100%
        );

    color: #fff;

    border-right: 1px solid rgba(255,255,255,.07);

    box-shadow: 8px 0 35px rgba(0,0,0,.08);

    z-index: 1000;

    overflow-y: auto;
    overflow-x: hidden;

    overscroll-behavior: contain;
    -webkit-overflow-scrolling: touch;

    scrollbar-width: thin;
    scrollbar-color: rgba(255,255,255,.14) transparent;
}


/* =========================================================
   BRAND
========================================================= */

.sidebar-brand {

    flex-shrink: 0;

    padding: 25px 8px 23px;

    margin-bottom: 24px;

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

    width: 44px;
    height: 44px;

    min-width: 44px;

    display: flex;
    align-items: center;
    justify-content: center;

    background: linear-gradient(
        145deg,
        #927df0,
        #624bc3
    );

    color: #fff;

    border: 1px solid rgba(255,255,255,.2);

    border-radius: 14px;

    font-size: 17px;

    box-shadow: 0 8px 22px rgba(103,79,199,.3);

    transition: transform .25s ease;
}

.brand-link:hover .brand-icon {

    transform: translateY(-2px) rotate(-3deg);
}

.brand-text {

    display: flex;
    flex-direction: column;

    gap: 5px;
}

.brand-name {

    color: #fff;

    font-size: 21px;
    font-weight: 850;

    letter-spacing: -.8px;

    line-height: 1;
}

.brand-subtitle {

    color: #929db3;

    font-size: 8px;
    font-weight: 750;

    letter-spacing: 1.15px;
}


/* =========================================================
   CONTENT
========================================================= */

.sidebar-content {

    flex: 1 0 auto;

    min-height: 0;

    padding-bottom: 20px;
}

.nav-section-label {

    display: flex;
    align-items: center;

    gap: 9px;

    padding: 0 11px;

    margin: 25px 0 11px;

    color: #78869f;

    font-size: 9px;
    font-weight: 800;

    letter-spacing: 1.35px;
}

.nav-section-label:first-child {

    margin-top: 0;
}

.nav-menu {

    display: flex;
    flex-direction: column;

    gap: 5px;
}


/* =========================================================
   NAVIGATION LINKS
========================================================= */

.nav-link {

    position: relative;

    display: flex;
    align-items: center;

    gap: 12px;

    width: 100%;
    min-height: 45px;

    padding: 10px 12px;

    color: #aab5c9;

    text-decoration: none;

    border: 1px solid transparent;

    border-radius: 10px;

    font-size: 12px;
    font-weight: 550;

    letter-spacing: .05px;

    transition:
        background .22s ease,
        color .22s ease,
        border-color .22s ease,
        transform .22s ease;
}

.nav-icon {

    width: 21px;
    min-width: 21px;

    display: flex;
    align-items: center;
    justify-content: center;

    color: #8592aa;

    font-size: 14px;

    transition:
        color .22s ease,
        transform .22s ease;
}

.nav-label {

    flex: 1;

    line-height: 1.45;
}

.nav-link:hover {

    background: rgba(255,255,255,.055);

    border-color: rgba(255,255,255,.055);

    color: #fff;

    transform: translateX(2px);
}

.nav-link:hover .nav-icon {

    color: #c2b5ff;

    transform: scale(1.08);
}


/* =========================================================
   ACTIVE LINK
========================================================= */

.nav-link.active {

    background: linear-gradient(
        105deg,
        rgba(132,108,230,.25),
        rgba(112,91,197,.12)
    );

    border-color: rgba(169,154,248,.19);

    color: #fff;

    font-weight: 700;

    box-shadow:
        inset 0 0 20px rgba(124,102,213,.045),
        0 3px 12px rgba(0,0,0,.08);
}

.nav-link.active::before {

    content: '';

    position: absolute;

    left: -1px;

    top: 9px;
    bottom: 9px;

    width: 3px;

    background: linear-gradient(
        180deg,
        #c2b5ff,
        #8268e6
    );

    border-radius: 0 5px 5px 0;
}

.nav-link.active .nav-icon {

    color: #c0b3ff;
}

.active-indicator {

    display: block;

    width: 6px;
    height: 6px;

    min-width: 6px;

    flex: 0 0 6px;

    border-radius: 50%;

    background: #c0b3ff;

    box-shadow: 0 0 8px rgba(192,179,255,.7);
}


/* =========================================================
   FOOTER
========================================================= */

.sidebar-footer {

    flex-shrink: 0;

    padding: 15px 0 17px;

    margin-top: auto;

    border-top: 1px solid var(--sidebar-border);
}


/* =========================================================
   STAFF PROFILE
========================================================= */

.sidebar-staff-info {

    position: relative;

    display: flex;
    align-items: center;

    gap: 10px;

    padding: 12px 10px;

    margin-bottom: 17px;

    background: linear-gradient(
        120deg,
        rgba(255,255,255,.055),
        rgba(255,255,255,.025)
    );

    border: 1px solid rgba(255,255,255,.075);

    border-radius: 12px;
}

.staff-avatar {

    width: 38px;
    height: 38px;

    min-width: 38px;

    display: flex;
    align-items: center;
    justify-content: center;

    background: linear-gradient(
        145deg,
        #8974e5,
        #5140a5
    );

    color: #fff;

    border: 1px solid rgba(255,255,255,.14);

    border-radius: 11px;

    font-size: 14px;
    font-weight: 800;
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

    color: #b8aaff;

    font-size: 10px;
    font-weight: 650;
}

.staff-id {

    color: #8490a7;

    font-size: 9px;

    letter-spacing: .45px;
}

.profile-status {

    position: absolute;

    right: 10px;
    top: 12px;

    width: 7px;
    height: 7px;

    background: #39ce96;

    border: 1px solid #182335;

    border-radius: 50%;
}


/* =========================================================
   SYSTEM STATUS
========================================================= */

.sidebar-footer-info {

    display: flex;
    align-items: center;

    gap: 8px;

    padding: 0 11px;

    margin-bottom: 13px;

    color: #9aa6bb;

    font-size: 10px;
    font-weight: 600;
}

.footer-status-dot {

    width: 7px;
    height: 7px;

    min-width: 7px;

    border-radius: 50%;

    background: #39ce96;
}

.footer-version {

    margin-left: auto;

    color: #78859b;

    font-size: 9px;
    font-weight: 650;
}


/* =========================================================
   LOGOUT
========================================================= */

.logout-link {

    display: flex;
    align-items: center;

    gap: 12px;

    min-height: 44px;

    padding: 10px 12px;

    color: #d99ba3;

    text-decoration: none;

    border: 1px solid transparent;

    border-radius: 10px;

    font-size: 12px;
    font-weight: 650;

    transition:
        background .22s ease,
        color .22s ease;
}

.logout-link .nav-icon {

    color: #d99ba3;
}

.logout-link:hover {

    background: rgba(220,80,90,.11);

    border-color: rgba(220,80,90,.13);

    color: #ffb5bc;
}

.logout-link:hover .nav-icon {

    color: #ffb5bc;
}


/* =========================================================
   SCROLLBAR
========================================================= */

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


/* =========================================================
   MOBILE
========================================================= */

@media (max-width: 768px) {

    .sidebar {

        width: 260px;

        left: -260px;

        transition: left .25s ease;

        box-shadow: 12px 0 35px rgba(0,0,0,.28);
    }

    .sidebar.active {

        left: 0;
    }

}


/* =========================================================
   REDUCED MOTION
========================================================= */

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


<script>

/* =========================================================
   SIDEBAR SCROLL POSITION
========================================================= */

(function () {

    const sidebar = document.getElementById('hotelLuxSidebar');

    if (!sidebar) {
        return;
    }

    const STORAGE_KEY = 'hotellux_admin_sidebar_scroll';

    const savedPosition = sessionStorage.getItem(STORAGE_KEY);

    if (savedPosition !== null) {

        requestAnimationFrame(function () {

            sidebar.scrollTop = parseInt(savedPosition, 10) || 0;

        });

    }

    sidebar.addEventListener('scroll', function () {

        sessionStorage.setItem(
            STORAGE_KEY,
            sidebar.scrollTop
        );

    }, { passive: true });


    sidebar.addEventListener('click', function (event) {

        const link = event.target.closest('a');

        if (!link) {
            return;
        }

        if (link.href.includes('/logout.php')) {

            sessionStorage.removeItem(STORAGE_KEY);

            return;
        }

        sessionStorage.setItem(
            STORAGE_KEY,
            sidebar.scrollTop
        );

    });

})();

</script>