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
    'admin'        => 'Administrator',
    'manager'      => 'Manager',
    'receptionist' => 'Receptionist',
    'housekeeping' => 'Housekeeping',
    'accountant'   => 'Accountant'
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
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
};

/* =========================================================
   PHOTO PATH HELPERS

   Database path:
   uploads/staff/filename.jpg

   Physical path:
   project-root/uploads/staff/filename.jpg

   Browser URL:
   /hotel-booking/uploads/staff/filename.jpg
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

    return $parsed !== false &&
        $parsed->format('Y-m-d') === $date;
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

    $password = isset($_POST['password']) &&
        !is_array($_POST['password'])
        ? $_POST['password']
        : '';

    $confirmPassword = isset($_POST['confirm_password']) &&
        !is_array($_POST['confirm_password'])
        ? $_POST['confirm_password']
        : '';

    $csrfToken = isset($_POST['csrf_token']) &&
        is_string($_POST['csrf_token'])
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

            $duplicateStmt->bind_param(
                "si",
                $fields['email'],
                $staffDbId
            );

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

            /* SAVE NEW PHOTO IN PROJECT ROOT */

            if (
                $photo &&
                $photo['error'] === UPLOAD_ERR_OK
            ) {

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

                if (!move_uploaded_file(
                    $photo['tmp_name'],
                    $newPhotoAbsolutePath
                )) {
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

            /* DELETE OLD PHOTO ONLY AFTER COMMIT */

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
   RESOLVE PHOTO FOR PREVIEW
========================================================= */

$photoInfo = staffEditResolvePhoto(
    (string)$currentPhoto,
    $projectRoot
);

$photoUrl = $photoInfo['url'];
$photoAbsolutePath = $photoInfo['absolute'];
$photoFileExists = $photoInfo['exists'];

/* =========================================================
   DISPLAY INFORMATION
========================================================= */

$joinedDate = !empty($staff['created_at'])
    ? date('d M Y', strtotime($staff['created_at']))
    : '—';

require_once __DIR__ . "/../../includes/header.php";

?>

<style>
.staff-edit-page,
.staff-edit-page * {
    box-sizing: border-box;
}

.staff-edit-page {
    width: 100%;
    max-width: 1150px;
    margin: 0 auto;
    padding: 8px 4px 35px;
    color: #202a3c;
    font-family: 'DM Sans', sans-serif;
}

.staff-edit-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 25px;
}

.staff-edit-heading h1 {
    margin: 0;
    color: #192338;
    font-size: 26px;
    font-weight: 750;
    letter-spacing: -.6px;
}

.staff-edit-heading p {
    margin: 7px 0 0;
    color: #8992a3;
    font-size: 12px;
}

.staff-edit-back {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    color: #6555c7;
    font-size: 11px;
    font-weight: 700;
    text-decoration: none;
}

.staff-edit-card {
    background: #fff;
    border: 1px solid #e8eaf0;
    border-radius: 13px;
    overflow: hidden;
    box-shadow: 0 3px 12px rgba(24, 35, 56, .025);
}

.staff-edit-card-header {
    padding: 21px 24px;
    border-bottom: 1px solid #edf0f4;
}

.staff-edit-card-header h2 {
    margin: 0;
    color: #202a3d;
    font-size: 15px;
    font-weight: 750;
}

.staff-edit-card-header p {
    margin: 6px 0 0;
    color: #929aaa;
    font-size: 11px;
}

.staff-edit-form {
    padding: 25px 24px;
}

.staff-edit-section {
    margin-bottom: 30px;
}

.staff-edit-section:last-of-type {
    margin-bottom: 25px;
}

.staff-edit-section-title {
    display: flex;
    align-items: center;
    gap: 9px;
    margin: 0 0 18px;
    padding-bottom: 12px;
    border-bottom: 1px solid #edf0f4;
    color: #273249;
    font-size: 13px;
    font-weight: 750;
}

.staff-edit-section-title i {
    color: #6555c7;
}

.staff-edit-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 19px;
}

.staff-edit-group {
    min-width: 0;
}

.staff-edit-group.full-width {
    grid-column: 1 / -1;
}

