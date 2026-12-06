<?php

declare(strict_types=1);

/**
 * =========================================================
 * HOTEL LUX - AI CHAT API
 * =========================================================
 *
 * Supports:
 * - Public Guest AI
 * - Authenticated Customer AI
 * - RBAC-protected Staff AI
 *
 * Security:
 * - Session-based CSRF protection
 * - Guest session isolation
 * - Customer authentication
 * - Staff authentication and RBAC
 * - Identity and IP rate limiting
 * - Conversation ownership
 * - Request size validation
 * - JSON-only API responses
 * - Idempotent request protection
 * - Payload fingerprint validation
 * - Cached response replay
 * - Sanitized usage logging
 *
 * GET  : Generate CSRF token
 * POST : Process AI message
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Vary: Cookie');

/**
 * =========================================================
 * JSON RESPONSE
 * =========================================================
 */

function hotelLuxAIResponse(
    int $status,
    array $data
): never {

    http_response_code($status);

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE |
        JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

/**
 * =========================================================
 * CLIENT IP
 * =========================================================
 */

function hotelLuxAIGetClientIP(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';

    if (
        !is_string($ip) ||
        !filter_var($ip, FILTER_VALIDATE_IP)
    ) {
        return 'unknown';
    }

    return $ip;
}

/**
 * =========================================================
 * CSRF TOKEN
 * =========================================================
 */

function hotelLuxAICreateCsrfToken(): string
{
    $sessionKey = 'hotellux_ai_csrf';

    $token = $_SESSION[$sessionKey] ?? null;

    if (
        !is_string($token) ||
        !preg_match('/\A[a-f0-9]{64}\z/', $token)
    ) {
        $token = bin2hex(random_bytes(32));

        $_SESSION[$sessionKey] = $token;
    }

    return $token;
}

/**
 * =========================================================
 * CSRF VALIDATION
 * =========================================================
 */

function hotelLuxAIVerifyCsrf(): bool
{
    $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

    $stored = $_SESSION['hotellux_ai_csrf'] ?? '';

    if (
        !is_string($provided) ||
        !is_string($stored) ||
        $provided === '' ||
        $stored === ''
    ) {
        return false;
    }

    if (
        !preg_match('/\A[a-f0-9]{64}\z/', $provided) ||
        !preg_match('/\A[a-f0-9]{64}\z/', $stored)
    ) {
        return false;
    }

    return hash_equals($stored, $provided);
}

/**
 * =========================================================
 * PAYLOAD FINGERPRINT
 * =========================================================
 *
 * The fingerprint binds a request ID to:
 * - The submitted message
 * - The conversation ID
 *
 * The actual message is not stored in the deduplication table.
 */

function hotelLuxAICreatePayloadHash(
    string $message,
    int $conversationId
): string {

    $payload = json_encode(
        [
            'message' => $message,
            'conversation_id' => $conversationId
        ],
        JSON_UNESCAPED_UNICODE |
        JSON_INVALID_UTF8_SUBSTITUTE |
        JSON_THROW_ON_ERROR
    );

    return hash('sha256', $payload);
}

/**
 * =========================================================
 * IDEMPOTENCY - RELEASE PROCESSING REQUEST
 * =========================================================
 */

function hotelLuxAIReleaseDedup(
    mysqli $conn,
    string $requestId
): void {

    $stmt = $conn->prepare("
        DELETE FROM ai_request_dedup
        WHERE request_id = ?
          AND status = 'processing'
    ");

    if (!$stmt) {
        throw new RuntimeException(
            'Unable to release AI request.'
        );
    }

    $stmt->bind_param('s', $requestId);

    if (!$stmt->execute()) {
        $stmt->close();

        throw new RuntimeException(
            'Unable to release AI request.'
        );
    }

    $stmt->close();
}

/**
 * =========================================================
 * IDEMPOTENCY - SAVE COMPLETED RESPONSE
 * =========================================================
 */

function hotelLuxAICompleteDedup(
    mysqli $conn,
    string $requestId,
    string $responseJson
): bool {

    $stmt = $conn->prepare("
        UPDATE ai_request_dedup
        SET
            status = 'completed',
            response_json = ?
        WHERE request_id = ?
          AND status = 'processing'
    ");

    if (!$stmt) {
        throw new RuntimeException(
            'Unable to save AI request response.'
        );
    }

    $stmt->bind_param(
        'ss',
        $responseJson,
        $requestId
    );

    $success = $stmt->execute();

    $updatedRows = $stmt->affected_rows;

    $stmt->close();

    return $success && $updatedRows === 1;
}

/**
 * =========================================================
 * REQUEST METHOD
 * =========================================================
 */

$requestMethod = strtoupper(
    $_SERVER['REQUEST_METHOD'] ?? ''
);

if (!in_array($requestMethod, ['GET', 'POST'], true)) {

    header('Allow: GET, POST');

    hotelLuxAIResponse(405, [
        'success' => false,
        'message' => 'Method not allowed.'
    ]);
}

/**
 * =========================================================
 * REQUEST MODE
 * =========================================================
 */

$mode = $_GET['mode'] ?? 'guest';

if (
    !is_string($mode) ||
    !in_array($mode, ['guest', 'customer', 'staff'], true)
) {
    hotelLuxAIResponse(400, [
        'success' => false,
        'message' => 'Invalid request mode.'
    ]);
}

/**
 * =========================================================
 * SESSION AND DATABASE INITIALIZATION
 * =========================================================
 */

try {

    require_once __DIR__ . '/../../includes/config.php';

    if (session_status() !== PHP_SESSION_ACTIVE) {
        throw new RuntimeException('Session unavailable.');
    }

    if (!isset($conn) || !($conn instanceof mysqli)) {
        throw new RuntimeException('Database unavailable.');
    }

} catch (Throwable $exception) {

    error_log(
        'HotelLux AI initialization failed: ' .
        get_class($exception)
    );

    hotelLuxAIResponse(503, [
        'success' => false,
        'message' => 'AI service is temporarily unavailable.'
    ]);
}

/**
 * =========================================================
 * CUSTOMER AUTHENTICATION
 * =========================================================
 */

if ($mode === 'customer') {

    $customerId = (int) ($_SESSION['user_id'] ?? 0);

    if ($customerId <= 0) {

        hotelLuxAIResponse(401, [
            'success' => false,
            'message' => 'Customer login required.'
        ]);
    }
}

/**
 * =========================================================
 * STAFF AUTHENTICATION PRECHECK
 * =========================================================
 */

if ($mode === 'staff') {

    $adminId = (int) ($_SESSION['admin_id'] ?? 0);

    if (
        $adminId <= 0 ||
        empty($_SESSION['admin_email'])
    ) {
        hotelLuxAIResponse(401, [
            'success' => false,
            'message' => 'Staff authentication required.'
        ]);
    }

    try {

        $staffStmt = $conn->prepare("
            SELECT
                id,
                email,
                role,
                status
            FROM admins
            WHERE id = ?
            LIMIT 1
        ");

        if (!$staffStmt) {
            throw new RuntimeException('Staff query failed.');
        }

        $staffStmt->bind_param('i', $adminId);

        if (!$staffStmt->execute()) {
            $staffStmt->close();

            throw new RuntimeException('Staff verification failed.');
        }

        $staffResult = $staffStmt->get_result();

        $staff = $staffResult
            ? $staffResult->fetch_assoc()
            : null;

        $staffStmt->close();

        if (
            !$staff ||
            $staff['status'] !== 'active'
        ) {
            hotelLuxAIResponse(401, [
                'success' => false,
                'message' => 'Staff account is inactive or unavailable.'
            ]);
        }

        $allowedRoles = [
            'admin',
            'manager',
            'receptionist',
            'housekeeping',
            'accountant'
        ];

        if (
            !in_array($staff['role'], $allowedRoles, true) ||
            (string) $staff['email'] !==
                (string) $_SESSION['admin_email']
        ) {
            hotelLuxAIResponse(403, [
                'success' => false,
                'message' => 'Staff account verification failed.'
            ]);
        }

    } catch (Throwable $exception) {

        error_log(
            'HotelLux AI staff precheck failed: ' .
            get_class($exception)
        );

        hotelLuxAIResponse(503, [
            'success' => false,
            'message' => 'Staff verification is temporarily unavailable.'
        ]);
    }

    /**
     * Load central authentication and RBAC.
     */

    try {

        require_once __DIR__ .
            '/../../admin/includes/auth_check.php';

        if (
            !function_exists('hotelLuxCanAccess') ||
            !hotelLuxCanAccess('ai_assist')
        ) {
            hotelLuxAIResponse(403, [
                'success' => false,
                'message' => 'You do not have permission to use HotelLux AI.'
            ]);
        }

    } catch (Throwable $exception) {

        error_log(
            'HotelLux AI staff RBAC failed: ' .
            get_class($exception)
        );

        hotelLuxAIResponse(403, [
            'success' => false,
            'message' => 'Staff access verification failed.'
        ]);
    }
}

/**
 * =========================================================
 * GET - CSRF TOKEN ENDPOINT
 * =========================================================
 */

if ($requestMethod === 'GET') {

    try {

        hotelLuxAIResponse(200, [
            'success' => true,
            'mode' => $mode,
            'csrf_token' => hotelLuxAICreateCsrfToken()
        ]);

    } catch (Throwable $exception) {

        error_log(
            'HotelLux AI CSRF initialization failed.'
        );

        hotelLuxAIResponse(500, [
            'success' => false,
            'message' => 'Unable to initialize security token.'
        ]);
    }
}

/**
 * =========================================================
 * POST - CONTENT TYPE VALIDATION
 * =========================================================
 */

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';

if (
    !is_string($contentType) ||
    stripos($contentType, 'application/json') !== 0
) {
    hotelLuxAIResponse(415, [
        'success' => false,
        'message' => 'Content-Type must be application/json.'
    ]);
}

/**
 * =========================================================
 * REQUEST SIZE VALIDATION
 * =========================================================
 */

$contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);

if ($contentLength > 20000) {

    hotelLuxAIResponse(413, [
        'success' => false,
        'message' => 'Request body is too large.'
    ]);
}

$rawBody = file_get_contents('php://input');

if (
    $rawBody === false ||
    strlen($rawBody) > 20000
) {
    hotelLuxAIResponse(413, [
        'success' => false,
        'message' => 'Request body is too large.'
    ]);
}

/**
 * =========================================================
 * CSRF VALIDATION
 * =========================================================
 */

if (!hotelLuxAIVerifyCsrf()) {

    hotelLuxAIResponse(403, [
        'success' => false,
        'message' => 'Invalid or expired security token.'
    ]);
}

/**
 * =========================================================
 * JSON DECODING
 * =========================================================
 */

try {

    $payload = json_decode(
        $rawBody,
        true,
        512,
        JSON_THROW_ON_ERROR
    );

} catch (JsonException $exception) {

    hotelLuxAIResponse(400, [
        'success' => false,
        'message' => 'Invalid JSON request.'
    ]);
}

if (!is_array($payload)) {

    hotelLuxAIResponse(400, [
        'success' => false,
        'message' => 'Invalid request data.'
    ]);
}

/**
 * =========================================================
 * MESSAGE VALIDATION
 * =========================================================
 */

$message = $payload['message'] ?? '';

if (!is_string($message)) {

    hotelLuxAIResponse(422, [
        'success' => false,
        'message' => 'Message must be text.'
    ]);
}

$message = trim($message);

if ($message === '') {

    hotelLuxAIResponse(422, [
        'success' => false,
        'message' => 'Please enter a message.'
    ]);
}

$messageLength = function_exists('mb_strlen')
    ? mb_strlen($message, 'UTF-8')
    : strlen($message);

if ($messageLength > 4000) {

    hotelLuxAIResponse(422, [
        'success' => false,
        'message' => 'Message cannot exceed 4000 characters.'
    ]);
}

/**
 * =========================================================
 * CONVERSATION ID VALIDATION
 * =========================================================
 */

$conversationId = $payload['conversation_id'] ?? 0;

if (
    !is_int($conversationId) &&
    !(
        is_string($conversationId) &&
        ctype_digit($conversationId)
    )
) {
    hotelLuxAIResponse(422, [
        'success' => false,
        'message' => 'Invalid conversation ID.'
    ]);
}

$conversationId = (int) $conversationId;

if ($conversationId < 0) {

    hotelLuxAIResponse(422, [
        'success' => false,
        'message' => 'Invalid conversation ID.'
    ]);
}

/**
 * =========================================================
 * IDEMPOTENCY REQUEST ID VALIDATION
 * =========================================================
 *
 * request_id is temporarily optional for compatibility
 * with older versions of the chat widget.
 *
 * The updated widget should send one UUID per logical
 * message submission.
 */

$requestId = null;

if (array_key_exists('request_id', $payload)) {

    if (!is_string($payload['request_id'])) {

        hotelLuxAIResponse(422, [
            'success' => false,
            'message' => 'Invalid request ID.'
        ]);
    }

    $requestId = strtolower(
        trim($payload['request_id'])
    );

    if (
        !preg_match(
            '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/',
            $requestId
        )
    ) {
        hotelLuxAIResponse(422, [
            'success' => false,
            'message' => 'Invalid request ID.'
        ]);
    }
}

/**
 * =========================================================
 * PAYLOAD FINGERPRINT
 * =========================================================
 */

try {

    $payloadHash = hotelLuxAICreatePayloadHash(
        $message,
        $conversationId
    );

} catch (Throwable $exception) {

    hotelLuxAIResponse(400, [
        'success' => false,
        'message' => 'Unable to validate request data.'
    ]);
}

/**
 * =========================================================
 * BOOTSTRAP AI ENVIRONMENT
 * =========================================================
 */

try {

    require_once __DIR__ . '/../bootstrap.php';

    switch ($mode) {

        case 'guest':

            $aiEnvironment = hotelLuxCreateGuestAI($conn);

            break;

        case 'customer':

            $aiEnvironment = hotelLuxCreateCustomerAI($conn);

            break;

        case 'staff':

            $aiEnvironment = hotelLuxCreateStaffAI($conn);

            break;

        default:

            throw new RuntimeException('Unsupported AI mode.');
    }

} catch (Throwable $exception) {

    error_log(
        'HotelLux AI bootstrap failed: ' .
        get_class($exception)
    );

    hotelLuxAIResponse(503, [
        'success' => false,
        'message' => 'Unable to initialize HotelLux AI.'
    ]);
}

/**
 * =========================================================
 * ENVIRONMENT VALIDATION
 * =========================================================
 */

$requiredServices = [
    'user_type',
    'user_id',
    'ai_client',
    'rate_limiter',
    'usage_logger'
];

foreach ($requiredServices as $service) {

    if (!array_key_exists($service, $aiEnvironment)) {

        error_log(
            'HotelLux AI environment missing a required service.'
        );

        hotelLuxAIResponse(503, [
            'success' => false,
            'message' => 'AI service is temporarily unavailable.'
        ]);
    }
}

$userType = $aiEnvironment['user_type'];
$userId = (int) $aiEnvironment['user_id'];

if (
    $userType !== $mode ||
    (
        $mode === 'guest' &&
        $userId !== 0
    ) ||
    (
        $mode !== 'guest' &&
        $userId <= 0
    )
) {
    hotelLuxAIResponse(403, [
        'success' => false,
        'message' => 'AI identity verification failed.'
    ]);
}

/**
 * =========================================================
 * GUEST IDENTITY VALIDATION
 * =========================================================
 */

$guestTokenHash = null;

if ($mode === 'guest') {

    $guestTokenHash =
        $aiEnvironment['guest_token_hash'] ?? '';

    if (
        !is_string($guestTokenHash) ||
        !preg_match('/\A[a-f0-9]{64}\z/', $guestTokenHash)
    ) {
        hotelLuxAIResponse(403, [
            'success' => false,
            'message' => 'Guest identity verification failed.'
        ]);
    }

} else {

    $guestTokenHash = null;
}

/**
 * =========================================================
 * IDEMPOTENCY - RESERVE OR REPLAY REQUEST
 * =========================================================
 *
 * This happens before rate limiting.
 *
 * - New request: reserve its UUID.
 * - Completed duplicate: replay cached response.
 * - Processing duplicate: return HTTP 409.
 * - Different payload with same UUID: reject.
 *
 * Ownership is always verified before returning a
 * cached response.
 */

$dedupOwned = false;

if ($requestId !== null) {

    try {

        $insertStmt = $conn->prepare("
            INSERT IGNORE INTO ai_request_dedup (
                request_id,
                user_type,
                user_id,
                guest_token_hash,
                payload_hash,
                status
            )
            VALUES (?, ?, ?, ?, ?, 'processing')
        ");

        if (!$insertStmt) {
            throw new RuntimeException(
                'Unable to reserve AI request.'
            );
        }

        $insertStmt->bind_param(
            'ssiss',
            $requestId,
            $userType,
            $userId,
            $guestTokenHash,
            $payloadHash
        );

        if (!$insertStmt->execute()) {
            $insertStmt->close();

            throw new RuntimeException(
                'Unable to reserve AI request.'
            );
        }

        $reserved = $insertStmt->affected_rows === 1;

        $insertStmt->close();

        if ($reserved) {

            $dedupOwned = true;

        } else {

            /**
             * Existing request ID.
             */

            $selectStmt = $conn->prepare("
                SELECT
                    user_type,
                    user_id,
                    guest_token_hash,
                    payload_hash,
                    status,
                    response_json
                FROM ai_request_dedup
                WHERE request_id = ?
                LIMIT 1
            ");

            if (!$selectStmt) {
                throw new RuntimeException(
                    'Unable to verify AI request.'
                );
            }

            $selectStmt->bind_param('s', $requestId);

            if (!$selectStmt->execute()) {
                $selectStmt->close();

                throw new RuntimeException(
                    'Unable to verify AI request.'
                );
            }

            $existingResult = $selectStmt->get_result();

            $existingRequest = $existingResult
                ? $existingResult->fetch_assoc()
                : null;

            $selectStmt->close();

            if (!$existingRequest) {

                hotelLuxAIResponse(503, [
                    'success' => false,
                    'message' => 'Unable to verify request. Please try again.'
                ]);
            }

            /**
             * Verify identity ownership.
             */

            $sameOwner =
                (string) $existingRequest['user_type'] ===
                    (string) $userType &&
                (int) $existingRequest['user_id'] ===
                    $userId;

            if ($mode === 'guest') {

                $storedGuestHash =
                    $existingRequest['guest_token_hash'] ?? '';

                $sameOwner = $sameOwner &&
                    is_string($storedGuestHash) &&
                    hash_equals(
                        $storedGuestHash,
                        $guestTokenHash
                    );

            } else {

                $sameOwner = $sameOwner &&
                    $existingRequest['guest_token_hash'] === null;
            }

            if (!$sameOwner) {

                hotelLuxAIResponse(409, [
                    'success' => false,
                    'message' => 'Request could not be verified.'
                ]);
            }

            /**
             * Verify that the UUID belongs to the exact
             * same message and conversation.
             *
             * NULL payload hashes from older records are
             * deliberately rejected rather than trusted.
             */

            $storedPayloadHash =
                $existingRequest['payload_hash'] ?? null;

            if (
                !is_string($storedPayloadHash) ||
                !preg_match('/\A[a-f0-9]{64}\z/', $storedPayloadHash) ||
                !hash_equals($storedPayloadHash, $payloadHash)
            ) {
                hotelLuxAIResponse(409, [
                    'success' => false,
                    'code' => 'REQUEST_ID_PAYLOAD_MISMATCH',
                    'message' => 'This request ID has already been used for a different message.'
                ]);
            }

            /**
             * Completed request:
             * Return the original cached response.
             */

            if (
                $existingRequest['status'] === 'completed' &&
                is_string($existingRequest['response_json']) &&
                $existingRequest['response_json'] !== ''
            ) {

                $cachedResponse = json_decode(
                    $existingRequest['response_json'],
                    true
                );

                if (
                    !is_array($cachedResponse) ||
                    ($cachedResponse['success'] ?? false) !== true
                ) {
                    throw new RuntimeException(
                        'Invalid cached AI response.'
                    );
                }

                hotelLuxAIResponse(
                    200,
                    $cachedResponse
                );
            }

            /**
             * Processing request:
             * Do not execute Groq again.
             */

            if ($existingRequest['status'] === 'processing') {

                header('Retry-After: 3');

                hotelLuxAIResponse(409, [
                    'success' => false,
                    'code' => 'REQUEST_ALREADY_PROCESSING',
                    'message' => 'Your message is already being processed. Please wait.'
                ]);
            }

            hotelLuxAIResponse(409, [
                'success' => false,
                'message' => 'This request cannot be processed again.'
            ]);
        }

    } catch (Throwable $exception) {

        error_log(
            'HotelLux AI deduplication failed: ' .
            get_class($exception)
        );

        hotelLuxAIResponse(503, [
            'success' => false,
            'message' => 'Unable to verify your AI request. Please try again.'
        ]);
    }
}

/**
 * =========================================================
 * RATE LIMITING
 * =========================================================
 *
 * Duplicate requests and completed replays have already
 * returned above, so they do not consume another quota.
 *
 * If a new request is rate-limited, release its reservation
 * so the same request ID can be retried later.
 */

$rateLimiter = $aiEnvironment['rate_limiter'];

try {

    if ($mode === 'guest') {

        $rateResult = $rateLimiter->consumeGuest(
            $guestTokenHash,
            hotelLuxAIGetClientIP()
        );

    } else {

        $rateResult = $rateLimiter->consume(
            $userType,
            $userId,
            hotelLuxAIGetClientIP()
        );
    }

    $allowed = is_array($rateResult)
        ? (
            $rateResult['allowed'] ??
            $rateResult['success'] ??
            false
        )
        : false;

    if ($allowed !== true) {

        if ($dedupOwned && $requestId !== null) {

            try {
                hotelLuxAIReleaseDedup(
                    $conn,
                    $requestId
                );

                $dedupOwned = false;

            } catch (Throwable $releaseException) {

                error_log(
                    'HotelLux AI rate-limit reservation release failed.'
                );
            }
        }

        $retryAfter = is_array($rateResult)
            ? (int) ($rateResult['retry_after'] ?? 60)
            : 60;

        hotelLuxAIResponse(429, [
            'success' => false,
            'message' => 'AI request limit reached. Please try again shortly.',
            'retry_after' => max(1, min($retryAfter, 3600))
        ]);
    }

} catch (Throwable $exception) {

    if ($dedupOwned && $requestId !== null) {

        try {
            hotelLuxAIReleaseDedup(
                $conn,
                $requestId
            );

            $dedupOwned = false;

        } catch (Throwable $releaseException) {

            error_log(
                'HotelLux AI rate-limit reservation release failed.'
            );
        }
    }

    error_log(
        'HotelLux AI rate limiter failed: ' .
        get_class($exception)
    );

    hotelLuxAIResponse(503, [
        'success' => false,
        'message' => 'AI service is temporarily unavailable.'
    ]);
}

/**
 * =========================================================
 * AI REQUEST
 * =========================================================
 */

$aiClient = $aiEnvironment['ai_client'];
$usageLogger = $aiEnvironment['usage_logger'];

$aiCallCompleted = false;

try {

    $result = $aiClient->sendMessage(
        $message,
        $conversationId
    );

    if (!is_array($result)) {
        throw new RuntimeException('Invalid AI response.');
    }

    $savedConversationId = (int) (
        $result['conversation_id'] ?? 0
    );

    $assistantMessageId = $result['assistant_message_id'] ?? null;

    $assistantMessage = $result['assistant_message'] ?? '';

    $modelName = $result['model'] ?? null;

    $usage = $result['usage'] ?? [];

    if (!is_array($usage)) {
        $usage = [];
    }

    $promptTokens = isset($usage['prompt_tokens'])
        ? max(0, (int) $usage['prompt_tokens'])
        : null;

    $completionTokens = isset($usage['completion_tokens'])
        ? max(0, (int) $usage['completion_tokens'])
        : null;

    if (
        $savedConversationId <= 0 ||
        !is_string($assistantMessage) ||
        trim($assistantMessage) === ''
    ) {
        throw new RuntimeException('Incomplete AI response.');
    }

    $aiCallCompleted = true;

    /**
     * Prepare the exact response to return and cache.
     */

    $responseData = [
        'success' => true,
        'mode' => $mode,
        'conversation_id' => $savedConversationId,
        'message_id' => $assistantMessageId,
        'message' => $assistantMessage,
        'model' => is_string($modelName) ? $modelName : null,
        'usage' => [
            'prompt_tokens' => $promptTokens,
            'completion_tokens' => $completionTokens
        ]
    ];

    /**
     * Save cached response before sending it.
     *
     * If this fails, keep the request in processing
     * state rather than allowing a duplicate AI call.
     */

    if ($dedupOwned && $requestId !== null) {

        $responseJson = json_encode(
            $responseData,
            JSON_UNESCAPED_UNICODE |
            JSON_INVALID_UTF8_SUBSTITUTE |
            JSON_THROW_ON_ERROR
        );

        $cacheSaved = hotelLuxAICompleteDedup(
            $conn,
            $requestId,
            $responseJson
        );

        if (!$cacheSaved) {
            throw new RuntimeException(
                'Unable to cache completed AI response.'
            );
        }

        $dedupOwned = false;
    }

    /**
     * Usage logging must not invalidate a successful response.
     */

    try {

        $usageLogger->logSuccess(
            $userType,
            $userId,
            $savedConversationId,
            is_string($modelName) ? $modelName : null,
            $promptTokens,
            $completionTokens
        );

    } catch (Throwable $logException) {

        error_log(
            'HotelLux AI usage logging failed: ' .
            get_class($logException)
        );
    }

    hotelLuxAIResponse(200, $responseData);

} catch (InvalidArgumentException $exception) {

    /**
     * Release a request only if AI processing did not
     * complete. This allows the same request ID to retry.
     */

    if (
        $dedupOwned &&
        $requestId !== null &&
        !$aiCallCompleted
    ) {
        try {
            hotelLuxAIReleaseDedup($conn, $requestId);
        } catch (Throwable $releaseException) {
            error_log(
                'HotelLux AI request release failed.'
            );
        }
    }

    try {

        $usageLogger->logFailure(
            $userType,
            $userId,
            $conversationId > 0 ? $conversationId : null,
            null,
            'validation_error'
        );

    } catch (Throwable $logException) {

        error_log(
            'HotelLux AI failure logging failed.'
        );
    }

    hotelLuxAIResponse(422, [
        'success' => false,
        'message' => 'The message could not be processed.'
    ]);

} catch (Throwable $exception) {

    /**
     * If AI processing did not complete, remove the
     * reservation so the same request can be retried.
     *
     * If AI processing completed but caching failed,
     * keep the processing record to prevent duplicate
     * execution of an already completed AI operation.
     */

    if (
        $dedupOwned &&
        $requestId !== null &&
        !$aiCallCompleted
    ) {
        try {
            hotelLuxAIReleaseDedup($conn, $requestId);
        } catch (Throwable $releaseException) {
            error_log(
                'HotelLux AI request release failed.'
            );
        }
    }

    try {

        $usageLogger->logFailure(
            $userType,
            $userId,
            $conversationId > 0 ? $conversationId : null,
            null,
            'provider_error'
        );

    } catch (Throwable $logException) {

        error_log(
            'HotelLux AI failure logging failed.'
        );
    }

    error_log(
        'HotelLux AI request failed: ' .
        get_class($exception)
    );

    hotelLuxAIResponse(502, [
        'success' => false,
        'message' => 'HotelLux AI could not process your request. Please try again.'
    ]);
}
