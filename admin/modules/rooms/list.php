<?php
date_default_timezone_set('Asia/Kolkata');

require_once("../../includes/auth_check.php");
require_once("../../includes/db.php");

/* =====================================================
   SESSION & CSRF
===================================================== */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['delete_room_csrf'])) {
    $_SESSION['delete_room_csrf'] = bin2hex(random_bytes(32));
}

$deleteRoomCsrf = $_SESSION['delete_room_csrf'];

/* =====================================================
   HELPERS
===================================================== */

function roomEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function roomFormatDate($date, string $format = 'd M Y, h:i A'): string
{
    if (empty($date)) {
        return 'Not specified';
    }

    $timestamp = strtotime($date);

    return $timestamp !== false ? date($format, $timestamp) : 'Not specified';
}

function roomMoney($amount): string
{
    return '₹' . number_format((float)$amount, 2);
}

/* =====================================================
   FLASH MESSAGES
===================================================== */

$roomSuccess = $_SESSION['room_success'] ?? '';
$roomError = $_SESSION['room_error'] ?? '';

unset($_SESSION['room_success'], $_SESSION['room_error']);

/* =====================================================
   DATE
===================================================== */

$today = date('Y-m-d');
$todayDisplay = date('d M Y');

/* =====================================================
   FETCH ROOM INVENTORY
===================================================== */

$roomsQuery = "
    SELECT
        r.*,

        cm.id AS current_maintenance_id,
        cm.request_code AS current_maintenance_code,
        cm.title AS current_maintenance_title,
        cm.scheduled_start AS current_maintenance_start,
        cm.scheduled_end AS current_maintenance_end,
        cm.status AS current_maintenance_status,

        fm.id AS future_maintenance_id,
        fm.request_code AS future_maintenance_code,
        fm.title AS future_maintenance_title,
        fm.scheduled_start AS future_maintenance_start,
        fm.scheduled_end AS future_maintenance_end,

        CASE
            WHEN cm.id IS NOT NULL THEN 'maintenance'

            WHEN EXISTS (
                SELECT 1
                FROM orders o
                WHERE o.room_id = r.id
                  AND LOWER(TRIM(o.booking_status)) = 'confirmed'
                  AND o.booking_date <= ?
                  AND o.check_out > ?
            )
            THEN 'booked'

            WHEN EXISTS (
                SELECT 1
                FROM orders o
                WHERE o.room_id = r.id
                  AND LOWER(TRIM(o.booking_status)) = 'confirmed'
                  AND o.booking_date > ?
            )
            THEN 'reserved'

            ELSE 'available'
        END AS current_status,

        (
            SELECT MIN(o.booking_date)
            FROM orders o
            WHERE o.room_id = r.id
              AND LOWER(TRIM(o.booking_status)) = 'confirmed'
              AND o.booking_date > ?
        ) AS next_booking_date

    FROM rooms r

    LEFT JOIN maintenance_requests cm
        ON cm.id = (
            SELECT mr.id
            FROM maintenance_requests mr
            WHERE mr.room_id = r.id
              AND mr.status NOT IN ('completed', 'cancelled')
              AND mr.scheduled_start IS NOT NULL
              AND mr.scheduled_start <= NOW()
              AND (
                  mr.scheduled_end IS NULL
                  OR mr.scheduled_end >= NOW()
              )
            ORDER BY mr.scheduled_start DESC, mr.id DESC
            LIMIT 1
        )

    LEFT JOIN maintenance_requests fm
        ON fm.id = (
            SELECT mr2.id
            FROM maintenance_requests mr2
            WHERE mr2.room_id = r.id
              AND mr2.status NOT IN ('completed', 'cancelled')
              AND mr2.scheduled_start > NOW()
            ORDER BY mr2.scheduled_start ASC, mr2.id DESC
            LIMIT 1
        )

    ORDER BY r.id DESC
";

$stmt = $conn->prepare($roomsQuery);

if (!$stmt) {
    error_log("Room inventory prepare failed: " . $conn->error);
    exit("Unable to load room inventory. Please try again later.");
}

$stmt->bind_param(
    "ssss",
    $today,
    $today,
    $today,
    $today
);

if (!$stmt->execute()) {
    error_log("Room inventory execution failed: " . $stmt->error);
    exit("Unable to load room inventory. Please try again later.");
}

$result = $stmt->get_result();

$rooms = [];

/* =====================================================
   ROOM STATISTICS
===================================================== */

$totalRooms = 0;
$availableRooms = 0;
$bookedRooms = 0;
$reservedRooms = 0;
$maintenanceRooms = 0;
$scheduledMaintenanceRooms = 0;
$upcomingRooms = 0;

while ($row = $result->fetch_assoc()) {

    $rooms[] = $row;

    $totalRooms++;

    $status = $row['current_status'] ?? 'available';

    if ($status === 'maintenance') {
        $maintenanceRooms++;
    } elseif ($status === 'booked') {
        $bookedRooms++;
    } elseif ($status === 'reserved') {
        $reservedRooms++;
    } else {
        $availableRooms++;
    }

    if (!empty($row['next_booking_date'])) {
        $upcomingRooms++;
    }

    if (!empty($row['future_maintenance_id'])) {
        $scheduledMaintenanceRooms++;
    }
}

$stmt->close();

$occupancyRate = $totalRooms > 0
    ? round(($bookedRooms / $totalRooms) * 100, 1)
    : 0;

?>

<?php include(__DIR__ . "/../../includes/header.php"); ?>

<style>

/* =====================================================
   HOTEL LUX | PREMIUM ROOM OPERATIONS
===================================================== */

.rooms-page {
    --room-primary: #6857c8;
    --room-primary-dark: #51419f;
    --room-ink: #252941;
    --room-muted: #8b91a5;
    --room-border: #e9eaf1;
    --room-bg: #f8f9fc;

    width: 100%;
    max-width: 1650px;
    margin: 0 auto;
    padding: 8px 0 40px;
    color: var(--room-ink);
    font-family: inherit;
}

