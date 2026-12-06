
<?php

/**
 * =========================================================
 * HOTEL LUX - AI USAGE LOGGER
 * =========================================================
 *
 * Stores AI request usage and sanitized failure information.
 *
 * Supported:
 * - Guest
 * - Customer
 * - Staff
 *
 * SECURITY:
 * - Never stores API keys.
 * - Never stores raw exceptions.
 * - Never stores sensitive message payloads.
 * - Guest identity is not stored in usage logs.
 */

final class UsageLogger
{
    private mysqli $conn;

    public function __construct(mysqli $conn)
    {
        if ($conn->connect_errno) {
            throw new RuntimeException(
                'Database connection unavailable.'
            );
        }

        $this->conn = $conn;
    }

    /**
     * Store one AI usage record.
     */
    public function log(
        string $userType,
        int $userId,
        ?int $conversationId,
        ?string $modelName,
        ?int $promptTokens,
        ?int $completionTokens,
        string $status,
        ?string $errorCode = null
    ): bool {

        if (!in_array(
            $userType,
            ['guest', 'customer', 'staff'],
            true
        )) {
            throw new InvalidArgumentException(
                'Invalid AI user type.'
            );
        }

        /*
         * Guest accounts use user_id = 0.
         * Authenticated accounts require a positive ID.
         */

        if ($userType === 'guest') {
            if ($userId !== 0) {
                throw new InvalidArgumentException(
                    'Invalid guest usage identity.'
                );
            }
        } elseif ($userId <= 0) {
            throw new InvalidArgumentException(
                'Invalid AI user ID.'
            );
        }

        if (!in_array($status, ['success', 'failed'], true)) {
            throw new InvalidArgumentException(
                'Invalid AI usage status.'
            );
        }

        if ($conversationId !== null && $conversationId <= 0) {
            $conversationId = null;
        }

        $modelName = $modelName !== null
            ? substr(trim($modelName), 0, 100)
            : null;

        $errorCode = $errorCode !== null
            ? substr(trim($errorCode), 0, 50)
            : null;

        $promptTokens = $promptTokens !== null
            ? max(0, $promptTokens)
            : null;

        $completionTokens = $completionTokens !== null
            ? max(0, $completionTokens)
            : null;

        /*
         * Never store raw guest tokens, IP addresses,
         * user messages, or provider exception details.
         */

        $sql = "
            INSERT INTO ai_usage_logs (
                user_type,
                user_id,
                conversation_id,
                model_name,
                prompt_tokens,
                completion_tokens,
                status,
                error_code
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ";

        $stmt = $this->conn->prepare($sql);

        if (!$stmt) {
            throw new RuntimeException(
                'Unable to prepare AI usage log.'
            );
        }

        $stmt->bind_param(
            'siisiiss',
            $userType,
            $userId,
            $conversationId,
            $modelName,
            $promptTokens,
            $completionTokens,
            $status,
            $errorCode
        );

        $result = $stmt->execute();

        $stmt->close();

        if (!$result) {
            throw new RuntimeException(
                'Unable to save AI usage log.'
            );
        }

        return true;
    }

    /**
     * Log a successful AI request.
     */
    public function logSuccess(
        string $userType,
        int $userId,
        ?int $conversationId,
        ?string $modelName,
        ?int $promptTokens,
        ?int $completionTokens
    ): bool {

        return $this->log(
            $userType,
            $userId,
            $conversationId,
            $modelName,
            $promptTokens,
            $completionTokens,
            'success',
            null
        );
    }

    /**
     * Log a failed AI request using a predefined error code.
     */
    public function logFailure(
        string $userType,
        int $userId,
        ?int $conversationId,
        ?string $modelName,
        string $errorCode
    ): bool {

        $allowedErrorCodes = [
            'rate_limit',
            'provider_error',
            'validation_error',
            'authentication_error',
            'permission_denied',
            'internal_error',
        ];

        if (!in_array($errorCode, $allowedErrorCodes, true)) {
            $errorCode = 'internal_error';
        }

        return $this->log(
            $userType,
            $userId,
            $conversationId,
            $modelName,
            null,
            null,
            'failed',
            $errorCode
        );
    }
}
