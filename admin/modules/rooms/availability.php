<?php

date_default_timezone_set('Asia/Kolkata');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/db.php';

/* =========================================
   HELPERS
========================================= */

function hotelLuxAvailabilityEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function hotelLuxAvailabilityImage($image): string
{
    $image = trim((string)$image);

    if ($image === '') {
        return '';
    }

    if (preg_match('~^https?://~i', $image)) {
        return $image;
    }

    if (strpos($image, '/hotel-booking/') === 0) {
        return $image;
    }

    if (strpos($image, 'uploads/') === 0) {
        return '/hotel-booking/' . $image;
    }

    return '/' . ltrim($image, '/');
}

/* =========================================
   SELECTED DATE VALIDATION
========================================= */

$today = date('Y-m-d');
$selectedDate = $_GET['date'] ?? $today;

$dateObject = DateTime::createFromFormat('!Y-m-d', $selectedDate);
$dateErrors = DateTime::getLastErrors();

if (
    !$dateObject ||
    $dateObject->format('Y-m-d') !== $selectedDate ||
    (
        $dateErrors !== false &&
        (
            $dateErrors['warning_count'] > 0 ||
            $dateErrors['error_count'] > 0
        )
    )
) {
    $selectedDate = $today;
}

$displayDate = date('d M Y', strtotime($selectedDate));
$isFutureDate = $selectedDate > $today;
$isPastDate = $selectedDate < $today;

$previousDate = date('Y-m-d', strtotime($selectedDate . ' -1 day'));
$nextDate = date('Y-m-d', strtotime($selectedDate . ' +1 day'));

/* =========================================
   FETCH ROOMS, BOOKINGS AND MAINTENANCE
========================================= */

$sql = "
    SELECT
        r.id,
        r.name,
        r.price,
        r.image,
        r.status AS room_status,

        EXISTS (
            SELECT 1
            FROM maintenance_requests mr
            WHERE
                (mr.room_id = r.id OR mr.room_id IS NULL)
                AND mr.status NOT IN ('completed', 'cancelled')
                AND mr.scheduled_start IS NOT NULL
                AND mr.scheduled_start < DATE_ADD(?, INTERVAL 1 DAY)
                AND (
                    mr.scheduled_end IS NULL
                    OR mr.scheduled_end >= ?
                )
        ) AS maintenance_blocked,

        o.id AS booking_id,
        o.user_name,
        o.email,
        o.booking_date,
        o.check_out,
        o.booking_status

    FROM rooms r

    LEFT JOIN orders o
        ON o.id = (
            SELECT o2.id
            FROM orders o2
            WHERE o2.room_id = r.id
              AND o2.booking_date <= ?
              AND o2.check_out > ?
              AND (
                  LOWER(TRIM(o2.booking_status)) = 'confirmed'
                  OR (
                      LOWER(TRIM(o2.booking_status)) = 'pending'
                      AND o2.created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
                  )
              )
            ORDER BY
                CASE
                    WHEN LOWER(TRIM(o2.booking_status)) = 'confirmed'
                    THEN 0
                    ELSE 1
                END,
                o2.created_at DESC,
                o2.id DESC
            LIMIT 1
        )

    ORDER BY r.id DESC
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    http_response_code(500);
    exit('Unable to prepare room availability query.');
}

$stmt->bind_param(
    'ssss',
    $selectedDate,
    $selectedDate,
    $selectedDate,
    $selectedDate
);

$stmt->execute();
$result = $stmt->get_result();

/* =========================================
   PROCESS AVAILABILITY
========================================= */

$rooms = [];

$totalRooms = 0;
$availableRooms = 0;
$occupiedRooms = 0;
$reservedRooms = 0;
$pendingRooms = 0;
$unavailableRooms = 0;
$maintenanceRooms = 0;
$restrictedRooms = 0;

while ($room = $result->fetch_assoc()) {

    $totalRooms++;

    $bookingStatus = strtolower(trim($room['booking_status'] ?? ''));
    $roomStatus = strtolower(trim($room['room_status'] ?? ''));
    $maintenanceBlocked = (int)($room['maintenance_blocked'] ?? 0) === 1;

    if (!in_array($roomStatus, ['available', 'booked'], true)) {

        $room['availability'] = 'unavailable';
        $unavailableRooms++;
        $restrictedRooms++;

    } elseif ($maintenanceBlocked) {

        $room['availability'] = 'maintenance';
        $unavailableRooms++;
        $maintenanceRooms++;

    } elseif (!empty($room['booking_id']) && $bookingStatus === 'confirmed') {

        if ($isFutureDate) {
            $room['availability'] = 'reserved';
            $reservedRooms++;
        } else {
            $room['availability'] = 'occupied';
            $occupiedRooms++;
        }

    } elseif (!empty($room['booking_id']) && $bookingStatus === 'pending') {

        $room['availability'] = 'pending';
        $pendingRooms++;

    } else {

        $room['availability'] = 'available';
        $availableRooms++;
    }

    $room['room_status'] = $room['room_status'] ?? '';

    $rooms[] = $room;
}

$stmt->close();

/* =========================================
   SUMMARY CALCULATIONS
========================================= */

$unavailablePercentage = $totalRooms > 0
    ? round(($unavailableRooms / $totalRooms) * 100)
    : 0;

$availabilityPercentage = $totalRooms > 0
    ? round(($availableRooms / $totalRooms) * 100)
    : 0;

?>

<?php include __DIR__ . '/../../includes/header.php'; ?>

<!-- FLATPICKR CALENDAR -->

<link
    rel="stylesheet"
    href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css"
>

<style>

/* =========================================
   HOTEL LUX - ROOM AVAILABILITY
========================================= */

.availability-page {
    max-width: 1600px;
    margin: 0 auto;
    padding: 28px;
    color: #25263a;
    font-family: inherit;
}

.availability-page * {
    box-sizing: border-box;
}

.availability-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 22px;
    flex-wrap: wrap;
    margin-bottom: 25px;
}

.availability-heading {
    min-width: 250px;
}

.availability-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    color: #7164aa;
    font-size: 10px;
    font-weight: 750;
    text-transform: uppercase;
    letter-spacing: 1.2px;
    margin-bottom: 9px;
}

.availability-heading h1 {
    margin: 0;
    color: #25263a;
    font-size: 27px;
    line-height: 1.25;
    font-weight: 750;
    letter-spacing: -0.7px;
}

.availability-heading p {
    margin: 8px 0 0;
    color: #85869a;
    font-size: 13px;
    line-height: 1.6;
}

/* DATE FILTER */

.date-filter {
    display: flex;
    align-items: center;
    gap: 9px;
    flex-wrap: wrap;
    padding: 11px;
    background: #fff;
    border: 1px solid #e9e8f0;
    border-radius: 11px;
    box-shadow: 0 3px 12px rgba(35, 30, 70, 0.035);
}

.date-filter label {
    padding-left: 5px;
    color: #626277;
    font-size: 12px;
    font-weight: 650;
}

.date-picker-wrapper {
    position: relative;
    width: 155px;
    min-width: 0;
}

.date-picker-wrapper > i {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    z-index: 2;
    color: #8b85a7;
    font-size: 12px;
    pointer-events: none;
}

