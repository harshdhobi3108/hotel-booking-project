
<?php
require_once("includes/auth_check.php");
require_once("includes/db.php");

/* =========================================
   HELPERS
========================================= */

function dashValue($conn, $sql, $field = 'total') {
    $result = $conn->query($sql);

    if (!$result) {
        return 0;
    }

    $data = $result->fetch_assoc();
    return $data[$field] ?? 0;
}

function money($value) {
    return '₹' . number_format((float)$value, 2);
}

/* =========================================
   CORE METRICS
========================================= */

$users = (int) dashValue($conn,
    "SELECT COUNT(*) AS total FROM users"
);

$totalRooms = (int) dashValue($conn,
    "SELECT COUNT(*) AS total FROM rooms"
);

$availableRooms = (int) dashValue($conn,
    "SELECT COUNT(*) AS total FROM rooms WHERE status='available'"
);

$totalBookings = (int) dashValue($conn,
    "SELECT COUNT(*) AS total FROM orders"
);

$confirmedBookings = (int) dashValue($conn,
    "SELECT COUNT(*) AS total FROM orders WHERE booking_status='confirmed'"
);

$pendingBookings = (int) dashValue($conn,
    "SELECT COUNT(*) AS total FROM orders WHERE booking_status='pending'"
);

$cancelledBookings = (int) dashValue($conn,
    "SELECT COUNT(*) AS total FROM orders WHERE booking_status='cancelled'"
);

$totalRevenue = (float) dashValue($conn,
    "SELECT COALESCE(SUM(amount),0) AS total
     FROM payments WHERE payment_status='paid'"
);

$todayRevenue = (float) dashValue($conn,
    "SELECT COALESCE(SUM(amount),0) AS total
     FROM payments
     WHERE payment_status='paid'
     AND DATE(created_at)=CURDATE()"
);

$monthRevenue = (float) dashValue($conn,
    "SELECT COALESCE(SUM(amount),0) AS total
     FROM payments
     WHERE payment_status='paid'
     AND YEAR(created_at)=YEAR(CURDATE())
     AND MONTH(created_at)=MONTH(CURDATE())"
);

$successfulPayments = (int) dashValue($conn,
    "SELECT COUNT(*) AS total
     FROM payments WHERE payment_status='paid'"
);

/* =========================================
   REVENUE CHART - LAST 7 DAYS
========================================= */

$revenueLabels = [];
$revenueValues = [];

for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));

    $revenueLabels[] = date('D', strtotime($date));
    $revenueValues[$date] = 0;
}

$chartStart = date('Y-m-d', strtotime('-6 days'));

