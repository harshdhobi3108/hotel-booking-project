<?php
/* =========================================================
   HOTEL LUX - RESTAURANT TABLE & QR MANAGEMENT
   Premium Responsive Admin Interface
========================================================= */

require_once __DIR__ . '/../../admin/includes/auth_check.php';

hotelLuxRequirePermission('restaurant_tables');

define('HOTELLUX_RESTAURANT_ACCESS', true);

require_once __DIR__ . '/../config/restaurant_config.php';
require_once __DIR__ . '/../includes/functions.php';

/* =========================================================
   SECURITY & HELPERS
========================================================= */

if (empty($_SESSION['restaurant_csrf_token'])) {
    $_SESSION['restaurant_csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['restaurant_csrf_token'];

function tableRedirect(string $message, string $type = 'success'): void
{
    $_SESSION['restaurant_flash'] = [
        'message' => $message,
        'type' => $type
    ];

    header('Location: tables.php');
    exit;
}

function tablePostValue(string $key): string
{
    return trim((string)($_POST[$key] ?? ''));
}

function tableGenerateQrToken(): string
{
    return bin2hex(random_bytes(32));
}

function tableEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/* =========================================================
   HANDLE FORM ACTIONS
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($csrfToken, $submittedToken)
    ) {
        tableRedirect('Security verification failed. Please try again.', 'error');
    }

    $action = $_POST['action'] ?? '';

    /* CREATE TABLE */

    if ($action === 'create') {

        $tableNumber = tablePostValue('table_number');
        $tableName = tablePostValue('table_name');

        $capacity = filter_var(
            $_POST['capacity'] ?? null,
            FILTER_VALIDATE_INT
        );

        if ($tableNumber === '') {
            tableRedirect('Please enter a table number.', 'error');
        }

        if (strlen($tableNumber) > 30) {
            tableRedirect('Table number cannot exceed 30 characters.', 'error');
        }

        if (strlen($tableName) > 100) {
            tableRedirect('Table name cannot exceed 100 characters.', 'error');
        }

        if ($capacity === false || $capacity < 1 || $capacity > 50) {
            tableRedirect('Enter a seating capacity between 1 and 50.', 'error');
        }

        $qrToken = tableGenerateQrToken();

        $stmt = $conn->prepare("
            INSERT INTO restaurant_tables
                (table_number, table_name, qr_token, capacity, status)
            VALUES (?, ?, ?, ?, 'active')
        ");

        if (!$stmt) {
            tableRedirect('Unable to prepare table creation.', 'error');
        }

        $stmt->bind_param(
            "sssi",
            $tableNumber,
            $tableName,
            $qrToken,
            $capacity
        );

        if ($stmt->execute()) {
            $stmt->close();
            tableRedirect('Restaurant table created successfully.');
        }

        $errorCode = $stmt->errno;
        $stmt->close();

        if ($errorCode === 1062) {
            tableRedirect('This table number already exists.', 'error');
        }

        tableRedirect('Unable to create table. Please try again.', 'error');
    }

    /* UPDATE TABLE */

    if ($action === 'update') {

        $tableId = filter_var(
            $_POST['table_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $tableNumber = tablePostValue('table_number');
        $tableName = tablePostValue('table_name');

        $capacity = filter_var(
            $_POST['capacity'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!$tableId || $tableId < 1) {
            tableRedirect('Invalid table selected.', 'error');
        }

        if ($tableNumber === '' || strlen($tableNumber) > 30) {
            tableRedirect('Please enter a valid table number.', 'error');
        }

        if (strlen($tableName) > 100) {
            tableRedirect('Table name cannot exceed 100 characters.', 'error');
        }

        if ($capacity === false || $capacity < 1 || $capacity > 50) {
            tableRedirect('Please enter a valid seating capacity.', 'error');
        }

        $stmt = $conn->prepare("
            UPDATE restaurant_tables
            SET table_number = ?, table_name = ?, capacity = ?
            WHERE id = ?
            LIMIT 1
        ");

        if (!$stmt) {
            tableRedirect('Unable to prepare table update.', 'error');
        }

        $stmt->bind_param(
            "ssii",
            $tableNumber,
            $tableName,
            $capacity,
            $tableId
        );

        if ($stmt->execute()) {
            $stmt->close();
            tableRedirect('Table details updated successfully.');
        }

        $errorCode = $stmt->errno;
        $stmt->close();

        if ($errorCode === 1062) {
            tableRedirect('Another table already uses this table number.', 'error');
        }

        tableRedirect('Unable to update table.', 'error');
    }

    /* ACTIVATE / DEACTIVATE */

    if ($action === 'toggle_status') {

        $tableId = filter_var(
            $_POST['table_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $newStatus = $_POST['new_status'] ?? '';

        if (
            !$tableId ||
            !in_array($newStatus, ['active', 'inactive'], true)
        ) {
            tableRedirect('Invalid table status request.', 'error');
        }

        $stmt = $conn->prepare("
            UPDATE restaurant_tables
            SET status = ?
            WHERE id = ?
            LIMIT 1
        ");

        if (!$stmt) {
            tableRedirect('Unable to prepare status update.', 'error');
        }

        $stmt->bind_param("si", $newStatus, $tableId);

        if ($stmt->execute()) {
            $stmt->close();

            tableRedirect(
                $newStatus === 'active'
                    ? 'Table activated successfully.'
                    : 'Table deactivated successfully.'
            );
        }

        $stmt->close();
        tableRedirect('Unable to update table status.', 'error');
    }

    /* REGENERATE QR TOKEN */

    if ($action === 'regenerate_qr') {

        $tableId = filter_var(
            $_POST['table_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!$tableId || $tableId < 1) {
            tableRedirect('Invalid table selected.', 'error');
        }

        $newQrToken = tableGenerateQrToken();

        $stmt = $conn->prepare("
            UPDATE restaurant_tables
            SET qr_token = ?
            WHERE id = ?
            LIMIT 1
        ");

        if (!$stmt) {
            tableRedirect('Unable to prepare QR regeneration.', 'error');
        }

        $stmt->bind_param("si", $newQrToken, $tableId);

        if ($stmt->execute()) {
            $stmt->close();

            tableRedirect(
                'New QR generated. The previous QR code is no longer valid.'
            );
        }

        $stmt->close();
        tableRedirect('Unable to regenerate QR code.', 'error');
    }

    tableRedirect('Invalid request.', 'error');
}

/* =========================================================
   FETCH TABLES
========================================================= */

$tables = [];

$result = $conn->query("
    SELECT
        id,
        table_number,
        table_name,
        qr_token,
        capacity,
        status,
        created_at,
        updated_at
    FROM restaurant_tables
    ORDER BY id ASC
");

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $tables[] = $row;
    }
}

/* STATISTICS */

$totalTables = count($tables);
$activeTables = 0;
$inactiveTables = 0;
$totalCapacity = 0;

foreach ($tables as $table) {

    if ($table['status'] === 'active') {
        $activeTables++;
    } else {
        $inactiveTables++;
    }

    $totalCapacity += (int)$table['capacity'];
}

/* EDIT TABLE */

$editTable = null;

if (isset($_GET['edit'])) {

    $editId = filter_var($_GET['edit'], FILTER_VALIDATE_INT);

    if ($editId && $editId > 0) {

        $stmt = $conn->prepare("
            SELECT id, table_number, table_name, capacity
            FROM restaurant_tables
            WHERE id = ?
            LIMIT 1
        ");

        if ($stmt) {
            $stmt->bind_param("i", $editId);
            $stmt->execute();

            $editResult = $stmt->get_result();
            $editTable = $editResult->fetch_assoc();

            $stmt->close();
        }
    }
}

/* FLASH MESSAGE */

$flash = $_SESSION['restaurant_flash'] ?? null;
unset($_SESSION['restaurant_flash']);

/* QR DESTINATION */

$restaurantBaseUrl = rtrim(RESTAURANT_BASE_URL, '/');

$protocol = (
    !empty($_SERVER['HTTPS']) &&
    $_SERVER['HTTPS'] !== 'off'
) ? 'https://' : 'http://';

$menuBaseUrl = $protocol . $_SERVER['HTTP_HOST'] . $restaurantBaseUrl . '/index.php';

$pageTitle = 'Table & QR Management';

require_once __DIR__ . '/../../admin/includes/header.php';

?>

<style>
/* =========================================================
   HOTEL LUX - PREMIUM RESTAURANT TABLE UI
========================================================= */

.restaurant-page {
    --rl-primary: #6551a5;
    --rl-primary-dark: #4d3c89;
    --rl-text: #25283d;
    --rl-muted: #858b9b;
    --rl-border: #ececf2;
    --rl-surface: #ffffff;
    --rl-background: #f8f8fc;

    width: 100%;
    max-width: 100%;
    padding: 12px 0 40px;
    color: var(--rl-text);
    font-family: inherit;
}

.restaurant-page *,
.restaurant-page *::before,
.restaurant-page *::after {
    box-sizing: border-box;
}

.restaurant-page button,
.restaurant-page input,
.restaurant-page select {
    font-family: inherit;
}

.restaurant-page .page-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    flex-wrap: wrap;
    margin-bottom: 27px;
}

.restaurant-page .heading-left {
    min-width: 0;
}

.restaurant-page .eyebrow {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 9px;
    color: var(--rl-primary);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.5px;
    text-transform: uppercase;
}

.restaurant-page .page-title {
    margin: 0;
    color: var(--rl-text);
    font-size: 27px;
    font-weight: 850;
    letter-spacing: -.8px;
    line-height: 1.25;
}

.restaurant-page .page-description {
    margin: 8px 0 0;
    color: var(--rl-muted);
    font-size: 12px;
    line-height: 1.7;
}

.restaurant-page .primary-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    min-height: 42px;
    padding: 0 17px;
    border: 1px solid var(--rl-primary);
    border-radius: 9px;
    background: var(--rl-primary);
    color: #fff;
    text-decoration: none;
    font-size: 11px;
    font-weight: 750;
    cursor: pointer;
    transition: .2s ease;
}

.restaurant-page .primary-btn:hover {
    background: var(--rl-primary-dark);
    border-color: var(--rl-primary-dark);
    color: #fff;
    transform: translateY(-1px);
    box-shadow: 0 5px 15px rgba(101,81,165,.17);
}

.restaurant-page .secondary-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-height: 38px;
    padding: 0 13px;
    border: 1px solid #e7e4f1;
    border-radius: 8px;
    background: #f7f5fc;
    color: var(--rl-primary);
    text-decoration: none;
    font-size: 10px;
    font-weight: 750;
    cursor: pointer;
}

.restaurant-page .secondary-btn:hover {
    background: #efebfa;
    color: var(--rl-primary-dark);
}

.restaurant-page .stats-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 23px;
}

.restaurant-page .stat-card {
    position: relative;
    display: flex;
    align-items: center;
    gap: 14px;
    min-width: 0;
    padding: 20px;
    overflow: hidden;
    border: 1px solid var(--rl-border);
    border-radius: 12px;
    background: var(--rl-surface);
    box-shadow: 0 3px 14px rgba(26,30,55,.035);
    transition: .2s ease;
}

.restaurant-page .stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 22px rgba(26,30,55,.06);
}

.restaurant-page .stat-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 44px;
    height: 44px;
    min-width: 44px;
    border-radius: 11px;
    font-size: 16px;
}

.restaurant-page .stat-icon.purple {
    background: #f0edfb;
    color: #6652b1;
}

.restaurant-page .stat-icon.green {
    background: #eaf8f1;
    color: #26976b;
}

.restaurant-page .stat-icon.red {
    background: #fff0f0;
    color: #cb6067;
}

.restaurant-page .stat-icon.blue {
    background: #edf4ff;
    color: #4c79c5;
}

.restaurant-page .stat-label {
    display: block;
    margin-bottom: 6px;
    color: #858b9a;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: .65px;
    text-transform: uppercase;
}

.restaurant-page .stat-value {
    display: block;
    color: var(--rl-text);
    font-size: 24px;
    font-weight: 850;
    line-height: 1;
    font-variant-numeric: tabular-nums;
}

/* CONTENT CARDS */

.restaurant-page .content-card {
    margin-bottom: 22px;
    overflow: hidden;
    border: 1px solid var(--rl-border);
    border-radius: 13px;
    background: var(--rl-surface);
    box-shadow: 0 3px 14px rgba(26,30,55,.035);
}

.restaurant-page .card-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    flex-wrap: wrap;
    padding: 20px 22px;
    border-bottom: 1px solid #efeff4;
}

.restaurant-page .card-heading h3 {
    margin: 0;
    color: var(--rl-text);
    font-size: 14px;
    font-weight: 850;
}

.restaurant-page .card-heading p {
    margin: 5px 0 0;
    color: var(--rl-muted);
    font-size: 10px;
    line-height: 1.6;
}

.restaurant-page .card-count {
    padding: 7px 10px;
    border: 1px solid #eae6f6;
    border-radius: 20px;
    background: #f6f4fb;
    color: var(--rl-primary);
    font-size: 9px;
    font-weight: 850;
    letter-spacing: .5px;
}

/* FORM */

.restaurant-page .form-card {
    padding: 22px;
}

.restaurant-page .form-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 17px;
}

.restaurant-page .form-group {
    min-width: 0;
}

.restaurant-page .form-group label {
    display: block;
    margin-bottom: 8px;
    color: #555b6e;
    font-size: 10px;
    font-weight: 800;
}

.restaurant-page .required-mark {
    color: #d45d65;
}

.restaurant-page .form-control {
    display: block;
    width: 100%;
    min-height: 44px;
    padding: 10px 12px;
    border: 1px solid #e3e4ec;
    border-radius: 8px;
    outline: none;
    background: #fff;
    color: #30354b;
    font-size: 12px;
    transition: .2s ease;
}

.restaurant-page .form-control::placeholder {
    color: #b0b4c0;
}

.restaurant-page .form-control:focus {
    border-color: #8a79ce;
    box-shadow: 0 0 0 3px rgba(111,91,184,.09);
}

.restaurant-page .form-help {
    display: block;
    margin-top: 6px;
    color: #969baa;
    font-size: 9px;
    line-height: 1.5;
}

.restaurant-page .form-actions {
    display: flex;
    align-items: center;
    gap: 9px;
    flex-wrap: wrap;
    margin-top: 21px;
}

/* SEARCH AND FILTER */

.restaurant-page .table-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    padding: 16px 20px;
    border-bottom: 1px solid #f0f0f4;
}

.restaurant-page .toolbar-left {
    display: flex;
    align-items: center;
    gap: 10px;
    flex: 1;
    min-width: 220px;
}

.restaurant-page .search-box {
    position: relative;
    flex: 1;
    max-width: 340px;
}

.restaurant-page .search-box i {
    position: absolute;
    top: 50%;
    left: 12px;
    color: #9a9eac;
    font-size: 11px;
    transform: translateY(-50%);
    pointer-events: none;
}

.restaurant-page .search-input {
    width: 100%;
    height: 39px;
    padding: 0 12px 0 34px;
    border: 1px solid #e7e7ee;
    border-radius: 8px;
    outline: none;
    background: #fff;
    color: var(--rl-text);
    font-size: 11px;
}

.restaurant-page .search-input:focus {
    border-color: #9484ce;
    box-shadow: 0 0 0 3px rgba(111,91,184,.07);
}

.restaurant-page .filter-select {
    height: 39px;
    min-width: 130px;
    padding: 0 10px;
    border: 1px solid #e7e7ee;
    border-radius: 8px;
    outline: none;
    background: #fff;
    color: #5b6173;
    font-size: 10px;
    font-weight: 650;
}

.restaurant-page .result-count {
    color: #9297a5;
    font-size: 10px;
    font-weight: 650;
}

/* TABLE */

.restaurant-page .table-responsive {
    width: 100%;
    overflow-x: auto;
}

.restaurant-page table {
    width: 100%;
    min-width: 820px;
    border-collapse: collapse;
}

.restaurant-page th {
    padding: 14px 18px;
    background: #fafafd;
    color: #8b91a0;
    text-align: left;
    font-size: 9px;
    font-weight: 850;
    letter-spacing: .75px;
    text-transform: uppercase;
    white-space: nowrap;
}

.restaurant-page td {
    padding: 15px 18px;
    border-top: 1px solid #f0f0f4;
    color: #42475b;
    font-size: 11px;
    vertical-align: middle;
}

.restaurant-page tbody tr {
    transition: background .15s ease;
}

.restaurant-page tbody tr:hover {
    background: #fcfbff;
}

.restaurant-page .table-number {
    display: block;
    color: #292d43;
    font-size: 12px;
    font-weight: 850;
}

.restaurant-page .table-subtitle {
    display: block;
    margin-top: 4px;
    color: #9399a7;
    font-size: 10px;
}

.restaurant-page .capacity-label {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    color: #5b6173;
    font-size: 10px;
    font-weight: 750;
    white-space: nowrap;
}

.restaurant-page .capacity-label i {
    color: #9185bd;
}

.restaurant-page .status-badge {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 9px;
    font-weight: 800;
    text-transform: capitalize;
    white-space: nowrap;
}

.restaurant-page .status-badge.active {
    background: #eaf8f1;
    color: #25885e;
}

.restaurant-page .status-badge.inactive {
    background: #fff0f0;
    color: #bd535b;
}

.restaurant-page .status-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: currentColor;
}

.restaurant-page .created-date {
    color: #818797;
    font-size: 10px;
    white-space: nowrap;
}

/* ACTIONS */

.restaurant-page .action-group {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
}

.restaurant-page .action-group form {
    margin: 0;
}

.restaurant-page .action-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-height: 31px;
    padding: 6px 9px;
    border: 1px solid #e9e9f0;
    border-radius: 7px;
    background: #fff;
    color: #5d6380;
    text-decoration: none;
    font-size: 9px;
    font-weight: 750;
    white-space: nowrap;
    cursor: pointer;
    transition: .15s ease;
}

