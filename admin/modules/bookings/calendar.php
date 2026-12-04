
<?php

date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/../../includes/auth_check.php';

/* =========================================================
   ROLE-BASED ACCESS CONTROL
========================================================= */

hotelLuxRequirePermission('calendar');

require_once __DIR__ . '/../../includes/db.php';

/* =========================================================
   HELPERS
========================================================= */

if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars(
            (string)($value ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

function calendarFetchReservations(
    mysqli $conn,
    string $startDate,
    string $endDate
): array {

    $sql = "
        SELECT
            o.id,
            o.user_name,
            o.email,
            o.room_id,
            o.booking_date,
            o.check_out,
            o.booking_status,
            o.created_at,
            r.name AS room_name
        FROM orders o
        LEFT JOIN rooms r ON o.room_id = r.id
        WHERE o.booking_date < ?
          AND o.check_out > ?
          AND (
              LOWER(TRIM(COALESCE(o.booking_status, '')))
                  IN ('confirmed', 'cancelled')
              OR (
                  LOWER(TRIM(COALESCE(o.booking_status, ''))) = 'pending'
                  AND o.created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
              )
          )
        ORDER BY o.booking_date ASC, o.id ASC
    ";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        error_log(
            'Reservation calendar query preparation failed: '
            . $conn->error
        );

        throw new RuntimeException(
            'Unable to prepare reservation calendar query.'
        );
    }

    $stmt->bind_param('ss', $endDate, $startDate);

    if (!$stmt->execute()) {
        error_log(
            'Reservation calendar query execution failed: '
            . $stmt->error
        );

        $stmt->close();

        throw new RuntimeException(
            'Unable to execute reservation calendar query.'
        );
    }

    $result = $stmt->get_result();

    $rows = [];

    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }

    $stmt->close();

    return $rows;
}

function calendarBookingStatus(array $booking): string
{
    $status = strtolower(
        trim((string)($booking['booking_status'] ?? ''))
    );

    return in_array(
        $status,
        ['confirmed', 'pending', 'cancelled'],
        true
    ) ? $status : 'unknown';
}

function calendarRoomName(array $booking): string
{
    $roomName = trim((string)($booking['room_name'] ?? ''));

    if ($roomName !== '') {
        return $roomName;
    }

    $roomId = (int)($booking['room_id'] ?? 0);

    return $roomId > 0 ? 'Room ' . $roomId : 'Room unavailable';
}

function calendarGuestName(array $booking): string
{
    $name = trim((string)($booking['user_name'] ?? ''));

    return $name !== '' ? $name : 'Guest';
}

/* =========================================================
   MONTH NAVIGATION
========================================================= */

$month = isset($_GET['month'])
    ? (int)$_GET['month']
    : (int)date('m');

$year = isset($_GET['year'])
    ? (int)$_GET['year']
    : (int)date('Y');

if (
    $month < 1 ||
    $month > 12 ||
    $year < 2000 ||
    $year > 2100
) {
    $month = (int)date('m');
    $year = (int)date('Y');
}

$currentDate = new DateTimeImmutable(
    sprintf('%04d-%02d-01', $year, $month)
);

$firstDay = $currentDate->modify('first day of this month');
$lastDay = $currentDate->modify('last day of this month');

$daysInMonth = (int)$lastDay->format('d');
$startingDay = (int)$firstDay->format('N') - 1;

$previousMonth = $currentDate->modify('-1 month');
$nextMonth = $currentDate->modify('+1 month');

$previousUrl = '?month=' . $previousMonth->format('n')
    . '&year=' . $previousMonth->format('Y');

$nextUrl = '?month=' . $nextMonth->format('n')
    . '&year=' . $nextMonth->format('Y');

$today = date('Y-m-d');

$todayStart = new DateTimeImmutable($today);
$tomorrow = $todayStart->modify('+1 day');

$startDate = $firstDay->format('Y-m-d');
$endDate = $lastDay->modify('+1 day')->format('Y-m-d');