$chartQuery = $conn->query("
    SELECT DATE(created_at) AS payment_date,
           SUM(amount) AS daily_revenue
    FROM payments
    WHERE payment_status='paid'
      AND DATE(created_at) >= '$chartStart'
      AND DATE(created_at) <= CURDATE()
    GROUP BY DATE(created_at)
    ORDER BY payment_date ASC
");

if ($chartQuery) {
    while ($chartRow = $chartQuery->fetch_assoc()) {
        $date = $chartRow['payment_date'];

        if (isset($revenueValues[$date])) {
            $revenueValues[$date] = (float)$chartRow['daily_revenue'];
        }
    }
}

$revenueChartValues = array_values($revenueValues);

/* =========================================
   RECENT BOOKINGS
========================================= */

$recent = $conn->query("
    SELECT
        o.id,
        o.user_name,
        o.email,
        o.booking_date,
        o.check_out,
        o.amount,
        o.booking_status,
        r.name AS room_name
    FROM orders o
    LEFT JOIN rooms r ON o.room_id = r.id
    ORDER BY o.id DESC
    LIMIT 6
");

/* =========================================
   STATUS PERCENTAGES
========================================= */

$confirmedPercent = $totalBookings > 0
    ? round(($confirmedBookings / $totalBookings) * 100)
    : 0;

$pendingPercent = $totalBookings > 0
    ? round(($pendingBookings / $totalBookings) * 100)
    : 0;

$cancelledPercent = $totalBookings > 0
    ? round(($cancelledBookings / $totalBookings) * 100)
    : 0;

$roomAvailabilityPercent = $totalRooms > 0
    ? round(($availableRooms / $totalRooms) * 100)
    : 0;

$hour = (int)date('H');

$greeting = $hour < 12
    ? 'Good morning'
    : ($hour < 17 ? 'Good afternoon' : 'Good evening');

?>

<?php include("includes/header.php"); ?>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>
/* =========================================
   HOTEL LUX - ADMIN DASHBOARD
========================================= */

.dashboard {
    --primary: #51439a;
    --primary-soft: #f1effb;
    --ink: #20243a;
    --muted: #858ba0;
    --border: #e9eaf0;
    --surface: #ffffff;
    --page: #f7f7fa;
    --success: #16845d;
    --warning: #b7791f;
    --danger: #c34f58;

    color: var(--ink);
    width: 100%;
    max-width: 1600px;
    margin: 0 auto;
    padding: 8px 0 35px;
    font-family: inherit;
}

.dashboard * {
    box-sizing: border-box;
}

.dashboard a {
    text-decoration: none;
}

/* HEADER */

.dash-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    margin-bottom: 28px;
}

.dash-eyebrow {
    color: var(--primary);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.5px;
    text-transform: uppercase;
    margin-bottom: 9px;
}

.dash-heading {
    font-size: 25px;
    line-height: 1.25;
    font-weight: 750;
    letter-spacing: -.7px;
    color: var(--ink);
    margin: 0;
}

.dash-description {
    font-size: 13px;
    color: var(--muted);
    margin-top: 7px;
}

.dash-date {
    display: flex;
    align-items: center;
    gap: 10px;
    border: 1px solid var(--border);
    background: #fff;
    padding: 11px 14px;
    border-radius: 9px;
    color: #596077;
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}

/* KPI GRID */

.kpi-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 20px;
}

.kpi {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 11px;
    padding: 19px 20px;
    min-width: 0;
    transition: border-color .2s, transform .2s;
}

.kpi:hover {
    border-color: #cfc9eb;
    transform: translateY(-2px);
}

.kpi-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.kpi-label {
    color: var(--muted);
    font-size: 12px;
    font-weight: 600;
}

.kpi-icon {
    width: 34px;
    height: 34px;
    display: flex;
    justify-content: center;
    align-items: center;
    background: var(--primary-soft);
    color: var(--primary);
    border-radius: 9px;
    font-size: 14px;
}

.kpi-number {
    font-size: 27px;
    line-height: 1.3;
    font-weight: 750;
    letter-spacing: -.8px;
    color: var(--ink);
    margin-top: 13px;
    overflow-wrap: anywhere;
}

.kpi-meta {
    margin-top: 5px;
    color: #9a9eae;
    font-size: 11px;
}

/* GENERAL PANEL */

.dash-panel {
    background: #fff;
    border: 1px solid var(--border);
    border-radius: 11px;
    padding: 20px;
    min-width: 0;
}

.panel-heading {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 15px;
    margin-bottom: 20px;
}

.panel-title {
    font-size: 14px;
    font-weight: 750;
    color: var(--ink);
    margin: 0;
}

.panel-caption {
    font-size: 11px;
    color: #999eae;
    margin-top: 5px;
}

.panel-link {
    color: var(--primary);
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
}

/* ANALYTICS GRID */

.analytics-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.55fr) minmax(280px, .8fr);
    gap: 16px;
    margin-bottom: 20px;
}

/* REVENUE */

.revenue-total {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 15px;
    margin-bottom: 20px;
}

.revenue-label {
    font-size: 11px;
    color: var(--muted);
}

.revenue-amount {
    font-size: 28px;
    font-weight: 750;
    letter-spacing: -.8px;
    margin-top: 5px;
    color: var(--ink);
    overflow-wrap: anywhere;
}

