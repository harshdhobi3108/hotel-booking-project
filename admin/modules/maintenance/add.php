
<?php
date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/db.php';

hotelLuxRequirePermission('maintenance_manage');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$adminId = (int)($_SESSION['admin_id'] ?? 0);

function maintenanceAddEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$errors = [];

$old = [
    'title' => '',
    'description' => '',
    'room_id' => '',
    'category' => '',
    'priority' => 'medium',
    'assigned_to' => '',
    'scheduled_start' => '',
    'scheduled_end' => '',
    'due_at' => '',
    'estimated_cost' => '0.00'
];

/* =========================================
   CSRF PROTECTION
========================================= */

if (empty($_SESSION['maintenance_csrf'])) {
    $_SESSION['maintenance_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['maintenance_csrf'];

/* =========================================
   LOAD ROOMS
========================================= */

$rooms = [];

$roomResult = $conn->query("
    SELECT id, name, status
    FROM rooms
    ORDER BY name ASC
");

if ($roomResult) {
    while ($room = $roomResult->fetch_assoc()) {
        $rooms[] = $room;
    }
}

/* =========================================
   LOAD ACTIVE STAFF
========================================= */

$staff = [];

$staffResult = $conn->query("
    SELECT id, name, role
    FROM admins
    WHERE status = 'active'
    ORDER BY name ASC
");

if ($staffResult) {
    while ($member = $staffResult->fetch_assoc()) {
        $staff[] = $member;
    }
}

/* =========================================
   FORM SUBMISSION
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    foreach ($old as $key => $value) {
        if (isset($_POST[$key]) && !is_array($_POST[$key])) {
            $old[$key] = trim((string)$_POST[$key]);
        }
    }

    $submittedToken = (string)($_POST['csrf_token'] ?? '');

    if (!hash_equals($csrfToken, $submittedToken)) {
        $errors[] = 'Your session verification failed. Please refresh the page and try again.';
    }

    $title = $old['title'];
    $description = $old['description'];

    $roomId = $old['room_id'] === ''
        ? null
        : filter_var($old['room_id'], FILTER_VALIDATE_INT);

    $category = $old['category'];
    $priority = $old['priority'];

    $assignedTo = $old['assigned_to'] === ''
        ? null
        : filter_var($old['assigned_to'], FILTER_VALIDATE_INT);

    $allowedCategories = [
        'Electrical',
        'Plumbing',
        'Air Conditioning',
        'Furniture',
        'Housekeeping',
        'Appliance',
        'Internet & Network',
        'Safety & Security',
        'Civil & Structural',
        'Other'
    ];

    $allowedPriorities = ['low', 'medium', 'high', 'urgent'];

    /* =====================================
       BASIC VALIDATION
    ===================================== */

    if ($adminId <= 0) {
        $errors[] = 'Invalid staff session. Please log in again.';
    }

    if ($title === '') {
        $errors[] = 'Please enter a maintenance request title.';
    } elseif (mb_strlen($title) > 200) {
        $errors[] = 'The request title cannot exceed 200 characters.';
    }

    if (!in_array($category, $allowedCategories, true)) {
        $errors[] = 'Please select a valid maintenance category.';
    }

    if (!in_array($priority, $allowedPriorities, true)) {
        $errors[] = 'Please select a valid priority.';
    }

    if ($roomId !== null && ($roomId === false || $roomId <= 0)) {
        $errors[] = 'Please select a valid room.';
    }

    if ($assignedTo !== null && ($assignedTo === false || $assignedTo <= 0)) {
        $errors[] = 'Please select a valid staff member.';
    }

    if ($description !== '' && mb_strlen($description) > 10000) {
        $errors[] = 'The description is too long.';
    }

    $estimatedCost = filter_var(
        $old['estimated_cost'],
        FILTER_VALIDATE_FLOAT
    );

    if (
        $estimatedCost === false ||
        $estimatedCost < 0 ||
        $estimatedCost > 99999999.99
    ) {
        $errors[] = 'Please enter a valid estimated cost.';
    }

    /* =====================================
       DATE VALIDATION
    ===================================== */

    $scheduledStart = null;
    $scheduledEnd = null;
    $dueAt = null;

    $parseDate = function ($value) {

        if ($value === '') {
            return null;
        }

        $date = DateTime::createFromFormat('Y-m-d\TH:i', $value);

        if (!$date || $date->format('Y-m-d\TH:i') !== $value) {
            return false;
        }

        return $date->format('Y-m-d H:i:s');
    };

    $scheduledStart = $parseDate($old['scheduled_start']);
    $scheduledEnd = $parseDate($old['scheduled_end']);
    $dueAt = $parseDate($old['due_at']);

    if ($scheduledStart === false) {
        $errors[] = 'Please enter a valid scheduled start date.';
    }

    if ($scheduledEnd === false) {
        $errors[] = 'Please enter a valid scheduled end date.';
    }

    if ($dueAt === false) {
        $errors[] = 'Please enter a valid due date.';
    }

    if (
        $scheduledStart !== null &&
        $scheduledStart !== false &&
        $scheduledEnd !== null &&
        $scheduledEnd !== false &&
        strtotime($scheduledEnd) <= strtotime($scheduledStart)
    ) {
        $errors[] = 'Scheduled end must be later than scheduled start.';
    }

    if (
        $scheduledStart !== null &&
        $scheduledStart !== false &&
        $dueAt !== null &&
        $dueAt !== false &&
        strtotime($dueAt) < strtotime($scheduledStart)
    ) {
        $errors[] = 'The due date cannot be earlier than the scheduled start.';
    }

    /* =====================================
       VERIFY ROOM
    ===================================== */

    if (!$errors && $roomId !== null) {

        $stmt = $conn->prepare("
            SELECT id
            FROM rooms
            WHERE id = ?
            LIMIT 1
        ");

        if (!$stmt) {
            $errors[] = 'Unable to verify the selected room.';
            error_log('HotelLux Room Verification Error: ' . $conn->error);
        } else {

            $stmt->bind_param('i', $roomId);

            if (!$stmt->execute()) {
                $errors[] = 'Unable to verify the selected room.';
                error_log('HotelLux Room Verification Error: ' . $stmt->error);
            } else {

                $roomCheck = $stmt->get_result();

                if (!$roomCheck || !$roomCheck->fetch_assoc()) {
                    $errors[] = 'The selected room does not exist.';
                }
            }

            $stmt->close();
        }
    }

    /* =====================================
       VERIFY ASSIGNED STAFF
    ===================================== */

    if (!$errors && $assignedTo !== null) {

        $stmt = $conn->prepare("
            SELECT id
            FROM admins
            WHERE id = ?
              AND status = 'active'
            LIMIT 1
        ");

        if (!$stmt) {
            $errors[] = 'Unable to verify the selected staff member.';
            error_log('HotelLux Staff Verification Error: ' . $conn->error);
        } else {

            $stmt->bind_param('i', $assignedTo);

            if (!$stmt->execute()) {
                $errors[] = 'Unable to verify the selected staff member.';
                error_log('HotelLux Staff Verification Error: ' . $stmt->error);
            } else {

                $staffCheck = $stmt->get_result();

                if (!$staffCheck || !$staffCheck->fetch_assoc()) {
                    $errors[] = 'The selected staff member is unavailable or inactive.';
                }
            }

            $stmt->close();
        }
    }

    /* =====================================
       SAVE REQUEST
    ===================================== */

    if (!$errors) {

        $transactionStarted = false;

        try {

            if (!$conn->begin_transaction()) {
                throw new Exception(
                    'Unable to start database transaction: ' . $conn->error
                );
            }

            $transactionStarted = true;

            /* =====================================
               CONCURRENCY PROTECTION

               Booking creation also locks the room
               row using SELECT ... FOR UPDATE.

               We use the same lock here so a booking
               and maintenance request cannot pass
               their availability checks simultaneously.
            ===================================== */

            if ($scheduledStart !== null) {

                if ($roomId !== null) {

                    // Lock the selected room.
                    $lockStmt = $conn->prepare("
                        SELECT id
                        FROM rooms
                        WHERE id = ?
                        FOR UPDATE
                    ");

                    if (!$lockStmt) {
                        throw new Exception(
                            'Room lock prepare failed: ' . $conn->error
                        );
                    }

                    $lockStmt->bind_param('i', $roomId);

                    if (!$lockStmt->execute()) {
                        throw new Exception(
                            'Unable to lock selected room: ' . $lockStmt->error
                        );
                    }

                    $lockedRoom = $lockStmt->get_result();

                    if (!$lockedRoom || !$lockedRoom->fetch_assoc()) {
                        $lockStmt->close();
                        throw new Exception('Selected room no longer exists.');
                    }

                    $lockStmt->close();

                } else {

                    /*
                     * Property-wide maintenance affects every room.
                     * Lock all room rows in a consistent order.
                     */

                    $lockResult = $conn->query("
                        SELECT id
                        FROM rooms
                        ORDER BY id ASC
                        FOR UPDATE
                    ");

                    if (!$lockResult) {
                        throw new Exception(
                            'Unable to lock property rooms: ' . $conn->error
                        );
                    }

                    // Consume the result while retaining transaction locks.
                    while ($lockResult->fetch_assoc()) {
                        // Locks are held until commit or rollback.
                    }

                    $lockResult->free();
                }

                /* =====================================
                   CHECK EXISTING BOOKING CONFLICTS

                   Maintenance date range is inclusive:
                   start date through end date.

                   A booking conflicts when:
                   - its checkout is after maintenance starts
                   - its check-in is on/before maintenance ends

                   Pending bookings are considered active
                   only for their 15-minute hold period.
                ===================================== */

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
                        'Booking conflict check prepare failed: ' . $conn->error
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
                        'Booking conflict check failed: ' . $conflictStmt->error
                    );
                }

                $conflictResult = $conflictStmt->get_result();
                $bookingConflict = $conflictResult && $conflictResult->fetch_assoc();

                $conflictStmt->close();

                if ($bookingConflict) {

                    throw new Exception(
                        'This maintenance schedule conflicts with an existing confirmed booking or active booking hold. Please choose another schedule.'
                    );
                }
            }

            /* =====================================
               GENERATE UNIQUE REQUEST CODE
            ===================================== */

            $requestCode = 'MNT-' . date('Ymd') . '-' .
                strtoupper(bin2hex(random_bytes(3)));

            $initialStatus = $assignedTo !== null
                ? 'assigned'
                : 'open';

            /* =====================================
               INSERT MAINTENANCE REQUEST
            ===================================== */

            $stmt = $conn->prepare("
                INSERT INTO maintenance_requests (
                    request_code,
                    room_id,
                    title,
                    description,
                    category,
                    priority,
                    status,
                    reported_by,
                    assigned_to,
                    reported_at,
                    scheduled_start,
                    scheduled_end,
                    due_at,
                    estimated_cost
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?, ?)
            ");

            if (!$stmt) {
                throw new Exception(
                    'Maintenance request prepare failed: ' . $conn->error
                );
            }

            $types = 'sisssssii' . 'sss' . 'd';

            $stmt->bind_param(
                $types,
                $requestCode,
                $roomId,
                $title,
                $description,
                $category,
                $priority,
                $initialStatus,
                $adminId,
                $assignedTo,
                $scheduledStart,
                $scheduledEnd,
                $dueAt,
                $estimatedCost
            );

            if (!$stmt->execute()) {
                throw new Exception(
                    'Maintenance request insert failed: ' . $stmt->error
                );
            }

            $requestId = (int)$conn->insert_id;

            $stmt->close();

            if ($requestId <= 0) {
                throw new Exception('Maintenance request ID was not generated.');
            }

            /* =====================================
               INSERT CREATION HISTORY
            ===================================== */

            $historyAction = 'Request Created';

            $historyNotes = 'Maintenance request created by ' .
                ($_SESSION['admin_name'] ?? 'Staff');

            $historyStmt = $conn->prepare("
                INSERT INTO maintenance_history (
                    maintenance_request_id,
                    performed_by,
                    action,
                    old_status,
                    new_status,
                    notes
                )
                VALUES (?, ?, ?, NULL, ?, ?)
            ");

            if (!$historyStmt) {
                throw new Exception(
                    'Creation history prepare failed: ' . $conn->error
                );
            }

            $historyStmt->bind_param(
                'iisss',
                $requestId,
                $adminId,
                $historyAction,
                $initialStatus,
                $historyNotes
            );

            if (!$historyStmt->execute()) {
                throw new Exception(
                    'Creation history insert failed: ' . $historyStmt->error
                );
            }

            $historyStmt->close();

            /* =====================================
               INSERT STAFF ASSIGNMENT HISTORY
            ===================================== */

            if ($assignedTo !== null) {

                $assignmentAction = 'Staff Assigned';

                $assignmentNotes =
                    'Maintenance request assigned to staff ID ' . $assignedTo;

                $historyStmt = $conn->prepare("
                    INSERT INTO maintenance_history (
                        maintenance_request_id,
                        performed_by,
                        action,
                        old_status,
                        new_status,
                        notes
                    )
                    VALUES (?, ?, ?, ?, ?, ?)
                ");

                if (!$historyStmt) {
                    throw new Exception(
                        'Assignment history prepare failed: ' . $conn->error
                    );
                }

                $historyStmt->bind_param(
                    'iissss',
                    $requestId,
                    $adminId,
                    $assignmentAction,
                    $initialStatus,
                    $initialStatus,
                    $assignmentNotes
                );

                if (!$historyStmt->execute()) {
                    throw new Exception(
                        'Assignment history insert failed: ' . $historyStmt->error
                    );
                }

                $historyStmt->close();
            }

            /* =====================================
               COMMIT TRANSACTION
            ===================================== */

            if (!$conn->commit()) {
                throw new Exception('Database commit failed: ' . $conn->error);
            }

            $transactionStarted = false;

            $_SESSION['maintenance_success'] =
                'Maintenance request ' . $requestCode .
                ' created successfully.';

            header('Location: view.php?id=' . $requestId);
            exit;

        } catch (Throwable $e) {

            if ($transactionStarted) {
                $conn->rollback();
            }

            error_log(
                'HotelLux Maintenance Creation Error: ' .
                $e->getMessage()
            );

            // Show expected booking conflicts clearly.
            if (
                strpos(
                    $e->getMessage(),
                    'conflicts with an existing confirmed booking'
                ) !== false
            ) {
                $errors[] = $e->getMessage();
            } else {
                $errors[] =
                    'Something went wrong while creating the request. Please try again.';
            }
        }
    }
}

$pageTitle = 'Create Maintenance Request';

include __DIR__ . '/../../includes/header.php';
?>

<style>
.maintenance-form-page {
    padding: 24px;
    color: #252940;
}

.maintenance-form-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 22px;
}

.maintenance-form-header h1 {
    font-size: 24px;
    font-weight: 750;
    margin: 0 0 6px;
}

.maintenance-form-header p {
    font-size: 13px;
    color: #85899a;
    margin: 0;
}

.maintenance-back {
    display: inline-flex;
    padding: 10px 15px;
    border: 1px solid #e5e2ee;
    border-radius: 8px;
    color: #574794;
    background: #fff;
    text-decoration: none;
    font-size: 12px;
    font-weight: 700;
}

.maintenance-form-card {
    max-width: 1050px;
    background: #fff;
    border: 1px solid #e9e8f0;
    border-radius: 13px;
    overflow: hidden;
    box-shadow: 0 3px 12px rgba(32,36,58,.035);
}

.maintenance-form-section {
    padding: 23px;
    border-bottom: 1px solid #efedf4;
}

.maintenance-form-section:last-child {
    border-bottom: 0;
}

.maintenance-form-section h2 {
    font-size: 15px;
    font-weight: 750;
    margin: 0 0 5px;
}

.maintenance-form-section > p {
    font-size: 12px;
    color: #898c9b;
    margin: 0 0 20px;
}

.maintenance-form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
}

.maintenance-field.full {
    grid-column: 1 / -1;
}

.maintenance-field label {
    display: block;
    font-size: 12px;
    font-weight: 700;
    color: #45495e;
    margin-bottom: 8px;
}

.maintenance-field label span {
    color: #d34f58;
}

.maintenance-field input,
.maintenance-field select,
.maintenance-field textarea {
    width: 100%;
    border: 1px solid #e3e3ec;
    border-radius: 8px;
    padding: 11px 12px;
    color: #30344b;
    background: #fff;
    font-family: inherit;
    font-size: 13px;
    outline: none;
    transition: .2s;
}

.maintenance-field input:focus,
.maintenance-field select:focus,
.maintenance-field textarea:focus {
    border-color: #7766ba;
    box-shadow: 0 0 0 3px rgba(101,83,170,.09);
}

.maintenance-field textarea {
    resize: vertical;
    min-height: 115px;
}

.maintenance-field small {
    display: block;
    margin-top: 6px;
    color: #9699a6;
    font-size: 10px;
}

.maintenance-errors {
    max-width: 1050px;
    padding: 14px 17px;
    border-radius: 9px;
    background: #fff1f1;
    border: 1px solid #f4d3d3;
    color: #b43e46;
    margin-bottom: 18px;
    font-size: 12px;
}

.maintenance-errors ul {
    margin: 7px 0 0;
    padding-left: 19px;
}

.maintenance-form-footer {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    gap: 11px;
    padding: 19px 23px;
    background: #fbfaff;
    border-top: 1px solid #efedf4;
}

.maintenance-submit {
    border: 0;
    border-radius: 8px;
    padding: 12px 20px;
    background: #51439a;
    color: #fff;
    font-size: 12px;
    font-weight: 750;
    cursor: pointer;
}

.maintenance-submit:hover {
    background: #403477;
}

.maintenance-cancel {
    padding: 11px 17px;
    border: 1px solid #e5e2ee;
    border-radius: 8px;
    background: #fff;
    color: #696d80;
    text-decoration: none;
    font-size: 12px;
    font-weight: 700;
}

@media(max-width:650px) {
    .maintenance-form-page {
        padding: 15px;
    }

    .maintenance-form-grid {
        grid-template-columns: 1fr;
    }

    .maintenance-field.full {
        grid-column: auto;
    }

    .maintenance-form-section {
        padding: 17px;
    }

    .maintenance-form-footer {
        padding: 15px;
    }
}
</style>

<div class="maintenance-form-page">

    <div class="maintenance-form-header">
        <div>
            <h1>Create Maintenance Request</h1>
            <p>Record a repair, service issue or property maintenance task.</p>
        </div>

        <a href="index.php" class="maintenance-back">
            &larr; Back to Dashboard
        </a>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="maintenance-errors">
            <strong>Please correct the following:</strong>

            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= maintenanceAddEscape($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" class="maintenance-form-card">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= maintenanceAddEscape($csrfToken) ?>"
        >

        <div class="maintenance-form-section">

            <h2>Request Information</h2>
            <p>Describe the issue that requires attention.</p>

            <div class="maintenance-form-grid">

                <div class="maintenance-field full">
                    <label>Request Title <span>*</span></label>

                    <input
                        type="text"
                        name="title"
                        maxlength="200"
                        value="<?= maintenanceAddEscape($old['title']) ?>"
                        placeholder="e.g. Air conditioner not cooling"
                        required
                    >
                </div>

                <div class="maintenance-field">

                    <label>Maintenance Category <span>*</span></label>

                    <select name="category" required>
                        <option value="">Select category</option>

                        <?php
                        $categories = [
                            'Electrical',
                            'Plumbing',
                            'Air Conditioning',
                            'Furniture',
                            'Housekeeping',
                            'Appliance',
                            'Internet & Network',
                            'Safety & Security',
                            'Civil & Structural',
                            'Other'
                        ];

                        foreach ($categories as $categoryOption):
                        ?>

                            <option
                                value="<?= maintenanceAddEscape($categoryOption) ?>"
                                <?= $old['category'] === $categoryOption ? 'selected' : '' ?>
                            >
                                <?= maintenanceAddEscape($categoryOption) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="maintenance-field">

                    <label>Priority <span>*</span></label>

                    <select name="priority" required>

                        <?php foreach (['low', 'medium', 'high', 'urgent'] as $priorityOption): ?>

                            <option
                                value="<?= $priorityOption ?>"
                                <?= $old['priority'] === $priorityOption ? 'selected' : '' ?>
                            >
                                <?= ucfirst($priorityOption) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="maintenance-field full">

                    <label>Description</label>

                    <textarea
                        name="description"
                        maxlength="10000"
                        placeholder="Describe the problem, symptoms and any relevant details..."
                    ><?= maintenanceAddEscape($old['description']) ?></textarea>

                </div>

                <div class="maintenance-field">

                    <label>Location / Room</label>

                    <select name="room_id">

                        <option value="">Property-wide / Common Area</option>

                        <?php foreach ($rooms as $room): ?>

                            <option
                                value="<?= (int)$room['id'] ?>"
                                <?= (string)$old['room_id'] === (string)$room['id'] ? 'selected' : '' ?>
                            >
                                <?= maintenanceAddEscape($room['name']) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                    <small>
                        Leave blank for common-area or property-wide maintenance.
                    </small>

                </div>

            </div>
        </div>

        <div class="maintenance-form-section">

            <h2>Staff Assignment</h2>
            <p>Assign the maintenance request to an active staff account.</p>

            <div class="maintenance-form-grid">

                <div class="maintenance-field">

                    <label>Assign To</label>

                    <select name="assigned_to">

                        <option value="">Leave unassigned</option>

                        <?php foreach ($staff as $member): ?>

                            <option
                                value="<?= (int)$member['id'] ?>"
                                <?= (string)$old['assigned_to'] === (string)$member['id'] ? 'selected' : '' ?>
                            >
                                <?= maintenanceAddEscape($member['name']) ?>
                                (<?= maintenanceAddEscape(ucfirst($member['role'])) ?>)
                            </option>

                        <?php endforeach; ?>

                    </select>

                    <small>
                        Only active staff accounts can be assigned.
                    </small>

                </div>

            </div>
        </div>

        <div class="maintenance-form-section">

            <h2>Schedule & Cost</h2>
            <p>Set the planned work period, deadline and estimated expense.</p>

            <div class="maintenance-form-grid">

                <div class="maintenance-field">

                    <label>Scheduled Start</label>

                    <input
                        type="datetime-local"
                        name="scheduled_start"
                        value="<?= maintenanceAddEscape($old['scheduled_start']) ?>"
                    >

                </div>

                <div class="maintenance-field">

                    <label>Scheduled End</label>

                    <input
                        type="datetime-local"
                        name="scheduled_end"
                        value="<?= maintenanceAddEscape($old['scheduled_end']) ?>"
                    >

                </div>

                <div class="maintenance-field">

                    <label>Due Date</label>

                    <input
                        type="datetime-local"
                        name="due_at"
                        value="<?= maintenanceAddEscape($old['due_at']) ?>"
                    >

                </div>

                <div class="maintenance-field">

                    <label>Estimated Cost (₹)</label>

                    <input
                        type="number"
                        name="estimated_cost"
                        min="0"
                        max="99999999.99"
                        step="0.01"
                        value="<?= maintenanceAddEscape($old['estimated_cost']) ?>"
                    >

                </div>

            </div>
        </div>

        <div class="maintenance-form-footer">

            <a href="index.php" class="maintenance-cancel">
                Cancel
            </a>

            <button type="submit" class="maintenance-submit">
                Create Maintenance Request
            </button>

        </div>

    </form>

</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