$todayUrl = '?month=' . date('n') . '&year=' . date('Y');

/* =========================================================
   FETCH MONTHLY RESERVATIONS
========================================================= */

try {

    $bookings = calendarFetchReservations(
        $conn,
        $startDate,
        $endDate
    );

} catch (Throwable $exception) {

    error_log(
        'Reservation calendar error: ' . $exception->getMessage()
    );

    http_response_code(500);
    exit('Unable to load calendar reservations. Please try again later.');
}

/* =========================================================
   PREPARE MONTHLY CALENDAR DATA
========================================================= */

$calendarBookings = [];

$confirmedCount = 0;
$pendingCount = 0;
$cancelledCount = 0;
$unknownCount = 0;

foreach ($bookings as $booking) {

    $status = calendarBookingStatus($booking);

    if ($status === 'confirmed') {
        $confirmedCount++;
    } elseif ($status === 'pending') {
        $pendingCount++;
    } elseif ($status === 'cancelled') {
        $cancelledCount++;
    } else {
        $unknownCount++;
    }

    /*
     * Invalid or empty dates should not break the calendar.
     */

    try {

        $bookingStart = new DateTimeImmutable(
            (string)$booking['booking_date']
        );

        $bookingEnd = new DateTimeImmutable(
            (string)$booking['check_out']
        );

    } catch (Throwable $exception) {

        error_log(
            'Invalid booking date for reservation ID '
            . (int)$booking['id']
        );

        continue;
    }

    /*
     * Checkout date is excluded.
     * Invalid or zero-night date ranges are skipped.
     */

    if ($bookingEnd <= $bookingStart) {
        continue;
    }

    $visibleStart = $bookingStart < $firstDay
        ? $firstDay
        : $bookingStart;

    $monthEndExclusive = $lastDay->modify('+1 day');

    $visibleEnd = $bookingEnd > $monthEndExclusive
        ? $monthEndExclusive
        : $bookingEnd;

    for (
        $date = $visibleStart;
        $date < $visibleEnd;
        $date = $date->modify('+1 day')
    ) {

        $dateKey = $date->format('Y-m-d');

        if (!isset($calendarBookings[$dateKey])) {
            $calendarBookings[$dateKey] = [];
        }

        $calendarBookings[$dateKey][] = $booking;
    }
}

/* =========================================================
   TODAY'S RESERVATIONS
========================================================= */

/*
 * IMPORTANT:
 *
 * Today's reservations must not depend on the month currently
 * selected in the calendar.
 *
 * If today's date is inside the selected month, reuse the
 * monthly calendar data.
 *
 * Otherwise, fetch today's reservations separately.
 */

$selectedMonthStart = $firstDay->format('Y-m-d');
$selectedMonthEnd = $lastDay->format('Y-m-d');

if (
    $today >= $selectedMonthStart &&
    $today <= $selectedMonthEnd
) {

    $todayBookings = $calendarBookings[$today] ?? [];

} else {

    try {

        $todayBookings = calendarFetchReservations(
            $conn,
            $tomorrow->format('Y-m-d'),
            $todayStart->format('Y-m-d')
        );

    } catch (Throwable $exception) {

        error_log(
            'Today reservation query failed: '
            . $exception->getMessage()
        );

        $todayBookings = [];
    }
}

$totalBookings = count($bookings);

/* =========================================================
   BUILD CALENDAR CELLS
========================================================= */

$calendarCells = [];

for ($i = 0; $i < $startingDay; $i++) {
    $calendarCells[] = null;
}

for ($day = 1; $day <= $daysInMonth; $day++) {
    $calendarCells[] = $day;
}

while (count($calendarCells) % 7 !== 0) {
    $calendarCells[] = null;
}

?>

<?php require_once __DIR__ . '/../../includes/header.php'; ?>

<style>

/* =========================================================
   HOTEL LUX - RESERVATION CALENDAR
========================================================= */

