
<?php

$currentPage = basename($_SERVER['PHP_SELF']);
$currentPath = str_replace('\\', '/', $_SERVER['PHP_SELF']);

function sidebarActive($path, $currentPath) {
    return strpos($currentPath, $path) === 0 ? 'active' : '';
}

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
                <span class="brand-subtitle">ADMINISTRATION</span>
            </div>

        </a>

    </div>


    <!-- NAVIGATION -->
    <div class="sidebar-content">

        <div class="nav-section-label">MAIN MENU</div>

        <nav class="nav-menu">

            <!-- DASHBOARD -->
            <a
                href="/hotel-booking/admin/dashboard.php"
                class="nav-link <?= $currentPage === 'dashboard.php' && strpos($currentPath, '/admin/') !== false ? 'active' : '' ?>"
            >
                <span class="nav-icon">
                    <i class="fa-solid fa-house"></i>
                </span>

                <span class="nav-label">Dashboard</span>
            </a>


            <!-- ROOMS -->
            <a
                href="/hotel-booking/admin/modules/rooms/list.php"
                class="nav-link <?= sidebarActive('/admin/modules/rooms/', $currentPath) && (strpos($currentPath, '/admin/modules/rooms/list.php') !== false || strpos($currentPath, '/admin/modules/rooms/add.php') !== false || strpos($currentPath, '/admin/modules/rooms/edit.php') !== false) ? 'active' : '' ?>"
            >
                <span class="nav-icon">
                    <i class="fa-solid fa-bed"></i>
                </span>

                <span class="nav-label">Rooms</span>
            </a>


            <!-- ROOM AVAILABILITY -->
            <a
                href="/hotel-booking/admin/modules/rooms/availability.php"
                class="nav-link <?= strpos($currentPath, '/admin/modules/rooms/availability.php') !== false ? 'active' : '' ?>"
            >
                <span class="nav-icon">
                    <i class="fa-solid fa-calendar-check"></i>
                </span>

                <span class="nav-label">Room Availability</span>
            </a>


            <!-- BOOKINGS -->
            <a
                href="/hotel-booking/admin/modules/bookings/list.php"
                class="nav-link <?= strpos($currentPath, '/admin/modules/bookings/') !== false && strpos($currentPath, '/admin/modules/bookings/calendar.php') === false && strpos($currentPath, '/admin/modules/bookings/view.php') === false && strpos($currentPath, '/admin/modules/bookings/edit.php') === false ? 'active' : '' ?>"
            >
                <span class="nav-icon">
                    <i class="fa-solid fa-book-open"></i>
                </span>

                <span class="nav-label">Bookings</span>
            </a>


            <!-- RESERVATION CALENDAR -->
            <a
                href="/hotel-booking/admin/modules/bookings/calendar.php"
                class="nav-link <?= strpos($currentPath, '/admin/modules/bookings/calendar.php') !== false ? 'active' : '' ?>"
            >
                <span class="nav-icon">
                    <i class="fa-solid fa-calendar-days"></i>
                </span>

                <span class="nav-label">Reservation Calendar</span>
            </a>


            <!-- USERS -->
            <a
                href="/hotel-booking/admin/modules/users/list.php"
                class="nav-link <?= strpos($currentPath, '/admin/modules/users/') !== false ? 'active' : '' ?>"
            >
                <span class="nav-icon">
                    <i class="fa-solid fa-users"></i>
                </span>

                <span class="nav-label">Customers</span>
            </a>


            <!-- REVENUE -->
            <a
                href="/hotel-booking/admin/modules/reports/revenue.php"
                class="nav-link <?= strpos($currentPath, '/admin/modules/reports/') !== false ? 'active' : '' ?>"
            >
                <span class="nav-icon">
                    <i class="fa-solid fa-chart-line"></i>
                </span>

                <span class="nav-label">Revenue & Payments</span>
            </a>

        </nav>

    </div>


    <!-- SIDEBAR FOOTER -->
    <div class="sidebar-footer">

        <div class="sidebar-footer-info">
            <div class="footer-status-dot"></div>
            <span>Admin Panel</span>
            <span class="footer-version">v1.0</span>
        </div>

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

/* =========================================
   HOTEL LUX - PROFESSIONAL ADMIN SIDEBAR
========================================= */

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


/* =========================================
   BRAND
========================================= */

.sidebar-brand {
    padding: 25px 10px 24px;
    border-bottom: 1px solid rgba(255,255,255,0.07);
    margin-bottom: 25px;
}

.brand-link {
    display: flex;
    align-items: center;
    gap: 12px;

    text-decoration: none;
    color: #ffffff;
}

.brand-icon {
    width: 39px;
    height: 39px;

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


/* =========================================
   NAVIGATION CONTENT
========================================= */

.sidebar-content {
    flex: 1;
}

.nav-section-label {
    padding: 0 12px;
    margin-bottom: 13px;

    color: #66738a;

    font-size: 9px;
    font-weight: 750;
    letter-spacing: 1.3px;
}

.nav-menu {
    display: flex;
    flex-direction: column;
    gap: 5px;
}


/* =========================================
   NAVIGATION LINKS
========================================= */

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


/* =========================================
   SIDEBAR FOOTER
========================================= */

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


/* =========================================
   LOGOUT
========================================= */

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


/* =========================================
   SCROLLBAR
========================================= */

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


/* =========================================
   MOBILE RESPONSIVE
========================================= */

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