.rooms-page *,
.rooms-page *::before,
.rooms-page *::after {
    box-sizing: border-box;
}

/* PAGE HEADER */

.rooms-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    margin-bottom: 27px;
}

.rooms-heading h1 {
    margin: 0;
    color: #252941;
    font-size: clamp(23px, 2vw, 29px);
    font-weight: 800;
    letter-spacing: -.9px;
    line-height: 1.3;
}

.rooms-heading p {
    margin: 7px 0 0;
    color: #858ba0;
    font-size: 12px;
    line-height: 1.7;
}

.rooms-header-meta {
    display: flex;
    align-items: center;
    gap: 9px;
    margin-top: 12px;
    color: #858ba0;
    font-size: 10px;
    font-weight: 600;
}

.rooms-header-meta i {
    color: var(--room-primary);
}

.rooms-header-meta .meta-dot {
    width: 4px;
    height: 4px;
    border-radius: 50%;
    background: #c5c7d3;
}

/* PRIMARY BUTTON */

.add-room-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    min-height: 43px;
    padding: 0 19px;
    border: 1px solid var(--room-primary);
    border-radius: 9px;
    background: linear-gradient(135deg, #7564d6, #5e4db7);
    color: #fff;
    text-decoration: none;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
    box-shadow: 0 5px 13px rgba(104,87,200,.18);
    transition: .2s ease;
}

.add-room-btn:hover {
    background: var(--room-primary-dark);
    border-color: var(--room-primary-dark);
    color: #fff;
    transform: translateY(-2px);
    box-shadow: 0 8px 18px rgba(104,87,200,.22);
}

/* ALERTS */

.room-alert {
    display: flex;
    align-items: flex-start;
    gap: 11px;
    padding: 14px 17px;
    border-radius: 10px;
    margin-bottom: 19px;
    font-size: 11px;
    line-height: 1.6;
}

.room-alert i {
    font-size: 15px;
    margin-top: 1px;
}

.room-alert-success {
    color: #16764b;
    background: #effaf4;
    border: 1px solid #d3eddd;
}

.room-alert-error {
    color: #b42332;
    background: #fff2f2;
    border: 1px solid #f3d5d7;
}

/* OCCUPANCY OVERVIEW */

.room-summary-strip {
    position: relative;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 22px;
    min-height: 116px;
    padding: 22px 27px;
    margin-bottom: 21px;
    border: 1px solid rgba(255,255,255,.09);
    border-radius: 13px;
    color: #fff;
    background:
        radial-gradient(circle at 90% 15%, rgba(174,157,255,.19), transparent 32%),
        linear-gradient(115deg, #29234f 0%, #40366f 55%, #55468e 100%);
    box-shadow: 0 7px 23px rgba(48,40,92,.12);
}

.room-summary-strip::after {
    content: '';
    position: absolute;
    width: 190px;
    height: 190px;
    right: 13%;
    bottom: -145px;
    border: 1px solid rgba(255,255,255,.09);
    border-radius: 50%;
    box-shadow: 0 0 0 22px rgba(255,255,255,.025),
                0 0 0 45px rgba(255,255,255,.02);
    pointer-events: none;
}

.room-summary-left {
    display: flex;
    align-items: center;
    gap: 15px;
    min-width: 0;
    position: relative;
    z-index: 1;
}

.room-summary-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 47px;
    height: 47px;
    flex: 0 0 47px;
    border-radius: 12px;
    background: rgba(255,255,255,.13);
    color: #e7e1ff;
    font-size: 18px;
}

.room-summary-title {
    font-size: 13px;
    font-weight: 750;
    color: #fff;
}

.room-summary-subtitle {
    margin-top: 6px;
    color: rgba(255,255,255,.65);
    font-size: 10px;
    line-height: 1.6;
}

.room-summary-rate {
    min-width: 115px;
    text-align: right;
    position: relative;
    z-index: 1;
}

.room-summary-rate strong {
    display: block;
    font-size: 31px;
    font-weight: 800;
    letter-spacing: -1.2px;
}

.room-summary-rate span {
    display: block;
    margin-top: 3px;
    font-size: 10px;
    color: rgba(255,255,255,.7);
}

/* OCCUPANCY PROGRESS */

.room-progress {
    width: 100%;
    max-width: 210px;
    height: 5px;
    margin-top: 11px;
    overflow: hidden;
    border-radius: 20px;
    background: rgba(255,255,255,.19);
}

.room-progress-fill {
    height: 100%;
    border-radius: inherit;
    background: #c9bdff;
    transition: width .4s ease;
}

/* STATISTICS */

.room-stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 25px;
}

.room-stat {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    min-width: 0;
    min-height: 112px;
    padding: 19px 20px;
    border: 1px solid var(--room-border);
    border-radius: 11px;
    background: #fff;
    transition: .22s ease;
}

.room-stat:hover {
    transform: translateY(-3px);
    border-color: #dcd6f6;
    box-shadow: 0 8px 23px rgba(37,41,65,.055);
}

.room-stat-info {
    min-width: 0;
}

.room-stat-label {
    margin-bottom: 11px;
    color: #888ea2;
    font-size: 10px;
    font-weight: 650;
}

.room-stat-value {
    color: #252941;
    font-size: 27px;
    font-weight: 800;
    letter-spacing: -1px;
    line-height: 1;
}

.room-stat-note {
    margin-top: 8px;
    color: #a1a5b3;
    font-size: 9px;
    line-height: 1.5;
}

.room-stat-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 46px;
    height: 46px;
    min-width: 46px;
    border-radius: 12px;
    font-size: 17px;
}

