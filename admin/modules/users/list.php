
<?php

date_default_timezone_set('Asia/Kolkata');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../includes/auth_check.php';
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

function customerFormatDate($date): string
{
    if (empty($date)) {
        return '—';
    }

    try {
        $dateObject = new DateTimeImmutable((string)$date);

        return $dateObject->format('d M Y');

    } catch (Throwable $exception) {
        return '—';
    }
}

function customerFormatMoney($amount): string
{
    return '₹' . number_format((float)$amount, 2);
}

function customerInitial($name): string
{
    $name = trim((string)$name);

    if ($name === '') {
        return 'G';
    }

    if (function_exists('mb_substr')) {
        return mb_strtoupper(mb_substr($name, 0, 1, 'UTF-8'), 'UTF-8');
    }

    return strtoupper(substr($name, 0, 1));
}

function customerProfileImageUrl($value): string
{
    $value = trim((string)$value);

    if ($value === '' || preg_match('/[\x00-\x1F\x7F]/', $value)) {
        return '';
    }

    // Allow only HTTP/HTTPS absolute URLs.
    if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $value)) {
        $scheme = strtolower((string)parse_url($value, PHP_URL_SCHEME));

        if (
            !in_array($scheme, ['http', 'https'], true) ||
            !filter_var($value, FILTER_VALIDATE_URL)
        ) {
            return '';
        }

        return $value;
    }

    // Allow ordinary relative image paths, but not protocol-relative URLs.
    if (str_starts_with($value, '//')) {
        return '';
    }

    return $value;
}

/* =========================================================
   SEARCH
========================================================= */

$search = trim((string)($_GET['search'] ?? ''));

// Prevent unnecessarily large search input.
if (strlen($search) > 150) {
    $search = substr($search, 0, 150);
}

/* =========================================================
   CUSTOMER STATISTICS
========================================================= */

$statsSql = "
    SELECT
        COUNT(u.id) AS total_customers,
        COALESCE(SUM(booking_stats.total_bookings), 0) AS total_bookings
    FROM users u
    LEFT JOIN (
        SELECT
            user_id,
            COUNT(*) AS total_bookings
        FROM orders
        GROUP BY user_id
    ) booking_stats
        ON booking_stats.user_id = u.id
";

$statsResult = $conn->query($statsSql);

if (!$statsResult) {
    error_log('Customer statistics query failed: ' . $conn->error);

    http_response_code(500);
    exit('Unable to load customer statistics.');
}

$stats = $statsResult->fetch_assoc() ?: [];

$totalCustomers = (int)($stats['total_customers'] ?? 0);
$totalBookings = (int)($stats['total_bookings'] ?? 0);

/* =========================================================
   TOTAL SUCCESSFUL PAYMENT REVENUE
   Registered customers only
========================================================= */

$revenueSql = "
    SELECT
        COALESCE(SUM(p.amount), 0) AS total_revenue
    FROM payments p
    INNER JOIN orders o
        ON o.id = p.order_id
    INNER JOIN users u
        ON u.id = o.user_id
    WHERE LOWER(TRIM(COALESCE(p.payment_status, ''))) = 'paid'
";

$revenueResult = $conn->query($revenueSql);

if (!$revenueResult) {
    error_log('Customer revenue query failed: ' . $conn->error);

    http_response_code(500);
    exit('Unable to load customer payment statistics.');
}

$totalRevenue = (float)(
    $revenueResult->fetch_assoc()['total_revenue'] ?? 0
);

/* =========================================================
   CUSTOMER LISTING
========================================================= */

$sql = "
    SELECT
        u.id,
        u.name,
        u.email,
        u.login_type,
        u.profile_pic,
        u.created_at,

        COALESCE(booking_stats.total_bookings, 0)
            AS total_bookings,

        COALESCE(payment_stats.total_spent, 0)
            AS total_spent,

        booking_stats.last_booking

    FROM users u

    LEFT JOIN (
        SELECT
            o.user_id,
            COUNT(*) AS total_bookings,
            MAX(o.booking_date) AS last_booking
        FROM orders o
        GROUP BY o.user_id
    ) booking_stats
        ON booking_stats.user_id = u.id

    LEFT JOIN (
        SELECT
            o.user_id,
            SUM(p.amount) AS total_spent
        FROM orders o
        INNER JOIN payments p
            ON p.order_id = o.id
        WHERE LOWER(TRIM(COALESCE(p.payment_status, ''))) = 'paid'
        GROUP BY o.user_id
    ) payment_stats
        ON payment_stats.user_id = u.id
";