.restaurant-page .action-btn:hover {
    border-color: #ded8f3;
    background: #f5f3fb;
    color: var(--rl-primary);
}

.restaurant-page .action-btn.danger {
    color: #bd535b;
}

.restaurant-page .action-btn.danger:hover {
    border-color: #f5d5d5;
    background: #fff1f1;
}

/* ALERTS */

.restaurant-page .alert {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 13px 15px;
    margin-bottom: 20px;
    border-radius: 9px;
    font-size: 11px;
    font-weight: 700;
}

.restaurant-page .alert.success {
    border: 1px solid #d3efdf;
    background: #eaf8f1;
    color: #247c57;
}

.restaurant-page .alert.error {
    border: 1px solid #f4dada;
    background: #fff0f0;
    color: #b44750;
}

/* EMPTY STATE */

.restaurant-page .empty-state {
    padding: 50px 20px;
    text-align: center;
}

.restaurant-page .empty-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 64px;
    height: 64px;
    border-radius: 18px;
    background: #f1eefb;
    color: #8c7ac6;
    font-size: 24px;
}

.restaurant-page .empty-state h4 {
    margin: 16px 0 7px;
    color: #35394f;
    font-size: 14px;
    font-weight: 800;
}

.restaurant-page .empty-state p {
    margin: 0;
    color: #8b91a0;
    font-size: 11px;
}

