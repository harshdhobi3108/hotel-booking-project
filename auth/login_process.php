<?php

declare(strict_types=1);

/**
 * HOTEL LUX - CUSTOMER LOGIN PROCESS
 */

require_once __DIR__ . '/../includes/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: login.php');
    exit;
}

$email = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';

if (
    $email === '' ||
    $password === '' ||
    !filter_var($email, FILTER_VALIDATE_EMAIL)
) {
    header('Location: login.php?error=invalid');
    exit;
}

$stmt = $conn->prepare(
    "SELECT id, name, email, password, profile_pic, login_type
     FROM users
     WHERE email = ?
     LIMIT 1"
);

if (!$stmt) {
    error_log('HotelLux login: database prepare failed.');
    header('Location: login.php?error=server');
    exit;
}

$stmt->bind_param('s', $email);
$stmt->execute();

$result = $stmt->get_result();
$user = $result ? $result->fetch_assoc() : null;

$stmt->close();

if (!$user) {
    header('Location: login.php?error=invalid');
    exit;
}

if (($user['login_type'] ?? '') === 'google') {
    header('Location: login.php?error=google_user');
    exit;
}

if (
    empty($user['password']) ||
    !password_verify($password, $user['password'])
) {
    header('Location: login.php?error=invalid');
    exit;
}

/*
 * Regenerate session ID after successful authentication.
 */
if (!session_regenerate_id(true)) {
    error_log('HotelLux login: session regeneration failed.');
    header('Location: login.php?error=server');
    exit;
}

$_SESSION['user_id'] = (int) $user['id'];
$_SESSION['user_email'] = $user['email'];
$_SESSION['user_name'] = $user['name'];

$_SESSION['user_picture'] = !empty($user['profile_pic'])
    ? $user['profile_pic']
    : 'https://ui-avatars.com/api/?name=' .
        urlencode($user['name']);

$_SESSION['login_type'] = $user['login_type'] ?? 'email';

header('Location: ../index.php');
exit;
