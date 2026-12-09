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

    // Hotel roles
    'admin'                  => 'Administrator',
    'manager'                => 'Manager',
    'receptionist'           => 'Receptionist',
    'housekeeping'           => 'Housekeeping',
    'accountant'             => 'Accountant',

    // Restaurant roles
    'restaurant_manager'     => 'Restaurant Manager',
    'restaurant_supervisor'  => 'Restaurant Supervisor',
    'cashier'                => 'Cashier',
    'waiter'                 => 'Waiter',
    'chef'                   => 'Chef'

];

$prefixes = [

    // Hotel staff ID prefixes
    'admin'                  => 'ADM',
    'manager'                => 'MGR',
    'receptionist'           => 'REC',
    'housekeeping'           => 'HK',
    'accountant'             => 'ACC',

    // Restaurant staff ID prefixes
    'restaurant_manager'     => 'RMG',
    'restaurant_supervisor'  => 'RSV',
    'cashier'                => 'CSH',
    'waiter'                 => 'WTR',
    'chef'                   => 'CHF'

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

        if (
            isset($_POST[$key]) &&
            !is_array($_POST[$key])
        ) {
            $fields[$key] = trim((string)$_POST[$key]);
        }

    }

    $fields['email'] = strtolower($fields['email']);

    /* =====================================================
       RESTAURANT STAFF DEPARTMENT DEFAULT
    ====================================================== */

    if (
        in_array($fields['role'], $restaurantRoles, true) &&
        $fields['department'] === ''
    ) {
        $fields['department'] = 'Food & Beverage';
    }

    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $csrfToken = $_POST['csrf_token'] ?? '';

    /* =====================================================
       CSRF CHECK
    ====================================================== */

    if (
        empty($_SESSION['staff_csrf_token']) ||
        !is_string($csrfToken) ||
        !hash_equals($_SESSION['staff_csrf_token'], $csrfToken)
    ) {
        $errors[] = "Your session has expired. Please refresh the page and try again.";
    }

    /* =====================================================
       ACCOUNT VALIDATION
    ====================================================== */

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

    if (!is_string($password) || strlen($password) < 8) {
        $errors[] = "Password must contain at least 8 characters.";
    }

    if (
        !is_string($confirmPassword) ||
        $password !== $confirmPassword
    ) {
        $errors[] = "Password and confirm password do not match.";
    }

    /* =====================================================
       PERSONAL INFORMATION VALIDATION
    ====================================================== */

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

    if (
        strlen($fields['phone']) > 20 ||
        strlen($fields['alternate_phone']) > 20 ||
        strlen($fields['emergency_contact_phone']) > 20
    ) {
        $errors[] = "Phone numbers cannot exceed 20 characters.";
    }

    /* =====================================================
       EMPLOYMENT VALIDATION
    ====================================================== */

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

    /* =====================================================
       DUPLICATE EMAIL CHECK
    ====================================================== */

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

    /* =====================================================
       PROFILE PHOTO VALIDATION
    ====================================================== */

    $uploadedPhotoPath = null;
    $absolutePhotoPath = null;
    $allowedPhotoTypes = [];
    $mimeType = '';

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
    ====================================================== */

    if (empty($errors)) {

        $passwordHash = password_hash(
            $password,
            PASSWORD_DEFAULT
        );

        $prefix = $prefixes[$fields['role']];

        $transactionStarted = false;

        try {

            /* =============================================
               PROFILE PHOTO UPLOAD
            ============================================== */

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

            /* =============================================
               START DATABASE TRANSACTION
            ============================================== */

            if (!$conn->begin_transaction()) {
                throw new Exception("Unable to start database transaction.");
            }

            $transactionStarted = true;

            /* =============================================
               INSERT LOGIN ACCOUNT
            ============================================== */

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

                $insertStmt->close();

                throw new Exception("Unable to create staff account.");

            }

            $newId = (int)$conn->insert_id;

            $insertStmt->close();

            if ($newId <= 0) {
                throw new Exception("Invalid staff account ID generated.");
            }

            /* =============================================
               GENERATE STAFF ID
            ============================================== */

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

            if (
                !$updateStmt->execute() ||
                $updateStmt->affected_rows !== 1
            ) {

                $updateStmt->close();

                throw new Exception("Unable to save generated Staff ID.");

            }

            $updateStmt->close();

            /* =============================================
               INSERT PROFESSIONAL STAFF PROFILE
            ============================================== */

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

                $profileStmt->close();

                throw new Exception("Unable to save professional staff profile.");

            }

            $profileStmt->close();

            /* =============================================
               COMMIT TRANSACTION
            ============================================== */

            if (!$conn->commit()) {
                throw new Exception("Unable to complete staff registration.");
            }

            $transactionStarted = false;

            /* =============================================
               SUCCESS RESPONSE
            ============================================== */

            $createdStaffId = $generatedStaffId;
            $createdStaffName = $fields['name'];

            $_SESSION['staff_csrf_token'] = bin2hex(random_bytes(32));

            foreach ($fields as $key => $value) {
                $fields[$key] = '';
            }

            $fields['role'] = 'receptionist';
            $fields['status'] = 'active';
            $fields['employment_type'] = 'full_time';
            $fields['experience_years'] = '0';

        } catch (Throwable $e) {

            /* =============================================
               ROLLBACK
            ============================================== */

            if ($transactionStarted) {

                try {
                    $conn->rollback();
                } catch (Throwable $rollbackError) {

                    error_log(
                        "HotelLux staff rollback error: " .
                        $rollbackError->getMessage()
                    );

                }

            }

            /* =============================================
               REMOVE ORPHAN PHOTO
            ============================================== */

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
    --sa-primary: #6555c7;
    --sa-primary-dark: #5142ad;
    --sa-primary-soft: #f4f1ff;
    --sa-heading: #202a3c;
    --sa-text: #536078;
    --sa-muted: #8993a6;
    --sa-border: #e9ecf2;

    width: 100%;
    max-width: 1240px;
    margin: 0 auto;
    padding: 12px 8px 40px;
    color: var(--sa-heading);
    font-family: 'DM Sans', sans-serif;
}

.sa-page-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 24px;
    margin-bottom: 25px;
}

.sa-header-content {
    min-width: 0;
}

.sa-eyebrow {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 9px;
    color: var(--sa-primary);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.3px;
    text-transform: uppercase;
}