.calendar-page {
    --cal-primary: #6956c9;
    --cal-primary-dark: #5744b5;
    --cal-navy: #172033;
    --cal-text: #263247;
    --cal-muted: #8791a3;
    --cal-border: #e8ebf1;
    --cal-surface: #ffffff;
    --cal-background: #f5f6fa;

    width: 100%;
    padding: 28px;
    color: var(--cal-text);
    box-sizing: border-box;
    font-family: inherit;
}

.calendar-page *,
.calendar-page *::before,
.calendar-page *::after {
    box-sizing: border-box;
}

/* PAGE HEADER */

.calendar-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    flex-wrap: wrap;
    margin-bottom: 26px;
}

.calendar-heading {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.calendar-eyebrow {
    display: flex;
    align-items: center;
    gap: 7px;
    color: var(--cal-primary);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.4px;
    text-transform: uppercase;
}

.calendar-header h1 {
    margin: 0;
    color: var(--cal-navy);
    font-size: 26px;
    font-weight: 750;
    letter-spacing: -0.7px;
}

.calendar-header p {
    margin: 0;
    color: var(--cal-muted);
    font-size: 13px;
    line-height: 1.6;
}

/* HEADER ACTIONS */

.calendar-actions {
    display: flex;
    align-items: center;
    gap: 9px;
    flex-wrap: wrap;
}

.calendar-btn {
    min-height: 39px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 0 14px;
    border: 1px solid var(--cal-border);
    border-radius: 8px;
    background: #fff;
    color: #49546a;
    text-decoration: none;
    font-size: 12px;
    font-weight: 700;
    transition: all 0.2s ease;
    cursor: pointer;
}

.calendar-btn:hover {
    color: var(--cal-primary);
    border-color: var(--cal-primary);
    background: #faf9ff;
}

.calendar-btn.today-btn {
    color: #fff;
    background: var(--cal-primary);
    border-color: var(--cal-primary);
}

.calendar-btn.today-btn:hover {
    background: var(--cal-primary-dark);
    border-color: var(--cal-primary-dark);
    color: #fff;
}

.calendar-btn:focus-visible,
.booking-item:focus-visible,
.today-booking:focus-visible {
    outline: 3px solid rgba(105, 86, 201, 0.3);
    outline-offset: 3px;
}

.calendar-btn i {
    font-size: 11px;
}

/* STATISTICS */

.calendar-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 23px;
}

.calendar-stat {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    min-width: 0;
    padding: 19px;
    background: var(--cal-surface);
    border: 1px solid var(--cal-border);
    border-radius: 12px;
    transition: border-color 0.2s ease, transform 0.2s ease;
}

.calendar-stat:hover {
    border-color: #d9d3f5;
    transform: translateY(-2px);
}

.stat-content {
    min-width: 0;
}

.stat-label {
    display: block;
    margin-bottom: 9px;
    color: var(--cal-muted);
    font-size: 11px;
    font-weight: 650;
}

.calendar-stat strong {
    display: block;
    color: var(--cal-navy);
    font-size: 27px;
    font-weight: 800;
    line-height: 1.1;
    letter-spacing: -0.8px;
    font-variant-numeric: tabular-nums;
}

.stat-icon {
    width: 43px;
    height: 43px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 11px;
    font-size: 16px;
}

.stat-icon.total {
    color: #6554c0;
    background: #f0edff;
}

.stat-icon.confirmed {
    color: #16845a;
    background: #e8f7ef;
}

.stat-icon.pending {
    color: #b77a17;
    background: #fff5e2;
}

.stat-icon.cancelled {
    color: #c34c4c;
    background: #fff0f0;
}

/* CALENDAR CARD */

.calendar-card {
    overflow: hidden;
    background: var(--cal-surface);
    border: 1px solid var(--cal-border);
    border-radius: 13px;
}

.calendar-card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 18px;
    flex-wrap: wrap;
    padding: 21px 23px;
    border-bottom: 1px solid var(--cal-border);
}