.icon-total { background: #efedff; color: #6957c8; }
.icon-available { background: #e8f8ef; color: #17965e; }
.icon-booked { background: #fff1e8; color: #d97732; }
.icon-reserved { background: #eaf2ff; color: #3974c6; }
.icon-maintenance { background: #fff0df; color: #b96b1c; }
.icon-scheduled { background: #f0edff; color: #6957c8; }

/* INVENTORY CONTAINER */

.rooms-card {
    overflow: hidden;
    background: #fff;
    border: 1px solid var(--room-border);
    border-radius: 12px;
    box-shadow: 0 3px 15px rgba(30,35,70,.025);
}

.rooms-card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    padding: 21px 23px;
    border-bottom: 1px solid #eff0f4;
}

.rooms-card-title h2 {
    margin: 0;
    color: #292e42;
    font-size: 14px;
    font-weight: 800;
    letter-spacing: -.2px;
}

.rooms-card-title p {
    margin: 6px 0 0;
    color: #969bad;
    font-size: 10px;
    line-height: 1.6;
}

/* SEARCH AND FILTER */

.rooms-controls {
    display: flex;
    align-items: center;
    gap: 9px;
    min-width: 0;
}

.room-search {
    position: relative;
    width: 235px;
}

.room-search i {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: #9ca2b3;
    font-size: 11px;
    pointer-events: none;
}

.room-search input {
    width: 100%;
    height: 39px;
    padding: 9px 12px 9px 35px;
    border: 1px solid #e8eaf0;
    border-radius: 8px;
    outline: none;
    background: #fafbfc;
    color: #42485b;
    font-family: inherit;
    font-size: 10px;
    transition: .2s ease;
}

.room-search input:focus {
    border-color: #8878dc;
    background: #fff;
    box-shadow: 0 0 0 3px rgba(104,87,200,.08);
}

.room-search input::placeholder {
    color: #a5a9b7;
}

/* =====================================================
   CUSTOM ROOM STATUS DROPDOWN
===================================================== */

.room-custom-select {
    position: relative;
    width: 190px;
    min-width: 0;
}

.room-select-trigger {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    width: 100%;
    height: 39px;
    padding: 0 12px;
    border: 1px solid #e8eaf0;
    border-radius: 8px;
    background: #fff;
    color: #555c70;
    font-family: inherit;
    font-size: 10px;
    font-weight: 600;
    text-align: left;
    cursor: pointer;
    transition: border-color .2s, box-shadow .2s;
}

.room-select-trigger:hover,
.room-select-trigger[aria-expanded="true"] {
    border-color: #8878dc;
    box-shadow: 0 0 0 3px rgba(104,87,200,.08);
}

.room-select-trigger .select-label {
    min-width: 0;
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
}

.room-select-trigger .select-arrow {
    flex-shrink: 0;
    color: #929caf;
    font-size: 10px;
    transition: transform .2s ease;
}

.room-select-trigger[aria-expanded="true"] .select-arrow {
    transform: rotate(180deg);
}

/* Dropdown menu is fixed to avoid parent overflow clipping */

.room-select-menu {
    position: fixed;
    z-index: 999999;
    display: none;
    min-width: 150px;
    max-height: 280px;
    overflow-y: auto;
    padding: 6px;
    background: #fff;
    border: 1px solid #e7eaf1;
    border-radius: 11px;
    box-shadow: 0 14px 38px rgba(25,35,58,.17);
    scrollbar-width: thin;
    scrollbar-color: #d7d2ee transparent;
    overscroll-behavior: contain;
    -webkit-overflow-scrolling: touch;
}

.room-select-menu.is-open {
    display: block;
    animation: roomMenuIn .15s ease;
}

@keyframes roomMenuIn {
    from {
        opacity: 0;
        transform: translateY(4px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.room-select-option {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    width: 100%;
    min-height: 39px;
    padding: 9px 11px;
    border: 0;
    border-radius: 7px;
    background: transparent;
    color: #59647a;
    font-family: inherit;
    font-size: 11px;
    font-weight: 600;
    text-align: left;
    cursor: pointer;
    transition: background .15s, color .15s;
}

.room-select-option:hover,
.room-select-option:focus-visible {
    background: #f5f3ff;
    color: #5f4ebd;
    outline: none;
}

.room-select-option.is-selected {
    background: #f0edff;
    color: #5f4ebd;
    font-weight: 800;
}

.room-select-option i {
    flex-shrink: 0;
    font-size: 10px;
}

.room-native-select {
    position: absolute !important;
    width: 1px !important;
    height: 1px !important;
    padding: 0 !important;
    margin: -1px !important;
    overflow: hidden !important;
    clip: rect(0, 0, 0, 0) !important;
    white-space: nowrap !important;
    border: 0 !important;
    opacity: 0 !important;
    pointer-events: none !important;
}

/* TABLE */

.rooms-table-wrapper {
    width: 100%;
    overflow-x: auto;
    scrollbar-width: thin;
    scrollbar-color: #d6d2e9 #f6f6fa;
}

.rooms-table {
    width: 100%;
    min-width: 960px;
    border-collapse: collapse;
    text-align: left;
}

.rooms-table th {
    padding: 15px 20px;
    background: #fafbfc;
    color: #858ba0;
    font-size: 9px;
    font-weight: 750;
    text-transform: uppercase;
    letter-spacing: .7px;
    white-space: nowrap;
}

.rooms-table td {
    padding: 16px 20px;
    border-top: 1px solid #f0f1f5;
    color: #555c70;
    font-size: 10px;
    vertical-align: middle;
}

.rooms-table tbody tr {
    transition: background .2s ease;
}

.rooms-table tbody tr:hover {
    background: #fafaff;
}

.rooms-table tbody tr:last-child td {
    border-bottom: none;
}

/* ROOM INFORMATION */

.room-info {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 190px;
}

.room-image,
.room-placeholder {
    width: 57px;
    height: 49px;
    min-width: 57px;
    border-radius: 9px;
    object-fit: cover;
}

.room-image {
    border: 1px solid #ececf1;
    background: #f0f1f5;
}

.room-placeholder {
    display: flex;
    align-items: center;
    justify-content: center;
    background: #f0edfc;
    color: #7565c9;
    font-size: 17px;
}

.room-name {
    color: #30364b;
    font-size: 11px;
    font-weight: 750;
    line-height: 1.5;
}

.room-id {
    margin-top: 4px;
    color: #9ca2b3;
    font-size: 9px;
}

.room-price {
    color: #30364b;
    font-size: 11px;
    font-weight: 800;
    white-space: nowrap;
}

.room-id-number {
    color: #687086;
    font-weight: 650;
    white-space: nowrap;
}

/* STATUS */

.room-status {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 7px 10px;
    border-radius: 6px;
    font-size: 9px;
    font-weight: 750;
    white-space: nowrap;
}

.room-status::before {
    content: '';
    width: 6px;
    height: 6px;
    flex: 0 0 6px;
    border-radius: 50%;
    background: currentColor;
}

.status-available { background: #e8f8ef; color: #168453; }
.status-booked { background: #fff0e9; color: #c66a32; }
.status-reserved { background: #eaf2ff; color: #3974c6; }
.status-maintenance { background: #fff0df; color: #a65b16; }
.status-scheduled { background: #f0edff; color: #6957c8; }

.room-status-stack {
    display: flex;
    align-items: flex-start;
    flex-direction: column;
    gap: 7px;
    min-width: 190px;
}

.next-booking,
.maintenance-detail {
    display: block;
    max-width: 245px;
    margin-top: 4px;
    font-size: 9px;
    line-height: 1.7;
    white-space: normal;
}

.next-booking { color: #9299aa; }

.next-booking i {
    margin-right: 4px;
    color: #8c7bdb;
}

.maintenance-detail { color: #926321; }

.maintenance-detail strong {
    color: #59546c;
    font-weight: 700;
}

.maintenance-detail a {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    margin-top: 5px;
    color: #6857c8;
    font-weight: 750;
    text-decoration: none;
}

.maintenance-detail a:hover {
    text-decoration: underline;
}

/* ACTIONS */

.room-actions {
    display: flex;
    align-items: center;
    gap: 7px;
}

.action-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-height: 32px;
    padding: 7px 11px;
    border-radius: 7px;
    font-size: 9px;
    font-weight: 750;
    text-decoration: none;
    transition: .2s ease;
    white-space: nowrap;
}

.edit-btn {
    border: 1px solid #e9e5ff;
    background: #f2f0ff;
    color: #6654bd;
}

.edit-btn:hover {
    border-color: #d8d0ff;
    background: #e7e2ff;
    color: #5544b4;
}

.delete-room-form {
    display: inline-flex;
    margin: 0;
    padding: 0;
}

.delete-btn {
    border: 1px solid #f6dddd;
    background: #fff3f3;
    color: #d34e58;
    font-family: inherit;
    cursor: pointer;
}

.delete-btn:hover {
    background: #ffe5e5;
    border-color: #f3caca;
    color: #b92e39;
}

/* EMPTY STATES */

.empty-state {
    padding: 58px 20px;
    text-align: center;
}

.empty-state-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 63px;
    height: 63px;
    margin: 0 auto 17px;
    border-radius: 17px;
    background: #f2efff;
    color: #8574d4;
    font-size: 23px;
}

.empty-state h3 {
    margin: 0 0 7px;
    color: #43495e;
    font-size: 14px;
    font-weight: 750;
}

.empty-state p {
    margin: 0;
    color: #969daf;
    font-size: 10px;
    line-height: 1.7;
}

.no-results {
    display: none;
    padding: 38px 20px;
    color: #9299aa;
    text-align: center;
    font-size: 11px;
}

.no-results i {
    margin-right: 6px;
    color: #8675d4;
}

/* TABLE FOOTER */

.rooms-table-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 15px 21px;
    border-top: 1px solid #eff0f4;
    color: #9299aa;
    font-size: 9px;
}

.rooms-table-footer strong {
    color: #42485b;
    font-weight: 800;
}

.rooms-table-footer i {
    margin-right: 5px;
    color: #8775d4;
}

/* ACCESSIBILITY */

.rooms-page a:focus-visible,
.rooms-page button:focus-visible,
.rooms-page input:focus-visible {
    outline: 3px solid rgba(104,87,200,.25);
    outline-offset: 2px;
}

/* TABLET */

@media (max-width: 1100px) {

    .room-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .rooms-card-header {
        align-items: flex-start;
        flex-direction: column;
    }

    .rooms-controls {
        width: 100%;
    }

    .room-search {
        flex: 1;
        width: auto;
    }

    .room-custom-select {
        flex: 0 0 190px;
    }
}

/* MOBILE */

@media (max-width: 600px) {

    .rooms-page {
        padding-top: 3px;
    }

    .rooms-header {
        align-items: stretch;
        flex-direction: column;
        gap: 16px;
        margin-bottom: 20px;
    }

    .rooms-heading h1 {
        font-size: 23px;
    }

    .rooms-heading p {
        font-size: 11px;
    }

    .add-room-btn {
        width: 100%;
        min-height: 44px;
    }

    .room-summary-strip {
        align-items: flex-start;
        gap: 12px;
        padding: 18px 16px;
        min-height: 100px;
    }

    .room-summary-left {
        gap: 10px;
    }

    .room-summary-icon {
        width: 38px;
        height: 38px;
        flex-basis: 38px;
        font-size: 15px;
    }

    .room-summary-title { font-size: 11px; }
    .room-summary-subtitle { font-size: 9px; }

    .room-summary-rate { min-width: 76px; }
    .room-summary-rate strong { font-size: 23px; }
    .room-summary-rate span { font-size: 8px; }

    .room-progress { max-width: 100%; }

    .room-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
        margin-bottom: 19px;
    }

    .room-stat {
        min-height: 104px;
        padding: 14px 12px;
        gap: 7px;
    }

    .room-stat-label {
        font-size: 9px;
        line-height: 1.5;
        margin-bottom: 8px;
    }

    .room-stat-value { font-size: 23px; }
    .room-stat-note { font-size: 8px; }

    .room-stat-icon {
        width: 34px;
        height: 34px;
        min-width: 34px;
        border-radius: 9px;
        font-size: 13px;
    }

    .rooms-card-header {
        padding: 17px 15px;
        gap: 15px;
    }

    .rooms-card-title h2 { font-size: 13px; }

    .rooms-controls {
        flex-direction: column;
        align-items: stretch;
        gap: 9px;
    }

    .room-search,
    .room-custom-select {
        width: 100%;
        flex: 1 1 auto;
    }

    .room-search input,
    .room-select-trigger {
        height: 43px;
    }

    .rooms-table {
        min-width: 920px;
    }

    .rooms-table th { padding: 13px 14px; }
    .rooms-table td { padding: 14px; }

    .rooms-table-footer {
        align-items: flex-start;
        flex-direction: column;
        padding: 14px 15px;
        line-height: 1.7;
    }

    .empty-state { padding: 43px 15px; }
}

/* SMALL MOBILE */

@media (max-width: 360px) {

    .room-stats {
        grid-template-columns: 1fr;
    }

    .room-stat { min-height: 90px; }

    .room-summary-strip { padding: 15px 12px; }

    .room-summary-rate strong { font-size: 20px; }

    .room-summary-icon {
        width: 34px;
        height: 34px;
        flex-basis: 34px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .rooms-page *,
    .rooms-page *::before,
    .rooms-page *::after {
        transition-duration: .01ms !important;
        animation-duration: .01ms !important;
        scroll-behavior: auto !important;
    }
}

</style>

<div class="rooms-page">

    <!-- PAGE HEADER -->

    <div class="rooms-header">

        <div class="rooms-heading">

            <h1>Room Management</h1>

            <p>
                Manage room inventory, occupancy, pricing, maintenance and upcoming reservations.
            </p>

            <div class="rooms-header-meta">
                <i class="fa-regular fa-calendar"></i>
                Inventory overview
                <span class="meta-dot"></span>
                <?= roomEscape($todayDisplay) ?>
            </div>

        </div>

        <a href="add.php" class="add-room-btn">
            <i class="fa-solid fa-plus"></i>
            Add New Room
        </a>

    </div>

    <!-- FLASH MESSAGES -->

    <?php if ($roomSuccess !== ''): ?>
        <div class="room-alert room-alert-success">
            <i class="fa-solid fa-circle-check"></i>
            <div><?= roomEscape($roomSuccess) ?></div>
        </div>
    <?php endif; ?>

    <?php if ($roomError !== ''): ?>
        <div class="room-alert room-alert-error">
            <i class="fa-solid fa-circle-exclamation"></i>
            <div><?= roomEscape($roomError) ?></div>
        </div>
    <?php endif; ?>

    <!-- OCCUPANCY OVERVIEW -->

    <div class="room-summary-strip">

        <div class="room-summary-left">

            <div class="room-summary-icon">
                <i class="fa-solid fa-chart-pie"></i>
            </div>

            <div>

                <div class="room-summary-title">
                    Room Occupancy Overview
                </div>

                <div class="room-summary-subtitle">
                    Currently occupied rooms compared with total room inventory
                </div>

                <div
                    class="room-progress"
                    role="progressbar"
                    aria-label="Current room occupancy"
                    aria-valuenow="<?= $occupancyRate ?>"
                    aria-valuemin="0"
                    aria-valuemax="100"
                >
                    <div
                        class="room-progress-fill"
                        style="width: <?= min(100, max(0, $occupancyRate)) ?>%;"
                    ></div>
                </div>

            </div>

        </div>

        <div class="room-summary-rate">
            <strong><?= number_format($occupancyRate, 1) ?>%</strong>
            <span>Current Occupancy</span>
        </div>

    </div>

    <!-- STATISTICS -->

    <div class="room-stats">

        <div class="room-stat">
            <div class="room-stat-info">
                <div class="room-stat-label">Total Rooms</div>
                <div class="room-stat-value"><?= $totalRooms ?></div>
                <div class="room-stat-note">Registered room inventory</div>
            </div>
            <div class="room-stat-icon icon-total">
                <i class="fa-solid fa-bed"></i>
            </div>
        </div>

        <div class="room-stat">
            <div class="room-stat-info">
                <div class="room-stat-label">Available Today</div>
                <div class="room-stat-value"><?= $availableRooms ?></div>
                <div class="room-stat-note">Not occupied or under maintenance</div>
            </div>
            <div class="room-stat-icon icon-available">
                <i class="fa-solid fa-circle-check"></i>
            </div>
        </div>

        <div class="room-stat">
            <div class="room-stat-info">
                <div class="room-stat-label">Currently Occupied</div>
                <div class="room-stat-value"><?= $bookedRooms ?></div>
                <div class="room-stat-note">Active confirmed stays</div>
            </div>
            <div class="room-stat-icon icon-booked">
                <i class="fa-solid fa-calendar-check"></i>
            </div>
        </div>

        <div class="room-stat">
            <div class="room-stat-info">
                <div class="room-stat-label">Reserved Rooms</div>
                <div class="room-stat-value"><?= $reservedRooms ?></div>
                <div class="room-stat-note">Future confirmed reservations</div>
            </div>
            <div class="room-stat-icon icon-reserved">
                <i class="fa-solid fa-calendar-days"></i>
            </div>
        </div>

        <div class="room-stat">
            <div class="room-stat-info">
                <div class="room-stat-label">Under Maintenance</div>
                <div class="room-stat-value"><?= $maintenanceRooms ?></div>
                <div class="room-stat-note">Currently within maintenance schedule</div>
            </div>
            <div class="room-stat-icon icon-maintenance">
                <i class="fa-solid fa-screwdriver-wrench"></i>
            </div>
        </div>

        <div class="room-stat">
            <div class="room-stat-info">
                <div class="room-stat-label">Scheduled Maintenance</div>
                <div class="room-stat-value"><?= $scheduledMaintenanceRooms ?></div>
                <div class="room-stat-note">Rooms with future maintenance</div>
            </div>
            <div class="room-stat-icon icon-scheduled">
                <i class="fa-solid fa-calendar-plus"></i>
            </div>
        </div>

    </div>

    <!-- ROOM INVENTORY -->

    <div class="rooms-card">

        <div class="rooms-card-header">

            <div class="rooms-card-title">
                <h2>Room Inventory</h2>
                <p>
                    Complete room overview with live booking and maintenance information
                </p>
            </div>

            <div class="rooms-controls">

                <div class="room-search">
                    <i class="fa-solid fa-magnifying-glass"></i>

                    <input
                        type="text"
                        id="roomSearch"
                        placeholder="Search room name or ID..."
                        autocomplete="off"
                        aria-label="Search rooms"
                    >
                </div>

                <!-- CUSTOM RESPONSIVE STATUS DROPDOWN -->

                <div class="room-custom-select" id="roomStatusDropdown">

                    <select
                        class="room-native-select"
                        id="roomFilter"
                        aria-label="Filter rooms by status"
                        tabindex="-1"
                    >
                        <option value="all">All Status</option>
                        <option value="available">Available</option>
                        <option value="booked">Occupied</option>
                        <option value="reserved">Reserved</option>
                        <option value="maintenance">Under Maintenance</option>
                        <option value="scheduled">Scheduled Maintenance</option>
                    </select>

                    <button
                        type="button"
                        class="room-select-trigger"
                        aria-label="Filter rooms by status"
                        aria-haspopup="listbox"
                        aria-expanded="false"
                        aria-controls="roomStatusMenu"
                    >
                        <span class="select-label">All Status</span>
                        <i class="fa-solid fa-chevron-down select-arrow"></i>
                    </button>

                    <div
                        class="room-select-menu"
                        id="roomStatusMenu"
                        role="listbox"
                        aria-label="Room status options"
                    ></div>

                </div>

            </div>

        </div>

        <!-- TABLE -->

        <div class="rooms-table-wrapper">

            <table class="rooms-table">

                <thead>
                    <tr>
                        <th>Room</th>
                        <th>Room ID</th>
                        <th>Price / Night</th>
                        <th>Room Status & Schedule</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody id="roomsTableBody">

                <?php if (count($rooms) > 0): ?>

                    <?php foreach ($rooms as $row): ?>

                        <?php

                        $roomId = (int)$row['id'];
                        $roomName = $row['name'] ?? 'Unnamed Room';
                        $roomPrice = (float)($row['price'] ?? 0);
                        $status = $row['current_status'] ?? 'available';
                        $nextBookingDate = $row['next_booking_date'] ?? null;

                        $hasFutureMaintenance = !empty($row['future_maintenance_id']);

                        $imagePath = trim((string)($row['image'] ?? ''));
                        $imageUrl = '';

                        if ($imagePath !== '') {

                            if (
                                strpos($imagePath, 'https://') === 0 ||
                                strpos($imagePath, 'http://') === 0
                            ) {
                                $imageUrl = $imagePath;

                            } elseif (strpos($imagePath, 'uploads/') === 0) {

                                $imageUrl = '/hotel-booking/' . $imagePath;

                            } else {

                                $imageUrl = '/' . ltrim($imagePath, '/');

                            }
                        }

                        ?>

                        <tr
                            class="room-row"
                            data-name="<?= roomEscape(strtolower($roomName)) ?>"
                            data-id="<?= $roomId ?>"
                            data-status="<?= roomEscape($status) ?>"
                            data-has-scheduled="<?= $hasFutureMaintenance ? 'yes' : 'no' ?>"
                        >

                            <!-- ROOM DETAILS -->

                            <td>

                                <div class="room-info">

                                    <?php if ($imageUrl !== ''): ?>

                                        <img
                                            src="<?= roomEscape($imageUrl) ?>"
                                            class="room-image"
                                            alt="<?= roomEscape($roomName) ?>"
                                            loading="lazy"
                                            onerror="this.style.display='none';this.nextElementSibling.style.display='flex';"
                                        >

                                        <div class="room-placeholder" style="display:none;">
                                            <i class="fa-solid fa-bed"></i>
                                        </div>

                                    <?php else: ?>

                                        <div class="room-placeholder">
                                            <i class="fa-solid fa-bed"></i>
                                        </div>

                                    <?php endif; ?>

                                    <div>
                                        <div class="room-name">
                                            <?= roomEscape($roomName) ?>
                                        </div>

                                        <div class="room-id">
                                            Room #<?= $roomId ?>
                                        </div>
                                    </div>

                                </div>

                            </td>

                            <!-- ROOM ID -->

                            <td>
                                <span class="room-id-number">#<?= $roomId ?></span>
                            </td>

                            <!-- PRICE -->

                            <td>
                                <span class="room-price">
                                    <?= roomMoney($roomPrice) ?>
                                </span>
                            </td>

                            <!-- STATUS AND SCHEDULE -->

                            <td>

                                <div class="room-status-stack">

                                    <?php if ($status === 'maintenance'): ?>

                                        <span class="room-status status-maintenance">
                                            Under Maintenance
                                        </span>

                                        <div class="maintenance-detail">

                                            <strong>
                                                <?= roomEscape(
                                                    $row['current_maintenance_title']
                                                    ?? 'Active maintenance'
                                                ) ?>
                                            </strong>

                                            <br>

                                            Until:
                                            <?= roomEscape(
                                                roomFormatDate($row['current_maintenance_end'])
                                            ) ?>

                                            <br>

                                            <a href="../maintenance/view.php?id=<?= (int)$row['current_maintenance_id'] ?>">
                                                View Maintenance
                                                <i class="fa-solid fa-arrow-up-right-from-square"></i>
                                            </a>

                                        </div>

                                    <?php elseif ($status === 'booked'): ?>

                                        <span class="room-status status-booked">
                                            Occupied
                                        </span>

                                    <?php elseif ($status === 'reserved'): ?>

                                        <span class="room-status status-reserved">
                                            Reserved
                                        </span>

                                    <?php else: ?>

                                        <span class="room-status status-available">
                                            Available
                                        </span>

                                    <?php endif; ?>

                                    <?php if (!empty($nextBookingDate)): ?>

                                        <span class="next-booking">
                                            <i class="fa-regular fa-calendar"></i>
                                            Next reservation:
                                            <?= roomEscape(
                                                roomFormatDate($nextBookingDate, 'd M Y')
                                            ) ?>
                                        </span>

                                    <?php endif; ?>

                                    <?php if ($hasFutureMaintenance): ?>

                                        <div class="maintenance-detail">

                                            <span class="room-status status-scheduled">
                                                Scheduled Maintenance
                                            </span>

                                            <br>

                                            <strong>
                                                <?= roomEscape(
                                                    $row['future_maintenance_title']
                                                    ?? 'Maintenance scheduled'
                                                ) ?>
                                            </strong>

                                            <br>

                                            Starts:
                                            <?= roomEscape(
                                                roomFormatDate($row['future_maintenance_start'])
                                            ) ?>

                                            <br>

                                            <a href="../maintenance/view.php?id=<?= (int)$row['future_maintenance_id'] ?>">
                                                View Request
                                                <i class="fa-solid fa-arrow-up-right-from-square"></i>
                                            </a>

                                        </div>

                                    <?php endif; ?>

                                </div>

                            </td>

                            <!-- ACTIONS -->

                            <td>

                                <div class="room-actions">

                                    <a
                                        href="edit.php?id=<?= $roomId ?>"
                                        class="action-btn edit-btn"
                                        title="Edit room"
                                    >
                                        <i class="fa-solid fa-pen"></i>
                                        Edit
                                    </a>

                                    <form
                                        action="delete.php"
                                        method="POST"
                                        class="delete-room-form"
                                        onsubmit="return confirm('Are you sure you want to delete this room? This action cannot be undone.');"
                                    >

                                        <input
                                            type="hidden"
                                            name="id"
                                            value="<?= $roomId ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= roomEscape($deleteRoomCsrf) ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="action-btn delete-btn"
                                            title="Delete room"
                                        >
                                            <i class="fa-solid fa-trash"></i>
                                            Delete
                                        </button>

                                    </form>

                                </div>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="5">

                            <div class="empty-state">

                                <div class="empty-state-icon">
                                    <i class="fa-solid fa-bed"></i>
                                </div>

                                <h3>No Rooms Found</h3>

                                <p>
                                    Your room inventory is currently empty.
                                    Add your first room to get started.
                                </p>

                            </div>

                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

            <!-- SEARCH EMPTY STATE -->

            <div class="no-results" id="noResults">
                <i class="fa-solid fa-magnifying-glass"></i>
                No matching rooms found. Try changing your search or filter.
            </div>

        </div>

        <!-- FOOTER -->

        <div class="rooms-table-footer">

            <span>
                Showing
                <strong id="visibleRoomCount"><?= count($rooms) ?></strong>
                of <?= $totalRooms ?> rooms
            </span>

            <span>
                <i class="fa-regular fa-calendar"></i>
                Inventory status as of <?= roomEscape($todayDisplay) ?>
            </span>

        </div>

    </div>

</div>

<script>

/* =====================================================
   ROOM SEARCH & FILTER + RESPONSIVE CUSTOM DROPDOWN
===================================================== */

document.addEventListener('DOMContentLoaded', function () {

    'use strict';

    const searchInput = document.getElementById('roomSearch');
    const filterSelect = document.getElementById('roomFilter');
    const dropdown = document.getElementById('roomStatusDropdown');

    const rows = Array.from(document.querySelectorAll('.room-row'));

    const noResults = document.getElementById('noResults');
    const visibleCount = document.getElementById('visibleRoomCount');

    if (!searchInput || !filterSelect || !dropdown || !visibleCount) {
        return;
    }

    const trigger = dropdown.querySelector('.room-select-trigger');
    const label = dropdown.querySelector('.select-label');
    const menu = dropdown.querySelector('.room-select-menu');

    let isOpen = false;

    /* =================================================
       ROOM FILTER FUNCTION
    ================================================= */

    function filterRooms() {

        const searchValue = searchInput.value.toLowerCase().trim();
        const filterValue = filterSelect.value;

        let visible = 0;

        rows.forEach(function (row) {

            const name = row.dataset.name || '';
            const id = row.dataset.id || '';
            const status = row.dataset.status || '';

            const hasScheduled =
                row.dataset.hasScheduled === 'yes';

            const matchesSearch =
                name.includes(searchValue) ||
                id.includes(searchValue);

            let matchesStatus = false;

            switch (filterValue) {

                case 'all':
                    matchesStatus = true;
                    break;

                case 'scheduled':
                    matchesStatus = hasScheduled;
                    break;

                case 'maintenance':
                    matchesStatus = status === 'maintenance';
                    break;

                default:
                    matchesStatus = status === filterValue;
                    break;

            }

            const shouldDisplay = matchesSearch && matchesStatus;

            row.style.display = shouldDisplay ? '' : 'none';

            if (shouldDisplay) {
                visible++;
            }

        });

        visibleCount.textContent = visible;

        if (noResults) {

            noResults.style.display =
                rows.length > 0 && visible === 0
                    ? 'block'
                    : 'none';

        }

    }

    /* =================================================
       CLOSE DROPDOWN
    ================================================= */

    function closeDropdown(returnFocus = false) {

        if (!isOpen) {
            return;
        }

        menu.classList.remove('is-open');
        menu.style.display = 'none';

        trigger.setAttribute('aria-expanded', 'false');

        isOpen = false;

        if (returnFocus) {
            trigger.focus();
        }

    }

    /* =================================================
       POSITION DROPDOWN
    ================================================= */

    function positionMenu() {

        if (!isOpen) {
            return;
        }

        const rect = trigger.getBoundingClientRect();

        const viewportHeight = window.innerHeight;
        const viewportWidth = window.innerWidth;

        const gap = 7;
        const edge = 8;

        const availableBelow =
            viewportHeight - rect.bottom - edge - gap;

        const availableAbove =
            rect.top - edge - gap;

        const openAbove =
            availableBelow < 190 &&
            availableAbove > availableBelow;

        const availableSpace = openAbove
            ? availableAbove
            : availableBelow;

        const maxHeight = Math.max(
            100,
            Math.min(280, availableSpace)
        );

        const menuWidth = Math.min(
            Math.max(rect.width, 170),
            viewportWidth - (edge * 2)
        );

        let left = rect.left;

        left = Math.max(
            edge,
            Math.min(
                left,
                viewportWidth - menuWidth - edge
            )
        );

        menu.style.width = menuWidth + 'px';
        menu.style.left = left + 'px';
        menu.style.maxHeight = maxHeight + 'px';

        /*
         * First calculate the menu height,
         * then position it above or below trigger.
         */

        const actualMenuHeight = Math.min(
            menu.scrollHeight,
            maxHeight
        );

        if (openAbove) {

            menu.style.top = Math.max(
                edge,
                rect.top - actualMenuHeight - gap
            ) + 'px';

        } else {

            const top = rect.bottom + gap;

            menu.style.top = Math.min(
                top,
                viewportHeight - actualMenuHeight - edge
            ) + 'px';

        }

    }

    /* =================================================
       BUILD DROPDOWN OPTIONS
    ================================================= */

    function buildDropdown() {

        menu.innerHTML = '';

        Array.from(filterSelect.options).forEach(function (option) {

            const button = document.createElement('button');

            button.type = 'button';
            button.className = 'room-select-option';

            button.setAttribute('role', 'option');

            button.setAttribute(
                'aria-selected',
                option.value === filterSelect.value ? 'true' : 'false'
            );

            if (option.value === filterSelect.value) {
                button.classList.add('is-selected');
            }

            const text = document.createElement('span');

            text.textContent = option.textContent.trim();

            button.appendChild(text);

            if (option.value === filterSelect.value) {

                const check = document.createElement('i');

                check.className = 'fa-solid fa-check';

                button.appendChild(check);

            }

            button.addEventListener('click', function () {

                filterSelect.value = option.value;

                label.textContent = option.textContent.trim();

                filterSelect.dispatchEvent(
                    new Event('change', { bubbles: true })
                );

                buildDropdown();

                closeDropdown();

                trigger.focus();

            });

            menu.appendChild(button);

        });

    }

    /* =================================================
       OPEN DROPDOWN
    ================================================= */

    function openDropdown() {

        if (isOpen) {
            return;
        }

        menu.style.display = 'block';
        menu.classList.add('is-open');

        trigger.setAttribute('aria-expanded', 'true');

        isOpen = true;

        positionMenu();

    }

    /* =================================================
       TRIGGER CLICK
    ================================================= */

    trigger.addEventListener('click', function (event) {

        event.preventDefault();

        if (isOpen) {
            closeDropdown();
        } else {
            openDropdown();
        }

    });

    /* =================================================
       INITIALIZE DROPDOWN
    ================================================= */

    label.textContent =
        filterSelect.options[filterSelect.selectedIndex].textContent.trim();

    buildDropdown();

    /* =================================================
       NATIVE SELECT CHANGE SUPPORT
    ================================================= */

    filterSelect.addEventListener('change', function () {

        const selectedOption =
            filterSelect.options[filterSelect.selectedIndex];

        if (selectedOption) {
            label.textContent = selectedOption.textContent.trim();
        }

        buildDropdown();

        filterRooms();

    });

    /* =================================================
       SEARCH
    ================================================= */

    searchInput.addEventListener('input', filterRooms);

    /* =================================================
       OUTSIDE CLICK
    ================================================= */

    document.addEventListener('pointerdown', function (event) {

        if (!isOpen) {
            return;
        }

        if (
            !dropdown.contains(event.target) &&
            !menu.contains(event.target)
        ) {
            closeDropdown();
        }

    });

    /* =================================================
       ESCAPE KEY
    ================================================= */

    document.addEventListener('keydown', function (event) {

        if (!isOpen) {
            return;
        }

        if (event.key === 'Escape') {

            event.preventDefault();

            closeDropdown(true);

            return;

        }

        /* Keyboard navigation */

        if (
            event.key === 'ArrowDown' ||
            event.key === 'ArrowUp'
        ) {

            event.preventDefault();

            const options = Array.from(
                menu.querySelectorAll('.room-select-option')
            );

            const currentIndex = options.indexOf(
                document.activeElement
            );

            let nextIndex;

            if (event.key === 'ArrowDown') {

                nextIndex = currentIndex < 0
                    ? 0
                    : Math.min(options.length - 1, currentIndex + 1);

            } else {

                nextIndex = currentIndex < 0
                    ? options.length - 1
                    : Math.max(0, currentIndex - 1);

            }

            if (options[nextIndex]) {
                options[nextIndex].focus();
            }

        }

    });

    /* =================================================
       REPOSITION ON RESIZE
    ================================================= */

    window.addEventListener('resize', function () {

        if (isOpen) {
            positionMenu();
        }

    });

    /* =================================================
       REPOSITION ON SCROLL
    ================================================= */

    window.addEventListener('scroll', function () {

        if (isOpen) {
            positionMenu();
        }

    }, true);

    /* =================================================
       INITIAL FILTER STATE
    ================================================= */

    filterRooms();

});

</script>

<?php include(__DIR__ . "/../../includes/footer.php"); ?>
