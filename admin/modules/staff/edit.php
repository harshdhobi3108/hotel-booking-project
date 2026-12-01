<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/../../includes/auth_check.php";

// Staff management is admin-only.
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

$escape = static function ($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
};

// Validate staff record ID.
$staffDbId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$staffDbId || $staffDbId < 1) {
    header("Location: list.php");
    exit();
}

// Fetch staff member.
$fetchStmt = $conn->prepare("
    SELECT id, staff_id, name, email, role, status, created_at
    FROM admins
    WHERE id = ?
    LIMIT 1
");

if (!$fetchStmt) {
    error_log("Staff edit fetch error: " . $conn->error);
    die("Unable to load staff account.");
}

$fetchStmt->bind_param("i", $staffDbId);
$fetchStmt->execute();

$staff = $fetchStmt->get_result()->fetch_assoc();
$fetchStmt->close();

if (!$staff) {
    header("Location: list.php?error=not_found");
    exit();
}

$isEditingOwnAccount =
    (int)($_SESSION['admin_id'] ?? 0) === (int)$staff['id'];

if (empty($_SESSION['staff_edit_csrf'])) {
    $_SESSION['staff_edit_csrf'] = bin2hex(random_bytes(32));
}

$errors = [];
$successMessage = '';

$name = $staff['name'];
$email = $staff['email'];
$role = $staff['role'];
$status = $staff['status'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $name = trim($_POST['name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));

    // Prevent users from changing their own role/status.
    if ($isEditingOwnAccount) {
        $role = $staff['role'];
        $status = $staff['status'];
    } else {
        $role = $_POST['role'] ?? '';
        $status = $_POST['status'] ?? '';
    }

    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $csrfToken = $_POST['csrf_token'] ?? '';

    // CSRF check
    if (
        empty($_SESSION['staff_edit_csrf']) ||
        !hash_equals($_SESSION['staff_edit_csrf'], $csrfToken)
    ) {
        $errors[] = "Your session has expired. Refresh the page and try again.";
    }

    // Name validation
    if ($name === '' || mb_strlen($name) < 2 || mb_strlen($name) > 150) {
        $errors[] = "Name must contain between 2 and 150 characters.";
    }

    // Email validation
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
        $errors[] = "Please enter a valid email address.";
    }

    // Role validation
    if (!array_key_exists($role, $roles)) {
        $errors[] = "Please select a valid role.";
    }

    // Status validation
    if (!in_array($status, ['active', 'inactive'], true)) {
        $errors[] = "Please select a valid account status.";
    }

    // Optional password reset
    if ($password !== '') {

        if (strlen($password) < 8) {
            $errors[] = "New password must contain at least 8 characters.";
        }

        if ($password !== $confirmPassword) {
            $errors[] = "Password and confirm password do not match.";
        }
    }

    // Check duplicate email belonging to another account.
    if (empty($errors)) {

        $duplicateStmt = $conn->prepare("
            SELECT id
            FROM admins
            WHERE email = ? AND id != ?
            LIMIT 1
        ");

        if (!$duplicateStmt) {
            $errors[] = "Unable to validate the email address.";
        } else {

            $duplicateStmt->bind_param("si", $email, $staffDbId);
            $duplicateStmt->execute();

            $duplicate = $duplicateStmt->get_result()->fetch_assoc();
            $duplicateStmt->close();

            if ($duplicate) {
                $errors[] = "This email address is already used by another account.";
            }
        }
    }

    // Update account
    if (empty($errors)) {

        if ($password !== '') {

            $passwordHash = password_hash($password, PASSWORD_DEFAULT);

            $updateStmt = $conn->prepare("
                UPDATE admins
                SET name = ?,
                    email = ?,
                    role = ?,
                    status = ?,
                    password = ?
                WHERE id = ?
            ");

            if ($updateStmt) {
                $updateStmt->bind_param(
                    "sssssi",
                    $name,
                    $email,
                    $role,
                    $status,
                    $passwordHash,
                    $staffDbId
                );
            }

        } else {

            $updateStmt = $conn->prepare("
                UPDATE admins
                SET name = ?,
                    email = ?,
                    role = ?,
                    status = ?
                WHERE id = ?
            ");

            if ($updateStmt) {
                $updateStmt->bind_param(
                    "ssssi",
                    $name,
                    $email,
                    $role,
                    $status,
                    $staffDbId
                );
            }
        }

        if (!$updateStmt) {

            error_log("Staff edit prepare error: " . $conn->error);
            $errors[] = "Unable to prepare the staff update.";

        } else {

            if ($updateStmt->execute()) {

                $updateStmt->close();

                // Reload updated record.
                $reloadStmt = $conn->prepare("
                    SELECT id, staff_id, name, email, role, status, created_at
                    FROM admins
                    WHERE id = ?
                    LIMIT 1
                ");

                if ($reloadStmt) {
                    $reloadStmt->bind_param("i", $staffDbId);
                    $reloadStmt->execute();

                    $staff = $reloadStmt->get_result()->fetch_assoc();
                    $reloadStmt->close();
                }

                $name = $staff['name'];
                $email = $staff['email'];
                $role = $staff['role'];
                $status = $staff['status'];

                // Refresh current session details if editing own account.
                if ($isEditingOwnAccount) {
                    $_SESSION['admin_name'] = $staff['name'];
                    $_SESSION['admin_email'] = $staff['email'];
                    $_SESSION['admin_role'] = $staff['role'];
                    $_SESSION['admin_staff_id'] = $staff['staff_id'];
                    $_SESSION['admin_role_label'] =
                        $roles[$staff['role']] ?? ucfirst($staff['role']);
                }

                $_SESSION['staff_edit_csrf'] = bin2hex(random_bytes(32));

                $successMessage = "Staff account updated successfully.";

            } else {

                error_log("Staff edit execute error: " . $updateStmt->error);
                $errors[] = "Unable to update the staff account.";
                $updateStmt->close();
            }
        }
    }
}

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
    max-width: 1100px;
    margin: 0 auto;
    padding: 8px 4px 30px;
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

.staff-edit-back:hover {
    color: #5142ad;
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

.staff-edit-section-title {
    margin: 0 0 18px;
    color: #273249;
    font-size: 12px;
    font-weight: 750;
}

.staff-edit-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 19px;
    margin-bottom: 27px;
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

.staff-edit-help {
    display: block;
    margin-top: 7px;
    color: #929aaa;
    font-size: 10px;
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

.staff-edit-password-toggle:hover {
    color: #6555c7;
}

.staff-edit-alert {
    margin: 0 0 20px;
    padding: 13px 15px;
    border-radius: 8px;
    font-size: 11px;
    line-height: 1.6;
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
    margin: 0;
    padding-left: 18px;
}

.staff-edit-self-note {
    padding: 12px 14px;
    margin-bottom: 22px;
    border: 1px solid #f2e5c6;
    border-radius: 8px;
    background: #fffaf0;
    color: #8a6b32;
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
            <h1>Edit Staff</h1>
            <p>Update employee information and account permissions.</p>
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
            <h2>Account Information</h2>
            <p>Review and update this staff member's details.</p>
        </div>

        <form method="POST" class="staff-edit-form" autocomplete="off">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= $escape($_SESSION['staff_edit_csrf']) ?>"
            >

            <h3 class="staff-edit-section-title">Staff Identification</h3>

            <div class="staff-edit-id-box">
                <div class="staff-edit-id-icon">
                    <i class="fa-solid fa-id-card"></i>
                </div>
                <div>
                    <strong><?= $escape($staff['staff_id'] ?: 'Not assigned') ?></strong>
                    <span>Permanent Staff ID · Created <?= $escape($joinedDate) ?></span>
                </div>
            </div>

            <h3 class="staff-edit-section-title">Personal Information</h3>

            <div class="staff-edit-grid">

                <div class="staff-edit-group">
                    <label for="editStaffName">Full Name <span>*</span></label>
                    <input
                        type="text"
                        id="editStaffName"
                        name="name"
                        class="staff-edit-control"
                        value="<?= $escape($name) ?>"
                        maxlength="150"
                        required
                    >
                </div>

                <div class="staff-edit-group">
                    <label for="editStaffEmail">Email Address <span>*</span></label>
                    <input
                        type="email"
                        id="editStaffEmail"
                        name="email"
                        class="staff-edit-control"
                        value="<?= $escape($email) ?>"
                        maxlength="150"
                        required
                    >
                </div>

            </div>

            <h3 class="staff-edit-section-title">Role & Account Settings</h3>

            <?php if ($isEditingOwnAccount): ?>
                <div class="staff-edit-self-note">
                    <i class="fa-solid fa-shield-halved"></i>
                    You are editing your own account. Your role and account status cannot be changed here.
                </div>
            <?php endif; ?>

            <div class="staff-edit-grid">

                <div class="staff-edit-group">
                    <label for="editStaffRole">Staff Role <span>*</span></label>

                    <select
                        id="editStaffRole"
                        name="role"
                        class="staff-edit-control"
                        <?= $isEditingOwnAccount ? 'disabled' : '' ?>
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

                <div class="staff-edit-group">
                    <label for="editStaffStatus">Account Status <span>*</span></label>

                    <select
                        id="editStaffStatus"
                        name="status"
                        class="staff-edit-control"
                        <?= $isEditingOwnAccount ? 'disabled' : '' ?>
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

            <h3 class="staff-edit-section-title">Reset Password</h3>

            <div class="staff-edit-grid">

                <div class="staff-edit-group">
                    <label for="editStaffPassword">New Password</label>

                    <div class="staff-edit-password-wrap">
                        <input
                            type="password"
                            id="editStaffPassword"
                            name="password"
                            class="staff-edit-control"
                            placeholder="Leave blank to keep current password"
                            minlength="8"
                            autocomplete="new-password"
                        >

                        <button
                            type="button"
                            class="staff-edit-password-toggle"
                            data-target="editStaffPassword"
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
                    <label for="editStaffConfirmPassword">Confirm New Password</label>

                    <div class="staff-edit-password-wrap">
                        <input
                            type="password"
                            id="editStaffConfirmPassword"
                            name="confirm_password"
                            class="staff-edit-control"
                            placeholder="Confirm new password"
                            minlength="8"
                            autocomplete="new-password"
                        >

                        <button
                            type="button"
                            class="staff-edit-password-toggle"
                            data-target="editStaffConfirmPassword"
                            aria-label="Show password"
                        >
                            <i class="fa-regular fa-eye"></i>
                        </button>
                    </div>
                </div>

            </div>

            <div class="staff-edit-actions">

                <a href="list.php" class="staff-edit-cancel">
                    Cancel
                </a>

                <button type="submit" class="staff-edit-submit">
                    <i class="fa-solid fa-floppy-disk"></i>
                    Save Changes
                </button>

            </div>

        </form>
    </section>

</div>

<script>
document.querySelectorAll('.staff-edit-password-toggle').forEach(function(button) {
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