<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/includes/db.php";

$error = "";

/*
|--------------------------------------------------------------------------
| Allowed Staff Roles
|--------------------------------------------------------------------------
*/

$allowedRoles = [
    // Hotel roles
    'admin',
    'manager',
    'receptionist',
    'housekeeping',
    'accountant',

    // Restaurant roles
    'restaurant_manager',
    'restaurant_supervisor',
    'cashier',
    'waiter',
    'chef'
];

$roleLabels = [
    // Hotel roles
    'admin'                  => 'Administrator',
    'manager'                => 'Hotel Manager',
    'receptionist'           => 'Receptionist',
    'housekeeping'           => 'Housekeeping Staff',
    'accountant'             => 'Accountant',

    // Restaurant roles
    'restaurant_manager'     => 'Restaurant Manager',
    'restaurant_supervisor'  => 'Restaurant Supervisor',
    'cashier'                => 'Cashier',
    'waiter'                 => 'Waiter',
    'chef'                   => 'Chef'
];

/*
|--------------------------------------------------------------------------
| Existing Session Check
|--------------------------------------------------------------------------
*/

if (!empty($_SESSION['admin_email']) && !empty($_SESSION['admin_id'])) {
    header("Location: /hotel-booking/admin/dashboard.php");
    exit();
}

