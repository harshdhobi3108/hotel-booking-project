
<?php
require_once("includes/config.php");

header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function sendResponse($status, $message, $extra = [])
{
    echo json_encode(array_merge([
        "status" => $status,
        "message" => $message
    ], $extra));
    exit;
}

/* ================= AUTH ================= */

if (!isset($_SESSION['user_id'])) {
    sendResponse("error", "Please login first.");
}

$user_id = (int) $_SESSION['user_id'];

/* ================= INPUT ================= */

$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    sendResponse("error", "Invalid request.");
}

$order_id = isset($data['order_id']) ? (int) $data['order_id'] : 0;
$rating = isset($data['rating']) ? (int) $data['rating'] : 0;
$review = trim($data['review'] ?? '');

if ($order_id <= 0) {
    sendResponse("error", "Invalid booking.");
}

if ($rating < 1 || $rating > 5) {
    sendResponse("error", "Please select a rating from 1 to 5 stars.");
}

if ($review === '') {
    sendResponse("error", "Please write your feedback before submitting.");
}

$reviewLength = mb_strlen($review, 'UTF-8');

if ($reviewLength < 10 || $reviewLength > 1000) {
    sendResponse("error", "Feedback must be between 10 and 1000 characters.");
}

try {

    /* ================= VERIFY BOOKING ================= */

    $check = $conn->prepare("
        SELECT id, rating, review, booking_status
        FROM orders
        WHERE id = ? AND user_id = ?
        LIMIT 1
    ");

    if (!$check) {
        throw new Exception("Unable to verify booking.");
    }

    $check->bind_param("ii", $order_id, $user_id);
    $check->execute();

    $result = $check->get_result();

    if ($result->num_rows === 0) {
        throw new Exception("Booking not found.");
    }

    $order = $result->fetch_assoc();
    $check->close();

    /* ================= BOOKING RULES ================= */

    if (strtolower(trim($order['booking_status'])) === 'cancelled') {
        throw new Exception("Cancelled bookings cannot be reviewed.");
    }

    $existingRating = (int) $order['rating'];
    $existingReview = trim($order['review'] ?? '');

    if ($existingReview !== '') {
        throw new Exception("You have already submitted feedback for this booking.");
    }

    /* ================= SAVE REVIEW ================= */

    if ($existingRating > 0) {

        /*
         * Existing rating:
         * Preserve the original rating and add written feedback only.
         */

        $stmt = $conn->prepare("
            UPDATE orders
            SET review = ?, review_date = NOW()
            WHERE id = ?
              AND user_id = ?
              AND rating = ?
              AND (review IS NULL OR TRIM(review) = '')
        ");

        if (!$stmt) {
            throw new Exception("Unable to prepare review update.");
        }

        $stmt->bind_param(
            "siii",
            $review,
            $order_id,
            $user_id,
            $existingRating
        );

    } else {

        /*
         * New rating:
         * Save rating and written feedback together.
         */

        $stmt = $conn->prepare("
            UPDATE orders
            SET rating = ?, review = ?, review_date = NOW()
            WHERE id = ?
              AND user_id = ?
              AND rating = 0
              AND (review IS NULL OR TRIM(review) = '')
        ");

        if (!$stmt) {
            throw new Exception("Unable to prepare feedback submission.");
        }

        $stmt->bind_param(
            "isii",
            $rating,
            $review,
            $order_id,
            $user_id
        );
    }

    if (!$stmt->execute()) {
        throw new Exception("Unable to save your feedback. Please try again.");
    }

    if ($stmt->affected_rows !== 1) {
        throw new Exception("Feedback could not be saved. It may already have been submitted.");
    }

    $stmt->close();

    sendResponse("success", "Thank you! Your feedback has been submitted.", [
        "rating" => $existingRating > 0 ? $existingRating : $rating
    ]);

} catch (Exception $e) {

    sendResponse("error", $e->getMessage());

}
?>
