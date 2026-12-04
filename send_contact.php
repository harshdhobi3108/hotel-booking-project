<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Kolkata');

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/includes/config.php';

/* =========================================
   JSON RESPONSE
========================================= */

function sendJsonResponse(int $status, array $data): void
{
    http_response_code($status);

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

/* =========================================
   REQUEST METHOD
========================================= */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');

    sendJsonResponse(405, [
        'success' => false,
        'message' => 'Invalid request method.'
    ]);
}

/* =========================================
   DATABASE CONNECTION CHECK
========================================= */

if (!isset($conn) || !($conn instanceof mysqli)) {
    error_log('HotelLux contact form: Database connection unavailable.');

    sendJsonResponse(500, [
        'success' => false,
        'message' => 'Unable to process your message right now. Please try again later.'
    ]);
}

/* =========================================
   CUSTOMER AUTHENTICATION
========================================= */

$userId = (int)($_SESSION['user_id'] ?? 0);

if ($userId <= 0) {
    sendJsonResponse(401, [
        'success' => false,
        'message' => 'Please log in to your HotelLux account before sending a message.',
        'redirect' => '/hotel-booking/auth/login.php'
    ]);
}

/* =========================================
   FETCH CUSTOMER IDENTITY
   Never trust customer name/email from POST.
========================================= */

$userStmt = $conn->prepare("
    SELECT name, email
    FROM users
    WHERE id = ?
    LIMIT 1
");

if (!$userStmt) {
    error_log('HotelLux contact user query preparation error: ' . $conn->error);

    sendJsonResponse(500, [
        'success' => false,
        'message' => 'Unable to verify your account right now.'
    ]);
}

$userStmt->bind_param('i', $userId);

if (!$userStmt->execute()) {
    error_log('HotelLux contact user query error: ' . $userStmt->error);

    $userStmt->close();

    sendJsonResponse(500, [
        'success' => false,
        'message' => 'Unable to verify your account right now.'
    ]);
}

$userResult = $userStmt->get_result();
$customer = $userResult->fetch_assoc();

$userStmt->close();

if (!$customer) {
    sendJsonResponse(401, [
        'success' => false,
        'message' => 'Your account could not be verified. Please log in again.',
        'redirect' => '/hotel-booking/auth/login.php'
    ]);
}

$userName = trim((string)($customer['name'] ?? ''));
$userEmail = trim((string)($customer['email'] ?? ''));

if (
    $userName === '' ||
    mb_strlen($userName) > 100 ||
    !filter_var($userEmail, FILTER_VALIDATE_EMAIL) ||
    mb_strlen($userEmail) > 254
) {
    sendJsonResponse(422, [
        'success' => false,
        'message' => 'Your account details are invalid. Please update your profile.'
    ]);
}

/* =========================================
   CSRF VALIDATION
========================================= */

$submittedToken = $_POST['csrf_token'] ?? '';
$sessionToken = $_SESSION['contact_csrf'] ?? '';

if (
    !is_string($submittedToken) ||
    !is_string($sessionToken) ||
    $sessionToken === '' ||
    !hash_equals($sessionToken, $submittedToken)
) {
    sendJsonResponse(403, [
        'success' => false,
        'message' => 'Your session has expired. Please refresh the page and try again.'
    ]);
}

/* =========================================
   HONEYPOT SPAM PROTECTION
========================================= */

if (!empty($_POST['website'] ?? '')) {
    sendJsonResponse(200, [
        'success' => true,
        'message' => 'Your message has been received.',
        'redirect' => '/hotel-booking/my-messages.php'
    ]);
}

/* =========================================
   FORM INPUT VALIDATION
========================================= */

$subject = trim((string)($_POST['subject'] ?? ''));
$message = trim((string)($_POST['message'] ?? ''));

if ($subject === '' || $message === '') {
    sendJsonResponse(422, [
        'success' => false,
        'message' => 'Please complete all required fields.'
    ]);
}

if (
    mb_strlen($subject) < 3 ||
    mb_strlen($subject) > 150
) {
    sendJsonResponse(422, [
        'success' => false,
        'message' => 'Subject must contain between 3 and 150 characters.'
    ]);
}

if (
    mb_strlen($message) < 10 ||
    mb_strlen($message) > 2000
) {
    sendJsonResponse(422, [
        'success' => false,
        'message' => 'Your message must contain between 10 and 2000 characters.'
    ]);
}

/* =========================================
   DATABASE-BACKED RATE LIMITING
   Maximum 3 messages per 10 minutes
========================================= */

$rateLimit = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM contact_messages
    WHERE customer_id = ?
      AND created_at >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)
");

if (!$rateLimit) {
    error_log('HotelLux contact rate-limit preparation error: ' . $conn->error);

    sendJsonResponse(500, [
        'success' => false,
        'message' => 'Unable to process your message right now.'
    ]);
}

$rateLimit->bind_param('i', $userId);

if (!$rateLimit->execute()) {
    error_log('HotelLux contact rate-limit execution error: ' . $rateLimit->error);

    $rateLimit->close();

    sendJsonResponse(500, [
        'success' => false,
        'message' => 'Unable to process your message right now.'
    ]);
}

$rateResult = $rateLimit->get_result()->fetch_assoc();

$rateLimit->close();

$submissionCount = (int)($rateResult['total'] ?? 0);

if ($submissionCount >= 3) {
    sendJsonResponse(429, [
        'success' => false,
        'message' => 'You have reached the message limit. Please try again after 10 minutes.'
    ]);
}

/* =========================================
   SAVE CUSTOMER MESSAGE
========================================= */

$stmt = $conn->prepare("
    INSERT INTO contact_messages (
        customer_id,
        customer_name,
        customer_email,
        subject,
        message,
        status
    )
    VALUES (?, ?, ?, ?, ?, 'new')
");

if (!$stmt) {
    error_log('HotelLux contact insert preparation error: ' . $conn->error);

    sendJsonResponse(500, [
        'success' => false,
        'message' => 'Unable to save your message right now. Please try again later.'
    ]);
}

$stmt->bind_param(
    'issss',
    $userId,
    $userName,
    $userEmail,
    $subject,
    $message
);

if (!$stmt->execute()) {
    error_log('HotelLux contact insert execution error: ' . $stmt->error);

    $stmt->close();

    sendJsonResponse(500, [
        'success' => false,
        'message' => 'Your message could not be submitted. Please try again later.'
    ]);
}

$messageId = (int)$stmt->insert_id;

$stmt->close();

/* =========================================
   UPDATE SESSION SECURITY
========================================= */

$_SESSION['contact_last_submission'] = time();

$_SESSION['contact_csrf'] = bin2hex(random_bytes(32));

/* =========================================
   SUCCESS RESPONSE
========================================= */

sendJsonResponse(200, [
    'success' => true,
    'message' => 'Your message has been submitted successfully. Our team will respond through your HotelLux account.',
    'message_id' => $messageId,
    'redirect' => '/hotel-booking/my-messages.php'
]);
