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
   CONFIGURATION
========================================================= */

$projectRoot = realpath(__DIR__ . "/../../../");

if ($projectRoot === false) {
    die("Unable to locate project directory.");
}

$roles = [
    'admin'                  => 'Administrator',
    'manager'                => 'Manager',
    'receptionist'           => 'Receptionist',
    'housekeeping'           => 'Housekeeping',
    'accountant'             => 'Accountant',

    'restaurant_manager'     => 'Restaurant Manager',
    'restaurant_supervisor'  => 'Restaurant Supervisor',
    'cashier'                => 'Cashier',
    'waiter'                 => 'Waiter',
    'chef'                   => 'Chef'
];

$restaurantRoles = [
    'restaurant_manager',
    'restaurant_supervisor',
    'cashier',
    'waiter',
    'chef'
];

$departments = [
    'Administration',
    'Front Office',
    'Housekeeping',
    'Food & Beverage',
    'Finance',
    'Maintenance',
    'Security',
    'Human Resources',
    'Sales & Marketing',
    'Other'
];

$employmentTypes = [
    'full_time' => 'Full Time',
    'part_time' => 'Part Time',
    'contract'  => 'Contract',
    'temporary' => 'Temporary',
    'intern'    => 'Intern'
];

$genders = [
    'Male',
    'Female',
    'Other',
    'Prefer not to say'
];

$shifts = [
    'Morning Shift',
    'General Shift',
    'Evening Shift',
    'Night Shift',
    'Rotational Shift'
];

$escape = static function ($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
};

/* =========================================================
   PHOTO HELPERS
========================================================= */

function staffEditNormalizePhoto(string $photo): string
{
    $photo = str_replace('\\', '/', trim($photo));
    $photo = ltrim($photo, '/');

    if (
        $photo === '' ||
        strpos($photo, '..') !== false ||
        !preg_match('/^uploads\/staff\/[a-zA-Z0-9._-]+$/', $photo)
    ) {
        return '';
    }

    return $photo;
}

function staffEditResolvePhoto(string $photo, string $projectRoot): array
{
    $relativePath = staffEditNormalizePhoto($photo);

    if ($relativePath === '') {
        return [
            'url' => '',
            'absolute' => '',
            'exists' => false
        ];
    }

    $fileName = basename($relativePath);

    $candidates = [
        [
            'absolute' => $projectRoot
                . DIRECTORY_SEPARATOR . 'uploads'
                . DIRECTORY_SEPARATOR . 'staff'
                . DIRECTORY_SEPARATOR . $fileName,

            'url' => '/hotel-booking/uploads/staff/'
                . rawurlencode($fileName)
        ],
        [
            'absolute' => $projectRoot
                . DIRECTORY_SEPARATOR . 'admin'
                . DIRECTORY_SEPARATOR . 'uploads'
                . DIRECTORY_SEPARATOR . 'staff'
                . DIRECTORY_SEPARATOR . $fileName,

            'url' => '/hotel-booking/admin/uploads/staff/'
                . rawurlencode($fileName)
        ]
    ];

    foreach ($candidates as $candidate) {
        if (is_file($candidate['absolute'])) {
            return [
                'url' => $candidate['url'],
                'absolute' => $candidate['absolute'],
                'exists' => true
            ];
        }
    }

    return [
        'url' => $candidates[0]['url'],
        'absolute' => $candidates[0]['absolute'],
        'exists' => false
    ];
}

function staffEditValidDate(string $date): bool
{
    if ($date === '') {
        return true;
    }

    $parsed = DateTime::createFromFormat('Y-m-d', $date);

    return $parsed !== false && $parsed->format('Y-m-d') === $date;
}

function staffEditValidPhone(string $phone): bool
{
    if ($phone === '') {
        return true;
    }

    return (bool)preg_match('/^[0-9+\-\s()]{7,20}$/', $phone);
}

function staffEditNullable(string $value): ?string
{
    return $value === '' ? null : $value;
}

/* =========================================================
   VALIDATE STAFF ID
========================================================= */

$staffDbId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$staffDbId || $staffDbId < 1) {
    header("Location: list.php");
    exit();
}

/* =========================================================
   CSRF TOKEN
========================================================= */

if (empty($_SESSION['staff_edit_csrf'])) {
    $_SESSION['staff_edit_csrf'] = bin2hex(random_bytes(32));
}

/* =========================================================
   FETCH STAFF
========================================================= */

