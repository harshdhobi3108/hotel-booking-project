<?php

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/../../includes/auth_check.php";

if (($_SESSION['admin_role'] ?? '') !== 'admin') {
    header("Location: /hotel-booking/admin/dashboard.php");
    exit();
}

require_once __DIR__ . "/../../includes/db.php";

/* ==========================================
   HELPERS
========================================== */

$escape = static function ($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
};

$display = static function ($value, string $fallback = 'Not provided') use ($escape): string {
    $value = trim((string)($value ?? ''));
    return $value === '' ? $fallback : $escape($value);
};

$formatDate = static function ($value): string {
    if (empty($value)) {
        return 'Not provided';
    }

    $timestamp = strtotime((string)$value);

    return $timestamp === false ? 'Not provided' : date('d M Y', $timestamp);
};

/* ==========================================
   VALIDATE STAFF ID
========================================== */

$staffId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$staffId || $staffId < 1) {
    header("Location: list.php?error=invalid_id");
    exit();
}

/* ==========================================
   FETCH STAFF + PROFILE
========================================== */

$sql = "
    SELECT
        a.id,
        a.staff_id,
        a.name,
        a.email,
        a.role,
        a.status,
        a.created_at,

        p.gender,
        p.date_of_birth,
        p.phone,
        p.alternate_phone,
        p.address,
        p.emergency_contact_name,
        p.emergency_contact_phone,
        p.department,
        p.designation,
        p.employment_type,
        p.joining_date,
        p.reporting_manager,
        p.work_shift,
        p.work_location,
        p.education,
        p.experience_years,
        p.previous_employer,
        p.skills,
        p.certifications,
        p.languages,
        p.profile_photo,
        p.notes

    FROM admins a
    LEFT JOIN staff_profiles p
        ON p.admin_id = a.id

    WHERE a.id = ?
    LIMIT 1
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    error_log("Staff profile query error: " . $conn->error);
    die("Unable to load staff profile.");
}

$stmt->bind_param("i", $staffId);
$stmt->execute();

$staff = $stmt->get_result()->fetch_assoc();

$stmt->close();

if (!$staff) {
    header("Location: list.php?error=not_found");
    exit();
}

/* ==========================================
   ROLE INFORMATION
========================================== */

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

$roleKey = (string)$staff['role'];

$roleInfo = $roles[$roleKey] ?? [
    'label' => ucfirst($roleKey),
    'description' => 'Assigned staff responsibilities.',
    'icon' => 'fa-user',
    'code' => 'STAFF'
];

$isActive = ($staff['status'] === 'active');

/* ==========================================
   PROFILE PHOTO URL
========================================== */

$profilePhoto = trim((string)($staff['profile_photo'] ?? ''));

$profilePhoto = str_replace('\\', '/', $profilePhoto);
$profilePhoto = ltrim($profilePhoto, '/');

$photoUrl = '';

if (
    $profilePhoto !== '' &&
    strpos($profilePhoto, 'uploads/staff/') === 0 &&
    strpos($profilePhoto, '..') === false
) {
    // Resolve actual project root.
    // Current directory: admin/modules/staff
    $projectRoot = realpath(__DIR__ . '/../../../');

    if ($projectRoot !== false) {

        $photoFileName = basename($profilePhoto);

        // Candidate 1: admin/uploads/staff
        $adminPhotoPath = $projectRoot
            . DIRECTORY_SEPARATOR . 'admin'
            . DIRECTORY_SEPARATOR . 'uploads'
            . DIRECTORY_SEPARATOR . 'staff'
            . DIRECTORY_SEPARATOR . $photoFileName;

        // Candidate 2: uploads/staff
        $rootPhotoPath = $projectRoot
            . DIRECTORY_SEPARATOR . 'uploads'
            . DIRECTORY_SEPARATOR . 'staff'
            . DIRECTORY_SEPARATOR . $photoFileName;

        if (is_file($adminPhotoPath)) {

            $photoUrl = '/hotel-booking/admin/uploads/staff/'
                . rawurlencode($photoFileName);

        } elseif (is_file($rootPhotoPath)) {

            $photoUrl = '/hotel-booking/uploads/staff/'
                . rawurlencode($photoFileName);
        }
    }
}

/* ==========================================
   INITIALS FALLBACK
========================================== */

$nameParts = preg_split('/\s+/', trim((string)$staff['name']));
$initials = '';

foreach (array_slice($nameParts ?: [], 0, 2) as $part) {
    if ($part !== '') {
        $initials .= strtoupper(substr($part, 0, 1));
    }
}

if ($initials === '') {
    $initials = 'ST';
}

/* ==========================================
   DATES
========================================== */

