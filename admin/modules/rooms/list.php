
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
   DATE & TIME
===================================================== */

$today = date('Y-m-d');
$todayDisplay = date('d M Y');

/* =====================================================
   FETCH ROOM INVENTORY

   Current maintenance:
   - Scheduled start has passed.
   - Scheduled end has not passed, or is NULL.
   - Status is not completed or cancelled.

   Upcoming maintenance:
   - Scheduled start is in the future.
   - Status is not completed or cancelled.

   Room availability:
   - Active confirmed booking = Occupied.
   - Future confirmed booking = Reserved.
   - Current maintenance = Under Maintenance.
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
   HOTEL LUX - ROOM INVENTORY
   Premium Operations Interface
===================================================== */

.rooms-page {
    width: 100%;
    max-width: 1600px;
    margin: 0 auto;
    padding-bottom: 35px;
    color: #252a3a;
    font-family: inherit;
}

.rooms-page * {
    box-sizing: border-box;
}

/* PAGE HEADER */

.rooms-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 24px;
}

.rooms-heading h1 {
    margin: 0;
    color: #20243a;
    font-size: 25px;
    font-weight: 800;
    letter-spacing: -.8px;
}

.rooms-heading p {
    margin: 7px 0 0;
    color: #9299aa;
    font-size: 12px;
    line-height: 1.6;
}

.rooms-header-meta {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-top: 11px;
    color: #8c91a3;
    font-size: 10px;
}

.rooms-header-meta i {
    color: #7565c9;
}

/* BUTTONS */

.add-room-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    padding: 12px 18px;
    min-height: 42px;
    background: #6857c8;
    color: #fff;
    text-decoration: none;
    border: 1px solid #6857c8;
    border-radius: 9px;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
    transition: .2s ease;
    box-shadow: 0 5px 14px rgba(104,87,200,.15);
}

.add-room-btn:hover {
    background: #5544b4;
    border-color: #5544b4;
    color: #fff;
    transform: translateY(-2px);
    box-shadow: 0 7px 17px rgba(104,87,200,.2);
}

/* ALERTS */

.room-alert {
    display: flex;
    align-items: flex-start;
    gap: 11px;
    padding: 13px 16px;
    border-radius: 9px;
    margin-bottom: 20px;
    font-size: 11px;
    line-height: 1.6;
}

.room-alert i {
    font-size: 15px;
    margin-top: 1px;
}

.room-alert-success {
    color: #18794e;
    background: #eaf8f0;
    border: 1px solid #ccebd9;
}

.room-alert-error {
    color: #b42332;
    background: #fff0f0;
    border: 1px solid #f5d1d4;
}

/* SUMMARY STRIP */

.room-summary-strip {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    padding: 15px 19px;
    margin-bottom: 20px;
    background: linear-gradient(110deg, #30285c, #51448c);
    border-radius: 11px;
    color: #fff;
    box-shadow: 0 5px 18px rgba(48,40,92,.12);
}

.room-summary-left {
    display: flex;
    align-items: center;
    gap: 12px;
}

.room-summary-icon {
    width: 39px;
    height: 39px;
    border-radius: 10px;
    background: rgba(255,255,255,.13);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 15px;
}

.room-summary-title {
    font-size: 11px;
    font-weight: 700;
    color: #fff;
}

.room-summary-subtitle {
    font-size: 10px;
    color: rgba(255,255,255,.66);
    margin-top: 4px;
}

.room-summary-rate {
    text-align: right;
}

.room-summary-rate strong {
    display: block;
    font-size: 22px;
    font-weight: 800;
    letter-spacing: -.6px;
}

.room-summary-rate span {
    display: block;
    margin-top: 3px;
    font-size: 9px;
    color: rgba(255,255,255,.7);
}

/* STATISTICS */

.room-stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 24px;
}

.room-stat {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    min-width: 0;
    padding: 19px;
    background: #fff;
    border: 1px solid #eaebf1;
    border-radius: 11px;
    transition: .2s ease;
}

.room-stat:hover {
    border-color: #dcd8f5;
    box-shadow: 0 6px 20px rgba(30,35,70,.045);
    transform: translateY(-2px);
}

