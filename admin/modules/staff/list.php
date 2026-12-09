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

/* =====================================================
   HELPERS
===================================================== */

$escape = static function ($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
};

/* =====================================================
   ROLE LABELS
===================================================== */

$roles = [
    // Hotel administration roles
    'admin'                  => 'Administrator',
    'manager'                => 'Manager',
    'receptionist'           => 'Receptionist',
    'housekeeping'            => 'Housekeeping',
    'accountant'              => 'Accountant',

    // Restaurant management roles
    'restaurant_manager'      => 'Restaurant Manager',
    'restaurant_supervisor'   => 'Restaurant Supervisor',
    'cashier'                 => 'Cashier',
    'waiter'                  => 'Waiter',
    'chef'                    => 'Chef'
];

/* =====================================================
   FILTERS
===================================================== */

$search = trim((string)($_GET['search'] ?? ''));
$roleFilter = (string)($_GET['role'] ?? '');
$statusFilter = (string)($_GET['status'] ?? '');

if (!array_key_exists($roleFilter, $roles)) {
    $roleFilter = '';
}

if (!in_array($statusFilter, ['active', 'inactive'], true)) {
    $statusFilter = '';
}

/* =====================================================
   BUILD QUERY
===================================================== */

$where = [];
$params = [];
$types = '';

if ($search !== '') {
    $where[] = "(a.name LIKE ? OR a.email LIKE ? OR a.staff_id LIKE ?)";

    $term = "%{$search}%";

    $params[] = $term;
    $params[] = $term;
    $params[] = $term;

    $types .= 'sss';
}

if ($roleFilter !== '') {
    $where[] = "a.role = ?";
    $params[] = $roleFilter;
    $types .= 's';
}

if ($statusFilter !== '') {
    $where[] = "a.status = ?";
    $params[] = $statusFilter;
    $types .= 's';
}

/* =====================================================
   FETCH STAFF + PROFILE PHOTO
===================================================== */

$sql = "
    SELECT
        a.id,
        a.staff_id,
        a.name,
        a.email,
        a.role,
        a.status,
        a.created_at,
        p.profile_photo
    FROM admins a
    LEFT JOIN staff_profiles p
        ON p.admin_id = a.id
";

if (!empty($where)) {
    $sql .= " WHERE " . implode(" AND ", $where);
}

$sql .= " ORDER BY a.id DESC";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    error_log("Staff query error: " . $conn->error);
    die("Unable to load staff records.");
}

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

if (!$stmt->execute()) {
    error_log("Staff execution error: " . $stmt->error);
    die("Unable to load staff records.");
}

$result = $stmt->get_result();
$staffMembers = $result->fetch_all(MYSQLI_ASSOC);

$stmt->close();

/* =====================================================
   SUMMARY
===================================================== */

$summary = [
    'total' => 0,
    'active' => 0,
    'inactive' => 0
];

$countResult = $conn->query("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status = 'active'), 0) AS active,
        COALESCE(SUM(status = 'inactive'), 0) AS inactive
    FROM admins
");

if ($countResult) {
    $summary = $countResult->fetch_assoc();
}

/* =====================================================
   PROJECT ROOT
===================================================== */

$projectRoot = realpath(__DIR__ . '/../../../');

/* =====================================================
   STAFF PHOTO RESOLVER
===================================================== */

$resolveStaffPhoto = static function ($photoPath) use ($projectRoot): array {

    $photoPath = trim((string)($photoPath ?? ''));

    if ($photoPath === '' || $projectRoot === false) {
        return ['url' => '', 'version' => ''];
    }

    $photoPath = str_replace('\\', '/', $photoPath);
    $photoPath = ltrim($photoPath, '/');

    if (
        strpos($photoPath, 'uploads/staff/') !== 0 ||
        strpos($photoPath, '..') !== false
    ) {
        return ['url' => '', 'version' => ''];
    }

    $fileName = basename($photoPath);

    if ($fileName === '' || $fileName === '.' || $fileName === '..') {
        return ['url' => '', 'version' => ''];
    }

    $adminPhotoPath = $projectRoot
        . DIRECTORY_SEPARATOR . 'admin'
        . DIRECTORY_SEPARATOR . 'uploads'
        . DIRECTORY_SEPARATOR . 'staff'
        . DIRECTORY_SEPARATOR . $fileName;

    $rootPhotoPath = $projectRoot
        . DIRECTORY_SEPARATOR . 'uploads'
        . DIRECTORY_SEPARATOR . 'staff'
        . DIRECTORY_SEPARATOR . $fileName;

    if (is_file($adminPhotoPath)) {
        return [
            'url' => '/hotel-booking/admin/uploads/staff/' . rawurlencode($fileName),
            'version' => (string)filemtime($adminPhotoPath)
        ];
    }

    if (is_file($rootPhotoPath)) {
        return [
            'url' => '/hotel-booking/uploads/staff/' . rawurlencode($fileName),
            'version' => (string)filemtime($rootPhotoPath)
        ];
    }

    return ['url' => '', 'version' => ''];
};

/* =====================================================
   PREPARE STAFF DISPLAY DATA
===================================================== */

foreach ($staffMembers as &$staff) {

    $name = trim((string)($staff['name'] ?? ''));
    $nameParts = preg_split('/\s+/', $name) ?: [];
    $initials = '';

    foreach (array_slice($nameParts, 0, 2) as $part) {
        if ($part !== '') {
            $initials .= strtoupper(substr($part, 0, 1));
        }
    }

    $staff['initials'] = $initials !== '' ? $initials : '?';

    $staff['role_label'] = $roles[$staff['role']]
        ?? ucfirst((string)$staff['role']);

    $staff['safe_status'] = in_array(
        $staff['status'],
        ['active', 'inactive'],
        true
    ) ? $staff['status'] : 'inactive';

    $staff['joined_date'] = !empty($staff['created_at'])
        ? date('d M Y', strtotime($staff['created_at']))
        : '—';

    $staff['photo_data'] = $resolveStaffPhoto(
        $staff['profile_photo'] ?? ''
    );
}

unset($staff);

require_once __DIR__ . "/../../includes/header.php";

?>

<style>

/* =====================================================
   GLOBAL
===================================================== */

.staff-page,
.staff-page * {
    box-sizing: border-box;
}

.staff-page {
    --staff-primary: #6754c8;
    --staff-primary-dark: #5140ad;
    --staff-navy: #202943;
    --staff-muted: #8490a4;
    --staff-border: #e9edf3;

    width: 100%;
    min-width: 0;
    padding: 12px 6px 35px;
    color: var(--staff-navy);
    font-family: 'DM Sans', sans-serif;
}

.staff-layout {
    width: 100%;
    max-width: 1550px;
    margin: 0 auto;
    min-width: 0;
}

/* =====================================================
   HEADER
===================================================== */

.staff-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 22px;
    margin-bottom: 28px;
}

