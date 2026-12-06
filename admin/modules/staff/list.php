<?php

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/../../includes/auth_check.php";

// Only admin can manage staff.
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

/* ==========================================
   ROLE LABELS
========================================== */

$roles = [
    'admin' => 'Administrator',
    'manager' => 'Manager',
    'receptionist' => 'Receptionist',
    'housekeeping' => 'Housekeeping',
    'accountant' => 'Accountant'
];

/* ==========================================
   FILTERS
========================================== */

$search = trim($_GET['search'] ?? '');
$roleFilter = $_GET['role'] ?? '';
$statusFilter = $_GET['status'] ?? '';

if (!array_key_exists($roleFilter, $roles)) {
    $roleFilter = '';
}

if (!in_array($statusFilter, ['active', 'inactive'], true)) {
    $statusFilter = '';
}

/* ==========================================
   BUILD QUERY
========================================== */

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

/* ==========================================
   FETCH STAFF + PROFILE PHOTO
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

/* ==========================================
   SUMMARY
========================================== */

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

/* ==========================================
   PROJECT ROOT
========================================== */

// Current directory: admin/modules/staff
$projectRoot = realpath(__DIR__ . '/../../../');

/* ==========================================
   STAFF PHOTO RESOLVER
========================================== */

$resolveStaffPhoto = static function ($photoPath) use ($projectRoot): string {

    $photoPath = trim((string)($photoPath ?? ''));

    if ($photoPath === '' || $projectRoot === false) {
        return '';
    }

    $photoPath = str_replace('\\', '/', $photoPath);
    $photoPath = ltrim($photoPath, '/');

    // Only accept the expected staff upload path.
    if (
        strpos($photoPath, 'uploads/staff/') !== 0 ||
        strpos($photoPath, '..') !== false
    ) {
        return '';
    }

    $fileName = basename($photoPath);

    if ($fileName === '' || $fileName === '.' || $fileName === '..') {
        return '';
    }

    // Candidate 1: admin/uploads/staff
    $adminPhotoPath = $projectRoot
        . DIRECTORY_SEPARATOR . 'admin'
        . DIRECTORY_SEPARATOR . 'uploads'
        . DIRECTORY_SEPARATOR . 'staff'
        . DIRECTORY_SEPARATOR . $fileName;

    // Candidate 2: uploads/staff
    $rootPhotoPath = $projectRoot
        . DIRECTORY_SEPARATOR . 'uploads'
        . DIRECTORY_SEPARATOR . 'staff'
        . DIRECTORY_SEPARATOR . $fileName;

    if (is_file($adminPhotoPath)) {

        return '/hotel-booking/admin/uploads/staff/'
            . rawurlencode($fileName);

    }

    if (is_file($rootPhotoPath)) {

        return '/hotel-booking/uploads/staff/'
            . rawurlencode($fileName);

    }

    return '';
};

/* ==========================================
   INCLUDE HEADER
========================================== */

require_once __DIR__ . "/../../includes/header.php";

?>

<style>

/* =====================================================
   HOTEL LUX — STAFF MANAGEMENT
   Premium Administration Interface
===================================================== */

.staff-page,
.staff-page * {
    box-sizing: border-box;
}

.staff-page {
    width: 100%;
    padding: 10px 5px 32px;
    color: #20283a;
    font-family: 'DM Sans', sans-serif;
}

.staff-layout {
    width: 100%;
    max-width: 1550px;
    margin: 0 auto;
}

/* PAGE HEADER */

.staff-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    margin-bottom: 27px;
}

.staff-heading h1 {
    margin: 0;
    color: #192338;
    font-size: 27px;
    line-height: 1.3;
    font-weight: 800;
    letter-spacing: -.7px;
}

.staff-heading p {
    margin: 7px 0 0;
    color: #8791a3;
    font-size: 12px;
    line-height: 1.6;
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
    min-height: 43px;
    padding: 0 18px;
    background: #6654c8;
    color: #fff;
    border: 1px solid #6654c8;
    border-radius: 9px;
    text-decoration: none;
    font-size: 12px;
    font-weight: 750;
    box-shadow: 0 5px 13px rgba(101, 85, 199, .16);
    transition: .2s ease;
    white-space: nowrap;
}

.staff-primary-btn:hover {
    background: #5140ad;
    border-color: #5140ad;
    color: #fff;
    transform: translateY(-1px);
    box-shadow: 0 7px 17px rgba(101, 85, 199, .2);
}

/* SUMMARY CARDS */

.staff-summary {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 17px;
    margin-bottom: 24px;
}

.staff-summary-card {
    position: relative;
    display: flex;
    align-items: center;
    gap: 15px;
    min-width: 0;
    padding: 21px;
    background: #fff;
    border: 1px solid #e9ebf2;
    border-radius: 13px;
    box-shadow: 0 3px 12px rgba(24, 35, 56, .025);
    transition: .2s ease;
}