if ($search !== '') {

    $sql .= "
        WHERE u.name LIKE ?
           OR u.email LIKE ?
           OR CAST(u.id AS CHAR) LIKE ?
    ";
}

$sql .= "
    ORDER BY u.created_at DESC, u.id DESC
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    error_log('Customer listing preparation failed: ' . $conn->error);

    http_response_code(500);
    exit('Unable to prepare customer listing.');
}

if ($search !== '') {

    $searchTerm = '%' . $search . '%';

    $stmt->bind_param(
        'sss',
        $searchTerm,
        $searchTerm,
        $searchTerm
    );
}

if (!$stmt->execute()) {

    error_log('Customer listing execution failed: ' . $stmt->error);

    $stmt->close();

    http_response_code(500);
    exit('Unable to load customers.');
}

$customersResult = $stmt->get_result();

$customers = [];

while ($row = $customersResult->fetch_assoc()) {
    $customers[] = $row;
}

$stmt->close();

$displayCount = count($customers);

?>

<?php require_once __DIR__ . '/../../includes/header.php'; ?>

<style>

/* =========================================================
   HOTEL LUX - CUSTOMER MANAGEMENT
========================================================= */

.customer-page {
    --customer-primary: #6956c9;
    --customer-primary-dark: #5744b5;
    --customer-navy: #172033;
    --customer-text: #263247;
    --customer-muted: #8791a3;
    --customer-border: #e8ebf1;
    --customer-surface: #ffffff;
    --customer-background: #f5f6fa;

    width: 100%;
    padding: 28px;
    color: var(--customer-text);
    box-sizing: border-box;
    font-family: inherit;
}

.customer-page *,
.customer-page *::before,
.customer-page *::after {
    box-sizing: border-box;
}

/* PAGE HEADER */

.customer-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    flex-wrap: wrap;
    margin-bottom: 25px;
}

.customer-heading {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.customer-eyebrow {
    display: flex;
    align-items: center;
    gap: 7px;
    color: var(--customer-primary);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.4px;
    text-transform: uppercase;
}

.customer-header h1 {
    margin: 0;
    color: var(--customer-navy);
    font-size: 26px;
    font-weight: 800;
    letter-spacing: -0.7px;
}

.customer-header p {
    margin: 0;
    color: var(--customer-muted);
    font-size: 13px;
    line-height: 1.6;
}

/* STATISTICS */

.customer-stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 24px;
}

.customer-stat {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    min-width: 0;
    padding: 20px;
    background: var(--customer-surface);
    border: 1px solid var(--customer-border);
    border-radius: 12px;
    transition: border-color 0.2s ease, transform 0.2s ease;
}

.customer-stat:hover {
    border-color: #d9d3f5;
    transform: translateY(-2px);
}

.customer-stat-content {
    min-width: 0;
}

.customer-stat-label {
    display: block;
    margin-bottom: 10px;
    color: var(--customer-muted);
    font-size: 11px;
    font-weight: 650;
}

.customer-stat-value {
    display: block;
    color: var(--customer-navy);
    font-size: 26px;
    font-weight: 800;
    line-height: 1.2;
    letter-spacing: -0.6px;
    overflow-wrap: anywhere;
    font-variant-numeric: tabular-nums;
}

.customer-stat-icon {
    width: 44px;
    height: 44px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 11px;
    font-size: 16px;
}

.customer-stat-icon.customers {
    color: #6554c0;
    background: #f0edff;
}

.customer-stat-icon.bookings {
    color: #2475b9;
    background: #eaf4ff;
}

.customer-stat-icon.revenue {
    color: #16845a;
    background: #e8f7ef;
}

/* CUSTOMER PANEL */

.customer-panel {
    overflow: hidden;
    background: #fff;
    border: 1px solid var(--customer-border);
    border-radius: 13px;
}

.customer-toolbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
    padding: 20px 22px;
    border-bottom: 1px solid var(--customer-border);
}

.customer-toolbar-heading {
    display: flex;
    flex-direction: column;
    gap: 5px;
}

.customer-toolbar h2 {
    margin: 0;
    color: var(--customer-navy);
    font-size: 16px;
    font-weight: 800;
}

.customer-toolbar p {
    margin: 0;
    color: var(--customer-muted);
    font-size: 11px;
}

/* SEARCH */

.customer-search {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}

.customer-search-input {
    position: relative;
}

.customer-search-input i {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: #9aa3b1;
    font-size: 12px;
    pointer-events: none;
}

