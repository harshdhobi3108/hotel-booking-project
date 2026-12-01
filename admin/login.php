
<?php
session_start();
require_once("includes/db.php");

$error = "";

// Redirect if already logged in
if (!empty($_SESSION['admin_email'])) {
    header("Location: /hotel-booking/admin/dashboard.php");
    exit();
}

// CSRF token
if (empty($_SESSION['admin_login_csrf'])) {
    $_SESSION['admin_login_csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $csrfToken = $_POST['csrf_token'] ?? '';

    if (
        empty($csrfToken) ||
        !hash_equals($_SESSION['admin_login_csrf'], $csrfToken)
    ) {
        $error = "Your session has expired. Please refresh and try again.";

    } elseif (empty($email) || empty($password)) {
        $error = "Please enter both email and password.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";

    } else {

        $stmt = $conn->prepare(
            "SELECT email, name, password FROM admins WHERE email = ? LIMIT 1"
        );

        if ($stmt) {
            $stmt->bind_param("s", $email);
            $stmt->execute();

            $result = $stmt->get_result();

            if ($result && $result->num_rows === 1) {

                $admin = $result->fetch_assoc();

                if (password_verify($password, $admin['password'])) {

                    session_regenerate_id(true);

                    $_SESSION['admin_email'] = $admin['email'];
                    $_SESSION['admin_name'] = $admin['name'];

                    unset($_SESSION['admin_login_csrf']);

                    header("Location: /hotel-booking/admin/dashboard.php");
                    exit();

                } else {
                    $error = "Invalid email or password.";
                }

            } else {
                $error = "Invalid email or password.";
            }

            $stmt->close();

        } else {
            $error = "Unable to process your request. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Admin Login | HotelLux</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --navy: #111827;
            --navy-light: #1e293b;
            --purple: #7565e8;
            --purple-dark: #6554d9;
            --text: #1e293b;
            --muted: #8490a3;
            --border: #e8eaf0;
            --background: #f5f6fa;
        }

        body {
            min-height: 100vh;
            font-family: 'DM Sans', sans-serif;
            background: var(--background);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 28px;
            color: var(--text);
        }

        .login-wrapper {
            width: 100%;
            max-width: 1080px;
            min-height: 650px;
            display: grid;
            grid-template-columns: 1fr 1fr;
            background: #fff;
            border-radius: 22px;
            overflow: hidden;
            box-shadow: 0 25px 70px rgba(20, 29, 52, 0.10);
            border: 1px solid rgba(255,255,255,.8);
        }

        /* LEFT PANEL */

        .brand-panel {
            position: relative;
            background:
                radial-gradient(circle at 15% 10%, rgba(117,101,232,.20), transparent 35%),
                linear-gradient(145deg, #111827 0%, #172033 55%, #252447 100%);
            padding: 55px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            color: #fff;
            overflow: hidden;
        }

        .brand-panel::before {
            content: "";
            position: absolute;
            width: 340px;
            height: 340px;
            border: 1px solid rgba(255,255,255,.07);
            border-radius: 50%;
            right: -130px;
            top: 110px;
        }

        .brand-panel::after {
            content: "";
            position: absolute;
            width: 230px;
            height: 230px;
            border: 1px solid rgba(255,255,255,.06);
            border-radius: 50%;
            right: -75px;
            top: 165px;
        }

        .brand-content,
        .brand-footer,
        .brand-logo {
            position: relative;
            z-index: 1;
        }

        .brand-logo {
            display: flex;
            align-items: center;
            gap: 13px;
        }

        .logo-icon {
            width: 46px;
            height: 46px;
            background: var(--purple);
            border-radius: 13px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            color: #fff;
            box-shadow: 0 8px 22px rgba(117,101,232,.25);
        }

        .logo-name {
            font-size: 24px;
            font-weight: 800;
            letter-spacing: -.8px;
        }

        .logo-name span {
            color: #a99dfb;
        }

        .brand-content {
            margin-top: 60px;
            margin-bottom: 55px;
        }

        .eyebrow {
            color: #aaa1fa;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 2.5px;
            text-transform: uppercase;
            margin-bottom: 22px;
        }

        .brand-content h1 {
            font-family: 'Playfair Display', serif;
            font-size: clamp(34px, 4vw, 45px);
            line-height: 1.2;
            font-weight: 600;
            max-width: 390px;
            margin-bottom: 20px;
        }

        .brand-content p {
            color: #aeb7c8;
            font-size: 14px;
            line-height: 1.9;
            max-width: 350px;
        }

        .brand-features {
            margin-top: 38px;
            display: grid;
            gap: 17px;
        }

        .feature {
            display: flex;
            align-items: center;
            gap: 13px;
            color: #d6dbea;
            font-size: 13px;
        }

        .feature i {
            width: 28px;
            height: 28px;
            background: rgba(117,101,232,.17);
            color: #b4aaff;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
        }

        .brand-footer {
            color: #818ca1;
            font-size: 11px;
            letter-spacing: .3px;
        }

        /* RIGHT PANEL */

        .form-panel {
            display: flex;
            flex-direction: column;
            justify-content: center;
            padding: 65px 65px;
        }

        .form-header {
            margin-bottom: 36px;
        }

        .form-header .small-label {
            color: var(--purple);
            text-transform: uppercase;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1.7px;
            margin-bottom: 12px;
        }

        .form-header h2 {
            font-size: 30px;
            font-weight: 800;
            letter-spacing: -1px;
            color: var(--navy);
            margin-bottom: 10px;
        }

        .form-header p {
            font-size: 13px;
            color: var(--muted);
            line-height: 1.7;
        }

        .error-message {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 13px 15px;
            margin-bottom: 22px;
            border-radius: 10px;
            background: #fff1f1;
            color: #c03939;
            border: 1px solid #fbd6d6;
            font-size: 12px;
            line-height: 1.6;
        }

        .form-group {
            margin-bottom: 23px;
        }

        .form-group label {
            display: block;
            font-size: 12px;
            font-weight: 700;
            color: #344054;
            margin-bottom: 10px;
        }

        .input-wrapper {
            position: relative;
        }

        .input-wrapper > i {
            position: absolute;
            left: 16px;
            top: 50%;
            transform: translateY(-50%);
            color: #9ba4b3;
            font-size: 14px;
        }

        .form-control {
            width: 100%;
            height: 53px;
            padding: 0 45px;
            border: 1px solid var(--border);
            border-radius: 10px;
            outline: none;
            background: #fafbfc;
            color: var(--text);
            font-family: inherit;
            font-size: 13px;
            transition: .2s ease;
        }

        .form-control::placeholder {
            color: #a8b0bd;
        }

        .form-control:focus {
            border-color: var(--purple);
            background: #fff;
            box-shadow: 0 0 0 4px rgba(117,101,232,.10);
        }

        .password-toggle {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            border: none;
            background: transparent;
            color: #9ba4b3;
            cursor: pointer;
            font-size: 14px;
            padding: 5px;
        }

        .password-toggle:hover {
            color: var(--purple);
        }

        .btn-login {
            width: 100%;
            height: 53px;
            border: none;
            border-radius: 10px;
            background: var(--purple);
            color: #fff;
            font-family: inherit;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            margin-top: 7px;
            transition: .2s ease;
            box-shadow: 0 7px 18px rgba(117,101,232,.22);
        }

        .btn-login:hover {
            background: var(--purple-dark);
            transform: translateY(-1px);
            box-shadow: 0 10px 24px rgba(117,101,232,.30);
        }

        .btn-login:active {
            transform: translateY(0);
        }

        .btn-login i {
            margin-left: 8px;
            font-size: 12px;
        }

        .secure-note {
            margin-top: 24px;
            text-align: center;
            font-size: 11px;
            color: #9aa3b2;
        }

        .secure-note i {
            color: #36a779;
            margin-right: 5px;
        }

        .mobile-brand {
            display: none;
        }

        /* RESPONSIVE */

        @media (max-width: 850px) {
            .login-wrapper {
                max-width: 520px;
                min-height: auto;
                grid-template-columns: 1fr;
            }

            .brand-panel {
                display: none;
            }

            .form-panel {
                padding: 55px 45px;
            }

            .mobile-brand {
                display: flex;
                align-items: center;
                justify-content: center;
                gap: 10px;
                margin-bottom: 38px;
            }

            .mobile-brand .logo-icon {
                width: 40px;
                height: 40px;
            }

            .mobile-brand .logo-name {
                color: var(--navy);
                font-size: 23px;
            }
        }

        @media (max-width: 480px) {
            body {
                padding: 14px;
                background: #fff;
            }

            .login-wrapper {
                border-radius: 0;
                border: none;
                box-shadow: none;
            }

            .form-panel {
                padding: 35px 12px;
            }

            .form-header h2 {
                font-size: 27px;
            }

            .mobile-brand {
                margin-bottom: 45px;
            }
        }
    </style>
</head>

<body>

<div class="login-wrapper">

    <!-- BRAND PANEL -->

    <section class="brand-panel">

        <div class="brand-logo">
            <div class="logo-icon">
                <i class="fa-solid fa-hotel"></i>
            </div>

            <div class="logo-name">
                Hotel<span>Lux</span>
            </div>
        </div>

        <div class="brand-content">

            <div class="eyebrow">Hotel Management System</div>

            <h1>Manage hospitality with confidence.</h1>

            <p>
                Your central workspace for reservations, rooms,
                guests and revenue. Everything you need to keep
                your hotel operations running smoothly.
            </p>

            <div class="brand-features">

                <div class="feature">
                    <i class="fa-solid fa-calendar-check"></i>
                    Reservation management
                </div>

                <div class="feature">
                    <i class="fa-solid fa-chart-line"></i>
                    Business performance insights
                </div>

                <div class="feature">
                    <i class="fa-solid fa-shield-halved"></i>
                    Secure administration
                </div>

            </div>

        </div>

        <div class="brand-footer">
            &copy; <?php echo date('Y'); ?> HotelLux. All rights reserved.
        </div>

    </section>


    <!-- LOGIN FORM -->

    <section class="form-panel">

        <div class="mobile-brand">
            <div class="logo-icon">
                <i class="fa-solid fa-hotel"></i>
            </div>

            <div class="logo-name">
                Hotel<span style="color:#7565e8;">Lux</span>
            </div>
        </div>

        <div class="form-header">

            <div class="small-label">Administrator Portal</div>

            <h2>Welcome back</h2>

            <p>
                Sign in to access your HotelLux administration dashboard.
            </p>

        </div>

        <?php if (!empty($error)) { ?>
            <div class="error-message" role="alert">
                <i class="fa-solid fa-circle-exclamation"></i>
                <span><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        <?php } ?>

        <form method="POST" autocomplete="on">

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo htmlspecialchars($_SESSION['admin_login_csrf'], ENT_QUOTES, 'UTF-8'); ?>"
            >

            <div class="form-group">

                <label for="email">Email Address</label>

                <div class="input-wrapper">

                    <i class="fa-regular fa-envelope"></i>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        class="form-control"
                        placeholder="admin@example.com"
                        value="<?php echo htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                        autocomplete="username"
                        required
                    >

                </div>

            </div>


            <div class="form-group">

                <label for="password">Password</label>

                <div class="input-wrapper">

                    <i class="fa-solid fa-lock"></i>

                    <input
                        type="password"
                        id="password"
                        name="password"
                        class="form-control"
                        placeholder="Enter your password"
                        autocomplete="current-password"
                        required
                    >

                    <button
                        type="button"
                        class="password-toggle"
                        id="togglePassword"
                        aria-label="Show password"
                    >
                        <i class="fa-regular fa-eye"></i>
                    </button>

                </div>

            </div>


            <button type="submit" class="btn-login">
                Sign In to Dashboard
                <i class="fa-solid fa-arrow-right"></i>
            </button>

        </form>

        <div class="secure-note">
            <i class="fa-solid fa-shield-halved"></i>
            Secure administrator access
        </div>

    </section>

</div>


<script>
    const passwordInput = document.getElementById('password');
    const togglePassword = document.getElementById('togglePassword');

    togglePassword.addEventListener('click', function () {

        const isPassword = passwordInput.type === 'password';

        passwordInput.type = isPassword ? 'text' : 'password';

        this.innerHTML = isPassword
            ? '<i class="fa-regular fa-eye-slash"></i>'
            : '<i class="fa-regular fa-eye"></i>';

        this.setAttribute(
            'aria-label',
            isPassword ? 'Hide password' : 'Show password'
        );
    });
</script>

</body>
</html>
