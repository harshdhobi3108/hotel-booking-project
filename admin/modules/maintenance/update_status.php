
<?php
date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/db.php';

hotelLuxRequirePermission('maintenance_update');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$adminId = (int)($_SESSION['admin_id'] ?? 0);
$isManager = hotelLuxCanAccess('maintenance_manage');

/* =========================================
   HELPERS
========================================= */

function maintenanceStatusRedirect(int $id, string $error): void
{
    header(
        'Location: view.php?id=' . $id .
        '&status_error=' . urlencode($error)
    );
    exit;
}

function maintenanceStatusEscape($value): string
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

/* =========================================
   REQUEST METHOD
========================================= */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

/* =========================================
   REQUEST ID
========================================= */

$requestId = filter_input(
    INPUT_POST,
    'id',
    FILTER_VALIDATE_INT
);

if (!$requestId || $requestId < 1) {
    header('Location: index.php?error=invalid_request');
    exit;
}

/* =========================================
   CSRF VALIDATION
========================================= */

$submittedToken = (string)($_POST['csrf_token'] ?? '');
$sessionToken = (string)($_SESSION['maintenance_csrf_token'] ?? '');

if (
    $sessionToken === '' ||
    $submittedToken === '' ||
    !hash_equals($sessionToken, $submittedToken)
) {
    maintenanceStatusRedirect(
        (int)$requestId,
        'Security validation failed. Please refresh the page and try again.'
    );
}

/* =========================================
   INPUT VALIDATION
========================================= */

$allowedStatuses = [
    'open',
    'assigned',
    'in_progress',
    'on_hold',
    'completed',
    'cancelled'
];

$newStatus = trim((string)($_POST['status'] ?? ''));

$actualCostInput = trim((string)($_POST['actual_cost'] ?? ''));

$resolutionNotes = trim(
    (string)($_POST['resolution_notes'] ?? '')
);

$statusNotes = trim(
    (string)($_POST['status_notes'] ?? '')
);

if (!in_array($newStatus, $allowedStatuses, true)) {
    maintenanceStatusRedirect(
        (int)$requestId,
        'Invalid maintenance status selected.'
    );
}

if (
    strlen($resolutionNotes) > 60000 ||
    strlen($statusNotes) > 60000
) {
    maintenanceStatusRedirect(
        (int)$requestId,
        'The notes are too long. Please shorten them.'
    );
}

/* =========================================
   DATABASE TRANSACTION
========================================= */

$conn->begin_transaction();