.calendar-month-heading {
    display: flex;
    flex-direction: column;
    gap: 5px;
}

.calendar-month-heading h2 {
    margin: 0;
    color: var(--cal-navy);
    font-size: 19px;
    font-weight: 800;
    letter-spacing: -0.4px;
}

.calendar-month-heading p {
    margin: 0;
    color: var(--cal-muted);
    font-size: 11px;
}

/* LEGEND */

.calendar-legend {
    display: flex;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
}

.legend-item {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    color: #687387;
    font-size: 11px;
    font-weight: 650;
}

.legend-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
}

.dot-confirmed {
    background: #25976b;
}

.dot-pending {
    background: #dfa23d;
}

.dot-cancelled {
    background: #d65b5b;
}

/* CALENDAR GRID */

.calendar-scroll {
    width: 100%;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}

.calendar-grid {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    min-width: 720px;
}

.weekday {
    padding: 14px 7px;
    text-align: center;
    color: #7c8799;
    background: #f8f9fc;
    border-bottom: 1px solid var(--cal-border);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 0.7px;
    text-transform: uppercase;
}

.calendar-day {
    min-width: 0;
    min-height: 137px;
    padding: 10px;
    background: #fff;
    border-right: 1px solid var(--cal-border);
    border-bottom: 1px solid var(--cal-border);
    transition: background 0.2s ease;
}

.calendar-day:nth-child(7n) {
    border-right: none;
}

.calendar-day.empty {
    background: #fafbfc;
}

.calendar-day.is-today {
    background: #f8f6ff;
}

.day-number {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 10px;
}

.day-number span {
    width: 26px;
    height: 26px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: #526076;
    border-radius: 7px;
    font-size: 12px;
    font-weight: 750;
}

.is-today .day-number span {
    color: #fff;
    background: var(--cal-primary);
    box-shadow: 0 3px 8px rgba(105, 86, 201, 0.22);
}

.today-indicator {
    color: var(--cal-primary);
    font-size: 8px;
    font-weight: 800;
    letter-spacing: 0.5px;
    text-transform: uppercase;
}

/* BOOKING ITEMS */

.booking-item {
    display: block;
    margin-bottom: 6px;
    padding: 7px 8px;
    border: 1px solid transparent;
    border-left-width: 3px;
    border-radius: 5px;
    text-decoration: none;
    overflow: hidden;
    transition: all 0.18s ease;
}

.booking-item:hover {
    transform: translateX(2px);
    filter: brightness(0.97);
}

.booking-item strong {
    display: block;
    margin-bottom: 3px;
    overflow: hidden;
    font-size: 10px;
    font-weight: 800;
    line-height: 1.4;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.booking-item small {
    display: block;
    overflow: hidden;
    font-size: 9px;
    font-weight: 550;
    line-height: 1.4;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.booking-item.confirmed {
    color: #16784f;
    background: #eaf7f0;
    border-color: #bce6d0;
    border-left-color: #24966a;
}

.booking-item.pending {
    color: #986514;
    background: #fff6e5;
    border-color: #f4e3bd;
    border-left-color: #dfa23d;
}

.booking-item.cancelled {
    color: #b74343;
    background: #fff0f0;
    border-color: #f4d0d0;
    border-left-color: #d65b5b;
}

.booking-item.cancelled strong {
    text-decoration: line-through;
}

.booking-item.unknown {
    color: #596579;
    background: #f0f2f5;
    border-color: #dfe3e9;
    border-left-color: #929baa;
}

.more-bookings {
    padding: 5px 7px;
    color: var(--cal-primary);
    font-size: 10px;
    font-weight: 800;
}

.no-bookings {
    padding: 7px 2px;
    color: #b0b7c3;
    font-size: 10px;
    font-weight: 550;
}

/* TODAY'S RESERVATIONS */

.today-section {
    margin-top: 23px;
    padding: 22px;
    background: #fff;
    border: 1px solid var(--cal-border);
    border-radius: 13px;
}

.today-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 15px;
    flex-wrap: wrap;
    margin-bottom: 18px;
}

.today-heading h2 {
    margin: 0 0 6px;
    color: var(--cal-navy);
    font-size: 16px;
    font-weight: 800;
}

.today-heading p {
    margin: 0;
    color: var(--cal-muted);
    font-size: 11px;
}

.today-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 29px;
    height: 29px;
    padding: 0 9px;
    color: var(--cal-primary);
    background: #f0edff;
    border-radius: 8px;
    font-size: 11px;
    font-weight: 800;
}

