
<?php
date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/db.php';

hotelLuxRequirePermission('maintenance_manage');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$adminId = (int)($_SESSION['admin_id'] ?? 0);

/* =========================================
   HELPERS
========================================= */

function maintenanceEditEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function maintenanceEditDateInput($value): string
{
    if (empty($value)) {
        return '';
    }

    try {
        return (new DateTime($value))->format('Y-m-d\TH:i');
    } catch (Throwable $e) {
        return '';
    }
}

function maintenanceEditParseDate($value, $fieldName): ?string
{
    if ($value === '' || $value === null) {
        return null;
    }

    $date = DateTime::createFromFormat('Y-m-d\TH:i', $value);

    if (!$date || $date->format('Y-m-d\TH:i') !== $value) {
        throw new Exception('Please enter a valid ' . $fieldName . '.');
    }

    return $date->format('Y-m-d H:i:s');
}

function maintenanceEditMoney($value): string
{
    return '₹' . number_format((float)$value, 2);
}

function maintenanceEditHistoryValue($value): string
{
    if ($value === null || $value === '') {
        return '—';
    }

    return (string)$value;
}

function maintenanceEditHistoryDate($value): string
{
    if (empty($value) || $value === '0000-00-00 00:00:00') {
        return 'Not scheduled';
    }

    try {
        return (new DateTime($value))->format('d M Y, h:i A');
    } catch (Throwable $e) {
        return 'Not specified';
    }
}

/**
 * Normalize category values to database keys.
 */
function maintenanceEditNormalizeCategory($value): string
{
    $value = strtolower(trim((string)$value));
    $value = preg_replace('/[\s-]+/', '_', $value) ?? $value;

    return $value;
}

/**
 * Get a staff member's display name and role.
 */