.date-filter input {
    width: 100%;
    min-width: 0;
    min-height: 39px;
    padding: 8px 10px 8px 34px;
    border: 1px solid #e4e2ec;
    border-radius: 7px;
    background: #fff;
    color: #35354a;
    font-size: 12px;
    outline: none;
    cursor: pointer;
}

.date-filter input:focus {
    border-color: #7769b5;
    box-shadow: 0 0 0 3px rgba(119, 105, 181, .10);
}

.availability-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-height: 39px;
    padding: 9px 15px;
    border: 1px solid #6254a5;
    border-radius: 7px;
    background: #6254a5;
    color: #fff;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    transition: .2s ease;
}

.availability-btn:hover {
    background: #51448f;
    border-color: #51448f;
}

/* =========================================
   FLATPICKR CALENDAR
========================================= */

.flatpickr-calendar {
    z-index: 999999 !important;
    font-family: inherit !important;
    border: 1px solid #e6e4ef !important;
    border-radius: 12px !important;
    box-shadow: 0 14px 38px rgba(35, 30, 70, .17) !important;
    overflow: hidden;
}

.flatpickr-calendar.open {
    z-index: 999999 !important;
}

.flatpickr-calendar.arrowTop::before,
.flatpickr-calendar.arrowTop::after,
.flatpickr-calendar.arrowBottom::before,
.flatpickr-calendar.arrowBottom::after {
    display: none !important;
}

.flatpickr-months {
    padding: 7px 5px 3px;
}

.flatpickr-current-month {
    font-size: 14px !important;
    font-weight: 750 !important;
}

.flatpickr-weekdays {
    height: 34px !important;
}

.flatpickr-weekday {
    font-size: 11px !important;
    font-weight: 700 !important;
}

.flatpickr-day {
    max-width: 38px !important;
    height: 38px !important;
    line-height: 38px !important;
    border-radius: 8px !important;
    font-size: 12px !important;
}

.flatpickr-day.selected,
.flatpickr-day.startRange,
.flatpickr-day.endRange {
    background: #6254a5 !important;
    border-color: #6254a5 !important;
    color: #fff !important;
}

.flatpickr-day.today {
    border-color: #6254a5 !important;
}

.flatpickr-day:hover {
    background: #f0edfa !important;
    border-color: #f0edfa !important;
}

/* =========================================
   DATE SHORTCUTS
========================================= */

.date-shortcuts {
    display: flex;
    gap: 7px;
    margin-bottom: 20px;
}

.date-shortcut {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-height: 34px;
    padding: 7px 11px;
    border: 1px solid #e8e6ef;
    border-radius: 7px;
    background: #fff;
    color: #626277;
    font-size: 11px;
    font-weight: 650;
    text-decoration: none;
    transition: .2s ease;
}

.date-shortcut:hover {
    color: #6254a5;
    border-color: #c9c2e2;
    background: #f8f6fc;
}

.date-shortcut.active {
    color: #6254a5;
    background: #f1eef9;
    border-color: #e3def2;
}

/* STATS */

.availability-stats {
    display: grid;
    grid-template-columns: repeat(6, minmax(0, 1fr));
    gap: 13px;
    margin-bottom: 23px;
}

.availability-stat {
    position: relative;
    min-width: 0;
    padding: 17px;
    overflow: hidden;
    background: #fff;
    border: 1px solid #eae9f0;
    border-radius: 11px;
    box-shadow: 0 3px 12px rgba(35, 30, 70, .025);
    transition: .2s ease;
}

.availability-stat:hover {
    transform: translateY(-2px);
    box-shadow: 0 7px 18px rgba(35, 30, 70, .06);
}

.stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
    margin-bottom: 14px;
}

.stat-label {
    color: #77788d;
    font-size: 10px;
    font-weight: 750;
    text-transform: uppercase;
    letter-spacing: .45px;
}

.stat-icon {
    width: 32px;
    height: 32px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    border-radius: 8px;
    font-size: 15px;
}

.stat-value {
    color: #292a40;
    font-size: 28px;
    line-height: 1;
    font-weight: 750;
    letter-spacing: -1px;
}

.stat-description {
    margin-top: 9px;
    color: #9696a7;
    font-size: 10px;
    line-height: 1.5;
}

.stat-total .stat-icon {
    color: #6254a5;
    background: #f0edfa;
}

.stat-available .stat-icon {
    color: #16865b;
    background: #e6f5ed;
}

.stat-occupied .stat-icon {
    color: #bd7416;
    background: #fff3df;
}

.stat-reserved .stat-icon {
    color: #315caa;
    background: #eaf1ff;
}

.stat-pending .stat-icon {
    color: #6254a5;
    background: #eeeafb;
}

.stat-unavailable .stat-icon {
    color: #b54747;
    background: #fdeaea;
}

