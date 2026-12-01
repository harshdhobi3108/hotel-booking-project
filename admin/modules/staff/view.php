<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/../../includes/auth_check.php";

// Only admin can view staff management profiles.
if (($_SESSION['admin_role'] ?? '') !== 'admin') {
    header("Location: /hotel-booking/admin/dashboard.php");
    exit();
}

require_once __DIR__ . "/../../includes/db.php";

$escape = static function ($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
};

// Validate staff record ID.
$staffId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$staffId || $staffId < 1) {
    header("Location: list.php?error=invalid_id");
    exit();
}

// Fetch staff details. Never retrieve password hashes for this page.
$stmt = $conn->prepare("
    SELECT
        id,
        staff_id,
        name,
        email,
        role,
        status,
        created_at
    FROM admins
    WHERE id = ?
    LIMIT 1
");

if (!$stmt) {
    error_log("Staff profile prepare error: " . $conn->error);
    die("Unable to load staff profile.");
}

$stmt->bind_param("i", $staffId);
$stmt->execute();

$result = $stmt->get_result();
$staff = $result->fetch_assoc();

$stmt->close();

if (!$staff) {
    header("Location: list.php?error=not_found");
    exit();
}

// Role information.
$roles = [
    'admin' => [
        'label' => 'Administrator',
        'description' => 'Full administrative access to HotelLux.',
        'icon' => 'fa-user-shield',
        'code' => 'ADM'
    ],
    'manager' => [
        'label' => 'Hotel Manager',
        'description' => 'Hotel operations and management responsibilities.',
        'icon' => 'fa-briefcase',
        'code' => 'MGR'
    ],
    'receptionist' => [
        'label' => 'Receptionist',
        'description' => 'Front desk and guest reservation operations.',
        'icon' => 'fa-concierge-bell',
        'code' => 'REC'
    ],
    'housekeeping' => [
        'label' => 'Housekeeping',
        'description' => 'Housekeeping and room-related responsibilities.',
        'icon' => 'fa-broom',
        'code' => 'HK'
    ],
    'accountant' => [
        'label' => 'Accountant',
        'description' => 'Financial and payment-related responsibilities.',
        'icon' => 'fa-calculator',
        'code' => 'ACC'
    ]
];

$roleKey = $staff['role'];
$roleInfo = $roles[$roleKey] ?? [
    'label' => ucfirst($roleKey),
    'description' => 'Assigned staff responsibilities.',
    'icon' => 'fa-user',
    'code' => 'STAFF'
];

$isActive = ($staff['status'] === 'active');

// Generate initials.
$nameParts = preg_split('/\s+/', trim($staff['name']));
$initials = '';

foreach (array_slice($nameParts, 0, 2) as $part) {
    $initials .= strtoupper(substr($part, 0, 1));
}

if ($initials === '') {
    $initials = 'ST';
}

// Format joining date.
$joiningDate = 'Not available';
$joiningDateFull = 'Not available';

if (!empty($staff['created_at'])) {
    $timestamp = strtotime($staff['created_at']);

    if ($timestamp !== false) {
        $joiningDate = date('d M Y', $timestamp);
        $joiningDateFull = date('d F Y', $timestamp);
    }
}

$pageTitle = "Staff Profile";

require_once __DIR__ . "/../../includes/header.php";
?>

<style>
/* ==========================================
   HOTEL LUX - PROFESSIONAL STAFF PROFILE
========================================== */

.staff-profile,
.staff-profile * {
    box-sizing: border-box;
}

.staff-profile {
    width: 100%;
    max-width: 1450px;
    margin: 0 auto;
    padding: 8px 4px 30px;
    color: #202a3c;
    font-family: 'DM Sans', sans-serif;
}

.staff-profile a {
    text-decoration: none;
}

/* PAGE HEADER */

.sp-page-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    margin-bottom: 25px;
}

.sp-breadcrumb {
    display: flex;
    align-items: center;
    gap: 9px;
    margin-bottom: 9px;
    color: #929bad;
    font-size: 11px;
    font-weight: 600;
}

.sp-breadcrumb a {
    color: #7163bd;
}

.sp-breadcrumb i {
    font-size: 9px;
    color: #b5bdca;
}

.sp-heading h1 {
    margin: 0;
    color: #192338;
    font-size: 25px;
    font-weight: 800;
    letter-spacing: -.7px;
}

.sp-heading p {
    margin: 7px 0 0;
    color: #8992a3;
    font-size: 12px;
}

.sp-header-actions {
    display: flex;
    align-items: center;
    gap: 9px;
}

