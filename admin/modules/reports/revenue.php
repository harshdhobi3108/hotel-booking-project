
<?php
session_start();

require_once '../../includes/auth_check.php';
require_once '../../includes/db.php';

date_default_timezone_set('Asia/Kolkata');

// Date filters
$startDate = $_GET['start_date'] ?? date('Y-m-01');
$endDate = $_GET['end_date'] ?? date('Y-m-d');

$startObject = DateTime::createFromFormat('Y-m-d', $startDate);
$endObject = DateTime::createFromFormat('Y-m-d', $endDate);

if (
    !$startObject ||
    $startObject->format('Y-m-d') !== $startDate ||
    !$endObject ||
    $endObject->format('Y-m-d') !== $endDate ||
    $startDate > $endDate
) {
    $startDate = date('Y-m-01');
    $endDate = date('Y-m-d');
}

// Include the entire end date
$startDateTime = $startDate . ' 00:00:00';
$endDateTime = $endDate . ' 23:59:59';

// Overall revenue for selected period
$summarySql = "
    SELECT
        COALESCE(SUM(amount), 0) AS total_revenue,
        COUNT(*) AS total_transactions,
        COALESCE(AVG(amount), 0) AS average_transaction
    FROM payments
    WHERE payment_status = 'paid'
      AND created_at BETWEEN ? AND ?
";

$stmt = $conn->prepare($summarySql);
$stmt->bind_param("ss", $startDateTime, $endDateTime);
$stmt->execute();

$summary = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Today's revenue
$todaySql = "
    SELECT COALESCE(SUM(amount), 0) AS today_revenue
    FROM payments
    WHERE payment_status = 'paid'
      AND DATE(created_at) = CURDATE()
";

$todayResult = $conn->query($todaySql);
$todayRevenue = $todayResult->fetch_assoc()['today_revenue'] ?? 0;

// Current month's revenue
$monthSql = "
    SELECT COALESCE(SUM(amount), 0) AS monthly_revenue
    FROM payments
    WHERE payment_status = 'paid'
      AND YEAR(created_at) = YEAR(CURDATE())
      AND MONTH(created_at) = MONTH(CURDATE())
";

$monthResult = $conn->query($monthSql);
$monthlyRevenue = $monthResult->fetch_assoc()['monthly_revenue'] ?? 0;

// Payment method breakdown
$methodSql = "
    SELECT
        payment_method,
        COUNT(*) AS transactions,
        COALESCE(SUM(amount), 0) AS revenue
    FROM payments
    WHERE payment_status = 'paid'
      AND created_at BETWEEN ? AND ?
    GROUP BY payment_method
    ORDER BY revenue DESC
";

$stmt = $conn->prepare($methodSql);
$stmt->bind_param("ss", $startDateTime, $endDateTime);
$stmt->execute();

$methodResult = $stmt->get_result();

$methods = [];

while ($row = $methodResult->fetch_assoc()) {
    $methods[] = $row;
}

$stmt->close();

// Payment history
$historySql = "
    SELECT
        p.id,
        p.order_id,
        p.user_id,
        p.amount,
        p.payment_method,
        p.payment_status,
        p.created_at,
        o.user_name,
        o.email
    FROM payments p
    LEFT JOIN orders o ON o.id = p.order_id
    WHERE p.created_at BETWEEN ? AND ?
    ORDER BY p.created_at DESC
";

$stmt = $conn->prepare($historySql);
$stmt->bind_param("ss", $startDateTime, $endDateTime);
$stmt->execute();

$historyResult = $stmt->get_result();

$payments = [];

while ($row = $historyResult->fetch_assoc()) {
    $payments[] = $row;
}

$stmt->close();

// Daily revenue chart data
$chartSql = "
    SELECT
        DATE(created_at) AS payment_date,
        COALESCE(SUM(amount), 0) AS daily_revenue
    FROM payments
    WHERE payment_status = 'paid'
      AND created_at BETWEEN ? AND ?
    GROUP BY DATE(created_at)
    ORDER BY payment_date ASC
";

$stmt = $conn->prepare($chartSql);
$stmt->bind_param("ss", $startDateTime, $endDateTime);
$stmt->execute();

$chartResult = $stmt->get_result();

$chartLabels = [];
$chartValues = [];

while ($row = $chartResult->fetch_assoc()) {
    $chartLabels[] = date('d M', strtotime($row['payment_date']));
    $chartValues[] = (float)$row['daily_revenue'];
}

$stmt->close();

$totalRevenue = (float)$summary['total_revenue'];
$totalTransactions = (int)$summary['total_transactions'];
$averageTransaction = (float)$summary['average_transaction'];

include '../../includes/header.php';
?>

<style>
.revenue-page {
    padding: 25px;
    color: #28263b;
}

.revenue-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 18px;
    margin-bottom: 25px;
}

.revenue-header h1 {
    font-size: 27px;
    margin: 0 0 7px;
}

.revenue-header p {
    color: #77778a;
    margin: 0;
    font-size: 14px;
}

.revenue-filter {
    display: flex;
    align-items: end;
    gap: 10px;
    flex-wrap: wrap;
    padding: 13px;
    background: #fff;
    border: 1px solid #eae9f0;
    border-radius: 12px;
}

