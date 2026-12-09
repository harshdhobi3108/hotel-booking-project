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

/* =========================================================
   HELPERS
========================================================= */

$escape = static function ($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
};

$display = static function ($value, string $fallback = 'Not provided') use ($escape): string {
    $value = trim((string)($value ?? ''));

    return $value !== '' ? $escape($value) : $escape($fallback);
};

$formatDate = static function ($date): string {
    if (empty($date) || $date === '0000-00-00') {
        return 'Not provided';
    }

    $timestamp = strtotime((string)$date);

    return $timestamp !== false
        ? date('d M Y', $timestamp)
        : 'Not provided';
};

/* =========================================================
   VALIDATE STAFF ID
========================================================= */

$staffId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$staffId || $staffId <= 0) {
    header("Location: list.php?error=invalid_id");
    exit();
}

/* =========================================================
   FETCH STAFF DETAILS
========================================================= */

$staff = null;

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

try {
    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        throw new RuntimeException("Unable to prepare staff query.");
    }

    $stmt->bind_param("i", $staffId);
    $stmt->execute();

    $result = $stmt->get_result();
    $staff = $result->fetch_assoc();

    $stmt->close();

} catch (Throwable $e) {
    error_log("Staff view error: " . $e->getMessage());

    header("Location: list.php?error=fetch_failed");
    exit();
}

if (!$staff) {
    header("Location: list.php?error=not_found");
    exit();
}

/* =========================================================
   ROLE CONFIGURATION
========================================================= */

$roleMap = [

    /* HOTEL ROLES */

    'admin' => [
        'label' => 'Administrator',
        'icon' => 'fa-user-shield',
        'code' => 'ADM',
        'description' => 'Full administrative access to hotel operations, staff management and system settings.'
    ],

    'manager' => [
        'label' => 'Hotel Manager',
        'icon' => 'fa-briefcase',
        'code' => 'MGR',
        'description' => 'Responsible for hotel operations, team coordination and daily management.'
    ],

    'receptionist' => [
        'label' => 'Receptionist',
        'icon' => 'fa-concierge-bell',
        'code' => 'REC',
        'description' => 'Responsible for guest reception, reservations and front desk operations.'
    ],

    'housekeeping' => [
        'label' => 'Housekeeping',
        'icon' => 'fa-broom',
        'code' => 'HK',
        'description' => 'Responsible for room cleanliness, maintenance coordination and housekeeping operations.'
    ],

    'accountant' => [
        'label' => 'Accountant',
        'icon' => 'fa-calculator',
        'code' => 'ACC',
        'description' => 'Responsible for financial records, transactions and accounting activities.'
    ],

    /* RESTAURANT ROLES */

    'restaurant_manager' => [
        'label' => 'Restaurant Manager',
        'icon' => 'fa-utensils',
        'code' => 'RMG',
        'description' => 'Responsible for restaurant operations, team management, service standards and daily restaurant administration.'
    ],

    'restaurant_supervisor' => [
        'label' => 'Restaurant Supervisor',
        'icon' => 'fa-clipboard-check',
        'code' => 'RSV',
        'description' => 'Responsible for supervising restaurant staff, coordinating floor operations and maintaining guest service standards.'
    ],

    'cashier' => [
        'label' => 'Cashier',
        'icon' => 'fa-cash-register',
        'code' => 'CSH',
        'description' => 'Responsible for restaurant billing, payment collection, transaction recording and payment verification.'
    ],

    'waiter' => [
        'label' => 'Waiter',
        'icon' => 'fa-concierge-bell',
        'code' => 'WTR',
        'description' => 'Responsible for guest service, taking food orders, coordinating table service and communicating with the kitchen.'
    ],

    'chef' => [
        'label' => 'Chef',
        'icon' => 'fa-utensils',
        'code' => 'CHF',
        'description' => 'Responsible for food preparation, kitchen operations, order coordination and food quality standards.'
    ],

];

$roleKey = strtolower(trim((string)($staff['role'] ?? '')));

$roleInfo = $roleMap[$roleKey] ?? [
    'label' => ucfirst($roleKey ?: 'Staff'),
    'icon' => 'fa-user',
    'code' => 'STF',
    'description' => 'Hotel staff member with assigned responsibilities.'
];

$isActive = strtolower((string)($staff['status'] ?? '')) === 'active';

/* =========================================================
   PROFILE PHOTO RESOLUTION
========================================================= */

$profilePhotoUrl = '';

$photoPath = trim((string)($staff['profile_photo'] ?? ''));

if ($photoPath !== '') {

    $photoPath = str_replace('\\', '/', $photoPath);
    $photoPath = ltrim($photoPath, '/');

    if (
        strpos($photoPath, '..') === false &&
        preg_match('/^uploads\/staff\/[a-zA-Z0-9._-]+$/', $photoPath)
    ) {
        $projectRoot = realpath(__DIR__ . '/../../../');

        if ($projectRoot !== false) {

            $filename = basename($photoPath);

            $possiblePaths = [
                [
                    'file' => $projectRoot . '/admin/uploads/staff/' . $filename,
                    'url' => '/hotel-booking/admin/uploads/staff/' . rawurlencode($filename)
                ],
                [
                    'file' => $projectRoot . '/uploads/staff/' . $filename,
                    'url' => '/hotel-booking/uploads/staff/' . rawurlencode($filename)
                ]
            ];

            foreach ($possiblePaths as $photo) {

                if (is_file($photo['file'])) {

                    $profilePhotoUrl = $photo['url']
                        . '?v=' . (string)filemtime($photo['file']);

                    break;
                }
            }
        }
    }
}

/* =========================================================
   INITIALS FALLBACK
========================================================= */

$staffName = trim((string)($staff['name'] ?? 'Staff Member'));

$nameParts = preg_split('/\s+/', $staffName, -1, PREG_SPLIT_NO_EMPTY);

$initials = '';

if (!empty($nameParts)) {
    $initials = strtoupper(substr($nameParts[0], 0, 1));

    if (count($nameParts) > 1) {
        $initials .= strtoupper(substr($nameParts[count($nameParts) - 1], 0, 1));
    }
}

if ($initials === '') {
    $initials = 'ST';
}

/* =========================================================
   JOINING DATE
========================================================= */

$joiningDate = !empty($staff['joining_date'])
    ? $staff['joining_date']
    : ($staff['created_at'] ?? null);

/* =========================================================
   EXPERIENCE FORMAT
========================================================= */

$experience = 'Not provided';

if (
    $staff['experience_years'] !== null &&
    $staff['experience_years'] !== ''
) {
    $experience = rtrim(
        rtrim(number_format((float)$staff['experience_years'], 1), '0'),
        '.'
    ) . ' Years';
}

