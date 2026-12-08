
<?php

define('HOTELLUX_RESTAURANT_ACCESS', true);

require_once __DIR__ . '/../config/restaurant_config.php';
require_once __DIR__ . '/../includes/functions.php';

$tables = [
    ['Table 01', 2],
    ['Table 02', 2],
    ['Table 03', 4],
    ['Table 04', 4],
    ['Table 05', 6]
];

$stmt = $conn->prepare(
    "INSERT INTO restaurant_tables
    (table_number, table_name, qr_token, capacity, status)
    VALUES (?, ?, ?, ?, 'active')"
);

if (!$stmt) {
    die('Database error: ' . restaurantEscape($conn->error));
}

$created = 0;
$skipped = 0;

foreach ($tables as $table) {

    $number = $table[0];
    $capacity = $table[1];
    $token = restaurantGenerateToken();

    $stmt->bind_param(
        "sssi",
        $number,
        $number,
        $token,
        $capacity
    );

    if ($stmt->execute()) {
        $created++;
    } else {
        if ($stmt->errno == 1062) {
            $skipped++;
        } else {
            die('Table creation failed: ' .
                restaurantEscape($stmt->error));
        }
    }
}

$stmt->close();

echo "<h2>HotelLux Restaurant Setup</h2>";
echo "<p>New tables created: $created</p>";
echo "<p>Existing tables skipped: $skipped</p>";
echo "<p>Setup completed successfully.</p>";
echo '<a href="tables.php">Manage Restaurant Tables</a>';
