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

$roles = [
    'admin'        => 'Administrator',
    'manager'      => 'Manager',
    'receptionist' => 'Receptionist',
    'housekeeping' => 'Housekeeping',
    'accountant'   => 'Accountant'
];

$prefixes = [
    'admin'        => 'ADM',
    'manager'      => 'MGR',
    'receptionist' => 'REC',
    'housekeeping' => 'HK',
    'accountant'   => 'ACC'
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
    'full_time'  => 'Full Time',
    'part_time'  => 'Part Time',
    'contract'   => 'Contract',
    'temporary'  => 'Temporary',
    'intern'     => 'Intern'
];

$genders = [
    'Male',
    'Female',
    'Other',
    'Prefer not to say'
];

$escape = static function ($value): string {
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
};

/* =========================================================
   CSRF TOKEN
========================================================= */

if (empty($_SESSION['staff_csrf_token'])) {
    $_SESSION['staff_csrf_token'] = bin2hex(random_bytes(32));
}

/* =========================================================
   FORM DEFAULT VALUES
========================================================= */

$errors = [];

$createdStaffId = '';
$createdStaffName = '';

$fields = [
    'name'                    => '',
    'email'                   => '',
    'role'                    => 'receptionist',
    'status'                  => 'active',

    'gender'                  => '',
    'date_of_birth'           => '',
    'phone'                   => '',
    'alternate_phone'         => '',
    'address'                 => '',

    'emergency_contact_name'  => '',
    'emergency_contact_phone' => '',

    'department'              => '',
    'designation'             => '',
    'employment_type'         => 'full_time',
    'joining_date'            => '',
    'reporting_manager'       => '',
    'work_shift'              => '',
    'work_location'           => '',

    'education'               => '',
    'experience_years'        => '0',
    'previous_employer'       => '',
    'skills'                  => '',
    'certifications'          => '',
    'languages'               => '',
    'notes'                   => ''
];

/* =========================================================
   VALIDATION HELPERS
========================================================= */

function staffValidDate(string $date): bool
{
    if ($date === '') {
        return true;
    }

    $parsed = DateTime::createFromFormat('Y-m-d', $date);

    return $parsed !== false &&
        $parsed->format('Y-m-d') === $date;
}