.customer-search input {
    width: 270px;
    max-width: 100%;
    min-height: 40px;
    padding: 0 12px 0 35px;
    border: 1px solid #e1e4eb;
    border-radius: 8px;
    outline: none;
    background: #fff;
    color: var(--customer-text);
    font-size: 12px;
    transition: border-color 0.2s ease, box-shadow 0.2s ease;
}

.customer-search input:focus {
    border-color: var(--customer-primary);
    box-shadow: 0 0 0 3px rgba(105, 86, 201, 0.10);
}

.customer-search button {
    min-height: 40px;
    padding: 0 16px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    background: var(--customer-primary);
    border: 1px solid var(--customer-primary);
    border-radius: 8px;
    color: #fff;
    cursor: pointer;
    font-size: 12px;
    font-weight: 700;
    transition: background 0.2s ease;
}

.customer-search button:hover {
    background: var(--customer-primary-dark);
}

.customer-clear {
    min-height: 40px;
    display: inline-flex;
    align-items: center;
    padding: 0 10px;
    color: var(--customer-muted);
    text-decoration: none;
    font-size: 12px;
    font-weight: 650;
}

.customer-clear:hover {
    color: var(--customer-primary);
}

.customer-search button:focus-visible,
.customer-clear:focus-visible,
.view-customer-btn:focus-visible {
    outline: 3px solid rgba(105, 86, 201, 0.25);
    outline-offset: 3px;
}

/* TABLE */

.customer-table-wrapper {
    width: 100%;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}

.customer-table {
    width: 100%;
    min-width: 980px;
    border-collapse: collapse;
    white-space: nowrap;
}

.customer-table th,
.customer-table td {
    padding: 15px 17px;
    border-bottom: 1px solid #edf0f4;
    text-align: left;
    vertical-align: middle;
    font-size: 12px;
}

.customer-table th {
    background: #f8f9fc;
    color: #7c8799;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 0.55px;
    text-transform: uppercase;
}

.customer-table tbody tr {
    transition: background 0.18s ease;
}

.customer-table tbody tr:hover {
    background: #fcfbff;
}

.customer-table tbody tr:last-child td {
    border-bottom: none;
}

/* CUSTOMER INFORMATION */

.customer-info {
    display: flex;
    align-items: center;
    gap: 11px;
    min-width: 205px;
}

.customer-avatar {
    position: relative;
    width: 41px;
    height: 41px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    border-radius: 11px;
    background: #eeeafa;
    color: var(--customer-primary);
    font-size: 15px;
    font-weight: 800;
}

.customer-avatar img {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
    z-index: 1;
}

.customer-details {
    min-width: 0;
}

.customer-name {
    margin-bottom: 5px;
    color: #293349;
    font-size: 12px;
    font-weight: 800;
}

.customer-email {
    max-width: 220px;
    overflow: hidden;
    color: #8a94a5;
    font-size: 10px;
    text-overflow: ellipsis;
}

/* ID */

.customer-id {
    color: #5e687a;
    font-size: 11px;
    font-weight: 750;
    font-variant-numeric: tabular-nums;
}

/* LOGIN BADGE */

.login-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 6px 9px;
    border-radius: 6px;
    background: #f0eef9;
    color: #6254a5;
    font-size: 10px;
    font-weight: 750;
    text-transform: capitalize;
}

/* NUMBERS */

.customer-bookings {
    color: #354157;
    font-weight: 750;
    font-variant-numeric: tabular-nums;
}

.customer-spent {
    color: #16845a;
    font-weight: 800;
    font-variant-numeric: tabular-nums;
}

.customer-date {
    color: #697589;
    font-size: 11px;
}

/* VIEW BUTTON */

.view-customer-btn {
    min-height: 33px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    padding: 0 11px;
    background: #f0edff;
    color: var(--customer-primary);
    text-decoration: none;
    border: 1px solid #e3defa;
    border-radius: 7px;
    font-size: 10px;
    font-weight: 800;
    white-space: nowrap;
    transition: all 0.2s ease;
}

.view-customer-btn:hover {
    color: #fff;
    background: var(--customer-primary);
    border-color: var(--customer-primary);
}

/* EMPTY STATE */

.customer-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 9px;
    padding: 55px 20px;
    text-align: center;
}

.customer-empty-icon {
    width: 52px;
    height: 52px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 5px;
    color: #9b91cb;
    background: #f2efff;
    border-radius: 14px;
    font-size: 21px;
}

.customer-empty h3 {
    margin: 0;
    color: var(--customer-navy);
    font-size: 14px;
    font-weight: 800;
}

.customer-empty p {
    margin: 0;
    color: var(--customer-muted);
    font-size: 11px;
    line-height: 1.6;
}