.staff-heading {
    min-width: 0;
}

.staff-eyebrow {
    display: flex;
    align-items: center;
    gap: 7px;
    margin-bottom: 9px;
    color: var(--staff-primary);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.5px;
    text-transform: uppercase;
}

.staff-heading h1 {
    margin: 0;
    color: #1e2941;
    font-size: clamp(25px, 3vw, 31px);
    line-height: 1.2;
    font-weight: 850;
    letter-spacing: -1px;
}

.staff-heading p {
    margin: 9px 0 0;
    color: #8490a4;
    font-size: 12px;
    line-height: 1.7;
}

.staff-header-actions {
    display: flex;
    align-items: center;
    gap: 10px;
}

.staff-primary-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    min-height: 45px;
    padding: 0 19px;
    background: linear-gradient(135deg, #7462d6, #5c49bd);
    color: #fff;
    border: 1px solid #6654c8;
    border-radius: 10px;
    text-decoration: none;
    font-size: 12px;
    font-weight: 750;
    box-shadow: 0 7px 17px rgba(101, 85, 199, .19);
    transition: .2s ease;
    white-space: nowrap;
}

.staff-primary-btn:hover {
    background: linear-gradient(135deg, #6653c7, #4f3da9);
    color: #fff;
    transform: translateY(-2px);
}

/* =====================================================
   SUMMARY
===================================================== */

.staff-summary {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 17px;
    margin-bottom: 25px;
}

.staff-summary-card {
    position: relative;
    display: flex;
    align-items: center;
    gap: 16px;
    min-width: 0;
    padding: 22px;
    overflow: hidden;
    background: #fff;
    border: 1px solid var(--staff-border);
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(30, 41, 65, .025);
    transition: .22s ease;
}

.staff-summary-card:hover {
    transform: translateY(-3px);
    border-color: #dcd5fa;
    box-shadow: 0 12px 25px rgba(30, 41, 65, .065);
}

.staff-summary-icon {
    width: 49px;
    height: 49px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 14px;
    font-size: 17px;
}

.staff-summary-icon.total {
    background: #f0edff;
    color: #6754c8;
}

.staff-summary-icon.active {
    background: #e9f7ef;
    color: #258553;
}

.staff-summary-icon.inactive {
    background: #fff4e8;
    color: #bd7b2c;
}

.staff-summary-content {
    min-width: 0;
}

.staff-summary-label {
    margin-bottom: 8px;
    color: #8994a7;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: .65px;
    text-transform: uppercase;
}

.staff-summary-number {
    color: #202943;
    font-size: 29px;
    line-height: 1;
    font-weight: 850;
}

/* =====================================================
   DIRECTORY
===================================================== */

.staff-directory {
    min-width: 0;
    background: #fff;
    border: 1px solid var(--staff-border);
    border-radius: 16px;
    box-shadow: 0 5px 22px rgba(30, 41, 65, .035);
}

.staff-directory-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    padding: 24px 25px;
    border-bottom: 1px solid #edf0f5;
}

.staff-directory-title {
    min-width: 0;
}

