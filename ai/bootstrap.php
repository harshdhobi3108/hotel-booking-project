<?php

declare(strict_types=1);

/**
 * =========================================================
 * HOTEL LUX - AI ASSIST BOOTSTRAP
 * =========================================================
 *
 * Central initialization for HotelLux AI.
 *
 * Supported:
 * - Guest AI
 * - Customer AI
 * - Staff AI
 *
 * Security:
 * - Active session requirement
 * - Server-side guest identity
 * - Customer identity verification
 * - Staff identity and RBAC verification
 * - Separate conversation ownership
 */

if (session_status() !== PHP_SESSION_ACTIVE) {
    throw new RuntimeException(
        'Start the PHP session before loading AI bootstrap.'
    );
}

/**
 * =========================================================
 * LOAD CORE COMPONENTS
 * =========================================================
 */

require_once __DIR__ . '/core/GroqClient.php';
require_once __DIR__ . '/core/PermissionManager.php';
require_once __DIR__ . '/core/ConversationManager.php';
require_once __DIR__ . '/core/ContextBuilder.php';
require_once __DIR__ . '/core/RateLimiter.php';
require_once __DIR__ . '/core/PromptBuilder.php';
require_once __DIR__ . '/core/UsageLogger.php';
require_once __DIR__ . '/core/AIClient.php';

/**
 * =========================================================
 * DATABASE VALIDATION
 * =========================================================
 */

function hotelLuxAIValidateConnection(mysqli $conn): void
{
    if (
        $conn->connect_errno ||
        !$conn->thread_id
    ) {
        throw new RuntimeException(
            'HotelLux AI database connection is unavailable.'
        );
    }
}

/**
 * =========================================================
 * CREATE CENTRAL AI CLIENT
 * =========================================================
 */

function hotelLuxAICreateClient(
    ConversationManager $conversationManager,
    ContextBuilder $contextBuilder,
    string $userType,
    ?PermissionManager $permissionManager = null
): AIClient {

    $allowedTypes = [
        'guest',
        'customer',
        'staff'
    ];

    if (!in_array($userType, $allowedTypes, true)) {
        throw new InvalidArgumentException(
            'Invalid HotelLux AI user type.'
        );
    }

    $groqClient = new GroqClient();

    $promptBuilder = new PromptBuilder('HotelLux');

    return new AIClient(
        $groqClient,
        $conversationManager,
        $contextBuilder,
        $promptBuilder,
        $userType,
        $permissionManager
    );
}

/**
 * =========================================================
 * GUEST SESSION IDENTITY
 * =========================================================
 */

function hotelLuxAIGetGuestTokenHash(): string
{
    $sessionKey = 'hotellux_ai_guest_token';

    $guestToken = $_SESSION[$sessionKey] ?? null;

    if (
        !is_string($guestToken) ||
        !preg_match('/\A[a-f0-9]{64}\z/', $guestToken)
    ) {

        $guestToken = bin2hex(random_bytes(32));

        $_SESSION[$sessionKey] = $guestToken;
    }

    return hash('sha256', $guestToken);
}

/**
 * =========================================================
 * INITIALIZE GUEST AI
 * =========================================================
 */

function hotelLuxCreateGuestAI(mysqli $conn): array
{
    hotelLuxAIValidateConnection($conn);

    $guestTokenHash = hotelLuxAIGetGuestTokenHash();

    $conversationManager = new ConversationManager(
        $conn,
        'guest',
        0,
        null,
        $guestTokenHash
    );

    $contextBuilder = new ContextBuilder(
        $conn,
        'guest',
        0
    );

    $aiClient = hotelLuxAICreateClient(
        $conversationManager,
        $contextBuilder,
        'guest'
    );

    return [
        'user_type' => 'guest',
        'user_id' => 0,
        'guest_token_hash' => $guestTokenHash,

        'ai_client' => $aiClient,
        'conversation_manager' => $conversationManager,
        'context_builder' => $contextBuilder,
        'permission_manager' => null,

        'rate_limiter' => new RateLimiter($conn),
        'usage_logger' => new UsageLogger($conn)
    ];
}