.sp-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 40px;
    padding: 0 15px;
    border-radius: 9px;
    font-size: 11px;
    font-weight: 750;
    transition: .2s ease;
    white-space: nowrap;
}

.sp-btn-back {
    color: #566176;
    background: #fff;
    border: 1px solid #e5e8ef;
}

.sp-btn-back:hover {
    color: #27334b;
    background: #f7f8fb;
    border-color: #d6dbe5;
}

.sp-btn-edit {
    color: #fff;
    background: #6555c7;
    border: 1px solid #6555c7;
    box-shadow: 0 4px 12px rgba(101, 85, 199, .14);
}

.sp-btn-edit:hover {
    color: #fff;
    background: #5142ad;
    border-color: #5142ad;
    transform: translateY(-1px);
}

/* PROFILE HERO */

.sp-hero {
    position: relative;
    overflow: hidden;
    background: #fff;
    border: 1px solid #e7eaf0;
    border-radius: 15px;
    box-shadow: 0 4px 18px rgba(25, 35, 56, .035);
    margin-bottom: 20px;
}

.sp-hero-cover {
    position: relative;
    height: 145px;
    overflow: hidden;
    background:
        radial-gradient(circle at 83% 20%, rgba(148, 127, 214, .23), transparent 26%),
        linear-gradient(112deg, #121d32 0%, #202b46 60%, #443768 100%);
}

.sp-hero-cover::before {
    content: "";
    position: absolute;
    width: 240px;
    height: 240px;
    border: 1px solid rgba(255,255,255,.09);
    border-radius: 50%;
    right: 10%;
    top: -130px;
}

.sp-hero-cover::after {
    content: "";
    position: absolute;
    width: 180px;
    height: 180px;
    border: 1px solid rgba(255,255,255,.08);
    border-radius: 50%;
    right: 4%;
    top: -70px;
}

.sp-cover-label {
    position: absolute;
    top: 24px;
    right: 25px;
    z-index: 1;
    color: rgba(255,255,255,.68);
    font-size: 10px;
    font-weight: 750;
    letter-spacing: 1.6px;
    text-transform: uppercase;
}

.sp-hero-content {
    padding: 0 28px 25px;
}

.sp-identity {
    display: flex;
    align-items: flex-end;
    gap: 18px;
    margin-top: -48px;
    position: relative;
    z-index: 2;
}

.sp-avatar {
    width: 96px;
    height: 96px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border: 5px solid #fff;
    border-radius: 19px;
    background: #eeeafd;
    color: #6555c7;
    font-size: 29px;
    font-weight: 850;
    letter-spacing: -1px;
    box-shadow: 0 5px 15px rgba(24, 34, 55, .10);
}

.sp-identity-info {
    flex: 1;
    min-width: 0;
    padding-bottom: 7px;
}

.sp-identity-info h2 {
    margin: 0 0 6px;
    color: #202a3d;
    font-size: 22px;
    font-weight: 800;
    letter-spacing: -.5px;
}

.sp-identity-info p {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 0;
    color: #8791a2;
    font-size: 12px;
    overflow-wrap: anywhere;
}

.sp-identity-info p i {
    color: #a5adbb;
    font-size: 11px;
}

.sp-identity-status {
    padding-bottom: 11px;
}

.sp-status {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 8px 12px;
    border-radius: 30px;
    font-size: 10px;
    font-weight: 800;
    white-space: nowrap;
}

.sp-status::before {
    content: "";
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: currentColor;
}

.sp-status.active {
    color: #218451;
    background: #eaf7f0;
}

.sp-status.inactive {
    color: #bd7136;
    background: #fff2e8;
}

.sp-hero-divider {
    height: 1px;
    margin: 23px 0 20px;
    background: #edf0f4;
}

.sp-quick-stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
}

.sp-quick-stat {
    padding: 3px 20px;
    border-right: 1px solid #edf0f4;
}

.sp-quick-stat:first-child {
    padding-left: 0;
}

.sp-quick-stat:last-child {
    border-right: 0;
}

.sp-quick-label {
    margin-bottom: 7px;
    color: #929bad;
    font-size: 9px;
    font-weight: 750;
    letter-spacing: .8px;
    text-transform: uppercase;
}

.sp-quick-value {
    color: #29354a;
    font-size: 13px;
    font-weight: 750;
}

.sp-quick-value.highlight {
    color: #6555c7;
    letter-spacing: .3px;
}

/* CONTENT GRID */

.sp-content-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.55fr) minmax(280px, .85fr);
    gap: 19px;
    align-items: start;
}