.room-stat-label {
    color: #9299aa;
    font-size: 10px;
    font-weight: 600;
    margin-bottom: 9px;
}

.room-stat-value {
    color: #252a3a;
    font-size: 25px;
    font-weight: 800;
    letter-spacing: -1px;
    line-height: 1;
}

.room-stat-note {
    color: #a1a5b3;
    font-size: 9px;
    line-height: 1.5;
    margin-top: 7px;
}

.room-stat-icon {
    width: 43px;
    height: 43px;
    min-width: 43px;
    border-radius: 11px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 16px;
}

.icon-total {
    background: #efedff;
    color: #6957c8;
}

.icon-available {
    background: #e7f8ef;
    color: #17965e;
}

.icon-booked {
    background: #fff1e7;
    color: #d97732;
}

.icon-reserved {
    background: #eaf2ff;
    color: #3974c6;
}

.icon-maintenance {
    background: #fff0df;
    color: #b96b1c;
}

.icon-scheduled {
    background: #f0edff;
    color: #6957c8;
}

/* INVENTORY CARD */

.rooms-card {
    background: #fff;
    border: 1px solid #e9eaf0;
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 3px 12px rgba(30,35,70,.025);
}

.rooms-card-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    padding: 20px 21px;
    border-bottom: 1px solid #eff0f4;
}

.rooms-card-title h2 {
    margin: 0;
    color: #292e42;
    font-size: 14px;
    font-weight: 800;
}

.rooms-card-title p {
    color: #9a9eae;
    font-size: 10px;
    line-height: 1.5;
    margin: 6px 0 0;
}

/* SEARCH & FILTER */

.rooms-controls {
    display: flex;
    align-items: center;
    gap: 9px;
}

.room-search {
    position: relative;
    width: 230px;
}

.room-search i {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: #a0a5b4;
    font-size: 11px;
    pointer-events: none;
}

.room-search input {
    width: 100%;
    height: 37px;
    padding: 9px 12px 9px 34px;
    border: 1px solid #e9eaf0;
    border-radius: 8px;
    outline: none;
    font-family: inherit;
    font-size: 10px;
    background: #fafbfc;
    color: #42485b;
    transition: .2s ease;
}

.room-search input:focus {
    border-color: #8b7ce0;
    background: #fff;
    box-shadow: 0 0 0 3px rgba(104,87,200,.07);
}

.room-filter {
    height: 37px;
    min-width: 145px;
    padding: 8px 11px;
    border: 1px solid #e9eaf0;
    border-radius: 8px;
    background: #fff;
    font-family: inherit;
    font-size: 10px;
    color: #555c70;
    outline: none;
    cursor: pointer;
}

.room-filter:focus {
    border-color: #8b7ce0;
}

/* TABLE */

.rooms-table-wrapper {
    width: 100%;
    overflow-x: auto;
}

.rooms-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 900px;
}

.rooms-table th {
    background: #fafbfc;
    color: #9299aa;
    font-size: 9px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .65px;
    text-align: left;
    padding: 14px 19px;
    white-space: nowrap;
}

.rooms-table td {
    padding: 15px 19px;
    border-top: 1px solid #f0f1f5;
    font-size: 10px;
    color: #555c70;
    vertical-align: middle;
}

.rooms-table tbody tr {
    transition: background .2s ease;
}

.rooms-table tbody tr:hover {
    background: #fafaff;
}

/* ROOM DETAILS */

.room-info {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 190px;
}

.room-image {
    width: 53px;
    height: 46px;
    min-width: 53px;
    border-radius: 8px;
    object-fit: cover;
    background: #f0f1f5;
    border: 1px solid #ececf1;
}

.room-placeholder {
    width: 53px;
    height: 46px;
    min-width: 53px;
    border-radius: 8px;
    background: #f0edfc;
    color: #7565c9;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 16px;
}

.room-name {
    font-weight: 700;
    font-size: 11px;
    color: #30364b;
    line-height: 1.5;
}

.room-id {
    font-size: 9px;
    color: #a0a5b4;
    margin-top: 4px;
}

