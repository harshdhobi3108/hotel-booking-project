<?php

declare(strict_types=1);

/**
 * =========================================================
 * HOTEL LUX - AI CONVERSATION MANAGER
 * =========================================================
 *
 * Secure conversation and message management.
 *
 * Supports:
 * - Anonymous guest conversations
 * - Authenticated customer conversations
 * - RBAC-protected staff conversations
 * - Strict conversation ownership
 * - Owner-scoped message history
 * - Account-specific message visibility
 * - Accurate visible message counts
 * - Conversation archiving
 * - Request-ID idempotency
 * - Duplicate message prevention
 *
 * SECURITY:
 * - Guest conversations are isolated by guest token hash.
 * - Customer conversations are isolated by customer ID.
 * - Staff conversations are isolated by staff ID and role.
 * - Guest/customer history excludes assistant messages.
 * - Staff can retrieve their own complete conversation history.
 * - Assistant messages require server-side authorization.
 */

final class ConversationManager
{
    private mysqli $conn;
    private string $userType;
    private int $userId;
    private ?string $staffRole;
    private ?string $guestTokenHash;

    /**
     * =====================================================
     * CONSTRUCTOR
     * =====================================================
     */

    public function __construct(
        mysqli $conn,
        string $userType,
        int $userId,
        ?string $staffRole = null,
        ?string $guestTokenHash = null
    ) {
        if (!in_array($userType, ['guest', 'customer', 'staff'], true)) {
            throw new InvalidArgumentException(
                'Invalid AI account type.'
            );
        }

        if ($userType === 'guest') {

            if (
                $userId !== 0 ||
                $staffRole !== null ||
                !is_string($guestTokenHash) ||
                !preg_match('/\A[a-f0-9]{64}\z/', $guestTokenHash)
            ) {
                throw new InvalidArgumentException(
                    'Invalid guest identity.'
                );
            }

            $this->guestTokenHash = $guestTokenHash;
            $this->staffRole = null;

        } else {

            if ($userId <= 0 || $guestTokenHash !== null) {
                throw new InvalidArgumentException(
                    'Invalid account identity.'
                );
            }

            $this->guestTokenHash = null;

            if ($userType === 'staff') {

                if (session_status() !== PHP_SESSION_ACTIVE) {
                    throw new RuntimeException(
                        'Staff session is not active.'
                    );
                }

                $sessionId = (int) ($_SESSION['admin_id'] ?? 0);

                $sessionRole = (string) (
                    $_SESSION['admin_role'] ?? ''
                );

                if (
                    $sessionId !== $userId ||
                    $staffRole === null ||
                    $staffRole === '' ||
                    !hash_equals($sessionRole, $staffRole)
                ) {
                    throw new RuntimeException(
                        'Staff identity verification failed.'
                    );
                }

                $this->staffRole = $staffRole;

            } else {

                if ($staffRole !== null) {
                    throw new InvalidArgumentException(
                        'Invalid customer identity.'
                    );
                }

                $this->staffRole = null;
            }
        }

        $this->conn = $conn;
        $this->userType = $userType;
        $this->userId = $userId;
    }

    /**
     * =====================================================
     * OWNER SQL HELPERS
     * =====================================================
     */

    private function ownerCondition(string $alias = ''): string
    {
        $prefix = $alias !== '' ? $alias . '.' : '';

        if ($this->userType === 'guest') {

            return "
                {$prefix}user_type = 'guest'
                AND {$prefix}user_id = 0
                AND {$prefix}guest_token_hash = ?
                AND {$prefix}staff_role IS NULL
            ";
        }

        if ($this->userType === 'staff') {

            return "
                {$prefix}user_type = 'staff'
                AND {$prefix}user_id = ?
                AND {$prefix}staff_role = ?
                AND {$prefix}guest_token_hash IS NULL
            ";
        }

        return "
            {$prefix}user_type = 'customer'
            AND {$prefix}user_id = ?
            AND {$prefix}guest_token_hash IS NULL
            AND {$prefix}staff_role IS NULL
        ";
    }

    /**
     * =====================================================
     * MESSAGE VISIBILITY HELPER
     * =====================================================
     *
     * Staff:
     * - Can retrieve user and assistant messages.
     *
     * Guest / Customer:
     * - Can retrieve only user messages.
     *
     * This is enforced directly in SQL so that every
     * endpoint using getHistory() receives filtered data.
     */

    private function historyVisibilityCondition(
        string $alias = 'm'
    ): string {

        $prefix = $alias !== '' ? $alias . '.' : '';

        if ($this->userType === 'staff') {
            return '1 = 1';
        }

        return "{$prefix}sender = 'user'";
    }

