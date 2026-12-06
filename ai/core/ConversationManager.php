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
 * - Ownership verification
 * - Message history
 * - Accurate message counts
 * - Conversation archiving
 *
 * =========================================================
 */

final class ConversationManager
{
    private mysqli $conn;
    private string $userType;
    private int $userId;
    private ?string $staffRole;
    private ?string $guestTokenHash;

    public function __construct(
        mysqli $conn,
        string $userType,
        int $userId,
        ?string $staffRole = null,
        ?string $guestTokenHash = null
    ) {
        if (!in_array($userType, ['guest', 'customer', 'staff'], true)) {
            throw new InvalidArgumentException('Invalid AI account type.');
        }

        if ($userType === 'guest') {
            if ($userId !== 0 || $staffRole !== null) {
                throw new InvalidArgumentException('Invalid guest identity.');
            }

            if (
                !is_string($guestTokenHash) ||
                !preg_match('/^[a-f0-9]{64}$/', $guestTokenHash)
            ) {
                throw new InvalidArgumentException('Invalid guest token hash.');
            }

            $this->guestTokenHash = $guestTokenHash;
            $this->staffRole = null;
        } else {
            if ($userId <= 0 || $guestTokenHash !== null) {
                throw new InvalidArgumentException('Invalid account identity.');
            }

            $this->guestTokenHash = null;

            if ($userType === 'staff') {
                if (session_status() !== PHP_SESSION_ACTIVE) {
                    throw new RuntimeException('Staff session is not active.');
                }

                $sessionRole = $_SESSION['admin_role'] ?? '';

                if (
                    empty($staffRole) ||
                    $staffRole !== $sessionRole
                ) {
                    throw new RuntimeException('Staff role verification failed.');
                }

                $this->staffRole = $staffRole;
            } else {
                $this->staffRole = null;
            }
        }

        $this->conn = $conn;
        $this->userType = $userType;
        $this->userId = $userId;
    }

