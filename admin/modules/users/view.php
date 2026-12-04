
<?php
session_start();

require_once '../../includes/auth_check.php';
require_once '../../includes/db.php';

// Validate customer ID
$customerId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$customerId || $customerId < 1) {
    header("Location: list.php");
    exit;
}

// Fetch customer details
$customerSql = "
    SELECT
        id,
        name,
        email,
        login_type,
        profile_pic,
        created_at
    FROM users
    WHERE id = ?
    LIMIT 1
";

$stmt = $conn->prepare($customerSql);
$stmt->bind_param("i", $customerId);
$stmt->execute();

$customer = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$customer) {
    header("Location: list.php");
    exit;
}

// Customer booking statistics
$statsSql = "
    SELECT
        COUNT(*) AS total_bookings,
        SUM(CASE WHEN booking_status = 'confirmed' THEN 1 ELSE 0 END) AS confirmed_bookings,
        SUM(CASE WHEN booking_status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_bookings,
        MAX(booking_date) AS last_booking
    FROM orders
    WHERE user_id = ?
";

$stmt = $conn->prepare($statsSql);
$stmt->bind_param("i", $customerId);
$stmt->execute();

$bookingStats = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Customer successful payment summary
$paymentStatsSql = "
    SELECT
        COUNT(*) AS total_transactions,
        COALESCE(SUM(p.amount), 0) AS total_spent
    FROM payments p
    INNER JOIN orders o ON o.id = p.order_id
    WHERE o.user_id = ?
      AND p.payment_status = 'paid'
";

$stmt = $conn->prepare($paymentStatsSql);
$stmt->bind_param("i", $customerId);
$stmt->execute();

$paymentStats = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Customer reservation history with payment totals
$historySql = "
    SELECT
        o.id,
        o.room_id,
        o.user_name,
        o.email,
        o.booking_date,
        o.check_out,
        o.booking_time,
        o.amount,
        o.booking_status,
        o.payment_method,
        o.created_at,
        o.cancelled_at,
        r.name AS room_name,

        COALESCE(payment_data.paid_amount, 0) AS paid_amount,
        COALESCE(payment_data.transaction_count, 0) AS transaction_count

    FROM orders o

    LEFT JOIN rooms r ON r.id = o.room_id

    LEFT JOIN (
        SELECT
            order_id,
            SUM(CASE WHEN payment_status = 'paid' THEN amount ELSE 0 END) AS paid_amount,
            COUNT(*) AS transaction_count
        FROM payments
        GROUP BY order_id
    ) payment_data ON payment_data.order_id = o.id

    WHERE o.user_id = ?

    ORDER BY o.created_at DESC
";

$stmt = $conn->prepare($historySql);
$stmt->bind_param("i", $customerId);
$stmt->execute();

$historyResult = $stmt->get_result();

$bookings = [];

while ($row = $historyResult->fetch_assoc()) {
    $bookings[] = $row;
}

$stmt->close();

$totalBookings = (int)($bookingStats['total_bookings'] ?? 0);
$confirmedBookings = (int)($bookingStats['confirmed_bookings'] ?? 0);
$cancelledBookings = (int)($bookingStats['cancelled_bookings'] ?? 0);
$totalSpent = (float)($paymentStats['total_spent'] ?? 0);

include '../../includes/header.php';
?>

<style>
/* =========================================================
   HOTEL LUX - CUSTOMER PROFILE
   UI ONLY - EXISTING BACKEND PRESERVED
========================================================= */

.customer-profile-page {
    --cp-primary: #6554a4;
    --cp-primary-dark: #51418f;
    --cp-primary-soft: #f2effb;
    --cp-text: #25243a;
    --cp-muted: #858397;
    --cp-border: #eceaf2;
    --cp-surface: #ffffff;
    --cp-background: #f8f8fb;

    padding: 28px;
    color: var(--cp-text);
    background: var(--cp-background);
    min-height: 100vh;
}

/* Page heading */

.cp-page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 18px;
    margin-bottom: 25px;
}