/* TABLE FOOTER */

.customer-table-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    padding: 14px 20px;
    background: #fcfcfe;
    border-top: 1px solid var(--customer-border);
    color: var(--customer-muted);
    font-size: 11px;
}

.customer-table-footer strong {
    color: #465268;
    font-weight: 800;
}

/* RESPONSIVE */

@media (max-width: 1000px) {

    .customer-page {
        padding: 22px;
    }

    .customer-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .customer-stat:last-child {
        grid-column: span 2;
    }

}

@media (max-width: 700px) {

    .customer-toolbar {
        align-items: flex-start;
        flex-direction: column;
    }

    .customer-search {
        width: 100%;
    }

    .customer-search-input {
        flex: 1;
        min-width: 0;
    }

    .customer-search input {
        width: 100%;
    }

}

@media (max-width: 600px) {

    .customer-page {
        padding: 15px;
    }

    .customer-header h1 {
        font-size: 22px;
    }

    .customer-stats {
        gap: 10px;
        margin-bottom: 17px;
    }

    .customer-stat {
        padding: 14px;
    }

    .customer-stat-value {
        font-size: 21px;
    }

    .customer-stat-icon {
        width: 35px;
        height: 35px;
        font-size: 13px;
    }

    .customer-toolbar {
        padding: 16px;
    }

    .customer-search {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        gap: 7px;
    }

    .customer-search-input {
        grid-column: 1 / -1;
    }

    .customer-search button {
        width: 100%;
    }

    .customer-clear {
        justify-content: center;
    }

}

@media (max-width: 380px) {

    .customer-page {
        padding: 11px;
    }

    .customer-stat {
        padding: 11px;
    }

    .customer-stat-value {
        font-size: 19px;
    }

    .customer-stat-icon {
        width: 31px;
        height: 31px;
    }

}

</style>

