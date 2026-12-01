<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/../../includes/auth_check.php";

if (($_SESSION['admin_role'] ?? '') !== 'admin') {
    header("Location: /hotel-booking/admin/dashboard.php");
    exit();
}

require_once __DIR__ . "/../../includes/db.php";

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

$escape = static function ($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
};

if (empty($_SESSION['staff_csrf_token'])) {
    $_SESSION['staff_csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$createdStaffId = '';
$createdStaffName = '';

$name = '';
$email = '';
$role = 'receptionist';
$status = 'active';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $name = trim($_POST['name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $role = $_POST['role'] ?? 'receptionist';
    $status = $_POST['status'] ?? 'active';
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $csrfToken = $_POST['csrf_token'] ?? '';

    // CSRF validation
    if (
        empty($_SESSION['staff_csrf_token']) ||
        !hash_equals($_SESSION['staff_csrf_token'], $csrfToken)
    ) {
        $errors[] = "Your session has expired. Please refresh the page and try again.";
    }

    if ($name === '' || mb_strlen($name) < 2) {
        $errors[] = "Please enter a valid staff name.";
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid email address.";
    }

    if (!array_key_exists($role, $roles)) {
        $errors[] = "Please select a valid staff role.";
    }

    if (!in_array($status, ['active', 'inactive'], true)) {
        $errors[] = "Please select a valid account status.";
    }

    if (strlen($password) < 8) {
        $errors[] = "Password must contain at least 8 characters.";
    }

    if ($password !== $confirmPassword) {
        $errors[] = "Password and confirm password do not match.";
    }

    // Check duplicate email
    if (empty($errors)) {

        $checkStmt = $conn->prepare(
            "SELECT id FROM admins WHERE email = ? LIMIT 1"
        );

        if (!$checkStmt) {
            $errors[] = "Unable to validate the email address.";
        } else {
            $checkStmt->bind_param("s", $email);
            $checkStmt->execute();

            $existingUser = $checkStmt->get_result()->fetch_assoc();

            $checkStmt->close();

            if ($existingUser) {
                $errors[] = "An account with this email address already exists.";
            }
        }
    }

    // Create staff account
    if (empty($errors)) {

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $prefix = $prefixes[$role];

        try {

            $conn->begin_transaction();

            // Insert first to obtain a unique auto-increment ID.
            // Staff ID will be generated from that database ID.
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
                $name,
                $email,
                $passwordHash,
                $role,
                $status
            );

            if (!$insertStmt->execute()) {
                throw new Exception("Unable to create the staff account.");
            }

            $newId = (int)$conn->insert_id;
            $insertStmt->close();

            // Example: MGR002, REC003, ACC004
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
                throw new Exception("Unable to assign the Staff ID.");
            }

            $updateStmt->bind_param(
                "si",
                $generatedStaffId,
                $newId
            );

            if (!$updateStmt->execute() || $updateStmt->affected_rows !== 1) {
                throw new Exception("Unable to save the generated Staff ID.");
            }

            $updateStmt->close();

            $conn->commit();

            $createdStaffId = $generatedStaffId;
            $createdStaffName = $name;

            // Rotate token after successful creation
            $_SESSION['staff_csrf_token'] = bin2hex(random_bytes(32));

            // Clear form values
            $name = '';
            $email = '';
            $role = 'receptionist';
            $status = 'active';

        } catch (Throwable $e) {

            $conn->rollback();

            error_log("HotelLux staff creation error: " . $e->getMessage());

            $errors[] = "Staff account could not be created. Please try again.";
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
    max-width: 1100px;
    margin: 0 auto;
    padding: 8px 4px 30px;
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

.staff-form-section-title {
    margin: 0 0 18px;
    color: #273249;
    font-size: 12px;
    font-weight: 750;
}

.staff-form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 19px;
    margin-bottom: 27px;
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
    height: 43px;
    padding: 0 13px;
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

.staff-form-help {
    display: block;
    margin-top: 7px;
    color: #929aaa;
    font-size: 10px;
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
    line-height: 1.6;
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
    margin: 0;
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
            <p>Create a staff account and assign system access.</p>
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
            <strong>Staff account created successfully.</strong>
            <br>
            <?= $escape($createdStaffName) ?>'s Staff ID is:
            <br>
            <span class="staff-created-id"><?= $escape($createdStaffId) ?></span>
            <br>
            Please share this Staff ID and the temporary login password securely with the staff member.
            <br>
            <a href="list.php" class="staff-success-link">Go to Staff Directory</a>
        </div>
    <?php endif; ?>

    <section class="staff-add-card">

        <div class="staff-add-card-header">
            <h2>Staff Account Information</h2>
            <p>Enter the employee details and choose their role.</p>
        </div>

        <form method="POST" class="staff-add-form" autocomplete="off">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= $escape($_SESSION['staff_csrf_token']) ?>"
            >

            <h3 class="staff-form-section-title">Personal Information</h3>

            <div class="staff-form-grid">

                <div class="staff-form-group">
                    <label for="staffName">Full Name <span>*</span></label>
                    <input
                        type="text"
                        id="staffName"
                        name="name"
                        class="staff-form-control"
                        placeholder="Enter full name"
                        value="<?= $escape($name) ?>"
                        maxlength="150"
                        required
                    >
                </div>

                <div class="staff-form-group">
                    <label for="staffEmail">Email Address <span>*</span></label>
                    <input
                        type="email"
                        id="staffEmail"
                        name="email"
                        class="staff-form-control"
                        placeholder="employee@example.com"
                        value="<?= $escape($email) ?>"
                        maxlength="150"
                        required
                    >
                </div>

            </div>

            <h3 class="staff-form-section-title">Role & Account Settings</h3>

            <div class="staff-form-grid">

                <div class="staff-form-group">
                    <label for="staffRole">Staff Role <span>*</span></label>
                    <select
                        id="staffRole"
                        name="role"
                        class="staff-form-control"
                        required
                    >
                        <?php foreach ($roles as $key => $label): ?>
                            <option
                                value="<?= $escape($key) ?>"
                                <?= $role === $key ? 'selected' : '' ?>
                            >
                                <?= $escape($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="staff-form-group">
                    <label for="staffStatus">Account Status <span>*</span></label>
                    <select
                        id="staffStatus"
                        name="status"
                        class="staff-form-control"
                        required
                    >
                        <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>
                            Active
                        </option>
                        <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>
                            Inactive
                        </option>
                    </select>
                </div>

            </div>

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

            <h3 class="staff-form-section-title">Login Credentials</h3>

            <div class="staff-form-grid">

                <div class="staff-form-group">
                    <label for="staffPassword">Password <span>*</span></label>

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
                    <label for="staffConfirmPassword">Confirm Password <span>*</span></label>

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

        if (!input || !icon) return;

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