/* =========================================================
   EXPERIENCE VALUE FOR STAT CARD
========================================================= */

$experienceValue = '—';

if (
    $staff['experience_years'] !== null &&
    $staff['experience_years'] !== ''
) {
    $experienceValue = rtrim(
        rtrim(number_format((float)$staff['experience_years'], 1), '0'),
        '.'
    );
}

/* =========================================================
   DISPLAY VALUES
========================================================= */

$department = trim((string)($staff['department'] ?? ''));
$designation = trim((string)($staff['designation'] ?? ''));
$employmentType = trim((string)($staff['employment_type'] ?? ''));

$departmentLabel = $department !== '' ? $department : 'Not assigned';
$designationLabel = $designation !== '' ? $designation : $roleInfo['label'];

/* =========================================================
   PAGE HEADER
========================================================= */

require_once __DIR__ . "/../../includes/header.php";

?>

<style>

/* =========================================================
   HOTEL LUX - STAFF PROFILE
   PREMIUM HRMS PROFILE REDESIGN
========================================================= */

.staff-profile {
    --sp-primary: #6655d9;
    --sp-primary-dark: #5142bd;
    --sp-navy: #191b38;
    --sp-text: #292d46;
    --sp-muted: #858ba2;
    --sp-border: #e9eaf2;
    --sp-soft: #f7f7fc;

    width: 100%;
    max-width: 1550px;
    margin: 0 auto;
    padding: 27px 28px 50px;
    color: var(--sp-text);
    box-sizing: border-box;
}

.staff-profile *,
.staff-profile *::before,
.staff-profile *::after {
    box-sizing: border-box;
}

/* =========================================================
   PAGE HEADING
========================================================= */

.staff-profile .sp-page-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 25px;
}

.staff-profile .sp-heading {
    min-width: 0;
}

.staff-profile .sp-eyebrow {
    display: flex;
    align-items: center;
    gap: 8px;
    color: var(--sp-primary);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.5px;
    text-transform: uppercase;
    margin-bottom: 9px;
}

.staff-profile .sp-page-title {
    margin: 0;
    color: var(--sp-navy);
    font-size: 29px;
    font-weight: 800;
    line-height: 1.3;
    letter-spacing: -.8px;
}

.staff-profile .sp-page-subtitle {
    margin: 6px 0 0;
    color: var(--sp-muted);
    font-size: 12px;
    line-height: 1.7;
}

.staff-profile .sp-header-actions {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-shrink: 0;
}

.staff-profile .sp-btn {
    min-height: 42px;
    padding: 0 16px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    border-radius: 9px;
    font-size: 11px;
    font-weight: 700;
    text-decoration: none;
    white-space: nowrap;
    transition: all .2s ease;
}

.staff-profile .sp-btn-back {
    color: #555c75;
    background: #fff;
    border: 1px solid var(--sp-border);
}

.staff-profile .sp-btn-back:hover {
    color: var(--sp-primary);
    background: #f5f3ff;
    border-color: #dcd6ff;
}

.staff-profile .sp-btn-edit {
    color: #fff;
    background: var(--sp-primary);
    border: 1px solid var(--sp-primary);
    box-shadow: 0 5px 14px rgba(102, 85, 217, .18);
}

.staff-profile .sp-btn-edit:hover {
    color: #fff;
    background: var(--sp-primary-dark);
    transform: translateY(-1px);
}

/* =========================================================
   PROFILE HERO
========================================================= */

.staff-profile .sp-hero {
    position: relative;
    overflow: hidden;
    border-radius: 18px;
    margin-bottom: 21px;
    color: #fff;
    background: linear-gradient(115deg, #191b38 0%, #292450 48%, #5143a5 100%);
    box-shadow: 0 9px 30px rgba(32, 30, 77, .12);
}

.staff-profile .sp-hero::before {
    content: "";
    position: absolute;
    width: 340px;
    height: 340px;
    top: -210px;
    right: 7%;
    border: 1px solid rgba(255,255,255,.12);
    border-radius: 50%;
    box-shadow:
        0 0 0 35px rgba(255,255,255,.025),
        0 0 0 70px rgba(255,255,255,.02);
    pointer-events: none;
}

.staff-profile .sp-hero::after {
    content: "";
    position: absolute;
    width: 230px;
    height: 230px;
    bottom: -180px;
    right: 28%;
    border: 1px solid rgba(255,255,255,.1);
    border-radius: 50%;
    pointer-events: none;
}

.staff-profile .sp-hero-content {
    position: relative;
    z-index: 1;
    padding: 29px 30px 25px;
}

.staff-profile .sp-identity {
    display: flex;
    align-items: center;
    gap: 22px;
    min-width: 0;
}

.staff-profile .sp-avatar {
    width: 108px;
    height: 108px;
    flex: 0 0 108px;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    border: 4px solid rgba(255,255,255,.85);
    border-radius: 19px;
    background: linear-gradient(135deg, #887aff, #5142bd);
    box-shadow: 0 8px 24px rgba(0,0,0,.2);
    color: #fff;
    font-size: 33px;
    font-weight: 800;
    letter-spacing: 1px;
}

.staff-profile .sp-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    object-position: center;
    display: block;
}

.staff-profile .sp-identity-details {
    min-width: 0;
    flex: 1;
}

.staff-profile .sp-staff-name {
    margin: 0;
    color: #fff;
    font-size: clamp(23px, 3vw, 31px);
    font-weight: 800;
    line-height: 1.35;
    letter-spacing: -.7px;
    overflow-wrap: anywhere;
}

.staff-profile .sp-staff-designation {
    margin-top: 7px;
    color: rgba(255,255,255,.83);
    font-size: 13px;
    font-weight: 600;
}

.staff-profile .sp-staff-email {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 11px;
    color: rgba(255,255,255,.72);
    font-size: 11px;
    overflow-wrap: anywhere;
}

.staff-profile .sp-staff-email i {
    color: #c2baff;
}

.staff-profile .sp-hero-badges {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    margin-top: 15px;
}

.staff-profile .sp-hero-badge {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 7px 11px;
    border-radius: 7px;
    color: #eeeaff;
    background: rgba(255,255,255,.12);
    border: 1px solid rgba(255,255,255,.1);
    font-size: 10px;
    font-weight: 700;
}

.staff-profile .sp-status {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 8px 12px;
    border-radius: 30px;
    font-size: 10px;
    font-weight: 800;
    white-space: nowrap;
}

.staff-profile .sp-status-active {
    color: #a7f0ce;
    background: rgba(31, 180, 119, .17);
    border: 1px solid rgba(113, 231, 180, .25);
}

.staff-profile .sp-status-inactive {
    color: #ffc2b6;
    background: rgba(210, 94, 74, .17);
    border: 1px solid rgba(255, 166, 151, .25);
}

.staff-profile .sp-status-dot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: currentColor;
}

