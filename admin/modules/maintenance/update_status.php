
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

if ($adminId <= 0) {
    maintenanceStatusRedirect(
        (int)$requestId,
        'Your staff session is invalid. Please log in again.'
    );
}

/* =========================================
   DATABASE TRANSACTION
========================================= */

$transactionStarted = false;

try {

    if (!$conn->begin_transaction()) {
        throw new Exception('Unable to start database transaction.');
    }

    $transactionStarted = true;

    /* =========================================
       FETCH REQUEST WITH LOCK
    ========================================= */

    $requestSql = "
        SELECT
            id,
            request_code,
            room_id,
            status,
            assigned_to,
            scheduled_start,
            scheduled_end,
            actual_cost,
            resolution_notes,
            completed_at
        FROM maintenance_requests
        WHERE id = ?
        FOR UPDATE
    ";

    $requestStmt = $conn->prepare($requestSql);

    if (!$requestStmt) {
        throw new Exception(
            'Maintenance request query preparation failed: ' . $conn->error
        );
    }

    $requestStmt->bind_param('i', $requestId);

    if (!$requestStmt->execute()) {
        throw new Exception(
            'Maintenance request query failed: ' . $requestStmt->error
        );
    }

    $requestResult = $requestStmt->get_result();
    $request = $requestResult
        ? $requestResult->fetch_assoc()
        : null;

    $requestStmt->close();

    if (!$request) {
        throw new DomainException('Maintenance request not found.');
    }

    $oldStatus = (string)$request['status'];

    $roomId = $request['room_id'] !== null
        ? (int)$request['room_id']
        : null;

    $scheduledStart = $request['scheduled_start'];
    $scheduledEnd = $request['scheduled_end'];

    /* =========================================
       ASSIGNMENT ACCESS VALIDATION
    ========================================= */

    if (!$isManager) {

        if ((int)($request['assigned_to'] ?? 0) !== $adminId) {
            throw new DomainException(
                'You can update only maintenance requests assigned to your account.'
            );
        }

        if (in_array($oldStatus, ['completed', 'cancelled'], true)) {
            throw new DomainException(
                'This request is already closed. Contact your manager if further changes are required.'
            );
        }

        /*
         * Housekeeping can update work progress.
         * Assignment and reopening remain manager-controlled.
         */

        $housekeepingStatuses = [
            'in_progress',
            'on_hold',
            'completed'
        ];

        if (!in_array($newStatus, $housekeepingStatuses, true)) {
            throw new DomainException(
                'You are not permitted to select this status.'
            );
        }
    }

    /* =========================================
       STATUS WORKFLOW VALIDATION
    ========================================= */

    if ($newStatus === 'assigned' && empty($request['assigned_to'])) {
        throw new DomainException(
            'Please assign this request to a staff member before setting its status to Assigned.'
        );
    }

    if ($newStatus === 'completed' && $resolutionNotes === '') {
        throw new DomainException(
            'Resolution notes are required before completing a maintenance request.'
        );
    }

    if (
        in_array($newStatus, ['on_hold', 'cancelled'], true) &&
        $newStatus !== $oldStatus &&
        $statusNotes === ''
    ) {
        throw new DomainException(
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
            throw new DomainException(
                'Please enter a valid actual repair cost.'
            );
        }

        $actualCost = (float)$actualCostInput;

        if (
            !is_finite($actualCost) ||
            $actualCost < 0 ||
            $actualCost > 99999999.99
        ) {
            throw new DomainException(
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
       CONCURRENCY PROTECTION

       Booking creation locks room rows before
       checking maintenance availability.

       Maintenance status changes use the same
       room locks before activating or deactivating
       a maintenance booking restriction.
    ========================================= */

    $oldStatusIsActive = !in_array(
        $oldStatus,
        ['completed', 'cancelled'],
        true
    ) && !empty($scheduledStart);

    $newStatusIsActive = !in_array(
        $newStatus,
        ['completed', 'cancelled'],
        true
    ) && !empty($scheduledStart);

    $blockingStateChanges = (
        $oldStatusIsActive !== $newStatusIsActive
    );

    if ($blockingStateChanges) {

        /* =====================================
           LOCK AFFECTED ROOM ROWS
        ===================================== */

        if ($roomId !== null) {

            $lockStmt = $conn->prepare("
                SELECT id
                FROM rooms
                WHERE id = ?
                FOR UPDATE
            ");

            if (!$lockStmt) {
                throw new Exception(
                    'Room lock preparation failed: ' . $conn->error
                );
            }

            $lockStmt->bind_param('i', $roomId);

            if (!$lockStmt->execute()) {
                throw new Exception(
                    'Room lock failed: ' . $lockStmt->error
                );
            }

            $lockedRoomResult = $lockStmt->get_result();

            $lockedRoom = $lockedRoomResult
                ? $lockedRoomResult->fetch_assoc()
                : null;

            $lockStmt->close();

            if (!$lockedRoom) {
                throw new DomainException(
                    'The room associated with this maintenance request no longer exists.'
                );
            }

        } else {

            /*
             * Property-wide maintenance affects every room.
             * Lock all room rows in ascending ID order.
             */

            $lockResult = $conn->query("
                SELECT id
                FROM rooms
                ORDER BY id ASC
                FOR UPDATE
            ");

            if (!$lockResult) {
                throw new Exception(
                    'Property room locking failed: ' . $conn->error
                );
            }

            while ($lockResult->fetch_assoc()) {
                // Locks remain held until commit or rollback.
            }

            $lockResult->free();
        }

        /* =====================================
           CHECK BOOKINGS BEFORE ACTIVATING
        ===================================== */

        if ($newStatusIsActive) {

            $maintenanceStartDate = substr(
                (string)$scheduledStart,
                0,
                10
            );

            $maintenanceEndDate = $scheduledEnd !== null
                ? substr((string)$scheduledEnd, 0, 10)
                : null;

            $conflictSql = "
                SELECT id
                FROM orders
                WHERE booking_status IN ('confirmed', 'pending')
                  AND (
                        booking_status = 'confirmed'
                        OR created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
                  )
                  AND check_out > ?
            ";

            if ($maintenanceEndDate !== null) {
                $conflictSql .= " AND booking_date <= ?";
            }

            if ($roomId !== null) {
                $conflictSql .= " AND room_id = ?";
            }

            $conflictSql .= " LIMIT 1";

            $conflictStmt = $conn->prepare($conflictSql);

            if (!$conflictStmt) {
                throw new Exception(
                    'Booking conflict query preparation failed: ' . $conn->error
                );
            }

            if ($maintenanceEndDate !== null && $roomId !== null) {

                $conflictStmt->bind_param(
                    'ssi',
                    $maintenanceStartDate,
                    $maintenanceEndDate,
                    $roomId
                );

            } elseif ($maintenanceEndDate !== null) {

                $conflictStmt->bind_param(
                    'ss',
                    $maintenanceStartDate,
                    $maintenanceEndDate
                );

            } elseif ($roomId !== null) {

                $conflictStmt->bind_param(
                    'si',
                    $maintenanceStartDate,
                    $roomId
                );

            } else {

                $conflictStmt->bind_param(
                    's',
                    $maintenanceStartDate
                );
            }

            if (!$conflictStmt->execute()) {
                throw new Exception(
                    'Booking conflict query failed: ' . $conflictStmt->error
                );
            }

            $conflictResult = $conflictStmt->get_result();

            $bookingConflict = $conflictResult
                ? $conflictResult->fetch_assoc()
                : null;

            $conflictStmt->close();

            if ($bookingConflict) {
                throw new DomainException(
                    'This maintenance schedule conflicts with an existing confirmed booking or active booking hold. Please choose another schedule or resolve the booking first.'
                );
            }
        }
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

    if (
        in_array($oldStatus, ['completed', 'cancelled'], true) &&
        !in_array($newStatus, ['completed', 'cancelled'], true)
    ) {
        $historyNotes[] = 'Maintenance request reopened.';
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
        throw new Exception(
            'Maintenance update preparation failed: ' . $conn->error
        );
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
        throw new Exception(
            'Maintenance update failed: ' . $updateStmt->error
        );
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
        throw new Exception(
            'Maintenance history preparation failed: ' . $conn->error
        );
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
        throw new Exception(
            'Maintenance history insert failed: ' . $historyStmt->error
        );
    }

    $historyStmt->close();

    /* =========================================
       COMMIT TRANSACTION
    ========================================= */

    if (!$conn->commit()) {
        throw new Exception('Database commit failed: ' . $conn->error);
    }

    $transactionStarted = false;

    header(
        'Location: view.php?id=' . $requestId .
        '&status_updated=1'
    );
    exit;

} catch (Throwable $e) {

    if ($transactionStarted) {
        $conn->rollback();
    }

    error_log(
        'HotelLux Maintenance Status Update Error: ' .
        $e->getMessage()
    );

    if ($e instanceof DomainException) {
        maintenanceStatusRedirect(
            (int)$requestId,
            $e->getMessage()
        );
    }

    maintenanceStatusRedirect(
        (int)$requestId,
        'Something went wrong while updating the maintenance request. Please try again.'
    );
}
