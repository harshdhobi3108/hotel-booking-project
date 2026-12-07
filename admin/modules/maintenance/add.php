<?php

date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/db.php';

hotelLuxRequirePermission('maintenance_create');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$adminId = (int)($_SESSION['admin_id'] ?? 0);

/* =========================================================
   HELPER
========================================================= */

function maintenanceAddEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/* =========================================================
   CATEGORY OPTIONS
========================================================= */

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

/* =========================================================
   CSRF PROTECTION
========================================================= */

if (
    empty($_SESSION['maintenance_csrf']) ||
    !is_string($_SESSION['maintenance_csrf'])
) {
    $_SESSION['maintenance_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['maintenance_csrf'];

/* =========================================================
   LOAD ROOMS
========================================================= */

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

/* =========================================================
   LOAD ACTIVE STAFF
========================================================= */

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

/* =========================================================
   FORM SUBMISSION
========================================================= */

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

    /* BASIC VALIDATION */

    if ($adminId <= 0) {
        $errors[] = 'Invalid staff session. Please log in again.';
    }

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

    /* =====================================================
       DATE VALIDATION
    ===================================================== */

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

    /* =====================================================
       VERIFY ROOM
    ===================================================== */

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

    /* =====================================================
       VERIFY ASSIGNED STAFF
    ===================================================== */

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

    /* =====================================================
       DETERMINE REQUEST SCOPE
    ===================================================== */

    $scope = ($roomId !== null) ? 'room' : 'property';

    /* =====================================================
       SAVE REQUEST
    ===================================================== */

    if (!$errors) {

        $transactionStarted = false;

        try {

            if (!$conn->begin_transaction()) {
                throw new Exception(
                    'Unable to start database transaction: ' . $conn->error
                );
            }

            $transactionStarted = true;

            /* CONCURRENCY PROTECTION */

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

                /* CHECK EXISTING BOOKING CONFLICTS */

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

            /* GENERATE UNIQUE REQUEST CODE */

            $requestCode = 'MNT-' . date('Ymd') . '-' .
                strtoupper(bin2hex(random_bytes(3)));

            $initialStatus = $assignedTo !== null
                ? 'assigned'
                : 'open';

            /* INSERT MAINTENANCE REQUEST */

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

            /* INSERT CREATION HISTORY */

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

            /* INSERT STAFF ASSIGNMENT HISTORY */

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

            /* COMMIT TRANSACTION */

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

<link
    rel="stylesheet"
    href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css"
>

<style>
/* =========================================================
   PAGE
========================================================= */

.maintenance-form-page {
    --mf-ink: #20243a;
    --mf-muted: #777d91;
    --mf-border: #e8e9f1;
    --mf-purple: #5b4cc4;
    --mf-purple-dark: #45379f;
    --mf-surface: #ffffff;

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
    transition: .18s ease;
}

.mf-back:hover {
    color: var(--mf-ink);
    background: #fafaff;
    border-color: #d7d5e8;
    transform: translateY(-1px);
}

/* =========================================================
   MAIN LAYOUT
========================================================= */

.mf-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 280px;
    gap: 22px;
    align-items: start;
}

.mf-form-card {
    min-width: 0;
    overflow: visible;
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
}

.mf-section-heading p {
    margin: 0;
    color: #858a9c;
    font-size: 11px;
    line-height: 1.6;
}

/* =========================================================
   FORM GRID
========================================================= */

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
    transition: border-color .18s ease, box-shadow .18s ease;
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

/* =========================================================
   ERROR MESSAGE
========================================================= */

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

/* =========================================================
   SIDEBAR
========================================================= */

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

/* =========================================================
   FORM FOOTER
========================================================= */

.mf-form-footer {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    gap: 11px;
    padding: 20px 26px;
    background: #fafaff;
    border-top: 1px solid #eff0f5;
    border-radius: 0 0 16px 16px;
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
    transition: .18s ease;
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
    transition: .18s ease;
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

/* =========================================================
   CUSTOM DROPDOWNS
========================================================= */

.mf-native-select {
    position: absolute !important;
    width: 1px !important;
    height: 1px !important;
    min-height: 1px !important;
    padding: 0 !important;
    margin: -1px !important;
    overflow: hidden !important;
    clip: rect(0, 0, 0, 0) !important;
    white-space: nowrap !important;
    border: 0 !important;
    opacity: 0 !important;
    pointer-events: none !important;
}

.mf-select-widget {
    position: relative;
    width: 100%;
    min-width: 0;
}

.mf-select-trigger {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    width: 100%;
    min-height: 43px;
    box-sizing: border-box;
    padding: 10px 13px;
    border: 1px solid #dfe1eb;
    border-radius: 9px;
    background: #fff;
    color: #30344b;
    font-family: inherit;
    font-size: 12px;
    font-weight: 500;
    text-align: left;
    cursor: pointer;
    transition: border-color .18s ease, box-shadow .18s ease;
}

.mf-select-trigger:hover,
.mf-select-trigger.is-open {
    border-color: #796bd0;
}

.mf-select-trigger:focus-visible {
    outline: none;
    border-color: #796bd0;
    box-shadow: 0 0 0 3px rgba(104, 89, 199, .11);
}

.mf-select-trigger.mf-select-invalid {
    border-color: #c84c58;
    box-shadow: 0 0 0 3px rgba(200, 76, 88, .10);
}

.mf-select-trigger-text {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.mf-select-placeholder {
    color: #a0a4b3;
}

.mf-select-chevron {
    flex: 0 0 auto;
    width: 8px;
    height: 8px;
    border-right: 1.5px solid #85899b;
    border-bottom: 1.5px solid #85899b;
    transform: rotate(45deg) translateY(-2px);
    transition: transform .18s ease;
}

.mf-select-trigger.is-open .mf-select-chevron {
    transform: rotate(225deg) translate(-2px, -1px);
}

.mf-dropdown-menu {
    position: fixed;
    z-index: 1000001;
    display: none;
    min-width: 180px;
    max-height: min(300px, 55vh);
    overflow-y: auto;
    overscroll-behavior: contain;
    padding: 6px;
    border: 1px solid #e6e5ef;
    border-radius: 11px;
    background: #fff;
    box-shadow: 0 14px 38px rgba(26, 28, 58, .18);
    -webkit-overflow-scrolling: touch;
}

.mf-dropdown-menu.is-visible {
    display: block;
}

.mf-dropdown-option {
    display: flex;
    align-items: center;
    width: 100%;
    min-height: 39px;
    box-sizing: border-box;
    padding: 9px 11px;
    border: 0;
    border-radius: 7px;
    background: transparent;
    color: #4b5065;
    font-family: inherit;
    font-size: 12px;
    text-align: left;
    cursor: pointer;
    transition: background .15s ease, color .15s ease;
}

.mf-dropdown-option:hover,
.mf-dropdown-option.is-highlighted {
    background: #f4f2ff;
    color: #4d3eb2;
}

.mf-dropdown-option.is-selected {
    background: #eeecff;
    color: #5142b5;
    font-weight: 750;
}

.mf-dropdown-option:disabled {
    color: #b2b5c1;
    cursor: not-allowed;
}

/* =========================================================
   CUSTOM DATE PICKER
========================================================= */

.mf-datetime-input,
.mf-datetime-visible {
    display: block;
    width: 100%;
    min-width: 0;
    min-height: 43px;
    box-sizing: border-box;
    padding: 11px 12px;
    border: 1px solid #dfe1eb;
    border-radius: 9px;
    background: #fff;
    color: #30344b;
    font-family: inherit;
    font-size: 12px;
    outline: none;
    cursor: pointer;
}

.mf-datetime-visible:focus {
    border-color: #796bd0;
    box-shadow: 0 0 0 3px rgba(104, 89, 199, .11);
}

.mf-datetime-visible.mf-date-invalid {
    border-color: #c84c58;
    box-shadow: 0 0 0 3px rgba(200, 76, 88, .10);
}

.flatpickr-calendar {
    z-index: 1000002 !important;
    box-sizing: border-box;
    border-radius: 12px !important;
    box-shadow: 0 12px 35px rgba(20, 20, 40, .18) !important;
    font-family: inherit !important;
}

.flatpickr-calendar.open {
    width: 307px;
    max-width: calc(100vw - 20px);
}

.flatpickr-day {
    border-radius: 7px !important;
}

.flatpickr-day.selected,
.flatpickr-day.startRange,
.flatpickr-day.endRange,
.flatpickr-day.selected:hover {
    background: #7563d9 !important;
    border-color: #7563d9 !important;
}

.flatpickr-day.today {
    border-color: #7563d9 !important;
}

.flatpickr-months .flatpickr-month {
    height: 42px;
}

.flatpickr-current-month {
    font-size: 15px !important;
}

.flatpickr-time {
    height: 45px !important;
    max-height: 45px !important;
}

.flatpickr-time input {
    font-size: 16px !important;
    font-weight: 500;
}

.flatpickr-time .flatpickr-am-pm {
    font-size: 13px !important;
}

/* =========================================================
   TABLET
========================================================= */

@media (max-width: 1100px) {
    .mf-layout {
        grid-template-columns: minmax(0, 1fr);
    }

    .mf-sidebar {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

/* =========================================================
   MOBILE
========================================================= */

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

    .mf-select-trigger,
    .mf-datetime-visible {
        min-height: 48px;
        font-size: 16px;
    }

    .mf-dropdown-menu {
        max-height: min(55vh, 360px);
        border-radius: 13px;
    }

    .mf-dropdown-option {
        min-height: 46px;
        font-size: 14px;
    }

    .flatpickr-calendar.open {
        position: fixed !important;
        left: 50% !important;
        right: auto !important;
        top: 50% !important;
        bottom: auto !important;
        transform: translate(-50%, -50%) !important;
        width: min(340px, calc(100vw - 20px)) !important;
        max-width: calc(100vw - 20px) !important;
        z-index: 1000002 !important;
    }

    .flatpickr-calendar .flatpickr-innerContainer,
    .flatpickr-calendar .flatpickr-rContainer,
    .flatpickr-calendar .flatpickr-days {
        width: 100%;
        box-sizing: border-box;
    }

    .flatpickr-calendar .dayContainer {
        min-width: 100%;
        max-width: 100%;
        width: 100%;
        box-sizing: border-box;
    }

    .flatpickr-calendar .flatpickr-day {
        max-width: calc(100% / 7);
    }
}

/* =========================================================
   SMALL MOBILE
========================================================= */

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

            <p>
                Record a repair, service issue or property maintenance task.
            </p>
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

        <form
            method="POST"
            class="mf-form-card"
            id="maintenanceCreateForm"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= maintenanceAddEscape($csrfToken) ?>"
            >

            <!-- SECTION 01 -->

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
                            Request Title
                            <span class="mf-required">*</span>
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
                            Maintenance Category
                            <span class="mf-required">*</span>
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
                            Priority
                            <span class="mf-required">*</span>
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

                        <label for="maintenance_description">
                            Description
                        </label>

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

                        <label for="maintenance_room">
                            Location / Room
                        </label>

                        <select
                            name="room_id"
                            id="maintenance_room"
                        >

                            <option value="">
                                Property-wide / Common Area
                            </option>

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

            <!-- SECTION 02 -->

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

                        <label for="maintenance_assigned_to">
                            Assign To
                        </label>

                        <select
                            name="assigned_to"
                            id="maintenance_assigned_to"
                        >

                            <option value="">
                                Leave unassigned
                            </option>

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

            <!-- SECTION 03 -->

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

                        <label for="maintenance_scheduled_start">
                            Scheduled Start
                        </label>

                        <input
                            type="text"
                            class="mf-datetime-input"
                            name="scheduled_start"
                            id="maintenance_scheduled_start"
                            value="<?= maintenanceAddEscape($old['scheduled_start']) ?>"
                            placeholder="Select start date and time"
                            autocomplete="off"
                            inputmode="none"
                        >

                    </div>

                    <div class="mf-field">

                        <label for="maintenance_scheduled_end">
                            Scheduled End
                        </label>

                        <input
                            type="text"
                            class="mf-datetime-input"
                            name="scheduled_end"
                            id="maintenance_scheduled_end"
                            value="<?= maintenanceAddEscape($old['scheduled_end']) ?>"
                            placeholder="Select end date and time"
                            autocomplete="off"
                            inputmode="none"
                        >

                    </div>

                    <div class="mf-field">

                        <label for="maintenance_due_at">
                            Due Date
                        </label>

                        <input
                            type="text"
                            class="mf-datetime-input"
                            name="due_at"
                            id="maintenance_due_at"
                            value="<?= maintenanceAddEscape($old['due_at']) ?>"
                            placeholder="Select due date and time"
                            autocomplete="off"
                            inputmode="none"
                        >

                    </div>

                    <div class="mf-field">

                        <label for="maintenance_estimated_cost">
                            Estimated Cost (₹)
                        </label>

                        <input
                            type="number"
                            name="estimated_cost"
                            id="maintenance_estimated_cost"
                            min="0"
                            max="99999999.99"
                            step="0.01"
                            value="<?= maintenanceAddEscape($old['estimated_cost']) ?>"
                        >

                        <small>
                            Enter the expected maintenance expense.
                        </small>

                    </div>

                </div>

            </section>

            <!-- FORM FOOTER -->

            <footer class="mf-form-footer">

                <a href="index.php" class="mf-cancel">
                    Cancel
                </a>

                <button type="submit" class="mf-submit">
                    Create Maintenance Request
                    <span aria-hidden="true">&rarr;</span>
                </button>

            </footer>

        </form>

        <!-- SIDEBAR -->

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

<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {

    'use strict';

    /* =====================================================
       CUSTOM RESPONSIVE DROPDOWNS
    ===================================================== */

    const nativeSelects = Array.from(
        document.querySelectorAll('.maintenance-form-page select')
    );

    let activeDropdown = null;

    function closeDropdown() {

        if (!activeDropdown) {
            return;
        }

        activeDropdown.menu.classList.remove('is-visible');
        activeDropdown.trigger.classList.remove('is-open');
        activeDropdown.trigger.setAttribute('aria-expanded', 'false');

        activeDropdown = null;
    }

    function closeAllDropdowns() {
        closeDropdown();
    }

    function updateDropdownLabel(select, triggerText) {

        const selectedOption = select.options[select.selectedIndex];

        if (!selectedOption || selectedOption.value === '') {

            triggerText.textContent =
                select.options[0]?.textContent || 'Select an option';

            triggerText.classList.add('mf-select-placeholder');

            return;
        }

        triggerText.textContent = selectedOption.textContent.trim();
        triggerText.classList.remove('mf-select-placeholder');
    }

    function positionDropdown(widget, menu, trigger) {

        const rect = trigger.getBoundingClientRect();

        const viewportWidth = window.innerWidth;
        const viewportHeight = window.innerHeight;

        const isMobile = window.matchMedia('(max-width: 680px)').matches;

        menu.style.maxHeight = '';
        menu.style.width = '';
        menu.style.left = '';
        menu.style.top = '';
        menu.style.right = '';

        if (isMobile) {

            const margin = 12;

            const menuWidth = Math.min(
                Math.max(rect.width, viewportWidth - (margin * 2)),
                viewportWidth - (margin * 2)
            );

            const left = Math.max(
                margin,
                Math.min(
                    rect.left,
                    viewportWidth - menuWidth - margin
                )
            );

            const spaceBelow = viewportHeight - rect.bottom - 12;
            const spaceAbove = rect.top - 12;

            const maxHeight = Math.max(
                150,
                Math.min(
                    340,
                    Math.max(spaceBelow, spaceAbove) - 8
                )
            );

            menu.style.width = menuWidth + 'px';
            menu.style.left = left + 'px';
            menu.style.maxHeight = maxHeight + 'px';

            if (
                spaceBelow >= Math.min(220, maxHeight) ||
                spaceBelow >= spaceAbove
            ) {

                menu.style.top = Math.min(
                    rect.bottom + 6,
                    viewportHeight - maxHeight - 12
                ) + 'px';

            } else {

                menu.style.top = Math.max(
                    12,
                    rect.top - Math.min(maxHeight, menu.scrollHeight) - 6
                ) + 'px';
            }

        } else {

            const menuWidth = Math.max(rect.width, 190);

            const left = Math.max(
                10,
                Math.min(
                    rect.left,
                    viewportWidth - menuWidth - 10
                )
            );

            const spaceBelow = viewportHeight - rect.bottom - 10;
            const spaceAbove = rect.top - 10;

            menu.style.width = menuWidth + 'px';

            menu.style.maxHeight = Math.max(
                150,
                Math.min(300, Math.max(spaceBelow, spaceAbove) - 10)
            ) + 'px';

            if (spaceBelow >= 180 || spaceBelow >= spaceAbove) {

                menu.style.top = (rect.bottom + 5) + 'px';

            } else {

                menu.style.top = Math.max(
                    10,
                    rect.top - Math.min(menu.scrollHeight, 300) - 5
                ) + 'px';
            }

            menu.style.left = left + 'px';
        }
    }

    function selectDropdownOption(
        select,
        option,
        triggerText,
        menu,
        trigger
    ) {

        if (!option || option.disabled) {
            return;
        }

        select.value = option.value;

        select.dispatchEvent(new Event('change', {
            bubbles: true
        }));

        updateDropdownLabel(select, triggerText);

        menu.querySelectorAll('.mf-dropdown-option').forEach(function (button) {

            const isSelected = button.dataset.value === select.value;

            button.classList.toggle('is-selected', isSelected);

            button.setAttribute(
                'aria-selected',
                isSelected ? 'true' : 'false'
            );
        });

        closeAllDropdowns();

        trigger.focus();
    }

    function initializeDropdown(select) {

        if (select.dataset.customDropdownInitialized === 'true') {
            return;
        }

        select.dataset.customDropdownInitialized = 'true';

        /* Preserve original required state */

        select.dataset.wasRequired = select.required ? 'true' : 'false';

        /* Disable native validation on hidden select */

        select.required = false;

        const widget = document.createElement('div');
        widget.className = 'mf-select-widget';

        const trigger = document.createElement('button');

        trigger.type = 'button';
        trigger.className = 'mf-select-trigger';

        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');

        if (select.dataset.wasRequired === 'true') {
            trigger.setAttribute('aria-required', 'true');
        }

        const triggerText = document.createElement('span');
        triggerText.className = 'mf-select-trigger-text';

        const chevron = document.createElement('span');
        chevron.className = 'mf-select-chevron';
        chevron.setAttribute('aria-hidden', 'true');

        trigger.appendChild(triggerText);
        trigger.appendChild(chevron);

        const menu = document.createElement('div');

        menu.className = 'mf-dropdown-menu';
        menu.setAttribute('role', 'listbox');

        const menuId = 'mf-dropdown-' +
            Math.random().toString(36).slice(2, 10);

        menu.id = menuId;

        trigger.setAttribute('aria-controls', menuId);

        updateDropdownLabel(select, triggerText);

        select.classList.add('mf-native-select');

        select.parentNode.insertBefore(widget, select);

        widget.appendChild(trigger);

        document.body.appendChild(menu);

        function renderOptions() {

            menu.innerHTML = '';

            Array.from(select.options).forEach(function (option) {

                const optionButton = document.createElement('button');

                optionButton.type = 'button';
                optionButton.className = 'mf-dropdown-option';

                optionButton.textContent = option.textContent.trim();
                optionButton.dataset.value = option.value;

                optionButton.setAttribute('role', 'option');

                optionButton.setAttribute(
                    'aria-selected',
                    option.selected ? 'true' : 'false'
                );

                if (option.selected) {
                    optionButton.classList.add('is-selected');
                }

                if (option.disabled) {
                    optionButton.disabled = true;
                }

                optionButton.addEventListener('click', function () {

                    selectDropdownOption(
                        select,
                        option,
                        triggerText,
                        menu,
                        trigger
                    );

                });

                menu.appendChild(optionButton);
            });
        }

        renderOptions();

        trigger.addEventListener('click', function () {

            if (activeDropdown && activeDropdown.select === select) {
                closeDropdown();
                return;
            }

            closeAllDropdowns();

            renderOptions();

            menu.classList.add('is-visible');

            trigger.classList.add('is-open');

            trigger.setAttribute('aria-expanded', 'true');

            activeDropdown = {
                select: select,
                widget: widget,
                trigger: trigger,
                menu: menu
            };

            positionDropdown(widget, menu, trigger);

            const selectedButton = menu.querySelector('.is-selected');

            if (selectedButton) {
                selectedButton.scrollIntoView({
                    block: 'nearest'
                });
            }
        });

        select.addEventListener('change', function () {

            updateDropdownLabel(select, triggerText);

            renderOptions();

        });

        trigger.addEventListener('keydown', function (event) {

            if (
                event.key === 'ArrowDown' ||
                event.key === 'Enter' ||
                event.key === ' '
            ) {

                event.preventDefault();

                if (!activeDropdown || activeDropdown.select !== select) {
                    trigger.click();
                }

                const firstOption = menu.querySelector(
                    '.mf-dropdown-option:not(:disabled)'
                );

                if (firstOption) {
                    firstOption.focus();
                }
            }
        });

        menu.addEventListener('keydown', function (event) {

            const options = Array.from(
                menu.querySelectorAll('.mf-dropdown-option:not(:disabled)')
            );

            const currentIndex = options.indexOf(document.activeElement);

            if (event.key === 'ArrowDown') {

                event.preventDefault();

                const next = options[
                    Math.min(currentIndex + 1, options.length - 1)
                ];

                if (next) next.focus();
            }

            if (event.key === 'ArrowUp') {

                event.preventDefault();

                const previous = options[
                    Math.max(currentIndex - 1, 0)
                ];

                if (previous) previous.focus();
            }

            if (event.key === 'Escape') {

                event.preventDefault();

                closeDropdown();

                trigger.focus();
            }

            if (event.key === 'Tab') {
                closeDropdown();
            }
        });
    }

    nativeSelects.forEach(initializeDropdown);

    /* Close dropdown on outside click */

    document.addEventListener('pointerdown', function (event) {

        if (!activeDropdown) {
            return;
        }

        const clickedTrigger = activeDropdown.widget.contains(event.target);
        const clickedMenu = activeDropdown.menu.contains(event.target);

        if (!clickedTrigger && !clickedMenu) {
            closeDropdown();
        }
    });

    document.addEventListener('keydown', function (event) {

        if (event.key === 'Escape') {
            closeDropdown();
        }
    });

    window.addEventListener('resize', function () {

        if (activeDropdown) {

            positionDropdown(
                activeDropdown.widget,
                activeDropdown.menu,
                activeDropdown.trigger
            );
        }
    });

    window.addEventListener('scroll', function () {

        if (activeDropdown) {

            positionDropdown(
                activeDropdown.widget,
                activeDropdown.menu,
                activeDropdown.trigger
            );
        }
    }, true);

    /* =====================================================
       FLATPICKR DATE / TIME PICKERS
    ===================================================== */

    const startInput = document.getElementById(
        'maintenance_scheduled_start'
    );

    const endInput = document.getElementById(
        'maintenance_scheduled_end'
    );

    const dueInput = document.getElementById(
        'maintenance_due_at'
    );

    const dateInputs = [
        startInput,
        endInput,
        dueInput
    ].filter(Boolean);

    if (typeof flatpickr !== 'undefined') {

        dateInputs.forEach(function (input) {

            flatpickr(input, {

                enableTime: true,

                time_24hr: false,

                dateFormat: 'Y-m-d\\TH:i',

                altInput: true,

                altFormat: 'd M Y, h:i K',

                altInputClass: 'mf-datetime-visible',

                disableMobile: true,

                allowInput: true,

                minuteIncrement: 5,

                appendTo: document.body,

                static: false,

                position: 'auto',

                onChange: function () {

                    input.dispatchEvent(new Event('input', {
                        bubbles: true
                    }));

                    input.dispatchEvent(new Event('change', {
                        bubbles: true
                    }));
                },

                onOpen: function () {
                    closeAllDropdowns();
                }
            });
        });

    } else {

        console.error(
            'HotelLux: Flatpickr library could not be loaded.'
        );
    }

    /* =====================================================
       DATE LIMITS
    ===================================================== */

    function updateDateLimits() {

        const startValue = startInput ? startInput.value : '';

        if (endInput && endInput._flatpickr) {

            endInput._flatpickr.set(
                'minDate',
                startValue || null
            );
        }

        if (dueInput && dueInput._flatpickr) {

            dueInput._flatpickr.set(
                'minDate',
                startValue || null
            );
        }
    }

    /* =====================================================
       DATE VALIDATION
    ===================================================== */

    function getVisibleDateInput(input) {

        if (!input) {
            return null;
        }

        return input._flatpickr
            ? input._flatpickr.altInput
            : input;
    }

    function showDateError(input, message) {

        const visibleInput = getVisibleDateInput(input);

        if (!visibleInput) {
            return;
        }

        visibleInput.setCustomValidity(message);

        visibleInput.classList.add('mf-date-invalid');

        visibleInput.setAttribute('aria-invalid', 'true');
    }

    function clearDateError(input) {

        const visibleInput = getVisibleDateInput(input);

        if (!visibleInput) {
            return;
        }

        visibleInput.setCustomValidity('');

        visibleInput.classList.remove('mf-date-invalid');

        visibleInput.removeAttribute('aria-invalid');
    }

    function validateStartDate() {

        clearDateError(startInput);

        updateDateLimits();

        validateEndDate();
        validateDueDate();

        return true;
    }

    function validateEndDate() {

        clearDateError(endInput);

        if (
            !startInput ||
            !endInput ||
            !startInput.value ||
            !endInput.value
        ) {
            return true;
        }

        if (endInput.value <= startInput.value) {

            showDateError(
                endInput,
                'Scheduled end must be later than scheduled start.'
            );

            return false;
        }

        return true;
    }

    function validateDueDate() {

        clearDateError(dueInput);

        if (
            !startInput ||
            !dueInput ||
            !startInput.value ||
            !dueInput.value
        ) {
            return true;
        }

        if (dueInput.value < startInput.value) {

            showDateError(
                dueInput,
                'The due date cannot be earlier than the scheduled start.'
            );

            return false;
        }

        return true;
    }

    function validateAllDates() {

        validateStartDate();

        const endValid = validateEndDate();
        const dueValid = validateDueDate();

        return endValid && dueValid;
    }

    if (startInput) {

        startInput.addEventListener('change', validateStartDate);

        startInput.addEventListener('input', validateStartDate);
    }

    if (endInput) {

        endInput.addEventListener('change', validateEndDate);

        endInput.addEventListener('input', validateEndDate);
    }

    if (dueInput) {

        dueInput.addEventListener('change', validateDueDate);

        dueInput.addEventListener('input', validateDueDate);
    }

    updateDateLimits();

    /* =====================================================
       REQUIRED DROPDOWN VALIDATION
    ===================================================== */

    function validateRequiredDropdowns() {

        let firstInvalid = null;

        nativeSelects.forEach(function (select) {

            const isRequired = select.dataset.wasRequired === 'true';

            const widget = select.previousElementSibling;

            const trigger = widget
                ? widget.querySelector('.mf-select-trigger')
                : null;

            if (!trigger) {
                return;
            }

            const invalid = isRequired && !select.value;

            trigger.classList.toggle(
                'mf-select-invalid',
                invalid
            );

            trigger.setAttribute(
                'aria-invalid',
                invalid ? 'true' : 'false'
            );

            if (invalid && !firstInvalid) {
                firstInvalid = trigger;
            }
        });

        if (firstInvalid) {

            firstInvalid.focus();

            firstInvalid.scrollIntoView({
                behavior: 'smooth',
                block: 'center'
            });

            return false;
        }

        return true;
    }

    /* =====================================================
       FORM SUBMISSION VALIDATION
    ===================================================== */

    const maintenanceForm = document.getElementById(
        'maintenanceCreateForm'
    );

    if (maintenanceForm) {

        maintenanceForm.addEventListener('submit', function (event) {

            closeAllDropdowns();

            const dropdownsValid = validateRequiredDropdowns();

            const datesValid = validateAllDates();

            if (!dropdownsValid || !datesValid) {

                event.preventDefault();

                if (!dropdownsValid) {
                    return false;
                }

                const invalidInput = [
                    endInput,
                    dueInput
                ].find(function (input) {

                    if (!input) {
                        return false;
                    }

                    const visibleInput = getVisibleDateInput(input);

                    return !visibleInput.checkValidity();
                });

                if (invalidInput) {

                    const visibleInput = getVisibleDateInput(invalidInput);

                    visibleInput.reportValidity();

                    visibleInput.focus();
                }

                return false;
            }
        });
    }

});
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>