/* NO SEARCH RESULTS */

.restaurant-page .no-results {
    display: none;
    padding: 28px 15px;
    color: #858b9b;
    text-align: center;
    font-size: 11px;
}

/* QR MODAL */

.restaurant-page .qr-modal {
    position: fixed;
    inset: 0;
    z-index: 99999;
    display: none;
    align-items: center;
    justify-content: center;
    padding: 18px;
    background: rgba(15,18,34,.70);
    backdrop-filter: blur(5px);
}

.restaurant-page .qr-modal.show {
    display: flex;
}

.restaurant-page .qr-modal-inner {
    position: relative;
    width: 100%;
    max-width: 390px;
    animation: qrModalIn .2s ease;
}

@keyframes qrModalIn {
    from {
        opacity: 0;
        transform: translateY(12px) scale(.98);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

.restaurant-page .qr-modal-content {
    padding: 28px;
    border: 1px solid #ececf2;
    border-radius: 16px;
    background: #fff;
    text-align: center;
    box-shadow: 0 20px 70px rgba(0,0,0,.22);
}

.restaurant-page .qr-brand {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    margin-bottom: 15px;
    color: var(--rl-primary);
    font-size: 9px;
    font-weight: 900;
    letter-spacing: 2px;
}

.restaurant-page .qr-modal-content h3 {
    margin: 0 0 7px;
    color: #292d43;
    font-size: 20px;
    font-weight: 850;
}

.restaurant-page .qr-modal-content p {
    margin: 0 0 20px;
    color: #858b9a;
    font-size: 11px;
}

.restaurant-page .qr-image-wrap {
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 230px;
    margin-bottom: 15px;
    padding: 14px;
    border: 1px solid #ededf2;
    border-radius: 11px;
    background: #fff;
}

.restaurant-page #qrCodeCanvas img,
.restaurant-page #qrCodeCanvas canvas {
    display: block;
    max-width: 100%;
    height: auto;
}

.restaurant-page .qr-url {
    overflow-wrap: anywhere;
    padding: 10px;
    margin-bottom: 17px;
    border-radius: 7px;
    background: #f7f7fa;
    color: #777e90;
    font-size: 9px;
    line-height: 1.6;
}

.restaurant-page .qr-modal-actions {
    display: flex;
    justify-content: center;
    flex-wrap: wrap;
    gap: 8px;
}

.restaurant-page .qr-close {
    position: absolute;
    top: -43px;
    right: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 34px;
    height: 34px;
    border: 1px solid rgba(255,255,255,.3);
    border-radius: 50%;
    background: rgba(255,255,255,.12);
    color: #fff;
    font-size: 22px;
    cursor: pointer;
}

/* RESPONSIVE */

@media (max-width: 1100px) {
    .restaurant-page .stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 768px) {
    .restaurant-page {
        padding-top: 5px;
    }

    .restaurant-page .page-heading {
        align-items: flex-start;
        margin-bottom: 20px;
    }

    .restaurant-page .page-title {
        font-size: 22px;
    }

    .restaurant-page .page-description {
        max-width: 430px;
    }

    .restaurant-page .form-grid {
        grid-template-columns: 1fr;
        gap: 15px;
    }

    .restaurant-page .card-heading,
    .restaurant-page .form-card {
        padding: 16px;
    }

    .restaurant-page .table-toolbar {
        padding: 13px;
    }
}

@media (max-width: 560px) {
    .restaurant-page .page-heading {
        display: block;
    }

    .restaurant-page .page-heading > .primary-btn {
        width: 100%;
        margin-top: 16px;
    }

    .restaurant-page .stats-grid {
        gap: 9px;
    }

    .restaurant-page .stat-card {
        gap: 9px;
        padding: 13px 10px;
    }

    .restaurant-page .stat-icon {
        width: 35px;
        height: 35px;
        min-width: 35px;
        border-radius: 9px;
        font-size: 13px;
    }

    .restaurant-page .stat-label {
        font-size: 8px;
        letter-spacing: .3px;
    }

    .restaurant-page .stat-value {
        font-size: 20px;
    }

    .restaurant-page .toolbar-left {
        flex-basis: 100%;
        min-width: 0;
        flex-wrap: wrap;
    }

    .restaurant-page .search-box {
        flex-basis: 100%;
        max-width: none;
    }

    .restaurant-page .filter-select {
        width: 100%;
    }

    .restaurant-page .result-count {
        width: 100%;
    }

    /* Mobile table cards */

    .restaurant-page .table-responsive {
        overflow: visible;
        padding: 11px;
    }

    .restaurant-page table {
        display: block;
        min-width: 0;
    }

    .restaurant-page thead {
        display: none;
    }

    .restaurant-page tbody {
        display: grid;
        gap: 11px;
    }

    .restaurant-page tbody tr {
        display: block;
        padding: 12px;
        border: 1px solid #ececf2;
        border-radius: 10px;
        background: #fff;
        box-shadow: 0 2px 8px rgba(26,30,55,.025);
    }

    .restaurant-page tbody tr:hover {
        background: #fff;
    }

    .restaurant-page td {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 9px 2px;
        border: 0;
        border-bottom: 1px solid #f1f1f5;
        text-align: right;
        font-size: 10px;
    }

    .restaurant-page td:last-child {
        display: block;
        padding-top: 12px;
        border-bottom: 0;
    }

    .restaurant-page td::before {
        content: attr(data-label);
        flex-shrink: 0;
        color: #969baa;
        font-size: 9px;
        font-weight: 800;
        letter-spacing: .35px;
        text-transform: uppercase;
    }

    .restaurant-page td:first-child {
        display: block;
        text-align: left;
    }

    .restaurant-page td:first-child::before {
        display: none;
    }

    .restaurant-page td:nth-child(6)::before {
        display: block;
        margin-bottom: 9px;
    }

    .restaurant-page .action-group {
        justify-content: flex-start;
    }

    .restaurant-page .action-btn {
        min-height: 34px;
        padding: 7px 9px;
    }

    .restaurant-page .form-actions {
        display: grid;
        grid-template-columns: 1fr;
    }

    .restaurant-page .form-actions > * {
        width: 100%;
    }

    .restaurant-page .qr-modal-content {
        padding: 22px 16px;
    }

    .restaurant-page .qr-modal-actions {
        display: grid;
        grid-template-columns: 1fr;
    }

    .restaurant-page .qr-modal-actions > * {
        width: 100%;
    }
}

@media print {
    body * {
        visibility: hidden !important;
    }

    #printQrArea,
    #printQrArea * {
        visibility: visible !important;
    }

    #printQrArea {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        padding: 35px;
        text-align: center;
    }

    #printQrArea img,
    #printQrArea canvas {
        width: 220px !important;
        height: 220px !important;
    }
}
</style>