.revenue-filter label {
    display: block;
    font-size: 12px;
    font-weight: 600;
    margin-bottom: 6px;
}

.revenue-filter input {
    padding: 9px;
    border: 1px solid #dddce6;
    border-radius: 7px;
    font-size: 13px;
}

.revenue-filter button {
    padding: 10px 17px;
    background: #6254a5;
    color: #fff;
    border: none;
    border-radius: 7px;
    cursor: pointer;
    font-weight: 600;
}

.revenue-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 22px;
}

.revenue-stat {
    background: #fff;
    border: 1px solid #eae9f0;
    border-radius: 13px;
    padding: 20px;
}

.revenue-stat-label {
    color: #77778a;
    font-size: 13px;
    margin-bottom: 12px;
}

.revenue-stat-value {
    font-size: 25px;
    font-weight: 700;
    overflow-wrap: anywhere;
}

.revenue-stat small {
    display: block;
    color: #888798;
    font-size: 12px;
    margin-top: 8px;
}

.revenue-main-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.6fr) minmax(260px, 1fr);
    gap: 18px;
    margin-bottom: 22px;
}

.revenue-panel {
    background: #fff;
    border: 1px solid #eae9f0;
    border-radius: 13px;
    padding: 20px;
    min-width: 0;
}

.revenue-panel h2 {
    margin: 0 0 7px;
    font-size: 17px;
}

.panel-description {
    color: #888798;
    font-size: 12px;
    margin-bottom: 20px;
}

.chart-container {
    position: relative;
    width: 100%;
    height: 280px;
}

.method-row {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    padding: 15px 0;
    border-bottom: 1px solid #eeeef2;
    font-size: 13px;
}

.method-row:last-child {
    border-bottom: none;
}

.method-name {
    font-weight: 600;
    text-transform: capitalize;
}

.method-amount {
    font-weight: 700;
    text-align: right;
}

.method-amount small {
    display: block;
    color: #888798;
    font-size: 11px;
    font-weight: 400;
    margin-top: 5px;
}

.payment-section {
    background: #fff;
    border: 1px solid #eae9f0;
    border-radius: 13px;
    overflow: hidden;
}

.payment-section-header {
    padding: 20px;
    border-bottom: 1px solid #eeeef2;
}

.payment-section-header h2 {
    margin: 0 0 5px;
    font-size: 18px;
}

.payment-section-header p {
    color: #888798;
    margin: 0;
    font-size: 12px;
}

.table-wrapper {
    width: 100%;
    overflow-x: auto;
}

.payment-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
}

.payment-table th,
.payment-table td {
    padding: 14px 16px;
    text-align: left;
    border-bottom: 1px solid #eeeef2;
    font-size: 13px;
}

.payment-table th {
    background: #faf9fc;
    color: #77778a;
    font-size: 12px;
    font-weight: 600;
}

.payment-table td {
    color: #444356;
}

.payment-table tr:last-child td {
    border-bottom: none;
}

.payment-badge {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
    text-transform: capitalize;
}

.payment-paid {
    color: #13764e;
    background: #e5f5ed;
}

.payment-other {
    color: #a65c08;
    background: #fff1dc;
}

.no-payments {
    text-align: center;
    padding: 45px 20px;
    color: #77778a;
}

@media(max-width: 1050px) {
    .revenue-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .revenue-main-grid {
        grid-template-columns: 1fr;
    }
}

@media(max-width: 600px) {
    .revenue-page {
        padding: 15px;
    }

    .revenue-header h1 {
        font-size: 22px;
    }

    .revenue-filter {
        width: 100%;
    }

    .revenue-filter > div {
        flex: 1;
        min-width: 0;
    }

    .revenue-filter input {
        width: 100%;
        box-sizing: border-box;
    }

    .revenue-filter button {
        width: 100%;
    }

    .revenue-stats {
        gap: 10px;
    }

    .revenue-stat {
        padding: 15px;
    }

    .revenue-stat-value {
        font-size: 20px;
    }

    .revenue-panel {
        padding: 15px;
    }
}
</style>

