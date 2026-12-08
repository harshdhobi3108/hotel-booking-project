
<?php

if (!defined('HOTELLUX_RESTAURANT_ACCESS')) {
    http_response_code(403);
    exit('Direct access not allowed.');
}

/**
 * Secure HTML output
 */
function restaurantEscape($value): string
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

/**
 * Generate cryptographically secure QR token
 */
function restaurantGenerateToken(): string
{
    return bin2hex(random_bytes(32));
}

/**
 * Generate restaurant order number
 */
function restaurantGenerateOrderNumber(): string
{
    return 'HLR-' . date('Ymd') . '-' .
        strtoupper(bin2hex(random_bytes(3)));
}

/**
 * Format INR currency
 */
function restaurantFormatPrice($amount): string
{
    return '₹' . number_format((float)$amount, 2);
}

/**
 * JSON response helper
 */
function restaurantJsonResponse(
    bool $success,
    string $message,
    array $data = []
): void {
    header('Content-Type: application/json; charset=utf-8');

    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data
    ]);

    exit;
}
