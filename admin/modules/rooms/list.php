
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
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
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
   ROOM STATISTICS
===================================================== */

$totalRooms = 0;
$availableRooms = 0;
$bookedRooms = 0;
$upcomingRooms = 0;

$statsQuery = "
    SELECT
        (SELECT COUNT(*) FROM rooms) AS total_rooms,

        (
            SELECT COUNT(DISTINCT o.room_id)
            FROM orders o
            INNER JOIN rooms r ON r.id = o.room_id
            WHERE LOWER(TRIM(o.booking_status)) = 'confirmed'
              AND o.booking_date <= ?
              AND o.check_out > ?
        ) AS occupied_rooms,

        (
            SELECT COUNT(DISTINCT o.room_id)
            FROM orders o
            INNER JOIN rooms r ON r.id = o.room_id
            WHERE LOWER(TRIM(o.booking_status)) = 'confirmed'
              AND o.booking_date > ?
        ) AS upcoming_rooms
";

$stmt = $conn->prepare($statsQuery);

if (!$stmt) {
    error_log("Room statistics prepare failed: " . $conn->error);
    exit("Unable to load room statistics.");
}

$stmt->bind_param("sss", $today, $today, $today);

if (!$stmt->execute()) {
    error_log("Room statistics execution failed: " . $stmt->error);
    exit("Unable to load room statistics.");
}

$stats = $stmt->get_result()->fetch_assoc();

$totalRooms = (int)($stats['total_rooms'] ?? 0);
$bookedRooms = (int)($stats['occupied_rooms'] ?? 0);
$upcomingRooms = (int)($stats['upcoming_rooms'] ?? 0);

$availableRooms = max(0, $totalRooms - $bookedRooms);

$stmt->close();

/* =====================================================
   FETCH ROOM INVENTORY
===================================================== */

$roomsQuery = "
    SELECT
        r.*,

        CASE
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
    ORDER BY r.id DESC
";

$stmt = $conn->prepare($roomsQuery);

if (!$stmt) {
    error_log("Room inventory prepare failed: " . $conn->error);
    exit("Unable to load room inventory.");
}

$stmt->bind_param("ssss", $today, $today, $today, $today);

if (!$stmt->execute()) {
    error_log("Room inventory execution failed: " . $stmt->error);
    exit("Unable to load room inventory.");
}

$result = $stmt->get_result();

$rooms = [];

while ($row = $result->fetch_assoc()) {
    $rooms[] = $row;
}

$stmt->close();

?>

<?php include(__DIR__ . "/../../includes/header.php"); ?>

<style>

/* =====================================================
   ROOM MANAGEMENT - PREMIUM UI
===================================================== */

.rooms-page {
    width: 100%;
    max-width: 1500px;
    margin: 0 auto;
    color: #252a3a;
}

.rooms-page * {
    box-sizing: border-box;
}

/* HEADER */

.rooms-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    margin-bottom: 25px;
}

.rooms-heading h1 {
    font-size: 25px;
    font-weight: 800;
    letter-spacing: -0.8px;
    color: #20243a;
}

.rooms-heading p {
    color: #9299aa;
    font-size: 12px;
    margin-top: 7px;
}

.add-room-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    padding: 12px 18px;
    background: #6857c8;
    color: #fff;
    text-decoration: none;
    border-radius: 9px;
    font-size: 12px;
    font-weight: 700;
    transition: .2s ease;
    box-shadow: 0 5px 14px rgba(104,87,200,.17);
}

.add-room-btn:hover {
    background: #5544b4;
    transform: translateY(-2px);
    color: #fff;
}

/* FLASH MESSAGES */

.room-alert {
    display: flex;
    align-items: flex-start;
    gap: 11px;
    padding: 14px 17px;
    border-radius: 9px;
    margin-bottom: 20px;
    font-size: 12px;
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

/* STATISTICS */

.room-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 25px;
}

.room-stat {
    background: #fff;
    border: 1px solid #eaebf1;
    border-radius: 12px;
    padding: 19px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    min-width: 0;
    transition: .2s ease;
}

.room-stat:hover {
    border-color: #dcd8f5;
    box-shadow: 0 6px 20px rgba(30,35,70,.045);
    transform: translateY(-2px);
}

.room-stat-label {
    color: #9299aa;
    font-size: 11px;
    font-weight: 600;
    margin-bottom: 9px;
}

.room-stat-value {
    font-size: 26px;
    font-weight: 800;
    color: #252a3a;
    letter-spacing: -1px;
}

.room-stat-note {
    color: #a1a5b3;
    font-size: 10px;
    margin-top: 5px;
}