function staffValidPhone(string $phone): bool
{
    if ($phone === '') {
        return true;
    }

    return (bool)preg_match(
        '/^[0-9+\-\s()]{7,20}$/',
        $phone
    );
}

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

    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $csrfToken = $_POST['csrf_token'] ?? '';

    /* -----------------------------------------
       CSRF CHECK
    ----------------------------------------- */

    if (
        empty($_SESSION['staff_csrf_token']) ||
        !is_string($csrfToken) ||
        !hash_equals($_SESSION['staff_csrf_token'], $csrfToken)
    ) {
        $errors[] = "Your session has expired. Please refresh the page and try again.";
    }

    /* -----------------------------------------
       ACCOUNT VALIDATION
    ----------------------------------------- */

    if (
        $fields['name'] === '' ||
        mb_strlen($fields['name']) < 2 ||
        mb_strlen($fields['name']) > 150
    ) {
        $errors[] = "Please enter a valid staff name.";
    }

    if (
        !filter_var($fields['email'], FILTER_VALIDATE_EMAIL) ||
        strlen($fields['email']) > 150
    ) {
        $errors[] = "Please enter a valid email address.";
    }

    if (!array_key_exists($fields['role'], $roles)) {
        $errors[] = "Please select a valid staff role.";
    }

    if (!in_array($fields['status'], ['active', 'inactive'], true)) {
        $errors[] = "Please select a valid account status.";
    }

    if (strlen($password) < 8) {
        $errors[] = "Password must contain at least 8 characters.";
    }

    if ($password !== $confirmPassword) {
        $errors[] = "Password and confirm password do not match.";
    }

    /* -----------------------------------------
       PERSONAL INFORMATION VALIDATION
    ----------------------------------------- */

    if (
        $fields['gender'] !== '' &&
        !in_array($fields['gender'], $genders, true)
    ) {
        $errors[] = "Please select a valid gender.";
    }

    if (!staffValidDate($fields['date_of_birth'])) {
        $errors[] = "Please enter a valid date of birth.";
    }

    if (!staffValidDate($fields['joining_date'])) {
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

    if (!staffValidPhone($fields['phone'])) {
        $errors[] = "Please enter a valid phone number.";
    }

    if (!staffValidPhone($fields['alternate_phone'])) {
        $errors[] = "Please enter a valid alternate phone number.";
    }

    if (!staffValidPhone($fields['emergency_contact_phone'])) {
        $errors[] = "Please enter a valid emergency contact number.";
    }

    if (strlen($fields['phone']) > 20 ||
        strlen($fields['alternate_phone']) > 20 ||
        strlen($fields['emergency_contact_phone']) > 20
    ) {
        $errors[] = "Phone numbers cannot exceed 20 characters.";
    }

    /* -----------------------------------------
       EMPLOYMENT VALIDATION
    ----------------------------------------- */

    if (
        $fields['department'] !== '' &&
        !in_array($fields['department'], $departments, true)
    ) {
        $errors[] = "Please select a valid department.";
    }

    if (
        !array_key_exists($fields['employment_type'], $employmentTypes)
    ) {
        $errors[] = "Please select a valid employment type.";
    }

    if (
        !is_numeric($fields['experience_years']) ||
        (float)$fields['experience_years'] < 0 ||
        (float)$fields['experience_years'] > 99.9
    ) {
        $errors[] = "Please enter valid professional experience.";
    }

    if (strlen($fields['designation']) > 100) {
        $errors[] = "Designation cannot exceed 100 characters.";
    }

    if (strlen($fields['reporting_manager']) > 150) {
        $errors[] = "Reporting manager name is too long.";
    }

    if (strlen($fields['work_shift']) > 50) {
        $errors[] = "Work shift cannot exceed 50 characters.";
    }

    if (strlen($fields['work_location']) > 150) {
        $errors[] = "Work location cannot exceed 150 characters.";
    }

    if (strlen($fields['education']) > 150) {
        $errors[] = "Education cannot exceed 150 characters.";
    }

    if (strlen($fields['previous_employer']) > 150) {
        $errors[] = "Previous employer cannot exceed 150 characters.";
    }

    /* -----------------------------------------
       DUPLICATE EMAIL CHECK
    ----------------------------------------- */

    if (empty($errors)) {

        $checkStmt = $conn->prepare(
            "SELECT id FROM admins WHERE email = ? LIMIT 1"
        );

        if (!$checkStmt) {
            $errors[] = "Unable to validate the email address.";
        } else {

            $checkStmt->bind_param("s", $fields['email']);
            $checkStmt->execute();

            $existingUser = $checkStmt->get_result()->fetch_assoc();

            $checkStmt->close();

            if ($existingUser) {
                $errors[] = "An account with this email address already exists.";
            }
        }
    }

    /* -----------------------------------------
       PROFILE PHOTO VALIDATION
    ----------------------------------------- */

    $uploadedPhotoPath = null;
    $absolutePhotoPath = null;

    if (
        isset($_FILES['profile_photo']) &&
        $_FILES['profile_photo']['error'] !== UPLOAD_ERR_NO_FILE
    ) {

        $photo = $_FILES['profile_photo'];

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

            $allowedPhotoTypes = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp'
            ];

            if (!isset($allowedPhotoTypes[$mimeType])) {
                $errors[] = "Only JPG, PNG and WEBP profile photos are allowed.";
            }
        }
    }

    /* =====================================================
       CREATE STAFF ACCOUNT AND PROFILE
    ===================================================== */

    if (empty($errors)) {

        $passwordHash = password_hash(
            $password,
            PASSWORD_DEFAULT
        );

        $prefix = $prefixes[$fields['role']];

        try {

            /*
             * Save profile photo.
             * Only validated image MIME types are accepted.
             */

            if (
                isset($_FILES['profile_photo']) &&
                $_FILES['profile_photo']['error'] === UPLOAD_ERR_OK
            ) {

                $uploadDirectory = __DIR__ . "/../../uploads/staff/";

                if (
                    !is_dir($uploadDirectory) &&
                    !mkdir($uploadDirectory, 0755, true) &&
                    !is_dir($uploadDirectory)
                ) {
                    throw new Exception("Unable to create staff photo directory.");
                }

                $extension = $allowedPhotoTypes[$mimeType];

                $fileName = bin2hex(random_bytes(20)) . "." . $extension;

                $absolutePhotoPath = $uploadDirectory . $fileName;

                $uploadedPhotoPath = "uploads/staff/" . $fileName;

                if (!move_uploaded_file(
                    $_FILES['profile_photo']['tmp_name'],
                    $absolutePhotoPath
                )) {
                    throw new Exception("Unable to save profile photo.");
                }
            }

            $conn->begin_transaction();

            /* -----------------------------------------
               INSERT LOGIN ACCOUNT
            ----------------------------------------- */

            $insertStmt = $conn->prepare("
                INSERT INTO admins
                    (staff_id, name, email, password, role, status)
                VALUES
                    (NULL, ?, ?, ?, ?, ?)
            ");

            if (!$insertStmt) {
                throw new Exception("Unable to prepare staff account creation.");
            }

            $insertStmt->bind_param(
                "sssss",
                $fields['name'],
                $fields['email'],
                $passwordHash,
                $fields['role'],
                $fields['status']
            );

            if (!$insertStmt->execute()) {
                throw new Exception("Unable to create staff account.");
            }

            $newId = (int)$conn->insert_id;

            $insertStmt->close();

            /* -----------------------------------------
               GENERATE STAFF ID
            ----------------------------------------- */

            $generatedStaffId = $prefix . str_pad(
                (string)$newId,
                3,
                '0',
                STR_PAD_LEFT
            );

            $updateStmt = $conn->prepare("
                UPDATE admins
                SET staff_id = ?
                WHERE id = ?
            ");

            if (!$updateStmt) {
                throw new Exception("Unable to prepare Staff ID update.");
            }

            $updateStmt->bind_param(
                "si",
                $generatedStaffId,
                $newId
            );

            if (!$updateStmt->execute() || $updateStmt->affected_rows !== 1) {
                throw new Exception("Unable to save generated Staff ID.");
            }

            $updateStmt->close();

            /* -----------------------------------------
               INSERT PROFESSIONAL STAFF PROFILE
            ----------------------------------------- */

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
            ");

            if (!$profileStmt) {
                throw new Exception("Unable to prepare staff profile creation.");
            }

            $experienceYears = (float)$fields['experience_years'];

            $profileStmt->bind_param(
                'isssssssssssssssdssssss',
                $newId,
                $fields['gender'],
                $fields['date_of_birth'],
                $fields['phone'],
                $fields['alternate_phone'],
                $fields['address'],
                $fields['emergency_contact_name'],
                $fields['emergency_contact_phone'],
                $fields['department'],
                $fields['designation'],
                $fields['employment_type'],
                $fields['joining_date'],
                $fields['reporting_manager'],
                $fields['work_shift'],
                $fields['work_location'],
                $fields['education'],
                $experienceYears,
                $fields['previous_employer'],
                $fields['skills'],
                $fields['certifications'],
                $fields['languages'],
                $uploadedPhotoPath,
                $fields['notes']
            );

            if (!$profileStmt->execute()) {
                throw new Exception("Unable to save professional staff profile.");
            }

            $profileStmt->close();

            /* -----------------------------------------
               COMMIT
            ----------------------------------------- */

            $conn->commit();

            $createdStaffId = $generatedStaffId;
            $createdStaffName = $fields['name'];

            // Rotate CSRF token after successful submission.
            $_SESSION['staff_csrf_token'] = bin2hex(random_bytes(32));

            // Reset form.
            foreach ($fields as $key => $value) {
                $fields[$key] = '';
            }

            $fields['role'] = 'receptionist';
            $fields['status'] = 'active';
            $fields['employment_type'] = 'full_time';
            $fields['experience_years'] = '0';

        } catch (Throwable $e) {

            try {
                $conn->rollback();
            } catch (Throwable $rollbackError) {
                error_log("HotelLux staff rollback error: " . $rollbackError->getMessage());
            }

            // Remove uploaded photo if database creation failed.
            if (
                $absolutePhotoPath !== null &&
                is_file($absolutePhotoPath)
            ) {
                unlink($absolutePhotoPath);
            }

            error_log(
                "HotelLux staff creation error: " . $e->getMessage()
            );

            $errors[] = "Staff account and profile could not be created. Please check the database setup and try again.";
        }
    }
}

require_once __DIR__ . "/../../includes/header.php";
?>

<style>
.staff-add-page,
.staff-add-page * {
    box-sizing: border-box;
}

.staff-add-page {
    width: 100%;
    max-width: 1150px;
    margin: 0 auto;
    padding: 8px 4px 35px;
    color: #202a3c;
    font-family: 'DM Sans', sans-serif;
}

.staff-add-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 25px;
}

