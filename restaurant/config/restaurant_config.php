
<?php
/**
 * HotelLux Restaurant Module
 * Central configuration
 */

// Prevent direct access to this configuration file
if (!defined('HOTELLUX_RESTAURANT_ACCESS')) {
    http_response_code(403);
    exit('Direct access not allowed.');
}

// Reuse existing HotelLux database connection
require_once __DIR__ . '/../../admin/includes/db.php';

// Application paths
if (!defined('RESTAURANT_BASE_URL')) {
    define('RESTAURANT_BASE_URL', '/hotel-booking/restaurant');
}

// Restaurant settings
if (!defined('RESTAURANT_NAME')) {
    define('RESTAURANT_NAME', 'HotelLux Restaurant');
}

if (!defined('RESTAURANT_CURRENCY')) {
    define('RESTAURANT_CURRENCY', 'INR');
}

// Timezone
date_default_timezone_set('Asia/Kolkata');

// Database connection validation
if (!isset($conn) || !($conn instanceof mysqli)) {
    http_response_code(500);
    exit('Restaurant database connection unavailable.');
}

// Database charset
$conn->set_charset('utf8mb4');
