
<?php
session_start();

require_once '../../includes/auth_check.php';
require_once '../../includes/db.php';

// Search
$search = trim($_GET['search'] ?? '');

// Customer statistics
$statsSql = "
    SELECT
        COUNT(*) AS total_customers,
        COALESCE(SUM(
            (SELECT COUNT(*) FROM orders o WHERE o.user_id = u.id)
        ), 0) AS total_bookings
    FROM users u
";

$statsResult = $conn->query($statsSql);
$stats = $statsResult->fetch_assoc();

// Total successful payment revenue from registered customers
$revenueSql = "
    SELECT COALESCE(SUM(p.amount), 0) AS total_revenue
    FROM payments p
    INNER JOIN orders o ON o.id = p.order_id
    INNER JOIN users u ON u.id = o.user_id
    WHERE p.payment_status = 'paid'
";

$revenueResult = $conn->query($revenueSql);
$totalRevenue = (float)($revenueResult->fetch_assoc()['total_revenue'] ?? 0);

// Customer listing
$sql = "
    SELECT
        u.id,
        u.name,
        u.email,
        u.login_type,
        u.profile_pic,
        u.created_at,

        (
            SELECT COUNT(*)
            FROM orders o
            WHERE o.user_id = u.id
        ) AS total_bookings,

        (
            SELECT COALESCE(SUM(p.amount), 0)
            FROM payments p
            INNER JOIN orders o ON o.id = p.order_id
            WHERE o.user_id = u.id
              AND p.payment_status = 'paid'
        ) AS total_spent,

        (
            SELECT MAX(o.booking_date)
            FROM orders o
            WHERE o.user_id = u.id
        ) AS last_booking

    FROM users u
";

if ($search !== '') {
    $sql .= "
        WHERE u.name LIKE ?
           OR u.email LIKE ?
           OR CAST(u.id AS CHAR) LIKE ?
    ";
}

$sql .= " ORDER BY u.created_at DESC";

$stmt = $conn->prepare($sql);

if ($search !== '') {
    $searchTerm = '%' . $search . '%';
    $stmt->bind_param("sss", $searchTerm, $searchTerm, $searchTerm);
}

$stmt->execute();
$customersResult = $stmt->get_result();

$customers = [];

while ($row = $customersResult->fetch_assoc()) {
    $customers[] = $row;
}

$stmt->close();

include '../../includes/header.php';
?>

<style>
.customer-page {
    padding: 25px;
    color: #28263b;
}

.customer-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    margin-bottom: 25px;
}

.customer-header h1 {
    margin: 0 0 7px;
    font-size: 27px;
}

.customer-header p {
    margin: 0;
    color: #77778a;
    font-size: 14px;
}

.customer-stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}

.customer-stat {
    background: #fff;
    border: 1px solid #eae9f0;
    border-radius: 13px;
    padding: 20px;
}

.customer-stat-label {
    color: #77778a;
    font-size: 13px;
    margin-bottom: 12px;
}

.customer-stat-value {
    font-size: 26px;
    font-weight: 700;
    overflow-wrap: anywhere;
}

.customer-toolbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 14px;
    padding: 17px 20px;
    background: #fff;
    border: 1px solid #eae9f0;
    border-radius: 13px 13px 0 0;
}

.customer-toolbar h2 {
    margin: 0;
    font-size: 17px;
}