    /**
     * Owner SQL condition.
     */
    private function ownerCondition(string $alias = ''): string
    {
        $prefix = $alias !== '' ? $alias . '.' : '';

        if ($this->userType === 'guest') {
            return "
                {$prefix}user_type = 'guest'
                AND {$prefix}user_id = 0
                AND {$prefix}guest_token_hash = ?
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
        ";
    }

    /**
     * Owner parameter types.
     */
    private function ownerTypes(): string
    {
        if ($this->userType === 'guest') {
            return 's';
        }

        return $this->userType === 'staff' ? 'is' : 'i';
    }

    /**
     * Owner parameter values.
     */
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
     * Safely bind dynamic parameters.
     */
    private function bindValues(
        mysqli_stmt $stmt,
        string $types,
        array $values
    ): void {
        $params = [$types];

        foreach ($values as $key => $value) {
            $params[] = &$values[$key];
        }

        if (!call_user_func_array([$stmt, 'bind_param'], $params)) {
            throw new RuntimeException('Unable to bind database parameters.');
        }
    }

    /**
     * Create a conversation.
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

        $stmt = $this->conn->prepare("
            INSERT INTO ai_conversations (
                conversation_code,
                user_type,
                user_id,
                guest_token_hash,
                staff_role,
                title,
                status
            ) VALUES (?, ?, ?, ?, ?, ?, 'active')
        ");

        if (!$stmt) {
            throw new RuntimeException(
                'Unable to prepare conversation creation.'
            );
        }

        $stmt->bind_param(
            'ssisss',
            $conversationCode,
            $this->userType,
            $this->userId,
            $this->guestTokenHash,
            $this->staffRole,
            $title
        );

        if (!$stmt->execute()) {
            $stmt->close();

            throw new RuntimeException(
                'Unable to create AI conversation.'
            );
        }

        $conversationId = (int) $stmt->insert_id;
        $stmt->close();

        return $conversationId;
    }

    /**
     * Verify conversation ownership.
     */
    public function ownsConversation(int $conversationId): bool
    {
        if ($conversationId <= 0) {
            return false;
        }

        $stmt = $this->conn->prepare("
            SELECT id
            FROM ai_conversations
            WHERE id = ?
              AND {$this->ownerCondition()}
              AND status = 'active'
            LIMIT 1
        ");

        if (!$stmt) {
            throw new RuntimeException(
                'Unable to prepare conversation ownership check.'
            );
        }

        $this->bindValues(
            $stmt,
            'i' . $this->ownerTypes(),
            array_merge([$conversationId], $this->ownerValues())
        );

        if (!$stmt->execute()) {
            $stmt->close();

            throw new RuntimeException(
                'Conversation verification failed.'
            );
        }

        $result = $stmt->get_result();
        $exists = $result && $result->num_rows === 1;

        $stmt->close();

        return $exists;
    }

    /**
     * Retrieve conversation details.
     */
    public function getConversation(int $conversationId): ?array
    {
        if ($conversationId <= 0) {
            return null;
        }

        $stmt = $this->conn->prepare("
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
        ");

        if (!$stmt) {
            throw new RuntimeException(
                'Unable to prepare conversation lookup.'
            );
        }

        $this->bindValues(
            $stmt,
            'i' . $this->ownerTypes(),
            array_merge([$conversationId], $this->ownerValues())
        );

        if (!$stmt->execute()) {
            $stmt->close();

            throw new RuntimeException(
                'Unable to retrieve conversation.'
            );
        }

        $result = $stmt->get_result();
        $conversation = $result
            ? $result->fetch_assoc()
            : null;

        $stmt->close();

        return $conversation ?: null;
    }

    /**
     * Add a message to an active conversation.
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
        if (!$this->ownsConversation($conversationId)) {
            throw new RuntimeException(
                'Conversation not found or access denied.'
            );
        }

        if (!in_array($sender, ['user', 'assistant'], true)) {
            throw new InvalidArgumentException('Invalid message sender.');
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

        if (!preg_match('/^[a-zA-Z0-9_-]{1,30}$/', $messageType)) {
            throw new InvalidArgumentException('Invalid message type.');
        }

        $promptTokens = max(0, $promptTokens);
        $completionTokens = max(0, $completionTokens);

        $stmt = $this->conn->prepare("
            INSERT INTO ai_messages (
                conversation_id,
                sender,
                message_type,
                message_content,
                model_name,
                prompt_tokens,
                completion_tokens
            ) VALUES (?, ?, ?, ?, ?, ?, ?)
        ");

        if (!$stmt) {
            throw new RuntimeException(
                'Unable to prepare message insertion.'
            );
        }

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

        if (!$stmt->execute()) {
            $stmt->close();

            throw new RuntimeException('Unable to save AI message.');
        }

        $messageId = (int) $stmt->insert_id;
        $stmt->close();

        $update = $this->conn->prepare("
            UPDATE ai_conversations
            SET updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
              AND {$this->ownerCondition()}
              AND status = 'active'
        ");

        if (!$update) {
            throw new RuntimeException(
                'Unable to prepare conversation timestamp update.'
            );
        }

        $this->bindValues(
            $update,
            'i' . $this->ownerTypes(),
            array_merge([$conversationId], $this->ownerValues())
        );

        if (!$update->execute()) {
            $update->close();

            throw new RuntimeException(
                'Message saved, but conversation timestamp update failed.'
            );
        }

        $update->close();

        return $messageId;
    }

    /**
     * Retrieve recent messages in chronological order.
     */
    public function getHistory(
        int $conversationId,
        int $limit = 30
    ): array {
        if (!$this->ownsConversation($conversationId)) {
            throw new RuntimeException(
                'Conversation not found or access denied.'
            );
        }

        $limit = max(1, min($limit, 100));

        $stmt = $this->conn->prepare("
            SELECT
                id,
                sender AS role,
                message_type,
                message_content AS content,
                model_name,
                prompt_tokens,
                completion_tokens,
                created_at
            FROM ai_messages
            WHERE conversation_id = ?
            ORDER BY id DESC
            LIMIT ?
        ");

        if (!$stmt) {
            throw new RuntimeException(
                'Unable to prepare message history.'
            );
        }

        $stmt->bind_param('ii', $conversationId, $limit);

        if (!$stmt->execute()) {
            $stmt->close();

            throw new RuntimeException(
                'Unable to retrieve message history.'
            );
        }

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
     * Get the total number of messages in one conversation.
     *
     * Unlike getHistory(), this is not limited to 30 messages.
     */
    public function getMessageCount(int $conversationId): int
    {
        if (!$this->ownsConversation($conversationId)) {
            throw new RuntimeException(
                'Conversation not found or access denied.'
            );
        }

        $stmt = $this->conn->prepare("
            SELECT COUNT(*) AS total
            FROM ai_messages
            WHERE conversation_id = ?
        ");

        if (!$stmt) {
            throw new RuntimeException(
                'Unable to prepare message count query.'
            );
        }

        $stmt->bind_param('i', $conversationId);

        if (!$stmt->execute()) {
            $stmt->close();

            throw new RuntimeException(
                'Unable to retrieve message count.'
            );
        }

        $result = $stmt->get_result();
        $row = $result ? $result->fetch_assoc() : null;

        $stmt->close();

        return (int) ($row['total'] ?? 0);
    }

    /**
     * List active conversations for the current owner.
     *
     * Each result includes the actual total message count.
     */
    public function getConversations(int $limit = 30): array
    {
        $limit = max(1, min($limit, 100));

        $stmt = $this->conn->prepare("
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
        ");

        if (!$stmt) {
            throw new RuntimeException(
                'Unable to prepare conversation list.'
            );
        }

        $this->bindValues(
            $stmt,
            $this->ownerTypes() . 'i',
            array_merge($this->ownerValues(), [$limit])
        );

        if (!$stmt->execute()) {
            $stmt->close();

            throw new RuntimeException(
                'Unable to retrieve conversations.'
            );
        }

        $result = $stmt->get_result();
        $conversations = [];

        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $row['message_count'] = (int) $row['message_count'];
                $conversations[] = $row;
            }
        }

        $stmt->close();

        return $conversations;
    }

    /**
     * Update conversation title.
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

        $stmt = $this->conn->prepare("
            UPDATE ai_conversations
            SET title = ?
            WHERE id = ?
              AND {$this->ownerCondition()}
              AND status = 'active'
        ");

        if (!$stmt) {
            throw new RuntimeException(
                'Unable to prepare title update.'
            );
        }

        $this->bindValues(
            $stmt,
            'si' . $this->ownerTypes(),
            array_merge(
                [$title, $conversationId],
                $this->ownerValues()
            )
        );

        $success = $stmt->execute();
        $stmt->close();

        return $success;
    }

    /**
     * Archive a conversation.
     */
    public function archiveConversation(
        int $conversationId
    ): bool {
        if (!$this->ownsConversation($conversationId)) {
            throw new RuntimeException(
                'Conversation not found or access denied.'
            );
        }

        $stmt = $this->conn->prepare("
            UPDATE ai_conversations
            SET status = 'archived'
            WHERE id = ?
              AND {$this->ownerCondition()}
              AND status = 'active'
        ");

        if (!$stmt) {
            throw new RuntimeException(
                'Unable to prepare conversation archive.'
            );
        }

        $this->bindValues(
            $stmt,
            'i' . $this->ownerTypes(),
            array_merge(
                [$conversationId],
                $this->ownerValues()
            )
        );

        $success = $stmt->execute();
        $stmt->close();

        return $success;
    }
}