.cp-heading h1 {
    margin: 0;
    font-size: 25px;
    font-weight: 750;
    letter-spacing: -0.7px;
    color: var(--cp-text);
}

.cp-heading p {
    margin: 7px 0 0;
    font-size: 13px;
    color: var(--cp-muted);
}

.cp-back-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    padding: 11px 16px;
    background: var(--cp-surface);
    color: var(--cp-text);
    border: 1px solid var(--cp-border);
    border-radius: 9px;
    text-decoration: none;
    font-size: 12px;
    font-weight: 650;
    transition: all .2s ease;
}

.cp-back-button:hover {
    border-color: var(--cp-primary);
    color: var(--cp-primary);
    background: var(--cp-primary-soft);
}

/* Customer profile card */

.cp-profile-card {
    position: relative;
    display: flex;
    align-items: center;
    gap: 22px;
    padding: 27px;
    background: var(--cp-surface);
    border: 1px solid var(--cp-border);
    border-radius: 15px;
    margin-bottom: 21px;
    box-shadow: 0 3px 14px rgba(31, 29, 55, .025);
    overflow: hidden;
}

.cp-profile-card::before {
    content: "";
    position: absolute;
    top: 0;
    left: 0;
    width: 4px;
    height: 100%;
    background: var(--cp-primary);
}

.cp-avatar {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 88px;
    height: 88px;
    flex-shrink: 0;
    overflow: hidden;
    border-radius: 15px;
    background: linear-gradient(145deg, #eee9fc, #ded6f4);
    color: var(--cp-primary);
    font-size: 31px;
    font-weight: 750;
    letter-spacing: -1px;
}

.cp-avatar img {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.cp-profile-info {
    flex: 1;
    min-width: 0;
}

.cp-profile-name {
    margin: 0 0 8px;
    font-size: 21px;
    font-weight: 750;
    letter-spacing: -.45px;
    color: var(--cp-text);
    overflow-wrap: anywhere;
}

.cp-profile-email {
    display: flex;
    align-items: center;
    gap: 8px;
    color: var(--cp-muted);
    font-size: 13px;
    overflow-wrap: anywhere;
}

.cp-profile-email span {
    color: var(--cp-primary);
    font-size: 15px;
}

.cp-profile-id {
    margin-top: 9px;
    font-size: 12px;
    color: var(--cp-muted);
}

.cp-profile-id strong {
    color: var(--cp-text);
    font-weight: 650;
}

.cp-profile-meta {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 9px;
    margin-top: 15px;
}

.cp-tag {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 10px;
    background: #f5f4f8;
    border: 1px solid #eeedf2;
    border-radius: 7px;
    color: #666477;
    font-size: 11px;
    font-weight: 650;
    text-transform: capitalize;
}

/* Statistics */

.cp-stats-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 23px;
}

.cp-stat-card {
    position: relative;
    min-width: 0;
    padding: 20px;
    background: var(--cp-surface);
    border: 1px solid var(--cp-border);
    border-radius: 13px;
    box-shadow: 0 3px 14px rgba(31, 29, 55, .025);
    transition: transform .2s ease, box-shadow .2s ease;
}

.cp-stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 7px 20px rgba(31, 29, 55, .055);
}

.cp-stat-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 17px;
}

.cp-stat-label {
    color: var(--cp-muted);
    font-size: 12px;
    font-weight: 600;
}

.cp-stat-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 37px;
    height: 37px;
    border-radius: 10px;
    font-size: 17px;
    font-weight: 700;
}

.cp-icon-purple {
    color: #6554a4;
    background: #f0ecfb;
}

.cp-icon-green {
    color: #21835c;
    background: #e9f6ef;
}

.cp-icon-red {
    color: #bd5555;
    background: #fceeee;
}

.cp-icon-gold {
    color: #a87826;
    background: #fbf3e5;
}

