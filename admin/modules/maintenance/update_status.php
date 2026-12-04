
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

function maintenanceStatusLabel(string $status): string
{
    $labels = [
        'open'        => 'Open',
        'assigned'    => 'Assigned',
        'in_progress' => 'In Progress',
        'on_hold'     => 'On Hold',
        'completed'   => 'Completed',
        'cancelled'   => 'Cancelled'
    ];

    return $labels[$status] ?? ucwords(
        str_replace('_', ' ', $status)
    );
}

function maintenanceStatusMoney($amount): string
{
    if ($amount === null || $amount === '') {
        return '—';
    }

    return '₹' . number_format((float)$amount, 2);
}

function maintenanceStatusRedirect(int $id, string $error): void
{
    header(
        'Location: view.php?id=' . $id .
        '&status_error=' . urlencode($error)
    );
    exit;
}

function maintenanceStatusPost(string $key): string
{
    if (
        !isset($_POST[$key]) ||
        is_array($_POST[$key]) ||
        is_object($_POST[$key])
    ) {
        return '';
    }

    return trim((string)$_POST[$key]);
}

function maintenanceStatusMoneyChanged($oldValue, $newValue): bool
{
    if ($oldValue === null || $oldValue === '') {
        return $newValue !== null && $newValue !== '';
    }

    if ($newValue === null || $newValue === '') {
        return true;
    }

    return abs((float)$oldValue - (float)$newValue) > 0.001;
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
   STAFF SESSION VALIDATION
========================================= */

if ($adminId <= 0) {
    maintenanceStatusRedirect(
        (int)$requestId,
        'Your staff session is invalid. Please log in again.'
    );
}

/* =========================================
   VERIFY STAFF ROLE
========================================= */

$roleStmt = $conn->prepare("
    SELECT role
    FROM admins
    WHERE id = ?
    LIMIT 1
");

if (!$roleStmt) {
    error_log(
        'HotelLux Maintenance Role Query Error: ' .
        $conn->error
    );

    maintenanceStatusRedirect(
        (int)$requestId,
        'Unable to verify your staff permissions. Please try again.'
    );
}

$roleStmt->bind_param('i', $adminId);

if (!$roleStmt->execute()) {
    $roleError = $roleStmt->error;
    $roleStmt->close();

    error_log(
        'HotelLux Maintenance Role Query Error: ' .
        $roleError
    );

    maintenanceStatusRedirect(
        (int)$requestId,
        'Unable to verify your staff permissions. Please try again.'
    );
}

$roleResult = $roleStmt->get_result();

$roleRow = $roleResult
    ? $roleResult->fetch_assoc()
    : null;

$roleStmt->close();

if (!$roleRow) {
    maintenanceStatusRedirect(
        (int)$requestId,
        'Your staff account could not be verified. Please log in again.'
    );
}

$currentRole = strtolower(
    trim((string)($roleRow['role'] ?? ''))
);

/*
 * Managers can update all maintenance requests.
 * Non-managers using this handler must be
 * Housekeeping staff.
 */

if (!$isManager && $currentRole !== 'housekeeping') {
    maintenanceStatusRedirect(
        (int)$requestId,
        'You are not permitted to update maintenance requests.'
    );
}

/* =========================================
   CSRF VALIDATION
========================================= */

$submittedToken = maintenanceStatusPost('csrf_token');

$sessionToken = (string)(
    $_SESSION['maintenance_csrf_token'] ?? ''
);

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

$newStatus = maintenanceStatusPost('status');

$actualCostInput = maintenanceStatusPost('actual_cost');

$resolutionNotes = maintenanceStatusPost('resolution_notes');

$statusNotes = maintenanceStatusPost('status_notes');

if (!in_array($newStatus, $allowedStatuses, true)) {
    maintenanceStatusRedirect(
        (int)$requestId,
        'Invalid maintenance status selected.'
    );
}

if (
    mb_strlen($resolutionNotes, 'UTF-8') > 10000 ||
    mb_strlen($statusNotes, 'UTF-8') > 10000
) {
    maintenanceStatusRedirect(
        (int)$requestId,
        'The notes cannot exceed 10,000 characters. Please shorten them.'
    );
}

/* =========================================
   ACTUAL COST VALIDATION
========================================= */

$actualCostProvided = (
    $isManager &&
    $actualCostInput !== ''
);

$actualCost = null;

if ($actualCostProvided) {

    if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $actualCostInput)) {
        maintenanceStatusRedirect(
            (int)$requestId,
            'Please enter a valid actual repair cost.'
        );
    }

    $actualCost = (float)$actualCostInput;

    if (
        !is_finite($actualCost) ||
        $actualCost < 0 ||
        $actualCost > 99999999.99
    ) {
        maintenanceStatusRedirect(
            (int)$requestId,
            'Actual repair cost must be between ₹0 and ₹99,999,999.99.'
        );
    }

    $actualCost = round($actualCost, 2);
}