.room-stat-icon {
    width: 44px;
    height: 44px;
    min-width: 44px;
    border-radius: 11px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 17px;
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

.icon-upcoming {
    background: #eaf2ff;
    color: #3974c6;
}

/* INVENTORY CARD */

.rooms-card {
    background: #fff;
    border: 1px solid #eaebf1;
    border-radius: 13px;
    overflow: hidden;
}

.rooms-card-header {
    padding: 20px 21px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    border-bottom: 1px solid #eff0f4;
}

.rooms-card-title h2 {
    font-size: 14px;
    font-weight: 800;
    color: #292e42;
}

.rooms-card-title p {
    color: #9a9eae;
    font-size: 10px;
    margin-top: 5px;
}

/* SEARCH AND FILTER */

.rooms-controls {
    display: flex;
    align-items: center;
    gap: 9px;
}

.room-search {
    width: 225px;
    position: relative;
}

.room-search i {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: #a0a5b4;
    font-size: 12px;
}

.room-search input {
    width: 100%;
    padding: 10px 12px 10px 34px;
    border: 1px solid #e9eaf0;
    border-radius: 8px;
    outline: none;
    font-family: inherit;
    font-size: 11px;
    background: #fafbfc;
    transition: .2s ease;
}

.room-search input:focus {
    border-color: #8b7ce0;
    background: #fff;
    box-shadow: 0 0 0 3px rgba(104,87,200,.07);
}

.room-filter {
    padding: 10px 12px;
    border: 1px solid #e9eaf0;
    border-radius: 8px;
    background: #fff;
    font-family: inherit;
    font-size: 11px;
    color: #555c70;
    outline: none;
    cursor: pointer;
}

/* TABLE */

.rooms-table-wrapper {
    width: 100%;
    overflow-x: auto;
}

.rooms-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
}

.rooms-table th {
    background: #fafbfc;
    color: #9299aa;
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .6px;
    text-align: left;
    padding: 14px 19px;
    white-space: nowrap;
}

.rooms-table td {
    padding: 15px 19px;
    border-top: 1px solid #f0f1f5;
    font-size: 11px;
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
    width: 54px;
    height: 46px;
    border-radius: 8px;
    object-fit: cover;
    background: #f0f1f5;
    border: 1px solid #ececf1;
}

.room-placeholder {
    width: 54px;
    height: 46px;
    min-width: 54px;
    border-radius: 8px;
    background: #f0edfc;
    color: #7565c9;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 17px;
}

.room-name {
    font-weight: 700;
    font-size: 12px;
    color: #30364b;
}

.room-id {
    font-size: 10px;
    color: #a0a5b4;
    margin-top: 4px;
}

.room-price {
    font-weight: 800;
    color: #30364b;
    white-space: nowrap;
}

/* STATUS BADGES */

.room-status {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 7px 11px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 700;
    white-space: nowrap;
}

.room-status::before {
    content: '';
    width: 6px;
    height: 6px;
    border-radius: 50%;
}

.status-available {
    background: #e8f8ef;
    color: #168453;
}

.status-available::before {
    background: #20a66a;
}

.status-booked {
    background: #fff0e9;
    color: #c66a32;
}

.status-booked::before {
    background: #e58b4e;
}

.status-reserved {
    background: #eaf2ff;
    color: #3974c6;
}

.status-reserved::before {
    background: #4c83d2;
}