.sp-card {
    background: #fff;
    border: 1px solid #e7eaf0;
    border-radius: 13px;
    box-shadow: 0 3px 14px rgba(25, 35, 56, .025);
    margin-bottom: 19px;
}

.sp-card:last-child {
    margin-bottom: 0;
}

.sp-card-header {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 19px 21px;
    border-bottom: 1px solid #edf0f4;
}

.sp-card-icon {
    width: 35px;
    height: 35px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 9px;
    background: #f0edff;
    color: #6555c7;
    font-size: 13px;
}

.sp-card-heading h3 {
    margin: 0;
    color: #263248;
    font-size: 13px;
    font-weight: 800;
}

.sp-card-heading p {
    margin: 4px 0 0;
    color: #929bad;
    font-size: 10px;
}

.sp-card-body {
    padding: 22px;
}

/* INFORMATION GRID */

.sp-info-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 25px 24px;
}

.sp-info-item {
    min-width: 0;
}

.sp-info-label {
    display: block;
    margin-bottom: 9px;
    color: #929bad;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: .8px;
    text-transform: uppercase;
}

.sp-info-value {
    display: flex;
    align-items: center;
    gap: 9px;
    color: #2a354b;
    font-size: 12px;
    font-weight: 700;
    overflow-wrap: anywhere;
}

.sp-info-value i {
    width: 16px;
    color: #9ba5b5;
    text-align: center;
    font-size: 11px;
}

.sp-info-value.staff-code {
    color: #6555c7;
    letter-spacing: .4px;
    font-weight: 800;
}

/* ROLE CARD */

.sp-role-card {
    padding: 20px;
    background: linear-gradient(135deg, #faf9ff 0%, #f5f2ff 100%);
    border: 1px solid #ebe6fb;
    border-radius: 11px;
}

.sp-role-top {
    display: flex;
    align-items: center;
    gap: 13px;
    margin-bottom: 15px;
}

.sp-role-icon {
    width: 44px;
    height: 44px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 11px;
    background: #e9e3fb;
    color: #6555c7;
    font-size: 17px;
}

.sp-role-title {
    color: #29354b;
    font-size: 14px;
    font-weight: 800;
}

.sp-role-subtitle {
    margin-top: 4px;
    color: #929bad;
    font-size: 10px;
}

.sp-role-description {
    margin: 0;
    padding-top: 13px;
    border-top: 1px solid #e8e2f6;
    color: #69738a;
    font-size: 11px;
    line-height: 1.7;
}

.sp-role-code {
    display: inline-flex;
    margin-top: 13px;
    padding: 6px 9px;
    border-radius: 6px;
    background: #e9e3fb;
    color: #6555c7;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: .5px;
}

/* ACCOUNT OVERVIEW */

.sp-account-list {
    display: flex;
    flex-direction: column;
}

.sp-account-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    padding: 14px 0;
    border-bottom: 1px solid #f0f2f6;
}

.sp-account-row:first-child {
    padding-top: 0;
}

.sp-account-row:last-child {
    padding-bottom: 0;
    border-bottom: 0;
}

.sp-account-label {
    color: #8993a4;
    font-size: 10px;
    font-weight: 600;
}

.sp-account-value {
    color: #303b50;
    font-size: 10px;
    font-weight: 750;
    text-align: right;
}

.sp-account-value.active-text {
    color: #218451;
}

.sp-account-value.inactive-text {
    color: #bd7136;
}

/* SECURITY NOTE */

.sp-security-note {
    display: flex;
    align-items: flex-start;
    gap: 11px;
    padding: 15px;
    border: 1px solid #e7eaf0;
    border-radius: 10px;
    background: #fafbfc;
}

.sp-security-note i {
    margin-top: 2px;
    color: #7a6bc4;
    font-size: 13px;
}

.sp-security-note strong {
    display: block;
    margin-bottom: 5px;
    color: #354158;
    font-size: 10px;
    font-weight: 800;
}

.sp-security-note p {
    margin: 0;
    color: #8993a4;
    font-size: 10px;
    line-height: 1.6;
}

/* RESPONSIVE */

