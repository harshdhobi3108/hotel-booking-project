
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
.customer-profile-page {
    padding: 25px;
    color: #28263b;
}

.profile-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 22px;
}

.profile-header h1 {
    margin: 0 0 6px;
    font-size: 25px;
}

.profile-header p {
    color: #77778a;
    font-size: 13px;
    margin: 0;
}

.back-button {
    display: inline-block;
    padding: 10px 15px;
    background: #6254a5;
    color: white;
    text-decoration: none;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
}

.back-button:hover {
    background: #51448f;
}

.profile-card {
    display: flex;
    align-items: center;
    gap: 20px;
    background: #fff;
    border: 1px solid #eae9f0;
    border-radius: 14px;
    padding: 24px;
    margin-bottom: 20px;
}

.profile-avatar {
    width: 80px;
    height: 80px;
    flex-shrink: 0;
    border-radius: 50%;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #eeeafa;
    color: #6254a5;
    font-size: 29px;
    font-weight: 700;
}

.profile-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.profile-details {
    min-width: 0;
}

.profile-details h2 {
    font-size: 21px;
    margin: 0 0 7px;
}

.profile-details p {
    color: #77778a;
    font-size: 13px;
    margin: 4px 0;
    overflow-wrap: anywhere;
}

.profile-meta {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    margin-top: 11px;
}

.profile-tag {
    display: inline-block;
    background: #f0eef9;
    color: #6254a5;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 600;
    text-transform: capitalize;
}

.profile-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 22px;
}

.profile-stat {
    background: #fff;
    border: 1px solid #eae9f0;
    border-radius: 13px;
    padding: 19px;
}

.profile-stat-label {
    font-size: 12px;
    color: #77778a;
    margin-bottom: 11px;
}

.profile-stat-value {
    font-size: 24px;
    font-weight: 700;
    overflow-wrap: anywhere;
}

.profile-stat small {
    display: block;
    font-size: 11px;
    color: #888798;
    margin-top: 7px;
}

.profile-section {
    background: #fff;
    border: 1px solid #eae9f0;
    border-radius: 13px;
    overflow: hidden;
    margin-bottom: 22px;
}

.profile-section-header {
    padding: 19px 21px;
    border-bottom: 1px solid #eeeef2;
}

.profile-section-header h2 {
    font-size: 17px;
    margin: 0 0 5px;
}

.profile-section-header p {
    color: #888798;
    font-size: 12px;
    margin: 0;
}

.profile-table-wrapper {
    overflow-x: auto;
}

.profile-table {
    width: 100%;
    min-width: 950px;
    border-collapse: collapse;
}

.profile-table th,
.profile-table td {
    padding: 14px 15px;
    text-align: left;
    border-bottom: 1px solid #eeeef2;
    font-size: 12px;
    white-space: nowrap;
}

.profile-table th {
    background: #faf9fc;
    color: #77778a;
    font-size: 11px;
}

.profile-table tr:last-child td {
    border-bottom: none;
}

.booking-status {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
    text-transform: capitalize;
}

.booking-confirmed {
    background: #e5f5ed;
    color: #13764e;
}

.booking-cancelled {
    background: #fdeaea;
    color: #a33d3d;
}

.booking-pending {
    background: #fff1dc;
    color: #a65c08;
}

.booking-other {
    background: #eeeef2;
    color: #555;
}

.payment-positive {
    color: #16865b;
    font-weight: 700;
}

.booking-link {
    color: #6254a5;
    text-decoration: none;
    font-weight: 600;
}

.booking-link:hover {
    text-decoration: underline;
}

.profile-empty {
    padding: 40px 20px;
    text-align: center;
    color: #77778a;
}

.profile-empty h3 {
    color: #333;
    margin-bottom: 7px;
}