.staff-add-heading h1 {
    margin: 0;
    color: #192338;
    font-size: 26px;
    font-weight: 750;
    letter-spacing: -.6px;
}

.staff-add-heading p {
    margin: 7px 0 0;
    color: #8992a3;
    font-size: 12px;
}

.staff-back-link {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    color: #6555c7;
    font-size: 11px;
    font-weight: 700;
    text-decoration: none;
}

.staff-back-link:hover {
    color: #5142ad;
}

.staff-add-card {
    background: #fff;
    border: 1px solid #e8eaf0;
    border-radius: 13px;
    overflow: hidden;
    box-shadow: 0 3px 12px rgba(24, 35, 56, .025);
}

.staff-add-card-header {
    padding: 21px 24px;
    border-bottom: 1px solid #edf0f4;
}

.staff-add-card-header h2 {
    margin: 0;
    color: #202a3d;
    font-size: 15px;
    font-weight: 750;
}

.staff-add-card-header p {
    margin: 6px 0 0;
    color: #929aaa;
    font-size: 11px;
}

.staff-add-form {
    padding: 25px 24px;
}

.staff-form-section {
    margin-bottom: 30px;
}

.staff-form-section:last-of-type {
    margin-bottom: 25px;
}

.staff-form-section-title {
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

.staff-form-section-title i {
    color: #6555c7;
}

.staff-form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 19px;
}