.today-list {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
}

.today-booking {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    min-width: 0;
    padding: 14px;
    background: #fff;
    border: 1px solid var(--cal-border);
    border-radius: 9px;
    color: var(--cal-text);
    text-decoration: none;
    transition: all 0.2s ease;
}

.today-booking:hover {
    border-color: #c9c0f0;
    background: #fcfbff;
    transform: translateY(-1px);
}

.today-booking-info {
    min-width: 0;
}

.today-booking-info strong {
    display: block;
    margin-bottom: 5px;
    overflow: hidden;
    color: var(--cal-navy);
    font-size: 12px;
    font-weight: 750;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.today-booking-info small {
    display: block;
    overflow: hidden;
    color: var(--cal-muted);
    font-size: 10px;
    text-overflow: ellipsis;
    white-space: nowrap;
}

/* STATUS BADGES */

.calendar-page .status-badge {
    flex-shrink: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 5px 9px;
    border-radius: 5px;
    font-size: 9px;
    font-weight: 800;
    text-transform: capitalize;
}

.calendar-page .status-badge.confirmed {
    color: #16784f;
    background: #eaf7f0;
}

.calendar-page .status-badge.pending {
    color: #986514;
    background: #fff6e5;
}

.calendar-page .status-badge.cancelled {
    color: #b74343;
    background: #fff0f0;
}

.calendar-page .status-badge.unknown {
    color: #596579;
    background: #f0f2f5;
}

/* EMPTY STATE */

.today-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 9px;
    padding: 32px 15px;
    background: #fafbfc;
    border: 1px dashed #e1e5ed;
    border-radius: 9px;
    text-align: center;
}

.today-empty i {
    color: #a6afbd;
    font-size: 24px;
}

.today-empty strong {
    color: #536075;
    font-size: 12px;
}

.today-empty span {
    color: var(--cal-muted);
    font-size: 10px;
}

/* RESPONSIVE DESIGN */

@media (max-width: 1100px) {
    .calendar-page {
        padding: 22px;
    }

    .calendar-stat {
        padding: 16px;
    }

    .calendar-day {
        min-height: 125px;
    }
}

