
<?php
session_start();

require_once '../../includes/auth_check.php';
require_once '../../includes/db.php';

/* =========================================
   HELPERS
========================================= */

function h($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/* =========================================
   SELECTED DATE
========================================= */

$selectedDate = $_GET['date'] ?? date('Y-m-d');

$dateObject = DateTime::createFromFormat('!Y-m-d', $selectedDate);
$dateErrors = DateTime::getLastErrors();

if (
    !$dateObject ||
    $dateObject->format('Y-m-d') !== $selectedDate ||
    ($dateErrors !== false &&
        ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
) {
    $selectedDate = date('Y-m-d');
}

/* =========================================
   FETCH ROOMS AND DATE-BASED BOOKINGS

   Check-in: inclusive
   Check-out: exclusive

   Confirmed bookings block the selected date.
   Pending bookings block it for 15 minutes.
========================================= */

$sql = "
    SELECT
        r.id,
        r.name,
        r.price,
        r.image,
        r.status AS room_status,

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
    die('Unable to prepare room availability query.');
}

$stmt->bind_param('ss', $selectedDate, $selectedDate);
$stmt->execute();

$result = $stmt->get_result();

/* =========================================
   AVAILABILITY COUNTS
========================================= */

$rooms = [];

$totalRooms = 0;
$availableRooms = 0;
$occupiedRooms = 0;
$pendingRooms = 0;
$unavailableRooms = 0;

while ($room = $result->fetch_assoc()) {

    $totalRooms++;

    $bookingStatus = strtolower(trim($room['booking_status'] ?? ''));
    $roomStatus = strtolower(trim($room['room_status'] ?? ''));

    if (!empty($room['booking_id'])) {

        if ($bookingStatus === 'confirmed') {
            $room['availability'] = 'occupied';
            $occupiedRooms++;

        } elseif ($bookingStatus === 'pending') {
            $room['availability'] = 'pending';
            $pendingRooms++;
        }

    } elseif (in_array($roomStatus, ['available', 'booked'], true)) {

        /*
         * "booked" is treated as a legacy booking flag.
         * Actual date availability is determined from orders.
         */

        $room['availability'] = 'available';
        $availableRooms++;

    } else {

        /*
         * Preserve administrative restrictions such as
         * maintenance, inactive or disabled.
         */

        $room['availability'] = 'unavailable';
        $unavailableRooms++;
    }

    $rooms[] = $room;
}

$stmt->close();

$displayDate = date('d M Y', strtotime($selectedDate));

include '../../includes/header.php';
?>

<style>
.availability-page {
    padding: 25px;
    color: #25243a;
}

.availability-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 18px;
    flex-wrap: wrap;
    margin-bottom: 25px;
}

.availability-header h1 {
    font-size: 27px;
    margin: 0 0 7px;
    font-weight: 700;
}

.availability-header p {
    color: #77778a;
    margin: 0;
    font-size: 14px;
}

.date-filter {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
    background: #fff;
    padding: 12px;
    border: 1px solid #e9e8ef;
    border-radius: 12px;
}

.date-filter label {
    font-size: 13px;
    font-weight: 600;
}

.date-filter input {
    border: 1px solid #dddce6;
    border-radius: 8px;
    padding: 9px 11px;
    font-size: 14px;
    color: #333;
}

.date-filter button {
    background: #6254a5;
    border: none;
    color: #fff;
    padding: 10px 17px;
    border-radius: 8px;
    cursor: pointer;
    font-weight: 600;
}

.date-filter button:hover {
    background: #51448f;
}

.availability-stats {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 28px;
}

.availability-stat {
    background: #fff;
    border: 1px solid #eae9f0;
    border-radius: 14px;
    padding: 20px;
    min-width: 0;
}

.stat-label {
    color: #77778a;
    font-size: 13px;
    margin-bottom: 12px;
}