<div class="restaurant-page">

    <!-- PAGE HEADER -->

    <div class="page-heading">

        <div class="heading-left">

            <div class="eyebrow">
                <i class="fa-solid fa-utensils"></i>
                Restaurant Management
            </div>

            <h1 class="page-title">
                Table & QR Management
            </h1>

            <p class="page-description">
                Manage restaurant seating, table availability and customer QR codes.
            </p>

        </div>

        <a href="#tableForm" class="primary-btn">
            <i class="fa-solid fa-plus"></i>
            Add New Table
        </a>

    </div>

    <!-- FLASH MESSAGE -->

    <?php if ($flash): ?>

        <div class="alert <?= ($flash['type'] ?? '') === 'error' ? 'error' : 'success' ?>">

            <i class="fa-solid <?= ($flash['type'] ?? '') === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check' ?>"></i>

            <?= tableEscape($flash['message'] ?? '') ?>

        </div>

    <?php endif; ?>

    <!-- STATISTICS -->

    <div class="stats-grid">

        <div class="stat-card">
            <div class="stat-icon purple">
                <i class="fa-solid fa-table-cells"></i>
            </div>
            <div>
                <span class="stat-label">Total Tables</span>
                <strong class="stat-value"><?= $totalTables ?></strong>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon green">
                <i class="fa-solid fa-circle-check"></i>
            </div>
            <div>
                <span class="stat-label">Active Tables</span>
                <strong class="stat-value"><?= $activeTables ?></strong>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon red">
                <i class="fa-solid fa-circle-pause"></i>
            </div>
            <div>
                <span class="stat-label">Inactive Tables</span>
                <strong class="stat-value"><?= $inactiveTables ?></strong>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon blue">
                <i class="fa-solid fa-chair"></i>
            </div>
            <div>
                <span class="stat-label">Total Seating Capacity</span>
                <strong class="stat-value"><?= $totalCapacity ?></strong>
            </div>
        </div>

    </div>

    <!-- CREATE / EDIT FORM -->

    <div class="content-card" id="tableForm">

        <div class="card-heading">

            <div>
                <h3>
                    <?= $editTable ? 'Edit Restaurant Table' : 'Add New Restaurant Table' ?>
                </h3>

                <p>
                    <?= $editTable
                        ? 'Update table details. Your existing QR code will remain unchanged.'
                        : 'Create a physical restaurant table and generate its unique QR token.' ?>
                </p>
            </div>

            <?php if ($editTable): ?>
                <a href="tables.php" class="secondary-btn">
                    <i class="fa-solid fa-xmark"></i>
                    Cancel Edit
                </a>
            <?php endif; ?>

        </div>

        <div class="form-card">

            <form method="POST" action="tables.php">

                <input type="hidden" name="csrf_token" value="<?= tableEscape($csrfToken) ?>">

                <input
                    type="hidden"
                    name="action"
                    value="<?= $editTable ? 'update' : 'create' ?>"
                >

                <?php if ($editTable): ?>
                    <input
                        type="hidden"
                        name="table_id"
                        value="<?= (int)$editTable['id'] ?>"
                    >
                <?php endif; ?>

                <div class="form-grid">

                    <div class="form-group">

                        <label for="table_number">
                            Table Number <span class="required-mark">*</span>
                        </label>

                        <input
                            type="text"
                            class="form-control"
                            id="table_number"
                            name="table_number"
                            maxlength="30"
                            placeholder="Example: Table 06"
                            value="<?= tableEscape($editTable['table_number'] ?? '') ?>"
                            required
                        >

                        <span class="form-help">
                            A unique identifier for this restaurant table.
                        </span>

                    </div>

                    <div class="form-group">

                        <label for="table_name">Table Name</label>

                        <input
                            type="text"
                            class="form-control"
                            id="table_name"
                            name="table_name"
                            maxlength="100"
                            placeholder="Example: Family Section"
                            value="<?= tableEscape($editTable['table_name'] ?? '') ?>"
                        >

                        <span class="form-help">
                            Optional descriptive name for staff.
                        </span>

                    </div>

                    <div class="form-group">

                        <label for="capacity">
                            Seating Capacity <span class="required-mark">*</span>
                        </label>

                        <input
                            type="number"
                            class="form-control"
                            id="capacity"
                            name="capacity"
                            min="1"
                            max="50"
                            value="<?= (int)($editTable['capacity'] ?? 2) ?>"
                            required
                        >

                        <span class="form-help">
                            Maximum number of guests this table accommodates.
                        </span>

                    </div>

                </div>

                <div class="form-actions">

                    <button type="submit" class="primary-btn">
                        <i class="fa-solid <?= $editTable ? 'fa-floppy-disk' : 'fa-plus' ?>"></i>
                        <?= $editTable ? 'Save Table Changes' : 'Create Table & Generate QR' ?>
                    </button>

                    <?php if ($editTable): ?>
                        <a href="tables.php" class="secondary-btn">
                            Cancel
                        </a>
                    <?php endif; ?>

                </div>

            </form>

        </div>

    </div>

    <!-- TABLE LIST -->

    <div class="content-card">

        <div class="card-heading">

            <div>
                <h3>Restaurant Tables</h3>
                <p>Manage registered tables, QR codes and availability.</p>
            </div>

            <span class="card-count">
                <?= $totalTables ?> TABLES
            </span>

        </div>

        <?php if (empty($tables)): ?>

            <div class="empty-state">

                <div class="empty-icon">
                    <i class="fa-solid fa-table-cells-large"></i>
                </div>

                <h4>No Restaurant Tables Found</h4>

                <p>Create your first restaurant table using the form above.</p>

            </div>

        <?php else: ?>

            <!-- SEARCH & FILTER -->

            <div class="table-toolbar">

                <div class="toolbar-left">

                    <div class="search-box">
                        <i class="fa-solid fa-magnifying-glass"></i>

                        <input
                            type="search"
                            id="tableSearch"
                            class="search-input"
                            placeholder="Search table number or name..."
                            autocomplete="off"
                        >
                    </div>

                    <select id="statusFilter" class="filter-select">
                        <option value="all">All Status</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>

                </div>

                <span class="result-count" id="resultCount">
                    Showing <?= $totalTables ?> tables
                </span>

            </div>

            <!-- RESPONSIVE TABLE -->

            <div class="table-responsive">

                <table id="restaurantTables">

                    <thead>
                        <tr>
                            <th>Table</th>
                            <th>Capacity</th>
                            <th>Status</th>
                            <th>QR Code</th>
                            <th>Created</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php foreach ($tables as $table): ?>

                        <?php

                        $tableId = (int)$table['id'];
                        $tableNumber = $table['table_number'];
                        $tableName = $table['table_name'];
                        $qrToken = $table['qr_token'];

                        $qrUrl = $menuBaseUrl . '?token=' . rawurlencode($qrToken);

                        $rowSearch = strtolower(
                            $tableNumber . ' ' . $tableName
                        );

                        ?>

                        <tr
                            class="table-row"
                            data-search="<?= tableEscape($rowSearch) ?>"
                            data-status="<?= tableEscape($table['status']) ?>"
                        >

                            <td data-label="Table">

                                <span class="table-number">
                                    <?= tableEscape($tableNumber) ?>
                                </span>

                                <?php if (!empty($tableName)): ?>
                                    <span class="table-subtitle">
                                        <?= tableEscape($tableName) ?>
                                    </span>
                                <?php endif; ?>

                            </td>

                            <td data-label="Capacity">

                                <span class="capacity-label">
                                    <i class="fa-solid fa-users"></i>
                                    <?= (int)$table['capacity'] ?> Guests
                                </span>

                            </td>

                            <td data-label="Status">

                                <span class="status-badge <?= $table['status'] === 'active' ? 'active' : 'inactive' ?>">
                                    <span class="status-dot"></span>
                                    <?= tableEscape(ucfirst($table['status'])) ?>
                                </span>

                            </td>

                            <td data-label="QR Code">

                                <button
                                    type="button"
                                    class="action-btn"
                                    onclick="openQrModal(
                                        <?= htmlspecialchars(json_encode($tableNumber), ENT_QUOTES, 'UTF-8') ?>,
                                        <?= htmlspecialchars(json_encode($qrUrl), ENT_QUOTES, 'UTF-8') ?>
                                    )"
                                >
                                    <i class="fa-solid fa-qrcode"></i>
                                    View QR
                                </button>

                            </td>

                            <td data-label="Created">

                                <span class="created-date">
                                    <?= !empty($table['created_at'])
                                        ? tableEscape(date('d M Y', strtotime($table['created_at'])))
                                        : '—' ?>
                                </span>

                            </td>

                            <td data-label="Actions">

                                <div class="action-group">

                                    <a
                                        href="tables.php?edit=<?= $tableId ?>#tableForm"
                                        class="action-btn"
                                    >
                                        <i class="fa-solid fa-pen"></i>
                                        Edit
                                    </a>

                                    <!-- STATUS ACTION -->

                                    <form
                                        method="POST"
                                        action="tables.php"
                                        onsubmit="return confirm('Are you sure you want to <?= $table['status'] === 'active' ? 'deactivate' : 'activate' ?> this table?');"
                                    >

                                        <input type="hidden" name="csrf_token" value="<?= tableEscape($csrfToken) ?>">
                                        <input type="hidden" name="action" value="toggle_status">
                                        <input type="hidden" name="table_id" value="<?= $tableId ?>">

                                        <input
                                            type="hidden"
                                            name="new_status"
                                            value="<?= $table['status'] === 'active' ? 'inactive' : 'active' ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="action-btn <?= $table['status'] === 'active' ? 'danger' : '' ?>"
                                        >
                                            <i class="fa-solid <?= $table['status'] === 'active' ? 'fa-ban' : 'fa-circle-check' ?>"></i>
                                            <?= $table['status'] === 'active' ? 'Deactivate' : 'Activate' ?>
                                        </button>

                                    </form>

                                    <!-- REGENERATE QR -->

                                    <form
                                        method="POST"
                                        action="tables.php"
                                        onsubmit="return confirm('Regenerate this QR code? The previous QR code will stop working.');"
                                    >

                                        <input type="hidden" name="csrf_token" value="<?= tableEscape($csrfToken) ?>">
                                        <input type="hidden" name="action" value="regenerate_qr">
                                        <input type="hidden" name="table_id" value="<?= $tableId ?>">

                                        <button type="submit" class="action-btn">
                                            <i class="fa-solid fa-rotate"></i>
                                            New QR
                                        </button>

                                    </form>

                                </div>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

            <div class="no-results" id="noResults">
                <i class="fa-solid fa-magnifying-glass"></i>
                No matching restaurant tables found.
            </div>

        <?php endif; ?>

    </div>

    <!-- QR MODAL -->

    <div class="qr-modal" id="qrModal">

        <div class="qr-modal-inner">

            <button
                type="button"
                class="qr-close"
                onclick="closeQrModal()"
                aria-label="Close"
            >
                &times;
            </button>

            <div class="qr-modal-content" id="printQrArea">

                <div class="qr-brand">
                    <i class="fa-solid fa-utensils"></i>
                    HOTELLUX RESTAURANT
                </div>

                <h3 id="qrTableTitle">Restaurant Table</h3>

                <p>Scan to view our restaurant menu</p>

                <div class="qr-image-wrap">
                    <div id="qrCodeCanvas"></div>
                </div>

                <div class="qr-url" id="qrUrlText"></div>

                <div class="qr-modal-actions">

                    <button
                        type="button"
                        class="primary-btn"
                        onclick="downloadQr()"
                    >
                        <i class="fa-solid fa-download"></i>
                        Download QR
                    </button>

                    <button
                        type="button"
                        class="secondary-btn"
                        onclick="printQr()"
                    >
                        <i class="fa-solid fa-print"></i>
                        Print QR
                    </button>

                    <button
                        type="button"
                        class="secondary-btn"
                        onclick="closeQrModal()"
                    >
                        Close
                    </button>

                </div>

            </div>

        </div>

    </div>