.cp-stat-value {
    color: var(--cp-text);
    font-size: 27px;
    font-weight: 750;
    letter-spacing: -.8px;
    line-height: 1.2;
    overflow-wrap: anywhere;
}

.cp-stat-description {
    display: block;
    margin-top: 8px;
    color: var(--cp-muted);
    font-size: 11px;
}

/* Reservation section */

.cp-section {
    background: var(--cp-surface);
    border: 1px solid var(--cp-border);
    border-radius: 14px;
    overflow: hidden;
    box-shadow: 0 3px 14px rgba(31, 29, 55, .025);
}

.cp-section-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
    padding: 21px 23px;
    border-bottom: 1px solid var(--cp-border);
}

.cp-section-title h2 {
    margin: 0;
    font-size: 16px;
    font-weight: 750;
    color: var(--cp-text);
}

.cp-section-title p {
    margin: 6px 0 0;
    color: var(--cp-muted);
    font-size: 12px;
}

.cp-record-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 32px;
    height: 29px;
    padding: 0 10px;
    border-radius: 7px;
    background: var(--cp-primary-soft);
    color: var(--cp-primary);
    font-size: 12px;
    font-weight: 750;
}

/* Table */

.cp-table-container {
    width: 100%;
    overflow-x: auto;
}

.cp-table {
    width: 100%;
    min-width: 1050px;
    border-collapse: collapse;
}

.cp-table thead th {
    padding: 14px 16px;
    background: #faf9fc;
    color: #777588;
    border-bottom: 1px solid var(--cp-border);
    text-align: left;
    font-size: 10px;
    font-weight: 750;
    letter-spacing: .55px;
    text-transform: uppercase;
    white-space: nowrap;
}

.cp-table tbody td {
    padding: 16px;
    color: #565467;
    border-bottom: 1px solid #f0eff4;
    text-align: left;
    font-size: 12px;
    white-space: nowrap;
    vertical-align: middle;
}

.cp-table tbody tr {
    transition: background .15s ease;
}

.cp-table tbody tr:hover {
    background: #fbfaff;
}

.cp-table tbody tr:last-child td {
    border-bottom: none;
}

.cp-booking-id {
    color: var(--cp-primary);
    font-weight: 750;
}

.cp-room-name {
    color: var(--cp-text);
    font-weight: 650;
}

.cp-amount {
    color: var(--cp-text);
    font-weight: 650;
}

.cp-paid-amount {
    color: #21835c !important;
    font-weight: 750;
}

/* Booking status */

.cp-status {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 10px;
    border-radius: 6px;
    font-size: 10px;
    font-weight: 750;
    text-transform: capitalize;
}

.cp-status::before {
    content: "";
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: currentColor;
}

.booking-confirmed {
    color: #18794e;
    background: #eaf6ef;
}

.booking-cancelled {
    color: #b34848;
    background: #fceeee;
}

.booking-pending {
    color: #a56a19;
    background: #fff5e5;
}

.booking-other {
    color: #666477;
    background: #f0eff4;
}

/* View booking link */

.cp-view-link {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    color: var(--cp-primary);
    font-size: 11px;
    font-weight: 750;
    text-decoration: none;
    transition: color .2s ease;
}

.cp-view-link:hover {
    color: var(--cp-primary-dark);
    text-decoration: underline;
}

/* Empty state */

.cp-empty-state {
    padding: 55px 20px;
    text-align: center;
}

.cp-empty-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 58px;
    height: 58px;
    margin: 0 auto 16px;
    border-radius: 16px;
    background: var(--cp-primary-soft);
    color: var(--cp-primary);
    font-size: 24px;
}

.cp-empty-state h3 {
    margin: 0 0 7px;
    color: var(--cp-text);
    font-size: 15px;
    font-weight: 750;
}

.cp-empty-state p {
    margin: 0;
    color: var(--cp-muted);
    font-size: 12px;
}

/* Responsive */