.sa-page-title {
    margin: 0;
    color: #202a3c;
    font-size: 27px;
    font-weight: 800;
    line-height: 1.25;
    letter-spacing: -.8px;
}

.sa-page-subtitle {
    margin: 8px 0 0;
    color: #8992a3;
    font-size: 12px;
    line-height: 1.6;
}

.sa-header-actions {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-shrink: 0;
}

.sa-back-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    min-height: 41px;
    padding: 0 15px;
    border: 1px solid #e5e7ef;
    border-radius: 8px;
    background: #fff;
    color: #59647a;
    font-size: 11px;
    font-weight: 750;
    text-decoration: none;
    transition: .2s ease;
}

.sa-back-button:hover {
    border-color: #d7d0fa;
    background: #faf9ff;
    color: var(--sa-primary);
    transform: translateY(-1px);
}

.sa-intro-strip {
    display: flex;
    align-items: center;
    gap: 15px;
    margin-bottom: 20px;
    padding: 17px 19px;
    border: 1px solid #e9e5fb;
    border-radius: 11px;
    background: linear-gradient(110deg, #f8f6ff 0%, #fff 100%);
}

.sa-intro-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 42px;
    height: 42px;
    flex-shrink: 0;
    border: 1px solid #e8e2ff;
    border-radius: 10px;
    background: #efebff;
    color: var(--sa-primary);
    font-size: 17px;
}

.sa-intro-copy strong {
    display: block;
    margin-bottom: 4px;
    color: #343052;
    font-size: 12px;
    font-weight: 800;
}

.sa-intro-copy span {
    display: block;
    color: #85839b;
    font-size: 10px;
    line-height: 1.6;
}

.sa-alert {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    margin-bottom: 19px;
    padding: 15px 17px;
    border-radius: 10px;
    font-size: 11px;
    line-height: 1.7;
}

.sa-alert-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 30px;
    height: 30px;
    flex-shrink: 0;
    border-radius: 8px;
}

.sa-alert.error {
    border: 1px solid #f3dadd;
    background: #fff7f7;
    color: #a83e48;
}

.sa-alert.error .sa-alert-icon {
    background: #ffe8e9;
    color: #b94d57;
}

.sa-alert.success {
    border: 1px solid #d7eddf;
    background: #f4fbf6;
    color: #20734f;
}

.sa-alert.success .sa-alert-icon {
    background: #e1f4e7;
    color: #20734f;
}

.sa-alert-content {
    min-width: 0;
    flex: 1;
}

.sa-alert-content strong {
    display: block;
    font-size: 12px;
    font-weight: 800;
}

.sa-alert ul {
    margin: 7px 0 0;
    padding-left: 18px;
}

.sa-created-id {
    display: inline-block;
    margin: 10px 0 5px;
    padding: 9px 14px;
    border: 1px dashed #a8d9b9;
    border-radius: 7px;
    background: #fff;
    color: #176c45;
    font-size: 18px;
    font-weight: 850;
    letter-spacing: 1.2px;
}

.sa-success-link {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin-top: 7px;
    color: #176c45;
    font-size: 11px;
    font-weight: 800;
    text-decoration: none;
}

.sa-success-link:hover {
    text-decoration: underline;
}

.sa-main-card {
    overflow: hidden;
    border: 1px solid #e7eaf0;
    border-radius: 13px;
    background: #fff;
    box-shadow: 0 5px 22px rgba(28, 38, 61, .035);
}

.sa-card-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    padding: 21px 25px;
    border-bottom: 1px solid #edf0f4;
    background: #fff;
}

.sa-card-heading {
    display: flex;
    align-items: center;
    gap: 13px;
}

.sa-card-heading-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 39px;
    height: 39px;
    flex-shrink: 0;
    border-radius: 10px;
    background: var(--sa-primary-soft);
    color: var(--sa-primary);
    font-size: 15px;
}

.sa-card-heading h2 {
    margin: 0;
    color: #263149;
    font-size: 14px;
    font-weight: 800;
}

.sa-card-heading p {
    margin: 5px 0 0;
    color: #929aaa;
    font-size: 10px;
}

.sa-required-label {
    color: #929aaa;
    font-size: 10px;
    white-space: nowrap;
}

.sa-required-label span {
    color: #d05d65;
    font-weight: 800;
}

.sa-form {
    padding: 25px;
}

.sa-form-section {
    margin-bottom: 23px;
    padding: 22px;
    border: 1px solid #eceef3;
    border-radius: 11px;
    background: #fff;
    transition: border-color .2s ease, box-shadow .2s ease;
}

.sa-form-section:hover {
    border-color: #e3def8;
}

.sa-form-section:last-of-type {
    margin-bottom: 22px;
}

.sa-section-heading {
    display: flex;
    align-items: center;
    gap: 12px;
    margin: 0 0 20px;
    padding-bottom: 15px;
    border-bottom: 1px solid #eff1f5;
}

.sa-section-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 35px;
    height: 35px;
    flex-shrink: 0;
    border-radius: 9px;
    background: #f3f0ff;
    color: var(--sa-primary);
    font-size: 13px;
}

.sa-section-heading h3 {
    margin: 0;
    color: #28344b;
    font-size: 12px;
    font-weight: 850;
}

.sa-section-heading p {
    margin: 4px 0 0;
    color: #969eae;
    font-size: 10px;
    font-weight: 400;
}

.sa-form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 19px 21px;
}

.sa-form-group {
    min-width: 0;
}

.sa-form-group.full-width {
    grid-column: 1 / -1;
}

.sa-form-group label {
    display: block;
    margin-bottom: 8px;
    color: #4b566c;
    font-size: 10.5px;
    font-weight: 800;
}

.sa-form-group label span {
    color: #d05d65;
}

.sa-form-control {
    display: block;
    width: 100%;
    min-height: 43px;
    padding: 10px 13px;
    border: 1px solid #e1e5ed;
    border-radius: 8px;
    outline: none;
    background: #fff;
    color: #303b51;
    font-family: inherit;
    font-size: 11.5px;
    line-height: 1.5;
    transition: border-color .2s ease, box-shadow .2s ease, background .2s ease;
}

.sa-form-control::placeholder {
    color: #aab1bf;
    opacity: 1;
}

.sa-form-control:hover {
    border-color: #cfd3df;
}

.sa-form-control:focus {
    border-color: #8274d2;
    background: #fff;
    box-shadow: 0 0 0 3px rgba(101, 85, 199, .09);
}

