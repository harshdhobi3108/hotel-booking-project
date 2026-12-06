<?php

declare(strict_types=1);

/**
 * =========================================================
 * HOTEL LUX - AI CONVERSATION HISTORY API
 * =========================================================
 *
 * Supports:
 * - Guest conversation history
 * - Customer conversation history
 * - Staff conversation history
 * - Automatic session-based mode detection
 * - Conversation message counts
 * - Selected conversation messages
 * - Secure conversation ownership verification
 *
 * =========================================================
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');

/**
 * =========================================================
 * JSON RESPONSE
 * =========================================================
 */

function hotelLuxHistoryResponse(
    int $statusCode,
    array $data
): void {

    http_response_code($statusCode);

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES |
        JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

/**
 * =========================================================
 * REQUEST METHOD
 * =========================================================
 */

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {

    header('Allow: GET');

    hotelLuxHistoryResponse(405, [
        'success' => false,
        'error' => 'method_not_allowed',
        'message' => 'Only GET requests are allowed.'
    ]);
}

/**
 * =========================================================
 * APPLICATION INITIALIZATION
 * =========================================================
 */

try {

    $projectRoot = dirname(__DIR__, 2);

    /*
     * Load database configuration first.
     */

    require_once $projectRoot . '/includes/config.php';

    if (!isset($conn) || !($conn instanceof mysqli)) {
        throw new RuntimeException(
            'Database connection unavailable.'
        );
    }

    /*
     * Session must be active.
     */

    if (session_status() !== PHP_SESSION_ACTIVE) {
        throw new RuntimeException(
            'Session is not active.'
        );
    }

    /*
     * Load AI classes and guest identity helper.
     */

    require_once dirname(__DIR__) . '/bootstrap.php';

    /**
     * =====================================================
     * SESSION MODE DETECTION
     * =====================================================
     *
     * Priority:
     * 1. Staff
     * 2. Customer
     * 3. Guest
     *
     * Authenticated identity is always determined
     * from the server-side PHP session.
     */

    $userType = '';
    $userId = 0;
    $staffRole = null;
    $guestTokenHash = null;

    /**
     * =====================================================
     * STAFF SESSION
     * =====================================================
     */

    if (
        !empty($_SESSION['admin_id']) &&
        !empty($_SESSION['admin_role'])
    ) {

        $staffId = filter_var(
            $_SESSION['admin_id'],
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1
                ]
            ]
        );

        $staffRoleValue = $_SESSION['admin_role'];

        if ($staffId === false) {

            hotelLuxHistoryResponse(401, [
                'success' => false,
                'error' => 'invalid_staff_session',
                'message' => 'Staff session is invalid.'
            ]);
        }

        if (
            !is_string($staffRoleValue) ||
            trim($staffRoleValue) === ''
        ) {

            hotelLuxHistoryResponse(403, [
                'success' => false,
                'error' => 'staff_role_missing',
                'message' => 'Staff role could not be verified.'
            ]);
        }

        /*
         * IMPORTANT:
         *
         * Load the central staff authentication/RBAC file.
         *
         * Without this include, hotelLuxCanAccess()
         * may not exist and staff history requests
         * will incorrectly return 403.
         */

        require_once $projectRoot . '/admin/includes/auth_check.php';

        if (!function_exists('hotelLuxCanAccess')) {

            hotelLuxHistoryResponse(403, [
                'success' => false,
                'error' => 'rbac_unavailable',
                'message' => 'Staff permissions could not be verified.'
            ]);
        }

        /*
         * Verify AI Assist permission.
         */

        if (!hotelLuxCanAccess('ai_assist')) {

            hotelLuxHistoryResponse(403, [
                'success' => false,
                'error' => 'permission_denied',
                'message' => 'You do not have permission to access AI history.'
            ]);
        }

        $userType = 'staff';
        $userId = (int) $staffId;
        $staffRole = trim($staffRoleValue);
    }

    /**
     * =====================================================
     * CUSTOMER SESSION
     * =====================================================
     */

    elseif (!empty($_SESSION['user_id'])) {

        $customerId = filter_var(
            $_SESSION['user_id'],
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1
                ]
            ]
        );

        if ($customerId === false) {

            hotelLuxHistoryResponse(401, [
                'success' => false,
                'error' => 'invalid_customer_session',
                'message' => 'Customer session is invalid.'
            ]);
        }

        $userType = 'customer';
        $userId = (int) $customerId;
    }

    /**
     * =====================================================
     * GUEST SESSION
     * =====================================================
     */

    else {

        /*
         * Guest identity is generated and stored
         * server-side. Never accept a guest token
         * from the client.
         */

        $guestTokenHash = hotelLuxAIGetGuestTokenHash();

        if (
            !is_string($guestTokenHash) ||
            !preg_match('/\A[a-f0-9]{64}\z/', $guestTokenHash)
        ) {

            hotelLuxHistoryResponse(401, [
                'success' => false,
                'error' => 'invalid_guest_session',
                'message' => 'Guest session is invalid.'
            ]);
        }

        $userType = 'guest';
        $userId = 0;
    }

    /**
     * =====================================================
     * INITIALIZE CONVERSATION MANAGER
     * =====================================================
     */

    $conversationManager = new ConversationManager(
        $conn,
        $userType,
        $userId,
        $staffRole,
        $guestTokenHash
    );

    /**
     * =====================================================
     * LOAD SELECTED CONVERSATION
     * =====================================================
     */

    if (isset($_GET['conversation_id'])) {

        $conversationId = filter_var(
            $_GET['conversation_id'],
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1
                ]
            ]
        );

        if ($conversationId === false) {

            hotelLuxHistoryResponse(400, [
                'success' => false,
                'error' => 'invalid_conversation_id',
                'message' => 'A valid conversation ID is required.'
            ]);
        }

        /*
         * Verify ownership before retrieving messages.
         */

        if (
            !$conversationManager->ownsConversation(
                (int) $conversationId
            )
        ) {

            hotelLuxHistoryResponse(404, [
                'success' => false,
                'error' => 'conversation_not_found',
                'message' => 'Conversation not found.'
            ]);
        }

        /*
         * Retrieve stored messages.
         */

        $messages = $conversationManager->getHistory(
            (int) $conversationId
        );

        $safeMessages = [];

        foreach ($messages as $message) {

            if (!is_array($message)) {
                continue;
            }

            $role = $message['role'] ?? '';
            $content = $message['content'] ?? '';

            if (
                !is_string($role) ||
                !in_array($role, ['user', 'assistant'], true) ||
                !is_string($content)
            ) {
                continue;
            }

            $safeMessages[] = [
                'id' => isset($message['id'])
                    ? (int) $message['id']
                    : null,

                'role' => $role,

                'content' => $content,

                'created_at' => isset($message['created_at'])
                    ? (string) $message['created_at']
                    : null
            ];
        }

        hotelLuxHistoryResponse(200, [
            'success' => true,
            'mode' => $userType,
            'conversation_id' => (int) $conversationId,
            'messages' => $safeMessages,
            'total_messages' => count($safeMessages)
        ]);
    }

    /**
     * =====================================================
     * LOAD CONVERSATION LIST
     * =====================================================
     */

    $conversations = $conversationManager->getConversations(50);

    $safeConversations = [];

    foreach ($conversations as $conversation) {

        if (!is_array($conversation)) {
            continue;
        }

        $safeConversations[] = [
            'id' => isset($conversation['id'])
                ? (int) $conversation['id']
                : null,

            'conversation_code' => isset($conversation['conversation_code'])
                ? (string) $conversation['conversation_code']
                : null,

            'title' => isset($conversation['title'])
                ? (string) $conversation['title']
                : 'New Conversation',

            'status' => isset($conversation['status'])
                ? (string) $conversation['status']
                : 'active',

            'created_at' => isset($conversation['created_at'])
                ? (string) $conversation['created_at']
                : null,

            'updated_at' => isset($conversation['updated_at'])
                ? (string) $conversation['updated_at']
                : null,

            'message_count' => isset($conversation['message_count'])
                ? (int) $conversation['message_count']
                : 0
        ];
    }

    hotelLuxHistoryResponse(200, [
        'success' => true,
        'mode' => $userType,
        'conversations' => $safeConversations,
        'total_conversations' => count($safeConversations)
    ]);

} catch (Throwable $exception) {

    error_log(
        '[HotelLux AI History API] ' .
        $exception->getMessage()
    );

    hotelLuxHistoryResponse(500, [
        'success' => false,
        'error' => 'internal_server_error',
        'message' => 'Unable to load conversation history right now.'
    ]);
}
