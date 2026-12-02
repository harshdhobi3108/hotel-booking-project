
<?php
/* =========================================================
   HOTEL LUX - DELETE EXPENSE
   Secure POST-only deletion
========================================================= */

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/db.php';

hotelLuxRequirePermission('expenses_delete');

date_default_timezone_set('Asia/Kolkata');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* =========================================================
   HELPERS
========================================================= */

function expenseDeleteRedirect($message, $type = 'success')
{
    $_SESSION['expense_flash_' . $type] = $message;

    header('Location: index.php');
    exit;
}

/* =========================================================
   DATABASE CONNECTION CHECK
========================================================= */

if (!isset($conn) || !($conn instanceof mysqli)) {
    expenseDeleteRedirect(
        'Database connection is unavailable.',
        'error'
    );
}

/* =========================================================
   ALLOW POST REQUESTS ONLY
========================================================= */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    expenseDeleteRedirect(
        'Invalid request. Expense was not deleted.',
        'error'
    );
}

/* =========================================================
   CSRF VALIDATION
========================================================= */

$sessionToken = $_SESSION['expense_csrf_token'] ?? '';
$submittedToken = $_POST['csrf_token'] ?? '';

if (
    !is_string($sessionToken) ||
    !is_string($submittedToken) ||
    $sessionToken === '' ||
    !hash_equals($sessionToken, $submittedToken)
) {
    expenseDeleteRedirect(
        'Security verification failed. Please try again.',
        'error'
    );
}

/* =========================================================
   VALIDATE EXPENSE ID
========================================================= */

$expenseId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

if (!$expenseId || $expenseId <= 0) {
    expenseDeleteRedirect(
        'Invalid expense ID.',
        'error'
    );
}

/* =========================================================
   CHECK WHETHER EXPENSE EXISTS
========================================================= */

$checkStmt = $conn->prepare("
    SELECT id, title
    FROM expenses
    WHERE id = ?
    LIMIT 1
");

if (!$checkStmt) {
    expenseDeleteRedirect(
        'Unable to verify the expense record.',
        'error'
    );
}

$checkStmt->bind_param('i', $expenseId);
$checkStmt->execute();

$result = $checkStmt->get_result();
$expense = $result->fetch_assoc();

$checkStmt->close();

if (!$expense) {
    expenseDeleteRedirect(
        'Expense record was not found or has already been deleted.',
        'error'
    );
}

/* =========================================================
   DELETE EXPENSE
========================================================= */

$deleteStmt = $conn->prepare("
    DELETE FROM expenses
    WHERE id = ?
    LIMIT 1
");

if (!$deleteStmt) {
    expenseDeleteRedirect(
        'Unable to prepare the delete operation.',
        'error'
    );
}

$deleteStmt->bind_param('i', $expenseId);

if ($deleteStmt->execute() && $deleteStmt->affected_rows === 1) {

    $deleteStmt->close();

    expenseDeleteRedirect(
        'Expense "' . $expense['title'] . '" has been deleted successfully.'
    );

} else {

    $deleteStmt->close();

    expenseDeleteRedirect(
        'Unable to delete this expense. Please try again.',
        'error'
    );
}