.staff-summary-card:hover {
    border-color: #dcd6f8;
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(24, 35, 56, .055);
}

.staff-summary-icon {
    width: 45px;
    height: 45px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    font-size: 16px;
}

.staff-summary-icon.total {
    background: #f0edff;
    color: #6555c7;
}

.staff-summary-icon.active {
    background: #eaf7f0;
    color: #238653;
}

.staff-summary-icon.inactive {
    background: #fff4e8;
    color: #bd7b2c;
}

.staff-summary-label {
    color: #8791a3;
    font-size: 10px;
    font-weight: 750;
    margin-bottom: 7px;
    text-transform: uppercase;
    letter-spacing: .045em;
}

.staff-summary-number {
    color: #1d293e;
    font-size: 26px;
    line-height: 1;
    font-weight: 850;
    letter-spacing: -.6px;
}

/* DIRECTORY */

.staff-directory {
    background: #fff;
    border: 1px solid #e8eaf1;
    border-radius: 14px;
    overflow: hidden;
    box-shadow: 0 4px 17px rgba(24, 35, 56, .035);
}

.staff-directory-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    padding: 22px 24px;
    border-bottom: 1px solid #edf0f4;
}

.staff-directory-heading h2 {
    margin: 0;
    font-size: 16px;
    font-weight: 800;
    color: #202a3d;
}

.staff-directory-heading p {
    margin: 6px 0 0;
    color: #929aaa;
    font-size: 11px;
    line-height: 1.5;
}

.staff-directory-count {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 7px 11px;
    border: 1px solid #e9e5fb;
    border-radius: 7px;
    background: #f7f5ff;
    color: #6555c7;
    font-size: 10px;
    font-weight: 800;
    white-space: nowrap;
}

/* FILTER BAR */

.staff-filter-form {
    display: grid;
    grid-template-columns: minmax(200px, 1fr) 170px 145px auto auto;
    gap: 10px;
    align-items: center;
    padding: 17px 24px;
    background: #fff;
    border-bottom: 1px solid #edf0f4;
}

.staff-search-box {
    position: relative;
    min-width: 0;
}

.staff-search-box i {
    position: absolute;
    left: 13px;
    top: 50%;
    transform: translateY(-50%);
    color: #a0a8b7;
    font-size: 12px;
    pointer-events: none;
}

.staff-filter-form input,
.staff-filter-form select {
    width: 100%;
    height: 41px;
    padding: 0 12px;
    background: #fff;
    border: 1px solid #e2e6ee;
    border-radius: 8px;
    outline: none;
    color: #39445a;
    font-family: inherit;
    font-size: 11px;
    transition: .2s;
}

.staff-filter-form .staff-search-box input {
    padding-left: 36px;
}

.staff-filter-form input::placeholder {
    color: #a0a8b7;
}

.staff-filter-form input:focus,
.staff-filter-form select:focus {
    border-color: #8274d2;
    box-shadow: 0 0 0 3px rgba(101, 85, 199, .08);
}

.staff-filter-button,
.staff-reset-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    height: 41px;
    padding: 0 15px;
    border-radius: 8px;
    font-family: inherit;
    font-size: 11px;
    font-weight: 750;
    text-decoration: none;
    cursor: pointer;
    white-space: nowrap;
    transition: .2s ease;
}

.staff-filter-button {
    border: 1px solid #292f43;
    background: #292f43;
    color: #fff;
}

.staff-filter-button:hover {
    background: #171f33;
    border-color: #171f33;
}

.staff-reset-button {
    border: 1px solid #e2e6ee;
    background: #fff;
    color: #68748a;
}

.staff-reset-button:hover {
    background: #f6f7fa;
    color: #28334a;
    border-color: #d6dbe5;
}

/* TABLE */

.staff-table-container {
    width: 100%;
    overflow-x: auto;
}

.staff-table {
    width: 100%;
    min-width: 900px;
    border-collapse: collapse;
}

.staff-table thead th {
    padding: 14px 20px;
    background: #f9fafc;
    color: #8993a4;
    text-align: left;
    white-space: nowrap;
    font-size: 9px;
    font-weight: 850;
    letter-spacing: .75px;
    text-transform: uppercase;
    border-bottom: 1px solid #edf0f4;
}

.staff-table tbody td {
    padding: 15px 20px;
    border-bottom: 1px solid #f0f1f5;
    color: #59647a;
    font-size: 11px;
    vertical-align: middle;
}

.staff-table tbody tr:last-child td {
    border-bottom: 0;
}

.staff-table tbody tr {
    transition: background .15s ease;
}