function maintenanceEditGetStaffLabel(mysqli $conn, ?int $staffId): string
{
    if (!$staffId || $staffId <= 0) {
        return 'Unassigned';
    }

    $stmt = $conn->prepare("
        SELECT name, role
        FROM admins
        WHERE id = ?
        LIMIT 1
    ");

    if (!$stmt) {
        return 'Staff member unavailable';
    }

    $stmt->bind_param('i', $staffId);

    if (!$stmt->execute()) {
        $stmt->close();
        return 'Staff member unavailable';
    }

    $result = $stmt->get_result();
    $staff = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    if (!$staff) {
        return 'Staff member unavailable';
    }

    $name = trim((string)($staff['name'] ?? 'Staff member'));
    $role = trim((string)($staff['role'] ?? ''));

    return $role !== ''
        ? $name . ' — ' . ucfirst($role)
        : $name;
}

/**
 * Get a room's display name.
 */
function maintenanceEditGetRoomLabel(mysqli $conn, ?int $roomId): string
{
    if (!$roomId || $roomId <= 0) {
        return 'Property-wide / Common Area';
    }

    $stmt = $conn->prepare("
        SELECT name
        FROM rooms
        WHERE id = ?
        LIMIT 1
    ");

    if (!$stmt) {
        return 'Room unavailable';
    }

    $stmt->bind_param('i', $roomId);

    if (!$stmt->execute()) {
        $stmt->close();
        return 'Room unavailable';
    }

    $result = $stmt->get_result();
    $room = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    return $room
        ? (string)$room['name']
        : 'Room unavailable';
}

/**
 * Add a field change to the structured history.
 */
function maintenanceEditAddHistoryChange(
    array &$changes,
    string $label,
    $oldValue,
    $newValue
): void {
    $oldValue = (string)$oldValue;
    $newValue = (string)$newValue;

    if ($oldValue === $newValue) {
        return;
    }

    $changes[] = [
        'label' => $label,
        'old'   => maintenanceEditHistoryValue($oldValue),
        'new'   => maintenanceEditHistoryValue($newValue)
    ];
}

/* =========================================
   CATEGORY CONFIGURATION
========================================= */

$categories = [
    'plumbing'          => 'Plumbing',
    'electrical'        => 'Electrical',
    'air_conditioning'  => 'Air Conditioning',
    'furniture'         => 'Furniture',
    'housekeeping'      => 'Housekeeping',
    'appliance'         => 'Appliance',
    'internet_network'  => 'Internet & Network',
    'safety_security'   => 'Safety & Security',
    'civil_structural'  => 'Civil & Structural',
    'other'             => 'Other'
];

$allowedCategories = array_keys($categories);

/* =========================================
   REQUEST ID
========================================= */

$requestId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$requestId || $requestId < 1) {
    header('Location: index.php');
    exit;
}

/* =========================================
   LOAD REQUEST
========================================= */

$stmt = $conn->prepare("
    SELECT *
    FROM maintenance_requests
    WHERE id = ?
    LIMIT 1
");

if (!$stmt) {
    error_log('Maintenance Edit Load Error: ' . $conn->error);
    die('Unable to load maintenance request.');
}

$stmt->bind_param('i', $requestId);

if (!$stmt->execute()) {
    error_log('Maintenance Edit Load Error: ' . $stmt->error);
    $stmt->close();
    die('Unable to load maintenance request.');
}

$requestResult = $stmt->get_result();
$request = $requestResult ? $requestResult->fetch_assoc() : null;
$stmt->close();

if (!$request) {
    header('Location: index.php?error=request_not_found');
    exit;
}

/* =========================================
   CSRF TOKEN
========================================= */

if (empty($_SESSION['maintenance_edit_csrf'])) {
    $_SESSION['maintenance_edit_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['maintenance_edit_csrf'];

$error = '';
$warning = '';

/* =========================================
   FORM DEFAULTS
========================================= */

$existingCategory = maintenanceEditNormalizeCategory(
    $request['category'] ?? 'other'
);

$form = [
    'title'            => $request['title'],
    'description'      => $request['description'],
    'room_id'          => $request['room_id'],
    'category'         => $existingCategory,
    'priority'         => $request['priority'],
    'assigned_to'      => $request['assigned_to'],
    'scheduled_start'  => maintenanceEditDateInput($request['scheduled_start']),
    'scheduled_end'    => maintenanceEditDateInput($request['scheduled_end']),
    'due_at'           => maintenanceEditDateInput($request['due_at']),
    'estimated_cost'   => $request['estimated_cost'],
    'actual_cost'      => $request['actual_cost'],
    'resolution_notes' => $request['resolution_notes']
];

/* =========================================
   HANDLE FORM SUBMISSION
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    foreach ($form as $key => $value) {
        if (isset($_POST[$key]) && !is_array($_POST[$key])) {
            $form[$key] = trim((string)$_POST[$key]);
        }
    }

    $transactionStarted = false;

    try {

        /* CSRF VALIDATION */

        $submittedToken = $_POST['csrf_token'] ?? '';

        if (
            !is_string($submittedToken) ||
            !hash_equals($csrfToken, $submittedToken)
        ) {
            throw new Exception(
                'Your session expired. Please refresh the page and try again.'
            );
        }

        if ($adminId <= 0) {
            throw new Exception('Invalid staff session. Please log in again.');
        }

        /* ENSURE ASSIGNMENT FIELD WAS SUBMITTED */

        if (
            !array_key_exists('assigned_to', $_POST) ||
            is_array($_POST['assigned_to'])
        ) {
            throw new Exception(
                'Staff assignment field was not submitted. Please refresh the page and try again.'
            );
        }

        /* BASIC VALIDATION */

        $title = trim($form['title']);
        $description = trim($form['description']);
        $category = maintenanceEditNormalizeCategory($form['category']);
        $priority = $form['priority'];

        $form['category'] = $category;

        if ($title === '') {
            throw new Exception('Maintenance title is required.');
        }

        if (mb_strlen($title) > 200) {
            throw new Exception('Maintenance title cannot exceed 200 characters.');
        }

        if (mb_strlen($description) > 10000) {
            throw new Exception('Description cannot exceed 10,000 characters.');
        }

        /*
         * Only allow configured categories.
         * An existing legacy category may remain unchanged,
         * but arbitrary new categories are not accepted.
         */

        $isAllowedCategory = in_array(
            $category,
            $allowedCategories,
            true
        );

        $isExistingLegacyCategory = (
            $category === $existingCategory &&
            !in_array($existingCategory, $allowedCategories, true)
        );

        if (!$isAllowedCategory && !$isExistingLegacyCategory) {
            throw new Exception('Please select a valid maintenance category.');
        }

        if (!in_array($priority, ['low', 'medium', 'high', 'urgent'], true)) {
            throw new Exception('Please select a valid priority.');
        }

        /* ROOM VALIDATION */

        $roomId = null;

        if ($form['room_id'] !== '') {
            if (!ctype_digit((string)$form['room_id'])) {
                throw new Exception('Please select a valid room.');
            }

            $roomId = (int)$form['room_id'];

            if ($roomId <= 0) {
                throw new Exception('Please select a valid room.');
            }
        }

        /* STAFF VALIDATION */

        $assignedTo = null;
        $assignedRole = null;

        if ($form['assigned_to'] !== '') {

            if (!ctype_digit((string)$form['assigned_to'])) {
                throw new Exception('Please select a valid staff member.');
            }

            $assignedTo = (int)$form['assigned_to'];

            if ($assignedTo <= 0) {
                throw new Exception('Please select a valid staff member.');
            }

            $staffStmt = $conn->prepare("
                SELECT id, name, role
                FROM admins
                WHERE id = ?
                  AND status = 'active'
                LIMIT 1
            ");

            if (!$staffStmt) {
                throw new Exception(
                    'Unable to validate assigned staff: ' . $conn->error
                );
            }

            $staffStmt->bind_param('i', $assignedTo);

            if (!$staffStmt->execute()) {
                $staffError = $staffStmt->error;
                $staffStmt->close();

                throw new Exception(
                    'Unable to validate assigned staff: ' . $staffError
                );
            }

            $staffResult = $staffStmt->get_result();
            $staffRecord = $staffResult ? $staffResult->fetch_assoc() : null;
            $staffStmt->close();

            if (!$staffRecord) {
                throw new Exception(
                    'Selected staff member is not active or does not exist.'
                );
            }

            $assignedRole = strtolower(trim($staffRecord['role'] ?? ''));
        }

        /* DATE VALIDATION */

        $scheduledStart = maintenanceEditParseDate(
            $form['scheduled_start'],
            'scheduled start'
        );

        $scheduledEnd = maintenanceEditParseDate(
            $form['scheduled_end'],
            'scheduled end'
        );

        $dueAt = maintenanceEditParseDate(
            $form['due_at'],
            'due date'
        );

        if (
            $scheduledStart !== null &&
            $scheduledEnd !== null &&
            strtotime($scheduledEnd) <= strtotime($scheduledStart)
        ) {
            throw new Exception(
                'Scheduled end must be later than scheduled start.'
            );
        }

        if (
            $dueAt !== null &&
            $scheduledStart !== null &&
            strtotime($dueAt) < strtotime($scheduledStart)
        ) {
            throw new Exception(
                'Due date cannot be earlier than the scheduled start.'
            );
        }

        /* COST VALIDATION */

        $estimatedCostInput = $form['estimated_cost'];
        $actualCostInput = $form['actual_cost'];

        if (
            $estimatedCostInput === '' ||
            !is_numeric($estimatedCostInput) ||
            (float)$estimatedCostInput < 0
        ) {
            throw new Exception('Please enter a valid estimated cost.');
        }

        if (
            $actualCostInput === '' ||
            !is_numeric($actualCostInput) ||
            (float)$actualCostInput < 0
        ) {
            throw new Exception('Please enter a valid actual cost.');
        }

        $estimatedCost = (float)$estimatedCostInput;
        $actualCost = (float)$actualCostInput;

        if (
            !is_finite($estimatedCost) ||
            !is_finite($actualCost) ||
            $estimatedCost > 99999999.99 ||
            $actualCost > 99999999.99
        ) {
            throw new Exception('Maintenance cost exceeds the allowed limit.');
        }

        $estimatedCost = round($estimatedCost, 2);
        $actualCost = round($actualCost, 2);

        $resolutionNotes = trim($form['resolution_notes']);

        if (mb_strlen($resolutionNotes) > 10000) {
            throw new Exception(
                'Resolution notes cannot exceed 10000 characters.'
            );
        }

        /* =====================================
           START TRANSACTION
        ===================================== */

        if (!$conn->begin_transaction()) {
            throw new Exception(
                'Unable to start database transaction: ' . $conn->error
            );
        }

        $transactionStarted = true;

        /* LOCK REQUEST */

        $lockRequestStmt = $conn->prepare("
            SELECT *
            FROM maintenance_requests
            WHERE id = ?
            LIMIT 1
            FOR UPDATE
        ");

        if (!$lockRequestStmt) {
            throw new Exception(
                'Unable to lock maintenance request: ' . $conn->error
            );
        }

        $lockRequestStmt->bind_param('i', $requestId);

        if (!$lockRequestStmt->execute()) {
            $lockError = $lockRequestStmt->error;
            $lockRequestStmt->close();

            throw new Exception(
                'Unable to lock maintenance request: ' . $lockError
            );
        }

        $lockedResult = $lockRequestStmt->get_result();
        $lockedRequest = $lockedResult
            ? $lockedResult->fetch_assoc()
            : null;

        $lockRequestStmt->close();

        if (!$lockedRequest) {
            throw new Exception('Maintenance request no longer exists.');
        }

        /* ASSIGNMENT AND STATUS */

        $oldStatus = (string)$lockedRequest['status'];
        $newStatus = $oldStatus;

        $oldAssignedTo = $lockedRequest['assigned_to'] !== null
            ? (int)$lockedRequest['assigned_to']
            : null;

        $assignmentChanged = ($oldAssignedTo !== $assignedTo);

        if (
            $assignmentChanged &&
            $oldStatus === 'open' &&
            $assignedTo !== null &&
            $assignedRole === 'housekeeping'
        ) {
            $newStatus = 'assigned';
        }

        $statusChanged = ($oldStatus !== $newStatus);

        /* LOCK ROOMS */

        $oldRoomId = $lockedRequest['room_id'] !== null
            ? (int)$lockedRequest['room_id']
            : null;

        if ($oldRoomId === null || $roomId === null) {

            $roomLockResult = $conn->query("
                SELECT id
                FROM rooms
                ORDER BY id ASC
                FOR UPDATE
            ");

            if (!$roomLockResult) {
                throw new Exception(
                    'Unable to lock property rooms: ' . $conn->error
                );
            }

            while ($roomLockResult->fetch_assoc()) {
                // Keep room locks until transaction completes.
            }

            $roomLockResult->free();

        } else {

            $roomIdsToLock = array_unique([$oldRoomId, $roomId]);
            sort($roomIdsToLock, SORT_NUMERIC);

            $roomLockStmt = $conn->prepare("
                SELECT id
                FROM rooms
                WHERE id = ?
                FOR UPDATE
            ");

            if (!$roomLockStmt) {
                throw new Exception(
                    'Unable to prepare room locking: ' . $conn->error
                );
            }

            foreach ($roomIdsToLock as $lockRoomId) {

                $lockRoomId = (int)$lockRoomId;
                $roomLockStmt->bind_param('i', $lockRoomId);

                if (!$roomLockStmt->execute()) {
                    $roomLockError = $roomLockStmt->error;
                    $roomLockStmt->close();

                    throw new Exception(
                        'Unable to lock maintenance room: ' . $roomLockError
                    );
                }

                $lockedRoomResult = $roomLockStmt->get_result();

                if (
                    !$lockedRoomResult ||
                    !$lockedRoomResult->fetch_assoc()
                ) {
                    $roomLockStmt->close();

                    throw new Exception(
                        'A selected room no longer exists.'
                    );
                }
            }

            $roomLockStmt->close();
        }

        /* VERIFY ROOM */

        if ($roomId !== null) {

            $verifyRoomStmt = $conn->prepare("
                SELECT id
                FROM rooms
                WHERE id = ?
                LIMIT 1
            ");

            if (!$verifyRoomStmt) {
                throw new Exception(
                    'Unable to verify selected room: ' . $conn->error
                );
            }

            $verifyRoomStmt->bind_param('i', $roomId);

            if (!$verifyRoomStmt->execute()) {
                $verifyRoomError = $verifyRoomStmt->error;
                $verifyRoomStmt->close();

                throw new Exception(
                    'Unable to verify selected room: ' . $verifyRoomError
                );
            }

            $verifyResult = $verifyRoomStmt->get_result();
            $roomExists = $verifyResult && $verifyResult->num_rows > 0;

            $verifyRoomStmt->close();

            if (!$roomExists) {
                throw new Exception('The selected room does not exist.');
            }
        }

        /* =====================================
           BOOKING CONFLICT CHECK
        ===================================== */

        $maintenanceBlocksBookings = (
            !in_array($newStatus, ['completed', 'cancelled'], true) &&
            $scheduledStart !== null
        );

        if ($maintenanceBlocksBookings) {

            $maintenanceStartDate = substr($scheduledStart, 0, 10);

            $maintenanceEndDate = $scheduledEnd !== null
                ? substr($scheduledEnd, 0, 10)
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
                    'Unable to check booking conflicts: ' . $conn->error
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
                    'Unable to check booking conflicts: ' . $conflictError
                );
            }

            $conflictResult = $conflictStmt->get_result();
            $bookingConflict = $conflictResult
                ? $conflictResult->fetch_assoc()
                : null;

            $conflictStmt->close();

            if ($bookingConflict) {
                throw new Exception(
                    'This maintenance schedule conflicts with an existing confirmed booking or active booking hold. Please choose another room or schedule.'
                );
            }
        }

        /* =====================================
           PREPARE FIELD-BY-FIELD HISTORY
        ===================================== */

        $changes = [];

        maintenanceEditAddHistoryChange(
            $changes,
            'Title',
            $lockedRequest['title'],
            $title
        );

        maintenanceEditAddHistoryChange(
            $changes,
            'Description',
            $lockedRequest['description'] ?? '',
            $description
        );

        if ($oldRoomId !== $roomId) {

            $oldRoomLabel = maintenanceEditGetRoomLabel(
                $conn,
                $oldRoomId
            );

            $newRoomLabel = maintenanceEditGetRoomLabel(
                $conn,
                $roomId
            );

            maintenanceEditAddHistoryChange(
                $changes,
                'Location',
                $oldRoomLabel,
                $newRoomLabel
            );
        }

        maintenanceEditAddHistoryChange(
            $changes,
            'Category',
            $lockedRequest['category'],
            $category
        );

        $oldPriorityLabel = ucfirst(
            (string)$lockedRequest['priority']
        );

        $newPriorityLabel = ucfirst($priority);

        maintenanceEditAddHistoryChange(
            $changes,
            'Priority',
            $oldPriorityLabel,
            $newPriorityLabel
        );

        if ($assignmentChanged) {

            $oldStaffLabel = maintenanceEditGetStaffLabel(
                $conn,
                $oldAssignedTo
            );

            $newStaffLabel = maintenanceEditGetStaffLabel(
                $conn,
                $assignedTo
            );

            maintenanceEditAddHistoryChange(
                $changes,
                'Assigned staff',
                $oldStaffLabel,
                $newStaffLabel
            );
        }

        maintenanceEditAddHistoryChange(
            $changes,
            'Scheduled start',
            maintenanceEditHistoryDate(
                $lockedRequest['scheduled_start'] ?? null
            ),
            maintenanceEditHistoryDate($scheduledStart)
        );

        maintenanceEditAddHistoryChange(
            $changes,
            'Scheduled end',
            maintenanceEditHistoryDate(
                $lockedRequest['scheduled_end'] ?? null
            ),
            maintenanceEditHistoryDate($scheduledEnd)
        );

        maintenanceEditAddHistoryChange(
            $changes,
            'Due date',
            maintenanceEditHistoryDate(
                $lockedRequest['due_at'] ?? null
            ),
            maintenanceEditHistoryDate($dueAt)
        );

        $oldEstimatedCost = number_format(
            (float)$lockedRequest['estimated_cost'],
            2,
            '.',
            ''
        );

        $newEstimatedCost = number_format(
            $estimatedCost,
            2,
            '.',
            ''
        );

        maintenanceEditAddHistoryChange(
            $changes,
            'Estimated cost',
            '₹' . $oldEstimatedCost,
            '₹' . $newEstimatedCost
        );

        $oldActualCost = number_format(
            (float)($lockedRequest['actual_cost'] ?? 0),
            2,
            '.',
            ''
        );

        $newActualCost = number_format(
            $actualCost,
            2,
            '.',
            ''
        );

        maintenanceEditAddHistoryChange(
            $changes,
            'Actual cost',
            '₹' . $oldActualCost,
            '₹' . $newActualCost
        );

        maintenanceEditAddHistoryChange(
            $changes,
            'Resolution notes',
            $lockedRequest['resolution_notes'] ?? '',
            $resolutionNotes
        );

        if ($statusChanged) {

            $statusLabels = [
                'open'        => 'Open',
                'assigned'    => 'Assigned',
                'in_progress' => 'In Progress',
                'on_hold'     => 'On Hold',
                'completed'   => 'Completed',
                'cancelled'   => 'Cancelled'
            ];

            maintenanceEditAddHistoryChange(
                $changes,
                'Status',
                $statusLabels[$oldStatus] ?? ucfirst($oldStatus),
                $statusLabels[$newStatus] ?? ucfirst($newStatus)
            );
        }

        if (empty($changes)) {
            throw new Exception(
                'No changes detected. Update at least one field before saving.'
            );
        }

        /* =====================================
           UPDATE MAINTENANCE REQUEST
        ===================================== */

        $updateStmt = $conn->prepare("
            UPDATE maintenance_requests
            SET
                room_id = ?,
                title = ?,
                description = ?,
                category = ?,
                priority = ?,
                assigned_to = ?,
                scheduled_start = ?,
                scheduled_end = ?,
                due_at = ?,
                status = ?,
                estimated_cost = ?,
                actual_cost = ?,
                resolution_notes = ?
            WHERE id = ?
            LIMIT 1
        ");

        if (!$updateStmt) {
            throw new Exception(
                'Unable to prepare maintenance update: ' . $conn->error
            );
        }

        $updateStmt->bind_param(
            'issssissssddsi',
            $roomId,
            $title,
            $description,
            $category,
            $priority,
            $assignedTo,
            $scheduledStart,
            $scheduledEnd,
            $dueAt,
            $newStatus,
            $estimatedCost,
            $actualCost,
            $resolutionNotes,
            $requestId
        );

        if (!$updateStmt->execute()) {
            $updateError = $updateStmt->error;
            $updateStmt->close();

            throw new Exception(
                'Unable to save maintenance changes: ' . $updateError
            );
        }

        $updateStmt->close();

        /* =====================================
           VERIFY SAVED VALUES
        ===================================== */

        $verifyStmt = $conn->prepare("
            SELECT
                assigned_to,
                actual_cost,
                resolution_notes
            FROM maintenance_requests
            WHERE id = ?
            LIMIT 1
        ");

        if (!$verifyStmt) {
            throw new Exception(
                'Unable to verify saved maintenance details: ' . $conn->error
            );
        }

        $verifyStmt->bind_param('i', $requestId);

        if (!$verifyStmt->execute()) {
            $verifyError = $verifyStmt->error;
            $verifyStmt->close();

            throw new Exception(
                'Unable to verify saved maintenance details: ' . $verifyError
            );
        }

        $verifyResult = $verifyStmt->get_result();
        $savedRequest = $verifyResult
            ? $verifyResult->fetch_assoc()
            : null;

        $verifyStmt->close();

        if (!$savedRequest) {
            throw new Exception(
                'Unable to verify saved maintenance request.'
            );
        }

        $savedAssignedTo = $savedRequest['assigned_to'] !== null
            ? (int)$savedRequest['assigned_to']
            : null;

        $savedActualCost = (float)$savedRequest['actual_cost'];

        $savedResolutionNotes = (string)(
            $savedRequest['resolution_notes'] ?? ''
        );

        if ($savedAssignedTo !== $assignedTo) {
            throw new Exception(
                'Staff assignment verification failed.'
            );
        }

        if (abs($savedActualCost - $actualCost) > 0.001) {
            throw new Exception(
                'Actual cost verification failed after saving.'
            );
        }

        if ($savedResolutionNotes !== $resolutionNotes) {
            throw new Exception(
                'Resolution notes verification failed after saving.'
            );
        }

        /* =====================================
           PREPARE STRUCTURED ACTIVITY HISTORY
        ===================================== */

        $historyMessage = 'Maintenance request details updated.';

        if ($statusChanged) {
            $historyMessage =
                'Maintenance request automatically changed from Open to Assigned after assigning it to Housekeeping.';
        } elseif ($assignmentChanged) {
            $historyMessage = 'Maintenance staff assignment updated.';
        }

        $historyPayload = [
            'version' => 1,
            'message' => $historyMessage,
            'changes' => $changes
        ];

        $historyNotes = json_encode(
            $historyPayload,
            JSON_UNESCAPED_UNICODE |
            JSON_INVALID_UTF8_SUBSTITUTE
        );

        if ($historyNotes === false) {
            throw new Exception(
                'Unable to encode maintenance activity history.'
            );
        }

        if ($statusChanged) {
            $historyActionType = 'status_updated';
            $historyAction = 'Maintenance status updated';
        } elseif ($assignmentChanged) {
            $historyActionType = 'assignment_updated';
            $historyAction = 'Maintenance assignment updated';
        } else {
            $historyActionType = 'request_updated';
            $historyAction = 'Maintenance request updated';
        }

        $historyOldStatus = $statusChanged ? $oldStatus : null;
        $historyNewStatus = $statusChanged ? $newStatus : null;

        /* =====================================
           INSERT ACTIVITY HISTORY
        ===================================== */

        $historyStmt = $conn->prepare("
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
        ");

        if (!$historyStmt) {
            throw new Exception(
                'Unable to prepare maintenance activity history: ' .
                $conn->error
            );
        }

        if (!$historyStmt->bind_param(
            'iisssss',
            $requestId,
            $adminId,
            $historyActionType,
            $historyOldStatus,
            $historyNewStatus,
            $historyNotes,
            $historyAction
        )) {
            $historyError = $historyStmt->error;
            $historyStmt->close();

            throw new Exception(
                'Unable to bind maintenance activity history: ' .
                $historyError
            );
        }

        if (!$historyStmt->execute()) {
            $historyError = $historyStmt->error;
            $historyStmt->close();

            throw new Exception(
                'Unable to save maintenance activity history: ' .
                $historyError
            );
        }

        $historyStmt->close();

        /* =====================================
           COMMIT BOTH OPERATIONS
        ===================================== */

        if (!$conn->commit()) {
            throw new Exception(
                'Unable to commit maintenance changes: ' . $conn->error
            );
        }

        $transactionStarted = false;

        $_SESSION['maintenance_edit_csrf'] = bin2hex(random_bytes(32));

        header(
            'Location: view.php?id=' . $requestId . '&status_updated=1'
        );
        exit;

    } catch (Throwable $e) {

        if ($transactionStarted) {
            try {
                $conn->rollback();
            } catch (Throwable $rollbackError) {
                error_log(
                    'Maintenance Rollback Error: ' .
                    $rollbackError->getMessage()
                );
            }
        }

        error_log(
            'HotelLux Maintenance Edit Error: ' .
            $e->getMessage() .
            ' | File: ' . $e->getFile() .
            ' | Line: ' . $e->getLine()
        );

        $error = $e->getMessage();
    }
}

/* =========================================
   LOAD ROOMS AND ACTIVE STAFF
========================================= */

$rooms = [];

$roomResult = $conn->query("
    SELECT id, name, status
    FROM rooms
    ORDER BY name ASC
");

if ($roomResult) {
    while ($row = $roomResult->fetch_assoc()) {
        $rooms[] = $row;
    }
}

$staff = [];

$staffResult = $conn->query("
    SELECT id, name, role
    FROM admins
    WHERE status = 'active'
    ORDER BY name ASC
");

if ($staffResult) {
    while ($row = $staffResult->fetch_assoc()) {
        $staff[] = $row;
    }
}

/* =========================================
   PAGE
========================================= */

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.maintenance-edit {
    max-width: 1250px;
    margin: 0 auto;
    padding: 24px;
    color: #272940;
}

.me-header {
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:15px;
    flex-wrap:wrap;
    margin-bottom:22px;
}

.me-heading h1 {
    margin:0 0 6px;
    font-size:26px;
    font-weight:750;
    color:#25263c;
}

.me-heading p {
    margin:0;
    color:#9093a3;
    font-size:13px;
}

.me-actions {
    display:flex;
    gap:9px;
}

.me-btn {
    display:inline-flex;
    align-items:center;
    justify-content:center;
    padding:10px 16px;
    border-radius:9px;
    text-decoration:none;
    font-size:13px;
    font-weight:700;
    border:1px solid #e6e6ef;
    cursor:pointer;
    transition:.2s ease;
}

.me-btn:hover {
    transform:translateY(-1px);
}

.me-btn-back {
    background:#fff;
    color:#55586c;
}

.me-btn-save {
    background:#5b4bdb;
    border-color:#5b4bdb;
    color:#fff;
}

.me-btn-save:hover {
    background:#4939c6;
    color:#fff;
}

.me-request-banner {
    background:linear-gradient(115deg,#282442,#44386f);
    padding:19px 23px;
    border-radius:13px;
    color:#fff;
    margin-bottom:20px;
}

.me-request-label {
    color:#c9c5e8;
    font-size:10px;
    font-weight:750;
    letter-spacing:1px;
    text-transform:uppercase;
    margin-bottom:6px;
}

.me-request-title {
    color:#fff;
    font-size:18px;
    font-weight:750;
    margin-bottom:5px;
}

.me-request-code {
    color:#d3cfeb;
    font-size:12px;
}

.me-alert {
    padding:13px 16px;
    border-radius:9px;
    font-size:13px;
    margin-bottom:18px;
    line-height:1.6;
}

.me-alert-error {
    background:#fff1f0;
    border:1px solid #ffd7d3;
    color:#b83e36;
}

.me-alert-info {
    background:#f0f3ff;
    border:1px solid #dfe5ff;
    color:#5365a6;
}

.me-alert-warning {
    background:#fff8e8;
    border:1px solid #f4dfaa;
    color:#88651b;
}

.me-form-layout {
    display:grid;
    grid-template-columns:minmax(0,1fr) 290px;
    gap:20px;
    align-items:start;
}

.me-main {
    display:flex;
    flex-direction:column;
    gap:18px;
    min-width:0;
}

.me-side {
    position:sticky;
    top:20px;
}

.me-card {
    background:#fff;
    border:1px solid #ececf3;
    border-radius:13px;
    padding:22px;
    box-shadow:0 4px 15px rgba(25,25,60,.035);
}

.me-card-heading {
    margin-bottom:20px;
}

.me-card-heading h3 {
    margin:0 0 5px;
    font-size:15px;
    font-weight:750;
    color:#292b43;
}

.me-card-heading p {
    margin:0;
    font-size:11px;
    color:#999cac;
}

.me-fields {
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:17px 20px;
}

.me-field {
    min-width:0;
}

.me-field.full {
    grid-column:1/-1;
}

.me-field label {
    display:block;
    margin-bottom:7px;
    font-size:12px;
    font-weight:700;
    color:#55586d;
}

.me-field label span {
    color:#df5555;
}

.me-field input,
.me-field select,
.me-field textarea {
    width:100%;
    box-sizing:border-box;
    padding:11px 12px;
    border:1px solid #e3e4ed;
    border-radius:8px;
    background:#fff;
    color:#303349;
    font-size:13px;
    outline:none;
    transition:border .2s,box-shadow .2s;
    font-family:inherit;
}

.me-field input:focus,
.me-field select:focus,
.me-field textarea:focus {
    border-color:#7769df;
    box-shadow:0 0 0 3px rgba(103,87,216,.10);
}

.me-field textarea {
    min-height:105px;
    resize:vertical;
    line-height:1.6;
}

.me-field small {
    display:block;
    margin-top:6px;
    color:#999cac;
    font-size:10px;
    line-height:1.5;
}

.me-field input[type="datetime-local"] {
    min-height:41px;
}

.me-side .me-card {
    margin-bottom:17px;
}

.me-summary-row {
    display:flex;
    justify-content:space-between;
    gap:10px;
    padding:11px 0;
    border-bottom:1px solid #f0f0f5;
    font-size:11px;
}

.me-summary-row:last-child {
    border-bottom:0;
}

.me-summary-label {
    color:#9699a8;
}

.me-summary-value {
    color:#33354a;
    font-weight:750;
    text-align:right;
}

.me-status-note {
    background:#f7f7fc;
    border-radius:9px;
    padding:13px;
    font-size:11px;
    color:#777b8e;
    line-height:1.7;
}

.me-form-footer {
    display:flex;
    justify-content:flex-end;
    gap:10px;
    padding-top:5px;
}

@media(max-width:950px) {
    .me-form-layout {
        grid-template-columns:1fr;
    }

    .me-side {
        position:static;
    }
}

@media(max-width:600px) {
    .maintenance-edit {
        padding:14px;
    }

    .me-heading h1 {
        font-size:22px;
    }

    .me-card {
        padding:17px;
    }

    .me-fields {
        grid-template-columns:1fr;
    }

    .me-field.full {
        grid-column:auto;
    }

    .me-actions {
        width:100%;
    }

    .me-actions .me-btn {
        flex:1;
    }

    .me-form-footer {
        flex-direction:column-reverse;
    }

    .me-form-footer .me-btn {
        width:100%;
        box-sizing:border-box;
    }
}
</style>

<div class="maintenance-edit">

    <div class="me-header">
        <div class="me-heading">
            <h1>Edit Maintenance Request</h1>
            <p>Update repair details, assignment, scheduling and costs.</p>
        </div>

        <div class="me-actions">
            <a href="view.php?id=<?= (int)$requestId ?>" class="me-btn me-btn-back">
                &larr; Back to Details
            </a>
        </div>
    </div>

    <div class="me-request-banner">
        <div class="me-request-label">Currently Editing</div>

        <div class="me-request-title">
            <?= maintenanceEditEscape($request['title']) ?>
        </div>

        <div class="me-request-code">
            <?= maintenanceEditEscape($request['request_code']) ?>
            &nbsp;·&nbsp;
            Current Status:
            <?= maintenanceEditEscape(ucwords(str_replace('_', ' ', $request['status']))) ?>
        </div>
    </div>

    <?php if ($error !== ''): ?>
        <div class="me-alert me-alert-error">
            <strong>Unable to save changes:</strong>
            <?= maintenanceEditEscape($error) ?>
        </div>
    <?php endif; ?>

    <?php if ($warning !== ''): ?>
        <div class="me-alert me-alert-warning">
            <strong>Maintenance details saved, but:</strong>
            <?= maintenanceEditEscape($warning) ?>
        </div>
    <?php endif; ?>

    <div class="me-alert me-alert-info">
        Changes to request details are automatically recorded in the activity timeline.
        When an Open request is assigned to Housekeeping, its status automatically changes to Assigned.
        Other existing statuses are not changed from this page.
    </div>

    <form method="POST" action="edit.php?id=<?= (int)$requestId ?>" autocomplete="off">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= maintenanceEditEscape($csrfToken) ?>"
        >

        <div class="me-form-layout">

            <div class="me-main">

                <!-- REQUEST INFORMATION -->

                <section class="me-card">

                    <div class="me-card-heading">
                        <h3>Request Information</h3>
                        <p>Update the maintenance issue and its location.</p>
                    </div>

                    <div class="me-fields">

                        <div class="me-field full">
                            <label for="title">
                                Maintenance Title <span>*</span>
                            </label>

                            <input
                                type="text"
                                id="title"
                                name="title"
                                maxlength="200"
                                required
                                value="<?= maintenanceEditEscape($form['title']) ?>"
                                placeholder="e.g. Air conditioning not working"
                            >
                        </div>

                        <div class="me-field">
                            <label for="category">
                                Category <span>*</span>
                            </label>

                            <select id="category" name="category" required>
                                <option value="">Select category</option>

                                <?php foreach ($categories as $value => $label): ?>
                                    <option
                                        value="<?= maintenanceEditEscape($value) ?>"
                                        <?= $form['category'] === $value ? 'selected' : '' ?>
                                    >
                                        <?= maintenanceEditEscape($label) ?>
                                    </option>
                                <?php endforeach; ?>

                                <?php if (
                                    !in_array($form['category'], $allowedCategories, true) &&
                                    $form['category'] !== ''
                                ): ?>
                                    <option
                                        value="<?= maintenanceEditEscape($form['category']) ?>"
                                        selected
                                    >
                                        <?= maintenanceEditEscape(
                                            ucwords(str_replace('_', ' ', $form['category']))
                                        ) ?>
                                        (Existing category)
                                    </option>
                                <?php endif; ?>
                            </select>

                            <small>
                                Select the maintenance department that best matches this issue.
                            </small>
                        </div>

                        <div class="me-field">
                            <label for="priority">
                                Priority <span>*</span>
                            </label>

                            <select id="priority" name="priority" required>
                                <?php foreach ([
                                    'low' => 'Low',
                                    'medium' => 'Medium',
                                    'high' => 'High',
                                    'urgent' => 'Urgent'
                                ] as $value => $label): ?>

                                    <option
                                        value="<?= maintenanceEditEscape($value) ?>"
                                        <?= $form['priority'] === $value ? 'selected' : '' ?>
                                    >
                                        <?= maintenanceEditEscape($label) ?>
                                    </option>

                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="me-field full">
                            <label for="room_id">Maintenance Location</label>

                            <select id="room_id" name="room_id">
                                <option value="">Property-wide / Common Area</option>

                                <?php foreach ($rooms as $room): ?>
                                    <option
                                        value="<?= (int)$room['id'] ?>"
                                        <?= (string)$form['room_id'] === (string)$room['id'] ? 'selected' : '' ?>
                                    >
                                        <?= maintenanceEditEscape($room['name']) ?>

                                        <?php if (!empty($room['status'])): ?>
                                            (<?= maintenanceEditEscape(ucfirst($room['status'])) ?>)
                                        <?php endif; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <small>
                                Select a room or leave it as property-wide maintenance.
                            </small>
                        </div>

                        <div class="me-field full">
                            <label for="description">Issue Description</label>

                            <textarea
                                id="description"
                                name="description"
                                maxlength="10000"
                                placeholder="Describe the problem, required repair or additional details..."
                            ><?= maintenanceEditEscape($form['description']) ?></textarea>
                        </div>

                    </div>
                </section>

                <!-- STAFF ASSIGNMENT -->

                <section class="me-card">

                    <div class="me-card-heading">
                        <h3>Staff Assignment</h3>
                        <p>Assign the maintenance request to an active staff member.</p>
                    </div>

                    <div class="me-fields">

                        <div class="me-field full">
                            <label for="assigned_to">Assigned Staff Member</label>

                            <select id="assigned_to" name="assigned_to">
                                <option value="">Unassigned</option>

                                <?php foreach ($staff as $member): ?>
                                    <option
                                        value="<?= (int)$member['id'] ?>"
                                        <?= (string)$form['assigned_to'] === (string)$member['id'] ? 'selected' : '' ?>
                                    >
                                        <?= maintenanceEditEscape($member['name']) ?>
                                        — <?= maintenanceEditEscape(ucfirst($member['role'])) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <small>
                                Only active HotelLux staff accounts are available for assignment.
                                Assigning an Open request to Housekeeping automatically changes its status to Assigned.
                            </small>
                        </div>

                    </div>
                </section>

                <!-- SCHEDULE -->

                <section class="me-card">

                    <div class="me-card-heading">
                        <h3>Schedule & Deadline</h3>
                        <p>Set the planned work period and expected completion deadline.</p>
                    </div>

                    <div class="me-fields">

                        <div class="me-field">
                            <label for="scheduled_start">Scheduled Start</label>

                            <input
                                type="datetime-local"
                                id="scheduled_start"
                                name="scheduled_start"
                                value="<?= maintenanceEditEscape($form['scheduled_start']) ?>"
                            >
                        </div>

                        <div class="me-field">
                            <label for="scheduled_end">Scheduled End</label>

                            <input
                                type="datetime-local"
                                id="scheduled_end"
                                name="scheduled_end"
                                value="<?= maintenanceEditEscape($form['scheduled_end']) ?>"
                            >
                        </div>

                        <div class="me-field full">
                            <label for="due_at">Due Date & Time</label>

                            <input
                                type="datetime-local"
                                id="due_at"
                                name="due_at"
                                value="<?= maintenanceEditEscape($form['due_at']) ?>"
                            >

                            <small>
                                Requests past this deadline will be marked overdue until completed or cancelled.
                            </small>
                        </div>

                    </div>
                </section>

                <!-- COST INFORMATION -->

                <section class="me-card">

                    <div class="me-card-heading">
                        <h3>Cost Information</h3>
                        <p>Update the planned repair budget and actual maintenance expense.</p>
                    </div>

                    <div class="me-fields">

                        <div class="me-field">
                            <label for="estimated_cost">Estimated Cost (₹)</label>

                            <input
                                type="number"
                                id="estimated_cost"
                                name="estimated_cost"
                                min="0"
                                max="99999999.99"
                                step="0.01"
                                required
                                value="<?= maintenanceEditEscape($form['estimated_cost']) ?>"
                            >
                        </div>

                        <div class="me-field">
                            <label for="actual_cost">Actual Cost (₹)</label>

                            <input
                                type="number"
                                id="actual_cost"
                                name="actual_cost"
                                min="0"
                                max="99999999.99"
                                step="0.01"
                                required
                                value="<?= maintenanceEditEscape($form['actual_cost']) ?>"
                            >
                        </div>

                    </div>
                </section>

                <!-- RESOLUTION NOTES -->

                <section class="me-card">

                    <div class="me-card-heading">
                        <h3>Resolution Notes</h3>
                        <p>Record repair findings, work performed and completion details.</p>
                    </div>

                    <div class="me-fields">

                        <div class="me-field full">
                            <label for="resolution_notes">
                                Repair / Resolution Notes
                            </label>

                            <textarea
                                id="resolution_notes"
                                name="resolution_notes"
                                maxlength="10000"
                                placeholder="Enter repair details, replaced parts, work performed or final observations..."
                            ><?= maintenanceEditEscape($form['resolution_notes']) ?></textarea>
                        </div>

                    </div>
                </section>

                <!-- FORM ACTIONS -->

                <div class="me-form-footer">

                    <a
                        href="view.php?id=<?= (int)$requestId ?>"
                        class="me-btn me-btn-back"
                    >
                        Cancel
                    </a>

                    <button type="submit" class="me-btn me-btn-save">
                        Save Changes
                    </button>

                </div>

            </div>

            <!-- SIDEBAR -->

            <aside class="me-side">

                <section class="me-card">

                    <div class="me-card-heading">
                        <h3>Request Summary</h3>
                        <p>Current request information.</p>
                    </div>

                    <div class="me-summary-row">
                        <span class="me-summary-label">Request ID</span>
                        <span class="me-summary-value">
                            <?= maintenanceEditEscape($request['request_code']) ?>
                        </span>
                    </div>

                    <div class="me-summary-row">
                        <span class="me-summary-label">Current Status</span>
                        <span class="me-summary-value">
                            <?= maintenanceEditEscape(
                                ucwords(str_replace('_', ' ', $request['status']))
                            ) ?>
                        </span>
                    </div>

                    <div class="me-summary-row">
                        <span class="me-summary-label">Reported On</span>
                        <span class="me-summary-value">
                            <?= !empty($request['reported_at'])
                                ? maintenanceEditEscape(date('d M Y', strtotime($request['reported_at'])))
                                : '—' ?>
                        </span>
                    </div>

                    <div class="me-summary-row">
                        <span class="me-summary-label">Estimated Cost</span>
                        <span class="me-summary-value">
                            <?= maintenanceEditMoney($request['estimated_cost']) ?>
                        </span>
                    </div>

                    <div class="me-summary-row">
                        <span class="me-summary-label">Actual Cost</span>
                        <span class="me-summary-value">
                            <?= maintenanceEditMoney($request['actual_cost']) ?>
                        </span>
                    </div>

                </section>

                <section class="me-card">

                    <div class="me-card-heading">
                        <h3>Important Information</h3>
                        <p>Before saving your changes.</p>
                    </div>

                    <div class="me-status-note">

                        <strong>Request status:</strong>
                        Assigning an Open request to Housekeeping automatically changes its status to Assigned.
                        Other statuses remain unchanged.

                        <br><br>

                        <strong>Activity tracking:</strong>
                        Each changed field is recorded with its previous and updated value.

                        <br><br>

                        <strong>Staff assignment:</strong>
                        Only active staff accounts can be assigned.

                        <br><br>

                        <strong>Booking protection:</strong>
                        Scheduled maintenance cannot overlap existing confirmed bookings or active booking holds.

                    </div>

                </section>

            </aside>

        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
