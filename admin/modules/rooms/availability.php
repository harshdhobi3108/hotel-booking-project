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

function hotelLuxAvailabilityEscape($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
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

/* =========================================
   FETCH ROOMS, BOOKINGS AND MAINTENANCE

   Check-in: inclusive
   Check-out: exclusive

   Confirmed bookings:
   Block the selected date.

   Pending bookings:
   Temporary hold for 15 minutes.

   Maintenance:
   Blocks the selected date when its scheduled
   period overlaps that date. Property-wide
   maintenance (room_id IS NULL) blocks all rooms.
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

/*
 * Two parameters for maintenance date range,
 * two parameters for booking date range.
 */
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

while ($room = $result->fetch_assoc()) {

    $totalRooms++;

    $bookingStatus = strtolower(trim($room['booking_status'] ?? ''));
    $roomStatus = strtolower(trim($room['room_status'] ?? ''));
    $maintenanceBlocked = (int)($room['maintenance_blocked'] ?? 0) === 1;

    /*
     * Priority:
     * 1. Administrative room restriction
     * 2. Scheduled maintenance
     * 3. Confirmed booking
     * 4. Pending hold
     * 5. Available
     */

    if (!in_array($roomStatus, ['available', 'booked'], true)) {

        $room['availability'] = 'unavailable';
        $unavailableRooms++;

    } elseif ($maintenanceBlocked) {

        $room['availability'] = 'maintenance';
        $unavailableRooms++;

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

    $rooms[] = $room;
}

$stmt->close();

?>

<?php include __DIR__ . '/../../includes/header.php'; ?>

<style>
.availability-page {
    padding: 28px;
    color: #25243a;
    max-width: 1600px;
    margin: 0 auto;
}

.availability-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    flex-wrap: wrap;
    margin-bottom: 25px;
}

.availability-heading h1 {
    font-size: 27px;
    font-weight: 750;
    letter-spacing: -0.6px;
    margin: 0 0 7px;
    color: #25243a;
}

.availability-heading p {
    color: #858395;
    font-size: 14px;
    margin: 0;
}

.date-filter {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
    padding: 12px;
    background: #fff;
    border: 1px solid #e9e7f0;
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(35, 30, 70, 0.035);
}

.date-filter label {
    font-size: 13px;
    font-weight: 650;
    color: #55536b;
}

.date-filter input {
    border: 1px solid #dedce8;
    border-radius: 8px;
    padding: 10px 11px;
    font-size: 13px;
    color: #333147;
    background: #fff;
    outline: none;
}

.date-filter input:focus {
    border-color: #6254a5;
    box-shadow: 0 0 0 3px rgba(98, 84, 165, 0.10);
}

.date-filter button {
    background: #6254a5;
    border: 1px solid #6254a5;
    color: #fff;
    padding: 10px 17px;
    border-radius: 8px;
    cursor: pointer;
    font-size: 13px;
    font-weight: 650;
    transition: 0.2s ease;
}

.date-filter button:hover {
    background: #51448f;
    border-color: #51448f;
}

.availability-stats {
    display: grid;
    grid-template-columns: repeat(6, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 26px;
}

.availability-stat {
    background: #fff;
    border: 1px solid #eae8f0;
    border-radius: 13px;
    padding: 18px;
    min-width: 0;
    overflow: hidden;
    box-shadow: 0 3px 12px rgba(35, 30, 70, 0.025);
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}

.availability-stat:hover {
    transform: translateY(-2px);
    box-shadow: 0 7px 20px rgba(35, 30, 70, 0.07);
}

.stat-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 14px;
}

.stat-label {
    color: #77758a;
    font-size: 11px;
    font-weight: 650;
}

.stat-icon {
    width: 31px;
    height: 31px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 9px;
    font-size: 15px;
    font-weight: 700;
    flex-shrink: 0;
}

.stat-value {
    font-size: 28px;
    font-weight: 750;
    line-height: 1.1;
    letter-spacing: -0.8px;
    color: #28263d;
}

.stat-description {
    font-size: 10px;
    color: #9997a7;
    margin-top: 8px;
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
    color: #c47713;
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
.stat-occupied .stat-value { color: #c47713; }
.stat-reserved .stat-value { color: #315caa; }
.stat-pending .stat-value { color: #6254a5; }
.stat-unavailable .stat-value { color: #b54747; }

.rooms-section {
    background: #fff;
    border: 1px solid #e9e7ef;
    border-radius: 14px;
    overflow: hidden;
    box-shadow: 0 3px 14px rgba(35, 30, 70, 0.035);
}

.rooms-section-header {
    padding: 21px 23px;
    border-bottom: 1px solid #eeedf2;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 14px;
    flex-wrap: wrap;
}

.rooms-section-title h2 {
    font-size: 17px;
    font-weight: 750;
    color: #29273e;
    margin: 0 0 5px;
}

.rooms-section-title p {
    font-size: 12px;
    color: #9290a0;
    margin: 0;
}

.rooms-section-date {
    background: #f5f3fa;
    color: #6254a5;
    border: 1px solid #ebe7f5;
    padding: 8px 12px;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 650;
}

.rooms-grid {
    padding: 21px;
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 18px;
}

.room-card {
    border: 1px solid #e9e7ef;
    border-radius: 12px;
    overflow: hidden;
    background: #fff;
    min-width: 0;
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}

.room-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 8px 22px rgba(35, 30, 70, 0.075);
}

.room-card-image {
    height: 165px;
    background: #f1f0f6;
    overflow: hidden;
    position: relative;
}

.room-card-image img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
    transition: transform 0.35s ease;
}

.room-card:hover .room-card-image img {
    transform: scale(1.04);
}

.room-image-placeholder {
    height: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #aaa6bd;
    font-size: 13px;
    background: linear-gradient(135deg, #f4f2f9, #ebe8f3);
}

.room-card-content {
    padding: 17px;
}

.room-card-top {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 10px;
    margin-bottom: 14px;
}

.room-card h3 {
    margin: 0;
    font-size: 15px;
    font-weight: 750;
    color: #302e43;
    line-height: 1.4;
}

.room-id {
    font-size: 11px;
    color: #9997a7;
    margin-top: 5px;
}

.status-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 9px;
    border-radius: 6px;
    font-size: 10px;
    font-weight: 750;
    white-space: nowrap;
    letter-spacing: 0.1px;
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
    font-size: 17px;
    font-weight: 750;
    color: #6254a5;
    margin-bottom: 13px;
}

.room-price small {
    font-size: 11px;
    color: #9290a0;
    font-weight: 500;
}

.booking-info {
    border-top: 1px solid #eeedf2;
    padding-top: 13px;
    margin-top: 12px;
    font-size: 12px;
    color: #77758a;
    line-height: 1.9;
    overflow-wrap: anywhere;
}

.booking-info strong {
    color: #3c3a50;
    font-weight: 650;
}

.booking-info .booking-info-heading {
    display: block;
    font-size: 11px;
    font-weight: 750;
    color: #6254a5;
    margin-bottom: 7px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.booking-info-row {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    border-bottom: 1px dashed #efedf3;
    padding: 3px 0;
}

.booking-info-row:last-child {
    border-bottom: none;
}

.booking-info-row span:last-child {
    text-align: right;
    color: #454358;
    font-weight: 550;
}

.booking-info-note {
    color: #16865b;
    font-size: 12px;
    line-height: 1.6;
    background: #eff8f3;
    border-radius: 8px;
    padding: 10px;
    margin-top: 12px;
}

.booking-info-warning {
    color: #a33d3d;
    font-size: 12px;
    line-height: 1.6;
    background: #fff3f3;
    border-radius: 8px;
    padding: 10px;
    margin-top: 12px;
}

.booking-info-maintenance {
    color: #9a4d13;
    font-size: 12px;
    line-height: 1.6;
    background: #fff6eb;
    border: 1px solid #f6dfc3;
    border-radius: 8px;
    padding: 10px;
    margin-top: 12px;
}

.empty-rooms {
    padding: 65px 20px;
    text-align: center;
    color: #858395;
}

.empty-rooms h3 {
    color: #343247;
    font-size: 17px;
    margin: 0 0 8px;
}

.empty-rooms p {
    font-size: 13px;
    margin: 0;
}

.availability-legend {
    display: flex;
    gap: 20px;
    flex-wrap: wrap;
    padding: 0 23px 21px;
    font-size: 11px;
    color: #77758a;
}

.legend-item {
    display: flex;
    align-items: center;
    gap: 7px;
}

.legend-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
}

@media (max-width: 1400px) {
    .availability-stats {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}

@media (max-width: 1250px) {
    .rooms-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 760px) {
    .availability-page {
        padding: 18px;
    }

    .availability-header {
        align-items: flex-start;
    }

    .availability-heading h1 {
        font-size: 23px;
    }

    .availability-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 11px;
    }

    .availability-stat {
        padding: 15px;
    }

    .stat-value {
        font-size: 25px;
    }

    .rooms-grid {
        padding: 14px;
        gap: 13px;
    }
}

@media (max-width: 560px) {
    .availability-page {
        padding: 14px;
    }

    .date-filter {
        width: 100%;
    }

    .date-filter label,
    .date-filter input,
    .date-filter button {
        width: 100%;
    }

    .availability-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .rooms-grid {
        grid-template-columns: 1fr;
    }

    .rooms-section-header {
        padding: 17px;
    }

    .availability-legend {
        padding: 0 17px 17px;
        gap: 12px;
    }
}
</style>

<div class="availability-page">

    <div class="availability-header">

        <div class="availability-heading">
            <h1>Room Availability</h1>
            <p>Monitor room occupancy, reservations, temporary holds, maintenance and administrative restrictions.</p>
        </div>

        <form method="GET" class="date-filter">
            <label for="date">Check availability for</label>

            <input
                type="date"
                id="date"
                name="date"
                value="<?= hotelLuxAvailabilityEscape($selectedDate) ?>"
                required
            >

            <button type="submit">Check Availability</button>
        </form>

    </div>

    <div class="availability-stats">

        <div class="availability-stat stat-total">
            <div class="stat-top">
                <div class="stat-label">Total Rooms</div>
                <div class="stat-icon">#</div>
            </div>
            <div class="stat-value"><?= (int)$totalRooms ?></div>
            <div class="stat-description">Registered room inventory</div>
        </div>

        <div class="availability-stat stat-available">
            <div class="stat-top">
                <div class="stat-label">Available Rooms</div>
                <div class="stat-icon">✓</div>
            </div>
            <div class="stat-value"><?= (int)$availableRooms ?></div>
            <div class="stat-description">Free on the selected date</div>
        </div>

        <div class="availability-stat stat-occupied">
            <div class="stat-top">
                <div class="stat-label">Occupied Rooms</div>
                <div class="stat-icon">●</div>
            </div>
            <div class="stat-value"><?= (int)$occupiedRooms ?></div>
            <div class="stat-description">Confirmed stays for past or current dates</div>
        </div>

        <div class="availability-stat stat-reserved">
            <div class="stat-top">
                <div class="stat-label">Reserved Rooms</div>
                <div class="stat-icon">◆</div>
            </div>
            <div class="stat-value"><?= (int)$reservedRooms ?></div>
            <div class="stat-description">Confirmed future reservations</div>
        </div>

        <div class="availability-stat stat-pending">
            <div class="stat-top">
                <div class="stat-label">Temporary Holds</div>
                <div class="stat-icon">◷</div>
            </div>
            <div class="stat-value"><?= (int)$pendingRooms ?></div>
            <div class="stat-description">Pending bookings within 15 minutes</div>
        </div>

        <div class="availability-stat stat-unavailable">
            <div class="stat-top">
                <div class="stat-label">Unavailable</div>
                <div class="stat-icon">!</div>
            </div>
            <div class="stat-value"><?= (int)$unavailableRooms ?></div>
            <div class="stat-description">Maintenance or restricted rooms</div>
        </div>

    </div>

    <div class="rooms-section">

        <div class="rooms-section-header">
            <div class="rooms-section-title">
                <h2>Room Overview</h2>
                <p>Room-by-room availability for the selected date</p>
            </div>

            <div class="rooms-section-date">
                <?= hotelLuxAvailabilityEscape($displayDate) ?>
            </div>
        </div>

        <?php if (!empty($rooms)): ?>

            <div class="rooms-grid">

                <?php foreach ($rooms as $room): ?>

                    <div class="room-card">

                        <div class="room-card-image">

                            <?php if (!empty($room['image'])): ?>

                                <img
                                    src="/hotel-booking/<?= hotelLuxAvailabilityEscape(ltrim($room['image'], '/')) ?>"
                                    alt="<?= hotelLuxAvailabilityEscape($room['name']) ?>"
                                    onerror="this.parentElement.innerHTML='<div class=\'room-image-placeholder\'>Room image unavailable</div>';"
                                >

                            <?php else: ?>

                                <div class="room-image-placeholder">
                                    No room image available
                                </div>

                            <?php endif; ?>

                        </div>

                        <div class="room-card-content">

                            <div class="room-card-top">

                                <div>
                                    <h3><?= hotelLuxAvailabilityEscape($room['name']) ?></h3>
                                    <div class="room-id">Room ID: #<?= (int)$room['id'] ?></div>
                                </div>

                                <?php if ($room['availability'] === 'maintenance'): ?>

                                    <span class="status-badge status-maintenance">
                                        Under Maintenance
                                    </span>

                                <?php elseif ($room['availability'] === 'occupied'): ?>

                                    <span class="status-badge status-occupied">
                                        Occupied
                                    </span>

                                <?php elseif ($room['availability'] === 'reserved'): ?>

                                    <span class="status-badge status-reserved">
                                        Reserved
                                    </span>

                                <?php elseif ($room['availability'] === 'pending'): ?>

                                    <span class="status-badge status-pending">
                                        Temporary Hold
                                    </span>

                                <?php elseif ($room['availability'] === 'available'): ?>

                                    <span class="status-badge status-available">
                                        Available
                                    </span>

                                <?php else: ?>

                                    <span class="status-badge status-unavailable">
                                        <?= hotelLuxAvailabilityEscape(
                                            $room['room_status'] !== ''
                                                ? ucwords($room['room_status'])
                                                : 'Unavailable'
                                        ) ?>
                                    </span>

                                <?php endif; ?>

                            </div>

                            <div class="room-price">
                                ₹<?= number_format((float)$room['price'], 2) ?>
                                <small>/ night</small>
                            </div>

                            <?php if ($room['availability'] === 'maintenance'): ?>

                                <div class="booking-info-maintenance">
                                    This room is blocked due to scheduled maintenance
                                    covering <strong><?= hotelLuxAvailabilityEscape($displayDate) ?></strong>.
                                    It is excluded from available room counts.
                                </div>

                            <?php elseif (
                                in_array(
                                    $room['availability'],
                                    ['occupied', 'reserved', 'pending'],
                                    true
                                )
                            ): ?>

                                <div class="booking-info">

                                    <span class="booking-info-heading">
                                        Booking Information
                                    </span>

                                    <div class="booking-info-row">
                                        <strong>Guest</strong>
                                        <span><?= hotelLuxAvailabilityEscape($room['user_name'] ?? 'N/A') ?></span>
                                    </div>

                                    <div class="booking-info-row">
                                        <strong>Booking ID</strong>
                                        <span>#<?= (int)$room['booking_id'] ?></span>
                                    </div>

                                    <div class="booking-info-row">
                                        <strong>Status</strong>
                                        <span><?= hotelLuxAvailabilityEscape(ucwords($room['booking_status'])) ?></span>
                                    </div>

                                    <div class="booking-info-row">
                                        <strong>Check-in</strong>
                                        <span><?= hotelLuxAvailabilityEscape(date('d M Y', strtotime($room['booking_date']))) ?></span>
                                    </div>

                                    <div class="booking-info-row">
                                        <strong>Check-out</strong>
                                        <span><?= hotelLuxAvailabilityEscape(date('d M Y', strtotime($room['check_out']))) ?></span>
                                    </div>

                                    <div class="booking-info-row">
                                        <strong>Email</strong>
                                        <span><?= hotelLuxAvailabilityEscape($room['email'] ?? 'N/A') ?></span>
                                    </div>

                                </div>

                            <?php elseif ($room['availability'] === 'unavailable'): ?>

                                <div class="booking-info-warning">
                                    This room is administratively marked as
                                    <strong><?= hotelLuxAvailabilityEscape($room['room_status'] ?: 'unavailable') ?></strong>.
                                    It is excluded from available room counts.
                                </div>

                            <?php else: ?>

                                <div class="booking-info-note">
                                    No confirmed booking or active temporary hold covers this date. This room is available.
                                </div>

                            <?php endif; ?>

                        </div>

                    </div>

                <?php endforeach; ?>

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
                    Under Maintenance
                </div>

                <div class="legend-item">
                    <span class="legend-dot" style="background:#b54747;"></span>
                    Admin Unavailable
                </div>

            </div>

        <?php else: ?>

            <div class="empty-rooms">
                <h3>No Rooms Found</h3>
                <p>Add rooms to your HotelLux database to view availability.</p>
            </div>

        <?php endif; ?>

    </div>

</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>