</div>

<!-- QR CODE LIBRARY -->

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>

<script>
/* =========================================================
   TABLE SEARCH & FILTER
========================================================= */

(function () {

    const searchInput = document.getElementById('tableSearch');
    const statusFilter = document.getElementById('statusFilter');
    const rows = document.querySelectorAll('.table-row');
    const resultCount = document.getElementById('resultCount');
    const noResults = document.getElementById('noResults');
    const tableElement = document.getElementById('restaurantTables');

    if (!searchInput || !statusFilter) {
        return;
    }

    function filterTables() {

        const searchValue = searchInput.value.trim().toLowerCase();
        const selectedStatus = statusFilter.value;

        let visibleCount = 0;

        rows.forEach(function (row) {

            const searchText = row.dataset.search || '';
            const status = row.dataset.status || '';

            const matchesSearch = searchText.includes(searchValue);

            const matchesStatus =
                selectedStatus === 'all' ||
                selectedStatus === status;

            const shouldShow = matchesSearch && matchesStatus;

            row.style.display = shouldShow ? '' : 'none';

            if (shouldShow) {
                visibleCount++;
            }

        });

        resultCount.textContent =
            'Showing ' + visibleCount + ' of ' + rows.length + ' tables';

        if (noResults) {
            noResults.style.display =
                visibleCount === 0 ? 'block' : 'none';
        }

        if (tableElement) {
            tableElement.style.display =
                visibleCount === 0 ? 'none' : 'table';
        }
    }

    searchInput.addEventListener('input', filterTables);
    statusFilter.addEventListener('change', filterTables);

})();