$joiningDate = !empty($staff['joining_date'])
    ? $formatDate($staff['joining_date'])
    : $formatDate($staff['created_at']);

$joiningDateFull = !empty($staff['joining_date'])
    ? $formatDate($staff['joining_date'])
    : $formatDate($staff['created_at']);

$pageTitle = "Staff Profile";

require_once __DIR__ . "/../../includes/header.php";

?>

<style>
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

.sp-heading h1 {
    margin: 0;
    color: #192338;
    font-size: 25px;
    font-weight: 800;
}

.sp-heading p {
    margin: 7px 0 0;
    color: #8992a3;
    font-size: 12px;
}

.sp-header-actions {
    display: flex;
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
}

.sp-btn-back {
    color: #566176;
    background: #fff;
    border: 1px solid #e5e8ef;
}

.sp-btn-edit {
    color: #fff;
    background: #6555c7;
    border: 1px solid #6555c7;
}

.sp-hero {
    overflow: hidden;
    background: #fff;
    border: 1px solid #e7eaf0;
    border-radius: 15px;
    margin-bottom: 20px;
    box-shadow: 0 4px 18px rgba(25,35,56,.035);
}

.sp-hero-cover {
    position: relative;
    height: 145px;
    background:
        radial-gradient(circle at 83% 20%, rgba(148,127,214,.23), transparent 26%),
        linear-gradient(112deg,#121d32 0%,#202b46 60%,#443768 100%);
}

.sp-cover-label {
    position: absolute;
    top: 24px;
    right: 25px;
    color: rgba(255,255,255,.68);
    font-size: 10px;
    font-weight: 750;
    letter-spacing: 1.6px;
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

.sp-avatar,
.sp-avatar-image {
    width: 96px;
    height: 96px;
    flex-shrink: 0;
    border: 5px solid #fff;
    border-radius: 19px;
    box-shadow: 0 5px 15px rgba(24,34,55,.10);
}

.sp-avatar {
    display: flex;
    align-items: center;
    justify-content: center;
    background: #eeeafd;
    color: #6555c7;
    font-size: 29px;
    font-weight: 850;
}

.sp-avatar-image {
    display: block;
    object-fit: cover;
    background: #eeeafd;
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
}

.sp-identity-info p {
    margin: 0;
    color: #8791a2;
    font-size: 12px;
    overflow-wrap: anywhere;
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
    grid-template-columns: repeat(3,minmax(0,1fr));
}

.sp-quick-stat {
    padding: 3px 20px;
    border-right: 1px solid #edf0f4;
}

.sp-quick-stat:first-child {
    padding-left: 0;
}

.sp-quick-stat:last-child {
    border: 0;
}

.sp-quick-label,
.sp-info-label {
    display: block;
    margin-bottom: 8px;
    color: #929bad;
    font-size: 9px;
    font-weight: 800;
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
}

.sp-content-grid {
    display: grid;
    grid-template-columns: minmax(0,1.55fr) minmax(280px,.85fr);
    gap: 19px;
    align-items: start;
}

.sp-card {
    background: #fff;
    border: 1px solid #e7eaf0;
    border-radius: 13px;
    margin-bottom: 19px;
    box-shadow: 0 3px 14px rgba(25,35,56,.025);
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

.sp-info-grid {
    display: grid;
    grid-template-columns: repeat(2,minmax(0,1fr));
    gap: 25px 24px;
}

.sp-info-item {
    min-width: 0;
}

.sp-info-value {
    color: #2a354b;
    font-size: 12px;
    font-weight: 700;
    overflow-wrap: anywhere;
    line-height: 1.6;
}

.sp-info-value i {
    width: 17px;
    margin-right: 5px;
    color: #9ba5b5;
}

.sp-role-card {
    padding: 20px;
    background: linear-gradient(135deg,#faf9ff,#f5f2ff);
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
}

.sp-account-row {
    display: flex;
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
    border: 0;
}

.sp-account-label {
    color: #8993a4;
    font-size: 10px;
}

.sp-account-value {
    color: #303b50;
    font-size: 10px;
    font-weight: 750;
    text-align: right;
    overflow-wrap: anywhere;
}

.sp-account-value.active-text {
    color: #218451;
}

.sp-account-value.inactive-text {
    color: #bd7136;
}

.sp-security-note {
    display: flex;
    gap: 11px;
    padding: 15px;
    border: 1px solid #e7eaf0;
    border-radius: 10px;
    background: #fafbfc;
}

.sp-security-note i {
    color: #7a6bc4;
}

.sp-security-note strong {
    display: block;
    margin-bottom: 5px;
    color: #354158;
    font-size: 10px;
}

.sp-security-note p {
    margin: 0;
    color: #8993a4;
    font-size: 10px;
    line-height: 1.6;
}

.sp-notes {
    white-space: pre-wrap;
    overflow-wrap: anywhere;
    color: #566176;
    font-size: 12px;
    line-height: 1.7;
}

@media(max-width:1000px) {
    .sp-content-grid {
        grid-template-columns: 1fr;
    }
}

@media(max-width:650px) {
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

    .sp-avatar,
    .sp-avatar-image {
        width: 80px;
        height: 80px;
        border-radius: 15px;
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

    .sp-info-grid {
        grid-template-columns: 1fr;
        gap: 20px;
    }

    .sp-card-body {
        padding: 18px;
    }
}

@media(max-width:380px) {
    .sp-header-actions {
        flex-direction: column;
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

                <?php if ($photoUrl !== ''): ?>
                    <img
                        src="<?= $escape($photoUrl) ?>?v=<?= time() ?>"
                        alt="<?= $escape($staff['name']) ?> profile photo"
                        class="sp-avatar-image"
                        onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                    >

                    <div class="sp-avatar" style="display:none;">
                        <?= $escape($initials) ?>
                    </div>
                <?php else: ?>
                    <div class="sp-avatar">
                        <?= $escape($initials) ?>
                    </div>
                <?php endif; ?>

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
                        <?= $display($staff['staff_id'], 'Not assigned') ?>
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

        <div>

            <!-- PERSONAL INFORMATION -->
            <section class="sp-card">
                <div class="sp-card-header">
                    <div class="sp-card-icon">
                        <i class="fas fa-user"></i>
                    </div>
                    <div class="sp-card-heading">
                        <h3>Personal Information</h3>
                        <p>Staff identity and contact details</p>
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
                            <div class="sp-info-value">
                                <i class="fas fa-id-badge"></i>
                                <?= $display($staff['staff_id'], 'Not assigned') ?>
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
                            <span class="sp-info-label">Gender</span>
                            <div class="sp-info-value">
                                <i class="fas fa-venus-mars"></i>
                                <?= $display($staff['gender']) ?>
                            </div>
                        </div>

                        <div class="sp-info-item">
                            <span class="sp-info-label">Date of Birth</span>
                            <div class="sp-info-value">
                                <i class="fas fa-birthday-cake"></i>
                                <?= $formatDate($staff['date_of_birth']) ?>
                            </div>
                        </div>

                        <div class="sp-info-item">
                            <span class="sp-info-label">Phone</span>
                            <div class="sp-info-value">
                                <i class="fas fa-phone"></i>
                                <?= $display($staff['phone']) ?>
                            </div>
                        </div>

                        <div class="sp-info-item">
                            <span class="sp-info-label">Alternate Phone</span>
                            <div class="sp-info-value">
                                <i class="fas fa-mobile-alt"></i>
                                <?= $display($staff['alternate_phone']) ?>
                            </div>
                        </div>

                        <div class="sp-info-item">
                            <span class="sp-info-label">Address</span>
                            <div class="sp-info-value">
                                <i class="fas fa-map-marker-alt"></i>
                                <?= $display($staff['address']) ?>
                            </div>
                        </div>

                    </div>
                </div>
            </section>

            <!-- EMPLOYMENT INFORMATION -->
            <section class="sp-card">
                <div class="sp-card-header">
                    <div class="sp-card-icon">
                        <i class="fas fa-briefcase"></i>
                    </div>
                    <div class="sp-card-heading">
                        <h3>Employment Information</h3>
                        <p>Department, designation and work details</p>
                    </div>
                </div>

                <div class="sp-card-body">
                    <div class="sp-info-grid">

                        <div class="sp-info-item">
                            <span class="sp-info-label">Department</span>
                            <div class="sp-info-value">
                                <?= $display($staff['department']) ?>
                            </div>
                        </div>

                        <div class="sp-info-item">
                            <span class="sp-info-label">Designation</span>
                            <div class="sp-info-value">
                                <?= $display($staff['designation']) ?>
                            </div>
                        </div>

                        <div class="sp-info-item">
                            <span class="sp-info-label">Employment Type</span>
                            <div class="sp-info-value">
                                <?= $display($staff['employment_type']) ?>
                            </div>
                        </div>

                        <div class="sp-info-item">
                            <span class="sp-info-label">Joining Date</span>
                            <div class="sp-info-value">
                                <?= $escape($joiningDateFull) ?>
                            </div>
                        </div>

                        <div class="sp-info-item">
                            <span class="sp-info-label">Reporting Manager</span>
                            <div class="sp-info-value">
                                <?= $display($staff['reporting_manager']) ?>
                            </div>
                        </div>

                        <div class="sp-info-item">
                            <span class="sp-info-label">Work Shift</span>
                            <div class="sp-info-value">
                                <?= $display($staff['work_shift']) ?>
                            </div>
                        </div>

                        <div class="sp-info-item">
                            <span class="sp-info-label">Work Location</span>
                            <div class="sp-info-value">
                                <?= $display($staff['work_location']) ?>
                            </div>
                        </div>

                        <div class="sp-info-item">
                            <span class="sp-info-label">Account Role</span>
                            <div class="sp-info-value">
                                <?= $escape($roleInfo['label']) ?>
                            </div>
                        </div>

                    </div>
                </div>
            </section>

            <!-- PROFESSIONAL INFORMATION -->
            <section class="sp-card">
                <div class="sp-card-header">
                    <div class="sp-card-icon">
                        <i class="fas fa-graduation-cap"></i>
                    </div>
                    <div class="sp-card-heading">
                        <h3>Professional Information</h3>
                        <p>Education, experience and professional skills</p>
                    </div>
                </div>

                <div class="sp-card-body">
                    <div class="sp-info-grid">

                        <div class="sp-info-item">
                            <span class="sp-info-label">Education</span>
                            <div class="sp-info-value">
                                <?= $display($staff['education']) ?>
                            </div>
                        </div>

                        <div class="sp-info-item">
                            <span class="sp-info-label">Experience (Years)</span>
                            <div class="sp-info-value">
                                <?= $staff['experience_years'] !== null && $staff['experience_years'] !== ''
                                    ? $escape($staff['experience_years'])
                                    : 'Not provided' ?>
                            </div>
                        </div>

                        <div class="sp-info-item">
                            <span class="sp-info-label">Previous Employer</span>
                            <div class="sp-info-value">
                                <?= $display($staff['previous_employer']) ?>
                            </div>
                        </div>

                        <div class="sp-info-item">
                            <span class="sp-info-label">Skills</span>
                            <div class="sp-info-value">
                                <?= $display($staff['skills']) ?>
                            </div>
                        </div>

                        <div class="sp-info-item">
                            <span class="sp-info-label">Certifications</span>
                            <div class="sp-info-value">
                                <?= $display($staff['certifications']) ?>
                            </div>
                        </div>

                        <div class="sp-info-item">
                            <span class="sp-info-label">Languages</span>
                            <div class="sp-info-value">
                                <?= $display($staff['languages']) ?>
                            </div>
                        </div>

                    </div>
                </div>
            </section>

            <!-- EMERGENCY CONTACT -->
            <section class="sp-card">
                <div class="sp-card-header">
                    <div class="sp-card-icon">
                        <i class="fas fa-first-aid"></i>
                    </div>
                    <div class="sp-card-heading">
                        <h3>Emergency Contact</h3>
                        <p>Contact information for emergencies</p>
                    </div>
                </div>

                <div class="sp-card-body">
                    <div class="sp-info-grid">

                        <div class="sp-info-item">
                            <span class="sp-info-label">Contact Name</span>
                            <div class="sp-info-value">
                                <?= $display($staff['emergency_contact_name']) ?>
                            </div>
                        </div>

                        <div class="sp-info-item">
                            <span class="sp-info-label">Contact Phone</span>
                            <div class="sp-info-value">
                                <?= $display($staff['emergency_contact_phone']) ?>
                            </div>
                        </div>

                    </div>
                </div>
            </section>

            <!-- INTERNAL NOTES -->
            <section class="sp-card">
                <div class="sp-card-header">
                    <div class="sp-card-icon">
                        <i class="fas fa-sticky-note"></i>
                    </div>
                    <div class="sp-card-heading">
                        <h3>Internal Notes</h3>
                        <p>Private staff-related notes</p>
                    </div>
                </div>

                <div class="sp-card-body">
                    <div class="sp-notes">
                        <?= $display($staff['notes']) ?>
                    </div>
                </div>
            </section>

        </div>

        <!-- RIGHT COLUMN -->
        <aside>

            <!-- ROLE INFORMATION -->
            <section class="sp-card">
                <div class="sp-card-header">
                    <div class="sp-card-icon">
                        <i class="fas fa-user-shield"></i>
                    </div>
                    <div class="sp-card-heading">
                        <h3>Role & Responsibilities</h3>
                        <p>Assigned HotelLux system role</p>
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

                    <div class="sp-account-row">
                        <span class="sp-account-label">Record ID</span>
                        <span class="sp-account-value">
                            #<?= (int)$staff['id'] ?>
                        </span>
                    </div>

                    <div class="sp-account-row">
                        <span class="sp-account-label">Staff ID</span>
                        <span class="sp-account-value">
                            <?= $display($staff['staff_id'], 'Not assigned') ?>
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
                            <?= $formatDate($staff['created_at']) ?>
                        </span>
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