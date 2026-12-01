
<?php
require_once("../../includes/auth_check.php");
require_once("../../includes/db.php");

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* =========================================
   ONLY POST REQUEST ALLOWED
========================================= */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: list.php");
    exit();
}

/* =========================================
   CSRF VALIDATION
========================================= */

$csrfToken = $_POST['csrf_token'] ?? '';

if (
    !is_string($csrfToken) ||
    empty($_SESSION['delete_room_csrf']) ||
    !hash_equals($_SESSION['delete_room_csrf'], $csrfToken)
) {
    $_SESSION['room_error'] = "Invalid or expired request. Please try again.";
    header("Location: list.php");
    exit();
}

/* =========================================
   VALIDATE ROOM ID
========================================= */

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    $_SESSION['room_error'] = "Invalid room ID.";
    header("Location: list.php");
    exit();
}

/* =========================================
   FETCH ROOM
========================================= */

$stmt = $conn->prepare("SELECT id, image FROM rooms WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();

$room = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$room) {
    $_SESSION['room_error'] = "Room not found.";
    header("Location: list.php");
    exit();
}

/* =========================================
   CHECK EXISTING BOOKINGS
========================================= */

$stmt = $conn->prepare("
    SELECT id
    FROM orders
    WHERE room_id = ?
    LIMIT 1
");

$stmt->bind_param("i", $id);
$stmt->execute();

$hasBookings = $stmt->get_result()->num_rows > 0;
$stmt->close();

if ($hasBookings) {
    $_SESSION['room_error'] = "This room cannot be deleted because reservation records are linked to it.";
    header("Location: list.php");
    exit();
}

/* =========================================
   DELETE ROOM
========================================= */

try {

    $stmt = $conn->prepare("DELETE FROM rooms WHERE id = ?");
    $stmt->bind_param("i", $id);

    if (!$stmt->execute()) {
        throw new Exception("Room deletion failed.");
    }

    $stmt->close();

    /* =====================================
       DELETE ROOM IMAGE
    ===================================== */

    $imagePath = $room['image'] ?? '';

    if (strpos($imagePath, 'uploads/rooms/') === 0) {

        $projectRoot = dirname(__DIR__, 3);

        $uploadDirectory = realpath(
            $projectRoot . DIRECTORY_SEPARATOR . 'uploads' .
            DIRECTORY_SEPARATOR . 'rooms'
        );

        $fullImagePath = $projectRoot . DIRECTORY_SEPARATOR .
            str_replace('/', DIRECTORY_SEPARATOR, $imagePath);

        $realImagePath = realpath($fullImagePath);

        if (
            $uploadDirectory !== false &&
            $realImagePath !== false &&
            strpos(
                $realImagePath,
                $uploadDirectory . DIRECTORY_SEPARATOR
            ) === 0 &&
            is_file($realImagePath)
        ) {
            @unlink($realImagePath);
        }
    }

    $_SESSION['delete_room_csrf'] = bin2hex(random_bytes(32));

    $_SESSION['room_success'] = "Room deleted successfully.";

} catch (Throwable $e) {

    error_log("HotelLux Delete Room Error: " . $e->getMessage());

    $_SESSION['room_error'] = "Unable to delete this room. Please try again.";
}

header("Location: list.php");
exit();
