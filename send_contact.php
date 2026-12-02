
<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

function sendJsonResponse(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJsonResponse(405, [
        'success' => false,
        'message' => 'Invalid request method.'
    ]);
}

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/mail.php';

// Verify CSRF token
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

// Honeypot spam protection
if (!empty($_POST['website'] ?? '')) {
    sendJsonResponse(200, [
        'success' => true,
        'message' => 'Your message has been received.'
    ]);
}

// Basic rate limiting
$lastSubmission = (int) ($_SESSION['contact_last_submission'] ?? 0);

if (time() - $lastSubmission < 15) {
    sendJsonResponse(429, [
        'success' => false,
        'message' => 'Please wait a few seconds before sending another message.'
    ]);
}

// Collect and validate form data
$name = trim((string) ($_POST['name'] ?? ''));
$email = trim((string) ($_POST['email'] ?? ''));
$subject = trim((string) ($_POST['subject'] ?? ''));
$message = trim((string) ($_POST['message'] ?? ''));

if (
    $name === '' ||
    $email === '' ||
    $subject === '' ||
    $message === ''
) {
    sendJsonResponse(422, [
        'success' => false,
        'message' => 'Please complete all fields.'
    ]);
}

if (
    mb_strlen($name) > 100 ||
    mb_strlen($email) > 254 ||
    mb_strlen($subject) > 150 ||
    mb_strlen($message) > 3000
) {
    sendJsonResponse(422, [
        'success' => false,
        'message' => 'One or more fields exceed the allowed length.'
    ]);
}

if (!preg_match("/^[\p{L}\p{M}\s.'-]+$/u", $name)) {
    sendJsonResponse(422, [
        'success' => false,
        'message' => 'Please enter a valid name.'
    ]);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    sendJsonResponse(422, [
        'success' => false,
        'message' => 'Please enter a valid email address.'
    ]);
}

if (mb_strlen($message) < 10) {
    sendJsonResponse(422, [
        'success' => false,
        'message' => 'Please enter a message with at least 10 characters.'
    ]);
}

// Escape content before inserting it into the HTML email
$escape = static function (string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};

$safeName = $escape($name);
$safeEmail = $escape($email);
$safeSubject = $escape($subject);
$safeMessage = nl2br($escape($message));

$emailSubject = 'New HotelLux Enquiry: ' . $subject;

$emailBody = '
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
</head>
<body style="margin:0;padding:30px 12px;background:#f4f5f8;font-family:Arial,sans-serif;color:#253047;">

    <div style="max-width:650px;margin:0 auto;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e8e9ef;">

        <div style="background:#17243a;padding:28px 32px;">
            <div style="font-size:12px;letter-spacing:3px;color:#c9b5e8;font-weight:bold;">
                LUXURY STAYS. AFFORDABLE COMFORT.
            </div>
            <h1 style="margin:12px 0 0;color:#ffffff;font-size:25px;font-weight:600;">
                New Contact Enquiry
            </h1>
        </div>

        <div style="padding:32px;">
            <p style="margin:0 0 22px;color:#687184;font-size:14px;line-height:1.7;">
                A visitor has submitted a new enquiry through the HotelLux website.
                Please review the details below and respond to the guest.
            </p>

            <div style="background:#f7f6fa;border:1px solid #ece8f3;border-radius:9px;padding:20px;margin-bottom:22px;">
                <div style="margin-bottom:16px;">
                    <div style="font-size:11px;letter-spacing:1px;color:#85899a;text-transform:uppercase;">Guest Name</div>
                    <div style="margin-top:6px;font-size:15px;font-weight:bold;color:#17243a;">' . $safeName . '</div>
                </div>

                <div style="margin-bottom:16px;">
                    <div style="font-size:11px;letter-spacing:1px;color:#85899a;text-transform:uppercase;">Email Address</div>
                    <div style="margin-top:6px;font-size:15px;color:#7653a6;">' . $safeEmail . '</div>
                </div>

                <div>
                    <div style="font-size:11px;letter-spacing:1px;color:#85899a;text-transform:uppercase;">Subject</div>
                    <div style="margin-top:6px;font-size:15px;font-weight:bold;color:#17243a;">' . $safeSubject . '</div>
                </div>
            </div>

            <div style="font-size:11px;letter-spacing:1px;color:#85899a;text-transform:uppercase;margin-bottom:10px;">
                Guest Message
            </div>

            <div style="padding:20px;background:#ffffff;border:1px solid #e8e9ef;border-radius:9px;font-size:14px;line-height:1.8;color:#414b5d;">
                ' . $safeMessage . '
            </div>

            <p style="margin:24px 0 0;font-size:12px;line-height:1.7;color:#85899a;">
                This enquiry was submitted through the official HotelLux contact form.
                You can reply directly to the guest using the email address shown above.
            </p>
        </div>

        <div style="padding:18px 30px;background:#17243a;text-align:center;">
            <div style="font-size:13px;color:#ffffff;font-weight:bold;letter-spacing:2px;">HOTELLUX</div>
            <div style="margin-top:6px;font-size:11px;color:#c2c8d3;">
                Ahmedabad, Gujarat, India
            </div>
        </div>

    </div>

</body>
</html>
';

try {
    $sent = sendHotelMail(
        'support@hotellux.com',
        $emailSubject,
        $emailBody
    );

    if (!$sent) {
        error_log('HotelLux contact enquiry: PHPMailer returned false.');

        sendJsonResponse(500, [
            'success' => false,
            'message' => 'We could not send your message right now. Please try again later.'
        ]);
    }

    $_SESSION['contact_last_submission'] = time();

    // Rotate token after successful submission
    $_SESSION['contact_csrf'] = bin2hex(random_bytes(32));

    sendJsonResponse(200, [
        'success' => true,
        'message' => 'Your message has been sent successfully.'
    ]);

} catch (Throwable $e) {
    error_log('HotelLux contact form error: ' . $e->getMessage());

    sendJsonResponse(500, [
        'success' => false,
        'message' => 'Something went wrong while sending your message. Please try again later.'
    ]);
}