@media(max-width: 1050px) {
    .profile-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media(max-width: 600px) {
    .customer-profile-page {
        padding: 15px;
    }

    .profile-header h1 {
        font-size: 21px;
    }

    .profile-card {
        padding: 17px;
        align-items: flex-start;
        gap: 14px;
    }

    .profile-avatar {
        width: 60px;
        height: 60px;
        font-size: 23px;
    }

    .profile-details h2 {
        font-size: 18px;
    }

    .profile-stats {
        gap: 10px;
    }

    .profile-stat {
        padding: 14px;
    }

    .profile-stat-value {
        font-size: 20px;
    }

    .profile-section-header {
        padding: 16px;
    }
}
</style>

<div class="customer-profile-page">

    <div class="profile-header">

        <div>
            <h1>Customer Profile</h1>
            <p>Customer information and complete reservation history.</p>
        </div>

        <a href="list.php" class="back-button">
            ← Back to Customers
        </a>

    </div>

    <!-- CUSTOMER PROFILE -->
    <div class="profile-card">

        <div class="profile-avatar">

            <?php if (!empty($customer['profile_pic'])): ?>

                <img
                    src="<?= htmlspecialchars($customer['profile_pic']) ?>"
                    alt="Customer profile"
                    onerror="this.style.display='none';"
                >

            <?php else: ?>

                <?= strtoupper(substr($customer['name'] ?: 'G', 0, 1)) ?>

            <?php endif; ?>

        </div>

        <div class="profile-details">

            <h2>
                <?= htmlspecialchars($customer['name'] ?: 'Unnamed Customer') ?>
            </h2>

            <p>
                <?= htmlspecialchars($customer['email'] ?: 'No email available') ?>
            </p>

            <p>
                Customer ID: #<?= (int)$customer['id'] ?>
            </p>

            <div class="profile-meta">

                <span class="profile-tag">
                    <?= htmlspecialchars($customer['login_type'] ?: 'normal') ?> login
                </span>

                <span class="profile-tag">
                    Joined <?= date('d M Y', strtotime($customer['created_at'])) ?>
                </span>

            </div>

        </div>

    </div>


    <!-- CUSTOMER STATISTICS -->
    <div class="profile-stats">

        <div class="profile-stat">
            <div class="profile-stat-label">Total Bookings</div>
            <div class="profile-stat-value">
                <?= number_format($totalBookings) ?>
            </div>
        </div>

        <div class="profile-stat">
            <div class="profile-stat-label">Confirmed Bookings</div>
            <div class="profile-stat-value">
                <?= number_format($confirmedBookings) ?>
            </div>
        </div>

        <div class="profile-stat">
            <div class="profile-stat-label">Cancelled Bookings</div>
            <div class="profile-stat-value">
                <?= number_format($cancelledBookings) ?>
            </div>
        </div>

        <div class="profile-stat">
            <div class="profile-stat-label">Total Amount Paid</div>
            <div class="profile-stat-value">
                ₹<?= number_format($totalSpent, 2) ?>
            </div>
            <small>
                <?= (int)$paymentStats['total_transactions'] ?> successful transactions
            </small>
        </div>

    </div>


    <!-- BOOKING HISTORY -->
    <div class="profile-section">

        <div class="profile-section-header">
            <h2>Reservation History</h2>
            <p>
                <?= count($bookings) ?> reservation(s) associated with this customer.
            </p>
        </div>

        <?php if (count($bookings) > 0): ?>

            <div class="profile-table-wrapper">

                <table class="profile-table">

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

                                <td>#<?= (int)$booking['id'] ?></td>

                                <td>
                                    <?= htmlspecialchars($booking['room_name'] ?? 'Room unavailable') ?>
                                </td>

                                <td>
                                    <?= date('d M Y', strtotime($booking['booking_date'])) ?>
                                </td>

                                <td>
                                    <?= date('d M Y', strtotime($booking['check_out'])) ?>
                                </td>

                                <td>
                                    ₹<?= number_format((float)$booking['amount'], 2) ?>
                                </td>

                                <td class="payment-positive">
                                    ₹<?= number_format((float)$booking['paid_amount'], 2) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($booking['payment_method'] ?? 'N/A') ?>
                                </td>

                                <td>
                                    <?= (int)$booking['transaction_count'] ?>
                                </td>

                                <td>
                                    <span class="booking-status <?= $statusClass ?>">
                                        <?= htmlspecialchars($booking['booking_status'] ?: 'Unknown') ?>
                                    </span>
                                </td>

                                <td>
                                    <a
                                        href="../bookings/view.php?id=<?= (int)$booking['id'] ?>"
                                        class="booking-link"
                                    >
                                        View Booking
                                    </a>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php else: ?>

            <div class="profile-empty">
                <h3>No Reservations Yet</h3>
                <p>This customer has not made any reservations.</p>
            </div>

        <?php endif; ?>

    </div>

</div>

<?php include '../../includes/footer.php'; ?>
