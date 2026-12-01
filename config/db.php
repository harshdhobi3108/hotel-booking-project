
<?php

/**
 * HotelLux - Database Configuration
 * Supports:
 * 1. Local XAMPP MySQL
 * 2. Production Cloud MySQL (Vercel)
 */

// ==========================================
// 1. LOAD COMPOSER AUTOLOAD
// ==========================================

$autoloadPath = __DIR__ . '/../vendor/autoload.php';

if (file_exists($autoloadPath)) {
    require_once $autoloadPath;
}

// ==========================================
// 2. LOAD ENVIRONMENT VARIABLES
// ==========================================

if (class_exists(\Dotenv\Dotenv::class)) {

    $dotenv = \Dotenv\Dotenv::createImmutable(__DIR__ . '/..');

    $dotenv->safeLoad();
}

// ==========================================
// 3. DATABASE CONFIGURATION
// ==========================================

// Priority:
// Environment variables -> Local XAMPP defaults

$host = getenv('DB_HOST') ?: ($_ENV['DB_HOST'] ?? 'localhost');

$user = getenv('DB_USER') ?: ($_ENV['DB_USER'] ?? 'root');

$pass = getenv('DB_PASS');

if ($pass === false) {
    $pass = $_ENV['DB_PASS'] ?? '';
}

$db = getenv('DB_NAME') ?: ($_ENV['DB_NAME'] ?? 'hotel_booking_new');

$port = getenv('DB_PORT') ?: ($_ENV['DB_PORT'] ?? 3306);

$port = (int) $port;

// ==========================================
// 4. CREATE MYSQL CONNECTION
// ==========================================

mysqli_report(MYSQLI_REPORT_OFF);

$conn = new mysqli(
    $host,
    $user,
    $pass,
    $db,
    $port
);

// ==========================================
// 5. DATABASE ERROR HANDLING
// ==========================================

if ($conn->connect_error) {

    error_log(
        "HotelLux Database Connection Error: " .
        $conn->connect_error
    );

    http_response_code(500);

    exit("Database connection unavailable. Please try again later.");
}

// ==========================================
// 6. SET DATABASE CHARACTER ENCODING
// ==========================================

if (!$conn->set_charset("utf8mb4")) {

    error_log(
        "HotelLux Database Charset Error: " .
        $conn->error
    );

    http_response_code(500);

    exit("Database configuration error.");
}

// ==========================================
// 7. CONNECTION SUCCESSFUL
// ==========================================

// Database connection variable:
// $conn

?>