.stat-value {
    font-size: 29px;
    font-weight: 700;
    line-height: 1.2;
}

.stat-total .stat-value { color: #6254a5; }
.stat-available .stat-value { color: #16865b; }
.stat-occupied .stat-value { color: #d97706; }
.stat-pending .stat-value { color: #6254a5; }
.stat-unavailable .stat-value { color: #b54747; }

.rooms-section {
    background: #fff;
    border: 1px solid #eae9f0;
    border-radius: 14px;
    overflow: hidden;
}

.rooms-section-header {
    padding: 20px 22px;
    border-bottom: 1px solid #eeeef2;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}

.rooms-section-header h2 {
    font-size: 18px;
    margin: 0;
}

.rooms-section-header span {
    color: #77778a;
    font-size: 13px;
}

.rooms-grid {
    padding: 20px;
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 18px;
}

.room-card {
    border: 1px solid #e9e8ef;
    border-radius: 12px;
    overflow: hidden;
    background: #fff;
    min-width: 0;
}

.room-card-image {
    height: 155px;
    background: #f1f0f6;
    overflow: hidden;
}

.room-card-image img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.room-card-content {
    padding: 16px;
}

.room-card-top {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 10px;
    margin-bottom: 12px;
}

.room-card h3 {
    margin: 0;
    font-size: 16px;
    font-weight: 700;
}

.room-id {
    font-size: 12px;
    color: #858494;
    margin-top: 5px;
}

.room-price {
    font-weight: 700;
    font-size: 15px;
    margin-bottom: 13px;
}

.status-badge {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
}

.status-available {
    color: #13764e;
    background: #e5f5ed;
}

.status-occupied {
    color: #a65c08;
    background: #fff1dc;
}

.status-pending {
    color: #51448f;
    background: #eeeafb;
}

.status-unavailable {
    color: #a33d3d;
    background: #fdeaea;
}

.booking-info {
    border-top: 1px solid #eeeef2;
    padding-top: 12px;
    margin-top: 12px;
    font-size: 13px;
    color: #666579;
    line-height: 1.7;
}

.booking-info strong {
    color: #343346;
}

.empty-rooms {
    padding: 55px 20px;
    text-align: center;
    color: #77778a;
}

.empty-rooms h3 {
    color: #333;
    margin-bottom: 8px;
}

.availability-legend {
    display: flex;
    gap: 18px;
    flex-wrap: wrap;
    padding: 0 22px 20px;
    font-size: 12px;
    color: #666579;
}

.legend-item {
    display: flex;
    align-items: center;
    gap: 7px;
}

.legend-dot {
    width: 9px;
    height: 9px;
    border-radius: 50%;
}

@media (max-width: 1200px) {
    .availability-stats {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}

@media (max-width: 1100px) {
    .rooms-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 600px) {
    .availability-page {
        padding: 15px;
    }

    .availability-header h1 {
        font-size: 22px;
    }

    .date-filter {
        width: 100%;
    }

    .date-filter input {
        flex: 1;
        min-width: 0;
    }

    .date-filter button {
        width: 100%;
    }

    .availability-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }

    .availability-stat {
        padding: 15px;
    }

    .stat-value {
        font-size: 24px;
    }

    .rooms-grid {
        grid-template-columns: 1fr;
        padding: 13px;
    }

    .rooms-section-header {
        padding: 16px;
    }
}
</style>

<div class="availability-page">

    <div class="availability-header">

        <div>
            <h1>Room Availability</h1>
            <p>Monitor room occupancy and availability across HotelLux.</p>
        </div>

        <form method="GET" class="date-filter">

            <label for="date">Check date</label>

            <input
                type="date"
                id="date"
                name="date"
                value="<?= h($selectedDate) ?>"
                required
            >

            <button type="submit">Check Availability</button>

        </form>

    </div>

    <!-- AVAILABILITY STATISTICS -->

    <div class="availability-stats">

        <div class="availability-stat stat-total">
            <div class="stat-label">Total Rooms</div>
            <div class="stat-value"><?= $totalRooms ?></div>
        </div>

        <div class="availability-stat stat-available">
            <div class="stat-label">Available Rooms</div>
            <div class="stat-value"><?= $availableRooms ?></div>
        </div>

        <div class="availability-stat stat-occupied">
            <div class="stat-label">Occupied Rooms</div>
            <div class="stat-value"><?= $occupiedRooms ?></div>
        </div>

        <div class="availability-stat stat-pending">
            <div class="stat-label">Temporary Holds</div>
            <div class="stat-value"><?= $pendingRooms ?></div>
        </div>

        <div class="availability-stat stat-unavailable">
            <div class="stat-label">Admin Unavailable</div>
            <div class="stat-value"><?= $unavailableRooms ?></div>
        </div>

    </div>

    <!-- ROOM OVERVIEW -->

    <div class="rooms-section">

        <div class="rooms-section-header">
            <h2>Room Overview</h2>
            <span>Availability for <?= h($displayDate) ?></span>
        </div>

        <?php if (count($rooms) > 0): ?>

            <div class="rooms-grid">

                <?php foreach ($rooms as $room): ?>

                    <div class="room-card">

                        <div class="room-card-image">

                            <?php if (!empty($room['image'])): ?>

                                <img
                                    src="/hotel-booking/<?= h(ltrim($room['image'], '/')) ?>"
                                    alt="<?= h($room['name']) ?>"
                                    onerror="this.style.display='none';"
                                >

                            <?php endif; ?>

                        </div>

                        <div class="room-card-content">

                            <div class="room-card-top">

                                <div>
                                    <h3><?= h($room['name']) ?></h3>

                                    <div class="room-id">
                                        Room ID: #<?= (int)$room['id'] ?>
                                    </div>
                                </div>

                                <?php if ($room['availability'] === 'occupied'): ?>

                                    <span class="status-badge status-occupied">
                                        Occupied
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
                                        <?= h(ucwords($room['room_status'])) ?>
                                    </span>

                                <?php endif; ?>

                            </div>

                            <div class="room-price">
                                ₹<?= number_format((float)$room['price'], 2) ?> / night
                            </div>

                            <?php if (
                                $room['availability'] === 'occupied' ||
                                $room['availability'] === 'pending'
                            ): ?>

                                <div class="booking-info">

                                    <strong>Guest:</strong>
                                    <?= h($room['user_name'] ?? 'N/A') ?>
                                    <br>

                                    <strong>Booking ID:</strong>
                                    #<?= (int)$room['booking_id'] ?>
                                    <br>

                                    <strong>Booking Status:</strong>
                                    <?= h(ucwords($room['booking_status'])) ?>
                                    <br>

                                    <strong>Check-in:</strong>
                                    <?= date('d M Y', strtotime($room['booking_date'])) ?>
                                    <br>

                                    <strong>Check-out:</strong>
                                    <?= date('d M Y', strtotime($room['check_out'])) ?>
                                    <br>

                                    <strong>Email:</strong>
                                    <?= h($room['email'] ?? 'N/A') ?>

                                </div>

                            <?php elseif ($room['availability'] === 'unavailable'): ?>

                                <div class="booking-info">
                                    This room is currently marked as
                                    <?= h($room['room_status']) ?>
                                    in the room management records.
                                </div>

                            <?php else: ?>

                                <div class="booking-info">
                                    No confirmed reservation or active
                                    temporary hold covers this date.
                                    This room is available.
                                </div>

                            <?php endif; ?>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

            <!-- LEGEND -->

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
                    <span class="legend-dot" style="background:#6254a5;"></span>
                    Temporary hold
                </div>

                <div class="legend-item">
                    <span class="legend-dot" style="background:#b54747;"></span>
                    Admin unavailable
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

<?php
include '../../includes/footer.php';
?>