.staff-edit-group label {
    display: block;
    margin-bottom: 8px;
    color: #4b566c;
    font-size: 11px;
    font-weight: 700;
}

.staff-edit-group label span {
    color: #d05d65;
}

.staff-edit-control {
    width: 100%;
    min-height: 43px;
    padding: 10px 13px;
    border: 1px solid #e1e5ed;
    border-radius: 8px;
    outline: none;
    background: #fff;
    color: #303b51;
    font-family: inherit;
    font-size: 12px;
    transition: .2s ease;
}

.staff-edit-control:focus {
    border-color: #8274d2;
    box-shadow: 0 0 0 3px rgba(101, 85, 199, .08);
}

.staff-edit-control:disabled,
.staff-edit-control[readonly] {
    background: #f7f8fb;
    color: #8992a3;
    cursor: not-allowed;
}

textarea.staff-edit-control {
    min-height: 90px;
    resize: vertical;
}

.staff-edit-help {
    display: block;
    margin-top: 7px;
    color: #929aaa;
    font-size: 10px;
    line-height: 1.5;
}

.staff-edit-id-box {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 15px;
    background: #f8f7ff;
    border: 1px solid #e9e5ff;
    border-radius: 9px;
    margin-bottom: 25px;
}

.staff-edit-id-icon {
    width: 37px;
    height: 37px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    border-radius: 9px;
    background: #eeebff;
    color: #6555c7;
}

.staff-edit-id-box strong {
    display: block;
    margin-bottom: 4px;
    color: #3c3479;
    font-size: 12px;
    letter-spacing: .5px;
}

.staff-edit-id-box span {
    color: #85809f;
    font-size: 10px;
}

.staff-edit-password-wrap {
    position: relative;
}

.staff-edit-password-wrap .staff-edit-control {
    padding-right: 43px;
}

.staff-edit-password-toggle {
    position: absolute;
    top: 0;
    right: 0;
    width: 42px;
    height: 43px;
    border: 0;
    background: transparent;
    color: #8992a3;
    cursor: pointer;
}

.staff-edit-alert {
    margin-bottom: 20px;
    padding: 13px 15px;
    border-radius: 8px;
    font-size: 11px;
    line-height: 1.7;
}

.staff-edit-alert.error {
    color: #a83e48;
    background: #fff1f1;
    border: 1px solid #f6d9dc;
}

.staff-edit-alert.success {
    color: #20734f;
    background: #eef9f2;
    border: 1px solid #d5efdf;
}

.staff-edit-alert ul {
    margin: 7px 0 0;
    padding-left: 18px;
}

.staff-edit-self-note {
    padding: 12px 14px;
    margin-bottom: 20px;
    border: 1px solid #f2e5c6;
    border-radius: 8px;
    background: #fffaf0;
    color: #8a6b32;
    font-size: 10px;
    line-height: 1.6;
}

.staff-edit-photo {
    display: flex;
    align-items: center;
    gap: 15px;
    margin-bottom: 15px;
}

.staff-edit-photo img,
.staff-edit-photo-placeholder {
    width: 85px;
    height: 85px;
    flex-shrink: 0;
    border-radius: 12px;
    border: 1px solid #e7e9ef;
    object-fit: cover;
    background: #f6f7fb;
}

.staff-edit-photo-placeholder {
    display: flex;
    align-items: center;
    justify-content: center;
    background: #f0edff;
    color: #6555c7;
    font-size: 25px;
}

.staff-edit-photo-info {
    color: #8992a3;
    font-size: 10px;
    line-height: 1.7;
}

.staff-edit-photo-info strong {
    color: #4b566c;
}

.staff-edit-id-note {
    padding: 12px 14px;
    margin-bottom: 20px;
    border: 1px solid #e9e5ff;
    border-radius: 8px;
    background: #f8f7ff;
    color: #70689b;
    font-size: 10px;
    line-height: 1.6;
}

.staff-edit-actions {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    gap: 10px;
    padding-top: 20px;
    border-top: 1px solid #edf0f4;
}

.staff-edit-cancel,
.staff-edit-submit {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 42px;
    padding: 0 17px;
    border-radius: 8px;
    font-family: inherit;
    font-size: 11px;
    font-weight: 750;
    text-decoration: none;
    cursor: pointer;
}