/*
|--------------------------------------------------------------------------
| CSRF Token
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['admin_login_csrf'])) {
    $_SESSION['admin_login_csrf'] = bin2hex(random_bytes(32));
}

/*
|--------------------------------------------------------------------------
| Login Processing
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $identifier = trim($_POST['identifier'] ?? '');
    $password   = $_POST['password'] ?? '';
    $csrfToken  = $_POST['csrf_token'] ?? '';

    /*
    |--------------------------------------------------------------------------
    | CSRF Validation
    |--------------------------------------------------------------------------
    */

    if (
        empty($csrfToken) ||
        empty($_SESSION['admin_login_csrf']) ||
        !hash_equals($_SESSION['admin_login_csrf'], $csrfToken)
    ) {

        $error = "Your session has expired. Please refresh the page and try again.";

    } elseif ($identifier === '' || $password === '') {

        $error = "Please enter your Staff ID or email address and password.";

    } else {

        /*
        |--------------------------------------------------------------------------
        | Fetch Staff Account
        |--------------------------------------------------------------------------
        */

        $stmt = $conn->prepare("
            SELECT
                id,
                staff_id,
                name,
                email,
                password,
                role,
                status
            FROM admins
            WHERE email = ? OR staff_id = ?
            LIMIT 1
        ");

        if ($stmt) {

            $stmt->bind_param("ss", $identifier, $identifier);
            $stmt->execute();

            $result = $stmt->get_result();
            $staff = $result ? $result->fetch_assoc() : null;

            $stmt->close();

            /*
            |--------------------------------------------------------------------------
            | Validate Credentials and Account Status
            |--------------------------------------------------------------------------
            */

            if (
                $staff &&
                password_verify($password, $staff['password']) &&
                $staff['status'] === 'active'
            ) {

                $role = $staff['role'];

                /*
                |--------------------------------------------------------------------------
                | Validate Staff Role
                |--------------------------------------------------------------------------
                */

                if (!in_array($role, $allowedRoles, true)) {

                    $error = "Your account has an invalid role. Please contact the administrator.";

                } else {

                    /*
                    |--------------------------------------------------------------------------
                    | Secure Session Regeneration
                    |--------------------------------------------------------------------------
                    */

                    session_regenerate_id(true);

                    /*
                    |--------------------------------------------------------------------------
                    | Store Staff Session
                    |--------------------------------------------------------------------------
                    */

                    $_SESSION['admin_id'] = (int) $staff['id'];

                    $_SESSION['admin_staff_id'] = $staff['staff_id'] ?? '';

                    $_SESSION['admin_name'] = $staff['name'];

                    $_SESSION['admin_email'] = $staff['email'];

                    $_SESSION['admin_role'] = $role;

                    $_SESSION['admin_role_label'] = $roleLabels[$role];

                    /*
                    |--------------------------------------------------------------------------
                    | Remove Login CSRF Token
                    |--------------------------------------------------------------------------
                    */

                    unset($_SESSION['admin_login_csrf']);

                    /*
                    |--------------------------------------------------------------------------
                    | Redirect to Existing Dashboard
                    |--------------------------------------------------------------------------
                    */

                    header("Location: /hotel-booking/admin/dashboard.php");
                    exit();
                }

            } else {

                /*
                |--------------------------------------------------------------------------
                | Generic Authentication Error
                |--------------------------------------------------------------------------
                */

                $error = "Invalid credentials or your account is inactive.";
            }

        } else {

            $error = "Unable to process your login request. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Staff Login | HotelLux</title>

<meta name="description" content="Secure HotelLux staff administration portal.">

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

<style>

/* =========================================================
   RESET
========================================================= */

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

:root {
    --navy: #111827;
    --navy-light: #1c2740;

    --purple: #6554a5;
    --purple-dark: #4d3d89;
    --purple-light: #bcb1f7;

    --text: #20243a;
    --muted: #858ba0;

    --border: #e8e7ef;
    --background: #f5f4f8;

    --success: #26946e;
    --danger: #b3434e;
}

html {
    min-height: 100%;
}

body {
    min-height: 100vh;

    display: flex;
    align-items: center;
    justify-content: center;

    padding: 30px;

    background:
        radial-gradient(
            circle at 10% 10%,
            rgba(101, 84, 165, .08),
            transparent 32%
        ),
        var(--background);

    color: var(--text);

    font-family: 'DM Sans', sans-serif;
}

/* =========================================================
   LOGIN CONTAINER
========================================================= */

.login-shell {
    width: 100%;
    max-width: 1040px;
    min-height: 620px;

    display: grid;
    grid-template-columns: 1fr 1fr;

    overflow: hidden;

    background: #fff;

    border: 1px solid var(--border);
    border-radius: 20px;

    box-shadow:
        0 30px 80px rgba(24, 25, 49, .10),
        0 5px 20px rgba(24, 25, 49, .03);
}

/* =========================================================
   BRAND PANEL
========================================================= */

.brand-panel {
    position: relative;

    display: flex;
    flex-direction: column;
    justify-content: space-between;

    padding: 48px;

    overflow: hidden;

    color: #fff;

    background:
        linear-gradient(
            145deg,
            rgba(13, 20, 37, .96),
            rgba(35, 31, 72, .94)
        ),
        url('/hotel-booking/assets/images/hotel.jpg')
        center / cover no-repeat;
}

.brand-panel::before {
    content: "";

    position: absolute;

    width: 380px;
    height: 380px;

    right: -170px;
    bottom: -170px;

    border: 1px solid rgba(255, 255, 255, .12);

    border-radius: 50%;

    box-shadow:
        0 0 0 40px rgba(255, 255, 255, .025),
        0 0 0 80px rgba(255, 255, 255, .018);
}

.brand-panel::after {
    content: "";

    position: absolute;

    width: 220px;
    height: 220px;

    top: 170px;
    right: -110px;

    border-radius: 50%;

    background: rgba(125, 105, 215, .09);

    filter: blur(45px);
}

.brand-logo,
.brand-content,
.brand-footer {
    position: relative;
    z-index: 2;
}

/* Logo */

.brand-logo {
    display: flex;
    align-items: center;
    gap: 13px;

    text-decoration: none;
    color: #fff;
}

.logo-icon {
    width: 46px;
    height: 46px;

    display: flex;
    align-items: center;
    justify-content: center;

    border: 1px solid rgba(255, 255, 255, .15);

    border-radius: 12px;

    background: #6856aa;

    font-size: 18px;

    box-shadow: 0 8px 24px rgba(104, 86, 170, .24);
}

.logo-name {
    font-size: 23px;
    font-weight: 800;

    letter-spacing: -.8px;
}

.logo-subtitle {
    margin-top: 4px;

    color: #b8b3d1;

    font-size: 9px;
    font-weight: 700;

    letter-spacing: 2px;
}

/* Brand message */

.brand-content {
    max-width: 400px;

    margin: 65px 0;
}

.brand-kicker {
    display: flex;
    align-items: center;
    gap: 9px;

    margin-bottom: 20px;

    color: #c1b7ff;

    font-size: 10px;
    font-weight: 800;

    letter-spacing: 2px;
    text-transform: uppercase;
}

.brand-kicker::before {
    content: "";

    width: 23px;
    height: 1px;

    background: #a89af3;
}

.brand-content h1 {
    max-width: 390px;

    font-family: 'Playfair Display', serif;

    font-size: clamp(35px, 4vw, 49px);
    line-height: 1.2;

    font-weight: 600;

    letter-spacing: -.5px;
}

.brand-content p {
    max-width: 350px;

    margin-top: 22px;

    color: #c2c8d6;

    font-size: 13px;
    line-height: 1.9;
}

/* Brand footer */

.brand-footer {
    display: flex;
    align-items: center;
    gap: 9px;

    color: #a7afc1;

    font-size: 11px;
}

.brand-footer i {
    color: #a99bf1;
}

/* =========================================================
   FORM PANEL
========================================================= */

.form-panel {
    display: flex;
    align-items: center;
    justify-content: center;

    padding: 55px 52px;
}

.form-inner {
    width: 100%;
    max-width: 375px;
}

/* Heading */

.form-kicker {
    margin-bottom: 11px;

    color: var(--purple);

    font-size: 10px;
    font-weight: 800;

    letter-spacing: 1.8px;
    text-transform: uppercase;
}

.form-inner h2 {
    color: var(--text);

    font-size: 30px;
    font-weight: 800;

    letter-spacing: -1px;
}

.form-description {
    margin-top: 11px;
    margin-bottom: 31px;

    color: var(--muted);

    font-size: 12px;
    line-height: 1.8;
}

/* =========================================================
   ERROR MESSAGE
========================================================= */

.error-message {
    display: flex;
    align-items: flex-start;
    gap: 11px;

    margin-bottom: 22px;
    padding: 13px 15px;

    border: 1px solid #f1d5d9;
    border-radius: 9px;

    background: #fff5f5;

    color: var(--danger);

    font-size: 11px;
    line-height: 1.65;
}

.error-message i {
    margin-top: 2px;
}

/* =========================================================
   INPUTS
========================================================= */

.field {
    margin-bottom: 21px;
}

.field label {
    display: block;

    margin-bottom: 9px;

    color: #454b60;

    font-size: 11px;
    font-weight: 700;
}

.input-wrap {
    position: relative;
}

.input-icon {
    position: absolute;

    top: 50%;
    left: 15px;

    transform: translateY(-50%);

    color: #989db0;

    font-size: 13px;

    pointer-events: none;
}

.input-wrap input {
    width: 100%;
    height: 49px;

    padding: 0 44px;

    border: 1px solid var(--border);
    border-radius: 9px;

    outline: none;

    background: #fff;

    color: #272c40;

    font-family: inherit;
    font-size: 12px;

    transition:
        border-color .2s ease,
        box-shadow .2s ease,
        background .2s ease;
}

.input-wrap input:hover {
    border-color: #d6d3e4;
}

.input-wrap input:focus {
    border-color: #7565b7;

    box-shadow: 0 0 0 4px rgba(101, 84, 165, .09);
}

.input-wrap input::placeholder {
    color: #b1b4c1;
}

/* Password visibility */

.toggle-password {
    position: absolute;

    top: 50%;
    right: 13px;

    transform: translateY(-50%);

    display: flex;
    align-items: center;
    justify-content: center;

    width: 30px;
    height: 30px;

    border: 0;
    border-radius: 6px;

    background: transparent;

    color: #969bad;

    cursor: pointer;

    transition: color .2s, background .2s;
}

.toggle-password:hover {
    background: #f3f1fa;
    color: var(--purple);
}

/* =========================================================
   LOGIN BUTTON
========================================================= */

.login-button {
    width: 100%;
    min-height: 50px;

    display: flex;
    align-items: center;
    justify-content: center;
    gap: 11px;

    margin-top: 8px;

    border: 1px solid var(--purple);
    border-radius: 9px;

    background: var(--purple);

    color: #fff;

    font-family: inherit;
    font-size: 12px;
    font-weight: 800;

    cursor: pointer;

    transition:
        background .2s ease,
        transform .2s ease,
        box-shadow .2s ease;
}

.login-button:hover {
    background: var(--purple-dark);

    transform: translateY(-1px);

    box-shadow: 0 8px 20px rgba(77, 61, 137, .20);
}

.login-button:active {
    transform: translateY(0);
}

.login-button i {
    font-size: 12px;

    transition: transform .2s ease;
}

.login-button:hover i {
    transform: translateX(3px);
}

/* =========================================================
   SECURITY FOOTER
========================================================= */

.security-note {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;

    margin-top: 25px;

    color: #9299aa;

    font-size: 10px;
}

.security-note i {
    color: var(--success);
}

/* =========================================================
   BOTTOM COPYRIGHT
========================================================= */

.form-footer {
    margin-top: 35px;

    text-align: center;

    color: #b0b4c1;

    font-size: 10px;
}

/* =========================================================
   RESPONSIVE
========================================================= */

@media (max-width: 850px) {

    body {
        padding: 20px;
    }

    .login-shell {
        max-width: 760px;
        min-height: 570px;
    }

    .brand-panel {
        padding: 35px;
    }

    .form-panel {
        padding: 40px 32px;
    }

    .brand-content h1 {
        font-size: 37px;
    }
}

@media (max-width: 680px) {

    body {
        padding: 15px;
    }

    .login-shell {
        max-width: 460px;
        min-height: auto;

        grid-template-columns: 1fr;

        border-radius: 16px;
    }

    .brand-panel {
        min-height: 220px;

        padding: 25px;
    }

    .brand-logo {
        gap: 10px;
    }

    .logo-icon {
        width: 40px;
        height: 40px;

        font-size: 16px;
    }

    .logo-name {
        font-size: 20px;
    }

    .brand-content {
        margin: 28px 0 10px;
    }

    .brand-kicker {
        margin-bottom: 12px;
    }

    .brand-content h1 {
        max-width: 370px;

        font-size: 31px;
    }

    .brand-content p,
    .brand-footer {
        display: none;
    }

    .form-panel {
        padding: 36px 27px;
    }

    .form-description {
        margin-bottom: 25px;
    }

    .form-footer {
        margin-top: 25px;
    }
}

@media (max-width: 380px) {

    body {
        padding: 10px;
    }

    .brand-panel {
        padding: 22px;
    }

    .brand-content h1 {
        font-size: 27px;
    }

    .form-panel {
        padding: 30px 20px;
    }

    .form-inner h2 {
        font-size: 26px;
    }

}

/* =========================================================
   ACCESSIBILITY
========================================================= */

button:focus-visible,
input:focus-visible {
    outline: 3px solid rgba(117, 101, 183, .22);
    outline-offset: 2px;
}

@media (prefers-reduced-motion: reduce) {

    *,
    *::before,
    *::after {
        transition: none !important;
        animation: none !important;
        scroll-behavior: auto !important;
    }

}

</style>

</head>

<body>

<div class="login-shell">

    <!-- =====================================================
         BRAND SECTION
    ====================================================== -->

    <section class="brand-panel">

        <a href="/hotel-booking/" class="brand-logo">

            <div class="logo-icon">
                <i class="fa-solid fa-hotel"></i>
            </div>

            <div>
                <div class="logo-name">HotelLux</div>
                <div class="logo-subtitle">STAFF PORTAL</div>
            </div>

        </a>

        <div class="brand-content">

            <div class="brand-kicker">
                HotelLux Operations
            </div>

            <h1>
                Exceptional hospitality starts behind the scenes.
            </h1>

            <p>
                Access your staff workspace to manage hotel operations,
                reservations, guests and daily responsibilities.
            </p>

        </div>

        <div class="brand-footer">
            <i class="fa-solid fa-shield-halved"></i>
            Secure staff access · HotelLux Administration
        </div>

    </section>


    <!-- =====================================================
         LOGIN SECTION
    ====================================================== -->

    <section class="form-panel">

        <div class="form-inner">

            <div class="form-kicker">
                Staff Authentication
            </div>

            <h2>Welcome back</h2>

            <p class="form-description">
                Sign in using your Staff ID or registered email
                address to continue to your workspace.
            </p>


            <!-- ERROR -->

            <?php if ($error !== ''): ?>

                <div class="error-message" role="alert">

                    <i class="fa-solid fa-circle-exclamation"></i>

                    <span>
                        <?= htmlspecialchars(
                            $error,
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>
                    </span>

                </div>

            <?php endif; ?>


            <!-- LOGIN FORM -->

            <form method="POST" action="" autocomplete="on">

                <!-- CSRF TOKEN -->

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars(
                        $_SESSION['admin_login_csrf'],
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>"
                >


                <!-- STAFF ID / EMAIL -->

                <div class="field">

                    <label for="identifier">
                        Staff ID or Email Address
                    </label>

                    <div class="input-wrap">

                        <i class="fa-solid fa-id-card input-icon"></i>

                        <input
                            type="text"
                            id="identifier"
                            name="identifier"
                            placeholder="Enter your Staff ID or email"
                            value="<?= htmlspecialchars(
                                $_POST['identifier'] ?? '',
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>"
                            autocomplete="username"
                            autocapitalize="none"
                            spellcheck="false"
                            required
                        >

                    </div>

                </div>


                <!-- PASSWORD -->

                <div class="field">

                    <label for="password">
                        Password
                    </label>

                    <div class="input-wrap">

                        <i class="fa-solid fa-lock input-icon"></i>

                        <input
                            type="password"
                            id="password"
                            name="password"
                            placeholder="Enter your password"
                            autocomplete="current-password"
                            required
                        >

                        <button
                            type="button"
                            class="toggle-password"
                            id="togglePassword"
                            aria-label="Show password"
                            title="Show password"
                        >
                            <i class="fa-regular fa-eye"></i>
                        </button>

                    </div>

                </div>


                <!-- SUBMIT -->

                <button
                    type="submit"
                    class="login-button"
                >

                    Sign In Securely

                    <i class="fa-solid fa-arrow-right"></i>

                </button>

            </form>


            <!-- SECURITY -->

            <div class="security-note">

                <i class="fa-solid fa-shield-halved"></i>

                Protected staff authentication

            </div>


            <!-- COPYRIGHT -->

            <div class="form-footer">

                &copy; <?= date('Y') ?> HotelLux.
                All rights reserved.

            </div>

        </div>

    </section>

</div>


<!-- =========================================================
     PASSWORD VISIBILITY
========================================================= -->

<script>

document.addEventListener('DOMContentLoaded', function () {

    const toggleButton = document.getElementById('togglePassword');
    const passwordInput = document.getElementById('password');

    if (!toggleButton || !passwordInput) {
        return;
    }

    toggleButton.addEventListener('click', function () {

        const icon = this.querySelector('i');

        const isHidden = passwordInput.type === 'password';

        passwordInput.type = isHidden ? 'text' : 'password';

        if (isHidden) {

            icon.classList.remove('fa-eye');
            icon.classList.add('fa-eye-slash');

            this.setAttribute('aria-label', 'Hide password');
            this.setAttribute('title', 'Hide password');

        } else {

            icon.classList.remove('fa-eye-slash');
            icon.classList.add('fa-eye');

            this.setAttribute('aria-label', 'Show password');
            this.setAttribute('title', 'Show password');

        }

    });

});

</script>

</body>
</html>