try {

    /* =========================================
       FETCH REQUEST WITH LOCK
    ========================================= */

    $requestSql = "
        SELECT
            id,
            request_code,
            status,
            assigned_to,
            actual_cost,
            resolution_notes,
            completed_at
        FROM maintenance_requests
        WHERE id = ?
        FOR UPDATE
    ";

    $requestStmt = $conn->prepare($requestSql);

    if (!$requestStmt) {
        throw new Exception('Unable to prepare maintenance request query.');
    }

    $requestStmt->bind_param('i', $requestId);
    $requestStmt->execute();

    $requestResult = $requestStmt->get_result();
    $request = $requestResult->fetch_assoc();

    $requestStmt->close();

    if (!$request) {
        throw new Exception('Maintenance request not found.');
    }

    $oldStatus = (string)$request['status'];

    /* =========================================
       ASSIGNMENT ACCESS VALIDATION
    ========================================= */

    if (!$isManager) {

        if ((int)($request['assigned_to'] ?? 0) !== $adminId) {
            throw new Exception(
                'You can update only maintenance requests assigned to your account.'
            );
        }

        if (in_array($oldStatus, ['completed', 'cancelled'], true)) {
            throw new Exception(
                'This request is already closed. Contact your manager if further changes are required.'
            );
        }

        /*
         * Housekeeping can report work progress.
         * Assignment and reopening are manager-controlled.
         */

        $housekeepingStatuses = [
            'in_progress',
            'on_hold',
            'completed'
        ];

        if (!in_array($newStatus, $housekeepingStatuses, true)) {
            throw new Exception(
                'You are not permitted to select this status.'
            );
        }
    }

    /* =========================================
       STATUS WORKFLOW VALIDATION
    ========================================= */

    if ($newStatus === 'assigned') {

        if (empty($request['assigned_to'])) {
            throw new Exception(
                'Please assign this request to a staff member before setting its status to Assigned.'
            );
        }
    }

    if ($newStatus === 'completed' && $resolutionNotes === '') {
        throw new Exception(
            'Resolution notes are required before completing a maintenance request.'
        );
    }

    if (
        in_array($newStatus, ['on_hold', 'cancelled'], true) &&
        $newStatus !== $oldStatus &&
        $statusNotes === ''
    ) {
        throw new Exception(
            'Please provide a reason for putting this request on hold or cancelling it.'
        );
    }

    /* =========================================
       ACTUAL COST VALIDATION
    ========================================= */

    $oldActualCost = (float)$request['actual_cost'];

    if ($isManager) {

        if (
            $actualCostInput === '' ||
            !is_numeric($actualCostInput)
        ) {
            throw new Exception(
                'Please enter a valid actual repair cost.'
            );
        }

        $actualCost = (float)$actualCostInput;

        if (
            !is_finite($actualCost) ||
            $actualCost < 0 ||
            $actualCost > 99999999.99
        ) {
            throw new Exception(
                'Actual repair cost must be between ₹0 and ₹99,999,999.99.'
            );
        }

        $actualCost = round($actualCost, 2);

    } else {

        /*
         * Housekeeping cannot change financial records.
         * Preserve the existing actual cost.
         */

        $actualCost = $oldActualCost;
    }

    /* =========================================
       PREPARE HISTORY NOTES
    ========================================= */

    $historyNotes = [];

    if ($statusNotes !== '') {
        $historyNotes[] = 'Status update: ' . $statusNotes;
    }

    $oldResolution = (string)($request['resolution_notes'] ?? '');

    if ($resolutionNotes !== $oldResolution) {
        $historyNotes[] = 'Resolution notes updated.';
    }

    if (
        $isManager &&
        abs($actualCost - $oldActualCost) > 0.001
    ) {
        $historyNotes[] =
            'Actual repair cost updated to ₹' .
            number_format($actualCost, 2);
    }

    if ($newStatus === 'completed' && $oldStatus !== 'completed') {
        $historyNotes[] = 'Maintenance work marked as completed.';
    }

    if ($newStatus === 'cancelled' && $oldStatus !== 'cancelled') {
        $historyNotes[] = 'Maintenance request cancelled.';
    }

    $historyText = !empty($historyNotes)
        ? implode("\n", $historyNotes)
        : 'Maintenance request details saved.';

    /* =========================================
       UPDATE MAINTENANCE REQUEST
    ========================================= */

    $updateSql = "
        UPDATE maintenance_requests
        SET
            status = ?,
            actual_cost = ?,
            resolution_notes = ?,
            completed_at = CASE
                WHEN ? = 'completed'
                    THEN COALESCE(completed_at, NOW())
                ELSE NULL
            END
        WHERE id = ?
    ";

    $updateStmt = $conn->prepare($updateSql);

    if (!$updateStmt) {
        throw new Exception('Unable to prepare maintenance update query.');
    }

    $updateStmt->bind_param(
        'sdssi',
        $newStatus,
        $actualCost,
        $resolutionNotes,
        $newStatus,
        $requestId
    );

    if (!$updateStmt->execute()) {
        throw new Exception('Unable to update maintenance request.');
    }

    $updateStmt->close();

    /* =========================================
       INSERT ACTIVITY HISTORY
    ========================================= */

    $action = ($oldStatus !== $newStatus)
        ? 'Maintenance status updated'
        : 'Maintenance details updated';

    $historySql = "
        INSERT INTO maintenance_history (
            maintenance_request_id,
            performed_by,
            action,
            old_status,
            new_status,
            notes
        )
        VALUES (?, ?, ?, ?, ?, ?)
    ";

    $historyStmt = $conn->prepare($historySql);

    if (!$historyStmt) {
        throw new Exception('Unable to prepare maintenance history query.');
    }

    $historyStmt->bind_param(
        'iissss',
        $requestId,
        $adminId,
        $action,
        $oldStatus,
        $newStatus,
        $historyText
    );

    if (!$historyStmt->execute()) {
        throw new Exception('Unable to record maintenance activity.');
    }

    $historyStmt->close();

    /* =========================================
       COMMIT
    ========================================= */

    $conn->commit();

    header(
        'Location: view.php?id=' . $requestId .
        '&status_updated=1'
    );
    exit;

} catch (Throwable $e) {

    $conn->rollback();

    error_log(
        'Maintenance Status Update Error: ' .
        $e->getMessage()
    );

    maintenanceStatusRedirect(
        (int)$requestId,
        $e->getMessage()
    );
}