/* =========================================================
   QR CODE MANAGEMENT
========================================================= */

let currentQrUrl = '';
let currentQrTable = '';

function openQrModal(tableNumber, qrUrl) {

    const modal = document.getElementById('qrModal');
    const qrContainer = document.getElementById('qrCodeCanvas');

    document.getElementById('qrTableTitle').textContent = tableNumber;
    document.getElementById('qrUrlText').textContent = qrUrl;

    currentQrUrl = qrUrl;
    currentQrTable = tableNumber;

    qrContainer.innerHTML = '';

    if (typeof QRCode === 'undefined') {
        alert('QR library could not load. Please check your internet connection.');
        return;
    }

    new QRCode(qrContainer, {
        text: qrUrl,
        width: 210,
        height: 210,
        colorDark: '#171b2b',
        colorLight: '#ffffff',
        correctLevel: QRCode.CorrectLevel.H
    });

    modal.classList.add('show');
    document.body.style.overflow = 'hidden';
}

function closeQrModal() {

    document.getElementById('qrModal').classList.remove('show');
    document.body.style.overflow = '';

}

function getQrImageUrl() {

    const qrContainer = document.getElementById('qrCodeCanvas');

    const canvas = qrContainer.querySelector('canvas');
    const image = qrContainer.querySelector('img');

    if (canvas) {
        return canvas.toDataURL('image/png');
    }

    if (image) {
        return image.src;
    }

    return '';
}