$fetchStmt = $conn->prepare("
    SELECT
        a.id,
        a.staff_id,
        a.name,
        a.email,
        a.role,
        a.status,
        a.created_at,

        p.id AS profile_id,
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
    LEFT JOIN staff_profiles p ON p.admin_id = a.id
    WHERE a.id = ?
    LIMIT 1
");

if (!$fetchStmt) {
    error_log("Staff edit fetch error: " . $conn->error);
    die("Unable to load staff information.");
}

$fetchStmt->bind_param("i", $staffDbId);
$fetchStmt->execute();

$staff = $fetchStmt->get_result()->fetch_assoc();

$fetchStmt->close();

if (!$staff) {
    header("Location: list.php?error=not_found");
    exit();
}

/* =========================================================
   CURRENT USER PROTECTION
========================================================= */

$isEditingOwnAccount =
    (int)($_SESSION['admin_id'] ?? 0) === (int)$staff['id'];

/* =========================================================
   FORM DEFAULT VALUES
========================================================= */

$fields = [
    'name'                    => $staff['name'] ?? '',
    'email'                   => $staff['email'] ?? '',
    'role'                    => $staff['role'] ?? 'receptionist',
    'status'                  => $staff['status'] ?? 'active',

    'gender'                  => $staff['gender'] ?? '',
    'date_of_birth'           => $staff['date_of_birth'] ?? '',
    'phone'                   => $staff['phone'] ?? '',
    'alternate_phone'         => $staff['alternate_phone'] ?? '',
    'address'                 => $staff['address'] ?? '',

    'emergency_contact_name'  => $staff['emergency_contact_name'] ?? '',
    'emergency_contact_phone' => $staff['emergency_contact_phone'] ?? '',

    'department'              => $staff['department'] ?? '',
    'designation'             => $staff['designation'] ?? '',
    'employment_type'         => $staff['employment_type'] ?? 'full_time',
    'joining_date'            => $staff['joining_date'] ?? '',
    'reporting_manager'       => $staff['reporting_manager'] ?? '',
    'work_shift'              => $staff['work_shift'] ?? '',
    'work_location'           => $staff['work_location'] ?? '',

    'education'               => $staff['education'] ?? '',
    'experience_years'        => (string)($staff['experience_years'] ?? '0'),
    'previous_employer'       => $staff['previous_employer'] ?? '',
    'skills'                  => $staff['skills'] ?? '',
    'certifications'          => $staff['certifications'] ?? '',
    'languages'               => $staff['languages'] ?? '',
    'notes'                   => $staff['notes'] ?? ''
];

$currentPhoto = $staff['profile_photo'] ?? '';

/* =========================================================
   RESTAURANT STAFF DEFAULT DEPARTMENT
========================================================= */

if (
    in_array($fields['role'], $restaurantRoles, true) &&
    $fields['department'] === ''
) {
    $fields['department'] = 'Food & Beverage';
}

$errors = [];
$successMessage = '';

/* =========================================================
   FORM SUBMISSION
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    foreach ($fields as $key => $default) {
        if (isset($_POST[$key]) && !is_array($_POST[$key])) {
            $fields[$key] = trim((string)$_POST[$key]);
        }
    }

    $fields['email'] = strtolower($fields['email']);

    /* RESTAURANT ROLE DEPARTMENT DEFAULT */

    if (
        in_array($fields['role'], $restaurantRoles, true) &&
        $fields['department'] === ''
    ) {
        $fields['department'] = 'Food & Beverage';
    }

    $password = isset($_POST['password']) && !is_array($_POST['password'])
        ? $_POST['password']
        : '';

    $confirmPassword = isset($_POST['confirm_password']) && !is_array($_POST['confirm_password'])
        ? $_POST['confirm_password']
        : '';

    $csrfToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';

    /* CSRF */

    if (
        empty($_SESSION['staff_edit_csrf']) ||
        !hash_equals($_SESSION['staff_edit_csrf'], $csrfToken)
    ) {
        $errors[] = "Your session has expired. Refresh the page and try again.";
    }

    /* ACCOUNT VALIDATION */

    if (
        $fields['name'] === '' ||
        mb_strlen($fields['name']) < 2 ||
        mb_strlen($fields['name']) > 150
    ) {
        $errors[] = "Name must contain between 2 and 150 characters.";
    }

    if (
        !filter_var($fields['email'], FILTER_VALIDATE_EMAIL) ||
        strlen($fields['email']) > 150
    ) {
        $errors[] = "Please enter a valid email address.";
    }

    if ($isEditingOwnAccount) {
        $fields['role'] = $staff['role'];
        $fields['status'] = $staff['status'];
    }

    if (!array_key_exists($fields['role'], $roles)) {
        $errors[] = "Please select a valid system role.";
    }

    if (!in_array($fields['status'], ['active', 'inactive'], true)) {
        $errors[] = "Please select a valid account status.";
    }

    /* PASSWORD VALIDATION */

    if ($password !== '') {
        if (strlen($password) < 8) {
            $errors[] = "New password must contain at least 8 characters.";
        }

        if ($password !== $confirmPassword) {
            $errors[] = "Password and confirm password do not match.";
        }
    }

    /* PERSONAL INFORMATION */

    if (
        $fields['gender'] !== '' &&
        !in_array($fields['gender'], $genders, true)
    ) {
        $errors[] = "Please select a valid gender.";
    }

    if (!staffEditValidDate($fields['date_of_birth'])) {
        $errors[] = "Please enter a valid date of birth.";
    }

    if (!staffEditValidDate($fields['joining_date'])) {
        $errors[] = "Please enter a valid joining date.";
    }

    if (
        $fields['date_of_birth'] !== '' &&
        $fields['date_of_birth'] > date('Y-m-d')
    ) {
        $errors[] = "Date of birth cannot be in the future.";
    }

    if (
        $fields['joining_date'] !== '' &&
        $fields['joining_date'] > date('Y-m-d')
    ) {
        $errors[] = "Joining date cannot be in the future.";
    }

    if (!staffEditValidPhone($fields['phone'])) {
        $errors[] = "Please enter a valid primary phone number.";
    }

    if (!staffEditValidPhone($fields['alternate_phone'])) {
        $errors[] = "Please enter a valid alternate phone number.";
    }

    if (!staffEditValidPhone($fields['emergency_contact_phone'])) {
        $errors[] = "Please enter a valid emergency contact number.";
    }

    /* EMPLOYMENT VALIDATION */

    if (
        $fields['department'] !== '' &&
        !in_array($fields['department'], $departments, true)
    ) {
        $errors[] = "Please select a valid department.";
    }

    if (!array_key_exists($fields['employment_type'], $employmentTypes)) {
        $errors[] = "Please select a valid employment type.";
    }

    if (
        $fields['work_shift'] !== '' &&
        !in_array($fields['work_shift'], $shifts, true)
    ) {
        $errors[] = "Please select a valid work shift.";
    }

    if (
        !is_numeric($fields['experience_years']) ||
        (float)$fields['experience_years'] < 0 ||
        (float)$fields['experience_years'] > 99.9
    ) {
        $errors[] = "Please enter valid professional experience.";
    }

    $lengthLimits = [
        'designation' => 100,
        'reporting_manager' => 150,
        'work_shift' => 50,
        'work_location' => 150,
        'education' => 150,
        'previous_employer' => 150,
        'emergency_contact_name' => 150
    ];

    foreach ($lengthLimits as $key => $limit) {
        if (mb_strlen($fields[$key]) > $limit) {
            $errors[] = ucfirst(str_replace('_', ' ', $key))
                . " cannot exceed {$limit} characters.";
        }
    }

    /* DUPLICATE EMAIL CHECK */

    if (empty($errors)) {

        $duplicateStmt = $conn->prepare("
            SELECT id
            FROM admins
            WHERE email = ?
              AND id != ?
            LIMIT 1
        ");

        if (!$duplicateStmt) {
            $errors[] = "Unable to validate the email address.";
        } else {

            $duplicateStmt->bind_param("si", $fields['email'], $staffDbId);
            $duplicateStmt->execute();

            $duplicate = $duplicateStmt->get_result()->fetch_assoc();

            $duplicateStmt->close();

            if ($duplicate) {
                $errors[] = "This email address is already used by another account.";
            }
        }
    }

    /* PHOTO VALIDATION */

    $newPhotoPath = null;
    $newPhotoAbsolutePath = null;
    $oldPhotoToDelete = null;

    $allowedPhotoTypes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    $photo = $_FILES['profile_photo'] ?? null;
    $mimeType = '';

    if (
        $photo &&
        isset($photo['error']) &&
        $photo['error'] !== UPLOAD_ERR_NO_FILE
    ) {

        if ($photo['error'] !== UPLOAD_ERR_OK) {
            $errors[] = "Profile photo upload failed.";
        } elseif ($photo['size'] > 2 * 1024 * 1024) {
            $errors[] = "Profile photo must be smaller than 2 MB.";
        } elseif (!is_uploaded_file($photo['tmp_name'])) {
            $errors[] = "Invalid profile photo upload.";
        } else {

            $finfo = finfo_open(FILEINFO_MIME_TYPE);

            $mimeType = $finfo
                ? finfo_file($finfo, $photo['tmp_name'])
                : '';

            if ($finfo) {
                finfo_close($finfo);
            }

            if (!isset($allowedPhotoTypes[$mimeType])) {
                $errors[] = "Only JPG, PNG and WEBP photos are allowed.";
            }
        }
    }

    /* SAVE ACCOUNT AND PROFILE */

    if (empty($errors)) {

        $transactionStarted = false;
        $databaseCommitted = false;

        try {

            /* SAVE NEW PHOTO */

            if ($photo && $photo['error'] === UPLOAD_ERR_OK) {

                $uploadDirectory =
                    $projectRoot . DIRECTORY_SEPARATOR .
                    'admin' . DIRECTORY_SEPARATOR .
                    'uploads' . DIRECTORY_SEPARATOR .
                    'staff' . DIRECTORY_SEPARATOR;

                if (
                    !is_dir($uploadDirectory) &&
                    !mkdir($uploadDirectory, 0755, true) &&
                    !is_dir($uploadDirectory)
                ) {
                    throw new Exception("Unable to create staff photo directory.");
                }

                $extension = $allowedPhotoTypes[$mimeType];

                $fileName = bin2hex(random_bytes(20)) . "." . $extension;

                $newPhotoAbsolutePath = $uploadDirectory . $fileName;
                $newPhotoPath = "uploads/staff/" . $fileName;

                if (!move_uploaded_file($photo['tmp_name'], $newPhotoAbsolutePath)) {
                    throw new Exception("Unable to save profile photo.");
                }
            }

            $conn->begin_transaction();
            $transactionStarted = true;

            /* UPDATE ADMIN ACCOUNT */

            if ($password !== '') {

                $passwordHash = password_hash($password, PASSWORD_DEFAULT);

                $accountStmt = $conn->prepare("
                    UPDATE admins
                    SET
                        name = ?,
                        email = ?,
                        role = ?,
                        status = ?,
                        password = ?
                    WHERE id = ?
                ");

                if (!$accountStmt) {
                    throw new Exception("Unable to prepare account update.");
                }

                $accountStmt->bind_param(
                    "sssssi",
                    $fields['name'],
                    $fields['email'],
                    $fields['role'],
                    $fields['status'],
                    $passwordHash,
                    $staffDbId
                );

            } else {

                $accountStmt = $conn->prepare("
                    UPDATE admins
                    SET
                        name = ?,
                        email = ?,
                        role = ?,
                        status = ?
                    WHERE id = ?
                ");

                if (!$accountStmt) {
                    throw new Exception("Unable to prepare account update.");
                }

                $accountStmt->bind_param(
                    "ssssi",
                    $fields['name'],
                    $fields['email'],
                    $fields['role'],
                    $fields['status'],
                    $staffDbId
                );
            }

            if (!$accountStmt->execute()) {
                throw new Exception("Unable to update staff account.");
            }

            $accountStmt->close();

            /* HANDLE PHOTO */

            $photoToSave = $currentPhoto;

            if ($newPhotoPath !== null) {

                $photoToSave = $newPhotoPath;

                $oldPhotoInfo = staffEditResolvePhoto(
                    (string)$currentPhoto,
                    $projectRoot
                );

                if (
                    $oldPhotoInfo['exists'] &&
                    $oldPhotoInfo['absolute'] !== $newPhotoAbsolutePath
                ) {
                    $oldPhotoToDelete = $oldPhotoInfo['absolute'];
                }
            }

            /* PROFILE DATA */

            $dateOfBirth = staffEditNullable($fields['date_of_birth']);
            $joiningDate = staffEditNullable($fields['joining_date']);

            $experienceYears = (float)$fields['experience_years'];

            $profileStmt = $conn->prepare("
                INSERT INTO staff_profiles (
                    admin_id,
                    gender,
                    date_of_birth,
                    phone,
                    alternate_phone,
                    address,
                    emergency_contact_name,
                    emergency_contact_phone,
                    department,
                    designation,
                    employment_type,
                    joining_date,
                    reporting_manager,
                    work_shift,
                    work_location,
                    education,
                    experience_years,
                    previous_employer,
                    skills,
                    certifications,
                    languages,
                    profile_photo,
                    notes
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
                )
                ON DUPLICATE KEY UPDATE
                    gender = VALUES(gender),
                    date_of_birth = VALUES(date_of_birth),
                    phone = VALUES(phone),
                    alternate_phone = VALUES(alternate_phone),
                    address = VALUES(address),
                    emergency_contact_name = VALUES(emergency_contact_name),
                    emergency_contact_phone = VALUES(emergency_contact_phone),
                    department = VALUES(department),
                    designation = VALUES(designation),
                    employment_type = VALUES(employment_type),
                    joining_date = VALUES(joining_date),
                    reporting_manager = VALUES(reporting_manager),
                    work_shift = VALUES(work_shift),
                    work_location = VALUES(work_location),
                    education = VALUES(education),
                    experience_years = VALUES(experience_years),
                    previous_employer = VALUES(previous_employer),
                    skills = VALUES(skills),
                    certifications = VALUES(certifications),
                    languages = VALUES(languages),
                    profile_photo = VALUES(profile_photo),
                    notes = VALUES(notes)
            ");

            if (!$profileStmt) {
                throw new Exception("Unable to prepare professional profile update.");
            }

            $profileStmt->bind_param(
                "isssssssssssssssdssssss",
                $staffDbId,
                $fields['gender'],
                $dateOfBirth,
                $fields['phone'],
                $fields['alternate_phone'],
                $fields['address'],
                $fields['emergency_contact_name'],
                $fields['emergency_contact_phone'],
                $fields['department'],
                $fields['designation'],
                $fields['employment_type'],
                $joiningDate,
                $fields['reporting_manager'],
                $fields['work_shift'],
                $fields['work_location'],
                $fields['education'],
                $experienceYears,
                $fields['previous_employer'],
                $fields['skills'],
                $fields['certifications'],
                $fields['languages'],
                $photoToSave,
                $fields['notes']
            );

            if (!$profileStmt->execute()) {
                throw new Exception("Unable to update professional staff profile.");
            }

            $profileStmt->close();

            /* COMMIT */

            $conn->commit();

            $transactionStarted = false;
            $databaseCommitted = true;

            /* DELETE OLD PHOTO AFTER COMMIT */

            if (
                $oldPhotoToDelete !== null &&
                is_file($oldPhotoToDelete) &&
                $oldPhotoToDelete !== $newPhotoAbsolutePath
            ) {
                @unlink($oldPhotoToDelete);
            }

            $currentPhoto = $photoToSave;

            /* RELOAD STAFF INFORMATION */

            $reloadStmt = $conn->prepare("
                SELECT
                    a.id,
                    a.staff_id,
                    a.name,
                    a.email,
                    a.role,
                    a.status,
                    a.created_at,

                    p.id AS profile_id,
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
                LEFT JOIN staff_profiles p ON p.admin_id = a.id
                WHERE a.id = ?
                LIMIT 1
            ");

            if (!$reloadStmt) {
                throw new Exception("Changes saved, but refreshed details could not be loaded.");
            }

            $reloadStmt->bind_param("i", $staffDbId);
            $reloadStmt->execute();

            $reloadedStaff = $reloadStmt->get_result()->fetch_assoc();

            $reloadStmt->close();

            if (!$reloadedStaff) {
                throw new Exception("Changes saved, but staff details could not be reloaded.");
            }

            $staff = $reloadedStaff;

            foreach ($fields as $key => $value) {
                if (
                    array_key_exists($key, $staff) &&
                    $staff[$key] !== null
                ) {
                    $fields[$key] = (string)$staff[$key];
                }
            }

            $currentPhoto = $staff['profile_photo'] ?? '';

            if ($isEditingOwnAccount) {

                $_SESSION['admin_name'] = $staff['name'];
                $_SESSION['admin_email'] = $staff['email'];
                $_SESSION['admin_role'] = $staff['role'];
                $_SESSION['admin_staff_id'] = $staff['staff_id'];

                $_SESSION['admin_role_label'] =
                    $roles[$staff['role']] ?? ucfirst($staff['role']);
            }

            $_SESSION['staff_edit_csrf'] = bin2hex(random_bytes(32));

            $successMessage =
                "Staff account and professional profile updated successfully.";

        } catch (Throwable $e) {

            if ($transactionStarted) {
                try {
                    $conn->rollback();
                } catch (Throwable $rollbackError) {
                    error_log("Staff edit rollback error: " . $rollbackError->getMessage());
                }
            }

            if (
                !$databaseCommitted &&
                $newPhotoAbsolutePath !== null &&
                is_file($newPhotoAbsolutePath)
            ) {
                @unlink($newPhotoAbsolutePath);
            }

            error_log("HotelLux staff edit error: " . $e->getMessage());

            $errors[] = $databaseCommitted
                ? "Changes were saved, but the page could not refresh. Reload the page."
                : "Unable to save staff changes. Please check the database and try again.";
        }
    }
}

/* =========================================================
   PHOTO PREVIEW
========================================================= */

$photoInfo = staffEditResolvePhoto(
    (string)$currentPhoto,
    $projectRoot
);

$photoUrl = $photoInfo['url'];
$photoFileExists = $photoInfo['exists'];

/* =========================================================
   DISPLAY INFORMATION
========================================================= */

$joinedDate = !empty($staff['created_at'])
    ? date('d M Y', strtotime($staff['created_at']))
    : '—';

$staffName = trim((string)($fields['name'] ?? 'Staff Member'));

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

$isActive = strtolower((string)$fields['status']) === 'active';

require_once __DIR__ . "/../../includes/header.php";

?>

<!-- FLATPICKR CALENDAR LIBRARY -->
<link
    rel="stylesheet"
    href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css"
>

<style>
/* =========================================================
   HOTELUX — PREMIUM STAFF EDIT EXPERIENCE
========================================================= */

.staff-edit-page {
    --se-primary: #7865ed;
    --se-primary-dark: #5d4acb;
    --se-navy: #171a32;
    --se-text: #30354c;
    --se-muted: #858ba2;
    --se-border: #e9eaf2;
    --se-bg: #f5f6fb;

    width: 100%;
    max-width: 1500px;
    margin: 0 auto;
    padding: 28px 30px 55px;
    color: var(--se-text);
    font-family: inherit;
}

.staff-edit-page *,
.staff-edit-page *::before,
.staff-edit-page *::after {
    box-sizing: border-box;
}

/* =========================================================
   PAGE HEADER
========================================================= */

.se-page-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 25px;
    margin-bottom: 28px;
    padding: 0 0 22px;
    border-bottom: 1px solid #e9eaf2;
}

.se-heading {
    min-width: 0;
}

.se-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    margin-bottom: 11px;
    color: var(--se-primary);
    font-size: 10px;
    font-weight: 850;
    letter-spacing: 2px;
    text-transform: uppercase;
}

.se-eyebrow i {
    font-size: 12px;
}

.se-page-title {
    margin: 0;
    color: var(--se-navy);
    font-size: clamp(27px, 3vw, 35px);
    line-height: 1.2;
    font-weight: 850;
    letter-spacing: -1.2px;
}

.se-page-subtitle {
    margin: 9px 0 0;
    color: var(--se-muted);
    font-size: 12px;
    line-height: 1.7;
}

.se-header-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 10px;
    flex-shrink: 0;
}

.se-button {
    min-height: 43px;
    padding: 0 17px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    border-radius: 10px;
    font-size: 11px;
    font-weight: 750;
    text-decoration: none;
    transition: .25s ease;
    white-space: nowrap;
}

.se-button-back {
    color: #535b75;
    background: #fff;
    border: 1px solid #e7e8f0;
    box-shadow: 0 3px 10px rgba(20,25,60,.035);
}

.se-button-back:hover {
    color: var(--se-primary);
    border-color: #c9c1ff;
    background: #faf9ff;
    transform: translateY(-2px);
}

/* =========================================================
   PROFILE HERO
========================================================= */

.se-profile-banner {
    position: relative;
    overflow: hidden;
    margin-bottom: 25px;
    border: 1px solid rgba(255,255,255,.12);
    border-radius: 19px;
    background: linear-gradient(115deg,#171a34 0%,#292552 55%,#5140a9 100%);
    box-shadow: 0 12px 35px rgba(29,26,75,.15);
}

.se-banner-cover {
    position: absolute;
    inset: 0;
    height: 100%;
    background:
        radial-gradient(circle at 85% 10%,rgba(177,157,255,.34),transparent 25%),
        radial-gradient(circle at 55% 120%,rgba(120,101,237,.34),transparent 38%);
}

.se-banner-cover::before,
.se-banner-cover::after {
    content: "";
    position: absolute;
    border: 1px solid rgba(255,255,255,.10);
    border-radius: 50%;
}

.se-banner-cover::before {
    width: 340px;
    height: 340px;
    right: 7%;
    top: -245px;
    box-shadow: 0 0 0 30px rgba(255,255,255,.025),
                0 0 0 65px rgba(255,255,255,.02);
}

.se-banner-cover::after {
    width: 210px;
    height: 210px;
    right: 25%;
    bottom: -175px;
}

.se-profile-content {
    position: relative;
    z-index: 1;
    display: flex;
    align-items: center;
    gap: 20px;
    padding: 25px 28px;
}

.se-avatar {
    width: 91px;
    height: 91px;
    flex: 0 0 91px;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    border: 4px solid rgba(255,255,255,.9);
    border-radius: 19px;
    color: white;
    background: linear-gradient(135deg,#9888ff,#5140b6);
    box-shadow: 0 9px 25px rgba(0,0,0,.25);
    font-size: 27px;
    font-weight: 850;
}

.se-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.se-profile-details {
    flex: 1;
    min-width: 0;
}

.se-profile-name {
    margin: 0;
    color: #fff;
    font-size: clamp(21px,2.5vw,28px);
    font-weight: 850;
    letter-spacing: -.7px;
    line-height: 1.35;
    overflow-wrap: anywhere;
}

.se-profile-email {
    display: flex;
    align-items: center;
    gap: 9px;
    margin-top: 8px;
    color: rgba(255,255,255,.72);
    font-size: 12px;
    overflow-wrap: anywhere;
}

.se-profile-email i {
    color: #b7aaff;
}

.se-account-status {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 9px 14px;
    border: 1px solid rgba(255,255,255,.13);
    border-radius: 30px;
    font-size: 10px;
    font-weight: 800;
    white-space: nowrap;
    backdrop-filter: blur(8px);
}

.se-account-status::before {
    content: "";
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: currentColor;
    box-shadow: 0 0 10px currentColor;
}

.se-status-active {
    color: #83efbd;
    background: rgba(45,190,125,.13);
}

.se-status-inactive {
    color: #ffb6a9;
    background: rgba(230,100,90,.13);
}

/* =========================================================
   ALERTS
========================================================= */

.se-alert {
    padding: 16px 18px;
    margin-bottom: 20px;
    border-radius: 12px;
    font-size: 12px;
    line-height: 1.8;
}

.se-alert-error {
    color: #a83e48;
    background: #fff1f1;
    border: 1px solid #f5d7dc;
}

.se-alert-success {
    color: #20734f;
    background: #edfaf3;
    border: 1px solid #d2efde;
}

.se-alert ul {
    margin: 7px 0 0;
    padding-left: 20px;
}

/* =========================================================
   MAIN LAYOUT
========================================================= */

.se-form-layout {
    display: grid;
    grid-template-columns: minmax(0,1fr) 300px;
    align-items: start;
    gap: 23px;
}

.se-form-main,
.se-form-sidebar {
    display: flex;
    flex-direction: column;
    gap: 20px;
    min-width: 0;
}

/* =========================================================
   FORM CARDS
========================================================= */

.se-card {
    position: relative;
    min-width: 0;
    padding: 25px;
    overflow: visible;
    background: #fff;
    border: 1px solid #e9eaf2;
    border-radius: 16px;
    box-shadow: 0 5px 22px rgba(24,29,66,.035);
    transition: border-color .25s ease, box-shadow .25s ease;
}

.se-card:hover {
    border-color: #dedaf7;
    box-shadow: 0 9px 28px rgba(24,29,66,.055);
}

.se-card-header {
    display: flex;
    align-items: center;
    gap: 13px;
    padding-bottom: 19px;
    margin-bottom: 22px;
    border-bottom: 1px solid #f0f0f6;
}

.se-card-icon {
    width: 43px;
    height: 43px;
    flex: 0 0 43px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #fff;
    border-radius: 13px;
    background: linear-gradient(135deg,#8875f4,#5c49c6);
    box-shadow: 0 5px 12px rgba(105,85,210,.20);
    font-size: 15px;
}

.se-card-title {
    margin: 0;
    color: var(--se-navy);
    font-size: 15px;
    font-weight: 850;
    letter-spacing: -.3px;
}

.se-card-description {
    margin: 4px 0 0;
    color: var(--se-muted);
    font-size: 10px;
    line-height: 1.6;
}

/* =========================================================
   FORM GRID
========================================================= */

.se-grid {
    display: grid;
    grid-template-columns: repeat(2,minmax(0,1fr));
    gap: 20px 22px;
}

.se-field {
    min-width: 0;
}

.se-field-full {
    grid-column: 1/-1;
}

.se-field label {
    display: block;
    margin-bottom: 8px;
    color: #424961;
    font-size: 11px;
    font-weight: 800;
}

.se-required {
    color: #e15d70;
}

.se-control {
    display: block;
    width: 100%;
    min-width: 0;
    max-width: 100%;
    min-height: 45px;
    padding: 11px 13px;
    border: 1px solid #e2e4ed;
    border-radius: 10px;
    outline: none;
    background: #fafbfe;
    color: #30364c;
    font-family: inherit;
    font-size: 12px;
    line-height: 1.5;
    transition: .22s ease;
}

.se-control:hover {
    border-color: #c9c3ed;
    background: #fff;
}

.se-control:focus {
    border-color: #7865ed;
    background: #fff;
    box-shadow: 0 0 0 4px rgba(120,101,237,.10);
}

.se-control::placeholder {
    color: #a8adbc;
}

.se-control:disabled,
.se-control[readonly] {
    color: #9095a7;
    background: #f1f2f7;
    cursor: not-allowed;
}

textarea.se-control {
    min-height: 100px;
    resize: vertical;
}

/* =========================================================
   RESPONSIVE SELECT DROPDOWNS
========================================================= */

select.se-control {
    display: block;
    width: 100%;
    min-width: 0;
    max-width: 100%;
    min-height: 46px;

    padding: 11px 38px 11px 13px;

    appearance: none;
    -webkit-appearance: none;
    -moz-appearance: none;

    color: #30364c;
    background-color: #fafbfe;

    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%237865ed' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");

    background-repeat: no-repeat;
    background-position: right 13px center;
    background-size: 15px;

    cursor: pointer;
    text-overflow: ellipsis;
    white-space: nowrap;
    overflow: hidden;
}

select.se-control:hover {
    border-color: #c9c3ed;
    background-color: #fff;
}

select.se-control:focus {
    border-color: #7865ed;
    background-color: #fff;
    box-shadow: 0 0 0 4px rgba(120,101,237,.10);
}

select.se-control option {
    color: #30364c;
    background: #fff;
    font-size: 14px;
}

select.se-control:disabled {
    opacity: .75;
    cursor: not-allowed;
}

/* Keep grid items and dropdowns from forcing horizontal overflow */

.se-grid > .se-field,
.se-form-main,
.se-card,
.se-field {
    min-width: 0;
}

.se-field select {
    box-sizing: border-box;
}

.se-help {
    display: block;
    margin-top: 7px;
    color: #969caf;
    font-size: 10px;
    line-height: 1.6;
}

/* =========================================================
   DATE INPUTS
========================================================= */

.se-date-input,
.se-date-input.flatpickr-input {
    width: 100%;
    min-width: 0;
    min-height: 46px;
    padding-right: 42px;
    cursor: pointer;
    background-color: #fafbfe;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='17' height='17' viewBox='0 0 24 24' fill='none' stroke='%237865ed' stroke-width='1.8' stroke-linecap='round' stroke-linejoin='round'%3E%3Crect x='3' y='5' width='18' height='16' rx='2'/%3E%3Cpath d='M16 3v4M8 3v4M3 11h18'/%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: right 13px center;
    background-size: 17px;
}

.se-date-input:hover {
    border-color: #c9c3ed;
    background-color: #fff;
}

/* =========================================================
   STAFF ID
========================================================= */

.se-id-panel {
    display: flex;
    align-items: center;
    gap: 15px;
    padding: 17px;
    border: 1px solid #e7e2ff;
    border-radius: 12px;
    background: linear-gradient(110deg,#f7f5ff,#fff);
}

.se-id-icon {
    width: 45px;
    height: 45px;
    flex: 0 0 45px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #6b56d7;
    background: #ece8ff;
    border-radius: 12px;
    font-size: 16px;
}

.se-id-content {
    min-width: 0;
}

.se-id-content strong {
    display: block;
    color: #493c9c;
    font-size: 14px;
    font-weight: 850;
    letter-spacing: .5px;
    overflow-wrap: anywhere;
}

.se-id-content span {
    display: block;
    margin-top: 5px;
    color: #8985a4;
    font-size: 10px;
}

.se-notice {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 13px 15px;
    margin-top: 15px;
    border: 1px solid #e9e5ff;
    border-radius: 10px;
    background: #f8f7ff;
    color: #70689b;
    font-size: 10px;
    line-height: 1.8;
}

.se-notice i {
    margin-top: 2px;
    color: var(--se-primary);
}

/* =========================================================
   OWN ACCOUNT NOTICE
========================================================= */

.se-self-notice {
    padding: 14px 16px;
    margin-top: 17px;
    border: 1px solid #f0e1bc;
    border-radius: 10px;
    background: #fffaf0;
    color: #896b34;
    font-size: 11px;
    line-height: 1.8;
}

/* =========================================================
   PHOTO UPLOAD
========================================================= */

.se-photo-area {
    display: flex;
    align-items: center;
    gap: 18px;
    margin-bottom: 17px;
}

.se-photo-preview {
    width: 100px;
    height: 100px;
    flex: 0 0 100px;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    border: 2px dashed #d7d1f7;
    border-radius: 16px;
    background: #f5f3ff;
    color: #7764dc;
    font-size: 27px;
}

.se-photo-preview img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.se-photo-info {
    min-width: 0;
    color: #858da1;
    font-size: 11px;
    line-height: 1.9;
    overflow-wrap: anywhere;
}

.se-photo-info strong {
    color: #414860;
    font-size: 12px;
}

/* =========================================================
   PASSWORD
========================================================= */

.se-password-wrap {
    position: relative;
}

.se-password-wrap .se-control {
    padding-right: 47px;
}

.se-password-toggle {
    position: absolute;
    top: 0;
    right: 0;
    width: 45px;
    height: 45px;
    border: 0;
    background: transparent;
    color: #8c91a4;
    cursor: pointer;
}

.se-password-toggle:hover {
    color: var(--se-primary);
}

/* =========================================================
   SIDEBAR
========================================================= */

.se-side-panel {
    position: relative;
    overflow: hidden;
    padding: 24px;
    border: 1px solid rgba(255,255,255,.08);
    border-radius: 16px;
    background: linear-gradient(145deg,#171a34,#30295f 65%,#5946bd);
    box-shadow: 0 9px 25px rgba(30,25,80,.13);
}

.se-side-panel::after {
    content: "";
    position: absolute;
    width: 170px;
    height: 170px;
    right: -90px;
    bottom: -105px;
    border: 1px solid rgba(255,255,255,.15);
    border-radius: 50%;
    box-shadow: 0 0 0 20px rgba(255,255,255,.025);
}

.se-side-panel-icon {
    position: relative;
    z-index: 1;
    width: 48px;
    height: 48px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #fff;
    border: 1px solid rgba(255,255,255,.15);
    border-radius: 14px;
    background: rgba(255,255,255,.12);
    font-size: 18px;
}

.se-side-panel h3 {
    position: relative;
    z-index: 1;
    margin: 18px 0 8px;
    color: #fff;
    font-size: 17px;
    font-weight: 850;
}

.se-side-panel p {
    position: relative;
    z-index: 1;
    margin: 0;
    color: rgba(255,255,255,.72);
    font-size: 11px;
    line-height: 1.9;
}

.se-side-card {
    padding: 21px;
    border: 1px solid #e9eaf2;
    border-radius: 15px;
    background: #fff;
    box-shadow: 0 5px 20px rgba(24,29,66,.035);
}

.se-side-card-title {
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 0 0 17px;
    color: var(--se-navy);
    font-size: 13px;
    font-weight: 850;
}

.se-side-card-title i {
    color: var(--se-primary);
}

.se-side-row {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    padding: 12px 0;
    border-bottom: 1px solid #f0f1f6;
}

.se-side-row:first-of-type {
    padding-top: 0;
}

.se-side-row:last-child {
    padding-bottom: 0;
    border-bottom: 0;
}

.se-side-label {
    color: #8a90a3;
    font-size: 10px;
    line-height: 1.7;
}

.se-side-value {
    color: #343b53;
    font-size: 10px;
    font-weight: 800;
    text-align: right;
    line-height: 1.7;
    overflow-wrap: anywhere;
}

/* =========================================================
   ACTION BAR
========================================================= */

.se-form-actions {
    position: sticky;
    z-index: 5;
    bottom: 12px;
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 11px;
    padding: 15px 17px;
    margin-top: 4px;
    border: 1px solid rgba(230,231,242,.9);
    border-radius: 14px;
    background: rgba(255,255,255,.94);
    box-shadow: 0 9px 30px rgba(25,28,65,.10);
    backdrop-filter: blur(14px);
}

.se-action-button {
    min-height: 44px;
    padding: 0 20px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    border-radius: 10px;
    font-family: inherit;
    font-size: 11px;
    font-weight: 850;
    text-decoration: none;
    cursor: pointer;
    transition: .22s ease;
}

.se-cancel-button {
    color: #636b81;
    border: 1px solid #e4e6ee;
    background: #fff;
}

.se-cancel-button:hover {
    color: #333b55;
    background: #f7f8fc;
}

.se-save-button {
    color: #fff;
    border: 1px solid #6956d8;
    background: linear-gradient(110deg,#8170f2,#5b47c6);
    box-shadow: 0 5px 14px rgba(104,83,210,.23);
}

.se-save-button:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 19px rgba(104,83,210,.30);
}

.se-save-button:disabled {
    opacity: .7;
    cursor: wait;
    transform: none;
}

.se-button:focus-visible,
.se-action-button:focus-visible,
.se-password-toggle:focus-visible {
    outline: 3px solid rgba(120,101,237,.3);
    outline-offset: 3px;
}

/* =========================================================
   FLATPICKR DESKTOP
========================================================= */

.flatpickr-calendar {
    font-family: inherit !important;
    border: 1px solid #e9eaf2 !important;
    border-radius: 13px !important;
    box-shadow: 0 15px 45px rgba(25,28,65,.17) !important;
    overflow: hidden;
    z-index: 100001 !important;
}

.flatpickr-calendar.open {
    z-index: 100001 !important;
}

.flatpickr-day.selected,
.flatpickr-day.startRange,
.flatpickr-day.endRange,
.flatpickr-day.selected:hover {
    background: #7865ed !important;
    border-color: #7865ed !important;
}

.flatpickr-day.today {
    border-color: #7865ed !important;
}

.flatpickr-months .flatpickr-month {
    height: 42px !important;
}

.flatpickr-current-month {
    font-size: 14px !important;
}

.flatpickr-weekday {
    color: #777f98 !important;
    font-weight: 700 !important;
}

/* =========================================================
   MOBILE CALENDAR OVERLAY
========================================================= */

.se-calendar-overlay {
    position: fixed;
    inset: 0;
    z-index: 100000;
    display: none;
    background: rgba(15,18,39,.48);
    backdrop-filter: blur(3px);
    -webkit-backdrop-filter: blur(3px);
}

.se-calendar-overlay.is-visible {
    display: block;
}

/* =========================================================
   RESPONSIVE
========================================================= */

@media(max-width:1100px) {
    .se-form-layout {
        grid-template-columns: minmax(0,1fr) 265px;
        gap: 16px;
    }

    .se-card {
        padding: 21px;
    }
}

@media(max-width:900px) {
    .se-form-layout {
        grid-template-columns: 1fr;
    }

    .se-form-sidebar {
        display: grid;
        grid-template-columns: repeat(2,minmax(0,1fr));
        align-items: start;
    }

    .se-side-panel {
        grid-column: 1/-1;
    }
}

/* TABLET AND MOBILE */

@media(max-width:650px) {

    .staff-edit-page {
        padding: 18px 13px 35px;
    }

    .se-page-header {
        align-items: flex-start;
        flex-direction: column;
        gap: 15px;
        padding-bottom: 19px;
        margin-bottom: 22px;
    }

    .se-header-actions {
        width: 100%;
        justify-content: flex-start;
    }

    .se-header-actions .se-button {
        flex: 1;
    }

    .se-profile-content {
        align-items: flex-start;
        flex-wrap: wrap;
        gap: 13px;
        padding: 20px;
    }

    .se-avatar {
        width: 75px;
        height: 75px;
        flex-basis: 75px;
        border-radius: 15px;
    }

    .se-profile-details {
        flex: 1 1 calc(100% - 90px);
        padding-top: 4px;
    }

    .se-profile-name {
        font-size: 20px;
    }

    .se-account-status {
        margin-left: 88px;
    }

    .se-card {
        padding: 17px;
        border-radius: 13px;
    }

    .se-card-header {
        margin-bottom: 18px;
    }

    .se-form-sidebar {
        display: flex;
    }

    .se-form-actions {
        flex-direction: column-reverse;
        bottom: 8px;
    }

    .se-action-button {
        width: 100%;
    }

    .se-grid {
        grid-template-columns: repeat(2,minmax(0,1fr));
        gap: 17px 13px;
    }

    .se-field {
        min-width: 0;
    }

    .se-control {
        min-height: 46px;
        font-size: 13px;
    }

    /* MOBILE DROPDOWN IMPROVEMENTS */

    select.se-control {
        width: 100%;
        min-width: 0;
        max-width: 100%;
        min-height: 48px;

        padding: 12px 36px 12px 12px;

        font-size: 16px;
        line-height: 1.4;

        border-radius: 10px;

        background-position: right 10px center;
        background-size: 14px;

        -webkit-tap-highlight-color: transparent;
        touch-action: manipulation;
    }

    select.se-control option {
        font-size: 16px;
        padding: 12px;
    }

    select.se-control:focus {
        outline: none;
        border-color: #7865ed;
        box-shadow: 0 0 0 3px rgba(120,101,237,.12);
    }

    /* Center Flatpickr calendar on mobile */

    .flatpickr-calendar.mobile-centered-calendar {
        position: fixed !important;
        top: 50% !important;
        left: 50% !important;
        right: auto !important;
        bottom: auto !important;
        transform: translate(-50%,-50%) !important;

        width: min(330px, calc(100vw - 24px)) !important;
        min-width: 0 !important;
        max-width: calc(100vw - 24px) !important;

        margin: 0 !important;
        padding: 0 !important;

        z-index: 100001 !important;
        overflow: hidden !important;
        border-radius: 15px !important;
    }

    .flatpickr-calendar.mobile-centered-calendar::before,
    .flatpickr-calendar.mobile-centered-calendar::after {
        display: none !important;
    }

    .flatpickr-calendar.mobile-centered-calendar .flatpickr-innerContainer,
    .flatpickr-calendar.mobile-centered-calendar .flatpickr-rContainer,
    .flatpickr-calendar.mobile-centered-calendar .flatpickr-days,
    .flatpickr-calendar.mobile-centered-calendar .dayContainer {
        width: 100% !important;
        min-width: 0 !important;
        max-width: 100% !important;
    }

    .flatpickr-calendar.mobile-centered-calendar .flatpickr-days {
        overflow: hidden !important;
    }

    .flatpickr-calendar.mobile-centered-calendar .dayContainer {
        justify-content: space-around !important;
    }

    .flatpickr-calendar.mobile-centered-calendar .flatpickr-day {
        flex-basis: 14.2857% !important;
        max-width: 14.2857% !important;
        height: 38px !important;
        line-height: 38px !important;
        margin: 0 !important;
    }

    .flatpickr-calendar.mobile-centered-calendar .flatpickr-months {
        padding-top: 5px;
    }

    .flatpickr-calendar.mobile-centered-calendar .flatpickr-current-month {
        font-size: 14px !important;
    }

    .flatpickr-calendar.mobile-centered-calendar .flatpickr-weekdays {
        width: 100% !important;
    }

    .flatpickr-calendar.mobile-centered-calendar .flatpickr-weekday {
        flex-basis: 14.2857% !important;
        max-width: 14.2857% !important;
    }

    .flatpickr-calendar.mobile-centered-calendar .flatpickr-time {
        max-width: 100% !important;
    }

    .flatpickr-calendar.mobile-centered-calendar .flatpickr-months .flatpickr-month {
        height: 42px !important;
    }

    .flatpickr-calendar.mobile-centered-calendar .flatpickr-prev-month,
    .flatpickr-calendar.mobile-centered-calendar .flatpickr-next-month {
        padding: 10px !important;
    }
}

/* SMALL MOBILE */

@media(max-width:420px) {

    .staff-edit-page {
        padding-left: 10px;
        padding-right: 10px;
    }

    .se-grid {
        grid-template-columns: 1fr;
        gap: 16px;
    }

    .se-field-full {
        grid-column: auto;
    }

    .se-profile-content {
        padding: 16px;
    }

    .se-profile-name {
        font-size: 17px;
    }

    .se-photo-area {
        align-items: flex-start;
        flex-direction: column;
    }

    .se-header-actions {
        flex-direction: column;
    }

    .se-header-actions .se-button {
        width: 100%;
    }

    .se-account-status {
        margin-left: 0;
    }

    select.se-control {
        min-height: 49px;
        font-size: 16px;
        padding-left: 12px;
        padding-right: 35px;
    }

    .flatpickr-calendar.mobile-centered-calendar {
        width: calc(100vw - 20px) !important;
        max-width: calc(100vw - 20px) !important;
    }
}

/* VERY SMALL SCREEN */

@media(max-width:340px) {

    .se-card {
        padding: 13px;
    }

    .se-card-header {
        gap: 10px;
    }

    .se-card-icon {
        width: 38px;
        height: 38px;
        flex-basis: 38px;
    }

    .se-id-panel {
        align-items: flex-start;
        padding: 12px;
    }

    .se-avatar {
        width: 65px;
        height: 65px;
        flex-basis: 65px;
    }

    select.se-control {
        padding-left: 10px;
        padding-right: 31px;
        background-position: right 8px center;
    }
}

/* REDUCE MOTION */

@media(prefers-reduced-motion:reduce) {
    .staff-edit-page *,
    .staff-edit-page *::before,
    .staff-edit-page *::after {
        scroll-behavior: auto !important;
        transition-duration: .01ms !important;
    }
}
</style>

<div class="staff-edit-page">

    <!-- PAGE HEADER -->

    <div class="se-page-header">

        <div class="se-heading">

            <div class="se-eyebrow">
                <i class="fas fa-users"></i>
                PEOPLE MANAGEMENT
            </div>

            <h1 class="se-page-title">Edit Staff Profile</h1>

            <p class="se-page-subtitle">
                Update employee details, employment information and account settings.
            </p>

        </div>

        <div class="se-header-actions">

            <a href="list.php" class="se-button se-button-back">
                <i class="fas fa-arrow-left"></i>
                Back to Staff
            </a>

            <a href="view.php?id=<?= (int)$staff['id'] ?>" class="se-button se-button-back">
                <i class="fas fa-eye"></i>
                View Profile
            </a>

        </div>

    </div>

    <!-- ALERTS -->

    <?php if (!empty($errors)): ?>

        <div class="se-alert se-alert-error">

            <strong>
                <i class="fas fa-exclamation-circle"></i>
                Please correct the following:
            </strong>

            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= $escape($error) ?></li>
                <?php endforeach; ?>
            </ul>

        </div>

    <?php endif; ?>

    <?php if ($successMessage !== ''): ?>

        <div class="se-alert se-alert-success">
            <i class="fas fa-check-circle"></i>
            <?= $escape($successMessage) ?>
        </div>

    <?php endif; ?>

    <!-- PROFILE SUMMARY -->

    <section class="se-profile-banner">

        <div class="se-banner-cover"></div>

        <div class="se-profile-content">

            <div class="se-avatar" id="seAvatar">

                <?php if ($photoUrl !== ''): ?>

                    <img
                        id="currentStaffPhoto"
                        src="<?= $escape($photoUrl) ?>?v=<?= time() ?>"
                        alt="<?= $escape($staffName) ?> profile photo"
                        onerror="
                            this.style.display='none';
                            document.getElementById('seAvatar').textContent='<?= $escape($initials) ?>';
                        "
                    >

                <?php else: ?>

                    <?= $escape($initials) ?>

                <?php endif; ?>

            </div>

            <div class="se-profile-details">

                <h2 class="se-profile-name">
                    <?= $escape($staffName) ?>
                </h2>

                <div class="se-profile-email">
                    <i class="fas fa-envelope"></i>
                    <?= $escape($fields['email']) ?>
                </div>

            </div>

            <span class="se-account-status <?= $isActive ? 'se-status-active' : 'se-status-inactive' ?>">
                <?= $isActive ? 'Active Account' : 'Inactive Account' ?>
            </span>

        </div>

    </section>

    <!-- FORM AND SIDEBAR -->

    <form
        method="POST"
        class="staff-edit-form"
        enctype="multipart/form-data"
        autocomplete="off"
    >

        <input
            type="hidden"
            name="csrf_token"
            value="<?= $escape($_SESSION['staff_edit_csrf']) ?>"
        >

        <div class="se-form-layout">

            <div class="se-form-main">

                <!-- STAFF IDENTIFICATION -->

                <section class="se-card">

                    <div class="se-card-header">

                        <div class="se-card-icon">
                            <i class="fas fa-id-card"></i>
                        </div>

                        <div class="se-card-heading">
                            <h3 class="se-card-title">Staff Identification</h3>
                            <p class="se-card-description">
                                Permanent employee identification
                            </p>
                        </div>

                    </div>

                    <div class="se-id-panel">

                        <div class="se-id-icon">
                            <i class="fas fa-user-tie"></i>
                        </div>

                        <div class="se-id-content">

                            <strong>
                                <?= $escape($staff['staff_id'] ?: 'Not assigned') ?>
                            </strong>

                            <span>
                                Permanent Staff ID · Account created <?= $escape($joinedDate) ?>
                            </span>

                        </div>

                    </div>

                    <div class="se-notice">
                        <i class="fas fa-info-circle"></i>
                        <span>
                            Staff ID is permanent and cannot be changed from this form.
                        </span>
                    </div>

                </section>

                <!-- PERSONAL INFORMATION -->

                <section class="se-card">

                    <div class="se-card-header">

                        <div class="se-card-icon">
                            <i class="fas fa-user"></i>
                        </div>

                        <div class="se-card-heading">
                            <h3 class="se-card-title">Personal Information</h3>
                            <p class="se-card-description">
                                Employee identity and contact details
                            </p>
                        </div>

                    </div>

                    <div class="se-grid">

                        <div class="se-field">
                            <label for="editName">Full Name <span class="se-required">*</span></label>

                            <input
                                type="text"
                                id="editName"
                                name="name"
                                class="se-control"
                                value="<?= $escape($fields['name']) ?>"
                                maxlength="150"
                                required
                            >
                        </div>

                        <div class="se-field">
                            <label for="editEmail">Email Address <span class="se-required">*</span></label>

                            <input
                                type="email"
                                id="editEmail"
                                name="email"
                                class="se-control"
                                value="<?= $escape($fields['email']) ?>"
                                maxlength="150"
                                required
                            >
                        </div>

                        <div class="se-field">
                            <label for="editGender">Gender</label>

                            <select id="editGender" name="gender" class="se-control">
                                <option value="">Select gender</option>

                                <?php foreach ($genders as $gender): ?>
                                    <option
                                        value="<?= $escape($gender) ?>"
                                        <?= $fields['gender'] === $gender ? 'selected' : '' ?>
                                    >
                                        <?= $escape($gender) ?>
                                    </option>
                                <?php endforeach; ?>

                            </select>
                        </div>

                        <div class="se-field">
                            <label for="editDOB">Date of Birth</label>

                            <input
                                type="text"
                                id="editDOB"
                                name="date_of_birth"
                                class="se-control se-date-input js-staff-date"
                                value="<?= $escape($fields['date_of_birth']) ?>"
                                placeholder="Select date of birth"
                                inputmode="none"
                                autocomplete="off"
                            >
                        </div>

                        <div class="se-field">
                            <label for="editPhone">Primary Phone</label>

                            <input
                                type="tel"
                                id="editPhone"
                                name="phone"
                                class="se-control"
                                maxlength="20"
                                placeholder="+91 98765 43210"
                                value="<?= $escape($fields['phone']) ?>"
                            >
                        </div>

                        <div class="se-field">
                            <label for="editAlternatePhone">Alternate Phone</label>

                            <input
                                type="tel"
                                id="editAlternatePhone"
                                name="alternate_phone"
                                class="se-control"
                                maxlength="20"
                                value="<?= $escape($fields['alternate_phone']) ?>"
                            >
                        </div>

                        <div class="se-field se-field-full">
                            <label for="editAddress">Residential Address</label>

                            <textarea
                                id="editAddress"
                                name="address"
                                class="se-control"
                            ><?= $escape($fields['address']) ?></textarea>
                        </div>

                    </div>

                </section>

                <!-- EMERGENCY CONTACT -->

                <section class="se-card">

                    <div class="se-card-header">

                        <div class="se-card-icon">
                            <i class="fas fa-phone-volume"></i>
                        </div>

                        <div class="se-card-heading">
                            <h3 class="se-card-title">Emergency Contact</h3>
                            <p class="se-card-description">
                                Emergency contact information
                            </p>
                        </div>

                    </div>

                    <div class="se-grid">

                        <div class="se-field">
                            <label for="editEmergencyName">Contact Person Name</label>

                            <input
                                type="text"
                                id="editEmergencyName"
                                name="emergency_contact_name"
                                class="se-control"
                                maxlength="150"
                                value="<?= $escape($fields['emergency_contact_name']) ?>"
                            >
                        </div>

                        <div class="se-field">
                            <label for="editEmergencyPhone">Emergency Phone</label>

                            <input
                                type="tel"
                                id="editEmergencyPhone"
                                name="emergency_contact_phone"
                                class="se-control"
                                maxlength="20"
                                value="<?= $escape($fields['emergency_contact_phone']) ?>"
                            >
                        </div>

                    </div>

                </section>

                <!-- EMPLOYMENT INFORMATION -->

                <section class="se-card">

                    <div class="se-card-header">

                        <div class="se-card-icon">
                            <i class="fas fa-briefcase"></i>
                        </div>

                        <div class="se-card-heading">
                            <h3 class="se-card-title">Employment Information</h3>
                            <p class="se-card-description">
                                Department, designation and work details
                            </p>
                        </div>

                    </div>

                    <div class="se-grid">

                        <div class="se-field">
                            <label for="editRole">System Access Role <span class="se-required">*</span></label>

                            <select
                                id="editRole"
                                name="role"
                                class="se-control"
                                <?= $isEditingOwnAccount ? 'disabled' : '' ?>
                            >

                                <?php foreach ($roles as $key => $label): ?>
                                    <option
                                        value="<?= $escape($key) ?>"
                                        <?= $fields['role'] === $key ? 'selected' : '' ?>
                                    >
                                        <?= $escape($label) ?>
                                    </option>
                                <?php endforeach; ?>

                            </select>

                            <span class="se-help">
                                Controls the employee's system permissions.
                            </span>
                        </div>

                        <div class="se-field">
                            <label for="editStatus">Login Account Status <span class="se-required">*</span></label>

                            <select
                                id="editStatus"
                                name="status"
                                class="se-control"
                                <?= $isEditingOwnAccount ? 'disabled' : '' ?>
                            >
                                <option value="active" <?= $fields['status'] === 'active' ? 'selected' : '' ?>>
                                    Active
                                </option>

                                <option value="inactive" <?= $fields['status'] === 'inactive' ? 'selected' : '' ?>>
                                    Inactive
                                </option>
                            </select>
                        </div>

                        <div class="se-field">
                            <label for="editDepartment">Department</label>

                            <select id="editDepartment" name="department" class="se-control">
                                <option value="">Select department</option>

                                <?php foreach ($departments as $department): ?>
                                    <option
                                        value="<?= $escape($department) ?>"
                                        <?= $fields['department'] === $department ? 'selected' : '' ?>
                                    >
                                        <?= $escape($department) ?>
                                    </option>
                                <?php endforeach; ?>

                            </select>
                        </div>

                        <div class="se-field">
                            <label for="editDesignation">Job Designation</label>

                            <input
                                type="text"
                                id="editDesignation"
                                name="designation"
                                class="se-control"
                                maxlength="100"
                                placeholder="e.g. Front Office Executive"
                                value="<?= $escape($fields['designation']) ?>"
                            >
                        </div>

                        <div class="se-field">
                            <label for="editEmploymentType">Employment Type</label>

                            <select id="editEmploymentType" name="employment_type" class="se-control">

                                <?php foreach ($employmentTypes as $key => $label): ?>
                                    <option
                                        value="<?= $escape($key) ?>"
                                        <?= $fields['employment_type'] === $key ? 'selected' : '' ?>
                                    >
                                        <?= $escape($label) ?>
                                    </option>
                                <?php endforeach; ?>

                            </select>
                        </div>

                        <div class="se-field">
                            <label for="editJoiningDate">Joining Date</label>

                            <input
                                type="text"
                                id="editJoiningDate"
                                name="joining_date"
                                class="se-control se-date-input js-staff-date"
                                value="<?= $escape($fields['joining_date']) ?>"
                                placeholder="Select joining date"
                                inputmode="none"
                                autocomplete="off"
                            >
                        </div>

                        <div class="se-field">
                            <label for="editManager">Reporting Manager</label>

                            <input
                                type="text"
                                id="editManager"
                                name="reporting_manager"
                                class="se-control"
                                maxlength="150"
                                value="<?= $escape($fields['reporting_manager']) ?>"
                            >
                        </div>

                        <div class="se-field">
                            <label for="editShift">Work Shift</label>

                            <select id="editShift" name="work_shift" class="se-control">
                                <option value="">Select work shift</option>

                                <?php foreach ($shifts as $shift): ?>
                                    <option
                                        value="<?= $escape($shift) ?>"
                                        <?= $fields['work_shift'] === $shift ? 'selected' : '' ?>
                                    >
                                        <?= $escape($shift) ?>
                                    </option>
                                <?php endforeach; ?>

                            </select>
                        </div>

                        <div class="se-field se-field-full">
                            <label for="editLocation">Work Location</label>

                            <input
                                type="text"
                                id="editLocation"
                                name="work_location"
                                class="se-control"
                                maxlength="150"
                                value="<?= $escape($fields['work_location']) ?>"
                                placeholder="e.g. HotelLux - Ahmedabad"
                            >
                        </div>

                    </div>

                    <?php if ($isEditingOwnAccount): ?>

                        <div class="se-self-notice">
                            <i class="fas fa-shield-alt"></i>
                            You are editing your own account. Your system role and login
                            status cannot be changed here.
                        </div>

                    <?php endif; ?>

                </section>

                <!-- PROFESSIONAL INFORMATION -->

                <section class="se-card">

                    <div class="se-card-header">

                        <div class="se-card-icon">
                            <i class="fas fa-graduation-cap"></i>
                        </div>

                        <div class="se-card-heading">
                            <h3 class="se-card-title">Professional Information</h3>
                            <p class="se-card-description">
                                Education, experience and professional skills
                            </p>
                        </div>

                    </div>

                    <div class="se-grid">

                        <div class="se-field">
                            <label for="editEducation">Education / Qualification</label>

                            <input
                                type="text"
                                id="editEducation"
                                name="education"
                                class="se-control"
                                maxlength="150"
                                value="<?= $escape($fields['education']) ?>"
                            >
                        </div>

                        <div class="se-field">
                            <label for="editExperience">Total Experience (Years)</label>

                            <input
                                type="number"
                                id="editExperience"
                                name="experience_years"
                                class="se-control"
                                min="0"
                                max="99.9"
                                step="0.1"
                                value="<?= $escape($fields['experience_years']) ?>"
                            >
                        </div>

                        <div class="se-field se-field-full">
                            <label for="editPreviousEmployer">Previous Employer</label>

                            <input
                                type="text"
                                id="editPreviousEmployer"
                                name="previous_employer"
                                class="se-control"
                                maxlength="150"
                                value="<?= $escape($fields['previous_employer']) ?>"
                            >
                        </div>

                        <div class="se-field se-field-full">
                            <label for="editSkills">Professional Skills</label>

                            <textarea
                                id="editSkills"
                                name="skills"
                                class="se-control"
                                placeholder="Guest handling, front desk operations, billing..."
                            ><?= $escape($fields['skills']) ?></textarea>
                        </div>

                        <div class="se-field">
                            <label for="editCertifications">Certifications</label>

                            <textarea
                                id="editCertifications"
                                name="certifications"
                                class="se-control"
                            ><?= $escape($fields['certifications']) ?></textarea>
                        </div>

                        <div class="se-field">
                            <label for="editLanguages">Languages Known</label>

                            <textarea
                                id="editLanguages"
                                name="languages"
                                class="se-control"
                                placeholder="English, Hindi, Gujarati..."
                            ><?= $escape($fields['languages']) ?></textarea>
                        </div>

                    </div>

                </section>

                <!-- PROFILE PHOTO AND NOTES -->

                <section class="se-card">

                    <div class="se-card-header">

                        <div class="se-card-icon">
                            <i class="fas fa-camera"></i>
                        </div>

                        <div class="se-card-heading">
                            <h3 class="se-card-title">Profile & Additional Information</h3>
                            <p class="se-card-description">
                                Manage profile photo and internal notes
                            </p>
                        </div>

                    </div>

                    <div class="se-field se-field-full">

                        <label>Current Profile Photo</label>

                        <div class="se-photo-area">

                            <div class="se-photo-preview" id="sePhotoPreview">

                                <?php if ($photoUrl !== ''): ?>

                                    <img
                                        id="editPhotoPreview"
                                        src="<?= $escape($photoUrl) ?>?v=<?= time() ?>"
                                        alt="Current staff photo"
                                        onerror="
                                            this.style.display='none';
                                            document.getElementById('sePhotoPreview').innerHTML='<i class=\'fas fa-user\'></i>';
                                        "
                                    >

                                <?php else: ?>

                                    <i class="fas fa-user"></i>

                                <?php endif; ?>

                            </div>

                            <div class="se-photo-info">

                                <?php if ($photoFileExists): ?>

                                    <strong>Current photo found.</strong>

                                <?php elseif ($currentPhoto !== ''): ?>

                                    <strong>Photo file not found.</strong>

                                <?php else: ?>

                                    <strong>No profile photo uploaded yet.</strong>

                                <?php endif; ?>

                                <br>
                                Select a new image below to replace the current photo.
                                <br>
                                JPG, PNG or WEBP · Maximum 2 MB.

                            </div>

                        </div>

                        <input
                            type="file"
                            id="editPhoto"
                            name="profile_photo"
                            class="se-control"
                            accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                        >

                        <span class="se-help">
                            Leave this field empty to keep the existing profile photo.
                        </span>

                    </div>

                    <div class="se-grid" style="margin-top:20px;">

                        <div class="se-field se-field-full">
                            <label for="editNotes">Internal Staff Notes</label>

                            <textarea
                                id="editNotes"
                                name="notes"
                                class="se-control"
                                placeholder="Additional internal information about this employee..."
                            ><?= $escape($fields['notes']) ?></textarea>
                        </div>

                    </div>

                </section>

                <!-- PASSWORD -->

                <section class="se-card">

                    <div class="se-card-header">

                        <div class="se-card-icon">
                            <i class="fas fa-lock"></i>
                        </div>

                        <div class="se-card-heading">
                            <h3 class="se-card-title">Reset Login Password</h3>
                            <p class="se-card-description">
                                Optionally update the employee's login password
                            </p>
                        </div>

                    </div>

                    <div class="se-grid">

                        <div class="se-field">

                            <label for="editPassword">New Password</label>

                            <div class="se-password-wrap">

                                <input
                                    type="password"
                                    id="editPassword"
                                    name="password"
                                    class="se-control"
                                    placeholder="Leave blank to keep current password"
                                    minlength="8"
                                    autocomplete="new-password"
                                >

                                <button
                                    type="button"
                                    class="se-password-toggle"
                                    data-target="editPassword"
                                    aria-label="Show password"
                                >
                                    <i class="far fa-eye"></i>
                                </button>

                            </div>

                            <span class="se-help">
                                Minimum 8 characters. Leave blank to keep the existing password.
                            </span>

                        </div>

                        <div class="se-field">

                            <label for="editConfirmPassword">Confirm New Password</label>

                            <div class="se-password-wrap">

                                <input
                                    type="password"
                                    id="editConfirmPassword"
                                    name="confirm_password"
                                    class="se-control"
                                    placeholder="Confirm new password"
                                    minlength="8"
                                    autocomplete="new-password"
                                >

                                <button
                                    type="button"
                                    class="se-password-toggle"
                                    data-target="editConfirmPassword"
                                    aria-label="Show password"
                                >
                                    <i class="far fa-eye"></i>
                                </button>

                            </div>

                        </div>

                    </div>

                    <div class="se-notice">
                        <i class="fas fa-shield-alt"></i>
                        <span>
                            Password is optional. If both password fields are left blank,
                            the current login password will remain unchanged.
                        </span>
                    </div>

                </section>

                <!-- FORM ACTIONS -->

                <div class="se-form-actions">

                    <a href="list.php" class="se-action-button se-cancel-button">
                        Cancel
                    </a>

                    <button type="submit" class="se-action-button se-save-button">
                        <i class="fas fa-save"></i>
                        Save Staff Changes
                    </button>

                </div>

            </div>

            <!-- SIDEBAR -->

            <aside class="se-form-sidebar">

                <div class="se-side-panel">

                    <div class="se-side-panel-icon">
                        <i class="fas fa-user-shield"></i>
                    </div>

                    <h3>Staff Account</h3>

                    <p>
                        Manage employee details and account access securely
                        through the HotelLux administration system.
                    </p>

                </div>

                <section class="se-side-card">

                    <h3 class="se-side-card-title">
                        <i class="fas fa-info-circle"></i>
                        Account Overview
                    </h3>

                    <div class="se-side-row">

                        <span class="se-side-label">Account ID</span>

                        <span class="se-side-value">
                            #<?= (int)$staff['id'] ?>
                        </span>

                    </div>

                    <div class="se-side-row">

                        <span class="se-side-label">Staff ID</span>

                        <span class="se-side-value">
                            <?= $escape($staff['staff_id'] ?: 'Not assigned') ?>
                        </span>

                    </div>

                    <div class="se-side-row">

                        <span class="se-side-label">Role</span>

                        <span class="se-side-value">
                            <?= $escape($roles[$fields['role']] ?? ucfirst($fields['role'])) ?>
                        </span>

                    </div>

                    <div class="se-side-row">

                        <span class="se-side-label">Status</span>

                        <span class="se-side-value" style="color:<?= $isActive ? '#16875d' : '#b45b48' ?>;">
                            <?= $isActive ? 'Active' : 'Inactive' ?>
                        </span>

                    </div>

                    <div class="se-side-row">

                        <span class="se-side-label">Created On</span>

                        <span class="se-side-value">
                            <?= $escape($joinedDate) ?>
                        </span>

                    </div>

                </section>

                <section class="se-side-card">

                    <h3 class="se-side-card-title">
                        <i class="fas fa-lightbulb"></i>
                        Before Saving
                    </h3>

                    <div class="se-side-row">
                        <span class="se-side-label">Required fields</span>
                        <span class="se-side-value">Name, Email</span>
                    </div>

                    <div class="se-side-row">
                        <span class="se-side-label">Photo formats</span>
                        <span class="se-side-value">JPG, PNG, WEBP</span>
                    </div>

                    <div class="se-side-row">
                        <span class="se-side-label">Maximum photo size</span>
                        <span class="se-side-value">2 MB</span>
                    </div>

                    <div class="se-side-row">
                        <span class="se-side-label">Password</span>
                        <span class="se-side-value">Optional</span>
                    </div>

                </section>

                <div class="se-notice">
                    <i class="fas fa-lock"></i>
                    <span>
                        Only authorized administrators can modify staff
                        information and account settings.
                    </span>
                </div>

            </aside>

        </div>

    </form>

</div>

<!-- MOBILE CALENDAR OVERLAY -->
<div class="se-calendar-overlay" id="seCalendarOverlay" aria-hidden="true"></div>

<!-- FLATPICKR SCRIPT -->
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

<script>
document.addEventListener('DOMContentLoaded', function() {

    /* =====================================================
       RESTAURANT ROLE DEPARTMENT DEFAULT
    ===================================================== */

    const roleSelect = document.getElementById('editRole');
    const departmentSelect = document.getElementById('editDepartment');

    const restaurantRoles = [
        'restaurant_manager',
        'restaurant_supervisor',
        'cashier',
        'waiter',
        'chef'
    ];

    if (roleSelect && departmentSelect) {

        roleSelect.addEventListener('change', function() {

            if (
                restaurantRoles.includes(this.value) &&
                departmentSelect.value === ''
            ) {
                departmentSelect.value = 'Food & Beverage';
            }

        });

    }


    /* =====================================================
       PASSWORD VISIBILITY
    ===================================================== */

    document.querySelectorAll('.se-password-toggle').forEach(function(button) {

        button.addEventListener('click', function() {

            const input = document.getElementById(this.dataset.target);
            const icon = this.querySelector('i');

            if (!input || !icon) {
                return;
            }

            const showPassword = input.type === 'password';

            input.type = showPassword ? 'text' : 'password';

            icon.classList.toggle('fa-eye', !showPassword);
            icon.classList.toggle('fa-eye-slash', showPassword);

            this.setAttribute(
                'aria-label',
                showPassword ? 'Hide password' : 'Show password'
            );

        });

    });


    /* =====================================================
       PROFILE PHOTO LIVE PREVIEW
    ===================================================== */

    const photoInput = document.getElementById('editPhoto');

    if (photoInput) {

        photoInput.addEventListener('change', function() {

            const file = this.files && this.files[0];

            if (!file) {
                return;
            }

            const allowedTypes = [
                'image/jpeg',
                'image/png',
                'image/webp'
            ];

            if (!allowedTypes.includes(file.type)) {

                alert('Only JPG, PNG and WEBP photos are allowed.');

                this.value = '';

                return;
            }

            if (file.size > 2 * 1024 * 1024) {

                alert('Profile photo must be smaller than 2 MB.');

                this.value = '';

                return;
            }

            const previewContainer = document.getElementById('sePhotoPreview');

            if (!previewContainer) {
                return;
            }

            let preview = document.getElementById('editPhotoPreview');

            if (!preview) {

                previewContainer.innerHTML = '';

                preview = document.createElement('img');

                preview.id = 'editPhotoPreview';
                preview.alt = 'New staff photo preview';

                previewContainer.appendChild(preview);
            }

            const reader = new FileReader();

            reader.onload = function(event) {

                if (event.target && event.target.result) {
                    preview.src = event.target.result;
                }

            };

            reader.onerror = function() {
                alert('Unable to preview this image. Please choose another file.');
            };

            reader.readAsDataURL(file);

        });

    }


    /* =====================================================
       RESPONSIVE FLATPICKR CALENDAR
    ===================================================== */

    const dateInputs = document.querySelectorAll('.js-staff-date');
    const calendarOverlay = document.getElementById('seCalendarOverlay');

    let activeCalendar = null;

    function isMobileCalendar() {
        return window.matchMedia('(max-width: 650px)').matches;
    }

    function closeCalendar() {

        if (activeCalendar && activeCalendar.isOpen) {
            activeCalendar.close();
        }

    }

    function showCalendarOverlay(calendarInstance) {

        if (!calendarOverlay || !isMobileCalendar()) {
            return;
        }

        activeCalendar = calendarInstance;

        calendarOverlay.classList.add('is-visible');
        calendarOverlay.setAttribute('aria-hidden', 'false');

        document.body.style.overflow = 'hidden';

        if (calendarInstance.calendarContainer) {
            calendarInstance.calendarContainer.classList.add(
                'mobile-centered-calendar'
            );
        }

    }

    function hideCalendarOverlay(calendarInstance) {

        if (!calendarOverlay) {
            return;
        }

        if (
            activeCalendar &&
            calendarInstance &&
            activeCalendar !== calendarInstance
        ) {
            return;
        }

        calendarOverlay.classList.remove('is-visible');
        calendarOverlay.setAttribute('aria-hidden', 'true');

        document.body.style.overflow = '';

        activeCalendar = null;

    }

    if (typeof flatpickr !== 'undefined') {

        dateInputs.forEach(function(input) {

            const isDOB = input.id === 'editDOB';

            const picker = flatpickr(input, {

                dateFormat: 'Y-m-d',

                altInput: true,
                altFormat: 'd M Y',

                allowInput: false,
                disableMobile: true,

                maxDate: 'today',

                defaultDate: input.value || null,

                appendTo: document.body,

                position: 'auto',
                positionElement: input,

                monthSelectorType: 'static',

                onReady: function(selectedDates, dateStr, instance) {

                    if (instance.altInput) {

                        instance.altInput.classList.add(
                            'se-control',
                            'se-date-input'
                        );

                        instance.altInput.setAttribute(
                            'placeholder',
                            isDOB ? 'Select date of birth' : 'Select joining date'
                        );

                        instance.altInput.setAttribute('readonly', 'readonly');
                        instance.altInput.setAttribute('inputmode', 'none');
                    }

                },

                onOpen: function(selectedDates, dateStr, instance) {

                    if (isMobileCalendar()) {
                        showCalendarOverlay(instance);
                    }

                },

                onClose: function(selectedDates, dateStr, instance) {

                    hideCalendarOverlay(instance);

                }

            });

            input._staffDatePicker = picker;

        });

    } else {

        console.warn('Flatpickr library could not be loaded.');

    }


    /* =====================================================
       MOBILE CALENDAR OVERLAY EVENTS
    ===================================================== */

    if (calendarOverlay) {

        calendarOverlay.addEventListener('click', function() {
            closeCalendar();
        });

    }

    document.addEventListener('keydown', function(event) {

        if (event.key === 'Escape') {
            closeCalendar();
        }

    });


    /* =====================================================
       RESPONSIVE CALENDAR ON RESIZE
    ===================================================== */

    window.addEventListener('resize', function() {

        if (!isMobileCalendar()) {

            if (calendarOverlay) {
                calendarOverlay.classList.remove('is-visible');
                calendarOverlay.setAttribute('aria-hidden', 'true');
            }

            document.body.style.overflow = '';

            if (
                activeCalendar &&
                activeCalendar.calendarContainer
            ) {
                activeCalendar.calendarContainer.classList.remove(
                    'mobile-centered-calendar'
                );
            }

            activeCalendar = null;

        } else if (
            activeCalendar &&
            activeCalendar.isOpen &&
            activeCalendar.calendarContainer
        ) {

            activeCalendar.calendarContainer.classList.add(
                'mobile-centered-calendar'
            );

        }

    });


    /* =====================================================
       PREVENT ACCIDENTAL DOUBLE SUBMISSION
    ===================================================== */

    const staffEditForm = document.querySelector('.staff-edit-form');

    if (staffEditForm) {

        staffEditForm.addEventListener('submit', function() {

            const submitButton = this.querySelector('.se-save-button');

            if (submitButton) {

                submitButton.disabled = true;

                submitButton.innerHTML =
                    '<i class="fas fa-spinner fa-spin"></i> Saving Changes...';

            }

        });

    }

});
</script>

<?php
require_once __DIR__ . "/../../includes/footer.php";
?>