    private function ownerTypes(): string
    {
        if ($this->userType === 'guest') {
            return 's';
        }

        return $this->userType === 'staff' ? 'is' : 'i';
    }

    private function ownerValues(): array
    {
        if ($this->userType === 'guest') {
            return [$this->guestTokenHash];
        }

        if ($this->userType === 'staff') {
            return [$this->userId, $this->staffRole];
        }

        return [$this->userId];
    }

    /**
     * =====================================================
     * DATABASE PARAMETER BINDING
     * =====================================================
     */

    private function bindValues(
        mysqli_stmt $stmt,
        string $types,
        array $values
    ): void {

        if (strlen($types) !== count($values)) {
            throw new LogicException(
                'Database parameter count mismatch.'
            );
        }

        $params = [$types];

        foreach ($values as $key => $value) {
            $params[] = &$values[$key];
        }

        if (!call_user_func_array(
            [$stmt, 'bind_param'],
            $params
        )) {
            throw new RuntimeException(
                'Unable to bind database parameters.'
            );
        }
    }

    /**
     * =====================================================
     * DATABASE STATEMENT PREPARATION
     * =====================================================
     */

    private function prepare(
        string $sql,
        string $error
    ): mysqli_stmt {

        $stmt = $this->conn->prepare($sql);

        if (!$stmt) {
            throw new RuntimeException($error);
        }

        return $stmt;
    }

    private function executeStatement(
        mysqli_stmt $stmt,
        string $error
    ): void {

        if (!$stmt->execute()) {

            $stmt->close();

            throw new RuntimeException($error);
        }
    }

    /**
     * =====================================================
     * REQUEST ID VALIDATION
     * =====================================================
     */

    private function validateRequestId(
        string $requestId
    ): string {

        $requestId = strtolower(trim($requestId));

        if (!preg_match(
            '/\A[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/',
            $requestId
        )) {
            throw new InvalidArgumentException(
                'Invalid request ID.'
            );
        }

        return $requestId;
    }

    /**
     * =====================================================
     * CREATE CONVERSATION
     * =====================================================
     */

    public function createConversation(
        string $title = 'New Conversation'
    ): int {

        $title = trim($title);

        if ($title === '') {
            $title = 'New Conversation';
        }

        $title = mb_substr($title, 0, 200);

        $conversationCode = 'HLX-AI-' .
            strtoupper(bin2hex(random_bytes(8)));

        $stmt = $this->prepare(
            "
            INSERT INTO ai_conversations (
                conversation_code,
                user_type,
                user_id,
                guest_token_hash,
                staff_role,
                title,
                status
            ) VALUES (?, ?, ?, ?, ?, ?, 'active')
            ",
            'Unable to prepare conversation creation.'
        );

        $stmt->bind_param(
            'ssisss',
            $conversationCode,
            $this->userType,
            $this->userId,
            $this->guestTokenHash,
            $this->staffRole,
            $title
        );

        $this->executeStatement(
            $stmt,
            'Unable to create AI conversation.'
        );

        $id = (int) $stmt->insert_id;

        $stmt->close();

        if ($id <= 0) {
            throw new RuntimeException(
                'Invalid conversation ID returned.'
            );
        }

        return $id;
    }

    /**
     * =====================================================
     * VERIFY CONVERSATION OWNERSHIP
     * =====================================================
     */

    public function ownsConversation(
        int $conversationId
    ): bool {

        if ($conversationId <= 0) {
            return false;
        }

        $stmt = $this->prepare(
            "
            SELECT id
            FROM ai_conversations
            WHERE id = ?
              AND {$this->ownerCondition()}
              AND status = 'active'
            LIMIT 1
            ",
            'Unable to prepare conversation ownership check.'
        );

        $this->bindValues(
            $stmt,
            'i' . $this->ownerTypes(),
            array_merge(
                [$conversationId],
                $this->ownerValues()
            )
        );

        $this->executeStatement(
            $stmt,
            'Conversation verification failed.'
        );

        $result = $stmt->get_result();

        $exists = $result && $result->num_rows === 1;

        $stmt->close();

        return $exists;
    }

    /**
     * =====================================================
     * GET CONVERSATION
     * =====================================================
     */