/**
 * =========================================================
 * INITIALIZE CUSTOMER AI
 * =========================================================
 */

function hotelLuxCreateCustomerAI(mysqli $conn): array
{
    hotelLuxAIValidateConnection($conn);

    $userId = (int) ($_SESSION['user_id'] ?? 0);

    if ($userId <= 0) {
        throw new RuntimeException(
            'Customer authentication required.'
        );
    }

    $stmt = $conn->prepare("
        SELECT id
        FROM users
        WHERE id = ?
        LIMIT 1
    ");

    if (!$stmt) {
        throw new RuntimeException(
            'Unable to verify customer account.'
        );
    }

    $stmt->bind_param('i', $userId);

    if (!$stmt->execute()) {
        $stmt->close();

        throw new RuntimeException(
            'Customer account verification failed.'
        );
    }

    $result = $stmt->get_result();

    $customer = $result
        ? $result->fetch_assoc()
        : null;

    $stmt->close();

    if (!$customer) {
        throw new RuntimeException(
            'Customer account not found.'
        );
    }

    $conversationManager = new ConversationManager(
        $conn,
        'customer',
        $userId
    );

    $contextBuilder = new ContextBuilder(
        $conn,
        'customer',
        $userId
    );

    $aiClient = hotelLuxAICreateClient(
        $conversationManager,
        $contextBuilder,
        'customer'
    );

    return [
        'user_type' => 'customer',
        'user_id' => $userId,

        'ai_client' => $aiClient,
        'conversation_manager' => $conversationManager,
        'context_builder' => $contextBuilder,
        'permission_manager' => null,

        'rate_limiter' => new RateLimiter($conn),
        'usage_logger' => new UsageLogger($conn)
    ];
}

/**
 * =========================================================
 * INITIALIZE STAFF AI
 * =========================================================
 */

function hotelLuxCreateStaffAI(mysqli $conn): array
{
    hotelLuxAIValidateConnection($conn);

    if (
        empty($_SESSION['admin_id']) ||
        empty($_SESSION['admin_email']) ||
        empty($_SESSION['admin_role'])
    ) {
        throw new RuntimeException(
            'Staff authentication required.'
        );
    }

    if (
        !function_exists('hotelLuxCanAccess') ||
        !hotelLuxCanAccess('ai_assist')
    ) {
        throw new RuntimeException(
            'You do not have permission to use HotelLux AI Assist.'
        );
    }

    $staffId = (int) $_SESSION['admin_id'];
    $staffRole = (string) $_SESSION['admin_role'];

    if ($staffId <= 0) {
        throw new RuntimeException(
            'Invalid staff session.'
        );
    }

    $allowedRoles = [
        'admin',
        'manager',
        'receptionist',
        'housekeeping',
        'accountant'
    ];

    if (!in_array($staffRole, $allowedRoles, true)) {
        throw new RuntimeException(
            'Invalid staff role.'
        );
    }

    $permissionManager = new PermissionManager();

    if (
        $permissionManager->getStaffId() !== $staffId ||
        $permissionManager->getRole() !== $staffRole
    ) {
        throw new RuntimeException(
            'Staff permission verification failed.'
        );
    }

    $conversationManager = new ConversationManager(
        $conn,
        'staff',
        $staffId,
        $staffRole
    );

    $contextBuilder = new ContextBuilder(
        $conn,
        'staff',
        $staffId,
        $permissionManager
    );

    $aiClient = hotelLuxAICreateClient(
        $conversationManager,
        $contextBuilder,
        'staff',
        $permissionManager
    );

    return [
        'user_type' => 'staff',
        'user_id' => $staffId,
        'staff_role' => $staffRole,

        'ai_client' => $aiClient,
        'conversation_manager' => $conversationManager,
        'context_builder' => $contextBuilder,
        'permission_manager' => $permissionManager,

        'rate_limiter' => new RateLimiter($conn),
        'usage_logger' => new UsageLogger($conn)
    ];
}