<div class="customer-page">

    <!-- PAGE HEADER -->

    <div class="customer-header">

        <div class="customer-heading">

            <div class="customer-eyebrow">
                <i class="fa-solid fa-users"></i>
                Guest Relations
            </div>

            <h1>Customer Management</h1>

            <p>
                Manage registered guests and monitor their booking and payment activity.
            </p>

        </div>

    </div>

    <!-- CUSTOMER STATISTICS -->

    <div class="customer-stats">

        <div class="customer-stat">

            <div class="customer-stat-content">

                <span class="customer-stat-label">
                    Total Customers
                </span>

                <strong class="customer-stat-value">
                    <?php echo number_format($totalCustomers); ?>
                </strong>

            </div>

            <div class="customer-stat-icon customers">
                <i class="fa-solid fa-users"></i>
            </div>

        </div>

        <div class="customer-stat">

            <div class="customer-stat-content">

                <span class="customer-stat-label">
                    Total Bookings
                </span>

                <strong class="customer-stat-value">
                    <?php echo number_format($totalBookings); ?>
                </strong>

            </div>

            <div class="customer-stat-icon bookings">
                <i class="fa-solid fa-calendar-check"></i>
            </div>

        </div>

        <div class="customer-stat">

            <div class="customer-stat-content">

                <span class="customer-stat-label">
                    Successful Payment Revenue
                </span>

                <strong class="customer-stat-value">
                    <?php echo e(customerFormatMoney($totalRevenue)); ?>
                </strong>

            </div>

            <div class="customer-stat-icon revenue">
                <i class="fa-solid fa-indian-rupee-sign"></i>
            </div>

        </div>

    </div>

    <!-- CUSTOMER LIST PANEL -->

    <section class="customer-panel">

        <div class="customer-toolbar">

            <div class="customer-toolbar-heading">

                <h2>Registered Customers</h2>

                <p>
                    View customer profiles, booking history and payment activity.
                </p>

            </div>

            <!-- SEARCH -->

            <form method="GET" class="customer-search">

                <div class="customer-search-input">

                    <i class="fa-solid fa-magnifying-glass"></i>

                    <input
                        type="search"
                        name="search"
                        placeholder="Search name, email or customer ID..."
                        value="<?php echo e($search); ?>"
                        aria-label="Search customers"
                    >

                </div>

                <button type="submit">
                    <i class="fa-solid fa-search"></i>
                    Search
                </button>

                <?php if ($search !== ''): ?>

                    <a href="list.php" class="customer-clear">
                        Clear
                    </a>

                <?php endif; ?>

            </form>

        </div>

        <!-- CUSTOMER TABLE -->

        <div class="customer-table-wrapper">

            <?php if ($displayCount > 0): ?>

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

                            <?php

                            $customerName = trim(
                                (string)($customer['name'] ?? '')
                            );

                            $customerEmail = trim(
                                (string)($customer['email'] ?? '')
                            );

                            $loginType = trim(
                                (string)($customer['login_type'] ?? '')
                            );

                            $profileImage = customerProfileImageUrl(
                                $customer['profile_pic'] ?? ''
                            );

                            ?>

                            <tr>

                                <!-- CUSTOMER -->

                                <td>

                                    <div class="customer-info">

                                        <div class="customer-avatar">

                                            <?php echo e(customerInitial($customerName)); ?>

                                            <?php if ($profileImage !== ''): ?>

                                                <img
                                                    src="<?php echo e($profileImage); ?>"
                                                    alt=""
                                                    loading="lazy"
                                                    referrerpolicy="no-referrer"
                                                    onerror="this.remove();"
                                                >

                                            <?php endif; ?>

                                        </div>

                                        <div class="customer-details">

                                            <div class="customer-name">
                                                <?php
                                                echo e(
                                                    $customerName !== ''
                                                        ? $customerName
                                                        : 'Unnamed Customer'
                                                );
                                                ?>
                                            </div>

                                            <div class="customer-email">
                                                <?php
                                                echo e(
                                                    $customerEmail !== ''
                                                        ? $customerEmail
                                                        : 'No email available'
                                                );
                                                ?>
                                            </div>

                                        </div>

                                    </div>

                                </td>

                                <!-- CUSTOMER ID -->

                                <td>

                                    <span class="customer-id">
                                        #<?php echo (int)$customer['id']; ?>
                                    </span>

                                </td>

                                <!-- LOGIN TYPE -->

                                <td>

                                    <span class="login-badge">

                                        <i class="fa-solid fa-right-to-bracket"></i>

                                        <?php
                                        echo e(
                                            $loginType !== ''
                                                ? ucwords(str_replace(
                                                    ['_', '-'],
                                                    ' ',
                                                    $loginType
                                                ))
                                                : 'Normal'
                                        );
                                        ?>

                                    </span>

                                </td>

                                <!-- BOOKINGS -->

                                <td>

                                    <span class="customer-bookings">
                                        <?php
                                        echo number_format(
                                            (int)$customer['total_bookings']
                                        );
                                        ?>
                                    </span>

                                </td>

                                <!-- TOTAL SPENT -->

                                <td>

                                    <span class="customer-spent">
                                        <?php
                                        echo e(
                                            customerFormatMoney(
                                                $customer['total_spent']
                                            )
                                        );
                                        ?>
                                    </span>

                                </td>

                                <!-- LAST BOOKING -->

                                <td>

                                    <span class="customer-date">
                                        <?php
                                        echo e(
                                            customerFormatDate(
                                                $customer['last_booking']
                                            )
                                        );
                                        ?>
                                    </span>

                                </td>

                                <!-- REGISTRATION DATE -->

                                <td>

                                    <span class="customer-date">
                                        <?php
                                        echo e(
                                            customerFormatDate(
                                                $customer['created_at']
                                            )
                                        );
                                        ?>
                                    </span>

                                </td>

                                <!-- ACTION -->

                                <td>

                                    <a
                                        href="view.php?id=<?php echo (int)$customer['id']; ?>"
                                        class="view-customer-btn"
                                    >

                                        View Profile

                                        <i class="fa-solid fa-arrow-right"></i>

                                    </a>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php else: ?>

                <div class="customer-empty">

                    <div class="customer-empty-icon">
                        <i class="fa-solid fa-users"></i>
                    </div>

                    <h3>
                        <?php
                        echo $search !== ''
                            ? 'No Customers Found'
                            : 'No Customers Registered';
                        ?>
                    </h3>

                    <p>

                        <?php if ($search !== ''): ?>

                            No customers matched your search.
                            Try another name, email address or customer ID.

                        <?php else: ?>

                            Registered customers will appear here when they create an account.

                        <?php endif; ?>

                    </p>

                </div>

            <?php endif; ?>

        </div>

        <!-- TABLE FOOTER -->

        <div class="customer-table-footer">

            <span>
                Showing
                <strong><?php echo number_format($displayCount); ?></strong>
                customer(s)
                <?php echo $search !== '' ? 'matching your search' : 'in this listing'; ?>.
            </span>

            <?php if ($search !== ''): ?>

                <span>
                    Search: <strong><?php echo e($search); ?></strong>
                </span>

            <?php endif; ?>

        </div>

    </section>

</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
