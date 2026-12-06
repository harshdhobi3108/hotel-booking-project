
<?php

/**
 * =========================================================
 * HOTEL LUX - AI RATE LIMITER
 * =========================================================
 *
 * Database-backed fixed-window rate limiter.
 *
 * Default limits:
 * - Per account:       10 requests per 60 seconds
 * - Per guest session: 10 requests per 60 seconds
 * - Per IP:            30 requests per 60 seconds
 *
 * SECURITY:
 * - IP addresses are hashed before database storage.
 * - Guest identity is derived from a server-generated token hash.
 * - Raw guest tokens are never accepted or stored here.
 * - Database errors fail closed through exceptions.
 */

final class RateLimiter
{
    private mysqli $conn;

    private int $accountLimit;
    private int $ipLimit;
    private int $windowSeconds;

    public function __construct(
        mysqli $conn,
        int $accountLimit = 10,
        int $ipLimit = 30,
        int $windowSeconds = 60
    ) {
        if (
            $accountLimit < 1 ||
            $ipLimit < 1 ||
            $windowSeconds < 1
        ) {
            throw new InvalidArgumentException(
                'Rate limit settings must be positive integers.'
            );
        }

        $this->conn = $conn;
        $this->accountLimit = $accountLimit;
        $this->ipLimit = $ipLimit;
        $this->windowSeconds = $windowSeconds;
    }

    /**
     * =====================================================
     * AUTHENTICATED USER RATE LIMIT
     * =====================================================
     *
     * Supports:
     * - customer
     * - staff
     */

    public function consume(
        string $userType,
        int $userId,
        string $ipAddress
    ): array {

        if (!in_array($userType, ['customer', 'staff'], true)) {
            throw new InvalidArgumentException(
                'Invalid AI user type.'
            );
        }

        if ($userId <= 0) {
            throw new InvalidArgumentException(
                'Invalid AI user ID.'
            );
        }

        $accountKey = hash(
            'sha256',
            'account|' . $userType . '|' . $userId
        );

        return $this->consumeIdentityAndIp(
            $accountKey,
            $ipAddress
        );
    }

    /**
     * =====================================================
     * GUEST RATE LIMIT
     * =====================================================
     *
     * $guestTokenHash must be a SHA-256 hash of a
     * server-generated guest session token.
     *
     * Never pass a client-submitted token directly.
     */

    public function consumeGuest(
        string $guestTokenHash,
        string $ipAddress
    ): array {

        if (
            !preg_match('/\A[a-f0-9]{64}\z/', $guestTokenHash)
        ) {
            throw new InvalidArgumentException(
                'Invalid guest session identity.'
            );
        }

        $guestKey = hash(
            'sha256',
            'guest|' . $guestTokenHash
        );

        return $this->consumeIdentityAndIp(
            $guestKey,
            $ipAddress
        );
    }

    /**
     * =====================================================
     * SHARED IDENTITY AND IP LIMITS
     * =====================================================
     */

    private function consumeIdentityAndIp(
        string $identityKey,
        string $ipAddress
    ): array {

        $validatedIp = filter_var(
            $ipAddress,
            FILTER_VALIDATE_IP
        );

        if ($validatedIp === false) {
            $validatedIp = 'unknown';
        }

        /*
         * Hash IP address before creating the bucket key.
         */

        $ipHash = hash(
            'sha256',
            $validatedIp
        );

        $ipKey = hash(
            'sha256',
            'ip|' . $ipHash
        );

        /*
         * STEP 1:
         * Identity/session-level limit.
         */

        $identityResult = $this->consumeBucket(
            $identityKey,
            $this->accountLimit
        );

        if (!$identityResult['allowed']) {
            return [
                'allowed' => false,
                'retry_after' => $identityResult['retry_after'],
                'limit_type' => 'account'
            ];
        }

        /*
         * STEP 2:
         * Shared IP-level limit.
         */

        $ipResult = $this->consumeBucket(
            $ipKey,
            $this->ipLimit
        );

        if (!$ipResult['allowed']) {
            return [
                'allowed' => false,
                'retry_after' => $ipResult['retry_after'],
                'limit_type' => 'ip'
            ];
        }

        return [
            'allowed' => true,
            'retry_after' => 0,
            'limit_type' => null
        ];
    }

    /**
     * =====================================================
     * ATOMIC FIXED-WINDOW BUCKET
     * =====================================================
     */

    private function consumeBucket(
        string $bucketKey,
        int $limit
    ): array {

        $now = time();

        $windowStart = $now - (
            $now % $this->windowSeconds
        );

        $stmt = $this->conn->prepare("
            INSERT INTO ai_rate_limits
                (
                    bucket_key,
                    request_count,
                    window_started_at
                )
            VALUES
                (?, 1, FROM_UNIXTIME(?))

            ON DUPLICATE KEY UPDATE

                request_count = IF(
                    window_started_at < FROM_UNIXTIME(?),
                    1,
                    request_count + 1
                ),

                window_started_at = IF(
                    window_started_at < FROM_UNIXTIME(?),
                    FROM_UNIXTIME(?),
                    window_started_at
                )
        ");

        if (!$stmt) {
            throw new RuntimeException(
                'Unable to initialize AI rate limit check.'
            );
        }

        $stmt->bind_param(
            'siiii',
            $bucketKey,
            $windowStart,
            $windowStart,
            $windowStart,
            $windowStart
        );

        if (!$stmt->execute()) {
            $stmt->close();

            throw new RuntimeException(
                'Unable to apply AI rate limit.'
            );
        }

        $stmt->close();

        /*
         * Read the updated bucket.
         */

        $stmt = $this->conn->prepare("
            SELECT
                request_count,
                UNIX_TIMESTAMP(window_started_at) AS window_started
            FROM ai_rate_limits
            WHERE bucket_key = ?
            LIMIT 1
        ");

        if (!$stmt) {
            throw new RuntimeException(
                'Unable to read AI rate limit.'
            );
        }

        $stmt->bind_param('s', $bucketKey);

        if (!$stmt->execute()) {
            $stmt->close();

            throw new RuntimeException(
                'Unable to read AI rate limit.'
            );
        }

        $result = $stmt->get_result();

        $row = $result
            ? $result->fetch_assoc()
            : null;

        $stmt->close();

        if (!$row) {
            throw new RuntimeException(
                'AI rate limit record was not found.'
            );
        }

        $requestCount = (int) $row['request_count'];

        $storedWindowStart = (int) $row['window_started'];

        $retryAfter = max(
            1,
            (
                $storedWindowStart +
                $this->windowSeconds
            ) - $now
        );

        return [
            'allowed' => $requestCount <= $limit,
            'retry_after' => $retryAfter
        ];
    }
}