/* HERO BOTTOM DETAILS */

.staff-profile .sp-hero-footer {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 24px;
    margin-top: 24px;
    padding-top: 19px;
    border-top: 1px solid rgba(255,255,255,.15);
}

.staff-profile .sp-hero-meta {
    display: flex;
    align-items: center;
    gap: 10px;
    min-width: 0;
}

.staff-profile .sp-meta-icon {
    width: 34px;
    height: 34px;
    flex: 0 0 34px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 9px;
    color: #d0c9ff;
    background: rgba(255,255,255,.11);
    font-size: 12px;
}

.staff-profile .sp-meta-copy {
    min-width: 0;
}

.staff-profile .sp-meta-label {
    display: block;
    margin-bottom: 3px;
    color: rgba(255,255,255,.58);
    font-size: 9px;
    font-weight: 800;
    letter-spacing: .8px;
    text-transform: uppercase;
}

.staff-profile .sp-meta-value {
    display: block;
    color: #fff;
    font-size: 11px;
    font-weight: 700;
    overflow-wrap: anywhere;
}

/* =========================================================
   QUICK STATISTICS
========================================================= */

.staff-profile .sp-stats-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 22px;
}

.staff-profile .sp-stat-card {
    position: relative;
    overflow: hidden;
    min-width: 0;
    padding: 18px;
    background: #fff;
    border: 1px solid var(--sp-border);
    border-radius: 13px;
    box-shadow: 0 4px 16px rgba(25, 30, 65, .035);
    transition: transform .2s ease, box-shadow .2s ease;
}

.staff-profile .sp-stat-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 9px 22px rgba(25, 30, 65, .075);
}

.staff-profile .sp-stat-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 15px;
}

.staff-profile .sp-stat-icon {
    width: 37px;
    height: 37px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 10px;
    font-size: 14px;
}

.staff-profile .sp-stat-icon.purple {
    color: #6857d9;
    background: #f0eeff;
}

.staff-profile .sp-stat-icon.blue {
    color: #3686cb;
    background: #eaf5ff;
}

.staff-profile .sp-stat-icon.green {
    color: #199b70;
    background: #e8f8f1;
}

.staff-profile .sp-stat-icon.orange {
    color: #d58a32;
    background: #fff5e8;
}

.staff-profile .sp-stat-caption {
    color: #a0a4b5;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: .7px;
    text-transform: uppercase;
}

.staff-profile .sp-stat-value {
    display: block;
    color: var(--sp-navy);
    font-size: 17px;
    line-height: 1.4;
    font-weight: 800;
    overflow-wrap: anywhere;
}

.staff-profile .sp-stat-label {
    display: block;
    margin-top: 5px;
    color: var(--sp-muted);
    font-size: 10px;
}

/* =========================================================
   NAVIGATION TABS
========================================================= */

.staff-profile .sp-tabs-wrapper {
    position: sticky;
    top: 0;
    z-index: 20;
    overflow: hidden;
    margin-bottom: 21px;
    background: #fff;
    border: 1px solid var(--sp-border);
    border-radius: 12px;
    box-shadow: 0 4px 15px rgba(25, 30, 65, .04);
}

.staff-profile .sp-tabs {
    display: flex;
    align-items: center;
    gap: 5px;
    padding: 7px;
    overflow-x: auto;
    scrollbar-width: thin;
}

.staff-profile .sp-tab {
    min-height: 39px;
    flex: 0 0 auto;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 0 15px;
    border-radius: 8px;
    color: #777d94;
    font-size: 10px;
    font-weight: 700;
    text-decoration: none;
    white-space: nowrap;
    transition: all .2s ease;
}

.staff-profile .sp-tab:hover {
    color: var(--sp-primary);
    background: #f5f3ff;
}

.staff-profile .sp-tab i {
    font-size: 11px;
}

.staff-profile .sp-tab.sp-tab-active {
    color: #fff;
    background: var(--sp-primary);
    box-shadow: 0 4px 10px rgba(102, 85, 217, .2);
}

/* =========================================================
   MAIN LAYOUT
========================================================= */

.staff-profile .sp-main-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 295px;
    gap: 20px;
    align-items: start;
}

.staff-profile .sp-main-column,
.staff-profile .sp-side-column {
    display: flex;
    flex-direction: column;
    gap: 19px;
    min-width: 0;
}

/* =========================================================
   CONTENT CARDS
========================================================= */

.staff-profile .sp-card {
    min-width: 0;
    padding: 22px;
    background: #fff;
    border: 1px solid var(--sp-border);
    border-radius: 14px;
    box-shadow: 0 4px 17px rgba(25, 30, 65, .035);
    scroll-margin-top: 85px;
}

.staff-profile .sp-card-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 21px;
    padding-bottom: 16px;
    border-bottom: 1px solid #f0f0f5;
}

.staff-profile .sp-card-heading {
    display: flex;
    align-items: center;
    gap: 11px;
    min-width: 0;
}

.staff-profile .sp-section-icon {
    width: 38px;
    height: 38px;
    flex: 0 0 38px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--sp-primary);
    background: #f0efff;
    border-radius: 10px;
    font-size: 13px;
}

.staff-profile .sp-section-title {
    margin: 0;
    color: var(--sp-navy);
    font-size: 14px;
    font-weight: 800;
    line-height: 1.4;
}

.staff-profile .sp-section-description {
    margin: 3px 0 0;
    color: var(--sp-muted);
    font-size: 10px;
    line-height: 1.5;
}

.staff-profile .sp-section-tag {
    padding: 6px 9px;
    border-radius: 6px;
    color: #8275d8;
    background: #f2f0ff;
    font-size: 9px;
    font-weight: 800;
    white-space: nowrap;
}

/* =========================================================
   INFORMATION GRID
========================================================= */

.staff-profile .sp-info-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    column-gap: 25px;
    row-gap: 22px;
}

.staff-profile .sp-info-item {
    min-width: 0;
}

.staff-profile .sp-info-item.sp-full {
    grid-column: 1 / -1;
}

.staff-profile .sp-info-label {
    display: flex;
    align-items: center;
    gap: 7px;
    margin-bottom: 7px;
    color: #9095a9;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: .65px;
    text-transform: uppercase;
}