.staff-directory-heading h2 {
    margin: 0;
    color: #202943;
    font-size: 16px;
    font-weight: 850;
}

.staff-directory-heading p {
    margin: 7px 0 0;
    color: #929caf;
    font-size: 11px;
    line-height: 1.6;
}

.staff-directory-count {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 9px 13px;
    background: #f5f3ff;
    border: 1px solid #e8e3ff;
    border-radius: 8px;
    color: #6654c4;
    font-size: 10px;
    font-weight: 850;
    white-space: nowrap;
}

/* =====================================================
   FILTER BAR
===================================================== */

.staff-filter-form {
    display: grid;
    grid-template-columns: minmax(200px, 1fr) 190px 170px auto auto;
    gap: 10px;
    align-items: center;
    padding: 18px 25px;
    background: #fff;
    border-bottom: 1px solid #edf0f5;
}

.staff-search-box {
    position: relative;
    min-width: 0;
}

.staff-search-box > i {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: #9aa4b5;
    font-size: 12px;
    pointer-events: none;
}

.staff-filter-form input {
    width: 100%;
    height: 45px;
    padding: 0 13px;
    background: #fff;
    border: 1px solid #e3e7ef;
    border-radius: 9px;
    outline: none;
    color: #39445a;
    font-family: inherit;
    font-size: 11px;
    font-weight: 550;
    transition: border-color .2s, box-shadow .2s;
}

.staff-filter-form .staff-search-box input {
    padding-left: 39px;
}

.staff-filter-form input::placeholder {
    color: #a0a9b8;
}

.staff-filter-form input:focus {
    border-color: #8879d7;
    box-shadow: 0 0 0 3px rgba(103, 84, 200, .09);
}

/* =====================================================
   CUSTOM DROPDOWNS
===================================================== */

.staff-custom-select {
    position: relative;
    min-width: 0;
    width: 100%;
}

.staff-select-trigger {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    width: 100%;
    height: 45px;
    padding: 0 13px;
    background: #fff;
    border: 1px solid #e3e7ef;
    border-radius: 9px;
    color: #39445a;
    font-family: inherit;
    font-size: 11px;
    font-weight: 600;
    text-align: left;
    cursor: pointer;
    transition: border-color .2s, box-shadow .2s;
}

.staff-select-trigger:hover,
.staff-select-trigger[aria-expanded="true"] {
    border-color: #8879d7;
    box-shadow: 0 0 0 3px rgba(103, 84, 200, .08);
}

.staff-select-trigger .select-label {
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
}

.staff-select-trigger .select-arrow {
    flex-shrink: 0;
    color: #929caf;
    font-size: 10px;
    transition: transform .2s ease;
}

.staff-select-trigger[aria-expanded="true"] .select-arrow {
    transform: rotate(180deg);
}

.staff-select-menu {
    position: fixed;
    z-index: 999999;
    display: none;
    min-width: 150px;
    max-height: 280px;
    overflow-y: auto;
    padding: 6px;
    background: #fff;
    border: 1px solid #e7eaf1;
    border-radius: 11px;
    box-shadow: 0 14px 38px rgba(25, 35, 58, .17);
    scrollbar-width: thin;
    scrollbar-color: #d7d2ee transparent;
    overscroll-behavior: contain;
}

.staff-select-menu.is-open {
    display: block;
    animation: staffMenuIn .15s ease;
}