.room-price {
    font-weight: 800;
    color: #30364b;
    white-space: nowrap;
    font-size: 11px;
}

/* STATUS BADGES */

.room-status {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 9px;
    font-weight: 700;
    white-space: nowrap;
}

.room-status::before {
    content: '';
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: currentColor;
}

.status-available {
    background: #e8f8ef;
    color: #168453;
}

.status-booked {
    background: #fff0e9;
    color: #c66a32;
}

.status-reserved {
    background: #eaf2ff;
    color: #3974c6;
}

.status-maintenance {
    background: #fff0df;
    color: #a65b16;
}

.status-scheduled {
    background: #f0edff;
    color: #6957c8;
}

.room-status-stack {
    display: flex;
    align-items: flex-start;
    flex-direction: column;
    gap: 7px;
}

.next-booking,
.maintenance-detail {
    display: block;
    margin-top: 7px;
    font-size: 9px;
    line-height: 1.6;
    white-space: normal;
    max-width: 240px;
}

.next-booking {
    color: #9299aa;
}

.next-booking i {
    margin-right: 3px;
}

.maintenance-detail {
    color: #9a641f;
}

.maintenance-detail a {
    display: inline-block;
    color: #6857c8;
    font-weight: 700;
    text-decoration: none;
    margin-top: 4px;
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
    min-height: 30px;
    padding: 7px 10px;
    border-radius: 7px;
    font-size: 9px;
    font-weight: 700;
    text-decoration: none;
    transition: .2s ease;
    white-space: nowrap;
}

.edit-btn {
    background: #efedff;
    color: #6654bd;
}

.edit-btn:hover {
    background: #e3dfff;
    color: #5544b4;
}

.delete-room-form {
    margin: 0;
    padding: 0;
    display: inline-flex;
}

.delete-btn {
    background: #fff0f0;
    color: #d34e58;
    border: none;
    font-family: inherit;
    cursor: pointer;
}

.delete-btn:hover {
    background: #ffe1e1;
}

/* EMPTY STATES */

.empty-state {
    padding: 55px 20px;
    text-align: center;
    color: #969daf;
}

.empty-state-icon {
    width: 58px;
    height: 58px;
    margin: 0 auto 15px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 15px;
    background: #f3f1ff;
    color: #8b7bd5;
    font-size: 22px;
}

.empty-state h3 {
    font-size: 14px;
    color: #43495e;
    margin: 0 0 6px;
}

.empty-state p {
    font-size: 10px;
    margin: 0;
    color: #969daf;
}

.no-results {
    display: none;
    padding: 35px;
    text-align: center;
    color: #9299aa;
    font-size: 11px;
}

.no-results i {
    margin-right: 5px;
}

/* TABLE FOOTER */

.rooms-table-footer {
    padding: 14px 20px;
    border-top: 1px solid #eff0f4;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    color: #9299aa;
    font-size: 9px;
}

.rooms-table-footer strong {
    color: #42485b;
}

/* RESPONSIVE */

@media (max-width: 1100px) {
    .room-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 900px) {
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
}