.customer-search {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.customer-search input {
    width: 260px;
    max-width: 100%;
    padding: 10px 12px;
    border: 1px solid #dddce6;
    border-radius: 8px;
    outline: none;
    font-size: 13px;
}

.customer-search input:focus {
    border-color: #7564bb;
}

.customer-search button {
    padding: 10px 16px;
    background: #6254a5;
    border: none;
    border-radius: 8px;
    color: #fff;
    cursor: pointer;
    font-weight: 600;
}

.customer-search a {
    padding: 10px 13px;
    color: #6254a5;
    text-decoration: none;
    font-size: 13px;
}

.customer-table-wrapper {
    overflow-x: auto;
    background: #fff;
    border: 1px solid #eae9f0;
    border-top: none;
    border-radius: 0 0 13px 13px;
}

.customer-table {
    width: 100%;
    min-width: 850px;
    border-collapse: collapse;
}

.customer-table th,
.customer-table td {
    padding: 14px 16px;
    border-bottom: 1px solid #eeeef2;
    text-align: left;
    font-size: 13px;
}

.customer-table th {
    background: #faf9fc;
    color: #77778a;
    font-size: 12px;
    font-weight: 600;
}

.customer-table tr:last-child td {
    border-bottom: none;
}

.customer-info {
    display: flex;
    align-items: center;
    gap: 11px;
    min-width: 190px;
}

.customer-avatar {
    width: 39px;
    height: 39px;
    border-radius: 50%;
    background: #eeeafa;
    color: #6254a5;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 15px;
    font-weight: 700;
    flex-shrink: 0;
    overflow: hidden;
}

.customer-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.customer-name {
    font-weight: 700;
    color: #343346;
    margin-bottom: 4px;
}

.customer-email {
    color: #888798;
    font-size: 12px;
    overflow-wrap: anywhere;
}

.login-badge {
    display: inline-block;
    background: #f0eef9;
    color: #6254a5;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 11px;
    text-transform: capitalize;
}

.customer-bookings {
    font-weight: 600;
}

.customer-spent {
    font-weight: 700;
    color: #16865b;
}

.view-customer-btn {
    display: inline-block;
    padding: 8px 12px;
    background: #6254a5;
    color: #fff;
    text-decoration: none;
    border-radius: 7px;
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}

.view-customer-btn:hover {
    background: #51448f;
}

.customer-empty {
    text-align: center;
    padding: 50px 20px;
    color: #77778a;
}

.customer-empty h3 {
    color: #333;
    margin-bottom: 7px;
}

.customer-count {
    padding: 14px 20px;
    color: #77778a;
    font-size: 12px;
    background: #fff;
    border: 1px solid #eae9f0;
    border-top: none;
}

@media(max-width: 900px) {
    .customer-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media(max-width: 600px) {
    .customer-page {
        padding: 15px;
    }

    .customer-header h1 {
        font-size: 22px;
    }

    .customer-stats {
        gap: 10px;
    }

    .customer-stat {
        padding: 15px;
    }

    .customer-stat-value {
        font-size: 21px;
    }

    .customer-toolbar {
        padding: 15px;
    }

    .customer-search {
        width: 100%;
    }

    .customer-search input {
        width: 100%;
        box-sizing: border-box;
    }

    .customer-search button {
        flex: 1;
    }
}
</style>

<div class="customer-page">

    <div class="customer-header">
        <div>
            <h1>Customer Management</h1>
            <p>Manage registered guests and understand their booking activity.</p>
        </div>
    </div>

    <div class="customer-stats">

        <div class="customer-stat">
            <div class="customer-stat-label">Total Customers</div>
            <div class="customer-stat-value">
                <?= number_format((int)$stats['total_customers']) ?>
            </div>
        </div>

        <div class="customer-stat">
            <div class="customer-stat-label">Total Bookings</div>
            <div class="customer-stat-value">
                <?= number_format((int)$stats['total_bookings']) ?>
            </div>
        </div>

        <div class="customer-stat">
            <div class="customer-stat-label">Total Successful Payments</div>
            <div class="customer-stat-value">
                ₹<?= number_format($totalRevenue, 2) ?>
            </div>
        </div>

    </div>

    <div class="customer-toolbar">

        <h2>Registered Customers</h2>

        <form method="GET" class="customer-search">

            <input
                type="text"
                name="search"
                placeholder="Search name, email or customer ID..."
                value="<?= htmlspecialchars($search) ?>"
            >

            <button type="submit">Search</button>

            <?php if ($search !== ''): ?>
                <a href="list.php">Clear</a>
            <?php endif; ?>

        </form>

    </div>

    <div class="customer-table-wrapper">

        <?php if (count($customers) > 0): ?>

            <table class="customer-table">

                <thead>
                    <tr>
                        <th>Customer</th>
                        <th>Customer ID</th>
                        <th>Login Type</th>
                        <th>Total Bookings</th>
                        <th>Total Spent</th>
                        <th>Last Booking</th>
                        <th>Registered</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($customers as $customer): ?>

                        <tr>

                            <td>
                                <div class="customer-info">

                                    <div class="customer-avatar">

                                        <?php if (!empty($customer['profile_pic'])): ?>
                                            <img
                                                src="<?= htmlspecialchars($customer['profile_pic']) ?>"
                                                alt="Profile"
                                                onerror="this.style.display='none';"
                                            >
                                        <?php else: ?>
                                            <?= strtoupper(substr($customer['name'] ?: 'G', 0, 1)) ?>
                                        <?php endif; ?>

                                    </div>

                                    <div>
                                        <div class="customer-name">
                                            <?= htmlspecialchars($customer['name'] ?: 'Unnamed Customer') ?>
                                        </div>

                                        <div class="customer-email">
                                            <?= htmlspecialchars($customer['email'] ?: 'No email') ?>
                                        </div>
                                    </div>

                                </div>
                            </td>

                            <td>#<?= (int)$customer['id'] ?></td>

                            <td>
                                <span class="login-badge">
                                    <?= htmlspecialchars($customer['login_type'] ?: 'normal') ?>
                                </span>
                            </td>

                            <td class="customer-bookings">
                                <?= number_format((int)$customer['total_bookings']) ?>
                            </td>

                            <td class="customer-spent">
                                ₹<?= number_format((float)$customer['total_spent'], 2) ?>
                            </td>

                            <td>
                                <?= !empty($customer['last_booking'])
                                    ? date('d M Y', strtotime($customer['last_booking']))
                                    : 'No bookings' ?>
                            </td>

                            <td>
                                <?= date('d M Y', strtotime($customer['created_at'])) ?>
                            </td>

                            <td>
                                <a
                                    href="view.php?id=<?= (int)$customer['id'] ?>"
                                    class="view-customer-btn"
                                >
                                    View Profile
                                </a>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        <?php else: ?>

            <div class="customer-empty">
                <h3>No Customers Found</h3>
                <p>
                    <?= $search !== ''
                        ? 'Try a different search term.'
                        : 'Registered customers will appear here.' ?>
                </p>
            </div>

        <?php endif; ?>

    </div>

    <div class="customer-count">
        Showing <?= count($customers) ?> customer(s)
        <?= $search !== '' ? 'matching your search' : 'registered in HotelLux' ?>.
    </div>

</div>

<?php include '../../includes/footer.php'; ?>