@keyframes staffMenuIn {
    from {
        opacity: 0;
        transform: translateY(4px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.staff-select-option {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    width: 100%;
    min-height: 39px;
    padding: 9px 11px;
    border: 0;
    border-radius: 7px;
    background: transparent;
    color: #59647a;
    font-family: inherit;
    font-size: 11px;
    font-weight: 600;
    text-align: left;
    cursor: pointer;
    transition: background .15s, color .15s;
}

.staff-select-option:hover {
    background: #f5f3ff;
    color: #5f4ebd;
}

.staff-select-option.is-selected {
    background: #f0edff;
    color: #5f4ebd;
    font-weight: 800;
}

.staff-select-option i {
    font-size: 10px;
}

.staff-native-select {
    position: absolute !important;
    width: 1px !important;
    height: 1px !important;
    opacity: 0 !important;
    pointer-events: none !important;
    overflow: hidden !important;
}

.staff-filter-button,
.staff-reset-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 45px;
    padding: 0 15px;
    border-radius: 9px;
    font-family: inherit;
    font-size: 11px;
    font-weight: 800;
    text-decoration: none;
    cursor: pointer;
    white-space: nowrap;
    transition: .2s ease;
}

.staff-filter-button {
    border: 1px solid #29334b;
    background: #29334b;
    color: #fff;
}

.staff-filter-button:hover {
    background: #19233a;
    border-color: #19233a;
}

.staff-reset-button {
    border: 1px solid #e3e7ef;
    background: #fff;
    color: #68758b;
}

.staff-reset-button:hover {
    background: #f7f8fb;
    color: #29334b;
    border-color: #d5dbe6;
}

/* =====================================================
   TABLE
===================================================== */

.staff-table-container {
    width: 100%;
    overflow-x: auto;
    scrollbar-width: thin;
    scrollbar-color: #d9d4ef transparent;
}

.staff-table {
    width: 100%;
    min-width: 900px;
    border-collapse: collapse;
}

.staff-table thead th {
    padding: 15px 20px;
    background: #f8f9fc;
    color: #8b96a8;
    text-align: left;
    white-space: nowrap;
    font-size: 9px;
    font-weight: 850;
    letter-spacing: .8px;
    text-transform: uppercase;
    border-bottom: 1px solid #edf0f5;
}

.staff-table tbody td {
    padding: 16px 20px;
    border-bottom: 1px solid #f0f2f6;
    color: #59647a;
    font-size: 11px;
    vertical-align: middle;
}

.staff-table tbody tr:last-child td {
    border-bottom: 0;
}

.staff-table tbody tr {
    transition: background .18s ease;
}

.staff-table tbody tr:hover {
    background: #fbfaff;
}

/* =====================================================
   STAFF PROFILE
===================================================== */

.staff-person {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 205px;
}

.directory-avatar,
.directory-avatar-image {
    width: 43px;
    height: 43px;
    flex-shrink: 0;
    border-radius: 12px;
}

.directory-avatar {
    display: flex;
    align-items: center;
    justify-content: center;
    background: linear-gradient(145deg, #f0edff, #e7e2ff);
    color: #6554c3;
    font-size: 13px;
    font-weight: 850;
}

.directory-avatar-image {
    display: block;
    object-fit: cover;
    background: #f0edff;
    border: 1px solid #ece8fb;
}

.directory-person-info {
    min-width: 0;
}

.directory-person-name {
    margin-bottom: 5px;
    color: #263149;
    font-size: 11px;
    font-weight: 850;
    line-height: 1.4;
}

.directory-person-email {
    color: #929caf;
    font-size: 10px;
    line-height: 1.4;
    overflow-wrap: anywhere;
}

.directory-staff-id {
    display: inline-flex;
    align-items: center;
    padding: 6px 9px;
    color: #596780;
    background: #f7f8fb;
    border: 1px solid #edf0f4;
    border-radius: 7px;
    font-size: 10px;
    font-weight: 750;
    white-space: nowrap;
}

.directory-role {
    display: inline-flex;
    align-items: center;
    padding: 7px 10px;
    border-radius: 7px;
    background: #f1efff;
    color: #6253b8;
    font-size: 9px;
    font-weight: 850;
    white-space: nowrap;
}

.directory-status {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 7px 10px;
    border-radius: 20px;
    font-size: 9px;
    font-weight: 850;
    text-transform: capitalize;
    white-space: nowrap;
}

.directory-status::before {
    content: "";
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: currentColor;
}

.directory-status.active {
    color: #238653;
    background: #eaf7f0;
}

.directory-status.inactive {
    color: #bd7b2c;
    background: #fff4e8;
}

.directory-date {
    color: #778297;
    white-space: nowrap;
    font-size: 10px;
    font-weight: 650;
}

/* =====================================================
   ACTIONS
===================================================== */

.directory-actions {
    display: flex;
    align-items: center;
    gap: 7px;
    white-space: nowrap;
}

.directory-action {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-height: 34px;
    padding: 0 11px;
    border: 1px solid transparent;
    border-radius: 8px;
    text-decoration: none;
    font-size: 10px;
    font-weight: 850;
    transition: .2s ease;
}

.directory-view {
    color: #4c5d80;
    background: #f3f5f9;
    border-color: #e7eaf0;
}

.directory-view:hover {
    color: #344568;
    background: #e9edf5;
}

.directory-edit {
    color: #6555c7;
    background: #f4f1ff;
    border-color: #e8e2ff;
}

.directory-edit:hover {
    color: #5142ad;
    background: #eae5ff;
}

/* =====================================================
   EMPTY STATE
===================================================== */

.staff-empty-state {
    padding: 65px 20px !important;
    text-align: center;
}

.staff-empty-state i {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 58px;
    height: 58px;
    margin: 0 auto 16px;
    border-radius: 17px;
    background: #f1efff;
    color: #8879d7;
    font-size: 22px;
}

.staff-empty-state strong {
    display: block;
    margin-bottom: 8px;
    color: #28334a;
    font-size: 14px;
    font-weight: 850;
}

.staff-empty-state span {
    color: #929aaa;
    font-size: 11px;
}

/* =====================================================
   FOOTER
===================================================== */

.staff-directory-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 16px 24px;
    background: #fcfcfe;
    border-top: 1px solid #edf0f5;
    color: #929aaa;
    font-size: 10px;
}

.staff-directory-footer strong {
    color: #59647a;
    font-weight: 850;
}

/* =====================================================
   TABLET
===================================================== */

@media (max-width: 1150px) {
    .staff-filter-form {
        grid-template-columns: minmax(180px, 1fr) 1fr 1fr;
    }

    .staff-search-box {
        grid-column: 1 / -1;
    }

    .staff-filter-button,
    .staff-reset-button {
        width: 100%;
    }
}

/* =====================================================
   MOBILE
===================================================== */

@media (max-width: 768px) {

    .staff-page {
        padding: 5px 0 25px;
    }

    .staff-header {
        align-items: flex-start;
        flex-direction: column;
        gap: 17px;
        margin-bottom: 22px;
    }

    .staff-header-actions,
    .staff-primary-btn {
        width: 100%;
    }

    .staff-primary-btn {
        min-height: 46px;
    }

    .staff-summary {
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 10px;
        margin-bottom: 19px;
    }

    .staff-summary-card {
        align-items: flex-start;
        flex-direction: column;
        gap: 11px;
        padding: 14px;
        border-radius: 12px;
    }

    .staff-summary-icon {
        width: 38px;
        height: 38px;
        border-radius: 11px;
        font-size: 14px;
    }

    .staff-summary-label {
        font-size: 8px;
        line-height: 1.5;
        min-height: 24px;
    }

    .staff-summary-number {
        font-size: 23px;
    }

    .staff-directory {
        border-radius: 13px;
    }

    .staff-directory-heading {
        align-items: flex-start;
        padding: 19px;
    }

    .staff-filter-form {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        padding: 16px 18px;
        gap: 10px;
    }

    .staff-search-box {
        grid-column: 1 / -1;
    }

    .staff-filter-button,
    .staff-reset-button {
        width: 100%;
    }

    /* Mobile staff cards */

    .staff-table-container {
        overflow: visible;
        padding: 13px;
        background: #f8f9fc;
    }

    .staff-table {
        display: block;
        width: 100%;
        min-width: 0;
    }

    .staff-table thead {
        display: none;
    }

    .staff-table tbody {
        display: grid;
        gap: 12px;
    }

    .staff-table tbody tr {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0;
        padding: 14px;
        background: #fff;
        border: 1px solid #e9edf3;
        border-radius: 12px;
        box-shadow: 0 3px 10px rgba(30, 41, 65, .025);
    }

    .staff-table tbody tr:hover {
        background: #fff;
    }

    .staff-table tbody td {
        display: flex;
        flex-direction: column;
        align-items: flex-start;
        gap: 7px;
        min-width: 0;
        padding: 11px 8px;
        border-bottom: 1px solid #f0f2f6;
        font-size: 11px;
    }

    .staff-table tbody td::before {
        content: attr(data-label);
        color: #98a1b1;
        font-size: 8px;
        font-weight: 850;
        letter-spacing: .65px;
        text-transform: uppercase;
    }

    .staff-table tbody td:first-child {
        grid-column: 1 / -1;
        padding: 5px 5px 14px;
    }

    .staff-table tbody td:first-child::before {
        display: none;
    }

    .staff-table tbody td:last-child {
        grid-column: 1 / -1;
        padding-bottom: 4px;
        border-bottom: 0;
    }

    .staff-person {
        min-width: 0;
        width: 100%;
        gap: 12px;
    }

    .directory-avatar,
    .directory-avatar-image {
        width: 48px;
        height: 48px;
        border-radius: 13px;
    }

    .directory-person-name {
        font-size: 12px;
    }

    .directory-actions {
        width: 100%;
    }

    .directory-action {
        flex: 1;
        min-height: 38px;
    }

    .staff-empty-state {
        display: block !important;
        grid-column: 1 / -1;
        padding: 45px 15px !important;
        text-align: center !important;
    }

    .staff-empty-state::before {
        display: none !important;
    }

    .staff-directory-footer {
        padding: 14px 18px;
    }
}

/* =====================================================
   SMALL MOBILE
===================================================== */

@media (max-width: 480px) {

    .staff-heading h1 {
        font-size: 25px;
    }

    .staff-heading p {
        font-size: 11px;
    }

    .staff-summary {
        gap: 7px;
    }

    .staff-summary-card {
        padding: 11px 9px;
    }

    .staff-summary-icon {
        width: 34px;
        height: 34px;
    }

    .staff-summary-label {
        font-size: 7px;
        letter-spacing: .3px;
    }

    .staff-summary-number {
        font-size: 20px;
    }

    .staff-directory-heading {
        flex-direction: column;
        gap: 12px;
        padding: 17px;
    }

    .staff-directory-count {
        align-self: flex-start;
    }

    .staff-filter-form {
        grid-template-columns: 1fr;
        padding: 14px;
    }

    .staff-search-box {
        grid-column: auto;
    }

    .staff-table-container {
        padding: 10px;
    }

    .staff-table tbody tr {
        padding: 11px;
    }

    .staff-table tbody td {
        padding: 10px 5px;
    }

    .staff-directory-footer {
        align-items: flex-start;
        flex-direction: column;
        gap: 7px;
    }
}

/* =====================================================
   ACCESSIBILITY
===================================================== */

.staff-page button:focus-visible,
.staff-page a:focus-visible,
.staff-page input:focus-visible {
    outline: 3px solid rgba(103, 84, 200, .22);
    outline-offset: 2px;
}

@media (prefers-reduced-motion: reduce) {
    .staff-page *,
    .staff-page *::before,
    .staff-page *::after {
        transition-duration: .01ms !important;
        animation-duration: .01ms !important;
        scroll-behavior: auto !important;
    }
}

</style>

<div class="staff-page">

    <div class="staff-layout">

        <!-- PAGE HEADER -->

        <header class="staff-header">

            <div class="staff-heading">

                <div class="staff-eyebrow">
                    <i class="fa-solid fa-shield-halved"></i>
                    HotelLux Administration
                </div>

                <h1>Staff Management</h1>

                <p>
                    Manage your hotel and restaurant team, staff accounts and access permissions.
                </p>

            </div>

            <div class="staff-header-actions">

                <a href="add.php" class="staff-primary-btn">
                    <i class="fa-solid fa-plus"></i>
                    Add New Staff
                </a>

            </div>

        </header>

        <!-- SUMMARY CARDS -->

        <section class="staff-summary">

            <article class="staff-summary-card">

                <div class="staff-summary-icon total">
                    <i class="fa-solid fa-users"></i>
                </div>

                <div class="staff-summary-content">
                    <div class="staff-summary-label">Total Staff</div>
                    <div class="staff-summary-number">
                        <?= (int)$summary['total'] ?>
                    </div>
                </div>

            </article>

            <article class="staff-summary-card">

                <div class="staff-summary-icon active">
                    <i class="fa-solid fa-user-check"></i>
                </div>

                <div class="staff-summary-content">
                    <div class="staff-summary-label">Active Accounts</div>
                    <div class="staff-summary-number">
                        <?= (int)$summary['active'] ?>
                    </div>
                </div>

            </article>

            <article class="staff-summary-card">

                <div class="staff-summary-icon inactive">
                    <i class="fa-solid fa-user-clock"></i>
                </div>

                <div class="staff-summary-content">
                    <div class="staff-summary-label">Inactive Accounts</div>
                    <div class="staff-summary-number">
                        <?= (int)$summary['inactive'] ?>
                    </div>
                </div>

            </article>

        </section>

        <!-- STAFF DIRECTORY -->

        <section class="staff-directory">

            <div class="staff-directory-heading">

                <div class="staff-directory-title">
                    <h2>Staff Directory</h2>
                    <p>
                        View and manage all registered hotel and restaurant staff members.
                    </p>
                </div>

                <div class="staff-directory-count">
                    <i class="fa-solid fa-users"></i>
                    <?= number_format(count($staffMembers)) ?> Records
                </div>

            </div>

            <!-- FILTERS -->

            <form method="GET" class="staff-filter-form" id="staffFilterForm">

                <div class="staff-search-box">

                    <i class="fa-solid fa-magnifying-glass"></i>

                    <input
                        type="search"
                        name="search"
                        placeholder="Search name, email or staff ID..."
                        value="<?= $escape($search) ?>"
                    >

                </div>

                <!-- ROLE CUSTOM DROPDOWN -->

                <div class="staff-custom-select" data-select="role">

                    <select
                        name="role"
                        class="staff-native-select"
                        tabindex="-1"
                        aria-hidden="true"
                    >

                        <option value="">All Roles</option>

                        <?php foreach ($roles as $key => $label): ?>

                            <option
                                value="<?= $escape($key) ?>"
                                <?= $roleFilter === $key ? 'selected' : '' ?>
                            >
                                <?= $escape($label) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                    <button
                        type="button"
                        class="staff-select-trigger"
                        aria-label="Filter by role"
                        aria-haspopup="listbox"
                        aria-expanded="false"
                    >
                        <span class="select-label">
                            <?= $roleFilter !== ''
                                ? $escape($roles[$roleFilter])
                                : 'All Roles' ?>
                        </span>

                        <i class="fa-solid fa-chevron-down select-arrow"></i>
                    </button>

                    <div class="staff-select-menu" role="listbox"></div>

                </div>

                <!-- STATUS CUSTOM DROPDOWN -->

                <div class="staff-custom-select" data-select="status">

                    <select
                        name="status"
                        class="staff-native-select"
                        tabindex="-1"
                        aria-hidden="true"
                    >

                        <option value="">All Statuses</option>

                        <option
                            value="active"
                            <?= $statusFilter === 'active' ? 'selected' : '' ?>
                        >
                            Active
                        </option>

                        <option
                            value="inactive"
                            <?= $statusFilter === 'inactive' ? 'selected' : '' ?>
                        >
                            Inactive
                        </option>

                    </select>

                    <button
                        type="button"
                        class="staff-select-trigger"
                        aria-label="Filter by account status"
                        aria-haspopup="listbox"
                        aria-expanded="false"
                    >
                        <span class="select-label">
                            <?php
                            echo $statusFilter === 'active'
                                ? 'Active'
                                : ($statusFilter === 'inactive'
                                    ? 'Inactive'
                                    : 'All Statuses');
                            ?>
                        </span>

                        <i class="fa-solid fa-chevron-down select-arrow"></i>
                    </button>

                    <div class="staff-select-menu" role="listbox"></div>

                </div>

                <button type="submit" class="staff-filter-button">
                    <i class="fa-solid fa-filter"></i>
                    Apply Filters
                </button>

                <a href="list.php" class="staff-reset-button">
                    <i class="fa-solid fa-rotate-left"></i>
                    Reset
                </a>

            </form>

            <!-- STAFF TABLE -->

            <div class="staff-table-container">

                <table class="staff-table">

                    <thead>
                        <tr>
                            <th>Staff Member</th>
                            <th>Staff ID</th>
                            <th>Role</th>
                            <th>Account Status</th>
                            <th>Joined Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (empty($staffMembers)): ?>

                        <tr>
                            <td colspan="6" class="staff-empty-state">
                                <i class="fa-solid fa-users"></i>
                                <strong>No staff members found</strong>
                                <span>
                                    Try changing your search or filter criteria.
                                </span>
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($staffMembers as $staff): ?>

                            <tr>

                                <!-- STAFF MEMBER -->

                                <td data-label="Staff Member">

                                    <div class="staff-person">

                                        <?php if ($staff['photo_data']['url'] !== ''): ?>

                                            <img
                                                src="<?= $escape(
                                                    $staff['photo_data']['url']
                                                    . '?v='
                                                    . $staff['photo_data']['version']
                                                ) ?>"
                                                alt="<?= $escape($staff['name']) ?> profile photo"
                                                class="directory-avatar-image"
                                                loading="lazy"
                                                onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                                            >

                                            <div
                                                class="directory-avatar"
                                                style="display:none;"
                                            >
                                                <?= $escape($staff['initials']) ?>
                                            </div>

                                        <?php else: ?>

                                            <div class="directory-avatar">
                                                <?= $escape($staff['initials']) ?>
                                            </div>

                                        <?php endif; ?>

                                        <div class="directory-person-info">

                                            <div class="directory-person-name">
                                                <?= $escape($staff['name']) ?>
                                            </div>

                                            <div class="directory-person-email">
                                                <?= $escape($staff['email']) ?>
                                            </div>

                                        </div>

                                    </div>

                                </td>

                                <!-- STAFF ID -->

                                <td data-label="Staff ID">
                                    <span class="directory-staff-id">
                                        <?= $escape($staff['staff_id'] ?: 'Not assigned') ?>
                                    </span>
                                </td>

                                <!-- ROLE -->

                                <td data-label="Role">
                                    <span class="directory-role">
                                        <?= $escape($staff['role_label']) ?>
                                    </span>
                                </td>

                                <!-- STATUS -->

                                <td data-label="Account Status">
                                    <span class="directory-status <?= $escape($staff['safe_status']) ?>">
                                        <?= $escape($staff['safe_status']) ?>
                                    </span>
                                </td>

                                <!-- JOINED DATE -->

                                <td data-label="Joined Date">
                                    <span class="directory-date">
                                        <?= $escape($staff['joined_date']) ?>
                                    </span>
                                </td>

                                <!-- ACTIONS -->

                                <td data-label="Actions">

                                    <div class="directory-actions">

                                        <a
                                            href="view.php?id=<?= (int)$staff['id'] ?>"
                                            class="directory-action directory-view"
                                            title="View staff profile"
                                        >
                                            <i class="fa-solid fa-eye"></i>
                                            View
                                        </a>

                                        <a
                                            href="edit.php?id=<?= (int)$staff['id'] ?>"
                                            class="directory-action directory-edit"
                                            title="Edit staff information"
                                        >
                                            <i class="fa-solid fa-pen"></i>
                                            Edit
                                        </a>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <!-- DIRECTORY FOOTER -->

            <footer class="staff-directory-footer">

                <span>
                    Showing
                    <strong><?= number_format(count($staffMembers)) ?></strong>
                    staff account(s)
                </span>

                <span>
                    <i class="fa-solid fa-lock"></i>
                    HotelLux Administration
                </span>

            </footer>

        </section>

    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    'use strict';

    const dropdowns = Array.from(
        document.querySelectorAll('.staff-custom-select')
    );

    let activeDropdown = null;

    function closeDropdown(dropdown) {

        if (!dropdown) return;

        const trigger = dropdown.querySelector('.staff-select-trigger');
        const menu = dropdown.querySelector('.staff-select-menu');

        menu.classList.remove('is-open');
        menu.style.display = 'none';

        trigger.setAttribute('aria-expanded', 'false');

        if (activeDropdown === dropdown) {
            activeDropdown = null;
        }
    }

    function closeAllDropdowns() {
        dropdowns.forEach(closeDropdown);
    }

    function positionMenu(dropdown) {

        const trigger = dropdown.querySelector('.staff-select-trigger');
        const menu = dropdown.querySelector('.staff-select-menu');

        const rect = trigger.getBoundingClientRect();

        const viewportHeight = window.innerHeight;
        const viewportWidth = window.innerWidth;

        const gap = 7;
        const edge = 8;

        const availableBelow = viewportHeight - rect.bottom - edge - gap;
        const availableAbove = rect.top - edge - gap;

        const openAbove =
            availableBelow < 190 &&
            availableAbove > availableBelow;

        const availableSpace = openAbove
            ? availableAbove
            : availableBelow;

        const maxHeight = Math.max(
            100,
            Math.min(280, availableSpace)
        );

        const menuWidth = Math.min(
            rect.width,
            viewportWidth - (edge * 2)
        );

        let left = rect.left;

        left = Math.max(
            edge,
            Math.min(left, viewportWidth - menuWidth - edge)
        );

        menu.style.width = menuWidth + 'px';
        menu.style.left = left + 'px';
        menu.style.maxHeight = maxHeight + 'px';

        menu.style.top = openAbove
            ? Math.max(edge, rect.top - Math.min(menu.scrollHeight, maxHeight) - gap) + 'px'
            : (rect.bottom + gap) + 'px';
    }

    function openDropdown(dropdown) {

        closeAllDropdowns();

        const trigger = dropdown.querySelector('.staff-select-trigger');
        const menu = dropdown.querySelector('.staff-select-menu');

        menu.style.display = 'block';
        menu.classList.add('is-open');

        trigger.setAttribute('aria-expanded', 'true');

        activeDropdown = dropdown;

        positionMenu(dropdown);
    }

    function buildDropdown(dropdown) {

        const select = dropdown.querySelector('select');
        const trigger = dropdown.querySelector('.staff-select-trigger');
        const label = trigger.querySelector('.select-label');
        const menu = dropdown.querySelector('.staff-select-menu');

        menu.innerHTML = '';

        Array.from(select.options).forEach(function (option, index) {

            const button = document.createElement('button');

            button.type = 'button';
            button.className = 'staff-select-option';
            button.setAttribute('role', 'option');
            button.setAttribute('aria-selected', option.selected ? 'true' : 'false');

            const text = document.createElement('span');
            text.textContent = option.textContent.trim();

            button.appendChild(text);

            if (option.selected) {

                button.classList.add('is-selected');

                const check = document.createElement('i');
                check.className = 'fa-solid fa-check';

                button.appendChild(check);
            }

            button.addEventListener('click', function () {

                select.selectedIndex = index;

                select.dispatchEvent(
                    new Event('change', { bubbles: true })
                );

                label.textContent = option.textContent.trim();

                buildDropdown(dropdown);

                closeDropdown(dropdown);

            });

            menu.appendChild(button);

        });

    }

    dropdowns.forEach(function (dropdown) {

        const trigger = dropdown.querySelector('.staff-select-trigger');

        buildDropdown(dropdown);

        trigger.addEventListener('click', function (event) {

            event.preventDefault();

            if (activeDropdown === dropdown) {
                closeDropdown(dropdown);
            } else {
                openDropdown(dropdown);
            }

        });

    });

    /* Outside click */

    document.addEventListener('pointerdown', function (event) {

        if (!activeDropdown) return;

        if (
            !activeDropdown.contains(event.target) &&
            !activeDropdown.querySelector('.staff-select-menu').contains(event.target)
        ) {
            closeAllDropdowns();
        }

    });

    /* Escape key */

    document.addEventListener('keydown', function (event) {

        if (event.key === 'Escape' && activeDropdown) {

            const trigger = activeDropdown.querySelector('.staff-select-trigger');

            closeAllDropdowns();
            trigger.focus();

        }

        if (
            activeDropdown &&
            ['ArrowDown', 'ArrowUp'].includes(event.key)
        ) {

            event.preventDefault();

            const options = Array.from(
                activeDropdown.querySelectorAll('.staff-select-option')
            );

            const selectedIndex = options.findIndex(
                option => option.classList.contains('is-selected')
            );

            let nextIndex = selectedIndex;

            if (event.key === 'ArrowDown') {
                nextIndex = Math.min(options.length - 1, selectedIndex + 1);
            } else {
                nextIndex = Math.max(0, selectedIndex - 1);
            }

            if (options[nextIndex]) {
                options[nextIndex].focus();
            }

        }

    });

    /* Reposition on viewport changes */

    window.addEventListener('resize', function () {

        if (activeDropdown) {
            positionMenu(activeDropdown);
        }

    });

    window.addEventListener('scroll', function () {

        if (activeDropdown) {
            positionMenu(activeDropdown);
        }

    }, true);

    /* Prevent form submission from dropdown buttons */

    document
        .querySelectorAll('.staff-select-trigger, .staff-select-option')
        .forEach(function (button) {
            button.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' || event.key === ' ') {
                    if (button.classList.contains('staff-select-option')) {
                        event.preventDefault();
                        button.click();
                    }
                }
            });
        });

});
</script>

<?php
require_once __DIR__ . "/../../includes/footer.php";
?>