/* =========================================
   DATABASE TRANSACTION
========================================= */

$transactionStarted = false;

try {

    if (!$conn->begin_transaction()) {
        throw new Exception(
            'Unable to start database transaction: ' .
            $conn->error
        );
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
        LIMIT 1
        FOR UPDATE
    ";

    $requestStmt = $conn->prepare($requestSql);

    if (!$requestStmt) {
        throw new Exception(
            'Maintenance request query preparation failed: ' .
            $conn->error
        );
    }

    $requestStmt->bind_param('i', $requestId);

    if (!$requestStmt->execute()) {
        $requestError = $requestStmt->error;
        $requestStmt->close();

        throw new Exception(
            'Maintenance request query failed: ' .
            $requestError
        );
    }

    $requestResult = $requestStmt->get_result();

    $request = $requestResult
        ? $requestResult->fetch_assoc()
        : null;

    $requestStmt->close();

    if (!$request) {
        throw new DomainException(
            'Maintenance request not found.'
        );
    }

    $oldStatus = (string)$request['status'];

    $roomId = $request['room_id'] !== null
        ? (int)$request['room_id']
        : null;

    $scheduledStart = $request['scheduled_start'];

    $scheduledEnd = $request['scheduled_end'];

    $oldActualCostRaw = $request['actual_cost'];

    $oldActualCost = (
        $oldActualCostRaw === null ||
        $oldActualCostRaw === ''
    )
        ? null
        : (float)$oldActualCostRaw;

    /* =========================================
       ASSIGNMENT ACCESS VALIDATION
    ========================================= */

    if (!$isManager) {

        if (
            (int)($request['assigned_to'] ?? 0) !== $adminId
        ) {
            throw new DomainException(
                'You can update only maintenance requests assigned to your account.'
            );
        }

        if (
            in_array(
                $oldStatus,
                ['completed', 'cancelled'],
                true
            )
        ) {
            throw new DomainException(
                'This request is already closed. Contact your manager if further changes are required.'
            );
        }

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

    if (
        $newStatus === 'assigned' &&
        empty($request['assigned_to'])
    ) {
        throw new DomainException(
            'Please assign this request to a staff member before setting its status to Assigned.'
        );
    }

    if (
        $newStatus === 'completed' &&
        $resolutionNotes === ''
    ) {
        throw new DomainException(
            'Resolution notes are required before completing a maintenance request.'
        );
    }

    if (
        in_array(
            $newStatus,
            ['on_hold', 'cancelled'],
            true
        ) &&
        $newStatus !== $oldStatus &&
        $statusNotes === ''
    ) {
        throw new DomainException(
            'Please provide a reason for putting this request on hold or cancelling it.'
        );
    }

    /* =========================================
       ACTUAL COST HANDLING
    ========================================= */

    $actualCostToSave = $oldActualCost;

    if ($actualCostProvided) {
        $actualCostToSave = $actualCost;
    }

    $actualCostChanged = (
        $actualCostProvided &&
        maintenanceStatusMoneyChanged(
            $oldActualCost,
            $actualCostToSave
        )
    );

    /* =========================================
       BOOKING CONFLICT VALIDATION
    ========================================= */

    $oldStatusIsActive = (
        !in_array(
            $oldStatus,
            ['completed', 'cancelled'],
            true
        ) &&
        !empty($scheduledStart)
    );

    $newStatusIsActive = (
        !in_array(
            $newStatus,
            ['completed', 'cancelled'],
            true
        ) &&
        !empty($scheduledStart)
    );

    /*
     * This handler does not change scheduled_start
     * or scheduled_end. Schedule modifications are
     * validated in edit.php.
     *
     * Reopening a closed request activates its
     * existing maintenance schedule again.
     */

    $requiresBookingCheck = (
        !$oldStatusIsActive &&
        $newStatusIsActive
    );

    if ($requiresBookingCheck) {

        /* =====================================
           LOCK AFFECTED ROOMS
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
                    'Room lock preparation failed: ' .
                    $conn->error
                );
            }

            $lockStmt->bind_param('i', $roomId);

            if (!$lockStmt->execute()) {
                $lockError = $lockStmt->error;
                $lockStmt->close();

                throw new Exception(
                    'Room lock failed: ' . $lockError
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
             * Property-wide maintenance affects
             * all rooms. Lock them in a consistent
             * order.
             */

            $lockResult = $conn->query("
                SELECT id
                FROM rooms
                ORDER BY id ASC
                FOR UPDATE
            ");

            if (!$lockResult) {
                throw new Exception(
                    'Property room locking failed: ' .
                    $conn->error
                );
            }

            while ($lockResult->fetch_assoc()) {
                // Locks remain held until transaction ends.
            }

            $lockResult->free();
        }

        /* =====================================
           CHECK EXISTING BOOKINGS
        ===================================== */

        $maintenanceStartDate = substr(
            (string)$scheduledStart,
            0,
            10
        );

        $maintenanceEndDate = (
            $scheduledEnd !== null &&
            $scheduledEnd !== ''
        )
            ? substr((string)$scheduledEnd, 0, 10)
            : null;

        $conflictSql = "
            SELECT id
            FROM orders
            WHERE booking_status IN ('confirmed', 'pending')
              AND (
                    booking_status = 'confirmed'
                    OR created_at >= DATE_SUB(
                        NOW(),
                        INTERVAL 15 MINUTE
                    )
              )
              AND check_out > ?
        ";

        if ($maintenanceEndDate !== null) {
            $conflictSql .= "
                AND booking_date <= ?
            ";
        }

        if ($roomId !== null) {
            $conflictSql .= "
                AND room_id = ?
            ";
        }

        $conflictSql .= "
            LIMIT 1
        ";

        $conflictStmt = $conn->prepare($conflictSql);

        if (!$conflictStmt) {
            throw new Exception(
                'Booking conflict query preparation failed: ' .
                $conn->error
            );
        }

        if (
            $maintenanceEndDate !== null &&
            $roomId !== null
        ) {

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
            $conflictError = $conflictStmt->error;
            $conflictStmt->close();

            throw new Exception(
                'Booking conflict query failed: ' .
                $conflictError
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

    /* =========================================
       PREPARE ACTIVITY HISTORY
    ========================================= */

    $historyChanges = [];

    $statusChanged = (
        $oldStatus !== $newStatus
    );

    if ($statusChanged) {

        $historyChanges[] = [
            'label' => 'Status',
            'old'   => maintenanceStatusLabel($oldStatus),
            'new'   => maintenanceStatusLabel($newStatus)
        ];
    }

    /* RESOLUTION NOTES */

    $oldResolution = (string)(
        $request['resolution_notes'] ?? ''
    );

    if ($resolutionNotes !== $oldResolution) {

        $historyChanges[] = [
            'label' => 'Resolution notes',
            'old'   => $oldResolution !== ''
                ? $oldResolution
                : '—',
            'new'   => $resolutionNotes !== ''
                ? $resolutionNotes
                : '—'
        ];
    }

    /* ACTUAL COST */

    if ($actualCostChanged) {

        $historyChanges[] = [
            'label' => 'Actual cost',
            'old'   => maintenanceStatusMoney(
                $oldActualCost
            ),
            'new'   => maintenanceStatusMoney(
                $actualCostToSave
            )
        ];
    }

    /* UPDATE REASON */

    if ($statusNotes !== '') {

        $historyChanges[] = [
            'label' => 'Update reason',
            'old'   => '—',
            'new'   => $statusNotes
        ];
    }

    if (empty($historyChanges)) {
        throw new DomainException(
            'No changes detected. Update the status, repair notes or actual cost before saving.'
        );
    }

    /* =========================================
       BUILD HISTORY JSON
    ========================================= */

    if ($statusChanged) {

        $historyMessage = 'Maintenance status updated.';

    } elseif ($actualCostChanged && count($historyChanges) === 1) {

        $historyMessage = 'Maintenance repair cost updated.';

    } else {

        $historyMessage = 'Maintenance request details updated.';
    }

    $historyPayload = [
        'version' => 1,
        'message' => $historyMessage,
        'changes' => $historyChanges
    ];

    $historyText = json_encode(
        $historyPayload,
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES |
        JSON_INVALID_UTF8_SUBSTITUTE
    );

    if ($historyText === false) {
        throw new Exception(
            'Unable to encode maintenance activity history: ' .
            json_last_error_msg()
        );
    }

    /* =========================================
       UPDATE MAINTENANCE REQUEST
    ========================================= */

    if ($actualCostProvided) {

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
            LIMIT 1
        ";

        $updateStmt = $conn->prepare($updateSql);

        if (!$updateStmt) {
            throw new Exception(
                'Maintenance update preparation failed: ' .
                $conn->error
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

    } else {

        $updateSql = "
            UPDATE maintenance_requests
            SET
                status = ?,
                resolution_notes = ?,
                completed_at = CASE
                    WHEN ? = 'completed'
                        THEN COALESCE(completed_at, NOW())
                    ELSE NULL
                END
            WHERE id = ?
            LIMIT 1
        ";

        $updateStmt = $conn->prepare($updateSql);

        if (!$updateStmt) {
            throw new Exception(
                'Maintenance update preparation failed: ' .
                $conn->error
            );
        }

        $updateStmt->bind_param(
            'sssi',
            $newStatus,
            $resolutionNotes,
            $newStatus,
            $requestId
        );
    }

    if (!$updateStmt->execute()) {
        $updateError = $updateStmt->error;
        $updateStmt->close();

        throw new Exception(
            'Maintenance update failed: ' .
            $updateError
        );
    }

    $updateStmt->close();

    /* =========================================
       VERIFY SAVED VALUES
    ========================================= */

    $verifyStmt = $conn->prepare("
        SELECT
            status,
            actual_cost,
            resolution_notes,
            completed_at
        FROM maintenance_requests
        WHERE id = ?
        LIMIT 1
    ");

    if (!$verifyStmt) {
        throw new Exception(
            'Maintenance verification preparation failed: ' .
            $conn->error
        );
    }

    $verifyStmt->bind_param('i', $requestId);

    if (!$verifyStmt->execute()) {
        $verifyError = $verifyStmt->error;
        $verifyStmt->close();

        throw new Exception(
            'Maintenance verification failed: ' .
            $verifyError
        );
    }

    $verifyResult = $verifyStmt->get_result();

    $savedRequest = $verifyResult
        ? $verifyResult->fetch_assoc()
        : null;

    $verifyStmt->close();

    if (!$savedRequest) {
        throw new Exception(
            'Unable to verify the saved maintenance request.'
        );
    }

    if ($savedRequest['status'] !== $newStatus) {
        throw new Exception(
            'Status verification failed after saving.'
        );
    }

    if (
        (string)($savedRequest['resolution_notes'] ?? '') !==
        $resolutionNotes
    ) {
        throw new Exception(
            'Resolution notes verification failed after saving.'
        );
    }

    /* VERIFY ACTUAL COST */

    if ($actualCostProvided) {

        if (
            $savedRequest['actual_cost'] === null ||
            abs(
                (float)$savedRequest['actual_cost'] -
                $actualCost
            ) > 0.001
        ) {
            throw new Exception(
                'Actual cost verification failed after saving.'
            );
        }

    } else {

        $savedActualCost = $savedRequest['actual_cost'];

        if (
            $oldActualCostRaw === null &&
            $savedActualCost !== null
        ) {
            throw new Exception(
                'Actual cost preservation verification failed.'
            );
        }

        if (
            $oldActualCostRaw !== null &&
            (
                $savedActualCost === null ||
                abs(
                    (float)$savedActualCost -
                    (float)$oldActualCostRaw
                ) > 0.001
            )
        ) {
            throw new Exception(
                'Actual cost preservation verification failed.'
            );
        }
    }

    /* =========================================
       DETERMINE HISTORY ACTION
    ========================================= */

    $actionType = $statusChanged
        ? 'status_updated'
        : 'request_updated';

    $action = $statusChanged
        ? 'Maintenance status updated'
        : 'Maintenance details updated';

    $historyOldStatus = $statusChanged
        ? $oldStatus
        : null;

    $historyNewStatus = $statusChanged
        ? $newStatus
        : null;

    /* =========================================
       INSERT ACTIVITY HISTORY
    ========================================= */

    $historySql = "
        INSERT INTO maintenance_history (
            maintenance_request_id,
            performed_by,
            action_type,
            old_status,
            new_status,
            notes,
            action
        )
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ";

    $historyStmt = $conn->prepare($historySql);

    if (!$historyStmt) {
        throw new Exception(
            'Maintenance history preparation failed: ' .
            $conn->error
        );
    }

    $historyStmt->bind_param(
        'iisssss',
        $requestId,
        $adminId,
        $actionType,
        $historyOldStatus,
        $historyNewStatus,
        $historyText,
        $action
    );

    if (!$historyStmt->execute()) {
        $historyError = $historyStmt->error;
        $historyStmt->close();

        throw new Exception(
            'Maintenance history insert failed: ' .
            $historyError
        );
    }

    $historyStmt->close();

    /* =========================================
       COMMIT TRANSACTION
    ========================================= */

    if (!$conn->commit()) {
        throw new Exception(
            'Database commit failed: ' .
            $conn->error
        );
    }

    $transactionStarted = false;

    /* =========================================
       SUCCESS REDIRECT
    ========================================= */

    header(
        'Location: view.php?id=' . $requestId .
        '&status_updated=1'
    );

    exit;

} catch (Throwable $e) {

    /* =========================================
       ROLLBACK
    ========================================= */

    if ($transactionStarted) {

        try {
            $conn->rollback();

        } catch (Throwable $rollbackError) {

            error_log(
                'HotelLux Maintenance Status Rollback Error: ' .
                $rollbackError->getMessage()
            );
        }
    }

    /* =========================================
       ERROR LOGGING
    ========================================= */

    error_log(
        'HotelLux Maintenance Status Update Error: ' .
        $e->getMessage() .
        ' | File: ' . $e->getFile() .
        ' | Line: ' . $e->getLine()
    );

    /* =========================================
       USER-FACING ERROR
    ========================================= */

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