.revenue-chip {
    background: #edf7f1;
    color: var(--success);
    border-radius: 6px;
    padding: 7px 9px;
    font-size: 10px;
    font-weight: 700;
    white-space: nowrap;
}

.chart-container {
    position: relative;
    height: 205px;
    width: 100%;
}

/* STATUS */

.status-row {
    margin-bottom: 20px;
}

.status-row:last-child {
    margin-bottom: 0;
}

.status-info {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-bottom: 8px;
    font-size: 11px;
}

.status-info span:first-child {
    color: #697186;
    font-weight: 600;
}

.status-info strong {
    color: var(--ink);
    font-size: 11px;
}

.status-track {
    height: 7px;
    background: #f0f1f5;
    border-radius: 20px;
    overflow: hidden;
}

.status-bar {
    height: 100%;
    border-radius: 20px;
}

.bar-confirmed { background: #319a75; }
.bar-pending { background: #d8a34c; }
.bar-cancelled { background: #cf646b; }
.bar-rooms { background: #7668b8; }

.status-divider {
    border: 0;
    border-top: 1px solid var(--border);
    margin: 19px 0;
}

.availability-line {
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 11px;
    color: #737b8f;
}

.availability-line strong {
    color: var(--ink);
}

/* REVENUE SUMMARY */

.revenue-summary {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
    margin-top: 17px;
}

.summary-item {
    background: #fafafd;
    border: 1px solid #f0f0f5;
    border-radius: 8px;
    padding: 12px;
}

.summary-item span {
    display: block;
    font-size: 10px;
    color: var(--muted);
}

.summary-item strong {
    display: block;
    font-size: 15px;
    color: var(--ink);
    margin-top: 6px;
    overflow-wrap: anywhere;
}

/* QUICK LINKS */

.quick-links {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 20px;
}

.quick-link {
    display: flex;
    align-items: center;
    gap: 9px;
    background: #fff;
    border: 1px solid var(--border);
    padding: 11px 14px;
    border-radius: 8px;
    color: #535b71 !important;
    font-size: 11px;
    font-weight: 700;
    transition: .2s;
}

.quick-link i {
    color: var(--primary);
}

.quick-link:hover {
    border-color: #cfc9eb;
    background: #fbfaff;
}

/* TABLE */

.table-scroll {
    width: 100%;
    overflow-x: auto;
}

.booking-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 690px;
}

.booking-table th {
    padding: 12px 11px;
    background: #fafafd;
    color: #9297a7;
    text-align: left;
    font-size: 10px;
    font-weight: 750;
    letter-spacing: .55px;
    text-transform: uppercase;
    white-space: nowrap;
    border-bottom: 1px solid var(--border);
}

.booking-table td {
    padding: 14px 11px;
    font-size: 11px;
    color: #626a7d;
    border-bottom: 1px solid #f0f1f5;
    white-space: nowrap;
}

.booking-table tbody tr:last-child td {
    border-bottom: 0;
}

.booking-table tbody tr:hover {
    background: #fcfbff;
}

.booking-code {
    color: var(--primary);
    font-weight: 750;
}

.guest-primary {
    color: #30374d;
    font-weight: 700;
    font-size: 11px;
}

.guest-secondary {
    color: #a0a4b2;
    font-size: 10px;
    margin-top: 4px;
}

.booking-status {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 10px;
    font-weight: 700;
    text-transform: capitalize;
}

.booking-status:before {
    content: "";
    height: 6px;
    width: 6px;
    border-radius: 50%;
    background: currentColor;
}

.confirmed { color: #16845d; }
.pending { color: #b7791f; }
.cancelled { color: #c34f58; }
.other-status { color: #81889a; }

.table-action {
    color: var(--primary);
    font-size: 10px;
    font-weight: 750;
}

.empty-message {
    padding: 35px !important;
    text-align: center;
    color: #9a9eae !important;
}

/* RESPONSIVE */

@media (max-width: 1100px) {
    .analytics-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 760px) {
    .kpi-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .dash-header {
        align-items: flex-start;
        flex-direction: column;
    }

    .dash-date {
        width: 100%;
    }
}

@media (max-width: 480px) {
    .dashboard {
        padding-top: 4px;
    }

    .dash-heading {
        font-size: 22px;
    }

    .kpi-grid {
        gap: 9px;
    }

    .kpi {
        padding: 13px;
        border-radius: 9px;
    }

    .kpi-number {
        font-size: 21px;
    }

    .kpi-label {
        font-size: 10px;
    }

    .kpi-icon {
        width: 29px;
        height: 29px;
        font-size: 12px;
    }

    .dash-panel {
        padding: 15px;
    }

    .revenue-amount {
        font-size: 24px;
    }

    .quick-links {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .quick-link {
        padding: 11px 9px;
        font-size: 10px;
    }

    .chart-container {
        height: 175px;
    }
}

@media (max-width: 340px) {
    .kpi-grid {
        grid-template-columns: 1fr;
    }
}
</style>

<div class="dashboard">

    <!-- HEADER -->
    <div class="dash-header">
        <div>
            <div class="dash-eyebrow">HotelLux / Overview</div>

            <h1 class="dash-heading">
                <?= htmlspecialchars($greeting) ?>, Admin
            </h1>

            <div class="dash-description">
                Monitor your hotel's performance and daily operations.
            </div>
        </div>

        <div class="dash-date">
            <i class="fa-regular fa-calendar"></i>
            <?= date('d F Y') ?>
        </div>
    </div>

    <!-- KPI CARDS -->
    <div class="kpi-grid">

        <div class="kpi">
            <div class="kpi-top">
                <span class="kpi-label">Total Customers</span>
                <div class="kpi-icon"><i class="fa-solid fa-users"></i></div>
            </div>
            <div class="kpi-number"><?= number_format($users) ?></div>
            <div class="kpi-meta">Registered guest accounts</div>
        </div>

        <div class="kpi">
            <div class="kpi-top">
                <span class="kpi-label">Room Inventory</span>
                <div class="kpi-icon"><i class="fa-solid fa-bed"></i></div>
            </div>
            <div class="kpi-number"><?= number_format($totalRooms) ?></div>
            <div class="kpi-meta"><?= number_format($availableRooms) ?> marked available</div>
        </div>

        <div class="kpi">
            <div class="kpi-top">
                <span class="kpi-label">Total Reservations</span>
                <div class="kpi-icon"><i class="fa-solid fa-calendar-check"></i></div>
            </div>
            <div class="kpi-number"><?= number_format($totalBookings) ?></div>
            <div class="kpi-meta">All-time booking records</div>
        </div>

        <div class="kpi">
            <div class="kpi-top">
                <span class="kpi-label">Confirmed Reservations</span>
                <div class="kpi-icon"><i class="fa-solid fa-circle-check"></i></div>
            </div>
            <div class="kpi-number"><?= number_format($confirmedBookings) ?></div>
            <div class="kpi-meta"><?= $confirmedPercent ?>% of all reservations</div>
        </div>

        <div class="kpi">
            <div class="kpi-top">
                <span class="kpi-label">Cancelled Reservations</span>
                <div class="kpi-icon"><i class="fa-solid fa-ban"></i></div>
            </div>
            <div class="kpi-number"><?= number_format($cancelledBookings) ?></div>
            <div class="kpi-meta"><?= $cancelledPercent ?>% of all reservations</div>
        </div>

        <div class="kpi">
            <div class="kpi-top">
                <span class="kpi-label">Total Collected Revenue</span>
                <div class="kpi-icon"><i class="fa-solid fa-indian-rupee-sign"></i></div>
            </div>
            <div class="kpi-number"><?= money($totalRevenue) ?></div>
            <div class="kpi-meta"><?= number_format($successfulPayments) ?> successful payments</div>
        </div>

    </div>

    <!-- ANALYTICS -->
    <div class="analytics-grid">

        <!-- REVENUE ANALYTICS -->
        <section class="dash-panel">

            <div class="panel-heading">
                <div>
                    <h3 class="panel-title">Revenue Analytics</h3>
                    <div class="panel-caption">
                        Successful payments over the last 7 days
                    </div>
                </div>

                <span class="revenue-chip">Payment data</span>
            </div>

            <div class="revenue-total">
                <div>
                    <div class="revenue-label">Lifetime collected revenue</div>
                    <div class="revenue-amount"><?= money($totalRevenue) ?></div>
                </div>
            </div>

            <div class="chart-container">
                <canvas id="revenueChart"></canvas>
            </div>

            <div class="revenue-summary">
                <div class="summary-item">
                    <span>Today's Revenue</span>
                    <strong><?= money($todayRevenue) ?></strong>
                </div>

                <div class="summary-item">
                    <span>This Month's Revenue</span>
                    <strong><?= money($monthRevenue) ?></strong>
                </div>
            </div>

        </section>

        <!-- BOOKING STATUS -->
        <section class="dash-panel">

            <div class="panel-heading">
                <div>
                    <h3 class="panel-title">Operations Overview</h3>
                    <div class="panel-caption">
                        Current booking and room status
                    </div>
                </div>
            </div>

            <div class="status-row">
                <div class="status-info">
                    <span>Confirmed bookings</span>
                    <strong><?= number_format($confirmedBookings) ?></strong>
                </div>
                <div class="status-track">
                    <div class="status-bar bar-confirmed"
                         style="width:<?= $confirmedPercent ?>%"></div>
                </div>
            </div>

            <div class="status-row">
                <div class="status-info">
                    <span>Pending bookings</span>
                    <strong><?= number_format($pendingBookings) ?></strong>
                </div>
                <div class="status-track">
                    <div class="status-bar bar-pending"
                         style="width:<?= $pendingPercent ?>%"></div>
                </div>
            </div>

            <div class="status-row">
                <div class="status-info">
                    <span>Cancelled bookings</span>
                    <strong><?= number_format($cancelledBookings) ?></strong>
                </div>
                <div class="status-track">
                    <div class="status-bar bar-cancelled"
                         style="width:<?= $cancelledPercent ?>%"></div>
                </div>
            </div>

            <hr class="status-divider">

            <div class="status-info">
                <span>Room availability</span>
                <strong><?= $roomAvailabilityPercent ?>%</strong>
            </div>

            <div class="status-track">
                <div class="status-bar bar-rooms"
                     style="width:<?= $roomAvailabilityPercent ?>%"></div>
            </div>

            <div class="availability-line" style="margin-top:12px">
                <span>Available rooms</span>
                <strong><?= number_format($availableRooms) ?> / <?= number_format($totalRooms) ?></strong>
            </div>

        </section>

    </div>

    <!-- QUICK NAVIGATION -->
    <div class="quick-links">

        <a href="modules/bookings/list.php" class="quick-link">
            <i class="fa-solid fa-calendar-check"></i>
            Manage Reservations
        </a>

        <a href="modules/bookings/calendar.php" class="quick-link">
            <i class="fa-regular fa-calendar-days"></i>
            Reservation Calendar
        </a>

        <a href="modules/rooms/availability.php" class="quick-link">
            <i class="fa-solid fa-bed"></i>
            Room Availability
        </a>

        <a href="modules/reports/revenue.php" class="quick-link">
            <i class="fa-solid fa-chart-line"></i>
            Revenue Reports
        </a>

    </div>

    <!-- RECENT BOOKINGS -->
    <section class="dash-panel">

        <div class="panel-heading">
            <div>
                <h3 class="panel-title">Recent Reservations</h3>
                <div class="panel-caption">
                    Latest booking activity across your property
                </div>
            </div>

            <a href="modules/bookings/list.php" class="panel-link">
                View all reservations →
            </a>
        </div>

        <div class="table-scroll">
            <table class="booking-table">

                <thead>
                    <tr>
                        <th>Booking</th>
                        <th>Guest</th>
                        <th>Room</th>
                        <th>Check-in</th>
                        <th>Check-out</th>
                        <th>Amount</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($recent && $recent->num_rows > 0): ?>

                    <?php while ($row = $recent->fetch_assoc()): ?>

                        <?php
                        $status = strtolower(trim($row['booking_status'] ?? ''));

                        $statusClass = 'other-status';

                        if ($status === 'confirmed') {
                            $statusClass = 'confirmed';
                        } elseif ($status === 'pending') {
                            $statusClass = 'pending';
                        } elseif ($status === 'cancelled') {
                            $statusClass = 'cancelled';
                        }
                        ?>

                        <tr>
                            <td>
                                <span class="booking-code">
                                    #<?= (int)$row['id'] ?>
                                </span>
                            </td>

                            <td>
                                <div class="guest-primary">
                                    <?= htmlspecialchars($row['user_name'] ?? 'Guest') ?>
                                </div>
                                <div class="guest-secondary">
                                    <?= htmlspecialchars($row['email'] ?? '') ?>
                                </div>
                            </td>

                            <td>
                                <?= htmlspecialchars($row['room_name'] ?? 'Unavailable') ?>
                            </td>

                            <td>
                                <?= !empty($row['booking_date'])
                                    ? date('d M Y', strtotime($row['booking_date']))
                                    : '-' ?>
                            </td>

                            <td>
                                <?= !empty($row['check_out'])
                                    ? date('d M Y', strtotime($row['check_out']))
                                    : '-' ?>
                            </td>

                            <td>
                                <?= money($row['amount']) ?>
                            </td>

                            <td>
                                <span class="booking-status <?= $statusClass ?>">
                                    <?= htmlspecialchars($status ?: 'unknown') ?>
                                </span>
                            </td>

                            <td>
                                <a class="table-action"
                                   href="modules/bookings/view.php?id=<?= (int)$row['id'] ?>">
                                    View
                                </a>
                            </td>
                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="8" class="empty-message">
                            No reservation records found.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>
        </div>

    </section>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const canvas = document.getElementById('revenueChart');

    if (!canvas || typeof Chart === 'undefined') {
        return;
    }

    const labels = <?= json_encode($revenueLabels) ?>;
    const values = <?= json_encode($revenueChartValues) ?>;

    new Chart(canvas, {
        type: 'line',

        data: {
            labels: labels,

            datasets: [{
                label: 'Revenue',
                data: values,
                borderColor: '#6655a9',
                backgroundColor: 'rgba(102, 85, 169, 0.08)',
                borderWidth: 2.5,
                fill: true,
                tension: 0.38,
                pointRadius: 3,
                pointHoverRadius: 5,
                pointBackgroundColor: '#6655a9',
                pointBorderColor: '#ffffff',
                pointBorderWidth: 2
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,

            interaction: {
                intersect: false,
                mode: 'index'
            },

            plugins: {
                legend: {
                    display: false
                },

                tooltip: {
                    backgroundColor: '#20243a',
                    padding: 11,
                    displayColors: false,
                    callbacks: {
                        label: function(context) {
                            return 'Revenue: ₹' +
                                Number(context.raw).toLocaleString('en-IN', {
                                    minimumFractionDigits: 2,
                                    maximumFractionDigits: 2
                                });
                        }
                    }
                }
            },

            scales: {
                x: {
                    grid: {
                        display: false
                    },
                    border: {
                        display: false
                    },
                    ticks: {
                        color: '#9297a7',
                        font: {
                            size: 10
                        }
                    }
                },

                y: {
                    beginAtZero: true,
                    border: {
                        display: false
                    },
                    grid: {
                        color: '#f0f1f5',
                        drawTicks: false
                    },
                    ticks: {
                        color: '#9297a7',
                        padding: 10,
                        font: {
                            size: 10
                        },
                        callback: function(value) {
                            return '₹' + Number(value).toLocaleString('en-IN');
                        }
                    }
                }
            }
        }
    });

});
</script>

<?php include("includes/footer.php"); ?>