    public function getConversation(
        int $conversationId
    ): ?array {

        if ($conversationId <= 0) {
            return null;
        }

        $stmt = $this->prepare(
            "
            SELECT
                id,
                conversation_code,
                user_type,
                user_id,
                staff_role,
                title,
                status,
                created_at,
                updated_at
            FROM ai_conversations
            WHERE id = ?
              AND {$this->ownerCondition()}
            LIMIT 1
            ",
            'Unable to prepare conversation lookup.'
        );

        $this->bindValues(
            $stmt,
            'i' . $this->ownerTypes(),
            array_merge(
                [$conversationId],
                $this->ownerValues()
            )
        );

        $this->executeStatement(
            $stmt,
            'Unable to retrieve conversation.'
        );

        $result = $stmt->get_result();

        $conversation = $result
            ? $result->fetch_assoc()
            : null;

        $stmt->close();

        return $conversation ?: null;
    }

    /**
     * =====================================================
     * FIND MESSAGE BY REQUEST ID
     * =====================================================
     */

    public function findMessageByRequestId(
        string $requestId,
        string $sender
    ): ?array {

        $requestId = $this->validateRequestId($requestId);

        if (!in_array(
            $sender,
            ['user', 'assistant'],
            true
        )) {
            throw new InvalidArgumentException(
                'Invalid message sender.'
            );
        }

        $stmt = $this->prepare(
            "
            SELECT
                m.id,
                m.request_id,
                m.conversation_id,
                m.sender,
                m.sender AS role,
                m.message_type,
                m.message_content,
                m.message_content AS content,
                m.model_name,
                m.prompt_tokens,
                m.completion_tokens,
                m.created_at
            FROM ai_messages m
            INNER JOIN ai_conversations c
                ON c.id = m.conversation_id
            WHERE m.request_id = ?
              AND m.sender = ?
              AND {$this->ownerCondition('c')}
            LIMIT 1
            ",
            'Unable to prepare request message lookup.'
        );

        $this->bindValues(
            $stmt,
            'ss' . $this->ownerTypes(),
            array_merge(
                [$requestId, $sender],
                $this->ownerValues()
            )
        );

        $this->executeStatement(
            $stmt,
            'Unable to retrieve request message.'
        );

        $result = $stmt->get_result();

        $message = $result
            ? $result->fetch_assoc()
            : null;

        $stmt->close();

        return $message ?: null;
    }

    /**
     * =====================================================
     * ADD MESSAGE
     * =====================================================
     */

    public function addMessage(
        int $conversationId,
        string $sender,
        string $content,
        string $messageType = 'text',
        ?string $modelName = null,
        int $promptTokens = 0,
        int $completionTokens = 0
    ): int {

        return $this->insertMessage(
            $conversationId,
            $sender,
            $content,
            $messageType,
            $modelName,
            $promptTokens,
            $completionTokens,
            null
        );
    }

    /**
     * =====================================================
     * ADD MESSAGE WITH REQUEST ID
     * =====================================================
     */

    public function addMessageWithRequestId(
        int $conversationId,
        string $sender,
        string $content,
        string $requestId,
        string $messageType = 'text',
        ?string $modelName = null,
        int $promptTokens = 0,
        int $completionTokens = 0
    ): int {

        $requestId = $this->validateRequestId($requestId);

        return $this->insertMessage(
            $conversationId,
            $sender,
            $content,
            $messageType,
            $modelName,
            $promptTokens,
            $completionTokens,
            $requestId
        );
    }

    /**
     * =====================================================
     * INTERNAL MESSAGE INSERTION
     * =====================================================
     */