<div class="revenue-page">

    <div class="revenue-header">
        <div>
            <h1>Revenue & Payments</h1>
            <p>Monitor HotelLux revenue and payment transactions.</p>
        </div>

        <form method="GET" class="revenue-filter">

            <div>
                <label for="start_date">From date</label>
                <input
                    type="date"
                    id="start_date"
                    name="start_date"
                    value="<?= htmlspecialchars($startDate) ?>"
                    required
                >
            </div>

            <div>
                <label for="end_date">To date</label>
                <input
                    type="date"
                    id="end_date"
                    name="end_date"
                    value="<?= htmlspecialchars($endDate) ?>"
                    required
                >
            </div>

            <button type="submit">Apply Filter</button>

        </form>
    </div>

    <div class="revenue-stats">

        <div class="revenue-stat">
            <div class="revenue-stat-label">Selected Period Revenue</div>
            <div class="revenue-stat-value">
                ₹<?= number_format($totalRevenue, 2) ?>
            </div>
            <small>Successful payments only</small>
        </div>

        <div class="revenue-stat">
            <div class="revenue-stat-label">Today's Revenue</div>
            <div class="revenue-stat-value">
                ₹<?= number_format((float)$todayRevenue, 2) ?>
            </div>
            <small>All successful payments today</small>
        </div>

        <div class="revenue-stat">
            <div class="revenue-stat-label">Monthly Revenue</div>
            <div class="revenue-stat-value">
                ₹<?= number_format((float)$monthlyRevenue, 2) ?>
            </div>
            <small>Current calendar month</small>
        </div>

        <div class="revenue-stat">
            <div class="revenue-stat-label">Transactions</div>
            <div class="revenue-stat-value">
                <?= number_format($totalTransactions) ?>
            </div>
            <small>
                Average: ₹<?= number_format($averageTransaction, 2) ?>
            </small>
        </div>

    </div>

    <div class="revenue-main-grid">

        <div class="revenue-panel">
            <h2>Daily Revenue Trend</h2>
            <div class="panel-description">
                Successful payment revenue for the selected period
            </div>

            <div class="chart-container">
                <canvas id="revenueChart"></canvas>
            </div>
        </div>

        <div class="revenue-panel">
            <h2>Payment Breakdown</h2>
            <div class="panel-description">
                Revenue grouped by payment method
            </div>

            <?php if (count($methods) > 0): ?>

                <?php foreach ($methods as $method): ?>

                    <div class="method-row">

                        <div>
                            <div class="method-name">
                                <?= htmlspecialchars($method['payment_method'] ?: 'Unknown') ?>
                            </div>

                            <small>
                                <?= number_format((int)$method['transactions']) ?>
                                transactions
                            </small>
                        </div>

                        <div class="method-amount">
                            ₹<?= number_format((float)$method['revenue'], 2) ?>

                            <small>Revenue</small>
                        </div>

                    </div>

                <?php endforeach; ?>

            <?php else: ?>

                <div class="no-payments">
                    No successful payments found for this period.
                </div>

            <?php endif; ?>

        </div>

    </div>

    <div class="payment-section">

        <div class="payment-section-header">
            <h2>Payment History</h2>
            <p>
                <?= count($payments) ?> payment records for
                <?= htmlspecialchars($startDate) ?> to
                <?= htmlspecialchars($endDate) ?>
            </p>
        </div>

        <?php if (count($payments) > 0): ?>

            <div class="table-wrapper">

                <table class="payment-table">

                    <thead>
                        <tr>
                            <th>Payment ID</th>
                            <th>Booking ID</th>
                            <th>Guest</th>
                            <th>Amount</th>
                            <th>Method</th>
                            <th>Status</th>
                            <th>Payment Date</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($payments as $payment): ?>

                            <tr>
                                <td>#<?= (int)$payment['id'] ?></td>

                                <td>
                                    #<?= (int)$payment['order_id'] ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($payment['user_name'] ?? 'Guest') ?>
                                    <br>
                                    <small>
                                        <?= htmlspecialchars($payment['email'] ?? '') ?>
                                    </small>
                                </td>

                                <td>
                                    <strong>
                                        ₹<?= number_format((float)$payment['amount'], 2) ?>
                                    </strong>
                                </td>

                                <td>
                                    <?= htmlspecialchars($payment['payment_method'] ?? 'N/A') ?>
                                </td>

                                <td>
                                    <?php if (strtolower($payment['payment_status']) === 'paid'): ?>
                                        <span class="payment-badge payment-paid">
                                            Paid
                                        </span>
                                    <?php else: ?>
                                        <span class="payment-badge payment-other">
                                            <?= htmlspecialchars($payment['payment_status']) ?>
                                        </span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <?= date('d M Y, h:i A', strtotime($payment['created_at'])) ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php else: ?>

            <div class="no-payments">
                No payment records found for the selected date range.
            </div>

        <?php endif; ?>

    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
const chartLabels = <?= json_encode($chartLabels) ?>;
const chartValues = <?= json_encode($chartValues) ?>;

const chartCanvas = document.getElementById('revenueChart');

new Chart(chartCanvas, {
    type: 'line',

    data: {
        labels: chartLabels,

        datasets: [{
            label: 'Revenue (₹)',
            data: chartValues,
            borderColor: '#6254a5',
            backgroundColor: 'rgba(98, 84, 165, 0.10)',
            borderWidth: 2.5,
            fill: true,
            tension: 0.35,
            pointRadius: 4,
            pointHoverRadius: 6
        }]
    },

    options: {
        responsive: true,
        maintainAspectRatio: false,

        plugins: {
            legend: {
                display: false
            },

            tooltip: {
                callbacks: {
                    label: function(context) {
                        return '₹' + Number(context.raw).toLocaleString('en-IN', {
                            minimumFractionDigits: 2
                        });
                    }
                }
            }
        },

        scales: {
            y: {
                beginAtZero: true,
                ticks: {
                    callback: function(value) {
                        return '₹' + Number(value).toLocaleString('en-IN');
                    }
                }
            }
        }
    }
});
</script>

<?php include '../../includes/footer.php'; ?>