textarea.sa-form-control {
    min-height: 94px;
    resize: vertical;
}

.sa-form-help {
    display: block;
    margin-top: 7px;
    color: #929aaa;
    font-size: 9.5px;
    line-height: 1.6;
}

.sa-password-wrap {
    position: relative;
}

.sa-password-wrap .sa-form-control {
    padding-right: 45px;
}

.sa-password-toggle {
    position: absolute;
    top: 0;
    right: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 43px;
    height: 43px;
    border: 0;
    border-radius: 0 8px 8px 0;
    background: transparent;
    color: #929aaa;
    cursor: pointer;
}

.sa-password-toggle:hover {
    color: var(--sa-primary);
}

.sa-file-control {
    padding: 8px 10px;
    background: #fcfcfe;
}

.sa-file-control::file-selector-button {
    margin-right: 12px;
    padding: 7px 11px;
    border: 1px solid #e6e1fa;
    border-radius: 6px;
    background: #f4f1ff;
    color: #6253b9;
    font-family: inherit;
    font-size: 10px;
    font-weight: 750;
    cursor: pointer;
}

.sa-id-preview {
    display: flex;
    align-items: center;
    gap: 14px;
    margin: 0 0 23px;
    padding: 16px 18px;
    border: 1px solid #e7e2fb;
    border-radius: 10px;
    background: linear-gradient(110deg, #f8f6ff 0%, #fdfcff 100%);
}

.sa-id-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 40px;
    height: 40px;
    flex-shrink: 0;
    border: 1px solid #e7e1ff;
    border-radius: 10px;
    background: #efebff;
    color: var(--sa-primary);
    font-size: 15px;
}

.sa-id-copy strong {
    display: block;
    margin-bottom: 5px;
    color: #413b78;
    font-size: 11px;
    font-weight: 850;
}

.sa-id-copy span {
    display: block;
    color: #85809f;
    font-size: 10px;
    line-height: 1.6;
}

.sa-form-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    padding-top: 21px;
    border-top: 1px solid #edf0f4;
}

.sa-footer-note {
    display: flex;
    align-items: center;
    gap: 8px;
    color: #929aaa;
    font-size: 10px;
    line-height: 1.5;
}

.sa-footer-note i {
    color: #6555c7;
    font-size: 12px;
}

.sa-form-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 10px;
}

.sa-cancel-button,
.sa-submit-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    min-height: 42px;
    padding: 0 18px;
    border-radius: 8px;
    font-family: inherit;
    font-size: 10.5px;
    font-weight: 800;
    text-decoration: none;
    cursor: pointer;
    transition: background .2s ease, border-color .2s ease, transform .2s ease, box-shadow .2s ease;
}

.sa-cancel-button {
    border: 1px solid #e2e6ed;
    background: #fff;
    color: #667188;
}

.sa-cancel-button:hover {
    border-color: #d5d9e3;
    background: #f8f9fb;
    color: #3d4860;
}

.sa-submit-button {
    border: 1px solid var(--sa-primary);
    background: var(--sa-primary);
    color: #fff;
    box-shadow: 0 4px 12px rgba(101, 85, 199, .17);
}

.sa-submit-button:hover {
    border-color: var(--sa-primary-dark);
    background: var(--sa-primary-dark);
    box-shadow: 0 6px 16px rgba(101, 85, 199, .22);
    transform: translateY(-1px);
}

/* CUSTOM RESPONSIVE CONTROLS */

.sa-custom-control,
.sa-custom-date {
    position: relative;
    width: 100%;
    min-width: 0;
}

.sa-custom-original {
    position: absolute !important;
    width: 1px !important;
    height: 1px !important;
    padding: 0 !important;
    margin: -1px !important;
    overflow: hidden !important;
    clip: rect(0, 0, 0, 0) !important;
    white-space: nowrap !important;
    border: 0 !important;
}

.sa-custom-trigger {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    width: 100%;
    min-height: 45px;
    padding: 10px 13px;
    border: 1px solid #e1e5ed;
    border-radius: 8px;
    background: #fff;
    color: #303b51;
    font-family: inherit;
    font-size: 11.5px;
    text-align: left;
    cursor: pointer;
}

.sa-custom-trigger:hover {
    border-color: #cfd3df;
}

.sa-custom-trigger:focus {
    border-color: #8274d2;
    outline: none;
    box-shadow: 0 0 0 3px rgba(101, 85, 199, .09);
}

.sa-trigger-placeholder {
    color: #aab1bf;
}

.sa-custom-trigger i {
    color: #8993a6;
    font-size: 11px;
}

.sa-popup {
    position: fixed;
    z-index: 999999;
    display: none;
    width: min(320px, calc(100vw - 24px));
    max-height: min(360px, calc(100dvh - 24px));
    overflow-y: auto;
    padding: 7px;
    border: 1px solid #e5e1f5;
    border-radius: 11px;
    background: #fff;
    box-shadow: 0 12px 35px rgba(25, 31, 50, .18);
    font-family: 'DM Sans', sans-serif;
}

.sa-popup.is-open {
    display: block;
}

.sa-popup-option {
    display: block;
    width: 100%;
    padding: 11px 12px;
    border: 0;
    border-radius: 7px;
    background: #fff;
    color: #303b51;
    font-family: inherit;
    font-size: 13px;
    text-align: left;
    cursor: pointer;
}

.sa-popup-option:hover,
.sa-popup-option:focus {
    outline: none;
    background: #f3f0ff;
    color: #6555c7;
}

.sa-popup-option.is-selected {
    background: #eeeaff;
    color: #5142ad;
    font-weight: 800;
}

.sa-custom-date input {
    padding-right: 42px;
    cursor: pointer;
}

.sa-custom-date-icon {
    position: absolute;
    top: 50%;
    right: 14px;
    transform: translateY(-50%);
    color: #6555c7;
    pointer-events: none;
}

.sa-calendar {
    padding: 13px;
}

.sa-calendar-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 13px;
}

.sa-calendar-month {
    color: #263149;
    font-size: 13px;
    font-weight: 800;
}

.sa-calendar-nav {
    display: flex;
    gap: 6px;
}

.sa-calendar-nav button {
    width: 31px;
    height: 31px;
    border: 1px solid #e7e4f2;
    border-radius: 7px;
    background: #fff;
    color: #6555c7;
    cursor: pointer;
}

.sa-calendar-grid {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    gap: 3px;
}