.staff-table tbody tr:hover {
    background: #fafaff;
}

/* STAFF PERSON */

.staff-person {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 195px;
}

.directory-avatar,
.directory-avatar-image {
    width: 40px;
    height: 40px;
    flex-shrink: 0;
    border-radius: 11px;
}

.directory-avatar {
    display: flex;
    align-items: center;
    justify-content: center;
    background: linear-gradient(145deg, #f0edff, #e9e4ff);
    color: #6555c7;
    font-size: 13px;
    font-weight: 850;
    letter-spacing: .3px;
}

.directory-avatar-image {
    display: block;
    object-fit: cover;
    background: #f0edff;
}

.directory-person-name {
    margin-bottom: 4px;
    color: #273249;
    font-size: 11px;
    font-weight: 800;
}

.directory-person-email {
    color: #929aaa;
    font-size: 10px;
    overflow-wrap: anywhere;
}

.directory-staff-id {
    display: inline-block;
    color: #596780;
    background: #f7f8fb;
    border: 1px solid #edf0f4;
    padding: 5px 8px;
    border-radius: 6px;
    font-size: 10px;
    font-weight: 700;
    white-space: nowrap;
}

.directory-role {
    display: inline-flex;
    align-items: center;
    padding: 6px 10px;
    border-radius: 7px;
    background: #f1efff;
    color: #6253b8;
    font-size: 9px;
    font-weight: 800;
    white-space: nowrap;
}

.directory-status {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 9px;
    font-weight: 800;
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
    font-weight: 600;
}

/* ACTION BUTTONS */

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
    gap: 6px;
    min-height: 33px;
    padding: 0 11px;
    border: 1px solid transparent;
    border-radius: 7px;
    text-decoration: none;
    font-size: 10px;
    font-weight: 800;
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
    border-color: #d9dfeb;
}

.directory-edit {
    color: #6555c7;
    background: #f4f1ff;
    border-color: #e8e2ff;
}

.directory-edit:hover {
    color: #5142ad;
    background: #eae5ff;
    border-color: #d8cffb;
}

/* EMPTY STATE */

.staff-empty-state {
    padding: 58px 20px !important;
    text-align: center;
}

.staff-empty-state i {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 52px;
    height: 52px;
    margin: 0 auto 14px;
    border-radius: 14px;
    background: #f1efff;
    color: #8a7bd3;
    font-size: 21px;
}

.staff-empty-state strong {
    display: block;
    margin-bottom: 7px;
    color: #28334a;
    font-size: 13px;
}

.staff-empty-state span {
    color: #929aaa;
    font-size: 11px;
}

/* FOOTER */

.staff-directory-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 15px 23px;
    background: #fcfcfe;
    border-top: 1px solid #edf0f4;
    color: #929aaa;
    font-size: 10px;
}

.staff-directory-footer strong {
    color: #59647a;
    font-weight: 750;
}

/* RESPONSIVE */

@media (max-width: 1150px) {
    .staff-filter-form {
        grid-template-columns: minmax(200px, 1fr) 1fr 1fr;
    }

    .staff-search-box {
        grid-column: 1 / -1;
    }
}

@media (max-width: 768px) {
    .staff-page {
        padding: 0 0 25px;
    }

    .staff-header {
        align-items: flex-start;
        flex-direction: column;
    }

    .staff-header-actions,
    .staff-primary-btn {
        width: 100%;
    }

    .staff-summary {
        grid-template-columns: 1fr;
        gap: 11px;
    }

    .staff-summary-card {
        padding: 16px;
    }

    .staff-directory-heading {
        padding: 18px;
    }

    .staff-filter-form {
        padding: 15px 18px;
    }

    .staff-directory-footer {
        padding: 13px 16px;
    }
}

@media (max-width: 480px) {
    .staff-heading h1 {
        font-size: 23px;
    }

    .staff-filter-form {
        grid-template-columns: 1fr;
    }

    .staff-search-box {
        grid-column: auto;
    }

    .staff-filter-button,
    .staff-reset-button {
        width: 100%;
    }

    .staff-directory-heading {
        align-items: flex-start;
        flex-direction: column;
    }

    .staff-directory-footer {
        align-items: flex-start;
        flex-direction: column;
        gap: 6px;
    }
}

</style>