@media (max-width: 850px) {
    .calendar-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .today-list {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 600px) {
    .calendar-page {
        padding: 15px;
    }

    .calendar-header {
        align-items: flex-start;
        margin-bottom: 20px;
    }

    .calendar-header h1 {
        font-size: 22px;
    }

    .calendar-actions {
        width: 100%;
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .calendar-btn {
        padding: 0 8px;
        font-size: 10px;
    }

    .calendar-stats {
        gap: 10px;
        margin-bottom: 17px;
    }

    .calendar-stat {
        padding: 13px;
    }

    .calendar-stat strong {
        font-size: 23px;
    }

    .stat-icon {
        width: 35px;
        height: 35px;
        font-size: 13px;
    }

    .stat-label {
        font-size: 10px;
    }

    .calendar-card-header {
        padding: 17px;
    }

    .calendar-month-heading h2 {
        font-size: 17px;
    }

    .calendar-legend {
        gap: 11px;
    }

    .legend-item {
        font-size: 10px;
    }

    .today-section {
        padding: 16px;
    }
}

@media (max-width: 380px) {
    .calendar-page {
        padding: 11px;
    }

    .calendar-stat {
        padding: 11px;
    }

    .calendar-stat strong {
        font-size: 21px;
    }

    .stat-icon {
        width: 31px;
        height: 31px;
    }

    .calendar-actions {
        gap: 5px;
    }

    .calendar-btn {
        font-size: 9px;
    }
}

</style>

<div class="calendar-page">

    <!-- PAGE HEADER -->

    <div class="calendar-header">

        <div class="calendar-heading">

            <div class="calendar-eyebrow">
                <i class="fa-solid fa-calendar-days"></i>
                Hotel Operations
            </div>

            <h1>Reservation Calendar</h1>

            <p>
                Manage and monitor hotel reservations across your calendar.
            </p>

        </div>

        <div class="calendar-actions">

            <a
                href="<?php echo e($todayUrl); ?>"
                class="calendar-btn today-btn"
            >
                <i class="fa-solid fa-calendar-check"></i>
                Today
            </a>

            <a
                href="<?php echo e($previousUrl); ?>"
                class="calendar-btn"
            >
                <i class="fa-solid fa-chevron-left"></i>
                Previous
            </a>

            <a
                href="<?php echo e($nextUrl); ?>"
                class="calendar-btn"
            >
                Next
                <i class="fa-solid fa-chevron-right"></i>
            </a>

        </div>

    </div>

    <!-- MONTHLY STATISTICS -->

    <div class="calendar-stats">

        <div class="calendar-stat">

            <div class="stat-content">
                <span class="stat-label">Monthly Reservations</span>
                <strong><?php echo (int)$totalBookings; ?></strong>
            </div>

            <div class="stat-icon total">
                <i class="fa-solid fa-calendar-check"></i>
            </div>

        </div>

        <div class="calendar-stat">

            <div class="stat-content">
                <span class="stat-label">Confirmed Reservations</span>
                <strong><?php echo (int)$confirmedCount; ?></strong>
            </div>

            <div class="stat-icon confirmed">
                <i class="fa-solid fa-circle-check"></i>
            </div>

        </div>

        <div class="calendar-stat">

            <div class="stat-content">
                <span class="stat-label">Active Pending Holds</span>
                <strong><?php echo (int)$pendingCount; ?></strong>
            </div>

            <div class="stat-icon pending">
                <i class="fa-solid fa-clock"></i>
            </div>

        </div>

        <div class="calendar-stat">

            <div class="stat-content">
                <span class="stat-label">Cancelled Reservations</span>
                <strong><?php echo (int)$cancelledCount; ?></strong>
            </div>

            <div class="stat-icon cancelled">
                <i class="fa-solid fa-calendar-xmark"></i>
            </div>

        </div>

    </div>

    <!-- RESERVATION CALENDAR -->

    <section class="calendar-card">

        <div class="calendar-card-header">

            <div class="calendar-month-heading">

                <h2>
                    <?php echo e($currentDate->format('F Y')); ?>
                </h2>

                <p>
                    Reservations are displayed across their occupied nights.
                </p>

            </div>

            <div class="calendar-legend">

                <div class="legend-item">
                    <span class="legend-dot dot-confirmed"></span>
                    Confirmed
                </div>

                <div class="legend-item">
                    <span class="legend-dot dot-pending"></span>
                    Active Holds
                </div>

                <div class="legend-item">
                    <span class="legend-dot dot-cancelled"></span>
                    Cancelled
                </div>

            </div>

        </div>

        <div class="calendar-scroll">

            <div class="calendar-grid">

                <?php

                $weekdays = [
                    'Monday',
                    'Tuesday',
                    'Wednesday',
                    'Thursday',
                    'Friday',
                    'Saturday',
                    'Sunday'
                ];

                foreach ($weekdays as $weekday):

                ?>

                    <div class="weekday">
                        <?php echo e($weekday); ?>
                    </div>

                <?php endforeach; ?>

                <?php foreach ($calendarCells as $day): ?>

                    <?php if ($day === null): ?>

                        <div class="calendar-day empty"></div>

                    <?php else: ?>

                        <?php

                        $dateKey = sprintf(
                            '%04d-%02d-%02d',
                            $year,
                            $month,
                            $day
                        );

                        $isToday = $dateKey === $today;

                        $dayBookings = $calendarBookings[$dateKey] ?? [];

                        $maxVisible = 3;

                        ?>

                        <div class="calendar-day <?php echo $isToday ? 'is-today' : ''; ?>">

                            <div class="day-number">

                                <span><?php echo (int)$day; ?></span>

                                <?php if ($isToday): ?>
                                    <small class="today-indicator">Today</small>
                                <?php endif; ?>

                            </div>

                            <?php if (!empty($dayBookings)): ?>

                                <?php foreach (
                                    array_slice($dayBookings, 0, $maxVisible)
                                    as $booking
                                ): ?>

                                    <?php

                                    $bookingStatus = calendarBookingStatus(
                                        $booking
                                    );

                                    $guestName = calendarGuestName($booking);
                                    $roomName = calendarRoomName($booking);

                                    ?>

                                    <a
                                        href="view.php?id=<?php echo (int)$booking['id']; ?>"
                                        class="booking-item <?php echo e($bookingStatus); ?>"
                                        title="<?php
                                            echo e(
                                                '#' . (int)$booking['id']
                                                . ' - '
                                                . $guestName
                                                . ' - '
                                                . $roomName
                                                . ' - '
                                                . ucfirst($bookingStatus)
                                            );
                                        ?>"
                                    >

                                        <strong>
                                            #<?php echo (int)$booking['id']; ?>
                                            · <?php echo e($guestName); ?>
                                        </strong>

                                        <small>
                                            <?php echo e($roomName); ?>
                                        </small>

                                    </a>

                                <?php endforeach; ?>

                                <?php if (count($dayBookings) > $maxVisible): ?>

                                    <div class="more-bookings">
                                        +<?php
                                            echo count($dayBookings) - $maxVisible;
                                        ?>
                                        more reservations
                                    </div>

                                <?php endif; ?>

                            <?php else: ?>

                                <div class="no-bookings">
                                    No reservations
                                </div>

                            <?php endif; ?>

                        </div>

                    <?php endif; ?>

                <?php endforeach; ?>

            </div>

        </div>

    </section>

    <!-- TODAY'S RESERVATIONS -->

    <section class="today-section">

        <div class="today-header">

            <div class="today-heading">

                <h2>Today's Reservations</h2>

                <p>
                    <?php echo e($todayStart->format('d F Y')); ?>
                    · Reservations overlapping today's date
                </p>

            </div>

            <span class="today-count">
                <?php echo count($todayBookings); ?>
            </span>

        </div>

        <?php if (!empty($todayBookings)): ?>

            <div class="today-list">

                <?php foreach ($todayBookings as $booking): ?>

                    <?php

                    $status = calendarBookingStatus($booking);

                    $guestName = calendarGuestName($booking);
                    $roomName = calendarRoomName($booking);

                    ?>

                    <a
                        href="view.php?id=<?php echo (int)$booking['id']; ?>"
                        class="today-booking"
                    >

                        <div class="today-booking-info">

                            <strong>
                                <?php echo e($guestName); ?>
                            </strong>

                            <small>
                                #HL-<?php echo (int)$booking['id']; ?>
                                ·
                                <?php echo e($roomName); ?>
                            </small>

                        </div>

                        <span class="status-badge <?php echo e($status); ?>">
                            <?php echo e(ucfirst($status)); ?>
                        </span>

                    </a>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="today-empty">

                <i class="fa-regular fa-calendar-check"></i>

                <strong>No reservations for today</strong>

                <span>
                    There are currently no reservations overlapping today's date.
                </span>

            </div>

        <?php endif; ?>

    </section>

</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