.staff-profile .sp-info-label i {
    color: #9c91df;
    font-size: 10px;
}

.staff-profile .sp-info-value {
    color: var(--sp-text);
    font-size: 12px;
    line-height: 1.8;
    font-weight: 600;
    overflow-wrap: anywhere;
    white-space: pre-wrap;
}

.staff-profile .sp-info-value.muted {
    color: #a2a6b6;
    font-weight: 500;
}

/* =========================================================
   OVERVIEW CARD
========================================================= */

.staff-profile .sp-overview-highlight {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 11px;
    margin-bottom: 19px;
}

.staff-profile .sp-highlight-box {
    padding: 13px;
    background: #f8f7ff;
    border: 1px solid #eeebff;
    border-radius: 10px;
}

.staff-profile .sp-highlight-label {
    display: block;
    color: #8882ad;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: .5px;
    text-transform: uppercase;
}

.staff-profile .sp-highlight-value {
    display: block;
    margin-top: 7px;
    color: #5142bd;
    font-size: 13px;
    font-weight: 800;
    overflow-wrap: anywhere;
}

.staff-profile .sp-overview-list {
    display: flex;
    flex-direction: column;
}

.staff-profile .sp-overview-row {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    padding: 12px 0;
    border-bottom: 1px solid #f0f0f5;
}

.staff-profile .sp-overview-row:first-child {
    padding-top: 0;
}

.staff-profile .sp-overview-row:last-child {
    padding-bottom: 0;
    border-bottom: 0;
}

.staff-profile .sp-overview-label {
    color: var(--sp-muted);
    font-size: 10px;
    line-height: 1.6;
}

.staff-profile .sp-overview-value {
    color: var(--sp-text);
    font-size: 10px;
    font-weight: 700;
    line-height: 1.6;
    text-align: right;
    overflow-wrap: anywhere;
}

/* =========================================================
   ROLE CARD
========================================================= */