.next-booking {
    display: block;
    margin-top: 6px;
    color: #9299aa;
    font-size: 9px;
    white-space: nowrap;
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
    padding: 8px 11px;
    border-radius: 7px;
    font-size: 10px;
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

.delete-room-form {
    margin: 0;
    padding: 0;
    display: inline-flex;
}

/* EMPTY STATES */

.empty-state {
    padding: 55px 20px;
    text-align: center;
    color: #969daf;
}

.empty-state i {
    font-size: 30px;
    color: #c5c8d4;
    margin-bottom: 13px;
}

.empty-state h3 {
    font-size: 14px;
    color: #43495e;
    margin-bottom: 6px;
}

.empty-state p {
    font-size: 11px;
}

.no-results {
    display: none;
    padding: 35px;
    text-align: center;
    color: #9299aa;
    font-size: 12px;
}

/* FOOTER */

.rooms-table-footer {
    padding: 14px 20px;
    border-top: 1px solid #eff0f4;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    color: #9299aa;
    font-size: 10px;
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
            <p>Manage room inventory, pricing, occupancy and upcoming reservations.</p>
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

    <!-- STATISTICS -->

    <div class="room-stats">

        <div class="room-stat">
            <div>
                <div class="room-stat-label">Total Rooms</div>
                <div class="room-stat-value"><?= $totalRooms ?></div>
                <div class="room-stat-note">Registered inventory</div>
            </div>
            <div class="room-stat-icon icon-total">
                <i class="fa-solid fa-bed"></i>
            </div>
        </div>

        <div class="room-stat">
            <div>
                <div class="room-stat-label">Available Today</div>
                <div class="room-stat-value"><?= $availableRooms ?></div>
                <div class="room-stat-note">Not currently occupied</div>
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
                <div class="room-stat-label">Upcoming Reservations</div>
                <div class="room-stat-value"><?= $upcomingRooms ?></div>
                <div class="room-stat-note">Rooms with future bookings</div>
            </div>
            <div class="room-stat-icon icon-upcoming">
                <i class="fa-solid fa-calendar-days"></i>
            </div>
        </div>

    </div>

    <!-- ROOM INVENTORY -->

    <div class="rooms-card">

        <div class="rooms-card-header">

            <div class="rooms-card-title">
                <h2>Room Inventory</h2>
                <p>All registered rooms, current occupancy and upcoming reservations</p>
            </div>

            <div class="rooms-controls">

                <div class="room-search">
                    <i class="fa-solid fa-magnifying-glass"></i>

                    <input
                        type="text"
                        id="roomSearch"
                        placeholder="Search room name or ID..."
                        autocomplete="off"
                    >
                </div>

                <select class="room-filter" id="roomFilter">
                    <option value="all">All Status</option>
                    <option value="available">Available</option>
                    <option value="booked">Occupied</option>
                    <option value="reserved">Reserved</option>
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
                        <th>Room Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody id="roomsTableBody">

                <?php if (count($rooms) > 0): ?>

                    <?php foreach ($rooms as $row): ?>

                        <?php
                        $roomId = (int)$row['id'];
                        $roomName = $row['name'] ?? 'Unnamed Room';
                        $roomPrice = (float)$row['price'];

                        $status = $row['current_status'] ?? 'available';
                        $nextBookingDate = $row['next_booking_date'] ?? null;

                        $imagePath = trim($row['image'] ?? '');
                        $imageUrl = '';

                        if ($imagePath !== '') {

                            if (
                                strpos($imagePath, 'http://') === 0 ||
                                strpos($imagePath, 'https://') === 0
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
                        }
                        ?>

                        <tr
                            class="room-row"
                            data-name="<?= roomEscape(strtolower($roomName)) ?>"
                            data-id="<?= $roomId ?>"
                            data-status="<?= roomEscape($status) ?>"
                        >

                            <td>
                                <div class="room-info">

                                    <?php if ($imageUrl !== ''): ?>

                                        <img
                                            src="<?= roomEscape($imageUrl) ?>"
                                            class="room-image"
                                            alt="<?= roomEscape($roomName) ?>"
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

                            <td>#<?= $roomId ?></td>

                            <td>
                                <span class="room-price">
                                    ₹<?= number_format($roomPrice, 2) ?>
                                </span>
                            </td>

                            <td>

                                <span class="room-status status-<?= roomEscape($status) ?>">
                                    <?= roomEscape($statusLabel) ?>
                                </span>

                                <?php if ($status === 'reserved' && !empty($nextBookingDate)): ?>
                                    <span class="next-booking">
                                        <i class="fa-regular fa-calendar"></i>
                                        Next: <?= date('d M Y', strtotime($nextBookingDate)) ?>
                                    </span>
                                <?php endif; ?>

                            </td>

                            <td>

                                <div class="room-actions">

                                    <a
                                        href="edit.php?id=<?= $roomId ?>"
                                        class="action-btn edit-btn"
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
                                <i class="fa-solid fa-bed"></i>
                                <h3>No Rooms Found</h3>
                                <p>Start by adding your first room to the inventory.</p>
                            </div>
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

            <div class="no-results" id="noResults">
                <i class="fa-solid fa-magnifying-glass"></i>
                No matching rooms found.
            </div>

        </div>

        <div class="rooms-table-footer">

            <span>
                Showing <strong id="visibleRoomCount"><?= count($rooms) ?></strong>
                of <?= $totalRooms ?> rooms
            </span>

            <span>
                <i class="fa-regular fa-calendar"></i>
                Status as of <?= roomEscape($todayDisplay) ?>
            </span>

        </div>

    </div>

</div>

<script>

/* =====================================================
   ROOM SEARCH AND FILTER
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

            const matchesSearch =
                name.includes(searchValue) ||
                id.includes(searchValue);

            const matchesStatus =
                filterValue === 'all' ||
                status === filterValue;

            if (matchesSearch && matchesStatus) {
                row.style.display = '';
                visible++;
            } else {
                row.style.display = 'none';
            }

        });

        visibleCount.textContent = visible;

        if (noResults) {
            noResults.style.display =
                rows.length > 0 && visible === 0 ? 'block' : 'none';
        }

    }

    searchInput.addEventListener('input', filterRooms);
    filterSelect.addEventListener('change', filterRooms);

});

</script>

<?php include(__DIR__ . "/../../includes/footer.php"); ?>
