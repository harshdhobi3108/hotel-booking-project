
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
$stmt->execute();

$requestResult = $stmt->get_result();
$request = $requestResult->fetch_assoc();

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
$success = '';

/* =========================================
   FORM DEFAULTS
========================================= */

$form = [
    'title'           => $request['title'],
    'description'     => $request['description'],
    'room_id'         => $request['room_id'],
    'category'        => $request['category'],
    'priority'        => $request['priority'],
    'assigned_to'     => $request['assigned_to'],
    'scheduled_start' => maintenanceEditDateInput($request['scheduled_start']),
    'scheduled_end'   => maintenanceEditDateInput($request['scheduled_end']),
    'due_at'          => maintenanceEditDateInput($request['due_at']),
    'estimated_cost'  => $request['estimated_cost'],
    'actual_cost'     => $request['actual_cost'],
    'resolution_notes'=> $request['resolution_notes']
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

    try {

        /* CSRF validation */

        $submittedToken = $_POST['csrf_token'] ?? '';

        if (
            !is_string($submittedToken) ||
            !hash_equals($csrfToken, $submittedToken)
        ) {
            throw new Exception('Your session expired. Please refresh the page and try again.');
        }

        /* Basic validation */

        $title = trim($form['title']);
        $description = trim($form['description']);
        $category = trim($form['category']);
        $priority = $form['priority'];

        if ($title === '') {
            throw new Exception('Maintenance title is required.');
        }

        if (mb_strlen($title) > 200) {
            throw new Exception('Maintenance title cannot exceed 200 characters.');
        }

        if ($category === '') {
            throw new Exception('Please enter a maintenance category.');
        }

        if (mb_strlen($category) > 80) {
            throw new Exception('Category cannot exceed 80 characters.');
        }

        $allowedPriorities = ['low', 'medium', 'high', 'urgent'];

        if (!in_array($priority, $allowedPriorities, true)) {
            throw new Exception('Please select a valid priority.');
        }

        /* Room validation */

        $roomId = null;

        if ($form['room_id'] !== '') {

            if (!ctype_digit((string)$form['room_id'])) {
                throw new Exception('Please select a valid room.');
            }

            $roomId = (int)$form['room_id'];

            $roomStmt = $conn->prepare("
                SELECT id
                FROM rooms
                WHERE id = ?
                LIMIT 1
            ");

            if (!$roomStmt) {
                throw new Exception('Unable to validate the selected room.');
            }

            $roomStmt->bind_param('i', $roomId);
            $roomStmt->execute();

            $roomExists = $roomStmt->get_result()->num_rows > 0;
            $roomStmt->close();

            if (!$roomExists) {
                throw new Exception('The selected room does not exist.');
            }
        }

        /* Staff validation */

        $assignedTo = null;

        if ($form['assigned_to'] !== '') {

            if (!ctype_digit((string)$form['assigned_to'])) {
                throw new Exception('Please select a valid staff member.');
            }

            $assignedTo = (int)$form['assigned_to'];

            $staffStmt = $conn->prepare("
                SELECT id
                FROM admins
                WHERE id = ?
                  AND status = 'active'
                LIMIT 1
            ");

            if (!$staffStmt) {
                throw new Exception('Unable to validate the assigned staff member.');
            }

            $staffStmt->bind_param('i', $assignedTo);
            $staffStmt->execute();

            $staffExists = $staffStmt->get_result()->num_rows > 0;
            $staffStmt->close();

            if (!$staffExists) {
                throw new Exception('Selected staff member is not active or does not exist.');
            }
        }

        /* Schedule validation */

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
            $scheduledStart &&
            $scheduledEnd &&
            strtotime($scheduledEnd) <= strtotime($scheduledStart)
        ) {
            throw new Exception('Scheduled end must be later than scheduled start.');
        }

        if (
            $dueAt &&
            $scheduledStart &&
            strtotime($dueAt) < strtotime($scheduledStart)
        ) {
            throw new Exception('Due date cannot be earlier than the scheduled start.');
        }

        /* Cost validation */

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

        if ($estimatedCost > 99999999.99 || $actualCost > 99999999.99) {
            throw new Exception('Maintenance cost exceeds the allowed limit.');
        }

        /* Resolution notes */

        $resolutionNotes = trim($form['resolution_notes']);

        /* =========================================
           TRACK CHANGES
        ========================================= */

        $changes = [];

        $changeMap = [
            'title' => [
                'label' => 'Title',
                'old' => $request['title'],
                'new' => $title
            ],
            'description' => [
                'label' => 'Description',
                'old' => $request['description'] ?? '',
                'new' => $description
            ],
            'room_id' => [
                'label' => 'Room',
                'old' => (string)($request['room_id'] ?? ''),
                'new' => (string)($roomId ?? '')
            ],
            'category' => [
                'label' => 'Category',
                'old' => $request['category'],
                'new' => $category
            ],
            'priority' => [
                'label' => 'Priority',
                'old' => $request['priority'],
                'new' => $priority
            ],
            'assigned_to' => [
                'label' => 'Assigned staff',
                'old' => (string)($request['assigned_to'] ?? ''),
                'new' => (string)($assignedTo ?? '')
            ],
            'scheduled_start' => [
                'label' => 'Scheduled start',
                'old' => (string)($request['scheduled_start'] ?? ''),
                'new' => (string)($scheduledStart ?? '')
            ],
            'scheduled_end' => [
                'label' => 'Scheduled end',
                'old' => (string)($request['scheduled_end'] ?? ''),
                'new' => (string)($scheduledEnd ?? '')
            ],
            'due_at' => [
                'label' => 'Due date',
                'old' => (string)($request['due_at'] ?? ''),
                'new' => (string)($dueAt ?? '')
            ],
            'estimated_cost' => [
                'label' => 'Estimated cost',
                'old' => (string)$request['estimated_cost'],
                'new' => (string)$estimatedCost
            ],
            'actual_cost' => [
                'label' => 'Actual cost',
                'old' => (string)$request['actual_cost'],
                'new' => (string)$actualCost
            ],
            'resolution_notes' => [
                'label' => 'Resolution notes',
                'old' => $request['resolution_notes'] ?? '',
                'new' => $resolutionNotes
            ]
        ];

        foreach ($changeMap as $change) {
            if ((string)$change['old'] !== (string)$change['new']) {
                $changes[] = $change['label'];
            }
        }

        if (empty($changes)) {
            throw new Exception('No changes detected. Update at least one field before saving.');
        }

        /* =========================================
           SAVE CHANGES + HISTORY
        ========================================= */

        $conn->begin_transaction();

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
                estimated_cost = ?,
                actual_cost = ?,
                resolution_notes = ?
            WHERE id = ?
            LIMIT 1
        ");

        if (!$updateStmt) {
            throw new Exception('Unable to prepare maintenance update.');
        }

        $updateTypes = 'issssisssddsi';

        $updateStmt->bind_param(
            $updateTypes,
            $roomId,
            $title,
            $description,
            $category,
            $priority,
            $assignedTo,
            $scheduledStart,
            $scheduledEnd,
            $dueAt,
            $estimatedCost,
            $actualCost,
            $resolutionNotes,
            $requestId
        );

        if (!$updateStmt->execute()) {
            throw new Exception('Unable to save maintenance changes.');
        }

        $updateStmt->close();

        /* Activity history */

        $historyAction = 'Maintenance request updated';

        $historyNotes = 'Updated fields: ' . implode(', ', $changes);

        $historyStmt = $conn->prepare("
            INSERT INTO maintenance_history
                (
                    maintenance_request_id,
                    performed_by,
                    action,
                    old_status,
                    new_status,
                    notes
                )
            VALUES (?, ?, ?, NULL, NULL, ?)
        ");

        if (!$historyStmt) {
            throw new Exception('Unable to prepare maintenance history entry.');
        }

        $historyStmt->bind_param(
            'iiss',
            $requestId,
            $adminId,
            $historyAction,
            $historyNotes
        );

        if (!$historyStmt->execute()) {
            throw new Exception('Unable to record maintenance activity.');
        }

        $historyStmt->close();

        $conn->commit();

        $_SESSION['maintenance_edit_csrf'] = bin2hex(random_bytes(32));

        header('Location: view.php?id=' . $requestId . '&updated=1');
        exit;

    } catch (Throwable $e) {

        try {
            $conn->rollback();
        } catch (Throwable $rollbackError) {
            // Ignore rollback errors.
        }

        error_log('HotelLux Maintenance Edit Error: ' . $e->getMessage());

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
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
    margin-bottom: 22px;
}

.me-heading h1 {
    margin: 0 0 6px;
    font-size: 26px;
    font-weight: 750;
    color: #25263c;
}

.me-heading p {
    margin: 0;
    color: #9093a3;
    font-size: 13px;
}

.me-actions {
    display: flex;
    gap: 9px;
}

.me-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 10px 16px;
    border-radius: 9px;
    text-decoration: none;
    font-size: 13px;
    font-weight: 700;
    border: 1px solid #e6e6ef;
    cursor: pointer;
    transition: .2s ease;
}

.me-btn:hover {
    transform: translateY(-1px);
}

.me-btn-back {
    background: #fff;
    color: #55586c;
}

.me-btn-save {
    background: #5b4bdb;
    border-color: #5b4bdb;
    color: #fff;
}

.me-btn-save:hover {
    background: #4939c6;
    color: #fff;
}

.me-request-banner {
    background: linear-gradient(115deg, #282442, #44386f);
    padding: 19px 23px;
    border-radius: 13px;
    color: #fff;
    margin-bottom: 20px;
}

.me-request-label {
    color: #c9c5e8;
    font-size: 10px;
    font-weight: 750;
    letter-spacing: 1px;
    text-transform: uppercase;
    margin-bottom: 6px;
}

.me-request-title {
    color: #fff;
    font-size: 18px;
    font-weight: 750;
    margin-bottom: 5px;
}

.me-request-code {
    color: #d3cfeb;
    font-size: 12px;
}

.me-alert {
    padding: 13px 16px;
    border-radius: 9px;
    font-size: 13px;
    margin-bottom: 18px;
    line-height: 1.6;
}

.me-alert-error {
    background: #fff1f0;
    border: 1px solid #ffd7d3;
    color: #b83e36;
}

.me-alert-info {
    background: #f0f3ff;
    border: 1px solid #dfe5ff;
    color: #5365a6;
}

.me-form-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 290px;
    gap: 20px;
    align-items: start;
}

.me-main {
    display: flex;
    flex-direction: column;
    gap: 18px;
    min-width: 0;
}

.me-side {
    position: sticky;
    top: 20px;
}

.me-card {
    background: #fff;
    border: 1px solid #ececf3;
    border-radius: 13px;
    padding: 22px;
    box-shadow: 0 4px 15px rgba(25, 25, 60, .035);
}

.me-card-heading {
    margin-bottom: 20px;
}

.me-card-heading h3 {
    margin: 0 0 5px;
    font-size: 15px;
    font-weight: 750;
    color: #292b43;
}

.me-card-heading p {
    margin: 0;
    font-size: 11px;
    color: #999cac;
}

.me-fields {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 17px 20px;
}

.me-field {
    min-width: 0;
}

.me-field.full {
    grid-column: 1 / -1;
}

.me-field label {
    display: block;
    margin-bottom: 7px;
    font-size: 12px;
    font-weight: 700;
    color: #55586d;
}

.me-field label span {
    color: #df5555;
}

.me-field input,
.me-field select,
.me-field textarea {
    width: 100%;
    box-sizing: border-box;
    padding: 11px 12px;
    border: 1px solid #e3e4ed;
    border-radius: 8px;
    background: #fff;
    color: #303349;
    font-size: 13px;
    outline: none;
    transition: border .2s, box-shadow .2s;
    font-family: inherit;
}

.me-field input:focus,
.me-field select:focus,
.me-field textarea:focus {
    border-color: #7769df;
    box-shadow: 0 0 0 3px rgba(103, 87, 216, .10);
}

.me-field textarea {
    min-height: 105px;
    resize: vertical;
    line-height: 1.6;
}

.me-field small {
    display: block;
    margin-top: 6px;
    color: #999cac;
    font-size: 10px;
    line-height: 1.5;
}

.me-field input[type="datetime-local"] {
    min-height: 41px;
}

.me-side .me-card {
    margin-bottom: 17px;
}

.me-summary-row {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    padding: 11px 0;
    border-bottom: 1px solid #f0f0f5;
    font-size: 11px;
}

.me-summary-row:last-child {
    border-bottom: 0;
}

.me-summary-label {
    color: #9699a8;
}

.me-summary-value {
    color: #33354a;
    font-weight: 750;
    text-align: right;
}

.me-status-note {
    background: #f7f7fc;
    border-radius: 9px;
    padding: 13px;
    font-size: 11px;
    color: #777b8e;
    line-height: 1.7;
}

.me-form-footer {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    padding-top: 5px;
}

.me-required-note {
    color: #9295a5;
    font-size: 11px;
    margin-bottom: 14px;
}

@media(max-width: 950px) {
    .me-form-layout {
        grid-template-columns: 1fr;
    }

    .me-side {
        position: static;
    }
}

@media(max-width: 600px) {
    .maintenance-edit {
        padding: 14px;
    }

    .me-heading h1 {
        font-size: 22px;
    }

    .me-card {
        padding: 17px;
    }

    .me-fields {
        grid-template-columns: 1fr;
    }

    .me-field.full {
        grid-column: auto;
    }

    .me-actions {
        width: 100%;
    }

    .me-actions .me-btn {
        flex: 1;
    }

    .me-form-footer {
        flex-direction: column-reverse;
    }

    .me-form-footer .me-btn {
        width: 100%;
        box-sizing: border-box;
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
                ← Back to Details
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

    <div class="me-alert me-alert-info">
        Changes to request details are automatically recorded in the activity timeline.
        The current maintenance status will not be changed from this page.
    </div>

    <form method="POST" action="edit.php?id=<?= (int)$requestId ?>" autocomplete="off">

        <input type="hidden" name="csrf_token" value="<?= maintenanceEditEscape($csrfToken) ?>">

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
                            <label for="title">Maintenance Title <span>*</span></label>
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
                            <label for="category">Category <span>*</span></label>
                            <input
                                type="text"
                                id="category"
                                name="category"
                                maxlength="80"
                                required
                                value="<?= maintenanceEditEscape($form['category']) ?>"
                                placeholder="e.g. Electrical, Plumbing"
                            >
                        </div>

                        <div class="me-field">
                            <label for="priority">Priority <span>*</span></label>
                            <select id="priority" name="priority" required>
                                <option value="low" <?= $form['priority'] === 'low' ? 'selected' : '' ?>>Low</option>
                                <option value="medium" <?= $form['priority'] === 'medium' ? 'selected' : '' ?>>Medium</option>
                                <option value="high" <?= $form['priority'] === 'high' ? 'selected' : '' ?>>High</option>
                                <option value="urgent" <?= $form['priority'] === 'urgent' ? 'selected' : '' ?>>Urgent</option>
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
                            <small>Select a room or leave it as property-wide maintenance.</small>
                        </div>

                        <div class="me-field full">
                            <label for="description">Issue Description</label>
                            <textarea
                                id="description"
                                name="description"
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

                            <small>Only active HotelLux staff accounts are available for assignment.</small>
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
                            <small>Requests past this deadline will be marked overdue until completed or cancelled.</small>
                        </div>

                    </div>
                </section>

                <!-- COST -->
                <section class="me-card">
                    <div class="me-card-heading">
                        <h3>Schedule & Cost</h3>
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

                <!-- RESOLUTION -->
                <section class="me-card">
                    <div class="me-card-heading">
                        <h3>Resolution Notes</h3>
                        <p>Record repair findings, work performed and completion details.</p>
                    </div>

                    <div class="me-fields">
                        <div class="me-field full">
                            <label for="resolution_notes">Repair / Resolution Notes</label>
                            <textarea
                                id="resolution_notes"
                                name="resolution_notes"
                                placeholder="Enter repair details, replaced parts, work performed or final observations..."
                            ><?= maintenanceEditEscape($form['resolution_notes']) ?></textarea>
                        </div>
                    </div>
                </section>

                <div class="me-form-footer">
                    <a href="view.php?id=<?= (int)$requestId ?>" class="me-btn me-btn-back">
                        Cancel
                    </a>

                    <button type="submit" class="me-btn me-btn-save">
                        Save Changes
                    </button>
                </div>

            </div>

            <!-- SUMMARY -->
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
                            <?= maintenanceEditEscape(ucwords(str_replace('_', ' ', $request['status']))) ?>
                        </span>
                    </div>

                    <div class="me-summary-row">
                        <span class="me-summary-label">Reported On</span>
                        <span class="me-summary-value">
                            <?= maintenanceEditEscape(date('d M Y', strtotime($request['reported_at']))) ?>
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
                        Editing this page will not change the current status.
                        Use the dedicated status update workflow for progress and completion changes.
                        <br><br>

                        <strong>Activity tracking:</strong>
                        Changed fields will be recorded in the request's activity timeline.
                        <br><br>

                        <strong>Staff assignment:</strong>
                        Only active staff accounts can be assigned.
                    </div>
                </section>

            </aside>

        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