.staff-profile .sp-role-card {
    position: relative;
    overflow: hidden;
    padding: 22px;
    color: #fff;
    background: linear-gradient(145deg, #1b1d3b, #37306e 72%, #5144a9);
    border-radius: 14px;
    box-shadow: 0 7px 20px rgba(39, 35, 94, .13);
}

.staff-profile .sp-role-card::after {
    content: "";
    position: absolute;
    width: 160px;
    height: 160px;
    top: -100px;
    right: -60px;
    border-radius: 50%;
    border: 1px solid rgba(255,255,255,.14);
    box-shadow: 0 0 0 20px rgba(255,255,255,.035);
}

.staff-profile .sp-role-top {
    position: relative;
    z-index: 1;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

.staff-profile .sp-role-icon {
    width: 43px;
    height: 43px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #fff;
    background: rgba(255,255,255,.13);
    border-radius: 11px;
    font-size: 17px;
}

.staff-profile .sp-role-code {
    padding: 6px 10px;
    color: #e8e3ff;
    background: rgba(255,255,255,.13);
    border-radius: 6px;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1px;
}

.staff-profile .sp-role-label {
    position: relative;
    z-index: 1;
    margin: 17px 0 7px;
    color: #fff;
    font-size: 18px;
    font-weight: 800;
    line-height: 1.4;
}

.staff-profile .sp-role-description {
    position: relative;
    z-index: 1;
    margin: 0;
    color: rgba(255,255,255,.74);
    font-size: 10px;
    line-height: 1.8;
}

/* =========================================================
   QUICK ACTION
========================================================= */

.staff-profile .sp-quick-action {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 13px;
    border: 1px solid #e9e5ff;
    border-radius: 10px;
    background: #faf9ff;
    text-decoration: none;
    transition: all .2s ease;
}

.staff-profile .sp-quick-action:hover {
    background: #f1eeff;
    border-color: #d9d2ff;
}

.staff-profile .sp-quick-action-icon {
    width: 35px;
    height: 35px;
    flex: 0 0 35px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--sp-primary);
    background: #eeebff;
    border-radius: 9px;
}

.staff-profile .sp-quick-action-copy {
    min-width: 0;
    flex: 1;
}

.staff-profile .sp-quick-action-title {
    display: block;
    color: var(--sp-navy);
    font-size: 10px;
    font-weight: 800;
}

.staff-profile .sp-quick-action-subtitle {
    display: block;
    margin-top: 3px;
    color: var(--sp-muted);
    font-size: 9px;
}

.staff-profile .sp-quick-action-arrow {
    color: var(--sp-primary);
    font-size: 11px;
}

/* =========================================================
   SECURITY INFORMATION
========================================================= */

.staff-profile .sp-security-box {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 13px;
    background: #f8f7ff;
    border: 1px solid #ebe8ff;
    border-radius: 10px;
}

.staff-profile .sp-security-icon {
    margin-top: 2px;
    color: var(--sp-primary);
    font-size: 14px;
}

.staff-profile .sp-security-text {
    margin: 0;
    color: #686481;
    font-size: 10px;
    line-height: 1.8;
}

/* =========================================================
   NOTES
========================================================= */

.staff-profile .sp-notes {
    padding: 15px;
    color: #626780;
    background: #fafaff;
    border: 1px solid #eeecfa;
    border-radius: 10px;
    font-size: 11px;
    line-height: 1.9;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

/* =========================================================
   RESPONSIVE DESIGN
========================================================= */

@media (max-width: 1150px) {

    .staff-profile .sp-main-grid {
        grid-template-columns: minmax(0, 1fr) 270px;
        gap: 15px;
    }

    .staff-profile .sp-stats-grid {
        gap: 11px;
    }

    .staff-profile .sp-stat-card {
        padding: 15px;
    }

    .staff-profile .sp-card {
        padding: 19px;
    }
}

@media (max-width: 950px) {

    .staff-profile .sp-main-grid {
        grid-template-columns: 1fr;
    }

    .staff-profile .sp-side-column {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        align-items: start;
    }

    .staff-profile .sp-role-card {
        grid-row: span 2;
    }
}

@media (max-width: 700px) {

    .staff-profile {
        padding: 19px 14px 35px;
    }

    .staff-profile .sp-page-header {
        align-items: flex-start;
        flex-direction: column;
    }

    .staff-profile .sp-header-actions {
        width: 100%;
    }

    .staff-profile .sp-header-actions .sp-btn {
        flex: 1;
    }

    .staff-profile .sp-stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .staff-profile .sp-hero-content {
        padding: 23px 19px 19px;
    }

    .staff-profile .sp-identity {
        align-items: flex-start;
        flex-wrap: wrap;
        gap: 13px;
    }

    .staff-profile .sp-avatar {
        width: 84px;
        height: 84px;
        flex-basis: 84px;
        border-radius: 15px;
        font-size: 26px;
    }

    .staff-profile .sp-identity-details {
        flex: 1 1 calc(100% - 100px);
        padding-top: 5px;
    }

    .staff-profile .sp-staff-name {
        font-size: 22px;
    }

    .staff-profile .sp-hero-badges {
        gap: 6px;
    }

    .staff-profile .sp-hero-footer {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 15px;
    }

    .staff-profile .sp-side-column {
        display: flex;
    }
}

@media (max-width: 480px) {

    .staff-profile {
        padding-left: 11px;
        padding-right: 11px;
    }

    .staff-profile .sp-page-title {
        font-size: 24px;
    }

    .staff-profile .sp-stats-grid {
        gap: 9px;
    }

    .staff-profile .sp-stat-card {
        padding: 13px;
    }

    .staff-profile .sp-stat-value {
        font-size: 14px;
    }

    .staff-profile .sp-stat-caption {
        font-size: 8px;
    }

    .staff-profile .sp-hero-footer {
        grid-template-columns: 1fr;
    }

    .staff-profile .sp-info-grid {
        grid-template-columns: 1fr;
        row-gap: 18px;
    }

    .staff-profile .sp-info-item.sp-full {
        grid-column: auto;
    }

    .staff-profile .sp-card {
        padding: 16px;
    }

    .staff-profile .sp-overview-highlight {
        grid-template-columns: 1fr 1fr;
    }

    .staff-profile .sp-tabs {
        gap: 3px;
    }

    .staff-profile .sp-tab {
        padding: 0 11px;
        font-size: 9px;
    }
}

/* =========================================================
   ACCESSIBILITY
========================================================= */

.staff-profile img {
    max-width: 100%;
}

.staff-profile a:focus-visible {
    outline: 3px solid rgba(102, 85, 217, .35);
    outline-offset: 3px;
}

@media (prefers-reduced-motion: reduce) {
    .staff-profile *,
    .staff-profile *::before,
    .staff-profile *::after {
        transition: none !important;
        scroll-behavior: auto !important;
    }
}

/* =========================================================
   PROFESSIONAL EMPLOYEE DETAILS
   ONLY INFORMATION DISPLAY STYLING
========================================================= */

.staff-profile .sp-info-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    column-gap: 32px;
    row-gap: 0;
}

.staff-profile .sp-info-item {
    min-width: 0;
    padding: 16px 0;
    border-bottom: 1px solid #f0f1f6;
}

.staff-profile .sp-info-item:nth-last-child(-n+2) {
    border-bottom: none;
}

.staff-profile .sp-info-item.sp-full {
    grid-column: 1 / -1;
    border-bottom: none;
}

.staff-profile .sp-info-label {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 8px;
    color: #858ba0;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: .35px;
    text-transform: uppercase;
}

.staff-profile .sp-info-label i {
    width: 15px;
    color: #7567d9;
    font-size: 11px;
}

.staff-profile .sp-info-value {
    display: block;
    padding-left: 23px;
    color: #292d46;
    font-size: 13px;
    font-weight: 600;
    line-height: 1.8;
    overflow-wrap: anywhere;
    white-space: pre-wrap;
}

.staff-profile .sp-info-value.muted {
    color: #a0a5b5;
    font-size: 12px;
    font-weight: 500;
}

/* Full-width information such as address */

.staff-profile .sp-info-item.sp-full .sp-info-value {
    padding: 12px 14px;
    background: #f8f8fc;
    border: 1px solid #eeeff5;
    border-radius: 8px;
    color: #444960;
    line-height: 1.9;
}

/* Better spacing inside information cards */

.staff-profile .sp-card .sp-info-grid {
    margin-top: -5px;
}

/* Mobile layout */

@media (max-width: 600px) {

    .staff-profile .sp-info-grid {
        grid-template-columns: 1fr;
    }

    .staff-profile .sp-info-item,
    .staff-profile .sp-info-item:nth-last-child(-n+2) {
        border-bottom: 1px solid #f0f1f6;
    }

    .staff-profile .sp-info-item:last-child {
        border-bottom: none;
    }

    .staff-profile .sp-info-item.sp-full {
        border-bottom: none;
    }

    .staff-profile .sp-info-value {
        padding-left: 23px;
    }

}

</style>

<div class="staff-profile">

    <!-- =====================================================
         PAGE HEADER
    ====================================================== -->

    <div class="sp-page-header">

        <div class="sp-heading">

            <div class="sp-eyebrow">
                <i class="fas fa-users"></i>
                PEOPLE MANAGEMENT / STAFF RECORD
            </div>

            <h1 class="sp-page-title">Employee Profile</h1>

            <p class="sp-page-subtitle">
                Complete employee information, professional details and account overview.
            </p>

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

    <!-- =====================================================
         PROFILE HERO
    ====================================================== -->

    <section class="sp-hero">

        <div class="sp-hero-content">

            <div class="sp-identity">

                <div class="sp-avatar">

                    <?php if ($profilePhotoUrl !== ''): ?>

                        <img
                            src="<?= $escape($profilePhotoUrl) ?>"
                            alt="<?= $escape($staffName) ?> profile photo"
                            onerror="this.remove(); this.parentElement.textContent = <?= json_encode($initials) ?>;"
                        >

                    <?php else: ?>

                        <?= $escape($initials) ?>

                    <?php endif; ?>

                </div>

                <div class="sp-identity-details">

                    <h2 class="sp-staff-name">
                        <?= $escape($staffName) ?>
                    </h2>

                    <div class="sp-staff-designation">
                        <?= $escape($designationLabel) ?>
                    </div>

                    <div class="sp-staff-email">
                        <i class="fas fa-envelope"></i>
                        <span><?= $display($staff['email']) ?></span>
                    </div>

                    <div class="sp-hero-badges">

                        <span class="sp-hero-badge">
                            <i class="fas fa-building"></i>
                            <?= $escape($departmentLabel) ?>
                        </span>

                        <span class="sp-hero-badge">
                            <i class="fas fa-user-tag"></i>
                            <?= $escape($roleInfo['label']) ?>
                        </span>

                    </div>

                </div>

                <span class="sp-status <?= $isActive ? 'sp-status-active' : 'sp-status-inactive' ?>">
                    <span class="sp-status-dot"></span>
                    <?= $isActive ? 'Active Account' : 'Inactive Account' ?>
                </span>

            </div>

            <div class="sp-hero-footer">

                <div class="sp-hero-meta">

                    <div class="sp-meta-icon">
                        <i class="fas fa-id-badge"></i>
                    </div>

                    <div class="sp-meta-copy">
                        <span class="sp-meta-label">Staff ID</span>
                        <span class="sp-meta-value">
                            <?= $display($staff['staff_id']) ?>
                        </span>
                    </div>

                </div>

                <div class="sp-hero-meta">

                    <div class="sp-meta-icon">
                        <i class="fas fa-calendar-check"></i>
                    </div>

                    <div class="sp-meta-copy">
                        <span class="sp-meta-label">Joining Date</span>
                        <span class="sp-meta-value">
                            <?= $escape($formatDate($joiningDate)) ?>
                        </span>
                    </div>

                </div>

                <div class="sp-hero-meta">

                    <div class="sp-meta-icon">
                        <i class="fas fa-briefcase"></i>
                    </div>

                    <div class="sp-meta-copy">
                        <span class="sp-meta-label">Employment Type</span>
                        <span class="sp-meta-value">
                            <?= $display($staff['employment_type']) ?>
                        </span>
                    </div>

                </div>

            </div>

        </div>

    </section>

    <!-- =====================================================
         QUICK STATISTICS
    ====================================================== -->

    <section class="sp-stats-grid">

        <div class="sp-stat-card">

            <div class="sp-stat-top">
                <div class="sp-stat-icon purple">
                    <i class="fas fa-building"></i>
                </div>

                <span class="sp-stat-caption">Department</span>
            </div>

            <span class="sp-stat-value">
                <?= $escape($departmentLabel) ?>
            </span>

            <span class="sp-stat-label">
                Assigned department
            </span>

        </div>

        <div class="sp-stat-card">

            <div class="sp-stat-top">
                <div class="sp-stat-icon blue">
                    <i class="fas fa-calendar-alt"></i>
                </div>

                <span class="sp-stat-caption">Joining Date</span>
            </div>

            <span class="sp-stat-value">
                <?= $escape($formatDate($joiningDate)) ?>
            </span>

            <span class="sp-stat-label">
                Employment start date
            </span>

        </div>

        <div class="sp-stat-card">

            <div class="sp-stat-top">
                <div class="sp-stat-icon green">
                    <i class="fas fa-chart-line"></i>
                </div>

                <span class="sp-stat-caption">Experience</span>
            </div>

            <span class="sp-stat-value">
                <?= $escape($experienceValue) ?>
            </span>

            <span class="sp-stat-label">
                <?= $experienceValue === '—' ? 'Experience not provided' : 'Years of experience' ?>
            </span>

        </div>

        <div class="sp-stat-card">

            <div class="sp-stat-top">
                <div class="sp-stat-icon orange">
                    <i class="fas fa-file-contract"></i>
                </div>

                <span class="sp-stat-caption">Employment</span>
            </div>

            <span class="sp-stat-value">
                <?= $display($staff['employment_type']) ?>
            </span>

            <span class="sp-stat-label">
                Employment category
            </span>

        </div>

    </section>

    <!-- =====================================================
         PROFILE NAVIGATION
    ====================================================== -->

    <nav class="sp-tabs-wrapper" aria-label="Staff profile sections">

        <div class="sp-tabs">

            <a href="#overview" class="sp-tab sp-tab-active">
                <i class="fas fa-th-large"></i>
                Overview
            </a>

            <a href="#personal" class="sp-tab">
                <i class="fas fa-user"></i>
                Personal
            </a>

            <a href="#employment" class="sp-tab">
                <i class="fas fa-briefcase"></i>
                Employment
            </a>

            <a href="#professional" class="sp-tab">
                <i class="fas fa-graduation-cap"></i>
                Professional
            </a>

            <a href="#emergency" class="sp-tab">
                <i class="fas fa-phone-alt"></i>
                Emergency
            </a>

        </div>

    </nav>

    <!-- =====================================================
         MAIN CONTENT
    ====================================================== -->

    <div class="sp-main-grid">

        <main class="sp-main-column">

            <!-- OVERVIEW -->

            <section class="sp-card" id="overview">

                <div class="sp-card-header">

                    <div class="sp-card-heading">

                        <div class="sp-section-icon">
                            <i class="fas fa-th-large"></i>
                        </div>

                        <div>
                            <h3 class="sp-section-title">Employee Overview</h3>

                            <p class="sp-section-description">
                                Quick summary of the employee's current profile
                            </p>
                        </div>

                    </div>

                    <span class="sp-section-tag">PROFILE SUMMARY</span>

                </div>

                <div class="sp-overview-highlight">

                    <div class="sp-highlight-box">

                        <span class="sp-highlight-label">
                            Employee Designation
                        </span>

                        <span class="sp-highlight-value">
                            <?= $escape($designationLabel) ?>
                        </span>

                    </div>

                    <div class="sp-highlight-box">

                        <span class="sp-highlight-label">
                            Account Role
                        </span>

                        <span class="sp-highlight-value">
                            <?= $escape($roleInfo['label']) ?>
                        </span>

                    </div>

                </div>

                <div class="sp-info-grid">

                    <div class="sp-info-item">

                        <div class="sp-info-label">
                            <i class="fas fa-user"></i>
                            Employee Name
                        </div>

                        <div class="sp-info-value">
                            <?= $escape($staffName) ?>
                        </div>

                    </div>

                    <div class="sp-info-item">

                        <div class="sp-info-label">
                            <i class="fas fa-id-badge"></i>
                            Staff ID
                        </div>

                        <div class="sp-info-value">
                            <?= $display($staff['staff_id']) ?>
                        </div>

                    </div>

                    <div class="sp-info-item">

                        <div class="sp-info-label">
                            <i class="fas fa-envelope"></i>
                            Email Address
                        </div>

                        <div class="sp-info-value">
                            <?= $display($staff['email']) ?>
                        </div>

                    </div>

                    <div class="sp-info-item">

                        <div class="sp-info-label">
                            <i class="fas fa-phone"></i>
                            Phone Number
                        </div>

                        <div class="sp-info-value">
                            <?= $display($staff['phone']) ?>
                        </div>

                    </div>

                </div>

            </section>

            <!-- PERSONAL INFORMATION -->

            <section class="sp-card" id="personal">

                <div class="sp-card-header">

                    <div class="sp-card-heading">

                        <div class="sp-section-icon">
                            <i class="fas fa-user"></i>
                        </div>

                        <div>
                            <h3 class="sp-section-title">Personal Information</h3>

                            <p class="sp-section-description">
                                Personal identity and contact information
                            </p>
                        </div>

                    </div>

                    <span class="sp-section-tag">PERSONAL</span>

                </div>

                <div class="sp-info-grid">

                    <div class="sp-info-item">

                        <div class="sp-info-label">
                            <i class="fas fa-user"></i>
                            Full Name
                        </div>

                        <div class="sp-info-value">
                            <?= $escape($staffName) ?>
                        </div>

                    </div>

                    <div class="sp-info-item">

                        <div class="sp-info-label">
                            <i class="fas fa-envelope"></i>
                            Email Address
                        </div>

                        <div class="sp-info-value">
                            <?= $display($staff['email']) ?>
                        </div>

                    </div>

                    <div class="sp-info-item">

                        <div class="sp-info-label">
                            <i class="fas fa-phone"></i>
                            Phone Number
                        </div>

                        <div class="sp-info-value">
                            <?= $display($staff['phone']) ?>
                        </div>

                    </div>

                    <div class="sp-info-item">

                        <div class="sp-info-label">
                            <i class="fas fa-mobile-alt"></i>
                            Alternate Phone
                        </div>

                        <div class="sp-info-value">
                            <?= $display($staff['alternate_phone']) ?>
                        </div>

                    </div>

                    <div class="sp-info-item">

                        <div class="sp-info-label">
                            <i class="fas fa-venus-mars"></i>
                            Gender
                        </div>

                        <div class="sp-info-value">
                            <?= $display($staff['gender']) ?>
                        </div>

                    </div>

                    <div class="sp-info-item">

                        <div class="sp-info-label">
                            <i class="fas fa-birthday-cake"></i>
                            Date of Birth
                        </div>

                        <div class="sp-info-value">
                            <?= $escape($formatDate($staff['date_of_birth'])) ?>
                        </div>

                    </div>

                    <div class="sp-info-item sp-full">

                        <div class="sp-info-label">
                            <i class="fas fa-map-marker-alt"></i>
                            Residential Address
                        </div>

                        <div class="sp-info-value">
                            <?= $display($staff['address']) ?>
                        </div>

                    </div>

                </div>

            </section>

            <!-- EMPLOYMENT INFORMATION -->

            <section class="sp-card" id="employment">

                <div class="sp-card-header">

                    <div class="sp-card-heading">

                        <div class="sp-section-icon">
                            <i class="fas fa-building"></i>
                        </div>

                        <div>
                            <h3 class="sp-section-title">Employment Information</h3>

                            <p class="sp-section-description">
                                Department, designation and workplace details
                            </p>
                        </div>

                    </div>

                    <span class="sp-section-tag">EMPLOYMENT</span>

                </div>

                <div class="sp-info-grid">

                    <div class="sp-info-item">

                        <div class="sp-info-label">
                            <i class="fas fa-sitemap"></i>
                            Department
                        </div>

                        <div class="sp-info-value">
                            <?= $display($staff['department']) ?>
                        </div>

                    </div>

                    <div class="sp-info-item">

                        <div class="sp-info-label">
                            <i class="fas fa-briefcase"></i>
                            Designation
                        </div>

                        <div class="sp-info-value">
                            <?= $display($staff['designation']) ?>
                        </div>

                    </div>

                    <div class="sp-info-item">

                        <div class="sp-info-label">
                            <i class="fas fa-file-contract"></i>
                            Employment Type
                        </div>

                        <div class="sp-info-value">
                            <?= $display($staff['employment_type']) ?>
                        </div>

                    </div>

                    <div class="sp-info-item">

                        <div class="sp-info-label">
                            <i class="fas fa-calendar-alt"></i>
                            Joining Date
                        </div>

                        <div class="sp-info-value">
                            <?= $escape($formatDate($joiningDate)) ?>
                        </div>

                    </div>

                    <div class="sp-info-item">

                        <div class="sp-info-label">
                            <i class="fas fa-user-tie"></i>
                            Reporting Manager
                        </div>

                        <div class="sp-info-value">
                            <?= $display($staff['reporting_manager']) ?>
                        </div>

                    </div>

                    <div class="sp-info-item">

                        <div class="sp-info-label">
                            <i class="fas fa-clock"></i>
                            Work Shift
                        </div>

                        <div class="sp-info-value">
                            <?= $display($staff['work_shift']) ?>
                        </div>

                    </div>

                    <div class="sp-info-item">

                        <div class="sp-info-label">
                            <i class="fas fa-map-pin"></i>
                            Work Location
                        </div>

                        <div class="sp-info-value">
                            <?= $display($staff['work_location']) ?>
                        </div>

                    </div>

                </div>

            </section>

            <!-- PROFESSIONAL INFORMATION -->

            <section class="sp-card" id="professional">

                <div class="sp-card-header">

                    <div class="sp-card-heading">

                        <div class="sp-section-icon">
                            <i class="fas fa-graduation-cap"></i>
                        </div>

                        <div>
                            <h3 class="sp-section-title">Professional Information</h3>

                            <p class="sp-section-description">
                                Education, previous employment and professional capabilities
                            </p>
                        </div>

                    </div>

                    <span class="sp-section-tag">PROFESSIONAL</span>

                </div>

                <div class="sp-info-grid">

                    <div class="sp-info-item">

                        <div class="sp-info-label">
                            <i class="fas fa-user-graduate"></i>
                            Education
                        </div>

                        <div class="sp-info-value">
                            <?= $display($staff['education']) ?>
                        </div>

                    </div>

                    <div class="sp-info-item">

                        <div class="sp-info-label">
                            <i class="fas fa-chart-line"></i>
                            Experience
                        </div>

                        <div class="sp-info-value">
                            <?= $escape($experience) ?>
                        </div>

                    </div>

                    <div class="sp-info-item">

                        <div class="sp-info-label">
                            <i class="fas fa-building"></i>
                            Previous Employer
                        </div>

                        <div class="sp-info-value">
                            <?= $display($staff['previous_employer']) ?>
                        </div>

                    </div>

                    <div class="sp-info-item">

                        <div class="sp-info-label">
                            <i class="fas fa-certificate"></i>
                            Certifications
                        </div>

                        <div class="sp-info-value">
                            <?= $display($staff['certifications']) ?>
                        </div>

                    </div>

                    <div class="sp-info-item">

                        <div class="sp-info-label">
                            <i class="fas fa-tools"></i>
                            Skills
                        </div>

                        <div class="sp-info-value">
                            <?= $display($staff['skills']) ?>
                        </div>

                    </div>

                    <div class="sp-info-item">

                        <div class="sp-info-label">
                            <i class="fas fa-language"></i>
                            Languages
                        </div>

                        <div class="sp-info-value">
                            <?= $display($staff['languages']) ?>
                        </div>

                    </div>

                </div>

            </section>

            <!-- EMERGENCY CONTACT -->

            <section class="sp-card" id="emergency">

                <div class="sp-card-header">

                    <div class="sp-card-heading">

                        <div class="sp-section-icon">
                            <i class="fas fa-phone-alt"></i>
                        </div>

                        <div>
                            <h3 class="sp-section-title">Emergency Contact</h3>

                            <p class="sp-section-description">
                                Emergency contact person and communication details
                            </p>
                        </div>

                    </div>

                    <span class="sp-section-tag">EMERGENCY</span>

                </div>

                <div class="sp-info-grid">

                    <div class="sp-info-item">

                        <div class="sp-info-label">
                            <i class="fas fa-user"></i>
                            Contact Person
                        </div>

                        <div class="sp-info-value">
                            <?= $display($staff['emergency_contact_name']) ?>
                        </div>

                    </div>

                    <div class="sp-info-item">

                        <div class="sp-info-label">
                            <i class="fas fa-phone"></i>
                            Contact Number
                        </div>

                        <div class="sp-info-value">
                            <?= $display($staff['emergency_contact_phone']) ?>
                        </div>

                    </div>

                </div>

            </section>

            <!-- INTERNAL NOTES -->

            <?php if (trim((string)($staff['notes'] ?? '')) !== ''): ?>

                <section class="sp-card" id="notes">

                    <div class="sp-card-header">

                        <div class="sp-card-heading">

                            <div class="sp-section-icon">
                                <i class="fas fa-sticky-note"></i>
                            </div>

                            <div>
                                <h3 class="sp-section-title">Internal Notes</h3>

                                <p class="sp-section-description">
                                    Additional information about this employee
                                </p>
                            </div>

                        </div>

                        <span class="sp-section-tag">PRIVATE NOTES</span>

                    </div>

                    <div class="sp-notes">
                        <?= $escape($staff['notes']) ?>
                    </div>

                </section>

            <?php endif; ?>

        </main>

        <!-- =================================================
             RIGHT SIDEBAR
        ================================================== -->

        <aside class="sp-side-column">

            <!-- ROLE INFORMATION -->

            <section class="sp-role-card">

                <div class="sp-role-top">

                    <div class="sp-role-icon">
                        <i class="fas <?= $escape($roleInfo['icon']) ?>"></i>
                    </div>

                    <span class="sp-role-code">
                        <?= $escape($roleInfo['code']) ?>
                    </span>

                </div>

                <h3 class="sp-role-label">
                    <?= $escape($roleInfo['label']) ?>
                </h3>

                <p class="sp-role-description">
                    <?= $escape($roleInfo['description']) ?>
                </p>

            </section>

            <!-- ACCOUNT OVERVIEW -->

            <section class="sp-card">

                <div class="sp-card-header">

                    <div class="sp-card-heading">

                        <div class="sp-section-icon">
                            <i class="fas fa-chart-pie"></i>
                        </div>

                        <div>
                            <h3 class="sp-section-title">Account Overview</h3>

                            <p class="sp-section-description">
                                Account and registration summary
                            </p>
                        </div>

                    </div>

                </div>

                <div class="sp-overview-list">

                    <div class="sp-overview-row">

                        <span class="sp-overview-label">
                            Account ID
                        </span>

                        <span class="sp-overview-value">
                            #<?= (int)$staff['id'] ?>
                        </span>

                    </div>

                    <div class="sp-overview-row">

                        <span class="sp-overview-label">
                            Staff ID
                        </span>

                        <span class="sp-overview-value">
                            <?= $display($staff['staff_id']) ?>
                        </span>

                    </div>

                    <div class="sp-overview-row">

                        <span class="sp-overview-label">
                            Account Role
                        </span>

                        <span class="sp-overview-value">
                            <?= $escape($roleInfo['label']) ?>
                        </span>

                    </div>

                    <div class="sp-overview-row">

                        <span class="sp-overview-label">
                            Account Status
                        </span>

                        <span
                            class="sp-overview-value"
                            style="color: <?= $isActive ? '#16875d' : '#b45b48' ?>;"
                        >
                            <?= $isActive ? 'Active' : 'Inactive' ?>
                        </span>

                    </div>

                    <div class="sp-overview-row">

                        <span class="sp-overview-label">
                            Created On
                        </span>

                        <span class="sp-overview-value">
                            <?= $escape($formatDate($staff['created_at'])) ?>
                        </span>

                    </div>

                    <div class="sp-overview-row">

                        <span class="sp-overview-label">
                            Joining Date
                        </span>

                        <span class="sp-overview-value">
                            <?= $escape($formatDate($joiningDate)) ?>
                        </span>

                    </div>

                </div>

            </section>

            <!-- QUICK ACTION -->

            <section class="sp-card">

                <div class="sp-card-header">

                    <div class="sp-card-heading">

                        <div class="sp-section-icon">
                            <i class="fas fa-bolt"></i>
                        </div>

                        <div>
                            <h3 class="sp-section-title">Quick Actions</h3>

                            <p class="sp-section-description">
                                Manage employee information
                            </p>
                        </div>

                    </div>

                </div>

                <a
                    href="edit.php?id=<?= (int)$staff['id'] ?>"
                    class="sp-quick-action"
                >

                    <div class="sp-quick-action-icon">
                        <i class="fas fa-user-edit"></i>
                    </div>

                    <div class="sp-quick-action-copy">

                        <span class="sp-quick-action-title">
                            Edit Employee Profile
                        </span>

                        <span class="sp-quick-action-subtitle">
                            Update staff information
                        </span>

                    </div>

                    <i class="fas fa-chevron-right sp-quick-action-arrow"></i>

                </a>

            </section>

            <!-- SECURITY INFORMATION -->

            <section class="sp-card">

                <div class="sp-card-header">

                    <div class="sp-card-heading">

                        <div class="sp-section-icon">
                            <i class="fas fa-shield-alt"></i>
                        </div>

                        <div>
                            <h3 class="sp-section-title">Security Information</h3>

                            <p class="sp-section-description">
                                Account access and security
                            </p>
                        </div>

                    </div>

                </div>

                <div class="sp-security-box">

                    <div class="sp-security-icon">
                        <i class="fas fa-lock"></i>
                    </div>

                    <p class="sp-security-text">
                        Staff account information is managed securely through the HotelLux administration system.
                        Only authorized administrators can modify staff details and account settings.
                    </p>

                </div>

            </section>

        </aside>

    </div>

</div>

<?php require_once __DIR__ . "/../../includes/footer.php"; ?>