    private function insertMessage(
        int $conversationId,
        string $sender,
        string $content,
        string $messageType,
        ?string $modelName,
        int $promptTokens,
        int $completionTokens,
        ?string $requestId
    ): int {

        if (!$this->ownsConversation($conversationId)) {
            throw new RuntimeException(
                'Conversation not found or access denied.'
            );
        }

        if (!in_array(
            $sender,
            ['user', 'assistant'],
            true
        )) {
            throw new InvalidArgumentException(
                'Invalid message sender.'
            );
        }

        if (
            $sender === 'assistant' &&
            !defined('HOTELLUX_AI_SERVER_REQUEST')
        ) {
            throw new RuntimeException(
                'Assistant messages must be generated by the AI server.'
            );
        }

        $content = trim($content);

        if ($content === '') {
            throw new InvalidArgumentException(
                'Message content cannot be empty.'
            );
        }

        if (mb_strlen($content) > 20000) {
            throw new InvalidArgumentException(
                'Message exceeds the maximum allowed length.'
            );
        }

        if (!preg_match(
            '/\A[a-zA-Z0-9_-]{1,30}\z/',
            $messageType
        )) {
            throw new InvalidArgumentException(
                'Invalid message type.'
            );
        }

        $promptTokens = max(0, $promptTokens);
        $completionTokens = max(0, $completionTokens);

        if ($requestId === null) {

            $stmt = $this->prepare(
                "
                INSERT INTO ai_messages (
                    conversation_id,
                    sender,
                    message_type,
                    message_content,
                    model_name,
                    prompt_tokens,
                    completion_tokens
                ) VALUES (?, ?, ?, ?, ?, ?, ?)
                ",
                'Unable to prepare message insertion.'
            );

            $stmt->bind_param(
                'issssii',
                $conversationId,
                $sender,
                $messageType,
                $content,
                $modelName,
                $promptTokens,
                $completionTokens
            );

        } else {

            $stmt = $this->prepare(
                "
                INSERT INTO ai_messages (
                    conversation_id,
                    request_id,
                    sender,
                    message_type,
                    message_content,
                    model_name,
                    prompt_tokens,
                    completion_tokens
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    id = LAST_INSERT_ID(id)
                ",
                'Unable to prepare idempotent message insertion.'
            );

            $stmt->bind_param(
                'isssssii',
                $conversationId,
                $requestId,
                $sender,
                $messageType,
                $content,
                $modelName,
                $promptTokens,
                $completionTokens
            );
        }

        $this->executeStatement(
            $stmt,
            'Unable to save AI message: ' . $stmt->error
        );

        $messageId = (int) $stmt->insert_id;
        $affectedRows = $stmt->affected_rows;

        $stmt->close();

        /*
         * Verify request-ID ownership and content.
         */

        if ($requestId !== null) {

            $existing = $this->findMessageByRequestId(
                $requestId,
                $sender
            );

            if ($existing === null) {
                throw new RuntimeException(
                    'Unable to verify saved request message.'
                );
            }

            if (
                (int) $existing['conversation_id'] !== $conversationId
            ) {
                throw new RuntimeException(
                    'Request ID is already associated with another conversation.'
                );
            }

            if (
                !hash_equals(
                    (string) $existing['content'],
                    $content
                )
            ) {
                throw new RuntimeException(
                    'Request ID is already associated with different message content.'
                );
            }

            $messageId = (int) $existing['id'];
        }

        /*
         * Update conversation activity only for a new row.
         */

        if ($affectedRows === 1) {

            $update = $this->prepare(
                "
                UPDATE ai_conversations
                SET updated_at = CURRENT_TIMESTAMP
                WHERE id = ?
                  AND {$this->ownerCondition()}
                  AND status = 'active'
                ",
                'Unable to prepare conversation timestamp update.'
            );

            $this->bindValues(
                $update,
                'i' . $this->ownerTypes(),
                array_merge(
                    [$conversationId],
                    $this->ownerValues()
                )
            );

            $this->executeStatement(
                $update,
                'Message saved, but conversation timestamp update failed.'
            );

            $update->close();
        }

        return $messageId;
    }

    /**
     * =====================================================
     * GET MESSAGE HISTORY
     * =====================================================
     *
     * Staff:
     * - User and assistant messages.
     *
     * Guest / Customer:
     * - User messages only.
     *
     * The visibility condition is applied in SQL.
     */

    public function getHistory(
        int $conversationId,
        int $limit = 30
    ): array {

        if ($conversationId <= 0) {
            throw new RuntimeException(
                'Invalid conversation ID.'
            );
        }

        $limit = max(1, min($limit, 100));

        $stmt = $this->prepare(
            "
            SELECT
                m.id,
                m.sender AS role,
                m.message_type,
                m.message_content AS content,
                m.model_name,
                m.prompt_tokens,
                m.completion_tokens,
                m.created_at
            FROM ai_messages m
            INNER JOIN ai_conversations c
                ON c.id = m.conversation_id
            WHERE c.id = ?
              AND {$this->ownerCondition('c')}
              AND {$this->historyVisibilityCondition('m')}
              AND c.status = 'active'
            ORDER BY m.id DESC
            LIMIT ?
            ",
            'Unable to prepare message history.'
        );

        $this->bindValues(
            $stmt,
            'i' . $this->ownerTypes() . 'i',
            array_merge(
                [$conversationId],
                $this->ownerValues(),
                [$limit]
            )
        );

        $this->executeStatement(
            $stmt,
            'Unable to retrieve message history.'
        );

        $result = $stmt->get_result();

        $messages = [];

        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $messages[] = $row;
            }
        }

        $stmt->close();