.stat-available .stat-value { color: #16865b; }
.stat-occupied .stat-value { color: #bd7416; }
.stat-reserved .stat-value { color: #315caa; }
.stat-pending .stat-value { color: #6254a5; }
.stat-unavailable .stat-value { color: #b54747; }

/* AVAILABILITY SUMMARY */

.availability-summary {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    flex-wrap: wrap;
    padding: 17px 20px;
    margin-bottom: 23px;
    background: #fff;
    border: 1px solid #eae9f0;
    border-radius: 11px;
}

.summary-information {
    min-width: 200px;
}

.summary-information strong {
    display: block;
    color: #303047;
    font-size: 13px;
    font-weight: 750;
}

.summary-information span {
    display: block;
    margin-top: 5px;
    color: #9292a3;
    font-size: 11px;
}

.summary-progress {
    flex: 1;
    min-width: 180px;
    max-width: 450px;
}

.summary-progress-top {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 8px;
    color: #77788d;
    font-size: 10px;
    font-weight: 650;
}

.summary-progress-top strong {
    color: #16865b;
}

.progress-track {
    width: 100%;
    height: 7px;
    overflow: hidden;
    border-radius: 20px;
    background: #eeedf3;
}

.progress-fill {
    height: 100%;
    border-radius: 20px;
    background: linear-gradient(90deg, #16865b, #49a87e);
    transition: width .3s ease;
}

.summary-date {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 9px 12px;
    color: #6254a5;
    background: #f3f0fa;
    border: 1px solid #e9e4f4;
    border-radius: 7px;
    font-size: 11px;
    font-weight: 700;
}

/* ROOM SECTION */

.rooms-section {
    overflow: hidden;
    background: #fff;
    border: 1px solid #e9e8f0;
    border-radius: 12px;
    box-shadow: 0 3px 14px rgba(35, 30, 70, .035);
}

.rooms-section-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
    padding: 20px 22px;
    border-bottom: 1px solid #eeedf3;
}

.rooms-section-title h2 {
    margin: 0;
    color: #2b2b42;
    font-size: 16px;
    font-weight: 750;
}

.rooms-section-title p {
    margin: 5px 0 0;
    color: #9292a3;
    font-size: 11px;
}

.rooms-section-tools {
    display: flex;
    align-items: center;
    gap: 9px;
    flex-wrap: wrap;
}

.room-search {
    position: relative;
    width: 210px;
}

.room-search input {
    width: 100%;
    min-height: 37px;
    padding: 8px 12px 8px 34px;
    border: 1px solid #e6e5ed;
    border-radius: 7px;
    background: #fff;
    color: #37374c;
    font-size: 11px;
    outline: none;
}

.room-search input:focus {
    border-color: #8b80bd;
    box-shadow: 0 0 0 3px rgba(119, 105, 181, .08);
}

.room-search-icon {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: #9292a3;
    font-size: 12px;
    pointer-events: none;
}

/* =========================================
   CUSTOM RESPONSIVE STATUS DROPDOWN
========================================= */

.room-filter-native {
    position: absolute !important;
    width: 1px !important;
    height: 1px !important;
    padding: 0 !important;
    margin: -1px !important;
    overflow: hidden !important;
    clip: rect(0, 0, 0, 0) !important;
    clip-path: inset(50%) !important;
    white-space: nowrap !important;
    border: 0 !important;
    opacity: 0 !important;
    pointer-events: none !important;
}

.room-filter-custom {
    position: relative;
    flex: 0 0 190px;
    width: 190px;
    min-width: 0;
}

.room-filter-trigger {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    width: 100%;
    min-height: 37px;
    padding: 8px 12px;
    border: 1px solid #e6e5ed;
    border-radius: 7px;
    background: #fff;
    color: #55556b;
    font-family: inherit;
    font-size: 11px;
    font-weight: 600;
    text-align: left;
    cursor: pointer;
    outline: none;
    transition: border-color .2s ease, box-shadow .2s ease;
}

.room-filter-trigger:hover,
.room-filter-trigger:focus,
.room-filter-custom.is-open .room-filter-trigger {
    border-color: #8b80bd;
    box-shadow: 0 0 0 3px rgba(119, 105, 181, .08);
}

.room-filter-trigger-label {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.room-filter-trigger-icon {
    flex-shrink: 0;
    color: #77758e;
    font-size: 11px;
    transition: transform .2s ease;
}

.room-filter-custom.is-open .room-filter-trigger-icon {
    transform: rotate(180deg);
}

.room-filter-menu {
    display: none;
    position: fixed;
    z-index: 999999;
    min-width: 150px;
    max-height: min(280px, 45vh);
    overflow-x: hidden;
    overflow-y: auto;
    padding: 6px;
    border: 1px solid #e8e5f0;
    border-radius: 9px;
    background: #fff;
    box-shadow: 0 12px 32px rgba(35, 30, 70, .16);
    overscroll-behavior: contain;
    scrollbar-width: thin;
    scrollbar-color: #c9c3dc #f7f6fa;
}

.room-filter-menu.is-visible {
    display: block;
}

.room-filter-option {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    width: 100%;
    min-height: 37px;
    padding: 9px 11px;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: #55556b;
    font-family: inherit;
    font-size: 11px;
    font-weight: 550;
    text-align: left;
    cursor: pointer;
    transition: background .15s ease, color .15s ease;
}

.room-filter-option:hover,
.room-filter-option:focus-visible {
    background: #f5f3fa;
    color: #6254a5;
    outline: none;
}

.room-filter-option.is-selected {
    background: #f0edfa;
    color: #6254a5;
    font-weight: 750;
}

.room-filter-option-check {
    flex-shrink: 0;
    color: #6254a5;
    font-size: 11px;
}

.room-filter-option:not(.is-selected) .room-filter-option-check {
    visibility: hidden;
}

.rooms-count {
    padding: 8px 10px;
    color: #6254a5;
    background: #f3f0fa;
    border: 1px solid #e9e4f4;
    border-radius: 7px;
    font-size: 10px;
    font-weight: 750;
    white-space: nowrap;
}

/* ROOM GRID */

.rooms-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 17px;
    padding: 21px;
}

.room-card {
    min-width: 0;
    overflow: hidden;
    background: #fff;
    border: 1px solid #e9e8f0;
    border-radius: 10px;
    transition: transform .2s ease, box-shadow .2s ease, border-color .2s ease;
}

.room-card:hover {
    transform: translateY(-3px);
    border-color: #dcd7ed;
    box-shadow: 0 9px 23px rgba(35, 30, 70, .075);
}

.room-card[hidden] {
    display: none !important;
}

.room-card-image {
    position: relative;
    height: 175px;
    overflow: hidden;
    background: #f1f0f6;
}

.room-card-image img {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform .4s ease;
}

.room-card:hover .room-card-image img {
    transform: scale(1.045);
}

.room-image-placeholder {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 100%;
    height: 100%;
    background: linear-gradient(135deg, #f5f3fa, #eae7f2);
    color: #9995ae;
    font-size: 12px;
}

.room-image-placeholder i {
    margin-right: 7px;
    font-size: 16px;
}

.room-image-label {
    position: absolute;
    top: 12px;
    left: 12px;
    padding: 6px 9px;
    border: 1px solid rgba(255,255,255,.35);
    border-radius: 5px;
    background: rgba(30, 29, 47, .68);
    color: #fff;
    font-size: 9px;
    font-weight: 700;
    letter-spacing: .4px;
    backdrop-filter: blur(6px);
}

.room-card-content {
    padding: 16px;
}

.room-card-top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 9px;
    margin-bottom: 14px;
}

.room-card h3 {
    margin: 0;
    color: #303047;
    font-size: 14px;
    font-weight: 750;
    line-height: 1.4;
    overflow-wrap: anywhere;
}

.room-id {
    margin-top: 5px;
    color: #9999a9;
    font-size: 10px;
}

.status-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    flex-shrink: 0;
    padding: 6px 8px;
    border-radius: 5px;
    font-size: 9px;
    font-weight: 750;
    white-space: nowrap;
}

.status-badge::before {
    content: "";
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: currentColor;
}

.status-available {
    color: #13764e;
    background: #e6f5ed;
}

.status-occupied {
    color: #a65c08;
    background: #fff1dc;
}

.status-reserved {
    color: #315caa;
    background: #eaf1ff;
}

.status-pending {
    color: #51448f;
    background: #eeeafb;
}

.status-unavailable {
    color: #a33d3d;
    background: #fdeaea;
}

.status-maintenance {
    color: #9a4d13;
    background: #fff0df;
}

.room-price {
    display: flex;
    align-items: baseline;
    gap: 5px;
    color: #6254a5;
    font-size: 18px;
    font-weight: 750;
    letter-spacing: -.4px;
}

.room-price small {
    color: #9292a3;
    font-size: 10px;
    font-weight: 500;
    letter-spacing: 0;
}

.booking-info {
    padding-top: 13px;
    margin-top: 13px;
    border-top: 1px solid #eeedf3;
    color: #77788d;
    font-size: 11px;
    line-height: 1.8;
    overflow-wrap: anywhere;
}

.booking-info strong {
    color: #44445a;
    font-weight: 650;
}

.booking-info-heading {
    display: block;
    margin-bottom: 7px;
    color: #6254a5;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: .8px;
    text-transform: uppercase;
}

.booking-info-row {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    padding: 4px 0;
    border-bottom: 1px dashed #eeedf3;
}

.booking-info-row:last-child {
    border-bottom: none;
}

.booking-info-row span:last-child {
    max-width: 65%;
    color: #44445a;
    font-weight: 550;
    text-align: right;
    overflow-wrap: anywhere;
}

.booking-info-note,
.booking-info-warning,
.booking-info-maintenance {
    padding: 11px;
    margin-top: 13px;
    border-radius: 7px;
    font-size: 11px;
    line-height: 1.65;
}

.booking-info-note {
    color: #16865b;
    background: #eff8f3;
    border: 1px solid #e1f1e7;
}

.booking-info-warning {
    color: #a33d3d;
    background: #fff3f3;
    border: 1px solid #f6e0e0;
}

.booking-info-maintenance {
    color: #9a4d13;
    background: #fff6eb;
    border: 1px solid #f6dfc3;
}

/* EMPTY STATES */

.empty-rooms {
    padding: 65px 20px;
    text-align: center;
}

.empty-rooms-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 52px;
    height: 52px;
    margin: 0 auto 15px;
    border-radius: 14px;
    background: #f2eff9;
    color: #7164aa;
    font-size: 21px;
}

.empty-rooms h3 {
    margin: 0 0 7px;
    color: #34344b;
    font-size: 16px;
    font-weight: 750;
}

.empty-rooms p {
    margin: 0;
    color: #9292a3;
    font-size: 12px;
}

.availability-no-results {
    display: none;
    padding: 45px 20px;
    text-align: center;
    color: #85869a;
    font-size: 12px;
}

.availability-no-results.show {
    display: block;
}

/* LEGEND AND FOOTER */

.availability-legend {
    display: flex;
    flex-wrap: wrap;
    gap: 17px;
    padding: 0 22px 20px;
    color: #77788d;
    font-size: 10px;
}

.legend-item {
    display: flex;
    align-items: center;
    gap: 7px;
}

.legend-dot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
}

.rooms-section-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    padding: 13px 22px;
    border-top: 1px solid #eeedf3;
    background: #fcfcfe;
    color: #9999a9;
    font-size: 10px;
}

.rooms-section-footer strong {
    color: #55556b;
}

/* =========================================
   TABLET
========================================= */

@media (max-width: 1400px) {

    .availability-stats {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .rooms-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

}

@media (max-width: 850px) {

    .availability-page {
        padding: 20px;
    }

    .availability-header {
        align-items: stretch;
    }

    .date-filter {
        width: 100%;
    }

    .availability-summary {
        align-items: stretch;
    }

    .summary-progress {
        max-width: none;
    }

    .rooms-section-tools {
        width: 100%;
    }

    .room-search {
        flex: 1;
        min-width: 150px;
    }

}

/* =========================================
   MOBILE
========================================= */

@media (max-width: 600px) {

    .availability-page {
        padding: 14px;
    }

    .availability-heading {
        min-width: 0;
        width: 100%;
    }

    .availability-heading h1 {
        font-size: 23px;
    }

    .date-filter {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 10px;
    }

    .date-filter label {
        padding: 0 0 2px;
    }

    .date-picker-wrapper {
        width: 100%;
    }

    .date-filter input {
        min-height: 44px;
        font-size: 16px;
    }

    .date-filter button {
        width: 100%;
        min-height: 44px;
    }

    .date-shortcuts {
        overflow-x: auto;
        padding-bottom: 3px;
    }

    .date-shortcut {
        flex-shrink: 0;
    }

    .availability-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }

    .availability-stat {
        padding: 14px;
    }

    .stat-value {
        font-size: 25px;
    }

    .stat-label {
        font-size: 9px;
    }

    .rooms-grid {
        grid-template-columns: 1fr;
        padding: 13px;
        gap: 13px;
    }

    .rooms-section-header {
        padding: 16px;
    }

    .rooms-section-tools {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        width: 100%;
        gap: 10px;
    }

    .room-search,
    .room-filter-custom {
        width: 100%;
        min-width: 0;
    }

    .room-filter-custom {
        flex: 1 1 auto;
    }

    .room-filter-trigger {
        min-height: 42px;
        padding: 10px 12px;
        font-size: 12px;
    }

    .room-filter-option {
        min-height: 42px;
        font-size: 12px;
    }

    .rooms-count {
        text-align: center;
    }

    .availability-legend {
        padding: 0 15px 17px;
        gap: 12px;
    }

    .rooms-section-footer {
        padding: 12px 15px;
    }

    .summary-date {
        width: 100%;
        justify-content: center;
    }

    /* Mobile calendar: centered in viewport */

    .flatpickr-calendar,
    .flatpickr-calendar.open {
        position: fixed !important;
        top: 50% !important;
        left: 50% !important;
        right: auto !important;
        bottom: auto !important;
        transform: translate(-50%, -50%) !important;
        width: min(320px, calc(100vw - 20px)) !important;
        max-width: calc(100vw - 20px) !important;
        margin: 0 !important;
        z-index: 999999 !important;
    }

    .flatpickr-calendar .flatpickr-innerContainer,
    .flatpickr-calendar .flatpickr-rContainer,
    .flatpickr-calendar .flatpickr-days {
        width: 100% !important;
        min-width: 0 !important;
        max-width: 100% !important;
    }

    .flatpickr-calendar .dayContainer {
        width: 100% !important;
        min-width: 0 !important;
        max-width: 100% !important;
        justify-content: space-around;
    }

    .flatpickr-calendar .flatpickr-day {
        flex-basis: calc(100% / 7) !important;
        max-width: calc(100% / 7) !important;
        height: 38px !important;
        line-height: 38px !important;
    }

}

@media (max-width: 380px) {

    .availability-page {
        padding: 10px;
    }

    .availability-stat {
        padding: 11px;
    }

    .stat-value {
        font-size: 22px;
    }

    .rooms-section-header {
        padding: 13px;
    }

    .rooms-grid {
        padding: 10px;
    }

    .room-card-content {
        padding: 13px;
    }

}

/* REDUCED MOTION */

@media (prefers-reduced-motion: reduce) {

    .availability-page *,
    .availability-page *::before,
    .availability-page *::after {
        scroll-behavior: auto !important;
        transition: none !important;
        animation: none !important;
    }

}

</style>

<div class="availability-page">

    <!-- PAGE HEADER -->

    <div class="availability-header">

        <div class="availability-heading">

            <div class="availability-eyebrow">
                <i class="fa-solid fa-building"></i>
                Hotel Operations
            </div>

            <h1>Room Availability</h1>

            <p>
                Monitor room inventory, guest reservations, temporary holds and maintenance restrictions.
            </p>

        </div>

        <form method="GET" class="date-filter" id="availabilityDateForm">

            <label for="date">
                <i class="fa-regular fa-calendar"></i>
                Check availability
            </label>

            <div class="date-picker-wrapper">

                <i class="fa-regular fa-calendar-days"></i>

                <input
                    type="text"
                    id="date"
                    name="date"
                    value="<?= hotelLuxAvailabilityEscape($selectedDate) ?>"
                    placeholder="Select date"
                    autocomplete="off"
                    inputmode="none"
                    required
                >

            </div>

            <button type="submit" class="availability-btn">
                <i class="fa-solid fa-magnifying-glass"></i>
                Check Date
            </button>

        </form>

    </div>

    <!-- DATE SHORTCUTS -->

    <div class="date-shortcuts">

        <a
            href="?date=<?= hotelLuxAvailabilityEscape($previousDate) ?>"
            class="date-shortcut"
        >
            <i class="fa-solid fa-chevron-left"></i>
            Previous Day
        </a>

        <a
            href="?date=<?= hotelLuxAvailabilityEscape($today) ?>"
            class="date-shortcut <?= $selectedDate === $today ? 'active' : '' ?>"
        >
            <i class="fa-solid fa-calendar-day"></i>
            Today
        </a>

        <a
            href="?date=<?= hotelLuxAvailabilityEscape($nextDate) ?>"
            class="date-shortcut"
        >
            Next Day
            <i class="fa-solid fa-chevron-right"></i>
        </a>

    </div>

    <!-- AVAILABILITY STATISTICS -->

    <div class="availability-stats">

        <div class="availability-stat stat-total">
            <div class="stat-top">
                <div class="stat-label">Total Rooms</div>
                <div class="stat-icon">
                    <i class="fa-solid fa-bed"></i>
                </div>
            </div>

            <div class="stat-value"><?= (int)$totalRooms ?></div>

            <div class="stat-description">
                Registered room inventory
            </div>
        </div>

        <div class="availability-stat stat-available">
            <div class="stat-top">
                <div class="stat-label">Available</div>
                <div class="stat-icon">
                    <i class="fa-solid fa-check"></i>
                </div>
            </div>

            <div class="stat-value"><?= (int)$availableRooms ?></div>

            <div class="stat-description">
                Free on the selected date
            </div>
        </div>

        <div class="availability-stat stat-occupied">
            <div class="stat-top">
                <div class="stat-label">
                    <?= $isFutureDate ? 'Booked / Reserved' : 'Occupied' ?>
                </div>
                <div class="stat-icon">
                    <i class="fa-solid fa-user-check"></i>
                </div>
            </div>

            <div class="stat-value">
                <?= (int)($occupiedRooms + $reservedRooms) ?>
            </div>

            <div class="stat-description">
                Confirmed guest reservations
            </div>
        </div>

        <div class="availability-stat stat-reserved">
            <div class="stat-top">
                <div class="stat-label">Future Reservations</div>
                <div class="stat-icon">
                    <i class="fa-regular fa-calendar-check"></i>
                </div>
            </div>

            <div class="stat-value"><?= (int)$reservedRooms ?></div>

            <div class="stat-description">
                Confirmed bookings on future dates
            </div>
        </div>

        <div class="availability-stat stat-pending">
            <div class="stat-top">
                <div class="stat-label">Temporary Holds</div>
                <div class="stat-icon">
                    <i class="fa-regular fa-clock"></i>
                </div>
            </div>

            <div class="stat-value"><?= (int)$pendingRooms ?></div>

            <div class="stat-description">
                Pending bookings within 15 minutes
            </div>
        </div>

        <div class="availability-stat stat-unavailable">
            <div class="stat-top">
                <div class="stat-label">Unavailable</div>
                <div class="stat-icon">
                    <i class="fa-solid fa-ban"></i>
                </div>
            </div>

            <div class="stat-value"><?= (int)$unavailableRooms ?></div>

            <div class="stat-description">
                <?= (int)$maintenanceRooms ?> maintenance,
                <?= (int)$restrictedRooms ?> restricted
            </div>
        </div>

    </div>

    <!-- AVAILABILITY SUMMARY -->

    <div class="availability-summary">

        <div class="summary-information">
            <strong>Inventory Availability</strong>

            <span>
                <?= (int)$availableRooms ?> of <?= (int)$totalRooms ?>
                rooms are available
            </span>
        </div>

        <div class="summary-progress">

            <div class="summary-progress-top">
                <span>Availability rate</span>

                <strong>
                    <?= (int)$availabilityPercentage ?>%
                </strong>
            </div>

            <div
                class="progress-track"
                role="progressbar"
                aria-valuenow="<?= (int)$availabilityPercentage ?>"
                aria-valuemin="0"
                aria-valuemax="100"
                aria-label="Room availability percentage"
            >
                <div
                    class="progress-fill"
                    style="width: <?= (int)$availabilityPercentage ?>%;"
                ></div>
            </div>

        </div>

        <div class="summary-date">
            <i class="fa-regular fa-calendar"></i>

            <?= hotelLuxAvailabilityEscape($displayDate) ?>

            <?php if ($isFutureDate): ?>
                <span>· Future</span>
            <?php elseif ($isPastDate): ?>
                <span>· Past</span>
            <?php else: ?>
                <span>· Today</span>
            <?php endif; ?>

        </div>

    </div>

    <!-- ROOM OVERVIEW -->

    <div class="rooms-section">

        <div class="rooms-section-header">

            <div class="rooms-section-title">
                <h2>Room Overview</h2>

                <p>
                    Detailed availability and booking information for each room
                </p>
            </div>

            <div class="rooms-section-tools">

                <div class="room-search">
                    <i class="fa-solid fa-magnifying-glass room-search-icon"></i>

                    <input
                        type="search"
                        id="roomSearch"
                        placeholder="Search room name or ID..."
                        autocomplete="off"
                        aria-label="Search rooms"
                    >
                </div>

                <select
                    id="roomStatusFilter"
                    class="room-filter-native"
                    aria-label="Filter rooms by availability"
                    tabindex="-1"
                    aria-hidden="true"
                >
                    <option value="all">All Room Statuses</option>
                    <option value="available">Available</option>
                    <option value="occupied">Occupied</option>
                    <option value="reserved">Reserved</option>
                    <option value="pending">Temporary Hold</option>
                    <option value="maintenance">Under Maintenance</option>
                    <option value="unavailable">Admin Unavailable</option>
                </select>

                <!-- CUSTOM DROPDOWN -->

                <div class="room-filter-custom" id="roomFilterCustom">

                    <button
                        type="button"
                        class="room-filter-trigger"
                        id="roomFilterTrigger"
                        aria-haspopup="listbox"
                        aria-expanded="false"
                        aria-controls="roomFilterMenu"
                    >
                        <span
                            class="room-filter-trigger-label"
                            id="roomFilterLabel"
                        >
                            All Room Statuses
                        </span>

                        <i class="fa-solid fa-chevron-down room-filter-trigger-icon"></i>
                    </button>

                    <div
                        class="room-filter-menu"
                        id="roomFilterMenu"
                        role="listbox"
                        aria-label="Filter rooms by availability"
                    >

                        <button
                            type="button"
                            class="room-filter-option is-selected"
                            data-value="all"
                            role="option"
                            aria-selected="true"
                        >
                            <span>All Room Statuses</span>
                            <i class="fa-solid fa-check room-filter-option-check"></i>
                        </button>

                        <button
                            type="button"
                            class="room-filter-option"
                            data-value="available"
                            role="option"
                            aria-selected="false"
                        >
                            <span>Available</span>
                            <i class="fa-solid fa-check room-filter-option-check"></i>
                        </button>

                        <button
                            type="button"
                            class="room-filter-option"
                            data-value="occupied"
                            role="option"
                            aria-selected="false"
                        >
                            <span>Occupied</span>
                            <i class="fa-solid fa-check room-filter-option-check"></i>
                        </button>

                        <button
                            type="button"
                            class="room-filter-option"
                            data-value="reserved"
                            role="option"
                            aria-selected="false"
                        >
                            <span>Reserved</span>
                            <i class="fa-solid fa-check room-filter-option-check"></i>
                        </button>

                        <button
                            type="button"
                            class="room-filter-option"
                            data-value="pending"
                            role="option"
                            aria-selected="false"
                        >
                            <span>Temporary Hold</span>
                            <i class="fa-solid fa-check room-filter-option-check"></i>
                        </button>

                        <button
                            type="button"
                            class="room-filter-option"
                            data-value="maintenance"
                            role="option"
                            aria-selected="false"
                        >
                            <span>Under Maintenance</span>
                            <i class="fa-solid fa-check room-filter-option-check"></i>
                        </button>

                        <button
                            type="button"
                            class="room-filter-option"
                            data-value="unavailable"
                            role="option"
                            aria-selected="false"
                        >
                            <span>Admin Unavailable</span>
                            <i class="fa-solid fa-check room-filter-option-check"></i>
                        </button>

                    </div>

                </div>

                <div class="rooms-count" id="roomsCount">
                    <?= (int)$totalRooms ?> Rooms
                </div>

            </div>

        </div>

        <?php if (!empty($rooms)): ?>

            <div class="rooms-grid" id="roomsGrid">

                <?php foreach ($rooms as $room): ?>

                    <?php

                    $availability = $room['availability'];

                    $statusLabels = [
                        'available' => 'Available',
                        'occupied' => 'Occupied',
                        'reserved' => 'Reserved',
                        'pending' => 'Temporary Hold',
                        'maintenance' => 'Under Maintenance',
                        'unavailable' => 'Unavailable'
                    ];

                    $statusLabel = $statusLabels[$availability] ?? 'Unavailable';

                    if ($availability === 'unavailable') {
                        $statusLabel = $room['room_status'] !== ''
                            ? ucwords(str_replace('_', ' ', $room['room_status']))
                            : 'Unavailable';
                    }

                    $imageUrl = hotelLuxAvailabilityImage($room['image'] ?? '');

                    $searchText = strtolower(
                        ($room['name'] ?? '') . ' ' . $room['id']
                    );

                    ?>

                    <article
                        class="room-card"
                        data-status="<?= hotelLuxAvailabilityEscape($availability) ?>"
                        data-search="<?= hotelLuxAvailabilityEscape($searchText) ?>"
                    >

                        <div class="room-card-image">

                            <?php if ($imageUrl !== ''): ?>

                                <img
                                    src="<?= hotelLuxAvailabilityEscape($imageUrl) ?>"
                                    alt="<?= hotelLuxAvailabilityEscape($room['name']) ?>"
                                    loading="lazy"
                                    onerror="this.style.display='none';this.nextElementSibling.style.display='flex';"
                                >

                                <div
                                    class="room-image-placeholder"
                                    style="display:none;"
                                >
                                    <i class="fa-regular fa-image"></i>
                                    Image unavailable
                                </div>

                            <?php else: ?>

                                <div class="room-image-placeholder">
                                    <i class="fa-regular fa-image"></i>
                                    No room image available
                                </div>

                            <?php endif; ?>

                            <div class="room-image-label">
                                ROOM #<?= (int)$room['id'] ?>
                            </div>

                        </div>

                        <div class="room-card-content">

                            <div class="room-card-top">

                                <div>
                                    <h3>
                                        <?= hotelLuxAvailabilityEscape($room['name']) ?>
                                    </h3>

                                    <div class="room-id">
                                        Room ID: #<?= (int)$room['id'] ?>
                                    </div>
                                </div>

                                <span class="status-badge status-<?= hotelLuxAvailabilityEscape($availability) ?>">
                                    <?= hotelLuxAvailabilityEscape($statusLabel) ?>
                                </span>

                            </div>

                            <div class="room-price">
                                ₹<?= number_format((float)$room['price'], 2) ?>
                                <small>/ night</small>
                            </div>

                            <?php if ($availability === 'maintenance'): ?>

                                <div class="booking-info-maintenance">

                                    <strong>
                                        <i class="fa-solid fa-screwdriver-wrench"></i>
                                        Maintenance restriction
                                    </strong>

                                    <div style="margin-top:5px;">
                                        This room is blocked due to scheduled maintenance
                                        covering <?= hotelLuxAvailabilityEscape($displayDate) ?>.
                                        It is excluded from available room counts.
                                    </div>

                                </div>

                            <?php elseif (
                                in_array(
                                    $availability,
                                    ['occupied', 'reserved', 'pending'],
                                    true
                                )
                            ): ?>

                                <div class="booking-info">

                                    <span class="booking-info-heading">
                                        <i class="fa-solid fa-clipboard-list"></i>
                                        Booking Information
                                    </span>

                                    <div class="booking-info-row">
                                        <strong>Guest</strong>

                                        <span>
                                            <?= hotelLuxAvailabilityEscape($room['user_name'] ?? 'N/A') ?>
                                        </span>
                                    </div>

                                    <div class="booking-info-row">
                                        <strong>Booking ID</strong>

                                        <span>
                                            #<?= (int)$room['booking_id'] ?>
                                        </span>
                                    </div>

                                    <div class="booking-info-row">
                                        <strong>Status</strong>

                                        <span>
                                            <?= hotelLuxAvailabilityEscape(ucwords($room['booking_status'] ?? 'N/A')) ?>
                                        </span>
                                    </div>

                                    <div class="booking-info-row">
                                        <strong>Check-in</strong>

                                        <span>
                                            <?= hotelLuxAvailabilityEscape(
                                                !empty($room['booking_date'])
                                                    ? date('d M Y', strtotime($room['booking_date']))
                                                    : 'N/A'
                                            ) ?>
                                        </span>
                                    </div>

                                    <div class="booking-info-row">
                                        <strong>Check-out</strong>

                                        <span>
                                            <?= hotelLuxAvailabilityEscape(
                                                !empty($room['check_out'])
                                                    ? date('d M Y', strtotime($room['check_out']))
                                                    : 'N/A'
                                            ) ?>
                                        </span>
                                    </div>

                                    <div class="booking-info-row">
                                        <strong>Email</strong>

                                        <span>
                                            <?= hotelLuxAvailabilityEscape($room['email'] ?? 'N/A') ?>
                                        </span>
                                    </div>

                                </div>

                            <?php elseif ($availability === 'unavailable'): ?>

                                <div class="booking-info-warning">

                                    <strong>
                                        <i class="fa-solid fa-lock"></i>
                                        Administrative restriction
                                    </strong>

                                    <div style="margin-top:5px;">
                                        This room is administratively marked as
                                        <?= hotelLuxAvailabilityEscape(
                                            $room['room_status'] ?: 'unavailable'
                                        ) ?>.
                                        It is excluded from available room counts.
                                    </div>

                                </div>

                            <?php else: ?>

                                <div class="booking-info-note">

                                    <strong>
                                        <i class="fa-solid fa-circle-check"></i>
                                        Room available
                                    </strong>

                                    <div style="margin-top:5px;">
                                        No confirmed booking or active temporary hold
                                        covers this date.
                                    </div>

                                </div>

                            <?php endif; ?>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

            <div class="availability-no-results" id="noMatchingRooms">
                <i class="fa-solid fa-magnifying-glass" style="font-size:22px;margin-bottom:12px;"></i>

                <div style="font-weight:700;color:#45455a;margin-bottom:5px;">
                    No matching rooms found
                </div>

                <div>
                    Try changing your search term or availability filter.
                </div>
            </div>

            <div class="availability-legend">

                <div class="legend-item">
                    <span class="legend-dot" style="background:#16865b;"></span>
                    Available
                </div>

                <div class="legend-item">
                    <span class="legend-dot" style="background:#d97706;"></span>
                    Occupied
                </div>

                <div class="legend-item">
                    <span class="legend-dot" style="background:#315caa;"></span>
                    Reserved
                </div>

                <div class="legend-item">
                    <span class="legend-dot" style="background:#6254a5;"></span>
                    Temporary Hold
                </div>

                <div class="legend-item">
                    <span class="legend-dot" style="background:#9a4d13;"></span>
                    Maintenance
                </div>

                <div class="legend-item">
                    <span class="legend-dot" style="background:#b54747;"></span>
                    Admin Unavailable
                </div>

            </div>

            <div class="rooms-section-footer">

                <span>
                    Showing <strong id="visibleRoomCount"><?= (int)$totalRooms ?></strong>
                    of <strong><?= (int)$totalRooms ?></strong> rooms
                </span>

                <span>
                    Availability checked for
                    <strong><?= hotelLuxAvailabilityEscape($displayDate) ?></strong>
                </span>

            </div>

        <?php else: ?>

            <div class="empty-rooms">

                <div class="empty-rooms-icon">
                    <i class="fa-solid fa-bed"></i>
                </div>

                <h3>No Rooms Found</h3>

                <p>
                    Add rooms to your HotelLux inventory to view availability.
                </p>

            </div>

        <?php endif; ?>

    </div>

</div>

<!-- FLATPICKR JAVASCRIPT -->

<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

<script>

/* =========================================
   HOTEL LUX - RESPONSIVE CALENDAR
========================================= */

(function () {

    'use strict';

    const dateInput = document.getElementById('date');
    const dateForm = document.getElementById('availabilityDateForm');

    if (!dateInput || !dateForm) {
        return;
    }

    if (typeof flatpickr === 'undefined') {
        console.error('Flatpickr could not be loaded.');
        return;
    }

    /*
     * Keep original GET date format:
     * YYYY-MM-DD
     */

    const picker = flatpickr(dateInput, {

        dateFormat: 'Y-m-d',

        altInput: true,

        altFormat: 'd M Y',

        altInputClass: 'availability-date-visible',

        allowInput: false,

        clickOpens: true,

        disableMobile: true,

        appendTo: document.body,

        monthSelectorType: 'static',

        animate: false,

        position: 'auto',

        onOpen: function (selectedDates, dateString, instance) {

            positionCalendar(instance);

        },

        onMonthChange: function (selectedDates, dateString, instance) {

            positionCalendar(instance);

        },

        onYearChange: function (selectedDates, dateString, instance) {

            positionCalendar(instance);

        },

        onChange: function (selectedDates, dateString, instance) {

            if (selectedDates.length > 0) {

                /*
                 * Keep GET date in YYYY-MM-DD format.
                 */

                dateInput.value = instance.formatDate(
                    selectedDates[0],
                    'Y-m-d'
                );

            }

        },

        onReady: function (selectedDates, dateString, instance) {

            if (instance.altInput) {

                instance.altInput.setAttribute(
                    'placeholder',
                    'Select date'
                );

                instance.altInput.setAttribute(
                    'readonly',
                    'readonly'
                );

                instance.altInput.setAttribute(
                    'aria-label',
                    'Select availability date'
                );

            }

        }

    });

    /*
     * Calendar positioning:
     *
     * Desktop:
     * Open near input, above or below depending on space.
     *
     * Mobile:
     * Keep calendar centered inside visible viewport.
     */

    function positionCalendar(instance) {

        if (!instance || !instance.isOpen) {
            return;
        }

        const calendar = instance.calendar;

        if (!calendar) {
            return;
        }

        const isMobile = window.matchMedia(
            '(max-width: 600px)'
        ).matches;

        calendar.style.position = 'fixed';
        calendar.style.zIndex = '999999';
        calendar.style.margin = '0';

        if (isMobile) {

            /*
             * Center calendar on mobile.
             */

            calendar.style.top = '50%';
            calendar.style.left = '50%';
            calendar.style.right = 'auto';
            calendar.style.bottom = 'auto';
            calendar.style.transform = 'translate(-50%, -50%)';

            calendar.style.width =
                'min(320px, calc(100vw - 20px))';

            calendar.style.maxWidth =
                'calc(100vw - 20px)';

            return;
        }

        /*
         * Desktop positioning.
         */

        calendar.style.transform = 'none';

        calendar.style.width = '';

        calendar.style.maxWidth = '';

        const input = instance.altInput || dateInput;

        const rect = input.getBoundingClientRect();

        const viewportWidth = document.documentElement.clientWidth;

        const viewportHeight = window.innerHeight;

        const margin = 10;

        const calendarWidth = Math.min(
            calendar.offsetWidth || 307,
            viewportWidth - margin * 2
        );

        const calendarHeight = calendar.offsetHeight || 300;

        let left = rect.left;

        if (left + calendarWidth > viewportWidth - margin) {

            left = viewportWidth - calendarWidth - margin;

        }

        left = Math.max(margin, left);

        const spaceBelow = viewportHeight - rect.bottom - margin;

        const spaceAbove = rect.top - margin;

        let top;

        if (
            spaceBelow >= calendarHeight ||
            spaceBelow >= spaceAbove
        ) {

            top = rect.bottom + 6;

        } else {

            top = rect.top - calendarHeight - 6;

        }

        top = Math.max(
            margin,
            Math.min(
                top,
                viewportHeight - calendarHeight - margin
            )
        );

        calendar.style.left = left + 'px';

        calendar.style.top = top + 'px';

        calendar.style.right = 'auto';

        calendar.style.bottom = 'auto';

    }

    /*
     * Reposition when viewport changes.
     */

    window.addEventListener('resize', function () {

        if (picker.isOpen) {

            requestAnimationFrame(function () {

                positionCalendar(picker);

            });

        }

    });

    window.addEventListener('orientationchange', function () {

        if (picker.isOpen) {

            setTimeout(function () {

                positionCalendar(picker);

            }, 150);

        }

    });

    /*
     * Reposition after calendar month navigation.
     */

    if (picker.calendarContainer) {

        picker.calendarContainer.addEventListener(
            'click',
            function () {

                requestAnimationFrame(function () {

                    positionCalendar(picker);

                });

            }
        );

    }

    /*
     * Validate and submit the date form.
     */

    dateForm.addEventListener('submit', function (event) {

        const selectedDate = dateInput.value.trim();

        const validDatePattern = /^\d{4}-\d{2}-\d{2}$/;

        if (!validDatePattern.test(selectedDate)) {

            event.preventDefault();

            alert('Please select a valid availability date.');

            picker.open();

            return;
        }

    });

})();


/* =========================================
   ROOM SEARCH AND FILTER
========================================= */

document.addEventListener('DOMContentLoaded', function () {

    const searchInput = document.getElementById('roomSearch');
    const statusFilter = document.getElementById('roomStatusFilter');
    const roomCards = Array.from(document.querySelectorAll('.room-card'));

    const visibleCount = document.getElementById('visibleRoomCount');
    const roomsCount = document.getElementById('roomsCount');
    const noResults = document.getElementById('noMatchingRooms');

    if (!searchInput || !statusFilter) {
        return;
    }

    function filterRooms() {

        const searchValue = searchInput.value
            .trim()
            .toLowerCase();

        const selectedStatus = statusFilter.value;

        let visible = 0;

        roomCards.forEach(function (card) {

            const roomSearch = card.dataset.search || '';
            const roomStatus = card.dataset.status || '';

            const matchesSearch = roomSearch.includes(searchValue);

            const matchesStatus =
                selectedStatus === 'all' ||
                roomStatus === selectedStatus;

            const shouldShow = matchesSearch && matchesStatus;

            card.hidden = !shouldShow;

            if (shouldShow) {
                visible++;
            }

        });

        if (visibleCount) {
            visibleCount.textContent = visible;
        }

        if (roomsCount) {
            roomsCount.textContent =
                visible + (visible === 1 ? ' Room' : ' Rooms');
        }

        if (noResults) {
            noResults.classList.toggle(
                'show',
                visible === 0 && roomCards.length > 0
            );
        }

    }

    searchInput.addEventListener('input', filterRooms);

    statusFilter.addEventListener('change', filterRooms);


    /* =========================================
       CUSTOM RESPONSIVE STATUS DROPDOWN
    ========================================= */

    const customDropdown = document.getElementById('roomFilterCustom');

    const dropdownTrigger = document.getElementById('roomFilterTrigger');

    const dropdownMenu = document.getElementById('roomFilterMenu');

    const dropdownLabel = document.getElementById('roomFilterLabel');

    if (
        !customDropdown ||
        !dropdownTrigger ||
        !dropdownMenu ||
        !dropdownLabel
    ) {
        return;
    }

    const dropdownOptions = Array.from(
        dropdownMenu.querySelectorAll('.room-filter-option')
    );

    let dropdownOpen = false;

    /*
     * Synchronize custom dropdown with native select.
     */

    function syncDropdown() {

        const selectedValue = statusFilter.value;

        const selectedOption = dropdownOptions.find(function (option) {

            return option.dataset.value === selectedValue;

        });

        if (selectedOption) {

            dropdownLabel.textContent =
                selectedOption.querySelector('span').textContent.trim();

        }

        dropdownOptions.forEach(function (option) {

            const isSelected = option.dataset.value === selectedValue;

            option.classList.toggle('is-selected', isSelected);

            option.setAttribute(
                'aria-selected',
                isSelected ? 'true' : 'false'
            );

        });

    }

    /*
     * Calculate dropdown position.
     */

    function positionDropdown() {

        if (!dropdownOpen) {
            return;
        }

        const rect = dropdownTrigger.getBoundingClientRect();

        const viewportWidth = document.documentElement.clientWidth;

        const viewportHeight = window.innerHeight;

        const spacing = 6;

        const edgeSpacing = 8;

        dropdownMenu.style.display = 'block';

        dropdownMenu.style.visibility = 'hidden';

        const availableWidth = Math.max(
            120,
            Math.min(rect.width, viewportWidth - edgeSpacing * 2)
        );

        dropdownMenu.style.width = availableWidth + 'px';

        const menuHeight = dropdownMenu.offsetHeight;

        const spaceBelow = viewportHeight - rect.bottom - edgeSpacing;

        const spaceAbove = rect.top - edgeSpacing;

        let top;

        if (
            menuHeight <= spaceBelow ||
            spaceBelow >= spaceAbove
        ) {

            top = rect.bottom + spacing;

            if (top + menuHeight > viewportHeight - edgeSpacing) {

                top = Math.max(
                    edgeSpacing,
                    viewportHeight - menuHeight - edgeSpacing
                );

            }

        } else {

            top = rect.top - menuHeight - spacing;

            if (top < edgeSpacing) {
                top = edgeSpacing;
            }

        }

        let left = rect.left;

        if (left + availableWidth > viewportWidth - edgeSpacing) {

            left = viewportWidth - availableWidth - edgeSpacing;

        }

        left = Math.max(edgeSpacing, left);

        dropdownMenu.style.top = top + 'px';

        dropdownMenu.style.left = left + 'px';

        dropdownMenu.style.visibility = 'visible';

    }

    /*
     * Open dropdown.
     */

    function openDropdown() {

        if (dropdownOpen) {

            positionDropdown();

            return;
        }

        dropdownOpen = true;

        customDropdown.classList.add('is-open');

        dropdownMenu.classList.add('is-visible');

        dropdownTrigger.setAttribute('aria-expanded', 'true');

        positionDropdown();

    }

    /*
     * Close dropdown.
     */

    function closeDropdown() {

        if (!dropdownOpen) {
            return;
        }

        dropdownOpen = false;

        customDropdown.classList.remove('is-open');

        dropdownMenu.classList.remove('is-visible');

        dropdownMenu.style.display = 'none';

        dropdownMenu.style.visibility = '';

        dropdownMenu.style.top = '';

        dropdownMenu.style.left = '';

        dropdownMenu.style.width = '';

        dropdownTrigger.setAttribute('aria-expanded', 'false');

    }

    /*
     * Trigger click.
     */

    dropdownTrigger.addEventListener('click', function (event) {

        event.preventDefault();

        event.stopPropagation();

        if (dropdownOpen) {

            closeDropdown();

        } else {

            openDropdown();

        }

    });

    /*
     * Select dropdown option.
     */

    dropdownOptions.forEach(function (option) {

        option.addEventListener('click', function (event) {

            event.preventDefault();

            const selectedValue = option.dataset.value;

            statusFilter.value = selectedValue;

            syncDropdown();

            closeDropdown();

            statusFilter.dispatchEvent(
                new Event('change', { bubbles: true })
            );

        });

    });

    /*
     * Close when clicking outside.
     */

    document.addEventListener('pointerdown', function (event) {

        if (!dropdownOpen) {
            return;
        }

        if (
            !customDropdown.contains(event.target) &&
            !dropdownMenu.contains(event.target)
        ) {

            closeDropdown();

        }

    });

    /*
     * Keyboard accessibility.
     */

    dropdownTrigger.addEventListener('keydown', function (event) {

        if (
            event.key === 'ArrowDown' ||
            event.key === 'Enter' ||
            event.key === ' '
        ) {

            event.preventDefault();

            if (!dropdownOpen) {

                openDropdown();

            } else if (dropdownOptions[0]) {

                dropdownOptions[0].focus();

            }

        }

        if (event.key === 'Escape') {

            closeDropdown();

        }

    });

    dropdownOptions.forEach(function (option, index) {

        option.addEventListener('keydown', function (event) {

            if (event.key === 'Escape') {

                event.preventDefault();

                closeDropdown();

                dropdownTrigger.focus();

            } else if (event.key === 'ArrowDown') {

                event.preventDefault();

                const nextOption = dropdownOptions[index + 1];

                if (nextOption) {
                    nextOption.focus();
                }

            } else if (event.key === 'ArrowUp') {

                event.preventDefault();

                const previousOption = dropdownOptions[index - 1];

                if (previousOption) {

                    previousOption.focus();

                } else {

                    dropdownTrigger.focus();

                }

            } else if (
                event.key === 'Enter' ||
                event.key === ' '
            ) {

                event.preventDefault();

                option.click();

            }

        });

    });

    /*
     * Reposition during scrolling and resizing.
     */

    window.addEventListener('resize', function () {

        if (dropdownOpen) {

            positionDropdown();

        }

    });

    window.addEventListener('scroll', function () {

        if (dropdownOpen) {

            positionDropdown();

        }

    }, true);

    /*
     * Sync if native select changes elsewhere.
     */

    statusFilter.addEventListener('change', syncDropdown);

    /*
     * Initial state.
     */

    syncDropdown();

    filterRooms();

});

</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>