function downloadQr() {

    const imageUrl = getQrImageUrl();

    if (!imageUrl) {
        alert('QR code is not ready yet.');
        return;
    }

    const link = document.createElement('a');

    link.href = imageUrl;

    link.download =
        currentQrTable.replace(/[^a-z0-9_-]/gi, '_') + '-QR.png';

    document.body.appendChild(link);
    link.click();
    link.remove();
}

function printQr() {

    const imageUrl = getQrImageUrl();

    if (!imageUrl) {
        alert('QR code is not ready yet.');
        return;
    }

    const printWindow = window.open('', '_blank', 'width=600,height=700');

    if (!printWindow) {
        alert('Please allow pop-ups to print the QR code.');
        return;
    }

    const safeTitle = currentQrTable.replace(/[<>&"]/g, '');

    printWindow.document.write(`
        <!DOCTYPE html>
        <html>
        <head>
            <title>HotelLux Restaurant QR</title>
            <style>
                body {
                    margin: 0;
                    padding: 45px 20px;
                    text-align: center;
                    font-family: Arial, sans-serif;
                    color: #222;
                }

                h1 {
                    margin-bottom: 8px;
                    font-size: 25px;
                }

                p {
                    margin-bottom: 25px;
                    color: #777;
                    font-size: 13px;
                }

                img {
                    width: 250px;
                    height: 250px;
                }

                .brand {
                    margin-top: 25px;
                    font-size: 13px;
                    font-weight: bold;
                    letter-spacing: 2px;
                }

                .instruction {
                    margin-top: 10px;
                    font-size: 12px;
                }
            </style>
        </head>
        <body>
            <h1>${safeTitle}</h1>
            <p>Scan this QR code to view our restaurant menu</p>
            <img src="${imageUrl}" alt="Restaurant QR Code">
            <div class="brand">HOTELLUX RESTAURANT</div>
            <div class="instruction">Scan • Order • Enjoy</div>
            <script>
                window.onload = function() {
                    window.print();
                };
            <\/script>
        </body>
        </html>
    `);

    printWindow.document.close();
}

/* CLOSE ON BACKDROP */

document.getElementById('qrModal').addEventListener('click', function(event) {

    if (event.target === this) {
        closeQrModal();
    }

});

/* CLOSE WITH ESCAPE */

document.addEventListener('keydown', function(event) {

    if (event.key === 'Escape') {
        closeQrModal();
    }

});
</script>

<?php
/*
 * Shared admin header opens the .content wrapper.
 * Keep these closing tags if your shared header uses that structure.
 */
?>

</div>
</div>
</body>
</html>