@media (max-width: 1100px) {
    .cp-stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 650px) {
    .customer-profile-page {
        padding: 17px 13px;
    }

    .cp-page-header {
        align-items: flex-start;
    }

    .cp-heading h1 {
        font-size: 22px;
    }

    .cp-back-button {
        padding: 10px 12px;
        font-size: 11px;
    }

    .cp-profile-card {
        align-items: flex-start;
        gap: 14px;
        padding: 19px 15px;
    }

    .cp-avatar {
        width: 65px;
        height: 65px;
        border-radius: 12px;
        font-size: 24px;
    }

    .cp-profile-name {
        font-size: 17px;
    }

    .cp-profile-email {
        font-size: 11px;
    }

    .cp-profile-meta {
        gap: 6px;
    }

    .cp-tag {
        font-size: 10px;
        padding: 5px 8px;
    }

    .cp-stats-grid {
        gap: 10px;
    }

    .cp-stat-card {
        padding: 15px;
    }

    .cp-stat-top {
        margin-bottom: 13px;
    }

    .cp-stat-label {
        font-size: 11px;
    }

    .cp-stat-icon {
        width: 31px;
        height: 31px;
        font-size: 14px;
    }

    .cp-stat-value {
        font-size: 21px;
    }

    .cp-stat-description {
        font-size: 10px;
    }

    .cp-section-header {
        padding: 17px 15px;
    }

    .cp-section-title h2 {
        font-size: 15px;
    }
}

@media (max-width: 380px) {
    .cp-stats-grid {
        grid-template-columns: 1fr;
    }
}
</style>