@media (max-width: 1000px) {
    .sp-content-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 650px) {
    .staff-profile {
        padding: 0 0 25px;
    }

    .sp-page-header {
        align-items: flex-start;
        flex-direction: column;
    }

    .sp-header-actions {
        width: 100%;
    }

    .sp-header-actions .sp-btn {
        flex: 1;
    }

    .sp-heading h1 {
        font-size: 22px;
    }

    .sp-hero-cover {
        height: 115px;
    }

    .sp-hero-content {
        padding: 0 17px 20px;
    }

    .sp-identity {
        flex-wrap: wrap;
        gap: 12px;
        margin-top: -40px;
    }

    .sp-avatar {
        width: 80px;
        height: 80px;
        border-radius: 15px;
        font-size: 24px;
    }

    .sp-identity-info {
        padding-bottom: 4px;
    }

    .sp-identity-info h2 {
        font-size: 18px;
    }

    .sp-identity-status {
        width: 100%;
        padding: 0;
    }

    .sp-quick-stats {
        grid-template-columns: 1fr;
        gap: 15px;
    }

    .sp-quick-stat,
    .sp-quick-stat:first-child {
        padding: 0;
        border: 0;
    }

    .sp-hero-divider {
        margin: 19px 0;
    }

    .sp-card-body {
        padding: 18px;
    }

    .sp-info-grid {
        grid-template-columns: 1fr;
        gap: 20px;
    }

    .sp-card-header {
        padding: 16px 18px;
    }
}

@media (max-width: 380px) {
    .sp-header-actions {
        flex-direction: column;
    }

    .sp-header-actions .sp-btn {
        width: 100%;
    }
}
</style>

