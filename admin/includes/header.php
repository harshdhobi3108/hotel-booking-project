
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* Use Indian Standard Time */
date_default_timezone_set('Asia/Kolkata');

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

if (!empty($_SESSION['admin_role_label'])) {
    $adminRoleLabel = $_SESSION['admin_role_label'];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>HotelLux | Admin Panel</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

<style>

/* ================= RESET ================= */

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

html {
    min-height: 100%;
    scroll-behavior: smooth;
}

body {
    min-height: 100vh;
    font-family: 'DM Sans', 'Segoe UI', sans-serif;
    background: #f5f6fa;
    color: #20243a;
}

/* ================= MAIN LAYOUT ================= */

.main {
    margin-left: 250px;
    width: calc(100% - 250px);
    min-height: 100vh;
    display: flex;
    flex-direction: column;
    transition: margin-left .25s ease, width .25s ease;
}

/* ================= TOPBAR ================= */

.topbar {
    min-height: 68px;
    padding: 0 28px;
    background: rgba(255,255,255,.96);
    border-bottom: 1px solid #e9eaf0;

    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;

    position: sticky;
    top: 0;
    z-index: 900;

    backdrop-filter: blur(12px);
}

.topbar-left {
    display: flex;
    align-items: center;
    gap: 15px;
}

.topbar-title {
    font-size: 13px;
    font-weight: 700;
    color: #293047;
}

.topbar-subtitle {
    font-size: 10px;
    color: #969daf;
    margin-top: 3px;
}

.menu-toggle {
    width: 38px;
    height: 38px;
    display: none;
    align-items: center;
    justify-content: center;
    border: 1px solid #e9eaf0;
    background: #fff;
    color: #4f46a5;
    border-radius: 9px;
    font-size: 16px;
    cursor: pointer;
}

.admin-profile {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 7px 12px;
    border: 1px solid #ececf2;
    border-radius: 10px;
    background: #fff;
}

.admin-avatar {
    width: 34px;
    height: 34px;
    border-radius: 9px;
    background: #f0edfc;
    color: #6857b7;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 13px;
}

.admin-details {
    display: flex;
    flex-direction: column;
    gap: 3px;
}

.admin-name {
    color: #30364b;
    font-size: 11px;
    font-weight: 700;
}

.admin-role {
    color: #9a9eae;
    font-size: 9px;
}

/* ================= CONTENT ================= */

.content {
    width: 100%;
    flex: 1;
    min-width: 0;
    padding: 25px 28px;
}

/* ================= MOBILE SIDEBAR ================= */

.sidebar-overlay {
    display: none;
}

@media (max-width: 768px) {

    .main {
        margin-left: 0;
        width: 100%;
    }

    .menu-toggle {
        display: flex;
    }

    .topbar {
        min-height: 62px;
        padding: 0 16px;
    }

    .content {
        padding: 20px 16px;
    }

    .sidebar {
        left: -260px !important;
        transition: left .25s ease;
        z-index: 1100 !important;
    }

    .sidebar.active {
        left: 0 !important;
    }

    .sidebar-overlay.active {
        display: block;
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, .45);
        z-index: 1050;
    }
}

@media (max-width: 480px) {

    .content {
        padding: 17px 12px;
    }

    .topbar {
        padding: 0 12px;
    }

    .admin-profile {
        padding: 5px 7px;
    }

    .admin-avatar {
        width: 31px;
        height: 31px;
    }

    .admin-name {
        font-size: 10px;
        max-width: 115px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
}

</style>

</head>

<body>

<!-- SIDEBAR -->

<?php include __DIR__ . "/sidebar.php"; ?>

<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>

<!-- MAIN LAYOUT -->

<main class="main">

    <!-- TOPBAR -->

    <header class="topbar">

        <div class="topbar-left">

            <button
                type="button"
                class="menu-toggle"
                onclick="toggleSidebar()"
                aria-label="Toggle navigation"
            >
                <i class="fa-solid fa-bars"></i>
            </button>

            <div>
                <div class="topbar-title">Hotel Management</div>
                <div class="topbar-subtitle">
                    <?= htmlspecialchars($adminRoleLabel, ENT_QUOTES, 'UTF-8') ?> Workspace
                </div>
            </div>

        </div>

        <div class="admin-profile">

            <div class="admin-avatar">
                <i class="fa-solid fa-user-shield"></i>
            </div>

            <div class="admin-details">

                <span class="admin-name">
                    <?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?>
                </span>

                <span class="admin-role">
                    <?= htmlspecialchars($adminRoleLabel, ENT_QUOTES, 'UTF-8') ?>
                </span>

            </div>

        </div>

    </header>

    <!-- PAGE CONTENT -->

    <div class="content">

<script>
function toggleSidebar() {

    const sidebar = document.querySelector('.sidebar');
    const overlay = document.getElementById('sidebarOverlay');

    if (!sidebar || !overlay) return;

    sidebar.classList.toggle('active');
    overlay.classList.toggle('active');
}
</script>
