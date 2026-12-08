
<?php

define('HOTELLUX_RESTAURANT_ACCESS', true);

require_once __DIR__ . '/config/restaurant_config.php';
require_once __DIR__ . '/includes/functions.php';

echo '<h2>HotelLux Restaurant Module</h2>';

if ($conn->ping()) {
    echo '<p style="color:green;">Database connection successful!</p>';
} else {
    echo '<p style="color:red;">Database connection failed.</p>';
}