<div class="staff-profile">

    <!-- PAGE HEADER -->
    <div class="sp-page-header">

        <div class="sp-heading">

            <div class="sp-breadcrumb">
                <a href="../../dashboard.php">Dashboard</a>
                <i class="fas fa-chevron-right"></i>
                <a href="list.php">Staff Management</a>
                <i class="fas fa-chevron-right"></i>
                <span>Profile</span>
            </div>

            <h1>Staff Profile</h1>
            <p>Staff directory / Employee account overview</p>

        </div>

        <div class="sp-header-actions">

            <a href="list.php" class="sp-btn sp-btn-back">
                <i class="fas fa-arrow-left"></i>
                Back to Staff
            </a>

            <a href="edit.php?id=<?= (int)$staff['id'] ?>" class="sp-btn sp-btn-edit">
                <i class="fas fa-pen"></i>
                Edit Profile
            </a>

        </div>

    </div>


    <!-- PROFILE HERO -->
    <section class="sp-hero">

        <div class="sp-hero-cover">
            <span class="sp-cover-label">HOTELLUX TEAM MEMBER</span>
        </div>

        <div class="sp-hero-content">

            <div class="sp-identity">

                <div class="sp-avatar">
                    <?= $escape($initials) ?>
                </div>

                <div class="sp-identity-info">

                    <h2><?= $escape($staff['name']) ?></h2>

                    <p>
                        <i class="fas fa-envelope"></i>
                        <?= $escape($staff['email']) ?>
                    </p>

                </div>

                <div class="sp-identity-status">
                    <span class="sp-status <?= $isActive ? 'active' : 'inactive' ?>">
                        <?= $isActive ? 'Active Account' : 'Inactive Account' ?>
                    </span>
                </div>

            </div>

            <div class="sp-hero-divider"></div>

            <div class="sp-quick-stats">

                <div class="sp-quick-stat">
                    <div class="sp-quick-label">Staff Identification</div>
                    <div class="sp-quick-value highlight">
                        <?= $escape($staff['staff_id'] ?: 'Not assigned') ?>
                    </div>
                </div>

                <div class="sp-quick-stat">
                    <div class="sp-quick-label">Assigned Position</div>
                    <div class="sp-quick-value">
                        <?= $escape($roleInfo['label']) ?>
                    </div>
                </div>

                <div class="sp-quick-stat">
                    <div class="sp-quick-label">Joining Date</div>
                    <div class="sp-quick-value">
                        <?= $escape($joiningDate) ?>
                    </div>
                </div>

            </div>

        </div>
    </section>


    <!-- MAIN CONTENT -->
    <div class="sp-content-grid">

        <!-- LEFT COLUMN -->
        <div>

            <!-- PERSONAL INFORMATION -->
            <section class="sp-card">

                <div class="sp-card-header">

                    <div class="sp-card-icon">
                        <i class="fas fa-user"></i>
                    </div>

                    <div class="sp-card-heading">
                        <h3>Personal Information</h3>
                        <p>Registered staff identity and contact details</p>
                    </div>

                </div>

                <div class="sp-card-body">

                    <div class="sp-info-grid">

                        <div class="sp-info-item">
                            <span class="sp-info-label">Full Name</span>
                            <div class="sp-info-value">
                                <i class="fas fa-user"></i>
                                <?= $escape($staff['name']) ?>
                            </div>
                        </div>

                        <div class="sp-info-item">
                            <span class="sp-info-label">Staff ID</span>
                            <div class="sp-info-value staff-code">
                                <i class="fas fa-id-badge"></i>
                                <?= $escape($staff['staff_id'] ?: 'Not assigned') ?>
                            </div>
                        </div>

                        <div class="sp-info-item">
                            <span class="sp-info-label">Email Address</span>
                            <div class="sp-info-value">
                                <i class="fas fa-envelope"></i>
                                <?= $escape($staff['email']) ?>
                            </div>
                        </div>

                        <div class="sp-info-item">
                            <span class="sp-info-label">Account Role</span>
                            <div class="sp-info-value">
                                <i class="fas fa-user-tag"></i>
                                <?= $escape($roleInfo['label']) ?>
                            </div>
                        </div>

                        <div class="sp-info-item">
                            <span class="sp-info-label">Date Joined</span>
                            <div class="sp-info-value">
                                <i class="fas fa-calendar-alt"></i>
                                <?= $escape($joiningDateFull) ?>
                            </div>
                        </div>

                        <div class="sp-info-item">
                            <span class="sp-info-label">Account Status</span>
                            <div class="sp-info-value">
                                <i class="fas fa-shield-alt"></i>
                                <?= $isActive ? 'Active' : 'Inactive' ?>
                            </div>
                        </div>

                    </div>

                </div>

            </section>


            <!-- ROLE INFORMATION -->
            <section class="sp-card">

                <div class="sp-card-header">

                    <div class="sp-card-icon">
                        <i class="fas fa-user-shield"></i>
                    </div>

                    <div class="sp-card-heading">
                        <h3>Role & Responsibilities</h3>
                        <p>Assigned position within the HotelLux system</p>
                    </div>

                </div>

                <div class="sp-card-body">

                    <div class="sp-role-card">

                        <div class="sp-role-top">

                            <div class="sp-role-icon">
                                <i class="fas <?= $escape($roleInfo['icon']) ?>"></i>
                            </div>

                            <div>
                                <div class="sp-role-title">
                                    <?= $escape($roleInfo['label']) ?>
                                </div>

                                <div class="sp-role-subtitle">
                                    HotelLux Staff Role
                                </div>
                            </div>

                        </div>

                        <p class="sp-role-description">
                            <?= $escape($roleInfo['description']) ?>
                        </p>

                        <span class="sp-role-code">
                            ROLE: <?= $escape(strtoupper($roleKey)) ?>
                        </span>

                    </div>

                </div>

            </section>

        </div>


        <!-- RIGHT COLUMN -->
        <aside>

            <!-- ACCOUNT OVERVIEW -->
            <section class="sp-card">

                <div class="sp-card-header">

                    <div class="sp-card-icon">
                        <i class="fas fa-chart-pie"></i>
                    </div>

                    <div class="sp-card-heading">
                        <h3>Account Overview</h3>
                        <p>Current staff account information</p>
                    </div>

                </div>

                <div class="sp-card-body">

                    <div class="sp-account-list">

                        <div class="sp-account-row">
                            <span class="sp-account-label">Record ID</span>
                            <span class="sp-account-value">
                                #<?= (int)$staff['id'] ?>
                            </span>
                        </div>

                        <div class="sp-account-row">
                            <span class="sp-account-label">Staff ID</span>
                            <span class="sp-account-value">
                                <?= $escape($staff['staff_id'] ?: 'Not assigned') ?>
                            </span>
                        </div>

                        <div class="sp-account-row">
                            <span class="sp-account-label">Account Status</span>
                            <span class="sp-account-value <?= $isActive ? 'active-text' : 'inactive-text' ?>">
                                <?= $isActive ? 'Active' : 'Inactive' ?>
                            </span>
                        </div>

                        <div class="sp-account-row">
                            <span class="sp-account-label">Assigned Role</span>
                            <span class="sp-account-value">
                                <?= $escape($roleInfo['label']) ?>
                            </span>
                        </div>

                        <div class="sp-account-row">
                            <span class="sp-account-label">Registered On</span>
                            <span class="sp-account-value">
                                <?= $escape($joiningDate) ?>
                            </span>
                        </div>

                    </div>

                </div>

            </section>


            <!-- SECURITY INFORMATION -->
            <div class="sp-security-note">

                <i class="fas fa-lock"></i>

                <div>
                    <strong>Account Security</strong>

                    <p>
                        Password credentials are protected and are not
                        displayed in staff profile information.
                    </p>
                </div>

            </div>

        </aside>

    </div>

</div>

<?php require_once __DIR__ . "/../../includes/footer.php"; ?>