.sa-calendar-day,
.sa-calendar-weekday {
    display: flex;
    align-items: center;
    justify-content: center;
    min-width: 0;
    min-height: 35px;
    border-radius: 6px;
    font-size: 11px;
}

.sa-calendar-weekday {
    color: #929aaa;
    font-weight: 800;
}

.sa-calendar-day {
    border: 0;
    background: #fff;
    color: #303b51;
    cursor: pointer;
}

.sa-calendar-day:hover:not(:disabled) {
    background: #f3f0ff;
    color: #6555c7;
}

.sa-calendar-day.is-selected {
    background: #6555c7;
    color: #fff;
    font-weight: 800;
}

.sa-calendar-day.is-today {
    outline: 1px solid #6555c7;
    outline-offset: -2px;
}

.sa-calendar-day:disabled {
    color: #c5c9d1;
    cursor: not-allowed;
    background: #fff;
}

.sa-calendar-footer {
    display: flex;
    justify-content: space-between;
    margin-top: 10px;
    padding-top: 10px;
    border-top: 1px solid #edf0f4;
}

.sa-calendar-footer button {
    padding: 7px 9px;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: #6555c7;
    font-size: 11px;
    font-weight: 800;
    cursor: pointer;
}

.sa-calendar-footer button:hover {
    background: #f3f0ff;
}

/* RESPONSIVE */

@media (max-width: 900px) {

    .staff-add-page {
        padding-right: 4px;
        padding-left: 4px;
    }

    .sa-form {
        padding: 19px;
    }

    .sa-form-section {
        padding: 18px;
    }

}

@media (max-width: 650px) {

    .staff-add-page {
        padding: 0 0 25px;
    }

    .sa-page-header {
        align-items: flex-start;
        flex-direction: column;
        gap: 14px;
        margin-bottom: 20px;
    }

    .sa-page-title {
        font-size: 23px;
    }

    .sa-header-actions {
        width: 100%;
    }

    .sa-back-button {
        width: 100%;
    }

    .sa-intro-strip {
        align-items: flex-start;
        padding: 14px;
    }

    .sa-card-header {
        align-items: flex-start;
        flex-direction: column;
        padding: 18px 16px;
    }

    .sa-form {
        padding: 15px;
    }

    .sa-form-section {
        margin-bottom: 17px;
        padding: 16px 13px;
    }

    .sa-form-grid {
        grid-template-columns: 1fr;
        gap: 16px;
    }

    .sa-form-group.full-width {
        grid-column: auto;
    }

    .sa-section-heading {
        margin-bottom: 17px;
    }

    .sa-form-footer {
        align-items: stretch;
        flex-direction: column;
    }

    .sa-form-actions {
        width: 100%;
        flex-direction: column-reverse;
    }

    .sa-cancel-button,
    .sa-submit-button {
        width: 100%;
    }

    .sa-required-label {
        white-space: normal;
    }

    .sa-alert {
        padding: 13px;
    }

    .sa-popup {
        width: min(300px, calc(100vw - 20px));
        max-height: calc(100dvh - 20px);
    }

    .sa-calendar-day,
    .sa-calendar-weekday {
        min-height: 38px;
    }

}

@media (prefers-reduced-motion: reduce) {

    .staff-add-page *,
    .staff-add-page *::before,
    .staff-add-page *::after {
        transition-duration: .01ms !important;
    }

}
</style>

