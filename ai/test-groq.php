
<?php

require_once __DIR__ . '/core/GroqClient.php';

// Load existing project configuration.
require_once __DIR__ . '/../includes/config.php';

header('Content-Type: text/plain; charset=utf-8');

try {
    $groq = new GroqClient();

    $response = $groq->chat([
        [
            'role' => 'user',
            'content' => 'Reply with exactly: HotelLux AI is connected successfully.'
        ]
    ], 100);

    echo "SUCCESS\n\n";
    echo $response;

} catch (Throwable $e) {
    http_response_code(500);
    echo "CONNECTION FAILED\n";
    echo $e->getMessage();
}