.staff-edit-cancel {
    border: 1px solid #e3e6ed;
    background: #fff;
    color: #657087;
}

.staff-edit-submit {
    border: 0;
    background: #6555c7;
    color: #fff;
    box-shadow: 0 4px 12px rgba(101, 85, 199, .15);
}

.staff-edit-submit:hover {
    background: #5142ad;
}

.staff-edit-cancel:hover {
    background: #f8f9fb;
}

@media (max-width: 650px) {

    .staff-edit-page {
        padding: 0 0 25px;
    }

    .staff-edit-heading {
        align-items: flex-start;
        flex-direction: column;
    }

    .staff-edit-heading h1 {
        font-size: 23px;
    }

    .staff-edit-form {
        padding: 19px 16px;
    }

    .staff-edit-card-header {
        padding: 18px 16px;
    }

    .staff-edit-grid {
        grid-template-columns: 1fr;
        gap: 16px;
    }

    .staff-edit-group.full-width {
        grid-column: auto;
    }

    .staff-edit-actions {
        flex-direction: column-reverse;
    }

    .staff-edit-cancel,
    .staff-edit-submit {
        width: 100%;
    }
}
</style>

<div class="staff-edit-page">

    <div class="staff-edit-heading">
        <div>
            <h1>Edit Staff Profile</h1>
            <p>Manage employee information, professional details and account settings.</p>
        </div>

        <a href="list.php" class="staff-edit-back">
            <i class="fa-solid fa-arrow-left"></i>
            Back to Staff
        </a>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="staff-edit-alert error">
            <strong>Please correct the following:</strong>
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= $escape($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($successMessage !== ''): ?>
        <div class="staff-edit-alert success">
            <i class="fa-solid fa-circle-check"></i>
            <?= $escape($successMessage) ?>
        </div>
    <?php endif; ?>

    <section class="staff-edit-card">

        <div class="staff-edit-card-header">
            <h2>Employee Information</h2>
            <p>Update the employee's complete profile below.</p>
        </div>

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

            <!-- STAFF IDENTIFICATION -->

            <section class="staff-edit-section">

                <h3 class="staff-edit-section-title">
                    <i class="fa-solid fa-id-card"></i>
                    Staff Identification
                </h3>

                <div class="staff-edit-id-box">
                    <div class="staff-edit-id-icon">
                        <i class="fa-solid fa-user-tie"></i>
                    </div>

                    <div>
                        <strong>
                            <?= $escape($staff['staff_id'] ?: 'Not assigned') ?>
                        </strong>
                        <span>
                            Permanent Staff ID · Account created <?= $escape($joinedDate) ?>
                        </span>
                    </div>
                </div>

                <div class="staff-edit-id-note">
                    The Staff ID is permanent and cannot be changed from this form.
                    Changing the employee's system role will not change their Staff ID.
                </div>

            </section>

            <!-- PERSONAL INFORMATION -->

            <section class="staff-edit-section">

                <h3 class="staff-edit-section-title">
                    <i class="fa-solid fa-user"></i>
                    Personal Information
                </h3>

                <div class="staff-edit-grid">

                    <div class="staff-edit-group">
                        <label for="editName">Full Name <span>*</span></label>
                        <input
                            type="text"
                            id="editName"
                            name="name"
                            class="staff-edit-control"
                            value="<?= $escape($fields['name']) ?>"
                            maxlength="150"
                            required
                        >
                    </div>

                    <div class="staff-edit-group">
                        <label for="editEmail">Email Address <span>*</span></label>
                        <input
                            type="email"
                            id="editEmail"
                            name="email"
                            class="staff-edit-control"
                            value="<?= $escape($fields['email']) ?>"
                            maxlength="150"
                            required
                        >
                    </div>

                    <div class="staff-edit-group">
                        <label for="editGender">Gender</label>
                        <select id="editGender" name="gender" class="staff-edit-control">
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

                    <div class="staff-edit-group">
                        <label for="editDOB">Date of Birth</label>
                        <input
                            type="date"
                            id="editDOB"
                            name="date_of_birth"
                            class="staff-edit-control"
                            max="<?= date('Y-m-d') ?>"
                            value="<?= $escape($fields['date_of_birth']) ?>"
                        >
                    </div>

                    <div class="staff-edit-group">
                        <label for="editPhone">Primary Phone</label>
                        <input
                            type="tel"
                            id="editPhone"
                            name="phone"
                            class="staff-edit-control"
                            maxlength="20"
                            placeholder="+91 98765 43210"
                            value="<?= $escape($fields['phone']) ?>"
                        >
                    </div>

                    <div class="staff-edit-group">
                        <label for="editAlternatePhone">Alternate Phone</label>
                        <input
                            type="tel"
                            id="editAlternatePhone"
                            name="alternate_phone"
                            class="staff-edit-control"
                            maxlength="20"
                            value="<?= $escape($fields['alternate_phone']) ?>"
                        >
                    </div>

                    <div class="staff-edit-group full-width">
                        <label for="editAddress">Residential Address</label>
                        <textarea
                            id="editAddress"
                            name="address"
                            class="staff-edit-control"
                        ><?= $escape($fields['address']) ?></textarea>
                    </div>

                </div>
            </section>

            <!-- EMERGENCY CONTACT -->

            <section class="staff-edit-section">

                <h3 class="staff-edit-section-title">
                    <i class="fa-solid fa-phone-volume"></i>
                    Emergency Contact
                </h3>

                <div class="staff-edit-grid">

                    <div class="staff-edit-group">
                        <label for="editEmergencyName">Contact Person Name</label>
                        <input
                            type="text"
                            id="editEmergencyName"
                            name="emergency_contact_name"
                            class="staff-edit-control"
                            maxlength="150"
                            value="<?= $escape($fields['emergency_contact_name']) ?>"
                        >
                    </div>

                    <div class="staff-edit-group">
                        <label for="editEmergencyPhone">Emergency Phone</label>
                        <input
                            type="tel"
                            id="editEmergencyPhone"
                            name="emergency_contact_phone"
                            class="staff-edit-control"
                            maxlength="20"
                            value="<?= $escape($fields['emergency_contact_phone']) ?>"
                        >
                    </div>

                </div>
            </section>

            <!-- EMPLOYMENT INFORMATION -->

            <section class="staff-edit-section">

                <h3 class="staff-edit-section-title">
                    <i class="fa-solid fa-briefcase"></i>
                    Employment Information
                </h3>

                <div class="staff-edit-grid">

                    <div class="staff-edit-group">
                        <label for="editRole">System Access Role <span>*</span></label>
                        <select
                            id="editRole"
                            name="role"
                            class="staff-edit-control"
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
                        <span class="staff-edit-help">
                            Controls the employee's system permissions.
                        </span>
                    </div>

                    <div class="staff-edit-group">
                        <label for="editStatus">Login Account Status <span>*</span></label>
                        <select
                            id="editStatus"
                            name="status"
                            class="staff-edit-control"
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

                    <div class="staff-edit-group">
                        <label for="editDepartment">Department</label>
                        <select id="editDepartment" name="department" class="staff-edit-control">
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

                    <div class="staff-edit-group">
                        <label for="editDesignation">Job Designation</label>
                        <input
                            type="text"
                            id="editDesignation"
                            name="designation"
                            class="staff-edit-control"
                            maxlength="100"
                            placeholder="e.g. Front Office Executive"
                            value="<?= $escape($fields['designation']) ?>"
                        >
                    </div>

                    <div class="staff-edit-group">
                        <label for="editEmploymentType">Employment Type</label>
                        <select id="editEmploymentType" name="employment_type" class="staff-edit-control">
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

                    <div class="staff-edit-group">
                        <label for="editJoiningDate">Joining Date</label>
                        <input
                            type="date"
                            id="editJoiningDate"
                            name="joining_date"
                            class="staff-edit-control"
                            max="<?= date('Y-m-d') ?>"
                            value="<?= $escape($fields['joining_date']) ?>"
                        >
                    </div>

                    <div class="staff-edit-group">
                        <label for="editManager">Reporting Manager</label>
                        <input
                            type="text"
                            id="editManager"
                            name="reporting_manager"
                            class="staff-edit-control"
                            maxlength="150"
                            value="<?= $escape($fields['reporting_manager']) ?>"
                        >
                    </div>

                    <div class="staff-edit-group">
                        <label for="editShift">Work Shift</label>
                        <select id="editShift" name="work_shift" class="staff-edit-control">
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

                    <div class="staff-edit-group full-width">
                        <label for="editLocation">Work Location</label>
                        <input
                            type="text"
                            id="editLocation"
                            name="work_location"
                            class="staff-edit-control"
                            maxlength="150"
                            value="<?= $escape($fields['work_location']) ?>"
                            placeholder="e.g. HotelLux - Ahmedabad"
                        >
                    </div>

                </div>

                <?php if ($isEditingOwnAccount): ?>
                    <div class="staff-edit-self-note">
                        <i class="fa-solid fa-shield-halved"></i>
                        You are editing your own account. Your system role and login
                        status cannot be changed here.
                    </div>
                <?php endif; ?>

            </section>

            <!-- PROFESSIONAL INFORMATION -->

            <section class="staff-edit-section">

                <h3 class="staff-edit-section-title">
                    <i class="fa-solid fa-graduation-cap"></i>
                    Professional Information
                </h3>

                <div class="staff-edit-grid">

                    <div class="staff-edit-group">
                        <label for="editEducation">Education / Qualification</label>
                        <input
                            type="text"
                            id="editEducation"
                            name="education"
                            class="staff-edit-control"
                            maxlength="150"
                            value="<?= $escape($fields['education']) ?>"
                        >
                    </div>

                    <div class="staff-edit-group">
                        <label for="editExperience">Total Experience (Years)</label>
                        <input
                            type="number"
                            id="editExperience"
                            name="experience_years"
                            class="staff-edit-control"
                            min="0"
                            max="99.9"
                            step="0.1"
                            value="<?= $escape($fields['experience_years']) ?>"
                        >
                    </div>

                    <div class="staff-edit-group full-width">
                        <label for="editPreviousEmployer">Previous Employer</label>
                        <input
                            type="text"
                            id="editPreviousEmployer"
                            name="previous_employer"
                            class="staff-edit-control"
                            maxlength="150"
                            value="<?= $escape($fields['previous_employer']) ?>"
                        >
                    </div>

                    <div class="staff-edit-group full-width">
                        <label for="editSkills">Professional Skills</label>
                        <textarea
                            id="editSkills"
                            name="skills"
                            class="staff-edit-control"
                            placeholder="Guest handling, front desk operations, billing..."
                        ><?= $escape($fields['skills']) ?></textarea>
                    </div>

                    <div class="staff-edit-group">
                        <label for="editCertifications">Certifications</label>
                        <textarea
                            id="editCertifications"
                            name="certifications"
                            class="staff-edit-control"
                        ><?= $escape($fields['certifications']) ?></textarea>
                    </div>

                    <div class="staff-edit-group">
                        <label for="editLanguages">Languages Known</label>
                        <textarea
                            id="editLanguages"
                            name="languages"
                            class="staff-edit-control"
                            placeholder="English, Hindi, Gujarati..."
                        ><?= $escape($fields['languages']) ?></textarea>
                    </div>

                </div>
            </section>

            <!-- PROFILE PHOTO AND NOTES -->

            <section class="staff-edit-section">

                <h3 class="staff-edit-section-title">
                    <i class="fa-solid fa-id-card"></i>
                    Profile & Additional Information
                </h3>

                <div class="staff-edit-group full-width">

                    <label>Current Profile Photo</label>

                    <div class="staff-edit-photo">

                        <?php if ($photoUrl !== ''): ?>

                            <img
                                id="currentStaffPhoto"
                                src="<?= $escape($photoUrl) ?>?v=<?= time() ?>"
                                alt="Staff profile photo"
                                onerror="
                                    this.style.display='none';
                                    document.getElementById('photoFallback').style.display='flex';
                                "
                            >

                            <div
                                id="photoFallback"
                                class="staff-edit-photo-placeholder"
                                style="display:none;"
                            >
                                <i class="fa-solid fa-user"></i>
                            </div>

                        <?php else: ?>

                            <div
                                id="photoFallback"
                                class="staff-edit-photo-placeholder"
                            >
                                <i class="fa-solid fa-user"></i>
                            </div>

                        <?php endif; ?>

                        <div class="staff-edit-photo-info">

                            <?php if ($photoFileExists): ?>

                                <strong>Current photo found.</strong>

                            <?php elseif ($currentPhoto !== ''): ?>

                                <strong>Photo URL generated, but physical file was not found.</strong>

                            <?php else: ?>

                                <strong>No profile photo uploaded yet.</strong>

                            <?php endif; ?>

                            <br>
                            Upload a new image below to replace the current photo.
                            <br>
                            JPG, PNG or WEBP · Maximum 2 MB.

                        </div>

                    </div>

                    <input
                        type="file"
                        id="editPhoto"
                        name="profile_photo"
                        class="staff-edit-control"
                        accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                    >

                </div>

                <div class="staff-edit-grid" style="margin-top:20px;">

                    <div class="staff-edit-group full-width">
                        <label for="editNotes">Internal Staff Notes</label>
                        <textarea
                            id="editNotes"
                            name="notes"
                            class="staff-edit-control"
                            placeholder="Additional internal information about this employee..."
                        ><?= $escape($fields['notes']) ?></textarea>
                    </div>

                </div>

            </section>

            <!-- PASSWORD -->

            <section class="staff-edit-section">

                <h3 class="staff-edit-section-title">
                    <i class="fa-solid fa-lock"></i>
                    Reset Login Password
                </h3>

                <div class="staff-edit-grid">

                    <div class="staff-edit-group">
                        <label for="editPassword">New Password</label>

                        <div class="staff-edit-password-wrap">
                            <input
                                type="password"
                                id="editPassword"
                                name="password"
                                class="staff-edit-control"
                                placeholder="Leave blank to keep current password"
                                minlength="8"
                                autocomplete="new-password"
                            >

                            <button
                                type="button"
                                class="staff-edit-password-toggle"
                                data-target="editPassword"
                                aria-label="Show password"
                            >
                                <i class="fa-regular fa-eye"></i>
                            </button>
                        </div>

                        <span class="staff-edit-help">
                            Leave blank if you do not want to change the password.
                        </span>
                    </div>

                    <div class="staff-edit-group">
                        <label for="editConfirmPassword">Confirm New Password</label>

                        <div class="staff-edit-password-wrap">
                            <input
                                type="password"
                                id="editConfirmPassword"
                                name="confirm_password"
                                class="staff-edit-control"
                                placeholder="Confirm new password"
                                minlength="8"
                                autocomplete="new-password"
                            >

                            <button
                                type="button"
                                class="staff-edit-password-toggle"
                                data-target="editConfirmPassword"
                                aria-label="Show password"
                            >
                                <i class="fa-regular fa-eye"></i>
                            </button>
                        </div>
                    </div>

                </div>

            </section>

            <!-- ACTIONS -->

            <div class="staff-edit-actions">

                <a href="list.php" class="staff-edit-cancel">
                    Cancel
                </a>

                <button type="submit" class="staff-edit-submit">
                    <i class="fa-solid fa-floppy-disk"></i>
                    Save Staff Changes
                </button>

            </div>

        </form>

    </section>

</div>

<script>

/* =========================================================
   PASSWORD VISIBILITY
========================================================= */

document.querySelectorAll('.staff-edit-password-toggle').forEach(function(button) {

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

/* =========================================================
   NEW PHOTO PREVIEW BEFORE UPLOAD
========================================================= */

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

        const previewContainer = document.querySelector('.staff-edit-photo');

        if (!previewContainer) {
            return;
        }

        let preview = document.getElementById('currentStaffPhoto');

        const placeholder = document.getElementById('photoFallback');

        if (!preview) {

            preview = document.createElement('img');

            preview.id = 'currentStaffPhoto';
            preview.alt = 'New profile photo preview';

            previewContainer.insertBefore(
                preview,
                previewContainer.firstChild
            );
        }

        if (placeholder) {
            placeholder.style.display = 'none';
        }

        preview.style.display = 'block';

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

</script>

<?php
require_once __DIR__ . "/../../includes/footer.php";
?>