<div class="staff-page">

    <div class="staff-layout">

        <!-- PAGE HEADER -->

        <header class="staff-header">

            <div class="staff-heading">
                <h1>Staff Management</h1>
                <p>Manage your hotel team, staff accounts and access permissions.</p>
            </div>

            <div class="staff-header-actions">
                <a href="add.php" class="staff-primary-btn">
                    <i class="fa-solid fa-plus"></i>
                    Add New Staff
                </a>
            </div>

        </header>

        <!-- SUMMARY -->

        <section class="staff-summary">

            <article class="staff-summary-card">

                <div class="staff-summary-icon total">
                    <i class="fa-solid fa-users"></i>
                </div>

                <div>
                    <div class="staff-summary-label">Total Staff Accounts</div>

                    <div class="staff-summary-number">
                        <?= (int)$summary['total'] ?>
                    </div>
                </div>

            </article>

            <article class="staff-summary-card">

                <div class="staff-summary-icon active">
                    <i class="fa-solid fa-user-check"></i>
                </div>

                <div>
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

                <div>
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

                <div>
                    <h2>Staff Directory</h2>
                    <p>All registered staff members and their account details.</p>
                </div>

                <div class="staff-directory-count">
                    <i class="fa-solid fa-users"></i>
                    <?= number_format(count($staffMembers)) ?> Records
                </div>

            </div>

            <!-- FILTERS -->

            <form method="GET" class="staff-filter-form">

                <div class="staff-search-box">

                    <i class="fa-solid fa-magnifying-glass"></i>

                    <input
                        type="search"
                        name="search"
                        placeholder="Search name, email or staff ID..."
                        value="<?= $escape($search) ?>"
                    >

                </div>

                <select name="role" aria-label="Filter by role">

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

                <select name="status" aria-label="Filter by account status">

                    <option value="">All Statuses</option>

                    <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>
                        Active
                    </option>

                    <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>
                        Inactive
                    </option>

                </select>

                <button type="submit" class="staff-filter-button">
                    <i class="fa-solid fa-filter"></i>
                    Filter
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

                            <?php

                                $name = trim($staff['name'] ?? '');

                                $nameParts = preg_split('/\s+/', $name);

                                $initials = '';

                                foreach (array_slice($nameParts ?: [], 0, 2) as $part) {

                                    if ($part !== '') {
                                        $initials .= strtoupper(substr($part, 0, 1));
                                    }
                                }

                                if ($initials === '') {
                                    $initials = '?';
                                }

                                $roleName = $roles[$staff['role']]
                                    ?? ucfirst((string)$staff['role']);

                                $status = $staff['status'] ?? 'inactive';

                                $joined = !empty($staff['created_at'])
                                    ? date('d M Y', strtotime($staff['created_at']))
                                    : '—';

                                $staffPhotoUrl = $resolveStaffPhoto(
                                    $staff['profile_photo'] ?? ''
                                );

                            ?>

                            <tr>

                                <!-- STAFF MEMBER -->

                                <td>

                                    <div class="staff-person">

                                        <?php if ($staffPhotoUrl !== ''): ?>

                                            <img
                                                src="<?= $escape($staffPhotoUrl) ?>?v=<?= (int)@filemtime(
                                                    $projectRoot
                                                        . DIRECTORY_SEPARATOR . 'admin'
                                                        . DIRECTORY_SEPARATOR . 'uploads'
                                                        . DIRECTORY_SEPARATOR . 'staff'
                                                        . DIRECTORY_SEPARATOR . basename((string)($staff['profile_photo'] ?? ''))
                                                ) ?>"
                                                alt="<?= $escape($name) ?> profile photo"
                                                class="directory-avatar-image"
                                                loading="lazy"
                                                onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                                            >

                                            <div class="directory-avatar" style="display:none;">
                                                <?= $escape($initials) ?>
                                            </div>

                                        <?php else: ?>

                                            <div class="directory-avatar">
                                                <?= $escape($initials) ?>
                                            </div>

                                        <?php endif; ?>

                                        <div>

                                            <div class="directory-person-name">
                                                <?= $escape($name) ?>
                                            </div>

                                            <div class="directory-person-email">
                                                <?= $escape($staff['email']) ?>
                                            </div>

                                        </div>

                                    </div>

                                </td>

                                <!-- STAFF ID -->

                                <td>

                                    <span class="directory-staff-id">
                                        <?= $escape($staff['staff_id'] ?: 'Not assigned') ?>
                                    </span>

                                </td>

                                <!-- ROLE -->

                                <td>

                                    <span class="directory-role">
                                        <?= $escape($roleName) ?>
                                    </span>

                                </td>

                                <!-- STATUS -->

                                <td>

                                    <span class="directory-status <?= $status === 'active' ? 'active' : 'inactive' ?>">
                                        <?= $escape($status) ?>
                                    </span>

                                </td>

                                <!-- JOINED DATE -->

                                <td>

                                    <span class="directory-date">
                                        <?= $escape($joined) ?>
                                    </span>

                                </td>

                                <!-- ACTIONS -->

                                <td>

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

                <span>HotelLux Administration</span>

            </footer>

        </section>

    </div>

</div>

<?php
require_once __DIR__ . "/../../includes/footer.php";
?>