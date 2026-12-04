
<?php
date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/db.php';

/*
|--------------------------------------------------------------------------
| ACCESS CONTROL
|--------------------------------------------------------------------------
| Admin, Manager and Receptionist can create maintenance requests.
| The maintenance_create permission must also be added to auth_check.php.
*/

hotelLuxRequirePermission('maintenance_create');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$adminId = (int)($_SESSION['admin_id'] ?? 0);

function maintenanceAddEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/*
|--------------------------------------------------------------------------
| CATEGORY OPTIONS
|--------------------------------------------------------------------------
*/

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
$allowedPriorities = ['low', 'medium', 'high', 'urgent'];

$errors = [];

$old = [
    'title'            => '',
    'description'      => '',
    'room_id'          => '',
    'category'         => '',
    'priority'         => 'medium',
    'assigned_to'      => '',
    'scheduled_start'  => '',
    'scheduled_end'    => '',
    'due_at'           => '',
    'estimated_cost'   => '0.00'
];

/*
|--------------------------------------------------------------------------
| CSRF PROTECTION
|--------------------------------------------------------------------------
*/

if (
    empty($_SESSION['maintenance_csrf']) ||
    !is_string($_SESSION['maintenance_csrf'])
) {
    $_SESSION['maintenance_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['maintenance_csrf'];

/*
|--------------------------------------------------------------------------
| LOAD ROOMS
|--------------------------------------------------------------------------
*/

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

/*
|--------------------------------------------------------------------------
| LOAD ACTIVE STAFF
|--------------------------------------------------------------------------
*/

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

/*
|--------------------------------------------------------------------------
| FORM SUBMISSION
|--------------------------------------------------------------------------
*/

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

    $category = strtolower(trim($old['category']));
    $category = preg_replace('/[\s-]+/', '_', $category) ?? $category;
    $old['category'] = $category;

    $priority = $old['priority'];

    $assignedTo = $old['assigned_to'] === ''
        ? null
        : filter_var($old['assigned_to'], FILTER_VALIDATE_INT);

    /*
    |--------------------------------------------------------------------------
    | BASIC VALIDATION
    |--------------------------------------------------------------------------
    */

    if ($adminId <= 0) {
        $errors[] = 'Invalid staff session. Please log in again.';
    }

    // Database title column is varchar(180).
    if ($title === '') {
        $errors[] = 'Please enter a maintenance request title.';
    } elseif (mb_strlen($title) > 180) {
        $errors[] = 'The request title cannot exceed 180 characters.';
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

    if (mb_strlen($description) > 10000) {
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

    /*
    |--------------------------------------------------------------------------
    | DATE VALIDATION
    |--------------------------------------------------------------------------
    */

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

    /*
    |--------------------------------------------------------------------------
    | VERIFY ROOM
    |--------------------------------------------------------------------------
    */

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

    /*
    |--------------------------------------------------------------------------
    | VERIFY ASSIGNED STAFF
    |--------------------------------------------------------------------------
    */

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

    /*
    |--------------------------------------------------------------------------
    | DETERMINE REQUEST SCOPE
    |--------------------------------------------------------------------------
    | A selected room means room-level maintenance.
    | No selected room means property-wide maintenance.
    */

    $scope = ($roomId !== null) ? 'room' : 'property';

    /*
    |--------------------------------------------------------------------------
    | SAVE REQUEST
    |--------------------------------------------------------------------------
    */

    if (!$errors) {

        $transactionStarted = false;

        try {

            if (!$conn->begin_transaction()) {
                throw new Exception(
                    'Unable to start database transaction: ' . $conn->error
                );
            }

            $transactionStarted = true;

            /*
            |--------------------------------------------------------------------------
            | CONCURRENCY PROTECTION
            |--------------------------------------------------------------------------
            */

            if ($scheduledStart !== null) {

                if ($roomId !== null) {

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

                    while ($lockResult->fetch_assoc()) {
                        // Locks remain until transaction completion.
                    }

                    $lockResult->free();
                }

                /*
                |--------------------------------------------------------------------------
                | CHECK EXISTING BOOKING CONFLICTS
                |--------------------------------------------------------------------------
                */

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

            /*
            |--------------------------------------------------------------------------
            | GENERATE UNIQUE REQUEST CODE
            |--------------------------------------------------------------------------
            */

            $requestCode = 'MNT-' . date('Ymd') . '-' .
                strtoupper(bin2hex(random_bytes(3)));

            $initialStatus = $assignedTo !== null
                ? 'assigned'
                : 'open';

            /*
            |--------------------------------------------------------------------------
            | INSERT MAINTENANCE REQUEST
            |--------------------------------------------------------------------------
            */

            $stmt = $conn->prepare("
                INSERT INTO maintenance_requests (
                    request_code,
                    scope,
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
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?, ?)
            ");

            if (!$stmt) {
                throw new Exception(
                    'Maintenance request prepare failed: ' . $conn->error
                );
            }

            $types = 'ssisssssii' . 'sss' . 'd';

            $stmt->bind_param(
                $types,
                $requestCode,
                $scope,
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

            /*
            |--------------------------------------------------------------------------
            | INSERT CREATION HISTORY
            |--------------------------------------------------------------------------
            */

            $historyAction = 'Request Created';
            $historyActionType = 'created';

            $historyNotes = 'Maintenance request created by ' .
                ($_SESSION['admin_name'] ?? 'Staff');

            $historyStmt = $conn->prepare("
                INSERT INTO maintenance_history (
                    maintenance_request_id,
                    performed_by,
                    action_type,
                    action,
                    old_status,
                    new_status,
                    notes
                )
                VALUES (?, ?, ?, ?, NULL, ?, ?)
            ");

            if (!$historyStmt) {
                throw new Exception(
                    'Creation history prepare failed: ' . $conn->error
                );
            }

            $historyStmt->bind_param(
                'iissss',
                $requestId,
                $adminId,
                $historyActionType,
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

            /*
            |--------------------------------------------------------------------------
            | INSERT STAFF ASSIGNMENT HISTORY
            |--------------------------------------------------------------------------
            */

            if ($assignedTo !== null) {

                $assignmentAction = 'Staff Assigned';
                $assignmentActionType = 'assigned';

                $assignmentNotes =
                    'Maintenance request assigned to staff ID ' . $assignedTo;

                $historyStmt = $conn->prepare("
                    INSERT INTO maintenance_history (
                        maintenance_request_id,
                        performed_by,
                        action_type,
                        action,
                        old_status,
                        new_status,
                        notes
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");

                if (!$historyStmt) {
                    throw new Exception(
                        'Assignment history prepare failed: ' . $conn->error
                    );
                }

                $historyStmt->bind_param(
                    'iisssss',
                    $requestId,
                    $adminId,
                    $assignmentActionType,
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

            /*
            |--------------------------------------------------------------------------
            | COMMIT TRANSACTION
            |--------------------------------------------------------------------------
            */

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
    --mf-ink: #20243a;
    --mf-muted: #777d91;
    --mf-border: #e8e9f1;
    --mf-purple: #5b4cc4;
    --mf-purple-dark: #45379f;
    --mf-surface: #ffffff;
    --mf-soft: #f7f7fc;

    max-width: 1440px;
    margin: 0 auto;
    padding: 28px;
    color: var(--mf-ink);
}

.mf-page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    flex-wrap: wrap;
    margin-bottom: 25px;
}

.mf-eyebrow {
    color: var(--mf-purple);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.5px;
    text-transform: uppercase;
    margin-bottom: 9px;
}

.mf-page-header h1 {
    margin: 0 0 7px;
    color: var(--mf-ink);
    font-size: clamp(23px, 2.3vw, 30px);
    line-height: 1.2;
    font-weight: 800;
    letter-spacing: -.7px;
}

.mf-page-header p {
    margin: 0;
    color: var(--mf-muted);
    font-size: 13px;
    line-height: 1.6;
}

.mf-header-actions {
    display: flex;
    align-items: center;
    gap: 10px;
}

.mf-back {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 42px;
    padding: 0 15px;
    border: 1px solid var(--mf-border);
    border-radius: 10px;
    color: #4d5268;
    background: #fff;
    text-decoration: none;
    font-size: 12px;
    font-weight: 700;
    transition: background .18s ease, border-color .18s ease, transform .18s ease;
}

.mf-back:hover {
    color: var(--mf-ink);
    background: #fafaff;
    border-color: #d7d5e8;
    transform: translateY(-1px);
}

.mf-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 280px;
    gap: 22px;
    align-items: start;
}

.mf-form-card {
    min-width: 0;
    overflow: hidden;
    background: var(--mf-surface);
    border: 1px solid var(--mf-border);
    border-radius: 16px;
    box-shadow: 0 8px 28px rgba(28, 30, 65, .045);
}

.mf-section {
    padding: 26px;
    border-bottom: 1px solid #eff0f5;
}

.mf-section:last-of-type {
    border-bottom: 0;
}

.mf-section-heading {
    display: flex;
    align-items: flex-start;
    gap: 13px;
    margin-bottom: 23px;
}

.mf-section-number {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
    flex: 0 0 32px;
    border-radius: 10px;
    background: #f0efff;
    color: var(--mf-purple);
    font-size: 11px;
    font-weight: 800;
}

.mf-section-heading h2 {
    margin: 1px 0 5px;
    color: #292d43;
    font-size: 15px;
    font-weight: 800;
    letter-spacing: -.2px;
}

.mf-section-heading p {
    margin: 0;
    color: #858a9c;
    font-size: 11px;
    line-height: 1.6;
}

.mf-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 19px 20px;
}

.mf-field {
    min-width: 0;
}

.mf-field-full {
    grid-column: 1 / -1;
}

.mf-field label {
    display: flex;
    align-items: center;
    gap: 4px;
    margin-bottom: 8px;
    color: #4b5065;
    font-size: 11px;
    font-weight: 750;
}

.mf-required {
    color: #c84c58;
}

.mf-field input,
.mf-field select,
.mf-field textarea {
    display: block;
    box-sizing: border-box;
    width: 100%;
    min-height: 43px;
    padding: 11px 12px;
    border: 1px solid #dfe1eb;
    border-radius: 9px;
    background: #fff;
    color: #30344b;
    font: inherit;
    font-size: 12px;
    outline: none;
    transition: border-color .18s ease, box-shadow .18s ease, background .18s ease;
}

.mf-field input:hover,
.mf-field select:hover,
.mf-field textarea:hover {
    border-color: #c9c9dc;
}

.mf-field input:focus,
.mf-field select:focus,
.mf-field textarea:focus {
    border-color: #796bd0;
    box-shadow: 0 0 0 3px rgba(104, 89, 199, .11);
}

.mf-field input::placeholder,
.mf-field textarea::placeholder {
    color: #a0a4b3;
}

.mf-field textarea {
    min-height: 116px;
    resize: vertical;
    line-height: 1.7;
}

.mf-field small {
    display: block;
    margin-top: 7px;
    color: #8b90a1;
    font-size: 10px;
    line-height: 1.55;
}

.mf-field select {
    cursor: pointer;
}

.mf-errors {
    display: flex;
    gap: 12px;
    max-width: 100%;
    margin-bottom: 20px;
    padding: 15px 17px;
    border: 1px solid #f2d5d5;
    border-radius: 11px;
    background: #fff7f6;
    color: #a73c43;
    font-size: 12px;
    line-height: 1.65;
}

.mf-error-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 23px;
    height: 23px;
    flex: 0 0 23px;
    border-radius: 50%;
    background: #ffe5e3;
    color: #b43d45;
    font-weight: 800;
}

.mf-errors strong {
    display: block;
    margin-bottom: 3px;
    font-weight: 800;
}

.mf-errors ul {
    margin: 5px 0 0;
    padding-left: 18px;
}

.mf-sidebar {
    display: flex;
    flex-direction: column;
    gap: 15px;
}

.mf-side-card {
    padding: 19px;
    border: 1px solid var(--mf-border);
    border-radius: 14px;
    background: #fff;
    box-shadow: 0 5px 18px rgba(28, 30, 65, .035);
}

.mf-side-card h3 {
    margin: 0 0 10px;
    color: #30344b;
    font-size: 12px;
    font-weight: 800;
}

.mf-side-card p {
    margin: 0;
    color: #777d91;
    font-size: 11px;
    line-height: 1.75;
}

.mf-side-mark {
    width: 34px;
    height: 34px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 14px;
    border-radius: 10px;
    background: #f0efff;
    color: var(--mf-purple);
    font-size: 14px;
    font-weight: 800;
}

.mf-side-list {
    display: flex;
    flex-direction: column;
    gap: 11px;
    margin: 13px 0 0;
    padding: 0;
    list-style: none;
}

.mf-side-list li {
    display: flex;
    align-items: flex-start;
    gap: 9px;
    color: #62687d;
    font-size: 11px;
    line-height: 1.6;
}

.mf-side-list li::before {
    content: "";
    width: 6px;
    height: 6px;
    flex: 0 0 6px;
    margin-top: 5px;
    border-radius: 50%;
    background: #8c80d9;
}

.mf-form-footer {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    gap: 11px;
    padding: 20px 26px;
    background: #fafaff;
    border-top: 1px solid #eff0f5;
}

.mf-cancel {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 42px;
    padding: 0 17px;
    border: 1px solid #e2e3ed;
    border-radius: 9px;
    background: #fff;
    color: #656b7f;
    text-decoration: none;
    font-size: 12px;
    font-weight: 700;
    transition: background .18s ease, border-color .18s ease;
}

.mf-cancel:hover {
    background: #f7f7fc;
    border-color: #d1d2e0;
    color: #363b52;
}

.mf-submit {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    min-height: 43px;
    padding: 0 20px;
    border: 1px solid var(--mf-purple);
    border-radius: 9px;
    background: var(--mf-purple);
    color: #fff;
    font-size: 12px;
    font-weight: 800;
    cursor: pointer;
    box-shadow: 0 4px 10px rgba(91, 76, 196, .16);
    transition: background .18s ease, border-color .18s ease, transform .18s ease, box-shadow .18s ease;
}

.mf-submit:hover {
    background: var(--mf-purple-dark);
    border-color: var(--mf-purple-dark);
    transform: translateY(-1px);
    box-shadow: 0 6px 14px rgba(91, 76, 196, .22);
}

.mf-submit:focus-visible,
.mf-cancel:focus-visible,
.mf-back:focus-visible {
    outline: 3px solid rgba(104, 89, 199, .25);
    outline-offset: 2px;
}

@media (max-width: 1100px) {
    .mf-layout {
        grid-template-columns: minmax(0, 1fr);
    }

    .mf-sidebar {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 680px) {
    .maintenance-form-page {
        padding: 16px;
    }

    .mf-section {
        padding: 19px;
    }

    .mf-grid {
        grid-template-columns: minmax(0, 1fr);
        gap: 17px;
    }

    .mf-field-full {
        grid-column: auto;
    }

    .mf-sidebar {
        grid-template-columns: minmax(0, 1fr);
    }

    .mf-form-footer {
        padding: 16px 19px;
        flex-wrap: wrap;
    }

    .mf-form-footer > a,
    .mf-form-footer > button {
        flex: 1 1 auto;
    }
}

@media (max-width: 420px) {
    .mf-page-header {
        align-items: flex-start;
    }

    .mf-header-actions,
    .mf-back {
        width: 100%;
    }

    .mf-form-footer {
        flex-direction: column-reverse;
        align-items: stretch;
    }

    .mf-form-footer > a,
    .mf-form-footer > button {
        width: 100%;
        box-sizing: border-box;
    }
}
</style>

<div class="maintenance-form-page">

    <header class="mf-page-header">
        <div>
            <div class="mf-eyebrow">HotelLux / Maintenance</div>
            <h1>Create Maintenance Request</h1>
            <p>Record a repair, service issue or property maintenance task.</p>
        </div>

        <div class="mf-header-actions">
            <a href="index.php" class="mf-back">
                <span aria-hidden="true">&larr;</span>
                Back to Dashboard
            </a>
        </div>
    </header>

    <?php if (!empty($errors)): ?>
        <div class="mf-errors" role="alert">
            <div class="mf-error-icon" aria-hidden="true">!</div>

            <div>
                <strong>Please correct the following:</strong>

                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= maintenanceAddEscape($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    <?php endif; ?>

    <div class="mf-layout">

        <form method="POST" class="mf-form-card">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= maintenanceAddEscape($csrfToken) ?>"
            >

            <section class="mf-section">

                <div class="mf-section-heading">
                    <div class="mf-section-number">01</div>

                    <div>
                        <h2>Request Information</h2>
                        <p>Describe the issue that requires attention.</p>
                    </div>
                </div>

                <div class="mf-grid">

                    <div class="mf-field mf-field-full">
                        <label for="maintenance_title">
                            Request Title <span class="mf-required">*</span>
                        </label>

                        <input
                            type="text"
                            id="maintenance_title"
                            name="title"
                            maxlength="180"
                            value="<?= maintenanceAddEscape($old['title']) ?>"
                            placeholder="e.g. Air conditioner not cooling"
                            required
                        >
                    </div>

                    <div class="mf-field">
                        <label for="maintenance_category">
                            Maintenance Category <span class="mf-required">*</span>
                        </label>

                        <select
                            name="category"
                            id="maintenance_category"
                            required
                        >
                            <option value="">Select category</option>

                            <?php foreach ($categories as $categoryValue => $categoryLabel): ?>
                                <option
                                    value="<?= maintenanceAddEscape($categoryValue) ?>"
                                    <?= $old['category'] === $categoryValue ? 'selected' : '' ?>
                                >
                                    <?= maintenanceAddEscape($categoryLabel) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mf-field">
                        <label for="maintenance_priority">
                            Priority <span class="mf-required">*</span>
                        </label>

                        <select
                            name="priority"
                            id="maintenance_priority"
                            required
                        >
                            <?php foreach ($allowedPriorities as $priorityOption): ?>
                                <option
                                    value="<?= maintenanceAddEscape($priorityOption) ?>"
                                    <?= $old['priority'] === $priorityOption ? 'selected' : '' ?>
                                >
                                    <?= maintenanceAddEscape(ucfirst($priorityOption)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mf-field mf-field-full">
                        <label for="maintenance_description">Description</label>

                        <textarea
                            name="description"
                            id="maintenance_description"
                            maxlength="10000"
                            placeholder="Describe the problem, symptoms and any relevant details..."
                        ><?= maintenanceAddEscape($old['description']) ?></textarea>

                        <small>
                            Include useful details so the assigned staff member can understand the issue.
                        </small>
                    </div>

                    <div class="mf-field mf-field-full">
                        <label for="maintenance_room">Location / Room</label>

                        <select name="room_id" id="maintenance_room">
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
            </section>

            <section class="mf-section">

                <div class="mf-section-heading">
                    <div class="mf-section-number">02</div>

                    <div>
                        <h2>Staff Assignment</h2>
                        <p>Assign the request to an active staff account.</p>
                    </div>
                </div>

                <div class="mf-grid">

                    <div class="mf-field mf-field-full">
                        <label for="maintenance_assigned_to">Assign To</label>

                        <select
                            name="assigned_to"
                            id="maintenance_assigned_to"
                        >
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
            </section>

            <section class="mf-section">

                <div class="mf-section-heading">
                    <div class="mf-section-number">03</div>

                    <div>
                        <h2>Schedule & Cost</h2>
                        <p>Set the planned work period, deadline and estimated expense.</p>
                    </div>
                </div>

                <div class="mf-grid">

                    <div class="mf-field">
                        <label for="maintenance_scheduled_start">Scheduled Start</label>

                        <input
                            type="datetime-local"
                            name="scheduled_start"
                            id="maintenance_scheduled_start"
                            value="<?= maintenanceAddEscape($old['scheduled_start']) ?>"
                        >
                    </div>

                    <div class="mf-field">
                        <label for="maintenance_scheduled_end">Scheduled End</label>

                        <input
                            type="datetime-local"
                            name="scheduled_end"
                            id="maintenance_scheduled_end"
                            value="<?= maintenanceAddEscape($old['scheduled_end']) ?>"
                        >
                    </div>

                    <div class="mf-field">
                        <label for="maintenance_due_at">Due Date</label>

                        <input
                            type="datetime-local"
                            name="due_at"
                            id="maintenance_due_at"
                            value="<?= maintenanceAddEscape($old['due_at']) ?>"
                        >
                    </div>

                    <div class="mf-field">
                        <label for="maintenance_estimated_cost">Estimated Cost (₹)</label>

                        <input
                            type="number"
                            name="estimated_cost"
                            id="maintenance_estimated_cost"
                            min="0"
                            max="99999999.99"
                            step="0.01"
                            value="<?= maintenanceAddEscape($old['estimated_cost']) ?>"
                        >

                        <small>Enter the expected maintenance expense.</small>
                    </div>

                </div>
            </section>

            <footer class="mf-form-footer">
                <a href="index.php" class="mf-cancel">Cancel</a>

                <button type="submit" class="mf-submit">
                    Create Maintenance Request
                    <span aria-hidden="true">&rarr;</span>
                </button>
            </footer>

        </form>

        <aside class="mf-sidebar">

            <section class="mf-side-card">
                <div class="mf-side-mark" aria-hidden="true">i</div>
                <h3>Before You Create</h3>
                <p>
                    Provide clear information so the maintenance team can prioritize and resolve the issue efficiently.
                </p>

                <ul class="mf-side-list">
                    <li>Choose the category that best matches the issue.</li>
                    <li>Set a priority based on urgency and operational impact.</li>
                    <li>Use a room location when the issue is room-specific.</li>
                    <li>Check the planned dates against existing bookings.</li>
                </ul>
            </section>

            <section class="mf-side-card">
                <div class="mf-side-mark" aria-hidden="true">&#10003;</div>
                <h3>Scheduling Note</h3>
                <p>
                    If you enter a scheduled start date, the system checks for overlapping confirmed bookings and active booking holds before creating the request.
                </p>
            </section>

        </aside>

    </div>

</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