        return array_reverse($messages);
    }

    /**
     * =====================================================
     * MESSAGE COUNT
     * =====================================================
     *
     * Counts only messages visible to the current account.
     */

    public function getMessageCount(
        int $conversationId
    ): int {

        if ($conversationId <= 0) {
            throw new RuntimeException(
                'Invalid conversation ID.'
            );
        }

        $stmt = $this->prepare(
            "
            SELECT COUNT(m.id) AS total
            FROM ai_messages m
            INNER JOIN ai_conversations c
                ON c.id = m.conversation_id
            WHERE c.id = ?
              AND {$this->ownerCondition('c')}
              AND {$this->historyVisibilityCondition('m')}
              AND c.status = 'active'
            ",
            'Unable to prepare message count query.'
        );

        $this->bindValues(
            $stmt,
            'i' . $this->ownerTypes(),
            array_merge(
                [$conversationId],
                $this->ownerValues()
            )
        );

        $this->executeStatement(
            $stmt,
            'Unable to retrieve message count.'
        );

        $result = $stmt->get_result();

        $row = $result
            ? $result->fetch_assoc()
            : null;

        $stmt->close();

        return (int) ($row['total'] ?? 0);
    }

    /**
     * =====================================================
     * GET CONVERSATIONS
     * =====================================================
     */

    public function getConversations(
        int $limit = 30
    ): array {

        $limit = max(1, min($limit, 100));

        $stmt = $this->prepare(
            "
            SELECT
                c.id,
                c.conversation_code,
                c.title,
                c.status,
                c.created_at,
                c.updated_at,
                COUNT(m.id) AS message_count
            FROM ai_conversations c
            LEFT JOIN ai_messages m
                ON m.conversation_id = c.id
               AND {$this->historyVisibilityCondition('m')}
            WHERE {$this->ownerCondition('c')}
              AND c.status = 'active'
            GROUP BY
                c.id,
                c.conversation_code,
                c.title,
                c.status,
                c.created_at,
                c.updated_at
            ORDER BY c.updated_at DESC
            LIMIT ?
            ",
            'Unable to prepare conversation list.'
        );

        $this->bindValues(
            $stmt,
            $this->ownerTypes() . 'i',
            array_merge(
                $this->ownerValues(),
                [$limit]
            )
        );

        $this->executeStatement(
            $stmt,
            'Unable to retrieve conversations.'
        );

        $result = $stmt->get_result();

        $conversations = [];

        if ($result) {
            while ($row = $result->fetch_assoc()) {

                $row['message_count'] = (int) (
                    $row['message_count']
                );

                $conversations[] = $row;
            }
        }

        $stmt->close();

        return $conversations;
    }

    /**
     * =====================================================
     * UPDATE CONVERSATION TITLE
     * =====================================================
     */

    public function updateTitle(
        int $conversationId,
        string $title
    ): bool {

        if (!$this->ownsConversation($conversationId)) {
            throw new RuntimeException(
                'Conversation not found or access denied.'
            );
        }

        $title = trim($title);

        if ($title === '') {
            throw new InvalidArgumentException(
                'Conversation title cannot be empty.'
            );
        }

        $title = mb_substr($title, 0, 200);

        $stmt = $this->prepare(
            "
            UPDATE ai_conversations
            SET title = ?
            WHERE id = ?
              AND {$this->ownerCondition()}
              AND status = 'active'
            ",
            'Unable to prepare title update.'
        );

        $this->bindValues(
            $stmt,
            'si' . $this->ownerTypes(),
            array_merge(
                [$title, $conversationId],
                $this->ownerValues()
            )
        );

        $this->executeStatement(
            $stmt,
            'Unable to update conversation title.'
        );

        $success = $stmt->affected_rows >= 0;

        $stmt->close();

        return $success;
    }

    /**
     * =====================================================
     * ARCHIVE CONVERSATION
     * =====================================================
     */

    public function archiveConversation(
        int $conversationId
    ): bool {

        if (!$this->ownsConversation($conversationId)) {
            throw new RuntimeException(
                'Conversation not found or access denied.'
            );
        }

        $stmt = $this->prepare(
            "
            UPDATE ai_conversations
            SET status = 'archived'
            WHERE id = ?
              AND {$this->ownerCondition()}
              AND status = 'active'
            ",
            'Unable to prepare conversation archive.'
        );

        $this->bindValues(
            $stmt,
            'i' . $this->ownerTypes(),
            array_merge(
                [$conversationId],
                $this->ownerValues()
            )
        );

        $this->executeStatement(
            $stmt,
            'Unable to archive conversation.'
        );

        $success = $stmt->affected_rows === 1;

        $stmt->close();

        return $success;
    }
}