@media (max-width: 600px) {
    .rooms-header {
        align-items: flex-start;
        flex-direction: column;
        gap: 15px;
    }

    .rooms-heading h1 {
        font-size: 21px;
    }

    .add-room-btn {
        width: 100%;
    }

    .room-summary-strip {
        align-items: flex-start;
    }

    .room-summary-rate strong {
        font-size: 19px;
    }

    .room-stats {
        grid-template-columns: 1fr;
        gap: 10px;
    }

    .room-stat {
        padding: 15px 17px;
    }

    .room-stat-value {
        font-size: 23px;
    }

    .rooms-controls {
        flex-direction: column;
        align-items: stretch;
    }

    .room-search,
    .room-filter {
        width: 100%;
    }

    .rooms-table-footer {
        align-items: flex-start;
        flex-direction: column;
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
                <span>•</span>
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

    <!-- OCCUPANCY SUMMARY -->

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

            <div>
                <div class="room-stat-label">Total Rooms</div>
                <div class="room-stat-value"><?= $totalRooms ?></div>
                <div class="room-stat-note">Registered room inventory</div>
            </div>

            <div class="room-stat-icon icon-total">
                <i class="fa-solid fa-bed"></i>
            </div>

        </div>

        <div class="room-stat">

            <div>
                <div class="room-stat-label">Available Today</div>
                <div class="room-stat-value"><?= $availableRooms ?></div>
                <div class="room-stat-note">Not occupied or under maintenance</div>
            </div>

            <div class="room-stat-icon icon-available">
                <i class="fa-solid fa-circle-check"></i>
            </div>

        </div>

        <div class="room-stat">

            <div>
                <div class="room-stat-label">Currently Occupied</div>
                <div class="room-stat-value"><?= $bookedRooms ?></div>
                <div class="room-stat-note">Active confirmed stays</div>
            </div>

            <div class="room-stat-icon icon-booked">
                <i class="fa-solid fa-calendar-check"></i>
            </div>

        </div>

        <div class="room-stat">

            <div>
                <div class="room-stat-label">Reserved Rooms</div>
                <div class="room-stat-value"><?= $reservedRooms ?></div>
                <div class="room-stat-note">Future confirmed reservations</div>
            </div>

            <div class="room-stat-icon icon-reserved">
                <i class="fa-solid fa-calendar-days"></i>
            </div>

        </div>

        <div class="room-stat">

            <div>
                <div class="room-stat-label">Under Maintenance</div>
                <div class="room-stat-value"><?= $maintenanceRooms ?></div>
                <div class="room-stat-note">Currently within maintenance schedule</div>
            </div>

            <div class="room-stat-icon icon-maintenance">
                <i class="fa-solid fa-screwdriver-wrench"></i>
            </div>

        </div>

        <div class="room-stat">

            <div>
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

                <select
                    class="room-filter"
                    id="roomFilter"
                    aria-label="Filter rooms by status"
                >
                    <option value="all">All Status</option>
                    <option value="available">Available</option>
                    <option value="booked">Occupied</option>
                    <option value="reserved">Reserved</option>
                    <option value="maintenance">Under Maintenance</option>
                    <option value="scheduled">Scheduled Maintenance</option>
                </select>

            </div>

        </div>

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

                        $hasCurrentMaintenance = !empty($row['current_maintenance_id']);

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

                        $statusLabel = 'Available';

                        if ($status === 'booked') {
                            $statusLabel = 'Occupied';
                        } elseif ($status === 'reserved') {
                            $statusLabel = 'Reserved';
                        } elseif ($status === 'maintenance') {
                            $statusLabel = 'Under Maintenance';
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

                                        <div
                                            class="room-placeholder"
                                            style="display:none;"
                                        >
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
                                <span>#<?= $roomId ?></span>
                            </td>

                            <!-- PRICE -->

                            <td>
                                <span class="room-price">
                                    <?= roomMoney($roomPrice) ?>
                                </span>
                            </td>

                            <!-- STATUS & MAINTENANCE -->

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

            <div class="no-results" id="noResults">

                <i class="fa-solid fa-magnifying-glass"></i>

                No matching rooms found. Try changing your search or filter.

            </div>

        </div>

        <!-- TABLE FOOTER -->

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
   ROOM SEARCH & FILTER
===================================================== */

document.addEventListener('DOMContentLoaded', function () {

    const searchInput = document.getElementById('roomSearch');

    const filterSelect = document.getElementById('roomFilter');

    const rows = document.querySelectorAll('.room-row');

    const noResults = document.getElementById('noResults');

    const visibleCount = document.getElementById('visibleRoomCount');

    function filterRooms() {

        const searchValue = searchInput.value.toLowerCase().trim();

        const filterValue = filterSelect.value;

        let visible = 0;

        rows.forEach(function (row) {

            const name = row.dataset.name || '';

            const id = row.dataset.id || '';

            const status = row.dataset.status || '';

            const hasScheduled = row.dataset.hasScheduled === 'yes';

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

    searchInput.addEventListener('input', filterRooms);

    filterSelect.addEventListener('change', filterRooms);

});

</script>

<?php include(__DIR__ . "/../../includes/footer.php"); ?>