.staff-form-group {
    min-width: 0;
}

.staff-form-group.full-width {
    grid-column: 1 / -1;
}

.staff-form-group label {
    display: block;
    margin-bottom: 8px;
    color: #4b566c;
    font-size: 11px;
    font-weight: 700;
}

.staff-form-group label span {
    color: #d05d65;
}

.staff-form-control {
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

.staff-form-control:focus {
    border-color: #8274d2;
    box-shadow: 0 0 0 3px rgba(101, 85, 199, .08);
}

textarea.staff-form-control {
    min-height: 90px;
    resize: vertical;
}

.staff-form-help {
    display: block;
    margin-top: 7px;
    color: #929aaa;
    font-size: 10px;
    line-height: 1.5;
}

.staff-password-wrap {
    position: relative;
}

.staff-password-wrap .staff-form-control {
    padding-right: 43px;
}

.staff-password-toggle {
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

.staff-password-toggle:hover {
    color: #6555c7;
}

.staff-id-preview {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 15px;
    background: #f8f7ff;
    border: 1px solid #e9e5ff;
    border-radius: 9px;
    margin-bottom: 25px;
}

.staff-id-preview-icon {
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

.staff-id-preview strong {
    display: block;
    color: #3c3479;
    font-size: 11px;
    margin-bottom: 4px;
}

.staff-id-preview span {
    color: #85809f;
    font-size: 10px;
    line-height: 1.5;
}

.staff-photo-help {
    padding: 12px;
    border-radius: 8px;
    background: #f8f7ff;
    color: #70689b;
    font-size: 10px;
    line-height: 1.6;
}

.staff-form-actions {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    gap: 10px;
    padding-top: 20px;
    border-top: 1px solid #edf0f4;
}

.staff-cancel-btn,
.staff-submit-btn {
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

.staff-cancel-btn {
    border: 1px solid #e3e6ed;
    background: #fff;
    color: #657087;
}

.staff-submit-btn {
    border: 0;
    background: #6555c7;
    color: #fff;
    box-shadow: 0 4px 12px rgba(101, 85, 199, .15);
}

.staff-submit-btn:hover {
    background: #5142ad;
}

.staff-cancel-btn:hover {
    background: #f8f9fb;
}

.staff-alert {
    margin-bottom: 20px;
    padding: 13px 15px;
    border-radius: 8px;
    font-size: 11px;
    line-height: 1.7;
}

.staff-alert.error {
    color: #a83e48;
    background: #fff1f1;
    border: 1px solid #f6d9dc;
}

.staff-alert.success {
    color: #20734f;
    background: #eef9f2;
    border: 1px solid #d5efdf;
}

.staff-alert ul {
    margin: 7px 0 0;
    padding-left: 18px;
}

.staff-created-id {
    display: inline-block;
    margin: 10px 0;
    padding: 9px 13px;
    border: 1px dashed #a8d9b9;
    border-radius: 7px;
    background: #fff;
    color: #176c45;
    font-size: 17px;
    font-weight: 800;
    letter-spacing: 1px;
}

.staff-success-link {
    display: inline-block;
    margin-top: 7px;
    color: #176c45;
    font-weight: 750;
    text-decoration: underline;
}

.staff-required-note {
    margin: 0 0 20px;
    color: #929aaa;
    font-size: 10px;
}

@media (max-width: 650px) {
    .staff-add-page {
        padding: 0 0 25px;
    }

    .staff-add-heading {
        align-items: flex-start;
        flex-direction: column;
    }

    .staff-add-heading h1 {
        font-size: 23px;
    }

    .staff-add-form {
        padding: 19px 16px;
    }

    .staff-add-card-header {
        padding: 18px 16px;
    }

    .staff-form-grid {
        grid-template-columns: 1fr;
        gap: 16px;
    }

    .staff-form-group.full-width {
        grid-column: auto;
    }

    .staff-form-actions {
        flex-direction: column-reverse;
    }

    .staff-cancel-btn,
    .staff-submit-btn {
        width: 100%;
    }
}
</style>

<div class="staff-add-page">

    <div class="staff-add-heading">
        <div>
            <h1>Add New Staff</h1>
            <p>Create a staff account and maintain a complete employee profile.</p>
        </div>

        <a href="list.php" class="staff-back-link">
            <i class="fa-solid fa-arrow-left"></i>
            Back to Staff
        </a>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="staff-alert error">
            <strong>Please correct the following:</strong>
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= $escape($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($createdStaffId !== ''): ?>
        <div class="staff-alert success">
            <strong>Staff account and professional profile created successfully.</strong>
            <br>
            <?= $escape($createdStaffName) ?>'s Staff ID:
            <br>
            <span class="staff-created-id">
                <?= $escape($createdStaffId) ?>
            </span>
            <br>
            Share the Staff ID and temporary login password securely with the staff member.
            <br>
            <a href="list.php" class="staff-success-link">
                Go to Staff Directory
            </a>
        </div>
    <?php endif; ?>

    <section class="staff-add-card">

        <div class="staff-add-card-header">
            <h2>Employee Registration</h2>
            <p>Complete the employee's account, personal and professional information.</p>
        </div>

        <form
            method="POST"
            class="staff-add-form"
            enctype="multipart/form-data"
            autocomplete="off"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= $escape($_SESSION['staff_csrf_token']) ?>"
            >

            <p class="staff-required-note">
                Fields marked with <span style="color:#d05d65">*</span> are required.
            </p>

            <!-- =====================================
                 PERSONAL INFORMATION
            ====================================== -->

            <section class="staff-form-section">

                <h3 class="staff-form-section-title">
                    <i class="fa-solid fa-user"></i>
                    Personal Information
                </h3>

                <div class="staff-form-grid">

                    <div class="staff-form-group">
                        <label for="staffName">
                            Full Name <span>*</span>
                        </label>
                        <input
                            type="text"
                            id="staffName"
                            name="name"
                            class="staff-form-control"
                            placeholder="Enter full name"
                            value="<?= $escape($fields['name']) ?>"
                            maxlength="150"
                            required
                        >
                    </div>

                    <div class="staff-form-group">
                        <label for="staffEmail">
                            Email Address <span>*</span>
                        </label>
                        <input
                            type="email"
                            id="staffEmail"
                            name="email"
                            class="staff-form-control"
                            placeholder="employee@example.com"
                            value="<?= $escape($fields['email']) ?>"
                            maxlength="150"
                            required
                        >
                    </div>

                    <div class="staff-form-group">
                        <label for="staffGender">Gender</label>
                        <select
                            id="staffGender"
                            name="gender"
                            class="staff-form-control"
                        >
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

                    <div class="staff-form-group">
                        <label for="staffDOB">Date of Birth</label>
                        <input
                            type="date"
                            id="staffDOB"
                            name="date_of_birth"
                            class="staff-form-control"
                            max="<?= date('Y-m-d') ?>"
                            value="<?= $escape($fields['date_of_birth']) ?>"
                        >
                    </div>

                    <div class="staff-form-group">
                        <label for="staffPhone">Primary Phone</label>
                        <input
                            type="tel"
                            id="staffPhone"
                            name="phone"
                            class="staff-form-control"
                            placeholder="+91 98765 43210"
                            maxlength="20"
                            value="<?= $escape($fields['phone']) ?>"
                        >
                    </div>

                    <div class="staff-form-group">
                        <label for="staffAlternatePhone">Alternate Phone</label>
                        <input
                            type="tel"
                            id="staffAlternatePhone"
                            name="alternate_phone"
                            class="staff-form-control"
                            placeholder="Alternate contact number"
                            maxlength="20"
                            value="<?= $escape($fields['alternate_phone']) ?>"
                        >
                    </div>

                    <div class="staff-form-group full-width">
                        <label for="staffAddress">Residential Address</label>
                        <textarea
                            id="staffAddress"
                            name="address"
                            class="staff-form-control"
                            placeholder="Enter complete residential address"
                        ><?= $escape($fields['address']) ?></textarea>
                    </div>

                </div>

            </section>

            <!-- =====================================
                 EMERGENCY CONTACT
            ====================================== -->

            <section class="staff-form-section">

                <h3 class="staff-form-section-title">
                    <i class="fa-solid fa-phone-volume"></i>
                    Emergency Contact Information
                </h3>

                <div class="staff-form-grid">

                    <div class="staff-form-group">
                        <label for="emergencyName">Contact Person Name</label>
                        <input
                            type="text"
                            id="emergencyName"
                            name="emergency_contact_name"
                            class="staff-form-control"
                            placeholder="Emergency contact person's name"
                            maxlength="150"
                            value="<?= $escape($fields['emergency_contact_name']) ?>"
                        >
                    </div>

                    <div class="staff-form-group">
                        <label for="emergencyPhone">Emergency Contact Number</label>
                        <input
                            type="tel"
                            id="emergencyPhone"
                            name="emergency_contact_phone"
                            class="staff-form-control"
                            placeholder="Emergency contact phone"
                            maxlength="20"
                            value="<?= $escape($fields['emergency_contact_phone']) ?>"
                        >
                    </div>

                </div>

            </section>

            <!-- =====================================
                 EMPLOYMENT INFORMATION
            ====================================== -->

            <section class="staff-form-section">

                <h3 class="staff-form-section-title">
                    <i class="fa-solid fa-briefcase"></i>
                    Employment Information
                </h3>

                <div class="staff-form-grid">

                    <div class="staff-form-group">
                        <label for="staffRole">
                            System Access Role <span>*</span>
                        </label>
                        <select
                            id="staffRole"
                            name="role"
                            class="staff-form-control"
                            required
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
                        <span class="staff-form-help">
                            Determines the employee's system access permissions.
                        </span>
                    </div>

                    <div class="staff-form-group">
                        <label for="staffStatus">
                            Login Account Status <span>*</span>
                        </label>
                        <select
                            id="staffStatus"
                            name="status"
                            class="staff-form-control"
                            required
                        >
                            <option value="active" <?= $fields['status'] === 'active' ? 'selected' : '' ?>>
                                Active
                            </option>
                            <option value="inactive" <?= $fields['status'] === 'inactive' ? 'selected' : '' ?>>
                                Inactive
                            </option>
                        </select>
                    </div>

                    <div class="staff-form-group">
                        <label for="staffDepartment">Department</label>
                        <select
                            id="staffDepartment"
                            name="department"
                            class="staff-form-control"
                        >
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

                    <div class="staff-form-group">
                        <label for="staffDesignation">Job Designation</label>
                        <input
                            type="text"
                            id="staffDesignation"
                            name="designation"
                            class="staff-form-control"
                            placeholder="e.g. Front Office Executive"
                            maxlength="100"
                            value="<?= $escape($fields['designation']) ?>"
                        >
                    </div>

                    <div class="staff-form-group">
                        <label for="employmentType">Employment Type</label>
                        <select
                            id="employmentType"
                            name="employment_type"
                            class="staff-form-control"
                        >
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

                    <div class="staff-form-group">
                        <label for="joiningDate">Joining Date</label>
                        <input
                            type="date"
                            id="joiningDate"
                            name="joining_date"
                            class="staff-form-control"
                            max="<?= date('Y-m-d') ?>"
                            value="<?= $escape($fields['joining_date']) ?>"
                        >
                    </div>

                    <div class="staff-form-group">
                        <label for="reportingManager">Reporting Manager</label>
                        <input
                            type="text"
                            id="reportingManager"
                            name="reporting_manager"
                            class="staff-form-control"
                            placeholder="Manager's name"
                            maxlength="150"
                            value="<?= $escape($fields['reporting_manager']) ?>"
                        >
                    </div>

                    <div class="staff-form-group">
                        <label for="workShift">Work Shift</label>
                        <select
                            id="workShift"
                            name="work_shift"
                            class="staff-form-control"
                        >
                            <option value="">Select work shift</option>
                            <?php
                            $shifts = [
                                'Morning Shift',
                                'General Shift',
                                'Evening Shift',
                                'Night Shift',
                                'Rotational Shift'
                            ];
                            ?>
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

                    <div class="staff-form-group full-width">
                        <label for="workLocation">Work Location</label>
                        <input
                            type="text"
                            id="workLocation"
                            name="work_location"
                            class="staff-form-control"
                            placeholder="e.g. HotelLux - Ahmedabad"
                            maxlength="150"
                            value="<?= $escape($fields['work_location']) ?>"
                        >
                    </div>

                </div>

            </section>

            <!-- =====================================
                 PROFESSIONAL INFORMATION
            ====================================== -->

            <section class="staff-form-section">

                <h3 class="staff-form-section-title">
                    <i class="fa-solid fa-graduation-cap"></i>
                    Professional Information
                </h3>

                <div class="staff-form-grid">

                    <div class="staff-form-group">
                        <label for="education">Education / Qualification</label>
                        <input
                            type="text"
                            id="education"
                            name="education"
                            class="staff-form-control"
                            placeholder="e.g. Bachelor's Degree"
                            maxlength="150"
                            value="<?= $escape($fields['education']) ?>"
                        >
                    </div>

                    <div class="staff-form-group">
                        <label for="experienceYears">Total Experience (Years)</label>
                        <input
                            type="number"
                            id="experienceYears"
                            name="experience_years"
                            class="staff-form-control"
                            min="0"
                            max="99.9"
                            step="0.1"
                            value="<?= $escape($fields['experience_years']) ?>"
                        >
                    </div>

                    <div class="staff-form-group full-width">
                        <label for="previousEmployer">Previous Employer</label>
                        <input
                            type="text"
                            id="previousEmployer"
                            name="previous_employer"
                            class="staff-form-control"
                            placeholder="Previous company or hotel name"
                            maxlength="150"
                            value="<?= $escape($fields['previous_employer']) ?>"
                        >
                    </div>

                    <div class="staff-form-group full-width">
                        <label for="staffSkills">Professional Skills</label>
                        <textarea
                            id="staffSkills"
                            name="skills"
                            class="staff-form-control"
                            placeholder="e.g. Guest handling, front desk operations, communication, billing..."
                        ><?= $escape($fields['skills']) ?></textarea>
                    </div>

                    <div class="staff-form-group">
                        <label for="certifications">Certifications</label>
                        <textarea
                            id="certifications"
                            name="certifications"
                            class="staff-form-control"
                            placeholder="List relevant certifications"
                        ><?= $escape($fields['certifications']) ?></textarea>
                    </div>

                    <div class="staff-form-group">
                        <label for="languages">Languages Known</label>
                        <textarea
                            id="languages"
                            name="languages"
                            class="staff-form-control"
                            placeholder="e.g. English, Hindi, Gujarati"
                        ><?= $escape($fields['languages']) ?></textarea>
                    </div>

                </div>

            </section>

            <!-- =====================================
                 PROFILE PHOTO AND NOTES
            ====================================== -->

            <section class="staff-form-section">

                <h3 class="staff-form-section-title">
                    <i class="fa-solid fa-id-card"></i>
                    Profile & Additional Information
                </h3>

                <div class="staff-form-grid">

                    <div class="staff-form-group full-width">
                        <label for="profilePhoto">Employee Profile Photo</label>
                        <input
                            type="file"
                            id="profilePhoto"
                            name="profile_photo"
                            class="staff-form-control"
                            accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                        >
                        <span class="staff-form-help">
                            JPG, PNG or WEBP. Maximum file size: 2 MB.
                        </span>
                    </div>

                    <div class="staff-form-group full-width">
                        <label for="staffNotes">Internal Staff Notes</label>
                        <textarea
                            id="staffNotes"
                            name="notes"
                            class="staff-form-control"
                            placeholder="Additional internal information about this employee..."
                        ><?= $escape($fields['notes']) ?></textarea>
                    </div>

                </div>

            </section>

            <!-- =====================================
                 STAFF ID PREVIEW
            ====================================== -->

            <div class="staff-id-preview">
                <div class="staff-id-preview-icon">
                    <i class="fa-solid fa-id-card"></i>
                </div>
                <div>
                    <strong>Automatic Staff ID Generation</strong>
                    <span>
                        A unique Staff ID will be generated and saved automatically after account creation.
                    </span>
                </div>
            </div>

            <!-- =====================================
                 LOGIN CREDENTIALS
            ====================================== -->

            <section class="staff-form-section">

                <h3 class="staff-form-section-title">
                    <i class="fa-solid fa-lock"></i>
                    Login Credentials
                </h3>

                <div class="staff-form-grid">

                    <div class="staff-form-group">
                        <label for="staffPassword">
                            Password <span>*</span>
                        </label>

                        <div class="staff-password-wrap">
                            <input
                                type="password"
                                id="staffPassword"
                                name="password"
                                class="staff-form-control"
                                placeholder="Create a password"
                                minlength="8"
                                autocomplete="new-password"
                                required
                            >

                            <button
                                type="button"
                                class="staff-password-toggle"
                                data-target="staffPassword"
                                aria-label="Show password"
                            >
                                <i class="fa-regular fa-eye"></i>
                            </button>
                        </div>

                        <span class="staff-form-help">
                            Minimum 8 characters.
                        </span>
                    </div>

                    <div class="staff-form-group">
                        <label for="staffConfirmPassword">
                            Confirm Password <span>*</span>
                        </label>

                        <div class="staff-password-wrap">
                            <input
                                type="password"
                                id="staffConfirmPassword"
                                name="confirm_password"
                                class="staff-form-control"
                                placeholder="Confirm password"
                                minlength="8"
                                autocomplete="new-password"
                                required
                            >

                            <button
                                type="button"
                                class="staff-password-toggle"
                                data-target="staffConfirmPassword"
                                aria-label="Show password"
                            >
                                <i class="fa-regular fa-eye"></i>
                            </button>
                        </div>
                    </div>

                </div>

            </section>

            <!-- =====================================
                 FORM ACTIONS
            ====================================== -->

            <div class="staff-form-actions">

                <a href="list.php" class="staff-cancel-btn">
                    Cancel
                </a>

                <button type="submit" class="staff-submit-btn">
                    <i class="fa-solid fa-user-plus"></i>
                    Create Staff Account
                </button>

            </div>

        </form>

    </section>

</div>

<script>
document.querySelectorAll('.staff-password-toggle').forEach(function(button) {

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
</script>

<?php
require_once __DIR__ . "/../../includes/footer.php";
?>