<div class="customer-profile-page">

    <!-- PAGE HEADER -->
    <div class="cp-page-header">

        <div class="cp-heading">
            <h1>Customer Profile</h1>
            <p>View customer information, booking activity and payment history.</p>
        </div>

        <a href="list.php" class="cp-back-button">
            <span aria-hidden="true">←</span>
            Back to Customers
        </a>

    </div>

    <!-- CUSTOMER PROFILE CARD -->
    <div class="cp-profile-card">

        <div class="cp-avatar">

            <?= strtoupper(substr($customer['name'] ?: 'G', 0, 1)) ?>

            <?php if (!empty($customer['profile_pic'])): ?>
                <img
                    src="<?= htmlspecialchars($customer['profile_pic']) ?>"
                    alt="Customer profile"
                    onerror="this.remove();"
                >
            <?php endif; ?>

        </div>

        <div class="cp-profile-info">

            <h2 class="cp-profile-name">
                <?= htmlspecialchars($customer['name'] ?: 'Unnamed Customer') ?>
            </h2>

            <div class="cp-profile-email">
                <span aria-hidden="true">✉</span>
                <?= htmlspecialchars($customer['email'] ?: 'No email available') ?>
            </div>

            <div class="cp-profile-id">
                Customer ID: <strong>#<?= (int)$customer['id'] ?></strong>
            </div>

            <div class="cp-profile-meta">

                <span class="cp-tag">
                    <?= htmlspecialchars($customer['login_type'] ?: 'normal') ?> login
                </span>

                <span class="cp-tag">
                    Joined <?= date('d M Y', strtotime($customer['created_at'])) ?>
                </span>

            </div>

        </div>

    </div>

    <!-- CUSTOMER STATISTICS -->
    <div class="cp-stats-grid">

        <div class="cp-stat-card">

            <div class="cp-stat-top">
                <div class="cp-stat-label">Total Bookings</div>
                <div class="cp-stat-icon cp-icon-purple">▤</div>
            </div>

            <div class="cp-stat-value">
                <?= number_format($totalBookings) ?>
            </div>

            <small class="cp-stat-description">
                All reservations made
            </small>

        </div>

        <div class="cp-stat-card">

            <div class="cp-stat-top">
                <div class="cp-stat-label">Confirmed Bookings</div>
                <div class="cp-stat-icon cp-icon-green">✓</div>
            </div>

            <div class="cp-stat-value">
                <?= number_format($confirmedBookings) ?>
            </div>

            <small class="cp-stat-description">
                Successfully confirmed reservations
            </small>

        </div>

        <div class="cp-stat-card">

            <div class="cp-stat-top">
                <div class="cp-stat-label">Cancelled Bookings</div>
                <div class="cp-stat-icon cp-icon-red">×</div>
            </div>

            <div class="cp-stat-value">
                <?= number_format($cancelledBookings) ?>
            </div>

            <small class="cp-stat-description">
                Cancelled reservations
            </small>

        </div>

        <div class="cp-stat-card">

            <div class="cp-stat-top">
                <div class="cp-stat-label">Total Amount Paid</div>
                <div class="cp-stat-icon cp-icon-gold">₹</div>
            </div>

            <div class="cp-stat-value">
                ₹<?= number_format($totalSpent, 2) ?>
            </div>

            <small class="cp-stat-description">
                <?= (int)$paymentStats['total_transactions'] ?> successful transactions
            </small>

        </div>

    </div>

    <!-- RESERVATION HISTORY -->
    <div class="cp-section">

        <div class="cp-section-header">

            <div class="cp-section-title">
                <h2>Reservation History</h2>
                <p>Complete reservation records associated with this customer.</p>
            </div>

            <span class="cp-record-count">
                <?= count($bookings) ?>
            </span>

        </div>

        <?php if (count($bookings) > 0): ?>

            <div class="cp-table-container">

                <table class="cp-table">

                    <thead>
                        <tr>
                            <th>Booking ID</th>
                            <th>Room</th>
                            <th>Check-in</th>
                            <th>Check-out</th>
                            <th>Booking Amount</th>
                            <th>Paid Amount</th>
                            <th>Payment Method</th>
                            <th>Transactions</th>
                            <th>Status</th>
                            <th>Details</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($bookings as $booking): ?>

                            <?php
                            $status = strtolower($booking['booking_status'] ?? '');
                            $statusClass = 'booking-other';

                            if ($status === 'confirmed') {
                                $statusClass = 'booking-confirmed';
                            } elseif ($status === 'cancelled') {
                                $statusClass = 'booking-cancelled';
                            } elseif ($status === 'pending') {
                                $statusClass = 'booking-pending';
                            }
                            ?>

                            <tr>

                                <td>
                                    <span class="cp-booking-id">
                                        #<?= (int)$booking['id'] ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="cp-room-name">
                                        <?= htmlspecialchars($booking['room_name'] ?? 'Room unavailable') ?>
                                    </span>
                                </td>

                                <td>
                                    <?= date('d M Y', strtotime($booking['booking_date'])) ?>
                                </td>

                                <td>
                                    <?= date('d M Y', strtotime($booking['check_out'])) ?>
                                </td>

                                <td>
                                    <span class="cp-amount">
                                        ₹<?= number_format((float)$booking['amount'], 2) ?>
                                    </span>
                                </td>

                                <td class="cp-paid-amount">
                                    ₹<?= number_format((float)$booking['paid_amount'], 2) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($booking['payment_method'] ?? 'N/A') ?>
                                </td>

                                <td>
                                    <?= (int)$booking['transaction_count'] ?>
                                </td>

                                <td>
                                    <span class="cp-status <?= $statusClass ?>">
                                        <?= htmlspecialchars($booking['booking_status'] ?: 'Unknown') ?>
                                    </span>
                                </td>

                                <td>
                                    <a
                                        href="../bookings/view.php?id=<?= (int)$booking['id'] ?>"
                                        class="cp-view-link"
                                    >
                                        View Booking <span aria-hidden="true">→</span>
                                    </a>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php else: ?>

            <div class="cp-empty-state">

                <div class="cp-empty-icon" aria-hidden="true">▤</div>

                <h3>No Reservations Yet</h3>

                <p>This customer has not made any reservations.</p>

            </div>

        <?php endif; ?>

    </div>

</div>

<?php include '../../includes/footer.php'; ?>