<div class="staff-add-page">

    <div class="sa-page-header">

        <div class="sa-header-content">

            <div class="sa-eyebrow">
                <i class="fa-solid fa-users-gear"></i>
                STAFF MANAGEMENT
            </div>

            <h1 class="sa-page-title">Add New Staff</h1>

            <p class="sa-page-subtitle">
                Register a new employee and create their complete HotelLux staff profile
            </p>

        </div>

        <div class="sa-header-actions">

            <a href="list.php" class="sa-back-button">
                <i class="fa-solid fa-arrow-left"></i>
                Back to Staff Directory
            </a>

        </div>

    </div>

    <div class="sa-intro-strip">

        <div class="sa-intro-icon">
            <i class="fa-solid fa-user-plus"></i>
        </div>

        <div class="sa-intro-copy">
            <strong>Employee Registration</strong>

            <span>
                Add account credentials, personal details, employment information and professional records in one place.
            </span>
        </div>

    </div>

    <?php if (!empty($errors)): ?>

        <div class="sa-alert error">

            <div class="sa-alert-icon">
                <i class="fa-solid fa-circle-exclamation"></i>
            </div>

            <div class="sa-alert-content">

                <strong>Please review the following information</strong>

                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= $escape($error) ?></li>
                    <?php endforeach; ?>
                </ul>

            </div>

        </div>

    <?php endif; ?>

    <?php if ($createdStaffId !== ''): ?>

        <div class="sa-alert success">

            <div class="sa-alert-icon">
                <i class="fa-solid fa-circle-check"></i>
            </div>

            <div class="sa-alert-content">

                <strong>Staff account created successfully</strong>

                <div style="margin-top:5px;">
                    <?= $escape($createdStaffName) ?>'s Staff ID:
                </div>

                <span class="sa-created-id">
                    <?= $escape($createdStaffId) ?>
                </span>

                <div>
                    Share the Staff ID and temporary login password securely with the staff member.
                </div>

                <a href="list.php" class="sa-success-link">
                    View Staff Directory
                    <i class="fa-solid fa-arrow-right"></i>
                </a>

            </div>

        </div>

    <?php endif; ?>

    <section class="sa-main-card">

        <div class="sa-card-header">

            <div class="sa-card-heading">

                <div class="sa-card-heading-icon">
                    <i class="fa-solid fa-address-card"></i>
                </div>

                <div>
                    <h2>Employee Registration Form</h2>
                    <p>Enter the required information to create a staff account.</p>
                </div>

            </div>

            <div class="sa-required-label">
                <span>*</span> Required fields
            </div>

        </div>

        <form
            method="POST"
            class="sa-form"
            enctype="multipart/form-data"
            autocomplete="off"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= $escape($_SESSION['staff_csrf_token']) ?>"
            >

            <!-- PERSONAL INFORMATION -->

            <section class="sa-form-section">

                <div class="sa-section-heading">

                    <div class="sa-section-icon">
                        <i class="fa-solid fa-user"></i>
                    </div>

                    <div>
                        <h3>Personal Information</h3>
                        <p>Basic identity and contact information</p>
                    </div>

                </div>

                <div class="sa-form-grid">

                    <div class="sa-form-group">

                        <label for="staffName">
                            Full Name <span>*</span>
                        </label>

                        <input
                            type="text"
                            id="staffName"
                            name="name"
                            class="sa-form-control"
                            placeholder="Enter full name"
                            value="<?= $escape($fields['name']) ?>"
                            maxlength="150"
                            required
                        >

                    </div>

                    <div class="sa-form-group">

                        <label for="staffEmail">
                            Email Address <span>*</span>
                        </label>

                        <input
                            type="email"
                            id="staffEmail"
                            name="email"
                            class="sa-form-control"
                            placeholder="employee@example.com"
                            value="<?= $escape($fields['email']) ?>"
                            maxlength="150"
                            required
                        >

                    </div>

                    <div class="sa-form-group">

                        <label for="staffGender">Gender</label>

                        <select
                            id="staffGender"
                            name="gender"
                            class="sa-form-control"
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

                    <div class="sa-form-group">

                        <label for="staffDOB">Date of Birth</label>

                        <input
                            type="date"
                            id="staffDOB"
                            name="date_of_birth"
                            class="sa-form-control"
                            max="<?= date('Y-m-d') ?>"
                            value="<?= $escape($fields['date_of_birth']) ?>"
                        >

                    </div>

                    <div class="sa-form-group">

                        <label for="staffPhone">Primary Phone</label>

                        <input
                            type="tel"
                            id="staffPhone"
                            name="phone"
                            class="sa-form-control"
                            placeholder="+91 98765 43210"
                            maxlength="20"
                            value="<?= $escape($fields['phone']) ?>"
                        >

                    </div>

                    <div class="sa-form-group">

                        <label for="staffAlternatePhone">Alternate Phone</label>

                        <input
                            type="tel"
                            id="staffAlternatePhone"
                            name="alternate_phone"
                            class="sa-form-control"
                            placeholder="Alternate contact number"
                            maxlength="20"
                            value="<?= $escape($fields['alternate_phone']) ?>"
                        >

                    </div>

                    <div class="sa-form-group full-width">

                        <label for="staffAddress">Residential Address</label>

                        <textarea
                            id="staffAddress"
                            name="address"
                            class="sa-form-control"
                            placeholder="Enter complete residential address"
                        ><?= $escape($fields['address']) ?></textarea>

                    </div>

                </div>

            </section>

            <!-- EMERGENCY CONTACT -->

            <section class="sa-form-section">

                <div class="sa-section-heading">

                    <div class="sa-section-icon">
                        <i class="fa-solid fa-phone-volume"></i>
                    </div>

                    <div>
                        <h3>Emergency Contact Information</h3>
                        <p>Contact details for emergency situations</p>
                    </div>

                </div>

                <div class="sa-form-grid">

                    <div class="sa-form-group">

                        <label for="emergencyName">Contact Person Name</label>

                        <input
                            type="text"
                            id="emergencyName"
                            name="emergency_contact_name"
                            class="sa-form-control"
                            placeholder="Emergency contact person's name"
                            maxlength="150"
                            value="<?= $escape($fields['emergency_contact_name']) ?>"
                        >

                    </div>

                    <div class="sa-form-group">

                        <label for="emergencyPhone">Emergency Contact Number</label>

                        <input
                            type="tel"
                            id="emergencyPhone"
                            name="emergency_contact_phone"
                            class="sa-form-control"
                            placeholder="Emergency contact phone"
                            maxlength="20"
                            value="<?= $escape($fields['emergency_contact_phone']) ?>"
                        >

                    </div>

                </div>

            </section>

            <!-- EMPLOYMENT INFORMATION -->

            <section class="sa-form-section">

                <div class="sa-section-heading">

                    <div class="sa-section-icon">
                        <i class="fa-solid fa-briefcase"></i>
                    </div>

                    <div>
                        <h3>Employment Information</h3>
                        <p>Department, designation and employment details</p>
                    </div>

                </div>

                <div class="sa-form-grid">

                    <div class="sa-form-group">

                        <label for="staffRole">
                            System Access Role <span>*</span>
                        </label>

                        <select
                            id="staffRole"
                            name="role"
                            class="sa-form-control"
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

                        <span class="sa-form-help">
                            Determines the employee's system access permissions.
                        </span>

                    </div>

                    <div class="sa-form-group">

                        <label for="staffStatus">
                            Login Account Status <span>*</span>
                        </label>

                        <select
                            id="staffStatus"
                            name="status"
                            class="sa-form-control"
                            required
                        >

                            <option
                                value="active"
                                <?= $fields['status'] === 'active' ? 'selected' : '' ?>
                            >
                                Active
                            </option>

                            <option
                                value="inactive"
                                <?= $fields['status'] === 'inactive' ? 'selected' : '' ?>
                            >
                                Inactive
                            </option>

                        </select>

                    </div>

                    <div class="sa-form-group">

                        <label for="staffDepartment">Department</label>

                        <select
                            id="staffDepartment"
                            name="department"
                            class="sa-form-control"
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

                        <span class="sa-form-help">
                            Restaurant roles default to Food &amp; Beverage.
                        </span>

                    </div>

                    <div class="sa-form-group">

                        <label for="staffDesignation">Job Designation</label>

                        <input
                            type="text"
                            id="staffDesignation"
                            name="designation"
                            class="sa-form-control"
                            placeholder="e.g. Front Office Executive"
                            maxlength="100"
                            value="<?= $escape($fields['designation']) ?>"
                        >

                    </div>

                    <div class="sa-form-group">

                        <label for="employmentType">Employment Type</label>

                        <select
                            id="employmentType"
                            name="employment_type"
                            class="sa-form-control"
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

                    <div class="sa-form-group">

                        <label for="joiningDate">Joining Date</label>

                        <input
                            type="date"
                            id="joiningDate"
                            name="joining_date"
                            class="sa-form-control"
                            max="<?= date('Y-m-d') ?>"
                            value="<?= $escape($fields['joining_date']) ?>"
                        >

                    </div>

                    <div class="sa-form-group">

                        <label for="reportingManager">Reporting Manager</label>

                        <input
                            type="text"
                            id="reportingManager"
                            name="reporting_manager"
                            class="sa-form-control"
                            placeholder="Manager's name"
                            maxlength="150"
                            value="<?= $escape($fields['reporting_manager']) ?>"
                        >

                    </div>

                    <div class="sa-form-group">

                        <label for="workShift">Work Shift</label>

                        <select
                            id="workShift"
                            name="work_shift"
                            class="sa-form-control"
                        >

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

                    <div class="sa-form-group full-width">

                        <label for="workLocation">Work Location</label>

                        <input
                            type="text"
                            id="workLocation"
                            name="work_location"
                            class="sa-form-control"
                            placeholder="e.g. HotelLux - Ahmedabad"
                            maxlength="150"
                            value="<?= $escape($fields['work_location']) ?>"
                        >

                    </div>

                </div>

            </section>

            <!-- PROFESSIONAL INFORMATION -->

            <section class="sa-form-section">

                <div class="sa-section-heading">

                    <div class="sa-section-icon">
                        <i class="fa-solid fa-graduation-cap"></i>
                    </div>

                    <div>
                        <h3>Professional Information</h3>
                        <p>Education, work experience and professional capabilities</p>
                    </div>

                </div>

                <div class="sa-form-grid">

                    <div class="sa-form-group">

                        <label for="education">Education / Qualification</label>

                        <input
                            type="text"
                            id="education"
                            name="education"
                            class="sa-form-control"
                            placeholder="e.g. Bachelor's Degree"
                            maxlength="150"
                            value="<?= $escape($fields['education']) ?>"
                        >

                    </div>

                    <div class="sa-form-group">

                        <label for="experienceYears">Total Experience (Years)</label>

                        <input
                            type="number"
                            id="experienceYears"
                            name="experience_years"
                            class="sa-form-control"
                            min="0"
                            max="99.9"
                            step="0.1"
                            value="<?= $escape($fields['experience_years']) ?>"
                        >

                    </div>

                    <div class="sa-form-group full-width">

                        <label for="previousEmployer">Previous Employer</label>

                        <input
                            type="text"
                            id="previousEmployer"
                            name="previous_employer"
                            class="sa-form-control"
                            placeholder="Previous company or hotel name"
                            maxlength="150"
                            value="<?= $escape($fields['previous_employer']) ?>"
                        >

                    </div>

                    <div class="sa-form-group full-width">

                        <label for="staffSkills">Professional Skills</label>

                        <textarea
                            id="staffSkills"
                            name="skills"
                            class="sa-form-control"
                            placeholder="e.g. Guest handling, front desk operations, communication, billing..."
                        ><?= $escape($fields['skills']) ?></textarea>

                    </div>

                    <div class="sa-form-group">

                        <label for="certifications">Certifications</label>

                        <textarea
                            id="certifications"
                            name="certifications"
                            class="sa-form-control"
                            placeholder="List relevant certifications"
                        ><?= $escape($fields['certifications']) ?></textarea>

                    </div>

                    <div class="sa-form-group">

                        <label for="languages">Languages Known</label>

                        <textarea
                            id="languages"
                            name="languages"
                            class="sa-form-control"
                            placeholder="e.g. English, Hindi, Gujarati"
                        ><?= $escape($fields['languages']) ?></textarea>

                    </div>

                </div>

            </section>

            <!-- PROFILE AND ADDITIONAL INFORMATION -->

            <section class="sa-form-section">

                <div class="sa-section-heading">

                    <div class="sa-section-icon">
                        <i class="fa-solid fa-id-card"></i>
                    </div>

                    <div>
                        <h3>Profile & Additional Information</h3>
                        <p>Employee photograph and internal administrative notes</p>
                    </div>

                </div>

                <div class="sa-form-grid">

                    <div class="sa-form-group full-width">

                        <label for="profilePhoto">Employee Profile Photo</label>

                        <input
                            type="file"
                            id="profilePhoto"
                            name="profile_photo"
                            class="sa-form-control sa-file-control"
                            accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                        >

                        <span class="sa-form-help">
                            Accepted formats: JPG, PNG or WEBP. Maximum file size: 2 MB.
                        </span>

                    </div>

                    <div class="sa-form-group full-width">

                        <label for="staffNotes">Internal Staff Notes</label>

                        <textarea
                            id="staffNotes"
                            name="notes"
                            class="sa-form-control"
                            placeholder="Additional internal information about this employee..."
                        ><?= $escape($fields['notes']) ?></textarea>

                    </div>

                </div>

            </section>

            <!-- AUTOMATIC STAFF ID -->

            <div class="sa-id-preview">

                <div class="sa-id-icon">
                    <i class="fa-solid fa-fingerprint"></i>
                </div>

                <div class="sa-id-copy">

                    <strong>Automatic Staff ID Generation</strong>

                    <span>
                        HotelLux automatically generates a unique Staff ID based on the selected role after successful account creation.
                        Restaurant roles use RMG, RSV, CSH, WTR and CHF prefixes.
                    </span>

                </div>

            </div>

            <!-- LOGIN CREDENTIALS -->

            <section class="sa-form-section">

                <div class="sa-section-heading">

                    <div class="sa-section-icon">
                        <i class="fa-solid fa-shield-halved"></i>
                    </div>

                    <div>
                        <h3>Login Credentials</h3>
                        <p>Create secure login credentials for the employee</p>
                    </div>

                </div>

                <div class="sa-form-grid">

                    <div class="sa-form-group">

                        <label for="staffPassword">
                            Password <span>*</span>
                        </label>

                        <div class="sa-password-wrap">

                            <input
                                type="password"
                                id="staffPassword"
                                name="password"
                                class="sa-form-control"
                                placeholder="Create a password"
                                minlength="8"
                                autocomplete="new-password"
                                required
                            >

                            <button
                                type="button"
                                class="sa-password-toggle"
                                data-target="staffPassword"
                                aria-label="Show password"
                            >
                                <i class="fa-regular fa-eye"></i>
                            </button>

                        </div>

                        <span class="sa-form-help">
                            Password must contain at least 8 characters.
                        </span>

                    </div>

                    <div class="sa-form-group">

                        <label for="staffConfirmPassword">
                            Confirm Password <span>*</span>
                        </label>

                        <div class="sa-password-wrap">

                            <input
                                type="password"
                                id="staffConfirmPassword"
                                name="confirm_password"
                                class="sa-form-control"
                                placeholder="Confirm password"
                                minlength="8"
                                autocomplete="new-password"
                                required
                            >

                            <button
                                type="button"
                                class="sa-password-toggle"
                                data-target="staffConfirmPassword"
                                aria-label="Show password"
                            >
                                <i class="fa-regular fa-eye"></i>
                            </button>

                        </div>

                    </div>

                </div>

            </section>

            <!-- FORM ACTIONS -->

            <div class="sa-form-footer">

                <div class="sa-footer-note">
                    <i class="fa-solid fa-lock"></i>
                    Employee information is securely submitted to HotelLux.
                </div>

                <div class="sa-form-actions">

                    <a href="list.php" class="sa-cancel-button">
                        Cancel
                    </a>

                    <button type="submit" class="sa-submit-button">
                        <i class="fa-solid fa-user-plus"></i>
                        Create Staff Account
                    </button>

                </div>

            </div>

        </form>

    </section>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    /* =====================================================
       RESTAURANT ROLE DEPARTMENT DEFAULT
    ====================================================== */

    const staffRoleSelect = document.getElementById('staffRole');
    const departmentSelect = document.getElementById('staffDepartment');

    const restaurantRoles = [
        'restaurant_manager',
        'restaurant_supervisor',
        'cashier',
        'waiter',
        'chef'
    ];

    if (staffRoleSelect && departmentSelect) {

        staffRoleSelect.addEventListener('change', function () {

            if (
                restaurantRoles.includes(this.value) &&
                departmentSelect.value === ''
            ) {

                departmentSelect.value = 'Food & Beverage';

                departmentSelect.dispatchEvent(
                    new Event('change', { bubbles: true })
                );

            }

        });

    }

    /* =====================================================
       PASSWORD VISIBILITY
    ====================================================== */

    document.querySelectorAll('.sa-password-toggle').forEach(function (button) {

        button.addEventListener('click', function () {

            const input = document.getElementById(this.dataset.target);
            const icon = this.querySelector('i');

            if (!input || !icon) return;

            const show = input.type === 'password';

            input.type = show ? 'text' : 'password';

            icon.classList.toggle('fa-eye', !show);
            icon.classList.toggle('fa-eye-slash', show);

            this.setAttribute(
                'aria-label',
                show ? 'Hide password' : 'Show password'
            );

        });

    });

    /* =====================================================
       SHARED POPUP POSITIONING
    ====================================================== */

    let activePopup = null;
    let activeTrigger = null;

    function closePopup() {

        if (activePopup) {

            activePopup.classList.remove('is-open');

            activePopup = null;
            activeTrigger = null;

        }

    }

    function positionPopup(popup, trigger) {

        const rect = trigger.getBoundingClientRect();

        const margin = 10;
        const gap = 6;

        popup.style.visibility = 'hidden';
        popup.classList.add('is-open');

        const popupWidth = popup.offsetWidth;
        const popupHeight = popup.offsetHeight;

        let left = Math.max(
            margin,
            Math.min(
                rect.left,
                window.innerWidth - popupWidth - margin
            )
        );

        const spaceBelow = window.innerHeight - rect.bottom - margin;
        const spaceAbove = rect.top - margin;

        let top;

        if (
            spaceBelow >= Math.min(popupHeight, 220) ||
            spaceBelow >= spaceAbove
        ) {

            top = rect.bottom + gap;

        } else {

            top = rect.top - popupHeight - gap;

        }

        top = Math.max(
            margin,
            Math.min(
                top,
                window.innerHeight - popupHeight - margin
            )
        );

        popup.style.left = left + 'px';
        popup.style.top = top + 'px';
        popup.style.visibility = 'visible';

    }

    function openPopup(popup, trigger) {

        closePopup();

        activePopup = popup;
        activeTrigger = trigger;

        positionPopup(popup, trigger);

    }

    document.addEventListener('click', function (event) {

        if (
            activePopup &&
            activeTrigger &&
            !activePopup.contains(event.target) &&
            !activeTrigger.contains(event.target)
        ) {

            closePopup();

        }

    });

    window.addEventListener('resize', closePopup);
    window.addEventListener('scroll', closePopup, true);

    document.addEventListener('keydown', function (event) {

        if (event.key === 'Escape') {
            closePopup();
        }

    });

    /* =====================================================
       CUSTOM SELECT DROPDOWNS
    ====================================================== */

    document.querySelectorAll(
        '.staff-add-page select.sa-form-control'
    ).forEach(function (select) {

        const wrapper = document.createElement('div');

        wrapper.className = 'sa-custom-control';

        select.parentNode.insertBefore(wrapper, select);

        wrapper.appendChild(select);

        select.classList.add('sa-custom-original');

        const trigger = document.createElement('button');

        trigger.type = 'button';
        trigger.className = 'sa-custom-trigger';

        const label = document.createElement('span');
        const arrow = document.createElement('i');

        arrow.className = 'fa-solid fa-chevron-down';

        trigger.appendChild(label);
        trigger.appendChild(arrow);

        wrapper.appendChild(trigger);

        const popup = document.createElement('div');

        popup.className = 'sa-popup';

        popup.setAttribute('role', 'listbox');

        document.body.appendChild(popup);

        function updateLabel() {

            const option = select.options[select.selectedIndex];

            label.textContent = option
                ? option.textContent.trim()
                : '';

            label.classList.toggle(
                'sa-trigger-placeholder',
                !select.value
            );

            trigger.setAttribute(
                'aria-label',
                label.textContent
            );

        }

        function buildOptions() {

            popup.innerHTML = '';

            Array.from(select.options).forEach(function (option) {

                const item = document.createElement('button');

                item.type = 'button';

                item.className = 'sa-popup-option';

                item.textContent = option.textContent.trim();

                if (option.selected) {
                    item.classList.add('is-selected');
                }

                item.addEventListener('click', function () {

                    select.value = option.value;

                    select.dispatchEvent(
                        new Event('change', { bubbles: true })
                    );

                    updateLabel();

                    closePopup();

                });

                popup.appendChild(item);

            });

        }

        trigger.addEventListener('click', function () {

            if (activePopup === popup) {

                closePopup();

                return;

            }

            buildOptions();

            openPopup(popup, trigger);

        });

        select.addEventListener('change', updateLabel);

        updateLabel();

    });

    /* =====================================================
       CUSTOM DATE PICKER
    ====================================================== */

    function parseDate(value) {

        if (!value || !/^\d{4}-\d{2}-\d{2}$/.test(value)) {
            return null;
        }

        const parts = value.split('-').map(Number);

        const date = new Date(
            parts[0],
            parts[1] - 1,
            parts[2]
        );

        if (
            date.getFullYear() !== parts[0] ||
            date.getMonth() !== parts[1] - 1 ||
            date.getDate() !== parts[2]
        ) {
            return null;
        }

        return date;

    }

    function formatDate(date) {

        const year = date.getFullYear();

        const month = String(date.getMonth() + 1).padStart(2, '0');

        const day = String(date.getDate()).padStart(2, '0');

        return year + '-' + month + '-' + day;

    }

    function displayDate(value) {

        const date = parseDate(value);

        if (!date) return '';

        return date.toLocaleDateString('en-GB', {
            day: '2-digit',
            month: 'short',
            year: 'numeric'
        });

    }

    const monthNames = [
        'January',
        'February',
        'March',
        'April',
        'May',
        'June',
        'July',
        'August',
        'September',
        'October',
        'November',
        'December'
    ];

    document.querySelectorAll(
        '.staff-add-page input[type="date"]'
    ).forEach(function (original) {

        const wrapper = document.createElement('div');

        wrapper.className = 'sa-custom-date';

        original.parentNode.insertBefore(wrapper, original);

        wrapper.appendChild(original);

        original.classList.add('sa-custom-original');

        const visible = document.createElement('input');

        visible.type = 'text';

        visible.className = 'sa-form-control';

        visible.readOnly = true;

        visible.placeholder = 'Select date';

        visible.value = displayDate(original.value);

        visible.setAttribute('aria-label', 'Choose date');

        const icon = document.createElement('i');

        icon.className = 'fa-regular fa-calendar sa-custom-date-icon';

        wrapper.appendChild(visible);
        wrapper.appendChild(icon);

        const popup = document.createElement('div');

        popup.className = 'sa-popup sa-calendar';

        document.body.appendChild(popup);

        let currentMonth = original.value
            ? parseDate(original.value)
            : new Date();

        currentMonth = new Date(
            currentMonth.getFullYear(),
            currentMonth.getMonth(),
            1
        );

        function renderCalendar() {

            popup.innerHTML = '';

            const header = document.createElement('div');

            header.className = 'sa-calendar-header';

            const title = document.createElement('div');

            title.className = 'sa-calendar-month';

            title.textContent =
                monthNames[currentMonth.getMonth()] +
                ', ' +
                currentMonth.getFullYear();

            const nav = document.createElement('div');

            nav.className = 'sa-calendar-nav';

            const previous = document.createElement('button');

            previous.type = 'button';

            previous.innerHTML = '<i class="fa-solid fa-chevron-left"></i>';

            previous.setAttribute('aria-label', 'Previous month');

            const next = document.createElement('button');

            next.type = 'button';

            next.innerHTML = '<i class="fa-solid fa-chevron-right"></i>';

            next.setAttribute('aria-label', 'Next month');

            previous.addEventListener('click', function () {

                currentMonth.setMonth(
                    currentMonth.getMonth() - 1
                );

                renderCalendar();

                positionPopup(popup, visible);

            });

            next.addEventListener('click', function () {

                currentMonth.setMonth(
                    currentMonth.getMonth() + 1
                );

                renderCalendar();

                positionPopup(popup, visible);

            });

            nav.appendChild(previous);
            nav.appendChild(next);

            header.appendChild(title);
            header.appendChild(nav);

            popup.appendChild(header);

            const grid = document.createElement('div');

            grid.className = 'sa-calendar-grid';

            ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'].forEach(function (day) {

                const cell = document.createElement('div');

                cell.className = 'sa-calendar-weekday';

                cell.textContent = day;

                grid.appendChild(cell);

            });

            const year = currentMonth.getFullYear();

            const month = currentMonth.getMonth();

            const firstDay = new Date(year, month, 1).getDay();

            const daysInMonth = new Date(
                year,
                month + 1,
                0
            ).getDate();

            const selectedValue = original.value;

            const todayValue = formatDate(new Date());

            const minValue = original.min || '';

            const maxValue = original.max || '';

            for (let i = 0; i < firstDay; i++) {

                const empty = document.createElement('div');

                grid.appendChild(empty);

            }

            for (let day = 1; day <= daysInMonth; day++) {

                const date = new Date(year, month, day);

                const value = formatDate(date);

                const button = document.createElement('button');

                button.type = 'button';

                button.className = 'sa-calendar-day';

                button.textContent = day;

                if (value === selectedValue) {
                    button.classList.add('is-selected');
                }

                if (value === todayValue) {
                    button.classList.add('is-today');
                }

                if (
                    (minValue && value < minValue) ||
                    (maxValue && value > maxValue)
                ) {
                    button.disabled = true;
                }

                button.addEventListener('click', function () {

                    original.value = value;

                    original.dispatchEvent(
                        new Event('input', { bubbles: true })
                    );

                    original.dispatchEvent(
                        new Event('change', { bubbles: true })
                    );

                    visible.value = displayDate(value);

                    closePopup();

                });

                grid.appendChild(button);

            }

            popup.appendChild(grid);

            const footer = document.createElement('div');

            footer.className = 'sa-calendar-footer';

            const clearButton = document.createElement('button');

            clearButton.type = 'button';

            clearButton.textContent = 'Clear';

            clearButton.addEventListener('click', function () {

                original.value = '';

                visible.value = '';

                original.dispatchEvent(
                    new Event('change', { bubbles: true })
                );

                closePopup();

            });

            const todayButton = document.createElement('button');

            todayButton.type = 'button';

            todayButton.textContent = 'Today';

            todayButton.addEventListener('click', function () {

                const today = new Date();

                const value = formatDate(today);

                if (
                    (minValue && value < minValue) ||
                    (maxValue && value > maxValue)
                ) {
                    return;
                }

                original.value = value;

                visible.value = displayDate(value);

                original.dispatchEvent(
                    new Event('change', { bubbles: true })
                );

                closePopup();

            });

            footer.appendChild(clearButton);

            footer.appendChild(todayButton);

            popup.appendChild(footer);

        }

        visible.addEventListener('click', function () {

            if (activePopup === popup) {

                closePopup();

                return;

            }

            currentMonth = original.value
                ? parseDate(original.value)
                : new Date();

            currentMonth = new Date(
                currentMonth.getFullYear(),
                currentMonth.getMonth(),
                1
            );

            renderCalendar();

            openPopup(popup, visible);

        });

    });

});
</script>

<?php
require_once __DIR__ . "/../../includes/footer.php";
?>