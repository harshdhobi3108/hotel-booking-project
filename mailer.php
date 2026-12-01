
<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/vendor/autoload.php';

/*
|--------------------------------------------------------------------------
| HotelLux - Professional Email Service
|--------------------------------------------------------------------------
| SMTP-based email service using PHPMailer.
|
| Compatible with existing usage:
| sendHotelMail($to, $subject, $body, $attachmentPath = null)
|--------------------------------------------------------------------------
*/

/* =========================================================
   ENVIRONMENT CONFIGURATION HELPER
========================================================= */

if (!function_exists('hotelMailEnv')) {

    function hotelMailEnv($key, $default = null)
    {
        $value = $_ENV[$key]
            ?? $_SERVER[$key]
            ?? getenv($key);

        if ($value === false || $value === null || $value === '') {
            return $default;
        }

        return trim((string) $value);
    }

}

/* =========================================================
   PRIVATE ERROR LOGGER
========================================================= */

if (!function_exists('hotelMailLog')) {

    function hotelMailLog($message)
    {
        $logDirectory = __DIR__ . '/storage/logs';

        if (!is_dir($logDirectory)) {
            if (!@mkdir($logDirectory, 0755, true) && !is_dir($logDirectory)) {
                error_log('[HotelLux Mail] ' . $message);
                return;
            }
        }

        /*
         * Prevent direct access to log files on Apache servers.
         */

        $htaccess = $logDirectory . '/.htaccess';

        if (!file_exists($htaccess)) {
            @file_put_contents(
                $htaccess,
                "Require all denied\n"
            );
        }

        $indexFile = $logDirectory . '/index.html';

        if (!file_exists($indexFile)) {
            @file_put_contents($indexFile, '');
        }

        $logFile = $logDirectory . '/mail_error_log.txt';

        $logEntry = date('Y-m-d H:i:s')
            . ' | '
            . str_replace(["\r", "\n"], ' ', $message)
            . PHP_EOL;

        if (@file_put_contents($logFile, $logEntry, FILE_APPEND | LOCK_EX) === false) {
            error_log('[HotelLux Mail] ' . $message);
        }
    }

}

/* =========================================================
   MAIN EMAIL FUNCTION
========================================================= */

if (!function_exists('sendHotelMail')) {

    function sendHotelMail($to, $subject, $body, $attachmentPath = null)
    {
        $mail = null;

        try {

            /* ================= VALIDATE RECIPIENT ================= */

            if (
                !is_string($to) ||
                !filter_var(trim($to), FILTER_VALIDATE_EMAIL)
            ) {
                hotelMailLog('Email not sent: Invalid recipient address.');
                return false;
            }

            /* ================= VALIDATE CONTENT ================= */

            if (
                !is_string($subject) ||
                trim($subject) === '' ||
                !is_string($body) ||
                trim($body) === ''
            ) {
                hotelMailLog('Email not sent: Subject or message body is empty.');
                return false;
            }

            /* ================= SMTP CONFIGURATION ================= */

            $host = hotelMailEnv('MAIL_HOST');
            $port = (int) hotelMailEnv('MAIL_PORT', 587);

            $username = hotelMailEnv('MAIL_USERNAME');
            $password = hotelMailEnv('MAIL_PASSWORD');

            $fromEmail = hotelMailEnv('MAIL_FROM');
            $fromName = hotelMailEnv('MAIL_FROM_NAME', 'HotelLux');

            $encryption = strtolower(
                hotelMailEnv('MAIL_ENCRYPTION', 'tls')
            );

            $replyTo = hotelMailEnv('MAIL_REPLY_TO', $fromEmail);

            if (
                empty($host) ||
                empty($username) ||
                empty($password) ||
                empty($fromEmail)
            ) {
                hotelMailLog('Email not sent: Required SMTP configuration is missing.');
                return false;
            }

            if (!filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
                hotelMailLog('Email not sent: Invalid sender email configuration.');
                return false;
            }

            if (!filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
                hotelMailLog('Email not sent: Invalid reply-to email configuration.');
                return false;
            }

            if (!in_array($encryption, ['tls', 'ssl'], true)) {
                hotelMailLog('Email not sent: Unsupported SMTP encryption setting.');
                return false;
            }

            if ($port < 1 || $port > 65535) {
                hotelMailLog('Email not sent: Invalid SMTP port.');
                return false;
            }

            /* ================= CREATE MAILER ================= */

            $mail = new PHPMailer(true);

            /* ================= SMTP ================= */

            $mail->isSMTP();

            $mail->Host = $host;
            $mail->Port = $port;

            $mail->SMTPAuth = true;

            $mail->Username = $username;
            $mail->Password = $password;

            $mail->SMTPSecure = (
                $encryption === 'ssl'
            )
                ? PHPMailer::ENCRYPTION_SMTPS
                : PHPMailer::ENCRYPTION_STARTTLS;

            $mail->SMTPAutoTLS = true;

            /*
             * Do not disable SSL certificate verification.
             */

            $mail->Timeout = 30;
            $mail->SMTPKeepAlive = false;
            $mail->SMTPDebug = 0;

            /* ================= SENDER ================= */

            $mail->setFrom(
                $fromEmail,
                $fromName
            );

            $mail->addAddress(trim($to));

            $mail->addReplyTo(
                $replyTo,
                $fromName
            );

            /* ================= EMAIL CONTENT ================= */

            $mail->isHTML(true);

            $mail->CharSet = PHPMailer::CHARSET_UTF8;
            $mail->Encoding = PHPMailer::ENCODING_BASE64;

            $mail->Subject = trim($subject);
            $mail->Body = $body;

            /*
             * Generate a readable plain-text version.
             */

            $plainText = html_entity_decode(
                strip_tags(
                    preg_replace(
                        [
                            '/<\s*br\s*\/?\s*>/i',
                            '/<\/\s*(p|div|h[1-6]|tr)\s*>/i',
                        ],
                        "\n",
                        $body
                    )
                ),
                ENT_QUOTES | ENT_HTML5,
                'UTF-8'
            );

            $mail->AltBody = trim($plainText);

            /* ================= ATTACHMENT ================= */

            if (!empty($attachmentPath)) {

                if (
                    !is_string($attachmentPath) ||
                    !is_file($attachmentPath) ||
                    !is_readable($attachmentPath)
                ) {
                    hotelMailLog('Email not sent: Attachment file is missing or unreadable.');
                    return false;
                }

                $extension = strtolower(
                    pathinfo($attachmentPath, PATHINFO_EXTENSION)
                );

                /*
                 * Allow common document attachments.
                 * Add other formats only when required.
                 */

                $allowedExtensions = [
                    'pdf',
                    'jpg',
                    'jpeg',
                    'png',
                    'doc',
                    'docx',
                    'xls',
                    'xlsx'
                ];

                if (!in_array($extension, $allowedExtensions, true)) {
                    hotelMailLog('Email not sent: Unsupported attachment type.');
                    return false;
                }

                $mail->addAttachment($attachmentPath);
            }

            /* ================= SEND ================= */

            $mail->send();

            return true;

        } catch (Exception $e) {

            $error = ($mail instanceof PHPMailer)
                ? $mail->ErrorInfo
                : $e->getMessage();

            hotelMailLog(
                'Email delivery failed | Error: ' . $error
            );

            return false;

        } catch (Throwable $e) {

            hotelMailLog(
                'Unexpected email error | Error: ' . $e->getMessage()
            );

            return false;

        } finally {

            if ($mail instanceof PHPMailer) {
                $mail->smtpClose();
            }

        }
    }

}
?>
